<?php
/**
 * The product's clock (CORE C6/C7 support).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Core;

/**
 * Every time the product compares or stores comes from here, so tests can move it.
 */
final class Clock {

	/**
	 * Seconds added to the real time. Tests and the dev-only CRM lab only.
	 *
	 * @var int
	 */
	private static $offset = 0;

	/**
	 * Current Unix time plus the offset.
	 *
	 * @return int
	 */
	public static function now(): int {
		return time() + self::$offset;
	}

	/**
	 * A UTC `Y-m-d H:i:s` string.
	 *
	 * @param int|null $ts Unix time; now when null.
	 * @return string
	 */
	public static function mysql( ?int $ts = null ): string {
		return gmdate( 'Y-m-d H:i:s', $ts ?? self::now() );
	}

	/**
	 * Move the clock. Never called by plugin code.
	 *
	 * @param int $seconds Seconds to add to the real time.
	 */
	public static function set_offset( int $seconds ): void {
		self::$offset = $seconds;
	}
}
