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

## Other Kits plugins already on test.wugweb.com (older, inactive, not touched)

DirectoryWeb 1.2.1, Kits Core 1.3.1, MailWeb 3.3.1, PlanWeb 0.3.0, SourceWeb 0.2.3.

## Notes

- Requirements of this build: WordPress 7.1 or newer, PHP 8.0 or newer (musiclinkd.com runs WordPress 7.1.5).
- RankWeb and DirectoryWeb run standalone (no Kits Core) on these sites.
- Installed by uploading the zip at Plugins, Add Plugin, Upload Plugin; an existing copy is replaced from the "Replace current with uploaded" screen.
