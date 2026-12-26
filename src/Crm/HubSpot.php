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
 * HubSpot's connect call, field list and contact send. The host is fixed: no filter or setting changes it (§9).
 */
final class HubSpot implements Client {

	const HOST       = 'api.hubapi.com';
	const PROPERTIES = 'https://api.hubapi.com/crm/v3/properties/contacts';
	const NAME       = 'hubspot';
	const CONTACTS   = 'https://api.hubapi.com/crm/v3/objects/contacts';
	const UPSERT     = 'https://api.hubapi.com/crm/v3/objects/contacts/batch/upsert';

	/**
	 * Answers that hold the entry untouched: the connection breaks or sending pauses (F4).
	 */
	const HELD = array(
		401 => 'token',
		403 => 'scope',
		429 => 'pause',
		477 => 'migration',
	);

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
	 * @return array<int, array<string, mixed>>|WP_Error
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
	 * Create the contact (`keep`) or upsert it by email (`update`), and sort the answer by F4's HubSpot table.
	 *
	 * @param string               $token      The private app's access token.
	 * @param string               $email      The entry's email address.
	 * @param array<string, mixed> $properties Property name => text, `email` included.
	 * @param string               $existing   `keep` or `update`.
	 * @return array{outcome:string, code:int, crm_id:?string, crm_new:?int, message:string}
	 */
	public function send( string $token, string $email, array $properties, string $existing ): array {
		$upsert = 'update' === $existing;
		$body   = $upsert
			? array(
				'inputs' => array(
					array(
						'id'         => $email,
						'idProperty' => 'email',
						'properties' => (object) $properties,
					),
				),
			)
			: array( 'properties' => (object) $properties );

		$response = Http::request(
			'POST',
			$upsert ? self::UPSERT : self::CONTACTS,
			array(
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
				),
				'body'    => (string) wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return self::answer( 'temporary', 0, $response->get_error_message() );
		}
		return self::sort( $response['code'], json_decode( $response['body'], true ), $upsert );
	}

	/**
	 * HubSpot takes every property value as text: a number with `.`, a date as YYYY-MM-DD, an option's internal
	 * value, several options joined with `;`, and `true` or `false`.
	 *
	 * @param string $kind  The field's kind.
	 * @param mixed  $value The converted value.
	 */
	public function wire( string $kind, mixed $value ): mixed { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- HubSpot's form depends on the value alone.
		if ( is_array( $value ) ) {
			return implode( ';', array_map( 'strval', $value ) );
		}
		if ( is_bool( $value ) ) {
			return $value ? 'true' : 'false';
		}
		if ( is_int( $value ) || is_float( $value ) ) {
			return self::plain_number( $value );
		}
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * The number as plain digits with `.`, never an exponent and never rounded by PHP's `precision` setting. The
	 * shortest form that reads back as the same float (json_encode) is expanded from its exponent by hand.
	 *
	 * @param int|float $value The converted number.
	 */
	private static function plain_number( int|float $value ): string {
		if ( is_int( $value ) ) {
			return (string) $value;
		}
		$text = strtolower( (string) wp_json_encode( $value ) );
		if ( ! str_contains( $text, 'e' ) ) {
			return $text;
		}
		list( $mantissa, $exponent ) = explode( 'e', $text );
		$sign                        = str_starts_with( $mantissa, '-' ) ? '-' : '';
		list( $whole, $fraction )    = array_pad( explode( '.', ltrim( $mantissa, '-' ) ), 2, '' );
		$digits                      = $whole . $fraction;
		$point                       = strlen( $whole ) + (int) $exponent;
		if ( $point <= 0 ) {
			$plain = '0.' . str_repeat( '0', -$point ) . $digits;
		} elseif ( $point >= strlen( $digits ) ) {
			$plain = $digits . str_repeat( '0', $point - strlen( $digits ) );
		} else {
			$plain = substr( $digits, 0, $point ) . '.' . substr( $digits, $point );
		}
		return $sign . ( str_contains( $plain, '.' ) ? rtrim( rtrim( $plain, '0' ), '.' ) : $plain );
	}

	/**
	 * F4's HubSpot table, and "the answers in neither table" (temporary).
	 *
	 * @param int   $code   The HTTP status.
	 * @param mixed $body   The decoded answer.
	 * @param bool  $upsert Whether the request was the batch upsert.
	 * @return array{outcome:string, code:int, crm_id:?string, crm_new:?int, message:string}
	 */
	private static function sort( int $code, $body, bool $upsert ): array {
		$body = is_array( $body ) ? $body : array();
		if ( isset( self::HELD[ $code ] ) ) {
			return self::answer( self::HELD[ $code ], $code, '' );
		}
		if ( 409 === $code && ! $upsert ) {
			return self::answer( 'matched', $code, '' );
		}
		if ( 207 === $code && $upsert ) {
			$errors = isset( $body['errors'] ) && is_array( $body['errors'] ) ? $body['errors'] : array();
			$first  = isset( $errors[0] ) && is_array( $errors[0] ) ? $errors[0] : array();
			return self::answer( 'rejected', $code, self::message( $first, $code ) );
		}
		if ( 200 === $code || 201 === $code ) {
			$record = $upsert ? ( $body['results'][0] ?? null ) : $body;
			$id     = is_array( $record ) && isset( $record['id'] ) && is_scalar( $record['id'] ) ? (string) $record['id'] : '';
			if ( '' !== $id ) {
				$answer            = self::answer( 'sent', $code, '' );
				$answer['crm_id']  = $id;
				$answer['crm_new'] = $upsert ? ( empty( $record['new'] ) ? 0 : 1 ) : 1;
				return $answer;
			}
		}
		if ( $code >= 400 && $code < 500 && 423 !== $code ) {
			return self::answer( 'rejected', $code, self::message( $body, $code ) );
		}
		return self::answer( 'temporary', $code, (string) $code );
	}

	/**
	 * The answer's `message`, or the status when it has none.
	 *
	 * @param array<mixed> $body The decoded answer, or one of its errors.
	 * @param int          $code The HTTP status.
	 */
	private static function message( array $body, int $code ): string {
		if ( isset( $body['message'] ) && is_scalar( $body['message'] ) && '' !== (string) $body['message'] ) {
			return (string) $body['message'];
		}
		/* translators: %d: an HTTP status code. */
		return sprintf( __( 'HubSpot answered %d.', 'performant-forms-to-crm' ), $code );
	}

	/**
	 * One sorted answer.
	 *
	 * @param string $outcome What the answer means for the entry.
	 * @param int    $code    The HTTP status, 0 for none.
	 * @param string $message The CRM's message, for a refusal.
	 * @return array{outcome:string, code:int, crm_id:?string, crm_new:?int, message:string}
	 */
	private static function answer( string $outcome, int $code, string $message ): array {
		return array(
			'outcome' => $outcome,
			'code'    => $code,
			'crm_id'  => null,
			'crm_new' => null,
			'message' => $message,
		);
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
