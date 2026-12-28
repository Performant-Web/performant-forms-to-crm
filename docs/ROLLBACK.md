# Rolling back Performant Forms to CRM

Read this before you update, switch off, or remove the plugin. Each claim below is checked against the code it names (file in brackets).

## Going back to the previous zip

- **0.1.0 is the first release.** There is no earlier version of this plugin to go back to. To stop using it, deactivate it, then delete it (see "Removing it" below).
- **Later releases:** install the previous release's zip over the current one (Plugins → Add New → Upload, or replace the folder), then check the status header under Tools → Forms to CRM. Migrations only add to the database; they do not rename or drop anything [`src/Lifecycle.php`]. We have not tested a downgrade of the database: test it on a copy of the site before you rely on it.

## Deactivating (the safe pause)

Deactivating **stops** the plugin's background work and **keeps** everything else [`src/Lifecycle.php` `deactivate()`, `src/Core/Jobs.php` `unschedule_all()`]:

- Stops: every scheduled job of ours is unscheduled, both WP-Cron events (hooks starting `perfcrm_`) and Action Scheduler actions in the `perfcrm` group. Nothing is sent to the CRM and the retention run does not happen while the plugin is off.
- Keeps: the entries table, the token, the connection, the mappings, the settings and the stored CRM field list.
- Forms are no longer captured while the plugin is off, so a submission made then is not stored. The form plugin's own behaviour does not change.
- Reactivating runs the same installation check again [`src/Lifecycle.php` `activate()`]. The status header shows if the scheduler has not run yet.

## What the plugin leaves in the database

Per site (on a multisite network, each site has its own copy):

| What | Where | Created by | Removed by |
| --- | --- | --- | --- |
| Entries table | `{prefix}perfcrm_entries` | activation, migrations | uninstall (always) |
| Token (the CRM access token) | option `perfcrm_token` | Connect | uninstall (always, even with "Keep settings" ticked) |
| Connection state | option `perfcrm_connection`, `perfcrm_state` | Connect | uninstall |
| Mappings | option `perfcrm_mappings` | Forms tab | uninstall, unless "Keep settings" |
| Settings (retention, alert) | option `perfcrm_settings` | Screen | uninstall, unless "Keep settings" |
| "Keep settings" flag | option `perfcrm_keep_data` | Screen | uninstall |
| Stored CRM field list | option `perfcrm_fields` | Connect, Refresh fields | uninstall |
| Activity log | option `perfcrm_log` | the plugin's own events | uninstall |
| Schema version | option `perfcrm_db_version` | migrations | uninstall |
| Job locks | options `perfcrm_lock_*` | scheduled jobs | uninstall |
| Scheduled jobs | WP-Cron hooks `perfcrm_job_*`; Action Scheduler group `perfcrm` | activation, sending | deactivation, uninstall |

The plugin writes no user meta and no post meta of its own [grep of `src/`].

## Removing it

Uninstall (Plugins → Delete) runs on each site [`uninstall.php`, `src/Lifecycle.php` `uninstall()`]:

1. Drops `{prefix}perfcrm_entries`. Entries are removed whatever their state, and sent entries are not copied anywhere.
2. Deletes every option named `perfcrm_*`, **including the token**, except when "Keep settings when the plugin is deleted" is ticked: then the mappings, the settings and that flag are kept. The token is always deleted.
3. Unschedules every job and deletes the Action Scheduler records of the `perfcrm` group.

Uninstall does **not** remove anything from the CRM. Contacts that were sent stay in HubSpot or Pipedrive; remove them there if you want them gone.

Before you delete, consider the entries that are still waiting or failed: they will not be sent after uninstall. Resend them, or export them with the privacy tools, first.

## Before you update or remove: checklist

1. Under Tools → Forms to CRM, check the status header is green or grey (no failed or waiting entries you still need).
2. Copy diagnostics (foot of the screen) for your records: versions and counts only.
3. Note the mappings if you may reinstall: they are kept only when "Keep settings" is ticked.
4. Export the entries you need with Tools → Export Personal Data (by email address), if you need a copy outside the site.
