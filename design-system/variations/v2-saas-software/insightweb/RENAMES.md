# InsightWeb renames (1 Dec 2026)

The rules are in [../NAMING.md](../NAMING.md). No hook, option, table, REST route, admin-ajax action, cron hook or CSS class changed. No old function name is called from outside the plugin, so no aliases are kept.

## Files

| Old | New |
|---|---|
| `admin/views/ui.php` | `admin/components.php` |
| `admin/pages/pages-page.php` | `admin/pages/pages.php` |
| `admin/pages/checklist-page.php` | `admin/pages/checklist.php` |
| `admin/pages/server-checks-page.php` | `admin/pages/server.php` |
| `admin/pages/skills-page.php` | `admin/pages/skills.php` |
| `admin/pages/skills-own.php` | `admin/sections/skills/own.php` |
| `admin/settings-ui/connections.php` | `admin/sections/settings/connections.php` |
| `admin/settings-ui/keys.php` | `admin/sections/settings/keys.php` |
| `admin/settings-ui/logos.php` | `admin/sections/settings/icons.php` |
| `admin/settings-ui/jobs.php` | `admin/sections/settings/schedule.php` |
| `includes/imports/import-page.php` | `admin/sections/settings/import.php` |
| `admin/dashboard/overview.php` | `admin/sections/overview/top.php` |
| `admin/dashboard/widget.php` | `admin/widgets/dashboard.php` |
| `admin/dashboard/widget-cards.php` | `admin/widgets/dashboard-cards.php` |
| `admin/ajax/overview-boxes.php` | `admin/ajax/overview.php` |
| `admin/ajax/settings-actions.php` | `admin/ajax/settings.php` |
| `includes/db/keyword-model.php` | `includes/db/keyword-rules.php` |
| `includes/db/keyword-records.php` | `includes/db/keyword-sync.php` |
| `includes/db/keyword-store.php` | `includes/db/keyword-loader.php` |
| `includes/integrations/handshake.php` | `includes/integrations/search-data-provider.php` |
| `includes/db/runs.php` | `includes/db/run-log.php` |
| `includes/db/rollup.php` | `includes/db/retention.php` |
| `admin/pages/main-page.php` | split: `admin/screen.php` (the frame), `admin/pages/overview.php`, `admin/pages/keywords.php`, `admin/pages/clarity.php`, `admin/sections/settings/numbers.php`, `admin/sections/settings/schedule-and-data.php`, and one file per Overview section in `admin/sections/overview/` |
| `includes/functions/rising.php` (the tab) | `admin/pages/rising.php`; Rising this week → `admin/sections/overview/rising-week.php` |
| `includes/db/links.php` (the tab) | `admin/pages/links.php` |
| `includes/integrations/crawl-check.php` (the Server box) | `admin/sections/server/crawler-access.php` |
| `includes/integrations/bing-crawl.php` (the Server box) | `admin/sections/server/bing-crawl.php` |
| `includes/integrations/search-console-types.php` (three Overview boxes) | `admin/sections/overview/discover-and-news.php`, `request-indexing.php`, `index-status.php` |
| `includes/functions/site-notes.php` (the box) | `admin/sections/overview/site-notes.php` |
| `includes/functions/recommendations.php` (the box) | `admin/sections/overview/recommendations.php` |
| `includes/imports/ai-imports.php` (the box) | `admin/sections/overview/ai-citations.php` |

## Functions

| Old | New |
|---|---|
| `insightweb_si_screen()` | `insightweb_screen()` |
| `insightweb_si_screen_native()` | `insightweb_screen_frame()` |
| `insightweb_si_load()` | `insightweb_screen_load()` |
| `insightweb_si_source_notices()` | `insightweb_screen_source_notices()` |
| `insightweb_si_screen_notices()` | `insightweb_screen_notices()` |
| `insightweb_si_action_notices()` | `insightweb_screen_action_notices()` |
| `insightweb_si_overview_boxes()` | `insightweb_overview_sections()` |
| `insightweb_si_overview_native()` | `insightweb_page_overview()` |
| `insightweb_si_rows()` | `insightweb_overview_rows()` |
| `insightweb_si_mini_table()` | `insightweb_overview_mini_table()` |
| `insightweb_si_keywords_tab()` | `insightweb_page_keywords()` |
| `insightweb_si_handle_overrides()` | `insightweb_keywords_save_overrides()` |
| `insightweb_si_rising_tab()` | `insightweb_page_rising()` |
| `insightweb_si_rising_load()` | `insightweb_rising_load()` |
| `insightweb_si_rising_add_form()` | `insightweb_rising_add_form()` |
| `insightweb_si_rising_paste_form()` | `insightweb_rising_paste_form()` |
| `insightweb_si_links_tab()` | `insightweb_page_links()` |
| `insightweb_si_links_load()` | `insightweb_links_load()` |
| `insightweb_skills_render()` | `insightweb_page_skills()` |
| `insightweb_si_numbers_form_native()` | `insightweb_section_settings_numbers()` |
| `insightweb_si_settings_tab()` | `insightweb_section_settings_schedule_and_data()` |
| `insightweb_overview_native_top()` | `insightweb_section_overview_top()` |
| `insightweb_overview_native_empty()` | `insightweb_section_overview_empty()` |
| `insightweb_si_box_html()` | `insightweb_overview_section_html()` |
| `insightweb_si_box_ajax()` | `insightweb_overview_section_ajax()` |
| `insightweb_si_box_setup()` | `insightweb_section_overview_setup()` |
| `insightweb_si_run_detail()` | `insightweb_overview_run_detail()` |
| `insightweb_si_box_jobs()` | `insightweb_section_overview_jobs()` |
| `insightweb_si_box_priorities()` | `insightweb_section_overview_priorities()` |
| `insightweb_si_prio_all_line()` | `insightweb_overview_priorities_all_line()` |
| `insightweb_si_box_quick()` | `insightweb_section_overview_quick_wins()` |
| `insightweb_si_box_movers()` | `insightweb_section_overview_movers()` |
| `insightweb_si_box_brand()` | `insightweb_section_overview_brand()` |
| `insightweb_si_box_ai()` | `insightweb_section_overview_ai_referrals()` |
| `insightweb_si_box_referrers()` | `insightweb_section_overview_referrers()` |
| `insightweb_si_camp_th()` | `insightweb_overview_campaign_th()` |
| `insightweb_si_campaign_of()` | `insightweb_overview_campaign_of()` |
| `insightweb_si_box_campaigns_rates()` | `insightweb_section_overview_campaigns_rates()` |
| `insightweb_si_box_campaigns()` | `insightweb_section_overview_campaigns()` |
| `insightweb_si_path_loads()` | `insightweb_overview_path_loads()` |
| `insightweb_si_box_nf()` | `insightweb_section_overview_not_found()` |
| `insightweb_si_box_gaps()` | `insightweb_section_overview_content_gaps()` |
| `insightweb_si_box_site_search()` | `insightweb_section_overview_site_search()` |
| `insightweb_si_clarity_pct()` | `insightweb_overview_clarity_pct()` |
| `insightweb_si_clarity_secs()` | `insightweb_overview_clarity_secs()` |
| `insightweb_si_clarity_num()` | `insightweb_overview_clarity_num()` |
| `insightweb_si_clarity_devices_txt()` | `insightweb_overview_clarity_devices_txt()` |
| `insightweb_si_clarity_empty_line()` | `insightweb_overview_clarity_empty_line()` |
| `insightweb_si_box_clarity()` | `insightweb_section_overview_clarity()` |
| `insightweb_si_box_rising_week()` | `insightweb_section_overview_rising_week()` |
| `insightweb_si_box_notes()` | `insightweb_section_overview_site_notes()` |
| `insightweb_si_box_recommendations()` | `insightweb_section_overview_recommendations()` |
| `insightweb_recommendations_register_box()` | `insightweb_overview_add_recommendations()` |
| `insightweb_si_box_ai_visibility()` | `insightweb_section_overview_ai_citations()` |
| `insightweb_si_box_gsc_types()` | `insightweb_section_overview_discover_and_news()` |
| `insightweb_si_box_request()` | `insightweb_section_overview_request_indexing()` |
| `insightweb_si_box_index()` | `insightweb_section_overview_index_status()` |
| `insightweb_si_box_crawl()` | `insightweb_section_server_crawler_access()` |
| `insightweb_si_box_bing_crawl()` | `insightweb_section_server_bing_crawl()` |
