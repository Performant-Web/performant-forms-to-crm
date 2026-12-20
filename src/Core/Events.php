<?php
/**
 * Event log (CORE C6).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Core;

/**
 * A short, capped log: 30 days, newest 1,000 lines. Callers pass no email address,
 * value, token or CRM message text; this class does not scrub.
 */
final class Events {

	const OPTION   = 'perfcrm_log';
	const MAX_DAYS = 30;
	const MAX_ROWS = 1000;

	/**
	 * Record an informational line.
	 *
	 * @param string               $type    Short type, e.g. `http`.
	 * @param array<string, mixed> $context Small scalar context.
	 */
	public static function record( string $type, array $context = array() ): void {
		self::write( $type, 'info', '', $context );
	}

	/**
	 * Record a failure.
	 *
	 * @param string               $type    Short type.
	 * @param string               $message Reason, without personal data.
	 * @param array<string, mixed> $context Small scalar context.
	 */
	public static function failure( string $type, string $message, array $context = array() ): void {
		self::write( $type, 'error', $message, $context );
	}

	/**
	 * The newest lines first.
	 *
	 * @param int $limit How many.
	 * @return array<int, array<string, mixed>>
	 */
	public static function lines( int $limit = 20 ): array {
		return array_slice( array_reverse( self::all() ), 0, max( 0, $limit ) );
	}

	/**
	 * Stored lines, oldest first.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function all(): array {
		$log = get_option( self::OPTION, array() );
		return is_array( $log ) ? array_values( $log ) : array();
	}

	/**
	 * Append a line, then drop the old and the surplus.
	 *
	 * @param string               $type    Type.
	 * @param string               $level   `info` or `error`.
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context.
	 */
	private static function write( string $type, string $level, string $message, array $context ): void {
		$log   = self::all();
		$log[] = array(
			'time'    => Clock::mysql(),
			'type'    => $type,
			'level'   => $level,
			'message' => $message,
			'context' => $context,
		);

		$oldest = Clock::mysql( Clock::now() - self::MAX_DAYS * DAY_IN_SECONDS );
		$log    = array_values(
			array_filter(
				$log,
				static function ( $line ) use ( $oldest ) {
					return isset( $line['time'] ) && $line['time'] >= $oldest;
				}
			)
		);
		// The sort is stable: equal times keep insertion order.
		usort(
			$log,
			static function ( $a, $b ) {
				return strcmp( $a['time'], $b['time'] );
			}
		);
		$log = array_slice( $log, -self::MAX_ROWS );

		update_option( self::OPTION, $log, false );
	}
}
