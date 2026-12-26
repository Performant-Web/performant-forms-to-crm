<?php
/**
 * Pipedrive (SPEC F1, F4).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Crm;

use InvalidArgumentException;
use Performant\FormsToCrm\Core\Http;
use WP_Error;

/**
 * Pipedrive's field list and one entry's requests. The host is `<company>.pipedrive.com`, built from the checked
 * company address: nothing can point a request at another server (§9, §13).
 */
final class Pipedrive implements Client {

	const NAME      = 'pipedrive';
	const PAGE_SIZE = 500;
	const MAX_PAGES = 4;

	/**
	 * Answers that hold the entry untouched or pause sending, whatever the call (F4).
	 */
	const HELD = array(
		401 => 'token',
		402 => 'account',
		403 => 'slow',
		429 => 'pause',
	);

	/**
	 * The company address, checked.
	 *
	 * @var string
	 */
	private $company;

	/**
	 * Check the company address.
	 *
	 * @param string $company The part before `.pipedrive.com`.
	 * @throws InvalidArgumentException When it is not 1 to 63 lower-case letters, digits or hyphens.
	 */
	public function __construct( string $company ) {
		if ( 1 !== preg_match( '/^[a-z0-9-]{1,63}$/', $company ) ) {
			throw new InvalidArgumentException( 'Invalid Pipedrive company address.' );
		}
		$this->company = $company;
	}

	/**
	 * The CRM's name as the owner sees it.
	 */
	public function label(): string {
		return 'Pipedrive';
	}

	/**
	 * Load the person fields, page by page (F1 step 2).
	 *
	 * @param string               $token      The personal API token.
	 * @param array<string, mixed> $connection Unused: the company comes from the constructor.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public function fetch_fields( string $token, array $connection ): array|WP_Error {
		$fields = array();
		$cursor = '';
		for ( $page = 1; $page <= self::MAX_PAGES; $page++ ) {
			$path = '/personFields?limit=' . self::PAGE_SIZE . ( '' === $cursor ? '' : '&cursor=' . rawurlencode( $cursor ) );
			$res  = $this->call( 'GET', $path, $token );
			if ( is_wp_error( $res ) ) {
				return $this->error( 0, $res->get_error_message() );
			}
			if ( 200 !== $res['code'] ) {
				return $this->error( $res['code'], (string) $res['code'] );
			}
			$body = json_decode( $res['body'], true );
			if ( ! is_array( $body ) || ! isset( $body['data'] ) || ! is_array( $body['data'] ) ) {
				return $this->error( 200, __( 'an unreadable answer', 'performant-forms-to-crm' ) );
			}
			$fields = array_merge( $fields, Fields::from_pipedrive( $body['data'] ) );
			$cursor = $body['additional_data']['next_cursor'] ?? '';
			if ( ! is_string( $cursor ) || '' === $cursor ) {
				break;
			}
		}
		return $fields;
	}

	/**
	 * Search for the person, then create, update or leave it (F4, *Building the request*).
	 *
	 * @param string               $token      The personal API token.
	 * @param string               $email      The entry's email address.
	 * @param array<string, mixed> $properties Field key => text, or a wire() value; `email` included.
	 * @param string               $existing   `keep` or `update`.
	 * @return array{outcome:string, code:int, crm_id:?string, crm_new:?int, message:string}
	 */
	public function send( string $token, string $email, array $properties, string $existing ): array {
		$search = $this->call(
			'GET',
			'/persons/search?' . http_build_query(
				array(
					'term'        => $email,
					'fields'      => 'email',
					'exact_match' => 'true',
				),
				'',
				'&',
				PHP_QUERY_RFC3986
			),
			$token
		);
		$failed = self::failure( $search, 'search' );
		if ( null !== $failed || is_wp_error( $search ) ) {
			return $failed ?? self::answer( 'temporary', 0, '' );
		}
		$body  = json_decode( $search['body'], true );
		$items = is_array( $body ) ? ( $body['data']['items'] ?? null ) : null;
		if ( ! is_array( $items ) ) {
			return self::answer( 'temporary', $search['code'], '' );
		}
		if ( array() === $items ) {
			return $this->create( $token, $email, $properties );
		}
		$id = self::record_id( $items[0]['item'] ?? null );
		if ( '' === $id ) {
			return self::answer( 'temporary', $search['code'], '' );
		}
		if ( 'update' !== $existing ) {
			return self::done( 'matched', $search['code'], $id, 0 );
		}
		return $this->update( $token, $id, $properties, $search['code'] );
	}

	/**
	 * Pipedrive's API v2 takes typed custom-field values: a number as a number, a date as YYYY-MM-DD, a single
	 * option as its integer id, several options as a list of ids, and a yes/no as a boolean.
	 *
	 * @param string $kind  The field's kind.
	 * @param mixed  $value The converted value.
	 */
	public function wire( string $kind, mixed $value ): mixed {
		switch ( $kind ) {
			case 'choice':
				return (int) $value;
			case 'multi':
				return array_map( 'intval', (array) $value );
		}
		return $value;
	}

	/**
	 * Create the person.
	 *
	 * @param string               $token      The token.
	 * @param string               $email      The email address.
	 * @param array<string, mixed> $properties The values.
	 * @return array{outcome:string, code:int, crm_id:?string, crm_new:?int, message:string}
	 */
	private function create( string $token, string $email, array $properties ): array {
		$parts = self::parts( $properties );
		$body  = array(
			'name'   => '' === $parts['name'] ? $email : $parts['name'],
			'emails' => array(
				array(
					'value'   => $email,
					'primary' => true,
				),
			),
		);
		if ( '' !== $parts['phone'] ) {
			$body['phones'] = array(
				array(
					'value'   => $parts['phone'],
					'primary' => true,
				),
			);
		}
		$body['custom_fields'] = (object) $parts['custom'];
		return self::finish( $this->call( 'POST', '/persons', $token, $body ), 'create', 1 );
	}

	/**
	 * Update the found person with the name and custom fields only.
	 *
	 * @param string               $token      The token.
	 * @param string               $id         The person's id.
	 * @param array<string, mixed> $properties The values.
	 * @param int                  $code       The search's status, for a person with nothing to update.
	 * @return array{outcome:string, code:int, crm_id:?string, crm_new:?int, message:string}
	 */
	private function update( string $token, string $id, array $properties, int $code ): array {
		$parts = self::parts( $properties );
		$body  = array();
		if ( '' !== $parts['name'] ) {
			$body['name'] = $parts['name'];
		}
		if ( array() !== $parts['custom'] ) {
			$body['custom_fields'] = (object) $parts['custom'];
		}
		if ( array() === $body ) {
			return self::done( 'sent', $code, $id, 0 );
		}
		return self::finish( $this->call( 'PATCH', '/persons/' . rawurlencode( $id ), $token, $body ), 'update', 0 );
	}

	/**
	 * The name rule, the phone and the custom fields, from the non-empty values.
	 *
	 * @param array<string, mixed> $properties The values.
	 * @return array{name:string, phone:string, custom:array<string, mixed>}
	 */
	private static function parts( array $properties ): array {
		$values = array();
		foreach ( $properties as $key => $value ) {
			if ( 'email' !== $key && ( ! is_string( $value ) || '' !== trim( $value ) ) ) {
				$values[ (string) $key ] = $value;
			}
		}
		$first = (string) ( $values['first_name'] ?? '' );
		$last  = (string) ( $values['last_name'] ?? '' );
		$name  = (string) ( $values['name'] ?? '' );
		if ( '' === $name && '' !== $first && '' !== $last ) {
			$name = $first . ' ' . $last;
		} elseif ( '' === $name ) {
			$name = $first . $last;
		}
		$phone = (string) ( $values['phone'] ?? '' );
		unset( $values['name'], $values['first_name'], $values['last_name'], $values['phone'] );
		return array(
			'name'   => $name,
			'phone'  => $phone,
			'custom' => $values,
		);
	}

	/**
	 * Sort the answer to the create or update call.
	 *
	 * @param array{code:int, body:string, headers:array<mixed>}|WP_Error $res     The response.
	 * @param string                                                      $step    'create' or 'update'.
	 * @param int                                                         $created 1 for a create, 0 for an update.
	 * @return array{outcome:string, code:int, crm_id:?string, crm_new:?int, message:string}
	 */
	private static function finish( $res, string $step, int $created ): array {
		$failed = self::failure( $res, $step );
		if ( null !== $failed || is_wp_error( $res ) ) {
			return $failed ?? self::answer( 'temporary', 0, '' );
		}
		$body = json_decode( $res['body'], true );
		$id   = is_array( $body ) ? self::record_id( $body['data'] ?? null ) : '';
		if ( '' === $id ) {
			return self::answer( 'temporary', $res['code'], '' );
		}
		return self::done( 'sent', $res['code'], $id, $created );
	}

	/**
	 * F4's Pipedrive table for everything but a 2xx; null for a 2xx.
	 *
	 * @param array{code:int, body:string, headers:array<mixed>}|WP_Error $res  The response.
	 * @param string                                                      $step 'search', 'create' or 'update'.
	 * @return array{outcome:string, code:int, crm_id:?string, crm_new:?int, message:string}|null
	 */
	private static function failure( $res, string $step ): ?array {
		if ( is_wp_error( $res ) ) {
			return self::answer( 'temporary', 0, $res->get_error_message() );
		}
		$code = $res['code'];
		if ( $code >= 200 && $code < 300 ) {
			return null;
		}
		if ( isset( self::HELD[ $code ] ) ) {
			return self::answer( self::HELD[ $code ], $code, '' );
		}
		if ( 404 === $code && 'update' === $step ) {
			return self::answer( 'temporary', $code, (string) $code );
		}
		if ( $code >= 400 && $code < 500 ) {
			$body = json_decode( $res['body'], true );
			return self::answer( 'rejected', $code, self::message( is_array( $body ) ? $body : array(), $code ) );
		}
		return self::answer( 'temporary', $code, (string) $code );
	}

	/**
	 * The answer's error text cut to 500 characters, or the status when it has none.
	 *
	 * @param array<mixed> $body The decoded answer.
	 * @param int          $code The HTTP status.
	 */
	private static function message( array $body, int $code ): string {
		if ( isset( $body['error'] ) && is_scalar( $body['error'] ) && '' !== (string) $body['error'] ) {
			return mb_substr( (string) $body['error'], 0, 500 );
		}
		/* translators: %d: an HTTP status code. */
		return sprintf( __( 'Pipedrive answered %d.', 'performant-forms-to-crm' ), $code );
	}

	/**
	 * A record's id as text, or an empty string.
	 *
	 * @param mixed $record A decoded person.
	 */
	private static function record_id( $record ): string {
		return is_array( $record ) && isset( $record['id'] ) && is_scalar( $record['id'] ) ? (string) $record['id'] : '';
	}

	/**
	 * A successful answer.
	 *
	 * @param string $outcome `sent` or `matched`.
	 * @param int    $code    The HTTP status.
	 * @param string $id      The person's id.
	 * @param int    $created 1 when the person was created.
	 * @return array{outcome:string, code:int, crm_id:?string, crm_new:?int, message:string}
	 */
	private static function done( string $outcome, int $code, string $id, int $created ): array {
		$answer            = self::answer( $outcome, $code, '' );
		$answer['crm_id']  = $id;
		$answer['crm_new'] = $created;
		return $answer;
	}

	/**
	 * One sorted answer without a record.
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
	 * One request to the company's own host.
	 *
	 * @param string                    $method HTTP method.
	 * @param string                    $path   Path and query after `/api/v2`.
	 * @param string                    $token  The token, sent in a header only.
	 * @param array<string, mixed>|null $body   JSON body.
	 * @return array{code:int, body:string, headers:array<mixed>}|WP_Error
	 */
	private function call( string $method, string $path, string $token, ?array $body = null ) {
		$args = array( 'headers' => array( 'x-api-token' => $token ) );
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = (string) wp_json_encode( $body );
		}
		return Http::request( $method, 'https://' . $this->company . '.pipedrive.com/api/v2' . $path, $args );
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
				$message = __( 'Pipedrive rejected this token. Copy it again from Pipedrive; it may have been rotated or deleted.', 'performant-forms-to-crm' );
				break;
			case 402:
				$message = __( 'Pipedrive says this company account is not open (a trial may have ended).', 'performant-forms-to-crm' );
				break;
			case 404:
				/* translators: %s: the company address. */
				$message = sprintf( __( 'No Pipedrive company was found at %s.pipedrive.com. Check the company address.', 'performant-forms-to-crm' ), $this->company );
				break;
			case 429:
				$message = __( 'Pipedrive is limiting requests right now. Try again in a minute.', 'performant-forms-to-crm' );
				break;
			default:
				/* translators: %s: an HTTP status code or an error message. */
				$message = sprintf( __( 'Could not reach Pipedrive: %s.', 'performant-forms-to-crm' ), rtrim( $detail, '.' ) );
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
