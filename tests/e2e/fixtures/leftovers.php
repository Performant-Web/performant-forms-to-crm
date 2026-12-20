<?php
/**
 * Test-only: the leftover scan of QUALITY §3.1 for tests/e2e/org/lifecycle.spec.ts. Run with
 * `wp eval-file <this file>`, with the plugin inactive or uninstalled: it uses no plugin code.
 *
 * Prints a JSON list of what still carries our prefix, each as `<where>:<name>`: options and network
 * options, user and post meta keys, cron hooks on any site, Action Scheduler groups, tables, and an
 * uploads folder.
 *
 * @package Performant\FormsToCrm
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only scan.

global $wpdb;
$perfcrm_like  = '%' . $wpdb->esc_like( 'perfcrm' ) . '%';
$perfcrm_found = array();
$perfcrm_scan  = static function ( string $where, string $sql ) use ( $wpdb, &$perfcrm_found ) {
	foreach ( (array) $wpdb->get_col( $sql ) as $name ) {
		$perfcrm_found[] = $where . ':' . $name;
	}
};

$perfcrm_sites = is_multisite() ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( get_current_blog_id() );
foreach ( $perfcrm_sites as $perfcrm_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $perfcrm_site );
	}
	$perfcrm_scan( 'option', $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $perfcrm_like ) );
	$perfcrm_scan( 'postmeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $perfcrm_like ) );
	wp_cache_delete( 'cron', 'options' );
	foreach ( (array) _get_cron_array() as $perfcrm_hooks ) {
		foreach ( array_keys( (array) $perfcrm_hooks ) as $perfcrm_hook ) {
			if ( false !== strpos( (string) $perfcrm_hook, 'perfcrm' ) ) {
				$perfcrm_found[] = 'cron:' . $perfcrm_hook;
			}
		}
	}
	// Tables named with this site's prefix: the database also holds other installs' (Plugin Check's `wp_pc_`).
	$perfcrm_scan( 'table', $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'perfcrm' ) . '%' ) );
	$perfcrm_groups = $wpdb->prefix . 'actionscheduler_groups';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perfcrm_groups ) ) ) ) {
		$perfcrm_scan( 'actionscheduler_group', $wpdb->prepare( "SELECT slug FROM {$perfcrm_groups} WHERE slug LIKE %s", $perfcrm_like ) );
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
if ( is_multisite() ) {
	$perfcrm_scan( 'sitemeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $perfcrm_like ) );
}
$perfcrm_scan( 'usermeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $perfcrm_like ) );
foreach ( (array) glob( wp_upload_dir( null, false )['basedir'] . '/*perfcrm*' ) as $perfcrm_path ) {
	$perfcrm_found[] = 'uploads:' . basename( (string) $perfcrm_path );
}

$perfcrm_found = array_values( array_unique( $perfcrm_found ) );
sort( $perfcrm_found );
echo wp_json_encode( $perfcrm_found );
