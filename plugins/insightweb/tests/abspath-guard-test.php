<?php
/**
 * Plugin Check: a PHP file that only holds functions must still refuse a direct request. Each file below, loaded with no ABSPATH,
 * stops before it declares anything; loaded with ABSPATH defined, it loads.
 *
 * Plain PHP: runs each file in its own php process.
 *
 * @package insightweb
 */

$files = array(
	'includes/db/ga4-keys.php',
	'includes/functions/rec-check.php',
	'includes/functions/redirects.php',
	'includes/functions/index-queue.php',
);

$fail  = 0;
$check = function ( $cond, $name ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};

foreach ( $files as $rel ) {
	$path = escapeshellarg( dirname( __DIR__ ) . '/' . $rel );
	$bare = (string) shell_exec( 'php -r ' . escapeshellarg( 'require $argv[1]; echo "LOADED";' ) . ' ' . $path . ' 2>&1' );
	$with = (string) shell_exec( 'php -r ' . escapeshellarg( 'define( "ABSPATH", "/" ); require $argv[1]; echo "LOADED";' ) . ' ' . $path . ' 2>&1' );
	$check( false === strpos( $bare, 'LOADED' ), $rel . ' stops when ABSPATH is not defined' );
	$check( false !== strpos( $with, 'LOADED' ), $rel . ' loads when ABSPATH is defined' );
}

if ( $fail ) {
	exit( 1 );
}
