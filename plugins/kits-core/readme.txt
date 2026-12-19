=== Kits Core ===
Contributors: wugweb
Tags: forms, spam protection, share, analytics, admin
Requires at least: 7.1
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.5.5
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

The shared layer for Kits by Wugweb sites: form engine with spam guard, share bar, consent-mode analytics and the Kits admin screens.

== Description ==

Kits Core is the shared layer of Kits by Wugweb sites. The site configures it through `kits_*` filters.

* Form engine: one field dictionary, server-side checks, per-field errors that work without JavaScript, and ALTCHA, a proof-of-work spam guard with no third-party service and no cookies.
* Share bar: a native share sheet where the browser offers one, plus plain links and copy-link, with no third-party scripts or tracking.
* Google Tag Manager and Microsoft Clarity with consent mode v2, denied by default where the law asks for it.
* Preview-only items.
* Blocks: Hero, Countdown, Metric, Share, Sticky action, Letter, Sponsored and Socials (plain links to the site's profiles; nothing is fetched from other sites).
* The Kits admin shell: the screens of every Kits plugin built on WordPress components and DataViews, with lists, settings, empty and error states that look and work the same everywhere.
* The Kits menu: Home, Theme Options, Settings, Tools and Help, with the design system and the registry of every component.
* Content types: seven ready-made presets (portfolio, cards, infographics, case studies, events, people, testimonials) registered with WordPress's own post type and post meta calls, using core categories and tags only. Each is off until switched on in Kits &rarr; Settings &rarr; Content types, so the admin menu shows only the types a site uses. Their fields show in core blocks through the kits/post-field binding; Kits Core prints no structured data of its own.

= Source code =

The JavaScript in `build/` is compiled with `@wordpress/scripts`. Its unminified source is in the `src/` folder of this plugin and is public at https://github.com/wugweb-git/Kits/tree/kits-suite/plugins/kits-core. To rebuild it, run `npm install` and then `npm run build` in that folder.

== Installation ==

1. Upload the plugin zip in Plugins, Add New, Upload Plugin, or copy the `kits-core` folder to `wp-content/plugins/`.
2. Activate it. The Kits menu appears with Home, Theme Options, Settings, Tools and Help.
3. Open Kits, Settings and switch on what the site needs (forms, share bar, analytics, content types). Everything is off until switched on.
4. Optional: install the Kits by Wugweb theme, and any of the other Kits plugins. Each one works on its own; Kits Core only adds the shared screens and extras.

== Frequently Asked Questions ==

= Do the other Kits plugins need Kits Core? =

No. DirectoryWeb, RankWeb, SourceWeb, InsightWeb, MailWeb and PlanWeb each activate and work alone. With Kits Core active they share the admin shell and the Kits menu.

= Does it send data to another site? =

Not by default. Each outside service it can use is listed under External services, and each one is off until you configure it.

= Where is the code for the compiled scripts? =

In the `src/` folder of the plugin, and in the public repository named under Source code above.

= What happens when I delete the plugin? =

Nothing is deleted unless you switch on the delete-data option first. A backup is written before anything is removed.

= How do I find the other Kits plugins? =

Kits, More from Kits lists them, says which are installed, and in the direct-download build installs or activates one when an administrator presses the button.

== Uninstall ==

By default, deleting the plugin deletes nothing — theme options, form settings and saved keys all stay (the publisher records and keyword tables are SourceWeb's and InsightWeb's since 18 Nov 2026), so reinstalling finds everything as it was. Scheduled events (aw_daily, aw_error_count_daily, aw_daily_backup, kits_checkin_weekly) are always unscheduled. Only when you tick Kits &rarr; Settings &rarr; Uninstall &rarr; "Delete this plugin's data when it is deleted" does it remove Kits Core's own options and transients (including kits_active_style_variation, kits_update_channel, kits_global_styles_backup and the kits_registry transient) after first writing a backup of the options to wp-content/uploads/wugweb-backups/ (nothing is deleted if the backup fails). A site layer can list its own options, events and tables through the filter kits_core_uninstall_options and the actions kits_core_uninstall and kits_core_uninstall_data. Shared data and anything belonging to another plugin are never touched. Items of the content types are posts: they are never deleted, also when a type is switched off.

== External services ==

Each of these loads only when you turn it on; none runs by default.

* Google Tag Manager / Google Analytics — loaded only when a GTM or GA container is configured (through Site Kit or the site's own settings), under consent mode (denied by default where the law requires it). What is collected is whatever your container is set up to send. Terms: https://marketingplatform.google.com/about/analytics/terms/ — Privacy: https://policies.google.com/privacy
* Microsoft Clarity — loaded only when a Clarity project is configured, under the same consent gate. Terms: https://www.microsoft.com/en-us/legal/terms-of-use — Privacy: https://privacy.microsoft.com/privacystatement
* Update check (direct build only) — WordPress asks the Wugweb registry (https://wugweb-git.github.io/Kits/registry/index.json, GitHub Pages) for newer versions of the Wugweb plugins and theme, at most every 12 hours; no site data is sent. A new version downloads from the project's GitHub releases and is checked against the registry's SHA-256 before it installs; a theme package from the optional theme update address (off by default) is checked against the SHA-256 in its JSON in the same way. Turn it off with `define( 'KITS_NO_REGISTRY_UPDATES', true );`. Pre-releases are offered only when the channel is set to pre-release. Terms: https://docs.github.com/en/site-policy/github-terms/github-terms-of-service — Privacy: https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement

* Site check-in (optional, off by default) — when you switch it on in Kits → Tools and give an https address, this site sends a short message once a week to that address: the site address, the WordPress and PHP versions, the update channel, and the name and version of each Wugweb plugin and the Kits theme that is installed. No user, email address or content is sent. The receiver is whatever address you enter; nothing is sent by itself while the switch is off. "Send once now" in Kits → Tools sends one message with the switch off, but only when an address is saved.
* **More from Kits install (direct build only, only when you click Install):** the "More from Kits" page makes no request when it is viewed. When an administrator clicks Install, WordPress fetches the Wugweb registry (`https://wugweb-git.github.io/Kits/registry/index.json`, GitHub Pages) and then downloads that plugin's zip from the project's GitHub releases (`https://github.com/wugweb-git/Kits/releases/`), checked against the registry's SHA-256 before it installs. No site data is sent. This page is not in the WordPress.org build. Turn the Install button off with `define( 'KITS_NO_PLUGIN_INSTALLS', true );`. Terms: https://docs.github.com/en/site-policy/github-terms/github-terms-of-service. Privacy: https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement

== Data stored ==

* Global Styles backup: the setup wizard stores one previous copy of your Styles in the option kits_global_styles_backup before it replaces them, so the Restore button can put them back.
* Admin tidy, the daily error-count e-mail and the aw_daily event are off unless switched on (options or filters kits_tidy_menus, kits_error_count_daily, kits_daily_event). The REST route aw/v1/deploy-status needs the manage_options capability unless kits_public_gate_routes is turned on.
* Update checks send the User-Agent "Kits-registry/1", with no site address.
* ALTCHA: one short row per solved challenge (option names starting kits_altcha_used_, kept until the challenge expires, pruned hourly); they are removed on uninstall with the data.
* Settings download: one short-lived row (transient kits_dl_…) per download link on the Kits → Tools screen, used once.

The ALTCHA spam guard runs locally (proof of work) and contacts no third-party service.

== Screenshots ==

1. The Kits Home screen, with design-system counts, a three-step quick start, shortcuts into the Site Editor and the site's versions.
2. Theme Options, Header section: switches for a sticky header and the announcement bar, with the other sections one tab away.
3. Settings, Performance section: switches for the joined stylesheet, deferred scripts, emoji script, form styles and font preload.
4. Brand Tokens under Appearance: one-click presets and colour tokens with their CSS variable names, defaults and reset buttons.
5. Tools: export and import of the settings file, restore defaults, media clean-up links and the optional weekly site check-in message.

== Credits ==

Icons in the navigation bar: the shapes follow Lucide (https://lucide.dev), copyright the Lucide Contributors, ISC licence (GPL-compatible); the licence text is in LICENSE-icons.txt.

== Changelog ==

= Unreleased =
* Moved out of Kits Core (owner's order, 29 Nov 2026). To the Kits by Wugweb theme (`inc/core/`, loaded by `inc/core.php`; scripts in `assets/js/core/`): Theme Options and Page Options, site parts, button hover, fonts, primitives, share, performance, joined stylesheets, front-end scripts, media groups, image notes, slugs, Scripts & Pixels and the plain admin table. To the Animal Writes layer (`sites/animalwrites/kits-core/includes/forms/`, with `assets/js/forms.js` and `assets/altcha.js`): the form component, form kit, ALTCHA, the private upload folder and the Fluent Forms integration. Deleted: `analytics.php` and `analytics.js` (Site Kit places the tags). The forms are moved, not rewritten: the custom checks, places, logo upload and ALTCHA still run as before; replacing them with Fluent Forms' own features is not done. Not run on a live WordPress.
* Admin UI taken out (owner's order, 29 Nov 2026), Kits Core's screens are now WordPress's own markup (`includes/admin-native.php`: a Kits menu with Design system, Theme Options and Preview access; the Brand Customizer, Setup Wizard and Scripts & Pixels keep their own files under it). Deleted: the Home, Settings and Tools screens (`admin-screens.php`, `admin-home.php`), the Theme Options React app and its build (`admin-app*.php`, `src/theme-options`, `build/theme-options`), the menu rules and redirects (`admin-menu*.php`, `legacy-slugs.php`), the frame and its stylesheet and script (`admin-kits-frame.php`, `assets/admin.css`, `assets/js/admin-parts.js`), the admin layer (`admin-layer/`: menu arrangement and tidy, the site's rows, edit fields, Modules settings), More from Kits, the Plugins-screen extras (`plugin-info.php`), the `manage_kits` capability (`kits-caps.php`), the daily backup (`backups.php`; UpdraftPlus owns backups, and the server cron for `aw_daily_backup` has no handler any more), and the content-type presets with their SCF field groups (`presets*.php`, `presets/`, `acf-json/`). The SCF bridge moved to the Animal Writes theme (`sites/animalwrites/theme/site/content/scf-bridge.php`). Theme Options now shows every field in one native form. Not run on a live WordPress.
* Help removed (owner's order, 29 Nov 2026): the Docs tables (site features, design and branding) and the Help tab are gone; the Developer sections stay, now under Kits → Design system, together with the Setup wizard, the Brand customizer and Scripts & pixels as sections of the same screen (they keep their own addresses too). Kits → Design system is now its own screen (`kits-system`; the old address `kits-design-system` redirects to it; `kits-help` and `kits-docs` are deleted, not redirected) and maps the theme's tokens, `theme.json` (palette, fonts, sizes, spacing, layout, Styles), the Brand Customizer's tokens against the theme's defaults, the registry of components, blocks and patterns, the menu types, colour contrast and the `/kits-demo/` states sheet. Extra settings and the Animal Writes Theme parts are Developer sections of that screen (the `kits_system_sections` filter replaces `kits_help_sections`). The `kits_site_overview` filter and the `aw-keys` redirect are removed. Not run on a live WordPress.
* Slimmed down (owner's order, 29 Nov 2026). Removed, with their tests: the branded 500 and 503 error pages (`error-pages.php`); the site operations (`includes/ops/`: scheduled-task health and Run now, the daily event, deploy purge and status, technical saves keeping the modified date, CDN cache times, Check site, the PHP error count, the 404 page); the optional site check-in (`site-checkin.php`); the UpdraftPlus backup alert (the daily backup itself stays); WebP copies and the Duplicate files tool (`media-webp.php`, `tools/media-merge.php`); settings export and import (Kits → Tools now only restores the Theme Options and Page Options defaults, with a copy kept first); Help → Developer → Edit screens and the WP-CLI commands list (`admin-layer/`); the Wugweb admin-bar menu; the folded menus and their tab rows; the page parts for other plugins' screens (`admin-shell-parts.php`); the Dashboard card styles for other plugins' widgets (`dashboard-cards.php`). Kits Core no longer calls or names another Wugweb plugin in its code paths except More from Kits, the update registry and the icon lookup, which only read names. The shared admin shell is removed too (`admin-shell.php`, `src/shell`, `build/shell`, the `build:shell` script), on the owner's order. Kits Home, Settings, Tools, Help and Theme Options are back on plain files: `assets/admin.css` (plain CSS, no build) registered as the `kits-shell` stylesheet, and for Theme Options `assets/js/admin-parts.js` (header, tabs, chips, card, notice and button on WordPress's own components, no build). Leftover options, transients and events of the removed features are still cleaned on uninstall.

= 1.5.5 =
* Plugin Check clean-up: hook names, variables and request-method reads carry each plugin's own prefix (hooks named aw_si_*, aw_enrich_* and similar are now insightweb_*, sourceweb_*, kits_*, rankweb_*, directoryweb_*), and the update code no longer touches WordPress's update cache.

= 1.5.4 =
* Each plugin now answers its own update check against the registry (no change when Kits Core is active). Calls to other plugins use their current function names. The REQUEST_METHOD read is sanitised.

= 1.5.3 =
* Kits Home step icons are inline SVG, so they no longer depend on an emoji image URL.

= 1.5.2 =
* Kits Home links to More from Kits (and it has its own page title). One screen navigation: the WordPress tab bar is hidden when the header already lists every screen, the header tabs scroll the current tab into view and collapse to a select on phones, and the page is no longer wider than a phone screen. Empty states can carry an action. Link target sizes, per-row accessible names. The More from Kits link of a plugin goes to Kits Core's page when Core is active.

= 1.5.1 =
* The Plugins screen now shows Version, By, View details (Description, Installation, FAQ, Changelog, Screenshots, Reviews), Getting Started and Documentation for this plugin, and the plugin carries its screenshots. The More from Kits page registers after the plugin's own menu and a deep link goes to Kits Core's page when Core is active. Chart tables take a singular and plural unit. Coding-standard cleanup across the plugin (no behaviour change).

= 1.5.0 =
* A new More from Kits page lists the other Wugweb plugins with their release version and lets an administrator install and activate one (direct build only; nothing is requested until Install is clicked; the download is checked against its SHA-256; not in the WordPress.org build).

= 1.4.1 =
* Security: the fresh-form-key endpoint (admin-ajax kits_form_nonce) now gives a nonce only for a real form (one with an admin-post handler, or one a site lists with kits_form_nonce_actions); a spam-guard (ALTCHA) answer works once even when two requests arrive together (an atomic database claim replaces the transient check); a preview device link keeps its token after the # of the address and in a POST body, never in the query string; the settings file download link carries a single-use token that expires in 10 minutes instead of the reusable REST nonce; a Kits theme update package is offered only with an https address and a SHA-256 in the update JSON, and the download is checked against it before it installs (the check stays off until an update address is set).
* New: the filters kits_features (rows of Help → Docs → Site features) and kits_settings_fields (fields of each Kits → Settings group); a read-only REST route kits/v1/site-check (administrators) with the last page check; a Socials block (kits/socials): plain, escaped links to the site's profiles (Rank Math's, or its own list), with no icons or scripts fetched from other sites; the filter kits_social_profiles.
* Moved: the opt-in Library "Dated" and campaign "Metrics" edit fields now live in the Animal Writes site layer, so Kits Core names no site-specific types or keys.
* Tests: new hardening, surface, block-renderer, wizard-backup, brand-reset and uninstall tests, SHA-256 checks of the registry updater, and the admin-layer test no longer stops halfway. Code style: the PHP passes the WordPress-Extra standard with no errors. The translation template was regenerated.

= 1.4.0 =
* Neutral for every site: everything that only made sense for one site was taken out of the plugin and moved, unchanged, to that site's own layer (outside this plugin). Gone from Kits Core: the campaign letters and Campaign form (with its raw copy of every send and the Form copies settings), the volunteer and Report a mistake forms and their blocks and pages, the campaign link taxonomy, Tools → Taxonomy rename, the thumbnail map and category photos, the placard card images, Tools → Reuse pictures, opportunity retention, the older aw_ function names, the branded error pages and their pictures, the duplicate-file groups of Tools → Duplicate files, and the one-time carry-over that kept features on for the site that was running them.
* Where the plugin still needs a site's values it asks through filters, with neutral defaults: kits_error_pages_dir, kits_error_page_marker and kits_error_picture_source, kits_ff_ref_prefixes and kits_ff_file_capability, kits_media_group_for, kits_media_merge_groups, kits_media_merge_meta_keys and kits_media_merge_known_keys, kits_daily_backup_first_choice, kits_edit_screen_own_plugins and kits_edit_screen_own_folders, kits_overview_pattern_categories, and the uninstall and deactivation hooks kits_core_uninstall_options, kits_core_uninstall, kits_core_uninstall_data and kits_core_deactivated.
* Changed defaults: form references read FF-, FF-V-, FF-C- and FF-R- (were AW-…); the Media group rules name only the generic groups; the error page marker constant is "Kits error page" (a site keeps an older marker with the filter, so pages already installed are still recognised and updated); Media → Duplicate files starts with no groups; the daily backup is off on a new site with no evidence to turn it on (a site layer can store its own first choice); the Overview screen's address is kits-overview (the older animal-writes address redirects only where a site layer adds it); Dashboard card styling no longer names the campaign letters box.
* Stored data, option names, meta keys, hooks, REST routes and slugs are unchanged: nothing was renamed. A site that used the moved features must load its site layer next to Kits Core 1.4.0 (see sites/animalwrites/kits-core/README.md in the repository); the layer does nothing with an older Kits Core.
* Tests: a new neutral-core test sweeps the plugin for site-specific wording, and the site-specific tests moved to the site layer.

= 1.3.4 =
* No fixed site name in what visitors and admins read: the newsletter thank-you, the campaign consent line, the backup header and the form placeholder use the site's name (the Default brand preset is "Default (Neutral Kits)"; saved settings are unaffected).
* Accessibility: Brand Tokens colour pickers have names, its "Default" hint is readable (7:1), and the screen prints once; Kits Settings save buttons have names and unique ids, and the on/off boxes (Backup, Uninstall, Content types, Forms emails) have label text; the shell calendar's disabled "Today" is readable (5.7:1).

= 1.3.3 =
* Form copy is off by default and has its own screen (Kits → Settings → Form copies): retention days (default 30), "Delete stored copies", and fields named pass, card, cvv, ssn or token are never stored. What is stored is now listed in this readme.
* Setup wizard keeps one backup of your Styles before replacing them and has a Restore button; "Kits Default" no longer clears Styles unless you confirm.
* Admin tidy of other plugins' menus, the daily error-count e-mail and the aw_daily event are off unless switched on; the deploy-status and thumb-dupes routes need an administrator unless made public. A site already running the daily error count keeps them on.
* Update checks send a generic User-Agent. Deactivating unschedules the daily events; uninstalling also removes the form copy table, the style-variation, update-channel and registry settings. Brand colours containing { } ; < > are refused. The readme now says "Send once now" sends with the switch off when an address is saved.
* The five test files content-bindings, ops, presets, site-ops and taxonomy-rename now actually run from the command line.

= 1.3.2 =
* New page Kits → More from Wugweb lists the other Wugweb plugins and whether each is installed; it is the only place they promote each other. "Check again" on Dashboard → Updates now clears the stored update list too, so a new release shows at once. The "Upgrade to Premium" link is gone from the Plugins screen. The setup wizard uses the Kits look.
* Dashboard boxes now use the Kits look (black, white and greys, large figures). The "Scheduled tasks" box appears only once a cron trigger has called in.

= 1.3.0 =

* Optional site check-in (Kits → Tools): off by default; once a week it can send the site address, WordPress and PHP versions and the Wugweb plugin versions to an https address you choose. Nothing is sent until you switch it on and set the address.
* Brand layer: your brand colours and widths now flow into the theme's own settings, so Site Editor "Reset styles" returns to your brand. Reset brand goes back to the preset you chose (or to the theme's values when you never chose one), and "Clear brand" removes everything. Brand settings travel in the settings file, and an imported file is cleaned like the form is.
* The setup wizard applies the chosen colour style to Styles (the old "ink" style is now "dark"; existing sites are mapped over). Fluent Forms upload fields show the chosen file with a Remove button and clearer errors, and an About field is filled with plain text.
* Header & Footer Scripts now also needs the "unfiltered_html" permission. On multisite or where that is switched off, administrators will no longer see the page.

= 1.2.0 =
* Six blocks: Countdown (days left to a date), Metric (a number from the site, shown from a threshold), Share (the share bar), Sticky action (one bar on phones), Letter (a letter built from ticked grounds, opened in Gmail or an email app, or copied) and Sponsored (labelled slots with rel=sponsored). They render on the server; a site gives them data through the filters kits_countdown_date, kits_metric_value and kits_sponsored_items.

= 1.1.0 =
* Menus fold: Kits is one item under Appearance, and each Wugweb plugin is one item under Plugins, opening its first screen with the other screens as tabs. Addresses and capabilities are unchanged.
* Updates from the Wugweb registry for the Wugweb plugins and the Kits theme (direct build only): stable releases by default, a SHA-256 check before install, off with one constant.

= 1.0.0 =
* First release.
