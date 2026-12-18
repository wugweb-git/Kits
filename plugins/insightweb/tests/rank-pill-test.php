<?php
/**
 * Position tags (Batch B5, DECISIONS section 2): a search position is a figure, not a state, so all four bands use the one neutral tag and carry no band
 * icon. The band is still said in words: in the tag's title and in screen-reader text (colour was never the only sign, and now it is not a sign at all).
 *
 * Usage: php plugins/insightweb/tests/rank-pill-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test.
$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }
$root = dirname( __DIR__ );
if ( ! function_exists( '__' ) ) { function __( $s, $d = '' ) { return $s; } }
if ( ! function_exists( 'esc_html' ) ) { function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); } }
if ( ! function_exists( 'esc_attr' ) ) { function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); } }
if ( ! function_exists( 'number_format_i18n' ) ) { function number_format_i18n( $n, $d = 0 ) { return number_format( (float) $n, (int) $d ); } }
if ( ! function_exists( 'insightweb_icon' ) ) { function insightweb_icon( $n ) { return '<i class="ico-' . $n . '"></i>'; } }
if ( ! function_exists( 'insightweb_state_icon' ) ) { function insightweb_state_icon( $s ) { return 'state-' . $s; } }
$c = (string) file_get_contents( $root . '/admin/components.php' );
preg_match( '/^function insightweb_pill\(.*?^}/ms', $c, $a ); eval( $a[0] );
preg_match( '/^function insightweb_rank_pill\(.*?^}/ms', $c, $b ); eval( $b[0] );

$bands = array( array( 2.0, 'Top 3' ), array( 7.0, 'Page 1' ), array( 15.0, 'Page 2' ), array( 40.0, 'Beyond page 2' ) );
foreach ( $bands as $x ) {
	$h = insightweb_rank_pill( $x[0], '#', 0 );
	t( false !== strpos( $h, 'insightweb-status--neutral' ), $x[1] . ': the neutral tag' );
	t( false === strpos( $h, 'insightweb-status--success' ) && false === strpos( $h, 'insightweb-status--info' ) && false === strpos( $h, 'insightweb-status--warning' ), $x[1] . ': no success, info or warning tone' );
	t( false === strpos( $h, 'ico-' ), $x[1] . ': no band icon' );
	t( false !== strpos( $h, 'title="' . $x[1] . '"' ), $x[1] . ': the band is in the title' );
	t( false !== strpos( $h, '<span class="screen-reader-text"> ' . $x[1] . '</span>' ), $x[1] . ': the band is in screen-reader text' );
	t( false !== strpos( $h, '#' . number_format( $x[0], 0 ) ), $x[1] . ': the position number is printed' );
}
echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
