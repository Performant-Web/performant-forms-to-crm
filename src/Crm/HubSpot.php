<?php
/**
 * HubSpot (SPEC F1, F4).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Crm;

use Performant\FormsToCrm\Core\Http;
use WP_Error;

/**
 * HubSpot's connect call and field list. The host is fixed: no filter or setting changes it (§9).
 */
final class HubSpot implements Client {

	const HOST       = 'api.hubapi.com';
	const PROPERTIES = 'https://api.hubapi.com/crm/v3/properties/contacts';
	const NAME       = 'hubspot';

	/**
	 * The CRM's name as the owner sees it.
	 */
	public function label(): string {
		return 'HubSpot';
	}

	/**
	 * Load the contact properties (F1 step 2).
	 *
	 * @param string               $token      The private app's access token.
	 * @param array<string, mixed> $connection Unused for HubSpot.
	 * @return array<int, array{key:string, label:string, builtin:bool}>|WP_Error
	 */
	public function fetch_fields( string $token, array $connection ): array|WP_Error {
		$response = Http::request(
			'GET',
			self::PROPERTIES,
			array( 'headers' => array( 'Authorization' => 'Bearer ' . $token ) )
		);
		if ( is_wp_error( $response ) ) {
			return $this->error( 0, $response->get_error_message() );
		}
		if ( 200 !== $response['code'] ) {
			return $this->error( $response['code'], (string) $response['code'] );
		}
		$body = json_decode( $response['body'], true );
		if ( ! is_array( $body ) || ! isset( $body['results'] ) || ! is_array( $body['results'] ) ) {
			return $this->error( 200, __( 'an unreadable answer', 'performant-forms-to-crm' ) );
		}
		return Fields::from_hubspot( $body['results'] );
	}

	/**
	 * F1's message for an answer other than 200.
	 *
	 * @param int    $code   The HTTP status, 0 when there was none.
	 * @param string $detail The code or error, for "Could not reach".
	 */
	private function error( int $code, string $detail ): WP_Error {
		switch ( $code ) {
			case 401:
				$message = __( 'HubSpot rejected this token. Copy it again from HubSpot; it may have been rotated or deleted.', 'performant-forms-to-crm' );
				break;
			case 403:
				$message = __( 'This HubSpot app is missing the permission crm.objects.contacts.write. Add it to the app, then connect again.', 'performant-forms-to-crm' );
				break;
			case 429:
				$message = __( 'HubSpot is limiting requests right now. Try again in a minute.', 'performant-forms-to-crm' );
				break;
			default:
				/* translators: %s: an HTTP status code or an error message. */
				$message = sprintf( __( 'Could not reach HubSpot: %s.', 'performant-forms-to-crm' ), rtrim( $detail, '.' ) );
		}
		return new WP_Error(
			'perfcrm_crm_error',
			$message,
			array(
				'status' => 502,
				'code'   => $code,
			)
		);
	}
}
