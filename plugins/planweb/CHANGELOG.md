# PlanWeb changelog

Each version's notes also sit in `readme.txt`. Newest first.

## Unreleased

- Navigation bar, the same as MailWeb's: one dark bar under the WordPress admin bar, printed in the admin header so WordPress's notices print below it, full width. It holds the wordmark (plan in white, web in grey, to the Dashboard) and the tabs in their order (Dashboard, Entries, Skills, Settings, Calendar, More from Kits), each with its icon; More from Kits is the lighter item, last. PlanWeb has no parent tabs, so there are no drop-downs. At 671 px and below the tabs move into a Menu button (aria-expanded, aria-controls; Escape or a click outside closes it), measured for PlanWeb's own row: it needs 657 px there and 669 px from 783 px, where the plugin area is always wider. On phones the bar stays at the top. The WordPress tab row under the header is gone (the bar replaces it). Every address, page slug and tab key is unchanged. Styles in `tools/build/vanilla-css/extras/planweb.admin.css`, tokens only; script `assets/js/planweb-nav.js`. Test: `tests/header-nav-test.php`.
- A PlanWeb taxonomy that is already registered (for example by SCF Local JSON or the SCF screen) is left as it is; PlanWeb registers only the ones missing (`includes/core/store.php`). Taken from the hand edit on staging.animalwrites.in (1 Dec 2026).

## 0.9.0 (30 Nov 2026)

- New Skills tab (PlanWeb → Skills, `admin/pages/skills-page.php`): one plain list of everything PlanWeb does by itself or when asked, grouped as the calendar and its entries, the scheduled jobs, the dashboard and counts, the calendar feed and site schedule, routes and command line, and import, updates and uninstall. Each entry says what happens, why, when, what it reads, what it stores, what leaves the site and the code file. Jobs and features switched off on this site are marked. It describes; it runs nothing. The built-in entries are written by hand from the code (`admin/pages/skills-entries.php`); the filter `planweb_skills` adds, changes or removes entries.
- "Download as a skill" saves the same list as a SKILL.md file (`name: planweb`). "Add a skill" keeps the owner's own entries in the option `planweb_skills_own` (not autoloaded, `admin/pages/skills-own.php`), which uninstall removes when "Delete this plugin's data" is ticked. The tab needs `edit_planweb_entries`, like the Dashboard and Entries.
- `tests/run.php` checks the list: unique ids, every field filled, a known group, no tenant name, and every code file named exists.

## 0.8.0 (29 Nov 2026)

- Code layout (30 Nov 2026, no version change) follows the WordPress plugin handbook, like RankWeb. `includes/core/` (store, switch, uninstall-backup), `includes/models/` (model, ui-model, jobs-model, feed-model), `includes/rest/rest.php`, `includes/cron/dashboard-counts.php`, `includes/cli/class-planweb-cli.php`, and one folder per module under `includes/modules/` (import, jobs, feed). `admin/` has `menu.php`, `tab-nav.php` and `help-tab.php` at its root, then `pages/screens.php`, `dashboard/` (widget, widget-cards), `settings-ui/logos.php`, `views/` (components, calendar-views, still not loaded) and `tables/`. The generated files stay where the build tools write them (`includes/plugin-info.php`, `registry-updates.php`, `more-from-kits.php`, `planweb-icons.php`, `assets/admin.css`, `assets/js/`). No function, option, hook, post type or REST route changed.
- One shared admin layout: the same header (name, meta line, one row of icon tabs), shared tokens, icons, buttons, pills, tables, forms, toasts and charts, all left-aligned. The plugin stands alone, with no shared core plugin. The WordPress.org build loads without the update-info file.


- PlanWeb stands alone. The Dashboard, Entries and Settings screens are drawn with plain WordPress admin markup (`includes/screens.php`; the entries are a core list table). The React screens (source, build, `package.json`, `webpack.config.js`), the admin-hub file and the old-address redirect file are deleted, and no code calls into another plugin's admin code.
- REST permission check (`planweb_rest_can()`) is one plain implementation in `includes/planweb-rest.php`: signed in, the `wp_rest` nonce (an application password needs none), then the capability.
- Settings: the site schedule switch and "Delete this plugin's data" are saved through core's options screen (`settings_fields( 'planweb' )`).
- Stored names carry the plugin's own prefix; the retired `planweb-dates` screen address is removed.
- The same shared admin layout as the other Wugweb plugins (`assets/admin.css`, body class `pw-ui`), enqueued only on pages whose slug starts with `planweb`. The earlier stylesheet is now `assets/screens.css`.
- Tab bar on every screen: Dashboard, Entries, Settings, Calendar, More from Kits.
- The calendar feed reads entry times in the site's own time zone (Settings, General), or in the zone the constant `PLANWEB_FEED_TZ` or the filter `planweb_feed_timezone` names; an unknown zone falls back to UTC.
- The Connected services list names no site's posting tools: a site adds its own through the filter `planweb_services` (none by default).
- A Move form under the Timeline changes an entry's date. There is no drag-and-drop, by design.

## 0.7.4

- Plugin Check clean-up: hook names, variables and request-method reads carry each plugin's own prefix, and the update code no longer touches WordPress's update cache.

## 0.7.3

- Checks for its own updates from the registry.

## 0.7.2

- Entries table fits at 1280 and stacks on phones. Scheduled jobs are a card in Settings, not a block far below it. An empty Dashboard offers Add an entry. Timeline marks have 24px hit areas. Each screen has its own tab title.

## 0.7.1

- The Plugins screen now shows Version, By, View details (Description, Installation, FAQ, Changelog, Screenshots, Reviews), Getting Started and Documentation for this plugin, and the plugin carries its screenshots. The More from Kits page registers after the plugin's own menu. The Dashboard says "1 idea, 1 draft" in the singular.

## 0.7.0

- A new More from Kits page lists the other Wugweb plugins with their release version and lets an administrator install and activate one (direct build only; nothing is requested until Install is clicked; the download is checked against its SHA-256; not in the WordPress.org build).

## 0.6.0

- The Entries screen has a From / To date range (either end can be left empty; reversed ends are swapped; a bad date is ignored). It replaces the Dates choice, and Overdue still ends before today (`planweb_list_args()`, REST `date_from` and `date_to`).
- A Timeline under the list: a lane for each type that has an entry in the range, a marker for each entry, weekly ticks, and Earlier and Later (REST route `planweb/v1/timeline`, `planweb_rest_timeline()`).
- Not built: drag-and-drop rescheduling; campaign bars spanning dates (an entry has one date).

## 0.5.0

- Removed all code that was specific to one site, including its seeded dates and one-time migrations.
- Import from an earlier Dates list is generic: `planweb_import_source()` and the filter `planweb_import_source` (option, source, wait). Default empty: no automatic run, no Import group, no Import panel. Stored `planweb_source` values and option keys are not renamed.
- `PLANWEB_SITE_SKIP` is now empty; `planweb_site_skip_types()` reads the filter `planweb_site_skip_types`.
- `tests/run.php`: neutral hosts, handles and texts; a check that the plugin source names no site.

## 0.4.1

- The disabled "Today" button of the calendar now has a readable colour (#646970 on white, 5.7:1, WCAG 1.4.3).

## 0.4.0

- New Timeline view on the Calendar page: a lane for each entry type, each entry a marker placed by its date along the range, plus a plain list of the same entries. Default range is eight weeks from this week's Monday; at most one year. Read-only.
- New From / To date-range filter on the Calendar page (month, week and Timeline views), combined with the existing type, status, owner and channel filters. Pure helpers `planweb_timeline_range()` and `planweb_timeline_lanes()` and the From / To keys of `planweb_calendar_filter()` are in `includes/model.php`, covered by `tests/run.php`.
- Not built: drag-and-drop rescheduling, author / category / campaign-tag filters. `includes/calendar-views.php` stays unloaded and no longer holds a drag AJAX handler.

## 0.3.2

- The Calendar menu page shows a plain WordPress page with the upcoming entries and the add-entry form, and Settings holds the calendar feed key and the scheduled jobs.
- The Repeat field (none, weekly, monthly) is now in the entry form of the Dashboard and Entries screens, bound to the existing Repeat setting.
- An unused calendar-grid file (calendar-views.php) is no longer loaded.

## 0.3.1

- The "Upgrade to Premium" link is gone from the Plugins screen (there is no premium product).

## 0.3.0

- Four scheduled jobs on WP-Cron, all off until you switch them on in PlanWeb Settings: an overdue sweep (marks open entries whose date has passed; dates are never changed and nothing is deleted), repeats (an entry can repeat every week or month; once its date has passed PlanWeb makes one next entry and never repeats the same one twice), email reminders (one plain-text email a day to the site user who owns an entry that is due in the next 1 to 14 days and not finished) and a weekly digest (the next 7 days and what is overdue, to the site administrator address on Monday morning).
- New Repeat field on an entry, in the Calendar form and in the REST API.
- Email goes only to site users, through this site's own wp_mail(), only when you switch a reminder or the digest on. PlanWeb posts nothing to any social network and makes no outside connection.
- Filters: planweb_job_email (return false to stop any email) and planweb_repeat_entry (return false to skip an entry).
- Delete data now also removes the jobs' settings and schedules.

## 0.2.1

- The direct (non-WordPress.org) build now carries an Update URI header, so the site checks the Wugweb registry for new versions. The WordPress.org build still omits it.

## 0.2.0

- The read-only calendar feed, with a key made in Settings and filters by type and status.
- An entry may have several channels; Threads and Bluesky are on the list.
- The Done status.
- Connected services: posting tools used outside PlanWeb can be listed by a site.
- Opening the Dashboard writes nothing.

## 0.1.0

- The store, the import from Dates, the Calendar screen and the Dashboard box.
