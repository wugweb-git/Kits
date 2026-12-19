# RankWeb changelog

Each version's notes also sit in `readme.txt`. Newest first.

## Unreleased

- Search Console data from what the site already has: InsightWeb, else Rank Math's Analytics (its tables, read only), else Site Kit by Google (its Search Console module, as that module's owner). The editor's "Searches it shows for" panel, the SEO Score's indexed check (Rank Math's URL Inspection) and the keyphrase clash check use it; the panel names the source with its logo, or says what to connect. RankWeb holds no Google key.
- Audit fixes (19 Dec 2026, PR 109):
  - Editor: with Rank Math writing the head, the sidebar and the classic box no longer offer robots, max-snippet, canonical, schema or share fields (they saved and did nothing); a note points to Rank Math's panel. The score counts those fields only when RankWeb writes the head. "Writing hints" (the old client score) is replaced by the six parts and their checks; field help is a "?" tip.
  - A save scores from the saved content; the page as visitors see it is read by a scheduled rescore 10 seconds later, so a save no longer waits up to 30 seconds.
  - An item's own 301 goes only to this site or a host on the redirect manager's list, with `wp_safe_redirect`.
  - Settings and Modules save on `admin_init` and return to the screen; non-administrators see them read-only.
  - Skills screen turned off (filter `rankweb_skills_enabled` turns it back on). One site average for the Dashboard, bar and SEO Score screen. Settings help as "?" tips (`rankweb_help_tip()`). Image settings have a Media Library picker; the default share image and the listings kept indexed have fields. Two settings nothing in Kits read are removed (`RANKWEB_SEO_BREAKDOWN`, `RANKWEB_SEO_TERM_TITLES`).
  - readme: module switches are on the Modules screen; the delete-data tick box is described; the SEO Score is listed.
  - Modules: each row shows its last check, next scheduled run and where it is set up (from `rankweb_module_cards()`); the settings link uses `&tab=`.
  - SEO Score: a Score all pages button scores every published page in the background, five per batch, with progress kept page by page; opening the screen moves a stalled run on.

- SEO Score screen (19 Dec 2026): a new tab, RankWeb → SEO Score, shows the site's score as a ring, the six parts (weight, site average and pages with data, each explaining what it checks on hover or keyboard focus), the 10 lowest pages with their weakest part, and every page with its score, coverage, each part (its checks and coverage as a tooltip) and the not-indexed flag. It reads only the stored scores, in one query kept an hour and dropped when a score is stored. The ring and the tooltip are InsightWeb's (`rankweb_ring()`, `rankweb_why()`, CSS in `extras/rankweb.admin.css`). The ring in the navigation bar now opens the screen; the Dashboard has an SEO Score row and Skills an SEO Score entry. Test: `tests/seo-score-screen-test.php`. Not seen in a browser yet.
- SEO Score reads pages as visitors see them (19 Dec 2026, from comparing it with Rank Math's on both sites): (1) the body is the published page's <main> for a Page built at run time (front page, hubs, patterns, shortcodes) and the rendered types, as Rank Math's analysis in RankWeb already reads it, else the item's blocks rendered; the stored text was read raw, so the wugweb.com home page (a pattern) counted 0 words and lost length, readability, images and keyword-in-body; (2) the schema type falls back to Rank Math's (the item's `rank_math_schema_<Type>` meta, else Rank Math's default for the post type), so pages whose schema Rank Math prints no longer score 0 on structured data and on SEO-C5's schema check.
- Review fixes (19 Dec 2026): the SEO Score looks for the Accessibility Checker table once a request instead of once per item (a rescore of 129 items asked 129 times); the AI-log check stops at the first row instead of counting them all; the sidebar's "Governance %d / 100" carries a translator note.
- The admin stylesheet's cache-busting version is raised (`-ui11`): the nav-bar breakpoints and ring spacing changed the CSS without it, so a browser kept the old file after an update.
- Review fix (18 Dec 2026): the SEO Score ring in the navigation bar no longer carries its own left margin; the bar's flex gap already spaces it, so it takes 52 px (as the breakpoints assume), not 64 px.
- Review fixes (18 Dec 2026): the navigation bar switches to the Menu button at 1038 px (menu open) and 914 px (menu folded), 52 px higher than before, so the SEO Score ring does not push the tabs off the bar; a native redirect rule with status 451 keeps 451 for the SEO Score gate (an error, not "removed").
- RankWeb navigation bar: the site's SEO Score as a ring with the number in the middle, at the right end of the bar (green from 80, amber 50 to 79, red under 50; an empty ring and a dash when no item is scored yet). It is the average of the scores stored for published items (post meta `_rankweb_seo_score_n`, written when a score is stored), kept an hour and dropped when a score is stored; the hover text and the accessible name give the number and how many items it covers. Items only get a number when they are next saved. Tests: `tests/header-nav-test.php`, `tests/seo-score-glue-test.php`. Not seen in a browser yet.
- SEO Score fixes (18 Dec 2026, from the review of PR 40): (1) the HTTP status is no longer assumed 200: an item's own redirect address gives 301, and a rule of RankWeb's own redirect list gives its code (301/302/307/308) or 410 for gone, so such pages show "Redirects" or "Removed"; with Rank Math's redirections in use the filter `rankweb_seo_score_status` supplies it. (2) SEO-C2 sitemap: with Rank Math active (it builds the sitemap and RankWeb cannot read its exclusions) it is Missing unless the filter `rankweb_seo_score_in_sitemap` says; otherwise published, public, not noindex, no password. (3) The score is stored on `wp_after_insert_post` (priority 100), after RankWeb fills blank titles and descriptions and after the block editor's meta is saved, not on `save_post`. (4) The stored JSON goes through `wp_slash`. (5) The viewport fetch runs from a scheduled event (`rankweb_seo_score_viewport_fetch`), never inside a save; Missing until it has run. (6) `GET rankweb/v1/seo-score/<id>` works the score out without writing it; saving stores it.
- SEO Score (18 Dec 2026, branch `rankweb/seo-score-model`; version not bumped): the six-cohort SEO Score from the Notion page "SEO Score" (approved by the owner 2 Dec 2026, rules of 3 Dec 2026). Pure model `RankWeb_Seo_Score` (`includes/modules/content-analysis/class-rankweb-seo-score.php`; tests `tests/SeoScoreTest.php`, which reproduces every worked example on the page): four check states (a number, Not applicable, Missing), cohort and page coverage, the 60% minimum ("not enough data"), gates (noindex, robots.txt, 4xx/5xx; 301/302 shown as redirects; 410 as removed; a gate input not read gives "not enough data"), SEO-C3 rule weights (10/7/3, maximum 246), Cohort A (approved) and B (for the weight check). Weights are the approved ones; none is tuned.
- Glue `includes/modules/content-analysis/seo-score.php` (tests `tests/seo-score-glue-test.php`, `tests/SeoScoreFactsTest.php`): reads SEO-C1 from the page's own fields and text, the SEO-C2 parts RankWeb knows (structured data type, HTTPS, in the sitemap, the address check), SEO-C4 from the link audit and anchor mix, the SEO-C5 parts it knows (snippet allowed, schema type set). Everything else is Missing, never a fail, until a source supplies it through `rankweb_seo_score_checks` (Core Web Vitals, indexed, images, viewport, citability, the AI log for SEO-C6), `rankweb_seo_score_c3` (Accessibility Checker), `rankweb_seo_score_status` and `rankweb_seo_score_option`. Stored per page as post meta `_rankweb_seo_score` (JSON: status, score, coverage, cohorts, checks, option, weights version, time) and, when there is a number, `_rankweb_score`. Worked out on save; `GET rankweb/v1/seo-score/<id>` returns it (fresh by default).
- The editor sidebar shows the server's SEO Score with its coverage ("72 / 100, coverage 85%", or "Not enough data", "Not indexable", "Redirects", "Removed"). The old live checklist stays as "Writing hints (live)" and no longer writes `_rankweb_score`.
- SEO-C2 Core Web Vitals and indexed now come from what Search Insights (InsightWeb) already stored, read only (InsightWeb unchanged): Chrome's real-user mobile figures from the weekly PageSpeed run (obs rows `psi`, `field-lcp/inp/cls-mobile`, newest per metric) and the URL Inspection index state (`insightweb_si_index_states()`). A figure not stored is Missing, never a fail; all three vitals are needed for the Core Web Vitals check. Filter `rankweb_seo_score_reads` can supply or replace them. Not exercised against a real InsightWeb database.
- SEO-C2 images and HTTPS/mobile are now read. Images: the share of the page's images with width and height set and, from the second on, loading lazily (the first is taken to be above the fold), as WordPress prints them (`wp_filter_content_tags`); no images is Not applicable; the size budget is not read. Viewport: the home page's head, fetched from this site once a day (5 s limit; a failed fetch is Missing and tried again in an hour); filter `rankweb_seo_score_viewport` supplies it instead. Not exercised: a real fetch.
- Post lists: the stored SEO Score shows above the SEO Bar (number and coverage, or the reason: Not enough data, Not indexable, Redirects, Removed). Nothing shows for an item not yet saved with the score on.
- Setting `RANKWEB_SEO_SCORE_COHORT_B` (General, 0): 1 uses Cohort B weights, for the weight check only; Cohort A, the approved one, is the default. The filter `rankweb_seo_score_option` still overrides.
- SEO Bar: the address length is counted in characters, not bytes (the 3 Dec 2026 rule).
- Not exercised: nothing here has run inside WordPress (no local WordPress; stubs only), and the sidebar was not opened in a browser.

## 2.7.0 (30 Nov 2026)

- Module `site-checks` (`includes/modules/site-checks/`, switchable, Settings → Indexing). Pure class `RankWeb_Site_Checks` (tests: `tests/SiteChecksTest.php`): address variants and verdicts, `off_form()`, `robots_allows()`, the IndexNow body.
- Canonical address check: HEAD with `redirection => 0`, up to three hops by hand; weekly job `rankweb_host_check` and `admin_post_rankweb_host_check`; result in option `rankweb_host_check`. Rows under "Search files and page head".
- Crawler access rows: robots.txt as served (the file, or WordPress's filtered output) for Googlebot, Bingbot and `RankWeb_Site_Tags::KNOWN_AI`; `RANKWEB_BLOCK_CRAWLERS` blocks marked as chosen; InsightWeb's `insightweb_si_crawl_last( INSIGHTWEB_SI_CRAWL_IN )` when present.
- IndexNow: `RANKWEB_INDEXNOW` (0), key in `rankweb_indexnow_key`, served at `/<key>.txt`; queue `rankweb_indexnow_queue`, one-off `rankweb_indexnow_send` two minutes after a publish or update; last answer in `rankweb_indexnow_last`. Not exercised: a real ping.
- Link audit flag `host`. Schema field `RANKWEB_SAME_AS`, merged into `rankweb_publisher_profiles()`.
- Uninstall and deactivation clear the new jobs and options.
- Text files at the site root (30 Nov 2026, later): `RANKWEB_TEXT_FILES` (field type `files`, empty), module `site-tags`. Each file starts with a line `=== name.txt`; served on `init` as text/plain with nosniff. Names at the root or in `.well-known/`, ending in .txt; robots.txt, llms.txt and llms-full.txt refused; up to 20 files of 64 KB. Pure class `RankWeb_Text_Files` (tests: `tests/TextFilesTest.php`).
- Trackers wait for the page to answer (30 Nov 2026, later): `RANKWEB_YIELD_TRACKERS` (0), module `speed`. `assets/public/rankweb-yield.js`, printed first in the head (`wp_head` priority 0) for signed-out visitors: calls to `dataLayer.push`, `uetq.push`, `fbq`, `_fbq` and `ttq.track`/`ttq.page` made during a click, tap or key press run after the next frame; others run at once; `pagehide` and a hidden page run what waits. Tests: `node tests/yield.test.js`. Not checked: a real GTM or GA4 container in a browser.
- One navigation bar under the admin bar, as InsightWeb's (18 Dec 2026, no version change). `rankweb_screen_bar()` (`admin/tab-nav.php`) prints it on `in_admin_header` at priority 10000, after the legacy-strip discard (0 to 9999), so WordPress's notices print below it. Dark, full width (bleeds out of `#wpcontent`'s 20 px / 10 px left padding), the wordmark `rank` (gray-0) + `web` (gray-400) to the Dashboard, then Dashboard, Insights, Modules, FAQ, Tools, Settings, Skills (after a rule) and More from Kits (lighter). Tools is a drop-down of `rankweb_ui_tool_screens()` (it replaces the tools row under the tabs); Settings is a drop-down of `rankweb_settings_nav()`'s sections. Parents are buttons with `aria-expanded`/`aria-controls`; Enter or Space opens, Escape closes and returns focus, arrows and Home/End move, an outside click or focus leaving closes (`assets/admin/rankweb-nav.js`, handle `rankweb-nav`). Without a script Tools links to its first tool and Settings to Settings. A Menu button replaces the row at 986 px and below (menu open) and 862 px and below (menu folded): the row needs 812 px, measured. The groups become an accordion in the Menu; the bar is sticky at 600 px and below. Settings now comes before Skills in `rankweb_ui_tabs()`. Every address, page slug and tab key is unchanged.
- Each screen's h1 is its tab name (`rankweb_screen_header()`); the meta line (modules on, last count, version) moved to one quiet footer line (`rankweb_screen_footer_html()`). A screen's own sub-navigation (`$extra`, e.g. the Settings groups) stays under the title. Styles through `tools/build/vanilla-css/extras/rankweb.admin.css` (raw values held in tokens). Tests: `tests/header-nav-test.php`.
- Auto links no longer land in labels and chips (18 Dec 2026, no version change). `RankWeb_Linker` (`includes/modules/internal-links/class-rankweb-linker.php`) also skips `label` and `legend`, any element with a `data-rankweb-skip` attribute, and any element with one of the classes in `RankWeb_Linker::SKIP_CLASSES` (`stat-label`, `team-role`, `is-style-chip`, `tag`, `chip`), which the filter `rankweb_linker_skip_classes` can change. Classes match as whole tokens (`chip` skips `class="chip big"`, not `chipboard`); everything inside a skipped element is skipped. Tests: `tests/LinkerTest.php`. Not checked on test.wugweb.com.
- CSS optimiser keeps the first rule after a comment (18 Dec 2026, no version change). `RankWeb_Html_Rules::prune_css()` read a rule's selector with the comments before it still attached, so a stylesheet opening with `/* comment */` lost its first rule (a comma in the comment cut the output mid-comment). Comments are now taken out of the selector before it is split (text in quotes, such as `content:"/*"` or a quoted `url(data:…)`, is untouched), a comment before `@media`/`@supports`/`@layer` no longer hides the block from pruning, and a rule whose selector cannot be read (brackets that do not pair, an empty item, a comment or string left open) is kept unchanged instead of dropped. Tests: `tests/css-comment-prune-test.php` (runs `rankweb_pipeline_css()`).
- Trackers wait, Meta pixel fix (18 Dec 2026, no version change): with `RANKWEB_YIELD_TRACKERS` on, `rankweb-yield.js` no longer puts a wrapper in place of `window.fbq` and `window._fbq`. The pixel's base code sets `queue`, `loaded`, `version` and `push` on its own stub and points `_fbq` at it; the wrapper had none of those fields and was a second object, so fbevents.js found no queue on `window.fbq` and every event (PageView, Lead) stayed in the stub's own queue. Now `fbq` and `_fbq` stay the pixel's own function, and only `fbq.callMethod` (put there by fbevents.js) waits during a click, tap or key press, as `dataLayer.push` does. Tests: `node tests/yield-fbq.test.js` (the base code, a fbevents.js-style takeover, consent given and withheld; added to CI), `node tests/yield.test.js`. Not checked: the real pixel in a browser.
- Fixes for the four code bugs found 17 Dec 2026 (18 Dec 2026, no version change). Uninstall with "delete data" on also deletes `rankweb_brand_logos` and `rankweb_conn_rankmath` (both in the backup first), and moves the `/sitemap/` page RankWeb made to the Trash when it still holds only RankWeb's shortcode (a page the owner has written in stays). The Search engines and crawlers settings (verification codes, blocked crawlers, root text files) are on Settings → Indexing; before, they were on no group and had no screen. Settings → Modules has the "Delete this plugin's data when it is deleted" checkbox (off by default; Restore defaults turns it off); before, only the REST route could set it. The side menu entry is "Image SEO", as the tab. Tests in `uninstall-test.php` and `settings-onoff-test.php`, which also checks that every module with settings is on a group.
- Settings rows (18 Dec 2026, no version change): the 26 on/off settings (the fields whose label said "(1 on, 0 off)") are a checkbox labelled On, as the other on/off controls in RankWeb's field rows and InsightWeb's, not a number to type; the labels lose "(1 on, 0 off)". They stay whole numbers under the same names (`'onoff' => true` in `rankweb_seo_modules()`, type `int`): a hidden 0 before each box means an unchecked box saves 0 (a field not posted goes back to its default, so without it a box with default 1 could not be switched off). Other whole-number fields get `min="0" step="1"`. Rows fit the content area at every width: the admin frame and a card never grow past the window, and a field's hint is a block that wraps, no wider than prose (extras `rankweb.admin.css`). Test `tests/settings-onoff-test.php`. Checked on a static page built from the real markup and CSS, not inside WordPress.
- SEO Score, owner decisions S1 to S6 and the missing sources (18 Dec 2026, no version change; weights version `2026-12-18`). S1: a page whose SEO-C2 has no data is "not enough data", whatever its coverage (`RankWeb_Seo_Score::REQUIRED_COHORTS`). S2: "not indexed by Google" stays a SEO-C2 check and is also stored as the flag `not_indexed`, shown beside the score in the editor and the post list. S3: SEO-C1 keyword placement 57 to 35 of 100 (title 18, description 6, keyword early 6, keyword in a subheading 5; length 10, readability 17, freshness 16, share 10). S5: SEO-C6 weighs 0 in both cohort options and is stored and shown as the Governance figure beside the score. S6: Cohort A stays. New readers: SEO-C3 from the Accessibility Checker issues table (rules with open issues, per-rule weights 10 / 7 / 3 / 0; global and per-item ignores pass; a scan older than the item's last change, by the plugin's `_edac_post_checked_js`, is Missing); SEO-C5 AI summary and key takeaways from the post meta keys named in the new settings `RANKWEB_SEO_SCORE_SUMMARY_META` and `RANKWEB_SEO_SCORE_TAKEAWAYS_META`, citability and the AEO check from stored `_rankweb_citability` and `_rankweb_aeo`; SEO-C6 from the AI log (`_sourceweb_ai_log`, `_sourceweb_ai_review`, `_sourceweb_ai_disclosure`, `_sourceweb_ai_overlap`, the author's profile). Anything not read stays Missing. Under Cohort A, SEO-C3 and SEO-C5 weigh 0, so these readers fill the cohort figures but do not move the SEO Score. Tests in `SeoScoreTest.php` and `seo-score-glue-test.php`.

## 2.6.0 (29 Nov 2026)

- Code layout (30 Nov 2026, no version change) follows the WordPress plugin handbook. `includes/core/` (caps, text, modules, uninstall-backup), `includes/settings/`, `includes/models/`, `includes/functions/helpers.php`, `includes/rest/` (routes, dashboard-counts), `includes/cron/health-watchdog.php`, `includes/compat/`, `includes/integrations/` (Rank Math, import columns), and one folder per module under `includes/modules/<module>/` holding its WordPress code and its classes. `admin/` has the global parts at its root (`menu.php`, `header.php`, `tab-nav.php`, `assets.php`, `plugin-links.php`, `help-tab.php`), then `pages/`, `dashboard/`, `settings-ui/`, `views/` and `tables/`. `public/front.php`. Scripts and styles are in `assets/admin/` and `assets/public/`. `src/`, `build/` and `blocks/` stay at the root. Files are named for their role (no plugin prefix; class files keep `class-rankweb-`). The loader in `rankweb.php` maps each module slug to its file. No function, option, hook, table, REST route or module slug changed.
- Licence: GPL-3.0-or-later (`https://www.gnu.org/licenses/gpl-3.0.html`). Copyright (C) 2020-2026, Wugweb | Digital Experience Agency.
- CSS audit: the generated-CSS extras have no undefined tokens, literals, duplicate rules or dead classes. `assets/admin/editor-sidebar.css` replaces 27 hard-coded colours with named tokens on the sidebar root (WordPress admin palette). The score pills now pass contrast: white on green, amber and red was 2.5:1, 2.2:1 and 3.8:1, and is now 6.3:1, 4.8:1 and 6.3:1. The search preview keeps a search result's colours on purpose. The preview title no longer shows a link cursor and underline, because it is not a link.

- One shared admin layout: the same header (name, meta line, one row of icon tabs), shared tokens, icons, buttons, pills, tables, forms, toasts and charts, all left-aligned. The plugin stands alone, with no shared core plugin. The WordPress.org build loads without the update-info file.


- Insights charts: each bar gets one fixed-width slot (`src/chart-layout.js`), so one to three data points draw as normal bars, not slabs; the first and last labels and the table stay.
- Redirects work without Rank Math. RankWeb keeps its own list in `{prefix}rankweb_redirects` (dbDelta, version option `rankweb_redirect_db`: source, match type exact or regex, destination, status 301, 302, 307, 308, 410, 451, hits, last hit, active, created) and serves it at `template_redirect` priority 1 (`includes/modules/redirects/redirect-store.php`, matcher in `includes/modules/redirects/class-rankweb-redirect-engine.php`). With Rank Math's Redirections on, the list stays Rank Math's and nothing here runs (`rankweb_redirect_store()` decides; import, dry run, `.htaccess`, 404 listing and CSV export all go through it).
- Matcher: exact path first (case and trailing slash ignored; a source with a query matches only that query), then at most 200 patterns with `$1` captures; a chain is followed to its end and answered with one redirect (the weakest code); a loop or a chain over four rules gets no redirect; a rule that leads to the request itself is skipped; a stored pattern that matches its own destination is refused; nested-quantifier patterns are refused. Never touches wp-admin, wp-login, wp-json, cron, AJAX, REST, previews, or a non-GET/HEAD request. 410 and 451 print their status. Internal redirects use `wp_safe_redirect`; another host needs to be in Settings → Redirect tools (`RANKWEB_REDIRECT_HOSTS`) or the `rankweb_redirect_allowed_hosts` filter. Hits are one prepared UPDATE; a site with no active rule runs no query on a page view.
- 404 log without Rank Math (`{prefix}rankweb_404_log`): off by default (setting `RANKWEB_404_LOG`), path and count only (no address, user agent, referrer or query string), 1000 rows with the oldest dropped, Purge (confirm), and a redirect can be made from a logged path.
- Redirect tools screen: without Rank Math an editable list (add, edit, delete behind a confirm, switch on or off, search, sort, pages); with Rank Math it says "Using Rank Math's list". New routes `redirects/items[/id][/active]`, `redirects/404/purge`, `redirects/404/redirect`, each behind `rankweb_rest_can( 'manage_options' )` with its own argument checks; the list routes answer 409 while Rank Math's list is in use. Redirects to an item that goes to the trash are switched off in RankWeb's list too, and back on when it is restored.
- Uninstall with "Delete data" drops both tables and the new options (`rankweb_redirect_db`, `rankweb_redirect_active`), after copying them into the backup.
- Tests: `RedirectEngineTest.php` (normalising, exact, regex captures, loops, chains, blocked paths, status codes, allowlist, validation), `redirect-store-test.php` (store against an in-memory wpdb stand-in), route permission and argument tests in `ToolScreensRedirectsTest.php`, uninstall test extended.
- Uninstall takes off RankWeb's scheduled events even when "Delete data" is off (it returned before clearing them).
- robots.txt Sitemap lines (image and video) share one idempotent helper, `RankWeb_Site_Tags::sitemap_line()`; the page-cache `is_dynamic` rule is `RankWeb_Page_Cache::is_dynamic()`. New tests for robots.txt extras, uninstall and the `is_dynamic` exclusion.

## 2.5.4

- The first menu item reads Dashboard, matching the header tab. Checkboxes and radios in labels have a 24px hit area.

## 2.5.1

- The SEO column width on the list screens is added as a registered inline style instead of a raw style tag in the page head (WordPress.org readiness).

## 2.5.0

- A new More from Kits page lists the other Wugweb plugins with their release version and lets an administrator install and activate one (direct build only; nothing is requested until Install is clicked; the download is checked against its SHA-256; not in the WordPress.org build).

## 2.4.1


- The plugin no longer names any content type of one site. It asks for a role (news, library, campaign, opportunity, listing, press) through `includes/models/post-type-roles.php` (`rankweb_type()`, `rankweb_is_type()`, `rankweb_types_with()`, `rankweb_is_singular()`, `rankweb_sql_in_types()`); the site says which type plays which role with the new filter `rankweb_post_type_roles` (default: no roles, so every per-type rule is inactive). The listing role comes from DirectoryWeb's `directoryweb_post_type()` when it is loaded. The per-type rules (title, description, schema, sitemap, robots, breadcrumb) are still written in the plugin and now keyed by role; they were not moved into the site layer.
- Constants that held type lists (`FAQ_SUBJECT_TYPES`, `SEO_KP_EVERGREEN`) are now functions (`rankweb_faq_subject_types()`, `rankweb_seo_kp_evergreen_types()`).
- Test: `tests/post-type-roles-test.php` (role helpers, and no runtime file names the six types). Not rebuilt: `build/` (no `src/` change).

## 2.4.0


- New neutral hooks (all default to nothing): `rankweb_hubs`, `rankweb_wording`, `rankweb_listing_schema_types`, `rankweb_listing_schema_node`, `rankweb_listing_description`, `rankweb_collection_page_nodes`, `rankweb_page_schema_nodes`, `rankweb_filtered_place_title_words`, `rankweb_faq_all_url`, `rankweb_country_code`, `rankweb_currency`, `rankweb_schedule_timezone`. `HUBS` is no longer read by name.
- Removed from Settings → Robots rules: the two switches for the Content-Signal line and the news sitemap line (settings fields 86 to 84). Saved values stay in the option until the Robots tab is saved; the site layer reads them until then.

## 2.3.7

- Wording only in a schema code note; the structured data output is unchanged.

## 2.3.6

- Import columns: a site that keeps SEO values in its own meta keys (a Notion sync, a script) lists its prefixes with the `rankweb_import_prefixes` filter, and the title, description, focus keyword, canonical address, share image and noindex it stores are copied into the SEO plugin's fields when saved. The source keys are never deleted. Does nothing until a site opts in.

## 2.3.5

- The readme changelog entry for 2.2.0 listed fewer Transport sources and gallery types than CHANGELOG.md; CHANGELOG.md is the accurate list (five SEO plugins; 24 gallery types).

## 2.3.4

- robots.txt: the Content-Signal AI line is off by default and is added only when RankWeb prints the page head (no other SEO plugin does) and the new setting (Settings → Robots rules) is on. The news sitemap line follows the same rule with its own setting, and only on sites that have News items; `/news-sitemap.xml` no longer answers on sites without them.
- Redirect tools (classic and Kits screens, import error text, readme): they say that RankWeb has no redirect list of its own and do nothing without Rank Math's Redirections module.
- readme External services: adds the opt-in Google Fonts download (fonts.googleapis.com, fonts.gstatic.com), the YouTube thumbnail host named in video data, and which requests stay on your own site.

## 2.3.3

- Fix: the page cache never stores a cart, checkout or account page, or any page with a form nonce. The sitemap check watches /sitemap_index.xml only when Rank Math is active, so other sites no longer get a false "not answering" notice.

## 2.3.2

- The "Upgrade to Premium" link is gone from the Plugins screen.
- The sitemap check watches the Directory sitemap only when a Directory exists, so other sites no longer get a false "not answering" notice.

## 2.3.0

- The WordPress dashboard box is a row of tiles: each number links to its screen and a count to act on says Needs attention (words and icon, not colour alone).
- Transport also reads SEOPress and The SEO Framework; robots choices are in the classic editor too.
- Per-item share title and description.
- A title separator and prefix setting, and SEO fields on the user profile for the author page.
- A primary category per post, used for the address and the breadcrumbs.
- WooCommerce cart, checkout and account pages stay out of search.
- Gallery types Product with variants and Loyalty program.
- Transport also copies category, tag and author fields.
- Page speed options: delay scripts, shrink and prune CSS, local Google Fonts, WebP serving and conversion, and a page cache. Each is off until switched on.

## 2.2.0

- Per-item robots in the editor sidebar: nofollow, noarchive, nosnippet and max-snippet next to noindex, printed through one robots tag. A setting turns them off. The classic editor has the same choices in a "Search engines (RankWeb)" box.
- Primary category: choose which of a post's categories is the main one; it sets the address (%category%) and the breadcrumbs.
- A title separator and a text before every title (when RankWeb prints the head), and SEO fields on the user profile for the author page (search title, description, noindex).
- Social and feeds: the twitter:site tag from the site's X handle, and an "appeared first on" line in feed items. Both off until set.
- SEO fields on the category and tag screens: a search title, a search description and noindex, printed when RankWeb prints the head. Rank Math's term fields are read when RankWeb's are empty.
- Per-item share title and description (Open Graph and Twitter), beside the canonical address, 301 redirect and share image address, in the editor sidebar and the classic box.
- Archive rules (without Rank Math): keep WooCommerce cart, checkout and account pages (on by default; does nothing without WooCommerce), author archives, date archives, page 2 and later of lists, attachment pages and empty category or tag archives out of search. All off until set.
- Page speed, heavier options (all off until set): delay chosen scripts until the visitor interacts, shrink the site's CSS and drop rules the page does not use, serve Google Fonts from this site (downloads the font files once from Google), serve WebP copies of images, a page cache for signed-out visitors with a Clear page cache button in the admin bar, and RankWeb → Convert to WebP to make copies of the media library (originals untouched).
- Page speed (Core Web Vitals): defer chosen scripts, Google Fonts shown at once (display=swap), and WebP for new JPEG and PNG uploads. No outside service.
- Transport also copies category and tag fields and author fields (title, description, noindex).
- Transport (RankWeb → Transport): copy SEO title, description, focus keyword and robots settings from Yoast SEO, Rank Math, All in One SEO, SEOPress or The SEO Framework. A dry run is the default, a filled field is never overwritten, and a title still made of the other plugin's variables is skipped.
- The SEO Bar on the category, tag and user list screens.
- An image sitemap (`/image-sitemap.xml`) when Rank Math is absent, listed in robots.txt. Rank Math's own sitemap already lists images.
- SEO Bar on the post lists: a colour-coded bar with icons and a spoken summary for title, description, focus keyword, noindex and address.
- Structured data box for Google gallery types: Recipe, Product, Local business, Event, Job posting, Course, Fact check, Profile page, Software app, Book, Movie, Review, Dataset, Question and answer page, Discussion forum post, Education Q&A, Employer rating, Math solver, Vacation rental, Image licence, Paywalled content, Carousel, Product with variants and Loyalty program; Product also takes shipping and returns. Required properties are checked and an incomplete type prints nothing.
- Search engines and crawlers: verification tags for Google, Bing, Yandex and Pinterest, and crawlers kept out of the whole site in robots.txt.
- A WordPress dashboard box showing gaps (titles, descriptions, focus keywords, schema).
- Works without Rank Math: meta description, Open Graph and Twitter tags, structured data for posts and pages, noindex, and sitemap exclusion of noindex pages.
- The block editor sidebar now changes what is printed: meta description, noindex and a schema type RankWeb can write (Article, BlogPosting, NewsArticle, WebPage).
- Another SEO plugin (Yoast SEO, SEOPress, All in One SEO) is detected and RankWeb leaves the page head to it.
- Fixed: the site tagline was copied into the description of every short post.

## 2.1.0

- Internal links: link audit (orphans, click depth, broken links, redirects, nofollow, canonical elsewhere, too many links), anchor-type mix with per-target warnings and keyword rotation, and silos (virtual and circle modes).
- Video SEO: YouTube and Vimeo detection, VideoObject schema from oEmbed, and a video sitemap.
- Custom schema: a per-item JSON-LD box (checked on save), Speakable, about and mentions, import JSON-LD from a URL, and a Rich Results Test link.
- Bulk work: a SEO column, list filters, Quick Edit and Bulk Edit, and a SEO CSV export and import; image find-and-replace and fill missing captions.
- Redirect tools: redirect CSV export and import, a 404-log export, and an Apache .htaccess block.
- Agent tools: RankWeb abilities on the WordPress Abilities API for the MCP adapter; reads by default, writes opt-in.
- A password-protected item is set to noindex.
- Module on/off switches on the dashboard.

## 2.0.0

- FAQ, canonicals, breadcrumbs, content analysis, focus keywords, the content panel, and the internal-links auto-linker.
