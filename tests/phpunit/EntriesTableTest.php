<?php
/**
 * The Entries tab's list, filters, search and states, as rendered HTML (SPEC F5).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Tests;

use Performant\FormsToCrm\Admin\EntriesTable;
use Performant\FormsToCrm\Admin\Screen;
use Performant\FormsToCrm\Crm\Fields;
use Performant\FormsToCrm\Entries;
use Performant\FormsToCrm\Forms;
use Performant\FormsToCrm\Tests\Support\SendFixtures;
use WP_UnitTestCase;

require_once __DIR__ . '/Support/SendFixtures.php';

/**
 * F5's 12-entry fixture through the table.
 */
class EntriesTableTest extends WP_UnitTestCase {

	use SendFixtures;

	/**
	 * The fixture's rows.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $rows = array();

	public function set_up() {
		parent::set_up();
		$this->set_up_sending();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->rows = require dirname( __DIR__ ) . '/fixtures/entries.php';
	}

	public function tear_down() {
		unset( $_GET['tab'] );
		$this->tear_down_sending();
		parent::tear_down();
	}

	/**
	 * The tab for some query arguments.
	 *
	 * @param array<string, string> $query     Arguments.
	 * @param bool                  $connected Whether a CRM is connected.
	 */
	private function html( array $query = array(), bool $connected = true ): string {
		ob_start();
		EntriesTable::render( $query, $connected );
		return (string) ob_get_clean();
	}

	/**
	 * Each listed cell of one column: its class attribute and its inner HTML.
	 *
	 * @param string $html   The tab.
	 * @param string $column The column's name, as in get_columns().
	 * @return array<int, array{0: string, 1: string}>
	 */
	private function cells( string $html, string $column ): array {
		// The body only (the header has the same classes), and the primary cell is a th. Core quotes class attributes with single quotes.
		preg_match( '/<tbody.*<\/tbody>/s', $html, $body );
		preg_match_all( '/<t[dh] [^>]*class=[\'"]([^\'"]*column-' . $column . '[^\'"]*)[\'"][^>]*>(.*?)<\/t[dh]>/s', $body[0] ?? '', $matches, PREG_SET_ORDER );
		return array_map( static fn( array $found ): array => array( $found[1], $found[2] ), $matches );
	}

	/**
	 * The ids of the rows listed, in order.
	 *
	 * @param string $html The tab.
	 * @return int[]
	 */
	private function ids( string $html ): array {
		preg_match_all( '/name="ids\[\]" value="(\d+)"/', $html, $matches );
		return array_map( 'intval', $matches[1] );
	}

	public function test_undelivered_lists_seven_rows_newest_first() {
		$ids = $this->ids( $this->html( array( 'status' => 'undelivered' ) ) );
		$this->assertCount( 7, $ids );
		$expected = array_reverse( array_column( array_slice( $this->rows, 3, 7 ), 'id' ) );
		$this->assertSame( $expected, $ids );
	}

	public function test_each_status_lists_its_count() {
		$counts = array(
			'sent'    => 3,
			'queued'  => 2,
			'retry'   => 2,
			'failed'  => 3,
			'skipped' => 2,
		);
		foreach ( $counts as $status => $count ) {
			$this->assertCount( $count, $this->ids( $this->html( array( 'status' => $status ) ) ), $status );
		}
		$this->assertCount( 12, $this->ids( $this->html() ) );
	}

	public function test_the_form_filter_lists_only_that_form() {
		$other = Entries::insert(
			array(
				'source'  => 'cf7',
				'form_id' => 9,
				'created' => gmdate( 'Y-m-d H:i:s' ),
				'status'  => 'queued',
				'crm'     => 'hubspot',
				'email'   => 'zed@example.com',
			)
		);
		$this->assertSame( array( $other ), $this->ids( $this->html( array( 'form' => 'cf7:9' ) ) ) );
		$this->assertCount( 12, $this->ids( $this->html( array( 'form' => 'cf7:1' ) ) ) );
	}

	public function test_search_is_an_exact_email_and_no_payload_is_shown() {
		$html = $this->html( array( 's' => 'ada@example.com' ) );
		$this->assertSame( array( $this->rows[4]['id'], $this->rows[0]['id'] ), $this->ids( $html ) );
		$this->assertCount( 0, $this->ids( $this->html( array( 's' => 'ada@example' ) ) ) );
		$all = $this->html();
		$this->assertStringNotContainsString( 'payload-value-', $all );
		$this->assertStringNotContainsString( 'your-email', $all );
	}

	public function test_states_and_details() {
		$html = $this->html();
		$this->assertStringContainsString( 'Waiting', $html );
		$this->assertStringContainsString( 'Will retry at', $html );
		$this->assertStringContainsString( 'Refused by HubSpot', $html );
		$this->assertStringContainsString( 'Not delivered', $html );
		$this->assertStringContainsString( 'Not sent: box not ticked', $html );
		$this->assertStringContainsString( 'Record number: 501', $html );
		$this->assertStringContainsString( 'Fields sent: email, firstname', $html );
		$this->assertStringContainsString( 'Sent (already in HubSpot, left unchanged)', $html );
		$this->assertStringContainsString( 'Invalid property', $html );
		$this->assertStringContainsString( 'Resend all failed (3)', $html );
		$this->assertStringContainsString( 'Delete all failed (3)', $html );
	}

	public function test_a_sent_row_names_the_fields_left_out_by_label(): void {
		$this->assertStringNotContainsString( 'Left out:', $this->html(), 'Rows whose left_out is NULL show nothing new.' );
		$fields             = Fields::stored();
		$fields[2]['label'] = 'Company <b>';
		Fields::store( $fields );
		Entries::insert(
			array(
				'source'   => 'cf7',
				'form_id'  => 1,
				'created'  => gmdate( 'Y-m-d H:i:s' ),
				'status'   => 'sent',
				'crm'      => 'hubspot',
				'crm_id'   => '777',
				'crm_new'  => 1,
				'email'    => 'left@example.com',
				'fields'   => '["email"]',
				'left_out' => '["company","gone_key"]',
			)
		);
		$html = $this->html( array( 's' => 'left@example.com' ) );
		$this->assertStringContainsString( 'Left out: Company &lt;b&gt;, gone_key', $html );
		$this->assertStringContainsString( 'Sent (created)', $html );
	}

	public function test_an_inactive_plugin_shows_its_name_not_its_source() {
		// Contact Form 7 is loaded in this suite, so its inactive label is checked through Forms::label().
		$this->assertSame( 'Contact Form 7', Forms::label( 'cf7' ) );
		$this->assertSame( 'gravityforms', Forms::label( 'gravityforms' ) );

		// A source outside Forms::KNOWN has no plugin to name, so the raw source is shown.
		Entries::insert(
			array(
				'source'     => 'gravityforms',
				'form_id'    => 7,
				'created'    => gmdate( 'Y-m-d H:i:s' ),
				'status'     => 'failed',
				'crm'        => 'hubspot',
				'email'      => 'wp@example.com',
				'payload'    => null,
				'reason'     => 'rejected',
				'attempts'   => 1,
				'last_code'  => 400,
				'last_error' => 'Invalid property',
			)
		);
		$html = $this->html();
		$this->assertStringContainsString( 'gravityforms (inactive)', $html );
	}

	public function test_the_email_column_is_primary_and_holds_the_row_actions_and_state() {
		$html   = $this->html( array( 'status' => 'failed' ) );
		$emails = $this->cells( $html, 'email' );
		$this->assertCount( 3, $emails );
		foreach ( $emails as $cell ) {
			$this->assertStringContainsString( 'column-primary', $cell[0] );
			$this->assertStringContainsString( 'data-perfcrm-action="/entries/resend"', $cell[1] );
			$this->assertStringContainsString( 'data-perfcrm-action="/entries/delete"', $cell[1] );
			$this->assertMatchesRegularExpression( '/<span class="perfcrm-state-inline">(Refused by HubSpot|Not delivered)<\/span>/', $cell[1] );
		}
		$times = $this->cells( $html, 'created' );
		$this->assertCount( 3, $times );
		foreach ( $times as $cell ) {
			$this->assertStringNotContainsString( 'column-primary', $cell[0] );
			$this->assertStringNotContainsString( 'data-perfcrm-action', $cell[1] );
		}
	}

	public function test_skipped_rows_show_a_dash_for_the_email() {
		$html = $this->html( array( 'status' => 'skipped' ) );
		$this->assertSame( 2, substr_count( $html, '>—<span class="perfcrm-state-inline">' ) );
	}

	public function test_the_three_states() {
		$none = $this->html( array( 's' => 'nobody@example.com' ) );
		$this->assertStringContainsString( 'No entries match.', $none );
		$this->assertStringContainsString( 'Clear filters', $none );

		$filter = static fn( $sql ) => str_contains( $sql, 'ORDER BY created DESC' ) ? 'SELECT nothing FROM missing_table' : $sql;
		add_filter( 'query', $filter );
		$error  = $this->html();
		remove_filter( 'query', $filter );
		$this->assertStringContainsString( 'The entries could not be loaded:', $error );

		Entries::delete_all();
		$this->assertStringContainsString( 'No entries yet. Entries appear here when a mapped form is submitted.', $this->html() );
	}

	public function test_without_a_connection_delete_is_offered_and_resend_is_not() {
		$html = $this->html( array(), false );
		$this->assertStringContainsString( 'Delete', $html );
		$this->assertStringNotContainsString( '/entries/resend', $html );
		$this->assertStringNotContainsString( 'value="resend"', $html );
		$this->assertStringContainsString( 'value="delete"', $html );
	}

	/**
	 * Render the whole Entries tab once and return the queries of ours it made, as SPEC §10 counts them.
	 *
	 * @return array<int, array> Each query as WordPress logs it: SQL, time, caller list.
	 */
	private function our_queries(): array {
		global $wpdb;
		if ( ! defined( 'SAVEQUERIES' ) ) {
			define( 'SAVEQUERIES', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own constant.
		}
		if ( ! SAVEQUERIES ) {
			$this->markTestSkipped( 'SAVEQUERIES is defined false.' );
		}
		$_GET['tab'] = 'entries';
		wp_cache_flush();
		wp_load_alloptions(); // A real request has loaded these before our screen renders: not ours to count.
		$wpdb->queries = array();
		ob_start();
		Screen::render();
		ob_end_clean();
		return array_filter(
			$wpdb->queries,
			static fn( $query ) => 1 === preg_match( '/Performant\\\\FormsToCrm\\\\(?!Tests\\\\)/', (string) $query[2] ) && false === strpos( (string) $query[2], 'ActionScheduler' ) // Action Scheduler (Fluent Forms bundles it) is not ours to budget.
		);
	}

	/**
	 * The failure message for a budget check: each of our queries and its caller.
	 *
	 * @param array<int, array> $ours The queries of ours.
	 */
	private function budget_message( array $ours ): string {
		return "Our queries:\n" . implode( "\n", array_map( static fn( $query ) => $query[0] . ' <- ' . $query[2], $ours ) );
	}

	public function test_the_tab_stays_within_twelve_queries_of_ours() {
		$ours = $this->our_queries();
		$this->assertLessThanOrEqual( 12, count( $ours ), $this->budget_message( $ours ) );
	}

	/**
	 * SPEC §10: 12 on a single site, 13 on multisite (core's `active_sitewide_plugins` read for the diagnostics block).
	 */
	public function test_the_tab_with_all_three_form_plugins_stays_within_budget() {
		if ( ! defined( 'WPCF7_VERSION' ) || ! defined( 'WPFORMS_VERSION' ) || ! defined( 'FLUENTFORM_VERSION' ) ) {
			$this->markTestSkipped( 'Contact Form 7, WPForms and Fluent Forms must all be active.' );
		}
		// One lab form in each plugin (the fixture the Playwright suite uses), with one entry from each.
		$fluent_before = array_column( Forms::get( 'fluentforms' )->forms(), 'id' );
		$forms         = array_intersect_key( require dirname( __DIR__ ) . '/fixtures/forms-to-crm.php', array_flip( array( 'cf7', 'wpforms', 'fluentforms' ) ) );
		Entries::delete_all();
		foreach ( $forms as $source => $form_id ) {
			Entries::insert(
				array(
					'source'  => $source,
					'form_id' => $form_id,
					'created' => gmdate( 'Y-m-d H:i:s' ),
					'status'  => 'queued',
					'crm'     => 'hubspot',
					'email'   => $source . '@example.com',
				)
			);
		}
		$this->assertCount( 3, $forms, 'The fixture must give one form in each of the three plugins.' );
		$ours = $this->our_queries();
		$this->forget_fluent_form( $forms['fluentforms'], $fluent_before );
		$this->assertLessThanOrEqual( is_multisite() ? 13 : 12, count( $ours ), $this->budget_message( $ours ) );
	}

	/**
	 * Delete the Fluent Forms lab form when this test created it. Fluent's tables are temporary tables in the
	 * test run, outside the test's transaction, so the row would outlive the test (MappingsTest expects no form 1).
	 *
	 * @param int        $form_id The lab form's id.
	 * @param array<int> $before  The Fluent form ids that existed before the test.
	 */
	private function forget_fluent_form( int $form_id, array $before ): void {
		global $wpdb;
		if ( in_array( $form_id, $before, true ) ) {
			return;
		}
		$wpdb->delete( $wpdb->prefix . 'fluentform_forms', array( 'id' => $form_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- test clean-up of another plugin's table.
		$wpdb->delete( $wpdb->prefix . 'fluentform_form_meta', array( 'form_id' => $form_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- as above.
	}
}
