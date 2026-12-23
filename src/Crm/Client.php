<?php
/**
 * What every CRM client offers (SPEC §9).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Crm;

use WP_Error;

/**
 * One CRM: its connect call and field list. The send methods come with the sender (F4).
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
}
