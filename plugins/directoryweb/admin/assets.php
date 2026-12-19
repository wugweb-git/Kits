<?php
/**
 * DirectoryWeb's admin stylesheet and script, on its own screens only (moved from directoryweb-ui.php, 30 Nov 2026).
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** DirectoryWeb's own screens: the shared admin layout loads on them alone. */
function directoryweb_is_own_screen(): bool {
	return '' !== directoryweb_current_screen();
}
add_filter(
	'admin_body_class',
	function ( $classes ) {
		return directoryweb_is_own_screen() ? $classes . ' pw-ui' : $classes;
	}
);
add_action(
	'admin_enqueue_scripts',
	function () {
		if ( directoryweb_is_own_screen() ) {
			wp_enqueue_style( 'directoryweb-admin-ui', plugins_url( 'assets/admin/admin.css', DIRECTORYWEB_FILE ), array(), DIRECTORYWEB_VERSION . '-ui4' ); // -ui4: the navigation bar's rules (no version change).
			wp_enqueue_script( 'directoryweb-ui', plugins_url( 'assets/shared/ui.js', DIRECTORYWEB_FILE ), array(), DIRECTORYWEB_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
			wp_enqueue_script( 'directoryweb-nav', plugins_url( 'assets/admin/directoryweb-nav.js', DIRECTORYWEB_FILE ), array(), DIRECTORYWEB_VERSION . '-ui4', array( 'in_footer' => true, 'strategy' => 'defer' ) );
		}
	}
);

// The list of listings is WordPress's own screen: under the shared page top its title is a second-level heading, so the page has one H1.
add_action(
	'load-edit.php',
	function () {
		if ( 'listings' !== directoryweb_current_screen() ) {
			return;
		}
		ob_start(
			static function ( $html ) {
				return (string) preg_replace( '#<h1 class="wp-heading-inline">(.*?)</h1>#s', '<h2 class="wp-heading-inline">$1</h2>', (string) $html, 1 );
			}
		);
	}
);
