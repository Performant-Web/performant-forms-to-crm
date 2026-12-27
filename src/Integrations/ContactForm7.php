<?php
/**
 * The Contact Form 7 integration.
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Integrations;

/**
 * Contact Form 7: which forms exist, which fields can be mapped, and its finished submissions.
 * The hooks and calls used are confirmed in src/Integrations/README.md.
 */
final class ContactForm7 implements Integration {

	/**
	 * Field types that are never offered: files, the submit button, captchas and the quiz anti-spam question.
	 */
	private const LEFT_OUT = array( 'file', 'submit', 'captchac', 'captchar', 'quiz' );

	/**
	 * Field types that can carry the visitor's consent.
	 */
	private const CONSENT = array( 'acceptance', 'checkbox' );

	/**
	 * The most forms listed.
	 */
	private const MAX_FORMS = 500;

	/**
	 * The short name stored with an entry.
	 */
	public function source(): string {
		return 'cf7';
	}

	/**
	 * The plugin's name for people.
	 */
	public function label(): string {
		return 'Contact Form 7';
	}

	/**
	 * Whether Contact Form 7 is loaded.
	 */
	public function is_active(): bool {
		return defined( 'WPCF7_VERSION' );
	}

	/**
	 * Whether every class and method used exists in the installed version.
	 */
	public function is_supported(): bool {
		if ( ! $this->is_active() ) {
			return false;
		}
		$needed = array(
			'WPCF7_ContactForm' => array( 'find', 'get_instance', 'scan_form_tags' ),
			'WPCF7_Submission'  => array( 'get_instance', 'get_posted_data' ),
		);
		foreach ( $needed as $class => $methods ) {
			if ( ! class_exists( $class ) ) {
				return false;
			}
			foreach ( $methods as $method ) {
				if ( ! method_exists( $class, $method ) ) {
					return false;
				}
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
		$forms = array();
		foreach ( \WPCF7_ContactForm::find(
			array(
				'orderby'        => 'title',
				'order'          => 'ASC',
				'posts_per_page' => self::MAX_FORMS,
				// No pagination, so no FOUND_ROWS(). The meta cache stays: CF7 builds each form from its meta.
				'no_found_rows'  => true,
			)
		) as $form ) {
			$forms[] = array(
				'id'    => (int) $form->id(),
				'title' => (string) $form->title(),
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
		if ( ! $this->is_supported() ) {
			return null;
		}
		$form = \WPCF7_ContactForm::get_instance( $form_id );
		if ( ! $form ) {
			return null;
		}
		$fields = array();
		foreach ( $form->scan_form_tags() as $tag ) {
			$name = (string) $tag->name;
			$type = (string) $tag->basetype;
			if ( '' === $name || in_array( $type, self::LEFT_OUT, true ) ) {
				continue;
			}
			$fields[] = array(
				'name'    => $name,
				'label'   => $name,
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
		// Both fire only after the plugin accepted the submission (not invalid, spam, unaccepted or aborted).
		$on_finished = static function ( $form ) use ( $handler ): void {
			$reader = static function ( string $name ) {
				$submission = \WPCF7_Submission::get_instance();
				return $submission ? $submission->get_posted_data( $name ) : null;
			};
			$handler( 'cf7', (int) $form->id(), $reader );
		};
		add_action( 'wpcf7_mail_sent', $on_finished );
		add_action( 'wpcf7_mail_failed', $on_finished );
	}
}
