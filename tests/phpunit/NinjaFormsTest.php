<?php
/**
 * The Ninja Forms integration.
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Tests;

use Performant\FormsToCrm\Admin\FormsTab;
use Performant\FormsToCrm\Entries;
use Performant\FormsToCrm\Forms;
use Performant\FormsToCrm\Integrations\NinjaForms;
use Performant\FormsToCrm\Lifecycle;
use Performant\FormsToCrm\Tests\Support\RealTables;
use WP_UnitTestCase;

require_once __DIR__ . '/Support/RealTables.php';

/**
 * Lists forms and fields and listens for finished submissions, sent through Ninja Forms' own submission controller.
 */
class NinjaFormsTest extends WP_UnitTestCase {

	use RealTables;

	/**
	 * Whether this test created our real tables; those commit, so tear_down() must drop their rows.
	 *
	 * @var bool
	 */
	private bool $real_tables = false;

	/**
	 * Calls the handler received.
	 *
	 * @var array
	 */
	private array $calls = array();

	public function set_up() {
		parent::set_up();
		if ( ! defined( 'Ninja_Forms::VERSION' ) || ! class_exists( 'NF_AJAX_Controllers_Submission' ) ) {
			$this->markTestSkipped( 'Ninja Forms is not active.' );
		}
		$this->calls = array();
	}

	public function tear_down() {
		unset( $_POST['formData'], $_POST['security'], $_REQUEST['security'], $_POST['nf-field-hp'] );
		if ( $this->real_tables ) {
			Entries::delete_all();
			$this->remove_our_options();
		}
		parent::tear_down();
	}

	/**
	 * Use our real tables, connect the HubSpot lab and map one form: field 0 is the email, field 1 the name.
	 *
	 * @param int   $form_id The form.
	 * @param int[] $fields  Its field ids.
	 */
	private function connect_and_map( int $form_id, array $fields ): void {
		$this->real_tables = true;
		$this->use_real_tables();
		delete_option( 'perfcrm_db_version' );
		Lifecycle::ensure_installed();
		Entries::delete_all();
		perfcrm_lab_reset();
		update_option( 'perfcrm_token', 'test-token-xxxxxxxxxxxxxxxxxxxx', false );
		update_option(
			'perfcrm_connection',
			array(
				'crm'   => 'hubspot',
				'state' => 'connected',
			),
			false
		);
		update_option(
			'perfcrm_mappings',
			array(
				'ninjaforms:' . $form_id => array(
					'crm'           => 'hubspot',
					'source'        => 'ninjaforms',
					'form_id'       => $form_id,
					'on'            => true,
					'email_field'   => (string) $fields[0],
					'consent_field' => null,
					'existing'      => 'keep',
					'pairs'         => array(
						array(
							'crm_field'  => 'perfcrm:fullname',
							'form_field' => (string) $fields[1],
						),
					),
				),
			),
			false
		);
	}

	/**
	 * Every row of our table, oldest first.
	 *
	 * @return array<int, array<string, string|null>>
	 */
	private function rows(): array {
		global $wpdb;
		return $wpdb->get_results( 'SELECT * FROM ' . Entries::table() . ' ORDER BY id', ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Our queries during one submission: callers in our namespace, the job runner's left out (SPEC §10).
	 *
	 * @param callable $submit Makes the submission.
	 */
	private function our_queries( callable $submit ): int {
		global $wpdb;
		if ( ! defined( 'SAVEQUERIES' ) ) {
			define( 'SAVEQUERIES', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own constant.
		}
		if ( ! SAVEQUERIES ) {
			$this->markTestSkipped( 'SAVEQUERIES is defined false.' );
		}
		wp_cache_flush();
		$wpdb->queries = array();
		$submit();
		$ours = array_filter(
			$wpdb->queries,
			static fn( $query ) => 1 === preg_match( '/Performant\\\\FormsToCrm\\\\(?!Tests\\\\)/', (string) $query[2] ) && ! str_contains( (string) $query[2], 'Performant\\FormsToCrm\\Core\\Jobs' )
		);
		return count( $ours );
	}

	/**
	 * Create a form with fields (label => type, or label => [ type, required ]) and, optionally, its save and success message actions.
	 *
	 * @param string $title   Title.
	 * @param array  $types   Fields.
	 * @param bool   $actions Whether to add the save and success message actions.
	 * @return array{0: int, 1: int[]} The form id and its field ids.
	 */
	private function make_form( string $title, array $types, bool $actions = false ): array {
		$form = \Ninja_Forms()->form()->get();
		$form->update_setting( 'title', $title );
		$form->save();
		$form_id = (int) $form->get_id();
		$ids     = array();
		$order   = 0;
		foreach ( $types as $label => $type ) {
			$type  = (array) $type;
			$field = \Ninja_Forms()->form( $form_id )->field()->get();
			$field->update_settings(
				array(
					'type'     => $type[0],
					'label'    => (string) $label,
					'key'      => sanitize_key( (string) $label ) . '_' . $form_id,
					'order'    => ++$order,
					'required' => ! empty( $type[1] ) ? 1 : 0,
				)
			);
			$field->save();
			$ids[] = (int) $field->get_id();
		}
		if ( $actions ) {
			$this->add_action(
				$form_id,
				array(
					'type'               => 'save',
					'set_subs_to_expire' => 0,
					'subs_expire_time'   => 90,
					'fields-save-toggle' => 'save_all',
				)
			);
			$this->add_action(
				$form_id,
				array(
					'type'        => 'successmessage',
					'success_msg' => 'Thanks, we got it.',
				)
			);
		}
		return array( $form_id, $ids );
	}

	/**
	 * Add one active action to a form.
	 *
	 * @param int   $form_id  The form.
	 * @param array $settings The action's settings.
	 */
	private function add_action( int $form_id, array $settings ): void {
		$action = \Ninja_Forms()->form( $form_id )->action()->get();
		$action->update_settings( array_merge( array( 'active' => 1 ), $settings ) );
		$action->save();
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

	/**
	 * Submit a form through Ninja Forms' own submission controller, as its front end does.
	 *
	 * @param int   $form_id  The form.
	 * @param array $values   Field id => value.
	 * @param bool  $honeypot Whether the hidden honeypot box is filled, as a spam bot does.
	 * @return array The controller's JSON answer.
	 */
	private function submit( int $form_id, array $values, bool $honeypot = false ): array {
		$fields = array();
		foreach ( $values as $id => $value ) {
			$fields[ $id ] = array(
				'id'    => $id,
				'value' => $value,
			);
		}
		$_POST['formData'] = wp_json_encode(
			array(
				'id'       => (string) $form_id,
				'fields'   => $fields,
				'settings' => array(),
				'extra'    => array(),
			)
		);

		$nonce                = wp_create_nonce( 'ninja_forms_display_nonce' );
		$_POST['security']    = $nonce;
		$_REQUEST['security'] = $nonce;
		if ( $honeypot ) {
			$_POST['nf-field-hp'] = 'filled';
		} else {
			unset( $_POST['nf-field-hp'] );
		}
		// The controller sends a JSON header; a test run has already sent its output, so only that warning is ignored.
		set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
			static fn( int $errno, string $message ): bool => str_contains( $message, 'Cannot modify header information' ),
			E_WARNING
		);
		ob_start();
		try {
			( new \NF_AJAX_Controllers_Submission() )->submit();
		} catch ( \WPDieException $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- the controller always ends with wp_die().
		} finally {
			restore_error_handler();
		}
		$answer = json_decode( (string) ob_get_clean(), true );
		return is_array( $answer ) ? $answer : array();
	}

	public function test_registry_holds_ninja_forms(): void {
		$this->assertArrayHasKey( 'ninjaforms', Forms::all() );
		$this->assertSame( 'Ninja Forms', Forms::get( 'ninjaforms' )->label() );
		$this->assertSame( 'ninjaforms', Forms::get( 'ninjaforms' )->source() );
	}

	public function test_every_call_used_exists_in_the_installed_version(): void {
		$this->assertTrue( Forms::get( 'ninjaforms' )->is_supported() );
	}

	public function test_fixture_form_lists_its_fields_in_order_without_file_or_password(): void {
		$ids    = require dirname( __DIR__ ) . '/fixtures/forms-to-crm.php';
		$fields = Forms::get( 'ninjaforms' )->fields( $ids['ninjaforms'] );
		$this->assertSame( array( 'Name', 'Email', 'Phone', 'Message', 'Country', 'Date', 'I agree to be contacted.' ), wp_list_pluck( $fields, 'label' ) );
		$this->assertSame( array( false, false, false, false, false, false, true ), wp_list_pluck( $fields, 'consent' ) );
		$this->assertNotContains( 'file_upload', wp_list_pluck( $fields, 'type' ) );
		$this->assertNotContains( 'password', wp_list_pluck( $fields, 'type' ) );
	}

	public function test_fields_without_files_passwords_captchas_payment_and_submit(): void {
		list( $id, $fields ) = $this->make_form(
			'Contact',
			array(
				'Name'    => 'textbox',
				'Email'   => 'email',
				'Upload'  => 'file_upload',
				'Secret'  => 'password',
				'Card'    => 'creditcardnumber',
				'Robot'   => 'recaptcha',
				'Message' => 'textarea',
				'Source'  => 'hidden',
				'Agree'   => 'terms',
				'Line'    => 'hr',
				'Send'    => 'submit',
			)
		);

		$list = Forms::get( 'ninjaforms' )->fields( $id );
		$this->assertSame( array_map( 'strval', array( $fields[0], $fields[1], $fields[6], $fields[7], $fields[8] ) ), wp_list_pluck( $list, 'name' ) );
		$this->assertSame( array( 'Name', 'Email', 'Message', 'Source', 'Agree' ), wp_list_pluck( $list, 'label' ) );
		$this->assertSame( array( false, false, false, false, true ), wp_list_pluck( $list, 'consent' ) );
	}

	public function test_missing_form_is_null_and_forms_are_ordered_by_title(): void {
		$this->assertNull( Forms::get( 'ninjaforms' )->fields( 999999 ) );
		$this->make_form( 'Zeta', array() );
		$this->make_form( 'Alpha', array() );
		$titles = wp_list_pluck( Forms::get( 'ninjaforms' )->forms(), 'title' );
		$this->assertSame( array( 'Alpha', 'Zeta' ), array_values( array_intersect( $titles, array( 'Alpha', 'Zeta' ) ) ) );
	}

	public function test_a_finished_submission_reaches_the_handler_once_with_values(): void {
		list( $id, $fields ) = $this->make_form(
			'Contact',
			array(
				'Name'  => 'textbox',
				'Email' => 'email',
			)
		);
		$this->listen();
		$this->submit(
			$id,
			array(
				$fields[0] => 'Ada',
				$fields[1] => 'ada@example.com',
			)
		);
		$this->assertCount( 1, $this->calls );
		$this->assertSame( 'ninjaforms', $this->calls[0][0] );
		$this->assertSame( $id, $this->calls[0][1] );
		$this->assertSame( 'ada@example.com', ( $this->calls[0][2] )( (string) $fields[1] ) );
		$this->assertNull( ( $this->calls[0][2] )( '999999' ) );
	}

	public function test_a_mapped_submission_makes_one_queued_row_and_no_request(): void {
		list( $id, $fields ) = $this->make_form(
			'Contact',
			array(
				'Email' => 'email',
				'Name'  => 'textbox',
			)
		);
		$this->connect_and_map( $id, $fields );
		$this->submit(
			$id,
			array(
				$fields[0] => 'ada@example.com',
				$fields[1] => 'Ada Lovelace',
			)
		);
		$rows = $this->rows();
		$this->assertCount( 1, $rows );
		$this->assertSame( 'queued', $rows[0]['status'] );
		$this->assertSame( 'ninjaforms', $rows[0]['source'] );
		$this->assertSame( '{"' . $fields[1] . '":"Ada Lovelace"}', $rows[0]['payload'] );
		$this->assertSame( array(), perfcrm_lab_requests() );
	}

	public function test_invalid_and_spam_submissions_make_no_row(): void {
		list( $id, $fields ) = $this->make_form(
			'Contact',
			array(
				'Email' => array( 'email', true ),
				'Name'  => 'textbox',
			)
		);
		$this->connect_and_map( $id, $fields );

		$invalid = $this->submit( $id, array( $fields[1] => 'No email' ) );
		$this->assertNotEmpty( $invalid['errors']['fields'] ?? array(), 'Ninja Forms refuses a required field left empty.' );
		$spam = $this->submit( $id, array( $fields[0] => 'bot@example.com' ), true );
		$this->assertNotEmpty( $spam['errors']['form'] ?? array(), 'Ninja Forms refuses a filled honeypot as spam.' );
		$this->assertCount( 0, $this->rows() );

		$this->submit( $id, array( $fields[0] => 'c@example.com' ) );
		$this->assertCount( 1, $this->rows(), 'The same setup does queue a valid submission, so the zero above is not an empty setup.' );
	}

	public function test_a_version_without_a_call_is_not_supported_and_cf7_still_lists(): void {
		$missing = new class() extends NinjaForms {
			protected const CALLS = array(
				array( 'NF_Abstracts_ModelFactory', 'get_fields' ),
				array( 'NF_Abstracts_ModelFactory', 'no_such_method_in_any_version' ),
			);
		};
		$this->assertFalse( $missing->is_supported() );
		$this->assertSame( array(), $missing->forms() );
		$this->make_form( 'Ninja Contact', array() );
		$cf7 = Forms::get( 'cf7' );
		if ( null === $cf7 ) {
			$this->markTestSkipped( 'Contact Form 7 is not active.' );
		}
		$template = \WPCF7_ContactForm::get_template();
		$template->set_title( 'Cf7 Booking' );
		$template->save();
		$this->connect_and_map( 1, array( 'a', 'b' ) );

		ob_start();
		FormsTab::render(
			array(
				'ninjaforms' => $missing,
				'cf7'        => $cf7,
			)
		);
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'Ninja Forms is active, but this version is not supported', $html );
		$this->assertStringNotContainsString( 'Ninja Contact', $html );
		$this->assertStringContainsString( 'Cf7 Booking', $html );
	}

	/**
	 * Removes our listener from Ninja Forms' hook, leaving any others.
	 */
	private function unhook_ours(): void {
		global $wp_filter;
		foreach ( $wp_filter['ninja_forms_after_submission']->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $key => $callback ) {
				$function = $callback['function'];
				if ( $function instanceof \Closure && ( new \ReflectionFunction( $function ) )->getClosureScopeClass()?->getName() === NinjaForms::class ) {
					unset( $wp_filter['ninja_forms_after_submission']->callbacks[ $priority ][ $key ] );
				}
			}
		}
	}

	/**
	 * What one submission leaves: the stored submission's values and the success message the visitor is shown.
	 *
	 * @param int   $form_id The form.
	 * @param array $values  Field id => value.
	 * @return array{0: array, 1: string}
	 */
	private function stored_and_shown( int $form_id, array $values ): array {
		$answer = $this->submit( $form_id, $values );
		$sub_id = (int) ( $answer['data']['actions']['save']['sub_id'] ?? 0 );
		$this->assertGreaterThan( 0, $sub_id, 'Ninja Forms stored the submission.' );
		$stored = array();
		foreach ( array_keys( $values ) as $field_id ) {
			$stored[ $field_id ] = get_post_meta( $sub_id, '_field_' . $field_id, true );
		}
		return array( $stored, (string) ( $answer['data']['actions']['success_message'] ?? '' ) );
	}

	public function test_the_stored_entry_and_message_are_the_same_with_our_capture_unhooked(): void {
		list( $id, $fields ) = $this->make_form(
			'Contact',
			array(
				'Email' => 'email',
				'Name'  => 'textbox',
			),
			true
		);
		$this->connect_and_map( $id, $fields );
		$values = array(
			$fields[0] => 'ada@example.com',
			$fields[1] => 'Ada Lovelace',
		);
		$with   = $this->stored_and_shown( $id, $values );
		$this->assertCount( 1, $this->rows(), 'Our capture was hooked for the first submission.' );

		$this->unhook_ours();
		$without = $this->stored_and_shown( $id, $values );
		$this->assertCount( 1, $this->rows(), 'Our capture was unhooked for the second.' );
		$this->assertSame( $without, $with );
		$this->assertNotSame( '', $with[1] );
	}

	public function test_budget_an_unmapped_form_makes_at_most_one_query(): void {
		list( $id, $fields ) = $this->make_form( 'Contact', array( 'Email' => 'email' ) );
		$this->real_tables   = true;
		$this->use_real_tables();
		delete_option( 'perfcrm_db_version' );
		Lifecycle::ensure_installed();
		Entries::delete_all();
		$queries = $this->our_queries( fn() => $this->submit( $id, array( $fields[0] => 'a@example.com' ) ) );
		$this->assertLessThanOrEqual( 1, $queries );
		$this->assertCount( 0, $this->rows() );
	}

	public function test_budget_a_mapped_form_makes_at_most_four_queries(): void {
		list( $id, $fields ) = $this->make_form(
			'Contact',
			array(
				'Email' => 'email',
				'Name'  => 'textbox',
			)
		);
		$this->connect_and_map( $id, $fields );
		$values  = array(
			$fields[0] => 'a@example.com',
			$fields[1] => 'Ada',
		);
		$queries = $this->our_queries( fn() => $this->submit( $id, $values ) );
		$this->assertGreaterThanOrEqual( 2, $queries, 'The count and the insert are seen, so the filter is not empty.' );
		$this->assertLessThanOrEqual( 4, $queries );
		$this->assertCount( 1, $this->rows() );
	}
}
