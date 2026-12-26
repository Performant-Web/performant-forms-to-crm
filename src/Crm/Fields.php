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

	const MAX_OPTIONS = 200;

	/**
	 * HubSpot's mappable properties, each with its kind (SPEC F9, §15.10): visible, not calculated, writable,
	 * other than `email`. `string` is text, `number` number, `date` date, `bool` and a boolean checkbox yesno,
	 * an enumeration is choice (select, radio) or multi (checkbox). Anything else is not offered.
	 *
	 * @param array<int, mixed> $properties The `results` of the properties API.
	 * @return array<int, array<string, mixed>>
	 */
	public static function from_hubspot( array $properties ): array {
		$fields = array();
		foreach ( $properties as $property ) {
			if ( ! is_array( $property ) || ! self::hubspot_writable( $property ) ) {
				continue;
			}
			$kind = self::hubspot_kind( $property );
			if ( null === $kind ) {
				continue;
			}
			$field = array(
				'key'     => (string) $property['name'],
				'label'   => (string) ( $property['label'] ?? $property['name'] ),
				'builtin' => ! empty( $property['hubspotDefined'] ),
				'kind'    => $kind,
			);
			if ( in_array( $kind, array( 'choice', 'multi' ), true ) ) {
				$options = self::options( $property['options'] ?? null, 'value', 'label', true );
				if ( null === $options ) {
					continue;
				}
				$field['options'] = $options;
			}
			$fields[] = $field;
		}
		return $fields;
	}

	/**
	 * Pipedrive's mappable person fields with their kinds: the built-in name, first name, last name and phone
	 * (text), and every custom field of type varchar, varchar_auto, text, phone (text), double, int (number),
	 * date, enum (choice, the option id is the value) or set (multi). Never `email`.
	 *
	 * @param array<int, mixed> $items One page of `data` from the personFields API.
	 * @return array<int, array<string, mixed>>
	 */
	public static function from_pipedrive( array $items ): array {
		$builtin = array( 'name', 'first_name', 'last_name', 'phone' );
		$kinds   = array(
			'varchar'      => 'text',
			'varchar_auto' => 'text',
			'text'         => 'text',
			'phone'        => 'text',
			'double'       => 'number',
			'int'          => 'number',
			'date'         => 'date',
			'enum'         => 'choice',
			'set'          => 'multi',
		);
		$fields  = array();
		foreach ( $items as $item ) {
			$key = is_array( $item ) && is_string( $item['key'] ?? null ) ? $item['key'] : '';
			if ( '' === $key || 'email' === $key ) {
				continue;
			}
			$is_builtin = in_array( $key, $builtin, true );
			$kind       = $is_builtin ? 'text' : ( $kinds[ $item['field_type'] ?? '' ] ?? null );
			if ( null === $kind ) {
				continue;
			}
			$field = array(
				'key'     => $key,
				'label'   => (string) ( $item['name'] ?? $key ),
				'builtin' => $is_builtin,
				'kind'    => $kind,
			);
			if ( in_array( $kind, array( 'choice', 'multi' ), true ) ) {
				$options = self::options( $item['options'] ?? null, 'id', 'label', false );
				if ( null === $options ) {
					continue;
				}
				$field['options'] = $options;
			}
			$fields[] = $field;
		}
		return $fields;
	}

	/**
	 * Store a freshly fetched list.
	 *
	 * @param array<int, array<string, mixed>> $fields The fields.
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
	 * @return array<int, array<string, mixed>>
	 */
	public static function stored(): array {
		$option = get_option( self::OPTION, array() );
		return is_array( $option ) && isset( $option['fields'] ) && is_array( $option['fields'] ) ? $option['fields'] : array();
	}

	/**
	 * Whether the stored list was fetched with kinds (v0.2); a v0.1 list has none.
	 */
	public static function has_kinds(): bool {
		foreach ( self::stored() as $field ) {
			if ( isset( $field['kind'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * What the mapping editor offers: the stored list and, for HubSpot, the full-name split. A list without
	 * kinds offers text fields only, until Refresh fields.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function mappable(): array {
		$fields = self::stored();
		if ( ! self::has_kinds() ) {
			$fields = array_values(
				array_filter(
					$fields,
					static function ( $field ) {
						return 'text' === ( $field['kind'] ?? 'text' );
					}
				)
			);
		}
		if ( HubSpot::NAME === Connection::crm() ) {
			$fields[] = array(
				'key'     => self::FULLNAME,
				'label'   => __( 'Full name (split into first and last name)', 'performant-forms-to-crm' ),
				'builtin' => true,
				'kind'    => 'text',
			);
		}
		return $fields;
	}

	/**
	 * A field's options as `{ value, label }` in the CRM's order, or null when they can't be read or are too many.
	 *
	 * @param mixed  $raw         The CRM's options.
	 * @param string $value_key   Where the value is.
	 * @param string $label_key   Where the label is.
	 * @param bool   $skip_hidden Whether HubSpot's hidden options are dropped.
	 * @return array<int, array{value:string, label:string}>|null
	 */
	private static function options( $raw, string $value_key, string $label_key, bool $skip_hidden ): ?array {
		if ( ! is_array( $raw ) || count( $raw ) > self::MAX_OPTIONS ) {
			return null;
		}
		$options = array();
		foreach ( $raw as $option ) {
			if ( ! is_array( $option ) || ! is_scalar( $option[ $value_key ] ?? null ) || '' === (string) $option[ $value_key ] ) {
				return null;
			}
			if ( $skip_hidden && ! empty( $option['hidden'] ) ) {
				continue;
			}
			$options[] = array(
				'value' => (string) $option[ $value_key ],
				'label' => (string) ( is_scalar( $option[ $label_key ] ?? null ) ? $option[ $label_key ] : $option[ $value_key ] ),
			);
		}
		return $options ? $options : null;
	}

	/**
	 * The kind of one HubSpot property, or null when its type is not offered.
	 *
	 * @param array<string, mixed> $property One property.
	 */
	private static function hubspot_kind( array $property ): ?string {
		$type       = (string) ( $property['type'] ?? '' );
		$field_type = (string) ( $property['fieldType'] ?? '' );
		switch ( $type ) {
			case 'string':
				return 'text';
			case 'number':
				return 'number';
			case 'date':
				return 'date';
			case 'bool':
				return 'yesno';
			case 'enumeration':
				if ( 'booleancheckbox' === $field_type ) {
					return 'yesno';
				}
				if ( 'checkbox' === $field_type ) {
					return 'multi';
				}
				return in_array( $field_type, array( 'select', 'radio' ), true ) ? 'choice' : null;
		}
		return null;
	}

	/**
	 * Whether one HubSpot property is visible, writable and not `email`.
	 *
	 * @param array<string, mixed> $property One property.
	 */
	private static function hubspot_writable( array $property ): bool {
		$name = (string) ( $property['name'] ?? '' );
		return '' !== $name
			&& 'email' !== $name
			&& false === ( $property['hidden'] ?? true )
			&& false === ( $property['calculated'] ?? true )
			&& false === ( $property['modificationMetadata']['readOnlyValue'] ?? true );
	}
}
