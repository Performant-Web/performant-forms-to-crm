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

HubSpot's [terms of service](https://legal.hubspot.com/terms-of-service) and [privacy policy](https://legal.hubspot.com/privacy-policy).

== Changelog ==

= 0.1.0 =
* In development.
* Activation creates the entries table; uninstall removes the table, the options and the scheduled jobs on every site ("Keep settings" keeps the mappings and the settings).
* Connect HubSpot with your private app's access token: one request loads the contact fields; Disconnect keeps mappings and entries; switching CRM asks first. REST routes `performant-crm/v1/connection` and `/fields/refresh`.
* Contact Form 7: each accepted submission of a mapped form is stored as an entry waiting to be sent, during the submission and without contacting the CRM; an unticked consent box, an invalid email address or the `perfcrm_should_send` filter store a skipped entry without the address or the values. A failure of ours never changes the form's own result.
