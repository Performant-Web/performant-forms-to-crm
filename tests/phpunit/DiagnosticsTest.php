<?php
/**
 * Copy diagnostics and the Site Health section (SPEC F7, CORE C8, Must never 5).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Tests;

use Performant\FormsToCrm\Admin\Screen;
use Performant\FormsToCrm\Core\Clock;
use Performant\FormsToCrm\Core\Events;
use Performant\FormsToCrm\Entries;
use Performant\FormsToCrm\Lifecycle;
use Performant\FormsToCrm\Status;
use Performant\FormsToCrm\Tests\Support\RealTables;
use WP_UnitTestCase;

require_once __DIR__ . '/Support/RealTables.php';

/**
 * Covers Status::diagnostics() and Status::debug_information().
 */
class DiagnosticsTest extends WP_UnitTestCase {

	use RealTables;

	const TOKEN = 'pat-na1-TESTTOKEN-0000000000';

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->use_real_tables();
		Lifecycle::ensure_installed();
		Entries::delete_all();
		foreach ( array( 'perfcrm_token', 'perfcrm_connection', 'perfcrm_fields', 'perfcrm_mappings', 'perfcrm_state', 'perfcrm_settings', Events::OPTION ) as $option ) {
			delete_option( $option );
		}
	}

	public function tear_down() {
		Entries::delete_all();
		parent::tear_down();
	}

	private function connect(): void {
		update_option( 'perfcrm_token', self::TOKEN, false );
		update_option(
			'perfcrm_connection',
			array(
				'crm'          => 'hubspot',
				'state'        => 'connected',
				'company'      => 'acme-secret-co',
				'connected_at' => Clock::mysql(),
			),
			false
		);
	}

	private function fixture( string $alert_email ): void {
		$this->connect();
		update_option(
			'perfcrm_mappings',
			array(
				'contact-form-7:1' => array(
					'source'  => 'contact-form-7',
					'form_id' => 1,
					'on'      => true,
					'pairs'   => array(),
				),
				'contact-form-7:2' => array(
					'source'  => 'contact-form-7',
					'form_id' => 2,
					'on'      => false,
					'pairs'   => array(),
				),
			),
			false
		);
		update_option(
			'perfcrm_settings',
			array(
				'alert_on'    => true,
				'alert_email' => $alert_email,
			),
			false
		);
		update_option( 'perfcrm_state', array( 'last_code' => 201 ), false );
		$rows = array(
			'queued'  => 3,
			'failed'  => 1,
			'sent'    => 40,
			'skipped' => 2,
		);
		foreach ( $rows as $status => $n ) {
			for ( $i = 0; $i < $n; $i++ ) {
				Entries::insert(
					array(
						'source'   => 'contact-form-7',
						'form_id'  => 1,
						'crm'      => 'hubspot',
						'created'  => Clock::mysql(),
						'next_try' => Clock::mysql(),
						'status'   => $status,
						'email'    => 'visitor@example.com',
					)
				);
			}
		}
	}

	public function test_the_block_holds_the_facts_in_order() {
		$this->fixture( 'ops@example.com' );
		$block   = Status::diagnostics();
		$needles = array( 'CRM: HubSpot', 'Connection: connected', 'Entries: queued 3, retry 0, failed 1, sent 40, skipped 2', 'contact-form-7 1 on, 1 off', 'Alert address: set', 'Last response code: 201' );
		$last    = -1;
		foreach ( $needles as $needle ) {
			$at = strpos( $block, $needle );
			$this->assertNotFalse( $at, $needle );
			$this->assertGreaterThan( $last, $at, $needle );
			$last = $at;
		}
		$this->fixture( '' );
		$this->assertStringContainsString( 'Alert address: not set', Status::diagnostics() );
	}

	public function test_nothing_secret_or_personal_and_twenty_log_lines() {
		$this->fixture( 'ops@example.com' );
		update_option( 'admin_email', 'owner@example.com' );
		for ( $i = 1; $i <= 25; $i++ ) {
			Events::record( 'http', array( 'n' => $i ) );
		}
		Events::failure( 'pipedrive', 'Contact already exists. Existing ID: 123', array( 'host' => 'acme.pipedrive.com' ) );
		$block = Status::diagnostics();
		$this->assertSame( 20, substr_count( $block, "\n  " ) );
		$this->assertStringContainsString( '*.pipedrive.com', $block );
		$this->assertStringContainsString( '(message hidden)', $block );
		foreach ( array( self::TOKEN, 'visitor@example.com', 'owner@example.com', 'ops@example.com', 'acme', 'Existing ID' ) as $secret ) {
			$this->assertStringNotContainsString( $secret, $block, $secret );
		}
		$info = wp_json_encode( Status::debug_information( array() ) );
		foreach ( array( self::TOKEN, 'visitor@example.com', 'owner@example.com', 'ops@example.com', 'acme' ) as $secret ) {
			$this->assertStringNotContainsString( $secret, (string) $info, $secret );
		}
	}

	public function test_site_health_section_and_fresh_install() {
		$info    = Status::debug_information( array() );
		$section = $info['performant-forms-to-crm'];
		$this->assertSame( 'none', $section['fields']['crm']['value'] );
		$this->assertSame( 'queued 0, retry 0, failed 0, sent 0, skipped 0', $section['fields']['entries']['value'] );
		$this->assertFalse( $section['fields']['entries']['private'] );
	}

	public function test_a_missing_table_is_said() {
		global $wpdb;
		$table = Entries::table();
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
		$this->assertStringContainsString( 'table missing', Status::debug_information( array() )['performant-forms-to-crm']['fields']['entries']['value'] );
		delete_option( 'perfcrm_db_version' );
		Lifecycle::ensure_installed();
	}

	public function test_the_theme_line_has_the_name_and_the_version() {
		$theme = wp_get_theme();
		$this->assertStringContainsString( 'Theme: ' . $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ) . "\n", Status::diagnostics() );
	}

	public function test_a_missing_table_is_said_on_the_screen() {
		global $wpdb;
		$this->fixture( 'ops@example.com' );
		$table = Entries::table();
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
		$_GET['tab'] = 'entries';
		ob_start();
		Screen::render();
		$html = (string) ob_get_clean();
		unset( $_GET['tab'] );
		delete_option( 'perfcrm_db_version' );
		Lifecycle::ensure_installed();
		$this->assertStringContainsString( 'Entries: table missing:', $html );
		$this->assertStringNotContainsString( 'queued 0, retry 0', $html );
	}

	public function test_a_network_active_plugin_is_listed_once_marked_network() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Single site: there are no network-active plugins.' );
		}
		update_site_option( 'active_sitewide_plugins', array( 'fake-network/fake.php' => time() ) );
		update_option( 'active_plugins', array( 'fake-network/fake.php' ), false );
		$block = Status::diagnostics();
		delete_site_option( 'active_sitewide_plugins' );
		delete_option( 'active_plugins' );
		$this->assertSame( 1, substr_count( $block, 'fake-network/fake.php (network)' ) );
	}

	public function test_the_screen_foot_has_the_block_on_each_tab() {
		$this->fixture( '' );
		foreach ( array( 'entries', 'forms', 'connection' ) as $tab ) {
			$_GET['tab'] = $tab;
			ob_start();
			Screen::render();
			$html = (string) ob_get_clean();
			$this->assertStringContainsString( '<textarea id="perfcrm-diagnostics"', $html, $tab );
			$this->assertStringContainsString( 'Copy diagnostics', $html, $tab );
		}
		unset( $_GET['tab'] );
		foreach ( array( 'perfcrm_token', 'perfcrm_connection', 'perfcrm_mappings' ) as $option ) {
			delete_option( $option );
		}
		Entries::delete_all();
		ob_start();
		Screen::render();
		$this->assertStringContainsString( '<textarea id="perfcrm-diagnostics"', (string) ob_get_clean() );
	}
}
