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
				if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
					wp_add_privacy_policy_content( self::POLICY_NAME, (string) call_user_func( $declaration['policy'] ) );
				}
			}
		);
	}
}
