<?php
/**
 * The request with F9's kinds, against the CRM lab (HubSpot and Pipedrive).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Tests;

use Performant\FormsToCrm\Core\Events;
use Performant\FormsToCrm\Crm\Fields;
use Performant\FormsToCrm\Diagnostics;
use Performant\FormsToCrm\Entries;
use Performant\FormsToCrm\Sender;
use Performant\FormsToCrm\Tests\Support\SendFixtures;
use WP_UnitTestCase;

require_once __DIR__ . '/Support/SendFixtures.php';

/**
 * Sender applies Convert: what fits is sent in the CRM's form, what doesn't is left out and its key kept.
 */
class SenderConvertTest extends WP_UnitTestCase {

	use SendFixtures;

	/**
	 * The form's values, by form field. The left-out ones are unique strings to look for everywhere.
	 */
	const VALUES = array(
		'your-name'   => 'Ada Lovelace',
		'f-number'    => '12a-leftout-number',
		'f-date'      => '2026-02-30',
		'f-choice'    => 'Gold',
		'f-multi'     => 'a, b, c',
		'f-yesno'     => 'No',
		'f-employees' => '1 250,5',
	);

	public function set_up() {
		parent::set_up();
		$this->set_up_sending();
	}

	public function tear_down() {
		$this->tear_down_sending();
		parent::tear_down();
	}

	/**
	 * Store a v0.2 field list and pair each non-text field.
	 *
	 * @param array<string, string> $pairs Form field => CRM field key.
	 */
	private function map_kinds( array $pairs ): void {
		Fields::store(
			array(
				$this->field( 'firstname', 'text' ),
				$this->field( 'lastname', 'text' ),
				$this->field( 'age', 'number' ),
				$this->field( 'employees', 'number' ),
				$this->field( 'start', 'date' ),
				$this->field( 'level', 'choice', array( array( '7', 'Gold' ), array( '8', 'Silver' ) ) ),
				$this->field( 'tags', 'multi', array( array( '1', 'a' ), array( '2', 'b' ) ) ),
				$this->field( 'optin', 'yesno' ),
			)
		);
		$mappings = (array) get_option( 'perfcrm_mappings' );
		foreach ( $pairs as $form_field => $crm_field ) {
			$mappings['cf7:1']['pairs'][] = array(
				'form_field' => $form_field,
				'crm_field'  => $crm_field,
			);
		}
		update_option( 'perfcrm_mappings', $mappings, false );
	}

	/**
	 * One stored CRM field, labelled with its key in capitals.
	 *
	 * @param string               $key     The key.
	 * @param string               $kind    The kind.
	 * @param array<int, string[]> $options Each option's value and label, for choice and multi.
	 * @return array<string, mixed>
	 */
	private function field( string $key, string $kind, array $options = array() ): array {
		$field = array(
			'key'     => $key,
			'label'   => strtoupper( $key ),
			'builtin' => false,
			'kind'    => $kind,
		);
		foreach ( $options as $option ) {
			$field['options'][] = array(
				'value' => $option[0],
				'label' => $option[1],
			);
		}
		return $field;
	}

	/**
	 * Try an entry and read it back.
	 *
	 * @param array<string, string> $values Form field => value.
	 * @return array{0: string, 1: array<string, string|null>}
	 */
	private function send( array $values ): array {
		$id     = $this->queue( $values );
		$result = Sender::try( (array) Entries::get( $id ) );
		return array( $result, (array) Entries::get( $id ) );
	}

	public function test_hubspot_sends_each_kind_as_text_and_leaves_out_what_does_not_fit(): void {
		$this->map_kinds(
			array(
				'f-number'    => 'age',
				'f-employees' => 'employees',
				'f-date'      => 'start',
				'f-choice'    => 'level',
				'f-multi'     => 'tags',
				'f-yesno'     => 'optin',
			)
		);
		list( $r, $entry ) = $this->send( self::VALUES );
		$this->assertSame( 'sent', $r );
		$this->assertSame(
			array(
				'email'     => 'ada@example.com',
				'firstname' => 'Ada',
				'lastname'  => 'Lovelace',
				'employees' => '1250.5',
				'level'     => '7',
				'tags'      => '1;2',
				'optin'     => 'false',
			),
			$this->requests()[0]['body']['properties']
		);
		$this->assertSame( 'sent', $entry['status'] );
		$this->assertSame( '["age","start"]', $entry['left_out'] );
		$this->assertNoLeftOutValue( $entry );
	}

	public function test_hubspot_sends_numbers_as_plain_digits_never_in_exponent_form(): void {
		$this->map_kinds(
			array(
				'f-number'    => 'age',
				'f-employees' => 'employees',
			)
		);
		list( , $entry ) = $this->send(
			array_replace(
				self::VALUES,
				array(
					'f-number'    => '1234567890.12345',
					'f-employees' => '0,0000001',
				)
			)
		);

		$properties = $this->requests()[0]['body']['properties'];
		$this->assertSame( '1234567890.12345', $properties['age'] );
		$this->assertSame( '0.0000001', $properties['employees'] );
		$this->assertSame( 'sent', $entry['status'] );
	}

	public function test_a_key_is_left_out_once_however_many_pairs_fail(): void {
		$this->map_kinds( array( 'f-number' => 'age' ) );
		$mappings                     = (array) get_option( 'perfcrm_mappings' );
		$mappings['cf7:1']['pairs'][] = array(
			'form_field' => 'f-other',
			'crm_field'  => 'age',
		);
		update_option( 'perfcrm_mappings', $mappings, false );
		list( , $entry ) = $this->send( self::VALUES + array( 'f-other' => 'x' ) );
		$this->assertArrayNotHasKey( 'age', $this->requests()[0]['body']['properties'] );
		$this->assertSame( 'sent', $entry['status'] );
		$this->assertSame( '["age"]', $entry['left_out'] );
	}

	public function test_every_non_text_value_left_out_is_still_sent_with_the_email(): void {
		$this->map_kinds(
			array(
				'f-number' => 'age',
				'f-date'   => 'start',
			)
		);
		list( $r, $entry ) = $this->send(
			array(
				'f-number' => '12a-leftout-number',
				'f-date'   => '2026-02-30',
			)
		);
		$this->assertSame( 'sent', $r );
		$this->assertSame( array( 'email' => 'ada@example.com' ), $this->requests()[0]['body']['properties'] );
		$this->assertSame( '["age","start"]', $entry['left_out'] );
		$this->assertNoLeftOutValue( $entry );
	}

	public function test_an_empty_non_text_value_is_not_sent_nor_left_out(): void {
		$this->map_kinds( array( 'f-yesno' => 'optin' ) );
		list( , $entry ) = $this->send(
			array(
				'your-name' => 'Ada Lovelace',
				'f-yesno'   => ' ',
			)
		);
		$this->assertArrayNotHasKey( 'optin', $this->requests()[0]['body']['properties'] );
		$this->assertNull( $entry['left_out'] );
	}

	public function test_a_v01_mapping_of_text_fields_sends_the_v01_request(): void {
		list( , $entry ) = $this->send( array( 'your-name' => 'Ada Lovelace' ) );
		$this->assertSame(
			array(
				'email'     => 'ada@example.com',
				'firstname' => 'Ada',
				'lastname'  => 'Lovelace',
			),
			$this->requests()[0]['body']['properties']
		);
		$this->assertNull( $entry['left_out'] );
	}

	public function test_pipedrive_sends_typed_custom_fields(): void {
		$this->use_pipedrive();
		$this->map_kinds(
			array(
				'f-number'    => 'age',
				'f-employees' => 'employees',
				'f-date'      => 'start',
				'f-choice'    => 'level',
				'f-multi'     => 'tags',
			)
		);
		list( $r, $entry ) = $this->send( array_replace( self::pipedrive_values(), array( 'f-date' => '2026-02-28' ) ) );
		$this->assertSame( 'sent', $r );
		$post = $this->requests()[1];
		$this->assertSame( '/api/v2/persons', $post['path'] );
		$this->assertSame(
			array(
				'employees' => 1250.5,
				'start'     => '2026-02-28',
				'level'     => 7,
				'tags'      => array( 1, 2 ),
			),
			$post['body']['custom_fields']
		);
		$this->assertSame( '["age"]', $entry['left_out'] );
		$this->assertNoLeftOutValue( $entry );
	}

	public function test_a_filter_keeps_a_converted_value_s_type(): void {
		$this->use_pipedrive();
		$this->map_kinds(
			array(
				'f-employees' => 'employees',
				'f-choice'    => 'level',
			)
		);
		add_filter(
			'perfcrm_request_properties',
			static function ( array $properties ) {
				$properties['employees'] = 'not a number';
				$properties['level']     = 8;
				return $properties;
			}
		);
		$this->send( self::pipedrive_values() );
		$this->assertSame( array( 'level' => 8 ), $this->requests()[1]['body']['custom_fields'] );
	}

	/**
	 * The values without the name, whose pair is HubSpot's full-name split.
	 *
	 * @return array<string, string>
	 */
	private static function pipedrive_values(): array {
		$values = self::VALUES;
		unset( $values['your-name'] );
		return $values;
	}

	/**
	 * No left-out value is in the row, the requests, the event log or the diagnostics block.
	 *
	 * @param array<string, string|null> $entry The row.
	 */
	private function assertNoLeftOutValue( array $entry ): void {
		$places = array(
			'row'         => (string) wp_json_encode( $entry ),
			'requests'    => (string) wp_json_encode( $this->requests() ),
			'event log'   => (string) wp_json_encode( Events::lines( 100 ) ),
			'diagnostics' => Diagnostics::text(),
		);
		foreach ( $places as $place => $text ) {
			$this->assertStringNotContainsString( '12a-leftout-number', $text, $place );
			$this->assertStringNotContainsString( '2026-02-30', $text, $place );
		}
	}
}
