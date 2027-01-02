<?php
/**
 * The background send: batches, pauses, what is scheduled, and "Send now" (SPEC F4).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Tests;

use Performant\FormsToCrm\Connection;
use Performant\FormsToCrm\Core\Clock;
use Performant\FormsToCrm\Core\Jobs;
use Performant\FormsToCrm\Entries;
use Performant\FormsToCrm\Jobs\SendJob;
use Performant\FormsToCrm\Rest;
use Performant\FormsToCrm\Tests\Support\SendFixtures;
use WP_REST_Request;
use WP_UnitTestCase;

require_once __DIR__ . '/Support/SendFixtures.php';

/**
 * Runs the job through the runner, against the CRM lab.
 */
class SendJobTest extends WP_UnitTestCase {

	use SendFixtures;

	public function set_up() {
		parent::set_up();
		$this->set_up_sending();
	}

	public function tear_down() {
		$this->tear_down_sending();
		parent::tear_down();
	}

	/**
	 * Run one batch as the scheduler would: the scheduled run is used up, then the batch runs.
	 */
	private function run_job(): ?int {
		$this->clear_send_run();
		return Jobs::run_now( SendJob::NAME );
	}

	/**
	 * Queue some entries.
	 *
	 * @param int $count How many.
	 * @return int[] Their ids.
	 */
	private function queue_many( int $count ): array {
		$ids = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$ids[] = $this->queue();
		}
		return $ids;
	}

	/**
	 * Statuses and attempts of rows.
	 *
	 * @param int[] $ids Row ids.
	 * @return array<int, string>
	 */
	private function rows( array $ids ): array {
		return array_map(
			static function ( int $id ): string {
				$row = (array) Entries::get( $id );
				return $row['status'] . '/' . $row['attempts'];
			},
			$ids
		);
	}

	/**
	 * The paused_until time.
	 */
	private function paused_until(): int {
		return (int) strtotime( (string) $this->state()['paused_until'] . ' UTC' );
	}

	public function test_401_breaks_the_connection_and_holds_everything(): void {
		$ids = $this->queue_many( 3 );
		$this->answers( '401' );
		$this->assertNull( $this->run_job() );
		$this->assertCount( 1, $this->requests() );
		$connection = (array) get_option( 'perfcrm_connection' );
		$this->assertSame( 'broken', $connection['state'] );
		$this->assertSame( 'token', $connection['reason'] );
		$this->assertSame( array( 'queued/0', 'queued/0', 'queued/0' ), $this->rows( $ids ) );
		$this->assertNull( Jobs::next_run( SendJob::NAME ) );
		$this->assertNotEmpty( $this->state()['last_run'] );

		$this->run_job();
		$this->assertCount( 1, $this->requests() );
	}

	public function test_429s_double_the_pause_and_a_201_resets_the_count(): void {
		$ids    = $this->queue_many( 1 );
		$offset = 0;
		$this->answers( '429', '429', '429' );
		foreach ( array( 1, 2, 4 ) as $minutes ) {
			$next = $this->run_job();
			$this->assertEqualsWithDelta( Clock::now() + $minutes * 60, $this->paused_until(), 2 );
			$this->assertSame( $this->paused_until(), $next );
			$offset += $minutes * 60 + 1;
			$this->clock( $offset );
		}
		$this->assertSame( 3, $this->state()['consecutive_429'] );
		$this->assertSame( array( 'queued/0' ), $this->rows( $ids ) );

		$this->run_job();
		$this->assertSame( 0, $this->state()['consecutive_429'] );
		$this->assertSame( array( 'sent/1' ), $this->rows( $ids ) );
	}

	public function test_a_pause_schedules_one_run_that_sends_everything(): void {
		$ids = $this->queue_many( 2 );
		$this->answers( '429' );
		$this->run_job();
		$this->assertCount( 1, $this->requests() );
		$this->assertSame( $this->paused_until(), Jobs::next_run( SendJob::NAME ) );

		$this->clock( 61 );
		$this->run_job();
		$this->assertCount( 3, $this->requests() );
		$this->assertSame( array( 'sent/1', 'sent/1' ), $this->rows( $ids ) );
		$this->assertNull( Jobs::next_run( SendJob::NAME ) );
	}

	public function test_a_batch_forgets_the_values_it_sent(): void {
		$ids = $this->queue_many( 2 );
		$this->assertNotNull( Entries::get( $ids[0] )['payload'] );
		$this->run_job();
		$this->assertSame( array( 'sent/1', 'sent/1' ), $this->rows( $ids ) );
		$this->assertNull( Entries::get( $ids[0] )['payload'] );
		$this->assertNull( Entries::get( $ids[1] )['payload'] );
	}

	public function test_a_capture_during_a_pause_keeps_the_pause(): void {
		$this->queue();
		$this->answers( '429' );
		$this->run_job();
		$until = $this->paused_until();

		$this->queue();
		Jobs::wake( SendJob::NAME );
		$this->assertLessThanOrEqual( Clock::now(), Jobs::next_run( SendJob::NAME ) );
		$this->run_job();
		$this->assertCount( 1, $this->requests() );
		$this->assertSame( $until, Jobs::next_run( SendJob::NAME ) );
	}

	public function test_25_due_send_in_batches_of_20(): void {
		$this->queue_many( 25 );
		$next = $this->run_job();
		$this->assertLessThanOrEqual( Clock::now(), $next );
		$this->assertCount( 20, $this->requests() );
		$this->assertNull( $this->run_job() );
		$this->assertCount( 25, $this->requests() );
		$this->assertNull( Jobs::next_run( SendJob::NAME ) );
		$this->assertSame( array( 'sent' => 25 ), Entries::count_by_status() );
	}

	public function test_three_temporary_answers_stop_the_batch(): void {
		$this->queue_many( 30 );
		$this->answers( ...array_fill( 0, 30, '500' ) );
		$next = $this->run_job();
		$this->assertCount( 3, $this->requests() );
		$this->assertEqualsWithDelta( Clock::now() + 300, $next, 2 );
		$this->assertSame(
			array(
				'queued' => 27,
				'retry'  => 3,
			),
			Entries::count_by_status()
		);
		$this->assertCount( 27, Entries::due( Clock::mysql(), 30 ) );
		foreach ( Entries::due( Clock::mysql(), 30 ) as $row ) {
			$this->assertSame( '0', $row['attempts'] );
		}
	}

	public function test_a_mapping_switched_off_still_sends_its_entries(): void {
		$this->map( 'keep', false );
		$ids = $this->queue_many( 2 );
		$this->run_job();
		$this->assertSame( array( 'sent/1', 'sent/1' ), $this->rows( $ids ) );
	}

	public function test_a_retry_schedules_the_run_at_its_next_try(): void {
		$this->queue();
		$this->answers( '500' );
		$next = $this->run_job();
		$this->assertEqualsWithDelta( Clock::now() + 300, $next, 2 );
	}

	/**
	 * Call `POST /send` as an administrator.
	 *
	 * @return array{0: int, 1: array<string, mixed>}
	 */
	private function send_now(): array {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$response = rest_get_server()->dispatch( new WP_REST_Request( 'POST', '/' . Rest::NAMESPACE . '/send' ) );
		return array( $response->get_status(), (array) $response->get_data() );
	}

	public function test_send_now_while_the_job_runs(): void {
		$this->queue_many( 2 );
		add_option( Jobs::LOCK_PREFIX . SendJob::NAME, Clock::now(), '', false );
		list( $status, $data ) = $this->send_now();
		$this->assertSame( 200, $status );
		$this->assertSame( 0, $data['tried'] );
		$this->assertSame( 'A run is already in progress', $data['message'] );
		$this->assertSame( array(), $this->requests() );
	}

	public function test_send_now_tries_the_due_entries(): void {
		$ids                   = $this->queue_many( 2 );
		list( $status, $data ) = $this->send_now();
		$this->assertSame( 200, $status );
		$this->assertSame( 2, $data['tried'] );
		$this->assertCount( 2, $this->requests() );
		$this->assertSame( array( 'sent/1', 'sent/1' ), $this->rows( $ids ) );
	}

	public function test_send_now_while_paused_is_refused(): void {
		$this->queue();
		update_option( 'perfcrm_state', array( 'paused_until' => Clock::mysql( Clock::now() + 60 ) ), false );
		list( $status, $data ) = $this->send_now();
		$this->assertSame( 409, $status );
		$this->assertSame( 'perfcrm_paused', $data['code'] );
		$this->assertSame( array(), $this->requests() );
	}

	public function test_send_now_when_broken_is_refused(): void {
		update_option(
			'perfcrm_connection',
			array(
				'crm'   => 'hubspot',
				'state' => 'broken',
			),
			false
		);
		list( $status, $data ) = $this->send_now();
		$this->assertSame( 409, $status );
		$this->assertSame( 'perfcrm_not_connected', $data['code'] );
	}

	/**
	 * Run a batch with the alert on and wp_mail captured; the subjects sent.
	 *
	 * @param callable $start Starts the batch.
	 * @return string[]
	 */
	private function alert_subjects( callable $start ): array {
		update_option( 'perfcrm_settings', array( 'alert_on' => true ), false );
		$subjects = array();
		$capture  = static function ( $short_circuit, array $atts ) use ( &$subjects ) {
			$subjects[] = (string) $atts['subject'];
			return true;
		};
		add_filter( 'pre_wp_mail', $capture, 20, 2 );
		$start();
		remove_filter( 'pre_wp_mail', $capture, 20 );
		return $subjects;
	}

	public function test_the_scheduled_batch_hands_its_failures_to_the_alert(): void {
		$this->queue_many( 2 );
		$this->answers( '400', '400' );
		$subjects = $this->alert_subjects( fn() => $this->run_job() );
		$this->assertCount( 1, $subjects );
		$this->assertStringEndsWith( '2 entries were not delivered', $subjects[0] );
	}

	public function test_send_now_hands_a_broken_connection_to_the_alert(): void {
		$this->queue_many( 1 );
		$this->answers( '401' );
		$subjects = $this->alert_subjects( fn() => $this->send_now() );
		$this->assertCount( 1, $subjects );
		$this->assertStringEndsWith( 'the connection to HubSpot needs attention', $subjects[0] );
	}

	public function test_the_same_person_twice_in_a_second_makes_two_rows_and_the_second_is_matched(): void {
		$first  = $this->queue();
		$second = $this->queue();
		$this->answers( 'create-201', 'create-409' );
		$this->run_job();
		$this->assertCount( 2, $this->requests() );
		$this->assertSame( array( 'sent/1', 'sent/1' ), $this->rows( array( $first, $second ) ) );
		$this->assertNull( Entries::get( $first )['reason'] );
		$this->assertSame( 'matched', Entries::get( $second )['reason'] );
	}

	public function test_the_same_person_twice_in_a_second_with_update_makes_the_second_an_update(): void {
		$this->map( 'update' );
		$first  = $this->queue();
		$second = $this->queue();
		$this->answers( 'upsert-200-created', 'upsert-200-updated' );
		$this->run_job();
		$this->assertCount( 2, $this->requests() );
		$this->assertSame( array( 'sent/1', 'sent/1' ), $this->rows( array( $first, $second ) ) );
		$this->assertSame( '1', (string) Entries::get( $first )['crm_new'] );
		$this->assertSame( '0', (string) Entries::get( $second )['crm_new'] );
	}

	/**
	 * The form plugin's own state is never read by the send: the mapping (form 1) names no form in the form plugin
	 * here. The plugin cannot be made inactive in-process, so this is the closest proxy (see the PR).
	 */
	public function test_queued_entries_still_send_when_the_form_plugin_has_no_such_form(): void {
		$ids = $this->queue_many( 2 );
		$this->run_job();
		$this->assertCount( 2, $this->requests() );
		$this->assertSame( array( 'sent/1', 'sent/1' ), $this->rows( $ids ) );
	}

	public function test_a_disconnect_mid_batch_stops_the_rest_of_the_batch(): void {
		$ids = $this->queue_many( 3 );
		$this->answers( 'create-201', 'create-201', 'create-201' );
		$disconnect = static function (): void {
			Connection::disconnect();
		};
		add_action( 'perfcrm_entry_sent', $disconnect );
		$next = $this->run_job();
		remove_action( 'perfcrm_entry_sent', $disconnect );
		$this->assertCount( 1, $this->requests() );
		$this->assertSame( array( 'sent/1', 'queued/0', 'queued/0' ), $this->rows( $ids ) );
		$this->assertNull( $next );
		$this->assertNull( Jobs::next_run( SendJob::NAME ) );
	}

	public function test_a_pipedrive_403_schedules_one_run_at_the_pause_end(): void {
		$this->use_pipedrive();
		$this->queue_many( 2 );
		$this->answers( '403' );
		$this->run_job();
		$this->assertCount( 1, $this->requests() );
		$this->assertSame( $this->paused_until(), Jobs::next_run( SendJob::NAME ) );
	}
}
