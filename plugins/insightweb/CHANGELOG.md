# InsightWeb changelog

Each version's notes also sit in `readme.txt`. Newest first.

## Unreleased

- The seven numbers are stored only in InsightWeb's own option `insightweb_numbers`. InsightWeb no longer writes RankWeb's `rankweb_seo_settings` (Save, carry-over and uninstall); numbers an earlier version kept there under `search-insights` are read until the first Save. One rule for every plugin replaces `tests/no-sourceweb-reference-test.php`: `tests/cross-plugin-rule-test.php` (another plugin only through its hooks, guarded public functions, guarded constants or classes, or WordPress data; never its options written or its tables).
- Settings → Content types (`admin/sections/settings/content-types.php`, option `insightweb_content_roles`): the owner picks which registered post type plays each role (news, library, campaign, opportunity, listing, press) and which taxonomy marks campaign content. The choices are what WordPress has registered (`get_post_types` / `get_taxonomies`, `show_ui`); the site's default (DirectoryWeb's listing type, the `insightweb_post_type_roles` and `insightweb_campaign_taxonomy` filters) is shown first and used until saved. This is the WordPress way, checked against the Plugin Handbook and Yoast, Rank Math, AIOSEO, WooCommerce, Site Kit, WPForms, SCF and The Events Calendar: read the core registry, no private copy, optional plugins detected with `function_exists` / `class_exists`, no writes into another plugin's settings.
- Campaigns: every post type the campaign taxonomy is on counts as campaign content (`insightweb_si_campaign_types()`); a site with no campaign type uses ordinary pages.
- Recommendations tab (`admin/pages/recommendations.php`, `includes/functions/recommendation-log.php`, option `insightweb_rec_log`): Open, Done, Checked and Rejected views. Mark done keeps that day's figures; 28 days later (daily job and on opening the tab) the same figures are read again and the result is Helped, No change or Worse; Reject keeps a reason and can be put back. A track record line counts the results per kind. The Overview box shows the top five open ones and "View all". Tests: `tests/rec-verdict-test.php`.
- Google Trends read by the site (`includes/integrations/trends.php`), daily event `insightweb_trends` at 06:45. Connection `trends_rss` (no key, off by default): `trends.google.com/trending/rss?geo=<country>`, parsed with SimpleXML (`LIBXML_NONET`), kept when the term names a topic or keyword and has no exclude word, as Rising source `trends_rss` with obs `traffic`. Connection `serpapi` (key `INSIGHTWEB_SERPAPI_KEY`, off by default): `engine=google_trends`, TIMESERIES 12 months for the interest list in batches of four beside the anchor (anchor = 100; with no anchor set, the first interest keyword), monthly, as `trends_interest:index`; RELATED_QUERIES rising for five keywords, weekly, as `trends_related`. Both go through `insightweb_si_rising_receive()`, so a source the worker sent recently is not asked again until due. Key test: `serpapi.com/account.json` (no searches used). Tests: `tests/trends-test.php`. Not exercised: the real feed and a real SerpApi key.
- Bright Data (`includes/integrations/brightdata.php`), connection `brightdata`, keys `INSIGHTWEB_BRIGHTDATA_KEY` and `INSIGHTWEB_BRIGHTDATA_ZONE` (empty: `serp_api1`), off by default: POST `api.brightdata.com/request` with a `trends/explore` address and `brd_trends=timeseries&brd_json=1`. TIMESERIES `value[i]` matched to the i-th keyword and scaled to the anchor; fewer series than keywords stores nothing. RELATED_QUERIES: the list with `%` or Breakout figures, as `trends_related`. Runs from `insightweb_trends` after SerpApi, only while a source is still due.
- Glimpse (`includes/integrations/glimpse.php`), connection `glimpse`, key `INSIGHTWEB_GLIMPSE_KEY`, off by default: GET `enterprise.meetglimpse.com/v1/interest_enriched` (`apikey` header, `resolution=monthly`), once a month, one request per interest keyword (up to 40). Stored as obs `glimpse`/`volume`/`month`, the last 12 months that are over. The score (`compute.php`) and the Keywords table Volume column read `kp` and `glimpse`. Not exercised: a real Bright Data or Glimpse key; Glimpse's answer shape is not in its docs, so the reader accepts several.
- Fix: Settings → Keys refuses a value that is not an https address in an address field (`kind` url), keeping what was saved. An API key pasted into the AI address field had been kept as the address, so the AI connection stayed off.

## 1.6.0 (30 Nov 2026)

- Google service account (`includes/integrations/google-sa.php`): an RS256 JWT signed with `openssl_sign()`, exchanged at oauth2.googleapis.com with read-only scopes, token cached 50 minutes. The key is sealed with sodium (key from `wp_salt( 'auth' )`, option not autoloaded) or read from `INSIGHTWEB_GOOGLE_SA_FILE`. An adapter answers Site Kit's `get_data( 'searchanalytics' | 'report' )`, so every reader works unchanged; URL Inspection, Discover and News go through it too. Site Kit stays the fallback. Tests: `tests/google-sa-test.php`. Not exercised: a real Google project.
- One form per page: `insightweb_si_path()` lowercases the host and follows the permalink slash rule (filter `insightweb_si_trailing_slash`); file addresses and patterns are left alone. Job `insightweb_path_merge` merges stored Search Console rows of one page (clicks and impressions summed, position weighted by impressions). Tests: `tests/path-form-test.php`.
- Imports `ai_citations` and `prompt_panel` (`includes/imports/ai-imports.php`), any source by column names (filter `insightweb_si_ai_import_aliases`); new Import hooks `insightweb_si_import_read_pre`, `insightweb_si_import_plain_kinds`, `insightweb_si_import_detect_pre`. Overview box "AI citations". Tests: `tests/ai-imports-test.php`. Not exercised: real Bing AI Performance and Search Console Generative AI files.
- Striking distance: `INSIGHTWEB_SI_QUICK_FROM` (4) and `INSIGHTWEB_SI_QUICK_TO` (20); "too few impressions" under `INSIGHTWEB_SI_QUICK_MIN`; click rate under half the site's own median at that position (`insightweb_si_ctr_curve()`).
- Site notes (`includes/functions/site-notes.php`): stored in obs (src note), dashed markers on the Overview chart.

## 1.5.0 (29 Nov 2026)

- Licence is now GPL-3.0-or-later (`https://www.gnu.org/licenses/gpl-3.0.html`) in the plugin header, `readme.txt` and `composer.json`; copyright "Copyright (C) 2020-2026, Wugweb | Digital Experience Agency". The bundled PDF.js (Apache 2.0) and the Lucide-based icons (ISC) are GPLv3-compatible.
- Admin CSS audit (`tools/build/vanilla-css/extras/insightweb.admin.css`, built into `assets/admin.css`): list-table body cells now get the tighter side padding the stylesheet meant to give them (a more specific rule had won); five rules that later rules cancelled are removed; the Connections key-row rules, defined three times, are one set; four undefined tokens (`--insightweb-radius`, `-shadow-2`, `-pad-2`, `-muted`) replaced by the real ones; a hard-coded border width and focus colour now use tokens.
- Files and folders reorganised, with no change to behaviour or stored names: the standard layout (`includes/{core,settings,db,models,functions,integrations,imports,rest,cron,cli}`, `admin/{pages,dashboard,settings-ui,views,tables,ajax}`, `public/`, `assets/admin/`), files named for their role without the plugin prefix (only class files keep `class-insightweb-`), and the menu, header, tab bar, assets and Overview box loader moved out of the main page into their own files under `admin/`. No function, option, table, hook or REST name changed.
- Settings is shorter and no longer repeats itself: Schedule and Action list are one section ("Schedule and run now", a Run button on each job), Settings is split into tabs (Connections, Schedule, Numbers, Import, Reports and counting, Data) with nothing folded, each service's key is entered in its own Connections row (Service Credentials is now "Other keys", only keys no row owns), and "Import a file instead" shows only on rows that are not working and on added integrations. The Server tab bot icons event is now removed on uninstall.
- Read an added integration automatically: its row has "Read automatically" (address, GET or POST, optional JSON body, where the results are, which field is the keyword, position, page, date, clicks, impressions). Fetch sample shows the real answer and guesses the fields; nothing is stored until you Save; a daily job (`insightweb_reader_run`) then writes the rows through the same functions the importers use. The key goes in the integration's header or as Bearer and never appears in an error. Tests: `tests/rest-reader-test.php`. Not exercised: a real service.
- One Import screen (Settings → Import, `#iw-import`; `?kind=<slug>` preselects a type) for every import: paste or file, type found from the columns, a preview with counts and a reason for each skipped row, and nothing stored until Confirm. Reads comma, semicolon, tab and bar files, UTF-16 and Windows-1252, quoted cells with line breaks, JSON lists, headers that do not say "keyword", and `1.900` as one thousand nine hundred. New kinds: Semrush, keyword list (added to the Check list), backlinks (Search Console Links). A PDF is read in the browser with a bundled PDF.js 4.10.38 (Apache-2.0, `assets/pdfjs`, unmodified) and goes through the same preview; the server never receives it and nothing is fetched. Fixes: size-limit errors now say the limits, the result notice showed twice, Links import refused files by MIME type. Tests: `tests/import-test.php`. Not exercised: a real multi-page or scanned Semrush PDF.
- Carry-over of the earlier stored names (`includes/core/migrate.php`). 1.5.0 renamed the stored names from `aw_si_*` to `insightweb_*` (tables `{prefix}aw_si_keywords`, `kw_map`, `kw_pages`, `obs`, `rising`, `links`, `scores`, `visits`; the options of the runs, queues, cursors, checklist, coverage and link reads; the `AW_` keys inside `insightweb_numbers` and `insightweb_keys` became `INSIGHTWEB_`) with no migration, so a site holding data under the old names loaded an empty plugin. On the first admin request after an update, before the installer, it copies each old table's rows to the new table on the columns both have, only when the new table has no rows; copies each old option only when the new name is absent or empty; and adds the `INSIGHTWEB_` twin of every `AW_` key beside the old one. It never drops, renames or overwrites; it does nothing when `insightweb_off` is set (data deleted by the owner); it sets `insightweb_migrated` only when nothing is waiting for a table, so it is safe to run again. Left alone on purpose: schema markers, caches and transients, user screen options, cron events, and RankWeb's `aw_seo_settings`. Filters `insightweb_migrate_tables` and `insightweb_migrate_options`. Test: `tests/migrate-wp-test.php` (a WordPress site; row counts before and after, second run copies nothing).
- Correction: the 1.4.4 line "Nothing stored changes" held for that version only. The 1.5.0 renaming did change stored names (above); until this carry-over ships, a site with data under the old names shows an empty plugin.
- Recommendations box on the Overview (`includes/scoring/insightweb-recommendations.php`): striking distance (positions 8–20, ordered by the keyword score in `score.php`), low click rate (top-10 page far below the usual rate), duplicate address (slash, case, index file). The box is added in `insightweb_si_overview_boxes()` right after Priorities (callback `insightweb_si_box_recommendations()`); the items by `insightweb_recommendations`.
- AI adapter `insightweb_ai_generate_text( string $prompt )` (`includes/integrations/ai.php`): WordPress's AI client first, else the address, model and key an administrator saved under Settings → Keys (an "AI" connection). Returns text, a WP_Error, or null when nothing is set up (the feature is then hidden). Only the "Explain with AI" button calls it; the notice beside it says what is sent; External services in `readme.txt` lists it.
- Skills tab (`admin/insightweb-skills.php`): one page that lists everything InsightWeb does by itself or when asked (collecting, calculating, AI, reports, imports, and the features that are off until switched on): what exactly happens, why, when it runs, what it reads, what it stores, what leaves the site, and the file that does it. It only describes; it runs nothing and sends nothing. Entries are written by hand from the code and can be changed with the filter `insightweb_skills`. Test: `tests/run.php` (every entry complete, ids unique, every named file exists).
- Tests: `tests/run.php` (recommendations, adapter), `tests/migrate-wp-test.php`.

- One shared admin layout: the same header (name, meta line, one row of icon tabs), shared tokens, icons, buttons, pills, tables, forms, toasts and charts, all left-aligned. The plugin stands alone, with no shared core plugin. The WordPress.org build loads without the update-info file.


- InsightWeb is a search data provider for other plugins, by WordPress filters only (`includes/integrations/handshake.php`, loaded from `insightweb.php`). It hooks `sourceweb_search_providers` (lists itself only when the Search Insights tables exist and a Search Console import has succeeded), `sourceweb_search_page_metrics` (page impressions and clicks for `28d` and `3m` from the daily page rows; answered only while the last import is within 28 days; either trailing-slash spelling of a path finds its row; an earlier provider's row is never overwritten), `sourceweb_search_keyword_metrics` (impressions, clicks, position from the keyword table's 28-day columns, `28d` only) and `sourceweb_search_demand_terms` (keywords with 20 or more impressions in 28 days, English, brand flagged; the feed that plugin used to read from InsightWeb's tables). The file names no function, constant or table of that plugin, only the four filter names. Tests: `tests/sourceweb-handshake-test.php` (the answers from fixture rows, and not listed when not ready) and `tests/no-sourceweb-reference-test.php` (nothing but those four names, with the older soft links listed by file so the list can only shrink).
- Removed the "Animal" keyword role (bit 32; the bit stays unused and is not renumbered) from the role lists, filters, labels, the worker role slugs and the Include/Context grouping, and all Hindi and Hinglish handling: language detection (`insightweb_si_lang()`), the Devanagari and Hindi word lists, the language filter and column on the Keywords list, the English-only check on Sourcing and Press roles and the "not English" Rising refusals. The keyword table no longer has a language column in new installs (existing tables keep theirs, unused). No migration. Also removed the empty species word list and its filter `insightweb_si_species`, the India district lookup in `insightweb_si_is_place()`, and country and niche wording from comments, labels and examples. Tests updated; not run on a live WordPress with data.
- No site addresses or market in the plugin: the PageSpeed sample, the crawl check's pages, the content-class paths of the scoring ladder, the News paths, the owner's-own-subject paths and the Rising market are filters with neutral defaults (the home page, the blog page, the public archives; the site language and time zone). Filters: insightweb_si_psi_fixed_paths, insightweb_si_psi_place_slugs, insightweb_si_crawl_paths, insightweb_si_crawl_resource_path, insightweb_si_page_class_paths, insightweb_si_news_paths, insightweb_si_subject_paths, insightweb_si_library_link, insightweb_si_rising_market. The Rising lists the worker reads carry a market block, and the live position check asks Google for that market.
- The Daily jobs headline comes from one function and says what the sources did ("No source has run yet", "4 of 9 have run", "2 need attention: 5 of 9 have run, 2 failing", "All working" only when every source ran).
- The Last Search Console import tile never says "Never" beside figures: it says the time was not recorded and names the date the figures run to.
- The country choice now also splits Top pages and Top searches: the daily run stores date + country + page and date + country + query as metrics cp and cq (each day's 500 most-shown rows; searches only when they already have a keyword record), schema version 4, and the country route returns the lists. Lists cover stored rows, so they may not add up to the country totals.

## 1.4.4

- Constants carry the plugin's own prefix: every site-set constant (the eight numbers, the service keys, the score floor) is now INSIGHTWEB_*; wp-config.php and site code that set the earlier names map them to these. Option values keep their earlier key names (corrected: see 1.5.0; the 1.5.0 renaming did change stored names). The post types of the focus-keyphrase sync come from the filter insightweb_seo_item_types.

## 1.4.0

- A new More from Kits page lists the other Wugweb plugins with their release version and lets an administrator install and activate one (direct build only; nothing is requested until Install is clicked; the download is checked against its SHA-256; not in the WordPress.org build).

## 1.3.0

- The Dashboard by country. The daily Search Console run asks once more for date + country and stores those rows (metric `c`, the three-letter code in the page column; a failure of that one request does not lose the day's other rows). Site Kit's Search Console call has no country filter (it filters by page only, checked in its source) but passes `dimensions` through, so country is stored as a dimension. The Dashboard has a Country choice (the 40 countries with the most clicks over 90 days); a chosen country shows its clicks, impressions, click rate and position for the range, with the same "compare only with a full window before" rule, and the clicks per day chart. Pages and searches are not split by country, and the lists are hidden while a country is chosen.
- New route `insightweb/v1/dashboard/country?code=`; the Dashboard payload has `countries`. Names for common codes are built in; the filter `insightweb_country_names` adds or corrects names, and a code with no name shows as the code.
- Figures start with the first daily run after the update: older days have no country rows, so the first days show fewer stored days (the tile says so).
- Tests: country code, names and stored rows in `tests/run.php`. `src/index.js` and `build/` rebuilt; lint clean. Not run on a live WordPress with Site Kit.

## 1.2.2

- Favicon host check: referring-site icons are fetched only from a public DNS name (no address, no single-label or local-looking name). The filter `insightweb_favicon_hosts` limits it to a list of hosts and their subdomains; `insightweb_favicon_third_party` returns false to stop asking Google's favicon service. A host that fails the check gets the letter fallback.
- Tests: `tests/favicon-hosts-test.php`.
- Not rebuilt: `build/` (no `src/` change).

## 1.2.1


- The plugin no longer names any content type of one site. The scoring ladder's page class, the crawl check, the Request indexing order, the PageSpeed sample, the keyword and Rising title searches and the campaign box ask for a role (news, library, campaign, opportunity, listing) through `includes/post-type-roles.php`; the site says which type plays which role with the new filter `insightweb_post_type_roles` (default: none, so a type-specific step is skipped). The listing role comes from DirectoryWeb's `directoryweb_post_type()` when it is loaded.
- Not rebuilt: `build/` (no `src/` change).

## 1.2.0


- Moved out, unchanged: `includes/search-insights/links-seed.php` and `data/links-2026-11-02.php` (the known-links seed, run through the new action `insightweb_si_links_seed`; markers cleared on the new action `insightweb_si_dropped`); `insightweb_si_vis_migrate()` (the carry-over that kept visitor counting on where the table had rows); the brand regex (now the filter `insightweb_brand_pattern`); the Rising word lists and the GitHub repository link for PHP errors (now filters).
- Neutral defaults: brand pattern from the site name and host; Rising lists and anchor topic empty; the comparison wording is "the anchor topic = 100".

## 1.1.6

- The links seed uses the site name (`get_bloginfo('name')`) for the anchor and note text it writes. Seeding and gating are unchanged.

## 1.1.5

- Overview boxes load four at a time and retry on an error, and the Clarity 401/403 message says how to fix it.

## 1.1.4

- Visitor counting (country and a shortened IP address per day) is now off by default and has a switch under Settings. A site that already held counted rows keeps counting until switched off. Turning it off, or deleting the plugin, deletes its table, the country file and the schedule. What is stored and for how long is now in `readme.txt`.
- External services: added DB-IP (monthly country file), favicon fetching and the real PageSpeed behaviour (the key is optional).
- A missing keyword-map seed file is no longer reported as an error on every daily run.
- The seven numbers are written to RankWeb's option only while RankWeb is active; otherwise to InsightWeb's own option `insightweb_numbers`.

## 1.1.3

- Fix: 1.1.2 loaded the 404 and search logging, which is not ready. It is no longer loaded, and the 404 paths and search terms it stored are removed once.

## 1.1.2

- The "Upgrade to Premium" link is gone from the Plugins screen (there is no premium product).

## 1.1.1

- The direct (non-WordPress.org) build now carries an Update URI header, so the site checks the Kits registry for new versions. The WordPress.org build still omits it.

## 1.1.0

- Tabs follow a fixed order; SourceWeb's tab label is translatable.
- A scheduled report email (weekly or monthly, off by default) with an optional white-label line.

## 1.0.0

- Standalone release with native admin UI fallback, daily telemetry cron, credential status diagnostics, and honest empty-state dashboard tiles.
