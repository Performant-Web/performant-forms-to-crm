<?php
/**
 * Connect, Disconnect, Refresh fields and the switch, through the REST routes and the CRM lab (SPEC F1).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Tests;

use Performant\FormsToCrm\Connection;
use Performant\FormsToCrm\Core\Clock;
use Performant\FormsToCrm\Core\Jobs;
use Performant\FormsToCrm\Entries;
use Performant\FormsToCrm\Lifecycle;
use Performant\FormsToCrm\Tests\Support\RealTables;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

require_once __DIR__ . '/Support/RealTables.php';

/**
 * Covers Connection, Crm\HubSpot's connect call and Rest's connection routes.
 */
class ConnectionTest extends WP_UnitTestCase {

	use RealTables;

	const TOKEN   = 'test-token-xxxxxxxxxxxxxxxxxxxx';
	const OPTIONS = array( 'perfcrm_token', 'perfcrm_connection', 'perfcrm_fields' );

	public function set_up() {
		parent::set_up();
		$this->use_real_tables();
		Lifecycle::ensure_installed();
		Entries::delete_all();
		perfcrm_lab_reset();
		foreach ( array_merge( self::OPTIONS, array( 'perfcrm_mappings', 'perfcrm_state', 'perfcrm_log' ) ) as $option ) {
			delete_option( $option );
		}
		wp_clear_scheduled_hook( Jobs::HOOK_PREFIX . 'send' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		Entries::delete_all();
		perfcrm_lab_reset();
		wp_clear_scheduled_hook( Jobs::HOOK_PREFIX . 'send' );
		parent::tear_down();
	}

	/**
	 * Call a route.
	 *
	 * @param string               $method Method.
	 * @param string               $route  Route under our namespace.
	 * @param array<string, mixed> $params Body parameters.
	 */
	private function call( string $method, string $route, array $params = array() ): WP_REST_Response {
		$request = new WP_REST_Request( $method, '/performant-crm/v1' . $route );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		$response = rest_do_request( $request );
		$body     = wp_json_encode( rest_get_server()->response_to_data( $response, false ) );
		$this->assertStringNotContainsString( self::TOKEN, (string) $body, 'The token is never in an answer.' );
		return $response;
	}

	/**
	 * Connect HubSpot.
	 *
	 * @param array<string, mixed> $extra More parameters.
	 */
	private function connect( array $extra = array() ): WP_REST_Response {
		return $this->call(
			'POST',
			'/connection',
			$extra + array(
				'crm'   => 'hubspot',
				'token' => self::TOKEN,
			)
		);
	}

	/**
	 * Store mappings and undelivered entries made for a CRM.
	 *
	 * @param string $crm      The CRM.
	 * @param int    $mappings How many mappings.
	 * @param int    $entries  How many queued entries.
	 */
	private function seed( string $crm, int $mappings, int $entries ): void {
		$stored = array();
		for ( $i = 1; $i <= $mappings; $i++ ) {
			$stored[] = array(
				'source'  => 'cf7',
				'form_id' => $i,
				'crm'     => $crm,
			);
		}
		update_option( 'perfcrm_mappings', $stored, false );
		for ( $i = 0; $i < $entries; $i++ ) {
			Entries::insert(
				array(
					'source'  => 'cf7',
					'form_id' => 1,
					'created' => gmdate( 'Y-m-d H:i:s' ),
					'status'  => 'queued',
					'crm'     => $crm,
				)
			);
		}
	}

	private function assert_nothing_stored(): void {
		foreach ( self::OPTIONS as $option ) {
			$this->assertFalse( get_option( $option ), $option );
		}
	}

	public function test_connect_stores_the_three_options_with_one_request(): void {
		$response = $this->connect();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'Connected to HubSpot. 8 contact fields found.', $response->get_data()['message'] );
		$this->assertSame( 8, $response->get_data()['field_count'] );
		$this->assertSame( self::TOKEN, get_option( 'perfcrm_token' ) );
		$this->assertSame( 'connected', get_option( 'perfcrm_connection' )['state'] );
		$this->assertCount( 8, get_option( 'perfcrm_fields' )['fields'] );
		$requests = perfcrm_lab_requests();
		$this->assertCount( 1, $requests );
		$this->assertSame( 'api.hubapi.com', $requests[0]['host'] );
		$this->assertSame( '/crm/v3/properties/contacts', $requests[0]['path'] );
		$this->assertTrue( Connection::is_connected() );
		$this->assertArrayNotHasKey( 'token', Connection::get() );
	}

	public function test_the_token_options_are_not_autoloaded(): void {
		$this->connect();
		global $wpdb;
		foreach ( self::OPTIONS as $option ) {
			$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $option ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->assertContains( $autoload, array( 'no', 'off' ), $option );
		}
	}

	/**
	 * F1's table.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function failures(): array {
		return array(
			'401'     => array( '401', 'HubSpot rejected this token. Copy it again from HubSpot; it may have been rotated or deleted.' ),
			'403'     => array( '403', 'This HubSpot app is missing the permission crm.objects.contacts.write. Add it to the app, then connect again.' ),
			'429'     => array( '429', 'HubSpot is limiting requests right now. Try again in a minute.' ),
			'500'     => array( '500', 'Could not reach HubSpot: 500.' ),
			'timeout' => array( 'timeout', 'Could not reach HubSpot: cURL error 28: Operation timed out.' ),
		);
	}

	/**
	 * Each failed answer shows F1's message and stores nothing.
	 *
	 * @dataProvider failures
	 *
	 * @param string $answer  The lab's answer.
	 * @param string $message F1's message.
	 */
	public function test_a_failed_connect_stores_nothing( string $answer, string $message ): void {
		perfcrm_lab_set( array( 'queue' => array( $answer ) ) );
		$response = $this->connect();

		$this->assertSame( 502, $response->get_status() );
		$this->assertSame( 'perfcrm_crm_error', $response->as_error()->get_error_code() );
		$this->assertSame( $message, $response->as_error()->get_error_message() );
		$this->assert_nothing_stored();
	}

	public function test_a_bad_token_is_refused_without_a_request(): void {
		foreach ( array( str_repeat( 'a', 19 ), 'test-token-xxxx xxxxxxxxxxxxxx' ) as $token ) {
			$response = $this->connect( array( 'token' => $token ) );
			$this->assertSame( 400, $response->get_status() );
			$this->assertSame( 'perfcrm_bad_input', $response->as_error()->get_error_code() );
		}
		$this->assertSame( 400, $this->connect( array( 'crm' => 'salesforce' ) )->get_status() );
		$this->assertSame( array(), perfcrm_lab_requests() );
		$this->assert_nothing_stored();
	}

	public function test_disconnect_removes_the_token_and_keeps_mappings_and_entries(): void {
		$this->connect();
		$this->seed( 'hubspot', 2, 3 );

		$this->assertSame( 200, $this->call( 'DELETE', '/connection' )->get_status() );

		$this->assert_nothing_stored();
		$this->assertCount( 2, get_option( 'perfcrm_mappings' ) );
		$this->assertSame( 3, Entries::count_undelivered() );
		$this->assertSame( 200, $this->call( 'DELETE', '/connection' )->get_status(), 'Also when not connected.' );
	}

	public function test_a_switch_needs_confirming(): void {
		$this->seed( 'pipedrive', 2, 3 );
		$response = $this->connect();

		$this->assertSame( 409, $response->get_status() );
		$error = $response->as_error();
		$this->assertSame( 'perfcrm_switch_needs_confirm', $error->get_error_code() );
		$data = $error->get_error_data();
		$this->assertSame( 'pipedrive', $data['old_crm'] );
		$this->assertSame( 2, $data['mappings'] );
		$this->assertSame( 3, $data['entries'] );
		$this->assertSame( array(), perfcrm_lab_requests() );
		$this->assert_nothing_stored();
		$this->assertCount( 2, get_option( 'perfcrm_mappings' ) );
		$this->assertSame( 3, Entries::count_undelivered() );
	}

	public function test_a_switch_names_the_entries_crm_without_mappings(): void {
		$this->seed( 'pipedrive', 0, 1 );
		$data = $this->connect()->as_error()->get_error_data();
		$this->assertSame( 'pipedrive', $data['old_crm'] );
	}

	public function test_a_confirmed_switch_that_fails_changes_nothing(): void {
		$this->seed( 'pipedrive', 2, 3 );
		perfcrm_lab_set( array( 'queue' => array( '401' ) ) );

		$this->assertSame( 502, $this->connect( array( 'confirm_switch' => true ) )->get_status() );

		$this->assert_nothing_stored();
		$this->assertCount( 2, get_option( 'perfcrm_mappings' ) );
		$this->assertSame( 3, Entries::count_undelivered() );
	}

	public function test_a_confirmed_switch_deletes_mappings_and_entries(): void {
		$this->seed( 'pipedrive', 2, 3 );

		$this->assertSame( 200, $this->connect( array( 'confirm_switch' => true ) )->get_status() );

		$this->assertFalse( get_option( 'perfcrm_mappings' ) );
		$this->assertSame( array(), Entries::count_by_status() );
		$this->assertSame( 'hubspot', Connection::crm() );
	}

	public function test_reconnecting_the_same_crm_keeps_mappings_and_entries(): void {
		$this->seed( 'hubspot', 2, 3 );
		$this->assertSame( 200, $this->connect()->get_status() );
		$this->assertCount( 2, get_option( 'perfcrm_mappings' ) );
		$this->assertSame( 3, Entries::count_undelivered() );
	}

	public function test_a_connect_clears_the_pause_and_wakes_the_sender(): void {
		update_option(
			'perfcrm_state',
			array(
				'paused_until'    => Clock::now() + 3600,
				'consecutive_429' => 3,
				'dropped'         => 2,
			),
			false
		);

		$this->connect();

		$state = get_option( 'perfcrm_state' );
		$this->assertEmpty( $state['paused_until'] ?? null );
		$this->assertEmpty( $state['consecutive_429'] ?? null );
		$this->assertSame( 2, $state['dropped'] );
		$next = Jobs::next_run( 'send' );
		$this->assertNotNull( $next );
		$this->assertLessThanOrEqual( Clock::now(), $next );
	}

	public function test_refresh_needs_a_connection(): void {
		$response = $this->call( 'POST', '/fields/refresh' );
		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'perfcrm_not_connected', $response->as_error()->get_error_code() );
	}

	public function test_refresh_replaces_the_fields(): void {
		$this->connect();
		update_option( 'perfcrm_fields', array( 'fields' => array() ), false );

		$response = $this->call( 'POST', '/fields/refresh' );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 8, $response->get_data()['field_count'] );
		$this->assertCount( 8, get_option( 'perfcrm_fields' )['fields'] );
	}

	/**
	 * Refresh fields answering 401 or 403 breaks the connection (F4's rule).
	 *
	 * @dataProvider broken_answers
	 *
	 * @param string $answer The lab's answer.
	 * @param string $reason The broken reason.
	 */
	public function test_refresh_breaks_the_connection( string $answer, string $reason ): void {
		$this->connect();
		perfcrm_lab_set( array( 'queue' => array( $answer ) ) );

		$this->assertSame( 502, $this->call( 'POST', '/fields/refresh' )->get_status() );

		$connection = get_option( 'perfcrm_connection' );
		$this->assertSame( 'broken', $connection['state'] );
		$this->assertSame( $reason, $connection['reason'] );
		$this->assertFalse( Connection::is_connected() );
	}

	/**
	 * F4's rule for Refresh fields.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function broken_answers(): array {
		return array(
			'401' => array( '401', 'token' ),
			'403' => array( '403', 'scope' ),
		);
	}

	public function test_refresh_on_500_keeps_the_connection(): void {
		$this->connect();
		perfcrm_lab_set( array( 'queue' => array( '500' ) ) );
		$this->assertSame( 502, $this->call( 'POST', '/fields/refresh' )->get_status() );
		$this->assertTrue( Connection::is_connected() );
	}

	public function test_subscribers_and_anonymous_users_are_refused(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->connect()->get_status() );
		$this->assertSame( 403, $this->call( 'DELETE', '/connection' )->get_status() );
		$this->assertSame( 403, $this->call( 'POST', '/fields/refresh' )->get_status() );

		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->connect()->get_status() );
		$this->assertSame( 401, $this->call( 'DELETE', '/connection' )->get_status() );
		$this->assertSame( 401, $this->call( 'POST', '/fields/refresh' )->get_status() );

		$this->assertSame( array(), perfcrm_lab_requests() );
		$this->assert_nothing_stored();
	}

	public function test_the_token_is_not_in_the_event_log(): void {
		$this->connect();
		perfcrm_lab_set( array( 'queue' => array( '401' ) ) );
		$this->call( 'POST', '/fields/refresh' );
		$this->call( 'DELETE', '/connection' );

		$log = (string) wp_json_encode( get_option( 'perfcrm_log' ) );
		$this->assertStringContainsString( 'connection', $log );
		$this->assertStringNotContainsString( self::TOKEN, $log );
	}

	/**
	 * Connect Pipedrive.
	 *
	 * @param array<string, mixed> $extra More parameters.
	 */
	private function connect_pipedrive( array $extra = array() ): WP_REST_Response {
		return $this->connect(
			$extra + array(
				'crm'     => 'pipedrive',
				'company' => 'acme',
			)
		);
	}

	public function test_pipedrive_connect_stores_the_company_with_two_requests(): void {
		$response = $this->connect_pipedrive();

		$this->assertSame( 200, $response->get_status() );
		$this->assertMatchesRegularExpression( '/^Connected to Pipedrive\. \d+ contact fields found\.$/', $response->get_data()['message'] );
		$this->assertSame( 'acme', get_option( 'perfcrm_connection' )['company'] );
		$this->assertSame( 'pipedrive', Connection::crm() );
		$this->assertSame( self::TOKEN, get_option( 'perfcrm_token' ) );
		$requests = perfcrm_lab_requests();
		$this->assertCount( 2, $requests );
		foreach ( $requests as $request ) {
			$this->assertSame( 'acme.pipedrive.com', $request['host'] );
		}
	}

	public function test_a_bad_company_is_refused_without_a_request(): void {
		foreach ( array( 'acme.evil.com', 'Acme_1', '' ) as $company ) {
			$response = $this->connect_pipedrive( array( 'company' => $company ) );
			$this->assertSame( 400, $response->get_status(), $company );
			$this->assertSame( 'Enter the company address: the part before .pipedrive.com, in lower-case letters, digits and hyphens.', $response->as_error()->get_error_message() );
		}
		$this->assertSame( array(), perfcrm_lab_requests() );
		$this->assert_nothing_stored();
	}

	/**
	 * F1's table for Pipedrive.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function pipedrive_failures(): array {
		return array(
			'401'     => array( '401', 'Pipedrive rejected this token. Copy it again from Pipedrive; it may have been rotated or deleted.' ),
			'402'     => array( '402', 'Pipedrive says this company account is not open (a trial may have ended).' ),
			'404'     => array( '404', 'No Pipedrive company was found at acme.pipedrive.com. Check the company address.' ),
			'429'     => array( '429', 'Pipedrive is limiting requests right now. Try again in a minute.' ),
			'500'     => array( '500', 'Could not reach Pipedrive: 500.' ),
			'timeout' => array( 'timeout', 'Could not reach Pipedrive: cURL error 28: Operation timed out.' ),
		);
	}

	/**
	 * Each failed Pipedrive answer shows its message and stores nothing.
	 *
	 * @dataProvider pipedrive_failures
	 *
	 * @param string $answer  The lab's answer.
	 * @param string $message F1's message.
	 */
	public function test_a_failed_pipedrive_connect_stores_nothing( string $answer, string $message ): void {
		perfcrm_lab_set( array( 'queue' => array( $answer ) ) );
		$response = $this->connect_pipedrive();

		$this->assertSame( 502, $response->get_status() );
		$this->assertSame( $message, $response->as_error()->get_error_message() );
		$this->assert_nothing_stored();
	}

	public function test_a_switch_to_pipedrive_needs_confirming_and_then_deletes(): void {
		$this->seed( 'hubspot', 2, 3 );
		$response = $this->connect_pipedrive();
		$this->assertSame( 409, $response->get_status() );
		$data = $response->as_error()->get_error_data();
		$this->assertSame( 'hubspot', $data['old_crm'] );
		$this->assertSame( 2, $data['mappings'] );
		$this->assertSame( 3, $data['entries'] );
		$this->assertSame( array(), perfcrm_lab_requests() );

		perfcrm_lab_set( array( 'queue' => array( '401' ) ) );
		$this->assertSame( 502, $this->connect_pipedrive( array( 'confirm_switch' => true ) )->get_status() );
		$this->assertCount( 2, get_option( 'perfcrm_mappings' ) );
		$this->assertSame( 3, Entries::count_undelivered() );

		perfcrm_lab_set( array( 'queue' => array() ) );
		$this->assertSame( 200, $this->connect_pipedrive( array( 'confirm_switch' => true ) )->get_status() );
		$this->assertFalse( get_option( 'perfcrm_mappings' ) );
		$this->assertSame( array(), Entries::count_by_status() );
		$this->assertSame( 'pipedrive', Connection::crm() );
	}

	public function test_pipedrive_refresh_402_breaks_with_account_and_403_does_not(): void {
		$this->connect_pipedrive();
		perfcrm_lab_set( array( 'queue' => array( '403' ) ) );
		$this->assertSame( 502, $this->call( 'POST', '/fields/refresh' )->get_status() );
		$this->assertTrue( Connection::is_connected() );

		perfcrm_lab_set( array( 'queue' => array( '402' ) ) );
		$this->assertSame( 502, $this->call( 'POST', '/fields/refresh' )->get_status() );
		$connection = get_option( 'perfcrm_connection' );
		$this->assertSame( 'broken', $connection['state'] );
		$this->assertSame( 'account', $connection['reason'] );
	}
}
