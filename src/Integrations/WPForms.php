<?php
/**
 * The WPForms integration.
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Integrations;

/**
 * WPForms (Lite included): which forms exist, which fields can be mapped, and its finished submissions.
 * The hooks and calls used are confirmed in src/Integrations/README.md.
 */
final class WPForms implements Integration {

	/**
	 * The post type WPForms stores its forms in.
	 */
	private const POST_TYPE = 'wpforms';

	/**
	 * Field types that are never offered: files and camera shots, passwords, payment and card fields, captchas,
	 * signatures (an image), and layout-only types that carry no value.
	 */
	private const LEFT_OUT = array(
		'file-upload',
		'camera',
		'signature',
		'password',
		'payment-single',
		'payment-multiple',
		'payment-checkbox',
		'payment-select',
		'payment-total',
		'payment-coupon',
		'credit-card',
		'stripe-credit-card',
		'paypal-commerce',
		'square',
		'authorize_net',
		'captcha',
		'divider',
		'html',
		'content',
		'pagebreak',
		'entry-preview',
		'layout',
		'repeater',
		'internal-information',
	);

	/**
	 * Field types that can carry the visitor's consent.
	 */
	private const CONSENT = array( 'checkbox', 'gdpr-checkbox' );

	/**
	 * The most forms listed.
	 */
	private const MAX_FORMS = 500;

	/**
	 * The short name stored with an entry.
	 */
	public function source(): string {
		return 'wpforms';
	}

	/**
	 * The plugin's name for people.
	 */
	public function label(): string {
		return 'WPForms';
	}

	/**
	 * Whether WPForms is loaded.
	 */
	public function is_active(): bool {
		return defined( 'WPFORMS_VERSION' );
	}

	/**
	 * Whether every function used exists in the installed version.
	 */
	public function is_supported(): bool {
		return $this->is_active() && function_exists( 'wpforms_decode' );
	}

	/**
	 * The forms, ordered by title.
	 */
	public function forms(): array {
		if ( ! $this->is_supported() ) {
			return array();
		}
		$forms = array();
		foreach ( get_posts(
			array(
				'post_type'              => self::POST_TYPE,
				'post_status'            => 'publish',
				'orderby'                => 'title',
				'order'                  => 'ASC',
				'posts_per_page'         => self::MAX_FORMS,
				// Only the id and title are read: no meta or term cache to prime.
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		) as $post ) {
			$forms[] = array(
				'id'    => (int) $post->ID,
				'title' => (string) $post->post_title,
			);
		}
		return $forms;
	}

	/**
	 * One form's fields that can be mapped, in the form's order; null when the form doesn't exist.
	 * A form whose content can't be decoded has none.
	 *
	 * @param int $form_id The form's id.
	 */
	public function fields( int $form_id ): ?array {
		if ( ! $this->is_supported() ) {
			return null;
		}
		$post = get_post( $form_id );
		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return null;
		}
		$data   = wpforms_decode( $post->post_content );
		$fields = array();
		if ( ! is_array( $data ) || ! is_array( $data['fields'] ?? null ) ) {
			return $fields;
		}
		foreach ( $data['fields'] as $field ) {
			$type = is_array( $field ) ? (string) ( $field['type'] ?? '' ) : '';
			$id   = is_array( $field ) ? (string) ( $field['id'] ?? '' ) : '';
			if ( '' === $id || in_array( $type, self::LEFT_OUT, true ) ) {
				continue;
			}
			$label    = trim( (string) ( $field['label'] ?? '' ) );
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
		// Fires only after WPForms accepted the submission; one marked as spam never reaches it.
		add_action(
			'wpforms_process_complete',
			static function ( $fields, $entry, $form_data, $entry_id ) use ( $handler ): void {  // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- The hook passes four.
				$fields = is_array( $fields ) ? $fields : array();
				$reader = static function ( string $name ) use ( $fields ) {
					return $fields[ (int) $name ]['value'] ?? null;
				};
				$handler( 'wpforms', (int) ( is_array( $form_data ) ? ( $form_data['id'] ?? 0 ) : 0 ), $reader );
			},
			10,
			4
		);
	}
}
