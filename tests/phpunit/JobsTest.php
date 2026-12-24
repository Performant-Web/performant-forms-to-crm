<?php
/**
 * The job runner.
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Tests;

use Performant\FormsToCrm\Core\Clock;
use Performant\FormsToCrm\Core\Events;
use Performant\FormsToCrm\Core\Jobs;
use Performant\FormsToCrm\Lifecycle;
use WP_UnitTestCase;

/**
 * Covers Jobs on WP-Cron, and on Action Scheduler when it is active.
 */
class JobsTest extends WP_UnitTestCase {

	/**
	 * Calls of the callback.
	 *
	 * @var int
	 */
	private $calls = 0;

	/**
	 * What the callback returns.
	 *
	 * @var int|null
	 */
	private $returns = null;

	public function set_up() {
		parent::set_up();
		$this->calls   = 0;
		$this->returns = null;
		delete_option( Events::OPTION );
		Jobs::register(
			't',
			array(
				'callback' => function () {
					++$this->calls;
					if ( 'throw' === $this->returns ) {
						throw new \RuntimeException( 'boom' );
					}
					return $this->returns;
				},
			)
		);
		Jobs::unschedule_all();
		delete_option( 'perfcrm_lock_t' );
	}

	public function tear_down() {
		Jobs::unschedule_all();
		delete_option( 'perfcrm_lock_t' );
		delete_option( Events::OPTION );
		parent::tear_down();
	}

	public function test_returned_time_is_scheduled() {
		$this->returns = Clock::now() + 300;
		do_action( 'perfcrm_job_t' );
		$this->assertSame( $this->returns, Jobs::next_run( 't' ) );
		$this->assertFalse( Jobs::is_running( 't' ) );
	}

	public function test_null_leaves_nothing_scheduled() {
		do_action( 'perfcrm_job_t' );
		$this->assertNull( Jobs::next_run( 't' ) );
	}

	public function test_wake_moves_a_later_run_to_now_once() {
		Jobs::schedule( 't', Clock::now() + 300 );
		Jobs::wake( 't' );
		$this->assertLessThanOrEqual( Clock::now(), Jobs::next_run( 't' ) );
		Jobs::wake( 't' );
		$this->assertSame( 1, $this->count_events() );
	}

	public function test_wake_while_locked_schedules_nothing() {
		add_option( 'perfcrm_lock_t', Clock::now(), '', false );
		Jobs::wake( 't' );
		$this->assertNull( Jobs::next_run( 't' ) );
	}

	public function test_run_now_while_locked_returns_null() {
		add_option( 'perfcrm_lock_t', Clock::now(), '', false );
		$this->assertNull( Jobs::run_now( 't', 0 ) );
		$this->assertSame( 0, $this->calls );
	}

	public function test_a_stale_lock_is_taken_over() {
		add_option( 'perfcrm_lock_t', Clock::now() - 81, '', false );
		$this->returns = Clock::now() + 60;
		$this->assertNotNull( Jobs::run_now( 't', 0 ) );
		$this->assertSame( 1, $this->calls );
	}

	public function test_a_throwing_callback_is_logged_released_and_retried() {
		$this->returns = 'throw';
		// The real clock can tick over while the job runs, so bracket the retry time instead of pinning it.
		$before = Clock::now();
		do_action( 'perfcrm_job_t' );
		$this->assertFalse( Jobs::is_running( 't' ) );
		$this->assertFalse( get_option( 'perfcrm_lock_t' ) );
		$this->assertGreaterThanOrEqual( $before + 300, Jobs::next_run( 't' ) );
		$this->assertLessThanOrEqual( Clock::now() + 300, Jobs::next_run( 't' ) );
		$failures = array_filter(
			Events::lines( 10 ),
			static function ( $line ) {
				return 'job' === $line['type'] && 'error' === $line['level'];
			}
		);
		$this->assertCount( 1, $failures );
	}

	public function test_deactivation_leaves_no_job_event() {
		Jobs::schedule( 't', Clock::now() + 300 );
		Lifecycle::deactivate();
		$this->assertSame( 0, $this->count_events() );
		$this->assertNull( Jobs::next_run( 't' ) );
	}

	public function test_action_scheduler_schedule_wake_and_unschedule() {
		if ( ! function_exists( 'as_next_scheduled_action' ) ) {
			$this->markTestSkipped( 'Action Scheduler is not active on this site.' );
		}
		$at = Clock::now() + 300;
		Jobs::schedule( 't', $at );
		$this->assertSame( $at, Jobs::next_run( 't' ) );
		Jobs::wake( 't' );
		$this->assertLessThanOrEqual( Clock::now(), Jobs::next_run( 't' ) );
		Jobs::unschedule_all();
		$this->assertNull( Jobs::next_run( 't' ) );
	}

	/**
	 * Our job events in the cron array.
	 */
	private function count_events(): int {
		$count = 0;
		if ( function_exists( 'as_get_scheduled_actions' ) ) {
			// Action Scheduler, when something (Fluent Forms bundles it) loads it, takes the job instead of WP-Cron.
			$args = array(
				'hook'   => 'perfcrm_job_t',
				'status' => 'pending',
			);
			return count( as_get_scheduled_actions( $args, 'ids' ) );
		}
		foreach ( (array) _get_cron_array() as $hooks ) {
			$count += isset( $hooks['perfcrm_job_t'] ) ? count( $hooks['perfcrm_job_t'] ) : 0;
		}
		return $count;
	}
}
