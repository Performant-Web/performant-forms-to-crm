<?php
/**
 * The few WP-CLI functions the plugin calls, as PHPStan needs to see them (WP-CLI is not a dependency).
 *
 * @package Performant\FormsToCrm
 */

// phpcs:ignoreFile

namespace WP_CLI\Utils {
	/**
	 * @param string                           $format Format.
	 * @param array<int, array<string, mixed>> $items  Rows.
	 * @param string[]                         $fields Columns.
	 */
	function format_items( $format, $items, $fields ) {}
}

namespace {
	class WP_CLI {
		/** @param string $message Message. */
		public static function line( $message = '' ) {}
		/** @param string $message Message. */
		public static function warning( $message ) {}
		/** @param int $code Exit code. */
		public static function halt( $code ) {}
		/**
		 * @param string $name Command.
		 * @param mixed  $callable Handler.
		 */
		public static function add_command( $name, $callable ) {}
	}
}
