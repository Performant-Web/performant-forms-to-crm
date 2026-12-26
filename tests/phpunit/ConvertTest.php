<?php
/**
 * One value to one CRM field kind (SPEC F9).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Tests;

use Performant\FormsToCrm\Convert;
use WP_UnitTestCase;

/**
 * Every accepted and left-out case of F9's kinds table.
 */
class ConvertTest extends WP_UnitTestCase {

	const GOLD = array(
		'kind'    => 'choice',
		'options' => array(
			array(
				'value' => 'g',
				'label' => 'Gold',
			),
			array(
				'value' => 'silver',
				'label' => 'Silver',
			),
		),
	);

	const ABC = array(
		'kind'    => 'multi',
		'options' => array(
			array(
				'value' => 'a',
				'label' => 'A',
			),
			array(
				'value' => 'b',
				'label' => 'B',
			),
		),
	);

	/**
	 * Each case: the stored text, the field, and the value sent (null for left out).
	 *
	 * @return array<string, array{0: string, 1: array<string, mixed>, 2: mixed}>
	 */
	public function cases(): array {
		$number = array( 'kind' => 'number' );
		$date   = array( 'kind' => 'date' );
		$yesno  = array( 'kind' => 'yesno' );
		return array(
			'text unchanged'           => array( ' Ada ', array( 'kind' => 'text' ), ' Ada ' ),
			'v0.1 field is text'       => array( '12a', array(), '12a' ),
			'number with space, comma' => array( '1 250,5', $number, 1250.5 ),
			'number with a letter'     => array( '12a', $number, null ),
			'negative number'          => array( '-3', $number, -3 ),
			'two separators'           => array( '1.250,5', $number, null ),
			'number with a dot'        => array( '0.25', $number, 0.25 ),
			'15 digits is accepted'    => array( '123456789012345', $number, 123456789012345 ),
			'16 digits is left out'    => array( '1234567890123456', $number, null ),
			'15 digits with a dot'     => array( '1234567890.12345', $number, 1234567890.12345 ),
			'leading zeros'            => array( '007', $number, 7 ),
			'a small number'           => array( '0,0000001', $number, 0.0000001 ),
			'not a real date'          => array( '2026-02-30', $date, null ),
			'a real date'              => array( '2026-02-28', $date, '2026-02-28' ),
			'date in another format'   => array( '28/02/2026', $date, null ),
			'choice by label'          => array( 'gold ', self::GOLD, 'g' ),
			'choice by value'          => array( 'SILVER', self::GOLD, 'silver' ),
			'choice not an option'     => array( 'Bronze', self::GOLD, null ),
			'multi with an unknown'    => array( 'a, b, c', self::ABC, array( 'a', 'b' ) ),
			'multi trailing comma'     => array( 'a, b,', self::ABC, array( 'a', 'b' ) ),
			'multi none matches'       => array( 'c, d', self::ABC, null ),
			'yesno No'                 => array( 'No', $yesno, false ),
			'yesno Yes'                => array( 'Yes', $yesno, true ),
			'yesno OFF'                => array( 'OFF', $yesno, false ),
			'yesno 0'                  => array( '0', $yesno, false ),
			'yesno anything else'      => array( 'on', $yesno, true ),
			'yesno empty'              => array( '', $yesno, null ),
			'unknown kind'             => array( 'x', array( 'kind' => 'money' ), null ),
		);
	}

	/**
	 * Each case converts as F9 says.
	 *
	 * @dataProvider cases
	 * @param string               $value    The stored text.
	 * @param array<string, mixed> $field    The stored CRM field.
	 * @param mixed                $expected The value sent, null when left out.
	 */
	public function test_to_kind( string $value, array $field, $expected ): void {
		$result = Convert::to_kind( $value, $field );
		$this->assertSame( null !== $expected, $result['ok'] );
		$this->assertSame( $expected, $result['value'] );
	}

	public function test_an_option_removed_after_a_refresh_is_left_out(): void {
		$this->assertFalse( Convert::to_kind( 'gold', array( 'kind' => 'choice' ) )['ok'] );
	}
}
