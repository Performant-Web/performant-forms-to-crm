<?php
/**
 * Crm\Pipedrive against the lab (SPEC F1, F4).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Tests;

use InvalidArgumentException;
use Performant\FormsToCrm\Crm\Pipedrive;
use WP_Error;
use WP_UnitTestCase;

/**
 * Covers the Pipedrive client's field list, requests and answer sorting.
 */
class PipedriveTest extends WP_UnitTestCase {

	const TOKEN = 'pd-secret-token-0123456789';

	/**
	 * Every method and URL requested.
	 *
	 * @var array<int, array{string, string}>
	 */
	private $urls = array();

	public function set_up() {
		parent::set_up();
		perfcrm_lab_reset();
		$this->urls = array();
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				$this->urls[] = array( (string) $args['method'], (string) $url );
				return $pre;
			},
			1,
			3
		);
	}

	public function tear_down() {
		perfcrm_lab_reset();
		parent::tear_down();
	}

	private function client(): Pipedrive {
		return new Pipedrive( 'acme' );
	}

	/**
	 * A canned HTTP response.
	 *
	 * @param int    $code HTTP status.
	 * @param string $body Body.
	 * @return array<string, mixed>
	 */
	private static function canned( int $code, string $body ): array {
		return array(
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'headers'  => array(),
			'body'     => $body,
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * Answer every call with the same canned response, ahead of the lab.
	 *
	 * @param int    $code HTTP status.
	 * @param string $body Body.
	 */
	private function always( int $code, string $body ): void {
		add_filter(
			'pre_http_request',
			static function () use ( $code, $body ) {
				return self::canned( $code, $body );
			},
			20
		);
	}

	/**
	 * Answer person-field calls with `$full` pages of 500 and a last page of `$last`; only a short page has no cursor.
	 *
	 * @param int $full Pages of 500.
	 * @param int $last Fields on the page after them.
	 */
	private function paged( int $full, int $last ): void {
		add_filter(
			'pre_http_request',
			static function ( $pre, $args, $url ) use ( $full, $last ) {
				parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $q );
				$page = isset( $q['cursor'] ) ? (int) substr( $q['cursor'], 1 ) : 1;
				$size = $page <= $full ? 500 : $last;
				$data = array();
				for ( $i = 0; $i < $size; $i++ ) {
					$data[] = array(
						'key'        => "f{$page}_{$i}",
						'name'       => 'F',
						'field_type' => 'varchar',
					);
				}
				return self::canned(
					200,
					(string) wp_json_encode(
						array(
							'data'            => $data,
							'additional_data' => 500 === $size ? array( 'next_cursor' => 'p' . ( $page + 1 ) ) : array(),
						)
					)
				);
			},
			20,
			3
		);
	}

	public function test_the_two_lab_pages_give_the_mappable_fields(): void {
		$fields = $this->client()->fetch_fields( self::TOKEN, array() );

		$this->assertSame(
			array( 'name', 'first_name', 'last_name', 'phone', 'lab_varchar', 'lab_varchar_auto', 'lab_enum', 'lab_text', 'lab_phone', 'lab_date', 'lab_double' ),
			array_column( $fields, 'key' )
		);
		$this->assertCount( 2, $this->urls );
		$this->assertStringStartsWith( 'https://acme.pipedrive.com/api/v2/personFields?limit=500', $this->urls[0][1] );
		$this->assertStringNotContainsString( 'cursor', $this->urls[0][1] );
		$this->assertStringContainsString( 'cursor=lab-cursor-page-2', $this->urls[1][1] );
	}

	public function test_501_fields_are_all_offered(): void {
		$this->paged( 1, 1 );
		$this->assertCount( 501, $this->client()->fetch_fields( self::TOKEN, array() ) );
		$this->assertCount( 2, $this->urls );
	}

	public function test_five_pages_make_four_requests(): void {
		$this->paged( 5, 0 );
		$this->assertCount( 2000, $this->client()->fetch_fields( self::TOKEN, array() ) );
		$this->assertCount( 4, $this->urls );
	}

	/**
	 * The rows.
	 *
	 * @return array<string, array{string, string, int}>
	 */
	public function field_errors(): array {
		return array(
			'401'     => array( '401', 'Pipedrive rejected this token. Copy it again from Pipedrive; it may have been rotated or deleted.', 401 ),
			'402'     => array( '402', 'Pipedrive says this company account is not open (a trial may have ended).', 402 ),
			'404'     => array( '404', 'No Pipedrive company was found at acme.pipedrive.com. Check the company address.', 404 ),
			'429'     => array( '429', 'Pipedrive is limiting requests right now. Try again in a minute.', 429 ),
			'500'     => array( '500', 'Could not reach Pipedrive: 500.', 500 ),
			'timeout' => array( 'timeout', 'Could not reach Pipedrive: cURL error 28: Operation timed out.', 0 ),
		);
	}

	/**
	 * Run with the rows of field_errors().
	 *
	 * @dataProvider field_errors
	 * @param string $answer  Lab answer.
	 * @param string $message Expected message.
	 * @param int    $code    Expected code.
	 */
	public function test_field_errors( string $answer, string $message, int $code ): void {
		perfcrm_lab_set( array( 'queue' => array( $answer ) ) );
		$result = $this->client()->fetch_fields( self::TOKEN, array() );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'perfcrm_crm_error', $result->get_error_code() );
		$this->assertSame( $message, $result->get_error_message() );
		$this->assertSame(
			array(
				'status' => 502,
				'code'   => $code,
			),
			$result->get_error_data()
		);
	}

	public function test_a_failure_on_page_two_returns_no_fields(): void {
		perfcrm_lab_set( array( 'queue' => array( 'person-fields-page1', '429' ) ) );
		$result = $this->client()->fetch_fields( self::TOKEN, array() );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 429, $result->get_error_data()['code'] );
	}

	public function test_an_unreadable_200_is_an_error(): void {
		$this->always( 200, 'nope' );
		$result = $this->client()->fetch_fields( self::TOKEN, array() );
		$this->assertSame( 'Could not reach Pipedrive: an unreadable answer.', $result->get_error_message() );
	}

	/**
	 * The rows.
	 *
	 * @return array<string, array{string}>
	 */
	public function bad_companies(): array {
		return array(
			'dotted'    => array( 'acme.evil.com' ),
			'underline' => array( 'Acme_1' ),
			'empty'     => array( '' ),
			'too long'  => array( str_repeat( 'a', 64 ) ),
		);
	}

	/**
	 * Run with the rows of bad_companies().
	 *
	 * @dataProvider bad_companies
	 * @param string $company The company address.
	 */
	public function test_a_bad_company_throws_before_any_request( string $company ): void {
		try {
			new Pipedrive( $company );
			$this->fail( 'No exception.' );
		} catch ( InvalidArgumentException $e ) {
			$this->assertSame( array(), $this->urls );
		}
	}

	public function test_no_person_creates_one(): void {
		$answer = $this->client()->send(
			self::TOKEN,
			'ada+x@example.com',
			array(
				'email'       => 'ada+x@example.com',
				'name'        => 'Ada Lovelace',
				'phone'       => '555 0100',
				'lab_varchar' => 'v',
				'lab_text'    => '',
			),
			'keep'
		);

		$this->assertSame( 'sent', $answer['outcome'] );
		$this->assertSame( '77', $answer['crm_id'] );
		$this->assertSame( 1, $answer['crm_new'] );
		$this->assertSame( array( 'GET', 'POST' ), array_column( $this->urls, 0 ) );
		$this->assertStringContainsString( 'term=ada%2Bx%40example.com&fields=email&exact_match=true', $this->urls[0][1] );
		$post = perfcrm_lab_requests()[1];
		$this->assertSame( '/api/v2/persons', $post['path'] );
		$this->assertSame( 'Ada Lovelace', $post['body']['name'] );
		$this->assertSame(
			array(
				array(
					'value'   => 'ada+x@example.com',
					'primary' => true,
				),
			),
			$post['body']['emails']
		);
		$this->assertSame(
			array(
				array(
					'value'   => '555 0100',
					'primary' => true,
				),
			),
			$post['body']['phones']
		);
		$this->assertSame( array( 'lab_varchar' => 'v' ), $post['body']['custom_fields'] );
		$this->assertContains( 'x-api-token', $post['headers'] );
	}

	public function test_a_create_without_phone_or_name(): void {
		$this->client()->send( self::TOKEN, 'a@example.com', array( 'email' => 'a@example.com' ), 'keep' );
		$body = perfcrm_lab_requests()[1]['body'];
		$this->assertArrayNotHasKey( 'phones', $body );
		$this->assertSame( 'a@example.com', $body['name'] );
	}

	public function test_found_and_keep_makes_one_get(): void {
		perfcrm_lab_set( array( 'queue' => array( 'search-found' ) ) );
		$answer = $this->client()->send(
			self::TOKEN,
			'a@example.com',
			array(
				'email' => 'a@example.com',
				'name'  => 'A',
			),
			'keep'
		);
		$this->assertSame( 'matched', $answer['outcome'] );
		$this->assertSame( '77', $answer['crm_id'] );
		$this->assertSame( 0, $answer['crm_new'] );
		$this->assertSame( array( 'GET' ), array_column( $this->urls, 0 ) );
	}

	public function test_found_and_update_patches_without_emails_or_phones(): void {
		perfcrm_lab_set( array( 'queue' => array( 'search-found' ) ) );
		$answer = $this->client()->send(
			self::TOKEN,
			'a@example.com',
			array(
				'email'       => 'a@example.com',
				'name'        => 'Ada',
				'phone'       => '555',
				'lab_varchar' => 'v',
			),
			'update'
		);
		$this->assertSame( 'sent', $answer['outcome'] );
		$this->assertSame( '77', $answer['crm_id'] );
		$this->assertSame( 0, $answer['crm_new'] );
		$this->assertSame( array( 'GET', 'PATCH' ), array_column( $this->urls, 0 ) );
		$patch = perfcrm_lab_requests()[1];
		$this->assertSame( '/api/v2/persons/77', $patch['path'] );
		$this->assertSame( array( 'name', 'custom_fields' ), array_keys( $patch['body'] ) );
	}

	public function test_found_and_update_with_nothing_to_send_makes_no_patch(): void {
		perfcrm_lab_set( array( 'queue' => array( 'search-found' ) ) );
		$answer = $this->client()->send(
			self::TOKEN,
			'a@example.com',
			array(
				'email' => 'a@example.com',
				'phone' => '555',
			),
			'update'
		);
		$this->assertSame( 'sent', $answer['outcome'] );
		$this->assertSame( 0, $answer['crm_new'] );
		$this->assertSame( '77', $answer['crm_id'] );
		$this->assertSame( array( 'GET' ), array_column( $this->urls, 0 ) );
	}

	/**
	 * The body of the second request, for one set of values.
	 *
	 * @param array<string, string> $props    Values.
	 * @param string                $existing The mapping's rule.
	 * @param string                $first    The search's lab answer.
	 * @return array<string, mixed>
	 */
	private function second_body( array $props, string $existing, string $first ): array {
		perfcrm_lab_reset();
		perfcrm_lab_set( array( 'queue' => array( $first ) ) );
		$this->client()->send( self::TOKEN, 'a@example.com', array_merge( array( 'email' => 'a@example.com' ), $props ), $existing );
		return perfcrm_lab_requests()[1]['body'] ?? array();
	}

	public function test_the_name_rule(): void {
		$body = $this->second_body( array( 'first_name' => 'Ada' ), 'keep', 'search-none' );
		$this->assertSame( 'Ada', $body['name'] );
		$this->assertEquals( new \stdClass(), (object) $body['custom_fields'], 'Neither part is sent.' );

		$body = $this->second_body( array( 'last_name' => 'Lovelace' ), 'keep', 'search-none' );
		$this->assertSame( 'Lovelace', $body['name'] );

		$body = $this->second_body(
			array(
				'first_name' => 'Ada',
				'last_name'  => 'Lovelace',
			),
			'keep',
			'search-none'
		);
		$this->assertSame( 'Ada Lovelace', $body['name'] );

		$body = $this->second_body(
			array(
				'name'       => 'Full',
				'first_name' => 'Ada',
			),
			'keep',
			'search-none'
		);
		$this->assertSame( 'Full', $body['name'] );

		$body = $this->second_body(
			array(
				'first_name' => '',
				'last_name'  => '',
			),
			'keep',
			'search-none'
		);
		$this->assertSame( 'a@example.com', $body['name'], 'Both empty: the email address on a create.' );

		$body = $this->second_body(
			array(
				'first_name'  => '',
				'lab_varchar' => 'v',
			),
			'update',
			'search-found'
		);
		$this->assertArrayNotHasKey( 'name', $body, 'No name on an update.' );
	}

	/**
	 * Lab answers in order, the existing rule, the outcome and the code.
	 *
	 * @return array<string, array{array<int, string>, string, string, int}>
	 */
	public function table(): array {
		return array(
			'search 400'     => array( array( '400' ), 'keep', 'rejected', 400 ),
			'search 401'     => array( array( '401' ), 'keep', 'token', 401 ),
			'search 402'     => array( array( '402' ), 'keep', 'account', 402 ),
			'search 403'     => array( array( '403' ), 'keep', 'slow', 403 ),
			'search 404'     => array( array( '404' ), 'keep', 'rejected', 404 ),
			'search 429'     => array( array( '429' ), 'keep', 'pause', 429 ),
			'search 500'     => array( array( '500' ), 'keep', 'temporary', 500 ),
			'search timeout' => array( array( 'timeout' ), 'keep', 'temporary', 0 ),
			'create 400'     => array( array( 'search-none', '400' ), 'keep', 'rejected', 400 ),
			'create 402'     => array( array( 'search-none', '402' ), 'keep', 'account', 402 ),
			'create 404'     => array( array( 'search-none', '404' ), 'keep', 'rejected', 404 ),
			'create 500'     => array( array( 'search-none', '500' ), 'keep', 'temporary', 500 ),
			'create timeout' => array( array( 'search-none', 'timeout' ), 'keep', 'temporary', 0 ),
			'update 400'     => array( array( 'search-found', '400' ), 'update', 'rejected', 400 ),
			'update 403'     => array( array( 'search-found', '403' ), 'update', 'slow', 403 ),
			'update 404'     => array( array( 'search-found', '404' ), 'update', 'temporary', 404 ),
			'update 429'     => array( array( 'search-found', '429' ), 'update', 'pause', 429 ),
			'update 200'     => array( array( 'search-found', 'update-200' ), 'update', 'sent', 200 ),
		);
	}

	/**
	 * Run with the rows of table().
	 *
	 * @dataProvider table
	 * @param array<int, string> $queue    Lab answers.
	 * @param string             $existing The mapping's rule.
	 * @param string             $outcome  Expected outcome.
	 * @param int                $code     Expected code.
	 */
	public function test_each_table_line( array $queue, string $existing, string $outcome, int $code ): void {
		perfcrm_lab_set( array( 'queue' => $queue ) );
		$props  = array(
			'email'       => 'a@example.com',
			'name'        => 'A',
			'lab_varchar' => 'v',
		);
		$answer = $this->client()->send( self::TOKEN, 'a@example.com', $props, $existing );
		$this->assertSame( $outcome, $answer['outcome'] );
		$this->assertSame( $code, $answer['code'] );
	}

	public function test_a_refusal_carries_the_error_text_cut_to_500(): void {
		perfcrm_lab_set( array( 'queue' => array( '400' ) ) );
		$answer = $this->client()->send( self::TOKEN, 'a@example.com', array( 'email' => 'a@example.com' ), 'keep' );
		$this->assertSame( 'Bad request: a field value is not valid', $answer['message'] );
	}

	public function test_a_long_refusal_is_cut(): void {
		$this->always( 422, (string) wp_json_encode( array( 'error' => str_repeat( 'é', 900 ) ) ) );
		$answer = $this->client()->send( self::TOKEN, 'a@example.com', array( 'email' => 'a@example.com' ), 'keep' );
		$this->assertSame( 'rejected', $answer['outcome'] );
		$this->assertSame( 500, mb_strlen( $answer['message'] ) );
	}

	/**
	 * The rows.
	 *
	 * @return array<string, array{int, string}>
	 */
	public function other_codes(): array {
		return array(
			'301' => array( 301, 'temporary' ),
			'502' => array( 502, 'temporary' ),
			'418' => array( 418, 'rejected' ),
			'204' => array( 204, 'temporary' ),
		);
	}

	/**
	 * Run with the rows of other_codes().
	 *
	 * @dataProvider other_codes
	 * @param int    $code    HTTP status.
	 * @param string $outcome Expected outcome.
	 */
	public function test_answers_in_neither_table( int $code, string $outcome ): void {
		$this->always( $code, '' );
		$answer = $this->client()->send( self::TOKEN, 'a@example.com', array( 'email' => 'a@example.com' ), 'keep' );
		$this->assertSame( $outcome, $answer['outcome'] );
	}

	public function test_a_create_without_an_id_is_temporary(): void {
		add_filter(
			'pre_http_request',
			static function ( $pre, $args ) {
				return self::canned( 200, 'POST' === $args['method'] ? '{"success":true,"data":{}}' : '{"data":{"items":[]}}' );
			},
			20,
			2
		);
		$answer = $this->client()->send( self::TOKEN, 'a@example.com', array( 'email' => 'a@example.com' ), 'keep' );
		$this->assertSame( 'temporary', $answer['outcome'] );
	}

	public function test_the_token_is_in_no_url_or_log_line(): void {
		$this->client()->fetch_fields( self::TOKEN, array() );
		perfcrm_lab_set( array( 'queue' => array( '401' ) ) );
		$this->client()->send( self::TOKEN, 'a@example.com', array( 'email' => 'a@example.com' ), 'keep' );

		foreach ( $this->urls as $request ) {
			$this->assertStringNotContainsString( self::TOKEN, $request[1] );
		}
		$this->assertStringNotContainsString( self::TOKEN, (string) wp_json_encode( perfcrm_lab_requests() ) );
	}
}
