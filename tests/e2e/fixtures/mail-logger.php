<?php
/**
 * Test-only mail logger (tests/e2e/accuracy.spec.ts).
 * tests/ never ships (.distignore).
 *
 * The spec copies this file into the tests site's wp-content/mu-plugins and removes it, and its log, afterwards.
 * It sends nothing: on `pre_wp_mail` it records the recipient, subject and body, one JSON object per line in
 * wp-content/perfcrm-mail.jsonl, and says the mail was sent.
 *
 * @package Performant\FormsToCrm
 */

add_filter(
	'pre_wp_mail',
	static function ( $preempt, $atts ) {
		$line = wp_json_encode(
			array(
				'to'      => $atts['to'] ?? '',
				'subject' => $atts['subject'] ?? '',
				'message' => $atts['message'] ?? '',
			)
		);
		file_put_contents( WP_CONTENT_DIR . '/perfcrm-mail.jsonl', $line . "\n", FILE_APPEND ); // phpcs:ignore WordPress.WP_SystemFunctions.file_system_operations_file_put_contents,WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- test-only log.
		return true;
	},
	10,
	2
);
