<?php
/**
 * The InsightWeb navigation bar and header: the bar holds exactly the current tab list (same keys, order, labels and
 * addresses), one aria-current on the open tab, the tab name as the page title on every tab, the connected count in the
 * header, and the version and last update in one quiet line at the bottom, not in the header.
 *
 * Usage: php plugins/insightweb/tests/header-nav-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
define( 'INSIGHTWEB_VERSION', '1.7.0' );
const INSIGHTWEB_SI_SLUG = 'insightweb';
$GLOBALS['TABS'] = array();
$GLOBALS['RUNS'] = array();
$GLOBALS['CONN'] = array();
function __( $s ) { return $s; }
function _n( $one, $many, $n ) { return 1 === $n ? $one : $many; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $s ) { return $s; }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_attr__( $s ) { return $s; }
function esc_url( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function admin_url( $p = '' ) { return 'https://site.test/wp-admin/' . $p; }
function add_query_arg( $args, $url ) { return $url . '?' . http_build_query( $args ); }
function wp_unslash( $s ) { return $s; }
function sanitize_key( $k ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $k ) ); }
function apply_filters( $tag, $value ) { return 'insightweb_si_tabs' === $tag ? $GLOBALS['TABS'] : $value; }
function wp_date( $format, $ts ) { return date( $format, $ts ); }
function insightweb_icon( $name, $args = array() ) { return '<svg class="insightweb-ico insightweb-ico--' . $name . '" aria-hidden="true"></svg>'; }
function insightweb_si_runs() { return $GLOBALS['RUNS']; }
function insightweb_conn_rows() { return $GLOBALS['CONN']; }

/** Copy one function's source out of a file, so the test runs the code that ships. */
function header_nav_load( string $file, array $names ): void {
	$src = file_get_contents( $file );
	foreach ( $names as $fn ) {
		if ( ! preg_match( '/\nfunction ' . $fn . '\(.*?\n}\n/s', $src, $m ) ) {
			throw new RuntimeException( "missing $fn in $file" );
		}
		eval( $m[0] );
	}
}
$root = dirname( __DIR__ );
header_nav_load( $root . '/includes/core/tabs.php', array( 'insightweb_tab_order' ) );
header_nav_load( $root . '/includes/more-from-kits.php', array( 'insightweb_more_last' ) );
header_nav_load( $root . '/admin/components.php', array( 'insightweb_label', 'insightweb_tab_icon', 'insightweb_head_connected' ) );
header_nav_load( $root . '/admin/tab-nav.php', array( 'insightweb_si_url', 'insightweb_si_extra_tabs', 'insightweb_si_tab_labels_native', 'insightweb_si_tab_labels', 'insightweb_si_tab_nav_html' ) );
header_nav_load( $root . '/admin/header.php', array( 'insightweb_si_header_html', 'insightweb_si_footer_html' ) );

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

// The tab list the screen shows: the same function the bar and the screen both call.
$GLOBALS['TABS'] = array( 'rising' => 'Rising', 'pages' => 'Pages', 'links' => 'Backlinks', 'more' => 'More from Kits' );
$labels = insightweb_si_tab_labels();
$keys   = array_keys( $labels );
t( 'overview' === $keys[0], 'the tab list starts with Overview' );
t( 'settings' === $keys[ count( $keys ) - 2 ] && 'more' === end( $keys ), 'Settings comes before More from Kits, which is last' );

// The bar holds the same items as the tab list.
$bar = insightweb_si_tab_nav_html( $labels, 'keywords' );
preg_match_all( '#<a class="insightweb-topnav__link[^"]*"[^>]*href="[^"]*tab=([a-z0-9_]+)"#', $bar, $m );
t( $keys === $m[1], 'the bar links, in order, are exactly the tab list (keys, order and addresses)' );
$bar_labels = array();
preg_match_all( '#<a class="insightweb-topnav__link[^"]*"[^>]*>(.*?)</a>#s', $bar, $lm );
foreach ( $lm[1] as $inner ) {
	$bar_labels[] = trim( preg_replace( '#<svg.*?</svg>#s', '', $inner ) );
}
t( array_values( array_map( 'esc_html', $labels ) ) === $bar_labels, 'the bar labels are the tab list labels' );

// One aria-current, on the open tab only.
t( 1 === substr_count( $bar, 'aria-current="page"' ), 'exactly one aria-current in the bar' );
t( 1 === preg_match( '#<a class="insightweb-topnav__link is-current"[^>]*href="[^"]*tab=keywords"[^>]*aria-current="page"#', $bar ), 'aria-current is on the open tab (keywords)' );

// The wordmark goes to Overview; the menu button is a real button wired to its list.
t( 1 === preg_match( '#<a class="insightweb-topnav__brand" href="[^"]*tab=overview"><span class="insightweb-topnav__insight">insight</span><span class="insightweb-topnav__web">web</span></a>#', $bar ), 'the wordmark links to Overview, "insight" then "web" in their own spans' );
t( 1 === preg_match( '#<button type="button" class="insightweb-topnav__toggle" aria-expanded="false" aria-controls="insightweb-topnav-menu"#', $bar ) && 1 === substr_count( $bar, 'id="insightweb-topnav-menu"' ), 'the menu button is closed by default and controls the list by id' );

// The title is the tab name, on every tab.
foreach ( $labels as $key => $label ) {
	$h = insightweb_si_header_html( $label );
	t( 1 === substr_count( $h, '<h1 class="insightweb-head__title">' . esc_html( $label ) . '</h1>' ), "page title on $key is its tab name" );
}

// Header: the connected count stays; version and last update are not in the header.
$GLOBALS['CONN'] = array( array( 'state' => 'connected' ), array( 'state' => 'error' ), array( 'state' => 'off' ) );
$GLOBALS['RUNS'] = array( array( 'ok' => 1766000000 ) );
$head = insightweb_si_header_html( 'Overview' );
t( false !== strpos( $head, '1 of 3 connected' ), 'the connected count stays in the header' );
t( false === strpos( $head, 'Updated' ) && false === strpos( $head, '1.7.0' ), 'the header has no version and no last update' );

// Footer: one quiet line with the version and the last update, at the bottom.
$foot = insightweb_si_footer_html();
t( false !== strpos( $foot, 'v1.7.0' ) && false !== strpos( $foot, 'Updated' ) && 1 === substr_count( $foot, '<p class="insightweb-foot">' ), 'the footer line has the version and the last update' );
t( false === strpos( $foot, '<h1' ) && false === strpos( $foot, 'insightweb-topnav' ), 'the footer is not a heading and not the bar' );
$GLOBALS['RUNS'] = array();
$foot = insightweb_si_footer_html();
t( false !== strpos( $foot, 'v1.7.0' ) && false === strpos( $foot, 'Updated' ), 'with no run yet the footer shows the version only' );

// Placement: the bar prints in the admin header (first under the WordPress admin bar, above the notices); the title follows,
// with WordPress's notice marker after it, so WordPress moves its notices under the title. Checked in the source files.
$root = dirname( __DIR__ );
$screen = (string) file_get_contents( $root . '/admin/screen.php' );
$css    = (string) file_get_contents( $root . '/../../tools/build/vanilla-css/extras/insightweb.admin.css' );
t( 1 === preg_match( "/add_action\\(\\s*'in_admin_header',\\s*'insightweb_screen_bar'/", $screen ), 'the bar is registered on the admin header hook' );
t( false === strpos( $bar, 'wp-header-end' ), 'the bar does not carry the notice marker' );
$frame = substr( $screen, (int) strpos( $screen, 'function insightweb_screen_frame' ) );
t( strpos( $frame, 'insightweb_si_header_html' ) < strpos( $frame, 'wp-header-end' ), 'the title comes before the notice marker inside .wrap' );
t( false !== strpos( $css, 'margin-left: -20px; margin-right: 0;' ) && false !== strpos( $css, 'margin-left: -10px; margin-right: 0;' ), 'the bar bleeds out of #wpcontent padding (20 px and 10 px left, 0 right)' );
t( 1 === preg_match( '/body\\.pw-ui \\.insightweb-topnav \\{[^}]*\\}/', $css, $m ) && false === strpos( $m[0], 'border-radius' ), 'the bar has no radius (a full-width band)' );

t( false !== strpos( $css, 'margin-top: 46px; }' ) && false !== strpos( $css, 'padding-top: 0; }' ), 'at 600 px and below the bar takes the admin bar offset and #wpbody gives up its padding' );

t( false !== strpos( $css, 'padding-left: 36px; }' ) && false !== strpos( $css, 'padding-left: 18px; }' ), 'the wordmark text starts where the page title starts: 36 px from 783 px up, 18 px at 782 px and below' );
t( false !== strpos( $css, '@media (max-width: 1430px) {' ) && false !== strpos( $css, '@media (max-width: 1306px) {' ), 'the tabs switch to the Menu button below 1431 px (menu open) and 1307 px (menu folded), where the row fits with 14 px to spare' );

$narrow = strpos( $css, '@media (max-width: 600px) {' );
t( false !== $narrow && false !== strpos( $css, 'margin-top: 46px; }', $narrow ) && false !== strpos( $css, '#wpcontent:has(> .insightweb-topnav) { display: flow-root; }', $narrow ), 'at 600 px and below the bar sits 46 px down, and its wrapper is a flow-root so that margin cannot move the wrapper and the absolute admin bar inside it (the bar is at the top, under the admin bar)' );

echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
