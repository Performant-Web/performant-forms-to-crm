<?php
/**
 * Lets a test create, check and drop real tables.
 *
 * @package Performant\FormsToCrm
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Tests read and drop our own table directly.

namespace Performant\FormsToCrm\Tests\Support;

/**
 * The WordPress test suite turns CREATE TABLE into CREATE TEMPORARY TABLE, which `SHOW TABLES` can't see.
 * A test using this trait creates real tables instead, so it cleans up after itself: DDL commits the
 * transaction the suite would otherwise roll back.
 */
trait RealTables {

	/**
	 * Stop turning our CREATE and DROP TABLE into temporary ones, for this test.
	 */
	protected function use_real_tables(): void {
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
	}

	/**
	 * Whether a table exists.
	 *
	 * @param string $table Table name.
	 */
	protected function table_exists( string $table ): bool {
		global $wpdb;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * Every option of ours on the current site.
	 *
	 * @return string[]
	 */
	protected function our_options(): array {
		global $wpdb;
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_name", $wpdb->esc_like( 'perfcrm_' ) . '%' ) );
		return array_map( 'strval', $names );
	}

	/**
	 * Remove our options and commit, so nothing the DDL committed outlives the test.
	 */
	protected function remove_our_options(): void {
		global $wpdb;
		foreach ( $this->our_options() as $name ) {
			delete_option( $name );
		}
		$wpdb->query( 'COMMIT' );
	}
}
