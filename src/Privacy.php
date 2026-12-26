<?php
/**
 * WordPress's privacy export and erase tools, and the privacy-policy text (SPEC §8 F6).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm;

use Performant\FormsToCrm\Admin\FormsTab;
use Performant\FormsToCrm\Core\Privacy as CorePrivacy;
use Performant\FormsToCrm\Jobs\CleanupJob;

/**
 * Exports and erases a person's rows by email address, 100 a page. Never exports the token,
 * the connection, the CRM's message text, the mapped fields, attempts or next try; of F9's left-out fields, only the keys.
 */
final class Privacy {

	const KEY      = 'performant-forms-to-crm';
	const GROUP    = 'perfcrm-entries';
	const PER_PAGE = 100;
	const CRMS     = array(
		'hubspot'   => array( 'HubSpot', 'https://legal.hubspot.com/privacy-policy' ),
		'pipedrive' => array( 'Pipedrive', 'https://www.pipedrive.com/en/privacy' ),
	);

	/**
	 * Register the tools through CORE C13.
	 */
	public static function register(): void {
		CorePrivacy::register(
			self::KEY,
			array(
				'label'    => __( 'Forms to CRM entries', 'performant-forms-to-crm' ),
				'exporter' => array( self::class, 'export' ),
				'eraser'   => array( self::class, 'erase' ),
				'policy'   => array( self::class, 'policy' ),
			)
		);
	}

	/**
	 * The exporter.
	 *
	 * @param string $email The requested email address.
	 * @param int    $page  Page, from 1.
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public static function export( $email, $page = 1 ): array {
		$rows = Entries::by_email( (string) $email, max( 1, (int) $page ), self::PER_PAGE );
		if ( null === $rows ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}
		$data = array();
		foreach ( $rows as $row ) {
			$data[] = array(
				'group_id'    => self::GROUP,
				'group_label' => __( 'Forms to CRM entries', 'performant-forms-to-crm' ),
				'item_id'     => 'perfcrm-entry-' . (int) $row['id'],
				'data'        => self::pairs( $row ),
			);
		}
		return array(
			'data' => $data,
			'done' => count( $rows ) < self::PER_PAGE,
		);
	}

	/**
	 * The eraser: deletes the next 100 rows for the address, whatever their status.
	 *
	 * @param string $email The requested email address.
	 * @param int    $page  Page, from 1 (unused: deleted rows are gone, so each call takes the next 100).
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public static function erase( $email, $page = 1 ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WordPress passes the page.
		$deleted = Entries::delete_by_email( (string) $email, self::PER_PAGE );
		if ( null === $deleted ) {
			return array(
				'items_removed'  => false,
				'items_retained' => false,
				'messages'       => array( __( 'Forms to CRM: the entries table could not be read.', 'performant-forms-to-crm' ) ),
				'done'           => true,
			);
		}
		$messages = array();
		foreach ( array_unique( array_column( array_filter( $deleted, static fn( array $row ): bool => 'sent' === $row['status'] ), 'crm' ) ) as $crm ) {
			$label      = self::crm_label( $crm );
			$messages[] = sprintf(
				/* translators: %1$s and %2$s: the CRM's name, e.g. HubSpot. */
				__( 'Entries sent to %1$s were removed from this site only. Remove the contact in %2$s as well.', 'performant-forms-to-crm' ),
				$label,
				$label
			);
		}
		return array(
			'items_removed'  => array() !== $deleted,
			'items_retained' => false,
			'messages'       => $messages,
			'done'           => count( $deleted ) < self::PER_PAGE,
		);
	}

	/**
	 * The privacy-policy text, for WordPress's Privacy Policy Guide.
	 */
	public static function policy(): string {
		$crm = (string) Connection::crm();
		if ( isset( self::CRMS[ $crm ] ) ) {
			$name  = self::CRMS[ $crm ][0];
			$links = self::link( $crm );
		} else {
			$name  = __( 'the CRM you connect (HubSpot or Pipedrive)', 'performant-forms-to-crm' );
			$links = self::link( 'hubspot' ) . ', ' . self::link( 'pipedrive' );
		}
		$text = sprintf(
			/* translators: 1: the CRM's name, 2: links to its privacy policy, 3: the CRM's name, 4: days rows are kept. */
			__( 'When a visitor submits a form you mapped in Forms to CRM, this site stores the visitor\'s email address and the values of the mapped fields, and sends them to %1$s (%2$s). The values are deleted from this site when %3$s confirms it received them. The record of each submission (the email address, its delivery state and the CRM\'s record number) is deleted after %4$d days.', 'performant-forms-to-crm' ),
			esc_html( $name ),
			$links,
			esc_html( $name ),
			CleanupJob::retention_days()
		);
		return '<p>' . $text . '</p>';
	}

	/**
	 * The exported name/value pairs of one row, in F6's order.
	 *
	 * @param array<string, string|null> $row A full row.
	 * @return array<int, array{name: string, value: string}>
	 */
	private static function pairs( array $row ): array {
		$created = strtotime( (string) $row['created'] . ' UTC' );
		$state   = (string) $row['status'];
		$state  .= '' !== (string) ( $row['reason'] ?? '' ) ? ' (' . $row['reason'] . ')' : '';
		$pairs   = array(
			self::pair( __( 'Time', 'performant-forms-to-crm' ), (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), false === $created ? 0 : $created ) ),
			self::pair( __( 'Form', 'performant-forms-to-crm' ), self::form( (string) $row['source'], (int) $row['form_id'] ) ),
			self::pair( __( 'State', 'performant-forms-to-crm' ), $state ),
			self::pair( __( 'CRM', 'performant-forms-to-crm' ), self::crm_label( (string) $row['crm'] ) ),
		);
		if ( '' !== (string) ( $row['crm_id'] ?? '' ) ) {
			$pairs[] = self::pair( __( 'CRM record number', 'performant-forms-to-crm' ), (string) $row['crm_id'] );
		}
		$left_out = null === ( $row['left_out'] ?? null ) ? null : json_decode( (string) $row['left_out'], true );
		if ( is_array( $left_out ) && array() !== $left_out ) {
			$pairs[] = self::pair( __( 'Fields left out', 'performant-forms-to-crm' ), implode( ', ', array_map( 'strval', $left_out ) ) );
		}
		$payload = null === ( $row['payload'] ?? null ) ? null : json_decode( (string) $row['payload'], true );
		foreach ( is_array( $payload ) ? $payload : array() as $name => $value ) {
			$pairs[] = self::pair( (string) $name, is_array( $value ) ? implode( ', ', array_map( 'strval', $value ) ) : (string) $value );
		}
		return $pairs;
	}

	/**
	 * One exported pair.
	 *
	 * @param string $name  The label.
	 * @param string $value The value.
	 * @return array{name: string, value: string}
	 */
	private static function pair( string $name, string $value ): array {
		return array(
			'name'  => $name,
			'value' => $value,
		);
	}

	/**
	 * "<plugin label>: <form title>", or "<source> form <id>" when the plugin or form is gone.
	 *
	 * @param string $source  The form plugin.
	 * @param int    $form_id The form's id.
	 */
	private static function form( string $source, int $form_id ): string {
		$integration = Forms::get( $source );
		$title       = null === $integration ? '' : FormsTab::title( $integration, $form_id );
		if ( null !== $integration && '' !== $title ) {
			return $integration->label() . ': ' . $title;
		}
		/* translators: 1: a form plugin's short name, 2: a form's id. */
		return sprintf( __( '%1$s form %2$d', 'performant-forms-to-crm' ), $source, $form_id );
	}

	/**
	 * The CRM's name for people.
	 *
	 * @param string $crm The stored CRM.
	 */
	private static function crm_label( string $crm ): string {
		return self::CRMS[ $crm ][0] ?? $crm;
	}

	/**
	 * A link to a CRM's privacy policy.
	 *
	 * @param string $crm The CRM.
	 */
	private static function link( string $crm ): string {
		return sprintf( '<a href="%1$s">%1$s</a>', esc_url( self::CRMS[ $crm ][1] ) );
	}
}
