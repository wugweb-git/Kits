<?php
/**
 * One form for a missing value (Batch B1, design audit 18 Dec 2026, DECISIONS.md section 3b). insightweb_missing( $state ) prints words, not a glyph:
 * not_yet "Not yet", not_applicable "Not applicable", none "None", failed "Could not be read", and the one dash the plugin keeps, no_rise: a dash with
 * screen-reader text "no rise". Zero is a number and is not here.
 *
 * Usage: php plugins/insightweb/tests/missing-value-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test.
$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }
$src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/core/missing.php' );
t( 1 === preg_match( '/^function insightweb_missing\(/m', $src ), 'the helper insightweb_missing() exists (includes/core/missing.php)' );
if ( preg_match( '/^function insightweb_missing\(.*?^}/ms', $src, $m ) ) {
	if ( ! function_exists( '__' ) ) { function __( $s, $d = '' ) { return $s; } }
	if ( ! function_exists( 'esc_html__' ) ) { function esc_html__( $s, $d = '' ) { return htmlspecialchars( $s, ENT_QUOTES ); } }
	eval( $m[0] );
	t( 'Not yet' === insightweb_missing( 'not_yet' ), 'not_yet prints Not yet' );
	t( 'Not applicable' === insightweb_missing( 'not_applicable' ), 'not_applicable prints Not applicable' );
	t( 'None' === insightweb_missing( 'none' ), 'none prints None' );
	t( 'Could not be read' === insightweb_missing( 'failed' ), 'failed prints Could not be read' );
	t( '–<span class="screen-reader-text">no rise</span>' === insightweb_missing( 'no_rise' ), 'no_rise prints the dash with screen-reader text (the one dash kept)' );
	t( 'Not yet' === insightweb_missing( 'anything else' ), 'an unknown state falls back to Not yet, never to a glyph' );
	foreach ( array( 'not_yet', 'not_applicable', 'none', 'failed' ) as $s ) {
		t( 1 !== preg_match( '/[–—-]/u', insightweb_missing( $s ) ), "$s contains no dash" );
	}
}
echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
