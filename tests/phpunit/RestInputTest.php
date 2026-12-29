<?php
/**
 * Malformed bodies and refused users on every REST route (release gate, QUALITY §9).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Tests;

use Performant\FormsToCrm\Entries;
use Performant\FormsToCrm\Rest;
use Performant\FormsToCrm\Tests\Support\SendFixtures;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

require_once __DIR__ . '/Support/SendFixtures.php';

/**
 * Each route with a body answers 400 to a malformed one and leaves options and entries as they were.
 */
class RestInputTest extends WP_UnitTestCase {

	use SendFixtures;

	/**
	 * Id of the Contact Form 7 form, 0 when it is not active.
	 *
	 * @var int
	 */
	private int $form = 0;

	public function set_up() {
		parent::set_up();
		$this->set_up_sending();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		$this->tear_down_sending();
		parent::tear_down();
	}

	/**
	 * Dispatch a request with a raw body.
	 *
	 * @param string $method Method.
	 * @param string $route  Route under our namespace.
	 * @param string $body   Raw body.
	 */
	private function raw( string $method, string $route, string $body = '' ): WP_REST_Response {
		$request = new WP_REST_Request( $method, '/' . Rest::NAMESPACE . $route );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( $body );
		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Dispatch a request with a JSON body.
	 *
	 * @param string               $route Route.
	 * @param array<string, mixed> $body  Body.
	 */
	private function post( string $route, array $body ): WP_REST_Response {
		return $this->raw( 'POST', $route, (string) wp_json_encode( $body ) );
	}

	/**
	 * Every perfcrm_ option and the entries (id => status), to compare before and after.
	 *
	 * @return array<string, mixed>
	 */
	private function store(): array {
		global $wpdb;
		$options = array();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		foreach ( (array) $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'perfcrm\\_%' ORDER BY option_name" ) as $name ) {
			$options[ $name ] = get_option( $name );
		}
		$table   = Entries::table();
		$entries = $wpdb->get_results( "SELECT id, status FROM {$table} ORDER BY id", ARRAY_A );
		// phpcs:enable
		return array(
			'options' => $options,
			'entries' => $entries,
		);
	}

	/**
	 * Assert a 400 with a WP_Error code and an untouched store.
	 *
	 * @param callable $call     Makes the request.
	 * @param string[] $codes    Accepted error codes.
	 */
	private function assert_refused( callable $call, array $codes ): void {
		$before   = $this->store();
		$response = $call();
		$this->assertSame( 400, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$this->assertContains( $response->get_data()['code'] ?? '', $codes );
		$this->assertSame( $before, $this->store() );
	}

	/**
	 * A mappable CF7 form, or a skip.
	 */
	private function cf7_form(): int {
		if ( ! defined( 'WPCF7_VERSION' ) ) {
			$this->markTestSkipped( 'Contact Form 7 is not active.' );
		}
		$template = \WPCF7_ContactForm::get_template();
		$template->set_title( 'Input test' );
		$template->set_properties( array( 'form' => '[text* your-name] [email* your-email] [submit]' ) );
		$this->form = $template->save();
		return $this->form;
	}

	/**
	 * Malformed connection bodies, each with the one code it must get.
	 *
	 * A non-string or non-boolean value is refused by the REST args (rest_invalid_param). A missing
	 * argument reaches the handler as an empty value, which Connection refuses (perfcrm_bad_input),
	 * as does a value the plugin checks itself: an unknown CRM, a short token, a missing firm.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function bad_connections(): array {
		$token = 'test-token-xxxxxxxxxxxxxxxxxxxx';
		return array(
			'array token'       => array(
				array(
					'crm'   => 'hubspot',
					'token' => array( 'a' ),
				),
				'rest_invalid_param',
			),
			'object crm'        => array(
				array(
					'crm'   => array( 'x' => 1 ),
					'token' => $token,
				),
				'rest_invalid_param',
			),
			'array company'     => array(
				array(
					'crm'     => 'pipedrive',
					'token'   => $token,
					'company' => array( 'acme' ),
				),
				'rest_invalid_param',
			),
			'string confirm'    => array(
				array(
					'crm'            => 'hubspot',
					'token'          => $token,
					'confirm_switch' => array( 1 ),
				),
				'rest_invalid_param',
			),
			'missing token'     => array( array( 'crm' => 'hubspot' ), 'perfcrm_bad_input' ),
			'missing crm'       => array( array( 'token' => $token ), 'perfcrm_bad_input' ),
			'unknown crm'       => array(
				array(
					'crm'   => 'salesforce',
					'token' => $token,
				),
				'perfcrm_bad_input',
			),
			'short token'       => array(
				array(
					'crm'   => 'hubspot',
					'token' => 'abc',
				),
				'perfcrm_bad_input',
			),
			'pipedrive no firm' => array(
				array(
					'crm'   => 'pipedrive',
					'token' => $token,
				),
				'perfcrm_bad_input',
			),
		);
	}

	/**
	 * Runs for each data set.
	 *
	 * @dataProvider bad_connections
	 * @param array<string, mixed> $body Body.
	 * @param string               $code The one error code this body gets.
	 */
	public function test_connection_refuses_a_malformed_body( array $body, string $code ): void {
		$this->assert_refused( fn() => $this->post( '/connection', $body ), array( $code ) );
	}

	/**
	 * Two codes are accepted: rest_invalid_json, and the handler's own perfcrm_bad_input. The pinned
	 * core decides which one fires for a body it cannot decode, so the test does not pick one.
	 */
	public function test_connection_refuses_a_body_that_is_not_json(): void {
		$this->assert_refused( fn() => $this->raw( 'POST', '/connection', '{not json' ), array( 'rest_invalid_json', 'perfcrm_bad_input' ) );
	}

	/**
	 * Malformed settings bodies.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function bad_settings(): array {
		return array(
			'array retention'   => array( array( 'retention_days' => array( 7 ) ) ),
			'string retention'  => array( array( 'retention_days' => 'seven' ) ),
			'unknown retention' => array( array( 'retention_days' => 5 ) ),
			'array keep_data'   => array( array( 'keep_data' => array( true ) ) ),
			'array alert_on'    => array( array( 'alert_on' => array() ) ),
			'array email'       => array( array( 'alert_email' => array( 'a@b.co' ) ) ),
			'bad email'         => array( array( 'alert_email' => 'not an email' ) ),
			'false dismiss'     => array( array( 'dismiss_dropped' => false ) ),
			'good then bad'     => array(
				array(
					'keep_data'      => true,
					'retention_days' => 1,
				),
			),
			'empty body'        => array( array() ),
		);
	}

	/**
	 * Runs for each data set.
	 *
	 * @dataProvider bad_settings
	 * @param array<string, mixed> $body Body.
	 */
	public function test_settings_refuses_a_malformed_body( array $body ): void {
		$this->assert_refused( fn() => $this->post( '/settings', $body ), array( 'perfcrm_invalid_setting' ) );
	}

	public function test_settings_refuses_a_body_that_is_not_json(): void {
		$this->assert_refused( fn() => $this->raw( 'POST', '/settings', 'retention_days=7{' ), array( 'rest_invalid_json', 'perfcrm_invalid_setting' ) );
	}

	/**
	 * Malformed entry bodies.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function bad_entry_bodies(): array {
		return array(
			'ids is a string'  => array( array( 'ids' => '1,2' ) ),
			'ids is an object' => array( array( 'ids' => array( 'a' => array( 1 ) ) ) ),
			'nested id'        => array( array( 'ids' => array( array( 1 ) ) ) ),
			'zero id'          => array( array( 'ids' => array( 0 ) ) ),
			'negative id'      => array( array( 'ids' => array( -3 ) ) ),
			'float id'         => array( array( 'ids' => array( 1.5 ) ) ),
			'empty ids'        => array( array( 'ids' => array() ) ),
			'ids is missing'   => array( array() ),
			'failed is a text' => array( array( 'failed' => 'yes' ) ),
			'51 ids'           => array( array( 'ids' => range( 1, 51 ) ) ),
		);
	}

	/**
	 * Runs for each data set.
	 *
	 * @dataProvider bad_entry_bodies
	 * @param array<string, mixed> $body Body.
	 */
	public function test_resend_refuses_a_malformed_body( array $body ): void {
		$this->queue();
		$this->assert_refused( fn() => $this->post( '/entries/resend', $body ), array( 'perfcrm_bad_ids' ) );
	}

	/**
	 * Runs for each data set.
	 *
	 * @dataProvider bad_entry_bodies
	 * @param array<string, mixed> $body Body.
	 */
	public function test_delete_refuses_a_malformed_body( array $body ): void {
		$this->queue();
		$this->assert_refused( fn() => $this->post( '/entries/delete', $body ), array( 'perfcrm_bad_ids' ) );
	}

	public function test_entry_routes_refuse_a_body_that_is_not_json(): void {
		$this->queue();
		foreach ( array( 'resend', 'delete' ) as $action ) {
			$this->assert_refused( fn() => $this->raw( 'POST', '/entries/' . $action, '[[' ), array( 'rest_invalid_json', 'perfcrm_bad_ids' ) );
		}
	}

	public function test_resend_of_an_unknown_state_row_changes_nothing(): void {
		$id = $this->queue();
		Entries::update( $id, array( 'status' => 'sent' ) );
		$this->assert_refused( fn() => $this->post( '/entries/resend', array( 'ids' => array( $id, 999999 ) ) ), array( 'perfcrm_nothing_to_resend' ) );
	}

	/**
	 * Malformed mapping bodies, as overrides of a good one.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function bad_mappings(): array {
		return array(
			'array email_field'     => array( array( 'email_field' => array( 'your-email' ) ) ),
			'array existing'        => array( array( 'existing' => array( 'keep' ) ) ),
			'unknown existing'      => array( array( 'existing' => 'merge' ) ),
			'array consent_field'   => array( array( 'consent_field' => array( 'x' ) ) ),
			'unknown email_field'   => array( array( 'email_field' => 'nope' ) ),
			'missing email_field'   => array( array( 'email_field' => '' ) ),
			'array source'          => array( array( 'source' => array( 'cf7' ) ) ),
			'unknown source'        => array( array( 'source' => 'nope' ) ),
			'array form_id'         => array( array( 'form_id' => array( 1 ) ) ),
			'pairs is a string'     => array( array( 'pairs' => 'x' ) ),
			'pair target not known' => array(
				array(
					'pairs' => array(
						array(
							'crm_field'  => 'not_in_list',
							'form_field' => 'your-name',
						),
					),
				),
			),
			'array pair field'      => array(
				array(
					'pairs' => array(
						array(
							'crm_field'  => array( 'firstname' ),
							'form_field' => array( 'your-name' ),
						),
					),
				),
			),
			'rule field is array'   => array(
				array(
					'rules' => array(
						array(
							'form_field' => array( 'your-name' ),
							'op'         => 'equals',
						),
					),
				),
			),
			'rule op is array'      => array(
				array(
					'rules' => array(
						array(
							'form_field' => 'your-name',
							'op'         => array( 'equals' ),
						),
					),
				),
			),
		);
	}

	/**
	 * Runs for each data set.
	 *
	 * @dataProvider bad_mappings
	 * @param array<string, mixed> $override Fields that make the body bad.
	 */
	public function test_mappings_refuses_a_malformed_body( array $override ): void {
		$form = $this->cf7_form();
		$body = $override + array(
			'source'      => 'cf7',
			'form_id'     => $form,
			'email_field' => 'your-email',
		);
		$this->assert_refused( fn() => $this->post( '/mappings', $body ), array( 'perfcrm_invalid_mapping' ) );
	}

	public function test_mappings_refuses_a_body_that_is_not_json(): void {
		$this->cf7_form();
		$this->assert_refused( fn() => $this->raw( 'POST', '/mappings', '{"source":' ), array( 'rest_invalid_json', 'perfcrm_invalid_mapping' ) );
	}

	public function test_a_body_on_the_bodiless_posts_is_ignored(): void {
		foreach ( array( '/fields/refresh', '/send' ) as $route ) {
			$bare   = $this->raw( 'POST', $route );
			$bodied = $this->post(
				$route,
				array(
					'crm'    => 'pipedrive',
					'ids'    => array( 1 ),
					'failed' => true,
				)
			);
			$this->assertSame( $bare->get_status(), $bodied->get_status(), $route );
			$this->assertSame( $bare->get_data()['code'] ?? null, $bodied->get_data()['code'] ?? null, $route );
		}
	}

	public function test_path_parameters_with_no_form_are_404_and_change_nothing(): void {
		$before = $this->store();
		foreach ( array( 'nope', 'cf7' ) as $source ) {
			$delete = $this->raw( 'DELETE', "/mappings/$source/987654" );
			$this->assertSame( 404, $delete->get_status() );
			$fields = $this->raw( 'GET', "/forms/$source/987654/fields" );
			$this->assertSame( 404, $fields->get_status() );
		}
		$this->assertSame( $before, $this->store() );
	}

	/**
	 * Every route with a body or an action, as method and path.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function routes(): array {
		return array(
			'connection'     => array( 'POST', '/connection' ),
			'settings'       => array( 'POST', '/settings' ),
			'mappings'       => array( 'POST', '/mappings' ),
			'entries resend' => array( 'POST', '/entries/resend' ),
			'entries delete' => array( 'POST', '/entries/delete' ),
			'send'           => array( 'POST', '/send' ),
			'fields refresh' => array( 'POST', '/fields/refresh' ),
		);
	}

	/**
	 * Runs for each data set.
	 *
	 * @dataProvider routes
	 * @param string $method Method.
	 * @param string $route  Route.
	 */
	public function test_an_editor_is_refused_with_403( string $method, string $route ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$before = $this->store();
		$this->assertSame( 403, $this->raw( $method, $route, '{}' )->get_status() );
		$this->assertSame( $before, $this->store() );
	}

	/**
	 * Runs for each data set.
	 *
	 * @dataProvider routes
	 * @param string $method Method.
	 * @param string $route  Route.
	 */
	public function test_a_logged_out_visitor_is_refused_with_401( string $method, string $route ): void {
		wp_set_current_user( 0 );
		$before = $this->store();
		$this->assertSame( 401, $this->raw( $method, $route, '{}' )->get_status() );
		$this->assertSame( $before, $this->store() );
	}
}
