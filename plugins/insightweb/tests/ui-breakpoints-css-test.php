<?php
/**
 * One documented set of breakpoints (UI programme, branch T3, 19 Dec 2026).
 *
 * CSS cannot read a token inside a media query, so the widths are a short list written once, in the comment block that opens the extras
 * file ("Breakpoints"). Every min-width and max-width in either InsightWeb extras file must be one of them, and the comment must name
 * each. A boundary is written as a pair: max-width N and min-width N+1 are the same edge, so 1100 and 1101 count as one breakpoint.
 *
 * Usage: php plugins/insightweb/tests/ui-breakpoints-css-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test.
$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

$root  = dirname( __DIR__, 3 ) . '/tools/build/vanilla-css/extras/';
$files = array( 'insightweb.admin.css', 'insightweb.admin.layout.css' );
// edge (the first width of the wide side) => what it is for
$edges = array(
	420  => 'phones in portrait',
	600  => 'WordPress admin: the small screen step of core',
	783  => 'WordPress admin: the menu folds into the bar (core uses 782 and 783)',
	1031 => 'navigation bar, WordPress menu folded: the bar shows its groups',
	1101 => 'two columns: tiles in threes, the Recommendations inspector beside the list',
	1155 => 'navigation bar, WordPress menu open: the bar shows its groups',
	1175 => 'navigation icons return, menu folded',
	1299 => 'navigation icons return, menu open',
	1440 => 'wide tables keep a column on one line',
);
$allowed = array();
foreach ( array_keys( $edges ) as $e ) { $allowed[] = $e; $allowed[] = $e - 1; }

$css_all = '';
$seen    = array();
foreach ( $files as $file ) {
	$css = (string) file_get_contents( $root . $file );
	$css_all .= $css;
	foreach ( explode( "\n", $css ) as $n => $line ) {
		if ( preg_match_all( '/@media[^{]*/', $line, $m ) ) {
			foreach ( $m[0] as $q ) {
				if ( preg_match_all( '/(?:min|max)-width:\s*(\d+)px/', $q, $w ) ) {
					foreach ( $w[1] as $px ) { $seen[ (int) $px ][] = $file . ':' . ( $n + 1 ); }
				}
			}
		}
	}
}
$bad = array();
foreach ( $seen as $px => $where ) { if ( ! in_array( $px, $allowed, true ) ) { $bad[] = $px . ' (' . $where[0] . ')'; } }
t( ! $bad, 'every media query width is a documented edge or its pair' . ( $bad ? ': ' . implode( ', ', $bad ) : '' ) );
$head = (string) substr( (string) file_get_contents( $root . 'insightweb.admin.css' ), 0, 4000 );
$undoc = array();
foreach ( $edges as $e => $why ) { if ( false === strpos( $head, (string) $e ) ) { $undoc[] = $e; } }
t( 1 === preg_match( '/Breakpoints/', $head ) && ! $undoc, 'the opening comment of the extras file lists every breakpoint' . ( $undoc ? ' (missing: ' . implode( ', ', $undoc ) . ')' : '' ) );
t( count( $edges ) <= 9, 'nine breakpoints or fewer (' . count( $edges ) . ')' );
echo $fails ? "\n$fails FAILED\n" : "\nAll passed\n";
exit( $fails ? 1 : 0 );
