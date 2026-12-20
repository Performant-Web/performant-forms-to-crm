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
