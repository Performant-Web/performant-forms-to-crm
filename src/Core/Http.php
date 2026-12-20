<?php
/**
 * Safe HTTP for every CRM call (CORE C7).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Core;

use WP_Error;

/**
 * One call, one log line: host, status, milliseconds. Never the token, the query or the body.
 */
final class Http {

	const TIMEOUT       = 10;
	const RESPONSE_SIZE = 2097152;

	/**
	 * Make a request.
	 *
	 * @param string               $method HTTP method.
	 * @param string               $url    Full URL.
	 * @param array<string, mixed> $args   `wp_safe_remote_request()` arguments; `retries` is ours (default 0).
	 * @return array{code:int, body:string, headers:array<mixed>}|WP_Error
	 */
	public static function request( string $method, string $url, array $args = array() ) {
		$retries = max( 0, (int) ( $args['retries'] ?? 0 ) );
		unset( $args['retries'] );
		$args = array_merge(
			array(
				'timeout'             => self::TIMEOUT,
				'limit_response_size' => self::RESPONSE_SIZE,
				'redirection'         => 0,
			),
			$args,
			array( 'method' => $method )
		);

		$attempt = 0;
		do {
			$start    = microtime( true );
			$response = wp_safe_remote_request( $url, $args );
			$ms       = (int) round( ( microtime( true ) - $start ) * 1000 );
			$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );

			Events::record(
				'http',
				array(
					'host'   => (string) wp_parse_url( $url, PHP_URL_HOST ),
					'status' => $code,
					'ms'     => $ms,
				)
			);
			++$attempt;
		} while ( $attempt <= $retries && ( 0 === $code || $code >= 500 ) );

		if ( is_wp_error( $response ) ) {
			return $response;
		}
		return array(
			'code'    => $code,
			'body'    => (string) wp_remote_retrieve_body( $response ),
			'headers' => (array) wp_remote_retrieve_headers( $response ),
		);
	}
}
