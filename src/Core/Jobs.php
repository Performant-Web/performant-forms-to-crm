<?php
/**
 * The job runner (CORE C5).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Core;

use Throwable;

/**
 * Runs named jobs in batches: one scheduled run per job, a per-job lock, a time limit.
 * Uses Action Scheduler when it is loaded, otherwise WP-Cron. Knows nothing about entries or CRMs.
 */
final class Jobs {

	const HOOK_PREFIX   = 'perfcrm_job_';
	const LOCK_PREFIX   = 'perfcrm_lock_';
	const GROUP         = 'perfcrm';
	const DEFAULT_LIMIT = 20;
	const RETRY_DELAY   = 300;
	const LOCK_GRACE    = 60;

	/**
	 * Registered jobs: name => callback and time limit.
	 *
	 * @var array<string, array{callback: callable, time_limit: int}>
	 */
	private static array $jobs = array();

	/**
	 * Register a job and hook the runner's action.
	 *
	 * @param string               $name Job name.
	 * @param array<string, mixed> $args `callback` (runs one batch, returns the next run's Unix time or null) and `time_limit` in seconds.
	 */
	public static function register( string $name, array $args ): void {
		self::$jobs[ $name ] = array(
			'callback'   => $args['callback'],
			'time_limit' => isset( $args['time_limit'] ) ? (int) $args['time_limit'] : self::DEFAULT_LIMIT,
		);
		add_action(
			self::hook( $name ),
			static function () use ( $name ) {
				self::run_now( $name );
			}
		);
	}

	/**
	 * Schedule the job's one run, replacing any other.
	 *
	 * @param string $name      Job name.
	 * @param int    $timestamp Unix time.
	 */
	public static function schedule( string $name, int $timestamp ): void {
		self::clear( $name );
		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( $timestamp, self::hook( $name ), array(), self::GROUP );
			return;
		}
		wp_schedule_single_event( $timestamp, self::hook( $name ) );
	}

	/**
	 * Make sure a run is due now, unless one already is or the job is running.
	 *
	 * @param string $name Job name.
	 */
	public static function wake( string $name ): void {
		$next = self::next_run( $name );
		if ( null !== $next && $next <= Clock::now() ) {
			return;
		}
		if ( self::is_running( $name ) ) {
			return;
		}
		self::schedule( $name, Clock::now() );
	}

	/**
	 * Run one batch in this request, under the job's lock.
	 *
	 * @param string $name         Job name.
	 * @param int    $wait_seconds How long to wait for the lock, checked once a second.
	 * @return int|null Null when the lock could not be had, else the callback's return.
	 */
	public static function run_now( string $name, int $wait_seconds = 0 ): ?int {
		if ( ! isset( self::$jobs[ $name ] ) ) {
			return null;
		}
		$job    = self::$jobs[ $name ];
		$waited = 0;
		while ( ! self::take_lock( $name, $job['time_limit'] ) ) {
			if ( $waited >= $wait_seconds ) {
				return null;
			}
			sleep( 1 );
			++$waited;
		}

		$next = null;
		try {
			$result = call_user_func( $job['callback'] );
			$next   = null === $result ? null : (int) $result;
		} catch ( Throwable $e ) {
			Events::failure( 'job', get_class( $e ), array( 'job' => $name ) );
			$next = Clock::now() + self::RETRY_DELAY;
		} finally {
			delete_option( self::LOCK_PREFIX . $name );
		}

		if ( null !== $next ) {
			self::schedule( $name, $next );
		}
		return $next;
	}

	/**
	 * Whether the job holds its lock (a stale lock does not count).
	 *
	 * @param string $name Job name.
	 */
	public static function is_running( string $name ): bool {
		$held = get_option( self::LOCK_PREFIX . $name, false );
		if ( false === $held ) {
			return false;
		}
		$limit = self::$jobs[ $name ]['time_limit'] ?? self::DEFAULT_LIMIT;
		return (int) $held >= Clock::now() - ( $limit + self::LOCK_GRACE );
	}

	/**
	 * The Unix time of the job's scheduled run.
	 *
	 * @param string $name Job name.
	 */
	public static function next_run( string $name ): ?int {
		if ( function_exists( 'as_next_scheduled_action' ) ) {
			$next = as_next_scheduled_action( self::hook( $name ), array(), self::GROUP );
			if ( true === $next ) {
				return Clock::now(); // Running right now.
			}
			return $next ? (int) $next : null;
		}
		$next = wp_next_scheduled( self::hook( $name ) );
		return $next ? (int) $next : null;
	}

	/**
	 * Unschedule every registered job (deactivation). Locks and data stay.
	 */
	public static function unschedule_all(): void {
		foreach ( array_keys( self::$jobs ) as $name ) {
			self::clear( $name );
		}
	}

	/**
	 * The runner's action name.
	 *
	 * @param string $name Job name.
	 */
	private static function hook( string $name ): string {
		return self::HOOK_PREFIX . $name;
	}

	/**
	 * Remove the job's scheduled run.
	 *
	 * @param string $name Job name.
	 */
	private static function clear( string $name ): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::hook( $name ), array(), self::GROUP );
			return;
		}
		wp_clear_scheduled_hook( self::hook( $name ) );
	}

	/**
	 * Take the lock atomically; a stale one is deleted and taking it tried once more.
	 *
	 * @param string $name       Job name.
	 * @param int    $time_limit Seconds a batch may use.
	 */
	private static function take_lock( string $name, int $time_limit ): bool {
		$option = self::LOCK_PREFIX . $name;
		if ( add_option( $option, Clock::now(), '', false ) ) {
			return true;
		}
		wp_cache_delete( $option, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		$held = (int) get_option( $option, 0 );
		if ( $held >= Clock::now() - ( $time_limit + self::LOCK_GRACE ) ) {
			return false;
		}
		delete_option( $option );
		return (bool) add_option( $option, Clock::now(), '', false );
	}
}
