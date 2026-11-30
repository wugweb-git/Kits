<?php
/**
 * DirectoryWeb
 *
 * @package           directoryweb
 * @author            Wugweb
 * @copyright         Copyright (C) 2020-2026, Wugweb | Digital Experience Agency - admin@wugweb.com
 * @license           GPL-3.0-or-later
 *
 * @wordpress-plugin
 * Plugin Name:       DirectoryWeb
 * Plugin URI:        https://wugweb-git.github.io/Kits/plugins/directoryweb/
 * Description:       The Directory in WordPress: listings with their places and types, a map and Near me, claims from the organisations, Claimed and Verified marks.
 * Version:           1.7.0
 * Requires at least: 7.1
 * Requires PHP:      8.0
 * Author:            Wugweb
 * Author URI:        https://wugweb.com/
 * License:           GPLv3 or later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Update URI:        https://wugweb-git.github.io/Kits/plugins/directoryweb/
 * Text Domain:       directoryweb
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The hook names are fixed, not built from __FILE__: a symlinked plugin folder can map to a name WordPress never fires.
if ( defined( 'DIRECTORYWEB_LOADED' ) ) {
	return; // Loaded already.
}

require_once __DIR__ . '/includes/core/helpers.php';
require_once __DIR__ . '/includes/core/icons.php'; // DirectoryWeb's own icon set and brand marks (generated).

add_action(
	'plugins_loaded',
	function () {
		if ( ! defined( 'DIRECTORYWEB_STANDALONE' ) ) {
			define( 'DIRECTORYWEB_STANDALONE', true );
		}
	},
	1
);

define( 'DIRECTORYWEB_LOADED', '1.1.0' );
define( 'DIRECTORYWEB_VERSION', '1.7.0' );
define( 'DIRECTORYWEB_FILE', __FILE__ );
define( 'DIRECTORYWEB_DIR', plugin_dir_path( __FILE__ ) );
define( 'DIRECTORYWEB_URL', plugin_dir_url( __FILE__ ) );

// Kept in this order, so hooks added at the same priority keep their order. Paths are from the plugin folder.
$directoryweb_includes = array(
	'includes/core/labels', // neutral wording, filterable (directoryweb_labels)
	'includes/models/listing-meta', // the listing's meta, phones, hours and never-publish list (from Core's meta.php, 18 Nov 2026)
	'includes/models/listing-terms', // a listing's types and services, and tel: links (from Core's tags.php and bindings.php, 18 Nov 2026)
	'includes/models/data-sources', // where a listing's details come from (from Core, 18 Nov 2026)
	'admin/help-tab',
	'includes/directory/places',
	'admin/listing-edit/places',
	'includes/directory/routes',
	'includes/directory/geocode',
	'includes/directory/map',
	'includes/claims/claims',
	'includes/claims/claim-page', // the claim page and the listing card's "Is this your organisation?"
	'includes/claims/evidence', // DirectoryWeb's own private store for claim logos, photos and proof
	'includes/claims/review', // the claim data: pre-fill, one entry, what it proposes
	'admin/pages/claims', // the Claims page: the list, one claim's review, Approve / Reject
	'includes/claims/built-in-form', // the built-in claim path: state machine, form, REST (no Fluent Forms)
	'includes/claims/emails', // notification emails for built-in claims (wp_mail; MailWeb can take over per message)
	'includes/claims/crm', // claim events for a CRM: an action for any listener, and FluentCRM contacts and tags when it is active
	'includes/rest/routes-model', // the routes' pure parts: claim status, the Claims list query, top types
	'includes/dashboard-counts', // the hourly Dashboard counts
	'admin/widgets/overview', // the box on the WordPress Dashboard
	'includes/rest/routes',
	'includes/schema/schema-model', // canonical listing fields and listing types (pure)
	'includes/schema/integrations-model', // form provider adapter contract and field mapping (pure)
	'includes/schema/csv-model', // listing CSV format (pure)
	'includes/schema/schema', // Schema & Fields, Listing Types, Form Integrations: storage, submission engine, routes
	'admin/pages/listings',
	'includes/core/caps',
	'includes/schema/csv', // listing CSV import and export through the schema
	'admin/components', // the shared screen components: header, buttons, pills, states, field rows, list toolbar (class prefix directoryweb-)
	'admin/menu', // the screens, their addresses and the menu
	'admin/tab-nav',
	'admin/header',
	'admin/screen', // which page a request draws
	'admin/pages/dashboard',
	'admin/pages/settings',
	'admin/pages/skills', // the Skills page: what DirectoryWeb does, and the same list as a SKILL.md file
	'admin/assets',
	'admin/setup-forms', // the Setup frame, its save and download handlers
	'admin/pages/types',
	'admin/pages/schema',
	'admin/pages/forms',
	'admin/pages/transfer', // Import / Export
	'includes/directory/place-intros',
	'admin/pages/place-intros',
	'includes/models/unverified',
	'includes/people/org-people',
	'public/listing-template',
	'public/listing-profile',
	'admin/listing-edit/profile', // the Organisation profile box (fallback when SCF is off)
	'admin/listing-edit/map-picker',
	'includes/core/bootstrap',
	'includes/blocks/fields',
	'includes/blocks/status',
	'includes/blocks/people',
	'includes/blocks/featured-in',
	'includes/blocks/listing-finder',
	'includes/blocks/collection-filter',
	'includes/deprecated', // old function names kept for callers outside the plugin
);
foreach ( $directoryweb_includes as $directoryweb_include ) {
	require_once DIRECTORYWEB_DIR . $directoryweb_include . '.php';
}
unset( $directoryweb_includes, $directoryweb_include );

if ( file_exists( DIRECTORYWEB_DIR . 'includes/plugin-info.php' ) ) { // the direct build only; the WordPress.org build has no such file.
	require_once DIRECTORYWEB_DIR . 'includes/plugin-info.php';
}

// Its own update check against the registry (the direct build only; the WordPress.org build leaves the file out).
if ( file_exists( DIRECTORYWEB_DIR . 'includes/registry-updates.php' ) ) {
	require_once DIRECTORYWEB_DIR . 'includes/registry-updates.php';
}

add_action( 'activate_directoryweb/directoryweb.php', 'directoryweb_activate' );
add_action( 'deactivate_directoryweb/directoryweb.php', 'directoryweb_deactivate' );

add_action( 'init', 'directoryweb_register_listing_type' );

/** The listing field groups: this plugin's acf-json/, read and saved here (the keys are the same as ever). */
const DIRECTORYWEB_SCF_GROUPS = array( 'group_directoryweb_listing', 'group_directoryweb_listing_address', 'group_directoryweb_listing_hours', 'group_directoryweb_listing_registrations', 'group_directoryweb_listing_about', 'group_directoryweb_listing_online', 'group_directoryweb_listing_photos', 'group_directoryweb_listing_claimed' );

add_filter(
	'acf/settings/load_json',
	function ( $paths ) {
		$paths[] = DIRECTORYWEB_DIR . 'acf-json';
		return $paths;
	}
);
foreach ( DIRECTORYWEB_SCF_GROUPS as $directoryweb_group ) {
	add_filter( 'acf/settings/save_json/key=' . $directoryweb_group, fn() => DIRECTORYWEB_DIR . 'acf-json' );
}
unset( $directoryweb_group );
add_filter( 'directoryweb_scf_groups', fn( $groups ) => array_merge( (array) $groups, DIRECTORYWEB_SCF_GROUPS ) );

require_once DIRECTORYWEB_DIR . 'admin/plugin-links.php'; // Plugins → DirectoryWeb → Settings

// More from Kits: one quiet page that lists the other Kits plugins. The WordPress.org build leaves this file out.
if ( file_exists( __DIR__ . '/includes/more-from-kits.php' ) ) {
	require_once __DIR__ . '/includes/more-from-kits.php';
}
