<?php
/**
 * Guard: SourceWeb depends on no other plugin. No file of the plugin (code, tests, docs) calls a function of InsightWeb
 * (its function names), reads its constants or its tables, or guards a call with function_exists() on such a name.
 * The names are built here so this file does not carry them.
 *
 * Usage: php plugins/sourceweb/tests/no-other-plugin-test.php
 *
 * @package sourceweb
 */

$root   = dirname( __DIR__ );
$names  = array( 'insight' . 'web_', 'INSIGHT' . 'WEB_', '{prefix}insight' . 'web', 'insight' . 'web_si_' );
$failed = 0;
$total  = 0;
$it     = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $file ) {
	$path = str_replace( '\\', '/', (string) $file );
	if ( ! preg_match( '/\.(php|md|txt|json|css|js)$/', $path ) || false !== strpos( $path, '/node_modules/' ) || false !== strpos( $path, '/languages/' ) || false !== strpos( $path, '/vendor/' ) ) {
		continue;
	}
	++$total;
	$code = (string) file_get_contents( $path );
	foreach ( $names as $n ) {
		if ( false !== strpos( $code, $n ) ) {
			++$failed;
			echo 'FAIL ' . substr( $path, strlen( $root ) + 1 ) . ' names ' . $n . "\n";
		}
	}
}
echo $total . ' files checked, ' . $failed . " failed\n";
exit( $failed ? 1 : 0 );
