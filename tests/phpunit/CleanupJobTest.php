<?php
/**
 * The daily retention run (SPEC §8 F6).
 *
 * @package Performant\FormsToCrm
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Tests drop our own table directly.

namespace Performant\FormsToCrm\Tests;

use Performant\FormsToCrm\Core\Clock;
use Performant\FormsToCrm\Core\Events;
use Performant\FormsToCrm\Core\Jobs;
use Performant\FormsToCrm\Entries;
use Performant\FormsToCrm\Jobs\CleanupJob;
use Performant\FormsToCrm\Lifecycle;
use Performant\FormsToCrm\Plugin;
use Performant\FormsToCrm\Tests\Support\RealTables;
use WP_UnitTestCase;

require_once __DIR__ . '/Support/RealTables.php';

/**
 * Covers CleanupJob.
 */
class CleanupJobTest extends WP_UnitTestCase {

	use RealTables;

	public function set_up() {
		parent::set_up();
		$this->use_real_tables();
		Plugin::boot();
		delete_option( 'perfcrm_db_version' );
		Lifecycle::ensure_installed();
		Entries::delete_all();
		Jobs::unschedule_all();
		wp_clear_scheduled_hook( 'perfcrm_job_send' );
		delete_option( Events::OPTION );
		delete_option( 'perfcrm_state' );
		delete_option( 'perfcrm_settings' );
		delete_option( 'perfcrm_lock_cleanup' );
	}

	public function tear_down() {
		Jobs::unschedule_all();
		wp_clear_scheduled_hook( 'perfcrm_job_send' );
		delete_option( 'perfcrm_db_version' );
		Lifecycle::ensure_installed();
		Entries::delete_all();
		Jobs::unschedule_all();
		parent::tear_down();
	}

	private function add( string $status, int $days_old, int $extra_seconds = 0 ): int {
		return Entries::insert(
			array(
				'source'  => 'cf7',
				'form_id' => 1,
				'created' => Clock::mysql( Clock::now() - $days_old * DAY_IN_SECONDS - $extra_seconds ),
				'status'  => $status,
				'crm'     => 'hubspot',
			)
		);
	}

	private function cleanup_lines(): array {
		return array_values( array_filter( Events::lines( 50 ), static fn( $l ) => 'cleanup' === $l['type'] ) );
	}

	public function test_one_batch_deletes_only_rows_past_the_default_retention() {
		$keep = $this->add( 'sent', 29 );
		$this->add( 'sent', 31 );
		$next = CleanupJob::batch();
		$this->assertSame( Clock::now() + DAY_IN_SECONDS, $next );
		$this->assertSame( array( $keep ), array_column( Entries::expired( '2100-01-01 00:00:00' ), 'id' ) );
		$this->assertSame( array( 'sent' => 1 ), Entries::count_by_status() );
	}

	public function test_an_undelivered_row_is_logged_and_counted_as_dropped() {
		update_option( 'perfcrm_state', array( 'dropped' => 2 ) );
		$this->add( 'failed', 31 );
		CleanupJob::batch();
		$lines = $this->cleanup_lines();
		$this->assertCount( 1, $lines );
		$this->assertSame( '1 undelivered entry was deleted after 30 days.', $lines[0]['message'] );
		$this->assertSame( 1, $lines[0]['context']['undelivered'] );
		$this->assertSame( 3, get_option( 'perfcrm_state' )['dropped'] );
	}

	public function test_a_finished_row_is_logged_as_info_and_not_dropped() {
		$this->add( 'sent', 31 );
		CleanupJob::batch();
		$lines = $this->cleanup_lines();
		$this->assertCount( 1, $lines );
		$this->assertSame( 'info', $lines[0]['level'] );
		$this->assertSame( 1, $lines[0]['context']['deleted'] );
		$this->assertArrayNotHasKey( 'dropped', get_option( 'perfcrm_state' ) );
	}

	public function test_nothing_deleted_logs_nothing() {
		$this->add( 'sent', 1 );
		CleanupJob::batch();
		$this->assertSame( array(), $this->cleanup_lines() );
	}

	public function test_the_retention_setting_is_read_and_a_bad_value_reads_as_30() {
		update_option( 'perfcrm_settings', array( 'retention_days' => 7 ) );
		$this->add( 'sent', 8 );
		$this->add( 'sent', 6 );
		CleanupJob::batch();
		$this->assertSame( array( 'sent' => 1 ), Entries::count_by_status() );

		update_option( 'perfcrm_settings', array( 'retention_days' => 45 ) );
		$this->assertSame( 30, CleanupJob::retention_days() );
		update_option( 'perfcrm_settings', 'damaged' );
		$this->assertSame( 30, CleanupJob::retention_days() );
	}

	public function test_a_long_run_goes_in_batches_of_500_and_writes_one_line() {
		global $wpdb;
		$table = Entries::table();
		$old   = Clock::mysql( Clock::now() - 40 * DAY_IN_SECONDS );
		for ( $i = 0; $i < 1200; $i += 100 ) {
			$values = array();
			for ( $j = 0; $j < 100; $j++ ) {
				$status   = ( $i + $j ) < 300 ? 'queued' : 'sent';
				$values[] = $wpdb->prepare( "('cf7', 1, %s, %s, 'hubspot')", $old, $status );
			}
			$wpdb->query( "INSERT INTO {$table} (source, form_id, created, status, crm) VALUES " . implode( ',', $values ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Each value is prepared above.
		}
		$this->assertSame( Clock::now(), CleanupJob::batch() );
		$this->assertSame( 700, array_sum( Entries::count_by_status() ) );
		$this->assertSame( Clock::now(), CleanupJob::batch() );
		$this->assertSame( 200, array_sum( Entries::count_by_status() ) );
		$this->assertSame( array(), $this->cleanup_lines() );
		$this->assertSame( Clock::now() + DAY_IN_SECONDS, CleanupJob::batch() );
		$this->assertSame( array(), Entries::count_by_status() );

		$lines = $this->cleanup_lines();
		$this->assertCount( 1, $lines );
		$this->assertSame( 300, $lines[0]['context']['undelivered'] );
		$state = get_option( 'perfcrm_state' );
		$this->assertSame( 300, $state['dropped'] );
		$this->assertArrayNotHasKey( 'cleanup_run', $state );
	}

	public function test_a_missing_table_deletes_nothing_and_retries_in_an_hour() {
		global $wpdb;
		$table = Entries::table();
		$wpdb->query( "DROP TABLE {$table}" );
		$this->assertSame( Clock::now() + HOUR_IN_SECONDS, CleanupJob::batch() );
		$lines = $this->cleanup_lines();
		$this->assertCount( 1, $lines );
		$this->assertSame( 'error', $lines[0]['level'] );
	}

	public function test_activation_schedules_a_run_and_ensure_installed_adds_none_twice() {
		Lifecycle::activate();
		$this->assertLessThanOrEqual( Clock::now(), Jobs::next_run( 'cleanup' ) );
		Lifecycle::ensure_installed();
		$count = 0;
		foreach ( (array) _get_cron_array() as $hooks ) {
			$count += isset( $hooks['perfcrm_job_cleanup'] ) ? count( $hooks['perfcrm_job_cleanup'] ) : 0;
		}
		if ( ! function_exists( 'as_next_scheduled_action' ) ) {
			$this->assertSame( 1, $count );
		}
	}

	public function test_reactivation_cleans_first_then_wakes_the_send_job() {
		Lifecycle::activate();
		Lifecycle::deactivate();
		$this->assertNull( Jobs::next_run( 'cleanup' ) );
		$this->add( 'queued', 40 );
		$fresh = $this->add( 'queued', 0 );
		Lifecycle::activate();
		Jobs::run_now( 'cleanup' );
		$this->assertSame( array( 'queued' => 1 ), Entries::count_by_status() );
		$this->assertNotNull( Entries::get( $fresh ) );
		$this->assertNotNull( Jobs::next_run( 'send' ) );
	}
}
