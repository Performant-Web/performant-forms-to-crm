<?php
/**
 * Privacy tools registration (CORE C13).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Core;

/**
 * A thin wrapper over WordPress's privacy API: an exporter, an eraser and the privacy-policy text.
 */
final class Privacy {

	const POLICY_NAME = 'Performant Forms to CRM';

	/**
	 * The admin files that show WordPress's suggested privacy-policy text.
	 */
	const POLICY_SCREENS = array( 'privacy-policy-guide.php', 'options-privacy.php', 'privacy.php' );

	/**
	 * Register the exporter, the eraser and the policy text.
	 *
	 * @param string                                                                       $key         The tools' key.
	 * @param array{label: string, exporter: callable, eraser: callable, policy: callable} $declaration The declaration.
	 */
	public static function register( string $key, array $declaration ): void {
		add_filter(
			'wp_privacy_personal_data_exporters',
			static function ( $exporters ) use ( $key, $declaration ) {
				$exporters         = is_array( $exporters ) ? $exporters : array();
				$exporters[ $key ] = array(
					'exporter_friendly_name' => $declaration['label'],
					'callback'               => $declaration['exporter'],
				);
				return $exporters;
			}
		);
		add_filter(
			'wp_privacy_personal_data_erasers',
			static function ( $erasers ) use ( $key, $declaration ) {
				$erasers         = is_array( $erasers ) ? $erasers : array();
				$erasers[ $key ] = array(
					'eraser_friendly_name' => $declaration['label'],
					'callback'             => $declaration['eraser'],
				);
				return $erasers;
			}
		);
		add_action(
			'admin_init',
			static function () use ( $declaration ) {
				if ( self::policy_is_read() && function_exists( 'wp_add_privacy_policy_content' ) ) {
					wp_add_privacy_policy_content( self::POLICY_NAME, (string) call_user_func( $declaration['policy'] ) );
				}
			}
		);
	}

	/**
	 * Whether WordPress can read the policy text on this admin request: on the screens that show it, and on
	 * any screen once the site has a privacy-policy page (WordPress then compares the text on each load).
	 * Building it reads options that are not autoloaded, which no other admin screen should pay for.
	 */
	private static function policy_is_read(): bool {
		global $pagenow;
		return in_array( $pagenow, self::POLICY_SCREENS, true ) || 0 !== (int) get_option( 'wp_page_for_privacy_policy' );
	}
}
