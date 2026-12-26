=== Performant Forms to CRM ===
Tags: crm, hubspot, pipedrive, contact form 7, wpforms
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Send Contact Form 7, WPForms and Fluent Forms entries to HubSpot or Pipedrive. Each entry shows as sent, waiting or failed, with the reason.

== Description ==

Performant Forms to CRM is in development and not yet released.

== External services ==

This plugin connects to the CRM you connect, and to nothing else. Nothing is sent before you press Connect, and nothing is ever sent to us.

= HubSpot (api.hubapi.com) =

* When you press Connect or Refresh fields: your private app's access token, in a request header, to load your contact fields. Nothing else is sent.
* For each entry of a form you mapped, from the background job ("Send now" and Resend start the same job): the token, the contact's email address and the values of the mapped fields.

The Connection tab links to HubSpot's guide to private apps (https://developers.hubspot.com/docs/apps/legacy-apps/private-apps/overview). It is a link only: your browser opens it when you click it, and the plugin sends nothing there.

HubSpot's [terms of service](https://legal.hubspot.com/terms-of-service) and [privacy policy](https://legal.hubspot.com/privacy-policy).

= Pipedrive (<company>.pipedrive.com) =

* When you press Connect or Refresh fields: your personal API token, in a request header, to load your contact fields. Nothing else is sent.
* For each entry of a form you mapped, from the background job ("Send now" and Resend start the same job): the token, the contact's email address (to search for the person and to create them) and the values of the mapped fields.

The Connection tab links to Pipedrive's guide to finding your API token (https://pipedrive.readme.io/docs/how-to-find-the-api-token). It is a link only: your browser opens it when you click it, and the plugin sends nothing there.

Pipedrive's [terms of service](https://www.pipedrive.com/en/terms-of-service) and [privacy policy](https://www.pipedrive.com/en/privacy).

= Privacy Policy Guide =

The text the plugin suggests for your privacy policy (Settings → Privacy) links to the connected CRM's privacy policy, or, before you connect, to both [HubSpot's](https://legal.hubspot.com/privacy-policy) and [Pipedrive's privacy policy](https://www.pipedrive.com/en/privacy). These are links only: the plugin sends nothing there.

== Frequently Asked Questions ==

= How do I ask for help? =

Paste your diagnostics from Tools → Forms to CRM (open "Diagnostics" at the foot and press Copy diagnostics). It holds versions and counts only: no token, no email address and no CRM message text. The same facts are in Tools → Site Health → Info.

= Is there a WP-CLI command? =

Yes. A person at the shell counts as the owner.

* `wp performant-crm status` shows the status line, the connection and the number of entries by status.
* `wp performant-crm list [--status=<status>] [--format=table|json|csv]` lists entries, newest first (id, created, source, form_id, status, reason, attempts, crm_id, last_code). It never shows email addresses or field values.
* `wp performant-crm send` sends what is due, batch after batch, and prints how many were sent, failed and are waiting.
* `wp performant-crm resend <id>...` or `wp performant-crm resend --failed` sends entries again.

The exit code is 0 when it worked, 1 when the site cannot do it (no CRM connected, a broken connection, another send running) and 2 for a wrong argument.

== Changelog ==

= 0.1.0 =
* In development.
* Number, date, dropdown, multiple-choice and yes/no CRM fields: each value is converted to the field's kind before it is sent ("1 250,5" becomes 1250.5; a dropdown matches an option's label or value; "No", "0", "false" and "off" mean no). A value that does not fit is left out of the request instead of making the CRM refuse the contact; the entry is still sent, and the Entries tab lists "Left out: <field labels>" (the field names only, never the values). The privacy export lists them as "Fields left out". A number with more than 15 digits is left out, and a number is sent as plain digits (HubSpot gets "1234567890.12345" and "0.0000001", never an exponent or a rounded value). A multiple-choice value keeps the items that match an option and drops the rest.
* Rules (server side): a form's mapping can hold up to 5 "only send when" rules; an entry that fails one is listed as "Not sent: a rule did not match", and the Forms tab flags a rule whose field is gone from the form, saying "A rule's field no longer exists in this form".
* The mapping editor has an "Only send when" section: add up to 5 rules (is, is not, contains, does not contain, is empty, is not empty), all of which must match. A rule whose field was removed from the form is flagged, so it can be changed or removed.
* Upgrade: the entries table gains a `left_out` column, and Refresh fields now keeps each CRM field's kind (text, number, date, choice, multi, yes/no) and options. Nothing is sent differently yet.
* The mapping editor offers every kind of CRM field (text, number, date, dropdown, multiple choice, yes/no), shows each field's kind, and notes what a date or a dropdown needs. With a field list fetched by an older version it offers text fields only and says "Refresh fields to map more field types".
* The Entries table on a phone (390 px) shows each entry's email as its primary column, with its state under it and the Resend and Delete links, so a failed entry is recognisable without opening its row.
* The status header reads "1 entry" and "1 form" in the singular, and the retry line reads "1 entry will be tried again".
* Copy diagnostics: the theme's name and version (not only its slug); a missing entries table is said on the screen, not shown as zero entries; network-active plugins are listed on multisite, marked (network).
* WP-CLI: `wp performant-crm status`, `list`, `send` and `resend`, with exit codes 0, 1 and 2.
* The privacy-policy text is built only where WordPress can show it, so other admin screens run no query of ours.
* Activation creates the entries table; uninstall removes the table, the options and the scheduled jobs (with their Action Scheduler records) on every site ("Keep settings" keeps the mappings and the settings).
* Connect HubSpot with your private app's access token: one request loads the contact fields; Disconnect keeps mappings and entries; switching CRM asks first. REST routes `performant-crm/v1/connection` and `/fields/refresh`.
* Contact Form 7: each accepted submission of a mapped form is stored as an entry waiting to be sent, during the submission and without contacting the CRM; an unticked consent box, an invalid email address or the `perfcrm_should_send` filter store a skipped entry without the address or the values. A failure of ours never changes the form's own result.
* WPForms (Lite included): its forms and fields can be mapped, and each accepted submission is captured like Contact Form 7's. File, password, payment, card and captcha fields are never offered.
* Sending to HubSpot in the background: up to 20 entries or 20 seconds a run, one at a time. Each entry creates the contact, or updates it by email when the mapping says so; the values are deleted once HubSpot confirms. Temporary errors retry after 5 minutes, 30 minutes, 2 hours and 12 hours, then give up; a refused entry is kept with HubSpot's message; a rejected token or missing permission stops sending until you reconnect; HubSpot's rate limit pauses sending for 1 to 60 minutes. "Send now" (`POST performant-crm/v1/send`) runs one batch at once. Filter `perfcrm_request_properties`; actions `perfcrm_entry_sent` and `perfcrm_entry_failed`.
* Tools → Forms to CRM: the status header (red, amber, green or grey: table missing, connection broken, entries that failed, a pause, a scheduler that has not run, retries, no form mapped yet, or what was sent), and the Connection tab to connect HubSpot, refresh its fields or disconnect. `GET performant-crm/v1/status` returns the header and the counts. The screen's script and stylesheet load on that screen only.
* Entries tab: the status header no longer repeats "Resend all failed"; the button above the list (with its count) is the one offered there.
* Entries tab: every entry in a list, 50 a page, newest first, with its state, tries and the CRM's message; filter by state or form, search by exact email address; Resend and Delete for one row or several, and "Resend all failed" and "Delete all failed". No submitted values are shown.
* Resend and Delete entries: `POST performant-crm/v1/entries/resend` puts up to 50 failed, retrying or waiting entries (or every failed one) back in the queue to be sent now, with the current mapping; `POST performant-crm/v1/entries/delete` deletes up to 50 entries, or every failed one, at once and for good.
* WordPress's privacy tools (Tools → Export Personal Data and Erase Personal Data) export and erase a person's entries by email address, 100 at a time; erasing says when entries were sent to the CRM, whose copy must be removed in the CRM. The Privacy Policy Guide gets text naming the connected CRM, what is sent to it and how long entries are kept.
* The Forms tab lists every Contact Form 7 form as "Not mapped", "On" or "Off" (with "Needs attention" when a mapped field is gone), and the mapping editor maps the email field, up to 30 "CRM field ← form field" rows (custom and phone fields included; file, password and payment fields are never offered), one consent checkbox and what to do with an existing contact. Mappings can be deleted; while not connected, kept mappings are listed with Delete only.
* Status header: a red line when undelivered entries were deleted at the limit or after the retention period (Dismiss clears it), and an amber line when forms need attention. The screen's foot has "Keep settings when the plugin is deleted" and how long entries are kept (7, 30 or 90 days). `POST performant-crm/v1/settings` saves them.
* Fluent Forms: its published forms and their inputs can be mapped, and each finished submission of a mapped form is stored like a Contact Form 7 one; a name input is sent as "First Last", and submissions Fluent Forms stores as spam are never captured. Files, images, passwords, payment fields and captchas are never offered.
* Formidable Forms: its published forms and their fields can be mapped, and each submitted entry of a mapped form (never a draft or one stored as spam) is stored like a Contact Form 7 one; a name field is sent as "First Last". Files, passwords, payment and card fields and captchas are never offered.
* Ninja Forms: its forms and their fields can be mapped, and each finished submission of a mapped form is stored like a Contact Form 7 one; a submission Ninja Forms refuses (a field that fails validation, a filled honeypot, Akismet or a captcha) is never captured. Files, passwords, payment and card fields and captchas are never offered.
* Alert email, off by default: on the Entries and Connection tabs, "Email me when entries fail or the connection breaks" and the address to send to (empty means the site's admin address). After a batch that leaves entries failed or breaks the connection, one email through `wp_mail`, at most one a day, with the status line and a link to the screen; never an entry's address, values or the token. `POST performant-crm/v1/settings` takes `alert_on` and `alert_email`.
