# SourceWeb changelog

Each version's notes also sit in `readme.txt`. Newest first.

## 0.8.0 (29 Nov 2026)

- Source types and coverage are the site's own (30 Nov 2026, no version change). Sources → Types lists what sources bring in, each with the content type it lands in; the site adds and removes them (option `sourceweb_item_kinds`, filter `sourceweb_item_kinds`; the starting list is News, Legal, Research, Opportunity, Listing). Add source, the feed form, the source views and ingest all read that list; ingest answers 400 for an unknown type and 422 when the site has no content type for it. Keywords → Coverage replaces Press coverage: the press watch can be renamed, and the site adds any other watch (name, queries, how often, what the finds become; kept under `coverage` in `sourceweb_sources`). The `press` settings stay where the press worker reads them. `SOURCEWEB_FEED_SOURCE_TYPES` is gone.
- Filling in entries works for any content type (30 Nov 2026, no version change). It is the place enhancement "Fill in details" under Setup → Places. The fields come from the content type's own ACF field groups, plus logo, photos, short bio and merge. DirectoryWeb is an adapter in `includes/integrations/adapters/directoryweb.php`: when DirectoryWeb is active it adds its listing type, its listing field groups and the fields of its own schema (`directoryweb_meta_schema()`), with phones and opening hours through its functions, and writes them only on its listings. New filters: `sourceweb_enrich_types`, `sourceweb_enrich_field_groups`, `sourceweb_enrich_field_fits`, `sourceweb_enrich_gallery_key`, `sourceweb_enrich_store_meta_keys`, `sourceweb_enrich_unverified_list`, and the actions `sourceweb_enrich_unverified_add`, `_remove`, `_set`. SourceWeb no longer registers DirectoryWeb meta keys of its own.
- Code layout (30 Nov 2026, no version change) follows the WordPress plugin handbook: `includes/{core,models,rest,cron,integrations}`, `admin/` with the global parts at its root (`menu.php`, `header.php`, `tab-nav.php`, `assets.php`, `plugin-links.php`, `help-tab.php`, `site-health.php`, `menu-model.php`), then `pages/`, `dashboard/`, `settings-ui/`, `views/`; `public/enrichment.php`. Files are named for their role. No function, option, hook, table or REST route renamed.
- One shared admin layout: the same header (name, meta line, one row of icon tabs), shared tokens, icons, buttons, pills, tables, forms, toasts and charts, all left-aligned. The plugin stands alone, with no shared core plugin. The WordPress.org build loads without the update-info file.


- Search data through an external handshake (optional, filters only, no call into any other plugin; `tests/no-other-plugin-test.php` still passes). The features that were removed with the Search Console import are back, shown only when a provider answers:
  - Contract (documented in `ARCHITECTURE.md`, "Search data"): `sourceweb_search_providers` (`[ id, label ]` descriptors), `sourceweb_search_page_metrics( $metrics, $paths, $window )` (path => `impressions`, `clicks`; windows `28d`, `3m`) and `sourceweb_search_keyword_metrics( $metrics, $norms, $window )` (norm => `impressions`, `clicks`, `position`). `sourceweb_search_demand_terms` stays for suggestions. Every answer is cleaned on receipt (whole numbers, floats, only what was asked, labels without markup); no provider, no change.
  - Back: the "Search value" column of Sources (REST `sources`: `search`, `impr`, `impr3`, the `search` sort and `searchData`), the keyword impressions and page figures columns with their sorts in the keyword results report, and the keyword `impr` field and sort in the Keywords REST rows (`searchData`). Without a provider those fields, sorts and columns do not exist.
  - Built-in provider "Manual import": SourceWeb, Settings, Search data. Administrators only (capability and nonce, `wp_handle_upload` for a file, 1 MB and 5,000 rows caps), strict CSV for pages (`path,impressions,clicks,window`) and keywords (`keyword,impressions,clicks,position,window`), stored in the option `sourceweb_search_manual` (deleted on uninstall with the data-delete switch), shown with its row count and last update, and cleared by a button. Several providers: the first to give a path or keyword wins, the manual import fills gaps only. Code: `includes/integrations/search-model.php` (pure) and `search-data.php`; test: `tests/search-data-test.php`.
- SourceWeb depends on no other plugin. Its keyword module no longer calls InsightWeb (about 35 functions). It has its own keyword store, with no migration or compatibility layer for InsightWeb's tables:
  - New tables `{prefix}sourceweb_keywords` (id, norm, label, roles, variants, query, feed_id, search_on, dismissed, src_note, created, updated) and `{prefix}sourceweb_kw_map` (category and section map), created with dbDelta on activation and when the version option `sourceweb_kw_db` changes. Code: `includes/keywords/keyword-store.php` (the table and `sourceweb_kw_get`, `_rows`, `_create`, `_update`, `_set_roles`, `_map_set`, `_id_by_norm`, `_ready`) and `keyword-store-model.php` (pure: `sourceweb_kw_norm`, `_roles_check`, `_roles_to_slugs`, `_variants_list`, `_spellings`). The hook `sourceweb_kw_saved` replaces InsightWeb's.
  - Uninstall with the data-delete switch on drops both tables and the option `sourceweb_kw_db` (after the backup).
  - Removed because they only exist with a Search Console import: the page figures (impressions and clicks over 28 days and 3 months) of the Sources list ("Search value") and of the keyword results report, the keyword's own impressions column and sort, and the Search Insights demand terms feed of the suggestions. Suggestions now come from the filter `sourceweb_search_demand_terms` and from keywords pushed with the action `sourceweb_push_keywords`; a pushed keyword's `source` defaults to `push`.
  - The keyword results report moved to `keyword-results.php` and `class-sourceweb-keyword-results-table.php` (`SourceWeb_Sourcing_Keyword_Results_Table`).
  - The keyword table is the live store only from sourcing phase 2, as before (`sourceweb_sourcing_phase()`); nothing here sets the phase.
  - `tests/no-other-plugin-test.php` fails when any file names another plugin's functions or constants.
- Admin tab bar: the tabs stay on one row and scroll sideways when the window is narrow (`assets/admin.css`), no tab is hidden.
- Removed the logic of one country and one subject, so SourceWeb finds and reviews items and enriches directory listings for any niche and country, with no migration or compatibility layer:
  - The postal-code reader of the review-queue rules (`sourceweb_ar_pin()`, the "its PIN differs" rule and the step that filled an empty postal-code field from the address) is gone. A postal code is a plain field (`postal_code`, stored in `directoryweb_pincode`, DirectoryWeb's documented meta key) whose waiting value is rejected when it equals the current one (case, spaces and hyphens aside). The address stop words are generic.
  - Place matching against a government place file is gone: the title place index in auto-review, the summary place entities, the place field and place clean-up of the enrichment (and the `directoryweb_lgd()` calls, the state filter and the state index route `enrich/index`), the places the ingest matched from `city` and `place`. The mechanisms stay with empty defaults and a filter or action for a site to fill: `sourceweb_title_places` (title in, `d` and `s` place ids out), `sourceweb_summary_places`, and the action `sourceweb_ingest_place( $post_id, $text, 'city'|'place' )`.
  - The keyword role "Topic" (the animal list, bit 32) is removed from the constants, lists, screens, policy, mirrors and retire plan. The roles are Include, Context, Exclude, Search, Press and Category word; bit 32 is left unused. An item is kept when it has an Include word, and a Context word too when the Context list has words, and no Exclude word. The workers' relevance block no longer carries `animal`. The migration plan no longer maps lab check words to a category (`SOURCEWEB_KW_LAB_CATEGORY`).
  - Enrichment fields and rules for one kind of organisation are removed: emergency number, registration type, animals helped, areas served, payment ID, adopt link, donate link (review-queue rule), the registration claim fields, and the "State and district" field. What remains is generic: phone, WhatsApp, email, website, address, postal code, coordinates, Maps link, place ID, hours, logo, photos, description, year established, services, social links, founder or key contact, Wikidata ID, reported closed, duplicate merge. Service-name mapping is the filter `sourceweb_enrich_service_map` (empty by default).
  - No site is named in code or data: the built-in careers source of one organisation is gone (`sourceweb_site_opportunity_sources` is a filter, empty), the Google Places live check follows the site's market (`sourceweb_market()`) instead of a fixed region, the photo finder's built-in animal rules (`puppy`/`dog` searches, animal-specific graphic words) are removed and its `stray` profile key is now `extra`.
  - The keyword table has no language: every record is English, the add form has no language field and the "Other languages" view is gone.
  - Tests use neutral fixtures (invented hosts and words): `tests/run.php` now runs 543 checks with 3 site-layer checks skipped (it ran 529 with 34 skipped); the review-queue rule tests were rewritten without addresses of one country.
- Standalone and tenant-neutral. The React admin shell (`src/`, `build/`, `package.json`, webpack) is removed: every screen is a plain WordPress admin page drawn on the server (one path, no fallback). No code path calls another plugin's core or shell functions, and no visible text names one.
- Every stored name is `sourceweb_*`: options, post meta, transients, cron hooks (`sourceweb_*`, schedule `sourceweb_15min`), admin-post actions, the `[sourceweb_source_row]` shortcode, the table `{prefix}sourceweb_enrich`, the capability `sourceweb_worker`, the REST namespace `sourceweb/v1` (the workers' routes included), and the WP-CLI command `wp sourceweb`. There is no migration and no compatibility layer for the earlier names: a site that holds data under them has to move it itself. Listing meta that DirectoryWeb owns (phones, address, website and the like) is read and written under DirectoryWeb's `directoryweb_*` names.
- Removed: the old-address redirects (`legacy-slugs.php`), the `worker-api` mirror of the worker routes, the one-time AI connection migration, the Kits dashboard/cron/backup hooks, the `kits_source_*` fallback read, and the unused older names of the change-log functions.
- Shared admin layout: `assets/admin.css` and the `pw-ui` body class, loaded on SourceWeb's own screens only. The Dashboard shows the Pictures box.
- Tests no longer load a site's own layer: the checks that need one run only when `SOURCEWEB_SITE_LAYER_DIR` names it (3 are skipped otherwise).
- A WordPress Dashboard widget, "SourceWeb" (id `sourceweb_dashboard`), is part of the plugin again and needs no other plugin: Status (running, paused or stopped), Workers (with AI and without), Efficacy (scheduled runs completed against scheduled runs, last 7 days; a share of runs, not of items, because no per-run item limit is stored), a plain line when a job failed in the last 7 days (how many, which worker, when the latest ended), and items fetched per day for 7 days (a day with no count is a gap, not a zero). It reads stored data only, keeps its figures in a transient for ten minutes (the hourly Dashboard count refreshes it) and opens with the SourceWeb menu's capability. Extension points: the filter `sourceweb_dashboard_widget_cards` and the action `sourceweb_dashboard_widget_after`. Code: `admin/dashboard/widget-model.php` (pure) and `dashboard-widget.php`; test: `tests/dashboard-widget-test.php`.
- No country, time zone or publisher is written in the plugin's code strings any more. `sourceweb_market()` (`includes/sources/market.php`, filter `sourceweb_market`: country, language, hl, ceid, timezone, tz_label, query_term, places) gives the Google News edition (en_GB gives GB, en, en-GB, GB:en; no country in the locale gives US), the schedule offset and label on the Workers screen ("site time" by default, was a fixed 330 minutes and "IST"), the time a source date is taken at, the label after enrichment times, and the word added to each keyword search (none by default). The Google News URL, the schedule, the keyword search query and the market are also in the sourcing policy the workers read, as `market`.
- Filters with empty defaults replace the built-in lists: `sourceweb_title_stop_words`, `sourceweb_address_stop_words`, `sourceweb_mail_domains`, `sourceweb_title_tail_words`, `sourceweb_photo_place_words`, `sourceweb_release_hosts` (press-release hosts with their number parameter, source type, Library tag and picture pattern; the earlier press-release number helper is now `sourceweb_src_release_id()`), `sourceweb_document_host_patterns`, `sourceweb_ca_bundle_hosts`, `sourceweb_relay_host_map` (was `SOURCEWEB_SRC_RELAY_MAP`), `sourceweb_relevance_market_key` (default `in_market`).
- Tests: `tests/market-tests.php` (neutral defaults, and a scan that fails when a code string names a country, zone or publisher; comments are excluded). Held on purpose: `workers-registry.php` (a copy of the workers repository's file).

- Pipeline chart: each bar gets a fixed 1.75rem slice of the drawing, so three bars are bars (about 1.2rem wide), not blocks.
- One health verdict: the Dashboard tile and the Workers rows take their state, tone and counts from `sourceweb_workers_health_shape()` only (through `sourceweb_workers_verdict()` and `sourceweb_worker_row_status()`), never from the problem list; tested with the inputs that made them disagree.
- Add place: an empty kind is the default kind (it was refused as unknown), a content type place must name a public content type that exists, a place that is not a content type keeps no content type, and the id (40) and name (80) are capped; the REST route and the standalone form share one saver (`sourceweb_places_add_saved()`), with a test of the route's permission, handler, sanitising and duplicate checks.
- Plugin Check: every constant carries the plugin's own prefix (`SOURCEWEB_`; the earlier two-letter prefix is gone). The listing services come from the filter `sourceweb_enrich_services` (empty by default).
- The feeds' source types constant is `SOURCEWEB_FEED_SOURCE_TYPES` (the plain name was taken).

- No AI provider, address, model or key is written in the plugin. An AI connection is a label, an OpenAI-compatible address, a model name and a key that the administrator enters on the AI models tab (a tool connection: label, address and key); it is stored in this site's options. The workers read the saved address, model and key as before (GET sourceweb/v1/ai-keys). Where WordPress's AI client has a text connection (Settings > Connectors) SourceWeb's own text tasks use it, with an optional model preference under Settings. Saved keys are carried over once from the address and model each row already holds.

## 0.7.5

- Plugin Check clean-up: hook names, variables and request-method reads carry the plugin's own prefix, and the update code no longer touches WordPress's update cache.

## 0.7.4

- Checks for its own updates from the registry. The earlier short-prefix shims are gone from the plugin; calls to DirectoryWeb use its current names.

## 0.7.3

- The menu item Overview reads Dashboard and AI models comes before Places, so the WordPress tab bar and the header agree and the bar is hidden. A failed Add place scrolls the message into view. Checkboxes and radios in labels have a 24px hit area.

## 0.7.2

- The Dashboard and Workers verdicts say "waiting for the first report" instead of "no problems" before any worker has reported. Narrower bars in the pipeline chart.

## 0.7.1

- The Plugins screen now shows Version, By, View details (Description, Installation, FAQ, Changelog, Screenshots, Reviews), Getting Started and Documentation for this plugin, and the plugin carries its screenshots. The Run now notice names SOURCEWEB_GITHUB_TOKEN and SOURCEWEB_WORKERS_REPO. Singular and plural item labels.

## 0.7.0

- A new More from Kits page lists the other Wugweb plugins with their release version and lets an administrator install and activate one (direct build only; nothing is requested until Install is clicked; the download is checked against its SHA-256; not in the WordPress.org build).

## 0.6.0

- SourceWeb starts a worker's workflow on GitHub itself (`sourceweb_dispatch_workflow()`, GitHub's workflow dispatch on the main branch). With neither set, Run now stays off and the Workers screen says what to add. The standalone Workers screen has a Run now button on each worker that can run; a renamed repository, a refused token and a missing workflow each give their own message.
- External services: GitHub's API (`api.github.com`) is listed in the readme and the registry; it is called only on Run now.
- Tests: `tests/dispatch-test.php` (token, repository, request, every error), screens test (22 handlers).
- Not run against GitHub or on a live WordPress.

## 0.5.0

- Add a place: the standalone Places screen can make a place (a content type, plugin, workflow or other), with a name, an optional id and, for a content type, the content type. It is kept in the option `sourceweb_custom_places`, joins the list of places and can be chosen in a route. An id that is already a place is refused; a place a route still sends items to cannot be removed (`sourceweb_place_add()`, `sourceweb_place_remove()`).
- Favicon host check: SourceWeb fetches a site icon only from a public DNS name (no address, no single-label or local-looking name). The filter `sourceweb_favicon_hosts` limits it to a list of hosts and their subdomains; `sourceweb_favicon_third_party` returns false to stop asking Google's favicon service. Applies to the hourly publisher icons and the source icons.
- Uninstall also removes the routes, place choices, made places and outcomes options.
- Tests: `tests/run.php` (places), `tests/favicon-hosts-test.php`, and the screens test (21 handlers).
- Not run on a live WordPress.

## 0.4.1

- The second pass of taking site-specific code out of the plugin.
- Post types by role. SourceWeb no longer names any site's content types. New `includes/models/post-type-roles.php`: the filter `sourceweb_post_type_roles` (role => post type; roles news, library, campaign, opportunity, listing, press, social; default empty) and the helpers `sourceweb_type( $role )`, `sourceweb_is_type( $type, $role )`, `sourceweb_is_any_type()`, `sourceweb_types( $roles )`, `sourceweb_types_with()`, `sourceweb_item_types()` and `sourceweb_sql_in_types( $column, $types )` (a quoted `IN (...)` list, or `1=0` when there are none). The listing role comes from DirectoryWeb's `directoryweb_post_type()` when that plugin is active. A role with no type is "not applicable": no query, no notice, no empty `IN ()`.
- The constants that held slugs became functions built from the roles: `REVIEW_TYPES` is `sourceweb_review_types()`, `RELEVANCE_TYPES` is `sourceweb_relevance_types()`, `SAME_STORY_TYPES` is `sourceweb_same_story_types()`, `RULES_SUMMARY_ALIAS`, `RULES_SUMMARY_INHERIT` and `RULES_WORKER_TYPES` are `sourceweb_rules_summary_alias()`, `sourceweb_rules_summary_inherit()` and `sourceweb_rules_worker_types()`, and `SOURCING_PUSH_SECTION` is `sourceweb_sourcing_push_section()`. Hooks that were added at load time for each type (bulk Publish, the Review column, the post meta for the publisher image switch) are added on `init`. `wp sourceweb news-titles apply --type` is now `news` or `press`.
- The Directory enrichment is generic again. New neutral filters: `sourceweb_enrich_sources`, `sourceweb_enrich_fields`, `sourceweb_enrich_claim_fields`, `sourceweb_enrich_listing_payload`, `sourceweb_enrich_queue_steps`, `sourceweb_enrich_index_item`, `sourceweb_enrich_cleanup_item` and `sourceweb_enrich_duplicate_keys`. Stored meta keys and source keys are unchanged.
- `tools/validate/check-visible-brand.py` passes for SourceWeb with an empty allowlist.
- Redirects and search descriptions call RankWeb's `rankweb_redirect_add`, `rankweb_seo_cut`, `rankweb_seo_item_description` and `rankweb_rank_math_redirect` (each still guarded by `function_exists`, same fallbacks as before) instead of the earlier `sourceweb_` names.
- The five failures that were there before (DirectoryWeb's listing fields, mid-change) are unchanged.

## 0.4.0

- No code written for one site is in the plugin any more.
- Alert emails are now actions and a filter: `sourceweb_ingest_problems`, `sourceweb_workers_problems` and `sourceweb_relevance_alert` (the dashboard notice for held items is still stored). SourceWeb sends no email itself. The relevance-alert route answers `noted` instead of `email off`.
- Neutral defaults, with a filter for a site to supply its own: starter sources (`sourceweb_starter_sources`, empty), relay allow list (`sourceweb_relay_default_hosts`, empty; the earlier `RELAY_DEFAULT` constant is now that function), legal hosts for Legal Watch (`sourceweb_legal_hosts`; the earlier `LEGAL_HOSTS` constant is now that function), issuers (`sourceweb_issuers_base`, `sourceweb_issuer_short_defaults`; the built-in list names no particular body), blocked and allowed publishers and the keyword lists seeded on a new site (`sourceweb_default_blocked_publishers`, `sourceweb_default_allowed_publishers`; the keyword lists start empty), and the workers' repository for the links on the Workers screen (`sourceweb_workers_repo`; no links when none is named). A site that already has these options stored is unchanged.
- The auto-review reason reads "not clearly about this site's subject".
- Their file-reading tests moved with them.
- `languages/sourceweb.pot` is regenerated (it was last built on 13 Nov and still carried the old text domain).

## 0.3.1

- No visible text names a particular site: alert email subjects and bodies use the site name (`get_bloginfo('name')`), the Site Health badge reads SourceWeb, the Press keyword help says "coverage of this site", and the Settings switch is labelled "Site-specific extras". Option and filter names are unchanged.

## 0.3.0

- Every change is a POST to `admin-post.php` with a capability check (`manage_sourceweb` for To review and Enrichment review, administrators for the rest) and a nonce; a GET only reads. A one-line notice after a change is kept in a 60-second per-user transient, never in the address.
- The fallback To review table no longer approves or rejects through a link (it changed data by GET); it posts forms.
- New file `tests/SourceWebScreensTest.php` (144 checks): every handler is POST-only, checks the capability first, then a nonce named after its action; the keyword, press and route saves; a route's stored test can never come from the form.

## 0.2.8

- The text domain is `sourceweb` everywhere, including the screens built in JavaScript (about 760 strings still said `sourceweb-sourcing`), and the translation template is now `languages/sourceweb.pot`. No behaviour changes.

## 0.2.7

- Corrects the readme: it listed 'retry backoff state' and 'worker/feed retry backoff', but the backoff code is not called, so there is no retry backoff. No behaviour changes.

## 0.2.6

- The worker routes (ingest, relevance, same story, relay, summaries, sourcing policy, heartbeat, AI usage) now need the SourceWeb capability or administrator rights instead of `edit_posts`. Routes that required an application password still do.
- Nothing is published without a person unless Publishing is ticked in SourceWeb → Settings (off by default): opportunities, backfill items and auto-review included. Sites that relied on auto-publishing must tick it.
- Ingest answers with an error instead of inserting when the site has no `sourceweb_news`, `sourceweb_legal`, `sourceweb_listing` or `sourceweb_opportunity` content type.
- `sourceweb/v1/ai-keys` returns full keys only to a worker signed in with an application password; any other caller gets them masked.

## 0.2.5

- Stops loading the unfinished open-model consent and source-quality code that 0.2.4 shipped by mistake. It added two admin-only REST routes and no visible feature.

## 0.2.4

- The "Upgrade to Premium" link is gone from the Plugins screen.
- A site whose workers have never reported no longer shows "Ingestion needs attention" or "Late" for every worker; alarms start after the first report.

## 0.2.2

- The WordPress.org build still omits it.

## 0.2.1

- Places: with no place available the Routes card says so and "Add a route" is off, instead of an empty "Send to" list.

## 0.2.0

- Places tab: routes (a boolean expression sends an item to a place, first match wins), per-place enhancements, a source-type registry, and a read-out of what each place says back.
- Closed loop: a source with 10 or more decisions and under 30% accepted is flagged "Review this source". Nothing is blocked automatically.
- AI keys are ordered by job (relevance, summary, rewrite, titles, search); the paid providers are removed.
- Workers: an "All workers" table (the union of registered and reported workers); the registry is down to the 12 workflows in use.
- Rejected: a manual re-check of the newest published items against the current rules. Nothing is changed.
- A CI check compares the workers registry with the workers repository.

## 0.1.0

- Standalone release with native admin UI fallback, domain trust overrides, and feed tag exclusions. (Corrected in 0.2.7: 'worker/feed retry backoff' was listed here but nothing calls the backoff code.)
