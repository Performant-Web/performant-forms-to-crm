<?php
/**
 * Activation, migrations, multisite site creation and removal, deactivation and uninstall (SPEC §14).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm;

use Performant\FormsToCrm\Core\Jobs;
use Performant\FormsToCrm\Jobs\CleanupJob;
use WP_Error;
use WP_Site;

/**
 * The plugin's storage over its life: creates and migrates the entries table, and removes everything at uninstall.
 */
final class Lifecycle {

	const DB_VERSION        = 1;
	const VERSION_OPTION    = 'perfcrm_db_version';
	const KEEP_OPTION       = 'perfcrm_keep_data';
	const ACTION_GROUP      = 'perfcrm';
	const SITES_PER_BATCH   = 100;
	const KEPT_WITH_SETTING = array( 'perfcrm_mappings', 'perfcrm_settings', 'perfcrm_keep_data' );

	/**
	 * Hook site creation and removal on multisite.
	 */
	public static function register(): void {
		if ( ! is_multisite() ) {
			return;
		}
		// After core's own handler (10), which creates the new site's tables.
		add_action( 'wp_initialize_site', array( self::class, 'on_site_created' ), 20 );
		// Before core's own handler (10), which drops the site's options table.
		add_action( 'wp_uninitialize_site', array( self::class, 'on_site_removed' ), 5 );
	}

	/**
	 * Activation: the current site only, also on network activation (other sites get the table lazily, SPEC §11).
	 * No request, no notice: a failure is reported by the status header, which calls ensure_installed() again.
	 */
	public static function activate(): void {
		self::ensure_installed();
	}

	/**
	 * Deactivation keeps everything (SPEC §14).
	 */
	public static function deactivate(): void {
		Jobs::unschedule_all();
	}

	/**
	 * Run the migrations this site hasn't had yet; set the version after each one that succeeds.
	 *
	 * @return true|WP_Error
	 */
	public static function ensure_installed() {
		$installed = (int) get_option( self::VERSION_OPTION, 0 );
		foreach ( self::migrations() as $version => $step ) {
			if ( $version <= $installed ) {
				continue;
			}
			$result = $step();
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			// Autoloaded: read on every request to know whether to migrate (CORE C12).
			update_option( self::VERSION_OPTION, (string) $version, true );
		}
		CleanupJob::ensure_scheduled();
		return true;
	}

	/**
	 * The ordered migrations, version => idempotent step.
	 *
	 * @return array<int, callable(): (true|WP_Error)>
	 */
	private static function migrations(): array {
		return array(
			1 => array( self::class, 'create_table' ),
			2 => array( self::class, 'add_left_out_column' ),
		);
	}

	/**
	 * Version 1: create the entries table, then check it is there.
	 *
	 * @return true|WP_Error
	 */
	public static function create_table() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = Entries::table();
		$charset = $wpdb->get_charset_collate();
		$sql     = "CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  source varchar(20) NOT NULL DEFAULT '',
  form_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created datetime NOT NULL,
  status varchar(10) NOT NULL DEFAULT 'queued',
  reason varchar(20) NULL,
  attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
  next_try datetime NULL,
  sent_at datetime NULL,
  crm varchar(20) NOT NULL DEFAULT '',
  crm_id varchar(40) NULL,
  crm_new tinyint(1) NULL,
  fields text NULL,
  last_code smallint(6) NULL,
  last_error varchar(500) NULL,
  email varchar(254) NULL,
  payload longtext NULL,
  PRIMARY KEY  (id),
  KEY status_next_try (status,next_try),
  KEY created (created),
  KEY email (email(191)),
  KEY source_form_created (source,form_id,created)
) {$charset};";

		// dbDelta's own checks query a table that may not exist yet; the error we report is read below.
		$suppressed = $wpdb->suppress_errors( true );
		dbDelta( $sql );
		$error = (string) $wpdb->last_error;
		$wpdb->suppress_errors( $suppressed );

		if ( ! Entries::table_exists() ) {
			return new WP_Error( 'perfcrm_table_missing', '' !== $error ? $error : 'The table was not created.' );
		}
		return true;
	}

	/**
	 * Version 2: add the `left_out` column (SPEC F9) unless it is there, then check it is.
	 *
	 * @return true|WP_Error
	 */
	public static function add_left_out_column() {
		global $wpdb;
		$table = Entries::table();
		if ( ! self::has_left_out() ) {
			$suppressed = $wpdb->suppress_errors( true );
			$wpdb->query( "ALTER TABLE {$table} ADD COLUMN left_out TEXT NULL" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- our table, a migration.
			$error = (string) $wpdb->last_error;
			$wpdb->suppress_errors( $suppressed );
			if ( ! self::has_left_out() ) {
				return new WP_Error( 'perfcrm_column_missing', '' !== $error ? $error : 'The left_out column was not added.' );
			}
		}
		return true;
	}

	/**
	 * Whether the entries table has the `left_out` column.
	 *
	 * @phpstan-impure
	 */
	private static function has_left_out(): bool {
		global $wpdb;
		$table = Entries::table();
		return (bool) $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM {$table} LIKE %s", 'left_out' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- our table, a migration.
	}

	/**
	 * A new site on a network where the plugin is network-active gets its own table.
	 *
	 * @param WP_Site $site The new site.
	 */
	public static function on_site_created( WP_Site $site ): void {
		if ( ! self::is_network_active() ) {
			return;
		}
		switch_to_blog( (int) $site->blog_id );
		self::ensure_installed();
		restore_current_blog();
	}

	/**
	 * A removed site loses our table and options.
	 *
	 * @param WP_Site $site The site being removed.
	 */
	public static function on_site_removed( WP_Site $site ): void {
		switch_to_blog( (int) $site->blog_id );
		self::uninstall_site( false );
		restore_current_blog();
	}

	/**
	 * Uninstall: every site, 100 at a time on multisite.
	 */
	public static function uninstall(): void {
		if ( ! is_multisite() ) {
			self::uninstall_site( (bool) get_option( self::KEEP_OPTION, false ) );
			return;
		}
		$offset = 0;
		do {
			$ids = get_sites(
				array(
					'fields' => 'ids',
					'number' => self::SITES_PER_BATCH,
					'offset' => $offset,
				)
			);
			foreach ( $ids as $id ) {
				switch_to_blog( (int) $id );
				self::uninstall_site( (bool) get_option( self::KEEP_OPTION, false ) );
				restore_current_blog();
			}
			$offset += self::SITES_PER_BATCH;
			$batch   = count( $ids );
		} while ( self::SITES_PER_BATCH === $batch );
	}

	/**
	 * Remove the current site's table, options and scheduled jobs.
	 *
	 * @param bool $keep_settings Keep the mappings, the settings and that choice.
	 */
	private static function uninstall_site( bool $keep_settings ): void {
		global $wpdb;
		$table = Entries::table();
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Our own table name.

		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'perfcrm_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A one-off scan at uninstall.
		foreach ( $names as $name ) {
			if ( $keep_settings && in_array( $name, self::KEPT_WITH_SETTING, true ) ) {
				continue;
			}
			delete_option( $name );
		}

		self::unschedule_all();
	}

	/**
	 * Unschedule every WP-Cron event and Action Scheduler action of ours.
	 */
	private static function unschedule_all(): void {
		foreach ( (array) _get_cron_array() as $hooks ) {
			foreach ( array_keys( (array) $hooks ) as $hook ) {
				if ( str_starts_with( (string) $hook, 'perfcrm_' ) ) {
					wp_unschedule_hook( (string) $hook );
				}
			}
		}
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), self::ACTION_GROUP );
		}
		self::delete_action_group();
	}

	/**
	 * Delete our Action Scheduler group with its actions and their logs: unscheduling only cancels the
	 * actions, and nothing of ours may stay after uninstall (QUALITY §3.1). Reads the tables directly, so
	 * it works when the plugin that loads Action Scheduler is gone; nothing of anyone else's is touched.
	 */
	private static function delete_action_group(): void {
		global $wpdb;
		$groups = $wpdb->prefix . 'actionscheduler_groups';
		if ( $groups !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $groups ) ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A one-off check at uninstall.
			return;
		}
		$group = (int) $wpdb->get_var( $wpdb->prepare( "SELECT group_id FROM {$groups} WHERE slug = %s", self::ACTION_GROUP ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- A one-off read at uninstall.
		if ( 0 === $group ) {
			return;
		}
		$actions = $wpdb->prefix . 'actionscheduler_actions';
		$logs    = $wpdb->prefix . 'actionscheduler_logs';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Action Scheduler has no call to delete a group; our own rows, once, at uninstall.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$logs} WHERE action_id IN ( SELECT action_id FROM {$actions} WHERE group_id = %d )", $group ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$actions} WHERE group_id = %d", $group ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$groups} WHERE group_id = %d", $group ) );
		// phpcs:enable
	}

	/**
	 * Whether the plugin is network-active.
	 */
	private static function is_network_active(): bool {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return is_plugin_active_for_network( plugin_basename( PERFCRM_FILE ) );
	}
}
