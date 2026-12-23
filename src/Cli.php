<?php
/**
 * WP-CLI: `wp performant-crm status | list | send | resend` (SPEC F7).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm;

use Performant\FormsToCrm\Core\Clock;
use Performant\FormsToCrm\Core\Jobs;
use Performant\FormsToCrm\Jobs\SendJob;

/**
 * A person at the shell counts as the owner, so no capability is checked. Each `*_result()` method does the
 * work and returns `[ exit code, lines, rows ]`; the WP-CLI methods only print it and halt with the code.
 * Nothing here reads the token, an email address, a payload or an error body (Must never 5).
 */
final class Cli {

	const STATUSES = array( 'queued', 'retry', 'failed', 'sent', 'skipped' );
	const FORMATS  = array( 'table', 'json', 'csv' );
	const COLUMNS  = array( 'id', 'created', 'source', 'form_id', 'status', 'reason', 'attempts', 'crm_id', 'last_code' );
	const MAX_RUNS = 1000;

	/**
	 * Show the status header, the connection and the counts by status.
	 *
	 * @when after_wp_load
	 */
	public function status(): void {
		$result = self::status_result();
		self::output( $result );
	}

	/**
	 * List entries, newest first. Columns: id, created, source, form_id, status, reason, attempts, crm_id, last_code.
	 *
	 * ## OPTIONS
	 *
	 * [--status=<status>]
	 * : queued, retry, failed, sent or skipped.
	 *
	 * [--format=<format>]
	 * : table (default), json or csv.
	 *
	 * @param array<int, string>    $args  Positional arguments.
	 * @param array<string, string> $assoc Flags.
	 */
	public function list( $args, $assoc ): void {
		unset( $args );
		$result = self::list_result( $assoc );
		if ( 0 === $result[0] && array() !== $result[2] ) {
			\WP_CLI\Utils\format_items( (string) ( $assoc['format'] ?? 'table' ), $result[2], self::COLUMNS );
			\WP_CLI::halt( 0 );
		}
		if ( 0 === $result[0] && 'table' !== ( $assoc['format'] ?? 'table' ) ) {
			\WP_CLI\Utils\format_items( (string) $assoc['format'], array(), self::COLUMNS );
			\WP_CLI::halt( 0 );
		}
		self::output( $result );
	}

	/**
	 * Send what is due, batch after batch, until nothing is left to send now.
	 */
	public function send(): void {
		self::output( self::send_result() );
	}

	/**
	 * Send entries again.
	 *
	 * ## OPTIONS
	 *
	 * [<id>...]
	 * : Entry ids.
	 *
	 * [--failed]
	 * : Resend every failed entry.
	 *
	 * @param array<int, string>         $args  Entry ids.
	 * @param array<string, string|bool> $assoc Flags.
	 */
	public function resend( $args, $assoc ): void {
		self::output( self::resend_result( $args, ! empty( $assoc['failed'] ) ) );
	}

	/**
	 * `status`.
	 *
	 * @return array{0: int, 1: string[], 2: array<int, array<string, mixed>>}
	 */
	public static function status_result(): array {
		$broken = self::install();
		if ( null !== $broken ) {
			return $broken;
		}
		$header     = Status::header();
		$lines      = array( $header['colour'] . ': ' . $header['text'] );
		$connection = Connection::get();
		if ( null === $connection ) {
			$lines[] = 'Connection: none';
		} else {
			$line = 'Connection: ' . ( $connection['crm'] ?? '' ) . ' ' . ( $connection['state'] ?? '' );
			if ( ! empty( $connection['reason'] ) ) {
				$line .= ', ' . $connection['reason'];
			}
			if ( ! empty( $connection['connected_at'] ) ) {
				$line .= ', connected ' . $connection['connected_at'];
			}
			$lines[] = $line;
		}
		$counts = Entries::count_by_status();
		foreach ( self::STATUSES as $status ) {
			$lines[] = $status . ': ' . ( $counts[ $status ] ?? 0 );
		}
		return array( 0, $lines, array() );
	}

	/**
	 * `list`.
	 *
	 * @param array<string, string> $assoc The flags: `status`, `format`.
	 * @return array{0: int, 1: string[], 2: array<int, array<string, mixed>>}
	 */
	public static function list_result( array $assoc ): array {
		$status = isset( $assoc['status'] ) ? (string) $assoc['status'] : null;
		if ( null !== $status && ! in_array( $status, self::STATUSES, true ) ) {
			return array( 2, array( "Unknown --status: {$status}. Use queued, retry, failed, sent or skipped." ), array() );
		}
		$format = isset( $assoc['format'] ) ? (string) $assoc['format'] : 'table';
		if ( ! in_array( $format, self::FORMATS, true ) ) {
			return array( 2, array( "Unknown --format: {$format}. Use table, json or csv." ), array() );
		}
		$broken = self::install();
		if ( null !== $broken ) {
			return $broken;
		}
		$rows = array();
		foreach ( Entries::list( null === $status ? array() : array( 'status' => $status ), 1, Entries::MAX_ENTRIES ) as $row ) {
			$rows[] = array_intersect_key( array_merge( array_fill_keys( self::COLUMNS, null ), $row ), array_flip( self::COLUMNS ) );
		}
		$lines = array() === $rows && 'table' === $format ? array( 'No entries.' ) : array();
		return array( 0, $lines, $rows );
	}

	/**
	 * `send`.
	 *
	 * @param int $lock_wait Seconds the first batch waits for the job's lock.
	 * @return array{0: int, 1: string[], 2: array<int, array<string, mixed>>}
	 */
	public static function send_result( int $lock_wait = 30 ): array {
		$broken = self::install();
		if ( null !== $broken ) {
			return $broken;
		}
		$connection = Connection::get();
		if ( null === $connection ) {
			return array( 1, array( 'No CRM is connected.' ), array() );
		}
		if ( 'broken' === ( $connection['state'] ?? '' ) ) {
			return array( 1, array( 'The connection to ' . ( $connection['crm'] ?? '' ) . ' needs attention: ' . ( $connection['reason'] ?? '' ) . '. Connect again on Tools → Forms to CRM.' ), array() );
		}
		$before = Entries::count_by_status();
		for ( $run = 0; $run < self::MAX_RUNS; $run++ ) {
			if ( array() === Entries::due( Clock::mysql(), 1 ) || ! Connection::is_connected() || null !== SendJob::paused_until() ) {
				break;
			}
			if ( null === Jobs::run_now( SendJob::NAME, 0 === $run ? $lock_wait : 0 ) ) {
				if ( 0 === $run && Jobs::is_running( SendJob::NAME ) ) {
					return array( 1, array( 'Another send is running; try again in a minute.' ), array() );
				}
				break;
			}
		}
		return array( 0, self::send_summary( $before ), array() );
	}

	/**
	 * `resend`.
	 *
	 * @param array<int, int|string> $ids    Entry ids as given.
	 * @param bool                   $failed Whether `--failed` was given.
	 * @return array{0: int, 1: string[], 2: array<int, array<string, mixed>>}
	 */
	public static function resend_result( array $ids, bool $failed ): array {
		if ( ( array() !== $ids ) === $failed ) {
			return array( 2, array( 'Give entry ids or --failed, not both.' ), array() );
		}
		$clean = array();
		foreach ( $ids as $id ) {
			if ( ! ctype_digit( (string) $id ) || (int) $id < 1 ) {
				return array( 2, array( "Not an entry id: {$id}. Ids are positive whole numbers." ), array() );
			}
			$clean[] = (int) $id;
		}
		$broken = self::install();
		if ( null !== $broken ) {
			return $broken;
		}
		if ( null === Connection::get() ) {
			return array( 1, array( 'No CRM is connected.' ), array() );
		}
		$result = $failed ? Entries::resend_failed() : Entries::resend( $clean );
		if ( $failed && array() === $result['resent'] ) {
			return array( 0, array( 'No failed entries.' ), array() );
		}
		$lines = array( 'Resent: ' . self::ids( $result['resent'] ) . '. Refused: ' . self::ids( $result['refused'] ) . '.' );
		return array( array() === $result['resent'] ? 2 : 0, $lines, array() );
	}

	/**
	 * "Sent: a. Failed: b. Waiting: c." and why the loop stopped, if it was a pause or a broken connection.
	 *
	 * @param array<string, int> $before Counts at the start.
	 * @return string[]
	 */
	private static function send_summary( array $before ): array {
		$now     = Entries::count_by_status();
		$sent    = max( 0, ( $now['sent'] ?? 0 ) - ( $before['sent'] ?? 0 ) );
		$failed  = max( 0, ( $now['failed'] ?? 0 ) - ( $before['failed'] ?? 0 ) );
		$waiting = ( $now['queued'] ?? 0 ) + ( $now['retry'] ?? 0 );
		$lines   = array( "Sent: {$sent}. Failed: {$failed}. Waiting: {$waiting}." );
		$paused  = SendJob::paused_until();
		$crm     = (string) Connection::crm();
		if ( null !== $paused ) {
			$lines[] = "{$crm} asked us to slow down. Sending resumes at " . Clock::mysql( $paused ) . ' UTC.';
		} elseif ( 'broken' === ( Connection::get()['state'] ?? '' ) ) {
			$lines[] = "The connection to {$crm} needs attention: " . ( Connection::get()['reason'] ?? '' ) . '.';
		}
		return $lines;
	}

	/**
	 * Create the current site's table if it is missing (SPEC §11), as the screen's status header does.
	 *
	 * @return array{0: int, 1: string[], 2: array<int, array<string, mixed>>}|null The exit-1 answer, or null when the table is there.
	 */
	private static function install(): ?array {
		$error = Lifecycle::ensure_installed();
		if ( ! is_wp_error( $error ) ) {
			return null;
		}
		return array( 1, array( "The plugin's table could not be created: " . $error->get_error_message() ), array() );
	}

	/**
	 * Ids for a message, or "none".
	 *
	 * @param int[] $ids Ids.
	 */
	private static function ids( array $ids ): string {
		return array() === $ids ? 'none' : implode( ', ', $ids );
	}

	/**
	 * Print a result and end with its exit code.
	 *
	 * @param array{0: int, 1: string[], 2: array<int, array<string, mixed>>} $result The result.
	 */
	private static function output( array $result ): void {
		foreach ( $result[1] as $line ) {
			if ( 0 === $result[0] ) {
				\WP_CLI::line( $line );
			} else {
				\WP_CLI::warning( $line );
			}
		}
		\WP_CLI::halt( $result[0] );
	}
}
