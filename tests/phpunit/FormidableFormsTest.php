<?php
/**
 * The Formidable Forms integration.
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Tests;

use Performant\FormsToCrm\Forms;
use WP_UnitTestCase;

/**
 * Lists forms and fields and listens for submitted entries.
 */
class FormidableFormsTest extends WP_UnitTestCase {

	/**
	 * Calls the handler received.
	 *
	 * @var array
	 */
	private array $calls = array();

	public function set_up() {
		parent::set_up();
		if ( ! function_exists( 'load_formidable_forms' ) || ! class_exists( 'FrmForm' ) ) {
			$this->markTestSkipped( 'Formidable Forms is not active.' );
		}
		$this->calls = array();
	}

	/**
	 * Create a form with fields.
	 *
	 * @param string $title  Title.
	 * @param array  $types  Field types, label => type.
	 * @param string $status Form status.
	 * @return array{0: int, 1: int[]} The form id and its field ids.
	 */
	private function make_form( string $title, array $types, string $status = 'published' ): array {
		$form_id = (int) \FrmForm::create(
			array(
				'name'   => $title,
				'status' => $status,
			)
		);
		$ids     = array();
		foreach ( $types as $label => $type ) {
			$ids[] = (int) \FrmField::create(
				array(
					'form_id'       => $form_id,
					'type'          => $type,
					'name'          => (string) $label,
					'field_options' => array(),
					'options'       => '',
				)
			);
		}
		return array( $form_id, $ids );
	}

	/**
	 * Listen with a recording handler.
	 */
	private function listen(): void {
		Forms::listen(
			function ( $source, $form_id, $reader ) {
				$this->calls[] = array( $source, $form_id, $reader );
			}
		);
	}

	/**
	 * Store an entry the way the plugin does, which fires its hook.
	 *
	 * @param int   $form_id The form.
	 * @param array $values  Field id => value.
	 * @param int   $status  0 submitted, 1 draft, 4 spam.
	 */
	private function submit( int $form_id, array $values, int $status = 0 ): void {
		\FrmEntry::create(
			array(
				'form_id'   => $form_id,
				'item_meta' => $values,
				'is_draft'  => $status,
				'item_key'  => wp_generate_password( 10, false ),
			)
		);
	}

	public function test_registry_holds_formidable(): void {
		$this->assertArrayHasKey( 'formidable', Forms::all() );
		$this->assertSame( 'Formidable Forms', Forms::get( 'formidable' )->label() );
		$this->assertSame( 'formidable', Forms::get( 'formidable' )->source() );
	}

	public function test_fields_in_order_without_files_passwords_captchas_and_submit(): void {
		list( $id, $fields ) = $this->make_form(
			'Contact',
			array(
				'Name'       => 'text',
				'Email'      => 'email',
				'Upload'     => 'file',
				'Secret'     => 'password',
				'Card'       => 'credit_card',
				'Robot'      => 'captcha',
				'Message'    => 'textarea',
				'Agree'      => 'gdpr',
				'Send'       => 'submit',
				'Page break' => 'break',
			)
		);

		$list = Forms::get( 'formidable' )->fields( $id );
		$this->assertSame( array_map( 'strval', array( $fields[0], $fields[1], $fields[6], $fields[7] ) ), wp_list_pluck( $list, 'name' ) );
		$this->assertSame( array( 'Name', 'Email', 'Message', 'Agree' ), wp_list_pluck( $list, 'label' ) );
		$this->assertSame( array( false, false, false, true ), wp_list_pluck( $list, 'consent' ) );
	}

	public function test_missing_form_is_null_and_published_forms_are_ordered(): void {
		$this->assertNull( Forms::get( 'formidable' )->fields( 999999 ) );
		$this->make_form( 'Zeta', array() );
		$this->make_form( 'Alpha', array() );
		$this->make_form( 'Aardvark draft', array(), 'draft' );
		$titles = wp_list_pluck( Forms::get( 'formidable' )->forms(), 'title' );
		$this->assertSame( array( 'Alpha', 'Zeta' ), array_values( array_intersect( $titles, array( 'Alpha', 'Zeta', 'Aardvark draft' ) ) ) );
	}

	public function test_a_submitted_entry_reaches_the_handler_once_with_values(): void {
		list( $id, $fields ) = $this->make_form(
			'Contact',
			array(
				'Name'  => 'text',
				'Email' => 'email',
			)
		);
		$this->listen();
		$this->submit(
			$id,
			array(
				$fields[0] => 'Ada',
				$fields[1] => 'ada@example.com',
			)
		);
		$this->assertCount( 1, $this->calls );
		$this->assertSame( 'formidable', $this->calls[0][0] );
		$this->assertSame( $id, $this->calls[0][1] );
		$this->assertSame( 'ada@example.com', ( $this->calls[0][2] )( (string) $fields[1] ) );
		$this->assertNull( ( $this->calls[0][2] )( '999999' ) );
	}

	public function test_a_name_field_is_joined_with_a_space(): void {
		list( $id, $fields ) = $this->make_form( 'Names', array( 'Name' => 'name' ) );
		$this->listen();
		$this->submit(
			$id,
			array(
				$fields[0] => array(
					'first' => 'Ada',
					'last'  => 'Lovelace',
				),
			)
		);
		$this->assertCount( 1, $this->calls );
		$this->assertSame( 'Ada Lovelace', ( $this->calls[0][2] )( (string) $fields[0] ) );
	}

	public function test_drafts_and_spam_are_not_captured(): void {
		list( $id, $fields ) = $this->make_form( 'Contact', array( 'Email' => 'email' ) );
		$this->listen();
		$this->submit( $id, array( $fields[0] => 'a@example.com' ), 1 );
		$this->submit( $id, array( $fields[0] => 'b@example.com' ), 4 );
		$this->assertSame( array(), $this->calls );
	}

	public function test_every_call_used_exists_in_the_installed_version(): void {
		$this->assertTrue( Forms::get( 'formidable' )->is_supported() );
	}
}
