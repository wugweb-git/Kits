# InsightWeb: Pending & Roadmap

## Status, 28 Nov 2026, second batch (1.4.1)

Released from kits-suite with CI green on a3db44c. Tests run: version, held-code and brand checks, more-page and plugin-info tests, the plugin's own suite, `php -l`; screenshots captured in Playground with headless Chrome. Not run on a live WordPress.

- Unreleased, 28 Nov 2026: site content out of the plugin (campaign events, skipped GA4 days, GA4 notes through filters; site layer holds Animal Writes values). Not run on a live WordPress. Done, 28 Nov 2026 (unreleased): the path-based defaults in psi.php, crawlcheck.php, score.php, compute.php and the Rising market are filters with neutral defaults; Animal Writes' values are in `sites/animalwrites/insightweb/search-paths.php`. Not run on a live WordPress. The external Rising worker (`sourceweb-workers`) must read `market` from the lists payload before it stops using its own country.
- Done: Plugins-screen row (Version | By | View details | Getting Started | Documentation) and the View details modal (Description, Installation, FAQ, Changelog, Screenshots, Reviews) from readme.txt and assets/screenshot-N.png; screenshots and captions; .pot regenerated; UX audit fixes 01, 07, 08, 09, 10 that touch this plugin; More from Kits registered after the plugin's own menu with a redirect to Kits Core's page when Core is active.
- Fixed, Unreleased (28 Nov 2026): the jobs headline (one function, `insightweb_health_verdict()`) and the import tile beside figures (`insightweb_import_tile_text()`), both tested in `tests/run.php`. Not run on a live WordPress.
- Open, whole suite: official Plugin Check on a live WordPress (deferred by the owner); WordPress.org submission (when everything is done; Claude confirms each product first); staging then live deploy; UX findings listed in docs/ux-audit-2026-11-28.md; screen reader, Safari and real phones.

## Built 28 Nov 2026 (1.3.0)

- Country on the Dashboard (item 53), built as a stored dimension because Site Kit has no country filter. Tests cover the code, names and stored rows. Not run with Site Kit and a real Search Console property: whether Search Console answers `date` + `country` through Site Kit's `dimensions` argument is read from Site Kit's source, not seen. If the first daily run stores nothing under metric `c`, the Country choice stays hidden.
- Unreleased: pages and searches are split by country too (metrics `cp` and `cq`, schema version 4); see the Unreleased changelog. Not run with Site Kit and a real property: whether Search Console answers `date` + `country` + `page` and `date` + `country` + `query` through Site Kit's `dimensions` is read from Site Kit's source, not seen. Site Kit returns at most 5,000 rows per request and takes no `startRow`, so only the 500 most-shown rows a day of each are kept, and a country's lists need not add up to its totals. Searches are kept only when they already have a keyword record. If the first daily run stores no `cp` or `cq` rows, the lists stay empty with their message.

## Built 28 Nov 2026 (1.2.2)

- Favicon host check with two filters (`tests/favicon-hosts-test.php`). Not run on a live WordPress.

## Verified status, 27 Nov 2026 (this section overrides any 'done' or 'resolved' mark below)

Checked line by line against the code on 27 Nov 2026.

- DEAD (held, not loaded): 404 and internal-search logging and `insightweb_keyword_movers()`; the earlier 'done' marks are wrong. No UI or REST route reaches them.
- Not tested: 'Tiles and MiniCharts safe when tables are empty' (no test covers empty tables); 1.1.3 cleanup; 1.1.4 native screens.
- 1.2.1 (27 Nov 2026): content-type slugs are gone from the plugin (roles through `insightweb_post_type_roles`, fed by the site layer). The path-based page class still names `/library/`, `/directory/` paths, and `aw_si_*` aliases stay for Kits Core, RankWeb and DirectoryWeb.
- 1.2.0 (27 Nov 2026): the links seed, the visitor-counting carry-over, the brand regex and the Rising/species word lists are out of the plugin (the site layer is `sites/animalwrites/insightweb/`). Still open for neutral behaviour: the scoring ladder (`score.php`), the crawl check (`crawlcheck.php`), the indexing request order (`gsc-types.php`), the PageSpeed sample (`psi.php`) and the keyword spike SQL (`rising.php`) name the `aw_news`, `aw_legal`, `aw_campaign`, `aw_opportunity` and `aw_listing` post types; they are inert on a site without those types but are not yet configurable. `insightweb_keys_copy()` still reads the old shared Kits vault option. `CHANGELOG`/`readme` history and `languages/insightweb.pot` (stale) still mention the earlier names. The overview boxes retry is manual (a 'Try again' button).
- The 'Tabs: 10 flat tabs' and '404 surfacing: unverified' notes are outdated.

## Active Scope & Responsibilities
The analytics, telemetry, and search metrics plugin owns:
- Minimalist admin dashboard with inline SVG MiniCharts (zero external JS chart dependencies).
- Privacy-first engagement telemetry (no cookies, no PII stored).
- Search query and impression tracking.
- Daily aggregation crons with zero write-locks on front-end views.

---

## Built & Operational (22 Nov 2026)

1. **Dashboard Tile & Telemetry Core**:
   - ✅ Verified dashboard tiles and SVG MiniCharts render safely when analytics tables are empty without fatal errors.
   - ✅ Monthly rankings CSV export (`insightweb_si_snapshot_csv`) and markdown keyword map download (`snapshot.php`).
   - ✅ Kits settings transfer export integration (`insightweb_kits_export`).

---

## Open Tasks & Enhancements (Resolved 26 Nov 2026)

1. **Search Insights Integration**:
   - ✅ Added rising queries and declining keywords aggregation (`includes/search-insights/telemetry-404.php`: `insightweb_keyword_movers()`).
   - ✅ Added privacy-first 404 tracking and internal search query logging (`insightweb_record_404()`, `insightweb_record_internal_search()`, `template_redirect` hook, `/insightweb/v1/telemetry/404-searches`).

## Carried over from docs/org (26 Nov 2026)

Open items from the retired plan docs, each checked against the code on 26 Nov. The full old text is in git history (kits-suite `9f81e36` and earlier, `docs/org/`).

- Search report by email (items 11, 12, 29; 26 Nov): built, off by default, weekly or monthly to the site administrator with an optional first line for white label (`search-insights/report-email.php`, Settings → Runs and data). Not built: a PDF or a recipient list.
- AdSense is not InsightWeb's (owner, 26 Nov): dropped from this plugin.
- Country filter (53): built in 1.3.0 as a stored dimension (see the 1.3.0 note above). Site Kit's Search Console call has no country filter, so there is none to use; country is stored from a `date` + `country` request. Not seen working with real Site Kit.
- The Step 0 to 9 action plan surface and 404 / internal-search surfacing: unverified.
- Tabs: 10 flat tabs; grouping inside the plugin is allowed (owner, 26 Nov) and proposed in `docs/ux-discovery/2026-11-26-admin-ia-discovery.md`.
- `data/links-2026-11-02.php` holds static seeded links: confirm they are never shown as live data.

## HOLD: 404 and internal search logging (review of 26 Nov 2026, not released)

Code is on kits-suite (`includes/search-insights/telemetry-404.php`, commit 15ee659). It logs every front-end 404 path and every visitor search into two options, unconditionally, with no setting and no readme disclosure. Before release: off by default with a switch; say in readme.txt what is stored (no outbound call, but visitor search terms can hold names or emails and 404 paths can hold tokens); retention by days; purge on uninstall whatever the delete-data switch says; mask email-like terms; fix the 100-row cap, which drops every new path once the log is full; write at most once per interval, not on every hit; show it in the UI (today it is REST only). `insightweb_keyword_movers()` is not called anywhere outside the tests.
