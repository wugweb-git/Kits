=== PlanWeb ===
Contributors: wugweb
Tags: calendar, planner, schedule, content calendar, team
Requires at least: 7.1
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.9.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A team calendar inside WordPress: content, social, email and campaign dates. Posts nothing; emails only site users, and only if switched on.

== Description ==

PlanWeb keeps the team's dates and plans: content, social, email, campaign and reminder entries, each with one or more channels, an owner and a status (idea, draft, approved, due, sent, done). PlanWeb posts nothing to any social network and schedules nothing out. It sends email only through this site's own wp_mail(), only when you switch a reminder or the weekly digest on in PlanWeb Settings, and only to people with an account on this site: never to an outside address.

* PlanWeb → Calendar: a month grid, a week view and a Timeline, filters by type, status, owner, channel and a From / To date range, and a form to add or edit an entry. The Timeline draws a lane for each type with every entry as a marker placed by its date (default: eight weeks from this week's Monday, at most a year), and lists the same entries below it. Each entry has one date, so there are no spans or campaign bars. There is no drag and drop (by design) and no separate Move form: change an entry's date in its Edit entry form, or with a request to the REST API that sends the date alone.
* A Dashboard box with the next 7 days.
* Entries are a private post type in the REST API (`/wp/v2/planweb-entries`), readable only by people who work with them.
* Links may point only to this site or to social sites; titles and notes may hold no email address or phone number.
* Only administrators set Approved or Sent. Done closes an entry that was finished but never sent: it is not overdue and not counted as sent.
* Scheduled jobs, each off until you switch it on in PlanWeb Settings: an overdue sweep, repeating entries (every week or month), email reminders to the entry's owner, and a weekly digest to the site administrator.
* A read-only calendar feed (iCalendar) for Google Calendar, Apple Calendar or Outlook, at `/wp-json/planweb/v1/calendar.ics?key=…`. The key is made in PlanWeb → Settings → Calendar feed; there are filters by type (`type=marketing`) and status (`status=open`). The feed holds date, time, title, type, channels, status and link, never the note.

A site that kept its dates in an option can name it through the filter `planweb_import_source`; switching PlanWeb on then copies every date once and leaves the list unchanged, and `wp planweb verify` compares the two one for one. With no source named (the default) there is no import and no import screen.

== Installation ==

1. Upload the `planweb` folder to `/wp-content/plugins/`, or install PlanWeb through the Plugins screen in WordPress.
2. Activate PlanWeb through the Plugins screen.
3. Open PlanWeb → Calendar to add entries, and PlanWeb → Settings → Calendar feed to make the read-only feed key.

On activation PlanWeb registers the private `planweb_entry` post type and grants the `edit_planweb_entries` capability set (plus `planweb_approve`, administrators only) to administrators and editors. Deactivating removes those capabilities and keeps every entry.

== Frequently Asked Questions ==

= Does PlanWeb post or send anything? =

It posts nothing to any social network and never publishes or schedules a post. It does send email in two cases, and both are off until you switch them on in PlanWeb → Settings → Scheduled jobs: a daily reminder to a site user about their entries that are due soon and not finished, and a weekly digest (the next 7 days and what is overdue) to the site administrator address. The emails go only to people with an account on this site, through this site's own email (wp_mail), never to an outside address. A site can stop any of them with the planweb_job_email filter.

= What are the scheduled jobs? =

Four small jobs on WP-Cron, all off by default. The overdue sweep marks open entries whose date has passed. Repeats makes one next entry (a week or a month later) for an entry set to repeat, once its date has passed, and never repeats the same entry twice. Reminders emails each site user their entries due within 1 to 14 days (you choose). The weekly digest emails the administrator address on Monday morning, with an optional first line of your own. No job changes an entry's date or deletes anything. Deleting the plugin with "Delete this plugin's data" ticked stops and removes them.

= Does it need another plugin? =

No. PlanWeb works on its own: the Dashboard, Entries, Settings and Calendar screens are plain WordPress admin screens and need no other plugin.

= How does the calendar feed work? =

PlanWeb serves a read-only iCalendar feed at `/wp-json/planweb/v1/calendar.ics?key=…`. Make the secret key in PlanWeb → Settings → Calendar feed, then subscribe in Google Calendar, Apple Calendar or Outlook. The feed holds date, time, title, type, channels, status and link only — never notes, names, emails or phone numbers. A missing or wrong key returns 404.

= What data does it store, and what happens on uninstall? =

Entries are a private post type, readable only by signed-in people who hold the capability. On uninstall nothing is deleted unless you tick "Delete this plugin's data when it is deleted"; when ticked, a compressed backup is written first and the delete is aborted if the backup fails.

== External Services ==

Apart from the update check in the direct build (below), PlanWeb does not connect to, call, or send any data to an external service, and it makes no other outbound HTTP requests.

The iCalendar feed it serves is read by your own calendar app (Google, Apple or Outlook) pulling from this site; the plugin itself never contacts those apps. Any social tools a site names in PlanWeb are used by the team outside the plugin — nothing is sent to them from PlanWeb.
* **Update check (direct build only):** at most every 12 hours (every hour after a failed check), the plugin asks the Wugweb registry on GitHub Pages (`https://wugweb-git.github.io/Kits/registry/index.json`) whether a newer release exists. The request carries a generic user agent and no site data. When the site updates the plugin, WordPress downloads the zip from the project's GitHub releases (`https://github.com/wugweb-git/Kits/releases/download/`) and keeps it only if its SHA-256 matches the registry. Turn the check off with `define( 'PLANWEB_NO_REGISTRY_UPDATES', true );`. The WordPress.org build has no update check. Terms: https://docs.github.com/en/site-policy/github-terms/github-terms-of-service. Privacy: https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement
* **More from Kits (direct build only):** this tab makes no request and installs nothing. For each other Kits plugin it shows Open when the plugin is active, Activate when it is installed but not active, and otherwise a "Get it" link to the plugin's page on wugweb.com, which opens only when you click it. This tab is not in the WordPress.org build.

== Screenshots ==

1. The Dashboard, with counts for the next 30 days, overdue and waiting entries, and a month calendar of entries, posts and listings.
2. Entries: the team's plan as a table of 12 entries with date, type, channels, owner and status, and filters above it.
3. Connected services, a screen from an earlier version that has since been removed: FluentCRM, social posts and the outside tools the team uses by hand. The same list is now only given by the REST route `GET /wp-json/planweb/v1/services` (administrators).
4. The Add an entry form, with date, time, title, note, type, channels, owner, status, repeat and link.

== Credits ==

Icons: the shapes follow Lucide (https://lucide.dev), copyright the Lucide Contributors, ISC licence (GPL-compatible); the licence text is in LICENSE-icons.txt. No third-party brand logos are bundled: sources and AI models get a neutral monogram.

== Changelog ==

= 0.9.0 =
* New Skills tab (PlanWeb → Skills): one plain list of everything PlanWeb does by itself or when asked (the calendar and its checks, the four scheduled jobs, the dashboard counts, the calendar feed, the site schedule, the REST routes and command line, the import, updates and uninstall), each with what happens, why, when, what it reads, what it stores and what leaves the site. Jobs and features switched off on this site are marked. It describes; it runs nothing.
* "Download as a skill" saves the same list as a SKILL.md file for an AI assistant. "Add a skill" keeps your own entries (option planweb_skills_own, not autoloaded; removed with the plugin's data when "Delete this plugin's data" is ticked). The filter planweb_skills adds, changes or removes entries.

= 0.8.0 =
* Code layout follows the WordPress plugin handbook: includes/ (core, settings, models, rest, cron, integrations, and one folder per module under includes/modules/) and admin/ (menu or tab bar and help tab at its root; pages, dashboard, settings-ui, views and tables below). Files are named for their role. No function, option, hook or REST route changed.
* One shared admin layout: the same header (name, meta line, one row of icon tabs), shared tokens, icons, buttons, pills, tables, forms, toasts and charts, all left-aligned. The plugin stands alone, with no shared core plugin. The WordPress.org build loads without the update-info file.

= Unreleased =
* PlanWeb stands alone. The Dashboard, Entries and Settings screens are drawn with plain WordPress admin markup (a core list table for the entries); the React screens and their build are gone, and so is every call to another plugin's admin code.
* Stored names are neutral and carry the plugin's prefix (`planweb_*`). The site schedule and "Delete this plugin's data" are saved from PlanWeb → Settings.
* The same admin layout as the other Wugweb plugins on PlanWeb's own screens, loaded only there.
* The retired `planweb-dates` screen address is gone.

= 0.7.4 =
* Plugin Check clean-up: hook names, variables and request-method reads carry the plugin's own prefix, and the update code no longer touches WordPress's update cache.

= 0.7.3 =
* Checks for its own updates from the registry.

= 0.7.2 =
* Entries table fits at 1280 and stacks on phones. Scheduled jobs are a card in Settings, not a block far below it. An empty Dashboard offers Add an entry. Timeline marks have 24px hit areas. Each screen has its own tab title.

= 0.7.1 =
* The Plugins screen now shows Version, By, View details (Description, Installation, FAQ, Changelog, Screenshots, Reviews), Getting Started and Documentation for this plugin, and the plugin carries its screenshots. The More from Kits page registers after the plugin's own menu. The Dashboard says "1 idea, 1 draft" in the singular.

= 0.7.0 =
* A new More from Kits page lists the other Wugweb plugins with their release version and lets an administrator install and activate one (direct build only; nothing is requested until Install is clicked; the download is checked against its SHA-256; not in the WordPress.org build).

= 0.6.0 =
* The Entries screen has a From / To date range.
* A Timeline of entries by type.

= 0.5.0 =
* PlanWeb no longer carries anything for one site.
* The import from an earlier Dates list is now generic: the option is named through the filter `planweb_import_source` and is empty by default, so a site without one has no import, no Import settings group and no import status row. The stored `planweb_source` value on entries already imported is unchanged.
* The site schedule no longer leaves any post type out by default; a site lists bulk-imported types through the filter `planweb_site_skip_types`.

= 0.4.0 =
* New Timeline view on the Calendar page: a lane for each entry type, each entry a marker placed along the chosen date range, with a plain list of the same entries below. It only reads; nothing is changed or sent.
* New From / To date-range filter on the Calendar page (month, week and Timeline), combining with the type, status, owner and channel filters.
* Not built: drag-and-drop rescheduling (by design) and author, category or campaign-tag filters (no entry has those fields).

= 0.3.2 =
* The Calendar menu page shows a plain WordPress page with the upcoming entries and the add-entry form, and Settings holds the calendar feed key and the scheduled jobs.
* The Repeat field (none, weekly, monthly) is now in the entry form of the Dashboard and Entries screens, bound to the existing Repeat setting.
* An unused calendar-grid file (calendar-views.php) is no longer loaded.

= 0.3.1 =
* The "Upgrade to Premium" link is gone from the Plugins screen (there is no premium product).

= 0.3.0 =

* Four scheduled jobs on WP-Cron, all off until you switch them on in PlanWeb Settings: an overdue sweep (marks open entries whose date has passed; dates are never changed and nothing is deleted), repeats (an entry can repeat every week or month; once its date has passed PlanWeb makes one next entry and never repeats the same one twice), email reminders (one plain-text email a day to the site user who owns an entry that is due in the next 1 to 14 days and not finished) and a weekly digest (the next 7 days and what is overdue, to the site administrator address on Monday morning).
* New Repeat field on an entry, in the Calendar form and in the REST API.
* Email goes only to site users, through this site's own wp_mail(), only when you switch a reminder or the digest on. PlanWeb posts nothing to any social network and makes no outside connection.
* Filters: planweb_job_email (return false to stop any email) and planweb_repeat_entry (return false to skip an entry).
* Delete data now also removes the jobs' settings and schedules.

= 0.2.1 =

* The direct (non-WordPress.org) build now carries an Update URI header, so the site checks the Wugweb registry for new versions. The WordPress.org build still omits it.

= 0.2.0 =
* The read-only calendar feed, with a key made in Settings and filters by type and status.
* An entry may have several channels; Threads and Bluesky are on the list.
* The Done status.
* Connected services: posting tools used outside PlanWeb can be listed by a site.
* Opening the Dashboard writes nothing.

= 0.1.0 =
* The store, the import from Dates, the Calendar screen and the Dashboard box.
