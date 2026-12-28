<?php
/**
 * The mapping of each form (SPEC F2): store, validate, report what needs attention.
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm;

use Performant\FormsToCrm\Crm\Fields;
use Performant\FormsToCrm\Crm\HubSpot;
use WP_Error;

/**
 * Mappings live in the option `perfcrm_mappings`, keyed `<source>:<form_id>`.
 */
final class Mappings {

	const MAX_PAIRS    = 30;
	const MAX_MAPPINGS = 50;

	/**
	 * Every stored mapping.
	 *
	 * @return array<int|string, array<string, mixed>>
	 */
	public static function all(): array {
		$stored = get_option( Connection::MAPPINGS, array() );
		return is_array( $stored ) ? array_filter( $stored, 'is_array' ) : array();
	}

	/**
	 * One mapping, or null.
	 *
	 * @param string $source  The source, such as cf7.
	 * @param int    $form_id The form plugin's own id.
	 * @return array<string, mixed>|null
	 */
	public static function get( string $source, int $form_id ): ?array {
		return self::all()[ self::key( $source, $form_id ) ] ?? null;
	}

	/**
	 * Delete one mapping.
	 *
	 * @param string $source  The source.
	 * @param int    $form_id The form id.
	 * @return bool False when there was none.
	 */
	public static function delete( string $source, int $form_id ): bool {
		$all = self::all();
		$key = self::key( $source, $form_id );
		if ( ! isset( $all[ $key ] ) ) {
			return false;
		}
		unset( $all[ $key ] );
		update_option( Connection::MAPPINGS, $all, false );
		return true;
	}

	/**
	 * Validate and save one mapping, creating or replacing it.
	 *
	 * @param array<string, mixed> $input The request's parameters.
	 * @return array<string, mixed>|WP_Error The stored mapping.
	 */
	public static function save( array $input ): array|WP_Error {
		$crm = Connection::crm();
		if ( ! Connection::is_connected() || null === $crm ) {
			return new WP_Error( 'perfcrm_not_connected', __( 'Connect your CRM first.', 'performant-forms-to-crm' ), array( 'status' => 409 ) );
		}
		$wrong = self::wrong_type( $input );
		if ( null !== $wrong ) {
			return self::invalid( $wrong, __( 'That value is not the kind this field takes.', 'performant-forms-to-crm' ) );
		}
		$source  = (string) ( $input['source'] ?? '' );
		$form_id = (int) ( $input['form_id'] ?? 0 );
		$fields  = self::form_fields( $source, $form_id );
		if ( null === $fields ) {
			return self::invalid( 'form_id', __( 'That form does not exist.', 'performant-forms-to-crm' ) );
		}

		$mapping = array(
			'crm'           => $crm,
			'source'        => $source,
			'form_id'       => $form_id,
			'on'            => ! array_key_exists( 'on', $input ) || false !== filter_var( $input['on'], FILTER_VALIDATE_BOOLEAN ),
			'email_field'   => (string) ( $input['email_field'] ?? '' ),
			'consent_field' => isset( $input['consent_field'] ) && '' !== $input['consent_field'] ? (string) $input['consent_field'] : null,
			'existing'      => (string) ( $input['existing'] ?? 'keep' ),
			'pairs'         => self::clean_pairs( $input['pairs'] ?? array() ),
		);
		$rules   = self::clean_rules( $input['rules'] ?? array() );
		if ( array() !== $rules ) {
			$mapping['rules'] = $rules;
		}
		$error = self::check( $mapping, $fields, $crm );
		if ( null !== $error ) {
			return $error;
		}

		$all = self::all();
		$key = self::key( $source, $form_id );
		if ( ! isset( $all[ $key ] ) && count( $all ) >= self::MAX_MAPPINGS ) {
			return self::invalid( 'mappings', __( '50 forms can be mapped.', 'performant-forms-to-crm' ) );
		}
		$all[ $key ] = $mapping;
		update_option( Connection::MAPPINGS, $all, false );
		return $mapping;
	}

	/**
	 * The first input of a save that is not the kind it takes (a list where a text is, text where a list is), or null.
	 *
	 * @param array<string, mixed> $input The request's parameters.
	 */
	private static function wrong_type( array $input ): ?string {
		foreach ( array( 'source', 'form_id', 'email_field', 'existing', 'consent_field', 'on' ) as $key ) {
			if ( isset( $input[ $key ] ) && ! is_scalar( $input[ $key ] ) ) {
				return $key;
			}
		}
		foreach ( array( 'pairs', 'rules' ) as $key ) {
			if ( isset( $input[ $key ] ) && ! is_array( $input[ $key ] ) ) {
				return $key;
			}
			foreach ( (array) ( $input[ $key ] ?? array() ) as $i => $item ) {
				$bad = ! is_array( $item ) || array() !== array_filter( array_intersect_key( $item, array_flip( array( 'crm_field', 'form_field', 'op' ) ) ), static fn( $v ) => ! is_scalar( $v ) );
				if ( $bad ) {
					return "$key.$i";
				}
			}
		}
		return null;
	}

	/**
	 * What needs the owner's attention on one mapping (F2's states table).
	 *
	 * @param array<string, mixed> $mapping A stored mapping.
	 * @return string[] Any of plugin_inactive, form_missing, email_missing, consent_missing, rule_field_missing, crm_fields_missing.
	 */
	public static function attention( array $mapping ): array {
		$source      = (string) ( $mapping['source'] ?? '' );
		$integration = Forms::get( $source );
		if ( null === $integration ) {
			return array( 'plugin_inactive' );
		}
		$fields = $integration->fields( (int) ( $mapping['form_id'] ?? 0 ) );
		if ( null === $fields ) {
			return array( 'form_missing' );
		}
		$names = array_column( $fields, 'name' );
		$found = array();
		if ( ! in_array( $mapping['email_field'] ?? '', $names, true ) ) {
			$found[] = 'email_missing';
		}
		if ( ! empty( $mapping['consent_field'] ) && ! in_array( $mapping['consent_field'], $names, true ) ) {
			$found[] = 'consent_missing';
		}
		foreach ( (array) ( $mapping['rules'] ?? array() ) as $rule ) {
			if ( ! in_array( $rule['form_field'] ?? '', $names, true ) ) {
				$found[] = 'rule_field_missing';
				break;
			}
		}
		if ( self::missing_crm_fields( $mapping ) ) {
			$found[] = 'crm_fields_missing';
		}
		return $found;
	}

	/**
	 * The CRM field keys of a mapping that are no longer in the stored field list.
	 *
	 * @param array<string, mixed> $mapping A stored mapping.
	 * @return string[]
	 */
	public static function missing_crm_fields( array $mapping ): array {
		$known = array_column( Fields::mappable(), 'key' );
		$keys  = array_map( static fn( $pair ) => (string) ( $pair['crm_field'] ?? '' ), $mapping['pairs'] ?? array() );
		return array_values( array_unique( array_diff( $keys, $known ) ) );
	}

	/**
	 * The storage key.
	 *
	 * @param string $source  The source.
	 * @param int    $form_id The form id.
	 */
	private static function key( string $source, int $form_id ): string {
		return $source . ':' . $form_id;
	}

	/**
	 * The form's mappable fields, or null when the source or the form is unknown.
	 *
	 * @param string $source  The source.
	 * @param int    $form_id The form id.
	 * @return array<int, array{name: string, label: string, type: string, consent: bool}>|null
	 */
	public static function form_fields( string $source, int $form_id ): ?array {
		$integration = Forms::get( $source );
		return null !== $integration && $integration->is_supported() ? $integration->fields( $form_id ) : null;
	}

	/**
	 * Normalise the pairs to the stored shape.
	 *
	 * @param mixed $pairs The raw pairs.
	 * @return array<int, array{crm_field: string, form_field: string}>
	 */
	private static function clean_pairs( $pairs ): array {
		$clean = array();
		foreach ( is_array( $pairs ) ? $pairs : array() as $pair ) {
			$clean[] = array(
				'crm_field'  => is_array( $pair ) ? (string) ( $pair['crm_field'] ?? '' ) : '',
				'form_field' => is_array( $pair ) ? (string) ( $pair['form_field'] ?? '' ) : '',
			);
		}
		return $clean;
	}

	/**
	 * Every refusal of F2 except the 51st mapping.
	 *
	 * @param array<string, mixed>             $mapping The mapping to store.
	 * @param array<int, array<string, mixed>> $fields  The form's fields.
	 * @param string                           $crm     The connected CRM.
	 */
	private static function check( array $mapping, array $fields, string $crm ): ?WP_Error {
		$names = array_column( $fields, 'name' );
		$email = $mapping['email_field'];
		if ( '' === $email ) {
			return self::invalid( 'email_field', __( 'Choose the form field that holds the email address.', 'performant-forms-to-crm' ) );
		}
		if ( ! in_array( $email, $names, true ) ) {
			return self::invalid( 'email_field', __( 'The email field is not in this form.', 'performant-forms-to-crm' ) );
		}
		if ( ! in_array( $mapping['existing'], array( 'keep', 'update' ), true ) ) {
			return self::invalid( 'existing', __( 'Choose to leave an existing contact unchanged or to update it.', 'performant-forms-to-crm' ) );
		}
		$consent = $mapping['consent_field'];
		if ( null !== $consent ) {
			$match = array_filter( $fields, static fn( $field ) => $field['name'] === $consent && true === $field['consent'] );
			if ( ! $match ) {
				return self::invalid( 'consent_field', __( 'The consent field must be a checkbox or acceptance field of this form.', 'performant-forms-to-crm' ) );
			}
		}
		if ( count( $mapping['pairs'] ) > self::MAX_PAIRS ) {
			return self::invalid( 'pairs', __( 'A form can map 30 fields at most.', 'performant-forms-to-crm' ) );
		}
		$error = self::check_rules( $mapping['rules'] ?? array(), $names );
		return $error ?? self::check_pairs( $mapping, $names, $crm );
	}

	/**
	 * Normalise the rules to the stored shape; `value` only where the operator takes one.
	 *
	 * @param mixed $rules The raw rules.
	 * @return array<int, array<string, mixed>>
	 */
	private static function clean_rules( $rules ): array {
		$clean = array();
		foreach ( is_array( $rules ) ? array_values( $rules ) : array() as $rule ) {
			$rule  = is_array( $rule ) ? $rule : array();
			$entry = array(
				'form_field' => (string) ( $rule['form_field'] ?? '' ),
				'op'         => (string) ( $rule['op'] ?? '' ),
			);
			if ( isset( $rule['value'] ) && is_scalar( $rule['value'] ) ) {
				$entry['value'] = (string) $rule['value'];
			}
			$clean[] = $entry;
		}
		return $clean;
	}

	/**
	 * The refusals about the rules (F10).
	 *
	 * @param array<int, array<string, mixed>> $rules The rules.
	 * @param string[]                         $names The form's field names.
	 */
	private static function check_rules( array $rules, array $names ): ?WP_Error {
		if ( count( $rules ) > Rules::MAX_RULES ) {
			return self::invalid( 'rules', __( 'A form can have 5 rules at most.', 'performant-forms-to-crm' ) );
		}
		foreach ( $rules as $i => $rule ) {
			if ( ! in_array( $rule['form_field'], $names, true ) ) {
				return self::invalid( "rules.$i.form_field", __( 'That field is not in this form.', 'performant-forms-to-crm' ) );
			}
			if ( ! in_array( $rule['op'], Rules::OPS, true ) ) {
				return self::invalid( "rules.$i.op", __( 'Choose how to compare the field.', 'performant-forms-to-crm' ) );
			}
			$none = in_array( $rule['op'], array( 'empty', 'not_empty' ), true );
			if ( isset( $rule['value'] ) && ( $none || mb_strlen( $rule['value'] ) > Rules::MAX_VALUE ) ) {
				return self::invalid( "rules.$i.value", __( 'A rule\'s value is up to 200 characters, and not used by "is empty" or "is not empty".', 'performant-forms-to-crm' ) );
			}
		}
		return null;
	}

	/**
	 * The refusals about the rows.
	 *
	 * @param array<string, mixed> $mapping The mapping.
	 * @param string[]             $names   The form's field names.
	 * @param string               $crm     The connected CRM.
	 */
	private static function check_pairs( array $mapping, array $names, string $crm ): ?WP_Error {
		$known = array_column( Fields::mappable(), 'key' );
		$seen  = array();
		$used  = array();
		foreach ( $mapping['pairs'] as $i => $pair ) {
			$where = "pairs[$i]";
			if ( ! in_array( $pair['crm_field'], $known, true ) ) {
				return self::invalid( "$where.crm_field", __( 'That CRM field does not exist.', 'performant-forms-to-crm' ) );
			}
			if ( ! in_array( $pair['form_field'], $names, true ) ) {
				return self::invalid( "$where.form_field", __( 'That field is not in this form.', 'performant-forms-to-crm' ) );
			}
			if ( isset( $seen[ $pair['crm_field'] ] ) ) {
				return self::invalid( "$where.crm_field", __( 'Each CRM field can be used once.', 'performant-forms-to-crm' ) );
			}
			if ( isset( $used[ $pair['form_field'] ] ) ) {
				return self::invalid( "$where.form_field", __( 'Each form field can be used once.', 'performant-forms-to-crm' ) );
			}
			if ( in_array( $pair['form_field'], array( $mapping['email_field'], $mapping['consent_field'] ), true ) ) {
				return self::invalid( "$where.form_field", __( 'The email and consent fields cannot also be mapped to a CRM field.', 'performant-forms-to-crm' ) );
			}
			$seen[ $pair['crm_field'] ]  = true;
			$used[ $pair['form_field'] ] = true;
		}
		return self::check_names( array_keys( $seen ), $crm );
	}

	/**
	 * The full-name and first/last name rules.
	 *
	 * @param string[] $keys The CRM fields in the rows.
	 * @param string   $crm  The connected CRM.
	 */
	private static function check_names( array $keys, string $crm ): ?WP_Error {
		if ( HubSpot::NAME === $crm && in_array( Fields::FULLNAME, $keys, true ) && array_intersect( $keys, array( 'firstname', 'lastname' ) ) ) {
			return self::invalid( Fields::FULLNAME, __( 'Full name cannot be used together with first name or last name.', 'performant-forms-to-crm' ) );
		}
		if ( 'pipedrive' === $crm ) {
			$parts = array_intersect( $keys, array( 'first_name', 'last_name' ) );
			if ( in_array( 'name', $keys, true ) && $parts ) {
				return self::invalid( 'name', __( 'Name cannot be used together with first name or last name.', 'performant-forms-to-crm' ) );
			}
			if ( 1 === count( $parts ) ) {
				return self::invalid( 'first_name', __( 'First name and last name must be mapped together.', 'performant-forms-to-crm' ) );
			}
		}
		return null;
	}

	/**
	 * A 400 naming the offending input.
	 *
	 * @param string $field   The input.
	 * @param string $message A plain message.
	 */
	private static function invalid( string $field, string $message ): WP_Error {
		return new WP_Error(
			'perfcrm_invalid_mapping',
			$message,
			array(
				'status' => 400,
				'field'  => $field,
			)
		);
	}
}
