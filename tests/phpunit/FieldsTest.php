<?php
/**
 * Which HubSpot fields can be mapped (SPEC F1).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Tests;

use Performant\FormsToCrm\Crm\Fields;
use WP_UnitTestCase;

/**
 * Covers Crm\Fields.
 */
class FieldsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( 'perfcrm_fields' );
		delete_option( 'perfcrm_connection' );
	}

	/**
	 * A HubSpot property.
	 *
	 * @param string               $name  Name.
	 * @param array<string, mixed> $extra Overrides.
	 * @return array<string, mixed>
	 */
	private function property( string $name, array $extra = array() ): array {
		return array_replace_recursive(
			array(
				'name'                 => $name,
				'label'                => ucfirst( $name ),
				'type'                 => 'string',
				'hidden'               => false,
				'calculated'           => false,
				'modificationMetadata' => array( 'readOnlyValue' => false ),
			),
			$extra
		);
	}

	public function test_only_visible_writable_strings_other_than_email_are_kept(): void {
		$fields = Fields::from_hubspot(
			array(
				$this->property( 'firstname', array( 'hubspotDefined' => true ) ),
				$this->property( 'favorite_color' ),
				$this->property( 'email' ),
				$this->property( 'lifecyclestage', array( 'type' => 'enumeration' ) ),
				$this->property( 'secret_flag', array( 'hidden' => true ) ),
				$this->property( 'score', array( 'calculated' => true ) ),
				$this->property( 'hs_object_id', array( 'modificationMetadata' => array( 'readOnlyValue' => true ) ) ),
				'not an array',
			)
		);

		$this->assertSame(
			array(
				array(
					'key'     => 'firstname',
					'label'   => 'Firstname',
					'builtin' => true,
					'kind'    => 'text',
				),
				array(
					'key'     => 'favorite_color',
					'label'   => 'Favorite_color',
					'builtin' => false,
					'kind'    => 'text',
				),
			),
			$fields
		);
	}

	public function test_the_recorded_answer_gives_eight_fields(): void {
		$answer = json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/e2e/fixtures/crm-lab/hubspot/properties-200.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local fixture.
		$this->assertCount( 8, Fields::from_hubspot( $answer['body']['results'] ) );
	}

	public function test_full_name_is_offered_for_hubspot_and_not_stored(): void {
		Fields::store( array( array( 'key' => 'firstname', 'label' => 'First name', 'builtin' => true ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertSame( array( 'firstname' ), array_column( Fields::mappable(), 'key' ), 'Not connected: no full name.' );

		update_option( 'perfcrm_connection', array( 'crm' => 'hubspot', 'state' => 'connected' ), false ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		$this->assertSame( array( 'firstname', Fields::FULLNAME ), array_column( Fields::mappable(), 'key' ) );
		$this->assertSame( 'Full name (split into first and last name)', Fields::mappable()[1]['label'] );
		$this->assertCount( 1, Fields::stored() );
	}

	public function test_pipedrive_offers_built_ins_and_text_and_phone_custom_fields(): void {
		$keys = array();
		foreach ( array( 'page1', 'page2' ) as $page ) {
			$answer = json_decode( (string) file_get_contents( dirname( __DIR__ ) . "/e2e/fixtures/crm-lab/pipedrive/person-fields-{$page}-derived.json" ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local fixture.
			foreach ( Fields::from_pipedrive( $answer['body']['data'] ) as $field ) {
				$keys[ $field['key'] ] = $field['builtin'];
			}
		}
		$this->assertSame(
			array(
				'name'             => true,
				'first_name'       => true,
				'last_name'        => true,
				'phone'            => true,
				'lab_varchar'      => false,
				'lab_varchar_auto' => false,
				'lab_enum'         => false,
				'lab_text'         => false,
				'lab_phone'        => false,
				'lab_date'         => false,
				'lab_double'       => false,
			),
			$keys
		);
	}

	public function test_pipedrive_never_offers_email(): void {
		$item = array(
			'key'        => 'email',
			'name'       => 'Email',
			'field_type' => 'varchar',
		);
		$this->assertSame( array(), Fields::from_pipedrive( array( $item, 'junk' ) ) );
	}

	/**
	 * A recorded lab answer.
	 *
	 * @param string $path Path under crm-lab/.
	 * @return array<int, mixed>
	 */
	private function lab( string $path ): array {
		$answer = json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/e2e/fixtures/crm-lab/' . $path ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local fixture.
		return $answer['body']['results'] ?? $answer['body']['data'];
	}

	/**
	 * Fields by key.
	 *
	 * @param array<int, array<string, mixed>> $fields Fields.
	 * @return array<string, array<string, mixed>>
	 */
	private function by_key( array $fields ): array {
		return array_column( $fields, null, 'key' );
	}

	public function test_hubspot_kinds_list_puts_each_field_in_its_kind_with_options_in_order(): void {
		$fields = $this->by_key( Fields::from_hubspot( $this->lab( 'hubspot/properties-kinds-200-derived.json' ) ) );

		$kinds = array_map(
			static function ( $field ) {
				return $field['kind'];
			},
			$fields
		);
		$this->assertSame(
			array(
				'firstname'  => 'text',
				'lab_number' => 'number',
				'lab_date'   => 'date',
				'lab_choice' => 'choice',
				'lab_radio'  => 'choice',
				'lab_multi'  => 'multi',
				'lab_yesno'  => 'yesno',
				'lab_bool'   => 'yesno',
			),
			$kinds
		);
		$this->assertSame( array( 'small', 'large', 'huge' ), array_column( $fields['lab_choice']['options'], 'value' ) );
		$this->assertSame( array( 'Small', 'Large', 'Huge' ), array_column( $fields['lab_choice']['options'], 'label' ) );
		$this->assertSame( array( 'red', 'green', 'blue' ), array_column( $fields['lab_multi']['options'], 'value' ) );
		$this->assertArrayNotHasKey( 'options', $fields['lab_number'] );
		$this->assertArrayNotHasKey( 'email', $fields );
		$this->assertArrayNotHasKey( 'lab_datetime', $fields );
		$this->assertArrayNotHasKey( 'lab_file', $fields );
	}

	public function test_pipedrive_kinds_list_puts_each_field_in_its_kind_with_options_in_order(): void {
		$fields = $this->by_key( Fields::from_pipedrive( $this->lab( 'pipedrive/person-fields-kinds-derived.json' ) ) );

		$this->assertSame( array( 'name', 'phone', 'lab_varchar', 'lab_double', 'lab_int', 'lab_date', 'lab_enum', 'lab_set' ), array_keys( $fields ) );
		$this->assertSame( 'number', $fields['lab_double']['kind'] );
		$this->assertSame( 'number', $fields['lab_int']['kind'] );
		$this->assertSame( 'date', $fields['lab_date']['kind'] );
		$this->assertSame( 'choice', $fields['lab_enum']['kind'] );
		$this->assertSame( 'multi', $fields['lab_set']['kind'] );
		$this->assertSame(
			array(
				array( 'value' => '11', 'label' => 'Small' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				array( 'value' => '12', 'label' => 'Large' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			),
			$fields['lab_enum']['options']
		);
	}

	public function test_a_field_with_unreadable_or_too_many_options_is_not_offered(): void {
		$many = array();
		for ( $i = 0; $i <= Fields::MAX_OPTIONS; $i++ ) {
			$many[] = array( 'value' => "v{$i}", 'label' => "V{$i}" ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		}
		$select = array( 'type' => 'enumeration', 'fieldType' => 'select' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$fields = Fields::from_hubspot(
			array(
				$this->property( 'too_many', $select + array( 'options' => $many ) ),
				$this->property( 'no_options', $select ),
				$this->property( 'bad_options', $select + array( 'options' => array( 'junk' ) ) ),
				$this->property( 'fine', $select + array( 'options' => array( array( 'value' => 'a', 'label' => 'A' ) ) ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			)
		);
		$this->assertSame( array( 'fine' ), array_column( $fields, 'key' ) );
	}

	public function test_a_v01_stored_list_offers_text_only_until_it_has_kinds(): void {
		update_option( Fields::OPTION, array( 'fields' => array( array( 'key' => 'firstname', 'label' => 'First', 'builtin' => true ) ) ), false ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertFalse( Fields::has_kinds() );
		$this->assertSame( array( 'firstname' ), array_column( Fields::mappable(), 'key' ) );

		Fields::store( Fields::from_hubspot( $this->lab( 'hubspot/properties-kinds-200-derived.json' ) ) );
		$this->assertTrue( Fields::has_kinds() );
		$this->assertSame(
			array( 'firstname', 'lab_number', 'lab_date', 'lab_choice', 'lab_radio', 'lab_multi', 'lab_yesno', 'lab_bool' ),
			array_column( Fields::mappable(), 'key' )
		);
		$this->assertSame( 'multi', $this->by_key( Fields::mappable() )['lab_multi']['kind'] );
	}
}
