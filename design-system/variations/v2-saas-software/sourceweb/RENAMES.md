# SourceWeb: renames (1 Dec 2026)

Files and functions renamed to follow `design-system/variations/v2-saas-software/NAMING.md`. Paths are under `plugins/sourceweb/`. Nothing that is stored or that other software sees was renamed: hooks, options, transients, meta keys, REST routes, admin-post and nonce actions, cron hooks, CSS classes and ids, and the `page=` / `tab=` values all stay the same. Two examples: `sourceweb_scr_rules_excluded` is still the admin-post and nonce action of the excluded-tags form, and the menu callbacks `sourceweb_sourcing_overview_page()`, `sourceweb_sourcing_page()` and `sourceweb_review_page()` keep their names.

No renamed function is called from outside the plugin (searched: `sites/`, the other plugins, `tests/`, `tools/`, `docs/`), so no old name is kept as an alias and there is no `includes/deprecated.php`.

Tab slugs are the screen keys the tab bar and `sourceweb_ui_url()` use. These are the `tab=` values (sources, keywords, rules, places, ai, workers, logs, skills, settings), plus `dashboard` (`page=sourceweb`) and `review` (`page=sourceweb-review`). Enrichment review (`&view=enrichment`) is a view of To review, so it is a section of `review`. Rejected, Relay log and Change log are views of `logs`, so they are its sections. Sections stay inside their page's file unless they already had a file of their own (Skills, Settings → Logos).

## Files

| Old path | New path |
|---|---|
| `admin/pages/main-page.php` | split: `admin/screen.php` (the frame: addresses, Setup sub-navigation, `sourceweb_ui_page()`, pills, window title); `admin/pages/dashboard.php`; `admin/pages/settings.php`; `admin/pages/sources.php` (feed form); `admin/pages/review.php` (`sourceweb_ui_review_nav()`) |
| `admin/pages/sources-and-ai.php` | split: `admin/pages/sources.php`, `admin/pages/ai.php`; the two shared notice/back helpers go to `admin/page-helpers.php` |
| `admin/pages/review.php` | split: `admin/pages/review.php` (To review and Enrichment review), `admin/pages/logs.php`, `admin/page-helpers.php` (tab dispatch, addresses, notices, guard, form, list) |
| `admin/pages/config.php` | split: `admin/pages/keywords.php` (with Coverage), `admin/pages/rules.php`, `admin/pages/places.php`, `admin/pages/workers.php`; posted-value helpers to `admin/page-helpers.php` |
| `admin/pages/skills-page.php` | `admin/pages/skills.php` |
| `admin/pages/skills-entries.php` | `admin/sections/skills/entries.php` |
| `admin/pages/skills-own.php` | `admin/sections/skills/own.php` |
| `admin/settings-ui/logos.php` | `admin/sections/settings/logos.php` |
| `admin/views/components.php` | `admin/components.php` |
| `admin/views/screen-model.php` | `admin/screen-model.php` (it feeds several pages, so it sits next to `screen.php`) |
| `admin/dashboard/overview.php` | split: `admin/pages/dashboard.php` (menu callback, overview link); `admin/menu.php` (the Sourcing page's tabs: `sourceweb_sourcing_tabs()`, `_current_tab()`, `_url()`, the Settings tab filter); `admin/pages/settings.php` (the backfill setting); `admin/pages/dashboard-model.php` (`sourceweb_sourcing_ai_counts()`) |
| `admin/dashboard/overview-data.php` | `admin/pages/dashboard-model.php` (the Dashboard tab's figures) |
| `admin/dashboard/widget.php` | `admin/widgets/dashboard.php` (the WordPress Dashboard widget, id `sourceweb_dashboard`) |
| `admin/dashboard/widget-model.php` | `admin/widgets/dashboard-model.php` |
| `admin/menu-model.php` | `admin/menu-addresses.php` |
| `includes/sourceweb-icons.php` | `includes/core/icons.php` (it was alone at the root; the generator's path is in `tools/build/gen-vanilla-css.py`) |
| `includes/enhance/directory/enrichment-admin.php` | `admin/enrichment.php` (admin output: the listing box and column, Enrichment review's count and filter) |
| `includes/keywords/keywords-admin.php` | `includes/keywords/keyword-saves.php` (no HTML: the Keywords tab's saves, mirrors, help tabs) |
| `includes/rules/rules-admin.php` | `includes/rules/rule-saves.php` |
| `includes/rules/sourcing-terms-admin.php` | `includes/rules/section-rules-save.php` |
| `includes/workers/workers-admin.php` | `includes/workers/worker-saves.php` |
| `includes/enhance/summary-rules-admin.php` | `includes/enhance/summary-rules-route.php` (GET summary-rules for the workers, the option's save check) |

Kept: `includes/more-from-kits.php`, `includes/plugin-info.php` and `includes/registry-updates.php`. They are generated with the same path in every plugin, and their names say what they do. The `class-*` file keeps its name.

## Functions

| Old function | New function |
|---|---|
| `sourceweb_ui_dashboard()` | `sourceweb_page_dashboard()` |
| `sourceweb_cc0_site_check()` | `sourceweb_section_dashboard_pictures()` |
| `sourceweb_scr_screen_review()` | `sourceweb_page_review()` |
| `sourceweb_scr_screen_enrichment()` | `sourceweb_section_review_enrichment()` |
| `sourceweb_scr_basic_sources_screen()` | `sourceweb_page_sources()` |
| `sourceweb_scr_basic_types_part()` | `sourceweb_section_sources_types()` |
| `sourceweb_ui_feed_form()` | `sourceweb_section_sources_feed()` |
| `sourceweb_scr_screen_keywords()` | `sourceweb_page_keywords()` |
| `sourceweb_scr_kw_lists_part()` | `sourceweb_section_keywords_lists()` |
| `sourceweb_scr_kw_table_part()` | `sourceweb_section_keywords_table()` |
| `sourceweb_scr_coverage_part()` | `sourceweb_section_keywords_coverage()` |
| `sourceweb_scr_screen_rules()` | `sourceweb_page_rules()` |
| `sourceweb_scr_rules_domains()` | `sourceweb_section_rules_domains()` |
| `sourceweb_scr_rules_excluded()` | `sourceweb_section_rules_excluded()` |
| `sourceweb_scr_rules_tags()` | `sourceweb_section_rules_tags()` |
| `sourceweb_scr_rules_sections()` | `sourceweb_section_rules_sections()` |
| `sourceweb_scr_screen_places()` | `sourceweb_page_places()` |
| `sourceweb_scr_basic_ai_screen()` | `sourceweb_page_ai()` |
| `sourceweb_scr_screen_workers()` | `sourceweb_page_workers()` |
| `sourceweb_scr_workers_runs()` | `sourceweb_section_workers_runs()` |
| `sourceweb_scr_workers_form()` | `sourceweb_section_workers_form()` |
| `sourceweb_scr_screen_logs()` | `sourceweb_page_logs()` |
| `sourceweb_scr_screen_rejected()` | `sourceweb_section_logs_rejected()` |
| `sourceweb_scr_screen_relay()` | `sourceweb_section_logs_relay_log()` |
| `sourceweb_scr_screen_changes()` | `sourceweb_section_logs_change_log()` |
| `sourceweb_skills_render()` | `sourceweb_page_skills()` |
| `sourceweb_skills_add_form()` | `sourceweb_section_skills_own()` |
| `sourceweb_ui_settings_screen()` | `sourceweb_page_settings()` |
| `sourceweb_modes_form()` | `sourceweb_section_settings_publishing()` |
| `sourceweb_search_settings_section()` | `sourceweb_section_settings_search_data()` |
| `sourceweb_dash_widget_html()` | `sourceweb_widget_dashboard()` |

No aliases were kept, because nothing outside `plugins/sourceweb/` calls these functions. Component functions such as `sourceweb_btn()` and `sourceweb_pill()` keep their names. So do the helpers (`sourceweb_scr_*`, `sourceweb_ui_*` addresses and navigation, `sourceweb_dash_*`).

## Outside the plugin

- `tools/build/gen-vanilla-css.py` and `tools/validate/vanilla-css-test.php` now use `includes/core/icons.php` for SourceWeb. The regenerated `LICENSE-icons.txt` names that path.
- `languages/sourceweb.pot` was regenerated. The strings are the same 987; only the file references changed.
- `sites/animalwrites/sourceweb/tests/run.php` reads `plugins/sourceweb/admin/dashboard/widget.php`. The path is now `plugins/sourceweb/admin/widgets/dashboard.php`. Files under `sites/` are not edited here.
