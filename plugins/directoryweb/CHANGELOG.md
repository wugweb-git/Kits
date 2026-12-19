# DirectoryWeb changelog

Each version's notes also sit in `readme.txt`. Newest first.

## Unreleased

- Navigation bar, the same as MailWeb's: one dark bar under the WordPress admin bar, printed first in the page top on the admin header hook so WordPress's notices print below it, full width. It holds the wordmark (directory in white, web in grey, to the Dashboard) and the tabs in their order (Dashboard, Listings, Setup, Claims, Import / Export, Skills, Settings, More from Kits), each with its icon; More from Kits is the lighter item, last. Setup is a drop-down of Listing Types, Schema & Fields, Form Integrations and Place intros: a button with aria-expanded and aria-controls, opened by click, Enter, Space or the arrow keys, closed by Escape (focus returns to it) or a click outside; without a script it is a link to Listing Types. Exactly one aria-current, on the open tab or Setup screen. At 1088 px and below the tabs move into a Menu button, measured for DirectoryWeb's row: it needs 914 px from 783 px, so it fits from 1089 px with the WordPress menu open and never below. On phones the bar stays at the top. The WordPress tab row and the Setup sub-row under the header are gone (the bar replaces them). Every address, page slug and tab key is unchanged. Styles in `tools/build/vanilla-css/extras/directoryweb.admin.css`, tokens only; script `assets/admin/directoryweb-nav.js`; stylesheet version -ui3 to -ui4. Test: `tests/header-nav-test.php`.

## 1.7.0 (30 Nov 2026)

- Skills tab (DirectoryWeb → Skills, `manage_directoryweb`): one plain list of everything DirectoryWeb does by itself or when asked, grouped as Listings and their data; Directory pages, places and the map; Claims; People and CRM; Scheduled jobs and counts; Admin screens and routes; Access, updates and clean-up. Each entry says what happens, why, when, what it reads, what it stores and what leaves the site, and names the file. 31 built-in entries written by hand from the code (`admin/pages/skills-entries.php`). It describes and runs nothing.
- "Download as a skill" gives the same list as a `SKILL.md` file (`name: directoryweb`). "Add a skill" keeps the owner's own entries in `directoryweb_skills_own` (not autoloaded), marked "Added by you", with Remove. The filter `directoryweb_skills` adds, changes or removes entries.
- The tab sits between Import / Export and Settings, with the `file-text` icon; the menu item is after Settings. Uninstall (when data deletion is on) also removes `directoryweb_skills_own`, after the backup.
- Tests: the Skills registry (unique ids, every field filled, known groups, no tenant names, every code file exists) in `tests/directoryweb-tests.php`.

## 1.6.0 (29 Nov 2026)

- Handbook layout (30 Nov 2026): `admin/` holds the menu, header, tab bar, admin assets loader, plugin links, help tab, the pages (Dashboard and Settings, Claims, Listings, Setup), the dashboard box and the listing editor parts; `public/` the listing template and profile block; `includes/` the rest by area (`core`, `models`, `directory`, `claims`, `people`, `rest`, `cron`, `blocks`, `schema`); stylesheets and scripts in `assets/admin` and `assets/public`, and the one script both sides load in `assets/shared/ui.js`; the icon set, loaded on both sides, is `includes/core/icons.php`. File names inside the plugin drop the plugin prefix (`front.css`, `directory-map.css`, `directory-map.js`); handles are unchanged. `directoryweb-ui.php` is split into `admin/menu.php`, `admin/tab-nav.php`, `admin/header.php`, `admin/assets.php` and `admin/pages/main-page.php`; `claims-review.php` into the claim data (`includes/claims/review.php`) and the Claims screen (`admin/pages/claims.php`); `listing-profile.php` into the fields and block (`public/listing-profile.php`) and the editor box (`admin/listing-edit/profile.php`). Files load in the same order, so hooks keep their order. No function, option, hook, meta key, table, route or block name changes.
- CSS audit: the generated-CSS extras have no literals, undefined tokens, duplicate rules or dead classes. The Organisation profile box replaces 18 hard-coded colours with named tokens on the box (WordPress admin palette) and scopes its card rules to the box; the logo placeholder icon is 3.7:1 (was 2.8:1). The map picker and the claim form error use named tokens. The unused `.directoryweb-near-or` rule is gone.
- Licence: GPLv3 or later (was GPLv2 or later); copyright line in the main file.
- `composer.json` with the WordPress coding standards and a `make-pot` script.


- Claims: a stray "0" no longer prints above the Claims list (the open-claim panel is drawn only when a claim is open; already fixed in 1.5.2, checked in src and build).
- Claims: a claim stored with an older status key (for example accepted or declined) is listed, filtered and counted as approved, rejected or pending on read, for form, old-form and native claims alike; stored data is not rewritten.
- Plugin Check: every constant carries the plugin's own prefix (`DIRECTORYWEB_`). Stored names are unchanged. The days before a Claimed listing is checked again are read from `DIRECTORYWEB_REVERIFY_DAYS` (default 180); a site that used another name maps it in its site layer.

## 1.5.0

- A new More from Kits page lists the other Wugweb plugins with their release version and lets an administrator install and activate one (direct build only; nothing is requested until Install is clicked; the download is checked against its SHA-256; not in the WordPress.org build).

## 1.4.0

- Moved to the site layer: `acf-json/group_directoryweb_listing_registrations_in.json` (same field keys), `data/lgd.json` and `data/district-centroids.json`.
- New filters (empty by default): `directoryweb_meta_fields`, `directoryweb_protected_meta_names` (existed), `directoryweb_private_meta_names` (existed), `directoryweb_date_meta_names`, `directoryweb_expiry_meta_names`, `directoryweb_claim_fields` (every reader now calls `directoryweb_claim_fields()` instead of the constant), `directoryweb_claim_date_meta_keys`, `directoryweb_ff_dates`, `directoryweb_listing_fields`, `directoryweb_org_facts`, `directoryweb_listing_registration_rows`, `directoryweb_listing_registration_pairs`, `directoryweb_listing_template_intro_prefixes`, `directoryweb_places_file`, `directoryweb_district_centroids_file`. The default places file is none: the place lists are empty and the Settings row says "No places file".

## 1.3.0

- Behaviour without the site layer: the Directory H1 for a place reads "Listings in {place}", the archive title "Directory: {place}", no services list, no type groups, no helpline benefit on /claim/, geocoding adds no country, no PIN search.

## 1.2.4

- Delete data on uninstall now also removes the three settings options added in 1.2.0 (the field, listing type and form mapping settings). They were left behind before. The backup written before deleting includes them.

## 1.2.3

- Deactivating the plugin unschedules the hourly count job.

## 1.2.2

- The "Upgrade to Premium" link is gone from the Plugins screen (there is no premium product).

## 1.2.1

- The WordPress dashboard box is a row of tiles: each number links to its screen and a count to act on says Needs attention (words and icon, not colour alone).

## 1.2.0

- New menu: Dashboard, Listings, Listing Types, Schema & Fields, Form Integrations, Claims, Import / Export, Settings.
- One canonical schema (10 field types, with required, choices, min, max and pattern) and listing types that use it.
- Form Integrations: a form provider contract, a Fluent Forms reader, and a mapping from a form's fields to the schema; a mapped submission arrives as a pending or draft listing.
- Import / Export: the structure (fields, types, mappings) as one file, and listings as CSV (checked like a form submission, dry run by default, formulas escaped, 500 rows).
- Settings: a "Works with" list with a Get it link for each companion plugin.
- A WordPress dashboard box with the stored counts.
- Claims no longer need Fluent Forms: a built-in claim form, a `/claim/` page created on activation, and a claim lifecycle (pending, approved, rejected, withdrawn, revoked) with history. Approving applies the ticked fields and marks the listing verified.
- Claim emails (optional) to the claimant and the site owner.
- New block: Directory filter.
- Settings: claim emails on or off, and who is told about new claims.

## 1.1.0

- The listing's data model moves into this plugin: the 48 listing fields and their rules, the phone and opening-hours lists, the never-publish list, where a listing's details come from, and the daily re-check flags. Same keys and stored values; nothing changes on the site.

## 1.0.0

- The Directory becomes its own plugin. Same pages, data, field groups, blocks, shortcodes and routes; nothing changes on the site.
