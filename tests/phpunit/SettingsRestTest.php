<?php
/**
 * `POST /settings` (SPEC F6, F7).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Tests;

use Performant\FormsToCrm\Core\Clock;
use Performant\FormsToCrm\Entries;
use Performant\FormsToCrm\Jobs\CleanupJob;
use Performant\FormsToCrm\Lifecycle;
use Performant\FormsToCrm\Rest;
use Performant\FormsToCrm\Tests\Support\RealTables;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

require_once __DIR__ . '/Support/RealTables.php';

/**
 * Partial updates, validation and the retention's effect on the cleanup job.
 */
class SettingsRestTest extends WP_UnitTestCase {

	use RealTables;

	public function set_up() {
		parent::set_up();
		$this->use_real_tables();
		Lifecycle::ensure_installed();
		Entries::delete_all();
		foreach ( array( 'perfcrm_settings', 'perfcrm_keep_data', 'perfcrm_state' ) as $option ) {
			delete_option( $option );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		Entries::delete_all();
		parent::tear_down();
	}

	/**
	 * Post a JSON body.
	 *
	 * @param array<string, mixed> $body The body.
	 */
	private function post( array $body ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/' . Rest::NAMESPACE . '/settings' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $body ) );
		return rest_get_server()->dispatch( $request );
	}

	public function test_retention_is_saved_and_keep_data_untouched() {
		update_option( 'perfcrm_settings', array( 'other' => 1 ), false );
		$response = $this->post( array( 'retention_days' => 7 ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'Settings saved.', $response->get_data()['message'] );
		$this->assertSame(
			array(
				'other'          => 1,
				'retention_days' => 7,
			),
			get_option( 'perfcrm_settings' )
		);
		$this->assertFalse( get_option( 'perfcrm_keep_data' ) );
	}

	public function test_keep_data_is_saved_both_ways() {
		$this->assertSame( 200, $this->post( array( 'keep_data' => true ) )->get_status() );
		$this->assertSame( '1', get_option( 'perfcrm_keep_data' ) );
		$this->assertSame( 200, $this->post( array( 'keep_data' => false ) )->get_status() );
		$this->assertSame( '', get_option( 'perfcrm_keep_data' ) );
	}

	public function test_dismiss_clears_dropped_and_keeps_the_rest() {
		update_option(
			'perfcrm_state',
			array(
				'dropped'      => 5,
				'paused_until' => '2030-01-01 00:00:00',
			),
			false
		);
		$this->assertSame( 200, $this->post( array( 'dismiss_dropped' => true ) )->get_status() );
		$state = get_option( 'perfcrm_state' );
		$this->assertSame( 0, $state['dropped'] );
		$this->assertSame( '2030-01-01 00:00:00', $state['paused_until'] );
	}

	public function test_the_alert_is_saved_and_the_rest_kept() {
		update_option( 'perfcrm_settings', array( 'retention_days' => 7 ), false );
		$response = $this->post(
			array(
				'alert_on'    => true,
				'alert_email' => ' ops@example.com ',
			)
		);
		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $response->get_data()['settings']['alert_on'] );
		$this->assertSame( 'ops@example.com', $response->get_data()['settings']['alert_email'] );
		$this->assertSame(
			array(
				'retention_days' => 7,
				'alert_on'       => true,
				'alert_email'    => 'ops@example.com',
			),
			get_option( 'perfcrm_settings' )
		);

		$this->assertSame( 200, $this->post( array( 'alert_email' => '' ) )->get_status() );
		$this->assertSame( '', get_option( 'perfcrm_settings' )['alert_email'] );
		$this->assertTrue( get_option( 'perfcrm_settings' )['alert_on'] );
	}

	/**
	 * Bodies that must be refused, with the field named.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function bad_bodies(): array {
		return array(
			'retention' => array( array( 'retention_days' => 45 ), 'retention_days' ),
			'keep'      => array( array( 'keep_data' => 'yes' ), 'keep_data' ),
			'dismiss'   => array( array( 'dismiss_dropped' => false ), 'dismiss_dropped' ),
			'empty'     => array( array(), '' ),
			'address'   => array( array( 'alert_email' => 'not-an-address' ), 'alert_email' ),
			'alert'     => array( array( 'alert_on' => 'yes' ), 'alert_on' ),
			'mixed'     => array(
				array(
					'keep_data'      => true,
					'retention_days' => 45,
				),
				'retention_days',
			),
		);
	}

	/**
	 * A bad body is refused and nothing is saved.
	 *
	 * @dataProvider bad_bodies
	 *
	 * @param array<string, mixed> $body  The body.
	 * @param string               $field The field named.
	 */
	public function test_invalid_settings_are_refused_and_nothing_is_saved( array $body, string $field ) {
		$response = $this->post( $body );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfcrm_invalid_setting', $response->get_data()['code'] );
		$this->assertSame( $field, $response->get_data()['data']['field'] );
		$this->assertFalse( get_option( 'perfcrm_keep_data' ) );
		$this->assertFalse( get_option( 'perfcrm_settings' ) );
	}

	public function test_subscribers_and_logged_out_requests_are_refused() {
		$users = array(
			403 => self::factory()->user->create( array( 'role' => 'subscriber' ) ),
			401 => 0,
		);
		foreach ( $users as $status => $user ) {
			wp_set_current_user( $user );
			$this->assertSame( $status, $this->post( array( 'keep_data' => true ) )->get_status() );
		}
		$this->assertFalse( get_option( 'perfcrm_keep_data' ) );
	}

	public function test_the_next_cleanup_batch_uses_the_new_retention() {
		$this->post( array( 'retention_days' => 7 ) );
		$old   = $this->row( 8 );
		$fresh = $this->row( 6 );
		CleanupJob::batch();
		$this->assertNull( Entries::get( $old ) );
		$this->assertNotNull( Entries::get( $fresh ) );
	}

	/**
	 * A sent row of a given age in days.
	 *
	 * @param int $days Age.
	 */
	private function row( int $days ): int {
		$when = Clock::mysql( Clock::now() - $days * DAY_IN_SECONDS );
		return (int) Entries::insert(
			array(
				'source'   => 'cf7',
				'form_id'  => 1,
				'crm'      => 'hubspot',
				'created'  => $when,
				'next_try' => $when,
				'status'   => 'sent',
				'sent_at'  => $when,
			)
		);
	}
}
