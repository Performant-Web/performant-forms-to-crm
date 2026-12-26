<?php
/**
 * The Ninja Forms integration.
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Integrations;

/**
 * Ninja Forms: which forms exist, which fields can be mapped, and its finished submissions.
 * The hooks and calls used are confirmed in src/Integrations/README.md.
 */
class NinjaForms implements Integration {

	/**
	 * Field types that are never offered: files, passwords, payment and card fields, captchas, submit buttons,
	 * and layout-only types that carry no value.
	 */
	private const LEFT_OUT = array(
		'file_upload',
		'password',
		'passwordconfirm',
		'creditcard',
		'creditcardcvc',
		'creditcardexpiration',
		'creditcardfullname',
		'creditcardnumber',
		'creditcardzip',
		'product',
		'quantity',
		'shipping',
		'total',
		'listmodifier',
		'recaptcha',
		'recaptcha_v3',
		'hcaptcha',
		'turnstile',
		'spam',
		'submit',
		'timedsubmit',
		'button',
		'html',
		'hr',
		'note',
		'signature',
		'repeater',
		'unknown',
	);

	/**
	 * Field types that can carry the visitor's consent.
	 */
	private const CONSENT = array( 'checkbox', 'terms' );

	/**
	 * Every method of the plugin this class calls (besides the Ninja_Forms() function), checked before anything is listened to.
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	protected const CALLS = array(
		array( 'NF_Abstracts_ModelFactory', 'get_fields' ),
		array( 'NF_Abstracts_ModelFactory', 'get' ),
		array( 'NF_Abstracts_Model', 'get_id' ),
		array( 'NF_Abstracts_Model', 'get_settings' ),
	);

	/**
	 * The most forms listed.
	 */
	private const MAX_FORMS = 500;

	/**
	 * The short name stored with an entry.
	 */
	public function source(): string {
		return 'ninjaforms';
	}

	/**
	 * The plugin's name for people.
	 */
	public function label(): string {
		return 'Ninja Forms';
	}

	/**
	 * Whether Ninja Forms is loaded.
	 */
	public function is_active(): bool {
		return defined( 'Ninja_Forms::VERSION' );
	}

	/**
	 * Whether every function, class and method used exists in the installed version.
	 */
	public function is_supported(): bool {
		if ( ! $this->is_active() || ! function_exists( 'Ninja_Forms' ) ) {
			return false;
		}
		foreach ( static::CALLS as $call ) {
			if ( ! method_exists( $call[0], $call[1] ) ) {
				return false;
			}
		}
		return true;
	}

	/*
	 * Settings are read with get_settings(), never get_setting(): Ninja Forms' get_setting() returns every
	 * setting when the one asked for is unset.
	 */

	/**
	 * The forms, ordered by title. Ninja Forms has no draft forms: every stored form can be shown.
	 */
	public function forms(): array {
		global $wpdb;
		if ( ! $this->is_supported() ) {
			return array();
		}
		// Its own table, as Ninja Forms' get_form_list() reads it: get_forms() loads every form's settings, one form at a time.
		$table = $wpdb->prefix . 'nf3_forms';
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT id, title FROM {$table} ORDER BY title ASC, id ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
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
	 * One form's fields that can be mapped, in the form's order; null when the form doesn't exist.
	 *
	 * @param int $form_id The form's id.
	 */
	public function fields( int $form_id ): ?array {
		if ( ! $this->is_supported() || $form_id <= 0 ) {
			return null;
		}
		$form = (array) \Ninja_Forms()->form( $form_id )->get()->get_settings();
		if ( '' === (string) ( $form['title'] ?? '' ) ) {
			return null;
		}
		$rows = array();
		foreach ( (array) \Ninja_Forms()->form( $form_id )->get_fields() as $field ) {
			$settings = (array) $field->get_settings();
			$type     = (string) ( $settings['type'] ?? '' );
			$id       = (string) $field->get_id();
			if ( '' === $id || in_array( $type, self::LEFT_OUT, true ) ) {
				continue;
			}
			$label  = trim( (string) ( $settings['label'] ?? '' ) );
			$rows[] = array(
				'order' => (int) ( $settings['order'] ?? 0 ),
				'field' => array(
					'name'    => $id,
					'label'   => '' === $label ? $id : $label,
					'type'    => $type,
					'consent' => in_array( $type, self::CONSENT, true ),
				),
			);
		}
		// Ninja Forms keeps each field's position in its "order" setting; usort is stable in PHP 8.
		usort( $rows, static fn( array $a, array $b ): int => $a['order'] <=> $b['order'] );
		return array_column( $rows, 'field' );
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
		// Fires only after every field validated and every action ran without an error or a halt (spam included).
		add_action(
			'ninja_forms_after_submission',
			static function ( $data ) use ( $handler ): void {
				if ( ! is_array( $data ) || ! empty( $data['errors'] ) || ! empty( $data['settings']['is_preview'] ) ) {
					return;
				}
				$values = array();
				foreach ( is_array( $data['fields'] ?? null ) ? $data['fields'] : array() as $id => $field ) {
					if ( is_array( $field ) && array_key_exists( 'value', $field ) ) {
						$values[ (string) $id ] = $field['value'];
					}
				}
				$reader = static fn( string $name ) => $values[ $name ] ?? null;
				$handler( 'ninjaforms', (int) ( $data['form_id'] ?? 0 ), $reader );
			}
		);
	}
}
