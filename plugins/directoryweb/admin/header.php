<?php
/**
 * The shared page top on every DirectoryWeb screen (moved from directoryweb-ui.php, 30 Nov 2026).
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The shared page top on every DirectoryWeb screen (H1 = plugin name, meta line, one row of icon tabs, the Setup sub-row).
add_action(
	'in_admin_header',
	function () {
		$screen = directoryweb_current_screen();
		if ( '' === $screen ) {
			return;
		}
		if ( 'more' === $screen && function_exists( 'directoryweb_more_allowed' ) && ! directoryweb_more_allowed() ) {
			return;
		}
		directoryweb_print_head( $screen );
	},
	5
);
