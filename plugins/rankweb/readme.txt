=== RankWeb ===
Contributors: wugweb
Tags: seo, schema, sitemap, faq, breadcrumbs
Requires at least: 7.1
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 2.7.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

SEO for WordPress, with or without Rank Math: titles, descriptions, share cards, schema, canonicals, FAQs, breadcrumbs, internal links and video.

== Description ==

RankWeb works on its own, and next to Rank Math (free) when that is active. It is part of the Wugweb "Kits" suite and needs no other Kits plugin; where a feature belongs to another suite plugin, RankWeb hands it over: search analytics and Google data live in InsightWeb, not here. Without InsightWeb, RankWeb reads the Search Console data Rank Math's Analytics or Site Kit by Google already holds; it never connects to Google itself.

On its own (no other SEO plugin): RankWeb prints the SEO title and meta description you type in the editor sidebar (else the excerpt or the start of the page), the Open Graph and Twitter share tags and the structured data (JSON-LD: Organization, WebSite and the item), adds noindex through WordPress's own robots tag, and leaves pages marked "Keep out of search results" out of WordPress's sitemap. The canonical address and the sitemap itself come from WordPress. The editor sidebar also sets a page's schema type (Article, BlogPosting, NewsArticle or WebPage) and noindex.

Beside Rank Math: Rank Math prints the page head and RankWeb prints none of it again; it reads Rank Math's own fields and tables and adds what Rank Math keeps for its Premium plan. The editor sidebar then leaves out its robots, canonical, schema and share fields, which only RankWeb's own head prints, and points to Rank Math's panel for them. Beside Yoast SEO, SEOPress or All in One SEO: RankWeb leaves the page head to them and says so on its screens; its own tools keep working.

* FAQ system: an FAQ box on every public post type and taxonomy, questions filled in automatically and kept once edited, an accordion and FAQPage structured data.
* Canonical addresses Rank Math cannot work out: hub pages, directory places and filtered or sorted lists.
* One breadcrumb trail per page, given to search engines as one BreadcrumbList.
* Rank Math's content analysis run on the page visitors see, with stored scores.
* An SEO Score for every page: six parts (content, technical, accessibility, links, AI readiness, and governance shown beside it), worked out when a page is saved, with the site's score on the SEO Score screen and the parts in the editor sidebar.
* Focus keywords with a one-page-per-keyphrase guard.
* The RankWeb content panel in the block editor: keyphrases, the searches a page showed for, internal links to add, and the item's link keywords (the only thing it saves, with its own button).
* Internal links: an auto-linker that links items to each other from their link keywords (off until a post type is chosen in Settings → Internal links), a link audit (orphans, click depth, broken links, redirects, nofollow, canonical elsewhere), an anchor-type mix with warnings, and silos (hub and supporting items, virtual or circle).
* Video SEO: YouTube and Vimeo detection from content, a VideoObject in the schema, and a video sitemap.
* Custom schema: a per-item JSON-LD box, Speakable, about and mentions, import from a URL, and a Rich Results Test link.
* Bulk work: SEO columns and filters on the list screens, Quick Edit and Bulk Edit, and a CSV export and import of the SEO fields. Image find-and-replace across alt, title and caption, and fill missing captions.
* Redirects: with Rank Math's Redirections module on, CSV export and import of Rank Math's list, its 404-log export and an Apache .htaccess block. Without Rank Math, RankWeb keeps and serves its own redirect list (exact paths and patterns; 301, 302, 307, 308, 410 and 451; loop guards; an allowed-hosts list for other sites) with an editable screen, CSV import and export, and an optional 404 log (path and count only, no visitor data, off by default).
* Agent tools: RankWeb's work as WordPress abilities (the Abilities API) for AI agents through the MCP adapter; reads by default, writes opt-in.
* A password-protected item is kept out of search.
* llms.txt, Open Graph details, share images and a watchdog for the sitemap.
* Settings for every rule, grouped by module, with their defaults. Every switchable module has an on/off switch on the Modules screen (RankWeb → Modules); only an administrator can change them.

= Source code =

The JavaScript in `build/` is compiled with `@wordpress/scripts`. Its unminified source is in the `src/` folder of this plugin and is public at https://github.com/wugweb-git/Kits/tree/main/plugins/rankweb. To rebuild it, run `npm install` and then `npm run build` in that folder.

== Installation ==

1. Upload the plugin to wp-content/plugins, or install the zip from Plugins → Add New.
2. Activate RankWeb. (Rank Math SEO is optional: install it if you want its own fields and screens next to RankWeb.)
3. Open an item in the block editor to use the RankWeb SEO sidebar. RankWeb's settings are under the RankWeb menu; each module has an on/off switch under RankWeb → Modules.

== Frequently Asked Questions ==

= Does RankWeb replace Rank Math? =

No. With Rank Math active, RankWeb adds only what Rank Math does not do or keeps for its Premium plan, and prints none of the page head again. Without it, RankWeb prints the page head itself.

= Does it work without Rank Math? =

Yes, for the basics: the SEO title and description from the editor sidebar, Open Graph and Twitter tags, structured data, noindex and the sitemap exclusion. Rank Math's own analysis and schema bridge need Rank Math and stay off without it. Redirects work without it: RankWeb keeps its own list (Redirect tools); with Rank Math active the one list stays Rank Math's.

= Which SEO plugin prints my page head? =

RankWeb → Dashboard says, under "Who prints the page head": RankWeb, Rank Math, or another plugin (Yoast SEO, SEOPress, All in One SEO).

= Does it send my data anywhere? =

Only as described under "External services" below, and only for the features that use them. Most of RankWeb makes no outside call. There is no tracking or phone-home.

== External services ==

RankWeb contacts these third-party services, only when the matching feature is used:

* YouTube and Vimeo oEmbed — when the Video module scans an item that contains a YouTube or Vimeo video, the video's public URL is sent to that provider's oEmbed endpoint (https://www.youtube.com/oembed, https://vimeo.com/api/oembed.json) to read the title, thumbnail and (Vimeo) duration and date. YouTube: https://policies.google.com/terms , https://policies.google.com/privacy . Vimeo: https://vimeo.com/terms , https://vimeo.com/privacy .
* Google Rich Results Test — the Custom schema box shows a link to https://search.google.com/test/rich-results for the current item. It is a link the editor clicks; RankWeb makes no automatic request. https://policies.google.com/terms , https://policies.google.com/privacy .
* Import schema from a URL — when an editor uses "Import from a URL" in the Custom schema box, RankWeb fetches that editor-supplied URL to read its JSON-LD. No request is made unless the editor enters a URL and clicks Import.

* Google Fonts, local copy (off until switched on: RankWeb → Settings → Page speed, "Serve Google Fonts from this site") — when a page links a Google Fonts stylesheet, the server downloads that stylesheet from https://fonts.googleapis.com and its font files from https://fonts.gstatic.com once, and saves them in wp-content/uploads/rankweb-fonts/. The request carries the stylesheet address and the server's IP address; no visitor data is sent. https://policies.google.com/terms , https://policies.google.com/privacy . With the option off, RankWeb makes no request to these hosts. (The separate "show text at once" option only adds display=swap to a Google Fonts address in the page; visitors' browsers then load the font from Google exactly as the theme already asked.)
* IndexNow (off until switched on: RankWeb → Settings → Indexing) — when a public item is published or updated, its address, this site's host and its IndexNow key are sent to https://api.indexnow.org/indexnow, which shares them with the search engines that take part in IndexNow (Bing, Yandex and others). Terms: https://www.indexnow.org/terms . Privacy: https://privacy.microsoft.com/privacystatement .
* Video thumbnails — a YouTube video's structured data names its thumbnail on https://i.ytimg.com. The server does not fetch it; it is only written into the page's JSON-LD and the video sitemap.

RankWeb's link audit, content analysis, sitemap check, llms.txt check and address check request URLs on your own site only (the address check also asks the http and www forms of the site's own host). No other host is contacted by the plugin code, apart from the update check below. The scripts and styles it loads in the admin are in the plugin folder.
* **Update check (direct build only):** at most every 12 hours (every hour after a failed check), the plugin asks the Wugweb registry on GitHub Pages (`https://wugweb-git.github.io/Kits/registry/index.json`) whether a newer release exists. The request carries a generic user agent and no site data. When the site updates the plugin, WordPress downloads the zip from the project's GitHub releases (`https://github.com/wugweb-git/Kits/releases/download/`) and keeps it only if its SHA-256 matches the registry. Turn the check off with `define( 'RANKWEB_NO_REGISTRY_UPDATES', true );`. The WordPress.org build has no update check. Terms: https://docs.github.com/en/site-policy/github-terms/github-terms-of-service. Privacy: https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement
* **More from Kits (direct build only):** this tab makes no request and installs nothing. For each other Kits plugin it shows Open when the plugin is active, Activate when it is installed but not active, and otherwise a "Get it" link to the plugin's page on wugweb.com, which opens only when you click it. This tab is not in the WordPress.org build.

== Uninstall ==

By default, deleting the plugin deletes no data: settings, FAQ records, focus keywords and the scores it has stored stay, so reinstalling finds everything as it was. Deactivating the plugin always removes its scheduled jobs.

To delete the data too, an administrator ticks "Delete this plugin's data when it is deleted" at the foot of RankWeb → Modules (option `rankweb_seo_delete_data`, off by default; Restore defaults turns it off again). When it is on, deleting the plugin removes its settings, stored scores and counts, link tables, scheduled jobs, the manage_rankweb capability, the page cache folder (wp-content/cache/rankweb) and the local font folder (wp-content/uploads/rankweb-fonts). A backup of the options and tables is first written to wp-content/uploads/wugweb-backups/; if it cannot be written, nothing is deleted. Posts, pages, post meta, Rank Math's data and the .webp copies in your media library are never deleted.

== Screenshots ==

1. The Dashboard, listing the RankWeb tools and counts of missing search titles, descriptions and focus keywords.
2. The FAQ screen, with the pages that show an FAQ, the post types that have the FAQ box, and counts by type.
3. Settings, Titles and descriptions: description length, section hub titles, item types and title separator.
4. Internal links, Audit: items with their links in and out, clicks from the home page and the findings for each.
5. Modules: each RankWeb module with where it is set up, its status and an on or off switch.

== Credits ==

Icons: the shapes follow Lucide (https://lucide.dev), copyright the Lucide Contributors, ISC licence (GPL-compatible); the licence text is in LICENSE-icons.txt. Brand logos: the Copy from picker shows each source's own logo where RankWeb bundles one (Rank Math, All in One SEO, The SEO Framework), and InsightWeb's icon is shown beside its name where RankWeb reads Search Console data from it; a source without a bundled logo, and each AI model, gets a neutral monogram. Logos are the plugins' official icons, used only to name them. The owner can also choose a logo in the Media Library.

== Changelog ==

= 2.7.0 =
* Canonical address check on the Dashboard: the http, www and trailing-slash forms of the home page and one page should each reach the right address in one 301. Weekly, or Check addresses now.
* Crawler access on the Dashboard: whether robots.txt lets the search and AI crawlers in, with RankWeb's own "kept out" choices marked. With InsightWeb active, its last crawler-access result too.
* IndexNow (off by default): a key file at the site root and a ping when a public item is published or updated.
* Link audit: a link to another form of an address (http, www or the trailing slash) is a finding.
* Schema: the organisation's own profiles (sameAs) can be listed in RankWeb, added to Rank Math's.
* Text files at the site root (empty by default): write files such as security.txt or .well-known/security.txt in Settings, served as plain text.
* Page speed (off by default): trackers (Google Tag Manager, Google Analytics, Microsoft Advertising, Meta, TikTok) wait until the page has answered a click, for a better Interaction to Next Paint.

= 2.6.0 =
* Code layout follows the WordPress plugin handbook: includes/ (core, settings, models, functions, rest, cron, compat, integrations, and one folder per module under includes/modules/), admin/ (menu, header, tab bar, assets and plugin links at its root; pages, dashboard, settings-ui, views and tables below), public/, and assets/admin and assets/public. Files are named for their role. No function, option, hook, table, REST route or module slug changed.
* Licence: GPLv3 or later.
* Editor sidebar CSS uses its own named tokens with WordPress admin colours. The score pills now pass contrast (the green, amber and red pills with white text were 2.5:1, 2.2:1 and 3.8:1).
* One shared admin layout: the same header (name, meta line, one row of icon tabs), shared tokens, icons, buttons, pills, tables, forms, toasts and charts, all left-aligned. The plugin stands alone, with no shared core plugin. The WordPress.org build loads without the update-info file.

= 2.5.4 =
* The first menu item reads Dashboard, matching the header tab. Checkboxes and radios in labels have a 24px hit area.

= 2.5.1 =
* The SEO column width on the list screens is added as a registered inline style instead of a raw style tag in the page head (WordPress.org readiness).

= 2.5.0 =
* A new More from Kits page lists the other Wugweb plugins with their release version and lets an administrator install and activate one (direct build only; nothing is requested until Install is clicked; the download is checked against its SHA-256; not in the WordPress.org build).

= 2.4.1 =
* The plugin no longer names any content type of one site. It asks for a role (news, library, campaign, opportunity, listing, press) through `includes/models/post-type-roles.php` (`rankweb_type()`, `rankweb_is_type()`, `rankweb_types_with()`, `rankweb_is_singular()`, `rankweb_sql_in_types()`); the site says which type plays which role with the new filter `rankweb_post_type_roles` (default: no roles, so every per-type rule is inactive). The listing role comes from DirectoryWeb's `directoryweb_post_type()` when it is loaded. The per-type rules (title, description, schema, sitemap, robots, breadcrumb) are still written in the plugin and now keyed by role; they were not moved into the site layer.
* Constants that held type lists (`FAQ_SUBJECT_TYPES`, `SEO_KP_EVERGREEN`) are now functions (`rankweb_faq_subject_types()`, `rankweb_seo_kp_evergreen_types()`).

= 2.4.0 =
* Site-only code moved out. Code that existed for one site is no longer in the plugin: the Google News sitemap (`/news-sitemap.xml`) and its robots.txt line, the robots.txt Content-Signal line, the FAQ questions built from one site's content, the section-hub and press-list schema, a listing's recognition code and listing-type schema map, and the one site's Directory wording. A site that wants them supplies them through filters (`rankweb_hubs`, `rankweb_wording`, `rankweb_listing_schema_types`, `rankweb_listing_schema_node`, `rankweb_listing_description`, `rankweb_collection_page_nodes`, `rankweb_page_schema_nodes`, `rankweb_filtered_place_title_words`, `rankweb_faq_all_url`, `rankweb_country_code`, `rankweb_currency`, `rankweb_schedule_timezone`).
* Settings → Robots rules no longer has the two switches for the Content-Signal line and the news sitemap line (84 settings fields, was 86). A saved value of either is ignored and is dropped the next time the Robots tab is saved.
* The FAQ module no longer loads a second file (`faq-data.php`); without a site's questions it asks for none.
* Only wording and notes touched in the rest; titles, descriptions and structured data of other sites are unchanged.

= 2.3.7 =
- Wording only: a code note in the press-list schema no longer names a particular site. No change to the output.

= 2.3.6 =
- Import columns: a site that keeps SEO values in its own meta keys (a Notion sync, a script) lists its prefixes with the `rankweb_import_prefixes` filter, and the title, description, focus keyword, canonical address, share image and noindex it stores are copied into the SEO plugin's fields when saved. The source keys are never deleted. Does nothing until a site opts in.

= Unreleased =
* Redirects without Rank Math: RankWeb keeps its own redirect list (a table of its own), serves it on page views (exact path first, then patterns; a chain is answered with one redirect; a loop or a chain over four gets none; the admin, login, REST and cron addresses are never touched; 410 and 451 print their status), and edits it on the Redirect tools screen (add, edit, switch on or off, delete, search, pages, CSV import and export). With Rank Math's Redirections on, the list stays Rank Math's. A redirect to another site needs that host in Settings → Redirect tools. An optional 404 log (off by default) keeps the path and a count only. Delete data on uninstall removes both tables, after the backup.

= 2.3.5 =
* The readme changelog entry for 2.2.0 listed fewer Transport sources and gallery types than CHANGELOG.md; CHANGELOG.md is the accurate list (five SEO plugins; 24 gallery types).

= 2.3.4 =
* robots.txt: the Content-Signal AI line is now off by default and is added only when RankWeb prints the page head (no other SEO plugin does) and the new setting is on. The news sitemap line is added only under the same rule, with its own setting, and only on sites that have News items; the /news-sitemap.xml address no longer answers on other sites.
* Redirect tools say plainly when Rank Math is missing or its Redirections module is off: RankWeb keeps no redirect list of its own, so nothing is imported or redirected.
* The readme's External services now lists the Google Fonts download (opt-in) and the hosts RankWeb names or contacts.
* Uninstall (with the delete-data setting ticked) also removes the page cache folder, the local font folder, the manage_rankweb capability, more stored options and transients. Deactivation also unschedules the FAQ index job.

= 2.3.3 =
* Fix: the page cache never stores a cart, checkout or account page, or any page with a form nonce. The sitemap check watches /sitemap_index.xml only when Rank Math is active, so other sites no longer get a false "not answering" notice.

= 2.3.2 =
* The "Upgrade to Premium" link is gone from the Plugins screen.
* The sitemap check watches the Directory sitemap only when a Directory exists, so other sites no longer get a false "not answering" notice.

= 2.3.0 =
* The WordPress dashboard box is a row of tiles: each number links to its screen and a count to act on says Needs attention.
* Transport also reads SEOPress and The SEO Framework; robots choices are in the classic editor too.
* Per-item share title and description.
* A title separator and prefix setting, and SEO fields on the user profile for the author page.
* A primary category per post, used for the address and the breadcrumbs.
* WooCommerce cart, checkout and account pages stay out of search.
* Gallery types Product with variants and Loyalty program.
* Transport also copies category, tag and author fields.
* Page speed options: delay scripts, shrink and prune CSS, local Google Fonts, WebP serving and conversion, and a page cache. Each is off until switched on.

= 2.2.0 =
* Per-item robots in the editor sidebar: nofollow, noarchive, nosnippet and max-snippet next to noindex, printed through one robots tag. A setting turns them off.
* Transport (RankWeb → Transport): copy SEO title, description, focus keyword and robots settings from Yoast SEO, Rank Math or All in One SEO. A dry run is the default, a filled field is never overwritten, and a title still made of the other plugin's variables is skipped.
* The SEO Bar on the category, tag and user list screens.
* An image sitemap (`/image-sitemap.xml`) when Rank Math is absent, listed in robots.txt. Rank Math's own sitemap already lists images.
* SEO Bar on the post lists: a colour-coded bar with icons and a spoken summary for title, description, focus keyword, noindex and address.
* Structured data box for Google gallery types: Recipe, Product, Local business, Event, Job posting, Course, Fact check, Profile page, Software app, Book, Movie and Review. Required properties are checked and an incomplete type prints nothing.
* Search engines and crawlers: verification tags for Google, Bing, Yandex and Pinterest, and crawlers kept out of the whole site in robots.txt.
* A WordPress dashboard box showing gaps (titles, descriptions, focus keywords, schema).
* Works without Rank Math: meta description, Open Graph and Twitter tags, structured data for posts and pages, noindex, and sitemap exclusion of noindex pages.
* The block editor sidebar now changes what is printed: meta description, noindex and a schema type RankWeb can write (Article, BlogPosting, NewsArticle, WebPage).
* Another SEO plugin (Yoast SEO, SEOPress, All in One SEO) is detected and RankWeb leaves the page head to it.
* No site-specific values: the site's own name, language and profiles are used. Values for one particular site belong in that site's own code, which feeds them in through RankWeb's filters.
* Fixed: the site tagline was copied into the description of every short post.

= 2.1.0 =
* Internal links: link audit (orphans, click depth, broken links, redirects, nofollow, canonical elsewhere, too many links), anchor-type mix with per-target warnings and keyword rotation, and silos (virtual and circle modes).
* Video SEO: YouTube and Vimeo detection, VideoObject schema from oEmbed, and a video sitemap.
* Custom schema: a per-item JSON-LD box (checked on save), Speakable, about and mentions, import JSON-LD from a URL, and a Rich Results Test link.
* Bulk work: a SEO column, list filters, Quick Edit and Bulk Edit, and a SEO CSV export and import; image find-and-replace and fill missing captions.
* Redirect tools: redirect CSV export and import, a 404-log export, and an Apache .htaccess block.
* Agent tools: RankWeb abilities on the WordPress Abilities API for the MCP adapter; reads by default, writes opt-in.
* A password-protected item is set to noindex.
* Module on/off switches on the dashboard.

= 2.0.0 =
* FAQ, canonicals, breadcrumbs, content analysis, focus keywords, the content panel, and the internal-links auto-linker.
