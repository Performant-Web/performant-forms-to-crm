<?php
/**
 * Test-only: Akismet answers offline (tests/e2e/conflicts.spec.ts). tests/ never ships (.distignore).
 *
 * Copied into mu-plugins by the spec and removed afterwards. Any call to Akismet's API gets a local
 * answer: a comment-check is spam when it names Akismet's test author, everything else is "valid".
 *
 * @package Performant\FormsToCrm
 */

add_filter( 'pre_option_wordpress_api_key', static fn() => 'perfcrmtest01' );

// Priority 20: after the CRM lab's filter (10), which answers every other host with an error and ignores what came before.
add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) {
		if ( false === strpos( (string) $url, 'akismet.com' ) ) {
			return $pre;
		}
		$body    = $args['body'] ?? '';
		$sent    = is_string( $body ) ? urldecode( $body ) : (string) wp_json_encode( $body );
		$is_spam = false !== strpos( (string) $url, 'comment-check' ) && false !== strpos( (string) $sent, 'akismet-guaranteed-spam' );
		return array(
			'headers'  => array(),
			'body'     => $is_spam ? 'true' : ( false !== strpos( (string) $url, 'comment-check' ) ? 'false' : 'valid' ),
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
		);
	},
	20,
	3
);
