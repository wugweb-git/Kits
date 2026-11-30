<?php
/**
 * Guard: InsightWeb names no function, constant or table of the sourcing plugin, except the four filter names of the search
 * data handshake (includes/integrations/search-data-provider.php), which it only hooks by name.
 *
 * Older soft links are listed below by file. They are not part of the handshake and existed before it: each is a
 * function_exists() guarded read that does nothing when the other plugin is absent. The list may only shrink: a file that
 * no longer names the plugin must be taken off it (the test fails until it is), and no other file may start to.
 * The handshake file itself must name nothing but the filters.
 *
 * Usage: php plugins/insightweb/tests/no-sourceweb-reference-test.php
 *
 * @package insightweb
 */

$root    = dirname( __DIR__ );
$filters = array( 'sourceweb_search_providers', 'sourceweb_search_page_metrics', 'sourceweb_search_keyword_metrics', 'sourceweb_search_demand_terms' );
// File => why it still names the other plugin (older soft links; remove an entry when the code goes).
$older = array(
	'includes/core/caps.php'                => 'an extra capability name, read only when a site defines it',
	'admin/menu.php'                     => 'a comment about that capability',
	'includes/db/keyword-sync.php'       => 'the Sourcing role read from the Include list',
	'includes/functions/dry-run.php'         => 'the dry run reads the Include list',
	'includes/integrations/referrer-icons.php' => 'a publisher icon lookup',
);
$failed = 0;
$total  = 0;
$named  = array();
$it     = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $file ) {
	$path = str_replace( '\\', '/', (string) $file );
	if ( ! preg_match( '/\.(php|js|css|json)$/', $path ) || false !== strpos( $path, '/node_modules/' ) || false !== strpos( $path, '/languages/' ) || false !== strpos( $path, '/vendor/' ) ) {
		continue;
	}
	$rel = substr( $path, strlen( $root ) + 1 );
	if ( 'tests/no-sourceweb-reference-test.php' === $rel ) {
		continue; // this file spells the names it looks for
	}
	++$total;
	$code = (string) file_get_contents( $path );
	preg_match_all( '/(?:sourceweb_|SOURCEWEB_|wp_sourceweb|\{prefix\}sourceweb)[A-Za-z0-9_]*/', $code, $m );
	$bad = array_values( array_unique( array_diff( $m[0], $filters ) ) );
	if ( $bad ) {
		$named[ $rel ] = $bad;
	}
}
foreach ( $named as $rel => $bad ) {
	if ( ! isset( $older[ $rel ] ) ) {
		++$failed;
		echo 'FAIL ' . $rel . ' names ' . implode( ', ', $bad ) . "\n";
	}
}
foreach ( $older as $rel => $why ) {
	if ( ! isset( $named[ $rel ] ) ) {
		++$failed;
		echo 'FAIL ' . $rel . ' no longer names the other plugin: take it off the list in this test' . "\n";
	}
}
if ( isset( $named['includes/integrations/search-data-provider.php'] ) || ! is_file( $root . '/includes/integrations/search-data-provider.php' ) ) {
	++$failed;
	echo "FAIL the handshake file must exist and name only the four filters\n";
}
$hs = (string) file_get_contents( $root . '/includes/integrations/search-data-provider.php' );
foreach ( $filters as $f ) {
	if ( false === strpos( $hs, "'" . $f . "'" ) ) {
		++$failed;
		echo 'FAIL the handshake does not hook ' . $f . "\n";
	}
}
echo $total . ' files checked, ' . $failed . " failed\n";
exit( $failed ? 1 : 0 );
