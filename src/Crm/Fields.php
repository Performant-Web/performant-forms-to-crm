<?php
/**
 * The CRM's cached contact fields (SPEC F1, "Which CRM fields can be mapped").
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Crm;

use Performant\FormsToCrm\Core\Clock;
use Performant\FormsToCrm\Connection;

/**
 * Which fields can be mapped, and the stored list in `perfcrm_fields`.
 */
final class Fields {

	const OPTION   = 'perfcrm_fields';
	const FULLNAME = 'perfcrm:fullname';

	/**
	 * HubSpot's mappable properties: visible, not calculated, writable strings, other than `email`.
	 *
	 * @param array<int, mixed> $properties The `results` of the properties API.
	 * @return array<int, array{key:string, label:string, builtin:bool}>
	 */
	public static function from_hubspot( array $properties ): array {
		$fields = array();
		foreach ( $properties as $property ) {
			if ( ! is_array( $property ) || ! self::hubspot_mappable( $property ) ) {
				continue;
			}
			$fields[] = array(
				'key'     => (string) $property['name'],
				'label'   => (string) ( $property['label'] ?? $property['name'] ),
				'builtin' => ! empty( $property['hubspotDefined'] ),
			);
		}
		return $fields;
	}

	/**
	 * Pipedrive's mappable person fields: the built-in name, first name, last name and phone, and every custom
	 * field of type varchar, varchar_auto, text or phone. Never `email`.
	 *
	 * @param array<int, mixed> $items One page of `data` from the personFields API.
	 * @return array<int, array{key:string, label:string, builtin:bool}>
	 */
	public static function from_pipedrive( array $items ): array {
		$builtin = array( 'name', 'first_name', 'last_name', 'phone' );
		$types   = array( 'varchar', 'varchar_auto', 'text', 'phone' );
		$fields  = array();
		foreach ( $items as $item ) {
			$key = is_array( $item ) && is_string( $item['key'] ?? null ) ? $item['key'] : '';
			if ( '' === $key || 'email' === $key ) {
				continue;
			}
			$is_builtin = in_array( $key, $builtin, true );
			if ( ! $is_builtin && ! in_array( $item['field_type'] ?? '', $types, true ) ) {
				continue;
			}
			$fields[] = array(
				'key'     => $key,
				'label'   => (string) ( $item['name'] ?? $key ),
				'builtin' => $is_builtin,
			);
		}
		return $fields;
	}

	/**
	 * Store a freshly fetched list.
	 *
	 * @param array<int, array{key:string, label:string, builtin:bool}> $fields The fields.
	 */
	public static function store( array $fields ): void {
		update_option(
			self::OPTION,
			array(
				'fetched_at' => Clock::mysql(),
				'fields'     => array_values( $fields ),
			),
			false
		);
	}

	/**
	 * The stored list.
	 *
	 * @return array<int, array{key:string, label:string, builtin:bool}>
	 */
	public static function stored(): array {
		$option = get_option( self::OPTION, array() );
		return is_array( $option ) && isset( $option['fields'] ) && is_array( $option['fields'] ) ? $option['fields'] : array();
	}

	/**
	 * What the mapping editor offers: the stored list and, for HubSpot, the full-name split.
	 *
	 * @return array<int, array{key:string, label:string, builtin:bool}>
	 */
	public static function mappable(): array {
		$fields = self::stored();
		if ( HubSpot::NAME === Connection::crm() ) {
			$fields[] = array(
				'key'     => self::FULLNAME,
				'label'   => __( 'Full name (split into first and last name)', 'performant-forms-to-crm' ),
				'builtin' => true,
			);
		}
		return $fields;
	}

	/**
	 * Whether one HubSpot property can be mapped.
	 *
	 * @param array<string, mixed> $property One property.
	 */
	private static function hubspot_mappable( array $property ): bool {
		$name = (string) ( $property['name'] ?? '' );
		return '' !== $name
			&& 'email' !== $name
			&& 'string' === ( $property['type'] ?? '' )
			&& false === ( $property['hidden'] ?? true )
			&& false === ( $property['calculated'] ?? true )
			&& false === ( $property['modificationMetadata']['readOnlyValue'] ?? true );
	}
}
