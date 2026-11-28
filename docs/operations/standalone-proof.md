# Standalone proof: InsightWeb and RankWeb without Kits Core

Scope (owner, 28 Nov 2026): InsightWeb and RankWeb only. DirectoryWeb, SourceWeb, MailWeb and PlanWeb are on hold and were not tested.

Test site: `~/wp-plugincheck/wp`, http://127.0.0.1:8899/wp-admin/, Kits Core deleted, `KITS_CORE_LOADED` not defined (`INSIGHTWEB_STANDALONE` and `RANKWEB_STANDALONE` both `true`). RankWeb 2.5.6, InsightWeb 1.4.4. SQLite, plain permalinks, PHP built-in server, PHP errors displayed (mu-plugin), Site Kit stub mu-plugin present for InsightWeb connection tests only.

How each screen was tested: opened by URL with a logged-in session and the HTML checked for visible "Kits Core", `Warning:`, `Notice:`, `Deprecated:`, `Fatal error`, "critical error" (none anywhere); opened in the in-app browser with the console read; then the screen's own forms, filters and bulk actions were submitted and the effect checked (screen counts, front end, options, REST). `wp-content/debug.log` does not exist (WP_DEBUG is off), so the displayed-error check is what stands in for it.

## Result in one line

React bundle: neither plugin enqueues `build/index.js` on this site. Both ship `build/index.asset.php` with the dependency `kits-shell`, so that bundle can only run with Kits Core; every screen here is the plugin's own server-rendered WordPress page. No page printed `window.kits` (checked on the post editor: `typeof window.kits` is `undefined`, RankWeb sidebar plugins `rankweb-seo` and `rankweb-content` registered). The only console error on any page is the test theme's font being blocked by CORS (`127.0.0.1:8089` vs `:8899`), which is the test site's URL setup, not a plugin.

PASS 29 (RankWeb 15, InsightWeb 14), FAIL 2 (both RankWeb). 1 row not exercised (Site Kit Connect), not counted.

## RankWeb

| Screen | Loads | Works | Notes | Result |
|---|---|---|---|---|
| Dashboard (`rankweb`) | yes, real diagnostics (head owner, search visibility, permalinks, sitemap, robots, noindex count) | yes | Module switch: turned Video off, saved, count went 22 to 21 of 22, turned back on, 22 of 22. Plain-permalinks warning is correct for this site. | PASS |
| Insights (`rankweb-insights`) | yes | **no** | Prints only "Search insights ... are part of InsightWeb. Install and activate InsightWeb to see them here." InsightWeb IS active on this site, and the text is printed unconditionally (`includes/rankweb-native-admin.php` line 87), with no link and no figures. Insights is a menu entry that shows nothing in the standalone build. | FAIL |
| Modules | yes, 22 modules with descriptions | yes | Saved (see Dashboard). | PASS |
| FAQ | yes | yes | "FAQ box on" post-type/taxonomy save: "Saved: the FAQ box is on the ticked types." Type filter loads. The list is empty because no content has FAQ entries, so row actions (approve) were not exercised. | PASS |
| Internal links (Audit, Anchor mix, Silos views) | yes, all three views | yes | With no post types set, Run the audit says "No post type is linked yet". After setting Post types linked to `post` and `page` and running it (cron), result: 5,006 items, 5,006 findings (5,003 orphan, 3 too deep); Anchor mix lists items; Silos shows the Add a silo form. Settings restored afterwards. Nits: the page shows "starts in a few seconds" and "No post type is linked" together; an audit with no types wipes the stored summary (5,006 items before, 0 after). Silo add/delete not exercised. | PASS |
| SEO CSV | yes | yes | Export downloads CSV (id, title, description, focus_keyword, link_keywords, canonical). Import dry run "1 items would change"; apply "1 items updated"; front end `<meta name="description">` changed to the imported text; reverted with a blank cell and the original returned. | PASS |
| Images | yes | partly | Find and replace and Fill missing captions run, both as dry runs ("0 attachments would change", no matching data on this site). An apply that changes a record was not exercised. | PASS (dry run only) |
| Redirect tools | yes | export/import yes, list editor **no** | Export CSV, 404-log CSV and .htaccess block download. Import dry run "1 redirects would be added", apply "1 redirects added", `/qa-old` answered 301 to `/qa-new`; disabled and deleted through REST and it stopped. **The readme says that without Rank Math RankWeb keeps its own redirect list "with an editable screen"; no such screen exists here.** The page has only import/export/.htaccess; add, edit, delete, switch on/off and search of redirects exist only as REST routes (`/rankweb/v1/redirects/items`, which work) and the Kits shell screen. Also "12 active" redirects can be neither seen nor edited from this plugin's own UI. | FAIL |
| Transport | yes | yes | Source and kind selectors; dry run from Rank Math "0 items of 5007 looked at". No other SEO plugin data on this site, so a copy that writes was not exercised. | PASS |
| Convert to WebP | yes | yes (dry run) | "Dry run, nothing was written. 9 images need copies." The write run was not made. | PASS |
| Settings: Titles and descriptions | yes | yes | Saved description max 160 and title prefix "QA": front-page `<title>` became "QA pc"; restored. | PASS |
| Settings: Indexing | yes | yes | Saves with "Settings saved." Holds the Page speed, Social, Redirect tools, Video, Sitemap and Health options. | PASS |
| Settings: Schema and FAQ, Share images and Open Graph, Focus keywords and content analysis, AI agents, Internal links (5 tabs) | yes | yes | Each opened and saved with "Settings saved.", no warnings. Wording nit: screens say "Settings -> Page speed" and "Settings -> Images" but there are no tabs of those names (they sit under Indexing and Titles). | PASS |
| More from Kits (hidden page `rankweb-more`) | yes | n/a | Lists the other plugins with Open buttons; no Kits Core row. | PASS |
| Editor (sidebar, FAQ box, gallery box, breadcrumbs block) | yes | yes | Post editor loads `rankweb/assets/editor-sidebar.js`, `content-panel.js`, `blocks/breadcrumbs.js`; meta boxes `aw-faq`, `rankweb_reprint_meta`, `rankweb-gallery`; no kits global, no plugin console errors. Saving from the sidebar was not exercised. | PASS |
| Front end (head, Open Graph, Twitter, JSON-LD, canonical, sitemap) | yes | yes | Post 1 prints og:*, twitter:card, canonical and JSON-LD Organization/WebSite graph; `/?sitemap=index` returns the sitemap index. `robots.txt` and `llms.txt` could not be checked: this server has no rewrite rules (every pretty path returns the home page). | PASS (robots.txt, llms.txt not verifiable here) |
| WP dashboard widget (`rankweb_dashboard`), WP-CLI, REST (`/rankweb/v1/*`, 14 GET routes) | yes | yes | All 200; the widget renders. | PASS |

### RankWeb features that exist only in the Kits shell
- Editable redirect list (add, edit, delete, on/off, search, categories). Routes are built; the standalone page has no UI for them. (FAIL above.)
- Insights (shows InsightWeb data) is a placeholder in the standalone build.
- PENDING.md (line 88): FAQ list, Internal links, Image SEO, SEO CSV and Redirect tools are described as React screens on the Kits shell; their classic equivalents carry the actions tested above, with the exceptions listed.

## InsightWeb

| Screen | Loads | Works | Notes | Result |
|---|---|---|---|---|
| Overview | yes, boxes render (AI referrals, top referrers, 404s, index status, Clarity) | yes | Figures come from the test data (GA4/GSC rows seeded in the tables). There is no range picker on this screen; the day range is fixed to 28 days. Clarity box says to add a token. | PASS |
| Keywords | yes, 13,965 rows, 280 pages | yes | Every view matches its count (P1 2,793, P2 2,793, P3 2,791, Gaps 3,492, Conflicts 3,490, Quick wins 2,514, Tracked-not-ranking 783, Entities 1,742); role filter, search ("adopt" 1,394; nonsense 0), paging. Bulk "Set priority P1" on one keyword moved P1 2,793 to 2,794 and P3 2,791 to 2,790; "Use the calculated priority" put it back. | PASS |
| Rising | yes | yes | Add term (appears under New), paste lines (2 stored), bulk Dismiss/Back to new changed the New/Dismissed counts. Test rows removed afterwards. The free-source collection (Trends, Wikipedia, GDELT) calls outside services and was not run. | PASS |
| Pages | yes, 7,131 rows | yes | Views AI referrals 160, Not indexed 4,230, others 0; search "2886" gives 2; paging. Add a Clarity note saved and showed under "With Clarity notes (1)". Nit: saving an empty note does not clear one, there is no way to remove it from the screen; the test note was removed in the database. | PASS |
| Links | yes | yes | Needs a header row; a list with Linking page, Target page and Anchor text imported "2 links added". Bulk Set type: Press (Press 1, Unsorted 1), Hide (All 1, Hidden 1), Unhide restored. Test rows removed afterwards. Bing Webmaster sync not run (no key, external). | PASS |
| Clarity | yes | empty state only | "No Clarity token: add it under Settings". Pulling real Clarity data needs a token and an outside call; not exercised. Renders without error. | PASS |
| Server | yes | yes (read) | Crawler table (AI bots all 0), visitors off, speed and AI visibility, crawler access. All zeros are correct for a site no crawler has hit. | PASS |
| Check list | yes, 300 keywords, 6 pages | yes | Add keywords: 300 to 302; remove: back to 300 ("Removed from the check list."). Start live check was not run (outside service). | PASS |
| Settings: Numbers | yes | yes | Changed High-demand impressions 50 to 55, saved ("Numbers saved."), field showed 55; restored to 50. | PASS |
| Settings: Schedule, Run now | yes | yes | Job table shows next run and status. "rollup" run: "Run finished". GA4 and PageSpeed runs call outside services and were not run. | PASS |
| Settings: Credentials (keys) | yes | yes | Saved a dummy PageSpeed key: row shows "Saved" with a Test button, the value is not printed back. Removed afterwards. Note: keys are stored in plain text in the `insightweb_keys` option. | PASS |
| Settings: Search seeds, Index coverage numbers, GDELT switch, Weekly report save, Visitor counting | yes | yes | Seeds saved and persisted; coverage saved to `aw_si_gsc_coverage`; Visitor counting On then Off ("counts and country files are deleted"); report settings saved without sending ("Send now" was not pressed). All reverted. | PASS |
| Settings: Connections (Search Console, GA4 etc.) | yes | not exercised | Shows "Needs Site Kit / Install Site Kit" for Search Console and GA4. Site Kit is a third-party plugin, not Kits Core, so this is by design, but a real Connect was not tested (only a stub exists here). | not counted |
| More from Kits (`tab=more`) | yes | n/a | Card list with Open buttons; no Kits Core row. | PASS |
| WP dashboard widget (`insightweb_dashboard`), REST (`/insightweb/v1/*`), WP-CLI `wp aw-si` | yes | yes | Widget renders; dashboard, connections, jobs, services, settings, keys routes all return 200; CLI lists crawl, rollup, rising, links, delete-data and others. | PASS |

### InsightWeb features that exist only in the Kits shell
None found. Every tab named in the readme (Overview, Keywords, Rising, Pages, Clarity, Check list, Links, Server, Settings) opens and acts as a native WordPress screen. Stale text only: the file header of `insightweb.php` (lines 5 to 7) still says the plugin "needs Kits Core and Rank Math", which the code and the readme contradict.

## Top FAIL items

1. RankWeb Redirect tools: the readme promises an editable redirect list when Rank Math is absent, but the standalone page has no list, add, edit, delete or on/off. Routes exist and work, so what is missing is a classic screen (or the readme line should say it is a Kits-shell feature).
2. RankWeb Insights: always says "Install and activate InsightWeb", even when InsightWeb is active, and shows nothing. Should show InsightWeb's figures or a link to them when InsightWeb is active.

## Test residue

All settings and records changed during the run were restored or deleted (title prefix, module switch, link post types, redirect, SEO description, dummy key, report options, coverage, Rising and Links rows, check-list keywords, Clarity note). The RankWeb redirect category list still shows a stale "qa (1)" count after the deleted redirect. Scratch files are only in the session scratchpad.
