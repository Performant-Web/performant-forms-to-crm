<?php
/**
 * The entries table's reads, writes and cap (SPEC §9, F3 step 7).
 *
 * @package Performant\FormsToCrm
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Tests read and drop our own table directly.

namespace Performant\FormsToCrm\Tests;

use Performant\FormsToCrm\Entries;
use Performant\FormsToCrm\Lifecycle;
use Performant\FormsToCrm\Tests\Support\RealTables;
use WP_UnitTestCase;

require_once __DIR__ . '/Support/RealTables.php';

/**
 * Covers Entries.
 */
class EntriesTest extends WP_UnitTestCase {

	use RealTables;

	public function set_up() {
		parent::set_up();
		$this->use_real_tables();
		delete_option( 'perfcrm_db_version' );
		Lifecycle::ensure_installed();
		Entries::delete_all();
	}

	public function tear_down() {
		delete_option( 'perfcrm_db_version' );
		Lifecycle::ensure_installed();
		Entries::delete_all();
		parent::tear_down();
	}

	public function test_insert_and_get_round_trip() {
		$id = Entries::insert( $this->row( 'queued', 'hubspot', '2026-01-01 00:00:00' ) + array( 'email' => 'a@example.com' ) );

		$row = Entries::get( $id );
		$this->assertIsArray( $row );
		$this->assertSame( 'queued', $row['status'] );
		$this->assertSame( 'a@example.com', $row['email'] );
		$this->assertNull( $row['sent_at'] );
		$this->assertNull( Entries::get( $id + 1000 ) );
	}

	public function test_update_and_delete() {
		$a = Entries::insert( $this->row( 'queued' ) );
		$b = Entries::insert( $this->row( 'queued' ) );
		$c = Entries::insert( $this->row( 'queued' ) );

		$changes = array(
			'status'   => 'sent',
			'next_try' => null,
		);
		$this->assertTrue( Entries::update( $a, $changes ) );
		$this->assertSame( 'sent', Entries::get( $a )['status'] );
		$this->assertNull( Entries::get( $a )['next_try'] );

		$this->assertSame( 2, Entries::delete( array( $a, $b, 0, -3 ) ) );
		$this->assertSame( 0, Entries::delete( array() ) );
		$this->assertNotNull( Entries::get( $c ) );
		$this->assertSame( 1, Entries::delete_all() );
	}

	public function test_the_cap_deletes_the_oldest_finished_row_first_and_counts_nothing_as_dropped() {
		add_filter( 'perfcrm_max_entries', static fn() => 5 );
		$first = Entries::insert( $this->row( 'sent' ) );
		Entries::insert( $this->row( 'queued' ) );
		Entries::insert( $this->row( 'sent' ) );
		Entries::insert( $this->row( 'sent' ) );
		Entries::insert( $this->row( 'sent' ) );

		Entries::insert( $this->row( 'queued' ) );

		$this->assertNull( Entries::get( $first ) );
		$this->assertSame(
			array(
				'queued' => 2,
				'sent'   => 3,
			),
			$this->sorted( Entries::count_by_status() )
		);
		$this->assertSame( 0, (int) ( get_option( 'perfcrm_state', array() )['dropped'] ?? 0 ) );
	}

	public function test_the_cap_on_waiting_rows_deletes_the_oldest_and_counts_it_as_dropped() {
		add_filter( 'perfcrm_max_entries', static fn() => 5 );
		$ids = array();
		for ( $i = 0; $i < 5; $i++ ) {
			$ids[] = Entries::insert( $this->row( 'queued' ) );
		}

		Entries::insert( $this->row( 'queued' ) );

		$this->assertNull( Entries::get( $ids[0] ) );
		$this->assertNotNull( Entries::get( $ids[1] ) );
		$this->assertSame( array( 'queued' => 5 ), Entries::count_by_status() );
		$this->assertSame( 1, get_option( 'perfcrm_state' )['dropped'] );
	}

	public function test_due_returns_only_due_waiting_rows_by_next_try_then_id() {
		$late   = Entries::insert( $this->row( 'retry', 'hubspot', '2026-01-01 10:00:00' ) );
		$early  = Entries::insert( $this->row( 'queued', 'hubspot', '2026-01-01 09:00:00' ) );
		$tie    = Entries::insert( $this->row( 'queued', 'hubspot', '2026-01-01 10:00:00' ) );
		$future = Entries::insert( $this->row( 'queued', 'hubspot', '2026-01-02 00:00:00' ) );
		Entries::insert( $this->row( 'failed', 'hubspot', '2026-01-01 08:00:00' ) );
		Entries::insert( $this->row( 'sent', 'hubspot', '2026-01-01 08:00:00' ) );

		$due = array_map( static fn( array $row ): int => (int) $row['id'], Entries::due( '2026-01-01 12:00:00', 10 ) );

		$this->assertSame( array( $early, $late, $tie ), $due );
		$this->assertNotContains( $future, $due );
		$this->assertCount( 1, Entries::due( '2026-01-01 12:00:00', 1 ) );
		$this->assertSame( '2026-01-01 10:00:00', Entries::earliest_retry() );
	}

	public function test_count_undelivered_by_crm() {
		Entries::insert( $this->row( 'queued', 'hubspot' ) );
		Entries::insert( $this->row( 'retry', 'hubspot' ) );
		Entries::insert( $this->row( 'failed', 'pipedrive' ) );
		Entries::insert( $this->row( 'sent', 'hubspot' ) );
		Entries::insert( $this->row( 'skipped', 'hubspot' ) );

		$this->assertSame( 3, Entries::count_undelivered() );
		$this->assertSame( 2, Entries::count_undelivered( 'pipedrive' ) );
		$this->assertSame( 1, Entries::count_undelivered( 'hubspot' ) );
	}

	public function test_a_missing_table_reads_as_empty() {
		global $wpdb;
		$table = Entries::table();
		$wpdb->query( "DROP TABLE {$table}" );

		$this->assertSame( array(), Entries::due( '2026-01-01 00:00:00', 10 ) );
		$this->assertSame( array(), Entries::count_by_status() );
		$this->assertSame( 0, Entries::count_undelivered() );
		$this->assertNull( Entries::earliest_retry() );
		$this->assertNull( Entries::get( 1 ) );
	}

	public function test_a_failed_insert_throws() {
		global $wpdb;
		$table = Entries::table();
		$wpdb->query( "DROP TABLE {$table}" );
		$suppressed = $wpdb->suppress_errors( true );

		try {
			$this->expectException( \RuntimeException::class );
			Entries::insert( $this->row( 'queued' ) );
		} finally {
			$wpdb->suppress_errors( $suppressed );
		}
	}

	/**
	 * A row with the given status.
	 *
	 * @param string $status   Status.
	 * @param string $crm      CRM.
	 * @param string $next_try UTC time, or '' for none.
	 * @return array<string, scalar|null>
	 */
	private function row( string $status, string $crm = 'hubspot', string $next_try = '' ): array {
		return array(
			'source'   => 'cf7',
			'form_id'  => 1,
			'created'  => gmdate( 'Y-m-d H:i:s' ),
			'status'   => $status,
			'crm'      => $crm,
			'next_try' => '' === $next_try ? null : $next_try,
		);
	}

	public function test_expired_returns_old_rows_oldest_first_up_to_the_limit() {
		$ids = array();
		foreach ( array( '2026-01-03 00:00:00', '2026-01-01 00:00:00', '2026-01-01 00:00:00', '2026-02-01 00:00:00' ) as $created ) {
			$ids[] = Entries::insert( array( 'created' => $created ) + $this->row( 'sent' ) );
		}
		$rows = Entries::expired( '2026-01-10 00:00:00', 2 );
		$this->assertSame( array( $ids[1], $ids[2] ), array_column( $rows, 'id' ) );
		$this->assertSame( 'sent', $rows[0]['status'] );
		$this->assertSame( array( $ids[1], $ids[2], $ids[0] ), array_column( Entries::expired( '2026-01-10 00:00:00' ), 'id' ) );
	}

	/**
	 * Counts sorted by status.
	 *
	 * @param array<string, int> $counts Counts.
	 * @return array<string, int>
	 */
	private function sorted( array $counts ): array {
		ksort( $counts );
		return $counts;
	}

	public function test_by_email_orders_by_created_then_id_and_pages() {
		$later  = Entries::insert( $this->mail( 'ada@example.com', 'sent', '2026-01-02 00:00:00' ) );
		$first  = Entries::insert( $this->mail( 'ada@example.com', 'sent', '2026-01-01 00:00:00' ) );
		$second = Entries::insert( $this->mail( 'ada@example.com', 'sent', '2026-01-01 00:00:00' ) );
		Entries::insert( $this->mail( 'bob@example.com', 'sent' ) );

		$ids = array_map( 'intval', array_column( Entries::by_email( 'ada@example.com', 1 ), 'id' ) );
		$this->assertSame( array( $first, $second, $later ), $ids );
		$this->assertSame( array( $later ), array_map( 'intval', array_column( Entries::by_email( 'ada@example.com', 2, 2 ), 'id' ) ) );

		for ( $i = 0; $i < 100; $i++ ) {
			Entries::insert( $this->mail( 'ada@example.com', 'sent' ) );
		}
		$this->assertCount( 100, Entries::by_email( 'ada@example.com', 1 ) );
		$this->assertCount( 3, Entries::by_email( 'ada@example.com', 2 ) );
	}

	public function test_delete_by_email_deletes_at_most_100_and_returns_status_and_crm() {
		for ( $i = 0; $i < 101; $i++ ) {
			Entries::insert( $this->mail( 'ada@example.com', 0 === $i ? 'failed' : 'sent' ) );
		}
		$bob = Entries::insert( $this->mail( 'bob@example.com', 'sent' ) );

		$deleted = Entries::delete_by_email( 'ada@example.com' );
		$this->assertCount( 100, $deleted );
		$this->assertSame( array( 'failed', 'hubspot' ), array( $deleted[0]['status'], $deleted[0]['crm'] ) );
		$this->assertSame( array( 'sent', 'hubspot' ), array( $deleted[1]['status'], $deleted[1]['crm'] ) );
		$this->assertCount( 1, Entries::delete_by_email( 'ada@example.com' ) );
		$this->assertSame( array(), Entries::delete_by_email( 'ada@example.com' ) );
		$this->assertNotNull( Entries::get( $bob ) );
	}

	/**
	 * A row for an email address.
	 *
	 * @param string $email   Email address.
	 * @param string $status  Status.
	 * @param string $created Created time; now when empty.
	 * @return array<string, scalar|null>
	 */
	private function mail( string $email, string $status, string $created = '' ): array {
		$row          = $this->row( $status );
		$row['email'] = $email;
		if ( '' !== $created ) {
			$row['created'] = $created;
		}
		return $row;
	}
}
