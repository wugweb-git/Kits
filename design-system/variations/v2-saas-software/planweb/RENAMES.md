# PlanWeb renames

The file and function renames that put PlanWeb on the layout in `design-system/variations/v2-saas-software/NAMING.md`. Tab slugs are the `tab=` values in `planweb_ui_wanted()` and `planweb_ui_tabs()` (`admin/tab-nav.php`): `dashboard` (the plain page), `entries`, `skills`, `settings`, and `calendar` (the page with `m`, `edit`, `done` or `error`). All on `admin.php?page=planweb`; no `page=` or `tab=` value changed.

Nothing that is stored, called from outside or seen by other software changed: hook names, option, transient and meta keys, REST routes, admin-post actions and nonces, cron hooks, CSS classes and ids, the post type and taxonomies. No function in this list is called from outside the plugin (searched: `sites/`, the other plugins, `tests/`, `tools/`), so no old name is kept and there is no `includes/deprecated.php`.

## Files

| Old path | New path |
|---|---|
| `admin/pages/screens.php` | split: `admin/pages/entries.php` (the list, shared with the Dashboard), `admin/pages/dashboard.php`, `admin/pages/settings.php`; the dispatcher went into `admin/screen.php` |
| `admin/menu.php` (the Calendar part) | `admin/pages/calendar.php`; `admin/menu.php` keeps the menu, the address and the date and pill helpers |
| `admin/menu.php` (`planweb_screen()`) | `admin/screen.php` |
| `admin/pages/skills-page.php` | `admin/pages/skills.php` |
| `admin/pages/skills-entries.php` | `admin/sections/skills/entries.php` (now also draws the list) |
| `admin/pages/skills-own.php` | `admin/sections/skills/own.php` |
| `admin/settings-ui/logos.php` | `admin/sections/settings/logos.php` |
| `includes/modules/jobs/jobs.php` (the Scheduled jobs form) | `admin/sections/settings/jobs.php` |
| `admin/views/components.php` | `admin/components.php` |
| `admin/views/calendar-views.php` | `admin/sections/calendar/views.php` (still not loaded) |
| `admin/dashboard/widget.php` | `admin/widgets/next.php` (the WordPress Dashboard widget `planweb_next`) |
| `admin/dashboard/widget-cards.php` | `admin/widgets/next-cards.php` |
| `admin/tables/admin-table.php` | `admin/tables/simple-table.php` |
| `includes/planweb-icons.php` | `includes/core/icons.php` |
| `includes/models/model.php` | `includes/models/entries-model.php` |
| `includes/models/ui-model.php` | `includes/models/counts-model.php` |

Kept: `admin/menu.php`, `admin/tab-nav.php`, `admin/help-tab.php`, `admin/tables/class-planweb-simple-table.php` (a WordPress class file shared by every tab), `includes/models/feed-model.php`, `includes/models/jobs-model.php`, `includes/cli/class-planweb-cli.php` and the other `includes/` files whose names already say what they do.

## Functions

| Old function | New function |
|---|---|
| `planweb_page_screen()` | folded into `planweb_screen()` (`admin/screen.php`), which opens the frame and calls the tab's page |
| (the Calendar part of `planweb_screen()`) | `planweb_page_calendar()` |
| (the Dashboard branch of `planweb_page_screen()`) | `planweb_page_dashboard()` |
| (the Entries branch of `planweb_page_screen()`) | `planweb_page_entries()`; the list both draw is `planweb_section_entries_list()` |
| (the Skills branch) | `planweb_page_skills()` |
| `planweb_page_settings()` | unchanged (already the page name) |
| `planweb_page_options()` | `planweb_section_settings_options()` |
| `planweb_logos_section()` | `planweb_section_settings_logos()` |
| `planweb_jobs_panel()` | `planweb_section_settings_jobs()` |
| `planweb_skills_render()` | `planweb_section_skills_entries()` |
| `planweb_skills_add_form()` | `planweb_section_skills_own()` |
| `planweb_month_grid()` | `planweb_section_calendar_month()` |
| `planweb_week_view()` | `planweb_section_calendar_week()` |
| `planweb_timeline_view()` | `planweb_section_calendar_timeline()` |
| `planweb_calendar_filter_form()` | `planweb_section_calendar_filters()` |
| `planweb_form()` | `planweb_section_calendar_form()` (also on the Dashboard and Entries) |
| `planweb_import_panel()` | `planweb_section_calendar_import()` |
| `planweb_dashboard_widget()` | `planweb_widget_next()` |

No alias kept: none of these is called from outside the plugin.

Component functions keep their names, including the frame `planweb_page_open()` and `planweb_page_close()` (also written into `includes/more-from-kits.php` by `tools/build/gen-more-page.py`). The unwired builders in `admin/sections/calendar/views.php` (`planweb_calendar_month_grid()` …) keep theirs.

## Elsewhere

- The Skills entries' "code" lines name the new files.
- `languages/planweb.pot` regenerated (same 465 strings, new file references).
- `tools/build/gen-vanilla-css.py`, `tools/validate/vanilla-css-test.php`: the icon file is `includes/core/icons.php`; `LICENSE-icons.txt` regenerated. `tools/build/vanilla-css/extras/planweb.admin.css` and the generated CSS name `admin/components.php` in their comments.
- Not edited, needs a fix: `sites/animalwrites/planweb/tests/site-tests.php` requires `includes/models/model.php` (now `includes/models/entries-model.php`; it fails until changed). It also requires `includes/models/feed-model.php`, which did not move.
- `sites/animalwrites/*/data/edit-screen-map.json` (not edited) still names `planweb_dashboard_widget`, `planweb_month_grid`, `planweb_form` and `planweb_import_panel`, with paths that were already out of date (`includes/admin.php`, `includes/dashboard.php`).
