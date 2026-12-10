# InsightWeb: information architecture (v1.5.0)

Written 30 Nov 2026 from the code and from walking every tab on test.wugweb.com. It replaces the older proposal in `docs/ux-discovery/2026-11-26-admin-ia-discovery.md`, whose tab order no longer matches the code. Keep this file in step with the screens.

Screen: one admin page, `?page=insightweb`, one in-page tab bar (the WordPress submenu carries only Overview and Settings, so the menu is not shown twice). Tabs come from `insightweb_si_tab_labels_native()` and the `insightweb_si_extra_tabs` filter. Under 782 px the bar scrolls and the active tab is kept in view.

## Tabs

| Tab | What it holds | Source of the numbers |
|---|---|---|
| Overview | Totals (7, 28, 90 days), clicks per day, top pages, then the boxes below. Each box loads on its own (`insightweb_box` AJAX, three tries, then a Retry button on that box). | Stored data only |
| Keywords | The keyword table (score bar, recommended use, priority P1 to P3, status, topic, page, clicks, impressions, position, change, Bing, tool columns, suggested action). Views: All, P1, P2, P3, Gaps, Conflicts, Quick wins, Tracked not ranking, Entities. One filter bar, bulk priority overrides. | Search Console, GA4, Bing, imports |
| Rising | Rising terms with sources, growth, matching page and status. Add a term; paste Trends figures or topics. | Trends, GDELT, Google Alerts, pastes |
| Pages | One row per page: search figures, keywords owned, GA4 sessions, AI referrals, Clarity, PageSpeed, Bing, index status, Rank Math score, Clarity note. | Site Kit, Clarity, Rank Math |
| Backlinks | Last read per source; the links table (linking site, page, anchor, DR); Import links. | GSC Links export, Ahrefs, pastes |
| Clarity | Behaviour totals per page (sessions, scroll depth, dead and rage clicks, quick backs, errors, devices, flag). | Clarity export API |
| Server | Crawler requests by crawler and week, visitors, countries, 4xx/5xx, PHP errors, speed, AI visibility, crawler access, Bing crawl. | Own counting, crawl check |
| Check list | Monthly live check: keywords to check, last result, top three domains, people also ask. | Rules plus bookmarklet results |
| Skills | A plain list of what the plugin does by itself and when (collecting, calculating, AI, reports, imports by hand, off until switched on). Read only. | Code |
| Settings | Five sub-tabs, below. | Options |
| More from Kits | Other plugins. | Registry |

## Overview boxes (in order)

Daily jobs (with Run buttons) · Setup step (only while Google Alerts feeds are unset) · Priorities · Recommendations · Quick wins · Rising this week · Movers · Brand · AI referrals · Top referrers · Campaigns (only when events are declared) · Not found (404s) · Index status · Request indexing · Discover and Google News · Clarity · Searches on our site · Content gaps. An empty box says "Nothing here yet".

## Settings (`?tab=settings&section=…`, no folds)

| Sub-tab | Sections |
|---|---|
| Connections | Connections (one row per service: status, Test, Check now, Disconnect, "Import a file instead", and the key field inside the same row), Other keys, Icons |
| Schedule | Schedule and run now (each job carries Daily, Weekly or Monthly), Keyword map seed |
| Numbers | Numbers, News (GDELT), Bing searches, Search Console Page indexing |
| Import | Import (one screen), Seeds for keyword tools |
| Reports and counting | Monthly snapshot, Visitor counting, 404 and search log, Search report by email |
| Data | Keeping data, Delete Search Insights data |

## Where data comes in

1. **Connections** (Site Kit for Google, Rank Math, Clarity, Bing, Ahrefs, Semrush and others). Keys are stored in `insightweb_keys` (a constant in `wp-config.php` wins), tested with a Test button, never shown.
2. **Add integration.** A custom integration (name, URL, key) is a row like any other. The generic REST reader reads any JSON endpoint: pick the path, map the fields, read now or daily. Nothing is coded per service; a service the plugin does not know yet (cloro.dev, OpenRush, a new SERP API) is added this way. OpenSEO is read from files unless its install exposes an endpoint.
3. **Import a file instead** on any row opens the Import screen with that service preselected. This is the fallback when a key is missing or a call fails.
4. **Import screen** (Settings, Import): file or paste (CSV, TSV, semicolon, JSON, text; PDF text is read in the browser), kind detected from the columns, a preview with new, updated and skipped counts, then Confirm. Two steps: `insightweb_import` holds the rows, `insightweb_import_confirm` writes them.

## Import and ingest functions (49 entries counted on 30 Nov 2026)

Strictly tabular parsers and writers are about 25 of them; the rest are helpers, JSON feeds or seeds.

| Group | Where | Main functions |
|---|---|---|
| One Import screen | `admin/sections/settings/import.php`, `includes/imports/imports.php`, `tool-imports.php`, `openseo-positions.php` | `insightweb_si_parse_table`, `_import_read`, `_import`, `_import_detect`, `_import_preview`, `_tool_import`, `_openseo_pos_import` |
| Links | `includes/imports/links-import.php` | `insightweb_si_links_import_parse`, `_store`, own upload handler |
| Rising pastes | `includes/scoring/insightweb-rising.php` | `_rising_paste_lines`, `_rising_paste_link_lines`, `_rising_put`, `_rising_add` |
| Check list | `includes/features/insightweb-checklist.php` | `_checklist_handle` (textarea), `_live_save` (bookmarklet) |
| Integrations | `includes/integrations/integration-drivers.php`, `insightweb-rest-reader.php` | `insightweb_integration_ingest`, `_integration_run`, `insightweb_reader_*` |
| Seeds | `includes/db/keyword-sync.php`, `includes/imports/tool-imports.php` | `_seed`, `_tool_seeds_save` |
| Worker feeds (JSON) | `includes/scoring/insightweb-rising.php`, `includes/integrations/crawl-check.php` | `_rising_receive`, `_crawl_receive` |

### Known duplication, to tidy later

- Two JSON-to-rows readers (`import_json_as_csv` and the REST reader).

## Rules that hold on every screen

- Standalone and neutral: no tenant data, no Kits Core text, no code shared with other plugins by name.
- Plain white, grey and black; actions are buttons.
- No folds. Settings uses tabs and shows each thing once.
- Keys are typed by the site owner in the UI or set in `wp-config.php`; nothing is sent anywhere until a service is connected.
- Nothing is written to Rank Math, Site Kit or any other plugin.

## Code layout (1 Dec 2026)

The shared layout for all six plugins is `design-system/variations/v2-saas-software/NAMING.md`; the old → new list is `design-system/variations/v2-saas-software/insightweb/RENAMES.md`.

```
insightweb.php, uninstall.php, readme.txt, composer.json
includes/                       logic only
  core/          bootstrap, caps, tabs, migrate, uninstall-backup, cache, health, selfcheck, sources
  settings/      settings
  db/            schema, retention, run-log, links, keyword-rules, keyword-table, keyword-loader, keyword-sync
  models/        post-type-roles
  functions/     compute, score, dry-run, content-gaps, recommendations, rising, rising-drops, site-notes
  integrations/  search-console, search-console-types, ga4, bing, bing-crawl, pagespeed, clarity, rank-math,
                 site-kit, alerts, crawl-check, referrer-icons, ai, custom-integrations, integration-drivers,
                 rest-reader, search-data-provider, trends, brightdata, glimpse, serp-drivers, google-sa
  imports/       imports, ai-imports, tool-imports, links-import, openseo-positions
  rest/          routes, dashboard-counts, country
  cron/          cron, snapshot, report-email
  cli/           cli
  (generated by tools/build) insightweb-icons.php, plugin-info.php, more-from-kits.php, registry-updates.php
admin/
  menu.php, header.php, tab-nav.php, assets.php, help-tab.php
  screen.php     the frame: header, tab strip, notices, then the current page
  components.php the shared building blocks (cards, pills, buttons, states, charts, brand chips)
  pages/         overview, keywords, rising, pages, links (Backlinks), clarity, server, checklist, skills
  sections/
    overview/    top, jobs, setup, site-notes, priorities, recommendations, quick-wins, rising-week, movers, brand,
                 ai-referrals, ai-citations, referrers, campaigns, not-found, index-status, request-indexing,
                 discover-and-news, clarity, site-search, content-gaps
    server/      crawler-access, bing-crawl
    settings/    connections, keys, icons, schedule, numbers, import, schedule-and-data
    skills/      own
  widgets/       dashboard, dashboard-cards (the WordPress Dashboard box)
  tables/        class-insightweb-{tab}-table.php, admin-table
  ajax/          overview (one Overview section at a time), settings (admin-post)
public/          visitors, site-search, telemetry-404
```

A page is `insightweb_page_{tab}()`, a section `insightweb_section_{tab}_{section}()`. Hook names, options, tables, REST routes, admin-ajax actions and CSS classes did not change.
