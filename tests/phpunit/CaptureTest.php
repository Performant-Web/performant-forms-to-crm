<?php
/**
 * An accepted Contact Form 7 submission becomes a row (SPEC F3), within the §10 query budget.
 *
 * @package Performant\FormsToCrm
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Tests read and drop our own table directly.

namespace Performant\FormsToCrm\Tests;

use Performant\FormsToCrm\Capture;
use Performant\FormsToCrm\Core\Clock;
use Performant\FormsToCrm\Core\Events;
use Performant\FormsToCrm\Core\Jobs;
use Performant\FormsToCrm\Entries;
use Performant\FormsToCrm\Lifecycle;
use Performant\FormsToCrm\Tests\Support\RealTables;
use ReflectionProperty;
use WP_REST_Request;
use WP_UnitTestCase;

require_once __DIR__ . '/Support/RealTables.php';

/**
 * Submits through Contact Form 7's feedback route and reads the table.
 */
class CaptureTest extends WP_UnitTestCase {

	use RealTables;

	/**
	 * The default form's id.
	 *
	 * @var int
	 */
	private int $form = 0;

	/**
	 * Contact Form 7's last feedback answer.
	 *
	 * @var array<string, mixed>
	 */
	private array $response = array();

	public function set_up() {
		parent::set_up();
		if ( ! defined( 'WPCF7_VERSION' ) ) {
			$this->markTestSkipped( 'Contact Form 7 is not active.' );
		}
		$this->use_real_tables();
		delete_option( 'perfcrm_db_version' );
		Lifecycle::ensure_installed();
		Entries::delete_all();
		foreach ( array( 'perfcrm_mappings', 'perfcrm_connection', 'perfcrm_token', 'perfcrm_log', 'perfcrm_state' ) as $option ) {
			delete_option( $option );
		}
		wp_clear_scheduled_hook( Jobs::HOOK_PREFIX . 'send' );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( Jobs::HOOK_PREFIX . 'send', array(), Jobs::GROUP );
		}
		perfcrm_lab_reset();
		$this->reset_submission();
		// A test request has no browser nonce or disk access: skip the spam check and write directly.
		add_filter( 'wpcf7_skip_spam_check', '__return_true' );
		add_filter( 'filesystem_method', static fn() => 'direct' );
		add_filter( 'pre_wp_mail', '__return_true' );

		$this->form = $this->make_form( '[text* your-name] [email* your-email] [text your-subject] [textarea your-message] [submit]' );
		$this->connect( 'connected' );
	}

	public function tear_down() {
		$this->reset_submission();
		perfcrm_lab_reset();
		delete_option( 'perfcrm_db_version' );
		Lifecycle::ensure_installed();
		Entries::delete_all();
		parent::tear_down();
	}

	/**
	 * Contact Form 7 keeps one submission per request.
	 */
	private function reset_submission(): void {
		$property = new ReflectionProperty( 'WPCF7_Submission', 'instance' );
		$property->setAccessible( true );
		$property->setValue( null, null );
	}

	/**
	 * Create a form from Contact Form 7's default template, with this form body.
	 *
	 * @param string $body Form template.
	 */
	private function make_form( string $body ): int {
		$form = \WPCF7_ContactForm::get_template();
		$form->set_title( 'Contact' );
		$form->set_properties( array( 'form' => $body ) );
		return (int) $form->save();
	}

	/**
	 * Store a HubSpot connection in a state.
	 *
	 * @param string $state `connected` or `broken`.
	 */
	private function connect( string $state ): void {
		update_option( 'perfcrm_token', 'test-token-xxxxxxxxxxxxxxxxxxxx', false );
		update_option(
			'perfcrm_connection',
			array(
				'crm'   => 'hubspot',
				'state' => $state,
			),
			false
		);
	}

	/**
	 * Store the mapping of a form.
	 *
	 * @param int                  $form_id The form.
	 * @param array<string, mixed> $extra   Overrides.
	 */
	private function map( int $form_id, array $extra = array() ): void {
		$mapping = $extra + array(
			'crm'           => 'hubspot',
			'source'        => 'cf7',
			'form_id'       => $form_id,
			'on'            => true,
			'email_field'   => 'your-email',
			'consent_field' => null,
			'existing'      => 'keep',
			'pairs'         => array(
				array(
					'crm_field'  => 'perfcrm:fullname',
					'form_field' => 'your-name',
				),
			),
		);
		update_option( 'perfcrm_mappings', array( 'cf7:' . $form_id => $mapping ), false );
	}

	/**
	 * Submit through Contact Form 7's own REST route.
	 *
	 * @param array<string, mixed> $post    Posted values.
	 * @param int|null             $form_id The form; the default one when null.
	 */
	private function submit( array $post, ?int $form_id = null ): void {
		$id    = $form_id ?? $this->form;
		$post  = array_merge( array( '_wpcf7_unit_tag' => 'wpcf7-f' . $id . '-o1' ), $post );
		$_POST = $post; // phpcs:ignore WordPress.Security.NonceVerification
		$this->reset_submission();
		$request = new WP_REST_Request( 'POST', "/contact-form-7/v1/contact-forms/{$id}/feedback" );
		$request->set_header( 'content-type', 'multipart/form-data' );
		$request->set_body_params( $post );
		$data           = rest_do_request( $request )->get_data();
		$this->response = is_array( $data ) ? $data : array();
	}

	/**
	 * A valid submission of the default form.
	 *
	 * @param array<string, mixed> $extra Overrides.
	 */
	private function submit_ada( array $extra = array() ): void {
		$this->submit(
			$extra + array(
				'your-name'    => 'Ada Lovelace',
				'your-email'   => 'ada@example.com',
				'your-message' => 'Hello there',
			)
		);
	}

	/**
	 * Every row, oldest first.
	 *
	 * @return array<int, array<string, string|null>>
	 */
	private function rows(): array {
		global $wpdb;
		return $wpdb->get_results( 'SELECT * FROM ' . Entries::table() . ' ORDER BY id', ARRAY_A );
	}

	/**
	 * The only row.
	 *
	 * @return array<string, string|null>
	 */
	private function only_row(): array {
		$rows = $this->rows();
		$this->assertCount( 1, $rows, wp_json_encode( $this->response ) );
		return $rows[0];
	}

	/**
	 * Assert one skipped row with no personal data.
	 *
	 * @param string $reason The reason.
	 */
	private function assert_skipped( string $reason ): void {
		$row = $this->only_row();
		$this->assertSame( 'skipped', $row['status'] );
		$this->assertSame( $reason, $row['reason'] );
		$this->assertNull( $row['email'] );
		$this->assertNull( $row['payload'] );
		$this->assertNull( $row['next_try'] );
		$this->assertSame( 'cf7', $row['source'] );
		$this->assertSame( 'hubspot', $row['crm'] );
	}

	/**
	 * The payload of the only row, decoded.
	 *
	 * @return array<string, string>
	 */
	private function payload(): array {
		return json_decode( (string) $this->only_row()['payload'], true );
	}

	public function test_an_accepted_submission_becomes_one_queued_row_without_any_request(): void {
		$this->map( $this->form );
		$this->submit_ada();

		$row = $this->only_row();
		$this->assertSame( 'mail_sent', $this->response['status'] );
		$this->assertSame( 'queued', $row['status'] );
		$this->assertNull( $row['reason'] );
		$this->assertSame( 'ada@example.com', $row['email'] );
		$this->assertSame( '{"your-name":"Ada Lovelace"}', $row['payload'] );
		$this->assertSame( 'hubspot', $row['crm'] );
		$this->assertSame( 'cf7', $row['source'] );
		$this->assertSame( (string) $this->form, $row['form_id'] );
		$this->assertSame( '0', $row['attempts'] );
		$this->assertSame( $row['created'], $row['next_try'] );
		$this->assertSame( array(), perfcrm_lab_requests() );
	}

	public function test_no_mapping_makes_no_row(): void {
		$this->submit_ada();
		$this->assertSame( 'mail_sent', $this->response['status'] );
		$this->assertSame( array(), $this->rows() );
	}

	public function test_a_mapping_switched_off_makes_no_row(): void {
		$this->map( $this->form, array( 'on' => false ) );
		$this->submit_ada();
		$this->assertSame( array(), $this->rows() );
	}

	public function test_no_connection_makes_no_row(): void {
		$this->map( $this->form );
		delete_option( 'perfcrm_connection' );
		$this->submit_ada();
		$this->assertSame( array(), $this->rows() );
	}

	public function test_a_broken_connection_still_holds_the_entry(): void {
		$this->map( $this->form );
		$this->connect( 'broken' );
		$this->submit_ada();
		$this->assertSame( 'queued', $this->only_row()['status'] );
	}

	public function test_an_unticked_consent_field_is_skipped_for_consent(): void {
		$form = $this->make_form( '[text* your-name] [email* your-email] [acceptance your-consent optional] Yes [/acceptance] [submit]' );
		$this->map( $form, array( 'consent_field' => 'your-consent' ) );
		$this->submit(
			array(
				'your-name'  => 'Ada Lovelace',
				'your-email' => 'ada@example.com',
			),
			$form
		);
		$this->assert_skipped( 'consent' );
	}

	public function test_a_ticked_consent_field_is_queued(): void {
		$form = $this->make_form( '[text* your-name] [email* your-email] [acceptance your-consent optional] Yes [/acceptance] [submit]' );
		$this->map( $form, array( 'consent_field' => 'your-consent' ) );
		$this->submit(
			array(
				'your-name'    => 'Ada Lovelace',
				'your-email'   => 'ada@example.com',
				'your-consent' => '1',
			),
			$form
		);
		$this->assertSame( 'queued', $this->only_row()['status'] );
		$this->assertSame( array( 'your-name' => 'Ada Lovelace' ), $this->payload() );
	}

	public function test_an_address_that_is_not_an_email_is_skipped_for_email(): void {
		$form = $this->make_form( '[text* your-name] [text your-email] [submit]' );
		$this->map( $form );
		$this->submit(
			array(
				'your-name'  => 'Ada Lovelace',
				'your-email' => 'not-an-address',
			),
			$form
		);
		$this->assert_skipped( 'email' );
	}

	public function test_the_email_is_trimmed_and_its_case_kept(): void {
		$form = $this->make_form( '[text* your-name] [text your-email] [submit]' );
		$this->map( $form );
		$this->submit(
			array(
				'your-name'  => 'Ada Lovelace',
				'your-email' => '  Ada@Example.com ',
			),
			$form
		);
		$this->assertSame( 'Ada@Example.com', $this->only_row()['email'] );
	}

	public function test_the_filter_can_skip_a_submission_and_sees_the_values_and_the_email(): void {
		$this->map( $this->form );
		$seen = array();
		add_filter(
			'perfcrm_should_send',
			static function ( $send, $values, $source, $form_id ) use ( &$seen ) {
				$seen = array( $values, $source, $form_id );
				return false;
			},
			10,
			4
		);
		$this->submit_ada();
		$this->assert_skipped( 'filter' );
		$this->assertSame(
			array(
				array(
					'your-name'  => 'Ada Lovelace',
					'your-email' => 'ada@example.com',
				),
				'cf7',
				$this->form,
			),
			$seen
		);
	}

	public function test_the_row_is_created_when_the_form_plugins_email_fails(): void {
		remove_filter( 'pre_wp_mail', '__return_true' );
		perfcrm_lab_set( array( 'mail_fails' => true ) );
		$this->map( $this->form );
		$this->submit_ada();
		$this->assertSame( 'mail_failed', $this->response['status'] );
		$this->assertSame( 'queued', $this->only_row()['status'] );
	}

	public function test_an_invalid_submission_makes_no_row(): void {
		$this->map( $this->form );
		$this->submit( array( 'your-email' => 'ada@example.com' ) );
		$this->assertSame( 'validation_failed', $this->response['status'] );
		$this->assertSame( array(), $this->rows() );
	}

	public function test_a_failure_of_ours_never_reaches_the_form_plugin(): void {
		global $wpdb;
		$this->map( $this->form );
		$wpdb->query( 'DROP TABLE IF EXISTS ' . Entries::table() );
		$suppressed = $wpdb->suppress_errors( true );
		$this->submit_ada();
		$wpdb->suppress_errors( $suppressed );

		$this->assertSame( 'mail_sent', $this->response['status'] );
		$failures = array_values( array_filter( Events::lines( 100 ), static fn( $line ) => 'capture' === $line['type'] && 'error' === $line['level'] ) );
		$this->assertCount( 1, $failures );
		$this->assertSame(
			array(
				'source'  => 'cf7',
				'form_id' => $this->form,
			),
			$failures[0]['context']
		);
		$this->assertStringNotContainsString( 'ada@example.com', (string) wp_json_encode( Events::lines( 100 ) ) );
	}

	public function test_values_become_plain_text(): void {
		$form = $this->make_form( '[text* your-name] [email* your-email] [checkbox opts "a" "b" "c"] [textarea long maxlength:4000] [textarea notes] [text empty] [submit]' );
		$this->map(
			$form,
			array(
				'pairs' => array(
					array(
						'crm_field'  => 'company',
						'form_field' => 'opts',
					),
					array(
						'crm_field'  => 'message',
						'form_field' => 'long',
					),
					array(
						'crm_field'  => 'notes',
						'form_field' => 'notes',
					),
					array(
						'crm_field'  => 'other',
						'form_field' => 'empty',
					),
				),
			)
		);
		$this->submit(
			array(
				'your-name'  => 'Ada Lovelace',
				'your-email' => 'ada@example.com',
				'opts'       => array( 'a', 'b', 'c' ),
				'long'       => str_repeat( 'é', 3000 ),
				'notes'      => " <b>One</b>\r\n\r\n\rTwo \n",
				'empty'      => '   ',
			),
			$form
		);
		$payload = $this->payload();
		$this->assertSame( array( 'opts', 'long', 'notes' ), array_keys( $payload ) );
		$this->assertSame( 'a, b, c', $payload['opts'] );
		$this->assertSame( 2000, mb_strlen( $payload['long'] ) );
		$this->assertSame( "One\nTwo", $payload['notes'] );
	}

	public function test_a_capture_makes_a_send_run_due_now(): void {
		$this->map( $this->form );
		$this->assertNull( Jobs::next_run( 'send' ) );
		$this->submit_ada();
		$next = Jobs::next_run( 'send' );
		$this->assertNotNull( $next );
		$this->assertLessThanOrEqual( Clock::now(), $next );
	}

	/**
	 * Our queries during one submission: callers in our namespace, the job runner's left out (§10).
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
			// The test's own frames (Performant\FormsToCrm\Tests) are in every stack: they don't count.
			static fn( $query ) => 1 === preg_match( '/Performant\\\\FormsToCrm\\\\(?!Tests\\\\)/', (string) $query[2] ) && ! str_contains( (string) $query[2], 'Performant\\FormsToCrm\\Core\\Jobs' )
		);
		return count( $ours );
	}

	/**
	 * Fill the table up to a cap of 3 with rows of one status.
	 *
	 * @param string $status The rows' status.
	 */
	private function fill_to_cap( string $status ): void {
		add_filter( 'perfcrm_max_entries', static fn() => 3 );
		for ( $i = 0; $i < 3; $i++ ) {
			Entries::insert(
				array(
					'source'  => 'cf7',
					'form_id' => $this->form,
					'crm'     => 'hubspot',
					'created' => Clock::mysql(),
					'status'  => $status,
				)
			);
		}
	}

	/**
	 * Rules on the default form's fields.
	 *
	 * @param array<int, array<string, string>> $rules The rules.
	 * @param array<string, mixed>              $extra Mapping overrides.
	 */
	private function map_rules( array $rules, array $extra = array() ): void {
		$this->map( $this->form, $extra + array( 'rules' => $rules ) );
	}

	public function test_a_rule_that_holds_queues_the_entry_and_one_that_fails_skips_it(): void {
		$rule = array(
			'form_field' => 'your-subject',
			'op'         => 'is',
			'value'      => 'Canada',
		);
		$this->map_rules( array( $rule ) );
		$this->submit_ada( array( 'your-subject' => 'canada' ) );
		$this->assertSame( 'queued', $this->only_row()['status'] );
		$this->assertArrayNotHasKey( 'your-subject', $this->payload() );

		Entries::delete_all();
		$this->submit_ada( array( 'your-subject' => 'France' ) );
		$this->assert_skipped( 'rule' );
	}

	public function test_five_rules_with_one_failing_make_one_skipped_row(): void {
		$rules   = array_fill(
			0,
			4,
			array(
				'form_field' => 'your-name',
				'op'         => 'not_empty',
			)
		);
		$rules[] = array(
			'form_field' => 'your-subject',
			'op'         => 'not_empty',
		);
		$this->map_rules( $rules );
		$this->submit_ada();
		$this->assert_skipped( 'rule' );
	}

	public function test_a_paired_rule_field_is_stored_as_paired(): void {
		$this->map_rules(
			array(
				array(
					'form_field' => 'your-name',
					'op'         => 'contains',
					'value'      => 'ada',
				),
			)
		);
		$this->submit_ada();
		$this->assertSame( array( 'your-name' => 'Ada Lovelace' ), $this->payload() );
	}

	public function test_consent_unticked_wins_over_a_rule(): void {
		$form = $this->make_form( '[text* your-name] [email* your-email] [acceptance your-consent optional] Yes [/acceptance] [submit]' );
		$this->map(
			$form,
			array(
				'consent_field' => 'your-consent',
				'rules'         => array(
					array(
						'form_field' => 'your-name',
						'op'         => 'is',
						'value'      => 'nobody',
					),
				),
			)
		);
		$this->submit(
			array(
				'your-name'  => 'Ada Lovelace',
				'your-email' => 'ada@example.com',
			),
			$form
		);
		$this->assert_skipped( 'consent' );
	}

	public function test_a_rule_on_the_email_field_works(): void {
		$this->map_rules(
			array(
				array(
					'form_field' => 'your-email',
					'op'         => 'not_contains',
					'value'      => '@example.com',
				),
			)
		);
		$this->submit_ada();
		$this->assert_skipped( 'rule' );
	}

	public function test_a_removed_rule_field_skips_for_rule(): void {
		$this->map_rules(
			array(
				array(
					'form_field' => 'gone',
					'op'         => 'empty',
				),
			)
		);
		$this->submit_ada();
		$this->assert_skipped( 'rule' );
	}

	public function test_rules_on_a_field_already_read_cost_the_same_queries_as_no_rules(): void {
		$this->map( $this->form );
		$without = $this->our_queries( fn() => $this->submit_ada() );
		Entries::delete_all();
		$this->map_rules(
			array_fill(
				0,
				5,
				array(
					'form_field' => 'your-name',
					'op'         => 'not_empty',
				)
			)
		);
		$with = $this->our_queries( fn() => $this->submit_ada() );
		$this->assertCount( 1, $this->rows() );
		$this->assertSame( $without, $with, 'Rules add no query of their own (SPEC §10, the v0.2 budget).' );
	}

	public function test_a_mapping_without_rules_reads_only_the_v01_fields(): void {
		$this->map( $this->form );
		$values = array(
			'your-name'    => 'Ada Lovelace',
			'your-email'   => 'ada@example.com',
			'your-subject' => 'Hello',
		);
		$read   = array();
		Capture::submission(
			'cf7',
			$this->form,
			static function ( string $name ) use ( &$read, $values ) {
				$read[] = $name;
				return $values[ $name ] ?? '';
			}
		);
		$read = array_values( array_unique( $read ) );
		sort( $read );
		$this->assertSame( array( 'your-email', 'your-name' ), $read, 'Only the email and the paired fields are read (SPEC F10: nothing more than v0.1).' );
		$this->assertCount( 1, $this->rows() );
	}

	public function test_budget_five_rules_stay_within_the_mapped_form_line(): void {
		$rules = array_fill(
			0,
			5,
			array(
				'form_field' => 'your-name',
				'op'         => 'not_empty',
			)
		);
		$this->map_rules( $rules );
		$this->assertLessThanOrEqual( 4, $this->our_queries( fn() => $this->submit_ada() ) );
		$this->assertCount( 1, $this->rows() );
	}

	public function test_budget_an_unmapped_form_makes_at_most_one_query(): void {
		$this->assertLessThanOrEqual( 1, $this->our_queries( fn() => $this->submit_ada() ) );
		$this->assertSame( array(), $this->rows() );
	}

	public function test_budget_a_mapped_form_makes_at_most_four_queries(): void {
		$this->map( $this->form );
		$queries = $this->our_queries( fn() => $this->submit_ada() );
		$this->assertGreaterThanOrEqual( 2, $queries, 'The count and the insert are seen, so the filter is not empty.' );
		$this->assertLessThanOrEqual( 4, $queries );
		$this->assertCount( 1, $this->rows() );
	}

	public function test_budget_at_the_cap_with_finished_rows_at_most_six_queries(): void {
		$this->map( $this->form );
		$this->fill_to_cap( 'sent' );
		$this->assertLessThanOrEqual( 6, $this->our_queries( fn() => $this->submit_ada() ) );
		$this->assertCount( 3, $this->rows() );
	}

	public function test_budget_at_the_cap_with_undelivered_rows_at_most_eight_queries(): void {
		$this->map( $this->form );
		$this->fill_to_cap( 'queued' );
		$this->assertLessThanOrEqual( 8, $this->our_queries( fn() => $this->submit_ada() ) );
		$this->assertCount( 3, $this->rows() );
		$this->assertSame( 1, get_option( 'perfcrm_state' )['dropped'] );
	}

	public function test_two_submissions_at_cap_minus_one_end_at_the_cap_and_drop_the_oldest_finished_row(): void {
		$this->map( $this->form );
		add_filter( 'perfcrm_max_entries', static fn() => 10 );
		$ids = array();
		for ( $i = 0; $i < 9; $i++ ) {
			$ids[] = Entries::insert(
				array(
					'source'  => 'cf7',
					'form_id' => $this->form,
					'crm'     => 'hubspot',
					'created' => Clock::mysql(),
					'status'  => $i < 2 ? 'sent' : 'queued',
				)
			);
		}
		$this->submit_ada();
		$this->assertCount( 10, $this->rows() );
		$this->submit_ada(
			array(
				'your-name'  => 'Grace Hopper',
				'your-email' => 'grace@example.com',
			)
		);
		$rows = $this->rows();
		$this->assertCount( 10, $rows, 'The cap holds after the second submission.' );
		$this->assertNull( Entries::get( $ids[0] ), 'The oldest finished row goes first.' );
		$this->assertSame( 'sent', Entries::get( $ids[1] )['status'] );
		$this->assertArrayNotHasKey( 'dropped', (array) get_option( 'perfcrm_state', array() ), 'No undelivered row was dropped.' );
	}
}
