# Where the Kits plugins are installed

Sites that do not update from the registry feed (the Update URI), so installs are manual uploads. Update this file on every manual install or update. Date is the day it was done; build is the `kits-suite` commit the zip was built from (zips built with `tools/build/build-dist.py --track commercial`); sha256 is the first 16 characters of the zip.

| Site | Plugin | Version | Was | Build | sha256 | Date | State |
| --- | --- | --- | --- | --- | --- | --- | --- |
| musiclinkd.com | DirectoryWeb | 1.5.4 | not installed | d9176f0 | f9be0383a90d8ecb | 28 Nov 2026 | active, built-in claim form, no listings yet |
| musiclinkd.com | RankWeb | 2.5.6 | not installed | ac12670 | edd071f7c722ba41 | 28 Nov 2026 | active, Rank Math stays the page-head owner; admin address is ?page=rankweb (old aw-seo-* redirect); directory-sitemap notice gone; real robots.txt file still blocks the sitemap line |
| musiclinkd.com | RankWeb | 2.5.6 | 2.5.6 (28 Nov build) | 9e8907d | 25a86950185c | 29 Nov 2026 | replaced the 28 Nov build with the standalone build (stored names rankweb_*, no Kits Core, shared admin layout, one-row nav with a Tools tab); before and after: 0 redirects, 22 of 22 modules on, module switches kept |
| musiclinkd.com | InsightWeb | 1.4.4 | not installed | 6ef51c7 | 16b046094543 | 29 Nov 2026 | active; Overview, Settings and Connections load; Rank Math read; Search Console, GA4 and PageSpeed not connected (Site Kit not set up on this site), nothing imported yet |
| test.wugweb.com | InsightWeb | 1.4.4 | 1.1.1 | ac12670 | 66c8b0b9f7966c18 | 28 Nov 2026 | active; no site content; ?page=insightweb |
| test.wugweb.com | RankWeb | 2.5.6 | 2.3.6 | ac12670 | edd071f7c722ba41 | 28 Nov 2026 | active, Rank Math stays the page-head owner; ?page=rankweb |
| ikanhealth.in | InsightWeb | 1.4.4 | not installed | ac12670 | 66c8b0b9f7966c18 | 28 Nov 2026 | active; no site content; ?page=insightweb; Google Alerts feed, Clarity token and Site Kit sign-in still to be entered by the owner |
| ikanhealth.in | RankWeb | 2.5.6 | not installed | ac12670 | edd071f7c722ba41 | 28 Nov 2026 | active, Rank Math stays the page-head owner; ?page=rankweb |
| staging.animalwrites.in | all seven plugins (kits-core 1.5.5, directoryweb 1.5.4, insightweb 1.4.4, mailweb 3.7.5, planweb 0.7.4, rankweb 2.5.6, sourceweb 0.7.5) and their Animal Writes layers | same version numbers as before, new builds | production copy (older builds of the same versions) | 17f0716 | n/a | 28 Nov 2026 | staging only, not production; swapped one plugin at a time with a backup in ~/aw-backups/<stamp>-<slug>; post, user, listing, news, attachment and option counts identical before and after each; 567 files lint clean; screens not yet looked at in a signed-in browser |
| staging.animalwrites.in | DirectoryWeb (neutral build, standalone) | 1.5.4 | previous build of the same version | not recorded (zip built by another session) | feaab8fd94148446 | 29 Nov 2026 | staging only; admin screens 200, no PHP errors; the 9,415 `aw_listing` posts and their `aw_*` meta are NOT read by this build (it registers `directoryweb_listing`; 0 rows), nothing migrated by rule; schema saved (67 fields, one listing type, claim form 6 mapping, off) |
| staging.animalwrites.in | InsightWeb (standalone) | 1.4.4 | previous build | 6f30631 + the `ReplacementsWrongNumber` annotation (a22c9ee) | 192999220cd73431 | 29 Nov 2026 | staging only; screens 200, no PHP errors; data imported from production `wp_aw_si_*` into 8 tables; Plugin Check: only the two by-design updater errors |
| staging.animalwrites.in | MailWeb (standalone) | 3.7.5 | previous build | not recorded | 347bf782f841dcaf | 29 Nov 2026 | staging only; screens 200, no PHP errors; settings already identical to production; no mail sent (staging guard blocks outbound) |
| staging.animalwrites.in | PlanWeb (standalone) | 0.7.4 | previous build | not recorded | 3b1e4971dd1a1eb1 | 29 Nov 2026 | staging only; screens 200, no PHP errors |
| staging.animalwrites.in | RankWeb (standalone) | 2.5.6 | previous build | not recorded | fa92be1c38e5df71 | 29 Nov 2026 | staging only; screens 200, no PHP errors; Links notice cleared by saving `rankweb_seo_settings` link types (page, post) |
| staging.animalwrites.in | SourceWeb (standalone) | 0.7.5 | previous build | 6f30631 + relevance-query and dynamic-hook fixes (a22c9ee) | 2989b953663f5f46 | 29 Nov 2026 | staging only; screens 200, no PHP errors; front end (home, robots, sitemap, REST, news, library, directory, resources) 200; Plugin Check: only the two by-design updater errors; one upload was cut off and rejected by the installer, re-sent and checked against the sha before install |

## Other Kits plugins already on test.wugweb.com (older, inactive, not touched)

DirectoryWeb 1.2.1, Kits Core 1.3.1, MailWeb 3.3.1, PlanWeb 0.3.0, SourceWeb 0.2.3.

## Notes

- Requirements of this build: WordPress 7.1 or newer, PHP 8.0 or newer (musiclinkd.com runs WordPress 7.1.5).
- RankWeb and DirectoryWeb run standalone (no Kits Core) on these sites.
- Installed by uploading the zip at Plugins, Add Plugin, Upload Plugin; an existing copy is replaced from the "Replace current with uploaded" screen.

## Staging, 29 Nov 2026: what was checked and what was not

Backup first: `~/aw-backups/staging-2026-11-29-pre-standalone/` (database dump, 176 tables, gzip verified; plugins tarball). The live site reported 177 tables against 176 in the dump; the extra table was not identified. Plugin Check 2.2.0 was installed on staging only. All seven Kits plugins, kits-core included (read-only, not changed), show the same two Plugin Check errors, `plugin_updater_detected` (the `Update URI` header and `includes/plugin-info.php`); they are the plugins' own update feed, kept by design. kits-core also has one old MissingUnslash warning in `includes/legacy-slugs.php`, a file no longer in the repo.

Checked after each install: install succeeded, plugin active, every admin screen of the plugin returned 200 with no PHP error in the log, front-end pages returned 200 with the cache bypassed, error log growth 0 bytes, table counts unchanged except Simple History, Action Scheduler, a test user's session and live InsightWeb visit tracking.

Not verified: no form was submitted and no settings screen was saved except the RankWeb link types and the DirectoryWeb schema; no real mail was sent; RankWeb's PHPUnit tests were not run; the new admin screens were not looked at in a signed-in browser; the Rank Math "new post type directoryweb_listing" and Site Kit "site URL has changed" notices are not from these plugins; Kits Core on staging is still active and untouched.

## Staging, 29 Nov 2026 (later): theme, layers and data, by file copy (no zip)

Backups on staging, in `~/aw-backups/`: `20261129-directory-rename-before/` (posts, postmeta, term tables, and the original `bootstrap.php.orig`), `20261129-insightweb-before-ui/`, `20261129-theme-layers-before/` (the theme folder and `mu-plugins`), `tax-import-2026-11-29/` (the exported taxonomies and the ids imported).

- **DirectoryWeb `includes/bootstrap.php`**: copied alone from the repo (f815e9c): listings are served at `/directory/org/{slug}/`; before it every listing page was a 404 (the place router caught `/directory/{slug}/`). Staging's DirectoryWeb is therefore not byte-identical to the zip `feaab8fd`.
- **Data (staging only)**: 9,415 `aw_listing` posts renamed to `directoryweb_listing` and 44 meta keys from `aw_{name}` to `directoryweb_{name}` (47,806 rows; the DirectoryWeb schema's own fields), one transaction, totals unchanged. The other 165 `aw_` listing key names stay as they are: the site's other post types share them. The four theme taxonomies were imported from production (read only): `kits_place` 820, `kits_source` 537, `kits_content_type` 23, `kits_animal` 14 terms, 537 term-meta rows, 8,823 post links (3 skipped, post not on staging).
- **Layers and theme (file copy from the repo, 2c7cd46 + 30ae5cd + the `KITS_MENU` fix)**: theme `kits-by-wugweb`, its `assets/site/` layer, and the mu-plugin layers `animalwrites-directoryweb`, `animalwrites-kits-core`, `animalwrites-sourceweb`. `animalwrites-directoryweb` now has `includes/stored-keys.php`: DirectoryWeb's `directoryweb_{name}` meta is read from and written to the stored `aw_{name}` for listings (19 checks; read back against real listings on staging, 262 listings found by `directoryweb_state_code`).
- **Found and fixed during this deploy**: every admin page returned a critical error because `header-footer-scripts.php` used `KITS_MENU`, which Kits Core defined; it now uses Settings when the constant is missing.
- **Checked**: front end (home, news, business directory, directory, one listing) 200 with no PHP errors; admin Dashboard, Posts, Listings, the four taxonomy screens and Content types 200; the Classifications menu shows; the four taxonomies register with their term counts; switching `kits-testimonial` on registers `kits_testimonial` and an unknown id is refused (the option was put back); error log growth 0.
- **Not verified**: no screen looked at in a browser; Kits Core on staging is inactive (1.5.5) and was not touched; `aw_city`, `aw_court`, `aw_language`, `aw_service`, `aw_source_type` are not registered by any code in the repo (their terms are still in the database); SQL written by hand against `wp_postmeta` (for example `pin-lookup.php`) does not go through the field-name bridge; the layers for InsightWeb, MailWeb, PlanWeb and RankWeb were not synced; three DirectoryWeb layer tests (`labels-aw`, `registrations`, `neutral-sweep-aw`) already fail at HEAD.
