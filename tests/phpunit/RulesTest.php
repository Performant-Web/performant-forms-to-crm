<?php
/**
 * The "only send when" rules (SPEC F10).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Tests;

use Performant\FormsToCrm\Rules;
use WP_UnitTestCase;

/**
 * Each operator, true and false, through a fake reader.
 */
class RulesTest extends WP_UnitTestCase {

	/**
	 * Evaluate one rule against the given submitted values.
	 *
	 * @param string               $op     The operator.
	 * @param string|null          $value  The rule's value.
	 * @param array<string, mixed> $fields Submitted values.
	 */
	private function pass( string $op, ?string $value, array $fields ): bool {
		$rule = array(
			'form_field' => 'country',
			'op'         => $op,
		);
		if ( null !== $value ) {
			$rule['value'] = $value;
		}
		return Rules::pass( array( $rule ), static fn( string $name ) => $fields[ $name ] ?? null );
	}

	public function test_is(): void {
		$this->assertTrue( $this->pass( 'is', 'Canada', array( 'country' => 'canada' ) ) );
		$this->assertFalse( $this->pass( 'is', 'Canada', array( 'country' => 'France' ) ) );
	}

	public function test_is_not(): void {
		$this->assertTrue( $this->pass( 'is_not', 'Canada', array( 'country' => 'France' ) ) );
		$this->assertFalse( $this->pass( 'is_not', 'Canada', array( 'country' => ' CANADA ' ) ) );
	}

	public function test_contains(): void {
		$this->assertTrue( $this->pass( 'contains', 'EXAMPLE', array( 'country' => 'a@example.com' ) ) );
		$this->assertFalse( $this->pass( 'contains', 'nope', array( 'country' => 'a@example.com' ) ) );
	}

	public function test_not_contains(): void {
		$this->assertTrue( $this->pass( 'not_contains', '@example.com', array( 'country' => 'a@test.org' ) ) );
		$this->assertFalse( $this->pass( 'not_contains', '@EXAMPLE.com', array( 'country' => 'a@example.com' ) ) );
	}

	public function test_empty_and_not_empty(): void {
		$this->assertTrue( $this->pass( 'empty', null, array( 'country' => '  ' ) ) );
		$this->assertFalse( $this->pass( 'empty', null, array( 'country' => 'x' ) ) );
		$this->assertTrue( $this->pass( 'not_empty', null, array( 'country' => 'x' ) ) );
		$this->assertFalse( $this->pass( 'not_empty', null, array() ) );
	}

	public function test_an_array_is_joined_with_a_comma_and_space(): void {
		$this->assertTrue( $this->pass( 'is', 'red, blue', array( 'country' => array( 'Red', 'Blue' ) ) ) );
	}

	public function test_an_unreadable_field_counts_as_empty(): void {
		$this->assertTrue( $this->pass( 'empty', null, array() ) );
		$this->assertFalse( $this->pass( 'contains', 'x', array() ) );
	}

	public function test_all_rules_must_hold(): void {
		$rules = array(
			array(
				'form_field' => 'a',
				'op'         => 'not_empty',
			),
			array(
				'form_field' => 'b',
				'op'         => 'empty',
			),
		);
		$this->assertTrue( Rules::pass( $rules, static fn( string $n ) => 'a' === $n ? 'x' : '' ) );
		$this->assertFalse( Rules::pass( $rules, static fn() => 'x' ) );
	}
}
