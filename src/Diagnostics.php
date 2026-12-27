<?php
/**
 * The Copy diagnostics block and the Site Health section (SPEC F7, CORE C8).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm;

use Performant\FormsToCrm\Core\Clock;
use Performant\FormsToCrm\Core\Events;
use Performant\FormsToCrm\Core\Jobs;
use Performant\FormsToCrm\Jobs\CleanupJob;
use Performant\FormsToCrm\Jobs\SendJob;

/**
 * Builds the text. Nothing personal and no secret goes in: no token, no email address, no company address, and
 * no message text except our own. `Status::diagnostics()` and `Status::debug_information()` call it.
 */
final class Diagnostics {

	const OWN_TYPES = array( 'job', 'cleanup', 'http' );
	const DROPPED   = array( 'email', 'token', 'company', 'value' );

	/**
	 * The whole block, one `Label: value` per line.
	 *
	 * @param array<string, mixed>|null $header    The status header, when the caller already has it.
	 * @param array<string, int>|null   $counts    Entries by status, when the caller already has them.
	 * @param int|null                  $attention Forms needing attention, when the caller already has it.
	 */
	public static function text( ?array $header = null, ?array $counts = null, ?int $attention = null ): string {
		$lines = self::common();
		foreach ( self::fields( $counts, $attention ) as $label => $value ) {
			$lines[] = $label . ': ' . $value;
		}
		$lines[] = 'Log (last 20, newest first):';
		foreach ( Events::lines( 20 ) as $line ) {
			$lines[] = '  ' . self::log_line( $line );
		}
		$header  = $header ?? Status::header();
		$lines[] = $header['colour'] . ': ' . $header['text'];
		return implode( "\n", $lines );
	}

	/**
	 * Parts 2 to 6 as label => value.
	 *
	 * @param array<string, int>|null $counts    Entries by status, when the caller already has them.
	 * @param int|null                $attention Forms needing attention, when the caller already has it.
	 * @return array<string, string>
	 */
	public static function fields( ?array $counts = null, ?int $attention = null ): array {
		$connection = Connection::get();
		$state      = get_option( Connection::STATE_OPTION, array() );
		$state      = is_array( $state ) ? $state : array();
		$paused     = SendJob::paused_until();
		$next       = Jobs::next_run( SendJob::NAME );
		$crm        = null === $connection ? 'none' : (string) ( $connection['crm'] ?? '' );
		$client     = null === $connection ? null : Connection::client( $crm );

		return array(
			'CRM'                     => null === $client ? $crm : $client->label(),
			'Connection'              => self::connection( $connection ),
			'Entries'                 => self::entries( $counts ),
			'Mapped forms'            => self::mapped(),
			'Forms needing attention' => (string) ( $attention ?? Status::attention_count() ),
			'Retention'               => CleanupJob::retention_days() . ' days',
			'Keep settings on delete' => get_option( Lifecycle::KEEP_OPTION, false ) ? 'yes' : 'no',
			'Alert'                   => Alert::is_on() ? 'on' : 'off',
			'Alert address'           => '' === Alert::email() ? 'not set' : 'set',
			'Last response code'      => self::value( $state['last_code'] ?? '', 'none' ),
			'Last success'            => self::value( $state['last_success'] ?? '', 'never' ),
			'Paused until'            => null === $paused ? 'no' : Clock::mysql( $paused ),
			'Job last ran'            => self::value( $state['last_run'] ?? '', 'never' ),
			'Next run'                => null === $next ? 'none' : Clock::mysql( $next ),
		);
	}

	/**
	 * CORE C8's common lines.
	 *
	 * @return array<int, string>
	 */
	private static function common(): array {
		global $wpdb;
		$home  = wp_parse_url( home_url() );
		$theme = wp_get_theme();
		return array(
			'WordPress: ' . get_bloginfo( 'version' ),
			'PHP: ' . PHP_VERSION,
			'Database: ' . $wpdb->db_version(),
			'Web server: ' . ( isset( $_SERVER['SERVER_SOFTWARE'] ) && is_string( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : 'unknown' ),
			'Plugin version: ' . PERFCRM_VERSION,
			'Multisite: ' . ( is_multisite() ? 'yes' : 'no' ),
			'Home: ' . ( $home['scheme'] ?? '' ) . '://' . ( $home['host'] ?? '' ),
			'Theme: ' . $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
			'Active plugins: ' . self::active_plugins(),
			'Job runner: ' . ( function_exists( 'as_next_scheduled_action' ) ? 'Action Scheduler' : 'WP-Cron' ),
			'DISABLE_WP_CRON: ' . ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? 'yes' : 'no' ),
		);
	}

	/**
	 * Name and version of each active plugin, once each. On multisite the network-active ones are listed too,
	 * marked `(network)`: a support reader needs both lists.
	 */
	private static function active_plugins(): string {
		$files = array_fill_keys( (array) get_option( 'active_plugins', array() ), '' );
		if ( is_multisite() ) {
			foreach ( array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) as $file ) {
				$files[ $file ] = ' (network)';
			}
		}
		$plugins = array();
		foreach ( $files as $file => $marker ) {
			$data      = function_exists( 'get_plugin_data' ) && file_exists( WP_PLUGIN_DIR . '/' . $file ) ? get_plugin_data( WP_PLUGIN_DIR . '/' . $file, false, false ) : array();
			$plugins[] = trim( ( $data['Name'] ?? $file ) . ' ' . ( $data['Version'] ?? '' ) ) . $marker;
		}
		return implode( ', ', $plugins );
	}

	/**
	 * The connection line, never the company or the token.
	 *
	 * @param array<string, mixed>|null $connection The connection.
	 */
	private static function connection( ?array $connection ): string {
		if ( null === $connection ) {
			return 'none';
		}
		$text = 'broken' === ( $connection['state'] ?? '' ) ? 'broken (' . self::value( $connection['reason'] ?? '', 'unknown' ) . ')' : 'connected';
		return $text . ', connected_at ' . self::value( $connection['connected_at'] ?? '', 'unknown' );
	}

	/**
	 * Counts by status, or the table's error.
	 *
	 * @param array<string, int>|null $counts Entries by status, when the caller already has them.
	 */
	private static function entries( ?array $counts ): string {
		global $wpdb;
		$counts = $counts ?? Entries::count_by_status();
		// No rows reads the same as a missing table, so only then is the table checked (one query, not on every tab).
		if ( array() === $counts ) {
			$error = (string) $wpdb->last_error;
			if ( ! Entries::table_exists() ) {
				return 'table missing: ' . self::value( $error, 'no such table' );
			}
		}
		$parts = array();
		foreach ( array( 'queued', 'retry', 'failed', 'sent', 'skipped' ) as $status ) {
			$parts[] = $status . ' ' . ( $counts[ $status ] ?? 0 );
		}
		return implode( ', ', $parts );
	}

	/**
	 * Mappings On and Off per source.
	 */
	private static function mapped(): string {
		$by = array();
		foreach ( Mappings::all() as $mapping ) {
			$source = (string) ( $mapping['source'] ?? '' );
			$side   = empty( $mapping['on'] ) ? 'off' : 'on';

			$by[ $source ][ $side ] = ( $by[ $source ][ $side ] ?? 0 ) + 1;
		}
		$parts = array();
		foreach ( $by as $source => $n ) {
			$parts[] = $source . ' ' . ( $n['on'] ?? 0 ) . ' on' . ( ( $n['off'] ?? 0 ) > 0 ? ', ' . $n['off'] . ' off' : '' );
		}
		return array() === $parts ? 'none' : implode( '; ', $parts );
	}

	/**
	 * One log line: time, type, level, then the scalar context. Only our own types show their message.
	 *
	 * @param array<string, mixed> $line A stored line.
	 */
	private static function log_line( array $line ): string {
		$type  = (string) ( $line['type'] ?? '' );
		$parts = array( (string) ( $line['time'] ?? '' ), $type, (string) ( $line['level'] ?? '' ) );
		if ( '' !== (string) ( $line['message'] ?? '' ) ) {
			$parts[] = in_array( $type, self::OWN_TYPES, true ) ? (string) $line['message'] : '(message hidden)';
		}
		$context = is_array( $line['context'] ?? null ) ? $line['context'] : array();
		foreach ( $context as $key => $value ) {
			if ( is_scalar( $value ) && ! in_array( strtolower( (string) $key ), self::DROPPED, true ) ) {
				$parts[] = $key . '=' . $value;
			}
		}
		return (string) preg_replace( '/[a-z0-9-]+\.pipedrive\.com/i', '*.pipedrive.com', implode( ' ', $parts ) );
	}

	/**
	 * A scalar as text, or the fallback when empty.
	 *
	 * @param mixed  $value    The value.
	 * @param string $fallback Used when empty.
	 */
	private static function value( $value, string $fallback ): string {
		return is_scalar( $value ) && '' !== (string) $value ? (string) $value : $fallback;
	}
}
