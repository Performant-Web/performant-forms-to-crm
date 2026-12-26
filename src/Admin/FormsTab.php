<?php
/**
 * The Forms tab: the list of forms and the mapping editor (SPEC F2, F1).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Admin;

use Performant\FormsToCrm\Connection;
use Performant\FormsToCrm\Crm\Fields;
use Performant\FormsToCrm\Forms;
use Performant\FormsToCrm\Integrations\Integration;
use Performant\FormsToCrm\Mappings;
use Performant\FormsToCrm\Status;

/**
 * Rendered by the server; `assets/mapping.js` adds and removes rows, saves and deletes.
 */
final class FormsTab {

	/**
	 * Names for sources whose plugin may not be active (its integration is then not loaded).
	 */
	private const PLUGINS = array(
		'cf7'         => 'Contact Form 7',
		'wpforms'     => 'WPForms',
		'fluentforms' => 'Fluent Forms',
		'formidable'  => 'Formidable Forms',
		'ninjaforms'  => 'Ninja Forms',
	);

	/**
	 * The tab: the editor when `edit=<source>:<form_id>` names a form that can be mapped, otherwise the list.
	 *
	 * @param array<string, Integration>|null $integrations The active integrations; Forms::all() when null.
	 * @param string                          $edit         The form to edit, `<source>:<form_id>`, or ''.
	 */
	public static function render( ?array $integrations = null, string $edit = '' ): void {
		$integrations = $integrations ?? Forms::all();
		if ( ! Connection::is_connected() ) {
			printf( '<p>%s <a href="%s">%s</a></p>', esc_html__( 'Connect your CRM first.', 'performant-forms-to-crm' ), esc_url( Status::screen_url( 'connection' ) ), esc_html__( 'Go to Connection', 'performant-forms-to-crm' ) );
			self::kept( Mappings::all(), $integrations, true );
			return;
		}
		$parts = explode( ':', $edit );
		if ( 2 === count( $parts ) && isset( $integrations[ $parts[0] ] ) && $integrations[ $parts[0] ]->is_supported() ) {
			$fields = $integrations[ $parts[0] ]->fields( (int) $parts[1] );
			if ( null !== $fields ) {
				MappingEditor::render( $integrations[ $parts[0] ], (int) $parts[1], $fields );
				return;
			}
		}
		self::lists( $integrations );
	}

	/**
	 * One table per active integration, then the mappings whose plugin or form is gone.
	 *
	 * @param array<string, Integration> $integrations The active integrations.
	 */
	private static function lists( array $integrations ): void {
		$mappings = Mappings::all();
		if ( array() === $integrations ) {
			printf( '<p>%s</p>', esc_html__( 'No supported form plugin is active. This version works with Contact Form 7, WPForms, Fluent Forms, Ninja Forms and Formidable Forms.', 'performant-forms-to-crm' ) );
		}
		$listed = array();
		foreach ( $integrations as $source => $integration ) {
			printf( '<h2>%s</h2>', esc_html( $integration->label() ) );
			if ( ! $integration->is_supported() ) {
				/* translators: %s: the form plugin's name. */
				printf( '<p>%s</p>', esc_html( sprintf( __( '%s is active, but this version is not supported', 'performant-forms-to-crm' ), $integration->label() ) ) );
				continue;
			}
			$forms = $integration->forms();
			if ( array() === $forms ) {
				/* translators: %s: the form plugin's name. */
				printf( '<p>%s</p>', esc_html( sprintf( __( 'No forms found in %s.', 'performant-forms-to-crm' ), $integration->label() ) ) );
				continue;
			}
			self::table_open();
			foreach ( $forms as $form ) {
				$key            = $source . ':' . $form['id'];
				$listed[ $key ] = true;
				self::row( $integration->label(), (string) $source, $form['id'], $form['title'], $mappings[ $key ] ?? null );
			}
			echo '</tbody></table>';
		}
		self::kept( array_diff_key( $mappings, $listed ), $integrations, false );
	}

	/**
	 * Mappings with no form in the lists above: Delete only.
	 *
	 * @param array<int|string, array<string, mixed>> $mappings     The mappings.
	 * @param array<string, Integration>              $integrations The active integrations.
	 * @param bool                                    $all          Whether every mapping is listed (not connected).
	 */
	private static function kept( array $mappings, array $integrations, bool $all ): void {
		if ( array() === $mappings ) {
			return;
		}
		echo '<h2>' . esc_html( $all ? __( 'Saved mappings', 'performant-forms-to-crm' ) : __( 'Other mappings', 'performant-forms-to-crm' ) ) . '</h2>';
		self::table_open();
		foreach ( $mappings as $mapping ) {
			$source = (string) ( $mapping['source'] ?? '' );
			$id     = (int) ( $mapping['form_id'] ?? 0 );
			$plugin = isset( $integrations[ $source ] ) ? $integrations[ $source ]->label() : ( self::PLUGINS[ $source ] ?? $source );
			$title  = '';
			if ( ! isset( $integrations[ $source ] ) ) {
				/* translators: %s: the form plugin's name. */
				$state = sprintf( __( '%s is not active', 'performant-forms-to-crm' ), $plugin );
			} elseif ( ! $integrations[ $source ]->is_supported() ) {
				/* translators: %s: the form plugin's name. */
				$state = sprintf( __( '%s is active, but this version is not supported', 'performant-forms-to-crm' ), $plugin );
			} elseif ( null === $integrations[ $source ]->fields( $id ) ) {
				$state = __( 'Form not found', 'performant-forms-to-crm' );
			} else {
				$title = self::title( $integrations[ $source ], $id );
				$state = '';
			}
			/* translators: %d: the form's id. */
			$title = '' !== $title ? $title : sprintf( __( 'Form %d', 'performant-forms-to-crm' ), $id );
			printf( '<tr><td>%s</td><td>%s</td><td>%s</td><td>', esc_html( $title ), esc_html( $plugin ), esc_html( '' !== $state ? $state : self::state( $mapping ) ) );
			self::delete_button( $source, $id, $title );
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * One form's row.
	 *
	 * @param string                    $plugin  The plugin's name.
	 * @param string                    $source  The source.
	 * @param int                       $id      The form id.
	 * @param string                    $title   The form's name.
	 * @param array<string, mixed>|null $mapping Its mapping, if any.
	 */
	private static function row( string $plugin, string $source, int $id, string $title, ?array $mapping ): void {
		$state = null === $mapping ? __( 'Not mapped', 'performant-forms-to-crm' ) : self::state( $mapping );
		printf( '<tr data-perfcrm-form="%s"><td>%s</td><td>%s</td><td>%s', esc_attr( $source . ':' . $id ), esc_html( $title ), esc_html( $plugin ), esc_html( $state ) );
		$attention = null === $mapping ? array() : Mappings::attention( $mapping );
		if ( array() !== $attention ) {
			echo ' <strong class="perfcrm-attention">' . esc_html__( 'Needs attention', 'performant-forms-to-crm' ) . '</strong>';
		}
		// Only the rule reason gets a line of its own: the owner sees why the entries are being skipped (SPEC F10).
		if ( in_array( 'rule_field_missing', $attention, true ) ) {
			printf( ' <span class="perfcrm-gone">%s</span>', esc_html__( "A rule's field no longer exists in this form", 'performant-forms-to-crm' ) );
		}
		echo '</td><td>';
		printf(
			'<a class="button" href="%s">%s</a> ',
			esc_url( add_query_arg( 'edit', $source . ':' . $id, Status::screen_url( 'forms' ) ) ),
			esc_html( null === $mapping ? __( 'Map', 'performant-forms-to-crm' ) : __( 'Edit', 'performant-forms-to-crm' ) )
		);
		if ( null !== $mapping ) {
			self::delete_button( $source, $id, $title );
		}
		echo '</td></tr>';
	}

	/**
	 * "On" or "Off".
	 *
	 * @param array<string, mixed> $mapping The mapping.
	 */
	private static function state( array $mapping ): string {
		return empty( $mapping['on'] ) ? __( 'Off', 'performant-forms-to-crm' ) : __( 'On', 'performant-forms-to-crm' );
	}

	/**
	 * The table's head.
	 */
	private static function table_open(): void {
		printf(
			'<table class="widefat striped perfcrm-forms"><thead><tr><th scope="col">%s</th><th scope="col">%s</th><th scope="col">%s</th><th scope="col"><span class="screen-reader-text">%s</span></th></tr></thead><tbody>',
			esc_html__( 'Form', 'performant-forms-to-crm' ),
			esc_html__( 'Plugin', 'performant-forms-to-crm' ),
			esc_html__( 'State', 'performant-forms-to-crm' ),
			esc_html__( 'Actions', 'performant-forms-to-crm' )
		);
	}

	/**
	 * The Delete button, behind a confirmation.
	 *
	 * @param string $source The source.
	 * @param int    $id     The form id.
	 * @param string $title  The form's name.
	 */
	private static function delete_button( string $source, int $id, string $title ): void {
		printf(
			'<button type="button" class="button-link button-link-delete" data-perfcrm-action="%s" data-perfcrm-method="DELETE" data-perfcrm-confirm="%s">%s</button>',
			esc_attr( '/mappings/' . rawurlencode( $source ) . '/' . $id ),
			/* translators: %s: the form's name. */
			esc_attr( sprintf( __( 'Delete the mapping of %s? Its waiting entries will not be sent.', 'performant-forms-to-crm' ), $title ) ),
			esc_html__( 'Delete', 'performant-forms-to-crm' )
		);
	}

	/**
	 * A form's title from its integration's list.
	 *
	 * @param Integration $integration The integration.
	 * @param int         $id          The form id.
	 */
	public static function title( Integration $integration, int $id ): string {
		foreach ( $integration->forms() as $form ) {
			if ( $form['id'] === $id ) {
				return $form['title'];
			}
		}
		return '';
	}

	/**
	 * The CRM's name for people.
	 */
	public static function crm_label(): string {
		$crm    = (string) Connection::crm();
		$client = Connection::client( $crm );
		return null === $client ? $crm : $client->label();
	}

	/**
	 * Fields::mappable(), with HubSpot's full-name split first.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function crm_fields(): array {
		$fields = Fields::mappable();
		usort( $fields, static fn( $a, $b ) => (int) ( Fields::FULLNAME === $b['key'] ) - (int) ( Fields::FULLNAME === $a['key'] ) );
		return $fields;
	}
}
