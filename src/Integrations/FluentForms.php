<?php
/**
 * The Fluent Forms integration.
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Integrations;

/**
 * Fluent Forms: which forms exist, which inputs can be mapped, and its finished submissions.
 * Reads the plugin's own tables (fluentform_forms, fluentform_submissions); the hook and tables
 * used are confirmed in src/Integrations/README.md.
 */
final class FluentForms implements Integration {

	/**
	 * Elements that are never offered: files and images, passwords, payments, captchas.
	 */
	private const SENSITIVE = array(
		'input_file',
		'input_image',
		'input_password',
		'payment_method',
		'custom_payment_component',
		'multi_payment_component',
		'subscription_payment_component',
		'item_quantity_component',
		'payment_summary_component',
		'payment_coupon',
		'recaptcha',
		'hcaptcha',
		'turnstile',
	);

	/**
	 * Elements that carry no value from the visitor.
	 */
	private const LAYOUT = array(
		'section_break',
		'custom_html',
		'container',
		'form_step',
		'shortcode',
		'action_hook',
		'custom_submit_button',
		'save_progress_button',
		'accordion',
	);

	/**
	 * Elements that can carry the visitor's consent.
	 */
	private const CONSENT = array( 'input_checkbox', 'terms_and_condition', 'gdpr_agreement' );

	/**
	 * The parts of a name input, in the order they are joined.
	 */
	private const NAME_PARTS = array( 'first_name', 'middle_name', 'last_name' );

	/**
	 * The most forms listed.
	 */
	private const MAX_FORMS = 500;

	/**
	 * The short name stored with an entry.
	 */
	public function source(): string {
		return 'fluentforms';
	}

	/**
	 * The plugin's name for people.
	 */
	public function label(): string {
		return 'Fluent Forms';
	}

	/**
	 * Whether Fluent Forms is loaded.
	 */
	public function is_active(): bool {
		return defined( 'FLUENTFORM_VERSION' );
	}

	/**
	 * Fluent Forms is only read through $wpdb and its action, so being loaded is enough.
	 */
	public function is_supported(): bool {
		return $this->is_active();
	}

	/**
	 * The published forms, ordered by title.
	 */
	public function forms(): array {
		global $wpdb;
		if ( ! $this->is_supported() ) {
			return array();
		}
		$table = $wpdb->prefix . 'fluentform_forms';
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT id, title FROM {$table} WHERE status = 'published' ORDER BY title ASC, id ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				self::MAX_FORMS
			)
		);
		$forms = array();
		foreach ( (array) $rows as $row ) {
			$forms[] = array(
				'id'    => (int) $row->id,
				'title' => (string) $row->title,
			);
		}
		return $forms;
	}

	/**
	 * One form's inputs that can be mapped, in the form's order; null when the form doesn't exist.
	 *
	 * @param int $form_id The form's id.
	 */
	public function fields( int $form_id ): ?array {
		global $wpdb;
		if ( ! $this->is_supported() ) {
			return null;
		}
		$table = $wpdb->prefix . 'fluentform_forms';
		$json  = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare( "SELECT form_fields FROM {$table} WHERE id = %d", $form_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
		if ( null === $json ) {
			return null;
		}
		$decoded = json_decode( (string) $json, true );
		if ( ! is_array( $decoded ) || ! is_array( $decoded['fields'] ?? null ) ) {
			return array();
		}
		$fields = array();
		$this->collect( $decoded['fields'], $fields );
		return $fields;
	}

	/**
	 * Walks the form's elements (containers hold columns of elements) and keeps the ones that can be mapped.
	 *
	 * @param array<mixed>                                                                $elements The decoded elements.
	 * @param array<int, array{name: string, label: string, type: string, consent: bool}> $fields   The result, added to.
	 * @param int                                                                         $depth    How deep we are; stops runaway nesting.
	 */
	private function collect( array $elements, array &$fields, int $depth = 0 ): void {
		if ( $depth > 5 ) {
			return;
		}
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}
			$type = (string) ( $element['element'] ?? '' );
			if ( 'container' === $type ) {
				foreach ( (array) ( $element['columns'] ?? array() ) as $column ) {
					if ( is_array( $column ) && is_array( $column['fields'] ?? null ) ) {
						$this->collect( $column['fields'], $fields, $depth + 1 );
					}
				}
				continue;
			}
			$name = $element['attributes']['name'] ?? '';
			if ( ! is_string( $name ) || '' === $name || '' === $type
				|| in_array( $type, self::SENSITIVE, true ) || in_array( $type, self::LAYOUT, true ) ) {
				continue;
			}
			$label    = $element['settings']['label'] ?? '';
			$fields[] = array(
				'name'    => $name,
				'label'   => is_string( $label ) && '' !== trim( $label ) ? trim( $label ) : $name,
				'type'    => $type,
				'consent' => in_array( $type, self::CONSENT, true ),
			);
		}
	}

	/**
	 * Hands each finished submission to the handler.
	 *
	 * @param callable $handler Receives ( source, form id, reader ).
	 */
	public function listen( callable $handler ): void {
		if ( ! $this->is_supported() ) {
			return;
		}
		add_action(
			'fluentform/submission_inserted',
			function ( $submission_id, $form_data, $form ) use ( $handler ): void {
				// Fluent Forms stores spam and may still fire this hook: spam never reaches the CRM.
				if ( $this->is_spam( (int) $submission_id ) || ! is_object( $form ) ) {
					return;
				}
				$data   = is_array( $form_data ) ? $form_data : array();
				$reader = static function ( string $name ) use ( $data ) {
					$value = $data[ $name ] ?? null;
					if ( is_array( $value ) && array_intersect( self::NAME_PARTS, array_keys( $value ) ) ) {
						$parts = array();
						foreach ( self::NAME_PARTS as $part ) {
							$text = $value[ $part ] ?? '';
							if ( is_string( $text ) && '' !== trim( $text ) ) {
								$parts[] = trim( $text );
							}
						}
						return implode( ' ', $parts );
					}
					return $value;
				};
				$handler( 'fluentforms', (int) ( $form->id ?? 0 ), $reader );
			},
			10,
			3
		);
	}

	/**
	 * Whether Fluent Forms stored the submission as spam.
	 *
	 * @param int $submission_id The submission's id.
	 */
	private function is_spam( int $submission_id ): bool {
		global $wpdb;
		$table  = $wpdb->prefix . 'fluentform_submissions';
		$status = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare( "SELECT status FROM {$table} WHERE id = %d", $submission_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
		return 'spam' === $status;
	}
}
