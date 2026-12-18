# MailWeb renames

The file and function renames that put MailWeb on the layout in `design-system/variations/v2-saas-software/NAMING.md`. Tab slugs are the ones in `mailweb_ui_tabs()` (`admin/tab-nav.php`): `inbox`, `dashboard`, `settings`, `logs`, `skills`. MailWeb's tabs are separate `page=` addresses (`mailweb`, `mailweb-overview`, `mailweb-settings`, `mailweb-logs`, `mailweb-skills`); none of them changed.

Nothing that is stored, called from outside or seen by other software changed: hook names, option, transient and meta keys, REST routes, admin-post actions and nonces (`mailweb_native_settings` keeps its name as an action and nonce), cron hooks, CSS classes and ids, `page=` values. No function in this list is called from outside the plugin (searched: `sites/`, the other plugins, `tests/`, `tools/`), so no old name is kept and there is no `includes/deprecated.php`.

## Files

| Old path | New path |
|---|---|
| `admin/pages/home.php` | `admin/pages/dashboard.php` (the Plugins screen links moved to `admin/plugin-links.php`) |
| `admin/pages/native-screens.php` | split: `admin/pages/inbox.php` (the Inbox list), the Dashboard part into `admin/pages/dashboard.php`, the Settings part and its save handler into `admin/pages/settings.php` |
| `admin/pages/settings-tab.php` | `admin/pages/settings.php` |
| `admin/pages/skills-page.php` | `admin/pages/skills.php` |
| `admin/pages/skills-entries.php` | `admin/sections/skills/entries.php` (now also draws the list) |
| `admin/pages/skills-own.php` | `admin/sections/skills/own.php` |
| `admin/settings-ui/logos.php` | `admin/sections/settings/logos.php` |
| `admin/views/components.php` | `admin/components.php` |
| `admin/dashboard/overview.php` | `admin/widgets/mail.php` (the WordPress Dashboard widget; the menu moved to `admin/menu.php`) |
| `admin/dashboard/widget-cards.php` | `admin/widgets/mail-cards.php` |
| `admin/tables/admin-table.php` | `admin/tables/simple-table.php` |
| `includes/mailweb-icons.php` | `includes/core/icons.php` |
| `includes/models/addresses.php` | `includes/core/addresses.php` (alone in `models/`) |
| (new) | `admin/menu.php`: the menu, from `admin/dashboard/overview.php`, and the Email Logs item, from `includes/integrations/fluentsmtp.php` |
| (new) | `admin/pages/logs.php`: the Email Logs page, from `includes/integrations/fluentsmtp.php` |
| (new) | `admin/plugin-links.php`: the Plugins screen links, from `admin/pages/home.php` |

Kept: `admin/tab-nav.php`, `admin/help-tab.php`, `admin/tables/class-mailweb-simple-table.php` (a WordPress class file, shared by every tab), and the `includes/` files whose names already say what they do.

## Functions

| Old function | New function |
|---|---|
| `mailweb_home_page()` + `mailweb_native_dashboard()` | `mailweb_page_dashboard()` (one function) |
| `mailweb_home_body()` | `mailweb_section_dashboard_mailboxes()` and `mailweb_section_dashboard_features()` |
| `mailweb_home_mailboxes()` | `mailweb_dashboard_mailbox_rows()` |
| `mailweb_home_status()` | `mailweb_dashboard_status()` |
| `mailweb_inbox_page()` | `mailweb_page_inbox()` (moved from `includes/modules/inbox/inbox.php` to `admin/pages/inbox.php`) |
| `mailweb_native_inbox()` | `mailweb_section_inbox_list()` |
| `mailweb_native_list_url()` | `mailweb_inbox_url()` |
| `mailweb_message_screen()` | `mailweb_section_inbox_message()` |
| `mailweb_compose_screen()` | `mailweb_section_inbox_compose()` |
| `mailweb_form_item_screen()` | `mailweb_section_inbox_form_message()` |
| `mailweb_settings_page()` | `mailweb_page_settings()` |
| `mailweb_native_settings()` | `mailweb_section_settings_mailboxes()` |
| `mailweb_provider_screen()` | `mailweb_section_settings_provider()` |
| `mailweb_smtp_screen()` | `mailweb_section_settings_sending()` |
| `mailweb_render_logs_screen()` | `mailweb_page_logs()` |
| `mailweb_skills_page()` | `mailweb_page_skills()` |
| `mailweb_skills_render()` | `mailweb_section_skills_entries()` |
| `mailweb_skills_add_form()` | `mailweb_section_skills_own()` |
| `mailweb_overview_widget()` | `mailweb_widget_mail()` |

No alias kept: none of these is called from outside the plugin. `mailweb_overview_render()` was already an old name kept for the widget; it stays and now calls `mailweb_widget_mail()`.

Component functions (`mailweb_btn()`, `mailweb_pill()`, `mailweb_screen_open()` …) keep their names.

## Elsewhere

- The Skills entries' "code" lines name the new files.
- `languages/mailweb.pot` regenerated (same 776 strings, new file references).
- `tools/build/gen-vanilla-css.py` and `tools/validate/vanilla-css-test.php`: the icon file is `includes/core/icons.php`; `LICENSE-icons.txt` regenerated.
- `sites/animalwrites/*/data/edit-screen-map.json` (not edited) still names `mailweb_inbox_page`, `mailweb_home_page` and `mailweb_smtp_screen` and paths that were already out of date (`includes/inbox.php`, `includes/home.php`, `includes/overview.php` …).
