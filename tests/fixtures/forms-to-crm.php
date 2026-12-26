<?php
/**
 * The product fixture's forms (SPEC §12): one lab form in each of Contact Form 7, WPForms, Fluent Forms, Formidable Forms and Ninja Forms,
 * each with name, email, phone, message, a consent checkbox and a file field (Formidable Forms and Ninja Forms also a dropdown and a date).
 * Required by PHPUnit, or run with `wp eval-file` by Playwright. Returns array( 'cf7' => id, 'wpforms' => id, 'fluentforms' => id,
 * 'formidable' => id, 'ninjaforms' => id ), with a key
 * only for each form plugin that is active.
 *
 * Idempotent: a form is found by its title and nothing is created again. A caller may set $perfcrm_inactive
 * (source names) before requiring this file to leave a source out, as the test for a missing plugin does.
 *
 * @package Performant\FormsToCrm
 */

use Performant\FormsToCrm\Forms;

$perfcrm_inactive = $perfcrm_inactive ?? array();

// Each source's title and the code that creates its form when it's missing. Closures, not functions, so a
// second require in the same process doesn't redeclare them.
$perfcrm_lab = array(
	'cf7'         => array(
		'title'  => 'Lab form (Contact Form 7)',
		'create' => static function ( string $title ): int {
			$form = WPCF7_ContactForm::get_template();
			$form->set_title( $title );
			$form->set_properties(
				array(
					'form' => "<label> Name\n    [text* name] </label>\n"
						. "<label> Email\n    [email* email] </label>\n"
						. "<label> Phone\n    [tel phone] </label>\n"
						. "<label> Message\n    [textarea message] </label>\n"
						. "[acceptance consent] I agree to be contacted.\n"
						. "<label> Attachment\n    [file attachment] </label>\n"
						. '[submit "Send"]',
				)
			);
			return (int) $form->save();
		},
	),
	'wpforms'     => array(
		'title'  => 'Lab form (WPForms)',
		'create' => static function ( string $title ): int {
			$fields = array(
				1 => array( 'text', 'Name' ),
				2 => array( 'email', 'Email' ),
				3 => array( 'phone', 'Phone' ),
				4 => array( 'textarea', 'Message' ),
				5 => array( 'gdpr-checkbox', 'Consent' ),
				6 => array( 'file-upload', 'Attachment' ),
			);
			$content = array();
			foreach ( $fields as $id => $field ) {
				$content[ $id ] = array(
					'id'    => (string) $id,
					'type'  => $field[0],
					'label' => $field[1],
				);
			}
			return (int) wp_insert_post(
				array(
					'post_type'    => 'wpforms',
					'post_status'  => 'publish',
					'post_title'   => $title,
					'post_content' => wp_slash( wp_json_encode( array( 'fields' => $content ) ) ),
				)
			);
		},
	),
	'fluentforms' => array(
		'title'  => 'Lab form (Fluent Forms)',
		'create' => static function ( string $title ): int {
			global $wpdb;
			$elements = array(
				array( 'input_text', 'name', 'Name' ),
				array( 'input_email', 'email', 'Email' ),
				array( 'input_text', 'phone', 'Phone' ),
				array( 'textarea', 'message', 'Message' ),
				array( 'input_checkbox', 'consent', 'Consent' ),
				array( 'input_file', 'attachment', 'Attachment' ),
			);
			$fields = array();
			foreach ( $elements as $element ) {
				$fields[] = array(
					'element'    => $element[0],
					'attributes' => array( 'name' => $element[1] ),
					'settings'   => array( 'label' => $element[2] ),
				);
			}
			$wpdb->insert(
				$wpdb->prefix . 'fluentform_forms',
				array(
					'title'       => $title,
					'status'      => 'published',
					'form_fields' => wp_json_encode( array( 'fields' => $fields ) ),
					'created_at'  => current_time( 'mysql' ),
					'updated_at'  => current_time( 'mysql' ),
				)
			);
			return (int) $wpdb->insert_id;
		},
	),
	'formidable'  => array(
		'title'  => 'Lab form (Formidable Forms)',
		'create' => static function ( string $title ): int {
			$form_id = (int) FrmForm::create(
				array(
					'name'     => $title,
					'form_key' => 'perfcrm-lab-formidable',
					'status'   => 'published',
				)
			);
			$fields  = array(
				array( 'text', 'Name' ),
				array( 'email', 'Email' ),
				array( 'phone', 'Phone' ),
				array( 'textarea', 'Message' ),
				array( 'select', 'Country', array( 'options' => array( 'Germany', 'France' ) ) ),
				array( 'date', 'Date' ),
				array( 'checkbox', 'Consent', array( 'options' => array( 'I agree to be contacted.' ) ) ),
				array( 'file', 'Attachment' ),
			);
			foreach ( $fields as $field ) {
				FrmField::create(
					array(
						'form_id'       => $form_id,
						'type'          => $field[0],
						'name'          => $field[1],
						'field_options' => array(),
						'options'       => $field[2]['options'] ?? '',
					)
				);
			}
			return $form_id;
		},
	),
	'ninjaforms'  => array(
		'title'  => 'Lab form (Ninja Forms)',
		'create' => static function ( string $title ): int {
			$form = Ninja_Forms()->form()->get();
			$form->update_setting( 'title', $title );
			$form->save();
			$form_id = (int) $form->get_id();
			$fields  = array(
				array( 'textbox', 'name', 'Name' ),
				array( 'email', 'email', 'Email' ),
				array( 'phone', 'phone', 'Phone' ),
				array( 'textarea', 'message', 'Message' ),
				array( 'listcountry', 'country', 'Country' ),
				array( 'date', 'date', 'Date' ),
				array( 'checkbox', 'consent', 'I agree to be contacted.' ),
				array( 'file_upload', 'attachment', 'Attachment' ),
				array( 'submit', 'submit', 'Send' ),
			);
			foreach ( $fields as $order => $field ) {
				$model = Ninja_Forms()->form( $form_id )->field()->get();
				$model->update_settings(
					array(
						'type'  => $field[0],
						'key'   => $field[1] . '_' . $form_id,
						'label' => $field[2],
						'order' => $order + 1,
					)
				);
				$model->save();
			}
			return $form_id;
		},
	),
);

$perfcrm_ids = array();
foreach ( $perfcrm_lab as $perfcrm_source => $perfcrm_form ) {
	$perfcrm_integration = Forms::get( $perfcrm_source );
	if ( in_array( $perfcrm_source, $perfcrm_inactive, true ) || null === $perfcrm_integration ) {
		continue;
	}
	$perfcrm_found = null;
	foreach ( $perfcrm_integration->forms() as $perfcrm_listed ) {
		if ( $perfcrm_listed['title'] === $perfcrm_form['title'] ) {
			$perfcrm_found = $perfcrm_listed['id'];
			break;
		}
	}
	$perfcrm_ids[ $perfcrm_source ] = $perfcrm_found ?? $perfcrm_form['create']( $perfcrm_form['title'] );
}
return $perfcrm_ids;
