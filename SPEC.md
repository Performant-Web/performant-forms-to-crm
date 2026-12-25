# SPEC: Performant Forms to CRM

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-forms-to-crm` (free on WordPress.org when checked 2026-12-06; recheck before submission) |
| Status | draft |
| Category | business-sites |
| Last updated | 2026-12-25 |
| Minimum versions | WordPress 6.8, PHP 8.0 (factory `research/PRODUCTION_PROFILE.md`) |
| Research | factory `research/performant-forms-to-crm.md` (figures of 2026-12-06), rechecked in §4 and §16 |
| Taste and defaults | factory [`design-guidance.md`](https://github.com/Performant-Web/factory/blob/main/design-guidance.md) |
| Prefix | `perfcrm_` (options, hooks, table); REST `performant-crm/v1`; namespace `Performant\FormsToCrm`; CLI `wp performant-crm` |

## 1. One-liner

Send Contact Form 7, WPForms and Fluent Forms entries to HubSpot or Pipedrive. Each entry shows as sent, waiting or failed, with the reason.

(140 characters.)

## 2. The problem and who has it

A business site's contact form is where its leads arrive, and the sales team works in a CRM. Somebody has to carry each enquiry from one to the other. When that link breaks (a token expires, the CRM is busy, a field is refused) nobody on the site sees it, and the enquiry is found days later or not at all.

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Marketing person at a manufacturer or service firm | Get every enquiry from the site's forms into the CRM as a contact | The form they already have, mapped in five minutes; a list that shows each entry and where it is |
| Sales lead | Trust that nothing was missed | When the CRM refuses something, the screen says which entry, why, and what to do; nothing is dropped while the connection is broken |
| Agency or developer | Connect a client's form to the client's CRM without adding a script to every page | No front-end code at all; the visitor's submission is never slowed by the CRM; a clean uninstall |

## 3. Evidence: the pains we fix

From 163 one- and two-star reviews of the category's top plugins, keyword-tagged, 6% from the last 24 months (factory research, 2026-12-06), and the plugin pages, review lists and support forum read on the dates in §16. Review titles are quoted; the review texts were not read.

| # | Pain | Source links | Our answer |
| --- | --- | --- | --- |
| P1 | The connection to the CRM drops, and the site owner has to keep reconnecting | Reviews titled "Always disconnecting the plugin" ([link](https://wordpress.org/support/topic/always-disconnecting-the-plugin/)) and "Plugin doesn't maintain connection to HubSpot" ([link](https://wordpress.org/support/topic/this-plugin-used-to-be-so-good/)); three of the 14 support threads listed on 2026-12-19 are about a lost connection, for example [this one](https://wordpress.org/support/topic/persistent-disconnection-oauth-token-drops-hubspot-wordpress-plugin/) | One long-lived token that the owner pastes in; no sign-in session to expire. If the CRM ever rejects the token, entries are held, not lost, and the status header says so in red (F1, F4, F7) |
| P2 | A CRM plugin slows the site (48% of the low-star reviews are crash or performance reports) | "Works but kills your performance" ([link](https://wordpress.org/support/topic/works-but-kills-your-performance/)); the same plugin's page says its "Javascript snippet" is installed on every page | No script, style or markup on any front-end page, and no CRM call during the visitor's submission (Must never 2 and 10, §10) |
| P3 | Spam ends up in the CRM as contacts | "plugin sends spam contacts" ([link](https://wordpress.org/support/topic/plugin-sends-spam-contacts/)) | Only submissions the form plugin itself accepted are stored; an optional "only when this box is ticked" rule per form (F2, F3) |
| P4 | Basic fields cost extra (38% of the low-star reviews are about billing or licensing) | The two closest plugins put custom fields, and one of them phone numbers, in their paid versions ([HubSpot integration](https://wordpress.org/plugins/cf7-hubspot/), [Pipedrive integration](https://de-ch.wordpress.org/plugins/integration-for-contact-form-7-and-pipedrive/)); "Feels like a student project" ([link](https://wordpress.org/support/topic/feels-like-a-student-project/)) | Every text field of the contact, custom ones and phone included, can be mapped. No account with us, no key of ours (STANDARDS N6, N11) |
| P5 | An entry that did not arrive leaves no trace | Contact Form 7 documents a status in which the submission completed "but the email failed to send" ([form status](https://contactform7.com/2023/12/17/form-status/)); STANDARDS N10's evidence ("silently stopped syncing") | Every accepted submission of a mapped form is a row with a status, the CRM's answer and the fix; automatic retries; Resend (F3 to F5) |

## 4. Competitors and our angle

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| [HubSpot All-In-One Marketing](https://wordpress.org/plugins/leadin/) (version 11.3.85) | 200,000+ | 2026-11-26 (API, 12-06, and the page's changelog) | 4.3/5 (207: 158 five-star, 13, 5, 10, 21 one-star; 15% are 1–2★) | The CRM's own plugin: its forms, popups, live chat and email inside WordPress; its page lists integrations with other form builders, WPForms and Gravity Forms among them | Needs its script on every page; HubSpot only; requires WordPress 5.8 and PHP 7.2, tested up to 6.9.12; its page does not describe a log of what was and wasn't delivered |
| [FluentCRM](https://wordpress.org/plugins/fluent-crm/) (3.3.7) | 80,000+ | 2026-11-20 (API, 12-06); "1 week ago" on the page copy of 2026-12-19 | 4.8/5 (251: 230, 5, 3, 6, 7; 5% are 1–2★) | A CRM that lives inside WordPress, with email campaigns; free link to Fluent Forms | A different job: it is the CRM, it does not send entries to an outside one |
| [Database for Contact Form 7, WPforms, Elementor forms](https://wordpress.org/plugins/contact-form-entries/) (1.6.1) | 60,000+ | 2026-12-01 (API, 12-06); "4 days ago" on the page copy of 2026-12-18 | 4.8/5 (124: 115, 2, 1, 3, 3; 5% are 1–2★) | Stores and lists entries, CSV export, privacy export and erase | Sending entries to a CRM is in paid extensions |
| [Integration for HubSpot and Contact Form 7, WPForms, Elementor, Ninja Forms](https://wordpress.org/plugins/cf7-hubspot/) (1.4.6) | 5,000+ | "5 days ago" on the page read 2026-12-19 | 4.9/5 (53: 51, 0, 1, 0, 1; 2% are 1–2★) | The closest product: field mapping, create or update, a log with resend, several form plugins | Custom fields, phone number fields and file attachments are in the paid version; requires WordPress 3.8 and PHP 5.3 |
| [Integration for Pipedrive and Contact Form 7, WPForms, Elementor, Ninja Forms](https://de-ch.wordpress.org/plugins/integration-for-contact-form-7-and-pipedrive/) (1.2.8) | 1,000+ | "5 days ago" on the page read 2026-12-19 | 5/5 (26, all five-star) | The same for Pipedrive, connected with an API key | Phone number, custom fields, leads, organizations and deals are in the paid version |

**Our angle in one sentence:** every accepted entry is kept on the site until the CRM confirms it, the visitor never waits for the CRM, and the owner sees each entry's state and the reason for any failure.

**Parity with the closest competitor's free version** (Integration for HubSpot and Contact Form 7, WPForms, Elementor, Ninja Forms; its page read 2026-12-19; the description only, the plugin was not installed).

| Their free version | Ours | Where |
| --- | --- | --- |
| Contact Form 7 and WPForms | v0.1, plus Fluent Forms | F2, F3 |
| Elementor Forms, Ninja Forms, Formidable Forms, "many other" form plugins | later, one integration at a time | §7 |
| Connects with OAuth 2.0 or a HubSpot API key; the owner's own HubSpot app | v0.1: the access token of the owner's own HubSpot app, pasted in; no sign-in flow | F1 |
| Choose the HubSpot object (contact, ticket and others) | v0.1: contacts; other objects later | F4, §7 |
| Map form fields to the object's fields, any number | v0.1: up to 30 fields per form, to the contact's text fields; other field types later | F2 |
| Filter submissions by what the visitor entered | v0.1: one rule per form, "only when this box is ticked"; other rules later | F2 |
| Send on submission, or by hand later | v0.1: sent in the background as soon as the site's scheduler runs; Resend by hand | F4, F5 |
| A log of each submission, sent or not, with resend | v0.1 | F5 |
| Extra form fields added to the record as a note | later | §7 |
| Create the record, or update it when it exists | v0.1: creates the contact; one that already exists is left unchanged and the entry is recorded as delivered, or is updated when the owner chooses that for the form | F2, F4 |
| Create or update tasks, tickets and companies; link a contact to a company or ticket | later | §7 |
| *Paid version:* custom fields and phone number fields | **in ours**, for text and phone fields | F2 |
| *Paid version:* file attachments | not doing in v1: files are never sent (Must never 8) | — |
| *Paid version:* deals, lists, workflows, owners | later | §7 |
| *Paid version:* campaign parameters (UTM, gclid) recorded with the entry | later | §7 |
| *Paid version:* visitor geolocation; email and phone lookup services | not doing: each sends the visitor's details to one more company | §7 |

**Parity, v0.2.** The rows above that say *later* and are not Pro candidates, written as v0.2 features. The v0.1 rows are unchanged.

| Their free version | Ours | Where |
| --- | --- | --- |
| Elementor Forms, Ninja Forms, Formidable Forms | **v0.2**, with Gravity Forms: one integration each | F8 |
| Map form fields to the object's fields, any number | **v0.2**: dropdown, multiple-choice, checkbox, number and date fields of the CRM contact, besides text | F9 |
| Filter submissions by what the visitor entered | **v0.2**: up to 5 rules per form (is, is not, contains, does not contain, is empty, is not empty), beside the v0.1 box | F10 |
| Extra form fields added to the record as a note | **v0.2**: the form fields the owner ticks, as one note on the contact | F11 |
| Choose the HubSpot object (contact, ticket and others); create tasks, tickets and companies; link a contact to a company or ticket | **v0.2**: with each entry, optionally also a company (HubSpot company, Pipedrive organization) linked to the contact, a task, and (HubSpot only) a ticket | F12 |
| *Paid version:* deals, lists, workflows, owners; campaign parameters (UTM, gclid) | stay Pro candidates (§7); not in v0.2 | §7 |

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | Forms to CRM |
| Tags (up to 5) | crm, hubspot, pipedrive, contact form 7, wpforms |
| Other phrases for the readme | contact form 7 to hubspot; wpforms to hubspot; fluent forms to pipedrive; wordpress forms to pipedrive; form entries not reaching crm; send form entries to crm |

How these were chosen: the nearest plugins are named "Integration for <CRM> and <form plugins>"; the phrases are the factory research's seed searches, limited to the products v0.1 works with (NAMING rule 4). Volumes were not measured (METHOD.md, known limits).

## 6. Must never

On top of STANDARDS §1. Checked against §4: none leaves the product behind the closest plugin's free version. Rule 2 differs from "send on submission" by, at most, the wait for the site's scheduler; the visitor's submission is faster for it.

1. **Lose an accepted entry without a trace.** Every submission that the form plugin accepted, on a mapped form, while a CRM is connected (a `broken` connection included), is a row in our table before that request ends. The values to send stay in the row until the CRM confirms them. Any error of ours is caught: it never stops the form plugin's own email, storage or success message.
2. **Make the visitor wait for the CRM.** The submission request makes no HTTP request of ours. Sending happens in the background job.
3. **Send or store anything the owner didn't set up.** Nothing is stored or sent until the owner has connected a CRM and mapped that form. Only the form fields named in the mapping are stored, and only they are sent, only to the connected CRM's host (§13). A form without a mapping is never read.
4. **Keep personal data longer than the job needs.** An entry's values are deleted the moment the CRM confirms it. The row itself (email address, status, the CRM's record number) is deleted after the retention period, 30 days by default, and the table has a row cap (§9).
5. **Show, log or export the token.** The CRM token is never printed in a page, a REST response, the log, Copy diagnostics, CLI output or a privacy export. The screen shows only which CRM is connected and when.
6. **Change what the form plugin does** (STANDARDS N9). No form, field, setting, email or stored entry of a form plugin is edited. We only listen to each plugin's documented "submission finished" hook.
7. **Hammer the CRM.** One entry at a time; a 429 answer pauses all sending; an entry the CRM refused is never retried by itself.
8. **Send files, passwords or card details.** File-upload, password and payment fields are not offered for mapping and are never read.
9. **Do unbounded work** (STANDARDS N8). Sending and clean-up run in the job runner in batches; the table and the log have caps (§9).
10. **Put anything on the front end.** No script, style, cookie or markup of ours on any page a visitor sees.

## 7. Scope

| Capability | In v0.1 |
| --- | --- |
| Connect one CRM: HubSpot or Pipedrive, with a token from the owner's own account | yes |
| Map the fields of Contact Form 7, WPForms and Fluent Forms forms to the CRM contact's text fields, custom ones included | yes, up to 50 forms and 30 fields a form |
| Create the contact; when the email address is already in the CRM, leave the contact unchanged or, if the owner chooses so for that form, update it | yes |
| Send in the background, with automatic retries and pauses | yes |
| A list of every entry with its state, the CRM's answer, the fix, Resend and Delete | yes, 30 days by default, up to 10,000 entries |
| "Only send when this box is ticked", per form | yes |
| An email to the owner when entries fail or the connection breaks | yes, when the owner switches it on |
| WordPress's privacy export and erase tools; WP-CLI; Copy diagnostics; Site Health info | yes |

The plugin does the whole job for one site and one CRM, and all of it is free: no account with us, no card, no key of ours.

**Not doing (v1), and why:**
- **More form plugins (Gravity Forms, Elementor Forms, Ninja Forms, Formidable Forms) and more CRMs (Zoho, Salesforce).** Each is one more integration to build and test against recorded answers. Later, in the order support requests ask for them. Salesforce and Zoho sign in with OAuth, which needs its own design.
- **Records other than contacts** (deals, leads, companies, tickets, tasks, notes, lists, owners). v0.1 works on one contact per entry. A note carrying the unmapped fields is the first addition planned.
- **CRM fields that aren't text** (dropdowns, checkboxes, dates, numbers). A wrong value there makes the CRM refuse the whole contact; they need per-type conversion and tests. Later.
- **Two CRMs at once, or rules that pick a CRM per entry.** One connection keeps the entry's state unambiguous.
- **Files.** Never sent (Must never 8).
- **Campaign parameters, the page address, the visitor's IP address.** Not captured in v0.1; only what the visitor typed into mapped fields is sent.
- **Geolocation and lookup services** that enrich an entry: each sends the visitor's details to one more company.
- **Deleting or changing a contact in the CRM from the site**, the erase tool included: v0.1 only creates and updates. The erase tool removes what is stored on the site and says that the CRM's copy must be removed in the CRM (F6).
- **Storing entries as a general "form database".** The table exists to deliver entries, not to browse them: values are deleted on delivery.

**Scope, v0.2.** Added to the table above; every line is marked **v0.2**. Each one needs no outside connection beyond the CRM host the owner already connected, no dependency and no new kind of personal data: what is read, stored and sent is still only what the owner named in the form's mapping.

| Capability | In v0.2 |
| --- | --- |
| Gravity Forms, Elementor Forms, Ninja Forms and Formidable Forms, mapped like the first three | **v0.2** (F8) |
| CRM fields that are dropdowns, multiple choices, checkboxes, numbers or dates, with a conversion per kind; a value that does not fit is left out, never sent wrong | **v0.2** (F9) |
| Up to 5 "only send when" rules per form | **v0.2** (F10) |
| A note with the form fields the owner ticks | **v0.2** (F11) |
| With the contact, optionally a company linked to it, a task, and for HubSpot a ticket | **v0.2** (F12) |

**Not in v0.2:** more CRMs (Zoho, Salesforce: the reasons above stand); deals, lists, workflows, owners and campaign parameters; everything else in the v0.1 list above.

## 8. User flows and acceptance criteria

Each flow says where its code lives (namespace `Performant\FormsToCrm`, under `src/`; the admin script under `assets/`), its empty and error states, and what it leaves out. Capability for every screen, route and action: `manage_options` (filter `perfcrm_capability`). v0.1 is done when every box is ticked.

**Build order.** Milestone 1: `Lifecycle`, `Entries`, `Connection` and `Crm\HubSpot` (F1 for HubSpot), `Forms` with `Integrations\ContactForm7`, `Mappings` and the Forms tab (F2), `Capture` (F3), `Sender` and `SendJob` for HubSpot (F4), the screen's shell with the status header's first lines (F7), the CRM lab (§12): one form reaches HubSpot end to end. Milestone 2: the Entries tab with Resend and Delete (F5), retention, the cap and the privacy tools (F6), the remaining status lines. Milestone 3: `Integrations\WPForms` and `Integrations\FluentForms`. Milestone 4: `Crm\Pipedrive` (the Pipedrive halves of F1 and F4). Milestone 5: the alert email, WP-CLI, Copy diagnostics, the multisite suite (F7). Open questions (§15): 1 and 8 touch milestone 1's capture and mapping issues; 2 and 3 milestone 1's HubSpot calls; 4, 5 and 8 milestone 3; 6 and 7 milestone 4. None blocks the table, the connection screen or the lab.

**Words used below.** *The CRM* is the one connected account, HubSpot or Pipedrive. *The connection* is the stored token and its state (F1). A *contact* is a HubSpot contact or a Pipedrive person. A *mapping* belongs to one form and says which form field fills which CRM field (F2); a form is *mapped* when it has a mapping that is switched on. An *entry* is one accepted submission of a mapped form, stored as one row of our table (F3). An entry's *values* are what the visitor typed into the mapped fields; they are held in the row's `payload` until the CRM confirms the entry. A *try* is one attempt to deliver one entry (F4).

**Entry states.** Every entry has exactly one stored `status`; `reason` says why where the table gives one.

| `status` | `reason` | Label shown | When | Fix shown |
| --- | --- | --- | --- | --- |
| `queued` | — | Waiting | stored and not yet tried; or held because the connection is broken or sending is paused | none; the status header explains a hold |
| `retry` | — | Will retry at <time> | a try failed with a temporary error (F4) and fewer than 5 tries were made | the CRM's code; "Resend to try now" |
| `sent` | — | Sent (created) or Sent (updated) | the CRM confirmed that it created or updated the contact; the values are deleted | — |
| `sent` | `matched` | Sent (already in <CRM>, left unchanged) | the contact exists and the mapping says to leave existing contacts unchanged; the values are deleted | none |
| `failed` | `rejected` | Refused by <CRM> | the CRM refused the entry (F4 tables) | the CRM's message; "Correct the form's mapping, then press Resend" |
| `failed` | `gave_up` | Not delivered | the fifth try failed | the last code; "Check <CRM>'s status, then press Resend" |
| `skipped` | `consent` | Not sent: box not ticked | the mapping's "only when ticked" field was not ticked | none |
| `skipped` | `email` | Not sent: no email address | the email field was empty or not a valid address | "Make the email field required in the form" |
| `skipped` | `filter` | Not sent: stopped by a filter | the `perfcrm_should_send` filter returned false | none |

A `skipped` row never holds an email address or values. `sent` and `skipped` are *finished*; `queued`, `retry` and `failed` are *undelivered*.

**F1 Connect a CRM.** Code: `Connection` (state and token), `Crm\Client` (the interface), `Crm\HubSpot`, `Crm\Pipedrive`, `Crm\Fields` (the cached field list), `Rest`. The Connection tab offers two choices, each with numbered instructions and a link to the CRM's own help page:

- **HubSpot:** the owner creates a private app in their own HubSpot account with the one permission `crm.objects.contacts.write`, and pastes its access token.
- **Pipedrive:** the owner pastes their personal API token and their company address (the part before `.pipedrive.com`, for example `acme`; lower-case letters, digits and hyphens, 1 to 63 characters, checked before any request).

Pressing Connect (`POST /connection`):
1. The input is checked (a token of 20 to 300 printable characters without spaces; for Pipedrive, the company address rule above). A bad value is refused with 400 and nothing is requested or stored.
2. One request loads the contact's fields: HubSpot `GET https://api.hubapi.com/crm/v3/properties/contacts` with `Authorization: Bearer <token>`; Pipedrive `GET https://<company>.pipedrive.com/api/v2/personFields?limit=500` with `x-api-token: <token>`, following `cursor` for at most 4 pages (2,000 fields).
3. On 200 the token is stored in `perfcrm_token`, the connection in `perfcrm_connection` (`crm`, `state` `connected`, the Pipedrive company address, the time), and the fields in `perfcrm_fields`; then any pause is cleared (`paused_until` and `consecutive_429` are reset) and `SendJob` is woken, so entries that were waiting are sent. Any other answer stores nothing and shows the message below.

| Answer to step 2 | Message | Stored |
| --- | --- | --- |
| 200 | "Connected to <CRM>. <n> contact fields found." | token, connection, fields |
| 401 | "<CRM> rejected this token. Copy it again from <CRM>; it may have been rotated or deleted." | nothing |
| 403 (HubSpot) | "This HubSpot app is missing the permission crm.objects.contacts.write. Add it to the app, then connect again." | nothing |
| 402 (Pipedrive) | "Pipedrive says this company account is not open (a trial may have ended)." | nothing |
| 404 (Pipedrive) | "No Pipedrive company was found at <company>.pipedrive.com. Check the company address." | nothing |
| 429 | "<CRM> is limiting requests right now. Try again in a minute." | nothing |
| anything else, a timeout or a connection error | "Could not reach <CRM>: <code or error>." | nothing |

**Which CRM fields can be mapped.** `Crm\Fields` keeps, for each field, its key, label and whether it is built in.
- HubSpot: every property whose `type` is `string`, with `hidden` false, `calculated` false and `modificationMetadata.readOnlyValue` false, except `email` (the mapping's email field fills it). One extra choice of ours, "Full name (split into first and last name)", key `perfcrm:fullname`: at send time the text before the first space goes to `firstname` and the rest to `lastname`. It is a fixed key offered whenever HubSpot is connected; it is not stored in `perfcrm_fields` and not counted in "<n> contact fields found".
- Pipedrive: `name`, `first_name`, `last_name`, `phone` (built in), and every custom person field whose type is `varchar`, `varchar_auto`, `text` or `phone`. The person's email is filled by the mapping's email field.

"Refresh fields" (`POST /fields/refresh`) repeats step 2 with the stored token and replaces `perfcrm_fields`; the same table applies, except that 401, 403 (HubSpot) and 402 set the connection to `broken` as in F4.

**Connection states**, stored in `perfcrm_connection.state`: no option at all means *not connected*; `connected`; `broken` with a `reason` of `token` (401), `scope` (HubSpot 403) or `account` (Pipedrive 402). Only F4's tables and Refresh fields set `broken`; only a successful Connect clears it. Connecting again with a new token for the same CRM replaces the stored token and field list and keeps mappings and entries. While not connected, nothing is captured (F3).

**Disconnect** (`DELETE /connection`, after a confirmation that names what it does): deletes the token, the connection and the field list; keeps mappings and entries; `queued` and `retry` entries stay as they are and wait. Connecting again to the same CRM resumes them.

**Switching CRM.** A Connect is a switch when any mapping, or any undelivered entry, has a `crm` other than the one being connected (whether or not a connection exists at that moment). The route then answers 409 `perfcrm_switch_needs_confirm`, naming the old CRM and the two counts, and the screen asks "Your <n> form mappings and <m> undelivered entries were made for <old CRM> and will be deleted". With `confirm_switch` true, steps 1 and 2 run as usual; only when step 2 answers 200 are all mappings and all entries deleted, and then step 3 stores the new token, connection and field list. A switch that fails at step 1 or 2 changes nothing: the old connection, if there is one, the mappings and the entries all stay.

**What shows when not connected.** With no mappings and no entries: the empty state below, alone. With mappings or entries kept from an earlier connection: the Connection tab first, with the same two choices and without the sentence "Nothing is stored or sent until you do"; the Entries tab, where rows can be deleted but not resent (the route answers 409); and the Forms tab, which lists the kept mappings with a Delete action only, under "Connect your CRM first".

Out of scope: a "Sign in with HubSpot" button or any OAuth flow; creating the private app for the owner; two connections.

- [ ] Given the lab answers 200 with 12 properties of which 8 are mappable, when a HubSpot token is connected, then the three options are stored, the screen says "Connected to HubSpot. 8 contact fields found.", and exactly one request was made, to `api.hubapi.com`.
- [ ] Given each other line of the table from the lab, then that message is shown and none of the three options exists.
- [ ] Given a Pipedrive company address of `acme.evil.com` or `Acme_1`, then the answer is 400 and no request was made.
- [ ] Given a connected site, when any admin page, REST response, Copy diagnostics block or CLI output is searched for the token, then it is not found (Must never 5).
- [ ] Given 2 mappings and 3 `queued` entries on HubSpot, when Disconnect is confirmed, then the token is gone, the mappings and entries remain, and no request is made by the next job run.
- [ ] Given the same site, when a Pipedrive token is sent without `confirm_switch`, then the answer is 409 naming HubSpot, 2 mappings and 3 entries, and nothing changes; with `confirm_switch` and the lab answering 401, nothing changes either; with `confirm_switch` and the lab answering 200, 0 mappings and 0 entries remain and the connection is Pipedrive's.
- [ ] Given 2 HubSpot mappings, no entries and no connection (after Disconnect), when a Pipedrive token is sent without `confirm_switch`, then the answer is the same 409.
- [ ] Empty state (not connected, no mappings and no entries): no tabs; above the foot of the screen (F7), the screen shows only "Connect your CRM to start sending form entries. Nothing is stored or sent until you do." and the two choices.

**F2 Map a form.** Code: `Forms` (the registry of integrations), `Integrations\Integration` (their interface), `Integrations\ContactForm7`, `Integrations\WPForms`, `Integrations\FluentForms` (each: is its plugin active, list its forms, list one form's fields, listen for a finished submission), `Mappings` (store and validate), the Forms tab of `Admin\Screen` (rendered by `Admin\FormsTab`, with the editor in `Admin\MappingEditor`), `assets/mapping.js`. An integration is loaded only when its plugin is active.

The Forms tab lists every form of the active form plugins: name, plugin, and "Not mapped", "On" or "Off". "Map" opens the editor for one form:
- **Email field** (required): one of the form's fields. Its value is the contact's email address and the key the CRM matches on.
- **Fields:** rows of "CRM field ← form field", 30 at most. Each CRM field can be used once. The form fields offered are every named field of the form except file uploads, password fields, payment and card fields, captchas and submit buttons.
- **Only send when this box is ticked** (optional): one checkbox or acceptance field of the form.
- **If the contact is already in the CRM:** "Leave it unchanged" (stored `keep`, the default: the entry is recorded as delivered, and nothing in the CRM is changed) or "Update it with these fields" (`update`).
- **On / Off.**

A mapping is stored as `{ crm, source, form_id, on, email_field, consent_field, existing, pairs: [ { crm_field, form_field } ] }` in the option `perfcrm_mappings`, keyed `<source>:<form_id>`; `crm` is the CRM it was made for (`hubspot` or `pipedrive`, taken from the connection when it is saved); `source` is `cf7`, `wpforms` or `fluentforms`. Saving (`POST /mappings`) refuses, with 400 and the field named: no email field; a CRM field that is neither in `perfcrm_fields` nor, for HubSpot, the fixed key `perfcrm:fullname`; a form field the form doesn't have; a CRM field used twice; a form field used in two rows; the email field or the consent field used in a row; more than 30 pairs; a 51st mapping; for HubSpot, `perfcrm:fullname` together with `firstname` or `lastname`; for Pipedrive, `name` together with `first_name` or `last_name`, or only one of `first_name` and `last_name`. A mapping with an email field and no pairs is valid (it sends the email address alone).

States on the Forms tab:

| State | Shown |
| --- | --- |
| Not connected | "Connect your CRM first", with a link to the Connection tab; no list of forms; mappings kept from an earlier connection are listed with a Delete action only |
| None of the three form plugins is active | "No supported form plugin is active. This version works with Contact Form 7, WPForms and Fluent Forms." |
| A form plugin is active and has no forms | "No forms found in <plugin>." |
| A mapping's form plugin is inactive, or its form was deleted | the mapping stays listed with "<plugin> is not active" or "Form not found", and a Delete action; nothing is captured for it |
| A mapped CRM field is no longer in the field list (after Refresh fields) | the row is marked "This field no longer exists in <CRM>" and the form shows "Needs attention"; entries are still sent, without that field |
| The mapping's email field or consent field is no longer in the form (the form was edited) | the form shows "Needs attention" with "The email field no longer exists in this form" or "The consent field no longer exists in this form"; its submissions become `skipped` / `email` or `skipped` / `consent`, as F3 says |
| A paired form field is no longer in the form | no mark; entries are sent without that field |
| A form plugin is active but lacks a class or function its integration calls | "<plugin> is active, but this version is not supported"; its forms are not listed and nothing is captured for it |

Out of scope: creating fields in the CRM; mapping one form field to two CRM fields; fixed values; rules other than the one checkbox.

- [ ] Given Contact Form 7's default form (fields `your-name`, `your-email`, `your-subject`, `your-message`) and HubSpot connected, when the email field is set to `your-email` and `perfcrm:fullname` ← `your-name` is added and saved, then `perfcrm_mappings` holds one mapping with those two values, `crm` `hubspot`, `existing` `keep` and `on` true.
- [ ] Given a mapping with `firstname` ← `your-name` and `perfcrm:fullname` ← `your-subject`, then saving answers 400 naming the full-name field and nothing changes.
- [ ] Given a form with a file-upload field and a password field, then neither is offered as a form field.
- [ ] Given 50 mappings, when a 51st is saved, then the answer is 400 "50 forms can be mapped" and nothing changes.
- [ ] Given each line of the states table, then that text is shown.

**F3 Capture a submission.** Code: `Capture`, called by the three integrations; `Entries` (the table). Each integration listens to its plugin's own hook and hands `Capture` the source, the form id and a reader: a function that returns the value of one named field of this submission. `Capture` reads nothing through it before step 2 has passed, and then only the consent field, the email field and the paired fields:

| Plugin | Hook | Fires | Values read from |
| --- | --- | --- | --- |
| Contact Form 7 | `wpcf7_mail_sent` and `wpcf7_mail_failed` | when a submission completed, whether or not the plugin's own email could be sent; never for the statuses `invalid`, `unaccepted`, `spam` or `aborted` | `WPCF7_Submission::get_instance()->get_posted_data()`, keyed by field name |
| WPForms (Lite included) | `wpforms_process_complete` | at the end of successful entry processing, after any errors would have stopped it | the hook's `$fields`, keyed by field id |
| Fluent Forms | `fluentform/submission_inserted` | after the submission was inserted (confirmed in 7.0.1: also for a submission stored as `spam` that Fluent Forms doesn't skip, so the integration skips any whose stored `status` is `spam`) | the hook's `$formData`, keyed by input name; a name input arrives as an array (`first_name`, `middle_name`, `last_name`) that the reader joins with single spaces |

`Capture` then, in this order, inside one `try` block whose failure is recorded with `Events::failure` and never reaches the form plugin:
1. Reads `perfcrm_mappings`. No mapping for this form, or it is off: stop. Nothing is stored or logged.
2. Reads `perfcrm_connection`. Not connected: stop. (`broken` continues: entries are held.)
3. The mapping has a consent field and its value is empty: a `skipped` / `consent` row; stop.
4. The email field's value, trimmed, is empty or fails `is_email()`: a `skipped` / `email` row; stop.
5. Builds the values: for each pair, the form field's value as plain text (an array, such as ticked checkboxes, joined with ", "; tags stripped; line breaks kept as single line feeds; trimmed; cut to 2,000 characters). Empty values are left out. No other submitted field is read.
6. Applies the filter `perfcrm_should_send( true, $values, $source, $form_id )`, where `$values` is the array of step 5 (form field → text) with the email address added under the email field's own key. False: a `skipped` / `filter` row; stop.
7. If the table holds 10,000 rows (filter `perfcrm_max_entries`), deletes one row, picked by one query: finished rows before `failed` rows before the rest, and the oldest (lowest id) within each. When the deleted row was undelivered, 1 is added to `perfcrm_state.dropped` (F7 shows it).
8. Inserts the row: `status` `queued`, `email`, `payload` (the values of step 5 as JSON, keyed by form field; the email address is in `email`, not in `payload`), `crm`, `created` and `next_try` now, `attempts` 0.
9. Wakes `SendJob` (F4): makes sure a run is due now, unless one is already due now or running. A run that the job scheduled for a later retry or the end of a pause does not count.

Steps 3, 4 and 6 insert their `skipped` row through step 7's cap rule too. The request makes no HTTP request. Out of scope: submissions made before the form was mapped (they are not imported); partial or abandoned entries; entries edited later in the form plugin.

- [ ] Given the F2 mapping and HubSpot connected, when the Contact Form 7 form is submitted with name "Ada Lovelace", email "ada@example.com" and a message, then exactly one row exists with `status` `queued`, `email` `ada@example.com`, a `payload` of `{"your-name":"Ada Lovelace"}` (the message, not mapped, is not stored), and the request log shows no outbound request during the submission.
- [ ] Given the same form with no mapping, or with the mapping off, or with the site not connected, then no row is created.
- [ ] Given a consent field that is not ticked, then one `skipped` / `consent` row exists with `email` and `payload` both null.
- [ ] Given the email "not-an-address", then one `skipped` / `email` row exists with `email` and `payload` both null.
- [ ] Given Contact Form 7's own email fails (the lab makes `wp_mail` fail), then the row is still created.
- [ ] Given a Contact Form 7 submission that the plugin marks as spam or invalid, then no row is created.
- [ ] Given `Entries::insert` throws, then the visitor still sees the form plugin's normal success message, and one failure is in the event log.
- [ ] Given a WPForms Lite form and a Fluent Forms form, each mapped, when each is submitted once, then each produces exactly one `queued` row with the mapped values.
- [ ] Given 10,000 rows of which 9,999 are `sent`, when one more submission arrives, then the table still holds 10,000 rows, the oldest `sent` row is gone and `dropped` is unchanged.

**F4 Send, retry, pause.** Code: `Sender` (one entry: build the request from the mapping, call the CRM, apply the tables below), `Crm\HubSpot`, `Crm\Pipedrive`, `Jobs\SendJob` on CORE C5. Every call goes through CORE C7 with C7's own retries set to 0 (the retries are ours, below), a 10-second timeout and a 2 MB response cap. C7 writes one event-log line per call: host, status code, milliseconds; never the token, the address's query, or the body. For Pipedrive the logged host is the site's own `<company>.pipedrive.com`; `Status` replaces the company part with `*` in every log line it hands to Copy diagnostics and Site Health (F7).

*The job.* One `SendJob` at a time (C5's lock). A batch takes up to 20 *due* entries (`status` `queued` or `retry`, `next_try` not after now), oldest `next_try` first, then lowest id, and stops starting new entries after 20 seconds. A run tries entries only when the connection is `connected` and now is not before `perfcrm_state.paused_until`; otherwise it tries nothing and goes straight to the list below. A batch ends early when an answer breaks the connection or sets a pause, and after 3 temporary answers in a row (the tables below). Every run stores its time in `perfcrm_state.last_run`.

*What the job schedules when a run ends*, the first line that applies:

| # | Situation | Scheduled |
| --- | --- | --- |
| 1 | the connection is not `connected` (none, or `broken`) | nothing. A successful Connect wakes the job (F1 step 3) |
| 2 | a pause is in force (`paused_until` is later than now) | one run at `paused_until`, so sending resumes by itself when the pause ends |
| 3 | the batch ended on 3 temporary answers in a row | one run 5 minutes later |
| 4 | due entries remain | the next batch, at once |
| 5 | `retry` entries remain | one run at the earliest `next_try` |
| 6 | otherwise | nothing, so an idle site runs nothing |

A wake (a new submission, Resend, a successful Connect) asks for a run now. During a pause or a broken connection that run tries nothing and lines 1 and 2 apply again. During line 3's five minutes a wake may run a batch sooner: the five minutes are only the job's own next run, not a hold on the entries.

"Send now" on the status header (`POST /send`) runs one batch of due entries inside that request, for sites whose scheduler is not running; it does not bring forward an entry whose `next_try` is later (Resend does). "Send now" and `wp performant-crm send` take the same lock as the job. When a batch is already running, "Send now" answers 200 with nothing tried and "A run is already in progress", and the CLI command waits up to 30 seconds for the lock, then exits 1 with the same message. Nothing here has a Cancel: a batch is at most 20 entries, and Disconnect stops all sending.

*Building the request.* The current mapping of the entry's form is applied to the stored values (so a corrected mapping applies to a Resend). A value whose form field is no longer in the mapping, or whose CRM field is no longer in the field list, is left out. An entry whose mapping was deleted becomes `failed` / `rejected` with "This form is no longer mapped". Switching a mapping Off only stops new submissions from being captured: entries already stored are still sent.

- **HubSpot, `existing` `keep` (the default):** one `POST https://api.hubapi.com/crm/v3/objects/contacts` with `{"properties":{"email":"<email>", …}}`. HubSpot refuses it when the email address already has a contact, and that refusal is the "already there" answer (§15.2).
- **HubSpot, `existing` `update`:** one `POST https://api.hubapi.com/crm/v3/objects/contacts/batch/upsert` with `{"inputs":[{"id":"<email>","idProperty":"email","properties":{"email":"<email>", …}}]}`.
- **Pipedrive:** first `GET https://<company>.pipedrive.com/api/v2/persons/search?term=<email>&fields=email&exact_match=true`; the first item, if any, is the person.
  - *The name.* From the entry's values that are not empty: a mapped `name` is sent as `name`; otherwise `first_name` and `last_name` are sent when both have a value; otherwise the one of them that has a value is sent as `name`; otherwise there is no name.
  - *No person found:* `POST /api/v2/persons` with the name (when there is none, the email address is sent as `name`), `emails: [{"value":"<email>","primary":true}]`, `phones: [{"value":"<phone>","primary":true}]` when a phone is mapped and not empty, and `custom_fields`.
  - *A person found and `existing` `keep` (the default):* no further call.
  - *A person found and `existing` `update`:* `PATCH /api/v2/persons/<id>` with the name (left out when there is none; the email address is never used as a name here) and `custom_fields` only, never `emails` or `phones`. When there is nothing to send, no PATCH is made and the entry is `sent` (updated).

*What each answer does.* Every try adds 1 to `attempts`, except a try whose answer holds the entry ("stays as it was"). "Temporary" means the entry becomes `retry`, with `next_try` 5 minutes, 30 minutes, 2 hours and 12 hours after the first, second, third and fourth try; a fifth try that fails the same way makes it `failed` / `gave_up`. "Stays as it was" means `status`, `attempts` and `next_try` are untouched.

| HubSpot answers | Entry | Job |
| --- | --- | --- |
| 200 or 201 with a record id (the create call's `id`; the upsert's `results[0].id`) | `sent`; `crm_id` the id; `crm_new` 1 for the create call, and from `results[0].new` for the upsert; `fields` the CRM field keys sent; `sent_at` now; `payload` set to null | continues |
| 409 to the create call (`existing` `keep`) | `sent` / `matched`; `crm_new` 0; `crm_id` stays null (the answer is not parsed for it); `fields` an empty list; `sent_at` now; `payload` null | continues |
| 207, 400, a 409 to the upsert, or any other 4xx not listed here | `failed` / `rejected`; `last_error` the answer's `message` (for 207, the first error's), cut to 500 characters; `next_try` null | continues |
| 401 | stays as it was | connection `broken` / `token`; the job stops |
| 403 | stays as it was | connection `broken` / `scope`; the job stops |
| 429 | stays as it was | pause (below); the job stops |
| 477 | stays as it was | paused for 60 minutes; the job stops |
| 423, 500, 502, 503, 504, 521 to 524, a timeout, a connection error | temporary | continues; after 3 temporary answers in a row the batch ends |

| Pipedrive answers (to any of its calls) | Entry | Job |
| --- | --- | --- |
| 200 or 201 to the create or the update; or a person found with nothing to update | `sent`; `crm_new` 1 for a create, 0 for an update; `crm_id` the person's id; `fields` the CRM field keys sent; `sent_at` now; `payload` null | continues |
| 200 to the search with a person found, and `existing` `keep` | `sent` / `matched`; `crm_new` 0; `crm_id` the person's id; `fields` an empty list; `sent_at` now; `payload` null | continues |
| 400, 405, 410, 415, 422, 404 to the search or the create, or any other 4xx not listed here | `failed` / `rejected`; `last_error` the answer's error text, cut to 500 characters; `next_try` null | continues |
| 404 to the update (the person was deleted in between) | temporary (the next try searches again) | continues |
| 401 | stays as it was | connection `broken` / `token`; the job stops |
| 402 | stays as it was | connection `broken` / `account`; the job stops |
| 403 | temporary | paused for 60 minutes; the job stops |
| 429 | stays as it was | pause (below); the job stops |
| 500, 501, 503, a timeout, a connection error | temporary | continues; after 3 temporary answers in a row the batch ends |

For both CRMs, an answer that is in neither table is handled like this: any other 5xx, any 3xx (redirects are not followed), and a 2xx whose body cannot be read or holds no record id are temporary; any other 4xx is `failed` / `rejected`.

*The pause.* Each 429 in a row doubles it: 1, 2, 4, 8, 16, 32, then 60 minutes (`perfcrm_state.consecutive_429`, `paused_until`). Any answer that is not 429 resets the count. A 429 pause holds every entry; no try is counted. The fixed 60-minute pauses (HubSpot 477, Pipedrive 403) are stored in the same `paused_until` and leave `consecutive_429` alone; HubSpot 477 counts no try, and Pipedrive 403 counts the try, as its row says, so an entry that Pipedrive keeps refusing ends as `failed` / `gave_up` instead of waiting for ever.

Every finished try also stores `last_code` on the entry and, on the `perfcrm_state` option, `last_code` and (for a 200 or 201) `last_success`. Actions fire for developers: `perfcrm_entry_sent` and `perfcrm_entry_failed` (§9).

Out of scope: sending several entries in one CRM request; checking afterwards that the contact still exists in the CRM.

- [ ] Given the F3 entry (its mapping has the default `existing` `keep`) and the lab answering 201 with id `501`, when the job runs, then exactly one POST was made, to `/crm/v3/objects/contacts`, whose properties are `email`, `firstname` "Ada" and `lastname` "Lovelace"; the entry is `sent` with no `reason`, `crm_id` `501`, `crm_new` 1, `fields` `["email","firstname","lastname"]`, `payload` null and `attempts` 1.
- [ ] Given the same entry and the lab answering 409 to the create call, then the entry is `sent` / `matched` with `crm_new` 0, `crm_id` null, `payload` null and `attempts` 1, and no second request was made.
- [ ] Given the mapping's `existing` set to `update` and the lab answering 200 with id `501` and `new` false, then exactly one POST was made, to `/crm/v3/objects/contacts/batch/upsert`, and the entry is `sent` with no `reason`, `crm_id` `501` and `crm_new` 0.
- [ ] Given the lab answers 500 then 201 and the test clock is moved 5 minutes on, then the entry is `retry` with `attempts` 1 after the first run and `sent` with `attempts` 2 after the second.
- [ ] Given the lab answers 500 to five tries with the clock moved past each `next_try`, then the entry is `failed` / `gave_up` with `attempts` 5, and a sixth run makes no request for it.
- [ ] Given the lab answers 400 with message "Property values were not valid", then the entry is `failed` / `rejected` with that text in `last_error`, `attempts` 1, its `payload` kept, and no retry is scheduled.
- [ ] Given 3 `queued` entries and the lab answering 401, when the job runs, then exactly one request was made, the connection is `broken` / `token`, all 3 entries are still `queued` with `attempts` 0, and a later run makes no request.
- [ ] Given the lab answers 429 three times in a row across three runs, then `paused_until` is 1, then 2, then 4 minutes after each answer, no entry's `attempts` changed, and a 200 afterwards resets `consecutive_429` to 0.
- [ ] Given 2 `queued` entries and the lab answering 429 once and 201 afterwards, then after the first run one run is scheduled at `paused_until`; when the test clock passes it, that run sends both entries with no new submission, Resend or "Send now" in between.
- [ ] Given a run that ends with the connection `broken`, then no run is scheduled; given a submission during a pause, then the woken run makes no request and one run is still scheduled at `paused_until`.
- [ ] Given a job batch is running, when "Send now" is pressed, then the answer is 200 with "A run is already in progress" and it makes no request of its own.
- [ ] Given 25 due entries and the lab answering 201, then the first batch sends exactly 20, the second 5, and afterwards no job is scheduled.
- [ ] Given Pipedrive connected, the search finding no person and the create answering 200 with id `77`, then exactly one GET and one POST were made, the POST has `name`, one `emails` item and the mapped `custom_fields`, and the entry is `sent` with `crm_id` `77` and `crm_new` 1.
- [ ] Given the search finds person `77` and `existing` is `keep`, then exactly one GET and no other request was made, and the entry is `sent` / `matched` with `crm_id` `77`.
- [ ] Given the search finds person `77` and `existing` is `update`, then one PATCH to `/api/v2/persons/77` is made whose body has no `emails` and no `phones`, and the entry is `sent` with no `reason` and `crm_new` 0.
- [ ] Given a Pipedrive mapping with `first_name` and `last_name` and an entry where only the first name was filled in as "Ada", then the create sends `name` "Ada" and neither `first_name` nor `last_name`; with both empty, `name` is the email address.
- [ ] Given 30 due entries and the lab answering 500 to everything, then the first batch makes exactly 3 requests, the next run is scheduled 5 minutes later, and 27 entries are still `queued` with `attempts` 0.
- [ ] Given a mapping switched Off while 2 of its entries are `queued`, then both are still sent and a new submission of that form creates no row.
- [ ] Given each remaining line of the two tables from the lab, then the entry and the job end as that line says.
- [ ] Given the scheduler never runs and 2 entries are `queued`, when "Send now" is pressed, then both are tried inside that request.

**F5 The Entries tab.** Code: `Admin\Screen` (the Entries tab), `Admin\EntriesTable`, `Entries`, `Rest`. A table rendered by the server, 50 rows a page, newest first: time, form (plugin and form name), email address, state (the label from the states table, with the code and message on expand, the CRM's record number for `sent` when there is one, and the names, never the values, of the CRM fields sent, read from the row's `fields`), tries. Filters: state (each `status`, and "Undelivered"), form. Search: an exact email address. The email is the primary column (the one that stays visible when the table collapses below 782 px): its cell holds the state label inline (shown only below 782 px) and the row actions, so a collapsed row reads as its email and state (#117). Row actions: **Resend** (for `failed`, `retry` and `queued`: the row becomes `queued`, `attempts` 0, `next_try` now, and the job is woken; `POST /entries/resend`), **Delete** (any row; `POST /entries/delete`). Bulk actions: Resend, Delete. A Resend of several rows resends those that can be resent and answers 200 with the ids resent and the ids refused (`sent` and `skipped` rows, and ids that don't exist); it answers 400, changing nothing, only when ids were given and none of them can be resent. "Resend all failed" (`failed: true`) with no `failed` row answers 200 with both lists empty. Above the table when any exist: "Resend all failed (<n>)" and "Delete all failed (<n>)", the second behind a confirmation.

| State | Shown |
| --- | --- |
| No rows at all | "No entries yet. Entries appear here when a mapped form is submitted." |
| No rows match the filter or search | "No entries match." with a "Clear filters" link |
| The list could not be read | "The entries could not be loaded: <database error>" |

Out of scope: editing an entry; showing an entry's values (they are sent, then deleted); CSV export.

- [ ] Given 12 fixture entries (3 `sent`, 2 `queued`, 2 `retry`, 3 `failed`, 2 `skipped`), when "Undelivered" is chosen, then 7 rows are listed.
- [ ] Given a `failed` / `rejected` entry, when its mapping is corrected and Resend is pressed, then it is `queued` with `attempts` 0, and the next run sends it with the corrected mapping.
- [ ] Given Resend on a `sent` or `skipped` row alone (a hand-made request), then the answer is 400 and the row is unchanged; given Resend on one `failed` and one `sent` row together, then the answer is 200, the first is `queued`, the second is unchanged and is listed as refused.
- [ ] Given a search for "ada@example.com", then only rows with that address are listed, and the page never shows any entry's values.
- [ ] Given a subscriber or a logged-out request, then the tab and both routes answer 403 or 401.

**F6 Retention, the cap and the privacy tools.** Code: `Jobs\CleanupJob`, `Entries`, `Privacy`. `CleanupJob` runs once a day while the plugin is active, and once on activation: it deletes every row whose `created` is older than the retention setting (7, 30 or 90 days; default 30), 500 rows a batch, whatever its status. When a run deletes undelivered rows it writes one event-log line with their number and adds it to `perfcrm_state.dropped`. The cap is F3 step 7.

`Privacy` registers, through CORE C13:
- **an exporter** ("Forms to CRM entries"): for the requested email address, each row's time, form, state, CRM and CRM record number, and the values still held, 100 rows a page;
- **an eraser:** deletes every row with that email address, 100 a page, and adds the message "Entries sent to <CRM> were removed from this site only. Remove the contact in <CRM> as well.";
- **privacy-policy text** naming the connected CRM, what is sent to it, and how long rows are kept.

- [ ] Given rows created 29 and 31 days ago and the default setting, when `CleanupJob` runs, then only the 31-day row is deleted.
- [ ] Given a 31-day-old `failed` row, then it is deleted, the event log has one line saying 1 undelivered entry was deleted, and `dropped` is 1.
- [ ] Given two rows for "ada@example.com" (one `sent`, one `failed` with values) and one for another address, when WordPress's export runs for that address, then it contains both rows and the second row's values, and nothing of the third.
- [ ] Given the same data, when WordPress's eraser runs for that address, then both rows are gone, the third remains, and the message about the CRM is returned.
- [ ] Given the retention setting is changed to 7 days, then the next run deletes rows older than 7 days.

**F7 Screen, status header, alert email, WP-CLI.** Code: `Admin\Screen` (CORE C3), `Status`, `Alert`, `Rest`, `Cli`. Tools → Forms to CRM, one screen rendered by the server, with tabs Entries (first once connected), Forms, Connection.

- **Status header** (`Status`), the first matching line. While no CRM is connected, only the first line and the grey line can apply:

| Colour | Condition | Text | Cleared when |
| --- | --- | --- | --- |
| red | the table could not be created | "The plugin's table could not be created: <database error>" | creation succeeds (tried on each visit) |
| red | the connection is `broken` | by reason: "<CRM> rejected the saved token." / "The HubSpot app is missing the permission crm.objects.contacts.write." / "Pipedrive says this company account is not open." Then: "<n> entries are waiting and will be sent when you connect again. They are kept for <days> days." with a link to the Connection tab | a successful Connect |
| red | `failed` entries exist | "<n> entries could not be delivered." with a link to the filtered list and "Resend all failed" | no `failed` row remains (resent, deleted, or aged out) |
| red | `perfcrm_state.dropped` is above 0 | "<n> undelivered entries were deleted, at the 10,000-entry limit or after <days> days." with Dismiss | Dismiss sets it to 0 |
| amber | sending is paused | "<CRM> asked us to slow down. Sending resumes at <time>. <n> entries are waiting." | the pause ends |
| amber | a due entry has waited more than 15 minutes and `perfcrm_state.last_run` is empty or more than 15 minutes ago | "<n> entries are waiting, but the site's scheduler has not run. Press Send now, and check that WP-Cron works on this site." with "Send now" | no such entry |
| amber | `retry` entries exist | "<n> entries will be tried again; the next at <time>." | none remain |
| amber | a mapping needs attention (F2) | "<n> forms need attention." with a link to the Forms tab | none does |
| amber | connected and no form is mapped | "Connected to <CRM>. Map a form to start sending." | a mapping is on |
| green | connected and a form is mapped | "Connected to <CRM>. <n> entries sent in the last <days> days." and, when any, "Last sent <time>." | — |
| grey | not connected | with no mappings and no entries, the F1 empty state's sentence; otherwise "No CRM is connected. <n> entries are waiting and <m> forms are mapped. Connect again to send them." | a successful Connect |

- **Alert email** (`Alert`), off by default. At the top of the Entries tab, once connected: an unticked box "Email me when entries fail or the connection breaks", an address field (empty; the placeholder is the site's admin address, and an empty field means that address, read from the `admin_email` option when the email is sent) and Save; the same two fields are on the Connection tab. While on: when a batch ends (whoever started it: the job, "Send now" or `wp performant-crm send`) with the connection newly `broken`, or with at least one entry newly `failed`, and no alert was sent in the last 24 hours (`perfcrm_state.last_alert`), one email goes through `wp_mail` to the address set, or to the site's admin address when the field is empty. Subject: "[<site name>] Forms to CRM: <n> entries were not delivered" or "… the connection to <CRM> needs attention"; when one batch leaves both, the connection subject is used. Body: the status header's text and a link to the screen. It never contains an email address, a value or the token. Whatever the email would say is on the status header whether or not the alert is on.
- **Foot of the screen, every tab:** "Keep settings when the plugin is deleted" (off), the retention choice, and Copy diagnostics (CORE C8), also in Site Health → Info: the CRM's name and connection state and reason; counts of entries by status; mapped forms by plugin; the retention and alert settings (the alert address shown as "set" or "not set"); the last response code; any pause; when the job last ran; and the last 20 log lines, in which a Pipedrive host is shown as `*.pipedrive.com`. No email address, no CRM message text, no Pipedrive company address, no token.

WP-CLI (a person at the shell counts as the owner):
- `wp performant-crm status`: the status header's line, the connection, and the counts by status.
- `wp performant-crm list [--status=<status>] [--format=table|json|csv]`; columns `id`, `created`, `source`, `form_id`, `status`, `reason`, `attempts`, `crm_id`, `last_code`. No email address and no values.
- `wp performant-crm send`: runs batches to the end in the CLI process and prints sent, failed and waiting counts.
- `wp performant-crm resend <id>… | --failed`: as F5's Resend; it prints the ids resent and the ids refused.
- Exit codes: 0 when the command finished (`send` with entries still waiting or failed included; the counts are printed); 1 when it stopped on an error (not connected, the connection `broken`, the table missing, `send` unable to get the job's lock within 30 seconds); 2 for a value we check and refuse (an unknown `--status` or `--format`; `resend` when none of the given ids can be resent, while `resend` with at least one id resent, and `resend --failed` with no `failed` row, exit 0); WP-CLI's own argument errors exit 1 before our code runs.

- [ ] Given each line of the status-header table, then the header shows that colour and text, and the higher line wins when two apply.
- [ ] Given a fresh install, then the alert box is unticked and no email is sent when an entry fails.
- [ ] Given the alert is ticked with the address field empty and the site's admin address is "owner@example.com", when a run leaves 1 entry newly `failed`, then exactly one email is sent, to "owner@example.com".
- [ ] Given the alert is on with "ops@example.com", when a run leaves 3 entries newly `failed`, then exactly one email is sent to that address with "3 entries were not delivered" in its subject, containing no entry's email address; a second failing run within 24 hours sends none.
- [ ] Given `wp performant-crm list --status=nope`, then the exit code is 2; given `wp performant-crm send` on a site that is not connected, then it is 1.
- [ ] Given a subscriber or a logged-out request, then the screen and every REST route answer 403 or 401.
- [ ] Given keyboard-only use and a screen reader (axe-core: no serious or critical violations), then every tab, the mapping editor and every action are reachable and labelled.

### v0.2 flows (F8 to F12)

v0.2 continues F1 to F7; nothing above is reworded. Where a v0.2 rule changes what a v0.1 line does, the v0.2 text says so and applies only to a mapping that uses the v0.2 option. A mapping made in v0.1 has none of the new keys and behaves exactly as before. The same capability, namespace, empty-state and "Words used" conventions apply. v0.2 is done when every box below is ticked.

**v0.2 build order** (the issues do not wait for a release). A: F9 (`Convert`) and F10 (`Rules`), which change no request to the CRM. B: F8, one issue per form plugin, each independent. C: F11 and the schema step it brings (the `steps` and `left_out` columns, §9). D: F12, on C. Open questions 9 to 14 (§15) touch B (9), A (10), C (11 and 12) and D (13 and 14); none blocks A.

**What v0.2 changes in the words of §6.** Rule 3 says only the form fields named in the mapping are stored and sent. In v0.2 a mapping also names the fields of its rules (F10, read and compared, never stored), of its note (F11) and of its extra records (F12); those are stored and sent only when the owner named them there. Rule 7 (one entry at a time, never hammer) holds for the extra requests: they run one after another, inside the entry's try. Rule 8 holds for every new field picker.

**F8 More form plugins.** Code: `Integrations\GravityForms`, `Integrations\ElementorForms`, `Integrations\NinjaForms`, `Integrations\FormidableForms`, each implementing `Integrations\Integration` exactly as the first three do (F2); registered in `Forms`; loaded only when its plugin is active. `source` values: `gravityforms`, `elementor`, `ninjaforms`, `formidable`. Each integration listens to its plugin's own documented "submission finished" hook and hands `Capture` the source, the form id and a reader, and each:
- fires `Capture` only for a submission its plugin accepted: never for one the plugin marked invalid, spam or unaccepted, and never for a draft or partial one;
- lists a form's fields without file uploads, passwords, payment and card fields, captchas and submit buttons (Must never 8);
- checks, before it does anything, that every class and function it calls exists, and when one is missing does nothing and the Forms tab says "<plugin> is active, but this version is not supported".

The hook, the shape of its arguments, the way a form's fields are listed and the spam status are not in this document: they are taken from each plugin's installed source and written in the integration's README, as for v0.1 (§15.9). Until they are confirmed, an integration is not registered.

Forms tab states, v0.2 wording that replaces the "None of the three form plugins is active" line only when at least one v0.2 integration is registered: "No supported form plugin is active. This version works with Contact Form 7, WPForms, Fluent Forms, Gravity Forms, Elementor Forms, Ninja Forms and Formidable Forms." Every other F2 state applies to the four unchanged. The editor, the mapping, F3 and F4 are unchanged; the Entries tab shows the plugin's name for the new sources. Permission: as F2.

Out of scope: any plugin not named here; creating or editing forms; reading entries a plugin stored before the form was mapped.

- [ ] Given each of the four plugins active with one form (name, email, phone, message, a consent checkbox, a file field), when the form is mapped and submitted once, then exactly one `queued` row exists with the mapped values and no outbound request was made during the submission.
- [ ] Given a submission that the plugin marks invalid or spam, then no row is created.
- [ ] Given each plugin's form with a file field and a password field (where the plugin has them), then neither is offered.
- [ ] Given one plugin active but lacking a function its integration calls, then its forms are not listed, the Forms tab says "<plugin> is active, but this version is not supported", and the other plugins' forms are unaffected.
- [ ] Given none of the seven plugins is active, then the Forms tab shows the v0.2 sentence above.
- [ ] Given a plugin's own email, stored entry and success message, then each is the same with our plugin active and inactive (Must never 6).

**F9 More field types.** Code: `Convert` (value to the CRM's kind), `Crm\Fields` (keeps each field's kind and options), `Sender` (applies `Convert` when it builds the request), `Admin\MappingEditor` (offers the fields and shows each field's kind). `Crm\Fields` classifies each CRM contact field as one of six *kinds*: `text` (v0.1's), `number`, `date`, `choice` (one option), `multi` (several options) and `yesno`; a field of any other type is not offered. How each CRM's own type names fall into the kinds, and what each kind is sent as, is open (§15.10); the rules below are ours and apply to the plain text that F3 step 5 stores.

| Kind | A value is accepted when | Sent |
| --- | --- | --- |
| `text` | always | as in v0.1 |
| `number` | after spaces are removed it is an optional minus sign, digits and at most one decimal separator (`.` or `,`) | the digits with `.` as separator |
| `date` | it is a real calendar date written `YYYY-MM-DD` | as written |
| `choice` | it equals, ignoring case and surrounding spaces, the label or the value of one of the field's options | that option's value |
| `multi` | every item of its ", "-separated list matches an option as in `choice` | the matched values, in the form the CRM asks for (§15.10) |
| `yesno` | it is not empty; the texts `0`, `no`, `false` and `off` (any case) mean no, anything else yes | yes or no |

A value that is not accepted is *left out*: the request is made without that field, the entry is still delivered, and the field's CRM key is recorded in the row's `left_out` (keys only, never values). Nothing is ever sent in a form the CRM would refuse the whole contact for. The editor shows each CRM field's kind and, for `date`, "The form must send the date as YYYY-MM-DD"; for `choice` and `multi`, "Only the CRM's own options are accepted"; and no longer says "text fields" where v0.1's editor does. Which kinds are offered depends on the stored field list: a list fetched before v0.2 has no kinds, so only text fields are offered until the owner presses Refresh fields, with the note "Refresh fields to map more field types". HubSpot's `perfcrm:fullname`, Pipedrive's name rules and the email field are unchanged. The 30-pair limit and "each CRM field once" hold.

States: *no field of another kind exists* in the CRM: the editor lists text fields only, as v0.1; *the CRM removed an option* after a refresh: values for it are left out (not an error). Permission: administrator, as F2.

The Entries tab, for a `sent` row with a non-empty `left_out`, adds "Left out: <CRM field labels>" to the expanded state; the status header does not change.

Out of scope: converting between date formats, currencies or units; creating options in the CRM; file and image fields.

- [ ] Given a number field mapped and the values "1 250,5", "12a" and "-3", then the request holds `1250.5` and `-3`, leaves the second out, and `left_out` holds that field's key once.
- [ ] Given a date field and the values "2026-02-30" and "2026-02-28", then the first is left out and the second is sent.
- [ ] Given a `choice` field with options labelled "Gold" (value `g`) and "Silver" and the values "gold " and "Bronze", then `g` is sent for the first and the second is left out.
- [ ] Given a `multi` field and "a, b, c" where `c` is not an option, then `a` and `b` are sent and `c` is not.
- [ ] Given a `yesno` field and the values "No" and "Yes", then no and yes are sent.
- [ ] Given a stored field list from v0.1, then only text fields are offered and "Refresh fields to map more field types" is shown; after Refresh fields the other kinds are offered.
- [ ] Given an entry where every value of a non-text field is left out and the email is present, then the entry is `sent` and `left_out` holds those keys.
- [ ] Given an entry's row, the page, a REST answer, a log line and the diagnostics block, then none holds a left-out value.

**F10 Rules.** Code: `Rules` (evaluates a mapping's rules against a submission), `Capture` (step 3a below), `Mappings` (validates), `Admin\MappingEditor` (the rule rows). A mapping may hold up to 5 rules, `rules: [ { form_field, op, value } ]`, besides v0.1's one consent field, which is unchanged. `op` is `is`, `is_not`, `contains`, `not_contains`, `empty` or `not_empty`; `value` (not for `empty` and `not_empty`) is text of up to 200 characters. All rules must hold for the entry to be sent. A rule is compared with the field's value as F3 step 5 makes it (plain text, arrays joined with ", ", trimmed), ignoring case.

`Capture` gains a step **3a, between steps 3 and 4**, for a mapping that has rules: it reads each rule's field through the reader (the only fields read besides F3's; the values are compared and never stored or logged) and, when any rule does not hold, inserts a `skipped` / `rule` row, through the cap rule of step 7, and stops. A mapping without rules skips this step and reads nothing more than in v0.1.

The editor's rule rows list the form's fields as F2 does. Saving (`POST /mappings`) refuses, with 400 and the field named: more than 5 rules; a form field the form doesn't have; an unknown `op`; a `value` over 200 characters, or given with `empty` or `not_empty`; a rule field that is the email field or the consent field is allowed (a rule on the email field is useful, for example "does not contain @example.com"); a rule field used in a pair is allowed.

Entry state added to the table in §8: `skipped` / `rule`, label "Not sent: a rule did not match", no fix text beyond "Change the form's rules if this entry should have been sent". Forms tab: "Needs attention" with "A rule's field no longer exists in this form" when a rule's field was removed from the form; its submissions become `skipped` / `rule` (a rule cannot hold on a field that is not there).

Empty state: no rules, nothing changes. Error state: a rule field that cannot be read at submission time counts as empty. Permission: administrator, as F2.

Out of scope: "or" between rules; rules on fields the form does not have; rules on the visitor's IP address, page or time; routing an entry to another form's mapping.

- [ ] Given a rule "country is Canada" and submissions with "canada" and "France", then the first is `queued` and the second is one `skipped` / `rule` row with `email` and `payload` null.
- [ ] Given five rules of which one fails, then one `skipped` / `rule` row exists; given six rules, then saving answers 400 and nothing changes.
- [ ] Given a rule field that is also a paired field, then it is stored in `payload` as a paired field and a rule-only field is not.
- [ ] Given a mapping with a consent field and a rule, when only the consent field is unticked, then the row is `skipped` / `consent`.
- [ ] Given a mapping without rules, then the submission reads no field beyond F3's and the query count is the v0.1 count (§10).
- [ ] Given a rule whose form field was removed from the form, then the form shows "Needs attention" and its submissions are `skipped` / `rule`.

**F11 A note with the other fields.** Code: `Extras` (the note's request, with F12's), `Crm\Client` (a `note` call, in `Crm\HubSpot` and `Crm\Pipedrive`), `Mappings`, `Admin\MappingEditor` (a "Note" section), `Entries` and `Lifecycle` (the `steps` and `left_out` columns, §9). The mapping gains `note: { fields: [form_field…] }` (up to 30 form fields, none a file, password or payment field). When it is not empty, each entry of the form also has a note on its contact: one line per field, "<form field label>: <value>", in the mapping's order, with the values as F3 step 5 makes them. The note goes with the contact in the same try (see *Steps*). A form field may be both paired and in the note. The note never holds the email address unless the owner added that field to it.

The note's fields are stored in `payload` like paired fields (Must never 3 is met because the owner named them) and are deleted with it when every step is done.

*Steps* (used by F11 and F12). A try now runs the entry's *steps* in order: `contact`, then, when the mapping asks for them, `note`, `company`, `task`, `ticket`. A step may need more than one request (F12's company: a lookup, a create, a link), made one after the other. When a step is confirmed its CRM id is stored in the row's `steps` (a JSON object, step → id; ids only, never values), and a later try, whether a retry, Resend or the next batch, skips every step already confirmed. An entry becomes `sent` only when every step is confirmed; until then a temporary answer makes it `retry` as F4 says, with `attempts` counted per try as F4 says. The answer tables of F4 apply to every step's request, with two additions: a step other than `contact` that is answered with HubSpot 403 makes the entry `failed` / `permission` (the connection stays `connected`; `last_error` names the missing permission as §15.11 records, and the fix is "Add the permission to the <CRM> app, then press Resend"); and a step other than `contact` that the CRM refuses makes the entry `failed` / `rejected` with `last_error` starting with the step's name ("Note: ..."). The contact stays in the CRM when a later step fails: nothing is rolled back and nothing is deleted there.

When the contact step ends as `matched` (an existing contact, `keep`), its record id may be unknown: HubSpot's 409 is not parsed in v0.1. A mapping that has any further step reads the id from the 409 answer when it holds it, else makes one lookup by email address (§15.12); when neither gives an id the entry is `failed` / `rejected` with "The existing contact's id could not be found" and its contact step is still counted as delivered.

Permission and connection: the note needs a permission on the CRM token that v0.1's connect instructions do not ask for (§15.11). The Connection tab adds, below the numbered instructions and only when HubSpot is connected, "To add notes, companies, tasks or tickets, the app also needs the permissions listed in the editor's section for them". Connecting, Refresh fields and every v0.1 mapping work without them. Which permission each step needs, per CRM, is recorded in §15.11.

States: no note fields chosen: no note, nothing changes; the editor's section says "No note: the other fields are not sent". A note field no longer in the form: no mark; the line is left out. A note that is empty after that: the step is skipped, not failed.

The Entries tab's expanded state lists the steps done ("Contact, note") and, for a failed entry, the step that failed. New entry state in §8's table: `failed` / `permission`, label "Not delivered: permission missing".

Out of scope: editing a note later; one note per field; notes from entries that were not delivered; reading the CRM's notes.

- [ ] Given a mapping with a note of 3 fields and the lab answering the contact create 201 and the note create 201, then one contact request and one note request were made, the entry is `sent` with `steps` holding both ids, and `payload` null.
- [ ] Given the note request answering 500 after the contact succeeded, then the entry is `retry`, `steps` holds the contact id only, and the next try makes no contact request.
- [ ] Given the note request answering HubSpot 403, then the entry is `failed` / `permission`, the connection is still `connected`, and the contact step stays confirmed.
- [ ] Given the note request refused with 400, then the entry is `failed` / `rejected` with `last_error` starting "Note:", and Resend after the mapping is corrected makes only the note request.
- [ ] Given a `matched` contact with an unknown id and the lab's 409 holding no id, then exactly one lookup by email is made; with no id found, the entry is `failed` / `rejected` "The existing contact's id could not be found".
- [ ] Given a mapping with no note, then exactly the v0.1 requests are made (no second request).
- [ ] Given the note's text, then neither the page, the log nor the diagnostics block holds it.

**F12 A company, a task and a ticket.** Code: `Extras`, `Crm\Client` (`company`, `task`, `ticket` calls, in `Crm\HubSpot` and `Crm\Pipedrive`), `Mappings`, `Admin\MappingEditor` ("Also create" section), `Sender`. The mapping gains `extras: { company?, task?, ticket? }`; each key, when present, holds `{ on, pairs: [ { crm_field, form_field } ] }` and `task` also `{ title }` (owner's text, up to 200 characters; the entry's values may not be inserted into it) and `ticket` only for HubSpot. At most one of each type per form, and the pairs of all extras together count toward the 30-field limit that applies to the mapping (F2). Each is made after the contact, in the order of *Steps* (F11):
- **company** (HubSpot company; Pipedrive organization): the form field mapped to the company's name is required; a company with that exact name is looked up first and, when found, used and never changed; otherwise one is created from the pairs; then the contact is linked to it. How the lookup, the create and the link are requested is §15.13's open question.
- **task:** one task for the contact with the owner's `title`, created with the contact linked. Fields beyond the title: none in v0.2.
- **ticket (HubSpot only):** one ticket from the pairs, linked to the contact.

Which CRM fields can be mapped for a company or ticket is decided as F1 decides for contacts, from the CRM's own field list for that record type, fetched when the owner opens that section for the first time and kept in `perfcrm_fields` under the record type (refreshed by Refresh fields); until fetched the section shows "Loading <CRM>'s <record> fields…", and with the answer failing, the message of F1's table for that answer. F9's kinds apply to those fields.

States: *nothing ticked*: nothing changes, no extra request. *The token lacks the permission*: the field list's request answers 403 and the section says "Add the permission to the <CRM> app, then reload"; entries that reach this step become `failed` / `permission` (F11). *The mapped company-name value is empty on an entry*: the company step is skipped, not failed, and `left_out` holds `company`. *Contact id unknown*: as F11. Permission: administrator.

Saving refuses, with 400 and the field named: a second extra of a type; `ticket` when Pipedrive is connected; a task title empty or over 200 characters; a company without a name field; any pair that breaks F2's per-field rules for the extra's own record type (a CRM field used twice, or not in that record type's list); more than 30 pairs in all.

The Entries tab, the `fields` column and Copy diagnostics (counts only) mention extras only by step name. Privacy: the company name, task title and ticket values are personal data only as far as the owner mapped them; the exporter and eraser of F6 cover them through the same rows, and the eraser's CRM message already says the CRM's copy remains.

Out of scope: updating a company, task or ticket; deals, owners, lists and workflows (Pro candidates); several tasks per entry; a task due date.

- [ ] Given a company mapping and the lab finding no company named "Acme", then one lookup, one create and one link were made after the contact, and `steps` holds `contact`, `company` ids.
- [ ] Given a company that exists, then no create is made, the existing company is linked, and nothing in it is changed.
- [ ] Given a task with the title "Call back" and the contact created as `501`, then one task request is made linked to `501`, and the entry is `sent` after it.
- [ ] Given Pipedrive connected, then saving a mapping with a ticket answers 400 and the editor does not offer one.
- [ ] Given the field list request for companies answering 403, then the section shows the permission message, and an entry whose mapping asks for a company ends `failed` / `permission` with the contact still delivered.
- [ ] Given an entry whose company name is empty, then no company request is made, the entry is still `sent`, and `left_out` holds `company`.
- [ ] Given a mapping with extras switched off or with no extras key (all v0.1 mappings), then exactly the v0.1 requests are made.
- [ ] Given 31 pairs across contact, company and ticket, then saving answers 400 and nothing changes.

**v0.2 entry states.** Added to the table in §8 (no row there changes):

| `status` | `reason` | Label shown | When | Fix shown |
| --- | --- | --- | --- | --- |
| `skipped` | `rule` | Not sent: a rule did not match | a rule of the mapping did not hold (F10) | "Change the form's rules if this entry should have been sent" |
| `failed` | `permission` | Not delivered: permission missing | a step other than the contact was refused by HubSpot's 403 (F11) | "Add the permission to the <CRM> app, then press Resend" |

`skipped` / `rule` rows hold no email address or values, as `skipped` rows never do. `failed` / `permission` is *undelivered* and is resent like `failed`.

## 9. Design

- **Components** (25, one job each; CORE excluded): `Connection` (the token and the connection's state), `Crm\HubSpot` and `Crm\Pipedrive` (each: the connect call, the field list, and one entry's requests, behind the interface `Crm\Client`), `Crm\Fields` (the cached list and which fields can be mapped), `Forms` (the registry of integrations), `Integrations\Integration` (the interface the three integrations implement), `Integrations\ContactForm7`, `Integrations\WPForms`, `Integrations\FluentForms`, `Mappings` (store and validate), `Capture` (a submission becomes a row), `Entries` (the table: insert, read, cap, delete), `Sender` (one entry's try and what its answer does), `Jobs` (`SendJob`, `CleanupJob` on CORE C5), `Alert` (the email), `Privacy` (exporter, eraser, policy text), `Admin\Screen` (the three tabs and `assets/mapping.js`), `Admin\ConnectionTab` (the Connection tab and the empty state's choices), `Admin\FormsTab` (the Forms tab's list and states), `Admin\EntriesTable` (the Entries tab's list, on `WP_List_Table`), `Admin\MappingEditor` (one form's mapping editor), `Rest` (the routes), `Status` (header, Site Health, diagnostics entry points; the block's text is built by its helper `Diagnostics`), `Cli`, `Lifecycle` (activation, migrations, uninstall).
- **CORE:** C1, C2, C3, C4, C5, C6, C7, C8, C12, C13. CORE is built inside this repo under `src/Core/` (namespace `Performant\FormsToCrm\Core`; CORE.md Packaging), since no shared package exists yet: `Events` (C6), `Http` (C7) and `Clock` (the test clock) are the first. No third-party library is bundled: both CRMs are called with WordPress's HTTP API.
- **The CRM hosts are fixed.** `api.hubapi.com` is a class constant. Pipedrive's host is always `<company>.pipedrive.com`, built from the checked company address. No filter or setting can point the plugin at another host; the dev-only lab answers both through `pre_http_request`.
- **Data.**

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| The CRM token (secret) | option `perfcrm_token` (autoload off) | none | yes, always, even with "Keep settings"; also on Disconnect |
| The connection: `crm`, `state`, `reason`, `company` (Pipedrive), `connected_at` | option `perfcrm_connection` (autoload off) | absent | yes, always |
| The CRM's contact fields: key, label, built in or custom; and when they were fetched | option `perfcrm_fields` (autoload off) | absent | yes, always |
| Mappings (50 at most, 30 pairs each; each names the CRM it was made for) | option `perfcrm_mappings` (autoload off) | empty | yes unless "Keep settings" |
| Settings: `retention_days` (7, 30, 90), `alert_on`, `alert_email` | option `perfcrm_settings` (autoload off) | 30, off, empty | yes unless "Keep settings" |
| Run state: `paused_until`, `consecutive_429`, `last_code`, `last_success`, `last_alert`, `dropped`, `last_run`, `cleanup_run` (the clean-up run's cutoff, deleted and undelivered counts, while a run spans batches) | option `perfcrm_state` (autoload off) | empty | yes |
| Schema version | option `perfcrm_db_version` (autoload on; CORE C12) | set on activation | yes |
| Entries | table `{prefix}perfcrm_entries`; cap 10,000 rows (F3 step 7; filter `perfcrm_max_entries`); rows older than the retention setting deleted daily | empty | yes, always, even with "Keep settings" |
| Job progress and locks | CORE C5 | none | yes |
| Event log (calls to the CRM, connection changes, clean-up summaries; no email addresses, no values, no CRM message text) | CORE C6, 30 days, cap 1,000 | empty | yes |
| Keep settings on uninstall | option `perfcrm_keep_data` (autoload off) | off | yes unless "Keep settings" |

No transient is used. The only autoloaded value is the schema version.

Table `{prefix}perfcrm_entries`:

| Column | Type | Holds |
| --- | --- | --- |
| `id` | BIGINT UNSIGNED, auto-increment, primary key | |
| `source` | VARCHAR(20) | `cf7`, `wpforms`, `fluentforms` |
| `form_id` | BIGINT UNSIGNED | the form plugin's own id |
| `created` | DATETIME (UTC) | when the submission was captured |
| `status` | VARCHAR(10) | `queued`, `retry`, `sent`, `failed`, `skipped` |
| `reason` | VARCHAR(20), null | `matched` (with `sent`); `rejected`, `gave_up` (with `failed`); `consent`, `email`, `filter` (with `skipped`) |
| `attempts` | TINYINT UNSIGNED, default 0 | tries made since the row was created or last resent |
| `next_try` | DATETIME (UTC), null | when the row is next due; null once finished or failed |
| `sent_at` | DATETIME (UTC), null | when the CRM confirmed it |
| `crm` | VARCHAR(20) | `hubspot` or `pipedrive` |
| `crm_id` | VARCHAR(40), null | the CRM's record number, when the CRM's answer gave one |
| `crm_new` | TINYINT(1), null | 1 created; 0 updated or matched |
| `fields` | TEXT, null | written when the entry is sent: a JSON list of the CRM field keys that were sent (`email` included), never their values; an empty list for `matched` |
| `last_code` | SMALLINT, null | the last HTTP status; 0 for a timeout or connection error |
| `last_error` | VARCHAR(500), null | the CRM's message for a refused entry |
| `email` | VARCHAR(254), null | the contact's email address |
| `payload` | LONGTEXT, null | the values as JSON, keyed by form field; null once finished |

Indexes: `(status, next_try)` for the job and the status header's counts; `(created)` for the default order and the clean-up; `(email)` for the search, the exporter and the eraser; `(source, form_id, created)` for the form filter.

- **REST**, under `performant-crm/v1`. Every route needs `manage_options` and the REST nonce; errors use CORE C4's shape. The tabs are rendered by the server; routes are for actions.

| Method and path | Does | Refuses with |
| --- | --- | --- |
| `POST /connection` (`crm`, `token`, `company`, `confirm_switch`) | F1 Connect | 400 bad input; 409 `perfcrm_switch_needs_confirm` when a mapping or an undelivered entry has another `crm` and `confirm_switch` is not true; 502 `perfcrm_crm_error` with the F1 message |
| `DELETE /connection` | F1 Disconnect | 200 even when not connected |
| `POST /fields/refresh` | refetches the CRM's fields | 409 `perfcrm_not_connected`; 502 with the F1 message |
| `GET /forms/<source>/<form_id>/fields` | one form's fields for the editor | 404 when the plugin is inactive or the form is missing |
| `POST /mappings` (one mapping) | creates or replaces it | 400 with the field; 409 not connected |
| `DELETE /mappings/<source>/<form_id>` | deletes it; its undelivered entries become `failed` / `rejected` at their next try | 404 when none |
| `POST /entries/resend` (`ids`: 1 to 50, or `failed: true`) | F5 Resend; answers the ids resent and the ids refused (both empty for `failed: true` with no `failed` row) and wakes the send job; a `broken` connection is allowed (the rows wait) | 400 `perfcrm_bad_ids` when `ids` is missing, empty, over 50 or not positive integers and `failed` is not true; 400 `perfcrm_nothing_to_resend`, changing nothing, when ids were given and none can be resent; 409 `perfcrm_not_connected` |
| `POST /entries/delete` (`ids`: 1 to 50, or `failed: true`) | deletes those rows whatever their status, or every `failed` row 500 at a time; ids that don't exist are ignored; allowed while not connected | 400 `perfcrm_bad_ids` when `ids` is empty or invalid and `failed` is not true |
| `POST /send` | runs one batch now | 409 not connected, `broken` or paused |
| `POST /settings` (retention, alert, keep settings, dismiss `dropped`) | saves | 400 with the field |
| `GET /status` | the status header, counts by status, the job's state | — |

- **Hooks for developers** (public API, STANDARDS N7). Filters: `perfcrm_capability`; `perfcrm_max_entries`; `perfcrm_should_send( bool $send, array $values, string $source, int $form_id )` (returning false skips the entry; `$values` holds the mapped form fields' values and the email address, keyed by form field, as F3 step 6 says, and never an unmapped field); `perfcrm_request_properties( array $properties, array $entry )`. Actions: `perfcrm_entry_sent( int $entry_id, string $crm, string $crm_id )`; `perfcrm_entry_failed( int $entry_id, string $reason, int $code )`.
  - `perfcrm_request_properties` runs once per try, just before the request is built. `$properties` is a flat array of CRM field key → text for everything about to be sent: for HubSpot after the full-name split (so `firstname` and `lastname`, never `perfcrm:fullname`), for Pipedrive the keys `name`, `first_name`, `last_name`, `phone` and the custom field keys, before the name rule and the request body are applied; `email` is included for both. A callback may change or remove values and cannot add a field: keys that were not in the array are dropped from the result, and `email` is put back as it was. `$entry` is the row as an array, without `payload`.
  - `perfcrm_entry_sent` fires each time an entry becomes `sent`, `matched` included; `$crm_id` is an empty string when the CRM gave no record number. `perfcrm_entry_failed` fires each time an entry becomes `failed`; `$code` is its `last_code`.
- **Admin UI.** One submenu, Tools → Forms to CRM (STANDARDS N2). The tabs and their lists are rendered by the server. One script, `assets/mapping.js`, runs the mapping editor and also sends every action button's request (Connect, Disconnect, Refresh fields, Resend, Delete, Send now, Dismiss, saving settings and the alert) to its route with `fetch`, shows the route's message, and reloads the tab; its 15 KB budget covers all of it. Without JavaScript the lists and Copy diagnostics still work and the actions do not. No dashboard widget, no admin-bar item, no notice outside our screen, nothing added to the form plugins' own screens.
- **Component → flows map.**

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Connection.php`, `src/Crm/Fields.php` | F1, F2, F4 | administrator |
| `src/Crm/HubSpot.php`, `src/Crm/Pipedrive.php`, `src/Crm/Client.php` | F1, F4 | administrator |
| `src/Forms.php`, `src/Integrations/*` | F2, F3 | administrator, logged-out visitor (submitting) |
| `src/Mappings.php` | F2, F3, F4 | administrator |
| `src/Capture.php` | F3 | logged-out visitor |
| `src/Entries.php` | F3, F4, F5, F6 | administrator, logged-out visitor |
| `src/Sender.php`, `src/Jobs/*` | F4, F6 | administrator |
| `src/Alert.php` | F7 | administrator |
| `src/Privacy.php` | F6 | administrator |
| `src/Admin/Screen.php`, `src/Admin/ConnectionTab.php`, `assets/mapping.js`, `src/Status.php`, `src/Diagnostics.php` | F1, F2, F5, F7 | administrator, subscriber (refused) |
| `src/Rest.php` | F1, F2, F4, F5, F7 | administrator, subscriber and logged-out (refused) |
| `src/Cli.php` | F7 | shell user |
| `src/Lifecycle.php` | §14 | administrator, network administrator |

**v0.2 additions to §9.** Nothing above is reworded.

- **Components added (7; 32 in all with the 25 above):** `Integrations\GravityForms`, `Integrations\ElementorForms`, `Integrations\NinjaForms`, `Integrations\FormidableForms` (F8, as the first three); `Rules` (F10: evaluates a mapping's rules, nothing else); `Convert` (F9: one value to one kind, nothing else); `Extras` (F11, F12: the request and the answer handling of a note, a company, a task and a ticket, through `Crm\Client`). `Crm\Client` gains the calls `note`, `company`, `task`, `ticket` and `lookup_contact`; `Crm\Fields` keeps kinds and options, and fields per record type.
- **Data.** `perfcrm_mappings`: a mapping may hold `rules`, `note` and `extras` (F10 to F12); a mapping without them is a v0.1 mapping. `perfcrm_fields`: each field also has `kind` and, for choices, `options`; fields of the company and ticket record types are kept under their type; a list without kinds offers text only. Table `{prefix}perfcrm_entries` gains two nullable columns, added by the v0.2 migration (CORE C12; adding a column loses nothing, and the migration is idempotent): `steps` TEXT, a JSON object of step name → the CRM's id for the steps confirmed (ids only, never values); `left_out` TEXT, a JSON list of CRM field keys or step names whose value was left out (never values). New `reason` values: `rule` (with `skipped`), `permission` (with `failed`). Both columns are deleted with the row, and with the table on uninstall; nothing else changes in §9's data table or in what uninstall keeps.
- **REST.** No new route. `POST /mappings` accepts the new keys and refuses as F10 to F12 say (400, the field named); Resend runs only a row's unconfirmed steps; `GET /forms/<source>/<form_id>/fields` answers for the four new sources.
- **Hooks.** `perfcrm_should_send` is unchanged and runs after step 3a; `perfcrm_request_properties` keeps its meaning for the contact's properties only and runs once per try, before the contact request, as before; `perfcrm_entry_sent` fires when the last step is confirmed.
- **Admin UI.** `assets/mapping.js` carries the rule rows and the "Note" and "Also create" sections inside its 15 KB budget; no new script, no new notice, no front-end output.
- **Component → flows map, v0.2.**

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Integrations/GravityForms.php`, `ElementorForms.php`, `NinjaForms.php`, `FormidableForms.php` | F8, F3 | administrator, logged-out visitor (submitting) |
| `src/Rules.php` | F10, F3 | administrator, logged-out visitor (submitting) |
| `src/Convert.php` | F9, F4 | administrator |
| `src/Extras.php` | F11, F12, F4 | administrator |

## 10. Performance budget

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page, any page, forms included (active vs inactive) | +0 queries, and no script, style or markup of ours (PR gate); time is recorded nightly as a trend, with no limit asserted | QUALITY.md §5, and the org pain suite's front-end check |
| The submission request of a form that is not mapped | 1 query of ours or fewer (reading the mappings); no HTTP request | a test on that request with the perf mu-plugin's per-caller query count |
| The submission request of a mapped form (the request where the product does its job) | below the cap, 4 queries of ours or fewer (mappings, connection, row count, the insert); at the cap, 6 or fewer (one more to pick a row and one to delete it), and 8 or fewer when the deleted row was undelivered (reading and writing `perfcrm_state`); the job runner's own queries to wake the job are not counted; no HTTP request; time is recorded nightly as a trend, with no limit asserted | the same test; the request log |
| `SendJob` | 20 entries or 20 seconds per batch; one entry at a time; nothing scheduled when nothing is waiting | job runner test with the lab |
| `CleanupJob` | 500 rows per batch, once a day | job runner test |
| Our screen, each tab, at 10,000 entries | 12 queries of ours or fewer; under 300 ms (nightly) | large product fixture |
| Our admin script and style | `mapping.js` 15 KB or less and the stylesheet 4 KB or less, gzipped; loaded only on our screen | the build's size check |
| Autoloaded options | under 100 bytes (the schema version) | autoload test (STANDARDS §4.3) |

"Queries of ours" are the entries of WordPress's `SAVEQUERIES` log whose caller list includes a function or method in the `Performant\FormsToCrm` namespace, leaving out those made inside CORE's job runner. The form plugin's own queries in the same request are not ours.

**v0.2 budget lines.** The v0.1 lines stand.

| Context | Budget | How measured |
| --- | --- | --- |
| The submission request of a mapped form with rules, a note or extras (F10 to F12) | the same queries as the v0.1 line (4, 6 and 8 or fewer; rules, note and extras are in the mappings already read); no HTTP request; rules read at most 5 fields through the reader | the same test, with a mapping that has 5 rules, a note and extras |
| The submission request of a form of any of the four new plugins, mapped or not | as the v0.1 lines for a mapped and an unmapped form | the same test per plugin |
| Front-end page, any page | +0 queries and no asset, with all seven integrations active | the org pain suite's front-end check |
| `SendJob` with extras | still 20 entries or 20 seconds per batch; an entry's steps run one after the other, at most 5 steps and 9 requests (the contact's 2 at most, a lookup of its id 1, note 1, company 3, task 1, ticket 1); the 3-temporary-answers rule counts every request | job runner test with the lab |
| The mapping editor (F9 to F12) | `mapping.js` still 15 KB or less gzipped; the record-type field lists are fetched once and kept, never on a page load of any other screen | the size check; a test of the editor's requests |

## 11. Compatibility

- Versions: the `PRODUCTION_PROFILE.md` floors and matrix.
- Runs alongside the factory conflict set, with Contact Form 7, WPForms Lite and Fluent Forms each active (alone and all three together), plus LiteSpeed Cache with page caching on (a cached form page still submits, and the entry is captured) and Akismet with Contact Form 7 (a submission Contact Form 7 gives the status `spam` is not captured).
- Form plugin versions: the current release of each at build time is what CI installs; each integration checks, before it does anything, that every class and function it calls exists; when one is missing it does nothing and the Forms tab says "<plugin> is active, but this version is not supported" (F2's states table).
- Themes and builders: nothing of ours is rendered, so none matters; a Contact Form 7 form inside Elementor's shortcode widget is in the suite.
- Multisite: supported, each site with its own connection, mappings and table. The table for a new site is created on `wp_initialize_site` and removed on `wp_uninitialize_site`; for a site that existed before network activation, `Lifecycle` creates it the first time our screen is opened or a WP-CLI command of ours runs there with no `perfcrm_db_version`. Until then nothing can be mapped on that site, so nothing is captured.
- Block editor, classic editor, shortcodes, widgets: nothing to support; the forms are the form plugins'.
- WooCommerce: nothing specific.

## 12. Tests that prove it

**The CRM lab.** The sandbox has no network, so a dev-only mu-plugin provides: recorded answers through `pre_http_request` for `api.hubapi.com` (the properties list; create 201 and 409; upsert 200 created and updated, and 207; 400, 401, 403, 429, 477, 500, a 200 with an empty body, a timeout) and for `acme.pipedrive.com` (person fields in two pages; search found and not found; create and update 200; 400, 401, 402, 403, 404, 429, 500, a timeout); a switch that makes `wp_mail` fail; a test clock for `next_try`, pauses and retention; and a request log of every host the site contacts. wp-env installs Contact Form 7, WPForms Lite and Fluent Forms, and the product fixture `tests/fixtures/forms-to-crm` creates one form in each (name, email, phone, message, a consent checkbox, a file field) and the 12 entries of F5; the large fixture holds 10,000 entries. Live CRMs are never called from CI (QUALITY.md §4). Lab files written from the published reference, before a real account has been recorded, have names ending in `-derived` (#74 for HubSpot, #31 for Pipedrive).

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| P1, F1, F4 | PHPUnit `ConnectionTest`, `SenderTest`; Playwright `connect.spec` | every F1 criterion; a 401 holds entries without counting a try; reconnecting sends them |
| P2, Must never 2, 10 | the org pain suite's front-end check; Playwright `submit.spec` with the request log | +0 queries and no asset on front-end pages; no outbound request during a submission |
| P3, F3 | PHPUnit `CaptureTest`; Playwright `submit.spec` | spam, invalid and unticked-consent submissions create no `queued` row |
| P4 | Playwright `mapping.spec`; `fresh-install.spec` | a custom text field and a phone field can be mapped and are sent; nothing asks for an account, a key of ours or a card; no licence code is in the build |
| P5, Must never 1 | PHPUnit `CaptureTest`, `SenderTest`; Playwright `entries.spec` | every accepted submission of a mapped form has a row; every line of F4's tables ends in the stated state; an exception of ours leaves the form's own result untouched |
| Must never 3 | PHPUnit `CaptureTest`, `SenderTest`; request log | unmapped forms and unmapped fields are never stored or sent; the only hosts contacted are the connected CRM's |
| Must never 4 | PHPUnit `EntriesTest`, `CleanupJobTest` | `payload` is null on every finished row; rows past retention are gone; the cap holds |
| Must never 5 | PHPUnit `ConnectionTest`; Playwright `connect.spec` | the token appears in no HTML, REST response, log line, diagnostics block, export or CLI output |
| Must never 6 | Playwright `submit.spec` | each form plugin's email, stored entry and success message are the same with our plugin active and inactive |
| Must never 7 | PHPUnit `SenderTest`, `SendJobTest` | one request at a time; the 429 pauses double to 60 minutes; a refused entry is not retried |
| Must never 8 | PHPUnit `FormsTest` | file, password and payment fields are never offered or read |
| Must never 9 | large fixture, nightly | every batch inside §10 at 10,000 entries |
| F2 | PHPUnit `MappingsTest`; Playwright `mapping.spec` | every F2 criterion and state |
| F5 | Playwright `entries.spec`, `permissions.spec` | filters, search, Resend (alone and mixed), Delete; the field names shown come from `fields`; 400, 401 and 403 answers |
| F6 | PHPUnit `CleanupJobTest`, `PrivacyTest` | every F6 criterion |
| F7 | PHPUnit `StatusTest`, `AlertTest`, `CliTest`; Playwright `screen.spec`, `a11y.spec` | the status-header table; the alert's default, content and 24-hour limit; exit codes; axe-core clean |
| §14 | upgrade and uninstall suites (CORE C12, C14) | the leftover scan is empty after uninstall; with "Keep settings", only `perfcrm_mappings`, `perfcrm_settings` and `perfcrm_keep_data` remain |

Edge cases to test, each with its expected result: a name of one word mapped to "Full name" (`firstname` gets it, `lastname` is not sent); an email with upper-case letters and spaces around it (trimmed, sent as typed); a checkbox group with three ticked values mapped to a text field (sent as "a, b, c"); a value of 3,000 characters (cut to 2,000); the same person submitting twice within a second (two rows, two tries; the second is `sent` / `matched`, or an update when the mapping says `update`); a mapping deleted while its entry is `queued` (the entry becomes `failed` / `rejected` "This form is no longer mapped"); the form plugin deactivated while entries are `queued` (they are still sent); Disconnect while a batch is running (the batch's current entry finishes, the rest stay `queued`); the job runner on Action Scheduler and on plain WP-Cron; two submissions arriving while 9,999 rows exist (the table ends at 10,000); a Pipedrive field list of 501 fields (two pages, all offered).

**v0.2 tests.** The lab gains recorded answers, in files ending `-derived` until a real account is recorded (§15.10 to §15.14): field lists with kinds and options; the note, company (lookup found and not found, create, link), task and ticket calls with 200, 400, 403, 429 and 500; the contact lookup by email. The product fixture gains one form in each of the four new plugins (name, email, phone, message, a country dropdown, a date, a consent checkbox, a file field).

| Flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| F8 | PHPUnit `GravityFormsTest`, `ElementorFormsTest`, `NinjaFormsTest`, `FormidableFormsTest`; Playwright `submit.spec`, `mapping.spec` per plugin; the front-end check with all seven active | every F8 criterion for each plugin; Must never 6 and 8 hold |
| F9 | PHPUnit `ConvertTest`, `FieldsTest`, `SenderTest` | every accepted and left-out case of the kinds table; a v0.1 field list offers text only; `left_out` holds keys, never values |
| F10 | PHPUnit `RulesTest`, `CaptureTest`, `MappingsTest`; Playwright `mapping.spec` | every operator; 5 rules at most; `skipped` / `rule` rows hold no email address or values; a mapping without rules reads no extra field |
| F11 | PHPUnit `ExtrasTest`, `SenderTest`, `LifecycleTest` (the migration, run twice); Playwright `entries.spec` | steps are resumed, never repeated; 403 gives `failed` / `permission` with the connection untouched; Resend runs only unconfirmed steps; the migration is idempotent and loses no row |
| F12 | PHPUnit `ExtrasTest`, `MappingsTest`; Playwright `mapping.spec` | company found or created and linked; task; ticket for HubSpot only; the 30-pair total; no extra request for a v0.1 mapping |
| Must never 3, 7 | PHPUnit `CaptureTest`, `SenderTest`; request log | only the named fields are read, stored and sent; the only hosts contacted are the connected CRM's; one request at a time |
| §14 | upgrade suite | a v0.1 site upgraded keeps its mappings, entries and settings, and each v0.1 mapping behaves as before |

Edge cases to test, each with its expected result: a rule on a field that is also the email field; a note field that is also a paired field; a number of "1.250,5" (left out: two separators); a `multi` value with a trailing comma; a company name that differs only by case from an existing one (a lookup on the exact name finds none: a company is created, as §15.13 allows); the contact created and the process stopped before the step was saved (the next try creates again and the CRM answers as for any repeat: `matched`, or an update); a mapping switched Off while an entry has steps left (they still run); the connection `broken` between two steps (the entry stays as it was, `steps` kept).

## 13. Privacy, security and outside connections

- **Requests made by the site itself.** Only to the CRM the owner connected, only after the owner pressed Connect, and for sending only for forms the owner mapped (STANDARDS N4). Listed in the readme's "External services" section with links to each CRM's terms and privacy policy:

| Host | When | What is sent |
| --- | --- | --- |
| `api.hubapi.com` (HubSpot) | the owner presses Connect or Refresh fields | the token, in a header; nothing else |
| `api.hubapi.com` (HubSpot) | the background job, once per entry of a mapped form; "Send now" and Resend start the same job | the token; the contact's email address and the values of the mapped fields |
| `<company>.pipedrive.com` (Pipedrive) | the owner presses Connect or Refresh fields | the token, in a header; nothing else |
| `<company>.pipedrive.com` (Pipedrive) | the background job, once per entry of a mapped form | the token; the email address (in the search and the create); the values of the mapped fields |

  Retry and pause rules are F4's. Every call goes through CORE C7 and is logged there (host, status, time).
- **Email:** only the alert of F7, off until the owner switches it on, sent through the site's own mail to the address the owner set (the site's admin address when the field is left empty); it carries counts, never personal data.
- **Requests made by a browser:** none. Nothing is ever sent to us. No account with us, no card, no email address asked for.
- **Personal data stored:** for each entry of a mapped form, the visitor's email address and the values of the mapped fields. The values are deleted when the CRM confirms the entry; the row, with the email address, its state, the CRM's record number and the names of the fields sent, is deleted after the retention period (30 days by default) or at the row cap. No IP address, user agent or page address is stored. The exporter and eraser of F6 cover it by email address; the privacy-policy text says which CRM receives the data.
- **Security beyond STANDARDS §3:** the token is a secret (§3.6): autoload off, write-only in the UI and REST (the field is always shown empty), absent from every output, deleted on Disconnect and always on uninstall. The CRM hosts cannot be changed by input (§9), so no request can be pointed at another server. Values from visitors are stored as plain text, escaped on output, and sent as JSON strings; the CRM's error text is treated as untrusted and escaped. `Capture` runs for logged-out visitors but only inside the form plugins' own submission hooks, after their checks; it exposes no route of its own.

**v0.2 additions to §13 and §14.**
- **Outside connections: none new.** The hosts are the same two, built as §9 says. v0.2 adds requests to them, only for forms whose mapping asks for a note, a company, a task or a ticket, and only from the background job, once per step of an entry (Must never 2). The table in §13 gains the same two rows' wording: "the background job, once per step of an entry of a mapped form"; what is sent is the token, the contact's email address (only where a lookup or the note needs it) and the values the owner named in that section of the mapping. The readme's "External services" section is updated in the implementing issue.
- **Personal data stored.** Nothing new in kind: the rule fields are read and never stored; the note's fields and the extras' fields are stored in `payload` until the CRM confirms the last step, like paired fields. `steps` holds ids only and `left_out` field keys only; both go with the row.
- **Security.** The new record-type field lists and the CRM's error texts are escaped on output and treated as untrusted. A rule's `value`, a task's title and a note's text are plain text, escaped on output and sent as JSON strings.
- **Upgrade.** The v0.2 migration (CORE C12) adds the `steps` and `left_out` columns to the table, once and idempotently; no row, option or mapping is changed, deleted or moved, and a v0.1 mapping needs no change. The field list is not refetched by the upgrade (no request on upgrade); kinds appear after Refresh fields. Downgrading to v0.1 leaves the two columns unused and loses nothing.
- **Uninstall and deactivate:** unchanged; the new columns go with the table.

## 14. Install, upgrade, deactivate, uninstall

- **Activate:** creates and verifies the table, sets `perfcrm_db_version`. Makes no request and shows no notice. Nothing is captured until a CRM is connected and a form mapped.
- **Upgrade:** versioned, idempotent migrations keyed on `perfcrm_db_version` (CORE C12); v0.1 is the first version.
- **Deactivate:** stops the jobs and keeps everything. Submissions made while the plugin is inactive are not captured. Nothing is deleted while it is inactive; on reactivation `CleanupJob` runs first, so rows past the retention period are removed, and the undelivered entries that remain are sent.
- **Uninstall:** deletes the table, every option and the scheduled jobs. With "Keep settings" ticked, the mappings, the settings and that choice stay; the token, the connection, the field list and every entry are deleted regardless, because they are a secret and personal data that nothing would clean up afterwards.
- **Multisite:** as §11; uninstall walks the sites 100 at a time.

## 15. Open questions

1. **Contact Form 7's hooks.** `wpcf7_mail_sent`, `wpcf7_mail_failed` and `WPCF7_Submission::get_posted_data()` are used widely but Contact Form 7 publishes no hook reference. *The developer confirms both hooks, their argument and the status values in the installed plugin's source in the first capture issue; if `wpcf7_mail_failed` is absent, `wpcf7_submit` with the result's status is used instead.*
2. **HubSpot's exact answers.** The documentation read gives the upsert's 200 and 207 and the error shape, but not the single create call's success code (201 is assumed), nor the answer when the email address already exists, nor which `type` value phone properties carry. The default path depends on the second: F4 treats 409 as "already there", which a user's report in HubSpot's community describes (§16) and HubSpot's own pages read do not. Written from the published reference, unconfirmed; recorded from a real account before release. *The developer records real answers from a HubSpot developer test account for the lab (#74) and corrects F4's HubSpot table and F1's field rule to match before release.*
3. **HubSpot's token length and format** are not documented; F1's 20-to-300-character rule is ours. Written from the published reference, unconfirmed; recorded from a real account before release. *The developer records a real token's length and format for the lab (#74) and widens the rule if a real token falls outside it, before release.*
4. **The shape of WPForms' `$fields` items** (assumed: `id`, `name`, `value`, `type` per field) and whether the hook fires identically in WPForms Lite (the documentation says only that `$entry_id` is 0 there). *The developer confirms in the lab with WPForms Lite installed.*
5. **Fluent Forms:** the keys of `$formData`, how to list a form's inputs, and whether a submission marked as spam still fires `fluentform/submission_inserted` (if it does, the integration skips it by the submission's status). *Confirmed in 7.0.1 (`src/Integrations/README.md`): `$formData` is keyed by `attributes.name`; a form's inputs are read from the JSON in `fluentform_forms.form_fields` (containers hold `columns[].fields`); the hook does fire for a stored spam submission unless Fluent Forms' own setting skips processing, so the integration checks the stored status.*
6. **Pipedrive's answer shapes.** The reference read shows `success` and `data` but not the fields inside: the person's id in a create answer, the items of a search answer, each field's key, name and type in the field list, and the error text's key. Written from the published reference, unconfirmed; recorded from a real account before release. *The developer records real answers from a Pipedrive sandbox account for the lab (#31) before release.*
7. **Pipedrive's company address.** The documentation's examples call `https://<company>.pipedrive.com/api/v2/…`; whether a wrong company address answers 404 or something else was not read. Written from the published reference, unconfirmed; recorded from a real account before release. *The developer records it (#31) and corrects F1's table before release.*
8. **How each form plugin lists a form's fields** (for the editor and for leaving out file, password and payment fields) was not read from documentation. *The developer takes it from each plugin's source and names the calls in the integration's README.*
9. **The four new form plugins' hooks.** For Gravity Forms, Elementor Forms, Ninja Forms and Formidable Forms: the "submission finished" hook, its arguments, how to tell a spam, invalid or draft submission, and how to list a form's fields were not read from documentation. *The developer takes each from the installed plugin's source in that plugin's integration issue, names the calls in the integration's README, and does not register the integration until they are confirmed (F8).*
10. **CRM field types and options.** How HubSpot's property types and Pipedrive's person-field types fall into F9's six kinds, where each field's options are in the field list, and the form each kind is sent in (a `multi` value, a `yesno` value, a date). Written from the rules in F9, unconfirmed. *The developer reads the published reference of each CRM and records answers from a test account for the lab, and corrects F9's table to match.*
11. **The permission each extra step needs,** per CRM, and the text of a 403 that names it (notes, companies, tasks, tickets). Not in this document. *The developer takes them from each CRM's published reference, writes them in F11's editor text and the Connection tab, and records a 403 for the lab.*
12. **A contact's id from HubSpot's 409** (whether the answer holds it) and the lookup by email address that gives it otherwise. *Recorded with §15.2 (#74); F11's wording is corrected to match.*
13. **Companies.** How a company (HubSpot) or organization (Pipedrive) is looked up by exact name, created, and linked to a contact; whether a lookup by name is exact. *The developer reads the published reference and records the answers from a test account for the lab.*
14. **Tasks and tickets.** The minimum fields a task and a ticket need, and how each is linked to the contact. *As 13; F12's "Fields beyond the title: none" is corrected if a ticket needs more.*

## 16. Sources

- HubSpot All-In-One Marketing: https://wordpress.org/plugins/leadin/ (version 11.3.85, installs, ratings by star, requirements, the form-builder integrations it lists, the "Javascript snippet" FAQ; read 2026-12-19 from a copy stored 2026-12-18). Its review list https://wordpress.org/support/plugin/leadin/reviews/ and its two-star list (`?filter=2`), titles and dates only; its support forum https://wordpress.org/support/plugin/leadin/active/ (14 threads listed; 3 about a lost connection, 2 about pages not loading; read 2026-12-19).
- FluentCRM: https://wordpress.org/plugins/fluent-crm/ (version 3.3.7, installs, ratings by star, self-hosted, form integrations; read 2026-12-19). Last-updated 2026-11-20 from factory `research/performant-forms-to-crm.md` (API, 2026-12-06).
- Database for Contact Form 7, WPforms, Elementor forms: https://wordpress.org/plugins/contact-form-entries/ (version 1.6.1, installs, ratings by star, free features, CRM sending in paid extensions; read 2026-12-19 from a copy stored 2026-12-18). Last-updated 2026-12-01 from the factory research.
- Integration for HubSpot and Contact Form 7, WPForms, Elementor, Ninja Forms: https://wordpress.org/plugins/cf7-hubspot/ (free and paid features) and its copy at https://uk.wordpress.org/plugins/cf7-hubspot/ (version 1.4.6, installs, ratings by star, requirements; read 2026-12-19). The first copy's changelog ended at 1.3.4 and showed no sidebar figures; the second is used for the figures.
- Integration for Pipedrive and Contact Form 7, WPForms, Elementor, Ninja Forms: https://de-ch.wordpress.org/plugins/integration-for-contact-form-7-and-pipedrive/ (version 1.2.8, installs, ratings, free and paid features; read 2026-12-19).
- Low-star review themes (163 reviews; crash or performance 48%, billing or licensing 38%, support 33%) and the linked reviews: factory `research/performant-forms-to-crm.md` (2026-12-06).
- HubSpot private apps (created by a super admin; `Authorization: Bearer`; 100 requests per 10 seconds per app and 250,000 a day on Free and Starter; token rotation; "Legacy apps are still supported"): https://developers.hubspot.com/docs/apps/legacy-apps/private-apps/overview (read 2026-12-19 from a copy stored 2026-10-28).
- HubSpot contacts API (`POST /crm/v3/objects/contacts`, at least one of `email`, `firstname`, `lastname`; `POST /crm/v3/objects/contacts/batch/upsert` with `idProperty` `email`; scope `crm.objects.contacts.write`; answers 200 and 207; `results[].id` and `new`): https://developers.hubspot.com/docs/api-reference/legacy/crm/objects/contacts/guide and https://developers.hubspot.com/docs/api-reference/legacy/crm/objects/contacts/batch/upsert-contacts (read 2026-12-19; the second from a copy stored 2026-10-10).
- HubSpot properties API (`GET /crm/v3/properties/{objectType}`; `crm.objects.contacts.write` is among the scopes that allow it; each property's `name`, `label`, `type`, `hidden`, `calculated`, `modificationMetadata.readOnlyValue`): https://developers.hubspot.com/docs/api-reference/legacy/crm/properties/get-properties (read 2026-12-19).
- A user's report that creating a contact whose email address exists answers 409 with a message naming the existing contact (not HubSpot documentation): https://community.hubspot.com/t/updated-409-conflict-responses/103687 (posted 2024-03-28; read 2026-12-19).
- HubSpot limits and errors (the 429 body with `policyName`; the rate-limit headers; 401, 403, 423, 477, 502 to 504, 521 to 524 and their advice): https://developers.hubspot.com/docs/developer-tooling/platform/usage-guidelines and https://developers.hubspot.com/docs/api-reference/error-handling (read 2026-12-19; the first from a copy stored 2026-10-28).
- Pipedrive authentication (`x-api-token` header; a token "is tied to a specific user and company"; example host `companydomain.pipedrive.com`): https://pipedrive.readme.io/docs/core-api-concepts-authentication; where the token is found: https://pipedrive.readme.io/docs/how-to-find-the-api-token (read 2026-12-19 from copies stored 2026-12-18).
- Pipedrive persons and person fields (`POST /api/v2/persons`, 5 tokens; `GET /api/v2/persons/search` with `term`, `fields`, `exact_match`, 20 tokens; `PATCH /api/v2/persons/{id}`, 5 tokens; `GET /api/v2/personFields`, `limit` up to 500 and `cursor`; field types): https://developers.pipedrive.com/docs/api/v1/Persons and https://developers.pipedrive.com/docs/api/v1/PersonFields (read 2026-12-19).
- Pipedrive rate limits (a daily budget of 30,000 tokens × plan multiplier × seats; 20 requests per 2 seconds with an API token on the lowest plan; search 10 per 2 seconds; 429, then 403 for continued traffic) and status codes (401 "Invalid API token", 402, 403, 404, 410, 422, 429, 500, 503): https://pipedrive.readme.io/docs/core-api-concepts-rate-limiting and https://pipedrive.readme.io/docs/core-api-concepts-http-status-codes (read 2026-12-19; the second from a copy stored 2026-12-12).
- Contact Form 7 form statuses (`sent`, `failed`, `spam`, `invalid`, `unaccepted`, `aborted`): https://contactform7.com/2023/12/17/form-status/ (read 2026-12-19). `WPCF7_Submission`'s method names: https://plugintests.com/plugins/wporg/contact-form-7/6.1.3/structure/classes/WPCF7_Submission (read 2026-12-19). A 2017 forum answer using `wpcf7_mail_sent` with `get_posted_data()`: https://wordpress.org/support/?p=8975666 (read 2026-12-19).
- WPForms `wpforms_process_complete` (fires at the end of successful processing; `$fields`, `$entry`, `$form_data`, `$entry_id`, the last 0 in WPForms Lite): https://wpforms.com/developers/wpforms_process_complete (read 2026-12-19).
- Fluent Forms `fluentform/submission_inserted` (`$submissionId`, `$formData`, `$form`; "runs after a submission was inserted"): https://developers.fluentforms.com/hooks/actions/submission/ (read 2026-12-19).
