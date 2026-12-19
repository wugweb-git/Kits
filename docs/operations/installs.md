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
| staging.animalwrites.in | DirectoryWeb | 1.7.0 | 1.6.0 | 4a7b5ef | f7df9a92659b2a29 | 30 Nov 2026 | staging only, active; Skills tab (31 entries); screens drawn with no PHP errors |
| staging.animalwrites.in | RankWeb | 2.7.0 | 2.6.0 | 4a7b5ef | b9765681f483142a | 30 Nov 2026 | staging only, active; text files and trackers-wait settings (both off), handbook layout; screens drawn with no PHP errors |
| staging.animalwrites.in | SourceWeb | 0.8.0 | 0.8.0 (earlier build) | 4a7b5ef | ce2adb26faf385ad | 30 Nov 2026 | staging only, active; Skills tab with Add a skill; screens drawn with no PHP errors |
| staging.animalwrites.in | InsightWeb | 1.6.0 | 1.5.0 | 4a7b5ef | 51e9537cdb34da7c | 30 Nov 2026 | staging only, active; SKILL.md download and Add a skill; screens drawn with no PHP errors |
| staging.animalwrites.in | MailWeb | 3.9.0 | 3.8.0 | 4a7b5ef | 176296ad636342cc | 30 Nov 2026 | staging only, active; handbook layout, Skills tab (30 entries); screens drawn with no PHP errors |
| staging.animalwrites.in | PlanWeb | 0.9.0 | 0.8.0 | 4a7b5ef | aadf94ed06cf1f33 | 30 Nov 2026 | staging only, active; handbook layout, Skills tab (21 entries); screens drawn with no PHP errors |
| staging.animalwrites.in | all seven plugins (kits-core 1.5.5, directoryweb 1.5.4, insightweb 1.4.4, mailweb 3.7.5, planweb 0.7.4, rankweb 2.5.6, sourceweb 0.7.5) and their Animal Writes layers | same version numbers as before, new builds | production copy (older builds of the same versions) | 17f0716 | n/a | 28 Nov 2026 | staging only, not production; swapped one plugin at a time with a backup in ~/aw-backups/<stamp>-<slug>; post, user, listing, news, attachment and option counts identical before and after each; 567 files lint clean; screens not yet looked at in a signed-in browser |
| staging.animalwrites.in | DirectoryWeb (neutral build, standalone) | 1.5.4 | previous build of the same version | not recorded (zip built by another session) | feaab8fd94148446 | 29 Nov 2026 | staging only; admin screens 200, no PHP errors; the 9,415 `aw_listing` posts and their `aw_*` meta are NOT read by this build (it registers `directoryweb_listing`; 0 rows), nothing migrated by rule; schema saved (67 fields, one listing type, claim form 6 mapping, off) |
| staging.animalwrites.in | InsightWeb (standalone) | 1.4.4 | previous build | 6f30631 + the `ReplacementsWrongNumber` annotation (a22c9ee) | 192999220cd73431 | 29 Nov 2026 | staging only; screens 200, no PHP errors; data imported from production `wp_aw_si_*` into 8 tables; Plugin Check: only the two by-design updater errors |
| staging.animalwrites.in | MailWeb (standalone) | 3.7.5 | previous build | not recorded | 347bf782f841dcaf | 29 Nov 2026 | staging only; screens 200, no PHP errors; settings already identical to production; no mail sent (staging guard blocks outbound) |
| staging.animalwrites.in | PlanWeb (standalone) | 0.7.4 | previous build | not recorded | 3b1e4971dd1a1eb1 | 29 Nov 2026 | staging only; screens 200, no PHP errors |
| staging.animalwrites.in | RankWeb (standalone) | 2.5.6 | previous build | not recorded | fa92be1c38e5df71 | 29 Nov 2026 | staging only; screens 200, no PHP errors; Links notice cleared by saving `rankweb_seo_settings` link types (page, post) |
| staging.animalwrites.in | SourceWeb (standalone) | 0.7.5 | previous build | 6f30631 + relevance-query and dynamic-hook fixes (a22c9ee) | 2989b953663f5f46 | 29 Nov 2026 | staging only; screens 200, no PHP errors; front end (home, robots, sitemap, REST, news, library, directory, resources) 200; Plugin Check: only the two by-design updater errors; one upload was cut off and rejected by the installer, re-sent and checked against the sha before install |
| staging.animalwrites.in | InsightWeb | 1.6.0 | 1.6.0 (earlier build, file copies of this session) | 6adc0e5 | 8434e3d2b4af0c68 | 1 Dec 2026 | staging only, active; Content types row (roles same as before), Recommendations tab, campaign types from the taxonomy; debug.log growth 0 |
| test.wugweb.com | InsightWeb | 1.6.0 | 1.6.0 (earlier build) | 6adc0e5 | 8434e3d2b4af0c68 | 1 Dec 2026 | active; no roles set (no site content), campaigns fall back to pages; Recommendations tab and Content types row show; debug.log growth 0 |
| musiclinkd.com | InsightWeb | 1.6.0 | 1.5.0 header, 1.4.4 file layout | 6adc0e5 | 8434e3d2b4af0c68 | 1 Dec 2026 | active; 89 old-layout files removed by the sync; carry-over ran (nothing under the old names to copy); listing role = directoryweb_listing; 8 tables; debug.log growth 0 |
| ikanhealth.in | InsightWeb | 1.6.0 | 1.5.0 header, 1.4.4 file layout | 6adc0e5 | 8434e3d2b4af0c68 | 1 Dec 2026 | active; 89 old-layout files removed by the sync; carry-over ran (1 option, 1 server day, 9 old cron events cleared); 7 tables (no visits table: visit tracking off); debug.log growth 0 |
| musiclinkd.com | RankWeb | 2.7.0 | 2.6.0 | 6ec7cb5 | n/a (file sync) | 1 Dec 2026 | active; `site-checks` module loads; home 200; error_log growth 0 |
| ikanhealth.in | RankWeb | 2.7.0 | 2.6.0 | 6ec7cb5 | n/a (file sync) | 1 Dec 2026 | active; `site-checks` module loads; home 200; error_log growth 0 |
| test.wugweb.com | SourceWeb | 0.8.0 | 0.8.0 (older files, `migrate.php` missing) | 6ec7cb5 | n/a (file sync) | 1 Dec 2026 | active; home 200; error_log growth 0 |
| staging.animalwrites.in | Kits Core, DirectoryWeb, PlanWeb | 1.5.5 (inactive), 1.7.0, 0.9.0 | same versions, older files | 4cf7882 | n/a (file sync) | 1 Dec 2026 | all seven plugins 0 differences against the build; PlanWeb's SCF guard taken into the repo first |

## Current state, 1 Dec 2026 (checked file by file against `kits-suite`)

| Site | DirectoryWeb | InsightWeb | RankWeb | SourceWeb | MailWeb | PlanWeb | Kits Core |
| --- | --- | --- | --- | --- | --- | --- | --- |
| staging.animalwrites.in | 1.7.0 | 1.6.0 | 2.7.0 | 0.8.0 | 3.9.0 | 0.9.0 | 1.5.5 (inactive) |
| test.wugweb.com | – | 1.6.0 | 2.7.0 | 0.8.0 | – | – | – |
| musiclinkd.com | 1.6.0 (kept: 140 `aw_listing` listings, no migration, owner 1 Dec) | 1.6.0 | 2.7.0 | – | – | – | – |
| ikanhealth.in | – | 1.6.0 | 2.7.0 | – | – | – | – |
| animalwrites.in (production) | not from this repo: the Animal Writes repo's own copies (DirectoryWeb 1.2.0, InsightWeb 1.0.0, RankWeb 2.1.0, SourceWeb 0.1.0, MailWeb 3.3.0, PlanWeb 0.2.0, Kits Core 1.1.0) | | | | | | |

Staging differs from `kits-suite` only in DirectoryWeb's 8 `acf-json` field groups, re-saved on staging at 09:28 UTC (not copied back into the repo yet). Staging's Animal Writes site layer is one mu-plugin (`animalwrites-site.php` + `animalwrites-site/<name>/`).

How each site gets code:

- These Kits plugins and the Animal Writes site layer: only by hand over SSH (no workflow in this repo deploys anywhere), each copy recorded here.
- animalwrites.in (production): from the Animal Writes repo (`wugweb-git/animalwrites`). Any merge or commit into `wordpress-dev` goes live by itself: its Deploy check workflow moves `wordpress` and Hostinger pulls it into `aw_deploy`. A PR title saying "staging" does not change that.
- staging.animalwrites.in: only by hand over SSH (a checkout in its own `aw_deploy`, or file copies). Staging and production share one server and one SSH key, so the rule "do not touch production" is kept by the session, not by the server.

## wugweb.com (production), read 17 Dec 2026

Read only, over SSH (`wp plugin list` and `wp theme list` in `~/domains/wugweb.com/public_html`); nothing changed. The site went live on 11 Dec 2026 as a copy of test.wugweb.com.

| Site | Kits plugins (active) | Theme | Other plugins |
| --- | --- | --- | --- |
| wugweb.com | InsightWeb 1.7.0, RankWeb 2.7.0 | wugweb-kits 0.9.272 | Rank Math 1.0.285, Site Kit 1.194.0, Fluent Forms 6.2.18, LiteSpeed Cache 7.9.5, Secure Custom Fields 6.9.11, GenerateBlocks 2.5.1, MotionKit 2.1.6, R2 Cloud Storage 1.0.0, WPCode 2.4.3; five must-use plugins (wugweb-cloudflare-ip, wugweb-media-hold, wugweb-cdn-host, wugweb-sitekit-no-adminbar, wugweb-sitekit-setup-nocache) |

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

### Staging, 29 Nov 2026 (later still): the layers follow the neutral names

- **Why**: after the staging rename (`aw_listing` -> `directoryweb_listing`, 44 fields `aw_{name}` -> `directoryweb_{name}`) the Animal Writes layer still named the old type in 30 files (132 places plus the edit-screen map) and read the old keys; only "200" had been checked, not that the listing sections filled. Fixed in the repo (316c515, be31b6a) and copied to staging by file: theme `assets/site/` and the layers `directoryweb`, `kits-core`, `sourceweb`, `insightweb`, `planweb`, `mailweb`, `rankweb`.
- **What changed**: post type literal renamed throughout; raw SQL and the government-list watch list name the stored keys; the field-name bridge (`directoryweb/includes/stored-keys.php`, 29 checks) answers `directoryweb_{name}` from `aw_{name}` for the 165 site-stored names and `aw_{name}` from `directoryweb_{name}` for the 44; the two editor field groups are located on `directoryweb_listing` (they were missing from the listing editor).
- **Files removed from staging by the sync** (the repo deleted them on purpose; the old copies are in `~/aw-backups/20261129-theme-layers-before/mu-plugins.tgz` and `20261129-layers-before-neutral-names/`): RankWeb layer `defaults.php`, `faq-data.php`, `legacy-aliases.php`, `listings.php`, `news-and-robots.php`, `programmatic.php`, `rankweb-constant-names.php`, `schema-hubs.php` (commit bc45f8c, "Animal Writes name mapping deleted"); InsightWeb layer `config-names.php`; Kits Core layer error-page drop-ins, `compat-backups-error-pages.php` and `media-duplicate-groups.php`; SourceWeb layer `dashboard-box.php`. Their effect on the site is not checked.
- **Tests**: the five DirectoryWeb layer tests pass (`labels-aw` 16, `neutral-sweep-aw` 16, `registrations` 54, `stored-keys` 29, `site-layer` 40); they had failed at HEAD because the fixtures were under the old names.
- **Checked on staging**: front end, admin screens of all six plugins, the taxonomy screens and one listing editor return 200 with no PHP errors; error log growth 0.
- **Not checked**: no screen looked at in a browser; the listing sections of the theme (hubs, related, find-help) are not compared with production; the five legacy taxonomies `aw_city`, `aw_court`, `aw_language`, `aw_service`, `aw_source_type` are read by no code in the repo and stay unregistered with their terms in the database (kept: production data is never dropped); the registration fields (12A, 80G, FCRA, AWBI) were not seen in the editor.


### Staging, 29 Nov 2026 (last): Profile and Page terms, place links, stored post-type names, page comparison

Backup of what was changed in the database: `~/aw-backups/20261129-stored-posttype-before/snapshot.json` (hub posts 8944 and 8945 and the seven options below, as they were).

- **Theme (`inc/core/taxonomies.php`, `tests/taxonomies-tests.php`, 7 checks)**: `kits_content_type` now gets the terms Profile and Page once per seed list (option `kits_content_type_seeded`; a site changes the list with the `kits_content_type_seed_terms` filter). Production has neither term (23 terms); staging has 25. Copied to staging by file.
- **Place links**: production links its 4,820 listings to places in the old `aw_city` taxonomy and has 0 links in `kits_place` (820 terms, same slugs and parents). On staging only, 9,336 `aw_city` links were copied to `kits_place` (relationship rows 48,983 to 58,319, counts as expected). `aw_city` was left as it is.
- **Preset toggle**: tried through the real admin form (nonce, `kits_presets_enabled[]`): switching `kits-testimonial` on saved (302, option set, `kits_testimonial` registered) and off again; the option was removed afterwards.
- **Stored post-type names (found by comparing pages, fixed on staging)**: the database still named `aw_listing` after the rename, so the Directory hub and its state pages listed nothing. Changed: the `"postType"` block attribute in the Directory page (8945, two) and its synced list (8944, one); the keys `aw_listing` in `aw_hub_pages` and `aw_hub_hashes` (hashes recomputed for the new content, so the layer still treats the pages as its own); the type list in `aw_seo_settings`; Rank Math `pt_aw_listing_*` settings in titles (17), sitemap (2) and general (1). Not changed: `aw_sources` holds `aw_listing` only under `sections` (a tag list, left alone), 11 revisions, `kits_sourcing_log` and `acf_site_health` (logs and caches), and the ACF field keys `field_aw_listing_*` (names, not the type).
- **Comparison with production (public pages, staging with a minted session, production read only)**: `/directory/tamil-nadu/` went from 0 to 24 organisation links. Still different: `/` (419 words against 1,524), `/directory/` (74 against 2,069; title "Listings" against "Animal help near you: shelters, NGOs, rescue"), `/directory/tamil-nadu/` (117 against 2,128; title and heading differ), a single listing (47 words against 256: no Contact, Location, Registrations, Services or Sources) and `/news/` (637 against 2,075, shows blog posts).
- **Cause found for `/news/` and the home page**: production registers `aw_news`, `aw_legal`, `aw_campaign`, `aw_opportunity` (and `aw_press`) through Kits Core, which is active there; on staging Kits Core is inactive, so those types are not registered (2,085 `aw_news` posts exist in the staging database but are not served). Not changed: activating Kits Core on staging is a decision for the owner.
- **Not found yet**: why the listing page lacks its sections and why `/directory/` is thin; the page title "Listings" comes from a different source than production's.
- **Pages and synced blocks compared with production (read only, by ID)**: all 26 pages and 9 synced blocks (and the trashed ones) have the same title, slug, status, excerpt and modified date on staging; the content is the same apart from the host name (`staging.` for `animalwrites.in` in image and link URLs) and the `postType` attribute set above. Nothing needed importing.


### Staging, 29 Nov 2026 (late): the six plugins with the shared admin UI

- Deployed to staging.animalwrites.in by the staging session from kits-suite (`7c00994` plus the `59318e7` guard fix), plain file sync, Kits Core untouched. The first PlanWeb deploy returned a 500 and was rolled back (cause: `plugin-info.php` required unguarded, fixed in `59318e7`); DirectoryWeb also needed a second attempt after a 500 and a rollback. That session's own report; sha256 values were not re-checked here.
- Seen by screenshot (owner's Chrome, one screen per plugin): PlanWeb Dashboard, InsightWeb Overview, RankWeb Dashboard, DirectoryWeb Dashboard, MailWeb Inbox, SourceWeb Dashboard. Each shows the shared header and one tab row. MailWeb's Inbox shows "The mail server could not be reached".
- Not checked: sub-tabs, 663px, dark mode, real Brandfetch key. Production is untouched.
- testwugweb.com: the owner asked for Rank Math and InsightWeb to be installed there; the domain did not resolve from this machine or from the owner's Chrome, so nothing was installed.


### 29 Nov 2026 (late): new builds on test.wugweb.com, musiclinkd.com and ikanhealth.in

Uploaded from `releases/2026-11-29/` (commit `a9f9acc`; sha256 in `SHA256SUMS.txt`) through Plugins, Add Plugin, Upload Plugin, "Replace current with uploaded", in the owner's signed-in Chrome. No SSH was used. No backup was taken first (the installer's own warning was shown).

| Site | Plugin | Version | Was | Result |
| --- | --- | --- | --- | --- |
| test.wugweb.com | InsightWeb | 1.5.0 | an old 1.4.4 that disappeared from the site before the upload (not removed by this session) | installed and activated; Overview loads (no data: Search Console not connected) |
| test.wugweb.com | RankWeb | 2.6.0 | not installed (a 2.5.6 had disappeared) | installed and activated; Dashboard loads |
| musiclinkd.com | InsightWeb | 1.5.0 | 1.4.4 | replaced; Overview loads, figures kept (1 click, 6 impressions) |
| musiclinkd.com | RankWeb | 2.6.0 | 2.5.6 | replaced; Dashboard loads, 22 of 22 modules on |
| musiclinkd.com | DirectoryWeb | 1.6.0 | 1.5.4 | replaced; Dashboard loads; front page 200 |
| ikanhealth.in | InsightWeb | 1.5.0 | 1.4.4 | replaced; Overview loads, figures kept (2 clicks, 383 impressions) |
| ikanhealth.in | RankWeb | 2.6.0 | 2.5.6 | replaced; Dashboard loads, 22 of 22 modules on; front page loads |

Checked by screenshot: the main screen of each plugin on each site and the front page of musiclinkd.com and ikanhealth.in. Not checked: sub-tabs, error logs, any form or settings save. MailWeb, PlanWeb and SourceWeb were not on these sites and were not installed.

### 30 Nov 2026: InsightWeb 1.5.0 and RankWeb 2.6.0 (new file layout) on test.wugweb.com, over SSH

Built with `tools/build/build-dist.py --track commercial` at `b7f64e3`, unpacked locally and copied with `rsync -a --delete` over SSH (Hostinger, port 65002) into `domains/test.wugweb.com/public_html/wp-content/plugins/{insightweb,rankweb}`. No zip upload. Backups first: `~/aw-backups/20261130-044950-testwugweb-{insightweb,rankweb}.tgz`. A checksum dry run after the copy shows 0 differences for both.

| Site | Plugin | Version | Was | Result |
| --- | --- | --- | --- | --- |
| test.wugweb.com | InsightWeb | 1.5.0 (new layout) | 1.5.0 (old layout) | active; Overview, all tabs and Settings return 200 with no PHP error text |
| test.wugweb.com | RankWeb | 2.6.0 (new layout) | 2.6.0 (old layout) | active; Dashboard and every RankWeb screen linked from the menu return 200 with no PHP error text; 22 of 22 modules on |

Checked: 32 admin addresses fetched in the owner's signed-in Chrome (both plugins' screens, Dashboard, new post, Plugins) and a screenshot of the RankWeb Dashboard. Not checked: forms or settings saves. Site Kit on this site still answers "you haven't granted all permissions requested during setup" for Search Console, GA4 and PageSpeed; that needs a new Google sign-in in Site Kit. No other site was touched.

### 30 Nov 2026: InsightWeb 1.6.0 and RankWeb 2.7.0 on test.wugweb.com, over SSH

Built with `tools/build/build-dist.py --track commercial` at `16c6c05`, unpacked locally and copied with `rsync -a --delete` over SSH (Hostinger, port 65002) into `domains/test.wugweb.com/public_html/wp-content/plugins/{insightweb,rankweb}`. Backups first: `~/aw-backups/20261130-130916-testwugweb-{insightweb,rankweb}.tgz`. A checksum dry run after the copy shows 0 differences for both.

| Site | Plugin | Version | Was | Result |
| --- | --- | --- | --- | --- |
| test.wugweb.com | InsightWeb | 1.6.0 | 1.5.0 | active; Overview loads with the Site notes and AI citations boxes and "Quick wins (position 4–20)" |
| test.wugweb.com | RankWeb | 2.7.0 | 2.6.0 | active; Dashboard shows the new rows: Canonical address OK (all 7 other addresses reach the right one), Crawlers in robots.txt OK, InsightWeb crawler check not run yet, IndexNow off; 23 of 23 modules on |

Checked: the host check run once from the server with `wp eval`; both screens opened in the owner's signed-in Chrome. Not checked: the service account (no key saved), the AI imports with real files, IndexNow on, settings saves. No other site was touched.

### 30 Nov 2026: RankWeb and SourceWeb Skills tab on test.wugweb.com, over SSH

Built with `tools/build/build-dist.py --track commercial` at `c63ae44`, copied the same way into `wp-content/plugins/{rankweb,sourceweb}`. Backups first: `~/aw-backups/20261130-133629-testwugweb-{rankweb,sourceweb}.tgz`. A checksum dry run after the copy shows 0 differences for both. Versions unchanged.

| Site | Plugin | Version | Result |
| --- | --- | --- | --- |
| test.wugweb.com | RankWeb | 2.7.0 | active; Skills tab (`admin.php?page=rankweb-skills`) renders 47 entries, none marked switched off; SKILL.md builds (39 KB, front matter `name: rankweb`) |
| test.wugweb.com | SourceWeb | 0.8.0 | active; Skills tab (`admin.php?page=sourceweb-sourcing&tab=skills`) renders 41 entries; SKILL.md builds (32 KB, front matter `name: sourceweb`) |

Checked: with `wp eval` as an administrator on the server (entry counts, the rendered cards, the Markdown). Not checked: the screens in a browser, the download button's response in a browser, the tab bar at 1200px with SourceWeb's extra tab. No other site was touched.

### 30 Nov 2026: Add a skill (all three) and InsightWeb's SKILL.md download on test.wugweb.com, over SSH

Built with `tools/build/build-dist.py --track commercial` at `0ac2173`, copied the same way into `wp-content/plugins/{insightweb,rankweb,sourceweb}`. Backups first: `~/aw-backups/20261130-134947-testwugweb-{insightweb,rankweb,sourceweb}.tgz`. A checksum dry run after the copy shows 0 differences for all three. Versions unchanged (1.6.0, 2.7.0, 0.8.0), all active.

Checked with `wp eval-file` as an administrator: for each plugin a test entry was saved to `<plugin>_skills_own`, came out in the list (InsightWeb 25 → 26, RankWeb 47 → 48, SourceWeb 41 → 42), in the SKILL.md marked "(added on this site)" and on the tab with "Added by you" and a Remove button; the Add form, the download button and the three admin-post handlers are present; the test entry was then deleted. Not checked: submitting the form and the Remove button in a browser. No other site was touched.

### 30 Nov 2026: RankWeb text files and trackers-wait setting on test.wugweb.com, over SSH

Built with `tools/build/build-dist.py --track commercial --target rankweb` at `4e9a246` (sha256 `b9765681f483142a`), copied the same way into `wp-content/plugins/rankweb`. No new backup was written: the backup command failed (a shell quoting error), so the backup of the state that was replaced is the earlier `~/aw-backups/20261130-134947-testwugweb-rankweb.tgz` (nothing changed in RankWeb on the server between the two copies). A checksum dry run after the copy shows 0 differences. Version unchanged (2.7.0), active.

Checked over SSH: both settings exist with their defaults (no text files, trackers setting off), 49 Skills entries, `/security.txt` answers 404 while empty. Then, with the settings changed for a moment: `/.well-known/security.txt` answered 200, `text/plain; charset=utf-8`, `nosniff`, with the test text; the home page printed `rankweb-yield-js` before the Google tag; the script file answered 200. The saved settings were then put back exactly as they were (compared byte for byte). Not checked: a real click in a browser with GTM or GA4, and the Settings field in a browser. No other site was touched.

### 30 Nov 2026: the six plugins on staging.animalwrites.in, over SSH

Owner's go in chat ("deploy all 6 on staging.animal writes"). Built with `tools/build/build-dist.py --track commercial --target <slug>` at `4a7b5ef`, sha256 in the table above. Before the copy, each plugin folder was backed up to `~/aw-backups/20261130-stg-staging-<slug>.tgz` (all six written). Copied one plugin at a time with `rsync -a --delete` into `wp-content/plugins/<slug>` (PlanWeb, MailWeb, DirectoryWeb, InsightWeb, SourceWeb, RankWeb); after each, a checksum dry run showed 0 differences, WordPress loaded under WP-CLI and the plugin reported its new version and active. Kits Core and the Animal Writes layers in `mu-plugins` were not touched (their runtime code loads no plugin file by path; only their tests do).

Checked over SSH: every admin screen of the six (49 screens, Skills tabs included) drawn as an administrator with `wp eval-file`, with no PHP error, warning or notice; the Skills tabs show RankWeb 49, SourceWeb 41, DirectoryWeb 31, MailWeb 30, InsightWeb 25 and PlanWeb 21 cards, each with the SKILL.md download. DirectoryWeb Listings redirects to the listing list, as built. No new PHP errors in `error_log`. Posts 34,116, post meta 526,778 and users 4 identical before and after; options 120,529 before and 120,528 after (one fewer, not traced; likely an expired transient). The home page answers 302 to the login page (the staging guard). Not checked: the screens in a browser, a real mail or calendar job run, and production (`animalwrites.in` not touched).



## The four InsightWeb tenants (1 Dec 2026)

All on one Hostinger server (ssh port 65002), each at `~/domains/<site>/public_html`. Production sites (animalwrites.in, wugweb.com) are not in this list and were not touched.

| Site | Kind | Site layer | InsightWeb |
| --- | --- | --- | --- |
| staging.animalwrites.in | staging copy of Animal Writes | `wp-content/mu-plugins/animalwrites-insightweb` (from `sites/animalwrites/insightweb/`) | 1.6.0 (0821760) |
| test.wugweb.com | test site, no content | none | 1.6.0 (0821760) |
| musiclinkd.com | live client site | none | 1.6.0 (0821760) |
| ikanhealth.in | live client site | none | 1.6.0 (0821760) |

Deployed 1 Dec 2026 by file sync of the built zip (`rsync --delete` into `wp-content/plugins/insightweb/`). Backups first, in `~/aw-backups/20261201-124515-iw-6adc0e5-<site>/`: `plugin-insightweb.tgz` and `db.sql.gz` (mysqldump; `wp db export` fails on this server with no message). Checked with `wp eval-file` as an administrator: version, active, carry-over, tables, roles, campaign types, Recommendations tab, Content types row, debug.log growth; home pages 200 (staging 302, its guard). Not checked: the screens in a signed-in browser.

Same day, later: 0821760 (sha256 e313f1a2bca5b136) on all four, 4 files changed, nothing deleted; backups in `~/aw-backups/20261201-125623-iw-0821760-<site>/` (plugin, and the two options `rankweb_seo_settings` and `insightweb_numbers` as JSON). InsightWeb now keeps its numbers only in `insightweb_numbers` and never writes RankWeb's option. No site had numbers stored (all defaults), so nothing moved; values read the same before and after; debug.log growth 0.

### 1 Dec 2026: DirectoryWeb claim page head band on staging.animalwrites.in, over SSH

Owner's go in chat. Since `e5d5487` (29 Nov) every claim page for a listing (`/claim/?listing=<ID>`) ran out of memory, because `directoryweb_head_band()` called itself. Fix: two files copied by hand; the rest of the `4a7b5ef` DirectoryWeb build was not changed.

- `wp-content/plugins/directoryweb/includes/claims/claim-page.php`: md5 `651feecc` → `0ad0c1ac` (repo `eef80ca`).
- `wp-content/mu-plugins/animalwrites-directoryweb/site.php`: md5 `66681ddf` → `907f8991` (repo `3ceda2c`). It hooks `directoryweb_head_band_html`, so the band is the theme's `aw_head_band()` again.

Backups in `~/aw-backups/20261201-140239-dw-headband/` (`claim-page.php`, the pre-fix file, which is the same as the repo at `eef80ca~1`; and `mu-site.php`).

Checked with `wp eval` on listing 26496. `directoryweb_claim_head_band()` returns the theme band (1,078 bytes, `kit-section` markup). The `[directoryweb_claim_page]` shortcode renders (48,796 bytes, the listing's name shown). `error_log` did not grow. Not checked: the page in a signed-in browser (anonymous visits get the staging guard's 302 to the login page). Production not touched.

### 1 Dec 2026: RankWeb 2.7.0 on musiclinkd.com and ikanhealth.in, over SSH

Owner's go in chat. Built from `kits-suite` at `6ec7cb5` (`tools/build/build-dist.py --track commercial`) and copied with `rsync -az --delete` into `wp-content/plugins/rankweb/`. 2.6.0 → 2.7.0: 130 files new, 8 changed, 106 removed (the editor and panel scripts moved under `assets/admin/`). Backups first, in `~/aw-backups/20261201-142918-rw-2.7.0-<site>/`: `plugin-rankweb.tgz` and `db.sql.gz` (mysqldump; 123 and 104 tables). After the copy, a checksum dry run showed 0 differences, RankWeb is active at 2.7.0, the `site-checks` module class loads, the home pages answer 200 and `error_log` did not grow. Not checked: the screens in a signed-in browser.

Same check, all tenants against `kits-suite` `6ec7cb5`, file by file. Every other plugin on staging, test.wugweb.com, musiclinkd.com and ikanhealth.in matches, except:

- musiclinkd.com DirectoryWeb 1.6.0 (126 files behind). Not upgraded: the site keeps 140 listings as `aw_listing`, and the current DirectoryWeb registers `directoryweb_listing` with no migration in the plugin; upgrading would hide them.
- staging.animalwrites.in: Kits Core (inactive) has 105 differences, mostly SCF `acf-json` files that are not in the build; PlanWeb `includes/core/store.php` differs; DirectoryWeb lacks `acf-json/group_directoryweb_listing_photos.json`. Left as they are; they come from other work on staging.
- test.wugweb.com SourceWeb: `sourceweb.php` and `uninstall.php` differ, `includes/core/migrate.php` missing. Left as it is.

### 1 Dec 2026: SourceWeb on test.wugweb.com brought level with kits-suite, over SSH

Owner's go in chat ("use SSH to update plugins on the tenants"). Built from `kits-suite` at `6ec7cb5`. Before: same 0.8.0 header, but `sourceweb.php` and `uninstall.php` older and `includes/core/migrate.php` missing. Backup in `~/aw-backups/20261201-144345-sw-0.8.0-test.wugweb.com/` (`plugin-sourceweb.tgz`, `db.sql.gz`, 70 tables). After: checksum dry run 0 differences, active 0.8.0, home page 200, `error_log` did not grow.

Staging, same day 09:02 UTC: another session checked out `d830f6c` of the Animal Writes repo in staging's `aw_deploy` and replaced the seven Kits plugin folders with links into it (DirectoryWeb 1.2.0, InsightWeb 1.0.0, Kits Core 1.1.0, MailWeb 3.3.0, PlanWeb 0.2.0, RankWeb 2.1.0, SourceWeb 0.1.0). The Kits builds recorded above for staging (including the claim-page fix) are no longer what staging runs. Not changed back here: waiting for the owner. Listings intact (9,415 `directoryweb_listing`).

Checked again at 09:20 UTC: staging is back as it was before 09:02 (restored by the other session; `aw_deploy` at `415e4ad`, the seven plugin folders are real folders again). Against `kits-suite` the files show the same differences as the morning check (DirectoryWeb 1, Kits Core 105, PlanWeb 1, the rest 0); `claim-page.php` `0ad0c1ac` and the site layer `907f8991` are in place; listing 26496 draws the theme band; 9,415 listings.

### 1 Dec 2026: staging.animalwrites.in brought fully level with kits-suite, over SSH

Owner's go in chat ("use SSH to update"). Staging's PlanWeb `includes/core/store.php` carried a hand edit (05:31 UTC: skip a taxonomy SCF registered first); it was taken into the repo first (`4cf7882`), so the update keeps it. Backup in `~/aw-backups/20261201-145309-kits-staging/` (`plugins-kits-core-directoryweb-planweb.tgz` and `db.sql.gz`, 184 tables). Copied with `rsync -az --delete`: Kits Core (inactive; 88 old files and 7 field groups from 24 Nov removed, 10 updated, 1 added), DirectoryWeb (`acf-json/group_directoryweb_listing_photos.json` added), PlanWeb (no change after the repo fix). After: all seven plugins show 0 differences against the build; versions DirectoryWeb 1.7.0, InsightWeb 1.6.0, Kits Core 1.5.5 (inactive), MailWeb 3.9.0, PlanWeb 0.9.0, RankWeb 2.7.0, SourceWeb 0.8.0; the three PlanWeb taxonomies registered; listing 26496 draws the theme band; 9,415 listings and 125 PlanWeb entries; `error_log` did not grow; home 302 (the guard). The seven `mu-plugins/animalwrites-*` site layers were not changed.

### 1 Dec 2026: staging's seven site layers under one mu-plugin, over SSH

Owner's go in chat ("do it. use ssh"). The seven `wp-content/mu-plugins/animalwrites-<name>/` folders and their seven one-line loaders became one loader `animalwrites-site.php` (repo `sites/animalwrites/animalwrites-site.php`) and one folder `animalwrites-site/<name>/`; the layer files were copied unchanged (they matched the repo before the move) and load in the same order. Backup of the whole `mu-plugins` folder in `~/aw-backups/20261201-145653-mu-one-layer/mu-plugins.tgz`. Checked with `wp eval-file` before and after: 3,223 hooks, 5,508 callbacks, 9,674 functions (same name fingerprints), 37 post types, 18 taxonomies; all 44 layer files load from `animalwrites-site/`; listing 26496 draws the theme band; 9,415 listings; `error_log` did not grow; home 302 (the guard). Production has no site layers and was not touched.

### 1 Dec 2026: theme blocks, footer and content-type cleanup on staging.animalwrites.in (theme-blocks session wrap-up)

Already on staging and in git (a checksum dry run of `sites/animalwrites/one-theme/kits-by-wugweb` against staging shows only `acf-json/*`, `acf-json/kits-card/group_kits_card.json` and `includes/press.php` differing; those are other sessions' work and were not pushed from here): blocks `news-row`, `news-panel`, `story-card`, `topic-card`, `industry-card`, `card-slider` with their patterns; the rebuilt footer (brand plus two link columns, one-row legal strip); the DB-saved footer template part 35232 deleted (backup `~/aw-backups/footer-35232.20261129.html`); `kits_content_type` terms cleaned (backup `~/aw-backups/20261129-content-type-terms-before-cleanup.json`); six plugins redeployed with sha256 matches.

Reverted at the owner's request, so not pending: the home-page card picture, source and chip fixes, and every card-width change (theme folder equals `1651e21` plus the new blocks).

Open:
- Volunteer as a person type: owner said leave it. Nothing done.
- Whether pages get the Page content type: asked, no answer.
- Staging news posts have no featured images (11 of 12 latest; the 12th's file is missing) and the publisher registry has no icons; cards show no source because posts still carry `aw_source_*` while SourceWeb reads `sourceweb_source_*`. Owner chose to revert the fixes; copying uploads and icons from production is undecided.
- Production still runs the old theme; the `aw_*` to `sourceweb_*`/`directoryweb_*` data rename is not done.
- Duplicate Contact pages (`contact`, `contact-2`).
- CI: the 07:28 UTC smoke failure (`directoryweb` 2 checks, `suite` 1) was green again by the 09:14 UTC run; the 09:24 UTC run's smoke job was still running when checked. The "Animal Writes site layer tests" failure is not in recent runs.

Same day, 09:31 UTC: staging compared with `kits-suite` `9cc9e38`. Plugins and site layers match, except the SourceWeb layer header comment (copied; backup `~/aw-backups/20261201-145653-mu-one-layer/sourceweb-site.php.before-comment`) and DirectoryWeb's 8 `acf-json` field groups, which were re-saved on staging at 09:28 to 09:29 UTC (SCF's own keys added, labels on top) while other work was editing the theme's field groups and `inc/core/` files there (the theme field groups, taxonomy files and `includes/press.php` are the owner's own edits, owner 1 Dec). Not overwritten; left as they are.

### 6 Dec 2026: wugweb-kits theme 0.9.257 and 0.9.258 on test.wugweb.com, over SSH

Owner's go in chat ("yes. use SSH"). Files copied from the test repo (`8ab333f`, then `d5c0993`-era CSS fixes and `0.9.258`): `assets/css/card-states.css`, `style.css`, `styles/cards/card-impact.json`, `styles/cards/card-impact-expanded.json`, `patterns/card-impact.php`, `patterns/card-impact-expanded.php`, `patterns/impact-page.php`, `inc/core/registry-numbers.json`, `docs/card-map.md`. Backup first: `~/postfix-20261203/theme-pre-0.9.257.tgz`; page 55 before the change: `~/postfix-20261203/impact-55.20261206-pre-variants.html`.

Incident: the first copy sent an empty `style.css` (a zsh redirect earlier in the same command line had truncated the local file). The theme was without its header for a few minutes; restored from git, theme active, then every copied file was checked by md5 against `git show HEAD` (9 of 9 match). Home, Impact, Experience, About, Blog, Work and Contact return 200. Deploy commands now run inside `bash -c` with the file list written out, and a checksum check after.

After: theme 0.9.258 active; Group styles "Card: Impact" and "Card: Impact, expanded" registered; patterns P-53 and P-54 under Patterns > Cards; page 55 uses them with 0 invalid blocks in the editor; no horizontal overflow at 375 px. A checksum dry run of the whole theme folder against the repo (acf-json excluded) shows 0 content differences. `inc/seo-engine.php` has uncommitted changes in the test checkout from another session; the server copy matches them; not touched.

InsightWeb on test: `includes/functions/recommendation-log.php` and `admin/pages/recommendations.php` match Kits `e6d9914` (check window 14 days). Deployed earlier the same day by another session; checked here by md5.


### 6 Dec 2026 (later): wugweb-kits theme 0.9.259 to 0.9.271 on test.wugweb.com, over SSH

Owner's go in chat ("ok. live too", "keep pushing via ssh"). Each deploy: backup tarball first (`~/postfix-20261203/theme-pre-0.9.2xx.tgz`), files listed literally inside `bash -c`, md5 of every file checked against the repo, `style.css` 227 bytes, `wp cache flush` and `wp litespeed-purge all`.

- 0.9.259 to 0.9.263: impact card states and slot figures; 404 rebuilt from the UAT 404 (`templates/404.html`, page-hero `notfound` with game, search, links); Rank Math 404 title (backup `rank-math-options-titles.20261206.json`).
- 0.9.264: phone layouts so the thank-you, contact error and 404 messages end inside one 375 x 812 screen (`form-status/style.css`, `page-hero/style.css`).
- 0.9.265 to 0.9.271: announcement bar (B-57) off the top and out of `parts/header.html`; single entries only; in place on desktop; below 1200px a bottom bar shown while the reader is in its section, on top of the sticky CTA bar. Tested with a private post (3248, now in the bin).
- Content: pages 49 and 64 (duplicate 404 pages) moved to the bin; saved block 651 deleted permanently on the owner's word; copies `~/postfix-20261203/post-*.20261206-pre-delete.html`.

### 7 Dec 2026: InsightWeb recommendation records (schema 7) on test.wugweb.com and staging.animalwrites.in, over SSH

Owner's go in chat ("once all green use SSH to update the plugin in test.wugweb.com and staging.animalwrites.in"). Built with `tools/build/build-dist.py --target insightweb --track commercial` at `a479da9` (main and kits-suite, CI green on all three runs), unpacked locally and copied with `rsync -a --delete` into `wp-content/plugins/insightweb`. A checksum dry run after each copy shows 0 differences. Plugin header stays 1.6.0. animalwrites.in (production) not touched.

The first copy to test.wugweb.com (`ee529cb`, backup `~/aw-backups/20261207-180157-testwugweb-insightweb.tgz` and `-insightweb_rec_log.json`) recorded schema 6 without creating `wp_insightweb_rec_history`: its column `explain` is a MySQL reserved word, and dbDelta does not report the refusal. The 14 issues were copied without history and 23 database errors went to `error_log` (1,437 to 20,816 bytes). Fixed in `a479da9` (column `explanation`, schema 7, the installer records the version only when every table exists, the migration fills missing history once).

| Site | Backup before | Schema | Tables | Records after `wp insightweb rec-run` | Checks |
| --- | --- | --- | --- | --- | --- |
| test.wugweb.com | `~/aw-backups/20261207-182030-testwugweb-insightweb.tgz`, `-insightweb_rec_log.json` | 6 to 7 | all five rec tables | 206 issues, 1 attempt, 193 observations, 23 history rows (the 14 copied issues' history filled; a second migration run adds nothing) | Recommendations tab renders as admin: Open 192, Rejected 5, Done 9, no PHP error text; `error_log` did not grow; home 200 |
| staging.animalwrites.in | `~/aw-backups/20261207-182206-staging-insightweb.tgz`, `-insightweb_rec_log.json` (empty log) | 4 to 7 | all five rec tables | 200 issues, 1 attempt, 200 observations | Recommendations tab renders as admin: Open 200, no PHP error text; `error_log` did not grow; home 302 to the login page as before |

Both first attempts are stored as failed, as the rules require while a needed source is not ok and fresh: on test.wugweb.com Bing crawl and Bing keywords failed, Clarity not connected and Rising stale; on staging URL Inspection, Clarity and Rising failed and Search Console and PageSpeed stale.

### 7 Dec 2026 (later): InsightWeb 1.7.0 on test.wugweb.com and staging.animalwrites.in, over SSH

Owner's go in chat ("update the staging and test with the new version", "use SSH"). Version raised to 1.7.0 at `fdec237` (main and kits-suite, CI green on all three runs); same code as `a479da9` apart from the version and the notes. Built with `tools/build/build-dist.py --target insightweb --track commercial`, copied with `rsync -a --delete`; checksum dry run 0 differences on both. Backups first: `~/aw-backups/20261207-185602-{testwugweb,staging}-insightweb.tgz`. animalwrites.in (production) not touched.

| Site | Before | After | Checks |
| --- | --- | --- | --- |
| test.wugweb.com | 1.6.0 header (code `a479da9`) | 1.7.0, active, schema 7 | migration reports done; Recommendations tab renders as admin with Open 192, Rejected 5, Done 9 and no PHP error text; `error_log` unchanged (20,816 bytes); home 200 |
| staging.animalwrites.in | 1.6.0 header (code `a479da9`) | 1.7.0, active, schema 7 | migration reports done; Recommendations tab renders as admin with Open 200 and no PHP error text; `error_log` unchanged (752 bytes); login page 200 |

### 11 Dec 2026: InsightWeb 1.7.0 (main `6952a745`) on test.wugweb.com, over SSH

Owner's go in chat ("ssh to test.wugweb.com"), under the standing rule that the test site is updated once main is current and CI is green. CI green on `6952a745` (all jobs, PHP 8.0 to 8.3 and the Playground smoke). Built with `tools/build/build-dist.py --target insightweb --track commercial` (197 files), copied with `rsync -a --delete`; checksum dry run 0 differences afterwards. Not included: the Rising logos, column widths, score rings and Meta box alignment (branch `iw/owner-rising-sources`), and multisite (branch `iw-dev/multisite`).

Backups first, in `~/aw-backups`: `20261211-080816-testwugweb-insightweb.tgz` (185 files, count matches the folder) and `20261211-080816-testwugweb-insightweb-db.sql.gz` (the 13 InsightWeb tables, by `mysqldump`; `wp db export` exited 255 with no message).

| Site | Before | After | Checks |
| --- | --- | --- | --- |
| test.wugweb.com | 1.7.0, 185 files | 1.7.0, active, 197 files | new code loaded (`insightweb_si_link_put_many` exists); home 200, login 200; `error_log` unchanged (21,485 bytes); scheduled hooks present, including `insightweb_reader_run` and `insightweb_fetch_favicons`; keywords read with no database error (502 keywords; 1 demand term reaches the SourceWeb filter, 0 before the `lang` fix) |

Key tests run read-only after the copy (pass or fail and the message only): Context.dev OK; Bing Webmaster refused (NotAuthorized); PageSpeed key reported not valid; Ahrefs 401; Brandfetch 403 on `/v2/viewer`. Not yet checked in a browser: the admin screens.

### 11 Dec 2026: InsightWeb 1.7.0 (main `484dac7e`) on test.wugweb.com and wugweb.com, over SSH

Owner's go in chat ("now we have production wugweb.com along with test.wugweb.com so you SSH to both"; "set up all adaptro then we enter key"). CI green on `484dac7e` (all jobs). One build (`insightweb.zip`, 201 files, every PHP file lints clean) copied to both sites with `rsync -a --delete`; a checksum dry run afterwards showed 0 differences on each.

Backups first, in `~/aw-backups`: `20261211-105237-testwugweb-insightweb.tgz` (197 files, count matches); `20261211-105317-wugweb-insightweb.tgz` (185 files, count matches) and `20261211-105317-wugweb-insightweb-db.sql.gz` (the 13 InsightWeb tables, by `mysqldump`). The test site's tables were dumped earlier the same day (`20261211-080816`).

| Site | Before | After | Checks |
| --- | --- | --- | --- |
| test.wugweb.com | 1.7.0 (main `6952a745`), 197 files | 1.7.0, active, 201 files | integration kinds now include meta, pinterest and openai-ads; the saved meta, pinterest and openai entries are still kind "generic" (not converted); home 200, login 200; `error_log` unchanged (21,485 bytes) |
| wugweb.com | 1.7.0 (7 Dec build), 185 files | 1.7.0, active, 201 files | 11 integration kinds; 512 keywords; no database error; home 200, login 200; no `error_log` file in the site root |

In this build: the Meta, Pinterest, OpenAI ads and Ahrefs read adapters, the rank services' run lines, batched link writes, the Bing keyword `lang` fix, the Trends "no results" fix. Not in it: the per-source run lines and the Bing "site not in this account" message (`e1ea537c`, merged after the build). Not yet checked in a browser: the admin screens.

### 11 Dec 2026: InsightWeb 1.7.0 (main `878393dd`) on test.wugweb.com and wugweb.com, over SSH

Second copy of the day, under the same owner's go (both sites over SSH; all adapters first). CI green on `878393dd` (all jobs). One build (204 files, every PHP file lints clean) copied to both with `rsync -a --delete`; checksum dry run afterwards: 0 differences on each.

Backups first, in `~/aw-backups`: `20261211-110718-testwugweb-insightweb.tgz` and `20261211-110729-wugweb-insightweb.tgz` (201 files each, counts match). Tables were dumped earlier the same day.

| Site | Before | After | Checks |
| --- | --- | --- | --- |
| test.wugweb.com | 1.7.0 (main `484dac7e`), 201 files | 1.7.0, active, 204 files | Semrush read and the run-line helper loaded; 11 integration kinds; home 200, login 200; `error_log` unchanged (21,485 bytes) |
| wugweb.com | 1.7.0 (main `484dac7e`), 201 files | 1.7.0, active, 204 files | same; home 200, login 200; no `error_log` file |

Added by this build: the Semrush read, AdSense through Site Kit, the per-source run lines, the Bing "site not in this account" message.

Settings changed on test.wugweb.com only, by the orchestrator at the owner's request ("all is already entered check test.wugweb.com"): the saved meta, pinterest and openai entries switched from kind "generic" to meta, pinterest and openai-ads (the earlier definitions are kept in the option `insightweb_custom_backup_20261211`); the OpenAI pixel id the owner gave in chat saved on the openai entry; one OpenAI ads read run (3 calls: no ad activity in 28 days, 50 recent pixel events). Not yet checked in a browser: the admin screens.

### 18 Dec 2026: current main on test.wugweb.com

At the owner's word ("ssh to test.wugweb.com for testing", then "merge branches and then ssh"). test.wugweb.com only; wugweb.com and every other site untouched. CI green on `a8a35ed2` (all jobs) before the copy. One commercial build (214 files, sha256 `b45a0f53dc0a8121`) copied with `rsync --delete`; a second pass with `--checksum --dry-run --itemize-changes` listed no difference.

Backup first, in `~/aw-backups`: folder `test.wugweb.com-insightweb-20261218-pre-main` (204 files, count matches the site before the copy). The database tables were not dumped before this copy.

| Site | Before | After | Checks |
| --- | --- | --- | --- |
| test.wugweb.com | 1.7.0 (main `878393dd`), 204 files | 1.7.0 (main `a8a35ed2`), active, 214 files | rule set 2 loaded; home 200, login 200; `admin_init` runs under WP-CLI with no error; InsightWeb cron events scheduled |

Added by this build: everything merged from 11 to 18 Dec 2026 (see the plugin CHANGELOG): the header bar, tables that keep every column, the 768 and 375 px layout, Settings → Connections, the Recommendations rule changes under rule set 2, the SVG logo cleaner, the Plugin Check clean-up.


### 18 Dec 2026 (later): main `342bb3ed` on test.wugweb.com, over SSH

At the owner's word ("test.wugweb.com only for now . ssh it", then "use SSH only"). test.wugweb.com only; wugweb.com and every other site untouched. The plugin code of `342bb3ed` is that of `5787ddb7` (CI green, all jobs) plus changelog lines; CI on `342bb3ed` itself was still running at the time of the copy. One commercial build (222 files, sha256 `04197582c35c9d74`, `php -l` clean on every file) copied with `rsync --delete`; a second pass with `--checksum --dry-run --itemize-changes` listed no difference.

Backup first, on the server in `~/aw-backups`: folder `test.wugweb.com-insightweb-20261218-pre-342bb3ed`, holding the plugin folder as it was (214 files, count matches the site before the copy) and `insightweb-tables.sql.gz`, a dump of the 28 InsightWeb tables (gzip verified, 28 `CREATE TABLE` statements). `wp db export` exits 255 with no message on this host, so the dump was made with `mysqldump` and a temporary credentials file, deleted after use.

| Site | Before | After | Checks |
| --- | --- | --- | --- |
| test.wugweb.com | 1.7.0 (main `a8a35ed2`), 214 files | 1.7.0 (main `342bb3ed`), active, 222 files | rule set 3 loaded; `insightweb_db` 9 and the 14 `kr_*` columns present on the scores table; 513 score rows and 269 recommendation items in place after the upgrade; 20 InsightWeb cron events scheduled; home 200, login 200; `admin_init` runs under WP-CLI with no error; no `debug.log`; newest `error_log` line is from 17 Dec |

Added by this build: the multisite set-up and clean-up, Add integration polish, the view links as pills, the reopen record, one-line notices and the toast, plain-permalink page keys, the Overview warning fix, the drop-down navigation bar with the sticky bar on phones, Keyword Rank steps 1, 2, 3 and 5 (model core, one volume rule with rule set 3, input states, the score store with schema 9; no score changes on screen). Not in this build: Recommendations F11 and F8, the Keyword Rank scoring switch.

Not checked: the admin screens in a browser on the site (the new bar, phone widths); row counts before the copy were not taken (the dump holds them).

### 18 Dec 2026 (later still): main `b451f945` on test.wugweb.com, over SSH

At the owner's word ("test.wugweb.com only for now . ssh it"; this copy carries Recommendations F11 and F8, merged after the `342bb3ed` copy). test.wugweb.com only; wugweb.com and every other site untouched. CI green on `b451f945` (all jobs) before the copy. One commercial build (222 files, sha256 `e09bf7945e9f54e0`, `php -l` clean on every file) copied with `rsync --delete`; a second pass with `--checksum --dry-run --itemize-changes` listed no difference.

**No backup was taken before this copy. This broke the rule.** The backup step failed on a quoting error in the script (the SSH command held in a shell variable, which zsh does not split), the guard that should have stopped the script did not catch the failure, and the copy ran. What exists instead, in `~/aw-backups/test.wugweb.com-insightweb-20261218-pre-b451f945` on the server: the `342bb3ed` build (222 files, sha256 `04197582c35c9d74`, the exact files this copy overwrote) uploaded from the build machine after the copy; `insightweb-tables.sql.gz`, a dump of the 28 InsightWeb tables taken after the copy (gzip verified, 28 `CREATE TABLE` statements); and a `README.txt` saying so. The dump taken before the `342bb3ed` copy an hour earlier is still in its own folder. This copy changes no schema and no rule set.

| Site | Before | After | Checks |
| --- | --- | --- | --- |
| test.wugweb.com | 1.7.0 (main `342bb3ed`), 222 files | 1.7.0 (main `b451f945`), active, 222 files | rule set 3; `insightweb_db` 9; 513 score rows and 269 recommendation items, the same counts as after the `342bb3ed` copy; 20 InsightWeb cron events; home 200, login 200; `admin_init` runs under WP-CLI with no error; no `debug.log`; newest `error_log` line is from 17 Dec |

Added by this build: Recommendations F11 (an expected click rate of exactly zero is Missing) and F8 (branded terms left out of the striking-distance and content-gap lists), and changelog corrections.

Not checked: the admin screens in a browser on the site.

### 18 Dec 2026 (fourth copy): InsightWeb from main `2a1fb4d5` on test.wugweb.com, over SSH

At the owner's word ("comitt push deploy merge"). test.wugweb.com only; wugweb.com and every other site untouched. CI on `2a1fb4d5` was red in one job, "Package Distribution Artifacts", because `plugins/rankweb/assets/admin.css` no longer matched its template after another change to RankWeb; nothing in InsightWeb failed. InsightWeb was checked on the build machine instead: 145 plain test files with no failure, and the last green CI run that covered the same InsightWeb files but for three guard lines was `fedb3e07`. One commercial build of InsightWeb only (222 files, sha256 `fb2685f4216f0002`, `php -l` clean on every file) copied with `rsync --delete`; a second pass with `--checksum --dry-run --itemize-changes` listed no difference.

Backup taken first, as its own step, and read before the copy: `~/aw-backups/test.wugweb.com-insightweb-20261218-pre-2a1fb4d5` on the server holds the plugin folder as it was (222 files) and `insightweb-tables.sql.gz` (the 28 InsightWeb tables, 1,258,834 bytes, gzip verified, 28 `CREATE TABLE` statements).

| Site | Before | After | Checks |
| --- | --- | --- | --- |
| test.wugweb.com | 1.7.0 (main `b451f945`), 222 files | 1.7.0 (main `2a1fb4d5`), active, 222 files | rule set 3; `insightweb_db` 9; 837 score rows and 282 recommendation items (the daily run has added rows since the last copy); 20 InsightWeb cron events; the tab label reads "Trending"; home 200, login 200; no `debug.log`; newest `error_log` line is from 17 Dec |

Added by this build: the navigation bar's clearer current location and right-to-left fix; Keywords, Trending and Pages directly on the bar with the Search group removed; "Rising" shown as "Trending" (addresses unchanged); the direct-access guard on three files; a test fix. No schema change and no rule set change.

Not checked: the admin screens in a browser on the site.

### 18 Dec 2026 (fifth copy): InsightWeb from main `a0455508` on test.wugweb.com, over SSH

At the owner's word ("on test.wugwbecom aftr dev"). test.wugweb.com only; wugweb.com and every other site untouched. The InsightWeb change in this build is pull request 56 (merge `811a6948`), whose 14 CI checks passed; `a0455508` adds only an installs record on top. Before the pull request was opened the same commits passed 150 plain test files with 0 problems, the generated-CSS check (33 files) and the script syntax check. Built from `a0455508`: 222 files, sha256 `beda84e62ae8f28b`, `php -l` failures 0, version 1.7.0.

Backup taken first, as its own step, and read before the copy: `~/aw-backups/test.wugweb.com-insightweb-20261218-pre-a0455508` on the server holds the plugin folder as it was (222 files) and `insightweb-tables.sql.gz` (the 28 InsightWeb tables, 1,259,014 bytes, gzip verified, 28 `CREATE TABLE` statements).

| Site | Before | After | Checks |
| --- | --- | --- | --- |
| test.wugweb.com | 1.7.0 (main `2a1fb4d5`), 222 files | 1.7.0 (main `a0455508`), active, 222 files | copy exit 0 and a checksum comparison with 0 differences; `insightweb_db` 9; 837 score rows and 282 recommendation items; 20 InsightWeb cron events; home 200, login 200; no `debug.log` |

Added by this build: a compact navigation row for 1366 and 1280 px laptops; Skills inside Settings, as the last entry of its drop-down; the Context.dev key as a row in Other keys, with the Icons block removed (logo fetching unchanged); the Overview date field's focus ring; Trending's radios and intro; accessibility names and heading order; one primary button on Connections, the Settings pills in one row at 375 px and no inline width (design audit, batch A). No schema change and no rule set change.

The one `error_log` line dated 18 Dec ("Table wp_insightweb_runs doesn't exist", through WP-CLI at 07:07 UTC) was made by a read-only query typed by hand during a check before this copy, against a table name that does not exist; no plugin code made it.

Not checked: the admin screens in a browser on the site; the rule set constant was not read this time.

### 18 Dec 2026: InsightWeb from main `9ba57c37` on wugweb.com (production), over SSH

At the owner's word ("update both prod and test", "us e ssh for both"). The build is the one copied to test.wugweb.com earlier the same day (built from `a0455508`; `9ba57c37` adds only an installs record): 222 files, sha256 `beda84e62ae8f28b`, `php -l` failures 0, version 1.7.0. It does NOT contain the Keyword Rank scoring switch (pull request 57, merged afterwards as `3ea06e85`). test.wugweb.com already ran this code and was not copied again.

Backup taken first, as its own step, and read before the copy: `~/aw-backups/wugweb.com-insightweb-20261218-pre-9ba57c37` on the server holds the plugin folder as it was (204 files, the build of 11 Dec), `insightweb-tables.sql.gz` (the 28 InsightWeb tables, 1,259,047 bytes, gzip verified, 28 `CREATE TABLE` statements) and `insightweb-options.json` (InsightWeb's options, readable by the account only).

| Site | Before | After | Checks |
| --- | --- | --- | --- |
| wugweb.com | 1.7.0 (build of 11 Dec), 204 files, `insightweb_db` 8 | 1.7.0 (main `9ba57c37`), active, 222 files, `insightweb_db` 9 | copy exit 0 and a checksum comparison with 0 differences; row counts the same before and after (876 score rows, 282 recommendation items, 7,232 observation rows, 876 keywords); 20 InsightWeb cron events; home 200, login 200; no `debug.log`; no new `error_log` line (newest is 17 Dec) |

Before the copy, one read-only Bing Webmaster call was made on this site through the plugin's own code (GetCrawlIssues, for bug 25): it answered with 0 rows and wrote nothing.

Not checked: the admin screens in a browser on the site; the next daily run on the new code.

### 18 Dec 2026: InsightWeb from main `048570c3` on test.wugweb.com, wugweb.com and staging.animalwrites.in, over SSH

At the owner's word ("once done also ssh to test and prod of wugeb and staging.animalwritesi.in too"), after pull request 61 merged with all 14 checks passed. One build for all three: 222 files, sha256 `c790be0845a1`, `php -l` failures 0, version 1.7.0. It contains the Keyword Rank scoring switch (pull request 57) and its follow-up (pull request 61: a disconnected Search Console's stored position is not used), so keyword scores are recalculated by the new model at each site's next daily run.

Backups taken first on each site, as their own step, and read before each copy, under `~/aw-backups` on the server: `test.wugweb.com-insightweb-20261218-pre-048570c3` (plugin folder 222 files; table dump 1,259,968 bytes, 28 `CREATE TABLE`: the test database also holds a `wwl_` copy of the tables), `wugweb.com-insightweb-20261218-pre-048570c3` (222 files; 14 tables, 635,995 bytes; options file) and `staging.animalwrites.in-insightweb-20261218-pre-048570c3` (185 files; 23 tables including the older `aw_si` ones, 19,792,463 bytes; options file). Every dump: gzip verified, ends with "Dump completed", no error lines. The first dump attempt on the test site (`wp db export`) wrote nothing and was redone with `mysqldump` before the copy.

| Site | Before | After | Checks |
| --- | --- | --- | --- |
| test.wugweb.com | 1.7.0 (main `a0455508`), 222 files, `insightweb_db` 9, kw_db 4 | 1.7.0 (main `048570c3`), active, 222 files, `insightweb_db` 9, kw_db 4 | copy exit 0, checksum comparison 0 differences; counts the same (837 score rows, 282 recommendation items, 6,673 observation rows); 20 cron events; home 200, login 200; no `debug.log`; no new `error_log` line |
| wugweb.com | 1.7.0 (main `9ba57c37`), 222 files, `insightweb_db` 9, kw_db 4 | 1.7.0 (main `048570c3`), active, 222 files, `insightweb_db` 9, kw_db 4 | copy exit 0, checksum comparison 0 differences; counts the same (876 score rows, 282 recommendation items, 7,232 observation rows, 876 keywords); 20 cron events; home 200, login 200; no `debug.log`; no new `error_log` line (newest is 17 Dec) |
| staging.animalwrites.in | 1.7.0 (older build), 185 files, `insightweb_db` 7, kw_db 3, 13 InsightWeb tables, 18 cron events | 1.7.0 (main `048570c3`), active, 222 files, `insightweb_db` 9, kw_db 4, 14 tables, 20 cron events | copy exit 0, checksum comparison 0 differences; counts the same (16,836 keywords, 16,836 score rows, 317,048 observation rows, 200 recommendation items); SourceWeb, RankWeb, DirectoryWeb and MailWeb still active; home 302 and login 200, both as before; no `debug.log`; no new `error_log` line (newest is 28 Nov) |

Not checked: the admin screens in a browser on any of the three; the next daily run on the new scoring code; the Animal Writes adapter plugins beyond the site loading.

### 18 Dec 2026: InsightWeb from main `a52c784e` on test.wugweb.com and wugweb.com, over SSH

At the owner's word ("SSH TO WUGWEB AND TSRT WHEN MERGED"), after pull request 65 (Sourcing keywords sub-tab, shared Export selected helper) merged with all checks passed. One build for both: 226 files, sha256 `a958a7cf7407`, `php -l` failures 0, version 1.7.0. staging.animalwrites.in was not named and was not copied; it stays on main `048570c3`.

Backups taken first on each site, as their own step, and read before each copy, under `~/aw-backups` on the server: `test.wugweb.com-insightweb-20261218-pre-a52c784e` (plugin folder 222 files; 14 tables, 624,387 bytes; options file) and `wugweb.com-insightweb-20261218-pre-a52c784e` (222 files; 14 tables, 636,079 bytes; options file). Both dumps: gzip verified, end with "Dump completed", no error lines.

| Site | Before | After | Checks |
| --- | --- | --- | --- |
| test.wugweb.com | 1.7.0 (main `048570c3`), 222 files, `insightweb_db` 9 | 1.7.0 (main `a52c784e`), active, 226 files, `insightweb_db` 9 | copy exit 0, checksum comparison 0 differences; counts the same (837 keywords, 837 score rows, 6,678 observation rows, 282 recommendation items); the shared export function is loaded; 20 cron events; home 200, login 200; no `debug.log` |
| wugweb.com | 1.7.0 (main `048570c3`), 222 files, `insightweb_db` 9 | 1.7.0 (main `a52c784e`), active, 226 files, `insightweb_db` 9 | copy exit 0, checksum comparison 0 differences; counts the same (876 keywords, 876 score rows, 7,232 observation rows, 282 recommendation items); the shared export function is loaded; 20 cron events; home 200, login 200; no `debug.log`; no new `error_log` line (newest is 17 Dec) |

SourceWeb is not active on either site, so the Fetched and Published columns of Sourcing keywords read "Not available" there. The one 18 Dec `error_log` line on test.wugweb.com at 08:44 UTC ("Unknown column 'url'" on `wp_insightweb_kw_pages`) is from a hand-typed read-only query made while checking bug 13 before this copy, not from the plugin.

Not checked: the admin screens in a browser on either site, including the new sub-tab and a real CSV download.

### 19 Dec 2026: InsightWeb from main `8f8680bb` on test.wugweb.com and wugweb.com, over SSH

At the owner's word ("ok", to "Copy the current main to test.wugweb.com and wugweb.com over SSH now?"). One build for both: 231 files, sha256 `25e7dafd2838`, `php -l` failures 0, version 1.7.0. It adds, over `6607e333`: the Server introduction in plain words (pull request 100) and the Overview status cards that say each thing once, with the state as a word and an icon (101). Eight plugin files differ; no schema step (`insightweb_db` stays 10). staging.animalwrites.in was not named and was not copied; it stays on main `048570c3`. The theme was not touched.

Backups taken first on each site, as their own step, and read before either copy, under `~/aw-backups` on the server: `test.wugweb.com-insightweb-20261219-pre-8f8680bb` (plugin folder 231 files; 14 tables, 654,306 bytes; options file) and `wugweb.com-insightweb-20261219-pre-8f8680bb` (231 files; 14 tables, 706,513 bytes; options file). Both dumps: gzip verified, end with "Dump completed", no error lines.

| Site | Copy | Checks |
| --- | --- | --- |
| test.wugweb.com | 1.7.0 (main `6607e333`) to 1.7.0 (main `8f8680bb`), active, 231 files; copy exit 0, checksum comparison 0 differences | `insightweb_db` 10, keyword schema 4; 14 tables; keywords 835 and score rows 835, as before; 21 cron events (the weekly report job is absent because the emailed report is switched off on this site); the new card code loads; home 200, login 200; no `debug.log`; no `error_log` line after the copy |
| wugweb.com | 1.7.0 (main `6607e333`) to 1.7.0 (main `8f8680bb`), active, 231 files; copy exit 0, checksum comparison 0 differences | `insightweb_db` 10, keyword schema 4; 14 tables; keywords 876 and score rows 876, as before; 22 cron events; the new card code loads; home 200, login 200; no `debug.log`; no `error_log` line after the copy |

Not checked: the admin screens in a browser on either site. Amplitude is unchanged by this copy: still off on both sites until a key is saved in Settings → Connections.

### 19 Dec 2026: InsightWeb from main `6607e333` on test.wugweb.com and wugweb.com, over SSH, with the schema 9 to 10 step

At the owner's word ("ok", to "Copy the current main to test.wugweb.com and wugweb.com over SSH now, including the schema 9 to 10 step?"). One build for both: 231 files, sha256 `1cbc133c471b`, `php -l` failures 0, version 1.7.0. It adds, over `b21e5924`: the Amplitude tag from the plugin (pull request 95), missing values as words (97), priority and position tags and two copy fixes (98), Keyword Rank G7 to G10 (91), the notice close button (90), the inspector heading's focus ring (94), and uninstall by exact key (92). staging.animalwrites.in was not named and was not copied; it stays on main `048570c3`.

Schema step: `insightweb_db` 9 to 10 on both sites, on the first request after the copy. Three nullable columns were added to `insightweb_scores` (`kr_prev_cohort varchar(8)`, `kr_prev_pos decimal(5,1)`, `kr_prev_at datetime`); the table went from 26 to 29 columns, no row was backfilled (0 rows hold a value), and the row counts did not change. The Recommendations rule set is 4.

Backups taken first on each site, as their own step, and read before either copy, under `~/aw-backups` on the server: `test.wugweb.com-insightweb-20261219-pre-6607e333` (plugin folder 228 files; 14 tables, 654,926 bytes; options file) and `wugweb.com-insightweb-20261219-pre-6607e333` (228 files; 14 tables, 706,395 bytes; options file). Both dumps: gzip verified, end with "Dump completed", no error lines, and hold the scores table as it was before the step.

| Site | Copy | Checks |
| --- | --- | --- |
| test.wugweb.com | 1.7.0 (main `b21e5924`) to 1.7.0 (main `6607e333`), active, 231 files; copy exit 0, checksum comparison 0 differences | `insightweb_db` 10, keyword schema 4; 14 tables; keywords 835 and score rows 835, as before; 22 cron events; home 200, login 200; no `debug.log`; no `error_log` line after the copy |
| wugweb.com | 1.7.0 (main `b21e5924`) to 1.7.0 (main `6607e333`), active, 231 files; copy exit 0, checksum comparison 0 differences | `insightweb_db` 10, keyword schema 4; 14 tables; keywords 876 and score rows 876, as before; 22 cron events; home 200, login 200; no `debug.log`; no `error_log` line after the copy |

Amplitude, as found (read-only; the theme was not touched in this copy): both sites run the theme at 0.9.274, whose `functions.php` (modified 18 Dec, 10:20 UTC) no longer loads `inc/amplitude.php`, and neither home page carries an Amplitude tag. InsightWeb's tag is installed but prints nothing until a key is saved in Settings → Connections; no key is saved on either site. The file `inc/amplitude.php` is still in the theme folder on both sites, not loaded.

Not checked: the admin screens in a browser on either site; a real Amplitude event.

### 18 Dec 2026: InsightWeb from main `b21e5924` on test.wugweb.com and wugweb.com, over SSH

At the owner's word ("ssh and update pluygin in test/proid"). One build for both: 228 files, sha256 `4995aad9c209`, `php -l` failures 0, version 1.7.0. It adds, over `c7348fd3`: the Recommendations list and inspector redesign (pull request 83), one sub-tab component with the shared confirm dialog and switch (87), table widths at 1280 (86), the accessible name on the AI search table (85), and Search Console query-page rows keeping a `?p=N` address (88). No schema step: `insightweb_db` stays 9. Amplitude is not in this build, and the theme was not touched. staging.animalwrites.in was not named and was not copied; it stays on main `048570c3`.

Backups taken first on each site, as their own step, and read before either copy, under `~/aw-backups` on the server: `test.wugweb.com-insightweb-20261218-pre-b21e5924` (plugin folder 227 files; 14 tables, 624,035 bytes; options file) and `wugweb.com-insightweb-20261218-pre-b21e5924` (227 files; 14 tables, 636,151 bytes; options file). Both dumps: gzip verified, end with "Dump completed", no error lines.

| Site | Copy | Checks |
| --- | --- | --- |
| test.wugweb.com | 1.7.0 (main `c7348fd3`) to 1.7.0 (main `b21e5924`), active, 228 files, `insightweb_db` 9, keyword schema 4; copy exit 0, checksum comparison 0 differences | 14 tables; keywords 817 and score rows 817, as before; 20 cron events; the redesign's and the page-key functions load; home 200, login 200; no `debug.log`; no `error_log` line after the copy |
| wugweb.com | 1.7.0 (main `c7348fd3`) to 1.7.0 (main `b21e5924`), active, 228 files, `insightweb_db` 9, keyword schema 4; copy exit 0, checksum comparison 0 differences | 14 tables; keywords 856 and score rows 856, as before; 20 cron events; the redesign's and the page-key functions load; home 200, login 200; no `debug.log`; no `error_log` line after the copy |

Not checked: the admin screens in a browser on either site, including the redesigned Recommendations screen and the sub-tabs. Query-page rows stored before this copy are not migrated: a past `?p=N` row stays folded into "/" until that day is fetched again.

### 18 Dec 2026: InsightWeb from main `c7348fd3` on test.wugweb.com and wugweb.com, over SSH, and 20 seeded keywords deleted

At the owner's word ("yes..do SSH", to "Copy the current main to test.wugweb.com and wugweb.com, and delete the 20 seeded keyword rows from the InsightWeb keywords table on both, after a backup of each?"). One build for both: 227 files, sha256 `d048d122c88c`, `php -l` failures 0, version 1.7.0. It adds, over `1e7c34ca`: Sourcing keywords lists only SourceWeb's keywords (pull request 78), more Google Alerts feeds (77), the one Keyword Rank eligibility rule (75), the audit fixes to Export selected (80) and the gap-estimate label (82). staging.animalwrites.in was not named and was not touched; it stays on main `048570c3`.

Backups taken first on each site, as their own step, and read before anything changed, under `~/aw-backups` on the server: `test.wugweb.com-insightweb-20261218-pre-c7348fd3` (plugin folder 227 files; 14 tables, 624,418 bytes; options file) and `wugweb.com-insightweb-20261218-pre-c7348fd3` (227 files; 14 tables, 636,431 bytes; options file). Both dumps: gzip verified, end with "Dump completed", no error lines, and hold the seeded rows.

The seeded rows: 20 keywords of another site (ids 346 to 365 on both sites, role Include only, zero impressions and clicks), left in `insightweb_keywords` by an earlier build; no current code writes them. Before deleting, a read showed what refers to them: one score row each in `insightweb_scores`, and nothing in the keyword map, keyword pages, observations, PageSpeed backup or rising tables. The delete was guarded (exactly 20 rows matching id range, role and zero figures, or nothing).

| Site | Copy | Delete | Checks |
| --- | --- | --- | --- |
| test.wugweb.com | 1.7.0 (main `1e7c34ca`) to 1.7.0 (main `c7348fd3`), active, 227 files, `insightweb_db` 9; copy exit 0, checksum comparison 0 differences | 20 keyword rows and their 20 score rows; keywords 837 to 817, score rows 837 to 817; no database error | observation rows 6,678 and recommendation items 282 unchanged; no keyword with a sourcing role left; no score row without its keyword; 20 cron events; home 200, login 200; no `debug.log`; no new `error_log` line from the plugin |
| wugweb.com | 1.7.0 (main `1e7c34ca`) to 1.7.0 (main `c7348fd3`), active, 227 files, `insightweb_db` 9; copy exit 0, checksum comparison 0 differences | 20 keyword rows and their 20 score rows; keywords 876 to 856, score rows 876 to 856; no database error | observation rows 7,237 and recommendation items 282 unchanged; no keyword with a sourcing role left; no score row without its keyword; 20 cron events; home 200, login 200; no `debug.log`; no new `error_log` line from the plugin |

Each site's `error_log` has one line from 18 Dec (09:05 UTC on test, 09:28 UTC on wugweb.com), "Unknown column 'q'": a read-only query typed by hand over WP-CLI while tracing these rows, not a query the plugin runs.

Not checked: the admin screens in a browser on either site, including the Sourcing keywords empty state.

### 18 Dec 2026: InsightWeb from main `1e7c34ca` on test.wugweb.com and wugweb.com, over SSH

At the owner's word (a yes to "Copy the current main to test.wugweb.com and wugweb.com now?"), after pull requests 68 (one CSV formula guard) and 72 (every table is a standard data table) merged with all checks passed. One build for both: 227 files, sha256 `7593c562dc32`, `php -l` failures 0, version 1.7.0. staging.animalwrites.in was not named and was not copied; it stays on main `048570c3`.

Backups taken first on each site, as their own step, and read before each copy, under `~/aw-backups` on the server: `test.wugweb.com-insightweb-20261218-pre-1e7c34ca` (plugin folder 226 files; 14 tables, 624,412 bytes; options file) and `wugweb.com-insightweb-20261218-pre-1e7c34ca` (226 files; 14 tables, 636,308 bytes; options file). Both dumps: gzip verified, end with "Dump completed", no error lines.

| Site | Before | After | Checks |
| --- | --- | --- | --- |
| test.wugweb.com | 1.7.0 (main `a52c784e`), 226 files, `insightweb_db` 9 | 1.7.0 (main `1e7c34ca`), active, 227 files, `insightweb_db` 9 | copy exit 0, checksum comparison 0 differences; counts the same (837 keywords, 837 score rows, 6,678 observation rows, 282 recommendation items); 20 cron events; home 200, login 200; no `debug.log`; no new `error_log` line |
| wugweb.com | 1.7.0 (main `a52c784e`), 226 files, `insightweb_db` 9 | 1.7.0 (main `1e7c34ca`), active, 227 files, `insightweb_db` 9 | copy exit 0, checksum comparison 0 differences; counts the same (876 keywords, 876 score rows, 7,237 observation rows, 282 recommendation items); 20 cron events; home 200, login 200; no `debug.log`; no new `error_log` line (newest is 17 Dec) |

Not checked: the admin screens in a browser on either site, including the new table controls and a real CSV download.

### 18 Dec 2026: MailWeb 3.9.0 on test.wugweb.com, over SSH

At the owner's word ("use ssh to install mailweb (atest to test.wugeb.com)"). test.wugweb.com only; wugweb.com and every other site untouched. CI green on `e8568c33` (main) before the copy. Built with `tools/build/build-dist.py --target mailweb --track commercial` (853 files, sha256 `d45490b922b89d62`, every PHP file lints clean), copied with `rsync -a`; checksum dry run with `--delete` afterwards: 0 differences. Activated with `wp plugin activate mailweb`.

No backup: the site had no `mailweb` folder and WP-CLI listed no MailWeb plugin before the copy (the older inactive MailWeb 3.3.1 noted under "Other Kits plugins already on test.wugweb.com" was no longer there).

| Site | Before | After | Checks |
| --- | --- | --- | --- |
| test.wugweb.com | not installed | 3.9.0, active, 853 files | home 200, login 200; `admin_init` runs under WP-CLI with no error; cron events `mailweb_flush`, `mailweb_dashboard_build`, `mailweb_crm_sync`, `mailweb_daily_dns_check`, `mailweb_purge_log` scheduled; `error_log` unchanged (22,279 bytes) |

Not checked: the MailWeb admin screens in a browser; no mail sent; no settings entered.

### 18 Dec 2026: RankWeb 2.7.0 and MailWeb 3.9.0 on test.wugweb.com, over SSH

At the owner's word, after PRs #40 (RankWeb SEO Score), #41 (MailWeb header) and #42 (RankWeb header) were merged ("ok"). test.wugweb.com only; wugweb.com and every other site untouched. CI green on `4b7e8fd5` (main) before the copy. Built with `tools/build/build-dist.py --target <plugin> --track commercial`: RankWeb 163 files (sha256 `c5c38cd184cd8ad8`), MailWeb 854 files (sha256 `5de334d6e2802718`); every PHP file lints clean. Copied with `rsync -a --delete`; checksum dry run afterwards: 0 differences for each.

Backups first, in `~/aw-backups` (`<stamp>-testwugweb-rankweb.tgz`, 159 files, and `<stamp>-testwugweb-mailweb.tgz`, 853 files; both counts match the folders on the site).

| Site | Plugin | Before | After | Checks |
| --- | --- | --- | --- | --- |
| test.wugweb.com | RankWeb | 2.7.0, active, 159 files | 2.7.0 (main `4b7e8fd5`), active, 163 files | new top bar prints on `in_admin_header` with the two-part wordmark; SEO Score computes for post 3588 (scored 83, coverage 91) |
| test.wugweb.com | MailWeb | 3.9.0, active, 853 files | 3.9.0 (main `4b7e8fd5`), active, 854 files | new top bar prints on `in_admin_header` with the two-part wordmark |

Both: home 200, login 200; `admin_init` runs under WP-CLI with no error; `error_log` unchanged (22,279 bytes).

Not checked: the admin screens in a browser. Commit `11efb763` (SEO Score reads images and the viewport tag) was not in main and is not in this install.

### 18 Dec 2026 (later): RankWeb 2.7.0 with the SEO Score ring on test.wugweb.com, over SSH

At the owner's word ("merge pr and deploy"), after PRs #45 (SEO Score ring in the nav bar) and #46 (its styles moved into the CSS source, which fixed CI on main) were merged. test.wugweb.com only; wugweb.com and every other site untouched. CI green on `16ad05d6` (main) before the copy. Built with `tools/build/build-dist.py --target rankweb --track commercial` (163 files, sha256 `41e35528f7dd`; every PHP file lints clean), copied with `rsync -a --delete`; checksum dry run afterwards: 0 differences. Backup first: `~/aw-backups/20261218-070027-testwugweb-rankweb.tgz` (163 files, matching the folder on the site).

| Site | Plugin | Before | After | Checks |
| --- | --- | --- | --- | --- |
| test.wugweb.com | RankWeb | 2.7.0 (main `4b7e8fd5`), active, 163 files | 2.7.0 (main `16ad05d6`), active, 163 files | home 200, login 200; `admin_init` runs under WP-CLI with no error; the top bar and the score ring print on `in_admin_header`; `rankweb_seo_score_site()` returns score null, count 0 (no item has a stored score yet); `error_log` unchanged (22,989 bytes) |

MailWeb on the site already matched main (0 content differences), so it was not copied. Not checked: the screens in a browser (the SEO Score session looks at them, read only). PR #48 was not merged and is not in this install.

### 18 Dec 2026: RankWeb 2.7.0 update and MailWeb 3.9.0 on wugweb.com (production), over SSH

At the owner's word ("yes" to updating RankWeb on wugweb.com to `16ad05d6` and installing MailWeb 3.9.0 there; "use ssh"). wugweb.com only; InsightWeb and every other plugin and site untouched. Built from `16ad05d6` (main, CI green; the same commit test.wugweb.com runs) with `tools/build/build-dist.py --track commercial`: RankWeb 163 files (sha256 `2c6ee903c72b`), MailWeb 854 files (sha256 `b253bf3b4387`); every PHP file lints clean. Copied with `rsync -a --delete`; checksum dry run afterwards: 0 differences for each. MailWeb activated with `wp plugin activate mailweb`.

Backup first: `~/aw-backups/20261218-071101-wugwebcom-rankweb.tgz` (159 files, matching the folder on the site). No MailWeb backup: the site had no `mailweb` folder.

| Site | Plugin | Before | After | Checks |
| --- | --- | --- | --- | --- |
| wugweb.com | RankWeb | 2.7.0, active, 159 files | 2.7.0 (main `16ad05d6`), active, 163 files | top bar and score ring print on `in_admin_header` |
| wugweb.com | MailWeb | not installed | 3.9.0, active, 854 files | cron events `mailweb_flush`, `mailweb_dashboard_build`, `mailweb_crm_sync`, `mailweb_daily_dns_check`, `mailweb_purge_log` scheduled |

Both: home, login, `/blog/` and `/sitemap_index.xml` 200; the home page still carries its title, canonical and JSON-LD; `admin_init` runs under WP-CLI with no error; `error_log` unchanged (795 bytes).

Not checked: the screens in a browser; no MailWeb settings entered and no mail sent; the LiteSpeed and Cloudflare caches were not purged.

### 18 Dec 2026: RankWeb on test.wugweb.com from `b9571d7c` (SEO Score session)

Installed by the SEO Score session at the owner's word; test.wugweb.com only. Main CI on `b9571d7c` was still running at the copy (local checks passed); it was not confirmed green before the next install replaced it. Backups `~/aw-backups/20261218-072015-testwugweb-rankweb.tgz` and `20261218-072232-testwugweb-rankweb.tgz` (163 files each). Checksum dry run 0; 163 files, 2.7.0, active; home 200, login 200; `admin_init` clean; `error_log` unchanged (22,989 bytes). In a browser (read only): the score ring shows in the nav bar (empty state; no item scored yet), stylesheet version 2.7.0-ui11, no overflow.

### 18 Dec 2026: RankWeb from `ab74da7f` on test.wugweb.com and wugweb.com (production), over SSH

At the owner's word ("merge pr comit push deploy", then "yes" to also updating wugweb.com). CI green on `ab74da7f` (main) before either copy. It adds PRs #48 and #54 (ring breakpoints and spacing, stylesheet version), #51 (auto links stay out of labels and chips), #52 (CSS optimiser keeps the first rule after a comment), #53 ("Let trackers wait" keeps the Meta pixel working) and #55 (Settings: on/off settings are checkboxes; rows fit). Built with `tools/build/build-dist.py --target rankweb --track commercial` (163 files, sha256 `73184b2a52a1`; every PHP file lints clean); copied with `rsync -a --delete`; checksum dry run afterwards: 0 differences on each site.

| Site | Backup first | Before | After | Checks |
| --- | --- | --- | --- | --- |
| test.wugweb.com | `~/aw-backups/20261218-073345-testwugweb-rankweb.tgz` (163 files) | `b9571d7c` | `ab74da7f`, 2.7.0, active, 163 files | home 200, login 200; `admin_init` clean; the Settings form renders with no "1 on, 0 off" and with the hidden 0 before each on/off box; `error_log` unchanged (22,989 bytes) |
| wugweb.com | `~/aw-backups/20261218-074101-wugwebcom-rankweb.tgz` (163 files) | `16ad05d6` | `ab74da7f`, 2.7.0, active, 163 files | home, login, `/blog/`, `/sitemap_index.xml` 200; home still carries title, canonical and JSON-LD; `admin_init` clean; `error_log` unchanged (795 bytes); InsightWeb and MailWeb untouched |

Not checked: the screens in a browser after this copy; `RANKWEB_YIELD_TRACKERS` stays off on both sites (the Meta pixel check with the setting on is the owner's step); caches not purged.

### 18 Dec 2026 (later): RankWeb from `776abf6d` on test.wugweb.com and wugweb.com (production), over SSH

At the owner's word ("seo score and rankweb deploy", then "fix it" for the open SEO Score decisions and data, then for the 17 Dec bugs). CI green on `776abf6d` (main) before either copy. It adds PRs #62 (SEO Score: owner decisions S1 to S6, weights version `2026-12-18`; readers for SEO-C3, SEO-C5 and SEO-C6) and #64 (the four code bugs found 17 Dec: uninstall leftovers, Search engines and crawlers settings on Indexing, delete-data checkbox on Modules, "Image SEO" menu name). Built with `tools/build/build-dist.py --target rankweb --track commercial` (163 files, sha256 `af065d5e62ba`; every PHP file lints clean); copied with `rsync -a --delete`; checksum dry run afterwards: 0 differences on each site.

| Site | Backup first | Before | After | Checks |
| --- | --- | --- | --- | --- |
| test.wugweb.com | `~/aw-backups/20261218-140735-testwugweb-rankweb.tgz` (163 files) | `ab74da7f` | `776abf6d`, 2.7.0, active, 163 files | home 200, login 200; home still carries title, canonical and JSON-LD; `admin_init` clean; one post's score computed read only (89, coverage 97, weights `2026-12-18`, Governance no data); `error_log` unchanged (22,989 bytes) |
| wugweb.com | `~/aw-backups/20261218-140818-wugwebcom-rankweb.tgz` (163 files) | `ab74da7f` | `776abf6d`, 2.7.0, active, 163 files | home, login, `/blog/`, `/sitemap_index.xml` 200; home still carries title, canonical and JSON-LD; `admin_init` clean; `error_log` unchanged (795 bytes) |

Not changed: no setting on either site (`RANKWEB_SEO_SCORE_SUMMARY_META` and `RANKWEB_SEO_SCORE_TAKEAWAYS_META` stay empty, so the AI summary and takeaways checks stay Missing). Not checked: the screens in a browser after this copy; stored scores are recomputed only when a post is saved; caches not purged. No GitHub release made (the update check still offers nothing past 2.5.4).

### 18 Dec 2026 (later still): RankWeb from `f4cd9772` on test.wugweb.com and wugweb.com (production), and SEO Scores recomputed, over SSH

At the owner's word ("ssh rankweb to the prd and test too along with update seo score"). CI green on `f4cd9772` (main) before either copy. The only RankWeb change since `776abf6d` is `Tested up to: 7.2` in readme.txt (PR #71). Built with `tools/build/build-dist.py --target rankweb --track commercial` (163 files, sha256 `d138cce60698`; every PHP file lints clean); copied with `rsync -a --delete`; checksum dry run afterwards: 0 differences on each site.

| Site | Backup first | After | Checks |
| --- | --- | --- | --- |
| test.wugweb.com | `~/aw-backups/20261218-145847-testwugweb-rankweb.tgz` (163 files) | `f4cd9772`, 2.7.0, active | home, login, `/blog/`, `/sitemap_index.xml` 200; title, canonical and JSON-LD on home; `admin_init` clean; `error_log` unchanged by the copy (25,054 bytes) |
| wugweb.com | `~/aw-backups/20261218-145857-wugwebcom-rankweb.tgz` (163 files) | `f4cd9772`, 2.7.0, active | same checks, all 200; `error_log` unchanged by the copy (1,506 bytes; it grew from 795 before the copy with one InsightWeb database line, passed to the InsightWeb session) |

SEO Scores recomputed (`rankweb_seo_score_store()` for every published post and page; writes only `_rankweb_seo_score`, `_rankweb_score`, `_rankweb_seo_score_n`; the earlier values saved first):

| Site | Backup of the score fields | Items | Scored | Not enough data | Site average before | After |
| --- | --- | --- | --- | --- | --- | --- |
| test.wugweb.com | `~/aw-backups/20261218-092747-testwugwebcom-seo-score-meta.json` (15 rows) | 129 | 128 | 1 | 55 (5 items) | 70 (128 items) |
| wugweb.com | `~/aw-backups/20261218-092802-wugwebcom-seo-score-meta.json` (15 rows) | 126 | 125 | 1 | 55 (5 items) | 71 (125 items) |

Not changed: no setting on either site. Case studies are not a scored type, so they have no stored score.

### 19 Dec 2026: RankWeb from `bc4a8711` on test.wugweb.com only, and SEO Scores recomputed, over SSH

At the owner's word ("yes", to merging PRs 106 and 107, installing on test and recomputing the scores). Production was not touched. CI was green on both pull requests before they were merged: PR 106 (SEO Score reads the rendered page and Rank Math's schema) and PR 107 (the SEO Score screen, with its Dashboard row and Skills entry). Built from `bc4a8711` (main) with `tools/build/build-dist.py --target rankweb --track commercial` (164 files, sha256 `e7f59c38ef09`; every PHP file lints clean); copied with `rsync -a --delete`; checksum dry run afterwards: 0 differences.

| Site | Backup first | After | Checks |
| --- | --- | --- | --- |
| test.wugweb.com | `~/aw-backups/20261218-214644-testwugweb-rankweb.tgz` (163 files) | `bc4a8711`, 2.7.0, active, 164 files | home, login, `/blog/`, `/sitemap_index.xml` 200; title, canonical and JSON-LD on home; `admin_init` clean; `error_log` unchanged by the copy and by the recompute (25,054 bytes); the SEO Score screen drew from WordPress itself on the real data (129 pages, 3 tables, no fatal error) |

SEO Scores recomputed on test (`rankweb_seo_score_store()` for every published post and page; writes only `_rankweb_seo_score`, `_rankweb_score`, `_rankweb_seo_score_n`; the earlier values saved first):

| Site | Backup of the score fields | Items | Scored | Not enough data | Site average before | After |
| --- | --- | --- | --- | --- | --- | --- |
| test.wugweb.com | `~/aw-backups/20261218-214720-testwugwebcom-seo-score-meta.json` (385 rows) | 129 | 128 | 1 | 70 (128 items) | 81 (128 items) |

The rise from 70 to 81 comes from PR 106: a page built from blocks or patterns is now scored on its published text, and the schema type is read from Rank Math's own markup and defaults. Lowest on test after the recompute: Home 43, FAQ 51, Sitemap 53.

Not changed: no setting on the site. wugweb.com (production) still runs `f4cd9772`; it is installed only on the owner's word.
