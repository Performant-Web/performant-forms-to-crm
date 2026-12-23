<?php
/**
 * The alert email (SPEC F7).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm;

use Performant\FormsToCrm\Core\Clock;
use Performant\FormsToCrm\Core\Events;

/**
 * One email to the owner, when they switched it on, after a batch that left entries newly failed or the
 * connection newly broken; at most one a day. The email holds no address, value, CRM message or token.
 */
final class Alert {

	const SETTINGS = 'perfcrm_settings';
	const WAIT     = DAY_IN_SECONDS;

	/**
	 * Whether the owner switched the alert on.
	 */
	public static function is_on(): bool {
		return true === ( self::settings()['alert_on'] ?? false );
	}

	/**
	 * The address the owner typed; empty means the site's admin address.
	 */
	public static function email(): string {
		$email = self::settings()['alert_email'] ?? '';
		return is_string( $email ) ? $email : '';
	}

	/**
	 * Called by SendJob at the end of every batch.
	 *
	 * @param int  $newly_failed Entries this batch left `failed`.
	 * @param bool $newly_broken Whether the connection was connected when the batch began and broken when it ended.
	 */
	public static function after_batch( int $newly_failed, bool $newly_broken ): void {
		if ( ! self::is_on() || ( $newly_failed < 1 && ! $newly_broken ) || self::sent_recently() ) {
			return;
		}
		$kind = $newly_broken ? 'connection' : 'failed';
		$to   = '' !== self::email() ? self::email() : (string) get_option( 'admin_email' );
		if ( ! wp_mail( $to, self::subject( $newly_failed, $newly_broken ), self::body() ) ) {
			Events::failure( 'alert_failed', 'The alert email could not be sent.', array( 'kind' => $kind ) );
			return;
		}
		$state               = get_option( Connection::STATE_OPTION, array() );
		$state               = is_array( $state ) ? $state : array();
		$state['last_alert'] = Clock::mysql();
		update_option( Connection::STATE_OPTION, $state, false );
		Events::record( 'alert', array( 'kind' => $kind ) );
	}

	/**
	 * Whether an alert went out less than 24 hours ago.
	 */
	private static function sent_recently(): bool {
		$state = get_option( Connection::STATE_OPTION, array() );
		$last  = is_array( $state ) && is_string( $state['last_alert'] ?? null ) ? strtotime( $state['last_alert'] . ' UTC' ) : false;
		return false !== $last && Clock::now() - $last < self::WAIT;
	}

	/**
	 * The subject: the connection's when it broke, else the count of failed entries.
	 *
	 * @param int  $newly_failed Entries newly failed.
	 * @param bool $newly_broken Whether the connection newly broke.
	 */
	private static function subject( int $newly_failed, bool $newly_broken ): string {
		$site = wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
		if ( $newly_broken ) {
			$client = Connection::client( (string) Connection::crm() );
			$crm    = null === $client ? (string) Connection::crm() : $client->label();
			/* translators: 1: the site's name, 2: the CRM's name. */
			return sprintf( __( '[%1$s] Forms to CRM: the connection to %2$s needs attention', 'performant-forms-to-crm' ), $site, $crm );
		}
		/* translators: 1: the site's name, 2: number of entries. */
		return sprintf( _n( '[%1$s] Forms to CRM: %2$d entry was not delivered', '[%1$s] Forms to CRM: %2$d entries were not delivered', $newly_failed, 'performant-forms-to-crm' ), $site, $newly_failed );
	}

	/**
	 * The body: the status header's line, a blank line, the screen's address.
	 */
	private static function body(): string {
		return (string) Status::header()['text'] . "\n\n" . Status::screen_url() . "\n";
	}

	/**
	 * The `perfcrm_settings` option.
	 *
	 * @return array<string, mixed>
	 */
	private static function settings(): array {
		$settings = get_option( self::SETTINGS, array() );
		return is_array( $settings ) ? $settings : array();
	}
}
