# Integrations

One class per form plugin, behind `Integration`. Each was checked against the installed plugin's source (SPEC §15.1, §15.8).

## Contact Form 7 (6.2.6)

| What we use | Confirmed in |
| --- | --- |
| `WPCF7_VERSION` (plugin is loaded) | `wp-contact-form-7.php` |
| `WPCF7_ContactForm::find()`, `::get_instance()`, `->scan_form_tags()`, `->id()`, `->title()` | `includes/contact-form.php` |
| `WPCF7_Submission::get_instance()`, `->get_posted_data( $name )` | `includes/submission.php` |
| `do_action( 'wpcf7_mail_sent', $contact_form )` and `do_action( 'wpcf7_mail_failed', $contact_form )` | `includes/submission.php`, in `proceed()`, only when the status is still `init` after validation, spam, acceptance and `before_send_mail` (so never for `invalid`, `unaccepted`, `spam` or `aborted`) |

Left out of the fields offered: basetypes `file`, `submit`, `captchac`, `captchar`, `quiz`. Contact Form 7 has no password or payment field.

## Fluent Forms (7.0.1)

| What we use | Confirmed in |
| --- | --- |
| `FLUENTFORM_VERSION` (plugin is loaded) | `fluentform.php` |
| Tables `{prefix}fluentform_forms` (`id`, `title`, `status`, `form_fields` JSON with `fields`) and `{prefix}fluentform_submissions` (`id`, `status`) | `database/Migrations/Forms.php`, `Submissions.php` |
| `do_action( 'fluentform/submission_inserted', $insertId, $formData, $form )`; `$formData` is keyed by `attributes.name` | `app/Services/Form/SubmissionHandlerService.php`, in `processSubmissionData()` |
| Spam | `handleSubmission()` stores a spam submission with `status` `spam` and, unless a spam setting skips processing, still reaches the hook; we skip those by the stored status |

Read on 2026-12-24 against the installed 7.0.1 (`WP_PLUGIN_DIR/fluentform`, `FLUENTFORM_VERSION` = 7.0.1), and the live dev database's `DESCRIBE`:
- `fluentform_forms` has `id`, `title`, `status`, `form_fields` (`database/Migrations/Forms.php`). `fluentform_submissions` has `id`, `form_id`, `status`, `response` (`DESCRIBE` on the dev database).
- A new form's `status` is `published` (`app/Models/Form.php`, the default). The migration's column default is `Draft`, so a form stored as `Draft` is not listed. We list only `published`.
- Posted values are keyed by `attributes.name` (`app/Services/Parser/Extractor.php`). A container holds `columns[].fields` (`app/Modules/Form/Form.php`).
- Each element name in the two lists above is found in the installed source (`app/`), so the exclusions name real elements. We did not enumerate every element type the plugin has.

Inputs are read from the form's JSON (containers hold `columns[].fields`), not through Fluent Forms' PHP classes, so only the stable table layout is relied on. A name input arrives as an array of `first_name`, `middle_name`, `last_name`; the reader joins the non-empty parts with a space.

Left out of the fields offered: `input_file`, `input_image`, `input_password`, `payment_method`, `custom_payment_component`, `multi_payment_component`, `subscription_payment_component`, `item_quantity_component`, `payment_summary_component`, `payment_coupon`, `recaptcha`, `hcaptcha`, `turnstile`, and the layout-only elements `section_break`, `custom_html`, `container`, `form_step`, `shortcode`, `action_hook`, `custom_submit_button`, `save_progress_button`, `accordion`.
## WPForms (2.0.6, Lite)

| What we use | Confirmed in |
| --- | --- |
| `WPFORMS_VERSION` (plugin is loaded) | `wpforms.php` |
| Post type `wpforms`; the form's `post_content` decoded with `wpforms_decode()`, whose `fields` array is keyed by field id (each item has `id`, `type`, `label`) | `includes/functions/forms.php`, `includes/class-form.php` (we read the post directly: `WPForms_Form_Handler::get()` checks the current user's capability, which a visitor's request lacks) |
| `do_action( 'wpforms_process_complete', $fields, $entry, $form_data, $entry_id )`; `$fields` is keyed by field id, each item with `value`; `$form_data['id']` is the form | `includes/class-process.php`, in `process_complete()`, called from `process()` only when there are no errors and the entry is not marked as spam (a spam entry that is stored gets `wpforms_process_anti_spam_entry_marked_as_spam` instead); the hook also fires in Lite, with `$entry_id` 0 |

Left out of the fields offered: types `file-upload`, `camera`, `signature`, `password`, `payment-single`, `payment-multiple`, `payment-checkbox`, `payment-select`, `payment-total`, `payment-coupon`, `credit-card`, `stripe-credit-card`, `paypal-commerce`, `square`, `authorize_net`, `captcha`, and the layout-only `divider`, `html`, `content`, `pagebreak`, `entry-preview`, `layout`, `repeater`, `internal-information`. Consent: `checkbox` and `gdpr-checkbox`.

## Formidable Forms (7.3, Lite)

Read on 2026-12-26 against the plugin downloaded from wordpress.org (`formidable`, version 7.3).

| What we use | Confirmed in |
| --- | --- |
| `load_formidable_forms()` (plugin is loaded). Formidable Forms defines no version constant; `FrmAppHelper::$plug_version` is `7.3`. | `formidable.php` |
| `FrmForm::get_published_form_names( $query, array( 'limit' => n ) )`: objects with `id`, `name`, ordered by name, only published, non-template, non-child forms (since 7.0) | `classes/models/FrmForm.php` |
| `FrmForm::getOne( $id )`: the form row (`is_template`) or null | `classes/models/FrmForm.php` |
| `FrmField::get_all_for_form( $form_id )`: field objects (`id`, `name`, `type`) in field order | `classes/models/FrmField.php` |
| `do_action( 'frm_after_create_entry', $entry_id, $form_id, array( 'is_child' => bool ) )` | `classes/models/FrmEntry.php`, `after_entry_created_actions()`, called after the entry's metas are saved |
| `FrmEntry::getOne( $entry_id, true )`: the entry with `is_draft` and `metas` (field id => value) | `classes/models/FrmEntry.php` |
| Status | `is_draft` is `0` submitted, `1` draft, `4` spam (`classes/helpers/FrmEntriesHelper.php`). The hook fires for all of them (spam is stored when the spam setting is "save"), so we capture only `is_draft` `0`, and skip child (repeater/embedded) entries. A submission with a validation error is never stored, so the hook does not fire. |

A `name` field's value is an array with `first`, `middle`, `last`; the reader joins the non-empty parts with a space. Hidden fields are kept.

Left out of the fields offered: `file`, `password`, `credit_card`, `product`, `quantity`, `total`, `stripe`, `paypal`, `captcha`, `submit`, `signature`, `user_id`, and the layout-only `html`, `divider`, `end_divider`, `break`, `form`, `summary`. Consent: `checkbox` and `gdpr`.
