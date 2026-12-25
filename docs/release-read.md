# Release read of v0.1

Commit read: `bb54fe8` (main, 2026-12-25). Dev site: WordPress 7.2, PHP 8.3, MariaDB 10.11, Contact Form 7 6.2.6, Fluent Forms 7.0.1, WPForms Lite 2.0.6, Action Scheduler 4.2.0, with the dev CRM lab (recorded HubSpot answers) as an mu-plugin.

## How far the read went

This pass was not a line-by-line read of every file in `src/`. What was done:

- The security surface was listed with grep and each hit read: every REST route (`src/Rest.php`), every `$wpdb` call, the CLI registration, and output escaping in `src/Admin/`.
- The "Must never" list and the parity table were matched against the tests SPEC §12 names for them (the files exist in `tests/phpunit/` and `tests/e2e/`), and against what was seen by hand where noted.
- The product was used by hand (below).

Not done: a full read of `src/Crm/*`, `src/Integrations/*`, `src/Jobs/*`, `src/Sender.php` and `src/Capture.php` against SPEC F4; multisite by hand; the 10,000-entry fixture by hand.

## Security look

- **Routes:** all nine `register_rest_route` calls use one `permission_callback`, `Rest::allowed`, which is `current_user_can( apply_filters( 'perfcrm_capability', 'manage_options' ) )`. Writes go through REST, so WordPress's cookie nonce check applies. There is no `admin-post` or `admin-ajax` handler of ours and no front-end route.
- **SQL:** every query that takes a value uses `$wpdb->prepare` (`src/Entries.php`, `src/Lifecycle.php`, `src/Integrations/FluentForms.php`).
- **Output:** admin markup read in `src/Admin/` uses `esc_html`, `esc_attr` and `selected()`.
- **CLI:** one command class, `wp performant-crm` (`list`, `resend`, `send`, `status`); its output was read by hand for `list` and `status`: no token, email address or payload.
- **Token:** after Connect, the token string was in neither the Connection screen's HTML nor the front-end page HTML.

## Must never

| # | What proves it |
| --- | --- |
| 1 Lose an entry | `CaptureTest`, `SenderTest`; seen: a Contact Form 7 submission whose own mail failed ("There was an error trying to send your message") still has a `queued` row, then `sent`. |
| 2 Visitor waits for the CRM | `submit.spec`; seen: the submission returned and the row was `queued` with 0 attempts until `wp performant-crm send` ran. |
| 3 Send or store what the owner didn't set up | `CaptureTest`, `SenderTest`; not tested by hand: the first submission came after mapping. |
| 4 Keep data too long | `EntriesTest`, `CleanupJobTest`. Not checked by hand. |
| 5 Token | `ConnectionTest`, `connect.spec`; seen: token absent from the Connection screen HTML, the front-end HTML, `wp performant-crm list` and `status`, and the privacy export. |
| 6 Change the form plugin | `submit.spec`; seen: the form's own success or error message was unchanged by our plugin (its mail failure is the sandbox's). |
| 7 Hammer the CRM | `SenderTest`, `SendJobTest`; seen: one request per entry; the refused entry (400) was not retried (state "Refused by HubSpot", 1 try). |
| 8 Files, passwords, cards | `FormsTest`. Not checked by hand. |
| 9 Unbounded work | `LargeFixtureTest`, nightly. Not checked by hand. |
| 10 Front end | `AssetsTest`, the org pain suite; seen: the page with the form has no script, style or markup of ours. |

## Parity table (v0.1 rows)

| Row | What proves it |
| --- | --- |
| Contact Form 7 and WPForms, plus Fluent Forms | `FormsTest`, `WPFormsTest`, `FluentFormsTest`. Seen: the Forms tab lists Contact Form 7's form and Fluent Forms' two forms; WPForms shows "No forms found in WPForms." (no form was created). Only Contact Form 7 was submitted by hand. |
| Access token pasted in, no sign-in flow | `ConnectionTest`, `connect.spec`. Seen: HubSpot token Connect gave "Connected to HubSpot. 8 contact fields found." |
| Contacts only | `SenderTest`. Seen: one contact per entry. |
| Map up to 30 fields, text fields | `MappingsTest`, `mapping.spec`. Seen: email field, then "Full name (split into first and last name)" mapped, saved, state "On". |
| One "only when this box is ticked" rule | `MappingsTest`; the select showed only "No condition" on this form (it has no checkbox). |
| Send in the background, Resend | `SendJobTest`, `entries.spec`. Seen: `wp performant-crm send` sent the entries; Resend by hand was not clicked. |
| A log of each submission with resend | `entries.spec`, `EntriesTableTest`. Seen: the Entries list with three states: "Sent (created)", "Sent (already in HubSpot, left unchanged)", "Refused by HubSpot". |
| Create, or leave unchanged / update | `SenderTest`. Seen: create (201) and 409 shown as "left unchanged". Update was not used by hand. |
| Phone and custom text fields | `FieldsTest`. Seen: "Phone number", "Mobile phone number" and the custom "Favorite color" are offered in the CRM field list. |

## Used by hand

Browser: Chrome through DevTools, logged in as admin. Widths 1280 and 390.

| Flow | 1280 px | 390 px |
| --- | --- | --- |
| Activate / first screen | Connection tab with HubSpot and Pipedrive boxes, notice "Nothing is stored or sent until you do." Clear. | Not opened before connecting. |
| Connect HubSpot | Connected message in a live region and in the notice; Entries tab says "No entries yet". | Connection tab after connecting fits; no cut-off. |
| Map a form | Forms tab, then Map for Contact form 1. The Email field select shows as invalid before the owner has touched it. Saved. | Forms tab tables fit; Edit and Delete stack. The mapping editor was not opened at 390 px. |
| Submit and see entries | Entries tab, three rows with state and tries; one failed notice. See #118. | Table rows show only the time and a toggle. See #117. The state and form filters are not visible. See #116. |
| Privacy export | `wp eval` of the exporter for ada@example.com returned the row's time, form, state, CRM and record number; no values, no token. The WordPress Export Personal Data screen was not used. | Not applicable. |
| Deactivate, uninstall | `wp plugin deactivate`, then `wp plugin uninstall performant-forms-to-crm --skip-delete`: no options, no table and no scheduled event with our prefix remained. Reactivated afterwards. | Not applicable. |

Console on every admin page: only the one `ERR_NAME_NOT_RESOLVED` for the admin-bar avatar.

Not done by hand: Pipedrive Connect, a WPForms or Fluent Forms submission, the 429 pause, the alert email, Resend and Delete clicks, Disconnect, the erase tool, multisite, Keep settings on uninstall, a 3,000-character value, loading while the job runs.

## Found

- [#116](https://github.com/Performant-Web/performant-forms-to-crm/issues/116): the state and form filters are not visible at 390 px.
- [#117](https://github.com/Performant-Web/performant-forms-to-crm/issues/117): at 390 px each entries row shows only the time.
- [#118](https://github.com/Performant-Web/performant-forms-to-crm/issues/118): "Resend all failed" is offered twice on the Entries tab, and the alert settings push the list down.
- Small, not filed: the mapping editor's Email field select is marked invalid before it is touched.
