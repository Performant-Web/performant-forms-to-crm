<?php
/**
 * One entry's try (SPEC F4).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm;

use Performant\FormsToCrm\Core\Clock;
use Performant\FormsToCrm\Crm\Client;
use Performant\FormsToCrm\Crm\Fields;

/**
 * Builds the request from the entry's stored values and the current mapping, sends it, and stores what the
 * answer means. Called only by the background job (Must never 2).
 */
final class Sender {

	/**
	 * Seconds to wait after temporary tries 1 to 4; the fifth gives up.
	 */
	const RETRY_DELAYS = array( 300, 1800, 7200, 43200 );
	const MAX_TRIES    = 5;
	const ERROR_LENGTH = 500;
	const MAX_PAUSE    = 3600;
	const MIGRATION    = 3600;
	const SLOW_PAUSE   = 3600;

	/**
	 * Try one entry.
	 *
	 * @param array<string, mixed> $entry The row.
	 * @return string `sent`, `temporary`, `rejected`, `held`, `broken` or `pause`, for the batch's rules.
	 */
	public static function try( array $entry ): string {
		$id      = (int) $entry['id'];
		$mapping = Mappings::get( (string) $entry['source'], (int) $entry['form_id'] );
		if ( null === $mapping ) {
			self::fail( $entry, 'rejected', null, __( 'This form is no longer mapped', 'performant-forms-to-crm' ) );
			return 'rejected';
		}
		$token  = Connection::token();
		$client = Connection::client( (string) Connection::crm() );
		if ( null === $token || null === $client ) {
			return 'held';
		}

		$email   = (string) $entry['email'];
		$request = self::request( $entry, $mapping, $client );
		$answer  = $client->send( $token, $email, $request['properties'], (string) ( $mapping['existing'] ?? 'keep' ) );
		self::note_state( $answer['code'], $answer['outcome'] );

		switch ( $answer['outcome'] ) {
			case 'token':
			case 'scope':
			case 'account':
				Connection::set_broken( $answer['outcome'] );
				return 'broken';
			case 'pause':
			case 'migration':
				return 'pause';
			case 'sent':
			case 'matched':
				self::sent( $entry, $answer, $request, (string) Connection::crm() );
				return 'sent';
			case 'rejected':
				self::fail( $entry, 'rejected', $answer['code'], $answer['message'] );
				return 'rejected';
		}

		self::count_temporary( $entry, $answer );
		return 'slow' === $answer['outcome'] ? 'pause' : 'temporary';
	}

	/**
	 * A temporary answer counts as a try: retry later, or give up on the fifth.
	 *
	 * @param array<string, mixed>                                                          $entry  The row.
	 * @param array{outcome:string, code:int, crm_id:?string, crm_new:?int, message:string} $answer The sorted answer.
	 */
	private static function count_temporary( array $entry, array $answer ): void {
		$attempts = (int) $entry['attempts'] + 1;
		if ( $attempts >= self::MAX_TRIES ) {
			self::fail( $entry, 'gave_up', $answer['code'], $answer['message'] );
			return;
		}
		Entries::update(
			(int) $entry['id'],
			array(
				'status'    => 'retry',
				'attempts'  => $attempts,
				'last_code' => $answer['code'],
				'next_try'  => Clock::mysql( Clock::now() + self::RETRY_DELAYS[ $attempts - 1 ] ),
			)
		);
	}

	/**
	 * The request to send: the paired values the CRM still has a field for, each converted to its field's kind
	 * (F9) and written in the CRM's form, the full-name split, then the filter. A value that does not fit is left
	 * out: its CRM key goes to `left_out`, never the value.
	 *
	 * @param array<string, mixed> $entry   The row.
	 * @param array<string, mixed> $mapping The current mapping.
	 * @param Client               $client  The CRM, for its form of a converted value.
	 * @return array{properties: array<string, mixed>, left_out: array<int, string>} `email` first.
	 */
	public static function request( array $entry, array $mapping, Client $client ): array {
		$values     = json_decode( (string) ( $entry['payload'] ?? '' ), true );
		$values     = is_array( $values ) ? $values : array();
		$known      = array_column( Fields::stored(), null, 'key' );
		$properties = array( 'email' => (string) $entry['email'] );
		$left_out   = array();
		foreach ( (array) ( $mapping['pairs'] ?? array() ) as $pair ) {
			$form_field = is_array( $pair ) ? (string) ( $pair['form_field'] ?? '' ) : '';
			$crm_field  = is_array( $pair ) ? (string) ( $pair['crm_field'] ?? '' ) : '';
			if ( ! isset( $values[ $form_field ] ) || ! is_scalar( $values[ $form_field ] ) || 'email' === $crm_field ) {
				continue;
			}
			$value = (string) $values[ $form_field ];
			if ( Fields::FULLNAME === $crm_field ) {
				$properties = array_merge( $properties, self::split_name( $value ) );
				continue;
			}
			$kind = isset( $known[ $crm_field ] ) ? (string) ( $known[ $crm_field ]['kind'] ?? 'text' ) : null;
			if ( 'text' === $kind ) {
				$properties[ $crm_field ] = $value;
				continue;
			}
			if ( '' === trim( $value ) ) {
				continue;
			}
			$converted = null === $kind ? array( 'ok' => false ) : Convert::to_kind( $value, (array) $known[ $crm_field ] );
			if ( $converted['ok'] ) {
				$properties[ $crm_field ] = $client->wire( (string) $kind, $converted['value'] );
			} elseif ( ! in_array( $crm_field, $left_out, true ) ) {
				$left_out[] = $crm_field;
			}
		}
		return array(
			'properties' => self::filter( $properties, $entry ),
			'left_out'   => $left_out,
		);
	}

	/**
	 * `perfcrm_request_properties`: it may change or remove a value, never add a key or remove the email. A text
	 * value stays text; a converted value keeps its type.
	 *
	 * @param array<string, mixed> $properties The built properties.
	 * @param array<string, mixed> $entry      The row.
	 * @return array<string, mixed>
	 */
	private static function filter( array $properties, array $entry ): array {
		$row = $entry;
		unset( $row['payload'] );
		$filtered = apply_filters( 'perfcrm_request_properties', $properties, $row );
		$result   = array( 'email' => $properties['email'] );
		foreach ( is_array( $filtered ) ? $filtered : $properties as $key => $value ) {
			if ( 'email' === $key || ! array_key_exists( $key, $properties ) ) {
				continue;
			}
			if ( is_string( $properties[ $key ] ) && is_scalar( $value ) ) {
				$result[ $key ] = (string) $value;
			} elseif ( gettype( $value ) === gettype( $properties[ $key ] ) ) {
				$result[ $key ] = $value;
			}
		}
		return $result;
	}

	/**
	 * HubSpot's full-name rule: the text before the first space is the first name, the rest the last name.
	 *
	 * @param string $name The submitted name.
	 * @return array<string, string> `firstname` and `lastname`, each only when not empty.
	 */
	private static function split_name( string $name ): array {
		$parts = preg_split( '/\s+/', trim( $name ), 2 );
		$parts = is_array( $parts ) ? $parts : array();
		return array_filter(
			array(
				'firstname' => trim( (string) ( $parts[0] ?? '' ) ),
				'lastname'  => trim( (string) ( $parts[1] ?? '' ) ),
			),
			static fn( string $part ): bool => '' !== $part
		);
	}

	/**
	 * The CRM confirmed: forget the values (Must never 4), keep the keys of what was left out (F9).
	 *
	 * @param array<string, mixed>                                                          $entry   The row.
	 * @param array{outcome:string, code:int, crm_id:?string, crm_new:?int, message:string} $answer  The sorted answer.
	 * @param array{properties: array<string, mixed>, left_out: array<int, string>}         $request What was sent.
	 * @param string                                                                        $crm     The CRM's name.
	 */
	private static function sent( array $entry, array $answer, array $request, string $crm ): void {
		$matched  = 'matched' === $answer['outcome'];
		$left_out = $matched || array() === $request['left_out'] ? null : (string) wp_json_encode( $request['left_out'] );
		Entries::update(
			(int) $entry['id'],
			array(
				'status'     => 'sent',
				'reason'     => $matched ? 'matched' : null,
				'attempts'   => (int) $entry['attempts'] + 1,
				'crm_id'     => $matched ? null : $answer['crm_id'],
				'crm_new'    => $matched ? 0 : (int) $answer['crm_new'],
				'fields'     => (string) wp_json_encode( $matched ? array() : array_keys( $request['properties'] ) ),
				'left_out'   => $left_out,
				'sent_at'    => Clock::mysql(),
				'last_code'  => $answer['code'],
				'last_error' => null,
				'payload'    => null,
				'next_try'   => null,
			)
		);
		do_action( 'perfcrm_entry_sent', (int) $entry['id'], $crm, (string) ( $matched ? '' : $answer['crm_id'] ) );
	}

	/**
	 * The entry failed: its values stay, so the owner can Resend.
	 *
	 * @param array<string, mixed> $entry   The row.
	 * @param string               $reason  `rejected` or `gave_up`.
	 * @param int|null             $code    The HTTP status, 0 for no answer, null when nothing was sent.
	 * @param string               $message Why.
	 */
	private static function fail( array $entry, string $reason, ?int $code, string $message ): void {
		$columns = array(
			'status'     => 'failed',
			'reason'     => $reason,
			'attempts'   => (int) $entry['attempts'] + 1,
			'last_error' => mb_substr( $message, 0, self::ERROR_LENGTH ),
			'next_try'   => null,
		);
		if ( null !== $code ) {
			$columns['last_code'] = $code;
		}
		Entries::update( (int) $entry['id'], $columns );
		do_action( 'perfcrm_entry_failed', (int) $entry['id'], $reason, (int) $code );
	}

	/**
	 * Store the answer on `perfcrm_state`: the last code, the last success, and the pause.
	 *
	 * @param int    $code    The HTTP status, 0 for no answer.
	 * @param string $outcome The sorted outcome.
	 */
	private static function note_state( int $code, string $outcome ): void {
		$state              = get_option( Connection::STATE_OPTION, array() );
		$state              = is_array( $state ) ? $state : array();
		$state['last_code'] = $code;
		if ( 200 === $code || 201 === $code ) {
			$state['last_success'] = Clock::mysql();
		}
		if ( 'pause' === $outcome ) {
			$count                    = (int) ( $state['consecutive_429'] ?? 0 ) + 1;
			$state['consecutive_429'] = $count;
			$state['paused_until']    = Clock::mysql( Clock::now() + min( self::MAX_PAUSE, 60 * ( 2 ** min( $count - 1, 6 ) ) ) );
		} elseif ( 'slow' === $outcome ) {
			$state['paused_until'] = Clock::mysql( Clock::now() + self::SLOW_PAUSE );
		} elseif ( 'migration' === $outcome ) {
			$state['paused_until'] = Clock::mysql( Clock::now() + self::MIGRATION );
		} else {
			$state['consecutive_429'] = 0;
		}
		update_option( Connection::STATE_OPTION, $state, false );
	}
}
