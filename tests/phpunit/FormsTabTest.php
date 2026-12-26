<?php
/**
 * The Forms tab's list, states and mapping editor, as rendered HTML (SPEC F2, F1).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Tests;

use Performant\FormsToCrm\Admin\FormsTab;
use Performant\FormsToCrm\Crm\Fields;
use Performant\FormsToCrm\Integrations\ContactForm7;
use Performant\FormsToCrm\Integrations\Integration;
use WP_UnitTestCase;

/**
 * Each line of F2's states table, the editor's offers and the tab's query budget.
 */
class FormsTabTest extends WP_UnitTestCase {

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
		foreach ( \WPCF7_ContactForm::find() as $old ) {
			wp_delete_post( $old->id(), true );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->form = $this->cf7_form( 'Contact', '[text* your-name] [email* your-email] [text your-subject] [file your-file] [password your-password] [acceptance your-consent] [submit]' );
		update_option( 'perfcrm_token', 'test-token-xxxxxxxxxxxxxxxxxxxx', false );
		update_option(
			'perfcrm_connection',
			array(
				'crm'   => 'hubspot',
				'state' => 'connected',
			),
			false
		);
		Fields::store( array( self::crm_field( 'firstname', 'First name', true ), self::crm_field( 'favorite_color', 'Favorite color', false ) ) );
	}

	/**
	 * One stored CRM field.
	 *
	 * @param string $key     Key.
	 * @param string $label   Label.
	 * @param bool   $builtin Built in.
	 * @return array{key:string, label:string, builtin:bool}
	 */
	private static function crm_field( string $key, string $label, bool $builtin ): array {
		return compact( 'key', 'label', 'builtin' );
	}

	/**
	 * One row.
	 *
	 * @param string $crm_field  CRM field.
	 * @param string $form_field Form field.
	 * @return array{crm_field:string, form_field:string}
	 */
	private static function pair( string $crm_field, string $form_field ): array {
		return compact( 'crm_field', 'form_field' );
	}

	/**
	 * A Contact Form 7 form.
	 *
	 * @param string $title Title.
	 * @param string $body  Form template.
	 */
	private function cf7_form( string $title, string $body ): int {
		$template = \WPCF7_ContactForm::get_template();
		$template->set_title( $title );
		$template->set_properties( array( 'form' => $body ) );
		return (int) $template->save();
	}

	/**
	 * Store one mapping as it would be saved.
	 *
	 * @param array<string, mixed> $changes What differs from a valid mapping.
	 * @param int                  $form_id The form.
	 * @param string               $source  The source.
	 */
	private function map( array $changes = array(), int $form_id = 0, string $source = 'cf7' ): void {
		$form_id                   = $form_id ? $form_id : $this->form;
		$all                       = (array) get_option( 'perfcrm_mappings', array() );
		$all[ "$source:$form_id" ] = $changes + array(
			'crm'           => 'hubspot',
			'source'        => $source,
			'form_id'       => $form_id,
			'on'            => true,
			'email_field'   => 'your-email',
			'consent_field' => null,
			'existing'      => 'keep',
			'pairs'         => array( self::pair( 'firstname', 'your-name' ) ),
		);
		update_option( 'perfcrm_mappings', $all, false );
	}

	/**
	 * The tab's HTML.
	 *
	 * @param array<string, Integration>|null $integrations The integrations, or null for the active ones.
	 * @param string                          $edit         The form to edit.
	 */
	private function html( ?array $integrations = null, string $edit = '' ): string {
		ob_start();
		FormsTab::render( $integrations, $edit );
		return (string) ob_get_clean();
	}

	public function test_an_unmapped_form_shows_not_mapped_and_a_mapped_one_on_or_off() {
		$other = $this->cf7_form( 'Booking', '[email* mail] [submit]' );
		$this->map( array( 'on' => false ), $other );
		$html = $this->html();
		$this->assertMatchesRegularExpression( '/data-perfcrm-form="cf7:' . $this->form . '"><td>Contact<\/td><td>Contact Form 7<\/td><td>Not mapped/', $html );
		$this->assertMatchesRegularExpression( '/data-perfcrm-form="cf7:' . $other . '"><td>Booking<\/td><td>Contact Form 7<\/td><td>Off/', $html );
		$this->map();
		$this->assertMatchesRegularExpression( '/cf7:' . $this->form . '"><td>Contact<\/td><td>Contact Form 7<\/td><td>On<\/td>/', $this->html() );
	}

	public function test_not_connected_shows_connect_first_and_kept_mappings_with_delete_only() {
		$this->map();
		delete_option( 'perfcrm_connection' );
		$html = $this->html();
		$this->assertStringContainsString( 'Connect your CRM first.', $html );
		$this->assertStringContainsString( 'tab=connection', $html );
		$this->assertStringContainsString( 'data-perfcrm-method="DELETE"', $html );
		$this->assertStringNotContainsString( 'edit=cf7', $html, 'No Map or Edit while not connected.' );
	}

	public function test_no_supported_form_plugin_active() {
		$this->assertStringContainsString( 'No supported form plugin is active. This version works with Contact Form 7, WPForms, Fluent Forms, Ninja Forms and Formidable Forms.', $this->html( array() ) );
	}

	public function test_an_active_plugin_with_no_forms() {
		wp_delete_post( $this->form, true );
		$this->assertStringContainsString( 'No forms found in Contact Form 7.', $this->html() );
	}

	public function test_a_mapping_whose_plugin_is_inactive_or_form_deleted_has_delete_only() {
		$this->map();
		$html = $this->html( array() );
		$this->assertStringContainsString( 'Contact Form 7 is not active', $html );
		$this->assertStringContainsString( '/mappings/cf7/' . $this->form, $html );

		$gone = $this->cf7_form( 'Old', '[email* mail]' );
		$this->map(
			array(
				'email_field' => 'mail',
				'pairs'       => array(),
			),
			$gone
		);
		wp_delete_post( $gone, true );
		$html = $this->html();
		$this->assertStringContainsString( 'Form not found', $html );
		$this->assertStringContainsString( '/mappings/cf7/' . $gone, $html );
		$this->assertStringNotContainsString( 'edit=cf7%3A' . $gone, $html );
	}

	public function test_an_unsupported_version_is_named_and_its_forms_not_listed() {
		$double = new class() implements Integration {
			public function source(): string {
				return 'cf7';
			}
			public function label(): string {
				return 'Contact Form 7';
			}
			public function is_active(): bool {
				return true;
			}
			public function is_supported(): bool {
				return false;
			}
			public function forms(): array {
				return ( new ContactForm7() )->forms();
			}
			public function fields( int $form_id ): ?array {
				return null;
			}
			public function listen( callable $handler ): void {}
		};
		$html   = $this->html( array( 'cf7' => $double ) );
		$this->assertStringContainsString( 'Contact Form 7 is active, but this version is not supported', $html );
		$this->assertStringNotContainsString( 'data-perfcrm-form=', $html );
	}

	public function test_a_rule_on_a_removed_field_needs_attention_and_says_why() {
		$this->map(
			array(
				'rules' => array(
					array(
						'form_field' => 'gone',
						'op'         => 'empty',
					),
				),
			)
		);
		// esc_html encodes the apostrophe; the owner reads the decoded text.
		$html = html_entity_decode( $this->html() );
		$this->assertStringContainsString( 'Needs attention', $html );
		$this->assertStringContainsString( "A rule's field no longer exists in this form", $html );
	}

	public function test_a_missing_email_needs_attention_without_the_rule_text() {
		$this->map( array( 'email_field' => 'old-email' ) );
		$html = html_entity_decode( $this->html() );
		$this->assertStringContainsString( 'Needs attention', $html );
		$this->assertStringNotContainsString( "A rule's field no longer exists", $html );
	}

	public function test_a_removed_email_or_consent_field_needs_attention_and_is_marked() {
		$this->map(
			array(
				'email_field'   => 'old-email',
				'consent_field' => 'old-consent',
			)
		);
		$this->assertStringContainsString( 'Needs attention', $this->html() );
		$editor = $this->html( null, 'cf7:' . $this->form );
		$this->assertStringContainsString( 'The email field no longer exists in this form', $editor );
		$this->assertStringContainsString( 'The consent field no longer exists in this form', $editor );
	}

	public function test_a_crm_field_removed_from_the_field_list_is_marked() {
		$this->map( array( 'pairs' => array( self::pair( 'gone_field', 'your-name' ) ) ) );
		$this->assertStringContainsString( 'Needs attention', $this->html() );
		$editor = $this->html( null, 'cf7:' . $this->form );
		$this->assertStringContainsString( 'This field no longer exists in HubSpot', $editor );
		$this->assertStringContainsString( '<option value="gone_field" selected>gone_field</option>', $editor );
	}

	public function test_a_removed_paired_form_field_has_no_mark() {
		$this->map( array( 'pairs' => array( self::pair( 'firstname', 'removed-field' ) ) ) );
		$this->assertStringNotContainsString( 'Needs attention', $this->html() );
		$this->assertStringNotContainsString( 'perfcrm-gone', $this->html( null, 'cf7:' . $this->form ) );
	}

	public function test_the_editor_never_offers_file_or_password_fields() {
		$editor = $this->html( null, 'cf7:' . $this->form );
		$this->assertStringContainsString( 'value="your-email"', $editor );
		$this->assertStringNotContainsString( 'your-file', $editor );
		$this->assertStringNotContainsString( 'your-password', $editor );
	}

	public function test_the_hubspot_editor_offers_full_name_first_grouped_and_the_consent_choice() {
		$editor = $this->html( null, 'cf7:' . $this->form );
		$this->assertStringContainsString( 'Full name (split into first and last name)', $editor );
		$this->assertMatchesRegularExpression( '/<optgroup label="Built in"><option value="perfcrm:fullname">/', $editor );
		$this->assertStringContainsString( '<optgroup label="Custom"><option value="favorite_color">', $editor );
		$this->assertMatchesRegularExpression( '/name="consent_field"><option value="">No condition<\/option><option value="your-consent">your-consent<\/option><\/select>/', $editor );
		$this->assertMatchesRegularExpression( '/value="keep" checked=\'checked\'/', $editor );
		$this->assertMatchesRegularExpression( '/name="on" value="1" checked=\'checked\'/', $editor );
	}

	public function test_thirty_rows_disable_add_a_field() {
		$pairs = array_fill( 0, 30, self::pair( 'firstname', 'your-name' ) );
		$this->map( array( 'pairs' => $pairs ) );
		$editor = $this->html( null, 'cf7:' . $this->form );
		$this->assertStringContainsString( 'data-perfcrm-add disabled=\'disabled\'', $editor );
		$this->assertStringContainsString( '<span data-perfcrm-max>30 fields at most</span>', $editor );
	}

	public function test_the_list_stays_within_twelve_queries_of_ours() {
		global $wpdb;
		if ( ! defined( 'SAVEQUERIES' ) ) {
			define( 'SAVEQUERIES', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own constant.
		}
		if ( ! SAVEQUERIES ) {
			$this->markTestSkipped( 'SAVEQUERIES is defined false.' );
		}
		$this->map();
		wp_cache_flush();
		$wpdb->queries = array();
		$this->html();
		$ours = array_filter(
			$wpdb->queries,
			static fn( $query ) => 1 === preg_match( '/Performant\\\\FormsToCrm\\\\(?!Tests\\\\)/', (string) $query[2] )
		);
		$this->assertLessThanOrEqual( 12, count( $ours ) );
	}
}
