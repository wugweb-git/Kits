# Where the Kits plugins are installed

Sites that do not update from the registry feed (the Update URI), so installs are manual uploads. Update this file on every manual install or update. Date is the day it was done; build is the `kits-suite` commit the zip was built from (zips built with `tools/build/build-dist.py --track commercial`); sha256 is the first 16 characters of the zip.

| Site | Plugin | Version | Was | Build | sha256 | Date | State |
| --- | --- | --- | --- | --- | --- | --- | --- |
| musiclinkd.com | DirectoryWeb | 1.5.4 | not installed | d9176f0 | f9be0383a90d8ecb | 28 Nov 2026 | active, built-in claim form, no listings yet |
| musiclinkd.com | RankWeb | 2.5.6 | not installed | d9176f0 | 4bee9f718f52ea0f | 28 Nov 2026 | active, Rank Math stays the page-head owner |
| test.wugweb.com | InsightWeb | 1.4.4 | 1.1.1 | eeff387 | 9f753ac8ca7a9e6d | 28 Nov 2026 | active; replaced with the build that has no site content (campaign tables, skipped days, notes come from filters) |
| test.wugweb.com | RankWeb | 2.5.6 | 2.3.6 | d9176f0 | 4bee9f718f52ea0f | 28 Nov 2026 | active, Rank Math stays the page-head owner |
| ikanhealth.in | InsightWeb | 1.4.4 | not installed | eeff387 | 9f753ac8ca7a9e6d | 28 Nov 2026 | active; build with no site content; Google Alerts feed, Clarity token and Site Kit sign-in still to be entered by the owner |
| ikanhealth.in | RankWeb | 2.5.6 | not installed | d9176f0 | 4bee9f718f52ea0f | 28 Nov 2026 | active, Rank Math stays the page-head owner |
| staging.animalwrites.in | all seven plugins, theme 2.2.2, Animal Writes site layers | see commit | production copy | 0e04f70 and later | n/a | 28 Nov 2026 | staging only; not production |

## Other Kits plugins already on test.wugweb.com (older, inactive, not touched)

DirectoryWeb 1.2.1, Kits Core 1.3.1, MailWeb 3.3.1, PlanWeb 0.3.0, SourceWeb 0.2.3.

## Notes

- Requirements of this build: WordPress 7.1 or newer, PHP 8.0 or newer (musiclinkd.com runs WordPress 7.1.5).
- RankWeb and DirectoryWeb run standalone (no Kits Core) on these sites.
- Installed by uploading the zip at Plugins, Add Plugin, Upload Plugin; an existing copy is replaced from the "Replace current with uploaded" screen.
