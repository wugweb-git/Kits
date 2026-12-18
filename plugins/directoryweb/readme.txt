=== DirectoryWeb ===
Contributors: wugweb
Tags: directory, listings, places, claims, map
Requires at least: 7.1
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 1.7.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

A directory of organisations in WordPress: listings, places, a map, Near me and claims from the organisations.

== Description ==

DirectoryWeb adds a directory of listings, places and claims to a WordPress site, with its own admin screens, public pages, blocks and REST routes.

= Listings, places and types =

* The listing post type, its fields (eight field groups), types and services.
* States and districts from a places file your site supplies (the plugin ships none), with counts and old address redirects.
* Directory pages for the whole list, a place, and a place and type.
* A map with Near me, and an admin map beside the latitude and longitude fields.
* Coordinates from an address (one request a second) and phone, hours and registration helpers.

= Claims and records =

* Claims from organisations through a built-in claim form (or your Fluent Forms form), reviewed field by field: approve, reject, revoke, re-open. Emails to the claimant and the site owner are optional.
* Claimed and Verified marks (government records) and unverified values.
* The people of an organisation from FluentCRM.

= For the team =

* Wording that was written for one site is neutral by default and goes through filters: `directoryweb_labels` (field and registration labels), `directoryweb_directory_h1`, `directoryweb_directory_intro` and `directoryweb_archive_place_title` (Directory titles), `directoryweb_claim_copy` (the /claim/ wording), `directoryweb_services`, `directoryweb_service_type_slugs` and `directoryweb_type_services` (the services a listing can offer; none by default), `directoryweb_type_groups` (types shown as one choice), the data source filters (`directoryweb_data_sources`, `directoryweb_listing_source_slugs`, `directoryweb_listing_source`, `directoryweb_source_hosts`), and `directoryweb_geocode_profile` (country, address fields and postal code rules for geocoding: none by default).
* Near me accepts any place on Earth by default; narrow it with the `directoryweb_near_bounds` filter (array of min latitude, max latitude, min longitude, max longitude).
* A "Directory filter" block (`directoryweb/collection-filter`) that puts the directory's filters on any page.

= Works with =

* RankWeb and SourceWeb (optional companions: RankWeb reads the Directory for titles, schema and the sitemap; SourceWeb adds listings and keeps the change log).

= Source code =

DirectoryWeb has no build step: its own JavaScript in `assets/admin/`, `assets/public/` and `assets/shared/` is shipped unminified, as written. The minified MapLibre GL 4.7.1 and Leaflet 1.9.4 in `assets/vendor/` are unchanged copies of those libraries from the npm registry; each folder has a README.md naming its source and licence. The plugin's source is public at https://github.com/wugweb-git/Kits/tree/main/plugins/directoryweb.

== Installation ==

1. Activate DirectoryWeb under Plugins. It creates a Claim page and owns the Directory's rewrite rules and capability.
2. Under DirectoryWeb → Settings, choose whether claim emails are sent and where new-claim emails go.

== Frequently Asked Questions ==

= Where are claim files kept, and how are they protected? =

Proof documents, logos and photos sent with a claim are stored in `wp-content/uploads/directoryweb-private/` under random names, and only a DirectoryWeb manager can open them (through the Claims screen, with a nonce). The files are also encrypted on disk with a key derived from your site's secret salts in `wp-config.php`, so a web server that serves the folder directly still returns unreadable bytes. Keep your salts: if you change them, earlier claim files can no longer be opened. Back up the folder with your uploads.

Still block the folder at the web server, so it is never listed or probed.

Apache: the plugin writes `.htaccess` (deny all) and an empty `index.php` into the folder. Nothing to do, unless your host ignores `.htaccess` (`AllowOverride None`): then add to your site configuration:

`<Directory "/path/to/wp-content/uploads/directoryweb-private"> Require all denied </Directory>`

nginx ignores `.htaccess`. Add this inside your `server { }` block, before the PHP location, and reload nginx:

`location ^~ /wp-content/uploads/directoryweb-private/ { deny all; return 403; }`

Test it: open `https://your-site/wp-content/uploads/directoryweb-private/index.php`. It should answer 403 (or 404), not a blank page.

= Which form plugins work for claims? =

With no form plugin the plugin shows its own claim form, which also accepts the proof, logo and photos. If Fluent Forms is active and you choose a claim form, that form is used. Fluent Forms' free version has no file-upload field, so uploads with Fluent Forms need its Pro upload field; this plugin copies the files that field saves into its own protected folder. That Pro path has not been tested with the real Pro uploader.

== External services ==

DirectoryWeb calls the outside services below, only for the tasks named. Nothing is sent when you do not use these features. Apart from the update check in the direct build (below), the plugin makes no other outside request: its scripts (MapLibre GL and Leaflet) are served from the plugin folder, not from a CDN.

* **OpenStreetMap Nominatim (`https://nominatim.openstreetmap.org/`):** when a listing with an address is saved or its address changes, a background task about a minute later (and the geocode tool) looks up the listing's map position. The address, postal code or place names are sent, with your site address in the User-Agent header. A contact email is sent only if your site adds one through the `directoryweb_geocode_contact` filter. Usage policy: [https://operations.osmfoundation.org/policies/nominatim/](https://operations.osmfoundation.org/policies/nominatim/). Privacy: [https://osmfoundation.org/wiki/Privacy_Policy](https://osmfoundation.org/wiki/Privacy_Policy)
* **OpenFreeMap map tiles (`https://tiles.openfreemap.org/`):** when a visitor opens the directory map on the public Directory pages, their browser loads the map style, fonts and vector tiles from this host. The visitor's IP address and browser details reach that host, and the map area being viewed is requested. Nothing is sent from your server. Service site: [https://openfreemap.org/](https://openfreemap.org/). Privacy: [https://openfreemap.org/privacy/](https://openfreemap.org/privacy/)
* **OpenStreetMap map tiles (`https://tile.openstreetmap.org/`):** when an editor opens the map beside the latitude and longitude fields of a listing, their browser loads map tile images from this host. The editor's IP address and browser details reach that host. Nothing is sent from your server. Tile usage policy: [https://operations.osmfoundation.org/policies/tiles/](https://operations.osmfoundation.org/policies/tiles/). Privacy: [https://osmfoundation.org/wiki/Privacy_Policy](https://osmfoundation.org/wiki/Privacy_Policy)

Links shown in the admin and on listings to registers a site configures are plain links the reader may click; the plugin does not call them.
* **Update check (direct build only):** at most every 12 hours (every hour after a failed check), the plugin asks the Wugweb registry on GitHub Pages (`https://wugweb-git.github.io/Kits/registry/index.json`) whether a newer release exists. The request carries a generic user agent and no site data. When the site updates the plugin, WordPress downloads the zip from the project's GitHub releases (`https://github.com/wugweb-git/Kits/releases/download/`) and keeps it only if its SHA-256 matches the registry. Turn the check off with `define( 'DIRECTORYWEB_NO_REGISTRY_UPDATES', true );`. The WordPress.org build has no update check. Terms: https://docs.github.com/en/site-policy/github-terms/github-terms-of-service. Privacy: https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement
* **More from Kits (direct build only):** this tab makes no request and installs nothing. For each other Kits plugin it shows Open when the plugin is active, Activate when it is installed but not active, and otherwise a "Get it" link to the plugin's page on wugweb.com, which opens only when you click it. This tab is not in the WordPress.org build.

== Uninstall ==

By default, deleting the plugin removes nothing: listings, places, claims, settings and every option stay, so reinstalling finds everything as it was. Only if the option `directoryweb_delete_data_on_uninstall` is true does uninstall first write a backup of the options below to `wp-content/uploads/wugweb-backups/` (if the backup cannot be written, nothing is deleted), then delete exactly these: the options `directoryweb_caps` and `directoryweb_rewrite_ver` (bookkeeping), `directoryweb_fields` (the fields), `directoryweb_listing_types` (the listing types), `directoryweb_form_mappings` (the form mappings), `directoryweb_skills_own` (the site's own Skills entries) and, last, `directoryweb_delete_data_on_uninstall` itself; the two cached counts (transients `directoryweb_stats` and `directoryweb_claim_rows`); and the scheduled count job (`directoryweb_stats_build`). The capability `manage_directoryweb` stays on its roles, and the Directory's data options that keep their legacy names (such as `directoryweb_place_counts` and `directoryweb_place_intros`) are not deleted. It never deletes listings, claims, uploads, users, terms or any post, term or user meta. Deactivating the plugin unschedules the hourly count job and flushes the rewrite rules, and deletes nothing.

== Screenshots ==

1. The Dashboard: counts of published and draft listings, listings waiting for review, places and claims waiting, and quick actions (add or import listings, review claims, places, settings). The picture is from an earlier version and still shows the older tiles and three small charts.
2. The Listings screen, a table of eight demo listings with status filters, search and a view and edit link for each row.
3. Connected services, a screen from an earlier version that has since been removed: the place source, geocoder, map tiles, claim form, FluentCRM and the other plugins DirectoryWeb works with.
4. The Claims list, showing claims sent through the claim form with status filters, claimant, contact and number of fields changed.
5. Schema & Fields: every field a listing can hold, with its label, key, type and whether it is required.

== Credits ==

Icons: the shapes follow Lucide (https://lucide.dev), copyright the Lucide Contributors, ISC licence (GPL-compatible); the licence text is in LICENSE-icons.txt. No third-party brand logos are bundled: sources and AI models get a neutral monogram.

== Changelog ==

= 1.7.0 =
* A new Skills tab lists everything DirectoryWeb does by itself or when asked: what happens, why, when, what it reads and stores, and what leaves the site, with the file that does it. It describes and runs nothing. Download the list as a SKILL.md file for an AI assistant, and add your own entries (kept in a setting that is not loaded on every page).

= 1.6.0 =
* Files follow the WordPress plugin handbook layout: admin screens in admin/, the public templates in public/, the rest in includes/ by area, and the stylesheets and scripts in assets/admin, assets/public and assets/shared. No function, option, hook, meta key, route or block name changes.
* The listing editor's Organisation profile box uses named colour tokens, and its logo placeholder reaches 3.7:1 contrast (it was 2.8:1).
* Licence: GPLv3 or later (was GPLv2 or later).

= 1.5.4 =
* Plugin Check clean-up: hook names, variables and request-method reads carry each plugin's own prefix (hooks named directoryweb_si_*, directoryweb_enrich_* and similar are now insightweb_*, sourceweb_*, kits_*, rankweb_*, directoryweb_*), and the update code no longer touches WordPress's update cache.

= 1.5.3 =
* Checks for its own updates from the registry. Calls to SourceWeb, InsightWeb and RankWeb use their current names, and the earlier directoryweb_ shims are gone from the plugin. The Claims screen has a title in the tab and header.

= 1.5.0 =
* A new More from Kits page lists the other Wugweb plugins with their release version and lets an administrator install and activate one (direct build only; nothing is requested until Install is clicked; the download is checked against its SHA-256; not in the WordPress.org build).

= 1.4.0 =
* New filters, all with an empty default: `directoryweb_meta_fields` (add listing fields), `directoryweb_protected_meta_names`, `directoryweb_private_meta_names`, `directoryweb_date_meta_names`, `directoryweb_expiry_meta_names` (a date that, once passed, flags the listing for re-checking), `directoryweb_claim_fields` (claim form rows; the table is read through `directoryweb_claim_fields()`), `directoryweb_claim_date_meta_keys`, `directoryweb_ff_dates`, `directoryweb_listing_fields` (the profile box), `directoryweb_org_facts`, `directoryweb_listing_registration_rows` (the Registrations group on the listing page), `directoryweb_listing_registration_pairs` (the admin reading panel) and `directoryweb_listing_template_intro_prefixes`. Any tenant can also define its own fields in Schema & Fields.
* The places file (`data/lgd.json`) and the district centres file (`data/district-centroids.json`) are no longer shipped. A site gives its own with the `directoryweb_places_file` and `directoryweb_district_centroids_file` filters; with none, the place lists are empty and the Place source row says "No places file".

= 1.3.0 =
* New neutral defaults with filters for what a site used to get from that code: type groups (`directoryweb_type_groups`), services (`directoryweb_services`), Directory title and intro (`directoryweb_directory_h1`, `directoryweb_directory_intro`), the /claim/ wording (`directoryweb_claim_copy`), the data sources, and geocoding (`directoryweb_geocode_profile`: no country is added to an address unless the site says so). A postal code field is stored as any 2 to 12 letters, digits, spaces or hyphens (`directoryweb_postal_code_valid` narrows it). Without the site layer, a Directory place page reads "Listings in {place}" and the Settings screen has no PIN row.
* Search by postal code and the Near me postal code box are off until a site answers `directoryweb_search_place_from_code`, `directoryweb_near_from_code` and `directoryweb_near_code_input`.

= 1.2.4 =
* Delete data on uninstall now also removes the three settings options added in 1.2.0 (the field, listing type and form mapping settings). They were left behind before. The backup written before deleting includes them.

= 1.2.3 =
* External services lists the map tile hosts (tiles.openfreemap.org, tile.openstreetmap.org); the uninstall default is documented.
* Deactivating the plugin unschedules the hourly count job.

= 1.2.2 =
* The "Upgrade to Premium" link is gone from the Plugins screen (there is no premium product).

= 1.2.1 =
* The WordPress dashboard box is a row of tiles: each number links to its screen and a count to act on says Needs attention.

= 1.2.0 =
* New menu: Dashboard, Listings, Listing Types, Schema & Fields, Form Integrations, Claims, Import / Export, Settings.
* One canonical schema (10 field types, with required, choices, min, max and pattern) and listing types that use it.
* Form Integrations: a form provider contract, a Fluent Forms reader, and a mapping from a form's fields to the schema; a mapped submission arrives as a pending or draft listing.
* Import / Export: the structure (fields, types, mappings) as one file, and listings as CSV (checked like a form submission, dry run by default, formulas escaped, 500 rows).
* Settings: a "Works with" list with a Get it link for each companion plugin.
* A WordPress dashboard box with the stored counts.
* Claims no longer need Fluent Forms: a built-in claim form, a `/claim/` page created on activation, and a claim lifecycle (pending, approved, rejected, withdrawn, revoked) with history. Approving applies the ticked fields and marks the listing verified.
* Claim emails (optional) to the claimant and the site owner.
* New block: Directory filter.
* Settings: claim emails on or off, and who is told about new claims.

= 1.1.0 =
* The listing's data model moves into this plugin: the 48 listing fields and their rules, the phone and opening-hours lists, the never-publish list, where a listing's details come from, and the daily re-check flags. Same keys and stored values; nothing changes on the site.

= 1.0.0 =
* The Directory becomes its own plugin. Same pages, data, field groups, blocks, shortcodes and routes; nothing changes on the site.

== Upgrade Notice ==

= 1.7.0 =
Adds a Skills tab that lists what the plugin does, downloadable as a SKILL.md file.

= 1.6.0 =
Handbook file layout, and the licence is now GPLv3 or later.

= 1.5.4 =
Hook names and variables now carry the plugin prefix.

= 1.5.3 =
Checks for its own updates from the registry. Calls to SourceWeb, InsightWeb and RankWeb use their current names, and the earlier directoryweb_ shims are gone from the plugin. The Claims screen has a title in the tab and header.

= 1.1.0 =
The listing fields are registered by DirectoryWeb now; no change on the site.

= 1.0.0 =
First release as its own plugin; no change on the site.
