<?php
/**
 * What every CRM client offers (SPEC §9).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Crm;

use WP_Error;

/**
 * One CRM: its connect call, field list and send (F1, F4).
 */
interface Client {

	/**
	 * The CRM's name as the owner sees it.
	 */
	public function label(): string;

	/**
	 * Load the contact fields with this token (F1 step 2): one request.
	 *
	 * @param string               $token      The token (never logged).
	 * @param array<string, mixed> $connection The stored or proposed connection.
	 * @return array<int, array{key:string, label:string, builtin:bool}>|WP_Error The mappable fields, or
	 *         `perfcrm_crm_error` with F1's message and `data` `{ status: 502, code }` (`code` 0 for no answer).
	 */
	public function fetch_fields( string $token, array $connection ): array|WP_Error;

	/**
	 * Send one entry's properties (F4): one request, its answer sorted by the CRM's table.
	 *
	 * @param string               $token      The token (never logged).
	 * @param string               $email      The entry's email address.
	 * @param array<string, mixed> $properties CRM field key => text, or a value from wire(); `email` included.
	 * @param string               $existing   The mapping's rule: `keep` (create) or `update` (create or update).
	 * @return array{outcome:string, code:int, crm_id:?string, crm_new:?int, message:string} `outcome` is
	 *         `sent`, `matched`, `rejected`, `temporary`, `token`, `scope`, `pause` or `migration`, and for Pipedrive
	 *         `account` (402: the connection breaks, reason `account`) or `slow` (403: a fixed 60-minute pause that
	 *         counts the try); `code` 0 for no answer.
	 */
	public function send( string $token, string $email, array $properties, string $existing ): array;

	/**
	 * A value `Convert` accepted, in the form this CRM takes for the field's kind (F9, §15.10).
	 *
	 * @param string $kind  `number`, `date`, `choice`, `multi` or `yesno`.
	 * @param mixed  $value What `Convert::to_kind()` returned.
	 * @return mixed What goes in the request body.
	 */
	public function wire( string $kind, mixed $value ): mixed;
}
