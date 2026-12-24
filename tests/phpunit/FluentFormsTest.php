<?php
/**
 * The Fluent Forms integration.
 *
 * @package Performant\FormsToCrm
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Tests write Fluent Forms' own tables directly.

namespace Performant\FormsToCrm\Tests;

use Performant\FormsToCrm\Entries;
use Performant\FormsToCrm\Forms;
use Performant\FormsToCrm\Lifecycle;
use Performant\FormsToCrm\Tests\Support\RealTables;
use WP_UnitTestCase;

require_once __DIR__ . '/Support/RealTables.php';

/**
 * Lists forms and fields, listens for submissions, and queues a mapped one.
 */
class FluentFormsTest extends WP_UnitTestCase {

	use RealTables;

	/**
	 * Calls the handler received.
	 *
	 * @var array
	 */
	private array $calls = array();

	/**
	 * Fluent Forms rows this test wrote, by table, so tear_down() removes them even when an assertion fails.
	 *
	 * @var array<string, int[]>
	 */
	private array $written = array();

	/**
	 * Whether this test created our real tables; those commit, so tear_down() must drop their rows.
	 *
	 * @var bool
	 */
	private bool $real_tables = false;

	public function set_up() {
		parent::set_up();
		if ( ! defined( 'FLUENTFORM_VERSION' ) ) {
			$this->markTestSkipped( 'Fluent Forms is not active.' );
		}
		$this->calls = array();
	}

	/**
	 * Removes what this test committed. The suite rolls back everything else.
	 */
	public function tear_down() {
		global $wpdb;
		foreach ( $this->written as $table => $ids ) {
			foreach ( $ids as $id ) {
				$wpdb->delete( $table, array( 'id' => $id ) );
			}
		}
		if ( $this->real_tables ) {
			Entries::delete_all();
			$this->remove_our_options();
		}
		parent::tear_down();
	}

	/**
	 * One input as Fluent Forms stores it.
	 *
	 * @param string $element Element type.
	 * @param string $name    Input name.
	 * @param string $label   Label.
	 */
	private function input( string $element, string $name, string $label = '' ): array {
		return array(
			'element'    => $element,
			'attributes' => array( 'name' => $name ),
			'settings'   => array( 'label' => $label ),
		);
	}

	/**
	 * Create a form.
	 *
	 * @param string $title  Title.
	 * @param array  $fields Elements.
	 * @param string $status Status.
	 */
	private function make_form( string $title, array $fields, string $status = 'published' ): int {
		global $wpdb;
		$table = $wpdb->prefix . 'fluentform_forms';
		$wpdb->insert(
			$table,
			array(
				'title'       => $title,
				'status'      => $status,
				'form_fields' => wp_json_encode( array( 'fields' => $fields ) ),
				'created_at'  => current_time( 'mysql' ),
				'updated_at'  => current_time( 'mysql' ),
			)
		);
		$this->written[ $table ][] = (int) $wpdb->insert_id;
		return (int) $wpdb->insert_id;
	}

	/**
	 * Store a submission and return its id.
	 *
	 * @param int    $form_id The form.
	 * @param string $status  Its status.
	 */
	private function make_submission( int $form_id, string $status = 'unread' ): int {
		global $wpdb;
		$table = $wpdb->prefix . 'fluentform_submissions';
		$wpdb->insert(
			$table,
			array(
				'form_id'    => $form_id,
				'response'   => '{}',
				'status'     => $status,
				'created_at' => current_time( 'mysql' ),
				'updated_at' => current_time( 'mysql' ),
			)
		);
		$this->written[ $table ][] = (int) $wpdb->insert_id;
		return (int) $wpdb->insert_id;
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
	 * Fire Fluent Forms' finished-submission hook.
	 *
	 * @param int    $form_id The form.
	 * @param array  $data    Posted values.
	 * @param string $status  The stored status.
	 */
	private function fire( int $form_id, array $data, string $status = 'unread' ): void {
		global $wpdb;
		$id   = $this->make_submission( $form_id, $status );
		$form = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}fluentform_forms WHERE id = %d", $form_id ) );
		do_action( 'fluentform/submission_inserted', $id, $data, $form ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.ValidHookName.UseUnderscores -- Fluent Forms' own hook.
	}

	public function test_fields_are_listed_in_order_with_consent(): void {
		$id     = $this->make_form(
			'Contact',
			array(
				$this->input( 'input_name', 'names', 'Your name' ),
				$this->input( 'input_email', 'email', 'Email' ),
				array(
					'element' => 'container',
					'columns' => array(
						array( 'fields' => array( $this->input( 'input_text', 'phone' ) ) ),
						array( 'fields' => array( $this->input( 'textarea', 'message', 'Message' ) ) ),
					),
				),
				$this->input( 'input_checkbox', 'topics', 'Topics' ),
				$this->input( 'terms_and_condition', 'terms', 'Terms' ),
				array( 'element' => 'custom_submit_button' ),
				array( 'element' => 'section_break' ),
			)
		);
		$fields = Forms::get( 'fluentforms' )->fields( $id );
		$this->assertSame( array( 'names', 'email', 'phone', 'message', 'topics', 'terms' ), wp_list_pluck( $fields, 'name' ) );
		$this->assertSame( array( 'Your name', 'Email', 'phone', 'Message', 'Topics', 'Terms' ), wp_list_pluck( $fields, 'label' ) );
		$this->assertSame( array( 'input_name', 'input_email', 'input_text', 'textarea', 'input_checkbox', 'terms_and_condition' ), wp_list_pluck( $fields, 'type' ) );
		$this->assertSame( array( false, false, false, false, true, true ), wp_list_pluck( $fields, 'consent' ) );
	}

	public function test_files_images_passwords_payments_and_captchas_are_not_offered(): void {
		$id = $this->make_form(
			'Odd',
			array(
				$this->input( 'input_text', 'keep' ),
				$this->input( 'input_file', 'upload' ),
				$this->input( 'input_image', 'photo' ),
				$this->input( 'input_password', 'pw' ),
				$this->input( 'recaptcha', 'g' ),
				$this->input( 'hcaptcha', 'h' ),
				$this->input( 'turnstile', 't' ),
				$this->input( 'payment_method', 'pm' ),
				$this->input( 'multi_payment_component', 'mp' ),
				$this->input( 'payment_coupon', 'pc' ),
				$this->input( 'input_hidden', 'source' ),
			)
		);
		$this->assertSame( array( 'keep', 'source' ), wp_list_pluck( Forms::get( 'fluentforms' )->fields( $id ), 'name' ) );
	}

	public function test_missing_form_is_null_and_broken_json_is_empty(): void {
		global $wpdb;
		$this->assertNull( Forms::get( 'fluentforms' )->fields( 999999 ) );
		$id = $this->make_form( 'Broken', array() );
		$wpdb->update( $wpdb->prefix . 'fluentform_forms', array( 'form_fields' => '{nope' ), array( 'id' => $id ) );
		$this->assertSame( array(), Forms::get( 'fluentforms' )->fields( $id ) );
		$this->assertContains( $id, wp_list_pluck( Forms::get( 'fluentforms' )->forms(), 'id' ) );
	}

	public function test_published_forms_are_ordered_by_title(): void {
		$this->make_form( 'Zeta', array() );
		$this->make_form( 'Alpha', array() );
		$this->make_form( 'Aardvark draft', array(), 'unpublished' );
		$titles = wp_list_pluck( Forms::get( 'fluentforms' )->forms(), 'title' );
		$this->assertSame( array( 'Alpha', 'Zeta' ), array_values( array_intersect( $titles, array( 'Alpha', 'Zeta', 'Aardvark draft' ) ) ) );
	}

	public function test_registry_holds_fluentforms(): void {
		$this->assertArrayHasKey( 'fluentforms', Forms::all() );
		$this->assertSame( 'Fluent Forms', Forms::get( 'fluentforms' )->label() );
	}

	public function test_a_finished_submission_reaches_the_handler_once(): void {
		$id = $this->make_form( 'Contact', array() );
		$this->listen();
		$this->fire(
			$id,
			array(
				'names' => array(
					'first_name'  => 'Ada',
					'middle_name' => '',
					'last_name'   => 'Lovelace',
				),
				'email' => 'ada@example.com',
				'tags'  => array( 'a', 'b' ),
			)
		);
		$calls = array_values( array_filter( $this->calls, static fn( $c ) => 'fluentforms' === $c[0] ) );
		$this->assertCount( 1, $calls );
		$this->assertSame( $id, $calls[0][1] );
		$reader = $calls[0][2];
		$this->assertSame( 'Ada Lovelace', $reader( 'names' ) );
		$this->assertSame( 'ada@example.com', $reader( 'email' ) );
		$this->assertSame( array( 'a', 'b' ), $reader( 'tags' ) );
		$this->assertNull( $reader( 'unknown' ) );
	}

	public function test_a_spam_submission_is_not_handed_over(): void {
		$id = $this->make_form( 'Contact', array() );
		$this->listen();
		$this->fire( $id, array( 'email' => 'bot@example.com' ), 'spam' );
		$calls = array_filter( $this->calls, static fn( $c ) => 'fluentforms' === $c[0] );
		$this->assertCount( 0, $calls );
	}

	public function test_a_mapped_submission_makes_one_queued_row_and_no_request(): void {
		global $wpdb;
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
		$id = $this->make_form( 'Contact', array() );
		update_option(
			'perfcrm_mappings',
			array(
				'fluentforms:' . $id => array(
					'crm'           => 'hubspot',
					'source'        => 'fluentforms',
					'form_id'       => $id,
					'on'            => true,
					'email_field'   => 'email',
					'consent_field' => null,
					'existing'      => 'keep',
					'pairs'         => array(
						array(
							'crm_field'  => 'perfcrm:fullname',
							'form_field' => 'names',
						),
					),
				),
			),
			false
		);
		$this->fire(
			$id,
			array(
				'names' => array(
					'first_name' => 'Ada',
					'last_name'  => 'Lovelace',
				),
				'email' => 'ada@example.com',
			)
		);
		$rows = $wpdb->get_results( 'SELECT * FROM ' . Entries::table(), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$this->assertCount( 1, $rows );
		$this->assertSame( 'queued', $rows[0]['status'] );
		$this->assertSame( 'fluentforms', $rows[0]['source'] );
		$this->assertSame( '{"names":"Ada Lovelace"}', $rows[0]['payload'] );
		$this->assertSame( array(), perfcrm_lab_requests() );
	}
}
