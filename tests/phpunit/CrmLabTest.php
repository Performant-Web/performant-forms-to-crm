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

	/**
	 * GET a Pipedrive URL with the token header the sender sends.
	 *
	 * @param string $url URL.
	 * @return array|WP_Error
	 */
	private function pipedrive_get( string $url ) {
		return wp_remote_get( $url, array( 'headers' => array( 'x-api-token' => 'secret-pipedrive-token' ) ) );
	}

	/**
	 * The decoded JSON body of a response.
	 *
	 * @param array $response Response.
	 * @return array
	 */
	private function body( array $response ): array {
		return json_decode( wp_remote_retrieve_body( $response ), true );
	}

	/**
	 * Every person field across both pages, as key => field type.
	 *
	 * @return array<string, string>
	 */
	private function person_field_types(): array {
		$first  = $this->body( $this->pipedrive_get( 'https://acme.pipedrive.com/api/v2/personFields?limit=500' ) );
		$second = $this->body( $this->pipedrive_get( 'https://acme.pipedrive.com/api/v2/personFields?limit=500&cursor=' . rawurlencode( $first['additional_data']['next_cursor'] ) ) );
		$types  = array();
		foreach ( array_merge( $first['data'], $second['data'] ) as $field ) {
			$types[ $field['key'] ] = $field['field_type'];
		}
		return $types;
	}

	public function test_person_fields_come_in_two_pages(): void {
		$first = $this->pipedrive_get( 'https://acme.pipedrive.com/api/v2/personFields?limit=500' );
		$this->assertSame( 200, wp_remote_retrieve_response_code( $first ) );
		$cursor = $this->body( $first )['additional_data']['next_cursor'];
		$this->assertNotEmpty( $cursor );
		$second = $this->pipedrive_get( 'https://acme.pipedrive.com/api/v2/personFields?limit=500&cursor=' . rawurlencode( $cursor ) );
		$this->assertSame( 200, wp_remote_retrieve_response_code( $second ) );
		$this->assertArrayNotHasKey( 'next_cursor', $this->body( $second )['additional_data'] );
	}

	public function test_person_fields_have_the_types_the_product_maps_and_skips(): void {
		$types = $this->person_field_types();
		foreach ( array( 'name', 'first_name', 'last_name', 'phone', 'email' ) as $builtin ) {
			$this->assertArrayHasKey( $builtin, $types );
		}
		$this->assertSame( 'varchar', $types['lab_varchar'] );
		$this->assertSame( 'varchar_auto', $types['lab_varchar_auto'] );
		$this->assertSame( 'text', $types['lab_text'] );
		$this->assertSame( 'phone', $types['lab_phone'] );
		$this->assertSame( 'enum', $types['lab_enum'] );
		$this->assertSame( 'date', $types['lab_date'] );
		$this->assertSame( 'double', $types['lab_double'] );
	}

	public function test_search_finds_person_77_or_nobody(): void {
		$url = 'https://acme.pipedrive.com/api/v2/persons/search?term=lab%40example.com&fields=email';
		$this->assertSame( array(), $this->body( $this->pipedrive_get( $url ) )['data']['items'] );
		perfcrm_lab_set( array( 'queue' => array( 'search-found' ) ) );
		$this->assertSame( 77, $this->body( $this->pipedrive_get( $url ) )['data']['items'][0]['item']['id'] );
	}

	public function test_create_and_update_answer_person_77(): void {
		$created = wp_remote_post( 'https://acme.pipedrive.com/api/v2/persons', array( 'body' => '{}' ) );
		$this->assertSame( 200, wp_remote_retrieve_response_code( $created ) );
		$this->assertSame( 77, $this->body( $created )['data']['id'] );
		$updated = wp_remote_request(
			'https://acme.pipedrive.com/api/v2/persons/77',
			array(
				'method' => 'PATCH',
				'body'   => '{}',
			)
		);
		$this->assertSame( 200, wp_remote_retrieve_response_code( $updated ) );
		$this->assertSame( 77, $this->body( $updated )['data']['id'] );
	}

	public function test_pipedrive_queue_then_default(): void {
		perfcrm_lab_set( array( 'queue' => array( '401', 'timeout' ) ) );
		$first = $this->pipedrive_get( 'https://acme.pipedrive.com/api/v2/personFields' );
		$this->assertSame( 401, wp_remote_retrieve_response_code( $first ) );
		$this->assertSame( 'Invalid API token', $this->body( $first )['error'] );
		$this->assertWPError( $this->pipedrive_get( 'https://acme.pipedrive.com/api/v2/personFields' ) );
		$this->assertSame( 404, wp_remote_retrieve_response_code( $this->pipedrive_get( 'https://acme.pipedrive.com/api/v2/nothing' ) ) );
	}

	public function test_error_answers_say_success_false_and_why(): void {
		foreach ( array( 400, 401, 402, 403, 404, 429, 500 ) as $code ) {
			perfcrm_lab_set( array( 'queue' => array( (string) $code ) ) );
			$response = $this->pipedrive_get( 'https://acme.pipedrive.com/api/v2/persons/search?term=x' );
			$this->assertSame( $code, wp_remote_retrieve_response_code( $response ) );
			$this->assertFalse( $this->body( $response )['success'] );
			$this->assertNotEmpty( $this->body( $response )['error'] );
		}
	}

	public function test_other_pipedrive_companies_answer_404_without_using_the_queue(): void {
		perfcrm_lab_set( array( 'queue' => array( '401' ) ) );
		$this->assertSame( 404, wp_remote_retrieve_response_code( $this->pipedrive_get( 'https://nope.pipedrive.com/api/v2/personFields' ) ) );
		$this->assertSame( 401, wp_remote_retrieve_response_code( $this->pipedrive_get( 'https://acme.pipedrive.com/api/v2/personFields' ) ) );
	}

	public function test_pipedrive_log_has_host_and_path_but_no_token(): void {
		$this->pipedrive_get( 'https://acme.pipedrive.com/api/v2/personFields?limit=500' );
		$log = perfcrm_lab_requests();
		$this->assertSame( 'acme.pipedrive.com', $log[0]['host'] );
		$this->assertSame( '/api/v2/personFields', $log[0]['path'] );
		$this->assertStringNotContainsString( 'secret-pipedrive-token', (string) file_get_contents( perfcrm_lab_log_path() ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local test log.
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
