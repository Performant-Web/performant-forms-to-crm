<?php
/**
 * The REST routes (CORE C4, SPEC §11).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Routes under `performant-crm/v1`. Every one needs the capability (filter `perfcrm_capability`) and,
 * through WordPress's cookie authentication, the `wp_rest` nonce. Errors keep WordPress's REST shape.
 */
final class Rest {

	const NAMESPACE = 'performant-crm/v1';

	/**
	 * Hook the routes.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Register the routes.
	 */
	public static function routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/connection',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( self::class, 'connect' ),
					'permission_callback' => array( self::class, 'allowed' ),
					'args'                => array(
						'crm'            => array( 'type' => 'string' ),
						'token'          => array( 'type' => 'string' ),
						'confirm_switch' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( self::class, 'disconnect' ),
					'permission_callback' => array( self::class, 'allowed' ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/fields/refresh',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'refresh_fields' ),
				'permission_callback' => array( self::class, 'allowed' ),
			)
		);
	}

	/**
	 * Whether the current user may use the routes.
	 */
	public static function allowed(): bool {
		return current_user_can( (string) apply_filters( 'perfcrm_capability', 'manage_options' ) );
	}

	/**
	 * `POST /connection`.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function connect( WP_REST_Request $request ) {
		$result = Connection::connect(
			(string) $request->get_param( 'crm' ),
			(string) $request->get_param( 'token' ),
			true === $request->get_param( 'confirm_switch' )
		);
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * `DELETE /connection`.
	 */
	public static function disconnect(): WP_REST_Response {
		return new WP_REST_Response( Connection::disconnect(), 200 );
	}

	/**
	 * `POST /fields/refresh`.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function refresh_fields() {
		$result = Connection::refresh_fields();
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}
}
