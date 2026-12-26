<?php
/**
 * The Formidable Forms integration.
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Integrations;

/**
 * Formidable Forms (Lite and Pro): which forms exist, which fields can be mapped, and its finished submissions.
 * The hooks and calls used are confirmed in src/Integrations/README.md.
 */
final class FormidableForms implements Integration {

	/**
	 * Field types that are never offered: files, passwords, payment and card fields, captchas, the submit button,
	 * and layout-only types that carry no value.
	 */
	private const LEFT_OUT = array(
		'file',
		'password',
		'credit_card',
		'product',
		'quantity',
		'total',
		'stripe',
		'paypal',
		'captcha',
		'submit',
		'html',
		'divider',
		'end_divider',
		'break',
		'form',
		'summary',
		'signature',
		'user_id',
	);

	/**
	 * Field types that can carry the visitor's consent.
	 */
	private const CONSENT = array( 'checkbox', 'gdpr' );

	/**
	 * The parts of a multi-part value (a name or an address), in the order they are joined.
	 */
	private const PARTS = array( 'prefix', 'first', 'middle', 'last', 'suffix' );

	/**
	 * The entry status Formidable Forms gives a submitted, complete entry (drafts and spam have others).
	 */
	private const SUBMITTED = 0;

	/**
	 * Every method of the plugin this class calls, checked before anything is listened to.
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private const CALLS = array(
		array( 'FrmForm', 'get_published_form_names' ),
		array( 'FrmForm', 'getOne' ),
		array( 'FrmField', 'get_all_for_form' ),
		array( 'FrmEntry', 'getOne' ),
	);

	/**
	 * The most forms listed.
	 */
	private const MAX_FORMS = 500;

	/**
	 * The short name stored with an entry.
	 */
	public function source(): string {
		return 'formidable';
	}

	/**
	 * The plugin's name for people.
	 */
	public function label(): string {
		return 'Formidable Forms';
	}

	/**
	 * Whether Formidable Forms is loaded (it defines no version constant; its loader function is the sign).
	 */
	public function is_active(): bool {
		return function_exists( 'load_formidable_forms' );
	}

	/**
	 * Whether every class and method used exists in the installed version.
	 */
	public function is_supported(): bool {
		if ( ! $this->is_active() ) {
			return false;
		}
		foreach ( self::CALLS as $call ) {
			if ( ! is_callable( $call ) ) { // @phpstan-ignore function.alreadyNarrowedType (the stubs make it true; a real install may lack a method)
				return false;
			}
		}
		return true;
	}

	/**
	 * The forms, ordered by title.
	 */
	public function forms(): array {
		if ( ! $this->is_supported() ) {
			return array();
		}
		$rows = \FrmForm::get_published_form_names( array(), array( 'limit' => self::MAX_FORMS ) );
		$list = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$list[] = array(
				'id'    => (int) $row->id,
				'title' => (string) $row->name,
			);
		}
		return $list;
	}

	/**
	 * One form's fields that can be mapped, in the form's order; null when the form doesn't exist.
	 *
	 * @param int $form_id The form's id.
	 */
	public function fields( int $form_id ): ?array {
		if ( ! $this->is_supported() ) {
			return null;
		}
		$form = \FrmForm::getOne( $form_id );
		if ( ! is_object( $form ) || ! empty( $form->is_template ) ) {
			return null;
		}
		$fields = array();
		foreach ( (array) \FrmField::get_all_for_form( $form_id ) as $field ) {
			$type = (string) ( $field->type ?? '' );
			$id   = (string) ( $field->id ?? '' );
			if ( '' === $id || in_array( $type, self::LEFT_OUT, true ) ) {
				continue;
			}
			$label    = trim( (string) ( $field->name ?? '' ) );
			$fields[] = array(
				'name'    => $id,
				'label'   => '' === $label ? $id : $label,
				'type'    => $type,
				'consent' => in_array( $type, self::CONSENT, true ),
			);
		}
		return $fields;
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
		// Fires for every stored entry, drafts and spam included, so the entry's own status decides.
		add_action(
			'frm_after_create_entry',
			static function ( $entry_id, $form_id, $args = array() ) use ( $handler ): void {
				if ( ! empty( $args['is_child'] ) ) {
					return;
				}
				$entry = \FrmEntry::getOne( (int) $entry_id, true );
				if ( ! is_object( $entry ) || self::SUBMITTED !== (int) ( $entry->is_draft ?? -1 ) ) {
					return;
				}
				$metas  = is_array( $entry->metas ?? null ) ? $entry->metas : array();
				$reader = static function ( string $name ) use ( $metas ) {
					$value = $metas[ (int) $name ] ?? null;
					if ( is_array( $value ) && array_intersect( self::PARTS, array_keys( $value ) ) ) {
						$parts = array();
						foreach ( self::PARTS as $part ) {
							$text = $value[ $part ] ?? '';
							if ( is_string( $text ) && '' !== trim( $text ) ) {
								$parts[] = trim( $text );
							}
						}
						return implode( ' ', $parts );
					}
					return $value;
				};
				$handler( 'formidable', (int) $form_id, $reader );
			},
			10,
			3
		);
	}
}
