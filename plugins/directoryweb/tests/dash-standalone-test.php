<?php
/**
 * DirectoryWeb's dashboard box draws its own cards: with no Kits Core function defined the box still prints cards (not a
 * plain list), no kits_dash_* call is left in the plugin, the cards are the shared components (directoryweb-cards, directoryweb-kpi,
 * directoryweb-state, directoryweb-btn), and the widget id has no directoryweb_ prefix (it is dashboard_directoryweb).
 *
 * Usage: php plugins/directoryweb/tests/dash-standalone-test.php
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) && 'cli' === PHP_SAPI ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.EscapeOutput, Universal.Files.SeparateFunctionsFromOO, Squiz.Commenting, WordPress.WP.AlternativeFunctions -- a command-line test with WordPress stubs.
$GLOBALS['dw_actions'] = array();
$GLOBALS['dw_widgets'] = array();
$GLOBALS['dw_stats']   = array(
	'listings' => array( 'status' => array( 'publish' => 12, 'pending' => 3 ) ),
	'claims'   => array( 'pending' => 2 ),
	'badges'   => array( 'recheck' => 0 ),
);
function add_action( $tag, $fn ) {
	$GLOBALS['dw_actions'][ $tag ][] = $fn;
}
function add_filter() {}
function wp_add_dashboard_widget( $id, $name, $cb ) {
	$GLOBALS['dw_widgets'][ $id ]       = $cb;
	$GLOBALS['dw_widget_titles'][ $id ] = $name;
}
function current_user_can() {
	return true;
}
function get_transient() {
	return $GLOBALS['dw_stats'];
}
function admin_url( $p = '' ) {
	return 'https://example.test/wp-admin/' . $p;
}
function directoryweb_post_type() {
	return 'dw_listing';
}
function directoryweb_ui_url( $s ) {
	return 'https://example.test/wp-admin/admin.php?page=directoryweb&screen=' . $s;
}
function directoryweb_stats_request() {}
function __( $t ) {
	return $t;
}
function esc_html__( $t ) {
	return $t;
}
function esc_html( $t ) {
	return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' );
}
function esc_attr( $t ) {
	return esc_html( $t );
}
function esc_url( $t ) {
	return (string) $t;
}
function number_format_i18n( $n ) {
	return number_format( (float) $n );
}
define( 'DIRECTORYWEB_STATS', 'directoryweb_stats' );
define( 'DIRECTORYWEB_CAP', 'manage_options' );

$fails = 0;
$chk   = function ( $ok, $msg ) use ( &$fails ) {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $msg . "\n";
	if ( ! $ok ) {
		++$fails;
	}
};

$chk( ! function_exists( 'kits_dash_cards' ) && ! function_exists( 'kits_dash_bars' ), 'Kits Core functions are undefined in this run' );
require dirname( __DIR__ ) . '/includes/directoryweb-widget.php';
foreach ( $GLOBALS['dw_actions']['wp_dashboard_setup'] as $fn ) {
	$fn();
}
$chk( array( 'dashboard_directoryweb' ) === array_keys( $GLOBALS['dw_widgets'] ), 'one widget, id dashboard_directoryweb (no directoryweb_ prefix)' );
$chk( 'DirectoryWeb' === $GLOBALS['dw_widget_titles']['dashboard_directoryweb'], 'the widget is titled by the plugin name' );
ob_start();
( $GLOBALS['dw_widgets']['dashboard_directoryweb'] )();
$html = ob_get_clean();
$chk( false !== strpos( $html, 'class="directoryweb-cards"' ) && 3 === substr_count( $html, 'class="directoryweb-kpi"' ), 'non-zero state: three cards (Published, Waiting, Claims), not a plain list' );
$chk( false === strpos( $html, 'Need a re-check' ) && false === strpos( $html, '>0</strong>' ), 'non-zero state: the zero figure (re-check) has no card' );
$chk( 4 === substr_count( $html, 'class="directoryweb-btn directoryweb-btn--sm"' ) && false !== strpos( $html, 'screen=claims' ), 'non-zero state: each card has one button (Open DirectoryWeb is the fourth); claims opens the claims screen' );
$chk( false !== strpos( $html, '>12</strong>' ) && false !== strpos( $html, 'Needs attention' ), 'numbers are plain text; a tone says it in words' );
$chk( 4 === substr_count( $html, '<a ' ) && 4 === substr_count( $html, '<a class="directoryweb-btn ' ) && false !== strpos( $html, 'Open DirectoryWeb' ), 'only buttons (3 card buttons and Open DirectoryWeb), no link on a number or text' );
$chk( false === strpos( directoryweb_dash_css(), 'underline' ) && false !== strpos( directoryweb_dash_css(), 'tabular-nums' ) && false === strpos( directoryweb_dash_css(), '#6b6b6b' ) && 0 === preg_match( '/#[0-9a-f]{3,8}\b|\d(px|rem|em)\b/i', directoryweb_dash_css() ), 'CSS: no underline, tabular numbers, no fixed greys, no raw colour or size (tokens only)' );
$chk( false === strpos( $html, '<ul><li>' ), 'no plain-list fallback' );
$chk( function_exists( 'directoryweb_dash_bars' ) && false !== strpos( directoryweb_dash_bars( array( 'a' => 1, 'b' => 5 ), 'L', true ), '<svg' ), 'the bar renderer draws an svg' );
$chk( false !== strpos( directoryweb_dash_css(), '#dashboard_directoryweb .directoryweb-kpi{' ) && false !== strpos( directoryweb_dash_css(), '#dashboard_directoryweb{' ), 'own CSS for the cards and the box' );

// Only claims waiting: one card, the others have none.
$GLOBALS['dw_stats'] = array( 'listings' => array( 'status' => array( 'publish' => 0, 'pending' => 0 ) ), 'claims' => array( 'pending' => 1 ), 'badges' => array( 'recheck' => 0 ) );
ob_start();
( $GLOBALS['dw_widgets']['dashboard_directoryweb'] )();
$one = ob_get_clean();
$chk( 1 === substr_count( $one, 'class="directoryweb-kpi"' ) && false !== strpos( $one, 'Claims waiting' ) && false === strpos( $one, 'Published' ) && false === strpos( $one, 'Waiting for review' ), 'only claims waiting: just that card' );

// Everything zero (or nothing stored): one short line, one button, no cards.
foreach ( array(
	'all zero'     => array( 'listings' => array( 'status' => array( 'publish' => 0, 'pending' => 0 ) ), 'claims' => array( 'pending' => 0 ), 'badges' => array( 'recheck' => 0 ) ),
	'empty counts' => array( 'listings' => array(), 'claims' => array(), 'badges' => array() ),
) as $name => $stats ) {
	$GLOBALS['dw_stats'] = $stats;
	ob_start();
	( $GLOBALS['dw_widgets']['dashboard_directoryweb'] )();
	$z = ob_get_clean();
	$chk( false !== strpos( $z, 'No listings yet' ) && false !== strpos( $z, 'directoryweb-state--empty' ) && 1 === substr_count( $z, '<a ' ) && false !== strpos( $z, 'Add a listing' ) && false !== strpos( $z, 'post-new.php?post_type=dw_listing' ), $name . ': one prompt and one Add a listing button' );
	$chk( false === strpos( $z, 'directoryweb-kpi' ) && false === strpos( $z, '>0<' ) && false === strpos( $z, 'Published' ) && false === strpos( $z, 'Claims waiting' ), $name . ': no figure cards, no zeros' );
}

// No Kits Core call and no directoryweb_ widget id anywhere in the plugin's PHP.
$bad = array();
$it  = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( dirname( __DIR__ ), FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $f ) {
	if ( 'php' !== $f->getExtension() || false !== strpos( $f->getPathname(), '/tests/' ) ) {
		continue;
	}
	$src = (string) file_get_contents( $f->getPathname() );
	if ( preg_match( '/kits_dash_|directoryweb-dash-|wp_add_dashboard_widget\(\s*[\'"]directoryweb_/', $src ) ) {
		$bad[] = $f->getPathname();
	}
}
$chk( ! $bad, 'no kits_dash_*, directoryweb-dash-* or directoryweb_ widget id in the plugin' . ( $bad ? ': ' . implode( ', ', $bad ) : '' ) );

echo $fails ? "FAILED ($fails)\n" : "OK\n";
exit( $fails ? 1 : 0 );
