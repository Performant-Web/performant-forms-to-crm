<?php
/**
 * SPEC F5's 12 entries for one Contact Form 7 form (form 1): 3 sent, 2 queued, 2 retry, 3 failed, 2 skipped,
 * two of them for ada@example.com. Required by PHPUnit, or run with `wp eval-file` by Playwright. Returns the
 * rows inserted, each with its `id`. Entry 1 is the oldest; each is a minute newer than the one before.
 *
 * @package Performant\FormsToCrm
 */

use Performant\FormsToCrm\Core\Clock;
use Performant\FormsToCrm\Entries;

$perfcrm_specs = array(
	array( 'sent', 'ada@example.com', array( 'crm_id' => '501', 'crm_new' => 1, 'fields' => '["email","firstname"]' ) ),
	array( 'sent', 'bob@example.com', array( 'crm_id' => '502', 'crm_new' => 0, 'fields' => '["email"]' ) ),
	array( 'sent', 'cy@example.com', array( 'crm_id' => '503', 'reason' => 'matched', 'fields' => '[]' ) ),
	array( 'queued', 'dee@example.com', array() ),
	array( 'queued', 'ada@example.com', array() ),
	array( 'retry', 'eve@example.com', array( 'attempts' => 2, 'last_code' => 503, 'last_error' => 'Service unavailable' ) ),
	array( 'retry', 'fay@example.com', array( 'attempts' => 1, 'last_code' => 429, 'last_error' => 'Too many requests' ) ),
	array( 'failed', 'gus@example.com', array( 'reason' => 'rejected', 'attempts' => 1, 'last_code' => 400, 'last_error' => 'Invalid property' ) ),
	array( 'failed', 'hal@example.com', array( 'reason' => 'gave_up', 'attempts' => 5, 'last_code' => 500, 'last_error' => 'Server error' ) ),
	array( 'failed', 'ivy@example.com', array( 'reason' => 'rejected', 'attempts' => 1, 'last_code' => 400, 'last_error' => 'Invalid email' ) ),
	array( 'skipped', null, array( 'reason' => 'email' ) ),
	array( 'skipped', null, array( 'reason' => 'consent' ) ),
);

$perfcrm_base = Clock::now() - 3600;
$perfcrm_rows = array();
foreach ( $perfcrm_specs as $perfcrm_i => $perfcrm_spec ) {
	$perfcrm_row = array_merge(
		array(
			'source'  => 'cf7',
			'form_id' => 1,
			'created' => Clock::mysql( $perfcrm_base + 60 * $perfcrm_i ),
			'status'  => $perfcrm_spec[0],
			'crm'     => 'hubspot',
			'email'   => $perfcrm_spec[1],
			'payload' => in_array( $perfcrm_spec[0], array( 'sent', 'skipped' ), true ) ? null : wp_json_encode( array( 'your-email' => 'payload-value-' . $perfcrm_i ) ),
		),
		$perfcrm_spec[2]
	);
	if ( in_array( $perfcrm_spec[0], array( 'queued', 'retry' ), true ) ) {
		$perfcrm_row['next_try'] = Clock::mysql( $perfcrm_base + 7200 );
	}
	if ( 'sent' === $perfcrm_spec[0] ) {
		$perfcrm_row['sent_at'] = $perfcrm_row['created'];
	}
	$perfcrm_row['id'] = Entries::insert( $perfcrm_row );
	$perfcrm_rows[]    = $perfcrm_row;
}
return $perfcrm_rows;
