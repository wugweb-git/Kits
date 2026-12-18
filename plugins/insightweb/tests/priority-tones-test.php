<?php
/**
 * Priority tags (Batch B4, DECISIONS section 2): P1, P2 and P3 are a rank, not a warning, so they are not amber or blue status tones. They use the
 * plugin's sequential scale (--insightweb-seq-5, -3, -1) through their own classes (insightweb-status--p1/p2/p3), each pair at 4.5:1 or better, and the
 * text stays "P1", "P2" or "P3" (the colour was never the only sign).
 *
 * Usage: php plugins/insightweb/tests/priority-tones-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test.
$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }
$root = dirname( __DIR__ );
$tbl  = (string) file_get_contents( $root . '/admin/tables/class-insightweb-keywords-table.php' );
$css  = (string) file_get_contents( dirname( $root, 2 ) . '/tools/build/vanilla-css/extras/insightweb.admin.css' );
$gen  = (string) file_get_contents( $root . '/assets/admin.css' );

preg_match( '/protected function column_priority.*?\n\t}\n/s', $tbl, $m );
$fn = $m[0] ?? '';
t( '' !== $fn, 'column_priority found' );
t( false === strpos( $fn, "'warning'" ) && false === strpos( $fn, "'info'" ) && false === strpos( $fn, "'neutral'" ), 'the priority tag uses no warning, info or neutral status tone' );
t( 1 === preg_match( "/'P1'\s*=>\s*'p1'.*'P2'\s*=>\s*'p2'.*'P3'\s*=>\s*'p3'/s", $fn ), 'P1, P2 and P3 map to the p1, p2 and p3 tones' );

// The pill helper renders the new tones and still falls back to neutral for an unknown one.
if ( ! function_exists( 'esc_html' ) ) { function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); } }
if ( ! function_exists( 'insightweb_icon' ) ) { function insightweb_icon( $n ) { return '<i class="i-' . $n . '"></i>'; } }
if ( ! function_exists( 'insightweb_state_icon' ) ) { function insightweb_state_icon( $s ) { return 'info'; } }
preg_match( '/^function insightweb_pill\(.*?^}/ms', (string) file_get_contents( $root . '/admin/components.php' ), $pm );
eval( $pm[0] );
foreach ( array( 'p1', 'p2', 'p3' ) as $tone ) {
	t( false !== strpos( insightweb_pill( $tone, strtoupper( $tone ), 'tag', 'sm' ), 'insightweb-status--' . $tone ), "the pill helper renders insightweb-status--$tone" );
}
t( false !== strpos( insightweb_pill( 'p9', 'X' ), 'insightweb-status--neutral' ), 'an unknown tone is still neutral' );

// The CSS: each band on the sequential scale, nothing new.
$want = array( 'p1' => array( 'seq-5', 'surface', 5 ), 'p2' => array( 'seq-3', 'text', 3 ), 'p3' => array( 'seq-1', 'text', 1 ) );
$val  = function ( $k ) use ( $gen ) { return preg_match( '/--insightweb-' . preg_quote( $k, '/' ) . ':\s*(#[0-9a-f]{3,6})/i', $gen, $x ) ? $x[1] : ''; };
$lum  = function ( $h ) { $h = ltrim( $h, '#' ); $h = 3 === strlen( $h ) ? $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2] : $h; $c = array_map( fn( $i ) => hexdec( substr( $h, $i, 2 ) ) / 255, array( 0, 2, 4 ) ); $c = array_map( fn( $v ) => $v <= 0.03928 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 ), $c ); return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2]; };
$cr   = function ( $a, $b ) use ( $lum ) { $x = $lum( $a ); $y = $lum( $b ); return ( max( $x, $y ) + 0.05 ) / ( min( $x, $y ) + 0.05 ); };
$fg   = array( 'surface' => $val( 'gray-0' ), 'text' => $val( 'gray-900' ) );
foreach ( $want as $tone => $w ) {
	$ok = 1 === preg_match( '/\.insightweb-status--' . $tone . '\s*\{[^}]*background:\s*var\(--insightweb-' . $w[0] . '\)[^}]*color:\s*var\(--insightweb-' . $w[1] . '\)/', $css );
	t( $ok, "the CSS puts $tone on --insightweb-" . $w[0] . ' with --insightweb-' . $w[1] . ' text' );
	$ratio = $cr( $fg[ $w[1] ], $val( $w[0] ) );
	t( $ratio >= 4.5, "$tone text contrast is at least 4.5:1 (" . round( $ratio, 2 ) . ')' );
}
// The generic status rule (colour text-muted) comes later in the file with the same weight, so each priority rule names both classes to win.
t( 3 === preg_match_all( '/\.insightweb-status\.insightweb-status--p[123]\s*\{/', $css ), 'each priority rule names .insightweb-status and its tone class, so it wins over the generic status colour' );
t( 1 === preg_match( '/\.insightweb-status--p1 \.insightweb-ico[^{]*\{[^}]*color:\s*inherit/', $css ) || 1 === preg_match( '/\.insightweb-status--p[123] \.insightweb-ico/', $css ), 'the tag icon takes the tag colour' );
t( 0 === preg_match( '/#[0-9a-fA-F]{3,8}\b/', implode( "\n", preg_grep( '/insightweb-status--p[123]/', explode( "\n", $css ) ) ) ), 'no new colour literal in the priority rules' );
echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
