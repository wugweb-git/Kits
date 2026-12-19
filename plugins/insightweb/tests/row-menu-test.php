<?php
/**
 * insightweb_row_menu() runs with no PHP warning or notice and prints no row toggle (19 Dec 2026: commit a4fd8b05 removed the
 * $toggle assignment and left ". $toggle" on the return, so every Keywords row, Sourcing keywords row and Check list row
 * raised "Undefined variable $toggle").
 *
 * Usage: php plugins/insightweb/tests/row-menu-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
const INSIGHTWEB_SI_SLUG = 'insightweb';
function __( $s ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $s ) { return $s; }
function esc_attr__( $s ) { return $s; }
function esc_url( $s ) { return $s; }
function apply_filters( $t, $v ) { return $v; }
function add_filter() {}
function add_action() {}
function insightweb_icon( $n ) { return '<svg class="insightweb-ico"></svg>'; }
require dirname( __DIR__ ) . '/admin/components.php';

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

set_error_handler( function ( $no, $str, $file, $line ) {
	throw new ErrorException( $str, 0, $no, $file, $line );
} );
$out = '';
$err = '';
try {
	$out = insightweb_row_menu( array( 'edit' => '<a href="#">Edit</a>', 'gone' => '' ) );
} catch ( ErrorException $e ) {
	$err = $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ')';
}
restore_error_handler();
t( '' === $err, 'insightweb_row_menu() raises no warning or notice' . ( $err ? ': ' . $err : '' ) );
t( 1 === substr_count( $out, '<details class="insightweb-rowmenu">' ) && false !== strpos( $out, 'insightweb-rowmenu__item--edit' ) && false === strpos( $out, 'insightweb-rowmenu__item--gone' ), 'one menu, with the action given and not the empty one' );
t( '</details>' === substr( $out, -10 ) && false === strpos( $out, 'toggle-row' ), 'the markup ends at the menu: no row toggle' );
t( '' === insightweb_row_menu( array() ), 'no actions, no menu' );
echo $fails ? "row-menu: FAIL={$fails}\n" : "row-menu: all ok\n";
exit( $fails ? 1 : 0 );
