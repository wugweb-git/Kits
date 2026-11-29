<?php
/**
 * Plugin Name: Kits Core
 * Plugin URI:        https://wugweb-git.github.io/Kits/plugins/kits-core/
 * Description: Shared layer for Kits by Wugweb sites: form engine with spam guard (ALTCHA), share bar, consent-mode analytics, attribution and Kits admin.
 * Version: 1.5.5
 * Requires at least: 7.1
 * Requires PHP: 8.0
 * Author: Wugweb
 * Author URI: https://wugweb.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Update URI: https://wugweb-git.github.io/Kits/plugins/kits-core/
 * Text Domain: kits-core
 * Domain Path: /languages
 *
 * @package kits-core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

defined( 'KITS_CORE_VERSION' ) || define( 'KITS_CORE_VERSION', '1.5.5' ); // keep equal to the Version header above
// A site plugin may load Kits Core itself; never load twice.
if ( defined( 'KITS_CORE_LOADED' ) ) {
	return;
}
define( 'KITS_CORE_LOADED', '1.2.0' );
define( 'KITS_CORE_DIR', __DIR__ . '/' );

// When a site plugin loads Kits Core, WordPress does not know Kits Core's folder. If that folder is a symlink in
// the plugins directory, __DIR__ is the link's target, and plugins_url() (block.json assets, scripts) would build
// an address from the target's absolute path. Map the target back to the plugins directory, as WordPress does for
// active plugins; if Kits Core is active itself, this sets the same mapping again. Without a kits-core folder or
// link in the plugins directory, its files have no public address and nothing here changes.
if ( defined( 'WP_PLUGIN_DIR' ) && function_exists( 'wp_register_plugin_realpath' ) ) {
	$kits_core_link = WP_PLUGIN_DIR . '/' . basename( __DIR__ ) . '/kits-core.php';
	if ( file_exists( $kits_core_link ) && realpath( $kits_core_link ) === __FILE__ ) {
		wp_register_plugin_realpath( $kits_core_link );
	}
	unset( $kits_core_link );
}

require_once KITS_CORE_DIR . 'includes/admin-native.php'; // the Kits menu, Design system and Theme Options on WordPress's own markup.
require_once KITS_CORE_DIR . 'includes/bindings.php'; // Block Bindings source kits/post-field; sites register keys on kits_post_fields.
require_once KITS_CORE_DIR . 'includes/blocks.php';
require_once KITS_CORE_DIR . 'includes/demo.php';
require_once KITS_CORE_DIR . 'includes/system-screen.php';
require_once KITS_CORE_DIR . 'includes/landmarks.php';
require_once KITS_CORE_DIR . 'includes/sections.php';
require_once KITS_CORE_DIR . 'includes/preview.php';
// The sourcing lists, source rows, publisher icons and the favicon run are SourceWeb's, and the keyword table is
// InsightWeb's.
if ( file_exists( KITS_CORE_DIR . 'includes/theme-updates.php' ) ) { // direct build only, like the updater below.
	require_once KITS_CORE_DIR . 'includes/theme-updates.php';
}
// The updater for the direct build; the WordPress.org build leaves it out (WordPress.org updates the plugin itself).
if ( file_exists( KITS_CORE_DIR . 'includes/registry-updates.php' ) ) {
	require_once KITS_CORE_DIR . 'includes/registry-updates.php';
}
require_once KITS_CORE_DIR . 'includes/brand-customizer.php'; // Brand Customizer: tenant brand tokens UI (admin.php?page=kits-brand) and live CSS.
require_once KITS_CORE_DIR . 'includes/onboarding-wizard.php'; // 1-Click Theme Setup & Onboarding Wizard (Astra/Kadence benchmark).
require_once KITS_CORE_DIR . 'includes/blocks-dynamic.php';

register_activation_hook(
	__FILE__,
	function () {
		if ( function_exists( 'kits_brand_clear_theme_cache' ) ) {
			kits_brand_clear_theme_cache();
		}
	}
);

// Switched off: its scheduled jobs come off too (they are booked again on the next request after it is switched back on).
register_deactivation_hook(
	__FILE__,
	function () {
		if ( function_exists( 'kits_brand_clear_theme_cache' ) ) {
			kits_brand_clear_theme_cache();
		}
		wp_unschedule_hook( 'kits_spot_map_daily' ); // aw_fetch_favicons is SourceWeb's since 18 Nov 2026.
		do_action( 'kits_core_deactivated' ); // a site layer unschedules its own events here
	}
);
