<?php
/**
 * The Transport "Copy from" picker: its build output exists and uses WordPress's React handles, it loads only on the Transport
 * screen, and the server still prints the native <select> that works without a script. Usage:
 * php plugins/rankweb/tests/transport-island-test.php
 *
 * @package rankweb
 */

$root  = dirname( __DIR__ );
$fails = 0;
$ok    = 0;
function t( $cond, $name ) {
	global $fails, $ok;
	if ( $cond ) {
		++$ok;
		echo "ok   $name\n";
	} else {
		++$fails;
		echo "FAIL $name\n";
	}
}

$asset_file = $root . '/build/admin/transport-select.asset.php';
t( file_exists( $asset_file ), 'the built picker has its asset file (build/admin/transport-select.asset.php)' );
$asset = file_exists( $asset_file ) ? include $asset_file : array( 'dependencies' => array() );
t( in_array( 'react', $asset['dependencies'], true ) && in_array( 'react-dom', $asset['dependencies'], true ) && in_array( 'wp-element', $asset['dependencies'], true ), 'the picker uses WordPress react, react-dom and wp-element, not a bundled copy' );
t( file_exists( $root . '/build/admin/transport-select.js' ) && false === strpos( (string) file_get_contents( $root . '/build/admin/transport-select.js' ), '__SECRET_INTERNALS' ), 'the built file ships no second copy of React' );

$assets = (string) file_get_contents( $root . '/admin/assets.php' );
t( false !== strpos( $assets, "'rankweb-transport' === sanitize_key" ) && false !== strpos( $assets, "'rankweb-transport-select'" ), 'the picker is enqueued only on the Transport screen' );

$transport = (string) file_get_contents( $root . '/admin/pages/transport.php' );
t( false !== strpos( $transport, '<select id="rankweb-transport-source" name="source">' ), 'the server still prints the native source select (the no-script fallback)' );

t( false !== strpos( $transport, "selected( \$chosen_source, \$key, false )" ), 'the posted source stays selected after a run, with or without a script' );
echo "\n$ok ok, $fails failed\n";
exit( $fails ? 1 : 0 );
