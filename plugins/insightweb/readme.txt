=== InsightWeb ===
Contributors: wugweb
Tags: search console, analytics, keywords, pagespeed, seo
Requires at least: 7.1
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.8.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Search Console, GA4, Clarity, PageSpeed, Bing, keywords and trending terms for WordPress sites.

== Description ==

InsightWeb measures how your site performs in search. It reads telemetry data and surfaces prioritized suggestions; it never alters SEO settings, keyphrases, or content.

= Search Insights =

* One record per keyword, with its roles, owning pages, Search Console figures by day, priority, and a suggested action.
* Search Console through Site Kit (daily sync), plus Discover, Google News, and URL Inspection.
* GA4 through Site Kit (read-only), PageSpeed Insights, Microsoft Clarity, and Bing Webmaster, each active only when its key or connection is configured.
* Trending terms, quick wins, conflicts, Backlinks view, crawler access checks, server figures, and a monthly check list.
* Tabs: Overview, Keywords, Recommendations, Trending, Pages, Links, Clarity, Ads, Site Health (Server and Check list), Settings, and More from Kits (direct build only). Settings contains Connections, Schedule, Numbers, Import, Reports and counting, Content types, Data, and Skills. The final tab order can include tabs registered by other plugins through `insightweb_si_tabs`.
* Site Health integration, a WordPress Dashboard widget, and `wp insightweb` WP-CLI commands (`wp insightweb psi-repair --dry-run` shows the PageSpeed monthly repair without changing anything). Site Health also says when InsightWeb's scheduled jobs are overdue, and gives the server cron line that runs them when WP-Cron is switched off or its request to the site is blocked.

= Standalone & Optional Integrations =

* InsightWeb installs and operates without any other plugin. Every tab has a native WordPress admin screen made of core markup, with nonces and capability checks on every form.
* A tab shows figures only once its source is connected or has run: Search Console and GA4 need **Site Kit by Google**, Clarity and Bing need their keys, and the keyword roles and scores read **Rank Math** when it is active. Without them a tab shows an empty state, not an error.
* Optionally integrates with **Site Kit by Google** (Search Console and GA4), **Rank Math** (focus keyword and score sync), **RankWeb**, and **SourceWeb**.
* Optionally answers other plugins' search data filters (`sourceweb_search_providers`, `sourceweb_search_page_metrics`, `sourceweb_search_keyword_metrics`, `sourceweb_search_demand_terms`) from its own Search Console tables, only once a Search Console import has run. A plugin that asks gets page figures (28 days and 3 months), keyword figures (28 days) and demand terms; nothing is sent anywhere, and without an asking plugin nothing changes. InsightWeb calls no function, constant or table of such a plugin.
* Settings numbers are stored in InsightWeb's own option (`insightweb_numbers`). Only while RankWeb is active are they stored in RankWeb's option, as before; InsightWeb writes to no other plugin's option otherwise.

= Privacy: what is stored about visitors =

* **Visitor counting is off by default** (since 1.1.4). Turn it on under InsightWeb → Settings → Reports and counting → Visitor counting. While it is off nothing about visitors is stored, no table is made, and the country file below is not downloaded.
* When on, each front-end request that reaches WordPress (not logged-in users, wp-admin, REST, AJAX, cron or WP-CLI) adds one to a daily count for its country and for its shortened IP address: IPv4 with the last number set to 0, IPv6 cut to its first 48 bits. No full IP address, user agent or cookie is stored. Table: `{prefix}insightweb_visits`. Shortened addresses are deleted after 30 days by the daily job; country counts are kept until you turn the setting off or delete the plugin.
* Turning the setting off deletes the table, the country file and its schedule. Deleting the plugin does the same, whatever the "Delete data" setting says. From 1.2.0 a site that had counted rows under 1.1.x and has not yet chosen must switch counting on under Settings.
* The country comes from the CDN's country header when one is sent, otherwise from a free DB-IP Lite file saved in `wp-content/uploads/insightweb-geo/` (see External services). The look-up happens on your server; no address is sent anywhere.
* Not switched by that setting: the Server tab's per-day counts of named crawlers and of 4xx/5xx answers (path only, no query string, no address or user agent), the per-page counts of AI crawler visits (path only, no query string, the crawler's listed name only, at most 100 paths a kind a day), and counts of searches made on your own site (daily counts per search term; terms that look like an email address or a phone number are dropped). These are kept as daily aggregates.
* **The 404 and search log is off by default.** Turn it on under InsightWeb → Settings → Reports and counting → 404 and search log. When on, the address of each page that was not found (no query string; segments that look like an email or a long token are replaced by [hidden]) and each search typed into your site search (lowercased; email-like or token-like words replaced by [hidden]) are kept with a hit count and the last time seen, in the options `insightweb_404_log` and `insightweb_internal_searches`. At most 100 of each; entries not seen for 90 days are removed; hits are written at most once every five minutes. No IP address, user agent or cookie is stored and nothing is sent anywhere. "Clear the log" empties it; turning the setting off stops new entries; deleting the plugin removes the log whatever the "Delete data" setting says.
* **Record site changes is on by default.** When a page is published, taken down or edited, when plugins, themes or WordPress are updated, a plugin is switched on or off, the theme is switched or a recommendation is marked done, a dated note is kept with the kind of change, the page address and a short label. No user, name or page text is stored and nothing is sent anywhere. Automatic notes are kept 90 days, and notes you add stay until removed on the Overview. Turn it off under InsightWeb → Settings → Reports and counting → Record site changes; it stops new notes.

= Keys =

Clarity, Bing Webmaster, PageSpeed, and Google Alerts keys are configured under **InsightWeb → Settings → Connections**, or as `wp-config.php` constants (which take precedence). Key values are never echoed back in HTML.

= Source code =

Most of the plugin's JavaScript in `assets/` is shipped as authored. The Radix UI enhancement layer is built from `src/radix/` with Vite (`vite.radix.config.mjs`) into the minified `assets/admin/insightweb-radix.js` and `assets/admin/insightweb-radix.css` bundle. The bundled PDF.js in `assets/admin/pdfjs/` is a minified copy of the library, whose source is at https://github.com/mozilla/pdf.js. The plugin's source is public at https://github.com/wugweb-git/Kits/tree/main/plugins/insightweb.

== Installation ==

1. Upload the `insightweb` folder to `/wp-content/plugins/`, or install the `insightweb.zip` package via **Plugins → Add New → Upload Plugin**.
2. Activate **InsightWeb** on the **Plugins** screen.
3. Open **InsightWeb** in the WordPress admin menu to view telemetry or configure API keys. Visitor counting stays off until you turn it on in Settings.

== Frequently Asked Questions ==

= Does InsightWeb require Rank Math or any other plugin? =

No. InsightWeb runs on its own with native WordPress admin screens for every tab and honest empty states when no external services are connected. Search Console and GA4 figures need Site Kit by Google.

= Does it change my SEO settings? =

No. InsightWeb only reads telemetry and suggests actions.

= What happens when it is switched off or deleted? =

Its scheduled jobs stop, while tables and options remain intact by default. Only enabling **Delete Search Insights data** (typed `DELETE`) or running `wp insightweb delete-data --yes` removes its own tables and options. Visitor counting data (table, country file, schedule) is always removed when the plugin is deleted.

= How does it work on a multisite network? =

Each site keeps its own InsightWeb tables, settings and scheduled jobs, as on a single site. A network activation sets up the first 100 sites at once, and every other site is set up on its first visit; a new site is set up when it is created. Each site's jobs are scheduled when that site is first loaded, and WordPress runs a site's jobs only on requests to that site, so a site nobody visits runs nothing unless a server cron calls its wp-cron.php. When a site is deleted, its visitor-counting table is dropped with it, and its other InsightWeb tables too if its own "Delete Search Insights data" switch was on; the keyword tables are shared with SourceWeb and are never dropped. Uninstalling the plugin on a network cleans every site, 100 at a time, and logs the id of any site it could not clean. WordPress deletes the plugin's files after the uninstall, so it cannot resume: on a very large network a timed-out uninstall can leave some sites' tables behind. To remove them by hand, list the site ids with `wp site list --field=blog_id`, then for each left-over site run `wp db query` with `DROP TABLE IF EXISTS` for its {prefix}insightweb_ tables (the names are kw_pages, obs, rising, links, scores, rec_issues, rec_attempts, rec_observations, rec_history, rec_links, psi_backup and visits, with the site's own prefix, for example wp_5_insightweb_visits for site 5 on a wp_ prefix); never the keyword tables.

== External services ==

InsightWeb connects to external services only when the corresponding integration or API key is configured by an administrator, except where noted. Every host below was found by searching the code for remote calls and downloads.

* Google OAuth, Search Console API and Google Analytics Data API (only when a service-account key is saved under Settings → Connections) — the server signs a token request with the key and sends it to https://oauth2.googleapis.com/token, then asks https://searchconsole.googleapis.com and https://analyticsdata.googleapis.com for the property's figures (dates, pages, queries, metrics). No visitor data is sent. Terms: https://developers.google.com/terms . Privacy: https://policies.google.com/privacy .

* **An address you enter for an added integration (Settings → Connections → Read automatically), off until you save it:** the plugin sends your own key to that address, once a day, only after you saved the setup. Nothing about the site is sent except the site's domain when your request body contains the `{domain}` placeholder. The service's terms and privacy policy are those of the service you chose.
* **Google Search Console & Google Analytics 4 (via Site Kit by Google):** Reads search performance, URL inspection, and analytics metrics when Site Kit is connected. The calls are made by Site Kit. Terms & Privacy: [https://policies.google.com/privacy](https://policies.google.com/privacy).
* **Google PageSpeed Insights API (`https://www.googleapis.com/pagespeedonline/v5/runPagespeed`):** Runs weekly (Sundays) and when you press Start PageSpeed, for the key pages and campaign pages of your own site. It uses Site Kit's PageSpeed module when that is connected, and otherwise calls the API directly. It sends the page address and, if you set one, your PageSpeed API key; the key is optional (without it Google allows fewer requests). Terms & Privacy: [https://policies.google.com/privacy](https://policies.google.com/privacy).
* **Microsoft Clarity API (`https://www.clarity.ms/`):** Only when a Clarity token is configured, fetches project UX/behavior telemetry. Terms & Privacy: [https://privacy.microsoft.com/](https://privacy.microsoft.com/).
* **Bing Webmaster API (`https://ssl.bing.com/webmaster/`):** Only when a Bing Webmaster API key is configured, fetches crawl, backlink, and keyword telemetry for the site. Terms & Privacy: [https://privacy.microsoft.com/](https://privacy.microsoft.com/).
* **Google Alerts RSS (`https://www.google.com/alerts/feeds/`, or your country's Google domain):** Only when alert feed addresses are configured (the three key feeds, and any added on Settings → Connections), fetches alert entries for the Links view. Terms & Privacy: [https://policies.google.com/privacy](https://policies.google.com/privacy).
* **Google Trends RSS (`https://trends.google.com/trending/rss`), off until you press Connect on Settings → Connections:** once a day the site asks for the trending searches of its country (`?geo=` and the two-letter country). Nothing else is sent: no key, no site data. Items that name one of your topics or keywords are kept on the Trending tab. Terms & Privacy: [https://policies.google.com/privacy](https://policies.google.com/privacy).
* **SerpApi (`https://serpapi.com/search.json`), off until a SerpApi key is saved and you press Connect:** Google Trends through SerpApi. Once a month the site sends up to 40 of your P1 and P2 keywords (five per search, with the anchor topic) to get their 12-month interest; once a week it sends five keywords to get their rising related searches. Each request carries the key, the site's country, language and time-zone offset. About 30 searches a month. Test beside the key calls `https://serpapi.com/account.json`, which uses no searches. Terms: [https://serpapi.com/legal](https://serpapi.com/legal). Privacy: [https://serpapi.com/privacy](https://serpapi.com/privacy).
* **Bright Data (`https://api.brightdata.com/request`), off until a Bright Data key is saved and you press Connect:** Google Trends through Bright Data's SERP API, asked only when SerpApi has not already answered that month or week. The site sends the key, the SERP zone name and a trends.google.com address holding up to five of your P1 and P2 keywords, the site's country and language. Test beside the key sends one request for the site's name. Terms: [https://brightdata.com/license](https://brightdata.com/license). Privacy: [https://brightdata.com/privacy](https://brightdata.com/privacy).
* **Glimpse (`https://enterprise.meetglimpse.com/v1/interest_enriched`), off until a Glimpse key is saved and you press Connect:** monthly search volume. Once a month the site sends each of up to 40 P1 and P2 keywords (one request each), the site's country and the key. Test beside the key sends one request for the site's name. Terms: [https://meetglimpse.com/terms](https://meetglimpse.com/terms). Privacy: [https://meetglimpse.com/privacy](https://meetglimpse.com/privacy).
* **DB-IP Lite country database (`https://download.db-ip.com/free/`):** Only while Visitor counting is on. Downloads one file, `dbip-country-lite-YYYY-MM.csv.gz`, about once a month; nothing about your site or visitors is sent. The file is converted into two small look-up files in `wp-content/uploads/insightweb-geo/`. The database is by DB-IP.com under CC BY 4.0. Terms & Privacy: [https://db-ip.com/privacy](https://db-ip.com/privacy).
* **Context.dev (`https://api.context.dev/` and `https://media.context.dev/`), optional:** Only when an administrator saves a Context.dev API key under Settings, Connections (Other keys), and then saves (or presses Retry icon on) an integration that has a website. What is sent: the public domain of that website and the API key as a bearer token; nothing about your site, your visitors or your users. One PNG or SVG file (at most 300 KB; an SVG is cleaned of scripts) is downloaded from `media.context.dev` and saved in your Media Library. When Context.dev is off or fails, the site's favicon is used.
* **Icons of referring sites (`https://<referring site>/` and `https://<referring site>/favicon.ico`):** On the hourly icon run, up to five a run, InsightWeb fetches the small icon of each referring site that GA4 reports, to show it on the Overview. It asks the referring site's own domain only (the host, `www.` and its subdomains): the icons its home page names, then its `/favicon.ico`. No other service or domain is asked. Redirects are followed by hand, at most two, and each hop must stay on that domain; only public host names are asked; PNG, ICO, JPEG, GIF and WebP files up to 300 KB are kept, and each is saved in the Media Library. This needs no key and runs once GA4 referrer data is stored.

* **Amplitude (`https://cdn.amplitude.com/script/<your project key>.js`, and Amplitude's ingestion host for your region, `https://api2.amplitude.com` in the United States or `https://api.eu.amplitude.com` in the European Union; Amplitude's remote configuration host `sr-client-cfg.amplitude.com`, `sr-client-cfg.eu.amplitude.com` in the EU; and its session replay hosts while session replay is on), off until an administrator saves an Amplitude project API key under Settings → Connections (Other keys):** the site's pages then carry a tag that loads Amplitude's script in the visitor's browser, and only after a consent tool on your site allows analytics (the tag is inert until then; InsightWeb has no consent tool of its own). Once it runs, the visitor's browser sends Amplitude the page view, clicks on WhatsApp, phone, email, call-to-action and outbound links (the link's text, its address, the page path and the section name), form submissions (the form's id or name, the page path and the section name), and, if the switches under the key are on, the autocapture events and a session replay. Amplitude's project key is sent with them. Nothing is sent from your server. Terms & Privacy: [https://amplitude.com/privacy](https://amplitude.com/privacy).

* **Hotjar (`https://static.hotjar.com/c/hotjar-<your Site ID>.js`, and Hotjar's own hosts that the script then uses), off until an administrator saves a Hotjar Site ID under Settings → Connections (Other keys):** the site's pages then carry a tag, Hotjar's standard tracking code, that loads Hotjar's script in the visitor's browser, and only after a consent tool on your site allows analytics (the tag is inert until then; InsightWeb has no consent tool of its own). Once it runs, the visitor's browser sends Hotjar whatever your Hotjar site settings collect, as Hotjar describes for its tracking code. InsightWeb sets no events, no user identity and no options of its own. The Site ID (digits only) is sent to Hotjar in the script's address. Nothing is sent from your server. Terms & Privacy: [https://contentsquare.com/privacy-policy/](https://contentsquare.com/privacy-policy/) (Hotjar's privacy policy address now leads there).

* **An AI service you choose (optional, off until set up):** InsightWeb names no AI provider. If WordPress has its own AI connection for text (Settings → Connectors), the "Explain with AI" button under a Recommendation on the Overview uses it. Otherwise an administrator can save an OpenAI-compatible address (https), a model name and a key under InsightWeb → Settings → Connections, and the button calls that address (`<address>/chat/completions`). Nothing is requested until an administrator presses the button (or Test beside the key, which asks `<address>/models` and sends only the key). What is sent: the text of that one recommendation, that is, a page path or search term with its position, impressions and clicks from Search Console, built on your server, up to 6,000 characters; no site name, address, visitor data or other pages. The notice beside the button says where it goes. With no connection saved the button is not shown. Terms and privacy are those of the service you choose.

InsightWeb also requests pages of your own site (home page, robots.txt, llms.txt and a few key pages, some with AI-crawler user-agent names) to check that crawlers can reach them. These calls stay on your own domain.
* **Update check (direct build only):** at most every 12 hours (every hour after a failed check), the plugin asks the Wugweb registry on GitHub Pages (`https://wugweb-git.github.io/Kits/registry/index.json`) whether a newer release exists. The request carries a generic user agent and no site data. When the site updates the plugin, WordPress downloads the zip from the project's GitHub releases (`https://github.com/wugweb-git/Kits/releases/download/`) and keeps it only if its SHA-256 matches the registry. Turn the check off with `define( 'INSIGHTWEB_NO_REGISTRY_UPDATES', true );`. The WordPress.org build has no update check. Terms: https://docs.github.com/en/site-policy/github-terms/github-terms-of-service. Privacy: https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement
* **More from Kits (direct build only):** this tab makes no request and installs nothing. For each other Kits plugin it shows Open when the plugin is active, Activate when it is installed but not active, and otherwise a "Get it" link to the plugin's page on wugweb.com, which opens only when you click it. This tab is not in the WordPress.org build.

== Screenshots ==

1. The Dashboard, with Search Console clicks, impressions, click rate and average position, a clicks-per-day chart and top pages.
2. Keywords: a scored list of keywords with recommended use, priority and status, and filters by priority and role.
3. Settings, Connected services: Search Console, Analytics, PageSpeed, Clarity, Bing Webmaster and Google Alerts.
4. Trending: terms that are growing in search, with their source, growth, first and last seen dates and Noted and Dismiss actions.
5. Pages: each page with its impressions, clicks, average position and the number of keywords it owns.
6. Links: referring sites and link evidence, including the linked page, anchor text and link count.

== Credits ==

Icons: the shapes follow Lucide (https://lucide.dev), copyright the Lucide Contributors, ISC licence (GPL-compatible); the licence text is in LICENSE-icons.txt. Small service tiles under assets/admin/icons are used only when no logo is set for a service; their origin and licence: unknown, owner to confirm. Services without a tile get a neutral monogram.

== Changelog ==

= Unreleased =
* The key rows on Settings → Connections put their help in a "?" tip beside the name, and a key field has an eye button to show or hide what is typed.
* A Hotjar tag for the site's pages, off until a Hotjar Site ID is saved under Settings → Connections. It runs only after a consent tool allows analytics (see External services).
* An Amplitude tag for the site's pages, off until a project key is saved under Settings → Connections. It runs only after a consent tool allows analytics (see External services).
* Google Trends read by the site itself, both off until connected: the Google Trends RSS feed (trending searches, daily, no key) and SerpApi (Trends interest monthly, rising related searches weekly, with a SerpApi key). Both store the same Rising and Trends rows as the outside worker. Bright Data (Trends, when SerpApi has not answered) and Glimpse (monthly search volume, shown beside Keyword Planner volumes and used in the score), both off until connected.

= 1.8.0 =
* Added: Radix UI progressive-enhancement layer (table live filter, column visibility picker, row density toggle, CSV & JSON export, sticky headers, accessible tooltips, AlertDialog confirms, and `⌘K` command palette).
* Added: Pure JSON table export helpers (`insightweb_table_json()`, `insightweb_table_json_name()`) and unit test (`tests/table-export-json-test.php`).
* Changed: Google Trends RSS refresh cadence updated to 12 hours (`twicedaily`) with automatic rescheduling and an on-action refresh helper (`insightweb_si_trends_refresh_now()`).
* Added: WP-CLI `wp insightweb fetch` support for `trends`, `ads`, `amplitude`, and `seranking`, plus `wp insightweb integrations` and `wp insightweb export --format=json|csv`.
* Added: Ads tab (`admin/pages/ads.php`), daily Ads ingest cron, Amplitude Secret Key read-back, SE Ranking weekly cron, Google Ads v22 Keyword Planner, Bing live health on Server tab, GA4 optional slices on Pages, and weekly report email cron.
* Fixed: Content-type choices filtered to `public => true` post types plus `insightweb_role_defs` filter; inline info notice for unavailable/disabled tabs (incl. `?tab=skills`).
* Added: Section 9.30 & 14.4–14.5 updates (`b42b7bca`–`bedc3ec8`): Rank Math 10 read-only checks & inspector display, Clarity capability matrix/events/deep links, Bing 90-day crawl-error history & AI Performance storage, GSC `device`/`searchAppearance` & `device+page` position samples (B10), PSI opportunities & read-only summed row count helper, Semrush market/device Connections UI, O9 Phase 3b idempotent day-7/day-21 recheck lifecycle wired to **Requested**, Opportunity Intelligence qualified "may" wording + Clarity `ux_friction`, 11 Section 9.30 expansion normalizers & bounded stores (`expansion-readers.php`), backlink new/lost diff, AI observability rollups, and WCAG 1.3.1 `scope="col"` on all 64 bare admin table headers.
* Reconciled `PENDING.md` and Notion against live GitHub/staging evidence.

= 1.7.0 =
* Recommendations ranked by one unit: about how many extra clicks in 28 days, times confidence and ease. Three places: Fix first, Ranked by priority, and Investigate (what cannot be ranked yet, with the missing input named).
* Recommendations are stored: each issue keeps one id, its evidence, its history and the owner's decision (act, investigate, monitor, hold), apart from the rules' decision. A daily run (also wp insightweb rec-run) checks done items about 20 days later, against the rest of the site and reopens held items on their review date.
* Keywords: stop tracking and track again; decided, no action. Index status groups pages not indexed by reason and section. Clarity, Trends and Bing say why a figure is missing.
* Custom integrations show their real state and the service's answer; presets for Meta, Pinterest and OpenAI ads.
* Fixed: the recommendation history table is created on MySQL (schema 7); a site that missed it gets its history back once.

= 1.6.0 =
* Google service account (optional): read Search Console and GA4 with a service-account key instead of Site Kit (Settings → Connections). Read-only scopes; the key is stored encrypted, or kept in a file named by INSIGHTWEB_GOOGLE_SA_FILE. Site Kit stays the fallback.
* One form per page address: the trailing slash follows the site's permalinks and the host's case is ignored. Stored rows of one page under two forms are merged once in the background.
* Two imports: AI citations (page, query, engine, count) and a prompt panel (prompt, engine, mentioned, position, cited pages), from any source by column names. An Overview box shows the most-cited pages and the monthly mention rate.
* Striking distance is a setting, positions 4 to 20 by default (was 8 to 20). A position with too few impressions says so; a click rate under half of this site's usual rate at that position is marked.
* Site notes: a dated line about a change on the site, shown on the Overview chart and under it.

= 1.5.0 =
* Licence changed to GPLv3 or later.
* Files and folders follow the standard WordPress plugin layout; the admin CSS was tidied (tighter table cells, duplicate and dead rules removed).
* One shared admin layout: the same header (name, meta line, one row of icon tabs), shared tokens, icons, buttons, pills, tables, forms, toasts and charts, all left-aligned. The plugin stands alone, with no shared core plugin. The WordPress.org build loads without the update-info file.

* Settings is shorter: Schedule and run-now are one section, sections fold, and each service's key sits in its own Connections row.
* An added integration can be read automatically: you give the address, where the results are and which fields mean keyword and position, look at a real sample, and a daily job stores the rows.
* One Import screen for every import: paste or choose a CSV, TSV, semicolon file, JSON list or PDF; the type is found from the columns; a preview shows what will be stored and why any row is skipped, and nothing is stored until you confirm. PDF text is read in your browser with a bundled copy of PDF.js (Apache License 2.0, source at github.com/mozilla/pdf.js); the PDF is never uploaded.
* Carry-over of earlier stored names. Before 1.5.0's neutral renaming, data lived in tables named `{prefix}aw_si_*` and options named `aw_si_*` (and `AW_` keys inside the saved numbers and service keys). On the first admin request after the update, InsightWeb copies them to the current `insightweb_*` names when the new ones are empty or missing, and never deletes or overwrites anything; the old tables and options stay (remove them yourself once you have checked). It does nothing if you had deleted the data. Earlier versions of this changelog said "Nothing stored changes": that was wrong for 1.5.0.
* Recommendations on the Overview: striking-distance search terms, pages clicked less than their position suggests, and pages Search Console counts under more than one address. Worked out from stored figures by rules; no request.
* A Skills screen (Settings, Skills) that lists, in plain words, everything the plugin does by itself or when asked: what happens, why, when, what it reads and stores, and what leaves your site. It describes only; it runs nothing.
* An optional AI connection and an "Explain with AI" button on each recommendation (see External services). Off until a connection is saved; the notice beside the button says what is sent.
* Answers the search data filters of other plugins from its own Search Console tables (page figures for 28 days and 3 months, keyword figures for 28 days, demand terms), only when Search Console data is ready, by hooking filter names (`includes/integrations/handshake.php`); no direct reference to another plugin's code. Replaces the feed that plugin used to read from InsightWeb's tables.

= 1.4.4 =
* Constants carry the plugin's own prefix: every site-set constant (the eight numbers, the service keys, the score floor) is now INSIGHTWEB_*. Nothing stored changes. The post types of the focus-keyphrase sync come from the filter insightweb_seo_item_types.

= 1.4.0 =
* A new More from Kits page lists the other Wugweb plugins with their release version and lets an administrator install and activate one (direct build only; nothing is requested until Install is clicked; the download is checked against its SHA-256; not in the WordPress.org build).

= 1.3.0 =
* The Dashboard can show one country's Search Console figures (clicks, impressions, click rate, position). The daily run now also stores clicks and impressions by country.

= 1.2.2 =
* Referring-site icons are fetched only from public host names, and only from the referring site's own domain (the host, `www.` and its subdomains; a redirect to another domain is refused). `insightweb_favicon_hosts` limits them to a list.

= 1.2.1 =
* The plugin no longer names any content type of one site. The scoring ladder's page class, the crawl check, the Request indexing order, the PageSpeed sample, the keyword and Rising title searches and the campaign box ask for a role (news, library, campaign, opportunity, listing) through `includes/post-type-roles.php`; the site says which type plays which role with the new filter `insightweb_post_type_roles` (default: none, so a type-specific step is skipped). The listing role comes from DirectoryWeb's `directoryweb_post_type()` when it is loaded.
* The slugs are supplied by the site's own layer. The path-based page class (`/library/`, `/directory/`, `/news/`) is unchanged.

= 1.2.0 =
* Site-only code moved out. The links seed (one site's known links) and its data file are no longer in the plugin; the starter rows a site wants are added through the action `insightweb_si_links_seed`. `wp insightweb links seed` is gone with it.
* Visitor counting: the one-time rule that kept counting on for a site that already held counted rows is gone. Counting is off until it is switched on under Settings → Visitor counting; a site that relied on the old rule must switch it on once.
* Brand searches are the site's name and host name (and anything the `insightweb_brand_pattern` filter adds), no longer a fixed pattern.
* The Rising lists (Wikipedia pages, news terms, autocomplete seeds, related searches, the comparison topic), the Server tab's links to a public repository are empty until a site sets them (`insightweb_si_rising_lists`, `insightweb_srv_repo_dirs`, `insightweb_srv_repo_url`). The Server tab's cache note no longer names one host's tools.
* Wording says "the anchor topic" for the comparison topic.

= 1.1.6 =
* The links seed uses the site's own name for the anchor and note text it writes, instead of a fixed name. Seeding and its gating are unchanged.

= 1.1.5 =
* Overview boxes load four at a time and retry on an error, and the Clarity 401/403 message says how to fix it.

= 1.1.4 =
* Visitor counting (country and a shortened IP address per day) is now off by default and has a switch under Settings. A site that already held counted rows keeps counting until switched off. Turning it off, or deleting the plugin, deletes its table, the country file and the schedule. What is stored and for how long is now in this readme.
* External services: added DB-IP (monthly country file), favicon fetching and the real PageSpeed behaviour (the key is optional).
* A missing keyword-map seed file is no longer reported as an error on every daily run.
* Neutral wording: the keyword map download and the Google Alerts notice use the site's name; no site-specific text by default.
* The seven numbers are written to RankWeb's option only while RankWeb is active; otherwise to InsightWeb's own option `insightweb_numbers`.

= 1.1.3 =
* Fix: 1.1.2 loaded the 404 and search logging, which is not ready. It is no longer loaded, and the 404 paths and search terms it stored are removed once.

= 1.1.2 =
* The "Upgrade to Premium" link is gone from the Plugins screen (there is no premium product).

= 1.1.1 =

* The direct (non-WordPress.org) build now carries an Update URI header, so the site checks the Kits registry for new versions. The WordPress.org build still omits it.


= 1.1.0 =
* Tabs follow a fixed order; SourceWeb's tab label is translatable.
* A scheduled report email (weekly or monthly, off by default) with an optional white-label line.

= 1.0.0 =
* Standalone release with native admin UI fallback, daily telemetry cron, credential status diagnostics, and honest empty-state dashboard tiles.

== Upgrade Notice ==

= 1.8.0 =
Radix UI layer (table filters, column picker, density, CSV & JSON export, tooltips, AlertDialog, `⌘K`), Trends 12-hour refresh, expanded WP-CLI (`fetch`, `integrations`, `export`), public-only content-type choices, and reconciled `PENDING.md`.

= 1.7.0 =
Recommendations ranked, stored and checked; the daily job fills them, or run wp insightweb rec-run.

= 1.6.0 =
Optional Google service account, AI citation and prompt imports, striking distance 4 to 20, site notes.

= 1.5.0 =
New shared admin layout.

= 1.4.4 =
Hook names and variables now carry the plugin prefix.

= 1.0.0 =
Initial standalone release of InsightWeb.
