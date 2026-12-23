<?php
/**
 * Resend and Delete through their routes (SPEC F5, §9 REST).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Tests;

use Performant\FormsToCrm\Core\Clock;
use Performant\FormsToCrm\Core\Jobs;
use Performant\FormsToCrm\Entries;
use Performant\FormsToCrm\Jobs\SendJob;
use Performant\FormsToCrm\Rest;
use Performant\FormsToCrm\Tests\Support\SendFixtures;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

require_once __DIR__ . '/Support/SendFixtures.php';

/**
 * `POST /entries/resend` and `POST /entries/delete`, against the real table and the CRM lab.
 */
class EntriesRestTest extends WP_UnitTestCase {

	use SendFixtures;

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
	 * Call one of the two routes.
	 *
	 * @param string               $action `resend` or `delete`.
	 * @param array<string, mixed> $body   JSON body.
	 */
	private function call( string $action, array $body ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/' . Rest::NAMESPACE . '/entries/' . $action );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $body ) );
		return rest_get_server()->dispatch( $request );
	}

	/**
	 * A row in a given state, as the send job leaves it.
	 *
	 * @param string      $status Row status.
	 * @param string|null $reason Row reason.
	 */
	private function row( string $status, ?string $reason = null ): int {
		$id = $this->queue();
		Entries::update(
			$id,
			array(
				'status'     => $status,
				'reason'     => $reason,
				'attempts'   => 3,
				'next_try'   => '2030-01-01 00:00:00',
				'last_code'  => 400,
				'last_error' => 'Property values were not valid',
			)
		);
		return $id;
	}

	/**
	 * Error code of a response.
	 *
	 * @param WP_REST_Response $response The response.
	 */
	private function code( WP_REST_Response $response ): string {
		return (string) ( $response->get_data()['code'] ?? '' );
	}

	public function test_resend_of_a_sent_or_skipped_row_alone_is_refused(): void {
		foreach ( array( 'sent', 'skipped' ) as $status ) {
			$id       = $this->row( $status );
			$before   = Entries::get( $id );
			$response = $this->call( 'resend', array( 'ids' => array( $id ) ) );
			$this->assertSame( 400, $response->get_status() );
			$this->assertSame( 'perfcrm_nothing_to_resend', $this->code( $response ) );
			$this->assertSame( $before, Entries::get( $id ) );
		}
		$this->assertNull( Jobs::next_run( SendJob::NAME ) );
	}

	public function test_resend_of_a_failed_and_a_sent_row(): void {
		$failed = $this->row( 'failed', 'rejected' );
		$sent   = $this->row( 'sent' );
		$before = Entries::get( $sent );
		$this->clock( 3600 );
		$this->clear_send_run();

		$response = $this->call( 'resend', array( 'ids' => array( $failed, $sent, 99999 ) ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( $failed ), $response->get_data()['resent'] );
		$this->assertSame( array( $sent, 99999 ), $response->get_data()['refused'] );
		$this->assertSame( '1 entry will be sent again.', $response->get_data()['message'] );
		$row = (array) Entries::get( $failed );
		$this->assertSame( 'queued', $row['status'] );
		$this->assertSame( '0', $row['attempts'] );
		$this->assertSame( Clock::mysql(), $row['next_try'] );
		$this->assertNull( $row['reason'] );
		$this->assertNull( $row['last_code'] );
		$this->assertNull( $row['last_error'] );
		$this->assertSame( $before, Entries::get( $sent ) );
		$next = Jobs::next_run( SendJob::NAME );
		$this->assertNotNull( $next );
		$this->assertLessThanOrEqual( Clock::now(), $next );
	}

	public function test_a_corrected_mapping_applies_to_a_resend(): void {
		$id       = $this->row( 'failed', 'rejected' );
		$mappings = (array) get_option( 'perfcrm_mappings' );

		$mappings['cf7:1']['pairs'][] = array(
			'form_field' => 'your-name',
			'crm_field'  => 'company',
		);
		update_option( 'perfcrm_mappings', $mappings, false );

		$this->assertSame( 200, $this->call( 'resend', array( 'ids' => array( $id ) ) )->get_status() );
		$this->answers( 'create-201' );
		$this->clear_send_run();
		Jobs::run_now( SendJob::NAME );

		$this->assertSame( 'sent', ( (array) Entries::get( $id ) )['status'] );
		$this->assertSame( 'Ada Lovelace', $this->requests()[0]['body']['properties']['company'] );
	}

	public function test_resend_all_failed(): void {
		$ids  = array( $this->row( 'failed', 'rejected' ), $this->row( 'failed', 'gave_up' ), $this->row( 'failed', 'rejected' ) );
		$sent = $this->row( 'sent' );

		$response = $this->call( 'resend', array( 'failed' => true ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $ids, $response->get_data()['resent'] );
		$this->assertSame(
			array(
				'queued' => 3,
				'sent'   => 1,
			),
			Entries::count_by_status()
		);
		$this->assertSame( 'sent', ( (array) Entries::get( $sent ) )['status'] );
	}

	public function test_resend_all_failed_with_none(): void {
		$this->row( 'sent' );
		$response = $this->call( 'resend', array( 'failed' => true ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array(), $response->get_data()['resent'] );
		$this->assertSame( array(), $response->get_data()['refused'] );
	}

	public function test_resend_when_not_connected_is_refused(): void {
		$id = $this->row( 'failed', 'rejected' );
		delete_option( 'perfcrm_connection' );
		delete_option( 'perfcrm_token' );
		foreach ( array( array( 'failed' => true ), array( 'ids' => array( $id ) ) ) as $body ) {
			$response = $this->call( 'resend', $body );
			$this->assertSame( 409, $response->get_status() );
			$this->assertSame( 'perfcrm_not_connected', $this->code( $response ) );
		}
		$this->assertSame( 'failed', ( (array) Entries::get( $id ) )['status'] );
	}

	public function test_resend_when_broken_queues_without_a_request(): void {
		$id = $this->row( 'failed', 'rejected' );
		update_option(
			'perfcrm_connection',
			array(
				'crm'    => 'hubspot',
				'state'  => 'broken',
				'reason' => 'token',
			),
			false
		);
		$this->assertSame( 200, $this->call( 'resend', array( 'failed' => true ) )->get_status() );
		$this->assertSame( 'queued', ( (array) Entries::get( $id ) )['status'] );
		$this->assertSame( array(), $this->requests() );
	}

	/**
	 * Bad `ids` bodies.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function bad_ids(): array {
		return array(
			'missing'      => array( array() ),
			'empty'        => array( array( 'ids' => array() ) ),
			'51 ids'       => array( array( 'ids' => range( 1, 51 ) ) ),
			'zero'         => array( array( 'ids' => array( 0 ) ) ),
			'negative'     => array( array( 'ids' => array( -3 ) ) ),
			'not a number' => array( array( 'ids' => array( 'abc' ) ) ),
			'a fraction'   => array( array( 'ids' => array( 1.5 ) ) ),
			'failed false' => array( array( 'failed' => false ) ),
		);
	}

	/**
	 * Both routes refuse a bad `ids` without `failed: true`, and nothing changes.
	 *
	 * @dataProvider bad_ids
	 *
	 * @param array<string, mixed> $body The body.
	 */
	public function test_bad_ids_are_refused_by_both_routes( array $body ): void {
		$id = $this->row( 'failed', 'rejected' );
		foreach ( array( 'resend', 'delete' ) as $action ) {
			$response = $this->call( $action, $body );
			$this->assertSame( 400, $response->get_status(), $action );
			$this->assertSame( 'perfcrm_bad_ids', $this->code( $response ), $action );
		}
		$this->assertSame( 'failed', ( (array) Entries::get( $id ) )['status'] );
	}

	public function test_delete_removes_exactly_the_ids_given(): void {
		$a    = $this->row( 'sent' );
		$b    = $this->queue();
		$keep = $this->row( 'failed', 'rejected' );

		$response = $this->call( 'delete', array( 'ids' => array( $a, $b, 99999 ) ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 2, $response->get_data()['deleted'] );
		$this->assertSame( '2 entries deleted.', $response->get_data()['message'] );
		$this->assertNull( Entries::get( $a ) );
		$this->assertNull( Entries::get( $b ) );
		$this->assertNotNull( Entries::get( $keep ) );
	}

	public function test_delete_all_failed_removes_only_failed_rows_in_batches(): void {
		add_filter( 'perfcrm_max_entries', static fn(): int => 2000 );
		for ( $i = 0; $i < 501; $i++ ) {
			$this->row( 'failed', 'rejected' );
		}
		$sent   = $this->row( 'sent' );
		$queued = $this->queue();

		$response = $this->call( 'delete', array( 'failed' => true ) );

		$this->assertSame( 501, $response->get_data()['deleted'] );
		$this->assertSame(
			array(
				'queued' => 1,
				'sent'   => 1,
			),
			Entries::count_by_status()
		);
		$this->assertNotNull( Entries::get( $sent ) );
		$this->assertNotNull( Entries::get( $queued ) );
	}

	public function test_delete_works_when_not_connected(): void {
		$id = $this->row( 'failed', 'rejected' );
		delete_option( 'perfcrm_connection' );
		delete_option( 'perfcrm_token' );
		$this->assertSame( 200, $this->call( 'delete', array( 'ids' => array( $id ) ) )->get_status() );
		$this->assertNull( Entries::get( $id ) );
	}

	public function test_subscribers_and_logged_out_requests_are_refused(): void {
		$id    = $this->row( 'failed', 'rejected' );
		$users = array(
			403 => self::factory()->user->create( array( 'role' => 'subscriber' ) ),
			401 => 0,
		);
		foreach ( $users as $status => $user ) {
			wp_set_current_user( $user );
			foreach ( array( 'resend', 'delete' ) as $action ) {
				$this->assertSame( $status, $this->call( $action, array( 'ids' => array( $id ) ) )->get_status(), $action );
				$this->assertSame( $status, $this->call( $action, array( 'failed' => true ) )->get_status(), $action );
			}
		}
		$this->assertSame( 'failed', ( (array) Entries::get( $id ) )['status'] );
	}
}
