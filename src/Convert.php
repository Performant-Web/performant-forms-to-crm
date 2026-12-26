<?php
/**
 * One value to one CRM field kind (SPEC F9).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm;

/**
 * F9's kinds table, nothing else: pure, no WordPress call. The values it returns are the same for every CRM;
 * each CRM class writes them in its own form.
 */
final class Convert {

	/**
	 * The texts that mean no for a yes/no field, compared in lower case.
	 */
	const NO = array( '0', 'no', 'false', 'off' );

	/**
	 * Convert the plain text F3 step 5 stored to the field's kind.
	 *
	 * @param string               $value The stored text.
	 * @param array<string, mixed> $field The stored CRM field: `kind` and, for choice and multi, `options`.
	 * @return array{ok: bool, value: mixed} `value` is the text for text and date, an int or float for number,
	 *         the option's value for choice, a list of option values for multi, a bool for yesno; null when not ok.
	 */
	public static function to_kind( string $value, array $field ): array {
		$kind = (string) ( $field['kind'] ?? 'text' );
		switch ( $kind ) {
			case 'text':
				return self::ok( $value );
			case 'number':
				return self::number( $value );
			case 'date':
				return self::date( $value );
			case 'choice':
				$match = self::option( $value, self::options( $field ) );
				return null === $match ? self::out() : self::ok( $match );
			case 'multi':
				return self::multi( $value, self::options( $field ) );
			case 'yesno':
				$text = strtolower( trim( $value ) );
				return '' === $text ? self::out() : self::ok( ! in_array( $text, self::NO, true ) );
		}
		return self::out();
	}

	/**
	 * Spaces removed, an optional minus, digits and at most one `.` or `,` separator; sent with `.`. More than 15
	 * digits in all are left out: a float keeps 15 exactly, so a longer number would be changed or rounded.
	 *
	 * @param string $value The text.
	 * @return array{ok: bool, value: mixed}
	 */
	private static function number( string $value ): array {
		$text   = (string) preg_replace( '/\s+/u', '', $value );
		$digits = (string) preg_replace( '/\D/', '', $text );
		if ( 1 !== preg_match( '/^-?\d+([.,]\d+)?$/', $text ) || strlen( $digits ) > 15 ) {
			return self::out();
		}
		$text = str_replace( ',', '.', $text );
		return self::ok( str_contains( $text, '.' ) ? (float) $text : (int) $text );
	}

	/**
	 * A real calendar date written YYYY-MM-DD, sent as written.
	 *
	 * @param string $value The text.
	 * @return array{ok: bool, value: mixed}
	 */
	private static function date( string $value ): array {
		$text = trim( $value );
		if ( 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $text, $parts ) || ! checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ) {
			return self::out();
		}
		return self::ok( $text );
	}

	/**
	 * The ","-separated items that match an option; left out only when none does.
	 *
	 * @param string                                        $value   The text.
	 * @param array<int, array{value:string, label:string}> $options The field's options.
	 * @return array{ok: bool, value: mixed}
	 */
	private static function multi( string $value, array $options ): array {
		$matched = array();
		foreach ( explode( ',', $value ) as $item ) {
			$match = '' === trim( $item ) ? null : self::option( $item, $options );
			if ( null !== $match && ! in_array( $match, $matched, true ) ) {
				$matched[] = $match;
			}
		}
		return array() === $matched ? self::out() : self::ok( $matched );
	}

	/**
	 * The value of the option whose label or value equals the text, ignoring case and surrounding spaces.
	 *
	 * @param string                                        $value   The text.
	 * @param array<int, array{value:string, label:string}> $options The field's options.
	 */
	private static function option( string $value, array $options ): ?string {
		$text = mb_strtolower( trim( $value ) );
		if ( '' === $text ) {
			return null;
		}
		foreach ( $options as $option ) {
			if ( mb_strtolower( $option['label'] ) === $text || mb_strtolower( $option['value'] ) === $text ) {
				return $option['value'];
			}
		}
		return null;
	}

	/**
	 * The field's stored options, each with a text value and label.
	 *
	 * @param array<string, mixed> $field The stored CRM field.
	 * @return array<int, array{value:string, label:string}>
	 */
	private static function options( array $field ): array {
		$options = array();
		foreach ( is_array( $field['options'] ?? null ) ? $field['options'] : array() as $option ) {
			if ( is_array( $option ) && is_scalar( $option['value'] ?? null ) ) {
				$options[] = array(
					'value' => (string) $option['value'],
					'label' => is_scalar( $option['label'] ?? null ) ? (string) $option['label'] : (string) $option['value'],
				);
			}
		}
		return $options;
	}

	/**
	 * An accepted value.
	 *
	 * @param mixed $value The converted value.
	 * @return array{ok: bool, value: mixed}
	 */
	private static function ok( $value ): array {
		return array(
			'ok'    => true,
			'value' => $value,
		);
	}

	/**
	 * A value that is left out.
	 *
	 * @return array{ok: bool, value: mixed}
	 */
	private static function out(): array {
		return array(
			'ok'    => false,
			'value' => null,
		);
	}
}
