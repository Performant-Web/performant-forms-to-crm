<?php
/**
 * The forms registry and the Contact Form 7 integration.
 *
 * @package Performant\FormsToCrm
 */

use Performant\FormsToCrm\Forms;

/**
 * Checks which forms and fields are offered and that finished submissions reach the handler.
 */
class FormsTest extends WP_UnitTestCase {

	/**
	 * Calls the handler received.
	 *
	 * @var array
	 */
	private array $calls = array();

	/**
	 * The last feedback response.
	 *
	 * @var mixed
	 */
	private $response;

	/**
	 * Skip without Contact Form 7; forget our listeners afterwards.
	 */
	public function set_up(): void {
		parent::set_up();
		if ( ! defined( 'WPCF7_VERSION' ) ) {
			$this->markTestSkipped( 'Contact Form 7 is not active.' );
		}
		$this->calls = array();
		$this->reset_submission();
		// A test request has no browser nonce or disk access: skip the spam check and write directly.
		add_filter( 'wpcf7_skip_spam_check', '__return_true' );
		add_filter(
			'filesystem_method',
			static function () {
				return 'direct';
			}
		);
	}

	/**
	 * Contact Form 7 keeps one submission per request; start each test without one.
	 */
	public function tear_down(): void {
		$this->reset_submission();
		parent::tear_down();
	}

	/**
	 * Clear Contact Form 7's submission singleton.
	 */
	private function reset_submission(): void {
		$property = new ReflectionProperty( 'WPCF7_Submission', 'instance' );
		$property->setAccessible( true );
		$property->setValue( null, null );
	}

	/**
	 * Create a form.
	 *
	 * @param string $title Title.
	 * @param string $body  Form template.
	 */
	private function make_form( string $title, string $body ): int {
		$form = WPCF7_ContactForm::get_template();
		$form->set_title( $title );
		$form->set_properties( array( 'form' => $body ) );
		return $form->save();
	}

	/**
	 * Names of a form's fields.
	 *
	 * @param int $id Form id.
	 */
	private function names( int $id ): array {
		return wp_list_pluck( Forms::get( 'cf7' )->fields( $id ), 'name' );
	}

	/**
	 * Submit through Contact Form 7's own REST route.
	 *
	 * @param int   $id   Form id.
	 * @param array $post Posted values.
	 */
	private function submit( int $id, array $post ): void {
		$_POST   = array_merge( array( '_wpcf7_unit_tag' => 'wpcf7-f' . $id . '-o1' ), $post ); // phpcs:ignore WordPress.Security.NonceVerification
		$request = new WP_REST_Request( 'POST', "/contact-form-7/v1/contact-forms/{$id}/feedback" );
		$request->set_header( 'content-type', 'multipart/form-data' );
		$request->set_body_params( array_merge( array( '_wpcf7_unit_tag' => 'wpcf7-f' . $id . '-o1' ), $post ) );
		$this->response = rest_do_request( $request )->get_data();
	}

	/**
	 * Listen with a recording handler.
	 */
	private function listen(): void {
		Forms::listen(
			function ( $source, $form_id, $reader ) {
				$this->calls[] = array( $source, $form_id, $reader );
			}
		);
	}

	public function test_default_template_lists_its_four_fields(): void {
		$id = WPCF7_ContactForm::get_template()->save();
		$this->assertSame( array( 'your-name', 'your-email', 'your-subject', 'your-message' ), $this->names( $id ) );
	}

	public function test_files_captchas_and_quiz_are_not_offered(): void {
		$id = $this->make_form( 'Odd', '[text* a] [file upload] [captchar cap] [quiz q "1+1=?|2"] [submit "Go"]' );
		$this->assertSame( array( 'a' ), $this->names( $id ) );
	}

	public function test_acceptance_and_checkbox_are_consent(): void {
		$id     = $this->make_form( 'Consent', '[acceptance terms] [checkbox opts "a" "b"] [text t]' );
		$fields = Forms::get( 'cf7' )->fields( $id );
		$this->assertSame( array( true, true, false ), wp_list_pluck( $fields, 'consent' ) );
	}

	public function test_missing_form_is_null_and_forms_are_ordered_by_title(): void {
		$this->assertNull( Forms::get( 'cf7' )->fields( 999999 ) );
		$this->make_form( 'Zeta', '[text a]' );
		$this->make_form( 'Alpha', '[text a]' );
		$titles = wp_list_pluck( Forms::get( 'cf7' )->forms(), 'title' );
		$this->assertSame( array( 'Alpha', 'Zeta' ), array_values( array_intersect( $titles, array( 'Alpha', 'Zeta' ) ) ) );
	}

	public function test_registry_holds_only_the_active_plugins(): void {
		$expected = array( 'cf7' );
		if ( defined( 'FLUENTFORM_VERSION' ) ) {
			$expected[] = 'fluentforms';
		}
		if ( function_exists( 'load_formidable_forms' ) ) {
			$expected[] = 'formidable';
		}
		if ( defined( 'Ninja_Forms::VERSION' ) ) {
			$expected[] = 'ninjaforms';
		}
		if ( defined( 'WPFORMS_VERSION' ) ) {
			$expected[] = 'wpforms';
		}
		$this->assertSame( $expected, array_keys( Forms::all() ) );
	}

	public function test_handler_called_once_when_mail_sent(): void {
		add_filter( 'pre_wp_mail', '__return_true' );
		$id = $this->make_form( 'Sent', '[text* your-name] [submit]' );
		$this->listen();
		$this->submit( $id, array( 'your-name' => 'Ada' ) );
		$this->assertCount( 1, $this->calls, wp_json_encode( $this->response ) );
		$this->assertSame( 'cf7', $this->calls[0][0] );
		$this->assertSame( $id, $this->calls[0][1] );
	}

	public function test_handler_called_once_when_mail_fails(): void {
		add_filter( 'pre_wp_mail', '__return_false' );
		$id = $this->make_form( 'Failed', '[text* your-name] [submit]' );
		$this->listen();
		$this->submit( $id, array( 'your-name' => 'Ada' ) );
		$this->assertCount( 1, $this->calls );
	}

	public function test_handler_not_called_when_required_field_missing(): void {
		add_filter( 'pre_wp_mail', '__return_true' );
		$id = $this->make_form( 'Invalid', '[text* your-name] [submit]' );
		$this->listen();
		$this->submit( $id, array() );
		$this->assertCount( 0, $this->calls );
	}
}
