<?php
/**
 * Semantic tokens in InsightWeb's own CSS (18 Dec 2026): the dark navigation bar reads its colours from --insightweb-nav-* tokens, defined once in
 * the extras file from the grey scale; no other rule there names a primitive grey (--insightweb-gray-*); the alert list uses --insightweb-text.
 *
 * Usage: php plugins/insightweb/tests/semantic-tokens-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test.
$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }
$root = dirname( __DIR__, 3 ) . '/tools/build/vanilla-css/extras/';
foreach ( array( 'insightweb.admin.css', 'insightweb.admin.layout.css' ) as $file ) {
	$css = (string) file_get_contents( $root . $file );
	$bad = array();
	foreach ( explode( "\n", $css ) as $n => $line ) {
		if ( false !== strpos( $line, 'var(--insightweb-gray-' ) && 1 !== preg_match( '/^\s*--insightweb-nav-[a-z-]+: var\(--insightweb-gray-\d+\);/', trim( $line ) . '' ) && 1 !== preg_match( '/--insightweb-nav-[a-z-]+: var\(--insightweb-gray-\d+\);/', $line ) ) {
			$bad[] = ( $n + 1 ) . ': ' . trim( substr( $line, 0, 90 ) );
		}
	}
	t( ! $bad, "$file names no primitive grey outside the nav token definitions" . ( $bad ? ' (' . implode( ' | ', array_slice( $bad, 0, 3 ) ) . ')' : '' ) );
}
$css = (string) file_get_contents( $root . 'insightweb.admin.css' );
foreach ( array( 'nav-bg', 'nav-text', 'nav-text-soft', 'nav-text-muted', 'nav-hover-bg', 'nav-border' ) as $tok ) {
	t( 1 === preg_match( '/--insightweb-' . $tok . ': var\(--insightweb-gray-\d+\);/', $css ), "--insightweb-$tok is defined from the grey scale" );
	t( substr_count( $css, 'var(--insightweb-' . $tok . ')' ) >= 1, "--insightweb-$tok is used" );
}
t( 1 === preg_match( '/\.insightweb-alert__list \{ color: var\(--insightweb-text\); \}/', $css ), 'the alert list takes the text token' );
echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
