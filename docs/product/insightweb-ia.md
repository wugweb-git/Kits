# InsightWeb: information architecture (v1.8.0)

Written 30 Nov 2026 from the code and from walking every tab on test.wugweb.com. Brought up to date on 31 Dec 2026 against the code on main (version 1.8.0, `main` @ `202ff268`). It replaces the older proposal in `docs/ux-discovery/2026-11-26-admin-ia-discovery.md`, whose tab order no longer matches the code. Keep this file in step with the screens.

Screen: one admin page, `?page=insightweb`, with one in-page navigation bar (the WordPress submenu carries only Overview and Settings, so the menu is not shown twice). Tabs come from `insightweb_si_tab_labels()`, which reads the `insightweb_si_tabs` filter, and the tab order is set in `includes/core/tabs.php`.

## The bar

The bar is one row under the WordPress admin bar: the wordmark (to Overview), then each tab with its icon and label. The open tab is marked `aria-current="page"`.

- With the WordPress menu open, the bar fits on one row with its icons from 1299 px wide; with the menu folded, from 1175 px. From 1155 px (open) or 1031 px (folded) it stays a row without the icons before the top-level labels (a compact row); nothing else is hidden. Below that (1154 px and 1030 px) the bar shows the wordmark and a Menu button, and the tabs open under the bar, with the groups as an accordion.
- With scripts off the ten items stay on the bar and wrap onto rows inside it. Everything stays reachable.

### The drop-down bar

The drop-down bar is on origin/main (commits ec3601c9, 14c39b4e, c95eb311, 4e0c784f, the cherry-picks of 011e7e0b, 6c54df70, 64a0f571 and 509fa7c7 on iw/nav-dropdowns-2). Verified in the code on origin/main:

- The bar shows eleven top-level items: Overview, Keywords, Trending, Pages, Recommendations, Backlinks, Clarity, Ads, Site Health (Server, Check list), Settings (seven sections, then Skills), and More from Kits. Two of them are groups: Site Health and Settings. Until 18 Dec 2026 Keywords, Rising and Pages sat under a Search drop-down. The owner's words that day: "rename rising to Trending / Trending will come on top nav bar / pages will also come on top nav bar / keywords will lso come on top nav bar / Serch wil disappear". So the Search group is gone, the three are top-level items where it was, and Rising is called Trending wherever a person reads it. Its tab key and address are unchanged (`?tab=rising`), as are its table, options and functions.
- Skills is the last entry of the Settings drop-down (the owner, 18 Dec 2026: "put skills inside settings"; until then it was an item of its own at the right of the row). A rule sets it apart from the seven sections above it: they are sections of one screen, Skills is a screen of its own (Law of Common Region; the same kind of entry reads alike, different kinds are separated). Its address is unchanged (`?tab=skills`), so every link and bookmark keeps working. On the Skills screen the Settings group is the current one, in the bar and in the narrow Menu (which names Skills beside Settings), and the page title still says Skills. The WordPress side menu registers one entry for the screen (`add_submenu_page` is called once, in `admin/menu.php`) and mirrors no group, so it has no Skills line and is unchanged. More from Kits is a lighter promotional item.
- Each group is a button that opens its children in a panel. A group is also a link to its first child, so a click without script still lands somewhere. A click opens and closes a group; a mouse hover opens it on the desktop row, and hover never closes a panel the keyboard or a click opened.
- The full row fits from 1299 px (WordPress menu open) and from 1175 px (folded); it needs 1138 px, measured with the drop-downs closed on the ten-item bar. The compact row (the eight icons before the labels off) needs 994 px and fits from 1155 px and 1031 px, so a 1280 px laptop keeps a row and a 1366 px one keeps the icons too. At 1154 px and below (menu open) and 1030 px and below (folded), the groups become an accordion inside the Menu button.
- With scripts off, the ten items stay on the bar. A group's children show in a panel under the group while it has focus or the pointer is over it. Below 600 px that panel spans the bar, and the bar sticks to the top of the screen on phones (600 px and below).

## Tabs

| Tab | What it holds | Source of the numbers |
|---|---|---|
| Overview | Totals (7, 28, 90 days), clicks per day, top pages, then the boxes below. Each box loads on its own (`insightweb_box` AJAX, three tries, then a Retry button on that box). | Stored data only |
| Keywords | The keyword table: score (a small ring with the figure), recommended use, priority P1 to P3, status, topic, page, clicks, impressions, position, change, Bing, tool columns, suggested action. Views: All, P1, P2, P3, Gaps, Conflicts, Quick wins, Decided, Tracked not ranking, Entities. One filter bar, bulk priority overrides. | Search Console, GA4, Bing, imports |
| Recommendations | Stored issues in two places: Fix first (ranked by priority) and Investigate (not ranked; each names what is missing). Each place shows one kind at a time, 50 to a page, chosen by links. Views by state: Open, Deferred, Rejected, Done, Checked, No longer applies, and Indexing (the open not-indexed groups by value). An item opens in an inspector at its own address: beside the list on wide screens, in its place below 1024 px. Its context shows three lines, the count, and a link to all of it. The four decisions are one control. A decision shows at once, with Undo for ten seconds. Opening the tab only reads; the daily job writes. | Rules and stored data |
| Trending | Trending terms (tab key `rising`) with sources, growth, matching page and status. Add a term; paste Trends figures or topics. | Trends, GDELT, Google Alerts, pastes |
| Pages | One row per page: search figures, keywords owned, GA4 sessions, Clarity, PageSpeed, Bing, index status, Rank Math score, Clarity note. Below the table, the AI search section: per page over 28 days, AI referral sessions, citations, engines, and crawler visits by kind, with a "Cited, not crawled lately" flag, which starts once 28 days of crawler visits are stored. | Site Kit, Clarity, Rank Math, GA4, imported citations, own counting |
| Backlinks | Last read per source; the links table (linking site, page, anchor, DR); Import links. | GSC Links export, Ahrefs, pastes |
| Clarity | Behaviour totals per page (sessions, scroll depth, dead and rage clicks, quick backs, errors, devices, flag), plus Hotjar and Amplitude integration summaries. | Clarity export API, Hotjar, Amplitude |
| Ads | Paid channel totals (Google Ads, Microsoft Ads, Meta Ads, Pinterest Ads, OpenAI Ads, Supermetrics), read-only AdSense (Site Kit) summary, metered AI spend, AI model observability, and read-only Meta organic Page clicks (strictly separate from paid Ads). | `ads-ingest.php`, Site Kit AdSense, `ai-spend.php`, `meta-organic.php` |
| Server | Crawler requests by crawler and week, visitors, countries, 4xx/5xx, PHP errors, speed, AI visibility, crawler access, Bing crawl. | Own counting, crawl check |
| Check list | Monthly live check: keywords to check, last result, top three domains, people also ask. | Rules plus bookmarklet results |
| Skills | A plain list of what the plugin does by itself and when (collecting, calculating, AI, reports, imports by hand, off until switched on). Read only. Reached from Settings, Skills (the last entry of the Settings drop-down). | Code |
| Settings | Seven groups, below. Its drop-down ends with Skills, a screen of its own. | Options |
| More from Kits | Other plugins. Last in the bar. | Registry |

The tab order in code is Overview, Keywords, Recommendations, Trending, Pages, Backlinks, Clarity, Ads, Server, Check list, Skills, Settings, More from Kits.

## Overview boxes (in order)

Daily jobs (with Run buttons) · Setup step (only while Google Alerts feeds are unset) · Site notes · Priorities · Recommendations · Quick wins · Trending this week · Movers · Brand · AI referrals · AI citations and prompts (imported) · Top referrers · Campaigns (only when events are declared) · Not found (404s) · Index status · Request indexing (10 a day) · Discover and Google News · Clarity · Searches on our site · Content gaps. An empty box says "Nothing here yet".

**Request indexing** lists at most 10 pages that are not indexed, with why, their impressions, and a Requested button on each row. Pages with no inbound internal links come first, then the ones with most impressions. Pressing Requested leaves the page off the list for 14 days, then it is listed again. The list sends nothing to Google; the owner asks Google by hand in Search Console.

## Settings (`?tab=settings&section=…`, no folds)

Seven groups, each a sub-tab:

| Sub-tab | Sections |
|---|---|
| Connections | Connections (one row per service), Other keys (the Context.dev API key is one of them) |
| Schedule | Schedule and run now (each job carries Daily, Weekly or Monthly), Keyword map seed |
| Numbers | Numbers, News (GDELT), Bing searches, Search Console Page indexing |
| Import | Import (one screen), Seeds for keyword tools |
| Reports and counting | Monthly snapshot, Search report by email, Visitor counting, 404 and search log, Record site changes |
| Content types | Content types: which post type plays each role, and the campaign taxonomy. Until a role is saved, the site's default is used. |
| Data | Keeping data, Delete Search Insights data |

**Connections.** Each service is one row with its status. A row that is not connected shows Connect. A connected row shows Test and Manage. Manage opens a menu with Edit credentials, Import key file, Disconnect and, for an added integration only, Remove integration (last, and it asks first). Keys are typed by the owner in the UI or set in `wp-config.php` (a constant wins); they are never shown again.

**Add integration** is three steps: Service (choose from a grid of services), Credentials, and Configure and test. A custom integration (name, URL, key) is a row like any other. The generic REST reader reads any JSON endpoint: pick the path, map the fields, read now or daily. Nothing is coded per service.

Icons appear by themselves: a logo comes from Context.dev when its key is saved under Other keys, else the site's favicon, else a monogram. There is no switch and no Icons block (the owner, 18 Dec 2026: "Context.dev API key to be with other keys and not icons", "remove that icon crap"); the key is a row of Other keys like the rest, and a failed fetch shows its reason and Retry on the integration's own row.

## Where data comes in

1. **Connections** (Site Kit for Google, Rank Math, Clarity, Bing, Ahrefs, Semrush and others). Keys are stored in `insightweb_keys`, tested with Test, never shown.
2. **Add integration.** A custom integration is read by the generic REST reader, as above. A service the plugin does not know yet (cloro.dev, OpenRush, a new SERP API) is added this way. OpenSEO is read from files unless its install exposes an endpoint.
3. **Import a file instead.** A service that is not read automatically offers this on its row. It opens the Import screen with that service preselected. It is the fallback when a key is missing or a call fails.
4. **Import screen** (Settings, Import): file or paste (CSV, TSV, semicolon, JSON, text; PDF text is read in the browser), kind detected from the columns, a preview with new, updated and skipped counts, then Confirm. Two steps: `insightweb_import` holds the rows, `insightweb_import_confirm` writes them.

## Import and ingest functions (49 entries counted on 30 Nov 2026)

Strictly tabular parsers and writers are about 25 of them; the rest are helpers, JSON feeds or seeds. Not recounted for 1.7.0.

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

## Code layout (18 Dec 2026)

The shared layout for all six plugins is `design-system/variations/v2-saas-software/NAMING.md`; the old → new list is `design-system/variations/v2-saas-software/insightweb/RENAMES.md`.

```
insightweb.php, uninstall.php, readme.txt, composer.json
includes/                       logic only
  core/          bootstrap, caps, tabs, migrate, uninstall-backup, cache, health, selfcheck, sources
  settings/      settings
  db/            schema, retention, run-log, links, keyword-rules, keyword-table, keyword-loader, keyword-sync,
                 rec-store
  models/        post-type-roles
  functions/     compute, score, dry-run, content-gaps, recommendations, recommendation-log, rec-view, rec-sources,
                 rec-check, rec-conflicts, rec-labels, rec-patterns, rec-carry, volume, ai-search, request-list,
                 rising, rising-drops, redirects, site-notes
  integrations/  search-console, search-console-types, ga4, bing, bing-crawl, pagespeed, clarity, rank-math,
                 site-kit, alerts, crawl-check, referrer-icons, ai, custom-integrations, integration-drivers,
                 rest-reader, search-data-provider, trends, brightdata, glimpse, serp-drivers, google-sa
  imports/       imports, ai-imports, tool-imports, links-import, openseo-positions
  rest/          routes, dashboard-counts, country
  cron/          cron, snapshot, report-email, rec-daily
  cli/           cli
  (generated by tools/build) insightweb-icons.php, plugin-info.php, more-from-kits.php, registry-updates.php
admin/
  menu.php, header.php, tab-nav.php, assets.php, help-tab.php
  screen.php     the frame: header, tab bar, notices, then the current page
  components.php the shared building blocks (cards, pills, buttons, states, charts, rings, brand chips)
  pages/         overview, keywords, recommendations, rising, pages, links (Backlinks), clarity, server, checklist,
                 skills
  sections/
    overview/    top, jobs, setup, site-notes, priorities, recommendations, quick-wins, rising-week, movers, brand,
                 ai-referrals, ai-citations, referrers, campaigns, not-found, index-status, request-indexing,
                 discover-and-news, clarity, site-search, content-gaps
    server/      crawler-access, bing-crawl
    settings/    connections, keys, icons, schedule, numbers, import, schedule-and-data, content-types
    skills/      own
  widgets/       dashboard, dashboard-cards (the WordPress Dashboard box)
  tables/        class-insightweb-{tab}-table.php, admin-table
  ajax/          overview (one Overview section at a time), settings (admin-post)
public/          visitors, site-search, telemetry-404
```

A page is `insightweb_page_{tab}()`, a section `insightweb_section_{tab}_{section}()`. Hook names, options, tables, REST routes, admin-ajax actions and CSS classes did not change.
