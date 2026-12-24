<?php
/**
 * SPEC §12's large fixture: 10,000 entries for one Contact Form 7 form (form 1), in F5's proportions (the 12-entry
 * fixture repeated), `created` spread over the last 29 days so CleanupJob deletes none, emails `user<n>@example.com`.
 * One multi-row INSERT per 500 rows. Run with `wp eval-file`; add `--delete` to remove them instead (a test requires
 * it and sets `$perfcrm_large_delete`). Returns the number of rows inserted or deleted.
 *
 * @package Performant\FormsToCrm
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- A fixture writes our own table directly.

use Performant\FormsToCrm\Core\Clock;
use Performant\FormsToCrm\Entries;

global $wpdb;
$perfcrm_table  = Entries::table();
$perfcrm_total  = 10000;
$perfcrm_delete = ! empty( $GLOBALS['perfcrm_large_delete'] ) || in_array( '--delete', (array) ( $_SERVER['argv'] ?? array() ), true );

if ( $perfcrm_delete ) {
	return (int) $wpdb->query( "DELETE FROM {$perfcrm_table} WHERE source = 'cf7' AND form_id = 1 AND email LIKE 'user%@example.com'" );
}

// F5's statuses, in the 12-entry fixture's order: 3 sent, 2 queued, 2 retry, 3 failed, 2 skipped.
$perfcrm_pattern = array( 'sent', 'sent', 'sent', 'queued', 'queued', 'retry', 'retry', 'failed', 'failed', 'failed', 'skipped', 'skipped' );
$perfcrm_now     = Clock::now();
$perfcrm_span    = 29 * DAY_IN_SECONDS - HOUR_IN_SECONDS;
$perfcrm_start   = $perfcrm_now - 29 * DAY_IN_SECONDS + HOUR_IN_SECONDS;
$perfcrm_next    = Clock::mysql( $perfcrm_now + 2 * HOUR_IN_SECONDS );
$perfcrm_inserted = 0;
// A prepared value, or NULL (prepare() would turn null into an empty string).
$perfcrm_quote = static fn( ?string $value ): string => null === $value ? 'NULL' : $wpdb->prepare( '%s', $value );

for ( $perfcrm_from = 0; $perfcrm_from < $perfcrm_total; $perfcrm_from += 500 ) {
	$perfcrm_values = array();
	for ( $perfcrm_n = $perfcrm_from; $perfcrm_n < $perfcrm_from + 500; $perfcrm_n++ ) {
		$perfcrm_status  = $perfcrm_pattern[ $perfcrm_n % 12 ];
		$perfcrm_created = Clock::mysql( $perfcrm_start + intdiv( $perfcrm_n * $perfcrm_span, $perfcrm_total ) );
		$perfcrm_email   = 'user' . $perfcrm_n . '@example.com';
		$perfcrm_payload = in_array( $perfcrm_status, array( 'sent', 'skipped' ), true ) ? null : wp_json_encode(
			array(
				'your-email' => $perfcrm_email,
				'your-name'  => 'User ' . $perfcrm_n,
			)
		);
		$perfcrm_waiting = in_array( $perfcrm_status, array( 'queued', 'retry' ), true );
		$perfcrm_values[] = '(' . implode(
			', ',
			array(
				"'cf7'",
				'1',
				$perfcrm_quote( $perfcrm_created ),
				$perfcrm_quote( $perfcrm_status ),
				"'hubspot'",
				$perfcrm_quote( $perfcrm_email ),
				$perfcrm_quote( $perfcrm_payload ),
				$perfcrm_quote( $perfcrm_waiting ? $perfcrm_next : null ),
				$perfcrm_quote( 'sent' === $perfcrm_status ? $perfcrm_created : null ),
				'retry' === $perfcrm_status ? '1' : '0',
			)
		) . ')';
	}
	$perfcrm_inserted += (int) $wpdb->query( "INSERT INTO {$perfcrm_table} (source, form_id, created, status, crm, email, payload, next_try, sent_at, attempts) VALUES " . implode( ',', $perfcrm_values ) );
}
return $perfcrm_inserted;
