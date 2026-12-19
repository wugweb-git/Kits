# RankWeb: Pending & Roadmap

## Note, 18 Dec 2026: SEO Score, what is built and what is open (branch `rankweb/seo-score-model`)

- Built: the approved model and the SEO-C1 to SEO-C6 inputs RankWeb can read itself (see CHANGELOG, Unreleased). Weights, the 60% minimum and Cohort A are exactly as approved; nothing is tuned.
- Core Web Vitals and indexed are read from Search Insights when it has stored them (mobile field data; pages it has not checked stay Missing). SEO-C2 images (size and lazy loading; the size budget is not read) and the viewport tag (home page head, cached a day) are read natively. Missing until a source supplies it (so coverage is lower than it will be): SEO-C5 citability, AI summary, key takeaways and the AEO check, all of SEO-C6 (AI log), and SEO-C3 (Accessibility Checker). InsightWeb or another plugin supplies them through the filters named in `seo-score.php`; none is wired yet.
- Readings of the page to confirm with the owner: (1) a page with no focus keyword fails the title, description, keyword-in-body, subheading and URL checks (the page says a field that was read and is empty is a fail); (2) the 1200 x 630 share image counts when it is at least that size; (3) "short paragraphs" means every paragraph is 120 words or fewer (Rank Math's test); (4) the canonical check uses the site-wide address check, the worst answer winning, and an address nobody uses is ignored; (5) SEO-C4 "external links handled right" is "not every link is external", because RankWeb cannot know which links are paid or user-made; (6) a draft has no HTTP status read, so it shows "not enough data".
- Audit findings that stay open decisions for the owner (Notion, Audit 18 Dec 2026, S1 to S6): per-cohort coverage minimum, "not indexed" as a gate, keyword placement share, pass limits per 100 pages, SEO-C6 framing, Cohort A or B. The 60% minimum never stops a page under Cohort A (SEO-C1 alone is 67%).
- Not done: the weight check run (needs scores stored per run, which `_rankweb_seo_score` now makes possible). Done since: a post-list score cell; setting `RANKWEB_SEO_SCORE_COHORT_B`.
- Decided 18 Dec 2026 (owner) and built: S1 SEO-C2 required, S2 not-indexed flag, S3 keyword placement 35 of 100, S5 SEO-C6 as Governance, S6 Cohort A. S4 (weight check limits per 100 pages) is a rule for the weight check run, which is still not built.
- Sources still without data on test.wugweb.com and wugweb.com (18 Dec 2026, read only): the Accessibility Checker plugin is not installed (SEO-C3 Missing); no item has an AI log (SEO-C6 and the Governance figure Missing); citability and AEO results are not stored by any run yet; no takeaways field. The AI summary has data where the site names its field in `RANKWEB_SEO_SCORE_SUMMARY_META`.

## Fixed 18 Dec 2026 (branch `rankweb/linker-skip`). Note, 3 Dec 2026: auto links land inside labels and chips (found on test.wugweb.com; moved here 11 Dec from the retired standalone `rankweb` repo)

- Fixed 18 Dec 2026: the linker also skips `label`, `legend`, `data-rankweb-skip` and the classes of `RankWeb_Linker::SKIP_CLASSES` (filter `rankweb_linker_skip_classes`), matched as whole tokens, with everything inside. Tests in `tests/LinkerTest.php`. Not yet checked on test.wugweb.com (the About hero lede needs `data-rankweb-skip` or a skip class in the theme).
- Flaw: `includes/modules/internal-links/class-rankweb-linker.php` line 28, `SKIP` lists tag names only (h1 to h6, a, code, pre, script, style, button, figcaption, textarea, svg, noscript, template, select, option).
- Seen on test (3 Dec): `a.rankweb-auto-link` inside `p.stat-label`, `p.team-role`, `p.is-style-chip` and the About hero lede. A link inside a stat label, a team role or a chip is a small tap target with no clear purpose.
- Fix idea: also skip by class (`stat-label`, `team-role`, `is-style-chip`, `tag`, `chip`) and by a `data-rankweb-skip` attribute, plus `label` and `legend`.

## Note, 3 Dec 2026: the CSS optimiser drops the first rule of a stylesheet that starts with a comment (moved here 11 Dec from the retired standalone `rankweb` repo). Fixed 18 Dec 2026

- Fixed 18 Dec 2026 (branch `rankweb/css-comment-fix`): the cause was in `RankWeb_Html_Rules::prune_css()` (`includes/modules/speed/class-rankweb-html-rules.php`), which split and matched a rule's selector with the leading comment still in it. Comments are now stripped before splitting, and a selector that cannot be read keeps its rule unchanged. Test: `tests/css-comment-prune-test.php`. The theme workaround (opening comment after the first rule, wugweb-kits commit 1c7bf71) is no longer needed; the theme files can put their comment first again.

- Where: `includes/modules/speed/speed-pipeline.php` (prints `<style data-rankweb-from="…">`).
- What happens: a stylesheet that opens with `/* comment */` then a rule loses that rule. With a comma in the comment the output started mid-comment (`modal = --layer-overlay. */ .cookie-banner-wrap{…}`); with no comma the comment and first rule were both dropped. The comment seems to be read as part of the first selector, which matches nothing and is removed as unused.
- Effect seen: the wugweb-kits cookie panel lost `position:fixed`; `post-card.css` lost `.post-card`; `sourceweb-front.css` showed the same cut.
- Theme workaround in place: theme files put their opening comment after the first rule (wugweb-kits commit 1c7bf71). Remove the need for that.
- Fix idea: strip comments before splitting selectors, and never drop a rule whose selector fails to parse.


## Note, 6 Dec 2026: "Let trackers wait" breaks the Meta pixel (fixed in code 18 Dec 2026; owner's check on test.wugweb.com still to do)

- Fixed in code, 18 Dec 2026 (branch `rankweb/yield-fbq`, not deployed): the cause was that the wrapper put in place of `window.fbq` had none of the fields the base code sets on its own stub (`queue`, `loaded`, `version`, `push`) and `window._fbq` became a second wrapper, so fbevents.js found no queue and PageView and Lead stayed in the stub's queue. Now `fbq` and `_fbq` are left as the pixel made them and only `fbq.callMethod` waits during a click. Checked with `node tests/yield-fbq.test.js` (fake window, base code, fbevents.js-style takeover, consent given and withheld); not with the real pixel in a browser.
- Still to do (owner's step): turn `RANKWEB_YIELD_TRACKERS` on again on test.wugweb.com once this is deployed there, and check Meta PageView and Lead with the real pixel (Events Manager or Meta Pixel Helper), with and without consent.

- Flaw: with `RANKWEB_YIELD_TRACKERS` on, `rankweb-yield.js` (lines 128 to 129) wraps `fbq`, which conflicts with the Meta pixel on test.wugweb.com (found 6 Dec).
- test.wugweb.com: setting kept off (owner, 6 Dec 2026; checked `RANKWEB_YIELD_TRACKERS: 0`). Backup of the settings: `~/aw-backups/test-rankweb_seo_settings.20261206-1259.json`.
- Fix in Kits, then turn the setting on again on test and check Meta PageView and Lead with and without consent.

## Note, 6 Dec 2026: FAQ box has no "keep the questions, print nothing" mode (found on test.wugweb.com)

- Flaw: as soon as a page has rows in the FAQ box, RankWeb adds its own accordion after the content and its own FAQPage. A theme that already draws its own FAQ section gets two on the page. The only off switch is `rankweb_faq_show_here`, and turning it off also drops RankWeb's FAQPage (`rankweb_faq_visible_here()`), so the box becomes a record only.
- Wanted: a per-site (and per-page) setting "Questions only: the theme shows the FAQ" that prints no accordion but still gives the rows to the schema (or to Rank Math's graph through `rank_math/json_ld`), with a check that each question appears in the page's HTML so schema text still matches visible text.
- test.wugweb.com today: rows copied into the box on 9 pages (six services, FAQ, Subscription, Refund); the theme returns false on `rankweb_faq_show_here` and puts FAQPage into Rank Math's graph itself (`inc/seo-engine.php`).

## Note, 1 Dec 2026 (later): tenants

- 2.7.0 now on musiclinkd.com and ikanhealth.in (from 2.6.0), as on staging and test.wugweb.com. All four match `kits-suite` file by file.

## Note, 1 Dec 2026: WordPress rules

- WordPress rules for working with other plugins: `docs/architecture/README.md` ("How plugins work together") and decision 19. Checked in CI by `tests/cross-plugin-rule-test.php`. RankWeb passes: every call into DirectoryWeb and SourceWeb sits in a file that checks that plugin with `function_exists()`, and DirectoryWeb's listing fields are read as post meta. InsightWeb no longer keeps its numbers in `rankweb_seo_settings`; their old `search-insights` key is still in that option on sites that had one, and InsightWeb only reads it.

## Status, 30 Nov 2026: on staging.animalwrites.in

- On staging.animalwrites.in since 30 Nov 2026 (build `4a7b5ef`, owner's go): screens drawn over SSH with no PHP errors; not seen in a browser. Not on production. Details: `docs/operations/installs.md`.

## Status, 30 Nov 2026 (2.7.0, on test.wugweb.com)

On main and kits-suite (last code commit `4e9a246`) and on test.wugweb.com (active). Not on any production site. Install details: `docs/operations/installs.md`.

- 2.7.0: module site-checks (canonical address check, crawler access rows, IndexNow off by default), link-audit flag `host`, sameAs list.
- Skills tab (47 built-in entries, now 49) with SKILL.md download and "Add a skill" (owner's own entries, Remove button).
- Text files at the site root (`RANKWEB_TEXT_FILES`, empty) and "Let trackers wait until the page has responded" (`RANKWEB_YIELD_TRACKERS`, off). Both were switched on for a moment on test.wugweb.com and seen working over SSH, then put back.
- Checks: `tests/phpunit-lite.php` (336), `tests/run.php` (127), `node tests/yield.test.js` (5), validators, Plugin Check 0 errors, 0 warnings.
- Not exercised: the address check against a real host from a browser; a real IndexNow ping; the Dashboard rows, Skills screen, Add form and Remove in a browser; the trackers setting with a real GTM or GA4 container and a real click; the text-files field in a browser.
- Owner to decide: switch the trackers setting and a security.txt on for wugweb.com (production, not done).

## Status, 30 Nov 2026: final 2.6.0 layout (no version change)

- 2.6.0 is final; the version does not change from here.
- Code layout follows the WordPress plugin handbook (see CHANGELOG 2.6.0): `includes/{core,settings,models,functions,rest,cron,compat,integrations,modules/<module>}`, `admin/` with the global parts at its root (`menu.php`, `header.php`, `tab-nav.php`, `assets.php`, `plugin-links.php`, `help-tab.php`), `public/`, `assets/admin`, `assets/public`. `src/`, `build/` and `blocks/` stay at the root. No stored name, hook, route or module slug changed.
- Licence GPL-3.0-or-later; `composer.json` added.
- Checks run: `php -l` on every file, `tests/run.php` (123), `phpunit-lite.php` (325), `sidebar-score.test.js` (10), every `tests/*-test.php`, version, held-code and brand validators, `gen-vanilla-css.py --check`, standalone matrix 6/6, Plugin Check 0 errors 0 warnings. Not deployed to staging or production.
- Open, module admin screens (audit 30 Nov 2026, not changed):
  - Transport and Convert to WebP handle their POST inside the screen render, not through `admin-post.php`. A browser refresh sends the form again. WebP runs up to 40 batches of 15 in one page request, which can time out on a large library. Fix: move both to `admin_post_` handlers with a report transient and a redirect, as SEO CSV, Redirect tools and Images already do.
  - Six module screens add their own sidebar entry (SEO CSV, Transport, Internal links, Convert to WebP, Redirect tools, Images). With Dashboard, Insights, Modules, FAQ and Settings, that makes 11 sidebar entries next to the in-page tab bar. Whether to cut the sidebar to one entry, as InsightWeb does, is the owner's call.
  - Repeated code: the three-line screen wrapper (capability check, then `rankweb_ui_page()`) appears 6 times, and the per-user report transient appears 3 times (bulk, redirects, media). A shared helper would remove both. This is cosmetic, not a bug.

## Status, 29 Nov 2026 (late): shared UI, staging

- Admin UI: one shared layout across the six plugins (header with name, meta line and one row of icon tabs; shared tokens, Lucide icons, buttons, pills, tables, forms, toasts, charts; everything left-aligned). Committed on kits-suite (`2643b6e` to `7c00994`, `59318e7`).
- Checks run: plugin tests, `php -l`, `gen-vanilla-css.py --check`, vanilla-css validator, held-code and brand checks; Plugin Check on a local WordPress at `7c00994`: 0 errors, 0 warnings (not re-run after `59318e7`).
- `59318e7`: the WordPress.org-style build leaves out `plugin-info.php`; PlanWeb, MailWeb and SourceWeb required it unguarded and fataled on load (a 500 on the first staging deploy of PlanWeb). Now guarded with `file_exists()`. WordPress.org-style builds of the three load on the local site.
- Staging (staging.animalwrites.in), 29 Nov 2026: the staging session reports all six deployed (DirectoryWeb needed a second attempt after a 500 and a rollback). Seen by screenshot in the owner's Chrome: the main screen of each plugin shows the new header and a single tab row (no second row). Not seen: every sub-tab, 663px width, dark mode.
- Not run anywhere: real Brandfetch key, WP-Cron and real mail delivery, Safari, screen reader, real phones, live Search Console / GA4 / Site Kit data. Not installed on production; nothing sent to WordPress.org.
- Open: `tests/chart-layout.test.js` fails (missing `src/chart-layout.js`), a failure that was already there.

## Status, 29 Nov 2026 (2.5.6)

- Standalone and neutral: no Kits Core, no Kits shell, no tenant layer; stored names are `rankweb_*` with no migration from old names; the shell React code is deleted and every screen is a native server-rendered screen with one shared admin layout (`assets/admin.css`).
- Checks run on the local site (SQLite, WordPress 7.1.5): the plugin's own tests, held-code and brand validators, Plugin Check (0 errors) before the last stylesheet and nav edits; screens opened in a browser at 1200px. Not run: Plugin Check after those last edits, 663px width, real Search Console, GA4 or Site Kit data.
- Installed on musiclinkd.com on 29 Nov 2026 (see `docs/operations/installs.md`). Not installed on iKAN. Nothing pushed, released or sent to WordPress.org.
- Older sections below are history and still name the earlier Kits and Animal Writes layout; they do not describe the current code.

## Status, 28 Nov 2026, second batch (2.5.2)

Released from kits-suite with CI green on a3db44c. Tests run: version, held-code and brand checks, more-page and plugin-info tests, the plugin's own suite, `php -l`; screenshots captured in Playground with headless Chrome. Not run on a live WordPress.

- Done: Plugins-screen row (Version | By | View details | Getting Started | Documentation) and the View details modal (Description, Installation, FAQ, Changelog, Screenshots, Reviews) from readme.txt and assets/screenshot-N.png; screenshots and captions; .pot regenerated; UX audit fixes 01, 07, 08, 09, 10 that touch this plugin; More from Kits registered after the plugin's own menu with a redirect to Kits Core's page when Core is active.
- Depends on Rank Math for its fields in about 30 files; the Plugins screen says so ("Works with"). Not a requirement (no Requires Plugins header).
- Open: contradicting health verdicts (UX 05/06 are InsightWeb and SourceWeb). Insights charts with sparse data: fixed (Unreleased; one fixed-width slot per bar, `tests/chart-layout.test.js`; not seen in a browser). Redirects without Rank Math: built (28 Nov 2026, Unreleased): RankWeb's own table, matcher, 404 log and editable screen; with Rank Math on, the one list stays Rank Math's (the owner's rule of 10 Oct). **Tested without WordPress** (`RedirectEngineTest.php`, `tests/redirect-store-test.php` with an in-memory wpdb stand-in, route permissions and arguments, uninstall). **Run on a real MySQL 9.3 with a real WordPress 7.1 (28 Nov 2026, throwaway server, `tests/redirect-store-mysql-test.php`, opt-in):** dbDelta of the redirect, 404-log and link tables, every query, loop guard, CSV import/export, 404 insert/prune/purge, link index and store, uninstall; and a local `php -S` request for the 301, 410 and 404-log path. It found one bug (a long table prefix made the link-store lock name exceed MySQL's 64 characters, so no link rows were stored; fixed). **Still not verified in a browser or on MariaDB or the host's MySQL version:** the React list screen (paging, search, edit form, ConfirmButton delete and purge, create-from-404), multipart import through `apiFetch`, and Plugin Check (phpcs is not installed here; the code follows the rules by hand). Rank Math and RankWeb's own list are never merged: switching Rank Math on hides RankWeb's rows (they stay in its table), switching it off brings them back.
- Open, whole suite: official Plugin Check on a live WordPress (deferred by the owner); WordPress.org submission (when everything is done; Claude confirms each product first); staging then live deploy; UX findings listed in docs/product/ux-audit-2026-11-28.md; screen reader, Safari and real phones.

## Verified status, 27 Nov 2026 (this section overrides any 'done' or 'resolved' mark below)

Checked line by line against the code on 27 Nov 2026.

- Robots.txt extras, uninstall and the `is_dynamic` page-cache exclusion are now tested (Unreleased: `SiteTagsTest`, `tests/uninstall-test.php`, `PageCacheTest`; the uninstall test found that events stayed booked when "Delete data" was off, fixed). 2.3.1 has no changelog entry. 'Robots rules for archives' is built; only 404 is open. '94 settings checks' is now 123.
- 2.4.1 (27 Nov 2026): content-type slugs are gone from the plugin (roles through `rankweb_post_type_roles`, fed by the site layer) and the `aw_*` aliases moved to `sites/animalwrites/rankweb/legacy-aliases.php`. Still open: the per-type title, description, schema (Legislation, Article, Event), sitemap and robots rules are still written in the plugin, keyed by role and inactive when a role has no type; moving each rule body into the site layer is not done. They still call `aw_hub_*`, `aw_primary_category`, `aw_legal_kinds`, `kits_*` when present.
- 2.4.0 (27 Nov 2026): one site's code left the plugin: news sitemap, Content-Signal line, `faq-data.php`, hub and press schema, listing recognition code and schema map, Directory wording (site layer: `sites/animalwrites/rankweb/`). Still open for neutral behaviour: the item title, description and schema rules in `titles.php`, `helpers.php`, `schema.php`, `sitemap.php` (HTML sitemap), `canonical.php`, `breadcrumbs.php`, `keyphrase-model.php`, `rank-math-schema.php` are written for the `aw_news`, `aw_legal`, `aw_campaign`, `aw_opportunity`, `aw_listing`, `aw_press` types and call `aw_hub_*`/`aw_primary_category` when present; inert without them, not yet configurable. The legacy `aw_*` aliases stay while SourceWeb calls them (SourceWeb should call `rankweb_*` directly, then the file can go). Not rebuilt: `build/` (no `src/` change).

Status as of 26 Nov 2026 on `feat/rankweb-native-screens` (earlier sections: 25 Nov on `feat/directoryweb-completion`). Evidence: U unit, H headless Playground, B browser, X external. See `docs/audit/acceptance-gates.md`.

## Active Scope & Responsibilities
The SEO, schema, and sitemap plugin owns:
- Meta title, description, and canonical URL management.
- Real-time Editor Sidebar with title/meta character length counters and SERP previews.
- Breadcrumbs Block (`build/blocks/breadcrumbs.js`).
- Auto-linker engine with keyword-to-URL mapping.
- XML sitemaps: WordPress's own on a standalone site (noindex pages excluded); Rank Math's with directory, filtered and news additions beside Rank Math.
- Schema.org JSON-LD generation (`Article`, `Organization`, `BreadcrumbList`).

---

## Standalone (no Rank Math, no Kits Core, no DirectoryWeb) — 25 Nov 2026

- ~~`includes/modules/titles-meta/standalone-seo.php`: who prints the head (`rankweb_seo_owner()`: `none`, `rank_math`, `other`), meta description, Open Graph, Twitter, noindex via `wp_robots`, sitemap exclusion, generic post/page schema, `rankweb_site_default()` seam. **U** `tests/StandaloneSeoTest.php` (8). **H** journey 24 checks. **B** sidebar to front end to sitemap verified.~~ done: code and test present on main (checked 19 Dec 2026)
- ~~`_rankweb_schema_type` has a PHP consumer: Article, BlogPosting, NewsArticle or WebPage; the sidebar offers only those. **B** BlogPosting chosen in the sidebar reached the JSON-LD.~~ done: code and test present on main (checked 19 Dec 2026)
- ~~`_rankweb_description` and `_rankweb_noindex` (new post meta) are written by the sidebar and read by the head and the sitemap. **B**.~~ done: code and test present on main (checked 19 Dec 2026)
- ~~Coexistence: **real Rank Math 1.0.282 (B)** with RankWeb active prints title, description, canonical, robots, OG, Twitter and JSON-LD once each, all from Rank Math; RankWeb adds none. Rank Math prints nothing until registration is skipped or connected (`rank_math_registration_skip`), so a fresh install shows nothing from either plugin until that wizard step. Stub also passes. **Real Yoast SEO (B)** with RankWeb active: title, description, canonical, robots, OG, Twitter and JSON-LD once each (Yoast's schema graph). SEOPress: installed in Playground but its front end could not be confirmed active or attributed, so **unverified (X)**. AIOSEO: not tested, **unverified (X)**; both are detected by constant only.~~ done: code and test present on main (checked 19 Dec 2026)
- ~~Admin without Kits Core: Overview (real diagnostics: head owner, search visibility, permalinks, sitemap, robots.txt, noindex count), Modules, Settings (all tabs), FAQ, Insights note. Settings persist, survive deactivate/reactivate (**B**).~~ done: code and test present on main (checked 19 Dec 2026)
- ~~Hard-coded Animal Writes values removed from generic output (organisation email, profiles, alternate names, `en-IN`, India, news publication name, health email, media text, self-host redirect, titles for any front page and About page, seed redirects). They live in the site layer `sites/animalwrites/rankweb/` (`site.php`, `defaults.php`, `programmatic.php`), a must-use plugin outside the package, which feeds them through RankWeb's filters (`rankweb_site_default_*`, `rankweb_contact_email`, `rankweb_organization_node`, `rankweb_directory_scope`, `rankweb_faq_item_block`, `rankweb_breadcrumbs_legacy_block`, `rankweb_built_block_namespaces`, `rankweb_modules` defaults…). **Migration note:** install the site layer on the Animal Writes site before updating RankWeb there. `tests/no-animal-writes-test.php` fails if the plugin names the site again.~~ done: code and test present on main (checked 19 Dec 2026)
- ⏳ Still Animal Writes-shaped (no brand strings, only runs with the Animal Writes hubs/types): `aw_*` content-type keys in `titles.php`, India-specific schema fields (`addressCountry` IN), FAQ question wording in `faq-data.php`. Not shown on other sites; candidates for the site layer.
- ~~Redirects (28 Nov 2026, Unreleased): standalone, RankWeb keeps its own redirect list and 404 log (`includes/modules/redirects/redirect-store.php`); with Rank Math's Redirections on, the list stays Rank Math's. Not run on a live WordPress: see the 28 Nov status above.~~ done: code and test present on main (checked 19 Dec 2026)
- ~~Canonical: singular via core; home, archives and paginated pages get one self-referencing canonical from RankWeb (search and 404 none). Robots rules for archives/404 beyond core and search noindex: still open.~~ done: code and test present on main (checked 19 Dec 2026)
- ~~Ranking formula (owner, 26 Nov: "do it"): there is one formula and it is InsightWeb's keyword score, `round(0.35·Demand + 0.30·Opportunity + 0.20·Momentum + 0.15·Engagement)` (`insightweb/includes/search-insights/score.php`, weights and caps as constants, tested). RankWeb has no second formula and does not need one.~~ done: code and test present on main (checked 19 Dec 2026)
- ⏳ **X** Yoast / SEOPress / AIOSEO coexistence with the real plugins; Google Search Console acceptance of the sitemap.

## Features from The SEO Framework, Rank Math Pro and Yoast — 26 Nov 2026

- ~~Per-item robots (nofollow, noarchive, nosnippet, max-snippet): `class-rankweb-robots.php`, sidebar controls, `wp_robots` filter. **U** `RobotsTest.php`. **B** (Playground, 26 Nov) toggles and max-snippet in the block-editor sidebar saved and printed one tag (`nofollow, max-snippet:120`); found and fixed: max-snippet printed bare because core prints a value only for strings.~~ done: code and test present on main (checked 19 Dec 2026)
- ~~Transport from Yoast, Rank Math and AIOSEO: `class-rankweb-transport.php`, `transport.php`, `src/tools/transport.js`. **U** `TransportTest.php`. **B** screen loads, dry run then apply then a second dry run (nothing left to copy) against seeded Yoast meta. AIOSEO 4's table columns and Yoast's meta keys are from their documented schema, **unverified (X)** against the real plugins' data.~~ done: code and test present on main (checked 19 Dec 2026)
- ~~SEO Bar on term and user lists (`bulk-edit.php`, `RankWeb_Seo_Bar::input_for`). **U** `SeoBarTest.php`. **B** post, category and user lists. Found and fixed: the SEO column was about 50px wide and wrapped each check a few characters per line; it now has a width.~~ done: code and test present on main (checked 19 Dec 2026)
- ~~Image sitemap `/image-sitemap.xml` without Rank Math (`sitemap.php`, `class-rankweb-image-sitemap.php`). **U** `ImageSitemapTest.php`. **B** `/image-sitemap.xml` answers with the image entries and robots.txt lists it. Not in core's `wp-sitemap.xml` index (core's renderer cannot carry image tags); listed in robots.txt.~~ done: code and test present on main (checked 19 Dec 2026)
- ~~**B** Rendered in Playground (suite blueprint, WordPress 7.1.5, 26 Nov): the SEO Bar column, the Structured data box in the block editor (meta box area) and the classic editor (a type choice shows its fields), and the RankWeb dashboard box (shows counts once the background count has run; Playground's cron did not fire on its own, so the box stayed on "Counting" until the job was run by hand; on a real site WP-Cron runs it).~~ done: code and test present on main (checked 19 Dec 2026)
- ⏳ Not seen: Transport against real Yoast, Rank Math and AIOSEO data; the block editor logged unrelated `core/separator` block-validation errors on the sample post (not RankWeb's).
- ~~Transport also reads SEOPress and The SEO Framework meta (keys from their documented storage, **unverified (X)** against the real plugins); the classic editor has a "Search engines (RankWeb)" box with the same robots choices (**U** `clean_form`; **B** saved and printed `nofollow, max-snippet:90`).~~ done: code and test present on main (checked 19 Dec 2026)
- ~~**From the owner's links (27 Nov)**: Google's structured-data gallery, The SEO Framework and Core Web Vitals & PageSpeed Booster.~~ done: code and test present on main (checked 19 Dec 2026)
  - Gallery types added: Dataset, Question and answer page, Discussion forum post, Education Q&A, Employer rating, Math solver, Vacation rental, Image licence, Paywalled content, Carousel; Product also takes shipping, returns, condition, GTIN and MPN. **U** `SchemaGalleryTest.php`. **B** a Dataset chosen for a post printed its JSON-LD. Also built: Product with variants (ProductGroup) and Loyalty program (MemberProgram with a tier). **U** `SchemaGalleryTest`. Deferred by owner (26 Nov 2026): WooCommerce Product schema generated automatically and Merchant listing beyond the Product fields. WooCommerce already prints its own Product JSON-LD, so adding ours would duplicate it.
  - The SEO Framework: archive noindex rules (author, date, paged, attachment, empty terms), per-item canonical address, 301 redirect and share image, SEO fields on category and tag screens, twitter:site, an "appeared first on" feed line. **U** `ArchiveRulesTest`, `PostOverridesTest`, `TermSeoTest`, `SocialTest`. **B** canonical, og:image, 301 (`x-redirect-by: RankWeb`), term title/description/noindex (saved from the form), date-archive noindex, twitter:site and the feed line all seen. Also built: title separator and prefix, per-item Open Graph title and description, primary category (address and breadcrumbs), WooCommerce cart/checkout/account noindex, user (author) SEO fields. **U** `TitleRulesTest`, `PrimaryTermTest`, `PostOverridesTest`, `TermSeoTest`. **B** not all seen in a browser: see Unverified below.
  - Core Web Vitals & PageSpeed Booster: deferring chosen scripts, Google Fonts display=swap and WebP for new uploads (**U** `SpeedTest`; **B** defer seen on the page). Also built (all off by default): page cache, CSS shrink and prune, delayed scripts, local Google Fonts (opt-in; the only outside call, to Google), WebP serving and bulk conversion of old images. **U** `HtmlRulesTest`, `PageCacheTest`, `WebpTest`, `SpeedTest`. **B** page cache HIT, CSS inlined and the cached page rendered the same as the live one. **Unverified in a browser:** delayed scripts firing on interaction, WebP conversion and serving, local fonts download, prune ratio on a heavy theme. Prune and delay carry breakage risk; do not combine the page cache with another cache plugin. Not built: JavaScript minification.
- ⏳ Transport now also copies category, tag and user meta (**U** `TransportTest`; not run against real Yoast/Rank Math/AIOSEO data). Not done: a Search Console check of the image sitemap (**X**).

## Open Tasks & Enhancements

1. **Editor Sidebar Integration** — ✅ built, ✅ open work refined:
   - ~~The sidebar exists: `includes/modules/content-analysis/editor-sidebar.php` registers the post meta (`rank_math_focus_keyword`, title, description…) and enqueues `assets/admin/editor-sidebar.js` + `assets/admin/editor-sidebar.css` through `enqueue_block_editor_assets` (title/meta counters, SERP preview, 0–100 score, schema selector).~~ done: code and test present on main (checked 19 Dec 2026)
   - ~~B (25 Nov): opens in Gutenberg, controls change post meta and the printed head, no editor JS errors. Score engine unit-tested (`tests/sidebar-score.test.js`, 10).~~ done: code and test present on main (checked 19 Dec 2026)
   - ~~Reactive updates re-verified in the live block editor (WordPress 7.1.5, Playground, 25 Nov 2026): the counters, the Google preview and the social preview update as the title, description and keyphrase change; saving writes `rank_math_title` and `rank_math_description`, and the page prints them.~~ done: code and test present on main (checked 19 Dec 2026)
   - ~~Fixed in the sidebar: `sprintf` was never imported, so the checklist threw once a keyphrase was set; the internal and external link counts and the default address named another organisation's domain (they use the site's own host now); the subheading check matched the keyphrase anywhere in the text (headings are parsed now); `ButtonGroup` (deprecated since 6.8) replaced; `PluginSidebar` is taken from `wp.editor`.~~ done: code and test present on main (checked 19 Dec 2026)
   - ~~SEO title and meta description fields with character counters (60 and 160), and a Social share preview card (featured image, title, description, host) in the sidebar.~~ done: code and test present on main (checked 19 Dec 2026)
   - ~~Without Rank Math (`includes/modules/titles-meta/standalone-head.php`): the typed SEO title is the page title for a single item, and Open Graph and Twitter tags are printed (type, title, description, url, site name, locale, the 1080 square share image when there is one). Covered by `tests/ShareTagsTest.php`. With Rank Math active it prints nothing and `opengraph.php` adjusts Rank Math's tags as before.~~ done: code and test present on main (checked 19 Dec 2026)
   - Not built, by decision: a generated overlay image (text drawn over a picture). It needs a design owner's choice of template, fonts and a cache policy; the sidebar preview shows what the tags will carry.

2. **Breadcrumbs Block Polish** — ✅ done:
   - ~~`build/blocks/breadcrumbs.js` is built and `includes/modules/breadcrumbs/breadcrumbs-render.php` renders it; used in `templates/single-aw_listing.html` and the patterns.~~ done: code and test present on main (checked 19 Dec 2026)
   - ~~Accessible ARIA markup present: `<nav class="kit-crumbs" aria-label="Breadcrumb">` with `aria-current="page"` on the last crumb, and `aria-label="Home"` on the home link (`breadcrumbs-render.php:70`, `:81`, `:131`).~~ done: code and test present on main (checked 19 Dec 2026)
   - ⏳ Open: a visual pass in FSE templates and the classic templates after the theme's next CSS change.

3. **Auto-Linker Performance** — ✅ done:
   - ~~Standalone test suite passes without WordPress: `php plugins/rankweb/tests/run.php` → **all 94 RankWeb settings checks passed** (plus `LinkerTest.php`, `LinkAuditTest.php`, `SiloTest.php`, `SchemaTest.php`, `RedirectsTest.php`, `AgentTest.php`, `AnchorTest.php`, `BulkTest.php`, `VideoTest.php`).~~ done: code and test present on main (checked 19 Dec 2026)
   - ~~Word boundaries and skipping inside `<a>`, `<h1>`–`<h6>` and `<pre>` are covered by `LinkerTest.php`.~~ done: code and test present on main (checked 19 Dec 2026)

4. **Services already built and on the branch** (for the record, not open work): `titles.php`, `canonical.php`, `sitemap.php`, `robots.php`, `schema.php`, `schema-custom.php`, `rank-math-schema.php`, `opengraph.php`, `silos.php`, `redirects.php`, `redirect-tools.php`, `programmatic.php`, `media-seo.php`, `video.php`, `faq-data.php`, plus the admin shell screens (`admin/tabs.php`, `includes/rest/dashboard-counts.php`, `includes/core/modules.php`, `includes/rest/routes.php`, `includes/core/caps.php`; module files now live under `includes/modules/<module>/`).

## Carried over from docs/org (26 Nov 2026)

Open items from the retired plan docs, each checked against the code on 26 Nov. The full old text is in git history (kits-suite `9f81e36` and earlier, `docs/org/`).

- Native tool screens (26 Nov 2026, branch `feat/rankweb-native-screens`): the FAQ list, Internal links, Image SEO, SEO CSV and Redirect tools are React screens on the Kits shell (`src/tools/*.js`, built into `build/index.js`; `index.asset.php` still lists `kits-shell`), fed by `rankweb/v1` routes. The page parts (`rankweb_tool_parts()`, `rankweb_faq_parts()`) are gone. **U** every extracted function and every route's permission is covered by `tests/ToolScreens*Test.php` (shared stand-ins in `tests/tool-stubs.php`; `phpunit-lite.php` now calls `setUp()`). **Not verified (no browser run):** none of the five React screens was opened in a browser or in the Playground, so layout, the DataList paging and filters, the Apply confirm, the multipart upload through `apiFetch`/`FormData` against a real PHP upload, and the "Run the audit now" polling are untested beyond the build and lint. Each screen needs one pass in Kits Core's shell before release.
  - How each is built: every `admin_post_*` handler's logic is a function that returns a report (or the data), the handler is a thin wrapper, and the classic screen (no Kits Core) is unchanged. Routes sit beside their handler, so a module switched off has no routes. Capability matches the menu entry: FAQ and Internal links `manage_rankweb` (starting an audit, saving or deleting a silo, "FAQ box on": `manage_options`); Image SEO, SEO CSV and Redirect tools `manage_options`.
  - FAQ: `GET faq`, `POST faq/approve` (`rankweb_faq_approve()`, checks each item's own edit right), `POST faq/recount`; the list's filter, sort and paging is `rankweb_faq_query()`, shared with the core list table.
  - Internal links: audit, anchor mix and silos on `links`, `links/summary`, `links/audit`, `links/anchors`, `links/silos` (they now also return labels, edit links and paging), plus `POST links/silos` (`rankweb_silo_save_request()`) and `DELETE links/silos/<id>` (`rankweb_silo_remove()`, 404 for a missing silo). **Fixed on the way:** the classic silo forms posted `rankweb_silo_save` and `rankweb_silo_delete` but the handlers were hooked as `aw_silo_save` and `aw_silo_delete`, so the classic Save and Delete reached nothing; both names are hooked now.
  - Image SEO and SEO CSV: `GET images`, `POST images/replace`, `POST images/captions`, `GET seo-csv`, `POST seo-csv/import` (multipart, `get_file_params()`; the server still checks `is_uploaded_file()` and the 5 MB limit). Every write is a dry run unless `apply` is true; the screen offers Apply only after a dry run that found something, behind a ConfirmButton that names the count. The CSV exports stay nonce'd `admin-post.php` links.
  - Redirect tools: `GET redirects`, `GET redirects/404` (the 100 most recent), `POST redirects/import` (multipart, dry run by default), `POST redirects/htaccess`. The `.htaccess` write and remove are behind a ConfirmButton on the screen, and the server refuses unless `confirm` is true (the classic form's tick box is the same flag). The writer itself (`WP_Filesystem`, backup, markers) is not exercised by the tests: they prove the refusal and that a confirmed call reaches it.
  - Not built, by decision: a native redirect list, and anything beyond the existing category label.
  - Wiring: the enqueue capability map and `rankweb_ui_wanted()` already had all five slugs, so no entry was added; `rankweb_ui_cap()` now holds the map and is tested.
- Redirect categories (26 Nov): built as a label per source kept in RankWeb (`rankweb_redirect_categories`), carried by a `category` column on the redirects CSV and listed on Redirect tools. Rank Math's list is unchanged and nothing reads the label at request time. A native redirect list is not planned.
- Not in this repo: a bundled `rankweb-shell` package (`packages/rankweb-shell` is empty).

## Carried over from the acceptance gates (26 Nov 2026)

- Not verifiable here (class X): SEOPress and AIOSEO coexistence (detected by constant only); real Yoast, SEOPress and AIOSEO installs beyond the Yoast check already done; Google Search Console accepting the sitemap.
- Robots rules for archives and 404 beyond core and search noindex: open.
- Animal Writes copy still in the plugin, inert without the site's hub functions: directory place phrasing in `titles.php`, question wording in `faq-data.php`, and the `animal-writes/breadcrumb` and `render_block_animal-writes/*` compatibility hooks. Live Animal Writes needs its site layer (`sites/animalwrites/rankweb/`) to restore the old schema values; confirm InsightWeb is active on live, because RankWeb no longer loads its bootstrap.

## HOLD: Plugins-screen row links (review of 26 Nov 2026, not released)

The "Upgrade to Premium" link was removed from `includes/plugin-info.php` on 26 Nov 2026 (no premium product exists). "Rate" still points to wugweb.com: point it at the right page before a WordPress.org submission.


## Needs a live check or owner step

Items from the sections above that cannot be settled from the code alone (a browser, a live site, a real plugin install, or an owner decision). Listed with the section they came from.

- Still Animal Writes-shaped (no brand strings, only runs with the Animal Writes hubs/types): `aw_*` content-type keys in `titles.php`, India-specific schema fields (`addressCountry` IN), FAQ question wording in `faq-data.php`. Not shown on other sites; candidates for the site layer. (from: Standalone (no Rank Math, no Kits Core, no DirectoryWeb) — 25 Nov 2026)
- **X** Yoast / SEOPress / AIOSEO coexistence with the real plugins; Google Search Console acceptance of the sitemap. (from: Standalone (no Rank Math, no Kits Core, no DirectoryWeb) — 25 Nov 2026)
- Not seen: Transport against real Yoast, Rank Math and AIOSEO data; the block editor logged unrelated `core/separator` block-validation errors on the sample post (not RankWeb's). (from: Features from The SEO Framework, Rank Math Pro and Yoast — 26 Nov 2026)
- Transport now also copies category, tag and user meta (**U** `TransportTest`; not run against real Yoast/Rank Math/AIOSEO data). Not done: a Search Console check of the image sitemap (**X**). (from: Features from The SEO Framework, Rank Math Pro and Yoast — 26 Nov 2026)

- RankWeb screens not opened in the 28 Nov 2026 UX audit: the RankWeb sub-screens without Kits Core, and mobile for most RankWeb screens. From `docs/product/ux-audit-2026-11-28.md`, section 1 ("Not opened, so unseen").
- The claim in `plugins/directoryweb/PENDING.md` that RankWeb's `includes/analysis.php` still lists `aw_reg_12a` and `aw_reg_80g`: checked 19 Dec 2026, the file is not on `main`, so the claim no longer applies. Not edited there (another plugin's lines); noted here for whoever cleans that file.
- The 26 Nov 2026 RankWeb entries in `docs/history/claims-ledger-2026-11-28.md` (L8 and the "not built yet" claim): records, left as they are. Their open items are already in this file or struck.
- WordPress.org submission, from `animalwrites docs/rankweb-plan.md` and `docs/org/rankweb-org-plan.md` (checklist). Checked 19 Dec 2026 against RankWeb on main:
  - Still open: the `Update URI` header is present in the plugin's main file and must be removed before a .org submission.
  - Still open: check that no CDN or remote script or style loads (`wp_remote_*` calls exist in `includes/settings/settings.php`, `includes/registry-updates.php` and `includes/modules/video/video.php`; confirm each is an explicit opt-in or an admin-only check).
  - Needs a live check: Plugin Check clean and PHPCS clean on a clean WordPress install; `Tested up to: 7.2` against the released WordPress version at submission time.
  - Owner step: the WordPress.org Contributors username (`readme.txt` names `wugweb`; the owner to confirm it is the account to use).
  - Assets are in the plugin's `assets/` folder (icon and banner files present). The SVN `/assets/` upload is not checked here.
