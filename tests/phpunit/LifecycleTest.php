<?php
/**
 * Activation, the schema version, deactivation, uninstall and multisite (SPEC §14).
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
 * Covers Lifecycle.
 */
class LifecycleTest extends WP_UnitTestCase {

	use RealTables;

	/**
	 * Sites a test created, deleted after it.
	 *
	 * @var int[]
	 */
	private $sites = array();

	public function set_up() {
		parent::set_up();
		$this->use_real_tables();
		Lifecycle::uninstall();
	}

	public function tear_down() {
		foreach ( $this->sites as $id ) {
			wp_delete_site( $id );
		}
		Lifecycle::uninstall();
		Lifecycle::ensure_installed();
		$this->remove_our_options();
		parent::tear_down();
	}

	public function test_activation_creates_the_table_and_sets_the_version() {
		global $wpdb;
		Lifecycle::activate();

		$table   = Entries::table();
		$columns = $wpdb->get_col( "SHOW COLUMNS FROM {$table}" );
		$this->assertSame(
			array( 'id', 'source', 'form_id', 'created', 'status', 'reason', 'attempts', 'next_try', 'sent_at', 'crm', 'crm_id', 'crm_new', 'fields', 'last_code', 'last_error', 'email', 'payload', 'left_out' ),
			$columns
		);

		$indexes = array();
		foreach ( $wpdb->get_results( "SHOW INDEX FROM {$table}", ARRAY_A ) as $index ) {
			$indexes[ $index['Key_name'] ][] = $index['Column_name'];
		}
		$this->assertSame(
			array(
				'PRIMARY'             => array( 'id' ),
				'status_next_try'     => array( 'status', 'next_try' ),
				'created'             => array( 'created' ),
				'email'               => array( 'email' ),
				'source_form_created' => array( 'source', 'form_id', 'created' ),
			),
			$indexes
		);

		$this->assertSame( '2', get_option( 'perfcrm_db_version' ) );
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", 'perfcrm_db_version' ) );
		$this->assertContains( $autoload, array( 'yes', 'on', 'auto-on' ) );
	}

	public function test_a_second_run_changes_nothing() {
		global $wpdb;
		$this->assertTrue( Lifecycle::ensure_installed() );
		$table  = Entries::table();
		$before = $wpdb->get_row( "SHOW CREATE TABLE {$table}", ARRAY_N );
		$this->assertIsArray( $before );
		// Action Scheduler (Fluent Forms bundles it) reads its own store to see whether our job is scheduled: not counted.
		$queries = 0;
		$count   = static function ( $sql ) use ( &$queries ) {
			$caller = wp_debug_backtrace_summary(); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_wp_debug_backtrace_summary -- The test reads who asked.
			if ( false === strpos( $caller, 'as_next_scheduled_action' ) ) {
				++$queries;
			}
			return $sql;
		};
		add_filter( 'query', $count );

		$this->assertTrue( Lifecycle::ensure_installed() );

		remove_filter( 'query', $count );
		$this->assertSame( 0, $queries, 'An installed site makes no query.' );
		$this->assertSame( $before, $wpdb->get_row( "SHOW CREATE TABLE {$table}", ARRAY_N ) );
		$this->assertSame( '2', get_option( 'perfcrm_db_version' ) );
	}

	public function test_a_failed_create_returns_an_error_and_leaves_the_version_unset() {
		$table = Entries::table();
		$break = static function ( $query ) use ( $table ) {
			return 0 === strpos( ltrim( $query ), 'CREATE TABLE' ) ? str_replace( $table, 'perfcrm entries', $query ) : $query;
		};
		add_filter( 'query', $break );
		$result = Lifecycle::ensure_installed();
		remove_filter( 'query', $break );

		$this->assertWPError( $result );
		$this->assertSame( 'perfcrm_table_missing', $result->get_error_code() );
		$this->assertNotSame( '', $result->get_error_message() );
		$this->assertFalse( get_option( 'perfcrm_db_version' ) );
		$this->assertFalse( $this->table_exists( $table ) );

		$this->assertTrue( Lifecycle::ensure_installed(), 'The next call tries again.' );
		$this->assertTrue( $this->table_exists( $table ) );
	}

	public function test_deactivation_keeps_the_table_and_the_options() {
		Lifecycle::activate();
		$this->add_every_option();

		Lifecycle::deactivate();

		$this->assertTrue( $this->table_exists( Entries::table() ) );
		$this->assertCount( 8, $this->our_options() );
	}

	public function test_uninstall_removes_the_table_every_option_and_the_jobs() {
		Lifecycle::activate();
		$this->add_every_option();
		wp_schedule_event( time() + 60, 'hourly', 'perfcrm_send' );
		wp_schedule_single_event( time() + 60, 'perfcrm_cleanup', array( 'x' ) );

		Lifecycle::uninstall();

		$this->assertSame( array(), $this->our_options() );
		$this->assertFalse( $this->table_exists( Entries::table() ) );
		$this->assertSame( array(), $this->our_cron_hooks() );
	}

	public function test_uninstall_leaves_no_action_scheduler_group_actions_or_logs_of_ours() {
		global $wpdb;
		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			$this->markTestSkipped( 'Action Scheduler is not loaded (it is, with Fluent Forms active).' );
		}
		Lifecycle::activate();
		$id = as_schedule_single_action( time() + 60, 'perfcrm_job_send', array(), 'perfcrm' );
		$this->assertNotSame( 0, $id );
		$other = as_schedule_single_action( time() + 60, 'someone_elses_job', array(), 'someone-else' );

		Lifecycle::uninstall();

		$groups  = $wpdb->prefix . 'actionscheduler_groups';
		$actions = $wpdb->prefix . 'actionscheduler_actions';
		$this->assertSame( array(), $wpdb->get_col( "SELECT slug FROM {$groups} WHERE slug = 'perfcrm'" ) );
		$this->assertSame( array(), $wpdb->get_col( $wpdb->prepare( "SELECT action_id FROM {$actions} WHERE action_id = %d", $id ) ) );
		$this->assertNotSame( array(), $wpdb->get_col( $wpdb->prepare( "SELECT action_id FROM {$actions} WHERE action_id = %d", $other ) ), 'Another plugin\'s action stays.' );
	}

	public function test_uninstall_removes_our_action_scheduler_group_on_every_site() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only (bin/check runs the multisite pass).' );
		}
		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			$this->markTestSkipped( 'Action Scheduler is not loaded (it is, with Fluent Forms active).' );
		}
		$this->sites[] = (int) self::factory()->blog->create();
		$scheduled     = array();
		foreach ( array( get_current_blog_id(), $this->sites[0] ) as $site ) {
			switch_to_blog( $site );
			// Action Scheduler makes a new site's tables on its next init; do that here.
			( new \ActionScheduler_StoreSchema() )->register_tables( true );
			( new \ActionScheduler_LoggerSchema() )->register_tables( true );
			$ours = as_schedule_single_action( time() + 60, 'perfcrm_job_send', array(), Lifecycle::ACTION_GROUP );
			$this->assertNotSame( 0, $ours );
			$this->assertNotSame( array(), $this->action_scheduler_logs( $ours ), 'The test needs a log row of ours.' );
			$scheduled[ $site ] = array( $ours, as_schedule_single_action( time() + 60, 'someone_elses_job', array(), 'someone-else' ) );
			restore_current_blog();
		}

		Lifecycle::uninstall();

		global $wpdb;
		foreach ( $scheduled as $site => list( $ours, $other ) ) {
			switch_to_blog( $site );
			$groups  = $wpdb->prefix . 'actionscheduler_groups';
			$actions = $wpdb->prefix . 'actionscheduler_actions';
			$this->assertSame( array(), $wpdb->get_col( $wpdb->prepare( "SELECT slug FROM {$groups} WHERE slug = %s", Lifecycle::ACTION_GROUP ) ), "Our group is gone on site {$site}." );
			$this->assertSame( array(), $wpdb->get_col( $wpdb->prepare( "SELECT action_id FROM {$actions} WHERE action_id = %d", $ours ) ), "Our action is gone on site {$site}." );
			$this->assertSame( array(), $this->action_scheduler_logs( $ours ), "Our action's logs are gone on site {$site}." );
			$this->assertNotSame( array(), $wpdb->get_col( $wpdb->prepare( "SELECT action_id FROM {$actions} WHERE action_id = %d", $other ) ), "Another plugin's action stays on site {$site}." );
			restore_current_blog();
		}
	}

	/**
	 * Action Scheduler's log rows for an action on the current site.
	 *
	 * @param int $action_id The action.
	 * @return string[]
	 */
	private function action_scheduler_logs( int $action_id ): array {
		global $wpdb;
		$logs = $wpdb->prefix . 'actionscheduler_logs';
		return $wpdb->get_col( $wpdb->prepare( "SELECT log_id FROM {$logs} WHERE action_id = %d", $action_id ) );
	}

	public function test_uninstall_with_keep_settings_keeps_only_the_mappings_the_settings_and_that_choice() {
		Lifecycle::activate();
		$this->add_every_option();
		update_option( 'perfcrm_keep_data', '1', false );

		Lifecycle::uninstall();

		$this->assertSame( array( 'perfcrm_keep_data', 'perfcrm_mappings', 'perfcrm_settings' ), $this->our_options() );
		$this->assertFalse( $this->table_exists( Entries::table() ) );
	}

	public function test_a_new_site_gets_its_own_table_and_loses_it_when_deleted() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only (bin/check runs the multisite pass).' );
		}
		global $wpdb;
		$network_active = get_site_option( 'active_sitewide_plugins', array() );
		update_site_option( 'active_sitewide_plugins', array( plugin_basename( PERFCRM_FILE ) => time() ) );

		$site_id = self::factory()->blog->create();
		$table   = $wpdb->get_blog_prefix( $site_id ) . 'perfcrm_entries';
		$this->assertTrue( $this->table_exists( $table ) );
		switch_to_blog( $site_id );
		$this->assertSame( '2', get_option( 'perfcrm_db_version' ) );
		restore_current_blog();

		wp_delete_site( $site_id );
		update_site_option( 'active_sitewide_plugins', $network_active );
		$this->assertFalse( $this->table_exists( $table ) );
	}

	/**
	 * Every option SPEC §9 lists, plus the schema version.
	 */
	private function add_every_option(): void {
		foreach ( array( 'perfcrm_token', 'perfcrm_connection', 'perfcrm_fields', 'perfcrm_mappings', 'perfcrm_settings', 'perfcrm_state' ) as $name ) {
			update_option( $name, array( 'x' => 1 ), false );
		}
		update_option( 'perfcrm_keep_data', '', false );
	}

	/**
	 * Our hooks in WP-Cron.
	 *
	 * @return string[]
	 */
	private function our_cron_hooks(): array {
		$hooks = array();
		foreach ( (array) _get_cron_array() as $events ) {
			foreach ( array_keys( (array) $events ) as $hook ) {
				if ( 0 === strpos( (string) $hook, 'perfcrm_' ) ) {
					$hooks[] = (string) $hook;
				}
			}
		}
		return $hooks;
	}

	public function test_a_version_1_site_is_upgraded_to_2_keeping_its_rows_and_settings() {
		global $wpdb;
		Lifecycle::create_table();
		update_option( 'perfcrm_db_version', '1', true );
		update_option( 'perfcrm_settings', array( 'a' => 'b' ), false );
		$table = Entries::table();
		$wpdb->query( "ALTER TABLE {$table} DROP COLUMN left_out" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$wpdb->insert( $table, array( 'source' => 'wpforms', 'created' => '2026-01-01 00:00:00', 'email' => 'a@example.com' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$before = $wpdb->get_row( "SELECT * FROM {$table}", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$this->assertTrue( Lifecycle::ensure_installed() );

		$this->assertSame( '2', get_option( 'perfcrm_db_version' ) );
		$after = $wpdb->get_row( "SELECT * FROM {$table}", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$this->assertArrayHasKey( 'left_out', $after );
		$this->assertNull( $after['left_out'] );
		unset( $after['left_out'] );
		$this->assertSame( $before, $after );
		$this->assertSame( array( 'a' => 'b' ), get_option( 'perfcrm_settings' ) );

		$this->assertTrue( Lifecycle::add_left_out_column(), 'Running it again is a no-op.' );
		$this->assertCount( 1, $wpdb->get_results( "SHOW COLUMNS FROM {$table} LIKE 'left_out'" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}
