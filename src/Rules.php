<?php
/**
 * A mapping's "only send when" rules against one submission (SPEC F10).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm;

/**
 * Evaluates rules through the reader. Values are compared, never stored or logged.
 */
final class Rules {

	const MAX_RULES = 5;
	const MAX_VALUE = 200;
	const OPS       = array( 'is', 'is_not', 'contains', 'not_contains', 'empty', 'not_empty' );

	/**
	 * Whether every rule holds.
	 *
	 * @param array<int, mixed> $rules  The mapping's rules.
	 * @param callable          $reader Returns one named field's submitted value.
	 */
	public static function pass( array $rules, callable $reader ): bool {
		foreach ( $rules as $rule ) {
			if ( ! is_array( $rule ) || ! self::holds( $rule, $reader ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * One rule.
	 *
	 * @param array<string, mixed> $rule   A rule.
	 * @param callable             $reader The field reader.
	 */
	private static function holds( array $rule, callable $reader ): bool {
		$actual = mb_strtolower( Capture::plain_text( $reader( (string) ( $rule['form_field'] ?? '' ) ) ) );
		$wanted = mb_strtolower( trim( (string) ( $rule['value'] ?? '' ) ) );
		switch ( $rule['op'] ?? '' ) {
			case 'is':
				return $actual === $wanted;
			case 'is_not':
				return $actual !== $wanted;
			case 'contains':
				return str_contains( $actual, $wanted );
			case 'not_contains':
				return ! str_contains( $actual, $wanted );
			case 'empty':
				return '' === $actual;
			case 'not_empty':
				return '' !== $actual;
		}
		return false;
	}
}
