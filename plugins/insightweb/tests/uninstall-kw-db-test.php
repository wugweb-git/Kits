<?php
/**
 * Uninstall with "Delete this plugin's data" on keeps the keyword option insightweb_kw_db with the keyword tables it
 * versions (the header of uninstall.php says both are never deleted). Every other insightweb option and transient goes,
 * and so do the InsightWeb tables except the two keyword tables. rankweb_seo_settings is never touched.
 *
 * Usage: php plugins/insightweb/tests/uninstall-kw-db-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
$root = dirname( __DIR__ );
define( 'ABSPATH', $root . '/' );
require_once __DIR__ . '/uninstall-standins.php';
require_once $root . '/includes/core/site-cleanup.php';

$failed = 0;
$check  = function ( bool $ok, string $what ) use ( &$failed ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$failed;
	}
};

$GLOBALS['iw_opts'][1] = array(
	'insightweb_kw_db'         => '2',
	'insightweb_db'            => array( 'x' => 1 ),
	'insightweb_numbers'       => array( 'n' => 1 ),
	'insightweb_delete_data'   => 1,
	'insightweb_keys'          => 'secret',
	'_transient_insightweb_dash' => 1,
	'rankweb_seo_settings'     => array( 'a' => 1 ),
);

insightweb_uninstall_site( static function () { return true; } ); // the backup is written; a stand-in stands for it.

$opts    = $GLOBALS['iw_opts'][1];
$dropped = $GLOBALS['iw_dropped'];

$check( array_key_exists( 'insightweb_kw_db', $opts ) && '2' === $opts['insightweb_kw_db'], 'insightweb_kw_db is kept with the keyword tables' );
foreach ( array( 'insightweb_db', 'insightweb_numbers', 'insightweb_delete_data', 'insightweb_keys', '_transient_insightweb_dash' ) as $name ) {
	$check( ! array_key_exists( $name, $opts ), $name . ' is deleted' );
}
$check( array_key_exists( 'rankweb_seo_settings', $opts ), 'rankweb_seo_settings is not touched' );
$check( in_array( '1:wp_insightweb_kw_pages', $dropped, true ), 'the report tables are dropped (kw_pages)' );
$check( ! in_array( '1:wp_insightweb_keywords', $dropped, true ), 'the keyword table wp_insightweb_keywords is kept' );
$check( ! in_array( '1:wp_insightweb_kw_map', $dropped, true ), 'the keyword table wp_insightweb_kw_map is kept' );

echo $failed ? "\n$failed failed\n" : "\nAll passed\n";
exit( $failed ? 1 : 0 );
