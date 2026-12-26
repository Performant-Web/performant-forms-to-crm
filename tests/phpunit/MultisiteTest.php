<?php
/**
 * Each site has its own connection, mappings and table (SPEC §11, §14, F7).
 *
 * @package Performant\FormsToCrm
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Tests read and drop our own tables directly.

namespace Performant\FormsToCrm\Tests;

use Performant\FormsToCrm\Core\Events;
use Performant\FormsToCrm\Core\Jobs;
use Performant\FormsToCrm\Jobs\CleanupJob;
use Performant\FormsToCrm\Connection;
use Performant\FormsToCrm\Entries;
use Performant\FormsToCrm\Lifecycle;
use Performant\FormsToCrm\Status;
use Performant\FormsToCrm\Tests\Support\RealTables;
use ReflectionProperty;
use WP_REST_Request;
use WP_UnitTestCase;

require_once __DIR__ . '/Support/RealTables.php';

/**
 * Covers the multisite sentences of SPEC §11 and §14.
 */
class MultisiteTest extends WP_UnitTestCase {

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
		add_filter( 'wpcf7_skip_spam_check', '__return_true' );
		add_filter( 'filesystem_method', static fn() => 'direct' );
		add_filter( 'pre_wp_mail', '__return_true' );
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
	 * Create a site (our table is made on wp_initialize_site).
	 */
	private function new_site(): int {
		$id            = (int) self::factory()->blog->create();
		$this->sites[] = $id;
		return $id;
	}

	/**
	 * Add one queued entry on the current site.
	 */
	private function add_entry(): void {
		Entries::insert(
			array(
				'source'  => 'cf7',
				'form_id' => 1,
				'crm'     => 'hubspot',
				'created' => gmdate( 'Y-m-d H:i:s' ),
				'status'  => 'queued',
			)
		);
	}

	/**
	 * Row count of the current site's table.
	 */
	private function count_rows(): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Entries::table() );
	}

	/**
	 * Row count of a site's table.
	 *
	 * @param int $site Site id.
	 */
	private function rows_on( int $site ): int {
		switch_to_blog( $site );
		$count = $this->count_rows();
		restore_current_blog();
		return $count;
	}

	/**
	 * Connect and map form cf7:$form_id on the current site.
	 *
	 * @param int $form_id The form.
	 */
	private function connect_and_map( int $form_id ): void {
		update_option( 'perfcrm_token', 'test-token-xxxxxxxxxxxxxxxxxxxx', false );
		update_option(
			'perfcrm_connection',
			array(
				'crm'   => 'hubspot',
				'state' => 'connected',
			),
			false
		);
		update_option(
			'perfcrm_mappings',
			array(
				'cf7:' . $form_id => array(
					'crm'           => 'hubspot',
					'source'        => 'cf7',
					'form_id'       => $form_id,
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

	/**
	 * Make a Contact Form 7 form on the current site.
	 */
	private function make_form(): int {
		$form = \WPCF7_ContactForm::get_template();
		$form->set_title( 'Contact' );
		$form->set_properties( array( 'form' => '[text* your-name] [email* your-email] [submit]' ) );
		return (int) $form->save();
	}

	/**
	 * Submit a form on the current site through Contact Form 7's REST route.
	 *
	 * @param int $id The form.
	 */
	private function submit( int $id ): void {
		$post  = array(
			'_wpcf7_unit_tag' => 'wpcf7-f' . $id . '-o1',
			'your-name'       => 'Ada Lovelace',
			'your-email'      => 'ada@example.com',
		);
		$_POST = $post; // phpcs:ignore WordPress.Security.NonceVerification
		$prop  = new ReflectionProperty( 'WPCF7_Submission', 'instance' );
		$prop->setAccessible( true );
		$prop->setValue( null, null );
		$request = new WP_REST_Request( 'POST', "/contact-form-7/v1/contact-forms/{$id}/feedback" );
		$request->set_header( 'content-type', 'multipart/form-data' );
		$request->set_body_params( $post );
		rest_do_request( $request );
		$prop->setValue( null, null );
	}

	public function test_a_new_site_has_no_connection_and_captures_nothing() {
		if ( ! defined( 'WPCF7_VERSION' ) ) {
			$this->markTestSkipped( 'Contact Form 7 is not active.' );
		}
		$form = $this->make_form();
		$this->connect_and_map( $form );
		$this->submit( $form );
		$this->assertSame( 1, $this->count_rows() );

		$site = $this->new_site();
		switch_to_blog( $site );
		$other = $this->make_form();
		$this->assertStringContainsString( 'grey', Status::header()['colour'] );
		$this->assertNull( Connection::get() );
		$this->assertEmpty( get_option( 'perfcrm_mappings' ) );
		$this->submit( $other );
		$this->assertSame( 0, $this->count_rows() );
		restore_current_blog();

		$this->assertSame( 1, $this->count_rows(), 'Site 1 keeps its one row.' );
	}

	public function test_a_site_from_before_network_activation_gets_its_table_when_the_screen_opens() {
		if ( ! defined( 'WPCF7_VERSION' ) ) {
			$this->markTestSkipped( 'Contact Form 7 is not active.' );
		}
		global $wpdb;
		$site = $this->new_site();
		switch_to_blog( $site );
		$form = $this->make_form();
		// Nothing can be mapped on such a site, so there is no mapping.
		$table = Entries::table();
		$wpdb->query( "DROP TABLE {$table}" );
		delete_option( 'perfcrm_db_version' );
		Jobs::unschedule_all();
		$log = Events::lines( 50 );

		$this->submit( $form );
		$this->assertFalse( $this->table_exists( $table ) );
		$this->assertSame( $log, Events::lines( 50 ), 'Nothing is logged or raised.' );

		// Action Scheduler makes its own tables for a site on its next init; do that here.
		if ( class_exists( 'ActionScheduler' ) ) {
			\ActionScheduler::store()->init();
		}
		Status::header();
		$this->assertTrue( $this->table_exists( $table ) );
		$this->assertSame( '2', get_option( 'perfcrm_db_version' ) );
		$this->assertNotNull( Jobs::next_run( CleanupJob::NAME ), 'CleanupJob is scheduled on this site.' );
		restore_current_blog();
	}

	public function test_deleting_a_site_leaves_the_others_alone() {
		$sites = array( get_current_blog_id(), $this->new_site(), $this->new_site() );
		foreach ( $sites as $id ) {
			switch_to_blog( $id );
			$this->add_entry();
			update_option( 'perfcrm_settings', array( 'x' => 1 ), false );
			restore_current_blog();
		}
		$table_3 = $GLOBALS['wpdb']->get_blog_prefix( $sites[2] ) . 'perfcrm_entries';

		wp_delete_site( $sites[2] );

		$this->assertFalse( $this->table_exists( $table_3 ) );
		foreach ( array( 0, 1 ) as $n ) {
			$this->assertSame( 1, $this->rows_on( $sites[ $n ] ) );
			switch_to_blog( $sites[ $n ] );
			$this->assertContains( 'perfcrm_settings', $this->our_options() );
			restore_current_blog();
		}
	}

	public function test_uninstall_walks_every_site_in_batches_of_100_and_honours_keep_data() {
		$sites = array( get_current_blog_id(), $this->new_site(), $this->new_site() );
		foreach ( $sites as $id ) {
			switch_to_blog( $id );
			update_option( 'perfcrm_mappings', array( 'x' => 1 ), false );
			update_option( 'perfcrm_settings', array( 'x' => 1 ), false );
			update_option( 'perfcrm_token', 'secret', false );
			update_option( 'perfcrm_keep_data', $id === $sites[1] ? '1' : '', false );
			restore_current_blog();
		}

		$queries = array();
		$record  = static function ( $pre, $query ) use ( &$queries ) {
			$queries[] = $query->query_vars['number'];
			return $pre;
		};
		add_filter( 'sites_pre_query', $record, 10, 2 );
		Lifecycle::uninstall();
		remove_filter( 'sites_pre_query', $record, 10 );

		foreach ( $sites as $n => $id ) {
			switch_to_blog( $id );
			$this->assertFalse( $this->table_exists( Entries::table() ) );
			$expected = 1 === $n ? array( 'perfcrm_keep_data', 'perfcrm_mappings', 'perfcrm_settings' ) : array();
			$this->assertSame( $expected, $this->our_options(), "Site {$n}" );
			restore_current_blog();
		}
		$this->assertNotEmpty( $queries );
		$this->assertSame( array( 100 ), array_values( array_unique( $queries ) ) );
	}

	public function test_nothing_is_stored_at_network_level() {
		global $wpdb;
		$site = $this->new_site();
		switch_to_blog( $site );
		$this->connect_and_map( 1 );
		Status::header();
		restore_current_blog();
		$this->connect_and_map( 1 );

		$found = $wpdb->get_col( $wpdb->prepare( "SELECT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $wpdb->esc_like( 'perfcrm_' ) . '%' ) );
		$this->assertSame( array(), $found );
	}
}
