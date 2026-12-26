<?php
/**
 * The Formidable Forms integration.
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Tests;

use Performant\FormsToCrm\Admin\FormsTab;
use Performant\FormsToCrm\Entries;
use Performant\FormsToCrm\Forms;
use Performant\FormsToCrm\Integrations\FormidableForms;
use Performant\FormsToCrm\Lifecycle;
use Performant\FormsToCrm\Tests\Support\RealTables;
use WP_UnitTestCase;

require_once __DIR__ . '/Support/RealTables.php';

/**
 * Lists forms and fields and listens for submitted entries.
 */
class FormidableFormsTest extends WP_UnitTestCase {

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
		if ( ! function_exists( 'load_formidable_forms' ) || ! class_exists( 'FrmForm' ) ) {
			$this->markTestSkipped( 'Formidable Forms is not active.' );
		}
		$this->calls = array();
	}

	public function tear_down() {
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
				'formidable:' . $form_id => array(
					'crm'           => 'hubspot',
					'source'        => 'formidable',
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
	 * Create a form with fields.
	 *
	 * @param string $title  Title.
	 * @param array  $types  Field types, label => type.
	 * @param string $status Form status.
	 * @return array{0: int, 1: int[]} The form id and its field ids.
	 */
	private function make_form( string $title, array $types, string $status = 'published' ): array {
		$form_id = (int) \FrmForm::create(
			array(
				'name'   => $title,
				'status' => $status,
			)
		);
		$ids     = array();
		foreach ( $types as $label => $type ) {
			$ids[] = (int) \FrmField::create(
				array(
					'form_id'       => $form_id,
					'type'          => $type,
					'name'          => (string) $label,
					'field_options' => array(),
					'options'       => '',
				)
			);
		}
		return array( $form_id, $ids );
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
	 * Store an entry the way the plugin does, which fires its hook.
	 *
	 * @param int   $form_id The form.
	 * @param array $values  Field id => value.
	 * @param int   $status  0 submitted, 1 draft, 4 spam.
	 */
	private function submit( int $form_id, array $values, int $status = 0 ): void {
		\FrmEntry::create(
			array(
				'form_id'   => $form_id,
				'item_meta' => $values,
				'is_draft'  => $status,
				'item_key'  => wp_generate_password( 10, false ),
			)
		);
	}

	public function test_registry_holds_formidable(): void {
		$this->assertArrayHasKey( 'formidable', Forms::all() );
		$this->assertSame( 'Formidable Forms', Forms::get( 'formidable' )->label() );
		$this->assertSame( 'formidable', Forms::get( 'formidable' )->source() );
	}

	public function test_fields_in_order_without_files_passwords_captchas_and_submit(): void {
		list( $id, $fields ) = $this->make_form(
			'Contact',
			array(
				'Name'       => 'text',
				'Email'      => 'email',
				'Upload'     => 'file',
				'Secret'     => 'password',
				'Card'       => 'credit_card',
				'Robot'      => 'captcha',
				'Message'    => 'textarea',
				'Agree'      => 'gdpr',
				'Send'       => 'submit',
				'Page break' => 'break',
			)
		);

		$list = Forms::get( 'formidable' )->fields( $id );
		$this->assertSame( array_map( 'strval', array( $fields[0], $fields[1], $fields[6], $fields[7] ) ), wp_list_pluck( $list, 'name' ) );
		$this->assertSame( array( 'Name', 'Email', 'Message', 'Agree' ), wp_list_pluck( $list, 'label' ) );
		$this->assertSame( array( false, false, false, true ), wp_list_pluck( $list, 'consent' ) );
	}

	public function test_missing_form_is_null_and_published_forms_are_ordered(): void {
		$this->assertNull( Forms::get( 'formidable' )->fields( 999999 ) );
		$this->make_form( 'Zeta', array() );
		$this->make_form( 'Alpha', array() );
		$this->make_form( 'Aardvark draft', array(), 'draft' );
		$titles = wp_list_pluck( Forms::get( 'formidable' )->forms(), 'title' );
		$this->assertSame( array( 'Alpha', 'Zeta' ), array_values( array_intersect( $titles, array( 'Alpha', 'Zeta', 'Aardvark draft' ) ) ) );
	}

	public function test_a_submitted_entry_reaches_the_handler_once_with_values(): void {
		list( $id, $fields ) = $this->make_form(
			'Contact',
			array(
				'Name'  => 'text',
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
		$this->assertSame( 'formidable', $this->calls[0][0] );
		$this->assertSame( $id, $this->calls[0][1] );
		$this->assertSame( 'ada@example.com', ( $this->calls[0][2] )( (string) $fields[1] ) );
		$this->assertNull( ( $this->calls[0][2] )( '999999' ) );
	}

	public function test_a_name_field_is_joined_with_a_space(): void {
		list( $id, $fields ) = $this->make_form( 'Names', array( 'Name' => 'name' ) );
		$this->listen();
		$this->submit(
			$id,
			array(
				$fields[0] => array(
					'first' => 'Ada',
					'last'  => 'Lovelace',
				),
			)
		);
		$this->assertCount( 1, $this->calls );
		$this->assertSame( 'Ada Lovelace', ( $this->calls[0][2] )( (string) $fields[0] ) );
	}

	public function test_drafts_and_spam_are_not_captured(): void {
		list( $id, $fields ) = $this->make_form( 'Contact', array( 'Email' => 'email' ) );
		$this->listen();
		$this->submit( $id, array( $fields[0] => 'a@example.com' ), 1 );
		$this->submit( $id, array( $fields[0] => 'b@example.com' ), 4 );
		$this->assertSame( array(), $this->calls );
	}

	public function test_every_call_used_exists_in_the_installed_version(): void {
		$this->assertTrue( Forms::get( 'formidable' )->is_supported() );
	}

	public function test_a_mapped_submission_makes_one_queued_row_and_no_request(): void {
		list( $id, $fields ) = $this->make_form(
			'Contact',
			array(
				'Email' => 'email',
				'Name'  => 'text',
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
		$this->assertSame( 'formidable', $rows[0]['source'] );
		$this->assertSame( '{"' . $fields[1] . '":"Ada Lovelace"}', $rows[0]['payload'] );
		$this->assertSame( array(), perfcrm_lab_requests() );
	}

	public function test_drafts_and_spam_make_no_row(): void {
		list( $id, $fields ) = $this->make_form(
			'Contact',
			array(
				'Email' => 'email',
				'Name'  => 'text',
			)
		);
		$this->connect_and_map( $id, $fields );
		$this->submit( $id, array( $fields[0] => 'a@example.com' ), 1 );
		$this->submit( $id, array( $fields[0] => 'b@example.com' ), 4 );
		$this->assertCount( 0, $this->rows() );
		$this->submit( $id, array( $fields[0] => 'c@example.com' ) );
		$this->assertCount( 1, $this->rows(), 'The same setup does queue a submitted entry, so the zero above is not an empty setup.' );
	}

	public function test_a_version_without_a_call_is_not_supported_and_cf7_still_lists(): void {
		$missing = new class() extends FormidableForms {
			protected const CALLS = array(
				array( 'FrmForm', 'get_published_form_names' ),
				array( 'FrmForm', 'no_such_method_in_any_version' ),
			);
		};
		$this->assertFalse( $missing->is_supported() );
		$this->assertSame( array(), $missing->forms() );
		$this->make_form( 'Formidable Contact', array() );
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
				'formidable' => $missing,
				'cf7'        => $cf7,
			)
		);
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'Formidable Forms is active, but this version is not supported', $html );
		$this->assertStringNotContainsString( 'Formidable Contact', $html );
		$this->assertStringContainsString( 'Cf7 Booking', $html );
	}

	/**
	 * Removes our listener from Formidable's hook, leaving its own.
	 */
	private function unhook_ours(): void {
		global $wp_filter;
		foreach ( $wp_filter['frm_after_create_entry']->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $key => $callback ) {
				$function = $callback['function'];
				if ( $function instanceof \Closure && ( new \ReflectionFunction( $function ) )->getClosureScopeClass()?->getName() === FormidableForms::class ) {
					unset( $wp_filter['frm_after_create_entry']->callbacks[ $priority ][ $key ] );
				}
			}
		}
	}

	/**
	 * What one submission leaves: the stored entry's values and what Formidable shows the visitor.
	 *
	 * @param int   $form_id The form.
	 * @param array $values  Field id => value.
	 * @return array{0: array, 1: string}
	 */
	private function stored_and_shown( int $form_id, array $values ): array {
		ob_start();
		$entry_id = (int) \FrmEntry::create(
			array(
				'form_id'   => $form_id,
				'item_meta' => $values,
				'item_key'  => wp_generate_password( 10, false ),
			)
		);
		$form     = \FrmForm::getOne( $form_id );
		\FrmFormsController::confirmation( 'message', $form, $form->options, $entry_id );
		$shown  = (string) ob_get_clean();
		$entry  = \FrmEntry::getOne( $entry_id, true );
		$stored = array_map( 'strval', $entry->metas );
		ksort( $stored );
		return array( $stored, $shown );
	}

	public function test_the_stored_entry_and_message_are_the_same_with_our_capture_unhooked(): void {
		list( $id, $fields ) = $this->make_form(
			'Contact',
			array(
				'Email' => 'email',
				'Name'  => 'text',
			)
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
				'Name'  => 'text',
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
