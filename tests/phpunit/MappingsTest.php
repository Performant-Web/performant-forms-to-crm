<?php
/**
 * Store, validate and report on a form's mapping, through the REST routes (SPEC F2).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Tests;

use Performant\FormsToCrm\Crm\Fields;
use Performant\FormsToCrm\Mappings;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

/**
 * Covers Mappings and Rest's mapping routes with Contact Form 7's default form.
 */
class MappingsTest extends WP_UnitTestCase {

	/**
	 * The test form's id.
	 *
	 * @var int
	 */
	private int $form = 0;

	public function set_up() {
		parent::set_up();
		if ( ! defined( 'WPCF7_VERSION' ) ) {
			$this->markTestSkipped( 'Contact Form 7 is not active.' );
		}
		foreach ( array( 'perfcrm_mappings', 'perfcrm_fields', 'perfcrm_connection', 'perfcrm_token' ) as $option ) {
			delete_option( $option );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$template = \WPCF7_ContactForm::get_template();
		$template->set_title( 'Default' );
		$template->set_properties( array( 'form' => '[text* your-name] [email* your-email] [text your-subject] [textarea your-message] [acceptance your-consent] [submit]' ) );
		$this->form = $template->save();
		$this->connect( 'hubspot', array( 'firstname', 'lastname', 'company' ) );
	}

	/**
	 * Store a connection and a field list without calling the CRM.
	 *
	 * @param string   $crm  The CRM.
	 * @param string[] $keys Field keys.
	 */
	private function connect( string $crm, array $keys ): void {
		update_option( 'perfcrm_token', 'test-token-xxxxxxxxxxxxxxxxxxxx', false );
		update_option(
			'perfcrm_connection',
			array(
				'crm'   => $crm,
				'state' => 'connected',
			),
			false
		);
		Fields::store(
			array_map(
				static fn( $key ) => array(
					'key'     => $key,
					'label'   => $key,
					'builtin' => true,
				),
				$keys
			)
		);
	}

	/**
	 * Call a route.
	 *
	 * @param string               $method Method.
	 * @param string               $route  Route under our namespace.
	 * @param array<string, mixed> $params Parameters.
	 */
	private function call( string $method, string $route, array $params = array() ): WP_REST_Response {
		$request = new WP_REST_Request( $method, '/performant-crm/v1' . $route );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return rest_do_request( $request );
	}

	/**
	 * One row of a mapping.
	 *
	 * @param string $crm  The CRM field.
	 * @param string $form The form field.
	 * @return array{crm_field: string, form_field: string}
	 */
	public static function pair( string $crm, string $form ): array {
		return array(
			'crm_field'  => $crm,
			'form_field' => $form,
		);
	}

	/**
	 * Save a mapping of the test form.
	 *
	 * @param array<string, mixed> $extra Overrides.
	 */
	private function save( array $extra = array() ): WP_REST_Response {
		return $this->call(
			'POST',
			'/mappings',
			$extra + array(
				'source'      => 'cf7',
				'form_id'     => $this->form,
				'email_field' => 'your-email',
				'pairs'       => array(),
			)
		);
	}

	/**
	 * Assert a refusal naming a field, with nothing stored.
	 *
	 * @param WP_REST_Response $response The response.
	 * @param string           $field    The input named.
	 * @param mixed            $before   What the option held.
	 */
	private function assert_refused( WP_REST_Response $response, string $field, $before = false ): void {
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfcrm_invalid_mapping', $response->get_data()['code'] );
		$this->assertSame( $field, $response->get_data()['data']['field'] );
		$this->assertSame( $before, get_option( 'perfcrm_mappings' ) );
	}

	public function test_a_valid_save_stores_one_mapping(): void {
		$response = $this->save( array( 'pairs' => array( self::pair( Fields::FULLNAME, 'your-name' ) ) ) );

		$this->assertSame( 200, $response->get_status() );
		$stored = get_option( 'perfcrm_mappings' );
		$this->assertCount( 1, $stored );
		$mapping = $stored[ "cf7:{$this->form}" ];
		$this->assertSame( 'hubspot', $mapping['crm'] );
		$this->assertSame( 'keep', $mapping['existing'] );
		$this->assertTrue( $mapping['on'] );
		$this->assertNull( $mapping['consent_field'] );
		$this->assertSame( array( self::pair( Fields::FULLNAME, 'your-name' ) ), $mapping['pairs'] );
		$this->assertSame( $mapping, $response->get_data() );
	}

	public function test_pairs_to_every_kind_save_with_a_v02_list_and_not_with_a_v01_list(): void {
		$kinds  = array( 'number', 'date', 'choice', 'multi', 'yesno' );
		$fields = array();
		foreach ( $kinds as $kind ) {
			$fields[] = array(
				'key'     => "k_$kind",
				'label'   => $kind,
				'builtin' => false,
				'kind'    => $kind,
			);
		}
		$pairs = array(
			self::pair( 'k_number', 'your-subject' ),
			self::pair( 'k_date', 'your-message' ),
		);
		$old   = array( self::pair( 'firstname', 'your-name' ) );

		$first = array(
			'key'     => 'firstname',
			'label'   => 'First',
			'builtin' => true,
		);
		Fields::store( array_merge( array( $first + array( 'kind' => 'text' ) ), $fields ) );
		foreach ( $kinds as $kind ) {
			$this->assertSame( 200, $this->save( array( 'pairs' => array( self::pair( "k_$kind", 'your-subject' ) ) ) )->get_status(), $kind );
		}
		$this->assertSame( 200, $this->save( array( 'pairs' => $pairs ) )->get_status() );

		// The v0.1 list has no kinds: only its text fields are offered, a pair to any other key is refused by name.
		Fields::store( array( $first ) );
		$this->assertSame( 200, $this->save( array( 'pairs' => $old ) )->get_status() );
		$response = $this->save( array( 'pairs' => array( self::pair( 'k_date', 'your-subject' ) ) ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'pairs[0].crm_field', $response->get_data()['data']['field'] );
	}

	public function test_an_email_field_with_no_pairs_is_saved(): void {
		$this->assertSame( 200, $this->save()->get_status() );
	}

	public function test_full_name_with_first_name_is_refused(): void {
		$response = $this->save(
			array(
				'pairs' => array(
					self::pair( 'firstname', 'your-name' ),
					self::pair( Fields::FULLNAME, 'your-subject' ),
				),
			)
		);
		$this->assert_refused( $response, Fields::FULLNAME );
	}

	/**
	 * Each refusal: the overrides and the input it names.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function refusals(): array {
		return array(
			'no email'           => array( array( 'email_field' => '' ), 'email_field' ),
			'email not in form'  => array( array( 'email_field' => 'nope' ), 'email_field' ),
			'unknown crm field'  => array( array( 'pairs' => array( self::pair( 'nope', 'your-name' ) ) ), 'pairs[0].crm_field' ),
			'unknown form field' => array( array( 'pairs' => array( self::pair( 'company', 'nope' ) ) ), 'pairs[0].form_field' ),
			'crm field twice'    => array( array( 'pairs' => array( self::pair( 'company', 'your-name' ), self::pair( 'company', 'your-subject' ) ) ), 'pairs[1].crm_field' ),
			'form field twice'   => array( array( 'pairs' => array( self::pair( 'company', 'your-name' ), self::pair( 'lastname', 'your-name' ) ) ), 'pairs[1].form_field' ),
			'email in a row'     => array( array( 'pairs' => array( self::pair( 'company', 'your-email' ) ) ), 'pairs[0].form_field' ),
			'consent in a row'   => array(
				array(
					'consent_field' => 'your-consent',
					'pairs'         => array( self::pair( 'company', 'your-consent' ) ),
				),
				'pairs[0].form_field',
			),
			'consent not a box'  => array( array( 'consent_field' => 'your-name' ), 'consent_field' ),
			'bad existing'       => array( array( 'existing' => 'delete' ), 'existing' ),
			'too many pairs'     => array( array( 'pairs' => array_fill( 0, 31, self::pair( 'company', 'your-name' ) ) ), 'pairs' ),
		);
	}

	/**
	 * Each refusal names its input and stores nothing.
	 *
	 * @dataProvider refusals
	 * @param array<string, mixed> $extra Overrides.
	 * @param string               $field The input named.
	 */
	public function test_each_refusal_names_its_field_and_changes_nothing( array $extra, string $field ): void {
		$this->assert_refused( $this->save( $extra ), $field );
	}

	public function test_the_51st_mapping_is_refused(): void {
		$stored = array();
		for ( $i = 1; $i <= 50; $i++ ) {
			$stored[ 'cf7:' . ( 1000 + $i ) ] = array( 'source' => 'cf7' );
		}
		update_option( 'perfcrm_mappings', $stored, false );

		$response = $this->save();

		$this->assert_refused( $response, 'mappings', $stored );
		$this->assertSame( '50 forms can be mapped.', $response->get_data()['message'] );
	}

	public function test_replacing_one_of_50_is_allowed(): void {
		$stored = array();
		for ( $i = 1; $i <= 49; $i++ ) {
			$stored[ 'cf7:' . ( 1000 + $i ) ] = array( 'source' => 'cf7' );
		}
		update_option( 'perfcrm_mappings', $stored, false );
		$this->save();
		$this->assertSame( 200, $this->save()->get_status() );
		$this->assertCount( 50, get_option( 'perfcrm_mappings' ) );
	}

	public function test_not_connected_is_409(): void {
		delete_option( 'perfcrm_connection' );
		$response = $this->save();
		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'perfcrm_not_connected', $response->get_data()['code'] );
	}

	public function test_a_missing_form_or_unknown_source_is_400(): void {
		$this->assert_refused( $this->save( array( 'form_id' => 999999 ) ), 'form_id' );
		$this->assert_refused( $this->save( array( 'source' => 'nope' ) ), 'form_id' );
	}

	public function test_pipedrive_name_rules(): void {
		$this->connect( 'pipedrive', array( 'name', 'first_name', 'last_name', 'org' ) );
		$both = $this->save( array( 'pairs' => array( self::pair( 'name', 'your-name' ), self::pair( 'first_name', 'your-subject' ) ) ) );
		$this->assert_refused( $both, 'name' );
		$one = $this->save( array( 'pairs' => array( self::pair( 'first_name', 'your-name' ) ) ) );
		$this->assert_refused( $one, 'first_name' );
		$ok = $this->save( array( 'pairs' => array( self::pair( 'first_name', 'your-name' ), self::pair( 'last_name', 'your-subject' ) ) ) );
		$this->assertSame( 200, $ok->get_status() );
	}

	/**
	 * A rule.
	 *
	 * @param string      $field The form field.
	 * @param string      $op    The operator.
	 * @param string|null $value The value.
	 * @return array<string, string>
	 */
	private static function rule( string $field, string $op, ?string $value = null ): array {
		return array( 'form_field' => $field, 'op' => $op ) + ( null === $value ? array() : array( 'value' => $value ) ); // phpcs:ignore
	}

	public function test_rules_are_stored_and_a_v01_mapping_has_none(): void {
		$plain = $this->save();
		$this->assertSame( 200, $plain->get_status() );
		$this->assertArrayNotHasKey( 'rules', Mappings::get( 'cf7', $this->form ) );

		$this->save( array( 'rules' => array( self::rule( 'your-email', 'not_contains', '@example.com' ), self::rule( 'your-subject', 'empty' ) ) ) );
		$this->assertCount( 2, Mappings::get( 'cf7', $this->form )['rules'] );
		$this->save( array( 'rules' => array() ) );
		$this->assertArrayNotHasKey( 'rules', Mappings::get( 'cf7', $this->form ) );
	}

	public function test_rule_refusals_name_the_field_and_change_nothing(): void {
		$this->assert_refused( $this->save( array( 'rules' => array_fill( 0, 6, self::rule( 'your-name', 'not_empty' ) ) ) ), 'rules' );
		$this->assert_refused( $this->save( array( 'rules' => array( self::rule( 'nope', 'not_empty' ) ) ) ), 'rules.0.form_field' );
		$this->assert_refused( $this->save( array( 'rules' => array( self::rule( 'your-name', 'not_empty' ), self::rule( 'your-name', 'like', 'x' ) ) ) ), 'rules.1.op' );
		$this->assert_refused( $this->save( array( 'rules' => array( self::rule( 'your-name', 'is', str_repeat( 'a', 201 ) ) ) ) ), 'rules.0.value' );
		$this->assert_refused( $this->save( array( 'rules' => array( self::rule( 'your-name', 'empty', 'x' ) ) ) ), 'rules.0.value' );
	}

	public function test_attention_reports_a_missing_rule_field(): void {
		$this->save( array( 'rules' => array( self::rule( 'your-message', 'not_empty' ) ) ) );
		$mapping = Mappings::get( 'cf7', $this->form );
		$this->assertSame( array(), Mappings::attention( $mapping ) );
		$form = \WPCF7_ContactForm::get_instance( $this->form );
		$form->set_properties( array( 'form' => '[text your-name] [email your-email] [acceptance your-consent] [submit]' ) );
		$form->save();
		$this->assertSame( array( 'rule_field_missing' ), Mappings::attention( $mapping ) );
	}

	public function test_attention_reports_what_changed(): void {
		$this->save(
			array(
				'consent_field' => 'your-consent',
				'pairs'         => array( self::pair( 'company', 'your-name' ) ),
			)
		);
		$mapping = Mappings::get( 'cf7', $this->form );
		$this->assertSame( array(), Mappings::attention( $mapping ) );

		Fields::store( array() );
		$this->assertSame( array( 'crm_fields_missing' ), Mappings::attention( $mapping ) );

		$form = \WPCF7_ContactForm::get_instance( $this->form );
		$form->set_properties( array( 'form' => '[text your-name] [submit]' ) );
		$form->save();
		$this->assertContains( 'email_missing', Mappings::attention( $mapping ) );
		$this->assertContains( 'consent_missing', Mappings::attention( $mapping ) );

		wp_delete_post( $this->form, true );
		$this->assertSame( array( 'form_missing' ), Mappings::attention( $mapping ) );
		$this->assertSame( array( 'plugin_inactive' ), Mappings::attention( array( 'source' => 'gravityforms' ) ) );
	}

	public function test_delete(): void {
		$this->save();
		$this->assertSame( 200, $this->call( 'DELETE', "/mappings/cf7/{$this->form}" )->get_status() );
		$this->assertNull( Mappings::get( 'cf7', $this->form ) );
		$missing = $this->call( 'DELETE', "/mappings/cf7/{$this->form}" );
		$this->assertSame( 404, $missing->get_status() );
		$this->assertSame( 'perfcrm_not_found', $missing->get_data()['code'] );
	}

	public function test_fields_route(): void {
		$ok = $this->call( 'GET', "/forms/cf7/{$this->form}/fields" );
		$this->assertSame( 200, $ok->get_status() );
		$this->assertContains( 'your-email', array_column( $ok->get_data()['fields'], 'name' ) );
		$this->assertSame( 404, $this->call( 'GET', '/forms/cf7/999999/fields' )->get_status() );
		$this->assertSame( 404, $this->call( 'GET', '/forms/fluentforms/1/fields' )->get_status() );
	}

	public function test_roles_are_refused(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->save()->get_status() );
		$this->assertSame( 403, $this->call( 'DELETE', "/mappings/cf7/{$this->form}" )->get_status() );
		$this->assertSame( 403, $this->call( 'GET', "/forms/cf7/{$this->form}/fields" )->get_status() );
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->save()->get_status() );
		$this->assertFalse( get_option( 'perfcrm_mappings' ) );
	}
}
