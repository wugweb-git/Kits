<?php
/**
 * Guard: the DirectoryWeb submenu follows the owner's recommended order and labels: Dashboard, Listings, Listing Types,
 * Schema & Fields, Form Integrations, Claims, Import / Export, Settings (any other item after them).
 *
 * Usage: php plugins/directoryweb/tests/menu-order-test.php
 *
 * @package directoryweb
 */

$src    = (string) file_get_contents( dirname( __DIR__ ) . '/includes/directoryweb-ui.php' );
$failed = 0;
$total  = 0;
$check  = function ( bool $ok, string $what ) use ( &$failed, &$total ) {
	++$total;
	if ( ! $ok ) {
		++$failed;
		echo 'FAIL ' . $what . "\n";
	}
};

// The sort order list.
$check( (bool) preg_match( "/\\\$order\s*=\s*array\(\s*DIRECTORYWEB_PAGE,\s*DIRECTORYWEB_LISTINGS_PAGE,\s*'directoryweb-types',\s*'directoryweb-schema',\s*'directoryweb-forms',\s*'directoryweb-claims',\s*DIRECTORYWEB_CLAIMS_LINK,\s*'directoryweb-transfer',\s*DIRECTORYWEB_SETTINGS_PAGE\s*\)/", $src ), 'sort order is Dashboard, Listings, Types, Schema, Forms, Claims, Transfer, Settings' );

// The labels, exactly the owner's words.
foreach ( array( 'Dashboard', 'Listings', 'Listing Types', 'Schema & Fields', 'Form Integrations', 'Import / Export', 'Settings' ) as $label ) {
	$check( false !== strpos( $src, "__( '" . $label . "', 'directoryweb' )" ), 'label present: ' . $label );
}
$claims = (string) file_get_contents( dirname( __DIR__ ) . '/includes/claims-review.php' );
$check( false !== strpos( $claims, "__( 'Claims', 'directoryweb' )" ), 'label present: Claims' );

// The sort runs after every item is added (priority above the claims menu's).
$check( (bool) preg_match( '/usort\(.*?\},\s*999\s*\)/s', $src ), 'the sort runs late (priority 999)' );

echo $total . ' checks, ' . $failed . " failed\n";
exit( $failed ? 1 : 0 );
