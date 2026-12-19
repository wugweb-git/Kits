# Animal Writes production: move to the Kits plugins, one plugin at a time

Status: plan only, 28 Nov 2026. Nothing here has been run on production. Every step below needs the owner's go, and a step on production starts only after the same step passed on staging.

## What is known (from `docs/history/staging-check-2026-11-28.md`)

- Production `animalwrites.in` and staging `staging.animalwrites.in` are on one Hostinger account (SSH port 65002, user `u544169507`), separate databases. Staging matched production's code on 28 Nov; its content is about 17 days older, and its uploads are only the page images.
- Both run the same 22 active plugins, including `directoryweb`, `insightweb`, `internal-links`, `mailweb`, `planweb`, `rankweb`, `sourceweb`, and `aw_deploy` commit `91f354f`.
- The new Kits plugin versions and `sites/animalwrites/` (site layer, theme layer) are deployed on neither.
- Staging has `aw-staging-guard.php` (blocks mail and outside requests). Production has the live SMTP, GitHub dispatch token and cron job.

## What is not known (read these first, read-only, step 0)

1. The exact version of each of the seven plugins on production now, and whether `kits-core` is installed there. (`wp plugin list --fields=name,version,status`.)
2. Which `aw_*` functions the production theme and mu-plugins still call. The new plugins no longer define most of them. The site layer's guarded `aw-names.php` wrappers cover the 84 found so far, and staging has not proved that.
3. Whether the new database changes can be undone. InsightWeb's schema goes to version 4, RankWeb adds redirect and link tables, MailWeb has its own tables. Rolling the files back does not roll the tables back.
4. What `internal-links` (a third-party plugin) does that RankWeb's internal links module replaces, so the two never run together.

## Rules for every step

- **The data stays.** Production's database and uploads are never overwritten, truncated or cleaned up in any step. Plugin files are replaced; options, tables, post meta, users and uploads are kept. Schema changes may only add (new tables, new columns, new options), never drop or rename existing ones, and a plugin's own tables and option names stay as they are (this is why RankWeb keeps `aw_link_keywords` and InsightWeb its stored keys). Nobody runs a plugin's "Delete data" action, an uninstall, or a staging-to-production database copy. The 47 production-only tables from inactive plugins stay. A full database dump and an uploads check (file count) are taken before each step and compared after: post, user, listing, comment and attachment counts must match to the row, apart from what the live site adds meanwhile. If a plugin cannot keep a table or setting without a rename, the step stops and the owner decides.
- **No staging pass, no production.** A plugin goes to production only if it ran fine on staging: its screens load, the front-end sample pages are unchanged or better, the PHP error log is empty, and its tests and the owner's own look at staging agree. If anything fails, the step stops there, production is untouched, and the fix goes through staging again.

- One plugin per step. Do not start the next until the owner says the last one is good.
- Staging first: copy production's database to staging (guard file and `AW_STAGING` stay), install, check, then production.
- Before touching production: a database dump and a copy of `wp-content/plugins/<slug>`, `mu-plugins`, and the theme's `assets/site/`, in `~/aw-backups/` with the date.
- Install by replacing the plugin folder with the zip from the same commit the site layer was tested with (build with `tools/build/build-dist.py --track commercial`). Record it in `docs/operations/installs.md`.
- Deploy the plugin's site layer in the same step: `sites/animalwrites/<plugin>/` copied to `wp-content/mu-plugins/animalwrites-<plugin>/`, with its one-line loader. The layer is what carries this site's wording, fields, redirects and rules.
- Check: the plugin's admin screens (new `?page=` slugs; the old `aw-` ones must redirect), the front-end pages it feeds, the PHP error log empty, and the page-source schema/title/canonical of five sample pages before and after (home, a listing, a news item, a library item, a directory place page).
- Do not poll the live site afterwards. Push, deploy, record in Notion, stop.
- Undo: restore the saved plugin folder and the mu-plugin; restore the database dump only if the step created tables or changed saved options (listed per step).

## Order and why

Least coupled and least visible first; the shell and theme layer last.

| # | Plugin | Why here | What changes for visitors | Extra checks | Undo needs the DB dump? |
|---|---|---|---|---|---|
| 1 | InsightWeb | Reads Search Console and GA4; own tables; nothing on the public pages | Nothing | Site Kit permissions granted; the first update imports data; campaign tables appear only through the site layer filters | Yes: schema 4 |
| 2 | PlanWeb | Admin-only calendar and feeds | Nothing | `planweb_feed_key` kept; the four connected services come from the site layer | No |
| 3 | MailWeb | Real mailboxes and sending: do it when the owner can watch the inbox | Nothing | Hostinger-token install keeps Hostinger as provider; send one test mail; the IMAP client has never run against a real mailbox (open: moved to Kits plugins/mailweb/PENDING.md, 19 Dec 2026) | Yes |
| 4 | DirectoryWeb | The listings data and claim flow; RankWeb and SourceWeb read it | Listing pages, claim form (`DW-C-` references) | Site layer `registrations.php` (AWBI, NGO Darpan, 12A, 80G, FCRA) loads; the PIN lookup; claim a test listing on staging only | Maybe: check |
| 5 | SourceWeb | Needs DirectoryWeb's functions; its workers run from GitHub | News and sourced items | `SOURCEWEB_GITHUB_TOKEN` in `wp-config.php`; `/directory/` returned 500 on staging earlier: it must be 200 | Yes |
| 6 | RankWeb | The biggest visible change: titles, schema, sitemaps, redirects, robots | Page titles and descriptions, schema, sitemaps, breadcrumbs | Compare the five sample pages before and after; the 404 and redirect tables; remove `internal-links` overlap; `news-sitemap.xml`; one BreadcrumbList per page (staging fix, PR #180) | Yes: new tables |
| 7 | Kits Core + theme layer | Changes every admin menu (folded under Plugins) and the theme's `assets/site/` | Layout parts and patterns | Copy `sites/animalwrites/theme/site/` into the theme's `assets/site/` after any theme update; the 18 Kits Core `aw-` wrappers | No |

Why this order can be changed: 4, 5 and 6 depend on each other only through functions the new DirectoryWeb keeps. If staging shows a coupling the plan misses, swap them and say why.

## Known things to fix or decide before step 1

- The 3 EnqueuedScriptsScope warnings in Kits Core (share, forms and analytics scripts load on every page). Fix or accept.
- `/directory/` 500 on staging, and the FAQ label difference ("All FAQs" on staging, "Animal welfare FAQ" on production).
- `.pot` files were not regenerated for the new strings.
- The slug rename (`aw-seo-*` to `rankweb*` and the rest) is in the repo, not on production; bookmarks redirect. Anything outside WordPress that links to an `aw-` admin address (Notion, emails) will go through one redirect.
- `wordpress` (the old `aw_deploy` repo) is 7 commits ahead of production; decide whether those commits are in scope or abandoned.

## What the owner decides

- Go for each step, and a time (a low-traffic hour, a day you can watch).
- Whether the real `robots.txt` file in the site folder stays (it blocks WordPress adding the sitemap line).
- Whether anything is released publicly: this plan does not release or publish anything.
