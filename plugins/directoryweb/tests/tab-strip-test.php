<?php
/**
 * Guard: every DirectoryWeb screen prints the plugin's tab strip. The strip (more-from-kits.php) shows where the screen's parent
 * menu is DirectoryWeb's; every screen is registered under it except Claims, which sits under Directory (or Fluent Forms), so
 * claims-review.php presents it as a DirectoryWeb screen while the header hook runs (and puts the menu state back).
 * The same is checked on a live site by loading each screen and counting .nav-tab-wrapper.
 *
 * Usage: php plugins/directoryweb/tests/tab-strip-test.php
 */
$root   = dirname( __DIR__ );
$strip  = (string) file_get_contents( $root . '/admin/views/components.php' );
$claims = (string) file_get_contents( $root . '/admin/pages/claims.php' );
$ui     = (string) file_get_contents( $root . '/admin/menu.php' ) . file_get_contents( $root . '/admin/header.php' );
$intros = (string) file_get_contents( $root . '/includes/directory/place-intros.php' );
$fails  = 0; $count = 0;
function check( $ok, $label ) { global $fails, $count; ++$count; if ( ! $ok ) { ++$fails; echo "FAIL: $label\n"; } }

check( false !== strpos( $strip, 'function directoryweb_current_screen' ) && false !== strpos( $strip, 'DIRECTORYWEB_PAGE          =>' ), 'the header is keyed on the DirectoryWeb page slugs' );
check( (bool) preg_match( "/'in_admin_header',\\s*function \\(\\) \\{\\s*\\\$screen = directoryweb_current_screen\\(\\);.*?directoryweb_print_head\\( \\\$screen \\);.*?\\},\\s*5\\s*\\);/s", $ui ), 'one header is printed per DirectoryWeb screen at priority 5' );
// Every screen but Claims is a submenu of DIRECTORYWEB_PAGE.
foreach ( array( 'DIRECTORYWEB_PAGE, __( \'DirectoryWeb\'', 'DIRECTORYWEB_LISTINGS_PAGE', 'DIRECTORYWEB_SETTINGS_PAGE', "'directoryweb-types'", "'directoryweb-schema'", "'directoryweb-forms'", "'directoryweb-transfer'" ) as $needle ) {
	check( false !== strpos( $ui, $needle ), "registered under the DirectoryWeb menu: $needle" );
}
check( (bool) preg_match( '/add_submenu_page\(\s*DIRECTORYWEB_PAGE,\s*__\( \'Place intros\'/', $intros ), 'Place intros is under the DirectoryWeb menu' );
// Claims: lifted for the header hook and restored.
check( (bool) preg_match( "/'directoryweb-claims' !== \\\$plugin_page/", $claims ), 'Claims screen is recognised by its page slug' );
check( (bool) preg_match( '/\$parent_file\s*=\s*DIRECTORYWEB_PAGE;/', $claims ) && (bool) preg_match( '/\$submenu_file\s*=\s*DIRECTORYWEB_CLAIMS_LINK;/', $claims ), 'Claims is presented as a DirectoryWeb screen with the Claims tab current' );
check( (bool) preg_match( "/'in_admin_header',.*?\},\s*0\s*\);.*?'in_admin_header',.*?\},\s*99\s*\);/s", $claims ), 'lifted before the strip prints (priority 0), restored after it (99)' );
check( false !== strpos( $claims, 'list( $parent_file, $submenu_file ) = ' ), 'the menu state is restored' );

echo $fails ? "FAILED: $fails of $count\n" : "OK: $count checks\n";
exit( $fails ? 1 : 0 );
