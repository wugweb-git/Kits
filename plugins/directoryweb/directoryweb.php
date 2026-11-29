<?php
/**
 * DirectoryWeb
 *
 * @package           directoryweb
 * @author            Wugweb
 * @copyright         2026 Wugweb
 * @license           GPL-2.0-or-later
 *
 * @wordpress-plugin
 * Plugin Name:       DirectoryWeb
 * Plugin URI:        https://wugweb-git.github.io/Kits/plugins/directoryweb/
 * Description:       The Directory in WordPress: listings with their places and types, a map and Near me, claims from the organisations, Claimed and Verified marks.
 * Version:           1.5.4
 * Requires at least: 7.1
 * Requires PHP:      8.0
 * Author:            Wugweb
 * Author URI:        https://wugweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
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

require_once __DIR__ . '/includes/standalone-fallback.php';
require_once __DIR__ . '/includes/directoryweb-icons.php'; // DirectoryWeb's own icon set and brand marks (generated).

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
define( 'DIRECTORYWEB_VERSION', '1.5.4' );
define( 'DIRECTORYWEB_FILE', __FILE__ );
define( 'DIRECTORYWEB_DIR', plugin_dir_path( __FILE__ ) );
define( 'DIRECTORYWEB_URL', plugin_dir_url( __FILE__ ) );

// Kept in this order, so hooks added at the same priority keep their order.
$directoryweb_includes = array(
	'labels', // neutral wording, filterable (directoryweb_labels)
	'listing-meta', // the listing's meta, phones, hours and never-publish list (from Core's meta.php, 18 Nov 2026)
	'listing-terms', // a listing's types and services, and tel: links (from Core's tags.php and bindings.php, 18 Nov 2026)
	'data-sources', // where a listing's details come from (from Core, 18 Nov 2026)
	'directoryweb-help-tab',
	'places',
	'places-admin',
	'directory',
	'geocode',
	'directory-map',
	'claims',
	'claim-page',
	'claim-evidence', // DirectoryWeb's own private store for claim logos, photos and proof
	'claims-review',
	'claim-native', // standalone claim path: state machine, form, REST (no Fluent Forms)
	'claim-native-mail', // notification emails for native claims (wp_mail; MailWeb can take over per message)
	'claim-crm', // claim events for a CRM: an action for any listener, and FluentCRM contacts and tags when it is active
	'directoryweb-shape',
	'directoryweb-dashboard',
	'directoryweb-widget',
	'directoryweb-rest',
	'schema/schema-model', // canonical listing fields and listing types (pure)
	'schema/integrations-model', // form provider adapter contract and field mapping (pure)
	'schema/csv-model', // listing CSV format (pure)
	'schema/schema', // Schema & Fields, Listing Types, Form Integrations: storage, submission engine, routes
	'directoryweb-listings',
	'directoryweb-caps',
	'schema/csv', // listing CSV import and export through the schema
	'directoryweb-components', // the shared screen components: header, buttons, pills, states, field rows, list toolbar (class prefix directoryweb-)
	'directoryweb-ui',
	'standalone-screens', // plain admin screens for Listing Types, Schema, Forms, Import / Export and Claims
	'place-intros',
	'unverified',
	'org-people',
	'listing-template',
	'listing-profile',
	'map-picker',
	'plugin-info',
	'bootstrap',
	'directoryweb-fields',
	'directoryweb-status',
	'directoryweb-people',
	'directoryweb-featured-in',
	'directoryweb-listing-finder',
	'directoryweb-collection-filter',
);
foreach ( $directoryweb_includes as $directoryweb_include ) {
	require_once DIRECTORYWEB_DIR . 'includes/' . $directoryweb_include . '.php';
}
unset( $directoryweb_includes, $directoryweb_include );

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

/** Plugins → DirectoryWeb → Settings. */
add_filter(
	'plugin_action_links_directoryweb/directoryweb.php',
	function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=directoryweb-settings' ) ) . '">' . esc_html__( 'Settings', 'directoryweb' ) . '</a>' );
		return $links;
	}
);

// More from Kits: one quiet page that lists the other Kits plugins. The WordPress.org build leaves this file out.
if ( file_exists( __DIR__ . '/includes/more-from-kits.php' ) ) {
	require_once __DIR__ . '/includes/more-from-kits.php';
}
