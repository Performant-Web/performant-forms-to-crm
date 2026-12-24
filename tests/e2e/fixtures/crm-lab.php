<?php
/**
 * The dev-only CRM lab (SPEC §12). tests/ never ships (.distignore).
 *
 * Playwright specs copy this file into wp-content/mu-plugins and remove it afterwards;
 * tests/phpunit/bootstrap.php requires it. It answers HubSpot's calls from recorded files in
 * crm-lab/hubspot/, lets no other host through, logs every request (never header values),
 * can make wp_mail fail and can move the product's clock. It answers Pipedrive's calls for
 * acme.pipedrive.com from crm-lab/pipedrive/ and answers any other *.pipedrive.com host 404.
 *
 * Control file wp-content/perfcrm-lab.json, read on each request:
 * `queue` (answer names, one consumed per HubSpot call), `mail_fails` (bool), `clock_offset` (seconds).
 *
 * @package Performant\FormsToCrm
 */

/**
 * Path of the control file.
 *
 * @return string
 */
function perfcrm_lab_control_path(): string {
	return WP_CONTENT_DIR . '/perfcrm-lab.json';
}

/**
 * Path of the request log.
 *
 * @return string
 */
function perfcrm_lab_log_path(): string {
	return WP_CONTENT_DIR . '/perfcrm-lab-requests.jsonl';
}

/**
 * The control file's settings, with defaults.
 *
 * @return array
 */
function perfcrm_lab_read(): array {
	$path = perfcrm_lab_control_path();
	$data = is_readable( $path ) ? json_decode( (string) file_get_contents( $path ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local test file.
	$data = is_array( $data ) ? $data : array();
	return array_merge(
		array(
			'queue'        => array(),
			'mail_fails'   => false,
			'clock_offset' => 0,
		),
		$data
	);
}

/**
 * Replace the control file's settings (PHPUnit's helper) and apply the clock at once.
 *
 * @param array $settings Any of `queue`, `mail_fails`, `clock_offset`.
 */
function perfcrm_lab_set( array $settings ): void {
	perfcrm_lab_write( array_merge( perfcrm_lab_read(), $settings ) );
	perfcrm_lab_apply_clock();
}

/**
 * Write the control file.
 *
 * @param array $settings Settings.
 */
function perfcrm_lab_write( array $settings ): void {
	file_put_contents( perfcrm_lab_control_path(), wp_json_encode( $settings ), LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a test-only file.
}

/**
 * Every request logged so far.
 *
 * @return array[]
 */
function perfcrm_lab_requests(): array {
	$path = perfcrm_lab_log_path();
	if ( ! is_readable( $path ) ) {
		return array();
	}
	$lines = file( $path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
	return array_map(
		static function ( $line ) {
			return json_decode( $line, true );
		},
		false === $lines ? array() : $lines
	);
}

/**
 * Forget the settings and the log, and put the clock back.
 */
function perfcrm_lab_reset(): void {
	foreach ( array( perfcrm_lab_control_path(), perfcrm_lab_log_path() ) as $path ) {
		if ( file_exists( $path ) ) {
			unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- test-only files.
		}
	}
	perfcrm_lab_apply_clock();
}

/**
 * Give the product's clock the control file's offset, when the clock exists.
 */
function perfcrm_lab_apply_clock(): void {
	if ( class_exists( 'Performant\\FormsToCrm\\Core\\Clock' ) ) {
		Performant\FormsToCrm\Core\Clock::set_offset( (int) perfcrm_lab_read()['clock_offset'] );
	}
}

/**
 * The answer name for a call: the next queued one (the queue is shared by both CRMs), or the default.
 *
 * @param string $default The route's answer when the queue is empty.
 * @return string
 */
function perfcrm_lab_next_name( string $default ): string {
	$settings = perfcrm_lab_read();
	if ( empty( $settings['queue'] ) ) {
		return $default;
	}
	$name = (string) array_shift( $settings['queue'] );
	perfcrm_lab_write( $settings );
	return preg_replace( '/[^a-z0-9-]/', '', $name );
}

/**
 * HubSpot's default answer for a route.
 *
 * @param string $method HTTP method.
 * @param string $path   URL path.
 * @return string
 */
function perfcrm_lab_hubspot_default( string $method, string $path ): string {
	$path = rtrim( $path, '/' );
	if ( 'GET' === $method && '/crm/v3/properties/contacts' === $path ) {
		return 'properties-200';
	}
	if ( 'POST' === $method && '/crm/v3/objects/contacts' === $path ) {
		return 'create-201';
	}
	if ( 'POST' === $method && '/crm/v3/objects/contacts/batch/upsert' === $path ) {
		return 'upsert-200-created';
	}
	return '404';
}

/**
 * Pipedrive's default answer for a route (the v2 API; SPEC §12).
 *
 * @param string $method HTTP method.
 * @param string $path   URL path.
 * @param string $query  URL query string.
 * @return string
 */
function perfcrm_lab_pipedrive_default( string $method, string $path, string $query ): string {
	$path = rtrim( $path, '/' );
	parse_str( $query, $args );
	if ( 'GET' === $method && '/api/v2/personFields' === $path ) {
		return empty( $args['cursor'] ) ? 'person-fields-page1' : 'person-fields-page2';
	}
	if ( 'GET' === $method && '/api/v2/persons/search' === $path ) {
		return 'search-none';
	}
	if ( 'POST' === $method && '/api/v2/persons' === $path ) {
		return 'create-200';
	}
	if ( 'PATCH' === $method && 1 === preg_match( '#^/api/v2/persons/\d+$#', $path ) ) {
		return 'update-200';
	}
	return '404';
}

/**
 * Which folder and answer a call gets, or null for a host the lab refuses.
 *
 * A wrong company's address (`nope.pipedrive.com`) answers 404 and takes nothing from the queue.
 *
 * @param string $host   Host name, lower case.
 * @param string $method HTTP method.
 * @param string $path   URL path.
 * @param string $query  URL query string.
 * @return array{0: string, 1: string}|null
 */
function perfcrm_lab_route( string $host, string $method, string $path, string $query ): ?array {
	if ( 'api.hubapi.com' === $host ) {
		return array( 'hubspot', perfcrm_lab_next_name( perfcrm_lab_hubspot_default( $method, $path ) ) );
	}
	if ( 'acme.pipedrive.com' === $host ) {
		return array( 'pipedrive', perfcrm_lab_next_name( perfcrm_lab_pipedrive_default( $method, $path, $query ) ) );
	}
	if ( str_ends_with( $host, '.pipedrive.com' ) ) {
		return array( 'pipedrive', '404' );
	}
	return null;
}

/**
 * The file that holds an answer: `<name>.json`, else `<name>-derived.json` (SPEC §12).
 *
 * @param string $folder CRM folder under crm-lab/.
 * @param string $name   Answer name.
 * @return string
 */
function perfcrm_lab_answer_file( string $folder, string $name ): string {
	$dir = __DIR__ . '/crm-lab/' . $folder . '/';
	foreach ( array( $name . '.json', $name . '-derived.json' ) as $file ) {
		if ( is_readable( $dir . $file ) ) {
			return $dir . $file;
		}
	}
	return $dir . $name . '.json';
}

/**
 * A recorded answer in the shape pre_http_request wants.
 *
 * @param string $folder CRM folder under crm-lab/.
 * @param string $name   Answer name.
 * @return array|WP_Error
 */
function perfcrm_lab_response( string $folder, string $name ) {
	if ( 'timeout' === $name ) {
		return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
	}
	$file   = perfcrm_lab_answer_file( $folder, $name );
	$answer = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local fixture.
	if ( ! is_array( $answer ) ) {
		$answer = array(
			'code'    => 404,
			'headers' => array(),
			'body'    => array(
				'status'  => 'error',
				'message' => 'The CRM lab has no answer ' . $name,
			),
		);
	}
	$body = is_string( $answer['body'] ) ? $answer['body'] : wp_json_encode( $answer['body'] );
	return array(
		'headers'  => $answer['headers'],
		'body'     => $body,
		'response' => array(
			'code'    => (int) $answer['code'],
			'message' => get_status_header_desc( (int) $answer['code'] ),
		),
		'cookies'  => array(),
		'filename' => null,
	);
}

add_filter(
	'pre_http_request',
	static function ( $preempt, $args, $url ) {
		$host = strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) );
		$path = (string) wp_parse_url( (string) $url, PHP_URL_PATH );
		$line = array(
			'method'  => strtoupper( (string) ( $args['method'] ?? 'GET' ) ),
			'host'    => $host,
			'path'    => $path,
			'body'    => json_decode( (string) ( is_string( $args['body'] ?? null ) ? $args['body'] : '' ), true ),
			'headers' => array_keys( (array) ( $args['headers'] ?? array() ) ),
		);
		file_put_contents( perfcrm_lab_log_path(), wp_json_encode( $line ) . "\n", FILE_APPEND | LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a test-only log.
		$query = (string) wp_parse_url( (string) $url, PHP_URL_QUERY );
		$route = perfcrm_lab_route( $host, $line['method'], $path, $query );
		if ( null === $route ) {
			return new WP_Error( 'perfcrm_lab', 'The CRM lab allows no other host' );
		}
		return perfcrm_lab_response( $route[0], $route[1] );
	},
	10,
	3
);

add_filter(
	'pre_wp_mail',
	static function ( $short_circuit ) {
		return perfcrm_lab_read()['mail_fails'] ? false : $short_circuit;
	}
);

add_action( 'plugins_loaded', 'perfcrm_lab_apply_clock', 0 );
