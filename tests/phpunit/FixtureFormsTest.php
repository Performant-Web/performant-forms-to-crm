<?php
/**
 * The product fixture's lab forms (SPEC §12): one in each form plugin, found or created idempotently.
 *
 * @package Performant\FormsToCrm
 */

use Performant\FormsToCrm\Forms;

/**
 * Checks the fixture's forms as the integrations list them.
 */
class FixtureFormsTest extends WP_UnitTestCase {

	/**
	 * The fixture file, shared with Playwright.
	 */
	private const FIXTURE = __DIR__ . '/../fixtures/forms-to-crm.php';

	/**
	 * Skip unless all three form plugins are active.
	 */
	public function set_up(): void {
		parent::set_up();
		if ( ! defined( 'WPCF7_VERSION' ) || ! defined( 'WPFORMS_VERSION' ) || ! defined( 'FLUENTFORM_VERSION' ) ) {
			$this->markTestSkipped( 'Contact Form 7, WPForms and Fluent Forms must all be active.' );
		}
	}

	/**
	 * Run the fixture as Playwright does, optionally with some sources reported inactive.
	 *
	 * @param string[] $inactive Sources to leave out.
	 * @return array<string, int>
	 */
	private function run_fixture( array $inactive = array() ): array {
		$perfcrm_inactive = $inactive;
		return require self::FIXTURE;
	}

	/**
	 * How many forms each active integration lists.
	 *
	 * @return array<string, int>
	 */
	private function form_counts(): array {
		$counts = array();
		foreach ( Forms::all() as $source => $integration ) {
			$counts[ $source ] = count( $integration->forms() );
		}
		return $counts;
	}

	public function test_returns_one_form_id_per_plugin(): void {
		$ids  = $this->run_fixture();
		$keys = array_keys( $ids );
		sort( $keys );
		$expected = array( 'cf7', 'fluentforms', 'wpforms' );
		if ( function_exists( 'load_formidable_forms' ) ) {
			$expected[] = 'formidable';
		}
		if ( defined( 'Ninja_Forms::VERSION' ) ) {
			$expected[] = 'ninjaforms';
		}
		sort( $expected );
		$this->assertSame( $expected, $keys );
		foreach ( $ids as $id ) {
			$this->assertGreaterThan( 0, $id );
		}
	}

	public function test_each_form_is_listed_under_its_title(): void {
		$ids    = $this->run_fixture();
		$titles = array(
			'cf7'         => 'Lab form (Contact Form 7)',
			'wpforms'     => 'Lab form (WPForms)',
			'fluentforms' => 'Lab form (Fluent Forms)',
			'formidable'  => 'Lab form (Formidable Forms)',
			'ninjaforms'  => 'Lab form (Ninja Forms)',
		);
		foreach ( $ids as $source => $id ) {
			$listed = wp_list_pluck( Forms::get( $source )->forms(), 'title', 'id' );
			$this->assertSame( $titles[ $source ], $listed[ $id ] );
		}
	}

	public function test_offered_fields_are_the_five_without_the_file_field(): void {
		foreach ( $this->run_fixture() as $source => $id ) {
			$fields = Forms::get( $source )->fields( $id );
			if ( 'formidable' === $source || 'ninjaforms' === $source ) {
				// Also a dropdown and a date, so seven without the file field.
				$this->assertCount( 7, $fields, $source );
				$this->assertSame( array( false, false, false, false, false, false, true ), wp_list_pluck( $fields, 'consent' ), $source );
				continue;
			}
			$this->assertCount( 5, $fields, $source );
			$this->assertSame( array( false, false, false, false, true ), wp_list_pluck( $fields, 'consent' ), $source );
		}
	}

	public function test_contact_form_7_and_fluent_forms_name_their_fields(): void {
		$ids = $this->run_fixture();
		foreach ( array( 'cf7', 'fluentforms' ) as $source ) {
			$names = wp_list_pluck( Forms::get( $source )->fields( $ids[ $source ] ), 'name' );
			$this->assertSame( array( 'name', 'email', 'phone', 'message', 'consent' ), $names, $source );
		}
	}

	public function test_second_run_returns_the_same_ids_and_creates_nothing(): void {
		$first  = $this->run_fixture();
		$counts = $this->form_counts();
		$this->assertSame( $first, $this->run_fixture() );
		$this->assertSame( $counts, $this->form_counts() );
	}

	public function test_inactive_plugin_key_is_absent(): void {
		$ids = $this->run_fixture( array( 'wpforms' ) );
		$this->assertArrayNotHasKey( 'wpforms', $ids );
		$this->assertArrayHasKey( 'cf7', $ids );
		$this->assertArrayHasKey( 'fluentforms', $ids );
	}
}
