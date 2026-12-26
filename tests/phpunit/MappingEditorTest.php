<?php
/**
 * The mapping editor's rule rows, as rendered HTML (SPEC F10).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Tests;

use Performant\FormsToCrm\Admin\MappingEditor;
use Performant\FormsToCrm\Integrations\ContactForm7;
use WP_UnitTestCase;

/**
 * A stored rule whose field has left the form.
 */
class MappingEditorTest extends WP_UnitTestCase {

	/**
	 * The editor's HTML for a stored mapping with one rule.
	 *
	 * @param string $rule_field The field the rule names.
	 */
	private function editor( string $rule_field ): string {
		delete_option( 'perfcrm_mappings' );
		update_option(
			'perfcrm_mappings',
			array(
				'cf7:7' => array(
					'crm'           => 'hubspot',
					'source'        => 'cf7',
					'form_id'       => 7,
					'on'            => true,
					'email_field'   => 'your-email',
					'consent_field' => null,
					'existing'      => 'keep',
					'pairs'         => array(),
					'rules'         => array(
						array(
							'form_field' => $rule_field,
							'op'         => 'is',
							'value'      => 'Canada',
						),
					),
				),
			),
			false
		);
		$fields = array(
			array( 'name' => 'your-email' ),
			array( 'name' => 'your-subject' ),
		);
		ob_start();
		MappingEditor::render( new ContactForm7(), 7, $fields );
		return (string) ob_get_clean();
	}

	/**
	 * The row for a rule's field.
	 *
	 * @param string $html The editor's HTML.
	 */
	private function rule_row( string $html ): string {
		$this->assertSame( 1, preg_match( '#<div class="perfcrm-rule" data-perfcrm-rule>.*?</div>#s', substr( $html, (int) strpos( $html, 'data-perfcrm-rules' ) ), $row ) );
		return $row[0];
	}

	public function test_a_rule_whose_field_is_gone_shows_its_name_and_a_mark_in_its_row(): void {
		$row = $this->rule_row( $this->editor( 'old-field' ) );
		$this->assertStringContainsString( '<option value="old-field" selected>old-field</option>', $row );
		$this->assertStringContainsString( 'This field no longer exists in this form', $row );
	}

	public function test_a_rule_whose_field_is_in_the_form_has_no_mark(): void {
		$row = $this->rule_row( $this->editor( 'your-subject' ) );
		$this->assertStringNotContainsString( 'no longer exists', $row );
	}
}
