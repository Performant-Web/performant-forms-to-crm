<?php
/**
 * Safe HTTP tests.
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Tests;

use Performant\FormsToCrm\Core\Events;
use Performant\FormsToCrm\Core\Http;
use WP_Error;
use WP_UnitTestCase;

/**
 * Covers CORE C7.
 */
class HttpTest extends WP_UnitTestCase {

	/**
	 * Args seen by pre_http_request.
	 *
	 * @var array
	 */
	private $seen = array();

	public function tear_down() {
		remove_all_filters( 'pre_http_request' );
		delete_option( Events::OPTION );
		parent::tear_down();
	}

	private function answer( $answer ) {
		add_filter(
			'pre_http_request',
			function ( $pre, $args ) use ( $answer ) {
				$this->seen = $args;
				return $answer;
			},
			10,
			2
		);
	}

	public function test_logs_host_status_and_ms_only() {
		$this->answer(
			array(
				'response' => array( 'code' => 200 ),
				'body'     => 'ok',
				'headers'  => array(),
			)
		);
		$result = Http::request( 'GET', 'https://api.hubapi.com/crm/v3/properties/contacts?secret=x', array( 'headers' => array( 'Authorization' => 'Bearer abc123' ) ) );

		$this->assertSame( 200, $result['code'] );
		$this->assertSame( 'ok', $result['body'] );
		$lines = Events::lines();
		$this->assertCount( 1, $lines );
		$this->assertSame( array( 'host', 'status', 'ms' ), array_keys( $lines[0]['context'] ) );
		$this->assertSame( 'api.hubapi.com', $lines[0]['context']['host'] );
		$this->assertSame( 200, $lines[0]['context']['status'] );
		$log = serialize( get_option( Events::OPTION ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Test inspection.
		$this->assertStringNotContainsString( 'abc', $log );
		$this->assertStringNotContainsString( 'secret', $log );
	}

	public function test_defaults_are_ten_seconds_no_redirects_two_megabytes() {
		$this->answer(
			array(
				'response' => array( 'code' => 200 ),
				'body'     => '',
				'headers'  => array(),
			)
		);
		Http::request( 'POST', 'https://api.hubapi.com/x' );
		$this->assertSame( 10, $this->seen['timeout'] );
		$this->assertSame( 0, $this->seen['redirection'] );
		$this->assertSame( 2097152, $this->seen['limit_response_size'] );
		$this->assertSame( 'POST', $this->seen['method'] );
	}

	public function test_wp_error_logs_status_zero_and_is_returned() {
		$error = new WP_Error( 'http_request_failed', 'nope' );
		$this->answer( $error );
		$result = Http::request( 'GET', 'https://api.hubapi.com/x' );
		$this->assertSame( $error, $result );
		$this->assertSame( 0, Events::lines()[0]['context']['status'] );
	}
}
