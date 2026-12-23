<?php
/**
 * The background send (SPEC F4, "The job").
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Jobs;

use Performant\FormsToCrm\Alert;
use Performant\FormsToCrm\Connection;
use Performant\FormsToCrm\Core\Clock;
use Performant\FormsToCrm\Entries;
use Performant\FormsToCrm\Sender;

/**
 * One batch: up to 20 due entries or 20 seconds, one entry at a time (Must never 7, 9).
 */
final class SendJob {

	const NAME           = 'send';
	const BATCH_SIZE     = 20;
	const TIME_LIMIT     = 20;
	const TEMPORARY_STOP = 3;
	const TEMPORARY_WAIT = 300;

	/**
	 * Entries the last batch in this request tried; null until a batch runs.
	 *
	 * @var int|null
	 */
	private static ?int $tried = null;

	/**
	 * One batch.
	 *
	 * @return int|null Unix time of the next run, or null for none.
	 */
	public static function batch(): ?int {
		self::$tried       = 0;
		$state             = self::state();
		$state['last_run'] = Clock::mysql();
		update_option( Connection::STATE_OPTION, $state, false );

		$was_connected = Connection::is_connected();
		$failed        = 0;
		$count         = static function () use ( &$failed ): void {
			++$failed;
		};
		add_action( 'perfcrm_entry_failed', $count );
		$temporary = $was_connected && null === self::paused_until() ? self::send_due() : 0;
		remove_action( 'perfcrm_entry_failed', $count );

		Alert::after_batch( $failed, $was_connected && 'broken' === ( Connection::get()['state'] ?? '' ) );
		return self::next_run( $temporary >= self::TEMPORARY_STOP );
	}

	/**
	 * Try the due entries one at a time, re-checking the connection before each (a Disconnect stops the rest).
	 *
	 * @return int Temporary answers in a row when the batch ended.
	 */
	private static function send_due(): int {
		$started   = Clock::now();
		$temporary = 0;
		foreach ( Entries::due( Clock::mysql(), self::BATCH_SIZE ) as $entry ) {
			if ( Clock::now() - $started >= self::TIME_LIMIT || ! Connection::is_connected() ) {
				break;
			}
			$result = Sender::try( $entry );
			++self::$tried;
			$temporary = 'temporary' === $result ? $temporary + 1 : 0;
			if ( in_array( $result, array( 'broken', 'pause', 'held' ), true ) || $temporary >= self::TEMPORARY_STOP ) {
				break;
			}
		}
		return $temporary;
	}

	/**
	 * Entries the last batch in this request tried; null when no batch ran here.
	 */
	public static function tried(): ?int {
		return self::$tried;
	}

	/**
	 * Forget the count, before a run whose lock may not be had.
	 */
	public static function reset_tried(): void {
		self::$tried = null;
	}

	/**
	 * The Unix time a pause ends, or null when none is in force.
	 */
	public static function paused_until(): ?int {
		$until = self::state()['paused_until'] ?? null;
		$time  = is_string( $until ) && '' !== $until ? strtotime( $until . ' UTC' ) : false;
		return false !== $time && $time > Clock::now() ? $time : null;
	}

	/**
	 * F4's "What the job schedules when a run ends": the first line that applies.
	 *
	 * @param bool $temporary_stop Whether the batch stopped after 3 temporary answers in a row.
	 */
	private static function next_run( bool $temporary_stop ): ?int {
		if ( ! Connection::is_connected() ) {
			return null;
		}
		$paused = self::paused_until();
		if ( null !== $paused ) {
			return $paused;
		}
		if ( $temporary_stop ) {
			return Clock::now() + self::TEMPORARY_WAIT;
		}
		if ( array() !== Entries::due( Clock::mysql(), 1 ) ) {
			return Clock::now();
		}
		$retry = Entries::earliest_retry();
		$time  = null === $retry ? false : strtotime( $retry . ' UTC' );
		return false === $time ? null : (int) $time;
	}

	/**
	 * The `perfcrm_state` option.
	 *
	 * @return array<string, mixed>
	 */
	private static function state(): array {
		$state = get_option( Connection::STATE_OPTION, array() );
		return is_array( $state ) ? $state : array();
	}
}
