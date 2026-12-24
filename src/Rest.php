<?php
/**
 * The REST routes (CORE C4, SPEC §11).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm;

use Performant\FormsToCrm\Core\Clock;
use Performant\FormsToCrm\Core\Jobs;
use Performant\FormsToCrm\Jobs\CleanupJob;
use Performant\FormsToCrm\Jobs\SendJob;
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
						'company'        => array(
							'type'    => 'string',
							'default' => '',
						),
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
		register_rest_route(
			self::NAMESPACE,
			'/status',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => static fn(): WP_REST_Response => new WP_REST_Response( Status::data(), 200 ),
				'permission_callback' => array( self::class, 'allowed' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/send',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'send' ),
				'permission_callback' => array( self::class, 'allowed' ),
			)
		);
		foreach ( array( 'resend', 'delete' ) as $action ) {
			register_rest_route(
				self::NAMESPACE,
				'/entries/' . $action,
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( self::class, $action . '_entries' ),
					'permission_callback' => array( self::class, 'allowed' ),
				)
			);
		}
		register_rest_route(
			self::NAMESPACE,
			'/settings',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'save_settings' ),
				'permission_callback' => array( self::class, 'allowed' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/mappings',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'save_mapping' ),
				'permission_callback' => array( self::class, 'allowed' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/mappings/(?P<source>[a-z0-9_-]+)/(?P<form_id>\d+)',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( self::class, 'delete_mapping' ),
				'permission_callback' => array( self::class, 'allowed' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/forms/(?P<source>[a-z0-9_-]+)/(?P<form_id>\d+)/fields',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'form_fields' ),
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
			true === $request->get_param( 'confirm_switch' ),
			(string) $request->get_param( 'company' )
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

	/**
	 * `POST /send`: one batch of due entries in this request, under the job's lock ("Send now", F4).
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function send() {
		if ( ! Connection::is_connected() ) {
			return new WP_Error( 'perfcrm_not_connected', __( 'No CRM is connected.', 'performant-forms-to-crm' ), array( 'status' => 409 ) );
		}
		if ( null !== SendJob::paused_until() ) {
			return new WP_Error( 'perfcrm_paused', __( 'Sending is paused because the CRM asked us to slow down. It resumes by itself.', 'performant-forms-to-crm' ), array( 'status' => 409 ) );
		}
		SendJob::reset_tried();
		$next  = Jobs::run_now( SendJob::NAME, 0 );
		$tried = SendJob::tried();
		if ( null === $tried ) {
			return new WP_REST_Response(
				array(
					'tried'   => 0,
					'message' => __( 'A run is already in progress', 'performant-forms-to-crm' ),
				),
				200
			);
		}
		return new WP_REST_Response(
			array(
				'tried'    => $tried,
				/* translators: %d: number of entries. */
				'message'  => sprintf( _n( '%d entry tried.', '%d entries tried.', $tried, 'performant-forms-to-crm' ), $tried ),
				'next_run' => null === $next ? null : Clock::mysql( $next ),
			),
			200
		);
	}

	/**
	 * `POST /entries/resend` (F5): `ids` (1 to 50), or `failed: true` for every failed row.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function resend_entries( WP_REST_Request $request ) {
		if ( null === Connection::get() ) {
			return new WP_Error( 'perfcrm_not_connected', __( 'No CRM is connected.', 'performant-forms-to-crm' ), array( 'status' => 409 ) );
		}
		$ids = self::ids( $request );
		if ( is_wp_error( $ids ) ) {
			return $ids;
		}
		$result = null === $ids ? Entries::resend_failed() : Entries::resend( $ids );
		if ( null !== $ids && array() === $result['resent'] ) {
			return new WP_Error( 'perfcrm_nothing_to_resend', __( 'None of these entries can be sent again: they were sent or skipped, or no longer exist.', 'performant-forms-to-crm' ), array( 'status' => 400 ) );
		}
		$count = count( $result['resent'] );
		/* translators: %d: number of entries. */
		$result['message'] = sprintf( _n( '%d entry will be sent again.', '%d entries will be sent again.', $count, 'performant-forms-to-crm' ), $count );
		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * `POST /entries/delete` (F5): `ids` (1 to 50), or `failed: true` for every failed row. Allowed while not connected.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_entries( WP_REST_Request $request ) {
		$ids = self::ids( $request );
		if ( is_wp_error( $ids ) ) {
			return $ids;
		}
		$deleted = null === $ids ? Entries::delete_failed() : Entries::delete( $ids );
		return new WP_REST_Response(
			array(
				'deleted' => $deleted,
				/* translators: %d: number of entries. */
				'message' => sprintf( _n( '%d entry deleted.', '%d entries deleted.', $deleted, 'performant-forms-to-crm' ), $deleted ),
			),
			200
		);
	}

	/**
	 * The entry ids of a request: null for `failed: true`, else 1 to 50 positive integers.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return int[]|null|WP_Error
	 */
	private static function ids( WP_REST_Request $request ) {
		if ( true === $request->get_param( 'failed' ) ) {
			return null;
		}
		$ids  = $request->get_param( 'ids' );
		$good = is_array( $ids ) && array() !== $ids && count( $ids ) <= 50;
		foreach ( $good ? $ids : array() as $id ) {
			$good = $good && ( is_int( $id ) || ( is_string( $id ) && ctype_digit( $id ) ) ) && (int) $id > 0;
		}
		if ( ! $good ) {
			return new WP_Error( 'perfcrm_bad_ids', __( 'Choose between 1 and 50 entries.', 'performant-forms-to-crm' ), array( 'status' => 400 ) );
		}
		return array_map( 'intval', $ids );
	}

	/**
	 * `POST /mappings`.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_mapping( WP_REST_Request $request ) {
		$result = Mappings::save( (array) $request->get_json_params() + (array) $request->get_body_params() + $request->get_params() );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * `DELETE /mappings/<source>/<form_id>`.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_mapping( WP_REST_Request $request ) {
		if ( ! Mappings::delete( (string) $request['source'], (int) $request['form_id'] ) ) {
			return new WP_Error( 'perfcrm_not_found', __( 'There is no mapping for that form.', 'performant-forms-to-crm' ), array( 'status' => 404 ) );
		}
		return new WP_REST_Response( array( 'deleted' => true ), 200 );
	}

	/**
	 * `GET /forms/<source>/<form_id>/fields`.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function form_fields( WP_REST_Request $request ) {
		$fields = Mappings::form_fields( (string) $request['source'], (int) $request['form_id'] );
		if ( null === $fields ) {
			return new WP_Error( 'perfcrm_not_found', __( 'That form was not found.', 'performant-forms-to-crm' ), array( 'status' => 404 ) );
		}
		return new WP_REST_Response( array( 'fields' => $fields ), 200 );
	}

	/**
	 * `POST /settings` (F6, F7): any of `retention_days` (7, 30, 90), `keep_data` (boolean), `dismiss_dropped` (true),
	 * `alert_on` (boolean), `alert_email` (an address, or empty for the site's admin address).
	 * Absent keys are left as they are; nothing is saved unless every key given is valid.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_settings( WP_REST_Request $request ) {
		$body  = (array) $request->get_json_params() + (array) $request->get_body_params();
		$field = self::invalid_setting( $body );
		if ( null !== $field ) {
			return new WP_Error(
				'perfcrm_invalid_setting',
				__( 'That setting is not valid.', 'performant-forms-to-crm' ),
				array(
					'status' => 400,
					'field'  => $field,
				)
			);
		}
		self::store_settings( $body );
		return new WP_REST_Response(
			array(
				'message'  => __( 'Settings saved.', 'performant-forms-to-crm' ),
				'settings' => array(
					'retention_days' => CleanupJob::retention_days(),
					'keep_data'      => (bool) get_option( Lifecycle::KEEP_OPTION, false ),
					'alert_on'       => Alert::is_on(),
					'alert_email'    => Alert::email(),
				),
			),
			200
		);
	}

	/**
	 * Saves the keys of a valid `POST /settings` body. Only the keys sent are touched.
	 *
	 * @param array<string, mixed> $body The validated body.
	 */
	private static function store_settings( array $body ): void {
		$settings = array_intersect_key( $body, array_flip( array( 'retention_days', 'alert_on' ) ) );
		if ( array_key_exists( 'alert_email', $body ) ) {
			$email                   = trim( (string) $body['alert_email'] );
			$settings['alert_email'] = '' === $email ? '' : sanitize_email( $email );
		}
		if ( array() !== $settings ) {
			update_option( Alert::SETTINGS, array_replace( (array) get_option( Alert::SETTINGS, array() ), $settings ), false );
		}
		if ( isset( $body['keep_data'] ) ) {
			update_option( Lifecycle::KEEP_OPTION, $body['keep_data'] ? '1' : '', false );
		}
		if ( isset( $body['dismiss_dropped'] ) ) {
			$state            = (array) get_option( Connection::STATE_OPTION, array() );
			$state['dropped'] = 0;
			update_option( Connection::STATE_OPTION, $state, false );
		}
	}

	/**
	 * The first key of a `POST /settings` body that is not valid, `''` when it has none we know, or null.
	 *
	 * @param array<string, mixed> $body The body.
	 */
	private static function invalid_setting( array $body ): ?string {
		$checks = array(
			'retention_days'  => static fn( $value ): bool => is_int( $value ) && in_array( $value, CleanupJob::CHOICES, true ),
			'keep_data'       => 'is_bool',
			'dismiss_dropped' => static fn( $value ): bool => true === $value,
			'alert_on'        => 'is_bool',
			'alert_email'     => static fn( $value ): bool => is_string( $value ) && ( '' === trim( $value ) || false !== is_email( trim( $value ) ) ),
		);
		foreach ( $checks as $key => $valid ) {
			if ( array_key_exists( $key, $body ) && ! $valid( $body[ $key ] ) ) {
				return $key;
			}
		}
		return array_intersect_key( $body, $checks ) ? null : '';
	}
}
