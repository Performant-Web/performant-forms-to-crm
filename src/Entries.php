<?php
/**
 * The entries table: insert, read, cap, delete (SPEC §9).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm;

use Performant\FormsToCrm\Core\Clock;
use Performant\FormsToCrm\Core\Jobs;
use RuntimeException;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The plugin's own table; rows change on every write, so nothing is cached.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Only the table name is interpolated; values are prepared.

/**
 * Reads and writes rows of `{prefix}perfcrm_entries`. Times are UTC `Y-m-d H:i:s`.
 */
final class Entries {

	const MAX_ENTRIES = 10000;
	const UNDELIVERED = array( 'queued', 'retry', 'failed' );
	const BATCH       = 500;

	/**
	 * The table's name for the current site.
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'perfcrm_entries';
	}

	/**
	 * Whether the table exists for the current site.
	 */
	public static function table_exists(): bool {
		global $wpdb;
		$table = self::table();
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * Insert a row, first making room under the cap (F3 step 7).
	 *
	 * @param array<string, scalar|null> $row Column => value.
	 * @return int The new row's id.
	 * @throws RuntimeException When the insert fails.
	 */
	public static function insert( array $row ): int {
		global $wpdb;
		self::make_room();
		if ( false === $wpdb->insert( self::table(), $row ) ) {
			throw new RuntimeException( esc_html( (string) $wpdb->last_error ) );
		}
		return (int) $wpdb->insert_id;
	}

	/**
	 * At or over the cap, delete one row: finished first, then failed, then waiting, oldest first.
	 * Deleting an undelivered row is counted in `perfcrm_state['dropped']`.
	 */
	private static function make_room(): void {
		global $wpdb;
		$table = self::table();
		$max   = (int) apply_filters( 'perfcrm_max_entries', self::MAX_ENTRIES );
		if ( (int) self::quietly( fn() => $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ) ) < $max ) {
			return;
		}
		$victim = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, status FROM %i
			ORDER BY CASE WHEN status IN ('sent','skipped') THEN 0 WHEN status = 'failed' THEN 1 ELSE 2 END, id ASC
			LIMIT 1",
				$table
			),
			ARRAY_A
		);
		if ( ! is_array( $victim ) ) {
			return;
		}
		$wpdb->delete( $table, array( 'id' => (int) $victim['id'] ), array( '%d' ) );
		if ( in_array( $victim['status'], self::UNDELIVERED, true ) ) {
			$state            = (array) get_option( 'perfcrm_state', array() );
			$state['dropped'] = (int) ( $state['dropped'] ?? 0 ) + 1;
			update_option( 'perfcrm_state', $state, false );
		}
	}

	/**
	 * One row.
	 *
	 * @param int $id Row id.
	 * @return array<string, string|null>|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		$table = self::table();
		$row   = self::quietly( fn() => $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id ), ARRAY_A ) );
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Change some columns of one row.
	 *
	 * @param int                        $id      Row id.
	 * @param array<string, scalar|null> $columns Column => value.
	 */
	public static function update( int $id, array $columns ): bool {
		global $wpdb;
		return false !== $wpdb->update( self::table(), $columns, array( 'id' => $id ), null, array( '%d' ) );
	}

	/**
	 * Delete rows by id.
	 *
	 * @param int[] $ids Row ids.
	 * @return int Rows deleted.
	 */
	public static function delete( array $ids ): int {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ), static fn( int $id ): bool => $id > 0 ) );
		if ( array() === $ids ) {
			return 0;
		}
		$table        = self::table();
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id IN ({$placeholders})", array_merge( array( $table ), $ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The placeholders are built above.
	}

	/**
	 * Delete every `failed` row, 500 at a time (F5 "Delete all failed").
	 *
	 * @return int Rows deleted.
	 */
	public static function delete_failed(): int {
		global $wpdb;
		$table   = self::table();
		$deleted = 0;
		do {
			$batch    = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE status = 'failed' LIMIT %d", $table, self::BATCH ) );
			$deleted += $batch;
		} while ( self::BATCH === $batch );
		return $deleted;
	}

	/**
	 * Resend rows (F5): those `failed`, `retry` or `queued` wait to be sent now; the others are refused.
	 *
	 * @param int[] $ids Row ids.
	 * @return array{resent: int[], refused: int[]}
	 */
	public static function resend( array $ids ): array {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ), static fn( int $id ): bool => $id > 0 ) ) );
		if ( array() === $ids ) {
			return array(
				'resent'  => array(),
				'refused' => array(),
			);
		}
		$table        = self::table();
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$resendable   = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE id IN ({$placeholders}) AND status IN ('queued','retry','failed')", array_merge( array( $table ), $ids ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The placeholders are built above.
		$resent       = array_values( array_intersect( $ids, $resendable ) );
		self::requeue( $resent );
		return array(
			'resent'  => $resent,
			'refused' => array_values( array_diff( $ids, $resent ) ),
		);
	}

	/**
	 * Resend every `failed` row (F5 "Resend all failed").
	 *
	 * @return array{resent: int[], refused: int[]}
	 */
	public static function resend_failed(): array {
		global $wpdb;
		$table = self::table();
		$ids   = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE status = 'failed' ORDER BY id", $table ) ) );
		self::requeue( $ids );
		return array(
			'resent'  => $ids,
			'refused' => array(),
		);
	}

	/**
	 * Make rows wait to be sent now, with a fresh count of tries and no old error, then wake the send job.
	 * Only rows still `failed`, `retry` or `queued` change.
	 *
	 * @param int[] $ids Row ids.
	 */
	private static function requeue( array $ids ): void {
		global $wpdb;
		if ( array() === $ids ) {
			return;
		}
		$table = self::table();
		foreach ( array_chunk( $ids, self::BATCH ) as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			$wpdb->query(
				$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The placeholders are built above.
					"UPDATE %i SET status = 'queued', reason = NULL, attempts = 0, next_try = %s, last_code = NULL, last_error = NULL
					WHERE id IN ({$placeholders}) AND status IN ('queued','retry','failed')",
					array_merge( array( $table, Clock::mysql() ), $chunk )
				)
			);
		}
		Jobs::wake( 'send' );
	}

	/**
	 * Rows created before a time, oldest first (the retention run).
	 *
	 * @param string $cutoff UTC time; rows with `created` before it.
	 * @param int    $limit  Most rows to return.
	 * @return array<int, array{id: int, status: string}>|null Null when the read failed.
	 */
	public static function expired( string $cutoff, int $limit = 500 ): ?array {
		global $wpdb;
		$table = self::table();
		$rows  = self::quietly(
			fn() => $wpdb->get_results(
				$wpdb->prepare( 'SELECT id, status FROM %i WHERE created < %s ORDER BY created ASC, id ASC LIMIT %d', $table, $cutoff, max( 0, $limit ) ),
				ARRAY_A
			)
		);
		if ( ! is_array( $rows ) || '' !== (string) $wpdb->last_error ) {
			return null;
		}
		return array_map(
			static fn( array $row ): array => array(
				'id'     => (int) $row['id'],
				'status' => (string) $row['status'],
			),
			$rows
		);
	}

	/**
	 * Full rows for an email address, oldest first, a page at a time (the privacy exporter).
	 * `email = %s` uses the `(email)` index; the table's collation decides case.
	 *
	 * @param string $email    The email address.
	 * @param int    $page     Page, from 1.
	 * @param int    $per_page Rows a page.
	 * @return array<int, array<string, string|null>>|null Null when the read failed.
	 */
	public static function by_email( string $email, int $page, int $per_page = 100 ): ?array {
		global $wpdb;
		$table    = self::table();
		$per_page = max( 1, $per_page );
		$offset   = max( 0, $page - 1 ) * $per_page;
		$rows     = self::quietly(
			fn() => $wpdb->get_results(
				$wpdb->prepare( 'SELECT * FROM %i WHERE email = %s ORDER BY created ASC, id ASC LIMIT %d OFFSET %d', $table, $email, $per_page, $offset ),
				ARRAY_A
			)
		);
		return is_array( $rows ) && '' === (string) $wpdb->last_error ? $rows : null;
	}

	/**
	 * Delete up to `$limit` rows for an email address, lowest id first (the privacy eraser).
	 *
	 * @param string $email The email address.
	 * @param int    $limit Most rows to delete.
	 * @return array<int, array{status: string, crm: string}>|null The deleted rows; null when the read failed.
	 */
	public static function delete_by_email( string $email, int $limit = 100 ): ?array {
		global $wpdb;
		$table = self::table();
		$rows  = self::quietly(
			fn() => $wpdb->get_results(
				$wpdb->prepare( 'SELECT id, status, crm FROM %i WHERE email = %s ORDER BY id ASC LIMIT %d', $table, $email, max( 1, $limit ) ),
				ARRAY_A
			)
		);
		if ( ! is_array( $rows ) || '' !== (string) $wpdb->last_error ) {
			return null;
		}
		self::delete( array_column( $rows, 'id' ) );
		return array_map(
			static fn( array $row ): array => array(
				'status' => (string) $row['status'],
				'crm'    => (string) $row['crm'],
			),
			$rows
		);
	}

	/**
	 * Delete every row.
	 *
	 * @return int Rows deleted.
	 */
	public static function delete_all(): int {
		global $wpdb;
		$table = self::table();
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $table ) );
	}

	/**
	 * Rows due to be sent: queued or retry, next_try reached, earliest first.
	 *
	 * @param string $now   UTC time.
	 * @param int    $limit Most rows to return.
	 * @return array<int, array<string, string|null>>
	 */
	public static function due( string $now, int $limit ): array {
		global $wpdb;
		$table = self::table();
		$rows  = self::quietly(
			fn() => $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE status IN (\'queued\',\'retry\') AND next_try <= %s ORDER BY next_try ASC, id ASC LIMIT %d',
					$table,
					$now,
					max( 0, $limit )
				),
				ARRAY_A
			)
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * The lowest next_try of the rows waiting to retry.
	 */
	public static function earliest_retry(): ?string {
		global $wpdb;
		$table = self::table();
		$value = self::quietly( fn() => $wpdb->get_var( $wpdb->prepare( "SELECT MIN(next_try) FROM %i WHERE status = 'retry'", $table ) ) );
		return is_string( $value ) ? $value : null;
	}

	/**
	 * Rows sent at or after a time (the green status line).
	 *
	 * @param string $since UTC time.
	 */
	public static function count_sent_since( string $since ): int {
		global $wpdb;
		$table = self::table();
		return (int) self::quietly( fn() => $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'sent' AND sent_at >= %s", $table, $since ) ) );
	}

	/**
	 * Row counts by status, in one query.
	 *
	 * @return array<string, int>
	 */
	public static function count_by_status(): array {
		global $wpdb;
		$table  = self::table();
		$rows   = self::quietly( fn() => $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS n FROM %i GROUP BY status', $table ), ARRAY_A ) );
		$counts = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$counts[ (string) $row['status'] ] = (int) $row['n'];
		}
		return $counts;
	}

	/**
	 * Rows not yet delivered (queued, retry, failed); with a CRM, only those made for another CRM (F1's switch check).
	 *
	 * @param string|null $other_than_crm Count only rows whose crm differs from this one.
	 */
	public static function count_undelivered( ?string $other_than_crm = null ): int {
		global $wpdb;
		$table = self::table();
		if ( null === $other_than_crm ) {
			return (int) self::quietly( fn() => $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status IN ('queued','retry','failed')", $table ) ) );
		}
		return (int) self::quietly( fn() => $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status IN ('queued','retry','failed') AND crm <> %s", $table, $other_than_crm ) ) );
	}

	/**
	 * The CRM of one undelivered row made for another CRM (F1's switch message), or null.
	 *
	 * @param string $other_than_crm The CRM being connected.
	 */
	public static function undelivered_crm( string $other_than_crm ): ?string {
		global $wpdb;
		$table = self::table();
		$crm   = self::quietly( fn() => $wpdb->get_var( $wpdb->prepare( "SELECT crm FROM %i WHERE status IN ('queued','retry','failed') AND crm <> %s ORDER BY id LIMIT 1", $table, $other_than_crm ) ) );
		return null === $crm ? null : (string) $crm;
	}

	/**
	 * The WHERE clause and its values for the Entries tab's filters.
	 *
	 * @param array{status?: string, form?: string, s?: string} $filters `status` (a status or `undelivered`), `form` (`<source>:<id>`), `s` (an email address).
	 * @return array{0: string, 1: array<int, string|int>}
	 */
	private static function where( array $filters ): array {
		$clauses = array();
		$values  = array();
		$status  = (string) ( $filters['status'] ?? '' );
		if ( 'undelivered' === $status ) {
			$clauses[] = "status IN ('queued','retry','failed')";
		} elseif ( in_array( $status, array( 'queued', 'retry', 'sent', 'failed', 'skipped' ), true ) ) {
			$clauses[] = 'status = %s';
			$values[]  = $status;
		}
		$form = explode( ':', (string) ( $filters['form'] ?? '' ) );
		if ( 2 === count( $form ) && '' !== $form[0] ) {
			$clauses[] = 'source = %s AND form_id = %d';
			$values[]  = $form[0];
			$values[]  = (int) $form[1];
		}
		$email = trim( (string) ( $filters['s'] ?? '' ) );
		if ( '' !== $email ) {
			$clauses[] = 'email = %s';
			$values[]  = $email;
		}
		return array( array() === $clauses ? '1=1' : implode( ' AND ', $clauses ), $values );
	}

	/**
	 * One page of the Entries tab, newest first. Never selects `payload`. A failed read returns an empty list and leaves `$wpdb->last_error` set.
	 *
	 * @param array{status?: string, form?: string, s?: string} $filters  The filters.
	 * @param int                                               $page     Page, from 1.
	 * @param int                                               $per_page Rows a page.
	 * @return array<int, array<string, string|null>>
	 */
	public static function list( array $filters, int $page, int $per_page ): array {
		global $wpdb;
		$table                 = self::table();
		list( $where, $values) = self::where( $filters );
		$values[]              = max( 1, $per_page );
		$values[]              = max( 0, $page - 1 ) * max( 1, $per_page );
		$sql                   = "SELECT id, source, form_id, created, status, reason, attempts, next_try, crm, crm_id, crm_new, fields, left_out, last_code, last_error, email FROM %i WHERE {$where} ORDER BY created DESC, id DESC LIMIT %d OFFSET %d";
		$rows                  = self::quietly( fn() => $wpdb->get_results( $wpdb->prepare( $sql, array_merge( array( $table ), $values ) ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholders are built in where().
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Rows matching the Entries tab's filters.
	 *
	 * @param array{status?: string, form?: string, s?: string} $filters The filters.
	 */
	public static function count( array $filters ): int {
		global $wpdb;
		$table                 = self::table();
		list( $where, $values) = self::where( $filters );
		$sql                   = "SELECT COUNT(*) FROM %i WHERE {$where}";
		return (int) self::quietly( fn() => $wpdb->get_var( $wpdb->prepare( $sql, array_merge( array( $table ), $values ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- where() gives fixed clauses with placeholders.
	}

	/**
	 * The forms that have rows (the form filter's choices).
	 *
	 * @return array<int, array{source: string, form_id: int}>
	 */
	public static function forms_with_rows(): array {
		global $wpdb;
		$table = self::table();
		$rows  = self::quietly( fn() => $wpdb->get_results( $wpdb->prepare( 'SELECT DISTINCT source, form_id FROM %i ORDER BY source, form_id', $table ), ARRAY_A ) );
		return array_map(
			static fn( array $row ): array => array(
				'source'  => (string) $row['source'],
				'form_id' => (int) $row['form_id'],
			),
			is_array( $rows ) ? $rows : array()
		);
	}

	/**
	 * Run a read with database errors kept quiet: a missing table reads as empty (the status header reports it).
	 *
	 * @param callable(): mixed $read The read.
	 * @return mixed
	 */
	private static function quietly( callable $read ) {
		global $wpdb;
		$suppressed = $wpdb->suppress_errors( true );
		$result     = $read();
		$wpdb->suppress_errors( $suppressed );
		return $result;
	}
}
