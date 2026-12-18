<?php
/**
 * Plugin Check: a PHP file that only holds functions must still refuse a direct request. Each file below, loaded with no ABSPATH,
 * stops before it declares anything; loaded with ABSPATH defined, it loads.
 *
 * Every shipped PHP file (all of them except tests/ and vendor/) must also open with the guard, before any other code: its first
 * statement is the ABSPATH (or, for uninstall.php, WP_UNINSTALL_PLUGIN) check that exits.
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

/*
 * Every shipped file: the first code after the opening tag (comments and docblocks skipped) is a guard. Accepted forms are
 * if ( ! defined( 'ABSPATH' ) ) { exit; } and defined( 'ABSPATH' ) || exit; (openai.php), and the same with WP_UNINSTALL_PLUGIN.
 */
$root    = dirname( __DIR__ );
$missing = array();
$scanned = 0;
$iter    = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
foreach ( $iter as $file ) {
	$path = $file->getPathname();
	$rel  = substr( $path, strlen( $root ) + 1 );
	if ( '.php' !== substr( $rel, -4 ) || 0 === strpos( $rel, 'tests/' ) || 0 === strpos( $rel, 'vendor/' ) ) {
		continue;
	}
	++$scanned;
	$sig = array();
	foreach ( token_get_all( (string) file_get_contents( $path ) ) as $tok ) {
		if ( is_array( $tok ) && in_array( $tok[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG ), true ) ) {
			continue;
		}
		$sig[] = $tok;
	}
	$first = isset( $sig[0] ) ? $sig[0] : null;
	$guard = false;
	if ( is_array( $first ) && ( T_IF === $first[0] || ( T_STRING === $first[0] && 'defined' === $first[1] ) ) ) {
		$head = '';
		foreach ( array_slice( $sig, 0, 24 ) as $tok ) {
			$head .= is_array( $tok ) ? $tok[1] : $tok;
		}
		$guard = ( false !== strpos( $head, "'ABSPATH'" ) || false !== strpos( $head, "'WP_UNINSTALL_PLUGIN'" ) )
			&& ( false !== strpos( $head, 'exit' ) || false !== strpos( $head, 'die' ) );
	}
	if ( ! $guard ) {
		$missing[] = $rel;
	}
}
sort( $missing );
$check( $scanned > 100, 'the scan reads the shipped files (' . $scanned . ' PHP files)' );
$check( array() === $missing, 'every shipped PHP file opens with the ABSPATH guard' . ( $missing ? ': missing in ' . implode( ', ', $missing ) : '' ) );

if ( $fail ) {
	exit( 1 );
}
