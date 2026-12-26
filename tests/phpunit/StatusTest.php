<?php
/**
 * The status header's first lines and the screen's query budget (SPEC F7, §10).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Tests;

use Performant\FormsToCrm\Admin\Screen;
use Performant\FormsToCrm\Core\Clock;
use Performant\FormsToCrm\Entries;
use Performant\FormsToCrm\Lifecycle;
use Performant\FormsToCrm\Status;
use Performant\FormsToCrm\Tests\Support\RealTables;
use WP_UnitTestCase;

require_once __DIR__ . '/Support/RealTables.php';

/**
 * Covers Status and Admin\Screen.
 */
class StatusTest extends WP_UnitTestCase {

	use RealTables;

	/**
	 * The mapped form's id.
	 *
	 * @var int
	 */
	private int $form = 0;

	const EMPTY_STATE = 'Connect your CRM to start sending form entries. Nothing is stored or sent until you do.';

	public function set_up() {
		parent::set_up();
		if ( ! defined( 'WPCF7_VERSION' ) ) {
			$this->markTestSkipped( 'Contact Form 7 is not active.' );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->use_real_tables();
		Lifecycle::ensure_installed();
		Entries::delete_all();
		foreach ( array( 'perfcrm_token', 'perfcrm_connection', 'perfcrm_fields', 'perfcrm_mappings', 'perfcrm_state', 'perfcrm_settings' ) as $option ) {
			delete_option( $option );
		}
	}

	public function tear_down() {
		Entries::delete_all();
		parent::tear_down();
	}

	/**
	 * Store a connection.
	 *
	 * @param string      $state  `connected` or `broken`.
	 * @param string|null $reason The broken reason.
	 */
	private function connect( string $state = 'connected', ?string $reason = null ): void {
		update_option( 'perfcrm_token', 'test-token-xxxxxxxxxxxxxxxxxxxx', false );
		update_option(
			'perfcrm_connection',
			array(
				'crm'          => 'hubspot',
				'state'        => $state,
				'reason'       => $reason,
				'connected_at' => Clock::mysql(),
			),
			false
		);
	}

	/**
	 * Store one mapping, on or off.
	 *
	 * @param bool $on Whether it is on.
	 */
	private function map( bool $on = true ): void {
		$template = \WPCF7_ContactForm::get_template();
		$template->set_title( 'Contact' );
		$template->set_properties( array( 'form' => '[email* your-email] [submit]' ) );
		$this->form = (int) $template->save();
		update_option(
			'perfcrm_mappings',
			array(
				'cf7:' . $this->form => array(
					'source'      => 'cf7',
					'form_id'     => $this->form,
					'crm'         => 'hubspot',
					'on'          => $on,
					'email_field' => 'your-email',
					'pairs'       => array(),
				),
			),
			false
		);
	}

	/**
	 * Add rows.
	 *
	 * @param string $status   Status.
	 * @param int    $count    How many.
	 * @param int    $age      Seconds since created and next_try.
	 * @param string $sent_at  For sent rows.
	 */
	private function rows( string $status, int $count, int $age = 0, string $sent_at = '' ): void {
		for ( $i = 0; $i < $count; $i++ ) {
			Entries::insert(
				array(
					'source'   => 'cf7',
					'form_id'  => 1,
					'crm'      => 'hubspot',
					'created'  => Clock::mysql( Clock::now() - $age ),
					'next_try' => Clock::mysql( Clock::now() - $age ),
					'status'   => $status,
					'sent_at'  => '' === $sent_at ? null : $sent_at,
				)
			);
		}
	}

	/**
	 * Merge into perfcrm_state.
	 *
	 * @param array<string, mixed> $values Values.
	 */
	private function state( array $values ): void {
		update_option( 'perfcrm_state', $values + (array) get_option( 'perfcrm_state', array() ), false );
	}

	public function test_not_connected_and_empty_gives_the_f1_sentence() {
		$this->assertSame(
			array(
				'colour' => 'grey',
				'text'   => self::EMPTY_STATE,
			),
			Status::header()
		);
	}

	public function test_not_connected_with_mappings_or_entries_gives_the_grey_counts() {
		$this->map();
		$this->rows( 'queued', 2 );
		$header = Status::header();
		$this->assertSame( 'grey', $header['colour'] );
		$this->assertSame( 'No CRM is connected. 2 entries are waiting and 1 form is mapped. Connect again to send them.', $header['text'] );
	}

	public function test_singular_counts_read_as_one_entry_and_one_form() {
		$this->map();
		$this->rows( 'queued', 1 );
		$this->assertSame( 'No CRM is connected. 1 entry is waiting and 1 form is mapped. Connect again to send them.', Status::header()['text'] );

		$this->connect( 'broken', 'token' );
		$this->assertStringContainsString( '1 entry is waiting and will be sent', Status::header()['text'] );

		$this->connect();
		$this->state( array( 'paused_until' => Clock::mysql( Clock::now() + 600 ) ) );
		$this->assertStringEndsWith( '1 entry is waiting.', Status::header()['text'] );

		$this->state( array( 'paused_until' => null ) );
		Entries::delete_all();
		$this->rows( 'queued', 1, 1800 );
		$this->assertStringStartsWith( '1 entry is waiting, but the site\'s scheduler has not run.', Status::header()['text'] );

		$this->state( array( 'paused_until' => null ) );
		Entries::delete_all();
		$this->connect();
		$this->map();
		$this->rows( 'sent', 1, 0, Clock::mysql() );
		$this->assertSame( 'Connected to HubSpot. 1 entry sent in the last 30 days.', Status::header()['text'] );
	}

	public function test_a_table_that_cannot_be_created_is_red_and_wins() {
		global $wpdb;
		$table = Entries::table();
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
		delete_option( 'perfcrm_db_version' );
		$this->connect( 'broken', 'token' );
		$break = static function ( $query ) use ( $table ) {
			return 0 === strpos( ltrim( $query ), 'CREATE TABLE' ) ? str_replace( $table, 'perfcrm entries', $query ) : $query;
		};
		add_filter( 'query', $break );
		$header = Status::header();
		remove_filter( 'query', $break );

		$this->assertSame( 'red', $header['colour'] );
		$this->assertStringStartsWith( 'The plugin\'s table could not be created: ', $header['text'] );
		$this->assertTrue( Lifecycle::ensure_installed(), 'The next visit tries again.' );
	}

	public function test_broken_is_red_by_reason_and_wins_over_failed() {
		$this->connect( 'broken', 'token' );
		$this->rows( 'queued', 3 );
		$this->rows( 'failed', 1 );
		$header = Status::header();
		$this->assertSame( 'red', $header['colour'] );
		$this->assertSame( 'HubSpot rejected the saved token. 3 entries are waiting and will be sent when you connect again. They are kept for 30 days.', $header['text'] );
		$this->assertStringContainsString( 'tab=connection', $header['link']['url'] );

		$this->connect( 'broken', 'scope' );
		update_option( 'perfcrm_settings', array( 'retention_days' => 7 ), false );
		$this->assertSame( 'The HubSpot app is missing the permission crm.objects.contacts.write. 3 entries are waiting and will be sent when you connect again. They are kept for 7 days.', Status::header()['text'] );
	}

	public function test_failed_is_red_and_wins_over_paused() {
		$this->connect();
		$this->map();
		$this->rows( 'failed', 2 );
		$this->state( array( 'paused_until' => Clock::mysql( Clock::now() + 600 ) ) );
		$this->assertSame(
			array(
				'colour' => 'red',
				'text'   => '2 entries could not be delivered.',
				'link'   => array(
					'url'   => admin_url( 'tools.php?page=performant-forms-to-crm&tab=entries&status=failed' ),
					'label' => 'See them',
				),
				'action' => array(
					'label'  => 'Resend all failed',
					'route'  => '/entries/resend',
					'method' => 'POST',
					'body'   => array( 'failed' => true ),
				),
			),
			Status::header()
		);
	}

	public function test_paused_is_amber_and_wins_over_the_scheduler() {
		$this->connect();
		$this->map();
		$this->rows( 'queued', 2, 3600 );
		$until = Clock::now() + 600;
		$this->state( array( 'paused_until' => Clock::mysql( $until ) ) );
		$header = Status::header();
		$this->assertSame( 'amber', $header['colour'] );
		$this->assertSame( 'HubSpot asked us to slow down. Sending resumes at ' . Status::local_time( $until ) . '. 2 entries are waiting.', $header['text'] );
	}

	public function test_a_scheduler_that_has_not_run_is_amber_with_send_now() {
		$this->connect();
		$this->map();
		$this->rows( 'queued', 2, 1800 );
		$header = Status::header();
		$this->assertSame( 'amber', $header['colour'] );
		$this->assertSame( '2 entries are waiting, but the site\'s scheduler has not run. Press Send now, and check that WP-Cron works on this site.', $header['text'] );
		$this->assertSame( '/send', $header['action']['route'] );
		$this->assertSame( 'POST', $header['action']['method'] );

		$this->state( array( 'last_run' => Clock::mysql( Clock::now() - 60 ) ) );
		$this->assertStringNotContainsString( 'scheduler', Status::header()['text'], 'A recent run clears it.' );
	}

	public function test_retry_entries_are_amber() {
		$this->connect();
		$this->map();
		$this->rows( 'retry', 1, -600 );
		$header = Status::header();
		$this->assertSame( 'amber', $header['colour'] );
		$this->assertStringStartsWith( '1 entry will be tried again; the next at ', $header['text'] );
	}

	public function test_connected_without_a_mapping_on_is_amber() {
		$this->connect();
		$this->map( false );
		$this->assertSame(
			array(
				'colour' => 'amber',
				'text'   => 'Connected to HubSpot. Map a form to start sending.',
			),
			Status::header()
		);
	}

	public function test_connected_with_a_mapping_is_green() {
		$this->connect();
		$this->map();
		$this->rows( 'sent', 2, 0, Clock::mysql() );
		$this->rows( 'sent', 1, 0, Clock::mysql( Clock::now() - 40 * DAY_IN_SECONDS ) );
		$this->assertSame( 'Connected to HubSpot. 2 entries sent in the last 30 days.', Status::header()['text'] );

		$last = Clock::mysql();
		$this->state( array( 'last_success' => $last ) );
		$header = Status::header();
		$this->assertSame( 'green', $header['colour'] );
		$this->assertSame( 'Connected to HubSpot. 2 entries sent in the last 30 days. Last sent ' . Status::local_time( $last ) . '.', $header['text'] );
	}

	public function test_dropped_is_red_with_dismiss_and_the_retention_days() {
		$this->connect();
		$this->map();
		$this->state( array( 'dropped' => 3 ) );
		$header = Status::header();
		$this->assertSame( 'red', $header['colour'] );
		$this->assertSame( '3 undelivered entries were deleted, at the 10,000-entry limit or after 30 days.', $header['text'] );
		$this->assertSame( 'Dismiss', $header['action']['label'] );
		$this->assertSame( '/settings', $header['action']['route'] );
		update_option( 'perfcrm_settings', array( 'retention_days' => 7 ), false );
		$this->assertStringContainsString( 'after 7 days.', Status::header()['text'] );
		$this->state( array( 'dropped' => 1 ) );
		$this->assertStringStartsWith( '1 undelivered entry was deleted', Status::header()['text'] );
	}

	public function test_failed_beats_dropped_and_dropped_beats_a_pause() {
		$this->connect();
		$this->map();
		$this->state( array( 'dropped' => 3 ) );
		$this->state( array( 'paused_until' => Clock::mysql( Clock::now() + 600 ) ) );
		$this->assertStringContainsString( 'undelivered entries were deleted', Status::header()['text'] );
		$this->rows( 'failed', 3 );
		$this->assertStringContainsString( 'could not be delivered', Status::header()['text'] );
	}

	public function test_a_form_that_needs_attention_is_amber_with_a_link_to_the_forms_tab() {
		$this->connect();
		$this->map();
		$template = \WPCF7_ContactForm::get_instance( $this->form );
		$template->set_properties( array( 'form' => '[text other] [submit]' ) );
		$template->save();
		$header = Status::header();
		$this->assertSame( 'amber', $header['colour'] );
		$this->assertSame( '1 form needs attention.', $header['text'] );
		$this->assertStringContainsString( 'tab=forms', $header['link']['url'] );

		$this->rows( 'retry', 1, -600 );
		$this->assertStringContainsString( 'will be tried again', Status::header()['text'] );
		Entries::delete_all();

		$template->set_properties( array( 'form' => '[email* your-email] [submit]' ) );
		$template->save();
		$this->assertSame( 'green', Status::header()['colour'] );
	}

	public function test_an_off_mapping_that_needs_attention_counts_and_not_connected_stays_grey() {
		$this->map( false );
		$template = \WPCF7_ContactForm::get_instance( $this->form );
		$template->set_properties( array( 'form' => '[text other]' ) );
		$template->save();
		$this->assertSame( 'grey', Status::header()['colour'] );
		$this->connect();
		$this->assertSame( '1 form needs attention.', Status::header()['text'] );
	}

	public function test_the_entries_tab_header_does_not_repeat_resend_all_failed() {
		$this->connect();
		$this->map();
		$this->rows( 'failed', 2 );
		$render = static function ( string $tab ): string {
			$_GET['tab'] = $tab; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			ob_start();
			Screen::render();
			$html = (string) ob_get_clean();
			unset( $_GET['tab'] );
			return $html;
		};
		$header = static function ( string $html ): string {
			preg_match( '/<div class="perfcrm-status.*?<\/div>/s', $html, $found );
			return $found[0] ?? '';
		};

		$entries = $render( 'entries' );
		$this->assertStringContainsString( '2 entries could not be delivered.', $header( $entries ) );
		$this->assertStringContainsString( 'See them', $header( $entries ) );
		$this->assertStringNotContainsString( 'Resend all failed', $header( $entries ), 'The Entries tab already offers it above the table.' );
		$this->assertStringContainsString( 'Resend all failed (2)', $entries );

		$this->assertStringContainsString( 'Resend all failed', $header( $render( 'forms' ) ), 'The other tabs keep the header\'s button.' );
	}

	public function test_the_entries_tab_keeps_dismiss_and_send_now_in_the_header() {
		$this->connect();
		$this->map();
		$render = static function ( string $tab ): string {
			$_GET['tab'] = $tab; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			ob_start();
			Screen::render();
			$html = (string) ob_get_clean();
			unset( $_GET['tab'] );
			return $html;
		};
		$header = static function ( string $html ): string {
			preg_match( '/<div class="perfcrm-status.*?<\/div>/s', $html, $found );
			return $found[0] ?? '';
		};

		$this->state( array( 'dropped' => 3 ) );
		$this->assertStringContainsString( 'Dismiss', $header( $render( 'entries' ) ), 'Dismiss stays on the Entries tab; only Resend all failed is removed there.' );

		$this->state( array( 'dropped' => 0 ) );
		$this->rows( 'queued', 2, 1800 );
		$this->assertStringContainsString( 'Send now', $header( $render( 'entries' ) ), 'Send now stays on the Entries tab.' );
	}

	public function test_the_foot_shows_on_the_empty_state_and_on_every_tab() {
		$render = static function ( string $tab = '' ): string {
			$_GET['tab'] = $tab; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			ob_start();
			Screen::render();
			return (string) ob_get_clean();
		};
		$html   = $render();
		$this->assertStringContainsString( 'Keep settings when the plugin is deleted', $html );
		$this->assertDoesNotMatchRegularExpression( '/name="keep_data"[^>]*checked/', $html );
		$this->assertMatchesRegularExpression( '/<option value="30" selected=\'selected\'>30 days/', $html );

		$this->connect();
		$this->map();
		update_option( 'perfcrm_keep_data', '1', false );
		// One entry, so the Entries tab renders its table and not its empty text.
		Entries::insert(
			array(
				'source'   => 'contact-form-7',
				'form_id'  => 1,
				'crm'      => 'hubspot',
				'created'  => Clock::mysql(),
				'next_try' => Clock::mysql(),
				'status'   => 'sent',
				'email'    => 'visitor@example.com',
			)
		);
		foreach ( array( 'connection', 'forms', 'entries' ) as $tab ) {
			$html = $render( $tab );
			$this->assertMatchesRegularExpression( '/name="keep_data"[^>]*checked/', $html, $tab );
			$this->assertStringContainsString( 'name="retention_days"', $html, $tab );
		}
		$this->assertStringContainsString( 'visitor@example.com', $render( 'entries' ), 'The Entries tab should render its table.' );
		unset( $_GET['tab'] );
		Entries::delete_all();
	}

	public function test_get_status_has_no_token() {
		$this->connect();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$response = rest_do_request( new \WP_REST_Request( 'GET', '/performant-crm/v1/status' ) );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( array( 'header', 'counts', 'job' ), array_keys( $data ) );
		$this->assertStringNotContainsString( 'test-token', (string) wp_json_encode( $data ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, rest_do_request( new \WP_REST_Request( 'GET', '/performant-crm/v1/status' ) )->get_status() );
	}

	public function test_the_screen_with_no_data_stays_within_twelve_queries_of_ours() {
		global $wpdb;
		if ( ! defined( 'SAVEQUERIES' ) ) {
			define( 'SAVEQUERIES', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own constant.
		}
		if ( ! SAVEQUERIES ) {
			$this->markTestSkipped( 'SAVEQUERIES is defined false.' );
		}
		wp_cache_flush();
		$wpdb->queries = array();
		ob_start();
		Screen::render();
		$html = (string) ob_get_clean();
		$ours = array_filter(
			$wpdb->queries,
			static fn( $query ) => 1 === preg_match( '/Performant\\\\FormsToCrm\\\\(?!Tests\\\\)/', (string) $query[2] ) && false === strpos( (string) $query[2], 'ActionScheduler' ) // Action Scheduler (Fluent Forms bundles it) is not ours to budget.
		);
		$this->assertGreaterThan( 0, count( $ours ), 'The filter matched none of our queries, so the budget below would prove nothing.' );
		$this->assertLessThanOrEqual( 12, count( $ours ), sprintf( 'Our queries on the empty screen: %d (budget 12).', count( $ours ) ) );
		$this->assertStringContainsString( self::EMPTY_STATE, $html );
		$this->assertStringNotContainsString( 'nav-tab', $html, 'The empty state has no tabs.' );
	}

	public function test_the_connected_screen_with_the_block_stays_within_twelve_queries_of_ours() {
		global $wpdb;
		if ( ! defined( 'SAVEQUERIES' ) ) {
			define( 'SAVEQUERIES', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own constant.
		}
		if ( ! SAVEQUERIES ) {
			$this->markTestSkipped( 'SAVEQUERIES is defined false.' );
		}
		update_option( 'perfcrm_token', 'pat-na1-TESTTOKEN-0000000000', false );
		update_option(
			'perfcrm_connection',
			array(
				'crm'          => 'hubspot',
				'state'        => 'connected',
				'company'      => 'acme',
				'connected_at' => Clock::mysql(),
			),
			false
		);
		update_option(
			'perfcrm_mappings',
			array(
				'contact-form-7:1' => array(
					'source'  => 'contact-form-7',
					'form_id' => 1,
					'on'      => true,
					'pairs'   => array(),
				),
			),
			false
		);
		Entries::insert(
			array(
				'source'   => 'contact-form-7',
				'form_id'  => 1,
				'crm'      => 'hubspot',
				'created'  => Clock::mysql(),
				'next_try' => Clock::mysql(),
				'status'   => 'sent',
				'email'    => 'visitor@example.com',
			)
		);
		$_GET['tab'] = 'entries';
		wp_cache_flush();
		$wpdb->queries = array();
		ob_start();
		Screen::render();
		$html = (string) ob_get_clean();
		unset( $_GET['tab'] );
		$ours = array_filter(
			$wpdb->queries,
			static fn( $query ) => 1 === preg_match( '/Performant\\\\FormsToCrm\\\\(?!Tests\\\\)/', (string) $query[2] ) && false === strpos( (string) $query[2], 'ActionScheduler' ) // Action Scheduler (Fluent Forms bundles it) is not ours to budget.
		);
		$this->assertGreaterThan( 0, count( $ours ) );
		$this->assertLessThanOrEqual( 12, count( $ours ), sprintf( 'Our queries on the connected screen: %d (budget 12).', count( $ours ) ) );
		$this->assertStringContainsString( 'perfcrm-diagnostics', $html );
		$this->assertStringContainsString( 'Keep settings when the plugin is deleted', $html, 'The measured page must include the foot.' );
		foreach ( array( 'perfcrm_token', 'perfcrm_connection', 'perfcrm_mappings' ) as $option ) {
			delete_option( $option );
		}
		Entries::delete_all();
	}
}
