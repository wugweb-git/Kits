# InsightWeb: Pending & Roadmap

## Status, 31 Dec 2026 (1.8.0 — `main` @ `bb9ee3f2`, Plugin Check `7/7` GREEN)

> **Notion note:** Canonical project record: [InsightWeb in Notion](https://app.notion.com/417bb710b9ab81c68977dbeaaa579a48). PR #132 is merged (`ca654425`). Routine deployment target remains **`test.wugweb.com` only**; production (`wugweb.com`) and tenant sites are untouched unless separately authorised. Latest commits include WP core React externalization (`bb9ee3f2` — bundle `281.89 kB` → `137.93 kB`, `42.33 kB` gz, clears all 3 `inlined_react*` errors), 19 `I18n` fixes (`7d248e0e`), 13 Plugin Check phpcs/wp_parse_url/wp_strip_all_tags/esc_like fixes (`a2e91dbb`), `body.pw-ui` Radix token scoping & `aria-describedby`/Escape tooltip (`ede00876`), `insightweb-ia.md` v1.8.0 sync (`2f9f609c`), `IW-13`/`IW-35` field-mapping fixes + contract tests (`202ff268`), Clarity 3h minimum exponential backoff (`3622ba31`), `bing-crawl.php` guard & synced `24px` help-tip offset (`4ca46f00`), active filter pill / `forced-colors` / `.iw-rx-drawer` reduced-motion / mobile toolbar (`0888b823`), `.iw-rx-count-pill--active` (`957a607f`), unified `errors.php` handler (`7ad4f8de`), `ahrefs_backlinks_diff` & 4 daily crons cleanup (`d9702824`), `insightweb_state()` fallbacks (`6059b33e`), `24px` help-tip & 10-screen `help-tab.php` (`e4c57194`), and `IW-21` Meta organic cron/CLI/Ads UI (`a4db0056`). **Verified on `bb9ee3f2`:** `Plugin Check` (`52938117088`) **`success` (7/7 plugins, 0 InsightWeb errors)**, `Product pages and registry` (`52938109541`) **`success`**, `Kits Suite CI/CD` (`52938109543`) `pending` (prior `202ff268` and `3622ba31` both **`success`**). `test.wugweb.com` fully synced (298 runtime files, cache flushed, `insightweb 1.8.0 active`).

### Remaining Pending Items (Active Queue — 31 Dec 2026)

#### A. Code / Expansion Follow-ups (Not Yet Built)
- **`IW-13` Ahrefs backlinks:** field mapping fixed (`202ff268`); remaining: pagination beyond 100 rows and recurring snapshot schedule.
- **`IW-35` SE Ranking keywords:** field mapping fixed (`202ff268`); remaining: wire into `seranking.php` weekly cron (currently reads subscription quota/domain overview only).
- **Expansion HTTP fetchers** (normalizer/storage layers exist only in `expansion-readers.php`): `IW-02` GA4 ecommerce, `IW-04` AdSense breakdown, `IW-14` Semrush expanded, `IW-22` Pinterest breakdown, `IW-23` OpenAI Ads conversion write/read-back, `IW-32/33/34` campaign/ad-group/ad entities, `IW-36` Hotjar aggregates, `IW-37` Amplitude export.
- **Dedicated UI tables for stored-only expansion options:** `insightweb_ahrefs_backlinks*`, `insightweb_seranking_keywords`, `insightweb_semrush_expanded`, `insightweb_adsense_breakdown`, `insightweb_pinterest_breakdown`, `insightweb_ads_entities`, `insightweb_hotjar_aggregate`, `insightweb_amplitude_export`.
- **Confirm dialog & command palette QA (`14.5.12`):** end-to-end browser test of focus return, submitter preservation, and route filtering on authenticated staging.

#### B. Owner Decisions & Credentials / Account Access
- **Bug 26:** decide whether an external crawler worker is required and approve scope before provisioning.
- **Product / release decisions:** whether to rename the multi-provider `Clarity` tab, Connections functional grouping, cutting a `1.8.0` GitHub release tag, and Draft **PR #10** (`agent/brand-os-evidence-audit`, deferred).
- **Unapproved (do not implement):** Section `14.5.10` 8-destination IA proposal.
- **Credentials / setup needed on staging:**
  - `INSIGHTWEB_META_PAGE_TOKEN` + `INSIGHTWEB_META_PAGE_ID` (`IW-21` live read-back)
  - `Meta` paid Ads (`ads_read` / pixel ID)
  - `Ahrefs` (prior `401`), `Semrush` (prior `400`), `OpenRush` (prior `401`)
  - `Pinterest` (expired token), `SE Ranking` (API key)
  - `Google Ads` & `Microsoft Ads` (developer tokens, customer IDs, OAuth)
  - `OpenAI Ads` (read-scoped token; current conversion key is write-only)
  - `OpenAI` billing (`INSIGHTWEB_OPENAI_ADMIN_KEY`)
  - `Supermetrics` (plan/key/data-source/account IDs)
  - `Amplitude` (`INSIGHTWEB_AMPLITUDE_SECRET_KEY` + project/region)
  - `Bing Webmaster` (add & verify `test.wugweb.com`)
  - `Clarity` (recheck token status post-25 Dec reset)
  - `Site Kit` Google reauthentication, `AdSense` property ownership, `FluentSMTP`, `Google Alerts` feed setup
  - `AI service` credit and `Scrapingdog` credits

#### C. Live-Data / Staging Acceptance Gates (`INSUFFICIENT DATA` on `test.wugweb.com`)
- **Approved plans:** `B5` (AI search 7d: `ga4/ai = 0`, `ai_cite = 0`), `B8` (real conflicts 8/10: `0` rows), `B9` (`gsc/p = 4` months vs `18` site-wide), `B10` (device × page samples), `B11` (real SA property + branded rows), `B12` (`9/30` checked issues), `O9` (real pre-action baseline + day-7/day-21 persisted outcomes).
- **Bug acceptances:** `Bug 3` (daily recheck of decided keywords), `Bug 14` (staging MySQL material-change reopen), `Bug 25` (Bing crawl on eligible property), `Bug 28` (Paid Ads per-provider live validation).
- **Feature acceptances:** `14.5.1` GA4 key events (`0` rows), `14.5.2` Rank Math inspector (scored / `0` / missing), `14.5.4` AI spend provider coverage & model telemetry rows, `IW-21` Meta organic live read-back, `AI obs UI`, `PSI 90d history UI`, `Keyword Rank` floor `55` calibration, `GSC` country/page dimensions, `Bing + GA4` directory join, `Weekly SMTP` report delivery.
- **Browser / visual QA:** authenticated staging interaction pass, mobile table scrolling, 200%/400% zoom, and full keyboard/screen-reader sweep.

### Evidence-Backed Open-Item Register (1.8.0 Audit)

| Area / Item | Status | Evidence / Code / Blocker |
|---|---|---|
| **Keyword Rank scoring model & store** | **DONE** | Implemented on `main` (`kr_*` columns, DB v10, `INSIGHTWEB_SI_SCORE_FLOOR`, cohort & coverage columns, brand-term exclusion, drop-out record). |
| **Recommendation Engine (rule set 4)** | **DONE** | Implemented (`rec-daily.php`, `rec-patterns.php`, `recommendations.php`), including `decay` (REC-C9), brand-term exclusion, and per-run source window checks. |
| **Section 14.5.2 — Rank Math SEO Score recommendation signal** | **DONE** | Wired into `insightweb_rec_feeds()` (`09ae21c3`) with `'target'`-key fix (`c11d099a`). Live on `test.wugweb.com`: `feeds_rm_total: 206`, `feeds_rm_available: 6` scored (missing vs numeric `0` preserved). |
| **Canonical links for duplicate detection** | **DONE** | Approved and implemented (`recommendations.php`, `rec-patterns.php` read `canonical` & `redirect_to` evidence). |
| **GA4 ingestion & optional slices** | **DONE** | `includes/integrations/ga4.php` + cached `device`, `country`, and `engagement` slices surfaced on `admin/pages/pages.php`. |
| **Google Trends 12-hour cadence + on-action refresh** | **DONE** | Updated to `twicedaily` (`12 * HOUR_IN_SECONDS`) in `trends.php` & `rising.php` with auto-rescheduling and `insightweb_si_trends_refresh_now()`. |
| **WP-CLI commands (readers, integrations, Trends, export)** | **DONE** | `includes/cli/cli.php`: `wp insightweb fetch` supports `trends`, `ads`, `amplitude`, `seranking` (+ 9 existing); added `integrations` and `export --format=json|csv`. |
| **JSON export (server + UI)** | **DONE** | Pure helpers `insightweb_table_json()` / `insightweb_table_json_name()` in `table-export.php`, tested by `tests/table-export-json-test.php`, plus **JSON** button in Radix UI `TableToolbar`. |
| **Radix UI progressive-enhancement layer** | **DONE** | `src/radix/` → `assets/admin/insightweb-radix.{js,css}`: live filter, column picker, density toggle, CSV & JSON export, sticky headers, tooltips, `AlertDialog` confirms, `⌘K` palette. |
| **Content types (`public => true`) & `insightweb_role_defs`** | **DONE** | `content-types.php` excludes internal types (`acf-taxonomy`); `post-type-roles.php` exposes `insightweb_role_defs` filter. |
| **Skills tab disabled-fallback notice** | **DONE** | `admin/screen.php` renders an inline info notice for unavailable/disabled `?tab=` slugs (incl. `tab=skills`). |
| **Pinterest saves / pin clicks / outbound clicks** | **DONE** | `includes/integrations/pinterest.php` parses `impressions`, `outbound_clicks`, `pin_clicks`, and `saves` (`user_accounts:read`). |
| **Meta Ads, Pinterest Ads, Supermetrics daily ingest** | **IMPLEMENTED — VALIDATION PENDING** | `ads-ingest.php` cron + `insightweb_ads_default_fetcher()` wired and `admin/pages/ads.php` displays spend/CTR/CPC/ROAS. Live rows pending valid provider tokens (`Pinterest` expired; `Supermetrics` requires API plan key). |
| **Google Ads (v22) & Microsoft Ads spend ingest** | **OWNER ACTION REQUIRED** | Connectors, dual-mode Site Kit `ads` fallback, and Google Ads v22 Keyword Planner exist. Daily spend fetcher requires approved developer tokens / customer IDs. |
| **OpenAI Ads spend & conversion reporting** | **OWNER ACTION REQUIRED** | Reporting connector exists; current key is write-only event key (`401` on Ads read — requires OpenAI Ads API Bearer token). |
| **SE Ranking scheduled weekly ingest** | **IMPLEMENTED — VALIDATION PENDING** | `includes/integrations/seranking.php` weekly cron wired and unscheduled on uninstall; requires active SE Ranking API key for live data validation. |
| **Amplitude Secret Key read-back** | **IMPLEMENTED — VALIDATION PENDING** | `amplitude.php` cron wired; `INSIGHTWEB_AMPLITUDE_API_KEY` synced to `wugweb.com`, `INSIGHTWEB_AMPLITUDE_SECRET_KEY` needed for server-side read-back. |
| **Hotjar tag, OAuth helper & 6 browser-tag events** | **IMPLEMENTED** | `insightweb_hotjar_key_test()` validates numeric Site ID format locally (no HTTP request). Consent-gated browser tag emits 6 `hj('event', ...)` calls (`phone_clicked`, `email_clicked`, `whatsapp_clicked`, `cta_clicked`, `outbound_link_clicked`, `form_submitted`); these are browser-tag events, not server-side analytics ingestion (`hotjar-tag-test.php`). |
| **Bing Webmaster extra health readers** | **DONE** | `GetCrawlStats`, `GetCrawlIssues`, `GetFeeds`, `GetUrlSubmissionQuota` surfaced (1h cache) on `admin/sections/server/bing-crawl.php`. |
| **OpenRouter (`ai`) live validation** | **DONE** | Live completion verified on `test.wugweb.com`: `HTTP 200`, `2487ms`, model `openai/gpt-6.2-sol`, reply `"OK"` (`16` tokens, `$0.000072`). Live `/api/v1/credits` billing also verified (`USD 0.148807` actual, `insightweb_ai_spend_daily` cron). |
| **Clarity UTC quota handling & `numOfDays=3`** | **DONE** | `gmdate('Y-m-d')` tracking, `hit_429` short-circuit, 28d site totals + Behavior & AI Visibility deep links on `tab=clarity`. |
| **Weekly `insightweb_report_cron` email** | **IMPLEMENTED — VALIDATION PENDING** | Enabled weekly on `test.wugweb.com` & `wugweb.com` (next execution/delivery not re-verified in this audit); SMTP delivery confirmation remains pending. |
| **Multisite activation / cleanup passes** | **DONE** | Network-safe setup and batched uninstall cleanup (`site-cleanup.php`, verified by CI multisite Playground suites). |
| **O9 5-signal deterministic model & Phase 3b helpers** | **DONE** | Owner approved 5-signal model (`2774bdd8`) replacing rejected `hub/article/listing` `3/2/1` weights (`index-queue-test.php` **12/12**); Phase 3b verdict (`a7d240b0`) + `day_7`/`day_21` schedule, 200-page cap, sitemap helpers (`6f69b0dc`). |
| **Bug 27 Trending/Rising market selector UI** | **DONE** | Non-autoloaded `insightweb_rising_market`, sanitizer, Market card, and isolated-`eval` guard (`4b6c6460`, `34602742`; `rising-market-ui-test.php` **6/6**, `neutral-defaults-test.php` **all ok**). |
| **B12 (`30/0.8/1.2`), Bug 12 carry-over, Bug 20 AdSense panel** | **DONE** | Confirmed by owner (`7fb1936d`): `rec-track-test.php` **25/25**, `bug-intended-carry-test.php` **16/16**, read-only AdSense (Site Kit) table on `admin/pages/ads.php` (`adsense-read-test.php` **17/17**). |
| **Section 14.5.1 — GA4 key events by landing page** | **IMPLEMENTED — ACCEPTANCE PENDING** | `c0de71e0` + `09ae21c3`: GA4 reader requests `eventName` & `landingPage`, stores event-level rows, and `insightweb_rec_feeds()` exposes `ga4_key_events` (`total` + per-event-name `events` map). Live `test.wugweb.com` currently has `0` rows (`src='ga4' AND metric='key_event'`). |
| **Section 14.5.3 — Canonical URL evidence for duplicate groups** | **DONE** | `c0de71e0` (`section-14-5-evidence-test.php` **14/14**): read-only canonical collector is wired into duplicate evidence; canonical and redirect evidence are consumed without changing page SEO settings. |
| **B10 device click curve & B11 `brandedClassification` storage** | **DONE** | `6f69b0dc` (`b10-b11-o9-helpers-test.php` **11/11**): `insightweb_si_ctr_curve_by_device()`, non-autoloaded `insightweb_gsc_branded` store/get + `schema.php` cleanup. |
| **Clean UI window labels & AJAX 7/28/90 range swap** | **DONE** | `d929681a`, `a84f1b73`, `2a038d43` cleaned Overview/Ads/Clarity/Pages/Recommendations/table labels; AJAX `insightweb_overview_top` range/metric swap with no-JS link fallback. |
| **Section 14.4.1 — Opportunity Intelligence correlation** | **DONE** | `38cadf3c` (`includes/functions/opportunity-intel.php`, `section-14-approved-wave-test.php`): pure `insightweb_opportunity_correlate()` covering all 5 mismatch types without duplicating P1/P2 rules. |
| **Section 14.5.4 — Metered AI spend (separate from Ads)** | **DONE** | `38cadf3c` + `44c442c9` (`includes/integrations/ai-spend.php`, `admin/pages/ads.php`): 4-provider billing inventory, currency isolation, live OpenRouter `/api/v1/credits` fetcher (`USD 0.148807` actual, `complete`, `insightweb_ai_spend_daily` cron verified on `test.wugweb.com` & `wugweb.com`); OpenAI billing awaits `INSIGHTWEB_OPENAI_ADMIN_KEY`. |
| **Section 14.5.5 — Meta organic Page clicks per linked page** | **IMPLEMENTED — LIVE READ-BACK PENDING** | `38cadf3c`, `ff337354`, `a4db0056`, `6059b33e` (`includes/integrations/meta-organic.php`, `cli.php`, `admin/pages/ads.php`): canonical same-host URL matching, `organic` scope separate from paid Ads, aggregate-only rows never split, Graph API v21 fetcher (preferring `link`/`attachments.data[0].unshimmed_url`/`url` over FB `permalink_url`), `insightweb_meta_organic_daily` cron, `wp insightweb fetch meta-organic [--dry]`, and read-only Ads tab table with `insightweb_state()` disconnected/empty fallbacks. Live rows await `INSIGHTWEB_META_PAGE_TOKEN` + `INSIGHTWEB_META_PAGE_ID`. |
| **Section 14.5.6 — Interactive method-switcher UI** | **DONE** | `38cadf3c` (`connection-actions.php` + `admin/sections/settings/connections.php`): `admin_post_insightweb_conn_method` + non-autoloaded `insightweb_conn_method_prefs` + live Connections table built on `insightweb_conn_methods()`. |
| **Section 14.5.8 — Rank Math optional threshold helper** | **DONE** | `38cadf3c` (`includes/functions/rec-sources.php`): `insightweb_rec_rankmath_score_flag( ?int $score, ?int $threshold = null )` returns `missing` / `unconfigured` / `below` / `meets` (never alters ranking silently). This helper does not close the separate 14.5.2 recommendation-signal integration. |
| **Section 14.5.7 — Keywords page redesign** | **DONE** | `179fac2d`, `e46098e3`, `cda5f88f`, `ff337354`: Screen Options default hidden columns, `Apply filters`, grouped bulk actions (`Priority:` / `Tracking:` / `Recommendation:` / `Data:`), explicit inline `Evidence` button, and Radix right-side slide-over drawer. |
| **Section 9.30 code coverage (`IW-01`, `IW-03`, `IW-05`, `IW-06`, `IW-07`, `IW-14`)** | **DONE** | `b42b7bca`, `13cbdf51`, `dee2ff9b` (`section-9-30-coverage-test.php` **11/11**, `section-9-30-batch2-test.php` **18/18**): GSC `device`/`searchAppearance` wired into daily run, PSI opportunities wired & persisted (`insightweb_psi_opps`), PSI read-only summed count helper (`insightweb_si_psi_summed_counts()`), Rank Math 10 read-only checks, Clarity capability matrix/events/deep links, Bing 90d crawl history & AI perf storage, and Semrush market/device Connections UI. |
| **Bug 13 — staging/production storage isolation** | **DONE** | Verified live: same DB (`u544169507_MyXfO`), separate table prefixes (`test.wugweb.com` = `wp_`, `wugweb.com` = `wwl_`). |
| **B9 — history depth diagnostic** | **IMPLEMENTED — DATA PENDING** | Site-wide `metric='total'` = `18` distinct months (`2025-07-01..2026-12-28`, `83` rows); qualifying page-level `metric='p'` = `4` distinct months (`2026-09-01..2026-12-28`, `739` rows). |
| **Recommendation `rising` freshness & UI polish** | **DONE** | `556612d3` fixed `rising` falsely marked `late` when `rising_trends_rss` was fresh (live `state: "ok", fresh: true`); `5c6cc3fb`, `2628497c`, `4d8be8c2`, `9a6e1fa9` fixed tooltip `Element` crash, sticky header overlap, duplicate toolbars, Material 3 tonal system, Radix Evidence drawer, `6px` `Recommendations` chips, and clean `Backlinks` summary tables. |
| **PR #10 (`agent/brand-os-evidence-audit`)** | **DEFERRED** | Build fixed (`a5c34c44`, CI **green**); kept as **Draft** until owner approves merge. |
| ~~Manual Safari / VoiceOver / NVDA / real-device QA~~ | **REMOVED FROM ACTIVE SCOPE** | Static audit evidence is recorded above. Do not carry this as an open Section 14 blocker. |
| **Failing provider keys (`PSI`, `Ahrefs`, `Semrush`, `OpenRush`, `Pinterest`)** | **OWNER ACTION REQUIRED** | Provider-side 400/401/expired credentials; rotate or replace in Connections. Also rotate the previously pasted OpenSEO key when convenient. |

### Register Summary Counts (1.8.0)

~~The earlier aggregate counts are retired.~~ They were calculated against a stale snapshot and are not an acceptance measure. Use the individual evidence-backed rows above and the canonical Section 14 registers in Notion. Do not infer completion from aggregate counts.


---

## Historical Record — Status, 24 Dec 2026

- **Sites & Repo:** `main` and `kits-suite` synced. `test.wugweb.com` & `wugweb.com` deployed up to `9b735ea7` (InsightWeb `1.7.0`) and `3aae21ed` (RankWeb `2.7.0`); `2add2961`+ held for owner's deploy go-ahead.
- **Merged & Completed on `main`:**
  - **CI & tests:** `abspath-guard-test.php` (`rec-track.php`), `wording-b-test.php` (`rec-check.php`), `context-dev-key-test.php`, `custom-integrations-ui-test.php`, `missing-sites-test.php`, `brand-default-icon-wp-test.php`, `hotjar-wp-test.php`, `connections-save-wp-test.php`, `key-row-polish-wp-test.php`, and `gen-vanilla-css.py` template sync (`36/36`). `204/204` plain tests and `58/58` WP Playground suites green.
  - **Connections & adaptors:**
    - `OpenSEO`: MCP API key auth (`oseo_…` on `https://app.openseo.so/mcp`, `106` tools live), key marked `secret`, generalized `$tool` parameter for site audits / keyword research / backlinks / competitors / AI visibility.
    - `Google Ads`: bumped from sunset `v18` → `v22`, dual-mode Site Kit `ads` module + key fallback (`sitekit:ads` CSS guide rule added).
    - `Microsoft Ads` (`microsoft-ads`): built-in connection + developer token/customer ID keys + dedicated **`Ads`** tab (`admin/pages/ads.php`) unifying `Google Ads`, `Microsoft Ads`, `Meta`, `Pinterest`, `OpenAI Ads`, and `Supermetrics`.
    - `SE Ranking` (`seranking`) & `Supermetrics` (`supermetrics`): built-in connections with live HTTP test endpoints and SVG icons.
    - `Hotjar`: local numeric Site ID format check (no HTTP request in `insightweb_hotjar_key_test()`), OAuth 2.0 `client_id`/`client_secret` helper (`api.hotjar.io/v1/oauth/token`), 6 consent-gated browser-tag `hj('event', ...)` calls (not server-side ingestion).
    - `Clarity`: UTC quota tracking (`gmdate`), `hit_429` short-circuit, `numOfDays=3`, site-wide 28-day summary + Behavior tags summary + Brand Agent / AI Visibility deep links on `tab=clarity`.
    - `Bing Webmaster`: added `GetCrawlStats`, `GetCrawlIssues`, `GetFeeds`, `GetUrlSubmissionQuota`, `GetPageQueryStats`, and `GetKeywordStats` helpers.
    - `GA4`: added optional `device`, `country`, and `engagement` report slices (`engagementRate`, `bounceRate`, `userEngagementDuration`, `newVsReturning`).
    - `Google Trends RSS` (3 editable URLs), `OpenRouter` (`ai`), `Context.dev`, `Amplitude` (CDN `200` on test).
  - **RankWeb:** merged `rankweb/guided-tour`, added `General` / `Schema` / `Social` / `Advanced` `TabPanel` tabs in Block Editor sidebar, moved all 6 classic metaboxes to `'side'` context.
  - **Repo hygiene:** removed 7 stale worktrees, deleted 12 finished/superseded local branches, `0` open GitHub issues.
- **Remaining open / manual / next phases:**
  - **Deploy pending:** `2add2961` + latest `clarity.php` deep links (waiting for owner's deploy go-ahead).
  - **External keys & accounts:** `Clarity` shared token resets `2026-12-25 00:00 UTC`; `Ahrefs` (`401`), `Semrush` (`400`), `OpenRush` (`401`), `Pinterest` (expired), `PSI` key placeholder (`Site Kit` handles PSI), `OpenAI Conversion` (write-only), `Amplitude` key not yet copied to `wugweb.com`.
  - **Open PR:** PR #10 (`agent/brand-os-evidence-audit`, Jul 2026) — decide rebase or close.
  - **Future reader crons:** scheduled campaign ingestion into `Ads` tab, scheduled `SE Ranking` reader into `Keywords` / `Links`, `Amplitude` Secret Key read-back.
  - **Manual QA:** signed-in `768px` / `375px` tablet & phone pass, Safari, screen reader, `WP-Cron` report email check.

## Status, 18 Dec 2026

- Sites: test.wugweb.com and wugweb.com run InsightWeb 1.7.0 from main `1e7c34ca` (one build, 227 files), copied over SSH after a backup on each site (`docs/operations/installs.md`, 18 Dec, `1e7c34ca`). staging.animalwrites.in was not copied and stays on main `048570c3`.
- Merged to main since 11 Dec 2026 (from `git log origin/main -- plugins/insightweb`, grouped):
  - Admin bar: Search, Site Health and Settings drop-downs, opening on hover with a mouse (`14c39b4e`, `c95eb311`). The bar is on main, not on a branch.
  - Recommendations: a zero expected click rate is Missing, not a benchmark (F11, `9bb1d66d`); branded terms are left out of the ranked list, REC-C1 and REC-C3 (F8, `b42f1fea`).
  - Docs and changelog: the Unreleased lines for the 18 Dec work (`20ff1ffa`, `0b8141c8`); the drop-down bar note (`5787ddb7`); CI runs the new InsightWeb tests (`b451f945`).
  - Settings: Connections shows Test and Manage per row, with a Manage menu. Add integration is three steps. Schedule gives a reason for each job. Settings says which sources failed or are late (`e6186c69`, `25939760`, `f5a89aa8`, `c4ec46a9`, `b6a57d69`).
  - Add integration: a tile without its own icon takes a connected favicon; the guidance column fills for every service (`25357c82`, `ea0fb581`).
  - Recommendations, rule set 2: a real-conflict rule for two pages that share one query's clicks (`7adefe28`); a duplicate is Fix first only when confirmed, otherwise Investigate (`251132c1`); a material change reopens a rejected item, and the daily summary counts it (`95c3582a`, `7642ac1d`); the daily run reads the decision columns of a decided keyword (`0d45f3f3`); the view links are one pill group (`3ecf1ec1`).
  - Not-indexed pages: a queue in value order, and a Requested button on the Request indexing list (`4a9729f6`, `dbe2fc9a`).
  - Pages: an AI search section, with AI referrals, citations and crawler visits per page (`68d3b4fe`, `cc6c296a`, `00874dd0`).
  - Layout: one navigation bar under the admin bar, with the tabs on one row from 1431 px and a Menu button below that. Tables keep every column and scroll inside their own box at 768 and 375 px (`a4fd8b05`, `6ec0fcbc`, `5afbdca1`, `10aabc2f`, `e3e18de4`).
  - Plugin Check follow-up: escaping, translator comments, direct-access guards and the readme (`3c84fd79`, `fc4ae3d5`, `286514a1`, `6b4ba976`, `49bd4355`).
  - Smaller items: row checkboxes and the AI table have accessible names (`15b2d156`, `224011dd`); crawler access reads the inside and outside checks together (`f6c39897`); the SVG logo cleaner rebuilds from an allow-list (`8e22ce14`); the term click curve leaves out brand terms (`64e2df0d`); deactivation clears only the scheduled events (`e83ac05d`); multisite set-up and clean-up per site (`efeb45aa`); SQLite fixes on the Keywords, Rising, Server and link screens.
  - Keyword Rank steps 1 to 6 on main: the pure model core (`abb00754`); one volume rule for gaps and scores (`de309e28`); input states, availability and the unrounded position (`1a71f1b7`); the scoring switch, so the score row calls the model (`3534ab37`); the score store with the `kr_*` columns (`2999a087`); one eligibility rule, F3 (`bcc4aa5f`, `749ee2ca`; PR 75, merged 18 Dec).
  - Sourcing keywords is back as a sub-tab of Keywords (`54b5ee24`); its rows are SourceWeb's report only (`e170721f`, `4c68a5fe`); bulk Export selected (CSV) (`fe7625ce`).
  - Standard tables: every plain data table and every Overview box is the standard list table (`92378ba7`, `1b1cf5bb`; PR 72, `1e7c34ca`).
  - Google Alerts takes more feeds: a third key feed, and feeds added on Settings → Connections (`c3abe1e7`; PR 77).
- Built and held, not on main:
  - Keyword Rank steps 7 to 10 (brand terms leave the lists, the drop-out record, the cohort and coverage columns, the floor comment): on `iw-research/kr-g7` to `iw-research/kr-g10` (heads `289eea5e`, `d4832173`, `c3e67442`, `615d6e3e`). One branch, to go once the owner says so.
  - Uninstall: the Alerts feed list is kept aside during the backup, and the per-user screen settings are deleted with the data (`iw-research/uninstall-fixes-2`, tip `c8596aa8`, based on `0f43958b`).
  - B12 (confidence from track record) is on `iw-research/b12`. It waits for the owner to confirm 30, 0.8 and 1.2 before merge.
  - B9 (content decay, REC-C5) is being reworked to its plan on `iw-dev/b9`. It is not ready to merge.
- Closed by the owner:
  - F10 is not a plugin rule. It was a note to the spec writer, and it is met on main. Not a gap.
  - Duplicates: the spec and main agree, so nothing is left to change.
- Checked: `combined-ui-validation/REPORT.md` in the side-session notes folder covers origin/main `b448a3b7` (not `efeb45aa`): 19 pages at 1440, 1280, 1024, 768 and 375 px (95 cells), keyboard runs, scripts off, 200% and 400% zoom in CSS pixels, console and network. No defects found. The test pass for test.wugweb.com is `test-pass-checklist.md` in the same folder, written 18 Dec; it has not been run against the site.
- Not checked: phone and tablet widths on the real site; signed-in browser checks of the new screens; screen readers; real browser zoom; data beyond the seed.
- Open:
  - Keyword Rank: steps 1 to 6 are on main, including the scoring switch. Steps 7 to 10 are on the branches above. The gaps are in `keyword-rank-gap-report.md` in the side-session notes folder.
  - Recommendations: the gaps against the REC Engine spec are in `rec-spec-gap-report.md` (same folder). No code until the owner decides each item.
  - The Bing account does not include test.wugweb.com.
  - The Clarity export has one later try: a failed run (a timed-out call, a refusal) books one retry 3 hours later, once a day (`includes/integrations/clarity.php`; owner, 31 Oct 2026; proved by `tests/clarity-retry-wp-test.php`). A single call that times out inside a run is not repeated inside that run.

## Status, 1 Dec 2026: Content types, Recommendations tab, own numbers option, on four sites

- On staging.animalwrites.in, test.wugweb.com, musiclinkd.com and ikanhealth.in: build `0821760`, backups first, carry-over run on musiclinkd and ikan, debug.log growth 0 on every site. Details: `docs/operations/installs.md`.
- New: Settings → Content types. The owner picks each role from what WordPress has registered; the site's default is offered first and used until saved.
- New: the Recommendations tab, with Open, Done, Checked and Rejected views, a 28-day check and a track record. The Overview shows the top five.
- Campaigns: every post type the campaign taxonomy is on counts as campaign content; pages when the site has none.
- The seven numbers live only in `insightweb_numbers`; InsightWeb no longer writes RankWeb's `rankweb_seo_settings`. No site had numbers stored, so nothing moved.
- WordPress rules for working with other plugins: `docs/architecture/README.md` ("How plugins work together") and decision 19. Checked in CI by `tests/cross-plugin-rule-test.php`.
- Open:
  - The new screens are not yet checked in a signed-in browser.
  - The Notion notes for Content types go with the taxonomy session.
  - The staging server cron waits for the owner's yes.
  - The schema check of InsightWeb's own output is not done.
  - The open count stops at 200.

## Unreleased, 30 Nov 2026: Google Trends read by the site

- New `includes/integrations/trends.php`: two connections on Settings → Connections, both off until Connect is pressed. **Google Trends RSS** (no key; trending searches for the site's country, daily, Rising source `trends_rss`). **SerpApi** (key `INSIGHTWEB_SERPAPI_KEY`; Trends interest monthly as Trends T, rising related searches weekly; about 30 searches a month). Both store through `insightweb_si_rising_receive()`, like the worker.
- Checked: `tests/trends-test.php` (19 checks), the other InsightWeb tests, Plugin Check 0/0. The parser was checked against the real feed (geo=IN). Not run: a real SerpApi key, the daily event on a live site, the Connections rows on screen.
- Added the same day: **Bright Data** (`includes/integrations/brightdata.php`; keys `INSIGHTWEB_BRIGHTDATA_KEY` and `INSIGHTWEB_BRIGHTDATA_ZONE`; Trends interest and rising related searches, asked only when SerpApi has not answered) and **Glimpse** (`includes/integrations/glimpse.php`; key `INSIGHTWEB_GLIMPSE_KEY`; monthly search volume as obs `glimpse`/`volume`, read by the score and the Keywords table beside KP). Both off until Connect is pressed. `tests/trends-test.php` now 29 checks.
- Unverified until real keys run: Bright Data's docs say only "Trending now" is supported and show one keyword per request, so the explore address with several keywords may not answer (then nothing is stored and the run log says so). Glimpse's docs show no answer, so the reader accepts several shapes.
- Done 1 Dec 2026: Skills entries for the four readers, the weekly rank checks and the service icons (`admin/pages/skills.php`).

## Status, 30 Nov 2026: on staging.animalwrites.in

- On staging.animalwrites.in since 30 Nov 2026 (build `4a7b5ef`, owner's go): screens drawn over SSH with no PHP errors; not seen in a browser. Not on production. Details: `docs/operations/installs.md`.

## Status, 30 Nov 2026 (1.6.0, on test.wugweb.com)

On main and kits-suite and on test.wugweb.com (active); not on any production site (`docs/operations/installs.md`). Skills tab now has the SKILL.md download and "Add a skill" (0ac2173). Service account, one form per page address with a merge job, AI citation and prompt panel imports, striking distance 4 to 20 as a setting, too-few-impressions and low click-rate marks, site notes. Checks: plain-PHP tests and `tests/run.php`, validators, standalone matrix (6 of 6), Plugin Check 0 errors, 0 warnings.

- Not exercised: the service account against a real Google project (the owner creates it, adds its email to Search Console and as Viewer in GA4, then runs Test); real Bing AI Performance and Search Console Generative AI export files through Import; the path merge job on real stored rows.
- Proposed next (not agreed): phase 1 of cross-signal opportunities as a few fixed rules that add items to the existing Recommendations, each with its evidence and "may" wording.

## Status, 30 Nov 2026 (1.5.0, test.wugweb.com)

Pushed on main and kits-suite. Deployed to test.wugweb.com over SSH; the screens listed under "Seen" were opened in a browser there. The screen map is in `docs/product/insightweb-ia.md`.

- Done and seen live: Overview restored (17 boxes, each loads on its own with three tries, then a Retry button; the Retry button itself not forced); Settings in six tabs with no folds; each service's key field inside its own Connections row; no fatal error or notice on Overview, Keywords, Rising, Pages, Backlinks, Clarity, Server, Check list, Skills and the six Settings tabs. Data migration has run on the test site's MySQL: new tables hold at least what the old ones did (keywords 251 against 222, pages 132 against 132).
- Checks: version, held-code and brand validators, the plain-PHP tests and `tests/run.php`, Plugin Check on the WordPress.org build (0 errors, 0 warnings; static checks only).
- Files and folders reorganised on 30 Nov 2026 (code layout in `docs/product/insightweb-ia.md`): the standard layout (`includes/{core,settings,db,models,functions,integrations,imports,rest,cron,cli}`, `admin/{pages,dashboard,settings-ui,views,tables,ajax}`, `public/`, `assets/admin/`); files named for their role without the plugin prefix (class files keep `class-insightweb-`); the menu, header, tab bar, assets and the Overview box loader moved out of the main page into `admin/menu.php`, `header.php`, `tab-nav.php`, `assets.php` and `admin/ajax/`. No function, option, table, hook or REST name changed (two functions added: `insightweb_si_header_html()`, `insightweb_si_tab_nav_html()`). Checked after the move: `php -l`, the plugin's tests, version, held-code and brand validators, `gen-vanilla-css.py --check`, the standalone boot test (6 of 6), Plugin Check (0 errors, 0 warnings). Not yet done: deploy to test.wugweb.com and a walk of every tab there.
- Licence GPL-3.0-or-later and the new copyright line (30 Nov 2026), InsightWeb only; the other seven products still say GPLv2.
- CSS audit, 30 Nov 2026 (see CHANGELOG): dead, duplicate and undefined-token rules fixed in the extras file; table body cells are now tighter. Not looked at on screen. Left open: list tables keep a 44rem minimum width inside their scroll wrapper (likely part of the Keywords width problem); the collapsing search box hides typed text until clicked; the plugin's own tables, forms and cards could use WordPress's own admin classes (`widefat striped`, `form-table`, `.card`, `.postbox`) and drop about a third of the custom rules.
- Fixed 30 Nov 2026: `python3 tools/build/gen-vanilla-css.py --check` failed for `assets/admin.css` and `assets/js/insightweb-ui.js` (both generated, both edited by hand). The CSS now lives in `tools/build/vanilla-css/extras/insightweb.admin.css` and the saved-row scroll and Overview box loader in `assets/admin/insightweb-screen.js`; the check passes. Also fixed the same day: `array_is_list()` (PHP 8.1) crashed imports on PHP 8.0.
- Pending, layout and responsive (moved here on purpose, to be done next):
  - The Keywords table (and Pages, Rising) is wider than the screen at 1440px; the wrapper scrolls but the right-hand columns are cut off. A first try (full page width, 6px cell padding, visible scroll bar) made Keywords fit at 1315px; it was reverted at the owner's request. Redo it, or shorten the headers and drop the stacked Set P1/P2/P3 buttons.
  - Nothing has been looked at on tablet (768px) or phone (375px): tab bar, Connections rows with the key field, filter bar, tables, Settings tabs.
  - The one Apply (bulk action together with filters), the Schedule labels and the Score bar were not exercised by clicking.
- Integrations, 1 Dec 2026 (test.wugweb.com): readers are set and run live for Cloro, OpenSERP (asks again on a partial page), Scrapingdog, Treg (Litescrape, then Crawl4AI, then DataForSEO), OpenSEO; Context.dev fetches icons; Site Kit reads Search Console, GA4 and PageSpeed. Waiting on keys from the owner: OpenRush (saved key refused, 401), Bing Webmaster (refused, NotAuthorized), Supermetrics and Amplitude (adapters not built until keys exist). The AI adapter has never run with a real provider.
- Done 1 Dec 2026, tidy: Rising pastes and the Check list textarea go through insightweb_si_import_decode(); Trends figures have one write path (insightweb_si_rising_obs_one); OpenSEO positions have one check (insightweb_position_check); both uploads use insightweb_si_upload_read().
- The "retry is manual" line further down is out of date: the boxes retry by themselves now.

## Status, 29 Nov 2026 (late): shared UI, staging

- Admin UI: one shared layout across the six plugins (header with name, meta line and one row of icon tabs; shared tokens, Lucide icons, buttons, pills, tables, forms, toasts, charts; everything left-aligned). Committed on kits-suite (`2643b6e` to `7c00994`, `59318e7`).
- Checks run: plugin tests, `php -l`, `gen-vanilla-css.py --check`, vanilla-css validator, held-code and brand checks; Plugin Check on a local WordPress at `7c00994`: 0 errors, 0 warnings (not re-run after `59318e7`).
- `59318e7`: the WordPress.org-style build leaves out `plugin-info.php`; PlanWeb, MailWeb and SourceWeb required it unguarded and fataled on load (a 500 on the first staging deploy of PlanWeb). Now guarded with `file_exists()`. WordPress.org-style builds of the three load on the local site.
- Staging (staging.animalwrites.in), 29 Nov 2026: the staging session reports all six deployed (DirectoryWeb needed a second attempt after a 500 and a rollback). Seen by screenshot in the owner's Chrome: the main screen of each plugin shows the new header and a single tab row (no second row). Not seen: every sub-tab, 663px width, dark mode.
- Not run anywhere: WP-Cron and real mail delivery, Safari, screen reader, real phones, live Search Console / GA4 / Site Kit data. Not installed on production; nothing sent to WordPress.org.
- Open: SourceWeb still calls `insightweb_si_lang()` and passes the removed language argument; the site-layer test `search-paths-test.php` still uses a Hindi context.

## Status, 29 Nov 2026 (1.4.4)

- Standalone and neutral: no shared core plugin, no shell, no tenant layer; stored names are `insightweb_*` with no migration from old names; the shell React code is deleted and every screen is a native server-rendered screen with one shared admin layout (`assets/admin.css`).
- Checks run on the local site (SQLite, WordPress 7.1.5): the plugin's own tests, held-code and brand validators, Plugin Check (0 errors) before the last stylesheet and nav edits; screens opened in a browser at 1200px. Not run: Plugin Check after those last edits, 663px width, real Search Console, GA4 or Site Kit data.
- Installed on musiclinkd.com on 29 Nov 2026 (see `docs/operations/installs.md`). Not installed on iKAN. Nothing pushed, released or sent to WordPress.org.
- Unreleased, 29 Nov 2026: the Animal keyword role (bit 32, left unused) and all Hindi/Hinglish handling are deleted, with the empty species list and the India district lookup; no migration, no compatibility layer. SourceWeb (outside this change) still calls `insightweb_si_lang()` in `includes/lifecycle/retire-model.php` and passes a language to `insightweb_kw_roles_check()` and a second argument to `insightweb_kw_rows()`; the site-layer test `sites/animalwrites/insightweb/tests/search-paths-test.php` compares `insightweb_si_decide()` with a Hindi context. Both need their own change. Not run on a live WordPress with data.
- Older sections below are history and still name the earlier layout; they do not describe the current code.

## Status, 28 Nov 2026, second batch (1.4.1)

Released from kits-suite with CI green on a3db44c. Tests run: version, held-code and brand checks, more-page and plugin-info tests, the plugin's own suite, `php -l`; screenshots captured in Playground with headless Chrome. Not run on a live WordPress.

- Unreleased, 28 Nov 2026: site content out of the plugin (campaign events, skipped GA4 days, GA4 notes through filters). Not run on a live WordPress. Done, 28 Nov 2026 (unreleased): the path-based defaults in psi.php, crawlcheck.php, score.php, compute.php and the Rising market are filters with neutral defaults; a site supplies its own values through those filters. Not run on a live WordPress. The external Rising worker (`sourceweb-workers`) must read `market` from the lists payload before it stops using its own country.
- Done: Plugins-screen row (Version | By | View details | Getting Started | Documentation) and the View details modal (Description, Installation, FAQ, Changelog, Screenshots, Reviews) from readme.txt and assets/screenshot-N.png; screenshots and captions; .pot regenerated; UX audit fixes 01, 07, 08, 09, 10 that touch this plugin; More from Kits registered after the plugin's own menu.
- Fixed, Unreleased (28 Nov 2026): the jobs headline (one function, `insightweb_health_verdict()`) and the import tile beside figures (`insightweb_import_tile_text()`), both tested in `tests/run.php`. Not run on a live WordPress.
- Open, whole suite: official Plugin Check on a live WordPress (deferred by the owner); WordPress.org submission (when everything is done; Claude confirms each product first); staging then live deploy; UX findings listed in docs/product/ux-audit-2026-11-28.md; screen reader, Safari and real phones.

## Built 28 Nov 2026 (1.3.0)

- Country on the Dashboard (item 53), built as a stored dimension because Site Kit has no country filter. Tests cover the code, names and stored rows. Not run with Site Kit and a real Search Console property: whether Search Console answers `date` + `country` through Site Kit's `dimensions` argument is read from Site Kit's source, not seen. If the first daily run stores nothing under metric `c`, the Country choice stays hidden.
- Unreleased: pages and searches are split by country too (metrics `cp` and `cq`, schema version 4); see the Unreleased changelog. Not run with Site Kit and a real property: whether Search Console answers `date` + `country` + `page` and `date` + `country` + `query` through Site Kit's `dimensions` is read from Site Kit's source, not seen. Site Kit returns at most 5,000 rows per request and takes no `startRow`, so only the 500 most-shown rows a day of each are kept, and a country's lists need not add up to its totals. Searches are kept only when they already have a keyword record. If the first daily run stores no `cp` or `cq` rows, the lists stay empty with their message.

## Built 28 Nov 2026 (1.2.2)

- Favicon host check with two filters (`tests/favicon-hosts-test.php`). Not run on a live WordPress.

## Verified status, 27 Nov 2026 (this section overrides any 'done' or 'resolved' mark below)

Checked line by line against the code on 27 Nov 2026.

- DEAD (held, not loaded): 404 and internal-search logging and `insightweb_keyword_movers()`; the earlier 'done' marks are wrong. No UI or REST route reaches them.
- Not tested: 'Tiles and MiniCharts safe when tables are empty' (no test covers empty tables); 1.1.3 cleanup; 1.1.4 native screens.
- 1.2.1 (27 Nov 2026): content-type slugs are gone from the plugin (roles through `insightweb_post_type_roles`, fed by the site layer). The path-based page class still names `/library/`, `/directory/` paths, and `insightweb_*` aliases stay for sibling plugins.
- 1.2.0 (27 Nov 2026): the links seed, the visitor-counting carry-over, the brand regex and the Rising word lists are out of the plugin (a site supplies them through filters). Still open for neutral behaviour: the scoring ladder (`score.php`), the crawl check (`crawlcheck.php`), the indexing request order (`gsc-types.php`), the PageSpeed sample (`psi.php`) and the keyword spike SQL (`rising.php`) named one site's post types; that is superseded by `insightweb_post_type_roles`. `insightweb_keys_copy()` still reads an older shared vault option. `CHANGELOG`/`readme` history and `languages/insightweb.pot` (stale) still mention the earlier names. The overview boxes retry is manual (a 'Try again' button).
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

## 404 and search log (released behind a switch, 28 Nov 2026)

Code: `includes/search-insights/telemetry-404.php`, loaded. Done from the review of 26 Nov: off by default with a switch (Settings → 404 and search log), what is stored is in readme.txt, 90-day retention, purged on uninstall whatever the delete-data switch says, email-like and token-like words hidden, the oldest entry leaves when 100 are held (a new path always gets in), writes at most once per five minutes, shown on Settings as a table of ten rows with an empty state. Not proven locally: a real front-end 404 reaching `template_redirect` (the local test site answers 200 for every address); hits were recorded through the same function instead. `insightweb_keyword_movers()` is still not called anywhere outside the tests.
