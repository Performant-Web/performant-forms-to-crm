<?php
/**
 * The connection to the CRM (SPEC F1).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm;

use Performant\FormsToCrm\Core\Clock;
use Performant\FormsToCrm\Core\Events;
use Performant\FormsToCrm\Core\Jobs;
use Performant\FormsToCrm\Crm\Client;
use Performant\FormsToCrm\Crm\Fields;
use Performant\FormsToCrm\Crm\HubSpot;
use Performant\FormsToCrm\Crm\Pipedrive;
use InvalidArgumentException;
use WP_Error;

/**
 * The token and the connection's state: Connect, Disconnect, Refresh fields. The token never leaves this class
 * except to a CRM client, and is never in an answer, the event log or the page.
 */
final class Connection {

	const OPTION        = 'perfcrm_connection';
	const TOKEN_OPTION  = 'perfcrm_token';
	const STATE_OPTION  = 'perfcrm_state';
	const MAPPINGS      = 'perfcrm_mappings';
	const TOKEN_PATTERN = '/^[\x21-\x7E]{20,300}$/';

	/**
	 * The connection without the token, or null when not connected.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function get(): ?array {
		$connection = get_option( self::OPTION, null );
		return is_array( $connection ) ? $connection : null;
	}

	/**
	 * The stored token.
	 */
	public static function token(): ?string {
		$token = get_option( self::TOKEN_OPTION, null );
		return is_string( $token ) && '' !== $token ? $token : null;
	}

	/**
	 * Whether the connection is `connected` (not absent, not broken).
	 */
	public static function is_connected(): bool {
		$connection = self::get();
		return null !== $connection && 'connected' === ( $connection['state'] ?? '' ) && null !== self::token();
	}

	/**
	 * The connected (or broken) CRM's name.
	 */
	public static function crm(): ?string {
		$connection = self::get();
		return null !== $connection && isset( $connection['crm'] ) ? (string) $connection['crm'] : null;
	}

	/**
	 * Mark the connection broken (F4's tables and Refresh fields).
	 *
	 * @param string $reason `token`, `scope` or `account`.
	 */
	public static function set_broken( string $reason ): void {
		$connection = self::get();
		if ( null === $connection ) {
			return;
		}
		$connection['state']  = 'broken';
		$connection['reason'] = $reason;
		update_option( self::OPTION, $connection, false );
		Events::failure(
			'connection',
			$reason,
			array(
				'crm'   => (string) ( $connection['crm'] ?? '' ),
				'state' => 'broken',
			)
		);
	}

	/**
	 * The client for a CRM name.
	 *
	 * @param string $crm     The CRM's name.
	 * @param string $company Pipedrive's company address; the stored one when empty.
	 */
	public static function client( string $crm, string $company = '' ): ?Client {
		if ( HubSpot::NAME === $crm ) {
			return new HubSpot();
		}
		if ( Pipedrive::NAME !== $crm ) {
			return null;
		}
		if ( '' === $company ) {
			$company = (string) ( self::get()['company'] ?? '' );
		}
		try {
			return new Pipedrive( $company );
		} catch ( InvalidArgumentException $e ) {
			return null;
		}
	}

	/**
	 * Connect (F1 steps 1 to 3, and the switch).
	 *
	 * @param string $crm            The CRM's name.
	 * @param string $token          The pasted token.
	 * @param bool   $confirm_switch Whether the owner agreed to delete another CRM's mappings and entries.
	 * @param string $company        Pipedrive's company address, as typed.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function connect( string $crm, string $token, bool $confirm_switch, string $company = '' ): array|WP_Error {
		if ( HubSpot::NAME !== $crm && Pipedrive::NAME !== $crm ) {
			return self::bad_input( __( 'Choose HubSpot or Pipedrive.', 'performant-forms-to-crm' ) );
		}
		if ( 1 !== preg_match( self::TOKEN_PATTERN, $token ) ) {
			return self::bad_input( __( 'The token should be 20 to 300 characters, without spaces. Copy it again.', 'performant-forms-to-crm' ) );
		}
		$client = self::client( $crm, $company );
		if ( null === $client ) {
			return self::bad_input( __( 'Enter the company address: the part before .pipedrive.com, in lower-case letters, digits and hyphens.', 'performant-forms-to-crm' ) );
		}
		$switch = self::switch_counts( $crm );
		if ( null !== $switch && ! $confirm_switch ) {
			return new WP_Error(
				'perfcrm_switch_needs_confirm',
				/* translators: 1: number of form mappings, 2: number of undelivered entries, 3: the other CRM's name. */
				sprintf( __( 'Your %1$d form mappings and %2$d undelivered entries were made for %3$s and will be deleted.', 'performant-forms-to-crm' ), $switch['mappings'], $switch['entries'], $switch['old_crm'] ),
				array( 'status' => 409 ) + $switch
			);
		}

		$connection = array(
			'crm'          => $crm,
			'state'        => 'connected',
			'reason'       => null,
			'company'      => Pipedrive::NAME === $crm ? $company : null,
			'connected_at' => Clock::mysql(),
		);
		$fields     = $client->fetch_fields( $token, $connection );
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}

		if ( null !== $switch ) {
			delete_option( self::MAPPINGS );
			Entries::delete_all();
		}
		self::store( $token, $connection, $fields );
		return array(
			/* translators: 1: the CRM's name, 2: number of contact fields. */
			'message'      => sprintf( _n( 'Connected to %1$s. %2$d contact field found.', 'Connected to %1$s. %2$d contact fields found.', count( $fields ), 'performant-forms-to-crm' ), $client->label(), count( $fields ) ),
			'crm'          => $crm,
			'connected_at' => $connection['connected_at'],
			'field_count'  => count( $fields ),
		);
	}

	/**
	 * Disconnect: forget the token, the connection and the field list; keep mappings and entries.
	 *
	 * @return array<string, mixed>
	 */
	public static function disconnect(): array {
		$crm = self::crm();
		delete_option( self::TOKEN_OPTION );
		delete_option( self::OPTION );
		delete_option( Fields::OPTION );
		Events::record(
			'connection',
			array(
				'crm'   => (string) $crm,
				'state' => 'disconnected',
			)
		);
		return array(
			'message' => __( 'Disconnected. Mappings and entries are kept.', 'performant-forms-to-crm' ),
		);
	}

	/**
	 * Refresh fields: step 2 again with the stored token. 401 and 403 break the connection (F4).
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public static function refresh_fields(): array|WP_Error {
		$connection = self::get();
		$token      = self::token();
		$client     = null === $connection ? null : self::client( (string) ( $connection['crm'] ?? '' ) );
		if ( null === $connection || null === $token || null === $client ) {
			return new WP_Error( 'perfcrm_not_connected', __( 'No CRM is connected.', 'performant-forms-to-crm' ), array( 'status' => 409 ) );
		}
		$fields = $client->fetch_fields( $token, $connection );
		if ( is_wp_error( $fields ) ) {
			$data   = (array) $fields->get_error_data();
			$broken = array(
				401 => 'token',
				403 => 'scope',
				402 => 'account',
			);
			$code   = (int) ( $data['code'] ?? 0 );
			if ( 403 === $code && Pipedrive::NAME === $connection['crm'] ) {
				return $fields;
			}
			if ( 402 === $code && Pipedrive::NAME !== $connection['crm'] ) {
				return $fields;
			}
			if ( isset( $broken[ $code ] ) ) {
				self::set_broken( $broken[ $code ] );
			}
			return $fields;
		}
		Fields::store( $fields );
		return array(
			/* translators: %d: number of contact fields. */
			'message'     => sprintf( _n( '%d contact field found.', '%d contact fields found.', count( $fields ), 'performant-forms-to-crm' ), count( $fields ) ),
			'field_count' => count( $fields ),
		);
	}

	/**
	 * Whether connecting this CRM is a switch: the old CRM and the counts, or null.
	 *
	 * @param string $crm The CRM being connected.
	 * @return array{old_crm:string, mappings:int, entries:int}|null
	 */
	private static function switch_counts( string $crm ): ?array {
		$old      = null;
		$mappings = 0;
		$stored   = get_option( self::MAPPINGS, array() );
		foreach ( is_array( $stored ) ? $stored : array() as $mapping ) {
			$their = is_array( $mapping ) ? (string) ( $mapping['crm'] ?? '' ) : '';
			if ( '' !== $their && $their !== $crm ) {
				++$mappings;
				$old = $old ?? $their;
			}
		}
		$entries = Entries::count_undelivered( $crm );
		if ( 0 === $mappings && 0 === $entries ) {
			return null;
		}
		return array(
			'old_crm'  => $old ?? (string) Entries::undelivered_crm( $crm ),
			'mappings' => $mappings,
			'entries'  => $entries,
		);
	}

	/**
	 * Store a successful Connect, clear any pause and wake the sender (F1 step 3).
	 *
	 * @param string                                                    $token      The token.
	 * @param array<string, mixed>                                      $connection The connection.
	 * @param array<int, array{key:string, label:string, builtin:bool}> $fields     The fields.
	 */
	private static function store( string $token, array $connection, array $fields ): void {
		update_option( self::TOKEN_OPTION, $token, false );
		update_option( self::OPTION, $connection, false );
		Fields::store( $fields );

		$state = get_option( self::STATE_OPTION, array() );
		$state = is_array( $state ) ? $state : array();
		unset( $state['paused_until'], $state['consecutive_429'] );
		update_option( self::STATE_OPTION, $state, false );

		Jobs::wake( 'send' );
		Events::record(
			'connection',
			array(
				'crm'   => (string) $connection['crm'],
				'state' => 'connected',
			)
		);
	}

	/**
	 * A 400 answer.
	 *
	 * @param string $message What to fix.
	 */
	private static function bad_input( string $message ): WP_Error {
		return new WP_Error( 'perfcrm_bad_input', $message, array( 'status' => 400 ) );
	}
}
