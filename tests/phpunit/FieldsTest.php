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
				),
				array(
					'key'     => 'favorite_color',
					'label'   => 'Favorite_color',
					'builtin' => false,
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
				'lab_text'         => false,
				'lab_phone'        => false,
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
}
