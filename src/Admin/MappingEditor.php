<?php
/**
 * The mapping editor of one form (SPEC F2).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Admin;

use Performant\FormsToCrm\Crm\Fields;
use Performant\FormsToCrm\Integrations\Integration;
use Performant\FormsToCrm\Mappings;
use Performant\FormsToCrm\Rules;
use Performant\FormsToCrm\Status;

/**
 * A server-rendered form; `assets/mapping.js` adds and removes rows and posts it to `POST /mappings`.
 * It offers only the fields the integration returns, so file, password and payment fields never appear.
 */
final class MappingEditor {

	/**
	 * The editor.
	 *
	 * @param Integration                      $integration The form's integration.
	 * @param int                              $form_id     The form id.
	 * @param array<int, array<string, mixed>> $fields      The form's fields.
	 */
	public static function render( Integration $integration, int $form_id, array $fields ): void {
		$mapping = Mappings::get( $integration->source(), $form_id );
		$crm     = FormsTab::crm_label();
		$title   = FormsTab::title( $integration, $form_id );
		$names   = array_column( $fields, 'name' );
		$list    = Status::screen_url( 'forms' );

		/* translators: %s: the form's name. */
		printf( '<h2>%s</h2>', esc_html( sprintf( __( 'Map %s', 'performant-forms-to-crm' ), $title ) ) );
		printf(
			'<form id="perfcrm-mapping" class="perfcrm-card perfcrm-editor" data-source="%s" data-form-id="%d" data-saved="%s" data-max="%d" data-note-date="%s" data-note-options="%s">',
			esc_attr( $integration->source() ),
			(int) $form_id,
			esc_attr__( 'Mapping saved.', 'performant-forms-to-crm' ),
			(int) Mappings::MAX_PAIRS,
			esc_attr__( 'The form must send the date as YYYY-MM-DD', 'performant-forms-to-crm' ),
			esc_attr__( "Only the CRM's own options are accepted", 'performant-forms-to-crm' )
		);

		$email = (string) ( $mapping['email_field'] ?? '' );
		echo '<p><label for="perfcrm-email">' . esc_html__( 'Email field', 'performant-forms-to-crm' ) . '</label><br>';
		echo '<select id="perfcrm-email" name="email_field" required><option value="">' . esc_html__( 'Choose a field', 'performant-forms-to-crm' ) . '</option>';
		self::form_options( $fields, $email );
		echo '</select>';
		self::gone( '' !== $email && ! in_array( $email, $names, true ), __( 'The email field no longer exists in this form', 'performant-forms-to-crm' ) );
		self::error_slot( 'email_field' );
		echo '</p>';

		self::pairs( $mapping, $fields, $crm );
		self::consent( $mapping, $fields, $names );
		self::rules( $mapping, $fields, $names );
		self::existing( (string) ( $mapping['existing'] ?? 'keep' ) );

		printf(
			'<p><label><input type="checkbox" name="on" value="1"%s> %s</label></p>',
			checked( null === $mapping || ! empty( $mapping['on'] ), true, false ),
			esc_html__( "Send this form's entries", 'performant-forms-to-crm' )
		);
		printf( '<p><button type="submit" class="button button-primary">%s</button> <a class="button" href="%s">%s</a></p>', esc_html__( 'Save', 'performant-forms-to-crm' ), esc_url( $list ), esc_html__( 'Cancel', 'performant-forms-to-crm' ) );
		echo '</form>';
	}

	/**
	 * The "CRM field ← form field" rows, the row template and "Add a field".
	 *
	 * @param array<string, mixed>|null        $mapping The stored mapping.
	 * @param array<int, array<string, mixed>> $fields  The form's fields.
	 * @param string                           $crm     The CRM's name.
	 */
	private static function pairs( ?array $mapping, array $fields, string $crm ): void {
		$pairs   = (array) ( $mapping['pairs'] ?? array() );
		$missing = null === $mapping ? array() : Mappings::missing_crm_fields( $mapping );
		echo '<fieldset class="perfcrm-pairs"><legend>' . esc_html__( 'Fields', 'performant-forms-to-crm' ) . '</legend><div data-perfcrm-pairs>';
		foreach ( $pairs as $pair ) {
			$key = (string) ( $pair['crm_field'] ?? '' );
			self::pair( $fields, $key, (string) ( $pair['form_field'] ?? '' ), in_array( $key, $missing, true ) ? $crm : '' );
		}
		echo '</div><template id="perfcrm-pair-template">';
		self::pair( $fields, '', '', '' );
		echo '</template>';
		self::error_slot( 'pairs' );
		self::refresh_hint();
		$full = count( $pairs ) >= Mappings::MAX_PAIRS;
		printf(
			'<p><button type="button" class="button" data-perfcrm-add%s>%s</button> <span data-perfcrm-max%s>%s</span></p></fieldset>',
			disabled( $full, true, false ),
			esc_html__( 'Add a field', 'performant-forms-to-crm' ),
			$full ? '' : ' hidden',
			esc_html__( '30 fields at most', 'performant-forms-to-crm' )
		);
	}

	/**
	 * A field kind in plain words, or '' for a v0.1 list that has none.
	 *
	 * @param string $kind text, number, date, choice, multi or yesno.
	 */
	private static function kind_label( string $kind ): string {
		$labels = array(
			'text'   => __( 'Text', 'performant-forms-to-crm' ),
			'number' => __( 'Number', 'performant-forms-to-crm' ),
			'date'   => __( 'Date', 'performant-forms-to-crm' ),
			'choice' => __( 'Dropdown', 'performant-forms-to-crm' ),
			'multi'  => __( 'Multiple choice', 'performant-forms-to-crm' ),
			'yesno'  => __( 'Yes/no', 'performant-forms-to-crm' ),
		);
		return $labels[ $kind ] ?? '';
	}

	/**
	 * With a v0.1 field list only text fields are offered; say how to get the rest.
	 */
	private static function refresh_hint(): void {
		if ( Fields::has_kinds() ) {
			return;
		}
		printf(
			'<p>%s <button type="button" class="button" data-perfcrm-action="/fields/refresh" data-perfcrm-method="POST">%s</button></p>',
			esc_html__( 'Refresh fields to map more field types', 'performant-forms-to-crm' ),
			esc_html__( 'Refresh fields', 'performant-forms-to-crm' )
		);
	}

	/**
	 * One row.
	 *
	 * @param array<int, array<string, mixed>> $fields     The form's fields.
	 * @param string                           $crm_field  The chosen CRM field.
	 * @param string                           $form_field The chosen form field.
	 * @param string                           $gone_from  The CRM's name when the CRM field is no longer in its list.
	 */
	private static function pair( array $fields, string $crm_field, string $form_field, string $gone_from ): void {
		echo '<div class="perfcrm-pair" data-perfcrm-pair><label>' . esc_html__( 'CRM field', 'performant-forms-to-crm' ) . ' <select name="crm_field"><option value="">' . esc_html__( 'Choose a field', 'performant-forms-to-crm' ) . '</option>';
		if ( '' !== $gone_from ) {
			printf( '<option value="%1$s" selected>%1$s</option>', esc_attr( $crm_field ) );
		}
		$groups = array(
			__( 'Built in', 'performant-forms-to-crm' ) => true,
			__( 'Custom', 'performant-forms-to-crm' )   => false,
		);
		$crm    = FormsTab::crm_fields();
		foreach ( $groups as $label => $builtin ) {
			$in = array_filter( $crm, static fn( $field ) => (bool) $field['builtin'] === $builtin );
			if ( array() === $in ) {
				continue;
			}
			printf( '<optgroup label="%s">', esc_attr( $label ) );
			foreach ( $in as $field ) {
				$kind = Fields::has_kinds() ? self::kind_label( (string) ( $field['kind'] ?? '' ) ) : '';
				printf(
					'<option value="%s"%s%s>%s</option>',
					esc_attr( $field['key'] ),
					'' === $kind ? '' : ' data-kind="' . esc_attr( (string) $field['kind'] ) . '"',
					selected( $field['key'], $crm_field, false ),
					esc_html( '' === $kind ? $field['label'] : sprintf( '%s (%s)', $field['label'], $kind ) )
				);
			}
			echo '</optgroup>';
		}
		echo '</select></label> <span class="description" data-perfcrm-note></span> <span aria-hidden="true">&larr;</span> <label>' . esc_html__( 'Form field', 'performant-forms-to-crm' ) . ' <select name="form_field"><option value="">' . esc_html__( 'Choose a field', 'performant-forms-to-crm' ) . '</option>';
		self::form_options( $fields, $form_field );
		echo '</select></label> <button type="button" class="button-link button-link-delete" data-perfcrm-remove>' . esc_html__( 'Remove', 'performant-forms-to-crm' ) . '</button>';
		/* translators: %s: the CRM's name. */
		self::gone( '' !== $gone_from, sprintf( __( 'This field no longer exists in %s', 'performant-forms-to-crm' ), $gone_from ) );
		self::error_slot( '' );
		echo '</div>';
	}

	/**
	 * "Only send when this box is ticked".
	 *
	 * @param array<string, mixed>|null        $mapping The stored mapping.
	 * @param array<int, array<string, mixed>> $fields  The form's fields.
	 * @param string[]                         $names   The form's field names.
	 */
	private static function consent( ?array $mapping, array $fields, array $names ): void {
		$consent = (string) ( $mapping['consent_field'] ?? '' );
		echo '<p><label for="perfcrm-consent">' . esc_html__( 'Only send when this box is ticked', 'performant-forms-to-crm' ) . '</label><br>';
		echo '<select id="perfcrm-consent" name="consent_field"><option value="">' . esc_html__( 'No condition', 'performant-forms-to-crm' ) . '</option>';
		self::form_options( array_filter( $fields, static fn( $field ) => ! empty( $field['consent'] ) ), $consent );
		echo '</select>';
		self::gone( '' !== $consent && ! in_array( $consent, $names, true ), __( 'The consent field no longer exists in this form', 'performant-forms-to-crm' ) );
		self::error_slot( 'consent_field' );
		echo '</p>';
	}

	/**
	 * "Only send when": up to five rules, all of which must match (F10).
	 *
	 * @param array<string, mixed>|null        $mapping The stored mapping.
	 * @param array<int, array<string, mixed>> $fields  The form's fields.
	 * @param string[]                         $names   The form's field names.
	 */
	private static function rules( ?array $mapping, array $fields, array $names ): void {
		$rules = array_values( (array) ( $mapping['rules'] ?? array() ) );
		echo '<fieldset class="perfcrm-rules"><legend>' . esc_html__( 'Only send when', 'performant-forms-to-crm' ) . '</legend>';
		echo '<p class="description">' . esc_html__( 'All of these must match.', 'performant-forms-to-crm' ) . '</p>';
		printf( '<div data-perfcrm-rules data-max-rules="%d">', (int) Rules::MAX_RULES );
		foreach ( $rules as $rule ) {
			$name = (string) ( $rule['form_field'] ?? '' );
			self::rule( $fields, $name, (string) ( $rule['op'] ?? 'is' ), (string) ( $rule['value'] ?? '' ), ! in_array( $name, $names, true ) );
		}
		echo '</div><template id="perfcrm-rule-template">';
		self::rule( $fields, '', 'is', '', false );
		echo '</template>';
		self::error_slot( 'rules' );
		$full = count( $rules ) >= Rules::MAX_RULES;
		printf(
			'<p><button type="button" class="button" data-perfcrm-rule-add%s>%s</button> <span data-perfcrm-rule-max%s>%s</span></p></fieldset>',
			disabled( $full, true, false ),
			esc_html__( 'Add a rule', 'performant-forms-to-crm' ),
			$full ? '' : ' hidden',
			esc_html__( 'A form can have 5 rules at most.', 'performant-forms-to-crm' )
		);
	}

	/**
	 * One rule row: form field, operator, value (hidden for the two empty operators) and Remove.
	 *
	 * @param array<int, array<string, mixed>> $fields The form's fields.
	 * @param string                           $name   The chosen form field.
	 * @param string                           $op     The operator.
	 * @param string                           $value  The value.
	 * @param bool                             $gone   Whether the chosen field is no longer in the form.
	 */
	private static function rule( array $fields, string $name, string $op, string $value, bool $gone ): void {
		echo '<div class="perfcrm-rule" data-perfcrm-rule><label>' . esc_html__( 'Form field', 'performant-forms-to-crm' ) . ' <select name="rule_field"><option value="">' . esc_html__( 'Choose a field', 'performant-forms-to-crm' ) . '</option>';
		if ( $gone ) {
			printf( '<option value="%1$s" selected>%1$s</option>', esc_attr( $name ) );
		}
		self::form_options( $fields, $name );
		echo '</select></label> <label>' . esc_html__( 'Operator', 'performant-forms-to-crm' ) . ' <select name="rule_op">';
		foreach ( self::operators() as $key => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $key ), selected( $op, $key, false ), esc_html( $label ) );
		}
		printf(
			'</select></label> <label data-perfcrm-rule-value%s>%s <input type="text" name="rule_value" maxlength="%d" value="%s"></label>',
			in_array( $op, array( 'empty', 'not_empty' ), true ) ? ' hidden' : '',
			esc_html__( 'Value', 'performant-forms-to-crm' ),
			(int) Rules::MAX_VALUE,
			esc_attr( $value )
		);
		echo ' <button type="button" class="button-link button-link-delete" data-perfcrm-rule-remove>' . esc_html__( 'Remove', 'performant-forms-to-crm' ) . '</button>';
		self::gone( $gone, __( 'This field no longer exists in this form', 'performant-forms-to-crm' ) );
		self::error_slot( '' );
		echo '</div>';
	}

	/**
	 * The operators, as the owner reads them.
	 *
	 * @return array<string, string>
	 */
	private static function operators(): array {
		return array(
			'is'           => __( 'is', 'performant-forms-to-crm' ),
			'is_not'       => __( 'is not', 'performant-forms-to-crm' ),
			'contains'     => __( 'contains', 'performant-forms-to-crm' ),
			'not_contains' => __( 'does not contain', 'performant-forms-to-crm' ),
			'empty'        => __( 'is empty', 'performant-forms-to-crm' ),
			'not_empty'    => __( 'is not empty', 'performant-forms-to-crm' ),
		);
	}

	/**
	 * "If the contact is already in the CRM".
	 *
	 * @param string $existing keep or update.
	 */
	private static function existing( string $existing ): void {
		echo '<fieldset><legend>' . esc_html__( 'If the contact is already in the CRM', 'performant-forms-to-crm' ) . '</legend>';
		$choices = array(
			'keep'   => __( 'Leave it unchanged', 'performant-forms-to-crm' ),
			'update' => __( 'Update it with these fields', 'performant-forms-to-crm' ),
		);
		foreach ( $choices as $value => $label ) {
			printf( '<label><input type="radio" name="existing" value="%s"%s> %s</label><br>', esc_attr( $value ), checked( 'update' === $existing ? 'update' : 'keep', $value, false ), esc_html( $label ) );
		}
		self::error_slot( 'existing' );
		echo '</fieldset>';
	}

	/**
	 * The form's fields as options.
	 *
	 * @param array<int, array<string, mixed>> $fields The fields.
	 * @param string                           $chosen The chosen name.
	 */
	private static function form_options( array $fields, string $chosen ): void {
		foreach ( $fields as $field ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( (string) $field['name'] ), selected( (string) $field['name'], $chosen, false ), esc_html( (string) $field['label'] ) );
		}
	}

	/**
	 * A mark for something no longer there.
	 *
	 * @param bool   $show    Whether to show it.
	 * @param string $message The mark.
	 */
	private static function gone( bool $show, string $message ): void {
		if ( $show ) {
			echo ' <span class="perfcrm-gone">' . esc_html( $message ) . '</span>';
		}
	}

	/**
	 * Where mapping.js puts a 400's message for one input.
	 *
	 * @param string $field The input's name in the route's `data.field`.
	 */
	private static function error_slot( string $field ): void {
		printf( ' <span class="perfcrm-error" data-perfcrm-error="%s" role="alert" hidden></span>', esc_attr( $field ) );
	}
}
