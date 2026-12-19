# MailWeb renames

The file and function renames that put MailWeb on the layout in `design-system/variations/v2-saas-software/NAMING.md`. Tab slugs are the ones in `mailweb_ui_tabs()` (`admin/tab-nav.php`): `inbox`, `dashboard`, `settings`, `logs`, ~~`skills`~~ (superseded: the Skills tab is off for now, no menu item and no tab; the filter `mailweb_skills_enabled` turns it on; `admin/tab-nav.php:mailweb_skills_enabled`, 19 Dec 2026). MailWeb's tabs are separate `page=` addresses (`mailweb`, `mailweb-overview`, `mailweb-settings`, `mailweb-logs`, ~~`mailweb-skills`~~ (superseded: Skills tab off, 19 Dec 2026)); none of them changed.

Nothing that is stored, called from outside or seen by other software changed: hook names, option, transient and meta keys, REST routes, admin-post actions and nonces (`mailweb_native_settings` keeps its name as an action and nonce), cron hooks, CSS classes and ids, `page=` values. No function in this list is called from outside the plugin (searched: `sites/`, the other plugins, `tests/`, `tools/`), so no old name is kept and there is no `includes/deprecated.php`.

## Files

| Old path | New path |
|---|---|
| ~~`admin/pages/home.php`~~ | ~~`admin/pages/dashboard.php` (the Plugins screen links moved to `admin/plugin-links.php`)~~ (done, 861add92, checked 19 Dec 2026) |
| ~~`admin/pages/native-screens.php`~~ | ~~split: `admin/pages/inbox.php` (the Inbox list), the Dashboard part into `admin/pages/dashboard.php`, the Settings part and its save handler into `admin/pages/settings.php`~~ (done, 861add92, checked 19 Dec 2026) |
| ~~`admin/pages/settings-tab.php`~~ | ~~`admin/pages/settings.php`~~ (done, 861add92, checked 19 Dec 2026) |
| ~~`admin/pages/skills-page.php`~~ | ~~`admin/pages/skills.php`~~ (done, 861add92, checked 19 Dec 2026) |
| ~~`admin/pages/skills-entries.php`~~ | ~~`admin/sections/skills/entries.php` (now also draws the list)~~ (done, 861add92, checked 19 Dec 2026) |
| ~~`admin/pages/skills-own.php`~~ | ~~`admin/sections/skills/own.php`~~ (done, 861add92, checked 19 Dec 2026) |
| ~~`admin/settings-ui/logos.php`~~ | ~~`admin/sections/settings/logos.php`~~ (done, 861add92, checked 19 Dec 2026) |
| ~~`admin/views/components.php`~~ | ~~`admin/components.php`~~ (done, 861add92, checked 19 Dec 2026) |
| ~~`admin/dashboard/overview.php`~~ | ~~`admin/widgets/mail.php` (the WordPress Dashboard widget; the menu moved to `admin/menu.php`)~~ (done, 861add92, checked 19 Dec 2026) |
| ~~`admin/dashboard/widget-cards.php`~~ | ~~`admin/widgets/mail-cards.php`~~ (done, 861add92, checked 19 Dec 2026) |
| ~~`admin/tables/admin-table.php`~~ | ~~`admin/tables/simple-table.php`~~ (done, 861add92, checked 19 Dec 2026) |
| ~~`includes/mailweb-icons.php`~~ | ~~`includes/core/icons.php`~~ (done, 861add92, checked 19 Dec 2026) |
| ~~`includes/models/addresses.php`~~ | ~~`includes/core/addresses.php` (alone in `models/`)~~ (done, 861add92, checked 19 Dec 2026) |
| ~~(new)~~ | ~~`admin/menu.php`: the menu, from `admin/dashboard/overview.php`, and the Email Logs item, from `includes/integrations/fluentsmtp.php`~~ (done, 861add92, checked 19 Dec 2026) |
| ~~(new)~~ | ~~`admin/pages/logs.php`: the Email Logs page, from `includes/integrations/fluentsmtp.php`~~ (done, 861add92, checked 19 Dec 2026) |
| ~~(new)~~ | ~~`admin/plugin-links.php`: the Plugins screen links, from `admin/pages/home.php`~~ (done, 861add92, checked 19 Dec 2026) |

Kept: `admin/tab-nav.php`, `admin/help-tab.php`, `admin/tables/class-mailweb-simple-table.php` (a WordPress class file, shared by every tab), and the `includes/` files whose names already say what they do.

## Functions

| Old function | New function |
|---|---|
| ~~`mailweb_home_page()` + `mailweb_native_dashboard()`~~ | ~~`mailweb_page_dashboard()` (one function)~~ (done, 861add92, checked 19 Dec 2026) |
| ~~`mailweb_home_body()`~~ | ~~`mailweb_section_dashboard_mailboxes()` and `mailweb_section_dashboard_features()`~~ (done for `mailweb_section_dashboard_mailboxes()`, 861add92; superseded for `mailweb_section_dashboard_features()`: the Dashboard was rebuilt (Needs attention, areas, setup checklist, 7-day table; commit 81973715) and that function no longer exists, 19 Dec 2026; checked 19 Dec 2026) |
| ~~`mailweb_home_mailboxes()`~~ | ~~`mailweb_dashboard_mailbox_rows()`~~ (done, 861add92, checked 19 Dec 2026) |
| ~~`mailweb_home_status()`~~ | ~~`mailweb_dashboard_status()`~~ (done, 861add92, checked 19 Dec 2026) |
| ~~`mailweb_inbox_page()`~~ | ~~`mailweb_page_inbox()` (moved from `includes/modules/inbox/inbox.php` to `admin/pages/inbox.php`)~~ (done, 861add92, checked 19 Dec 2026) |
| ~~`mailweb_native_inbox()`~~ | ~~`mailweb_section_inbox_list()`~~ (done, 861add92, checked 19 Dec 2026) |
| ~~`mailweb_native_list_url()`~~ | ~~`mailweb_inbox_url()`~~ (done, 861add92, checked 19 Dec 2026) |
| ~~`mailweb_message_screen()`~~ | ~~`mailweb_section_inbox_message()`~~ (done, 861add92, checked 19 Dec 2026) |
| ~~`mailweb_compose_screen()`~~ | ~~`mailweb_section_inbox_compose()`~~ (done, 861add92, checked 19 Dec 2026) |
| ~~`mailweb_form_item_screen()`~~ | ~~`mailweb_section_inbox_form_message()`~~ (done, 861add92, checked 19 Dec 2026) |
| ~~`mailweb_settings_page()`~~ | ~~`mailweb_page_settings()`~~ (done, 861add92, checked 19 Dec 2026) |
| ~~`mailweb_native_settings()`~~ | ~~`mailweb_section_settings_mailboxes()`~~ (done, 861add92, checked 19 Dec 2026) |
| ~~`mailweb_provider_screen()`~~ | ~~`mailweb_section_settings_provider()`~~ (done, 861add92, checked 19 Dec 2026) |
| ~~`mailweb_smtp_screen()`~~ | ~~`mailweb_section_settings_sending()`~~ (done, 861add92, checked 19 Dec 2026) |
| ~~`mailweb_render_logs_screen()`~~ | ~~`mailweb_page_logs()`~~ (done, 861add92, checked 19 Dec 2026) |
| ~~`mailweb_skills_page()`~~ | ~~`mailweb_page_skills()`~~ (done, 861add92, checked 19 Dec 2026) |
| ~~`mailweb_skills_render()`~~ | ~~`mailweb_section_skills_entries()`~~ (done, 861add92, checked 19 Dec 2026) |
| ~~`mailweb_skills_add_form()`~~ | ~~`mailweb_section_skills_own()`~~ (done, 861add92, checked 19 Dec 2026) |
| ~~`mailweb_overview_widget()`~~ | ~~`mailweb_widget_mail()`~~ (done, 861add92, checked 19 Dec 2026) |

No alias kept: none of these is called from outside the plugin. `mailweb_overview_render()` was already an old name kept for the widget; it stays and now calls `mailweb_widget_mail()`.

Component functions (`mailweb_btn()`, `mailweb_pill()`, `mailweb_screen_open()` …) keep their names.

## Elsewhere

- ~~The Skills entries' "code" lines name the new files.~~ (done, `admin/sections/skills/entries.php`; a test checks that every code file named exists, `plugins/mailweb/tests`; checked 19 Dec 2026)
- ~~`languages/mailweb.pot` regenerated (same 776 strings, new file references).~~ (done, regenerated again in 8b9a3418, now 826 strings; checked 19 Dec 2026)
- ~~`tools/build/gen-vanilla-css.py` and `tools/validate/vanilla-css-test.php`: the icon file is `includes/core/icons.php`; `LICENSE-icons.txt` regenerated.~~ (done, `tools/build/gen-vanilla-css.py` line 62, `plugins/mailweb/LICENSE-icons.txt`, checked 19 Dec 2026)
- ~~`sites/animalwrites/*/data/edit-screen-map.json` (not edited) still names `mailweb_inbox_page`, `mailweb_home_page` and `mailweb_smtp_screen` and paths that were already out of date (`includes/inbox.php`, `includes/home.php`, `includes/overview.php` …).~~ (superseded: the Animal Writes site layer was removed from this repo on 11 Dec 2026, commit 396f4d86; `sites/` no longer exists here, 19 Dec 2026)
