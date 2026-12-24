<?php
/**
 * WP-CLI results and exit codes (SPEC F7).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Tests;

use Performant\FormsToCrm\Cli;
use Performant\FormsToCrm\Core\Clock;
use Performant\FormsToCrm\Entries;
use Performant\FormsToCrm\Status;
use Performant\FormsToCrm\Tests\Support\SendFixtures;
use WP_UnitTestCase;

require_once __DIR__ . '/Support/SendFixtures.php';

/**
 * Tests the `*_result()` methods; the WP-CLI methods only print them.
 */
class CliTest extends WP_UnitTestCase {

	use SendFixtures;

	public function set_up() {
		parent::set_up();
		$this->set_up_sending();
	}

	public function tear_down() {
		$this->tear_down_sending();
		parent::tear_down();
	}

	/**
	 * Set a row's status.
	 *
	 * @param int    $id     Row id.
	 * @param string $status Status.
	 * @param string $created Created time.
	 */
	private function mark( int $id, string $status, string $created = '' ): void {
		$columns = array( 'status' => $status );
		if ( '' !== $created ) {
			$columns['created'] = $created;
		}
		Entries::update( $id, $columns );
	}

	public function test_list_rejects_unknown_status_and_format(): void {
		$result = Cli::list_result( array( 'status' => 'nope' ) );
		$this->assertSame( 2, $result[0] );
		$this->assertStringContainsString( 'Unknown --status: nope.', $result[1][0] );
		$this->assertSame( 2, Cli::list_result( array( 'format' => 'xml' ) )[0] );
	}

	public function test_list_has_only_the_nine_columns_newest_first(): void {
		$old  = $this->queue();
		$new  = $this->queue();
		$sent = $this->queue();
		$this->mark( $old, 'failed', '2026-01-01 10:00:00' );
		$this->mark( $new, 'failed', '2026-01-02 10:00:00' );
		$this->mark( $sent, 'sent' );
		$result = Cli::list_result(
			array(
				'status' => 'failed',
				'format' => 'json',
			)
		);
		$this->assertSame( 0, $result[0] );
		$this->assertSame( array( $new, $old ), array_map( 'intval', array_column( $result[2], 'id' ) ) );
		foreach ( $result[2] as $row ) {
			$this->assertSame( Cli::COLUMNS, array_keys( $row ) );
		}
	}

	public function test_list_empty_table_says_no_entries(): void {
		$this->assertSame( array( 0, array( 'No entries.' ), array() ), Cli::list_result( array() ) );
	}

	public function test_send_needs_a_working_connection(): void {
		delete_option( 'perfcrm_connection' );
		$this->assertSame( 1, Cli::send_result()[0] );
		update_option(
			'perfcrm_connection',
			array(
				'crm'    => 'hubspot',
				'state'  => 'broken',
				'reason' => 'token',
			),
			false
		);
		$result = Cli::send_result();
		$this->assertSame( 1, $result[0] );
		$this->assertStringContainsString( 'token', $result[1][0] );
	}

	public function test_send_runs_batches_and_counts(): void {
		$this->queue();
		$this->queue();
		$this->queue();
		$this->answers( 'create-201', 'create-201', '400' );
		$result = Cli::send_result();
		$this->assertSame( 0, $result[0] );
		$this->assertSame( array( 'Sent: 2. Failed: 1. Waiting: 0.' ), $result[1] );
	}

	public function test_send_stops_on_a_pause(): void {
		$this->queue();
		$this->queue();
		$this->answers( '429' );
		$result = Cli::send_result();
		$this->assertSame( 0, $result[0] );
		$this->assertStringContainsString( 'asked us to slow down', $result[1][1] );
		$this->assertCount( 1, $this->requests() );
	}

	public function test_send_refuses_while_another_send_runs(): void {
		$this->queue();
		update_option( 'perfcrm_lock_send', Clock::now(), false );
		$result = Cli::send_result( 1 );
		$this->assertSame( 1, $result[0] );
		$this->assertStringContainsString( 'Another send is running', $result[1][0] );
	}

	public function test_resend(): void {
		$failed = $this->queue();
		$sent   = $this->queue();
		$this->mark( $failed, 'failed' );
		$this->mark( $sent, 'sent' );
		$result = Cli::resend_result( array( (string) $failed, (string) $sent ), false );
		$this->assertSame( 0, $result[0] );
		$this->assertSame( "Resent: {$failed}. Refused: {$sent}.", $result[1][0] );
		$this->assertSame( 2, Cli::resend_result( array( (string) $sent ), false )[0] );
		$this->assertSame( 2, Cli::resend_result( array( '5' ), true )[0] );
		$this->assertSame( 2, Cli::resend_result( array(), false )[0] );
		$this->assertSame( 2, Cli::resend_result( array( 'abc' ), false )[0] );
	}

	public function test_resend_failed_with_none_and_not_connected(): void {
		$this->assertSame( array( 0, array( 'No failed entries.' ), array() ), Cli::resend_result( array(), true ) );
		delete_option( 'perfcrm_connection' );
		$this->assertSame( 1, Cli::resend_result( array( '1' ), false )[0] );
	}

	public function test_status(): void {
		delete_option( 'perfcrm_connection' );
		$fresh = Cli::status_result();
		$this->assertSame( 0, $fresh[0] );
		$this->assertStringStartsWith( 'grey: ', $fresh[1][0] );
		$this->assertContains( 'Connection: none', $fresh[1] );
		$this->assertContains( 'queued: 0', $fresh[1] );
		$this->assertCount( 7, $fresh[1] );
	}

	public function test_status_connected_shows_the_header_and_counts(): void {
		$this->queue();
		$sent   = $this->queue();
		$failed = $this->queue();
		$this->mark( $sent, 'sent' );
		$this->mark( $failed, 'failed' );
		$result = Cli::status_result();
		$header = Status::header();
		$this->assertSame( 0, $result[0] );
		$this->assertSame( $header['colour'] . ': ' . $header['text'], $result[1][0] );
		$this->assertSame( 'Connection: hubspot connected', $result[1][1] );
		$expected = array(
			'queued'  => 1,
			'retry'   => 0,
			'failed'  => 1,
			'sent'    => 1,
			'skipped' => 0,
		);
		foreach ( $expected as $status => $count ) {
			$this->assertContains( "{$status}: {$count}", $result[1] );
		}
		$this->assertCount( 7, $result[1] );
	}

	/**
	 * Drop this site's table and version, as on a site from before network activation.
	 */
	private function forget_install(): string {
		global $wpdb;
		$table = Entries::table();
		$wpdb->query( "DROP TABLE {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
		delete_option( 'perfcrm_db_version' );
		return $table;
	}

	public function test_status_creates_a_missing_table_on_multisite(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only (bin/check runs the multisite pass).' );
		}
		$table  = $this->forget_install();
		$result = Cli::status_result();
		$this->assertSame( 0, $result[0] );
		$this->assertTrue( $this->table_exists( $table ) );
		$this->assertSame( '1', get_option( 'perfcrm_db_version' ) );
	}

	public function test_status_says_so_when_the_table_cannot_be_created_on_multisite(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only (bin/check runs the multisite pass).' );
		}
		$table = $this->forget_install();
		$break = static function ( $query ) use ( $table ) {
			return 0 === strpos( ltrim( $query ), 'CREATE TABLE' ) ? str_replace( $table, 'perfcrm entries', $query ) : $query;
		};
		add_filter( 'query', $break );
		$result = Cli::status_result();
		remove_filter( 'query', $break );
		$this->assertSame( 1, $result[0] );
		$this->assertStringContainsString( "The plugin's table could not be created", $result[1][0] );
	}

	public function test_a_command_recreates_a_missing_table_or_exits_1_saying_why(): void {
		$table = $this->forget_install();
		$break = static function ( $query ) use ( $table ) {
			return 0 === strpos( ltrim( $query ), 'CREATE TABLE' ) ? str_replace( $table, 'perfcrm entries', $query ) : $query;
		};
		add_filter( 'query', $break );
		$failed = Cli::list_result( array() );
		remove_filter( 'query', $break );
		$this->assertSame( 1, $failed[0] );
		$this->assertStringStartsWith( "The plugin's table could not be created: ", $failed[1][0] );
		$this->assertFalse( $this->table_exists( $table ) );

		$recreated = Cli::list_result( array() );
		$this->assertSame( array( 0, array( 'No entries.' ), array() ), $recreated );
		$this->assertTrue( $this->table_exists( $table ) );
		$this->assertSame( '1', get_option( 'perfcrm_db_version' ) );
	}

	public function test_nothing_secret_is_printed(): void {
		update_option( 'perfcrm_token', 'pat-na1-TESTTOKEN-0000000000', false );
		$id = $this->queue();
		$this->mark( $id, 'failed' );
		$all  = array(
			Cli::status_result(),
			Cli::list_result( array() ),
			Cli::resend_result( array( (string) $id ), false ),
			Cli::send_result(),
		);
		$text = wp_json_encode( $all );
		$this->assertStringNotContainsString( 'TESTTOKEN', $text );
		$this->assertStringNotContainsString( 'ada@example.com', $text );
	}
}
