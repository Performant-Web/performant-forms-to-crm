<?php
/**
 * The privacy exporter, eraser and policy text (SPEC F6 criteria 3 and 4).
 *
 * @package Performant\FormsToCrm
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Tests read and drop our own table directly.

namespace Performant\FormsToCrm\Tests;

use Performant\FormsToCrm\Core\Privacy as CorePrivacy;
use Performant\FormsToCrm\Entries;
use Performant\FormsToCrm\Lifecycle;
use Performant\FormsToCrm\Privacy;
use Performant\FormsToCrm\Tests\Support\RealTables;
use WP_UnitTestCase;

require_once __DIR__ . '/Support/RealTables.php';

/**
 * Covers Privacy.
 */
class PrivacyTest extends WP_UnitTestCase {

	use RealTables;

	const TOKEN = 'pat-na1-secret-token-0123456789abcdef';

	public function set_up() {
		parent::set_up();
		$this->use_real_tables();
		delete_option( 'perfcrm_db_version' );
		Lifecycle::ensure_installed();
		Entries::delete_all();
		update_option( 'perfcrm_token', self::TOKEN );
		update_option(
			'perfcrm_connection',
			array(
				'crm'   => 'hubspot',
				'state' => 'connected',
			)
		);
	}

	public function tear_down() {
		delete_option( 'perfcrm_db_version' );
		Lifecycle::ensure_installed();
		Entries::delete_all();
		delete_option( 'perfcrm_token' );
		delete_option( 'perfcrm_connection' );
		delete_option( 'perfcrm_settings' );
		parent::tear_down();
	}

	public function test_the_exporter_returns_the_addresss_rows_in_order_and_never_the_token() {
		$this->seed();

		$result = Privacy::export( 'ada@example.com', 1 );

		$this->assertTrue( $result['done'] );
		$this->assertCount( 2, $result['data'] );
		$first  = $this->pairs( $result['data'][0] );
		$second = $this->pairs( $result['data'][1] );
		$this->assertSame( '501', $first['CRM record number'] );
		$this->assertSame( 'HubSpot', $first['CRM'] );
		$this->assertSame( 'sent', $first['State'] );
		$this->assertArrayNotHasKey( 'your-name', $first );
		$this->assertSame( 'Ada', $second['your-name'] );
		$this->assertSame( 'failed (rejected)', $second['State'] );
		$this->assertArrayNotHasKey( 'CRM record number', $second );
		$this->assertSame( 'perfcrm-entries', $result['data'][0]['group_id'] );
		$this->assertSame( array( 'Time', 'Form', 'State', 'CRM', 'CRM record number' ), array_keys( $first ) );
		$encoded = (string) wp_json_encode( $result );
		$this->assertStringNotContainsString( self::TOKEN, $encoded );
		$this->assertStringNotContainsString( 'Bob', $encoded );
		$this->assertStringNotContainsString( 'CRM says no', $encoded );
	}

	public function test_the_exporter_lists_the_keys_left_out(): void {
		$this->insert(
			'ada@example.com',
			'sent',
			array(
				'crm_id'   => '501',
				'left_out' => '["age","start"]',
			)
		);
		$pairs = $this->pairs( Privacy::export( 'ada@example.com', 1 )['data'][0] );
		$this->assertSame( 'age, start', $pairs['Fields left out'] );
	}

	public function test_the_eraser_deletes_the_addresss_rows_and_names_the_crm_once() {
		$ids = $this->seed();

		$result = Privacy::erase( 'ada@example.com', 1 );

		$this->assertTrue( $result['items_removed'] );
		$this->assertFalse( $result['items_retained'] );
		$this->assertTrue( $result['done'] );
		$this->assertSame( array( 'Entries sent to HubSpot were removed from this site only. Remove the contact in HubSpot as well.' ), $result['messages'] );
		$this->assertNull( Entries::get( $ids[0] ) );
		$this->assertNull( Entries::get( $ids[1] ) );
		$this->assertNotNull( Entries::get( $ids[2] ) );
	}

	public function test_erasing_only_undelivered_rows_adds_no_message() {
		$id = $this->insert( 'ada@example.com', 'failed' );

		$result = Privacy::erase( 'ada@example.com', 1 );

		$this->assertTrue( $result['items_removed'] );
		$this->assertSame( array(), $result['messages'] );
		$this->assertNull( Entries::get( $id ) );
	}

	public function test_250_rows_page_by_100_and_case_does_not_matter() {
		for ( $i = 0; $i < 249; $i++ ) {
			$this->insert( 'ada@example.com', 'sent' );
		}
		$this->insert( 'Ada@Example.com', 'sent' );

		$counts = array();
		foreach ( array( 1, 2, 3 ) as $page ) {
			$result   = Privacy::export( 'ada@example.com', $page );
			$counts[] = array( count( $result['data'] ), $result['done'] );
		}
		$this->assertSame( array( array( 100, false ), array( 100, false ), array( 50, true ) ), $counts );

		$before = (int) Entries::count( array() );
		$dones  = array();
		foreach ( array( 1, 2, 3 ) as $page ) {
			$dones[] = Privacy::erase( 'ada@example.com', $page )['done'];
			$after   = (int) Entries::count( array() );
			$dones[] = $before - $after;
			$before  = $after;
		}
		$this->assertSame( array( false, 100, false, 100, true, 50 ), $dones );
	}

	public function test_an_address_with_no_rows() {
		$this->seed();

		$export = Privacy::export( 'nobody@example.com', 1 );
		$erase  = Privacy::erase( 'nobody@example.com', 1 );

		$this->assertSame( array(), $export['data'] );
		$this->assertTrue( $export['done'] );
		$this->assertFalse( $erase['items_removed'] );
		$this->assertSame( array(), $erase['messages'] );
		$this->assertTrue( $erase['done'] );
	}

	public function test_a_missing_table_is_reported_not_thrown() {
		global $wpdb;
		$table = Entries::table();
		$wpdb->query( "DROP TABLE {$table}" );

		$export = Privacy::export( 'ada@example.com', 1 );
		$erase  = Privacy::erase( 'ada@example.com', 1 );

		$this->assertSame( array(), $export['data'] );
		$this->assertTrue( $export['done'] );
		$this->assertFalse( $erase['items_removed'] );
		$this->assertFalse( $erase['items_retained'] );
		$this->assertSame( array( 'Forms to CRM: the entries table could not be read.' ), $erase['messages'] );
		$this->assertTrue( $erase['done'] );
	}

	public function test_the_policy_text_names_the_crm_and_the_retention() {
		update_option( 'perfcrm_settings', array( 'retention_days' => 90 ) );
		$text = Privacy::policy();
		$this->assertStringContainsString( 'HubSpot', $text );
		$this->assertStringContainsString( '90 days', $text );
		$this->assertStringContainsString( 'https://legal.hubspot.com/privacy-policy', $text );

		delete_option( 'perfcrm_connection' );
		$text = Privacy::policy();
		$this->assertStringContainsString( 'the CRM you connect (HubSpot or Pipedrive)', $text );
		$this->assertStringContainsString( 'https://www.pipedrive.com/en/privacy', $text );
	}

	/**
	 * The text is built on `admin_init`; building it reads two options that are not autoloaded, so on the
	 * admin screens that never show it nothing is read (SPEC §10: other admin screens add no query).
	 *
	 * @dataProvider policy_screens
	 *
	 * @param string $pagenow    The admin file being loaded.
	 * @param int    $policy_id  The site's privacy-policy page, 0 for none.
	 * @param bool   $is_built   Whether the text is built.
	 */
	public function test_the_policy_text_is_built_only_where_it_can_be_read( string $pagenow, int $policy_id, bool $is_built ) {
		$previous = $GLOBALS['pagenow'] ?? null;
		set_current_screen( 'dashboard' );
		$GLOBALS['pagenow'] = $pagenow; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Which admin file loads is the test's input.
		update_option( 'wp_page_for_privacy_policy', $policy_id );
		$built = 0;
		remove_all_actions( 'admin_init' );
		CorePrivacy::register(
			'test',
			array(
				'label'    => 'Test',
				'exporter' => '__return_empty_array',
				'eraser'   => '__return_empty_array',
				'policy'   => static function () use ( &$built ) {
					++$built;
					return '<p>Text</p>';
				},
			)
		);

		do_action( 'admin_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own action.

		$GLOBALS['pagenow'] = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Put back.
		$this->assertSame( $is_built ? 1 : 0, $built );
	}

	/**
	 * The admin file, the privacy-policy page id and whether the text is built.
	 *
	 * @return array<string, array{string, int, bool}>
	 */
	public function policy_screens(): array {
		return array(
			'an ordinary screen, no policy page'    => array( 'edit.php', 0, false ),
			'an ordinary screen, a policy page set' => array( 'edit.php', 7, true ),
			'the Privacy Policy Guide'              => array( 'privacy-policy-guide.php', 0, true ),
			'the Privacy settings'                  => array( 'options-privacy.php', 0, true ),
			'the Privacy tools'                     => array( 'privacy.php', 0, true ),
		);
	}

	public function test_the_tools_are_registered() {
		$this->assertArrayHasKey( 'performant-forms-to-crm', apply_filters( 'wp_privacy_personal_data_exporters', array() ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter.
		$this->assertArrayHasKey( 'performant-forms-to-crm', apply_filters( 'wp_privacy_personal_data_erasers', array() ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter.
	}

	/**
	 * Two rows for Ada (sent, then failed) and one for Bob.
	 *
	 * @return int[] The ids.
	 */
	private function seed(): array {
		return array(
			$this->insert( 'ada@example.com', 'sent', array( 'crm_id' => '501' ), '2026-01-01 10:00:00' ),
			$this->insert(
				'ada@example.com',
				'failed',
				array(
					'reason'     => 'rejected',
					'last_error' => 'CRM says no',
					'payload'    => '{"your-name":"Ada"}',
				),
				'2026-01-02 10:00:00'
			),
			$this->insert( 'bob@example.com', 'failed', array( 'payload' => '{"your-name":"Bob"}' ) ),
		);
	}

	/**
	 * Insert a row.
	 *
	 * @param string                     $email   Email address.
	 * @param string                     $status  Status.
	 * @param array<string, string|null> $extra   More columns.
	 * @param string                     $created Created time.
	 */
	private function insert( string $email, string $status, array $extra = array(), string $created = '2026-01-01 00:00:00' ): int {
		return Entries::insert(
			array(
				'source'  => 'cf7',
				'form_id' => 1,
				'created' => $created,
				'status'  => $status,
				'crm'     => 'hubspot',
				'email'   => $email,
			) + $extra
		);
	}

	/**
	 * An exported item's pairs as name => value.
	 *
	 * @param array<string, mixed> $item An exported item.
	 * @return array<string, string>
	 */
	private function pairs( array $item ): array {
		return array_column( $item['data'], 'value', 'name' );
	}
}
