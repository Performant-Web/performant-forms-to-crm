<?php
/**
 * Upgrading each site's table to schema 2 (the `left_out` column, SPEC F9) on a network (SPEC §14).
 *
 * @package Performant\FormsToCrm
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Tests read and alter our own tables directly.

namespace Performant\FormsToCrm\Tests;

use Performant\FormsToCrm\Entries;
use Performant\FormsToCrm\Lifecycle;
use Performant\FormsToCrm\Tests\Support\RealTables;
use WP_UnitTestCase;

require_once __DIR__ . '/Support/RealTables.php';

/**
 * Covers the first acceptance bullet of the v0.2 data issue: each site's table gains the column,
 * and nothing else on the site changes.
 */
class MultisiteUpgradeTest extends WP_UnitTestCase {

	use RealTables;

	/**
	 * The network-active plugins before the test.
	 *
	 * @var mixed
	 */
	private $network_active;

	/**
	 * Sites made by the test.
	 *
	 * @var int[]
	 */
	private array $sites = array();

	public function set_up() {
		parent::set_up();
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only (bin/check runs the multisite pass).' );
		}
		$this->use_real_tables();
		$this->network_active = get_site_option( 'active_sitewide_plugins', array() );
		update_site_option( 'active_sitewide_plugins', array( plugin_basename( PERFCRM_FILE ) => time() ) );
		delete_option( 'perfcrm_db_version' );
		Lifecycle::ensure_installed();
		Entries::delete_all();
	}

	public function tear_down() {
		if ( is_multisite() ) {
			foreach ( $this->sites as $id ) {
				wp_delete_site( $id );
			}
			update_site_option( 'active_sitewide_plugins', $this->network_active );
			Lifecycle::ensure_installed();
			Entries::delete_all();
			$this->remove_our_options();
		}
		parent::tear_down();
	}

	/**
	 * Create a site (its table is made on wp_initialize_site).
	 */
	private function new_site(): int {
		$id            = (int) self::factory()->blog->create();
		$this->sites[] = $id;
		return $id;
	}

	/**
	 * Whether the current site's entries table has the `left_out` column.
	 */
	private function has_left_out(): bool {
		global $wpdb;
		return (bool) $wpdb->get_results( 'SHOW COLUMNS FROM ' . Entries::table() . " LIKE 'left_out'" );
	}

	/**
	 * Every row of the current site's entries table, as arrays.
	 */
	private function rows(): array {
		global $wpdb;
		return (array) $wpdb->get_results( 'SELECT * FROM ' . Entries::table(), ARRAY_A );
	}

	/**
	 * Make the current site look like a schema 1 site: no `left_out`, version 1, one row, one mapping.
	 */
	private function make_version_1_with_data(): void {
		global $wpdb;
		Entries::insert(
			array(
				'source'  => 'cf7',
				'form_id' => 1,
				'crm'     => 'hubspot',
				'created' => '2026-01-01 00:00:00',
				'status'  => 'queued',
			)
		);
		$wpdb->query( 'ALTER TABLE ' . Entries::table() . ' DROP COLUMN left_out' );
		update_option( 'perfcrm_db_version', '1', true );
		update_option(
			'perfcrm_mappings',
			array(
				'cf7:1' => array(
					'crm'           => 'hubspot',
					'source'        => 'cf7',
					'form_id'       => 1,
					'on'            => true,
					'email_field'   => 'your-email',
					'consent_field' => null,
					'existing'      => 'keep',
					'pairs'         => array(
						array(
							'crm_field'  => 'perfcrm:fullname',
							'form_field' => 'your-name',
						),
					),
				),
			),
			false
		);
	}

	public function test_each_site_gains_left_out_only_when_it_is_upgraded_and_keeps_its_rows_and_mapping() {
		$first  = $this->new_site();
		$second = $this->new_site();
		foreach ( array( $first, $second ) as $id ) {
			switch_to_blog( $id );
			$this->make_version_1_with_data();
			restore_current_blog();
		}

		switch_to_blog( $first );
		$rows_before    = $this->rows();
		$mapping_before = get_option( 'perfcrm_mappings' );
		$this->assertFalse( $this->has_left_out() );

		$this->assertTrue( Lifecycle::ensure_installed() );

		$this->assertTrue( $this->has_left_out(), 'The first site\'s table gains left_out.' );
		$this->assertSame( '2', get_option( 'perfcrm_db_version' ) );
		$rows_after = $this->rows();
		foreach ( $rows_after as &$row ) {
			$this->assertNull( $row['left_out'] );
			unset( $row['left_out'] );
		}
		unset( $row );
		$this->assertSame( $rows_before, $rows_after, 'Rows are kept byte for byte.' );
		$this->assertSame( $mapping_before, get_option( 'perfcrm_mappings' ), 'The mapping is kept byte for byte.' );
		restore_current_blog();

		switch_to_blog( $second );
		$this->assertFalse( $this->has_left_out(), 'The other site is not touched by the first site\'s upgrade.' );
		$this->assertSame( '1', get_option( 'perfcrm_db_version' ) );
		$this->assertTrue( Lifecycle::ensure_installed() );
		$this->assertTrue( $this->has_left_out(), 'The second site is upgraded on its own.' );
		restore_current_blog();
	}
}
