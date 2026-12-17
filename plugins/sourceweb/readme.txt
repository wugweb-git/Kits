=== SourceWeb ===
Contributors: wugweb
Tags: news, sources, feeds, curation, ai
Requires at least: 7.1
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 0.8.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Brings in items from sources you define, checks them against your rules and queues them for review, then sends them to the places you choose.

== Description ==

SourceWeb decides what comes into your site and lets your editorial team review it from a dedicated SourceWeb admin menu.

* **Sources:** Manage publisher hosts with trust status (allowed, neutral, or blocked), feeds, optional relay settings, and locally cached site icons. Types are your own: a name and the content type each lands in.
* **Keywords & Rules:** Configure include, context, and exclude keyword lists alongside per-section rules, domain trust overrides, and feed tag exclusions. Coverage lists what the workers look for (press, a product, anything you name).
* **Review Queues:** Approve, publish, or reject incoming items and enrichment proposals in To review and Enrichment review.
* **Reports & Jobs:** Monitor worker heartbeats, rejected items, relay logs, and change logs.
* **Optional AI & Worker Endpoints:** Configure optional AI provider keys with daily caps and REST endpoints for ingestion, relay, relevance, same-story grouping, summaries, and enrichment.

SourceWeb operates on its own with no mandatory plugin dependencies. Adapters add what another plugin's content types need (one for DirectoryWeb today), only when that plugin is active. Its keywords live in its own table; no other plugin's data is read.

**How items arrive.** SourceWeb does not fetch feeds inside WordPress. The list of sources you keep here is read by external workers (scripts run outside your site, for example GitHub Actions), and they send each item to this site's ingest routes (`/wp-json/sourceweb/v1/ingest`) with an application password. Each source has a type from your own list (Sources, Types: a name and the content type it lands in), and Keywords, Coverage lists what the workers look for in the news and on the web (press, mentions of a product, anything you name). Without workers, no items arrive. The workers themselves are not part of this plugin.

**What other plugins add.** Nothing is needed to open a screen: every SourceWeb screen is a plain WordPress admin page (a table or a list with forms). Sources, AI models, To review, Enrichment review, Keywords, Rules, Places, Workers, Rejected, Relay log, Change log and Settings all open and save. What needs setting up is said on the screen: Enrichment review needs a content type with "Fill in details" switched on under Setup, Places (its fields come from that type's own field groups), and search suggestions under Keywords appear only when another plugin sends keywords to SourceWeb. Run now on Workers needs a GitHub token and a workers repository in wp-config.php.

**Who may push items, and what goes live.** The worker routes need the SourceWeb capability (`manage_sourceweb`, held by administrators and by roles that can edit others' posts), or administrator rights; Authors and Contributors cannot use them. Change it with the `sourceweb_ingest_capability` filter. Every item arrives as Pending and waits in To review: nothing is published without a person unless an administrator ticks **Publishing** in SourceWeb → Settings (or a site returns true from the `sourceweb_allow_publish` filter).

**Content types.** SourceWeb does not register content types. Each type under Sources, Types names the content type its items land in; the starting types (News, Legal, Opportunity, Listing) find theirs through the `sourceweb_post_type_roles` filter, and Research lands in Posts. A plugin can add types through the `sourceweb_item_kinds` filter. When the site has no content type for an item's type, the ingest route answers with an error and creates nothing.

**API keys.** AI keys and the Google Places key are stored as saved in the WordPress options table (not encrypted). The admin screens and REST routes show a key only as its last four characters. The one route that returns the full keys, `/wp-json/sourceweb/v1/ai-keys`, does so only to a worker signed in with an application password; any other caller gets them masked.

= Search data (optional) =

SourceWeb has no search data of its own. When a search tool provides figures, SourceWeb shows a **Search value** column on Sources (impressions and clicks of a source's published pages over 28 days and 3 months), the keyword's impressions and its pages' impressions and clicks in the keyword results report, and impressions in the Keywords list. With no provider none of that appears and nothing else changes.

* **Who provides it.** Any plugin can, through three WordPress filters (documented in `ARCHITECTURE.md`): `sourceweb_search_providers` (who answers, an id and a label), `sourceweb_search_page_metrics` (path to impressions and clicks, windows `28d` and `3m`) and `sourceweb_search_keyword_metrics` (keyword to impressions, clicks and position). The existing filter `sourceweb_search_demand_terms` still feeds keyword suggestions. A path is the page's address without host, query or fragment (a trailing slash does not matter); a keyword is in SourceWeb's normal form (lower case, punctuation and plurals folded). SourceWeb casts every figure to a whole number or a decimal and never uses an answer as HTML.
* **Manual import.** SourceWeb itself can answer them. Under **SourceWeb, Settings, Search data** an administrator pastes or uploads a CSV. Page figures: first row `path,impressions,clicks,window`, for example `/news/a-story/,1200,34,28d`. Keyword figures: first row `keyword,impressions,clicks,position,window`, for example `example phrase,900,21,7.4,28d`. The columns may come in any order; `window` is `28d` or `3m`; numbers are plain whole numbers (position may have decimals, 0 to 1000); clicks cannot be more than impressions; a page or keyword appears once per window; up to 5,000 rows and 1 MB. One bad row refuses the whole file and says which. An import replaces what was stored for that kind; the screen shows the row count, when it was last updated, and a Clear button. The rows are kept in the option `sourceweb_search_manual` and are deleted on uninstall when the data-delete switch is on.
* **Several providers.** The first provider to give a page or keyword wins; the manual import fills only what the others lack, so a live provider always wins over pasted rows. Settings lists every provider ("Search data: provided by ...", or "none connected").

== Installation ==

1. Upload the `sourceweb` folder to `/wp-content/plugins/`, or install the `sourceweb.zip` package via **Plugins → Add New → Upload Plugin**.
2. Activate **SourceWeb** on the **Plugins** screen.
3. Open **SourceWeb** in the WordPress admin menu to configure sources, rules, and optional API keys.

== Frequently Asked Questions ==

= Does SourceWeb require other plugins? =

No. SourceWeb installs and operates independently with native WordPress admin screens. If DirectoryWeb is active, its adapter adds DirectoryWeb's listings and the fields DirectoryWeb declares.

= What happens if no AI or external API keys are configured? =

SourceWeb works without external AI keys. Feed management, domain trust overrides, keyword filtering, and manual review queues continue operating normally; optional AI and live-enrichment features remain inactive until configured.

== External services ==

SourceWeb may connect to external services only when the corresponding feature or administrator configuration is enabled:

* **Configured RSS/Atom Feeds & Publisher Websites:** Fetches feed entries, article metadata (`og:image`), site icons, and public PDFs from feed and publisher URLs configured by the site administrator.
* **Openverse API (`https://api.openverse.org/`):** When CC0 fallback image search is enabled, sends search keywords to retrieve public-domain/CC0 image metadata. Terms & Privacy: [https://openverse.org/](https://openverse.org/).
* **DOI / Crossref (`https://doi.org/`):** When resolving research paper citations by DOI, sends the DOI identifier to retrieve bibliographic metadata. Terms: [https://www.crossref.org/services/metadata-retrieval/](https://www.crossref.org/services/metadata-retrieval/).
* **Google Places API (`https://places.googleapis.com/`):** Only when a Google Places API key is configured and live place details are requested, sends the stored Place ID to retrieve business hours and contact details. Terms & Privacy: [https://policies.google.com/privacy](https://policies.google.com/privacy).
* **Google favicon service (`https://www.google.com/s2/favicons`):** When a publisher's site icon is cached, sends the publisher's host name (then tries `https://<host>/favicon.ico` on the publisher's own site). Only public host names are asked; the `sourceweb_favicon_hosts` filter limits it to a list and `sourceweb_favicon_third_party` can turn the Google service off.
* **Image hosts and YouTube thumbnails (`https://i.ytimg.com/`):** When an item's picture is checked or a copy is kept, requests the page, its `og:image` and the image from the publisher's own host or from the host named in the page; a YouTube link uses its thumbnail from `i.ytimg.com`.
* **AI endpoint configured by the administrator:** SourceWeb contains no AI provider, address, model or key. Only when an administrator enters an AI connection (a label, an OpenAI-compatible address, a model name and a key) on the AI models tab, SourceWeb sends a short test prompt to that address with that key, and the workers (not WordPress) later send article text and prompts to it. A tool connection (a label, an address and a key) is not tested; the workers call it. Everything is stored in this site's options and nothing is shared between sites. The terms of service and privacy policy are those of the provider whose address the administrator entered.
* **WordPress AI client (Settings > Connectors):** When WordPress's AI client (WordPress 7.0 or later) has a text connection set up under Settings > Connectors, SourceWeb's own text tasks use it and send article text and prompts to the provider chosen there; the plugin stores no key for it, and an optional model preference is only a hint to the client. The terms of service and privacy policy are those of that provider. Where the client is switched off or has no text connection, nothing is sent through it, and nothing is sent at all unless an administrator has entered a connection as above.
* **GitHub Actions, the workers repository (`https://api.github.com/`):** Only when an administrator adds a GitHub token and the workers repository to wp-config.php and presses Run now on a worker, sends the workflow's file name and its inputs, with the token, to start that workflow. Nothing is sent otherwise. Terms & Privacy: [https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement](https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement).
* **Configured Worker Relay:** Only when an administrator configures a relay worker URL, forwards fetch requests through that endpoint.
* **More from Kits page (no request):** the "More from Kits" page lists the other Wugweb plugins and links to their public pages. Viewing it makes no request and installs nothing; for a plugin that is already installed, an administrator can activate it (a local WordPress action).

== Uninstall ==

Deleting the plugin deletes no data by default: sources, keywords, rules, review queues, logs, AI model settings, and media library icons stay intact. To remove SourceWeb's own options, schedules, and enrichment table on deletion, enable **Delete this plugin's data when it is deleted** under **SourceWeb → Settings**.

== Screenshots ==

1. The Dashboard, with counts of items waiting for review, refused items, allowed sources and workers on time, and the pipeline charts.
2. To review: four demo items held by the automatic checks, each with the reason it was held and publish and reject buttons.
3. Connected services, a screen from an earlier version that has since been removed: the workers, Google Maps, enrichment sources, AI providers and relay SourceWeb works with.
4. Sources: publishers with their status (Allowed, Neutral or Blocked), short name and quick actions.
5. Keywords: the Include, Context, Exclude, Search and Press words the relevance check uses. The picture is from an earlier version and still shows the Topic role, which was removed in 0.8.0.
6. Workers: one row per scheduled workflow, with its group, workflow file, schedule and a run now button.

== Credits ==

Icons: the shapes follow Lucide (https://lucide.dev), copyright the Lucide Contributors, ISC licence (GPL-compatible); the licence text is in LICENSE-icons.txt. No third-party brand logos are bundled: sources and AI models get a neutral monogram.

== Changelog ==

= 0.8.0 =
* Licence: GPLv3 or later (was GPLv2 or later).
* Source types are your own (Sources, Types: a name and the content type it lands in), and Keywords, Coverage replaces Press coverage: rename it, or add any other coverage with its own queries, interval and type. Setup is the second tab.
* Filling in entries works for any content type: switch on "Fill in details" for a place under Setup, Places. The fields come from that type's own field groups; DirectoryWeb's listings and fields come through an adapter when DirectoryWeb is active.
* One shared admin layout: the same header (name, meta line, one row of icon tabs), shared tokens, icons, buttons, pills, tables, forms, toasts and charts, all left-aligned. The plugin stands alone, with no shared core plugin. The WordPress.org build loads without the update-info file.
* Search data (optional): an external handshake of three WordPress filters, so the Search value column on Sources, the keyword impressions in the keyword results report and the Keywords list, and the keyword suggestions can use figures from any search tool. SourceWeb calls no other plugin and shows none of it without a provider. A built-in Manual import (SourceWeb, Settings, Search data) takes a CSV of page or keyword figures.
* Tenant-neutral clean-up: the postal-code reader, place matching against a government place file, the animal keyword role (Topic) and the enrichment fields for one kind of organisation (emergency number, registration type, animals helped, areas served, payment ID, adopt link, state and district) are removed. SourceWeb finds and reviews items and enriches listings for any niche and country; a site supplies places through the filters `sourceweb_title_places` and `sourceweb_summary_places` and the action `sourceweb_ingest_place`, and service names through `sourceweb_enrich_service_map`. An item is kept when it has an Include word (and a Context word when that list has words) and no Exclude word. No migration is provided.

= 0.7.5 =
* Plugin Check clean-up: hook names, variables and request-method reads carry the plugin's own prefix, and the update code no longer touches WordPress's update cache.

= 0.7.4 =
* Checks for its own updates from the registry.

= 0.7.3 =
* The menu item Overview reads Dashboard and AI models comes before Places, so the WordPress tab bar and the header agree and the bar is hidden. A failed Add place scrolls the message into view. Checkboxes and radios in labels have a 24px hit area.

= 0.7.2 =
* The Dashboard and Workers verdicts say "waiting for the first report" instead of "no problems" before any worker has reported. Narrower bars in the pipeline chart.

= 0.7.1 =
* The Plugins screen now shows Version, By, View details (Description, Installation, FAQ, Changelog, Screenshots, Reviews), Getting Started and Documentation for this plugin, and the plugin carries its screenshots. The Run now notice names SOURCEWEB_GITHUB_TOKEN and SOURCEWEB_WORKERS_REPO. Singular and plural item labels.

= 0.7.0 =
* A new More from Kits page lists the other Wugweb plugins (direct build only).

= 0.6.0 =
* GitHub's API is listed under External services (called only when Run now is pressed).

= 0.5.0 =
* The Places screen can add a place and remove one a route does not use.
* Site icons are fetched only from public host names; `sourceweb_favicon_hosts` can limit them to a list and `sourceweb_favicon_third_party` can turn Google's favicon service off.

= 0.4.1 =
* The second pass of taking site-specific code out of the plugin.
* Post types by role. SourceWeb no longer names any site's content types. New `includes/models/post-type-roles.php`: the filter `sourceweb_post_type_roles` (role => post type; roles news, library, campaign, opportunity, listing, press, social; default empty) and the helpers `sourceweb_type( $role )`, `sourceweb_is_type( $type, $role )`, `sourceweb_is_any_type()`, `sourceweb_types( $roles )`, `sourceweb_types_with()`, `sourceweb_item_types()` and `sourceweb_sql_in_types( $column, $types )` (a quoted `IN (...)` list, or `1=0` when there are none). The listing role comes from DirectoryWeb's `directoryweb_post_type()` when that plugin is active. A role with no type is "not applicable": no query, no notice, no empty `IN ()`.
* The constants that held slugs became functions built from the roles: `REVIEW_TYPES` is `sourceweb_review_types()`, `RELEVANCE_TYPES` is `sourceweb_relevance_types()`, `SAME_STORY_TYPES` is `sourceweb_same_story_types()`, `RULES_SUMMARY_ALIAS`, `RULES_SUMMARY_INHERIT` and `RULES_WORKER_TYPES` are `sourceweb_rules_summary_alias()`, `sourceweb_rules_summary_inherit()` and `sourceweb_rules_worker_types()`, and `SOURCING_PUSH_SECTION` is `sourceweb_sourcing_push_section()`. Hooks that were added at load time for each type (bulk Publish, the Review column, the post meta for the publisher image switch) are added on `init`. `wp aw news-titles apply --type` is now `news` or `press`.
* The Directory enrichment is generic again. New neutral filters: `sourceweb_enrich_sources`, `sourceweb_enrich_fields`, `sourceweb_enrich_claim_fields`, `sourceweb_enrich_listing_payload`, `sourceweb_enrich_queue_steps`, `sourceweb_enrich_index_item`, `sourceweb_enrich_cleanup_item` and `sourceweb_enrich_duplicate_keys`. Stored meta keys and source keys are unchanged.
* `tools/validate/check-visible-brand.py` passes for SourceWeb with an empty allowlist.
* The five failures that were there before (DirectoryWeb's listing fields, mid-change) are unchanged.

= 0.4.0 =
* No code written for one site is in the plugin any more.
* Alert emails are now actions and a filter: `sourceweb_ingest_problems`, `sourceweb_workers_problems` and `sourceweb_relevance_alert` (the dashboard notice for held items is still stored). SourceWeb sends no email itself. The relevance-alert route answers `noted` instead of `email off`.
* Neutral defaults, with a filter for a site to supply its own: starter sources (`sourceweb_starter_sources`, empty), relay allow list (`sourceweb_relay_default_hosts`, empty; the earlier `RELAY_DEFAULT` constant is now that function), legal hosts for Legal Watch (`sourceweb_legal_hosts`; the earlier `LEGAL_HOSTS` constant is now that function), issuers (`sourceweb_issuers_base`, `sourceweb_issuer_short_defaults`; the built-in list names no particular body), blocked and allowed publishers and the keyword lists seeded on a new site (`sourceweb_default_blocked_publishers`, `sourceweb_default_allowed_publishers`; the keyword lists start empty), and the workers' repository for the links on the Workers screen (`sourceweb_workers_repo`; no links when none is named). A site that already has these options stored is unchanged.
* The auto-review reason reads "not clearly about this site's subject".
* Their file-reading tests moved with them.
* `languages/sourceweb.pot` is regenerated (it was last built on 13 Nov and still carried the old text domain).

= 0.3.1 =
* No visible text names a particular site any more: the alert emails (ingestion, workers, relevance) use the site's own name in the subject and first line, the Site Health badge reads SourceWeb, the Press keyword help says "coverage of this site", and the Settings switch is labelled "Site-specific extras" (same option and filter as before).

= 0.3.0 =
* Every change on these screens is a POST with a capability check and a nonce; reading is by GET and changes nothing. Notices are kept in a short-lived per-user transient, not in the address.
* The old To review table on the fallback page approved and rejected through a link (a change by GET). It is replaced by forms.

= 0.2.8 =
* No behaviour changes.

= 0.2.7 =
* Corrects the readme: it listed 'retry backoff state' and 'worker/feed retry backoff', but the backoff code is not called, so there is no retry backoff. No behaviour changes.

= 0.2.6 =
* The worker routes (ingest, relevance, same story, relay, summaries, sourcing policy, heartbeat, AI usage) now need the SourceWeb capability or administrator rights instead of `edit_posts`. The routes that required an application password still do.
* Nothing is published without a person unless **Publishing** is ticked in SourceWeb → Settings (off by default). This includes opportunities, backfill items and auto-review. Sites that relied on auto-publishing must tick it.

= 0.2.5 =
* Stops loading the unfinished open-model consent and source-quality code that 0.2.4 shipped by mistake. It added two admin-only REST routes and no visible feature. Any consent value saved through them is ignored.

= 0.2.4 =
* The "Upgrade to Premium" link is gone from the Plugins screen.
* A site whose workers have never reported no longer shows "Ingestion needs attention" or "Late" for every worker; alarms start after the first report.

= 0.2.2 =
* The direct (non-WordPress.org) build carries an Update URI header. The WordPress.org build omits it.

= 0.2.1 =
* Places: with no place available the Routes card says so and "Add a route" is off, instead of an empty "Send to" list.

= 0.2.0 =
* Places tab: routes (a boolean expression sends an item to a place, first match wins), per-place enhancements, a source-type registry, and a read-out of what each place says back.
* Closed loop: a source with 10 or more decisions and under 30% accepted is flagged "Review this source". Nothing is blocked automatically.
* AI keys are ordered by job (relevance, summary, rewrite, titles, search); the paid providers are removed.
* Workers: an "All workers" table (the union of registered and reported workers); the registry is down to the 12 workflows in use.
* Rejected: a manual re-check of the newest published items against the current rules. Nothing is changed.
* A CI check compares the workers registry with the workers repository.

= 0.1.0 =
* Standalone release with native admin UI fallback, domain trust overrides, and feed tag exclusions. (Corrected in 0.2.7: this entry also said 'worker/feed retry backoff'. The backoff code exists but nothing calls it, so there is no retry backoff.)

== Upgrade Notice ==

= 0.8.0 =
New shared admin layout, your own source types and coverage, and the licence is now GPLv3 or later.

= 0.7.5 =
Hook names and variables now carry the plugin prefix.

= 0.7.4 =
Checks for its own updates from the registry.

= 0.1.0 =
Initial standalone release of SourceWeb.
