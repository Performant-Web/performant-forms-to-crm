<?php
/**
 * The dev-only CRM lab (SPEC §12).
 *
 * @package Performant\FormsToCrm
 */

use Performant\FormsToCrm\Core\Clock;

/**
 * Checks the lab answers as the issue describes.
 */
class CrmLabTest extends WP_UnitTestCase {

	/**
	 * Start from a clean lab.
	 */
	public function set_up(): void {
		parent::set_up();
		perfcrm_lab_reset();
	}

	/**
	 * Leave no lab files or clock offset behind.
	 */
	public function tear_down(): void {
		perfcrm_lab_reset();
		parent::tear_down();
	}

	/**
	 * POST a contact the way the sender will.
	 *
	 * @return array|WP_Error
	 */
	private function post_contact() {
		return wp_remote_post(
			'https://api.hubapi.com/crm/v3/objects/contacts',
			array(
				'headers' => array( 'Authorization' => 'Bearer secret-token-value' ),
				'body'    => wp_json_encode( array( 'properties' => array( 'email' => 'a@example.com' ) ) ),
			)
		);
	}

	public function test_contact_form_7_is_active(): void {
		$this->assertTrue( defined( 'WPCF7_VERSION' ) );
	}

	public function test_queue_then_default(): void {
		perfcrm_lab_set( array( 'queue' => array( '401', 'create-201' ) ) );
		$this->assertSame( 401, wp_remote_retrieve_response_code( $this->post_contact() ) );
		$second = $this->post_contact();
		$this->assertSame( 201, wp_remote_retrieve_response_code( $second ) );
		$this->assertSame( '501', json_decode( wp_remote_retrieve_body( $second ), true )['id'] );
		$this->assertSame( 201, wp_remote_retrieve_response_code( $this->post_contact() ) );
	}

	public function test_default_answers(): void {
		$res = wp_remote_get( 'https://api.hubapi.com/crm/v3/properties/contacts' );
		$this->assertCount( 12, json_decode( wp_remote_retrieve_body( $res ), true )['results'] );
		$res = wp_remote_post( 'https://api.hubapi.com/crm/v3/objects/contacts/batch/upsert', array( 'body' => '{}' ) );
		$this->assertSame( 200, wp_remote_retrieve_response_code( $res ) );
	}

	public function test_timeout_is_an_error(): void {
		perfcrm_lab_set( array( 'queue' => array( 'timeout' ) ) );
		$this->assertWPError( $this->post_contact() );
	}

	public function test_other_hosts_are_refused(): void {
		$this->assertWPError( wp_remote_get( 'https://example.com/' ) );
	}

	public function test_log_has_no_header_values(): void {
		$this->post_contact();
		wp_remote_get( 'https://example.com/x' );
		$log = perfcrm_lab_requests();
		$this->assertCount( 2, $log );
		$this->assertSame( 'api.hubapi.com', $log[0]['host'] );
		$this->assertSame( '/crm/v3/objects/contacts', $log[0]['path'] );
		$this->assertSame( 'example.com', $log[1]['host'] );
		$this->assertStringNotContainsString( 'secret-token-value', (string) file_get_contents( perfcrm_lab_log_path() ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local test log.
	}

	public function test_mail_fails(): void {
		perfcrm_lab_set( array( 'mail_fails' => true ) );
		$this->assertFalse( wp_mail( 'a@example.com', 'Hi', 'Body' ) );
	}

	public function test_clock_offset(): void {
		perfcrm_lab_set( array( 'clock_offset' => 300 ) );
		$this->assertEqualsWithDelta( time() + 300, Clock::now(), 2 );
	}
}
