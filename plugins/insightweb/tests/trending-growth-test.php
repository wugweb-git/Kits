<?php
/**
 * Trending growth cell (Batch B2c, owner ruling in DECISIONS.md 3b): growth of zero or less prints the one dash the plugin keeps, with screen-reader text
 * "no rise"; no growth figure stored prints Not yet; a rise prints x and the figure. The date and action cells use words too.
 *
 * Usage: php plugins/insightweb/tests/trending-growth-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test.
$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }
$dir = dirname( __DIR__ );
$src = (string) file_get_contents( $dir . '/admin/tables/class-insightweb-rising-table.php' );
foreach ( array( 'esc_html', 'number_format_i18n', '__' ) as $f ) {}
if ( ! function_exists( '__' ) ) { function __( $s, $d = '' ) { return $s; } }
if ( ! function_exists( 'esc_html' ) ) { function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); } }
if ( ! function_exists( 'esc_html__' ) ) { function esc_html__( $s, $d = '' ) { return htmlspecialchars( $s, ENT_QUOTES ); } }
if ( ! function_exists( 'number_format_i18n' ) ) { function number_format_i18n( $n, $d = 0 ) { return number_format( $n, $d, '.', ',' ); } }
$comp = (string) file_get_contents( $dir . '/includes/core/missing.php' );
preg_match( '/^function insightweb_missing\(.*?^}/ms', $comp, $mm );
eval( $mm[0] );
t( 1 === preg_match( '/protected function column_growth\(.*?^\t}/ms', $src, $m ), 'column_growth is found' );
if ( ! empty( $m[0] ) ) {
	$code = preg_replace( '/^\s*protected function column_growth\(/', 'function growth_cell(', $m[0] );
	eval( $code );
	$cell = function ( $g ) { return growth_cell( (object) array( 'growth' => $g ) ); };
	t( '–<span class="screen-reader-text">no rise</span>' === $cell( 0.0 ), 'growth 0 prints the dash with "no rise"' );
	t( '–<span class="screen-reader-text">no rise</span>' === $cell( -1.5 ), 'growth below 0 prints the dash with "no rise"' );
	t( 'Not yet' === $cell( null ), 'no growth figure prints Not yet' );
	t( '×2.6' === $cell( 2.6 ), 'a rise prints ×2.6' );
}
t( 1 !== preg_match( '/[\'"][–—][\'"]/u', preg_replace( '#/\*.*?\*/#s', '', $src ) ), 'no other bare dash in the Trending table' );
t( false !== strpos( $src, "insightweb_missing( 'not_applicable' )" ), 'a row with no action prints Not applicable' );
echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
