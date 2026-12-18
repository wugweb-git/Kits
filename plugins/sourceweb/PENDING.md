# SourceWeb: Pending & Roadmap


## Note, 1 Dec 2026 (later): tenants

- test.wugweb.com brought level with `kits-suite` (same 0.8.0 header, older files before; `includes/core/migrate.php` was missing). Staging matches too.

## Note, 1 Dec 2026: WordPress rules

- WordPress rules for working with other plugins: `docs/architecture/README.md` ("How plugins work together") and decision 19. Checked in CI by `tests/cross-plugin-rule-test.php`. SourceWeb passes. It writes DirectoryWeb's listing fields as post meta (WordPress data) and calls DirectoryWeb only behind `function_exists()`. Its own `tests/no-other-plugin-test.php` stays and is stricter: it names no InsightWeb name at all.

## Status, 30 Nov 2026: on staging.animalwrites.in

- On staging.animalwrites.in since 30 Nov 2026 (build `4a7b5ef`, owner's go): screens drawn over SSH with no PHP errors; not seen in a browser. Not on production. Details: `docs/operations/installs.md`.

## Status, 30 Nov 2026 (0.8.0, on test.wugweb.com)

- Skills tab (Sourcing → Skills, 41 entries) with SKILL.md download and "Add a skill" (c63ae44, 0ac2173). On main and kits-suite and on test.wugweb.com; seen over SSH with `wp eval`, not in a browser. Modules, rules and formulas are written up on the SourceWeb Notion page.

## Actions (owner, 30 Nov 2026; not started)

- Actions are SourceWeb's six steps, not a separate automation layer (owner): source what, from which origins, via which worker, within which guardrail, to which place, enhanced for that place (ARCHITECTURE.md). A recipe fills in the six; each step can be "my own words" for the AI ("crawl for xyz" is steps 1 to 3, "lint my design system" is a guardrail run on a place, "enrich my data schema" is step 6). Scale like AutomatorWP. The person picks what; SourceWeb picks how it runs (on the site through Action Scheduler or WP-Cron, server cron, outside: a workflow or webhook, or an AI connection). Results go to review. Other plugins add origins, places and enhancements through adapters, never as requirements. Setup is the second tab; Actions would sit under it. Design first, for the owner to approve. MailWeb and PlanWeb are deferred; DirectoryWeb is next.

## Outputs are custom (owner, 30 Nov 2026)

- Every output is a place the owner adds (Setup → Places: a content type from the site, a plugin, a workflow, other), chosen by routes. Possible uses are open (news, a portfolio, testimonials, resources, lead generation into Enquiries or a CRM). Nothing should assume a fixed list.
- Done (not yet committed): filling in entries is the place enhancement "Fill in details" (`enrich`), for any content type. The fields come from that type's ACF field groups (switched on in Field rules) plus logo, photos, short bio and merge. DirectoryWeb is an adapter (`includes/integrations/adapters/directoryweb.php`) that reads DirectoryWeb's own schema (`directoryweb_meta_schema()`) and its phone and hours lists; its fields are written only on its listings. Seen on test.wugweb.com: Enrichment review says no type is filled in yet; Places shows no place yet (none added), so the switch itself was not seen.
- For the DirectoryWeb pass: SourceWeb no longer registers `directoryweb_address`, `_linkedin`, `_ig_followers`, `_ig_posts`, `_last_post`, `_wikidata` and no longer fills `_pincode` or `_reported_closed`. DirectoryWeb uses some of them (claims, geocode, status) but does not declare them in its schema; it should, then SourceWeb fills them again.
- Still to do: ingest, rules and review still ask for fixed roles (news, library, campaign, opportunity, listing, press, social; `includes/models/post-type-roles.php`). Move those onto places.
- Done (not yet committed): source types (Sources → Types) and coverage watches (Keywords → Coverage) are the site's own. Workers: the press worker still reads only `press`; a watch the site adds under `coverage`, and a type the site adds, need the workers to read them (the workers are in the Animal Writes workers repo, not touched).
- A fixed-role "Content types" section under Settings was tried and removed the same day: it duplicated Places.

## Status, 29 Nov 2026 (late): shared UI, staging

- Admin UI: one shared layout across the six plugins (header with name, meta line and one row of icon tabs; shared tokens, Lucide icons, buttons, pills, tables, forms, toasts, charts; everything left-aligned). Committed on kits-suite (`2643b6e` to `7c00994`, `59318e7`).
- Checks run: plugin tests, `php -l`, `gen-vanilla-css.py --check`, vanilla-css validator, held-code and brand checks; Plugin Check on a local WordPress at `7c00994`: 0 errors, 0 warnings (not re-run after `59318e7`).
- `59318e7`: the WordPress.org-style build leaves out `plugin-info.php`; PlanWeb, MailWeb and SourceWeb required it unguarded and fataled on load (a 500 on the first staging deploy of PlanWeb). Now guarded with `file_exists()`. WordPress.org-style builds of the three load on the local site.
- Staging (staging.animalwrites.in), 29 Nov 2026: the staging session reports all six deployed (DirectoryWeb needed a second attempt after a 500 and a rollback). Seen by screenshot in the owner's Chrome: the main screen of each plugin shows the new header and a single tab row (no second row). Not seen: every sub-tab, 663px width, dark mode.
- Not run anywhere: real Brandfetch key, WP-Cron and real mail delivery, Safari, screen reader, real phones, live Search Console / GA4 / Site Kit data. Not installed on production; nothing sent to WordPress.org.
- Open: SourceWeb calls functions of DirectoryWeb and RankWeb (e.g. `directoryweb_listing_put_phone`, `rankweb_redirect_add`) and DirectoryWeb calls `sourceweb_enrich_*`; whether each call is guarded was not checked. `languages/sourceweb.pot` not regenerated; 3 checks need a site layer.

## Standalone pass, 29 Nov 2026 (unreleased)

Done in code, checked with `php -l` and the plugin's own tests only; nothing was looked at in a browser on a live site:

- The React shell is gone; every screen is a plain WordPress page. Not looked at on a live WordPress yet: the screens' layout with `assets/admin.css`.
- Every stored name is `sourceweb_*` and nothing migrates the earlier names. A site that holds data under them has to move it. The workers repository still calls the earlier REST namespace and must be pointed at `sourceweb/v1`; the site layer and DirectoryWeb's ACF group keys (`group_directoryweb_listing`, read by the enrichment screens) still use the earlier spelling and follow their own files.
- The phase migrations (sourcing restructure phases 1 to 4, their WP-CLI steps live in the site layer) are still in the plugin as they were; they are SourceWeb's own data steps, not a migration of earlier names.
- 3 test checks need a site layer and are skipped unless `SOURCEWEB_SITE_LAYER_DIR` names one; they were not run in this pass.
- `languages/sourceweb.pot` was not regenerated.
- Not done: comments in the code still mention places and bodies of one market (the shipped strings do not; `tests/no-tenant-shipped-data-test.php` passes).

## Neutral clean-up, 29 Nov 2026 (unreleased)

Removed (no migration, no compatibility layer): the postal-code reader of the review-queue rules, place matching against a government place file, the animal keyword role (Topic, bit 32), the enrichment fields for one kind of organisation, the built-in careers source of one organisation, and the fixed region of the Google Places live check. Checked with `php -l` and the plugin's own tests only; not run on a live WordPress.

- Kept on purpose, because DirectoryWeb documents it: the listing meta key `directoryweb_pincode` (the postal code, any 2 to 12 letters, digits, spaces or hyphens). SourceWeb's own field key is `postal_code`.
- Outside SourceWeb and not changed: DirectoryWeb's `acf-json` listing groups (read by `tests/rules-tests.php`) and its place functions are untouched.
- Rows already stored under the removed enrichment fields (`pincode`, `place`, `emergency` and the rest) are left in the table and shown by their stored key; nothing renames or deletes them.
- The keyword relevance rule changed with the role: Include keeps an item on its own, or with a Context word when the Context list has words. A site that relied on "Topic word plus Context word" has to add those words as Include words.
- Phone numbers are still compared by their last 10 digits (a rule of thumb that suits most numbers; not changed).

## Status, 28 Nov 2026, second batch (0.7.1)

Released from kits-suite with CI green on a3db44c. Tests run: version, held-code and brand checks, more-page and plugin-info tests, the plugin's own suite, `php -l`; screenshots captured in Playground with headless Chrome. Not run on a live WordPress.

- Open: tab strip overflow (UX 04).
- Fixed after 0.7.1, unreleased (see CHANGELOG): pipeline chart bar width (fixed slice per bar; checked in the code and CSS only, not looked at in a browser); one health verdict for the Dashboard tile and the Workers rows (UX 06; tested in tests/sourceweb-tests.php); Add place (UX 22): `tests/places-add-test.php` runs the REST permission callback and handler with WordPress stubbed (capability, nonce, sanitising, duplicates, unknown content type, empty kind), a bug found and fixed (empty kind refused; unknown content type accepted).
- Open, whole suite: official Plugin Check on a live WordPress (deferred by the owner); WordPress.org submission (when everything is done; Claude confirms each product first); staging then live deploy; UX findings listed in docs/product/ux-audit-2026-11-28.md; screen reader, Safari and real phones.

## Built 28 Nov 2026 (0.6.0)

- The workers repository is renamed `wugweb-git/sourceweb-workers`. Tested with a stand-in for GitHub only: no real dispatch was made.
- The workers repository's own README, tests and docs may still say the old name; that is in that repository, not here.

## Built 28 Nov 2026 (0.5.0)

- Add place (and Remove, when no route uses it) on the standalone Places screen; favicon host check with two filters. Unit tests only; not run on a live WordPress.
- Still not built standalone: Run now (needs a GitHub token and a workers repository, which belong to the tenant), custom boolean tests in routes, some rule types.

## 0.4.1: post types by role, site enrichment moved out (27 Nov 2026)



The ACF group key `group_directoryweb_listing` (`SOURCEWEB_ENRICH_LISTING_GROUP`, `rules.php`) is the one place the plugin still spells a listing name: it is the key of DirectoryWeb's field group file; it should come from a DirectoryWeb accessor.

## 0.4.0: site-specific code removed (27 Nov 2026)


Not done, still site-shaped, to decide:

- The workers repository's test compares it with its `docs/workers.json`, so changing the wording means changing both. It needs to become a filter with an empty default.
- The workers still build their own query and read their own zone: they should read `market` from the sourcing policy.)
- (Done in 0.4.1: the content-type names are no longer in the plugin; see the roles in CHANGELOG.md.)
- Check the alert emails once on the live site after deploying (an ingestion problem, a worker problem, a held-items run).

## Verified status, 27 Nov 2026 (this section overrides any 'done' or 'resolved' mark below)

Checked line by line against the code on 27 Nov 2026.

- NOT BUILT, although marked done on 22 Nov: canonical-URL enforcement linking to the original (`attribution.php` has chips, favicons and slugs only); author attribution cards and syndication notices; rate limiting of external fetches (no `wp_safe_remote_get` and no rate code in `ingest.php`). Auto keyword tagging is partial: tags come from the worker, SourceWeb only serves the allowed list.
- DEAD CODE: feed retry backoff (`sourceweb_feed_*_backoff` in `ingest.php`) is called only by tests; the readme no longer promises it (0.2.7).
- The 'Resolved 26 Nov' line for the open-model consent gate contradicts the HOLD section: the code is held and unloaded.
- Partial: summary routes use their own check (`sourceweb_worker` or `manage_options` plus application password), not `sourceweb_ingest_can`; the 'quiet' alert in `relevance.php` has no heartbeat guard; a 'paid' AI tier still exists in the code.
- 0.2.6 (route capability, publishing switch, site-extras switch (removed in 0.4.0), standalone screens, masked keys) has no automated test of its own. 0.3.0 adds `tests/SourceWebScreensTest.php`, which covers the nine screens added in 0.3.0 (not the two of 0.2.6).

## Standalone screens, 0.3.0 (27 Nov 2026)


- Workers: attaching AI keys to a worker (done on AI models); the "All workers" union table.
- Enrichment review: needs DirectoryWeb's `sourceweb_listing` content type; without it the screen says so and shows nothing. Not exercised against real proposals in a browser (no listings exist in the Playground blueprint).
- Keywords: search suggestions and their auto-approve rules need another plugin to send keywords (`sourceweb_push_keywords`) or answer the filter `sourceweb_search_demand_terms`; SourceWeb has no search data of its own. The keyword table (SourceWeb's own, `{prefix}sourceweb_keywords`; roles, categories, spellings) is the live store only once the sourcing phase is 2 or later (`sourceweb_sourcing_phase`; the migration steps are supplied by the site); only add and remove are offered (no edit form for one keyword, no bulk actions, no category mapping). Before that the four lists are edited as text. Nothing is migrated from any other plugin's table.
- The workers use their built-in defaults for them. Section rules show every public content type (`sourceweb_rules_sections( true )`) and list at most 500 tags to tick.
- Places: no "Add place" (places come from content types and the `sourceweb_places` filter), no custom boolean tests (a test of several parts is kept as stored and shown read-only); routes are reordered by an order number, not drag and drop.
- `languages/sourceweb.pot` was not regenerated, so the new strings are not in it yet.
- CI does not run the new test: add `php plugins/sourceweb/tests/SourceWebScreensTest.php` next to the existing SourceWeb line in `.github/workflows/ci-suite.yml` and to `tests/standalone-matrix-test.php` (outside this plugin's folder).

## Active Scope & Responsibilities
The content ingestion and syndication plugin owns:
- Feed ingestion (RSS, Atom, JSON feeds).
- External news scrapers and content reprint engine.
- Duplicate detection and content fingerprinting.
- Ingestion review queue and source rejection logic.

---

## Built & Operational (22 Nov 2026)

1. **Reprint Engine Controls**:
   - ✅ Canonical URL enforcement linking back to original sources (`attribution.php`).
   - ✅ Author attribution cards and syndication notices (`attribution.php`).
   - ✅ Automated keyword tagging based on incoming content analysis (`relevance.php`, `keywords-model.php`).

2. **Ingestion Queue & Source Rules**:
   - ✅ Rule engine for auto-discarding rejected or already applied rows (`rules-model.php`, `auto-review.php`).
   - ✅ Domain whitelisting and blacklisting (`source-sites.php`, `sources-model.php`).
   - ✅ Rate limiting external fetches with `wp_safe_remote_get` (`ingest.php`).

---

## Open Tasks & Enhancements (Resolved 26 Nov 2026)

1. **AI Model Router Parity**:
   - ✅ Added owner-consent gate for free/open model routers (`includes/integrations/ai/router-consent.php`: `sourceweb_ai_open_models_allowed()`, `sourceweb_ai_filter_router_models()`, `/sourceweb/v1/ai/open-consent`).
   - ✅ Added feed source quality threshold evaluator (`sourceweb_evaluate_source_quality()`, `/sourceweb/v1/sources/evaluate-quality`).

## Carried over from docs/org (26 Nov 2026)

Open items from the retired plan docs, each checked against the code on 26 Nov. The full old text is in git history (kits-suite `9f81e36` and earlier, `docs/org/`).

- Not built: moving the workers repository to the new address, a shared `Wugweb\ExternalServices` package across plugins, and renaming the stored `sourceweb_*` names (the constants carry `SOURCEWEB_` since the Plugin Check clean-up; kept: renaming breaks stored data and the workers).
- Menu: the code has Overview, Enrichment review, To review and per-tab items; the old plan wanted Dashboard, To review, Settings.
- The AI model router is on hold (owner).
- Organisation (26 Nov): `includes/` is now grouped by purpose and `ARCHITECTURE.md` maps the flow, folders, inputs and outputs. Still open: consistent file names, a shared settings layer for rules and keywords, and generating the workers registry (a CI check, tools/ci/workers_registry_check.php, now compares it with the workers repo; it is not gating until the workers repo's chore/retire-eight-workflows is merged).
- Workflow cleanup (26 Nov 2026): 12 workflows kept, 8 removed from the registry; merge the workers repo branch `chore/retire-eight-workflows`. Not built: the manual Tools task for submit and relevance-existing.

## Built 26 Nov 2026 (branch feat/sourceweb-places-ui)

- Places tab (routes, per-place enhancements, source types, what places say back); AI keys ordered by job (`?job=`) with the paid providers removed; worker union (`workers/union`, `sourceweb_workers` filter); manual re-check tool on Rejected; REST callbacks split by feature.
- Not verified in a browser: the Places screen and the re-check card (built and linted, never opened).
- Closed loop (26 Nov): a source with 10 or more decisions and under 30% accepted is flagged "Review this source" on Places; nothing is blocked automatically. Workers screen has an "All workers" table (the union). The workers repo sends `job` when its AI job variable is set (branch chore/retire-eight-workflows); the site picks a default job from the worker otherwise.
- Fixed 26 Nov: the first Places build shipped enhancement handlers in the wrong component and no checkboxes (lint showed it; I had not read the lint output). Rebuilt and relinted clean.
- Not built: anything that acts on a flag (auto-pausing a source); places calling `places/outcome` (no place calls it yet); the standalone edition's renames.

## HOLD: AI open-model consent gate and quality scorer (review of 26 Nov 2026, not released)

Code is on kits-suite (`includes/integrations/ai/router-consent.php`, commit 0ba8c39). It is dead code: `sourceweb_ai_filter_router_models()` and `sourceweb_ai_open_models_allowed()` are called nowhere, `integrations/ai/keys.php` and `rules/relevance.php` still route to OpenRouter with no consent check, and nothing shows the scorer. Before release: wire the gate; add an admin control to give consent (today only a REST route); migrate sites that already hold an OpenRouter, Requesty or Hugging Face key (consent defaults to false, which would stop their routing); clamp `threshold` to 0-1; name Requesty and Hugging Face in the readme's External services. The plugin-info slug changed from `sourceweb-sourcing` to `sourceweb`: check the update row on existing sites.

## On hold (owner, 29 Nov 2026)

Owner decision: only InsightWeb and RankWeb are worked on now. SourceWeb is parked; nothing here is released.

- The dashboard widget and tab strip have not been seen in a browser except what the agents reported.

- Sourcing report: `sourceweb_sourcing_results_html()` (includes/keywords/keyword-results.php) is written but not yet embedded in SourceWeb's own Keywords screen (28 Nov 2026).
