<?php
/**
 * Batch A of the design audit (18 Dec 2026), looks only:
 * (a) Settings, Connections: only the first Install / Activate / Connect button on the page is primary; the repeats are secondary.
 * (b) Settings section pills at phone width are one scrollable row, not three wrapped lines, and the open one is scrolled into view.
 * (c) Settings, Import: the preview table's width is a class on a token, not a style attribute with a literal.
 *
 * Usage: php plugins/insightweb/tests/batch-a-looks-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
define( 'INSIGHTWEB_DIR', dirname( __DIR__ ) . '/' );
function __( $s ) { return $s; }
function esc_html__( $s ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s ); }
function esc_attr__( $s ) { return $s; }
function esc_url( $s ) { return $s; }
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function apply_filters( $t, $v ) { return $v; }
function add_action() {}
function add_filter() {}
function insightweb_icon( $n ) { return '<svg></svg>'; }
require INSIGHTWEB_DIR . 'admin/components.php';

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }
$css  = (string) file_get_contents( dirname( INSIGHTWEB_DIR, 2 ) . '/tools/build/vanilla-css/extras/insightweb.admin.css' );
$conn = (string) file_get_contents( INSIGHTWEB_DIR . 'admin/sections/settings/connections.php' );
$imp  = (string) file_get_contents( INSIGHTWEB_DIR . 'admin/sections/settings/import.php' );
$js   = (string) file_get_contents( INSIGHTWEB_DIR . 'assets/admin/insightweb-screen.js' );

// (a) One primary action on the Connections page.
$taken = false;
$v     = array();
for ( $i = 0; $i < 6; $i++ ) { $v[] = function_exists( 'insightweb_first_primary' ) ? insightweb_first_primary( $taken ) : '?'; }
t( array( 'primary', '', '', '', '', '' ) === $v, 'the first action button on the page is primary and the next five are secondary' );
t( false === strpos( $conn, "'variant' => 'primary', 'size' => 'sm' ) ) . '</form>';" ) && 0 === preg_match( "#in_array\( \\\$b\['kind'\], array\( 'install', 'activate' \), true \) \? 'download' : 'external-link', array\( 'href' => \\\$b\['href'\], 'variant' => 'primary'#", $conn ), 'the row buttons (Connect, Install, Activate) no longer carry a fixed primary variant' );
t( 2 === substr_count( $conn, 'insightweb_first_primary( $primary_taken )' ), 'both the Connect button and the Install / Activate button take their variant from the one-per-page rule' );

// (b) The Settings pills: one scrollable row at phone width, the open pill scrolled into view.
t( 1 === preg_match( '#@media \(max-width: 600px\) \{[^}]*body\.pw-ui \.insightweb-subtabs \{ flex-wrap: nowrap; overflow-x: auto;#s', $css ), 'at 600 px and below the Settings pills are one row that scrolls sideways' );
t( 1 === preg_match( '#body\.pw-ui \.insightweb-subtabs > \.insightweb-pill \{ flex: 0 0 auto; white-space: nowrap; \}#', $css ), 'a pill keeps its size and does not wrap its words' );
t( false !== strpos( $js, 'insightweb-subtabs' ) && 1 === preg_match( '#insightweb-subtabs.*?scrollLeft#s', $js ), 'the script scrolls the open pill into view' );

// (c) The Import preview table.
t( false === strpos( $imp, 'style="max-width:640px"' ) && false === strpos( $imp, 'style="' ), 'import.php has no style attribute' );
t( false !== strpos( $imp, '<table class="widefat striped insightweb-sample-table">' ), 'the preview table has a class instead' );
t( 1 === preg_match( '#body\.pw-ui \.insightweb-sample-table \{ max-width: var\(--insightweb-w-prose\); \}#', $css ), 'the class sets its width from the prose-width token' );

echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
