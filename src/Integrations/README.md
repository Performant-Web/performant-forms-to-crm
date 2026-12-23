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

Inputs are read from the form's JSON (containers hold `columns[].fields`), not through Fluent Forms' PHP classes, so only the stable table layout is relied on. A name input arrives as an array of `first_name`, `middle_name`, `last_name`; the reader joins the non-empty parts with a space.

Left out of the fields offered: `input_file`, `input_image`, `input_password`, `payment_method`, `custom_payment_component`, `multi_payment_component`, `subscription_payment_component`, `item_quantity_component`, `payment_summary_component`, `payment_coupon`, `recaptcha`, `hcaptcha`, `turnstile`, and the layout-only elements `section_break`, `custom_html`, `container`, `form_step`, `shortcode`, `action_hook`, `custom_submit_button`, `save_progress_button`, `accordion`.
