# RankWeb: renames

Checked against main on 19 Dec 2026: every row below is done (the new path or function exists, the old one is gone), except the two Modules rows, which are superseded: Modules is now a Settings tab (tab=modules).

Files and functions renamed so each name says what it is in the product (rules: `design-system/variations/v2-saas-software/NAMING.md`). Paths are from `plugins/rankweb/`. Nothing a site, saved data or other software sees changed: hook names, option/transient/meta keys, REST routes, admin-post actions, nonce actions (`rankweb_native_{group}` stays), cron hooks, CSS classes and ids, `page=`/`tab=` values, the module file keys in `rankweb_module_paths()` (`overview`, `rankweb-ui`, `rankweb-native-admin`, `helpers`, `hub-fallbacks`, ...) and component function names all stay.

RankWeb's tabs are `page=` values (`rankweb`, `rankweb-insights`, ...); the tab slug used in file names is the screen slug `rankweb_ui_wanted()` returns: `dashboard`, `insights`, `modules`, `faq`, `settings`, `links`, `images`, `csv`, `redirects`, `transport`, `webp`, `skills`.

No function renamed here is called from outside the plugin (whole-repo grep: `sites/`, other plugins, root `tests/`, `tools/`), so no alias was needed and there is no `includes/deprecated.php`.

## Files

| Old path | New path | Note |
|---|---|---|
| ~~ `admin/pages/main-page.php` ~~ | ~~ `admin/tabs.php` ~~ | ~~ which tab is open, its capability, address, name; the tool list; `rankweb_ui_page()` ~~ |
| ~~ `admin/pages/native-screens.php` ~~ | ~~ `admin/screen.php` ~~ | ~~ the frame and the dispatch to the open tab's page; the page bodies moved out (below) ~~ |
| ~~ (part of `native-screens.php`) ~~ | ~~ `admin/pages/dashboard.php` ~~ | ~~ Dashboard tab ~~ |
| ~~ (part of `native-screens.php`) ~~ | ~~ `admin/pages/insights.php` ~~ | ~~ Insights tab ~~ |
| ~~ (part of `native-screens.php`) ~~ | ~~ `admin/pages/settings.php` ~~ | ~~ Settings tab (and its group row) ~~ |
| ~~(new, was `rankweb_native_settings( true )`)~~ | ~~`admin/pages/modules.php`~~ | superseded: Modules is now a Settings tab (tab=modules); the old address redirects |
| ~~ (part of `native-screens.php`) ~~ | ~~ `admin/sections/settings/form.php` ~~ | ~~ the Settings / Modules form ~~ |
| ~~ `admin/dashboard/overview.php` ~~ | ~~ removed: `admin/menu.php` + `includes/core/modules.php` ~~ | ~~ the menu callbacks and the requires (tables, plugin links) went to `menu.php`; the module status helpers to `includes/core/modules.php`, their only caller ~~ |
| ~~ `admin/pages/faq-page.php` ~~ | ~~ `admin/pages/faq.php` ~~ | ~~ FAQ tab ~~ |
| ~~ (part of `includes/modules/internal-links/link-audit.php`) ~~ | ~~ `admin/pages/links.php` ~~ | ~~ Internal links tab; required by `link-audit.php` ~~ |
| ~~ (part of `includes/modules/internal-links/link-anchors.php`) ~~ | ~~ `admin/sections/links/anchors.php` ~~ | ~~ Anchor mix view; required by `link-anchors.php` ~~ |
| ~~ (part of `includes/modules/internal-links/silos.php`) ~~ | ~~ `admin/sections/links/silos.php` ~~ | ~~ Silos view and its form; required by `silos.php` ~~ |
| ~~ (part of `includes/modules/media/media-seo.php`) ~~ | ~~ `admin/pages/images.php` ~~ | ~~ Image SEO tab and its report; required by `media-seo.php` ~~ |
| ~~ (part of `includes/modules/bulk/bulk-csv.php`) ~~ | ~~ `admin/pages/csv.php` ~~ | ~~ SEO CSV tab and its report; required by `bulk-csv.php` ~~ |
| ~~ (part of `includes/modules/redirects/redirect-tools.php`) ~~ | ~~ `admin/pages/redirects.php` ~~ | ~~ Redirect tools tab and its report; required by `redirect-tools.php` ~~ |
| ~~ `admin/pages/redirects-page.php` ~~ | ~~ `admin/sections/redirects/list.php` ~~ | ~~ the redirect list on the Redirect tools tab ~~ |
| ~~ (part of `includes/modules/transport/transport.php`) ~~ | ~~ `admin/pages/transport.php` ~~ | ~~ Transport tab; required by `transport.php` ~~ |
| ~~ (part of `includes/modules/webp/webp-convert.php`) ~~ | ~~ `admin/pages/webp.php` ~~ | ~~ Convert to WebP tab; required by `webp-convert.php` ~~ |
| ~~ `admin/pages/skills-page.php` ~~ | ~~ `admin/pages/skills.php` ~~ | ~~ Skills tab ~~ |
| ~~ `admin/pages/skills-entries.php` ~~ | ~~ `admin/sections/skills/entries.php` ~~ | ~~ ~~ |
| ~~ `admin/pages/skills-own.php` ~~ | ~~ `admin/sections/skills/own.php` ~~ | ~~ ~~ |
| ~~ `admin/settings-ui/logos.php` ~~ | ~~ `admin/sections/settings/logos.php` ~~ | ~~ ~~ |
| ~~ `admin/settings-ui/rank-math-card.php` ~~ | ~~ `admin/sections/settings/rank-math.php` ~~ | ~~ ~~ |
| ~~ `admin/views/components.php` ~~ | ~~ `admin/components.php` ~~ | ~~ ~~ |
| ~~ `admin/dashboard/widget.php` ~~ | ~~ `admin/widgets/counts.php` ~~ | ~~ the RankWeb box on the WordPress Dashboard (id `rankweb_dashboard`) ~~ |
| ~~ `admin/dashboard/widget-cards.php` ~~ | ~~ `admin/widgets/counts-cards.php` ~~ | ~~ the box's stat cards, meters and bar chart ~~ |
| ~~ `admin/tables/admin-table.php` ~~ | ~~ `admin/tables/simple-table.php` ~~ | ~~ `rankweb_seo_extras_simple_table()` ~~ |
| ~~ `admin/tables/class-rankweb-faq-list-table.php` ~~ | ~~ `admin/tables/class-rankweb-faq-table.php` ~~ | ~~ ~~ |
| ~~ `includes/rankweb-icons.php` ~~ | ~~ `includes/core/icons.php` ~~ | ~~ generated: `tools/build/gen-vanilla-css.py` PATHS now says so ~~ |
| ~~ `includes/functions/helpers.php` ~~ | ~~ `includes/modules/general/shared-rules.php` ~~ | ~~ the General module's shared rules (module `general`, file key `helpers`) ~~ |
| ~~ `includes/compat/hub-fallbacks.php` ~~ | ~~ `includes/core/site-title-fallbacks.php` ~~ | ~~ stand-ins for the title helpers a site may supply ~~ |

Kept: `admin/menu.php`, `header.php`, `tab-nav.php`, `assets.php`, `help-tab.php`, `plugin-links.php`, `tables/class-rankweb-simple-table.php` (shared by many tabs), the `includes/modules/*` files (logic; class-* files keep WordPress class-file naming), `includes/cron/health-watchdog.php`, `includes/settings/settings.php`, `includes/rest/*`, and the generated `includes/more-from-kits.php`, `plugin-info.php`, `registry-updates.php`.

## Functions

None needed an alias (no caller outside the plugin).

| Old | New |
|---|---|
| ~~ `rankweb_native_overview()` ~~ | ~~ `rankweb_page_dashboard()` ~~ |
| ~~ `rankweb_native_insights()` ~~ | ~~ `rankweb_page_insights()` ~~ |
| ~~ (new) ~~ | ~~ `rankweb_page_settings()` ~~ |
| ~~(new)~~ | ~~`rankweb_page_modules()`~~ superseded: Modules is now a Settings tab (tab=modules); the old address redirects |
| ~~ `rankweb_native_settings()` ~~ | ~~ `rankweb_section_settings_form()` ~~ |
| ~~ `rankweb_native_settings_nav()` ~~ | ~~ `rankweb_settings_nav()` ~~ |
| ~~ `rankweb_native_diagnostics()` ~~ | ~~ `rankweb_dashboard_diagnostics()` ~~ |
| ~~ `rankweb_native_payload()` ~~ | ~~ `rankweb_stored_counts()` ~~ |
| ~~ `rankweb_native_url()` ~~ | ~~ `rankweb_admin_page_url()` ~~ |
| ~~ `rankweb_native_screen()` ~~ | ~~ `rankweb_draw_screen()` ~~ |
| ~~ `rankweb_page_header()` ~~ | ~~ `rankweb_screen_header()` ~~ |
| ~~ `rankweb_faq_admin_body()` ~~ | ~~ `rankweb_page_faq()` ~~ |
| ~~ `rankweb_link_audit_body()` ~~ | ~~ `rankweb_page_links()` ~~ |
| ~~ `rankweb_media_body()` ~~ | ~~ `rankweb_page_images()` ~~ |
| ~~ `rankweb_bulk_csv_body()` ~~ | ~~ `rankweb_page_csv()` ~~ |
| ~~ `rankweb_redirect_tools_body()` ~~ | ~~ `rankweb_page_redirects()` ~~ |
| ~~ `rankweb_transport_body()` ~~ | ~~ `rankweb_page_transport()` ~~ |
| ~~ `rankweb_webp_body()` ~~ | ~~ `rankweb_page_webp()` ~~ |
| ~~ `rankweb_skills_render()` ~~ | ~~ `rankweb_page_skills()` ~~ |
| ~~ `rankweb_anchor_screen()` ~~ | ~~ `rankweb_section_links_anchors()` ~~ |
| ~~ `rankweb_silo_screen()` ~~ | ~~ `rankweb_section_links_silos()` ~~ |
| ~~ `rankweb_redirect_list_render()` ~~ | ~~ `rankweb_section_redirects_list()` ~~ |
| ~~ `rankweb_skills_add_form()` ~~ | ~~ `rankweb_section_skills_own()` ~~ |
| ~~ `rankweb_rm_card_html()` ~~ | ~~ `rankweb_section_settings_rank_math()` ~~ |
| ~~ (closure on `wp_dashboard_setup`) ~~ | ~~ `rankweb_widget_counts()` ~~ |
| ~~ `rankweb_seo_overview_page()` ~~ | ~~ `rankweb_screen_dashboard()` ~~ |
| ~~ `rankweb_seo_insights_page()` ~~ | ~~ `rankweb_screen_insights()` ~~ |
| ~~ `rankweb_seo_modules_page()` ~~ | ~~ `rankweb_screen_modules()` ~~ |
| ~~ `rankweb_seo_skills_page()` ~~ | ~~ `rankweb_screen_skills()` ~~ |
| ~~ `rankweb_seo_settings_page()` ~~ | ~~ `rankweb_screen_settings()` ~~ |
| ~~ `rankweb_faq_admin_page()` ~~ | ~~ `rankweb_screen_faq()` ~~ |
| ~~ `rankweb_link_audit_page_html()` ~~ | ~~ `rankweb_screen_links()` ~~ |
| ~~ `rankweb_media_screen()` ~~ | ~~ `rankweb_screen_images()` ~~ |
| ~~ `rankweb_bulk_csv_screen()` ~~ | ~~ `rankweb_screen_csv()` ~~ |
| ~~ `rankweb_redirect_tools_screen()` ~~ | ~~ `rankweb_screen_redirects()` ~~ |
| ~~ `rankweb_transport_screen()` ~~ | ~~ `rankweb_screen_transport()` ~~ |
| ~~ `rankweb_webp_screen()` ~~ | ~~ `rankweb_screen_webp()` ~~ |
| ~~ `rankweb_seo_overview_endpoints_status()` ~~ | ~~ `rankweb_module_status_endpoints()` ~~ |
| ~~ `rankweb_seo_overview_si_status()` ~~ | ~~ `rankweb_module_status_search_insights()` ~~ |
| ~~ `rankweb_seo_overview_faq_status()` ~~ | ~~ `rankweb_module_status_faq()` ~~ |
| ~~ `rankweb_seo_overview_link()` ~~ | ~~ `rankweb_module_status_link()` ~~ |
| ~~ class `RankWeb_FAQ_List_Table` ~~ | ~~ class `RankWeb_FAQ_Table` ~~ |

`rankweb_screen_{tab}()` is the admin-menu callback of a tab: the frame with that tab's page. `rankweb_page_{tab}()` is the page drawn inside the frame.

Kept on purpose: the components (`rankweb_btn()`, `rankweb_pill()`, `rankweb_dash_cards()`, ... and `rankweb_screen()`), the routing helpers `rankweb_ui_wanted()`, `rankweb_ui_cap()`, `rankweb_ui_url()`, `rankweb_ui_tool_screens()`, `rankweb_ui_tools()`, `rankweb_ui_screen_label()`, `rankweb_ui_link_views()`, `rankweb_ui_tabs()`, `rankweb_ui_page()` (called from DirectoryWeb, `tools/build/gen-more-page.py` and the Playground blueprint), and the widget data helpers `rankweb_widget_kpis()`, `rankweb_widget_trend()`, `rankweb_widget_gather()`.
