<?php
/**
 * The admin copy: each help tip is one sentence (owner rule, 19 Dec 2026), and the admin code carries none of the dead-end
 * phrases a person cannot act on. Usage: php plugins/rankweb/tests/copy-test.php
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

// 1. The help tips of the tool screens: one sentence each. A sentence ends with one full stop, question or exclamation mark, at the end.
$screen = (string) file_get_contents( $root . '/admin/screen.php' );
foreach ( array( 'csv', 'transport', 'webp' ) as $key ) {
	preg_match( "/'$key'\s*=>\s*__\(\s*'((?:[^'\\\\]|\\\\.)*)'/", $screen, $m );
	$text = isset( $m[1] ) ? stripslashes( $m[1] ) : '';
	$ends = preg_match_all( '/[.!?](?=\s|$)/', $text );
	t( '' !== $text && 1 === $ends && 1 === preg_match( '/[.!?]$/', $text ), "the $key help tip is one sentence ($ends end marks)" );
}

// 2. Dead ends: no phrase that stops a person without a next step. Checked in the admin and the modules that print admin notices.
$dead = array( 'not available right now', 'Something went wrong', 'invalid input', 'An error has occurred', 'Error 403', 'Please try again later' );
$files = array_merge( glob( $root . '/admin/*.php' ) ?: array(), glob( $root . '/admin/*/*.php' ) ?: array(), glob( $root . '/admin/*/*/*.php' ) ?: array() );
foreach ( $dead as $phrase ) {
	$hit = array();
	foreach ( $files as $f ) {
		if ( false !== stripos( (string) file_get_contents( $f ), $phrase ) ) {
			$hit[] = basename( $f );
		}
	}
	t( array() === $hit, "no dead-end phrase \"$phrase\" in the admin code" . ( $hit ? ': ' . implode( ', ', $hit ) : '' ) );
}

echo "\n$ok ok, $fails failed\n";
exit( $fails ? 1 : 0 );
