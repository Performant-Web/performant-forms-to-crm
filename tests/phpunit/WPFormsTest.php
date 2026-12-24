<?php
/**
 * The WPForms integration and its captured submissions (SPEC F2, F3).
 *
 * @package Performant\FormsToCrm
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Tests read our own table directly.

namespace Performant\FormsToCrm\Tests;

use Performant\FormsToCrm\Core\Jobs;
use Performant\FormsToCrm\Entries;
use Performant\FormsToCrm\Forms;
use Performant\FormsToCrm\Lifecycle;
use Performant\FormsToCrm\Tests\Support\RealTables;
use WP_UnitTestCase;

require_once __DIR__ . '/Support/RealTables.php';

/**
 * Lists WPForms forms and fields, and checks that a finished submission reaches the handler and the table.
 */
class WPFormsTest extends WP_UnitTestCase {

	use RealTables;

	/**
	 * Calls the handler received.
	 *
	 * @var array
	 */
	private array $calls = array();

	public function set_up() {
		parent::set_up();
		if ( ! defined( 'WPFORMS_VERSION' ) ) {
			$this->markTestSkipped( 'WPForms is not active.' );
		}
		$this->calls = array();
		$this->use_real_tables();
		delete_option( 'perfcrm_db_version' );
		Lifecycle::ensure_installed();
		Entries::delete_all();
		foreach ( array( 'perfcrm_mappings', 'perfcrm_connection', 'perfcrm_token' ) as $option ) {
			delete_option( $option );
		}
		wp_clear_scheduled_hook( Jobs::HOOK_PREFIX . 'send' );
		perfcrm_lab_reset();
	}

	public function tear_down() {
		perfcrm_lab_reset();
		delete_option( 'perfcrm_db_version' );
		Lifecycle::ensure_installed();
		Entries::delete_all();
		parent::tear_down();
	}

	/**
	 * Create a form.
	 *
	 * @param string $title  Title.
	 * @param array  $fields Fields as [ id => [ type, label ] ].
	 */
	private function make_form( string $title, array $fields ): int {
		$content = array();
		foreach ( $fields as $id => $field ) {
			$content[ $id ] = array(
				'id'    => (string) $id,
				'type'  => $field[0],
				'label' => $field[1],
			);
		}
		return (int) wp_insert_post(
			array(
				'post_type'    => 'wpforms',
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_content' => wp_slash( wp_json_encode( array( 'fields' => $content ) ) ),
			)
		);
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
	 * Fire the hook as WPForms does after an accepted submission (shape confirmed in src/Integrations/README.md).
	 *
	 * @param int   $form_id Form id.
	 * @param array $values  Field id => value.
	 */
	private function finish( int $form_id, array $values ): void {
		$fields = array();
		foreach ( $values as $id => $value ) {
			$fields[ $id ] = array(
				'id'    => $id,
				'name'  => 'Field ' . $id,
				'value' => $value,
				'type'  => 'text',
			);
		}
		do_action( 'wpforms_process_complete', $fields, array(), array( 'id' => $form_id ), 0 ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
	}

	public function test_fields_are_listed_in_order_with_consent(): void {
		$id     = $this->make_form(
			'Contact',
			array(
				3 => array( 'name', 'Name' ),
				1 => array( 'email', 'Email' ),
				2 => array( 'textarea', '' ),
				5 => array( 'checkbox', 'Topics' ),
				4 => array( 'gdpr-checkbox', 'Agree' ),
			)
		);
		$fields = Forms::get( 'wpforms' )->fields( $id );
		$this->assertSame( array( '3', '1', '2', '5', '4' ), wp_list_pluck( $fields, 'name' ) );
		$this->assertSame( array( 'Name', 'Email', '2', 'Topics', 'Agree' ), wp_list_pluck( $fields, 'label' ) );
		$this->assertSame( array( false, false, false, true, true ), wp_list_pluck( $fields, 'consent' ) );
	}

	public function test_files_passwords_payments_and_captchas_are_not_offered(): void {
		$id = $this->make_form(
			'Odd',
			array(
				1 => array( 'text', 'A' ),
				2 => array( 'file-upload', 'F' ),
				3 => array( 'password', 'P' ),
				4 => array( 'captcha', 'C' ),
				5 => array( 'payment-single', 'Pay' ),
				6 => array( 'credit-card', 'Card' ),
				7 => array( 'divider', 'D' ),
			)
		);
		$this->assertSame( array( '1' ), wp_list_pluck( Forms::get( 'wpforms' )->fields( $id ), 'name' ) );
	}

	public function test_missing_and_foreign_ids_are_null_and_undecodable_content_is_empty(): void {
		$this->assertNull( Forms::get( 'wpforms' )->fields( 999999 ) );
		$this->assertNull( Forms::get( 'wpforms' )->fields( self::factory()->post->create() ) );
		$broken = (int) wp_insert_post(
			array(
				'post_type'    => 'wpforms',
				'post_status'  => 'publish',
				'post_title'   => 'Broken',
				'post_content' => '{not json',
			)
		);
		$this->assertSame( array(), Forms::get( 'wpforms' )->fields( $broken ) );
	}

	public function test_forms_are_ordered_by_title(): void {
		$this->make_form( 'Zeta', array() );
		$this->make_form( 'Alpha', array() );
		$titles = wp_list_pluck( Forms::get( 'wpforms' )->forms(), 'title' );
		$this->assertSame( array( 'Alpha', 'Zeta' ), array_values( array_intersect( $titles, array( 'Alpha', 'Zeta' ) ) ) );
	}

	public function test_registry_holds_wpforms_with_and_without_cf7(): void {
		$sources = array_keys( Forms::all() );
		$this->assertContains( 'wpforms', $sources );
		$this->assertSame( defined( 'WPCF7_VERSION' ), in_array( 'cf7', $sources, true ) );
	}

	public function test_handler_called_once_with_a_reader(): void {
		$id = $this->make_form( 'Sent', array( 1 => array( 'text', 'A' ) ) );
		$this->listen();
		$this->finish( $id, array( 1 => 'Ada' ) );
		$wpforms = array_values( array_filter( $this->calls, static fn( $c ) => 'wpforms' === $c[0] ) );
		$this->assertCount( 1, $wpforms );
		$this->assertSame( $id, $wpforms[0][1] );
		$this->assertSame( 'Ada', $wpforms[0][2]( '1' ) );
		$this->assertNull( $wpforms[0][2]( '99' ) );
	}

	public function test_an_accepted_submission_becomes_one_queued_row_without_any_request(): void {
		update_option( 'perfcrm_token', 'test-token-xxxxxxxxxxxxxxxxxxxx', false );
		update_option(
			'perfcrm_connection',
			array(
				'crm'   => 'hubspot',
				'state' => 'connected',
			),
			false
		);
		$id = $this->make_form(
			'Contact',
			array(
				1 => array( 'name', 'Name' ),
				2 => array( 'email', 'Email' ),
			)
		);
		update_option(
			'perfcrm_mappings',
			array(
				'wpforms:' . $id => array(
					'crm'           => 'hubspot',
					'source'        => 'wpforms',
					'form_id'       => $id,
					'on'            => true,
					'email_field'   => '2',
					'consent_field' => null,
					'existing'      => 'keep',
					'pairs'         => array(
						array(
							'crm_field'  => 'perfcrm:fullname',
							'form_field' => '1',
						),
					),
				),
			),
			false
		);
		$this->finish(
			$id,
			array(
				1 => 'Ada Lovelace',
				2 => 'ada@example.com',
			)
		);
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . Entries::table(), ARRAY_A );
		$this->assertCount( 1, $rows );
		$this->assertSame( 'queued', $rows[0]['status'] );
		$this->assertSame( 'wpforms', $rows[0]['source'] );
		$this->assertSame( '{"1":"Ada Lovelace"}', $rows[0]['payload'] );
		$this->assertSame( array(), perfcrm_lab_requests() );
	}
}
