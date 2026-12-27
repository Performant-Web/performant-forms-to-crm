<?php
/**
 * The status header and the counts behind it (SPEC F7).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm;

use Performant\FormsToCrm\Core\Clock;
use Performant\FormsToCrm\Core\Jobs;
use Performant\FormsToCrm\Jobs\CleanupJob;
use Performant\FormsToCrm\Jobs\SendJob;

/**
 * Picks the first matching line of F7's table. Milestone 1's lines, `dropped` and "forms need attention".
 */
final class Status {

	const SCREEN         = 'performant-forms-to-crm';
	const SCHEDULER_WAIT = 900;
	const DEFAULT_DAYS   = 30;

	/**
	 * The status header: `colour`, `text`, and optionally `link` (url, label) and `action` (label, route, method).
	 *
	 * @param array<string, int>|null $counts    Entries by status, when the caller already has them (the screen does: one query, not two).
	 * @param int|null                $attention attention_count(), when the caller already has it (the screen does, for diagnostics too).
	 * @return array<string, mixed>
	 */
	public static function header( ?array $counts = null, ?int $attention = null ): array {
		$installed = Lifecycle::ensure_installed();
		if ( is_wp_error( $installed ) ) {
			/* translators: %s: the database error. */
			return self::line( 'red', sprintf( __( 'The plugin\'s table could not be created: %s', 'performant-forms-to-crm' ), $installed->get_error_message() ) );
		}
		$connection = Connection::get();
		$counts     = $counts ?? Entries::count_by_status();
		$waiting    = ( $counts['queued'] ?? 0 ) + ( $counts['retry'] ?? 0 );
		if ( null === $connection ) {
			return self::not_connected( $counts, $waiting );
		}
		$crm = self::crm_label( (string) ( $connection['crm'] ?? '' ) );
		if ( 'broken' === ( $connection['state'] ?? '' ) ) {
			return self::broken( $crm, (string) ( $connection['reason'] ?? '' ), $waiting );
		}
		return self::connected( $crm, $counts, $waiting, $attention );
	}

	/**
	 * The Copy diagnostics block (F7, CORE C8).
	 *
	 * @param array<string, mixed>|null $header    The header, when the caller has it already.
	 * @param array<string, int>|null   $counts    Entries by status, when the caller has them already.
	 * @param int|null                  $attention attention_count(), when the caller has it already.
	 */
	public static function diagnostics( ?array $header = null, ?array $counts = null, ?int $attention = null ): string {
		return Diagnostics::text( $header, $counts, $attention );
	}

	/**
	 * Site Health → Info: our section, with the facts of the block that are not already there and not the log.
	 *
	 * @param array<string, mixed> $info Site Health's sections.
	 * @return array<string, mixed>
	 */
	public static function debug_information( array $info ): array {
		$fields = array();
		foreach ( Diagnostics::fields() as $label => $value ) {
			$fields[ sanitize_key( $label ) ] = array(
				'label'   => $label,
				'value'   => $value,
				'private' => false,
			);
		}
		$info['performant-forms-to-crm'] = array(
			'label'  => __( 'Performant Forms to CRM', 'performant-forms-to-crm' ),
			'fields' => $fields,
		);
		return $info;
	}

	/**
	 * `GET /status`: the header, the counts by status and the send job. No token, no email address.
	 *
	 * @return array<string, mixed>
	 */
	public static function data(): array {
		$next = Jobs::next_run( SendJob::NAME );
		return array(
			'header' => self::header(),
			'counts' => Entries::count_by_status(),
			'job'    => array(
				'running'  => Jobs::is_running( SendJob::NAME ),
				'next_run' => null === $next ? null : Clock::mysql( $next ),
			),
		);
	}

	/**
	 * The screen's address, optionally on a tab.
	 *
	 * @param string $tab The tab, or empty.
	 */
	public static function screen_url( string $tab = '' ): string {
		$args = array( 'page' => self::SCREEN ) + ( '' === $tab ? array() : array( 'tab' => $tab ) );
		return add_query_arg( $args, admin_url( 'tools.php' ) );
	}

	/**
	 * A UTC `Y-m-d H:i:s` time (or Unix time) in the site's date and time format.
	 *
	 * @param string|int $time The time.
	 */
	public static function local_time( $time ): string {
		$ts = is_int( $time ) ? $time : strtotime( $time . ' UTC' );
		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), false === $ts ? 0 : $ts );
	}

	/**
	 * The grey line, or F1's empty state.
	 *
	 * @param array<string, int> $counts  Rows by status.
	 * @param int                $waiting Entries waiting.
	 * @return array<string, mixed>
	 */
	private static function not_connected( array $counts, int $waiting ): array {
		$mapped = count( Mappings::all() );
		if ( 0 === $mapped && 0 === array_sum( $counts ) ) {
			return self::line( 'grey', __( 'Connect your CRM to start sending form entries. Nothing is stored or sent until you do.', 'performant-forms-to-crm' ) );
		}
		/* translators: 1: the entries waiting, e.g. "1 entry is waiting", 2: the forms mapped, e.g. "2 forms are mapped". */
		return self::line( 'grey', sprintf( __( 'No CRM is connected. %1$s and %2$s. Connect again to send them.', 'performant-forms-to-crm' ), self::waiting_text( $waiting ), sprintf( _n( '%d form is mapped', '%d forms are mapped', $mapped, 'performant-forms-to-crm' ), $mapped ) ) );
	}

	/**
	 * "1 entry is waiting" or "2 entries are waiting", with the count's own grammar and no full stop.
	 *
	 * @param int $waiting Entries waiting.
	 */
	private static function waiting_text( int $waiting ): string {
		/* translators: %d: number of entries. */
		return sprintf( _n( '%d entry is waiting', '%d entries are waiting', $waiting, 'performant-forms-to-crm' ), $waiting );
	}

	/**
	 * The red broken line.
	 *
	 * @param string $crm     The CRM's label.
	 * @param string $reason  `token`, `scope` or `account`.
	 * @param int    $waiting Entries waiting.
	 * @return array<string, mixed>
	 */
	private static function broken( string $crm, string $reason, int $waiting ): array {
		if ( 'scope' === $reason ) {
			$first = __( 'The HubSpot app is missing the permission crm.objects.contacts.write.', 'performant-forms-to-crm' );
		} elseif ( 'account' === $reason ) {
			$first = __( 'Pipedrive says this company account is not open.', 'performant-forms-to-crm' );
		} else {
			/* translators: %s: the CRM's name. */
			$first = sprintf( __( '%s rejected the saved token.', 'performant-forms-to-crm' ), $crm );
		}
		/* translators: 1: the entries waiting, e.g. "1 entry is waiting", 2: number of days. */
		$then = sprintf( __( '%1$s and will be sent when you connect again. They are kept for %2$d days.', 'performant-forms-to-crm' ), self::waiting_text( $waiting ), self::days() );
		$line = self::line( 'red', $first . ' ' . $then );

		$line['link'] = array(
			'url'   => self::screen_url( 'connection' ),
			'label' => __( 'Connection', 'performant-forms-to-crm' ),
		);
		return $line;
	}

	/**
	 * The lines that apply while connected, from red `failed` down to green.
	 *
	 * @param string             $crm       The CRM's label.
	 * @param array<string, int> $counts    Rows by status.
	 * @param int                $waiting   Entries waiting.
	 * @param int|null           $attention Forms needing attention, when the caller has it.
	 * @return array<string, mixed>
	 */
	private static function connected( string $crm, array $counts, int $waiting, ?int $attention ): array {
		$failed = $counts['failed'] ?? 0;
		if ( $failed > 0 ) {
			/* translators: %d: number of entries. */
			$line           = self::line( 'red', sprintf( _n( '%d entry could not be delivered.', '%d entries could not be delivered.', $failed, 'performant-forms-to-crm' ), $failed ) );
			$line['link']   = array(
				'url'   => add_query_arg( 'status', 'failed', self::screen_url( 'entries' ) ),
				'label' => __( 'See them', 'performant-forms-to-crm' ),
			);
			$line['action'] = array(
				'label'  => __( 'Resend all failed', 'performant-forms-to-crm' ),
				'route'  => '/entries/resend',
				'method' => 'POST',
				'body'   => array( 'failed' => true ),
			);
			return $line;
		}
		$dropped = (int) ( self::state()['dropped'] ?? 0 );
		if ( $dropped > 0 ) {
			return self::dropped( $dropped );
		}
		$paused = SendJob::paused_until();
		if ( null !== $paused ) {
			/* translators: 1: the CRM's name, 2: a time, 3: the entries waiting, e.g. "2 entries are waiting". */
			return self::line( 'amber', sprintf( __( '%1$s asked us to slow down. Sending resumes at %2$s. %3$s.', 'performant-forms-to-crm' ), $crm, self::local_time( $paused ), self::waiting_text( $waiting ) ) );
		}
		$stuck = self::scheduler_stuck( $waiting );
		if ( null !== $stuck ) {
			return $stuck;
		}
		$retry = $counts['retry'] ?? 0;
		if ( $retry > 0 ) {
			/* translators: 1: number of entries, 2: a time. */
			return self::line( 'amber', sprintf( _n( '%1$d entry will be tried again; the next at %2$s.', '%1$d entries will be tried again; the next at %2$s.', $retry, 'performant-forms-to-crm' ), $retry, self::local_time( (string) Entries::earliest_retry() ) ) );
		}
		$attention = $attention ?? self::attention_count();
		if ( $attention > 0 ) {
			/* translators: %d: number of forms. */
			$line         = self::line( 'amber', sprintf( _n( '%d form needs attention.', '%d forms need attention.', $attention, 'performant-forms-to-crm' ), $attention ) );
			$line['link'] = array(
				'url'   => self::screen_url( 'forms' ),
				'label' => __( 'Forms', 'performant-forms-to-crm' ),
			);
			return $line;
		}
		if ( ! self::any_mapping_on() ) {
			/* translators: %s: the CRM's name. */
			return self::line( 'amber', sprintf( __( 'Connected to %s. Map a form to start sending.', 'performant-forms-to-crm' ), $crm ) );
		}
		return self::green( $crm );
	}

	/**
	 * The red line for entries deleted before they were delivered, with Dismiss.
	 *
	 * @param int $dropped How many.
	 * @return array<string, mixed>
	 */
	private static function dropped( int $dropped ): array {
		/* translators: 1: number of entries, 2: number of days. */
		$text           = sprintf( _n( '%1$d undelivered entry was deleted, at the 10,000-entry limit or after %2$d days.', '%1$d undelivered entries were deleted, at the 10,000-entry limit or after %2$d days.', $dropped, 'performant-forms-to-crm' ), $dropped, CleanupJob::retention_days() );
		$line           = self::line( 'red', $text );
		$line['action'] = array(
			'label'  => __( 'Dismiss', 'performant-forms-to-crm' ),
			'route'  => '/settings',
			'method' => 'POST',
			'body'   => array( 'dismiss_dropped' => true ),
		);
		return $line;
	}

	/**
	 * How many mappings, On or Off, have something that needs attention.
	 */
	public static function attention_count(): int {
		$count = 0;
		foreach ( Mappings::all() as $mapping ) {
			$count += array() === Mappings::attention( $mapping ) ? 0 : 1;
		}
		return $count;
	}

	/**
	 * The amber scheduler line, or null when the scheduler has run or no due entry has waited 15 minutes.
	 *
	 * @param int $waiting Entries waiting.
	 * @return array<string, mixed>|null
	 */
	private static function scheduler_stuck( int $waiting ): ?array {
		if ( 0 === $waiting ) {
			return null;
		}
		$cutoff   = Clock::mysql( Clock::now() - self::SCHEDULER_WAIT );
		$last_run = (string) ( self::state()['last_run'] ?? '' );
		if ( ( '' !== $last_run && $last_run > $cutoff ) || array() === Entries::due( $cutoff, 1 ) ) {
			return null;
		}
		$line = self::line(
			'amber',
			/* translators: %s: the entries waiting, e.g. "1 entry is waiting". */
			sprintf( __( '%s, but the site\'s scheduler has not run. Press Send now, and check that WP-Cron works on this site.', 'performant-forms-to-crm' ), self::waiting_text( $waiting ) )
		);

		$line['action'] = array(
			'label'  => __( 'Send now', 'performant-forms-to-crm' ),
			'route'  => '/send',
			'method' => 'POST',
		);
		return $line;
	}

	/**
	 * The green line.
	 *
	 * @param string $crm The CRM's label.
	 * @return array<string, mixed>
	 */
	private static function green( string $crm ): array {
		$days = self::days();
		$sent = Entries::count_sent_since( Clock::mysql( Clock::now() - $days * DAY_IN_SECONDS ) );
		/* translators: 1: the CRM's name, 2: number of entries sent, 3: number of days. */
		$text = sprintf( _n( 'Connected to %1$s. %2$d entry sent in the last %3$d days.', 'Connected to %1$s. %2$d entries sent in the last %3$d days.', $sent, 'performant-forms-to-crm' ), $crm, $sent, $days );
		$last = (string) ( self::state()['last_success'] ?? '' );
		if ( '' !== $last ) {
			/* translators: %s: a time. */
			$text .= ' ' . sprintf( __( 'Last sent %s.', 'performant-forms-to-crm' ), self::local_time( $last ) );
		}
		return self::line( 'green', $text );
	}

	/**
	 * Whether any mapping is switched on.
	 */
	private static function any_mapping_on(): bool {
		foreach ( Mappings::all() as $mapping ) {
			if ( ! empty( $mapping['on'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The CRM's label for its name.
	 *
	 * @param string $crm The CRM's name.
	 */
	private static function crm_label( string $crm ): string {
		$client = Connection::client( $crm );
		return null === $client ? $crm : $client->label();
	}

	/**
	 * `perfcrm_settings.retention_days`, default 30.
	 */
	private static function days(): int {
		$settings = get_option( 'perfcrm_settings', array() );
		$days     = is_array( $settings ) ? (int) ( $settings['retention_days'] ?? 0 ) : 0;
		return $days > 0 ? $days : self::DEFAULT_DAYS;
	}

	/**
	 * The `perfcrm_state` option.
	 *
	 * @return array<string, mixed>
	 */
	private static function state(): array {
		$state = get_option( Connection::STATE_OPTION, array() );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * One line.
	 *
	 * @param string $colour red, amber, green or grey.
	 * @param string $text   The text.
	 * @return array<string, mixed>
	 */
	private static function line( string $colour, string $text ): array {
		return array(
			'colour' => $colour,
			'text'   => $text,
		);
	}
}
