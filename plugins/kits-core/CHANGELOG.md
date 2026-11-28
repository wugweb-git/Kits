# Kits Core changelog

Each version's notes also sit in `readme.txt`. Newest first.

## Unreleased

- Removed the three Dashboard boxes "Scheduled tasks" (`aw_cron_health`), "Form entries" (`aw_form_entries`) and "Activity" (`aw_activity`) (owner's order, 28 Nov 2026). Gone with them: `includes/forms/dashboard-forms.php`, `includes/dashboard-activity.php`, the filters `kits_cron_health_widget` and `kits_dashboard_activity`, the hook `kits_cron_health_after` (the PHP error table under the Scheduled tasks box) and the helpers only they used (`kits_forms_widget_allowed()`, `kits_forms_widget_rows()`, `kits_activity_*()`). Kept: the cron recorder and `kits_cron_*()` data, `kits_dispatch_workflow()`, the daily error count and its email, and the Fluent Forms integration. WordPress's own Activity box and Fluent Forms' "Latest Form Submissions" box are no longer hidden by Kits Core. The shared card renderer (`dashboard-cards.php`) stays. Test: `tests/site-ops-tests.php` checks that no dashboard widget with those ids is registered.
- No region in code: the phone calling code (none by default; filter `kits_phone_country_code`), the phone and postal code rules, words and examples (filters `kits_phone_settings`, `kits_postal_code_settings`), the time zone for "today" on the timeline, dates and the backup hour (the site's own, `wp_timezone()`; filters `kits_timezone`, `kits_daily_backup_time`, `kits_daily_backup_zone_label`) and the digit grouping in the form counter (the page language) no longer name a country. Fluent Forms asks the site, through `kits_social_icon` and `kits_ff_known_phones`, for what used to be calls to theme functions. The Animal Writes values are in `sites/animalwrites/kits-core/includes/site-filters.php`. Stored names are unchanged. Tests: `tests/region-neutral-tests.php`, and a string scan in `tests/neutral-core-tests.php`.
- More from Kits: the browser tab title is now "More from Kits ‹ Site — WordPress" (the name was glued to the site name with no separator). The page heading and the Kits Home link were already in 1.5.2.
- One tab bar: the product's tab row and the header's strip are matched by address (page and tab), not by label ("Dashboard" and "Overview" are one screen), and when the row lists more screens than the header, the header's strip and select are hidden and the row stays; when the header lists them all, the row is hidden as before.
- Tab strips: a focused or opened tab is never under the edge fade (scroll padding), and the open tab of the product's row is scrolled into view on a phone. Strips keep scrolling with links that take focus, so the keyboard reaches every tab.
- Plugin Check: every constant carries the plugin's own prefix (`KITS_`). Stored names are unchanged. The GitHub token and the PHP error log path are read from `KITS_GITHUB_DISPATCH_TOKEN` and `KITS_PHP_ERROR_LOG`; a site that used other names maps them in its site layer. New filters: `kits_dates_cap` (who may edit the dates) and `kits_contact_placeholders` (the contact form's message placeholders, empty by default).

## 1.5.5

- Plugin Check clean-up: hook names, variables and request-method reads carry each plugin's own prefix (hooks named aw_si_*, aw_enrich_* and similar are now insightweb_*, sourceweb_*, kits_*, rankweb_*, directoryweb_*), and the update code no longer touches WordPress's update cache.

## 1.5.4

- Each plugin now answers its own update check against the registry (no change when Kits Core is active). Calls to other plugins use their current function names. The REQUEST_METHOD read is sanitised.

## 1.5.3

- Kits Home step icons are inline SVG, so they no longer depend on an emoji image URL.

## 1.5.2

- Kits Home links to More from Kits (and it has its own page title). One screen navigation: the WordPress tab bar is hidden when the header already lists every screen, the header tabs scroll the current tab into view and collapse to a select on phones, and the page is no longer wider than a phone screen. Empty states can carry an action. Link target sizes, per-row accessible names. The More from Kits link of a plugin goes to Kits Core's page when Core is active.

## 1.5.1

- The Plugins screen now shows Version, By, View details (Description, Installation, FAQ, Changelog, Screenshots, Reviews), Getting Started and Documentation for this plugin, and the plugin carries its screenshots. The More from Kits page registers after the plugin's own menu and a deep link goes to Kits Core's page when Core is active. Chart tables take a singular and plural unit. Coding-standard cleanup across the plugin (no behaviour change).

## 1.5.0

- A new More from Kits page lists the other Wugweb plugins with their release version and lets an administrator install and activate one (direct build only; nothing is requested until Install is clicked; the download is checked against its SHA-256; not in the WordPress.org build).

## 1.4.1

Hardening, the open features, tests for what had none, and the coding-standard clean-up. No other behaviour changed; neutral defaults are kept.

- Hardening (each has a test in `tests/hardening-tests.php`):
  - Form key endpoint (`admin-ajax.php?action=kits_form_nonce`): it gave a valid nonce for any action name to anyone. It now answers only for a real form: one with an `admin_post_nopriv_{form}` or `admin_post_{form}` handler, or one listed through the new filter `kits_form_nonce_actions`. Anything else gets an empty nonce. (`kits_form_nonce_for()`.)
  - ALTCHA: the used-answer check read a transient and then wrote it, so two requests arriving together could both pass. The claim is now one `INSERT IGNORE` on the options table's unique name (`kits_altcha_used_<hash>`, value = the challenge's expiry); only the first request wins, and a flushed cache cannot reopen it. Expired rows are pruned at most once an hour; uninstall deletes them. (`kits_altcha_claim()`.)
  - Preview device link: the token travelled in the query string (`?t=`), so it reached access logs and Referer headers. The link is now `admin-post.php?action=kits_preview_device#t=<token>`; the page reads the part after `#` (never sent to the server), puts it in a POST body, sets `Referrer-Policy: no-referrer`, and the server accepts the token only from the POST body. Still random, stored hashed, valid 24 hours, one use. Links created before 1.4.1 (`?t=`) no longer work; create a new one. (`kits_preview_link_url()`, `kits_preview_link_take()`.)
  - Settings file download: the link carried the reusable REST nonce (`_wpnonce=wp_rest`, valid about a day). It is now `admin-post.php?action=kits_settings_download&kits_dl=<token>`: a random 32-hex token kept as a transient (hashed), valid 10 minutes, one use, bound to the user, and the download needs `manage_options`. The REST route `kits/v1/settings` is unchanged (it takes the nonce in the `X-WP-Nonce` header). (`kits_settings_transfer_url()`, `kits_settings_transfer_claim()`.)
  - Kits theme update package (`includes/theme-updates.php`, still off until an update address is set): a package is now offered only when the update JSON gives an https address and a `sha256` (64 hex characters), and the download is checked against it before WordPress unpacks it (`upgrader_pre_download`, shared helper `kits_download_verified()` that the registry updater now also uses). A release without a checksum still shows its version but has nothing to install; a release cached by 1.4.0 without a checksum is refused, not installed unchecked.
  - Favicon host allow-list: nothing in Kits Core fetches favicons (that code is SourceWeb's, DirectoryWeb's, RankWeb's and InsightWeb's), so there was nothing to change here; see PENDING.md.
- New: filter `kits_features` (the rows of Help → Docs → Site features; `kits_features_rows()`), filter `kits_settings_fields` (the fields of each Kits → Settings group; `kits_core_settings_fields()`), read-only REST route `GET kits/v1/site-check` (administrators, the last Check site result, the same rows and summary as Kits → Home → Page check; it runs no check and books nothing), the Socials block `kits/socials` (plain, escaped links to the site's profiles from Rank Math or the block's own list, filter `kits_social_profiles`; no script, image or request to another site) with its editor settings in `build/blocks/`.
- Moved to the site layer: the opt-in Library "Dated" and campaign "Metrics" edit fields (`sites/animalwrites/kits-core/includes/edit-fields.php`, loaded only with Kits Core 1.4.1 or later; switch off with the filter `animalwrites_edit_fields`). `kits_library_post_type()` moved with them. `tests/neutral-core-tests.php` no longer allows `aw_legal` in the plugin.
- Tests added (all run from `plugins/kits-core/tests/*-tests.php`; `wp-stubs.php` is their shared helper, not a test): `hardening-tests.php`, `surface-tests.php` (the two filters, the site-check route, the Scripts Manager gate `kits_scripts_can_manage()`), `block-render-tests.php` (all seven server renderers and block.json), `wizard-backup-tests.php` (Global Styles backup, Restore, the Kits Default confirmation), `brand-reset-tests.php` (Reset, Clear brand, cache; the two actions are now `kits_brand_reset()` and `kits_brand_clear()`, same behaviour), `uninstall-tests.php` (what `uninstall.php` keeps, deletes and backs up, and that it deletes nothing when the backup fails), and SHA-256 cases in `registry-updates-tests.php`. `hardening-tests.php` and `uninstall-tests.php` need PHP's `pdo_sqlite`. In the site layer: `tests/edit-fields-tests.php`.
- `tests/admin-layer-tests.php` no longer stops halfway when `themes/kits-by-wugweb/assets/site/admin.php` is missing (removed in 238fe14): the Animal Writes value assertions that needed it were deleted (that file is not in this repository), the rest of the file (tidy, site screens, value parsers, commands, Kits frame joins) now runs, and five of its checks that were wrong once they ran were corrected (commands prefixes, frame joins of screens that moved to the site layer).
- Coding standard: `phpcbf` with WordPress-Extra fixed 241 errors in 35 files (spacing, array alignment, call signatures, quotes); the rest of the errors were fixed by hand (short ternaries, a `count()` in a loop condition, a Yoda check, a translators comment, the DOM property names in `admin-shell-parts.php`, escaping notes on `kits_frame_kpi_card()`). WordPress-Extra now reports 0 errors (600 warnings remain); WordPress-Docs (comment style) still reports 336 errors. Formatting only; all tests were run after.
- `languages/kits-core.pot` regenerated with `wp i18n make-pot` (609 strings; it had 293). `build/blocks/` rebuilt for the Socials block; `build/shell/` was rebuilt from `src/shell/` and came out byte for byte the same as the committed bundle.
- Version: 1.4.1 in the plugin header, `KITS_CORE_VERSION` and the readme.

## 1.4.0

- Site-only code removed from the plugin (owner decision, 27 Nov 2026: Kits Core runs on other tenants). Moved unchanged to `sites/animalwrites/kits-core/` (not in the plugin zip): `includes/campaign-letters.php`, `campaign-links.php`, `taxonomy-rename.php`, `thumbs.php`, `category-images.php`, `card-images.php`, `forms/campaign-form.php` (raw copy of every send, Form copies settings), `forms/volunteers.php`, `forms/reports.php`, `forms/form-pages.php`, `forms/compat.php`, `ops/retention.php`, `ops/compat.php`, `tools/media-reuse.php` and its plan, the duplicate-file groups for Media → Duplicate files, `assets/site/` (500 and 503 drop-ins, 404 pictures), `assets/js/sponsored-blocks.js`, the older `aw_` names of the backup and error page functions, the one-time 1.3.3 carry-over (`kits_aw_carryover_done`), and the first-backup-choice evidence (`aw_backup_last`). Option names, meta keys, hooks, REST routes and slugs were not renamed. The moved files load as a must-use plugin through `kits-core-site.php`, which does nothing before Kits Core 1.4.0 is loaded.
- `KITS_FF_DATES` is now just `l_reg_date`; the AWBI claim-date fields come from the site layer through DirectoryWeb's `directoryweb_ff_dates` filter.
- New filters carry the site's values, with neutral defaults: `kits_error_pages_dir`, `kits_error_page_marker`, `kits_error_picture_source`, `kits_ff_ref_prefixes`, `kits_ff_file_capability`, `kits_media_group_for`, `kits_media_merge_groups`, `kits_media_merge_meta_keys`, `kits_media_merge_known_keys`, `kits_daily_backup_first_choice`, `kits_edit_screen_own_plugins`, `kits_edit_screen_own_folders`, `kits_overview_pattern_categories`. Uninstall and deactivation call `kits_core_uninstall_options`, `kits_core_uninstall`, `kits_core_uninstall_data` and `kits_core_deactivated`, so a site layer cleans up its own data.
- Changed defaults (a site layer restores the old values): form references `FF-`, `FF-V-`, `FF-C-`, `FF-R-` (were `AW-…`); `KITS_ERROR_PAGE_MARKER` is `Kits error page` (constant name kept; the live marker `Animal Writes error page` comes back through `kits_error_page_marker`, so installed drop-ins stay recognised); Media group rules lose the listing, Library, press and campaign photo rules (generic rules stay, the filter adds more); the private claim file link needs `manage_options` unless `kits_ff_file_capability` says otherwise; the Overview screen slug `animal-writes` is now `kits-overview` and its old-address redirect is the site layer's; the volunteer block no longer counts as a page with a form unless the site layer adds it; `#aw_cl_widget` is out of the Dashboard cards CSS (the site layer carries its own).
- Wording: comments and notes that named Animal Writes Core, Animal Writes' server paths, repository and hashtag are neutral or gone; the Issuer short names help no longer uses AWBI as its example.
- Kept, on purpose: `KITS_FF_DATES` keeps the stored Fluent Forms field names `l_awbi_rec`, `l_awbi_ren`, `l_awbi_valid` (DirectoryWeb reads the constant; renaming breaks existing claim forms); the opt-in Library "Dated" and campaign Metrics edit fields and `kits_campaign_post_type` hooks (inert unless a site names those types); `aw_` options, cron hooks, routes and the `aw-` screen slugs that generic features use (`aw_daily`, `aw_backup_last`, `aw/v1/backup`, `aw/v1/deploy-status`, `aw_error_pages`, `aw-cdn` …).
- Tests: `tests/neutral-core-tests.php` is new and fails if Animal Writes wording or the moved files come back; `ops-tests.php` and `site-ops-tests.php` test the neutral defaults; the AW-specific checks moved to `sites/animalwrites/kits-core/tests/` (`site-layer-tests.php`, `site-ops-tests.php`, `taxonomy-rename-tests.php`).

## 1.3.4

- Neutral installs: the newsletter thank-you, the campaign consent line, the SQL backup header, the Fluent Forms placeholder and the "Animal Writes (plugin)" origin label now use get_bloginfo( 'name' ), so Animal Writes reads exactly as before. The Default brand preset is named "Default (Neutral Kits)"; its key is unchanged. The unused CL_OPTIN constant became kits_cl_optin_text().
- Accessibility: Brand Tokens colour pickers get an aria-label, the "(Default: #…)" hint is #50575e (was 2.56:1), and the screen prints once per request. Kits Settings save buttons go through kits_submit_button() (aria-label, unique id instead of the repeated "submit"), and the Backup, Uninstall, Content types and Forms emails checkboxes get a label. Shell calendar "Today" when disabled is #646970 at full opacity (was 3.03:1); build/shell rebuilt.
- Left as they are: the error-page marker "Animal Writes error page" (installed drop-ins are recognised by it), the drop-in HTML in assets/site/dropins/ (site layer, WordPress not loaded), the media-title pattern for existing "Animal Writes campaign photo" titles, and the map plugin name "Animal Writes core".

## 1.3.3

- Form copy (wp_aw_form_raw) is off by default, with a Kits → Settings → Form copies screen: retention (default 30 days), "Delete stored copies" (nonce, manage_options), and fields named pass, card, cvv, ssn or token are never stored. readme.txt lists what is stored. Sites with the table keep the rows but copy nothing new until it is switched on.
- Setup wizard: one-level backup of Styles (option kits_global_styles_backup) with a Restore button; "Kits Default" needs a confirmation before it clears Styles.
- Off unless enabled (option or filter): admin tidy (kits_tidy_menus), daily error-count e-mail (kits_error_count_daily), aw_daily (kits_daily_event). aw/v1/deploy-status and aw/v1/thumb-dupes need manage_options unless kits_public_gate_routes is on. One-time carry-over turns all four on where aw_error_count_daily is already booked.
- Registry and theme-update requests send the User-Agent Kits-registry/1. Deactivation unschedules aw_daily, aw_error_count_daily, aw_daily_backup, aw_raw_prune; uninstall also removes kits_active_style_variation, kits_update_channel, the kits_registry transient, the form copy table and kits_checkin_weekly. Brand colour values containing { } ; < > are rejected.
- Tests: content-bindings, ops, presets, site-ops and taxonomy-rename ran nothing before (an ABSPATH guard exited 0); they now run, and print a check count.

## 1.3.2

- New page Kits → More from Wugweb lists the other Wugweb plugins and whether each is installed; it is the only place they promote each other. "Check again" on Dashboard → Updates now clears the stored update list too, so a new release shows at once. The "Upgrade to Premium" link is gone from the Plugins screen. The setup wizard uses the Kits look.
- Dashboard boxes now use the Kits look (black, white and greys, large figures). The "Scheduled tasks" box appears only once a cron trigger has called in.

## 1.3.0

- Optional site check-in (Kits → Tools): off by default; once a week it can send the site address, WordPress and PHP versions and the Wugweb plugin versions to an https address you choose. Nothing is sent until you switch it on and set the address.
- Brand layer: your brand colours and widths now flow into the theme's own settings, so Site Editor "Reset styles" returns to your brand. Reset brand goes back to the preset you chose (or to the theme's values when you never chose one), and "Clear brand" removes everything. Brand settings travel in the settings file, and an imported file is cleaned like the form is.
- The setup wizard applies the chosen colour style to Styles (the old "ink" style is now "dark"; existing sites are mapped over). Fluent Forms upload fields show the chosen file with a Remove button and clearer errors, and an About field is filled with plain text.
- Header & Footer Scripts now also needs the "unfiltered_html" permission. On multisite or where that is switched off, administrators will no longer see the page.

## 1.2.0

- Six blocks: Countdown (days left to a date), Metric (a number from the site, shown from a threshold), Share (the share bar), Sticky action (one bar on phones), Letter (a letter built from ticked grounds, opened in Gmail or an email app, or copied) and Sponsored (labelled slots with rel=sponsored). They render on the server; a site gives them data through the filters kits_countdown_date, kits_metric_value and kits_sponsored_items.

## 1.1.0

- Updates from the Wugweb registry for the Wugweb plugins and the Kits theme (direct build only; inert in the WordPress.org build, which has no Update URI). Public registry and release files, stable releases by default (`kits_update_channel` option or filter: `pre`), the download is checked against the registry's SHA-256, off with `KITS_NO_REGISTRY_UPDATES`.

- Menus fold: Kits is one item under Appearance, and DirectoryWeb, SourceWeb, RankWeb, InsightWeb, MailWeb and PlanWeb are one item each under Plugins. Each opens its first screen; its other screens show as tabs above the screen. Addresses (`admin.php?page=`) and capabilities are unchanged. The `kits_folded_menus` filter changes which menus fold.

## 1.0.0

- First release.
