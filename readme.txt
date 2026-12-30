=== Performant Forms to CRM ===
Contributors: performantweb
Tags: crm, hubspot, pipedrive, contact form 7, wpforms
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Send Contact Form 7, WPForms, Fluent Forms, Formidable and Ninja Forms entries to HubSpot or Pipedrive. Each entry shows as sent, waiting or failed.

== Description ==

Performant Forms to CRM is in development and not yet released.

It sends each accepted submission of a form you map to HubSpot or Pipedrive as a contact, in the background, so the visitor never waits for the CRM. The form plugin's own result never changes. The Entries tab shows whether each entry was sent, is waiting or failed, and why; an entry's values are deleted once the CRM confirms it.

* Nothing is sent before you connect a CRM, and only the fields you map are sent. Files, passwords and card details are never sent.
* There is no account with us and no key of ours: the plugin talks to your CRM only.
* One CRM at a time, one contact per entry (deals, companies and tickets are not created).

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
* First release.
* Packaging: the zip leaves out developer config (.npmrc, .yarnrc, .gitmodules), lock files and an internal review note.
* Connect HubSpot with your private app's access token, or Pipedrive with your personal API token and company address. Nothing is sent before you press Connect. Disconnect keeps your mappings and entries; switching CRM asks first.
* Supported form plugins: Contact Form 7, WPForms (Lite included), Fluent Forms, Formidable Forms and Ninja Forms. Each accepted submission of a mapped form is saved as an entry at once. A problem on our side never changes the form's own result.
* Map up to 30 CRM fields per form, the email field, an optional consent checkbox, and what to do when the contact already exists (leave it unchanged, or update it). Files, passwords, payment and card fields and captchas are never offered.
* Text, number, date, dropdown, multiple-choice and yes/no CRM fields are supported. Each value is converted before it is sent: "1 250,5" becomes 1250.5, a dropdown matches an option's label or value, and "No", "0", "false" and "off" mean no. A value that does not fit is left out of the request instead of making the CRM refuse the contact. The entry is still sent, and the Entries tab lists the fields left out by name (never their values). A number with more than 15 digits is left out rather than rounded.
* "Only send when": up to 5 rules per form (is, is not, contains, does not contain, is empty, is not empty), all of which must match. An entry that fails a rule is listed as "Not sent: a rule did not match". A rule whose field was removed from the form is flagged so you can change or remove it.
* Sending runs in the background, up to 20 entries or 20 seconds at a time, one at a time. Temporary errors are tried again after 5 minutes, 30 minutes, 2 hours and 12 hours, then given up. A refused entry keeps the CRM's message. A rejected token or missing permission pauses sending until you reconnect. A CRM rate limit pauses sending for 1 to 60 minutes, then it resumes by itself. "Send now" and Resend start the same job at once.
* Entries tab: every entry, 50 a page, newest first, with its state, tries and the CRM's message. Filter by state or form, search by exact email address, and Resend or Delete one or several entries. "Resend all failed" and "Delete all failed" work on every failed entry. No submitted values are shown in the list. On a phone the email, its state, Resend and Delete are shown together.
* Forms tab: every form of a supported plugin, as "Not mapped", "On" or "Off", with "Needs attention" when a mapped field has gone.
* Connection tab: connect, refresh the CRM's fields, or disconnect.
* Status header (Tools → Forms to CRM): red, amber, green or grey, saying what needs attention, whether the connection is broken, whether sending is paused, and what was sent.
* Entries are kept for 7, 30 or 90 days (30 by default) and then deleted, whatever their state. Undelivered entries that were deleted at the limit or by the retention period are reported in the status header until you dismiss it.
* Optional alert email, off by default: when entries fail or the connection breaks, at most one email a day to the address you choose (the site's admin address by default). It names no entry's email address, values or token.
* WordPress's privacy tools (Tools → Export Personal Data and Erase Personal Data) export and erase a person's entries by email address. Erasing does not remove a copy already sent to your CRM: remove it in the CRM too. The Privacy Policy Guide gets text naming the connected CRM and how long entries are kept.
* WP-CLI: `wp performant-crm status`, `list`, `send` and `resend`. `list` never shows email addresses or field values. Exit codes: 0 when it worked, 1 when the site cannot do it, 2 for a wrong argument.
* Copy diagnostics (Tools → Forms to CRM, at the foot of the screen) copies versions and counts only: no token, no email address and no CRM message text.
* Uninstall removes the entries table, the settings and the scheduled jobs on every site of a multisite network. "Keep settings when the plugin is deleted" keeps your mappings and settings.

== Developers ==

* REST namespace `performant-crm/v1`, for logged-in users who can manage options: `connection`, `fields/refresh`, `status`, `send`, `entries/resend`, `entries/delete`, `settings`, `mappings`, and `forms/<source>/<form_id>/fields`.
* Filter `perfcrm_request_properties`: change the properties sent to the CRM for one entry.
* Filter `perfcrm_should_send`: return false to store a submission as skipped instead of sending it.
* Filter `perfcrm_capability`: the capability needed for the screens and routes (default `manage_options`).
* Filter `perfcrm_max_entries`: the number of entries kept (default 10,000).
* Actions `perfcrm_entry_sent` and `perfcrm_entry_failed`, run after each entry's outcome.
