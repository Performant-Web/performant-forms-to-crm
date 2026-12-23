<?php
/**
 * The daily retention run (SPEC §8 F6).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Jobs;

use Performant\FormsToCrm\Core\Clock;
use Performant\FormsToCrm\Core\Events;
use Performant\FormsToCrm\Core\Jobs;
use Performant\FormsToCrm\Entries;

/**
 * Deletes rows older than the retention setting, 500 a batch, whatever their status.
 */
final class CleanupJob {

	const NAME       = 'cleanup';
	const BATCH_SIZE = 500;
	const DEFAULT    = 30;
	const CHOICES    = array( 7, 30, 90 );

	/**
	 * Days a row is kept: the setting when it is 7, 30 or 90, else 30.
	 */
	public static function retention_days(): int {
		$settings = get_option( 'perfcrm_settings', array() );
		$days     = is_array( $settings ) && isset( $settings['retention_days'] ) ? $settings['retention_days'] : 0;
		return is_numeric( $days ) && in_array( (int) $days, self::CHOICES, true ) ? (int) $days : self::DEFAULT;
	}

	/**
	 * Schedule a run now when none is scheduled and none is running.
	 */
	public static function ensure_scheduled(): void {
		if ( null === Jobs::next_run( self::NAME ) && ! Jobs::is_running( self::NAME ) ) {
			Jobs::schedule( self::NAME, Clock::now() );
		}
	}

	/**
	 * One batch of the run.
	 *
	 * @return int Unix time of the next batch.
	 */
	public static function batch(): int {
		$state = (array) get_option( 'perfcrm_state', array() );
		$days  = self::retention_days();
		$run   = isset( $state['cleanup_run'] ) && is_array( $state['cleanup_run'] ) ? $state['cleanup_run'] : array();
		$run   = array(
			'cutoff'      => (string) ( $run['cutoff'] ?? Clock::mysql( Clock::now() - $days * DAY_IN_SECONDS ) ),
			'deleted'     => (int) ( $run['deleted'] ?? 0 ),
			'undelivered' => (int) ( $run['undelivered'] ?? 0 ),
		);

		$rows = Entries::table_exists() ? Entries::expired( $run['cutoff'], self::BATCH_SIZE ) : null;
		if ( null === $rows ) {
			$state['cleanup_run'] = $run;
			update_option( 'perfcrm_state', $state, false );
			Events::failure( self::NAME, 'The entries table could not be read.' );
			return Clock::now() + HOUR_IN_SECONDS;
		}

		$ids   = array();
		$fresh = 0;
		foreach ( $rows as $row ) {
			$ids[] = $row['id'];
			if ( in_array( $row['status'], Entries::UNDELIVERED, true ) ) {
				++$fresh;
			}
		}
		$run['deleted']     += Entries::delete( $ids );
		$run['undelivered'] += $fresh;

		if ( $fresh > 0 ) {
			$state['dropped'] = (int) ( $state['dropped'] ?? 0 ) + $fresh;
		}
		if ( count( $rows ) >= self::BATCH_SIZE ) {
			$state['cleanup_run'] = $run;
			update_option( 'perfcrm_state', $state, false );
			return Clock::now();
		}

		unset( $state['cleanup_run'] );
		update_option( 'perfcrm_state', $state, false );
		self::log( $run, $days );
		if ( Entries::count_undelivered() > 0 ) {
			Jobs::wake( 'send' );
		}
		return Clock::now() + DAY_IN_SECONDS;
	}

	/**
	 * One event-log line for the run: no addresses, values or ids.
	 *
	 * @param array{deleted: int, undelivered: int} $run  The run's totals.
	 * @param int                                   $days Retention in days.
	 */
	private static function log( array $run, int $days ): void {
		$context = array(
			'deleted'     => $run['deleted'],
			'undelivered' => $run['undelivered'],
		);
		if ( $run['undelivered'] > 0 ) {
			Events::failure(
				self::NAME,
				sprintf(
					/* translators: 1: number of entries, 2: days */
					_n( '%1$d undelivered entry was deleted after %2$d days.', '%1$d undelivered entries were deleted after %2$d days.', $run['undelivered'], 'performant-forms-to-crm' ),
					$run['undelivered'],
					$days
				),
				$context
			);
		} elseif ( $run['deleted'] > 0 ) {
			Events::record( self::NAME, array( 'deleted' => $run['deleted'] ) );
		}
	}
}
