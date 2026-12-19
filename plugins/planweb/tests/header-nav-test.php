<?php
/**
 * The PlanWeb navigation bar: the bar holds exactly the current tab list (same slugs, order, labels and addresses), one
 * aria-current on the open tab, the wordmark (plan + web) linking to the Dashboard, a Menu button for narrow screens, More from
 * Kits as the lighter item last; it prints in the admin header, and the old WordPress tab row is gone from the page frame.
 *
 * Usage: php plugins/planweb/tests/header-nav-test.php
 *
 * @package planweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
if ( 'cli' !== PHP_SAPI ) {
	exit;
}
define( 'ABSPATH', '/' );
define( 'PLANWEB_MENU', 'planweb' );
$GLOBALS['CAN'] = array( 'edit_planweb_entries' => true, 'manage_options' => true, 'install_plugins' => true );
function __( $s ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $s ) { return esc_html( $s ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_attr__( $s ) { return esc_attr( $s ); }
function esc_url( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function admin_url( $p = '' ) { return 'https://site.test/wp-admin/' . $p; }
function add_query_arg( $args, $url = null ) { return $args ? $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args ) : $url; }
function wp_unslash( $s ) { return $s; }
function sanitize_key( $k ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $k ) ); }
function current_user_can( $cap ) { return ! empty( $GLOBALS['CAN'][ $cap ] ); }
function wp_date( $f ) { return '2026-12'; }
function planweb_icon( $name, $args = array() ) { return '<svg class="planweb-ico planweb-ico--' . $name . '" aria-hidden="true"></svg>'; }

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
header_nav_load( $root . '/admin/menu.php', array( 'planweb_url' ) );
header_nav_load( $root . '/includes/more-from-kits.php', array( 'planweb_more_allowed', 'planweb_more_rel', 'planweb_more_tab' ) );
header_nav_load( $root . '/admin/components.php', array( 'planweb_label', 'planweb_tab_icon' ) );
header_nav_load( $root . '/admin/tab-nav.php', array( 'planweb_ui_wanted', 'planweb_ui_cap', 'planweb_ui_url', 'planweb_ui_tabs', 'planweb_ui_current', 'planweb_ui_nav_tree', 'planweb_ui_tab_nav_html' ) );

$fails = 0;
$count = 0;
function t( $ok, $name ) { global $fails, $count; ++$count; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

// The bar's items are the tab list, in its order: Dashboard, Entries, Skills, Settings, Calendar, More from Kits.
$tabs = planweb_ui_tabs( 'dashboard' );
$tree = planweb_ui_nav_tree( $tabs );
t( array( 'dashboard', 'entries', 'skills', 'settings', 'calendar', 'more' ) === array_column( $tree, 'key' ), 'the bar order is the tab list: Dashboard, Entries, Skills, Settings, Calendar, More from Kits' );
t( array_column( $tabs, 'label', 'slug' ) === array_column( $tree, 'label', 'key' ), 'the bar has the same labels as planweb_ui_tabs()' );
t( 0 === count( array_filter( $tree, fn( $i ) => isset( $i['children'] ) ) ), 'no drop-down is made: PlanWeb has no parent tabs' );

// The bar: one nav, one list, and each address exactly as today.
$bar = planweb_ui_tab_nav_html( $tree, 'dashboard' );
t( 1 === substr_count( $bar, '<nav ' ) && 1 === substr_count( $bar, 'id="planweb-topnav-menu"' ), 'one navigation landmark and one list' );
t( false !== strpos( $bar, '<nav class="planweb-topnav" aria-label="PlanWeb">' ), 'the landmark is named PlanWeb' );
foreach ( $tabs as $tb ) {
	t( false !== strpos( $bar, 'href="' . esc_url( $tb['url'] ) . '"' ), "the address of {$tb['slug']} is unchanged ({$tb['url']})" );
}
t( false !== strpos( $bar, 'href="https://site.test/wp-admin/admin.php?page=planweb"' ), 'the Dashboard keeps its address (page=planweb)' );
foreach ( array( 'entries', 'skills', 'settings' ) as $k ) {
	t( false !== strpos( $bar, 'href="' . esc_url( "https://site.test/wp-admin/admin.php?page=planweb&tab=$k" ) . '"' ), "$k keeps its address (page=planweb&tab=$k)" );
}
t( false !== strpos( $bar, 'href="' . esc_url( 'https://site.test/wp-admin/admin.php?page=planweb&m=2026-12' ) . '"' ), 'the Calendar keeps its address (page=planweb&m=<this month>)' );
t( false !== strpos( $bar, 'href="https://site.test/wp-admin/admin.php?page=planweb-more"' ), 'More from Kits keeps its address (page=planweb-more)' );
t( 0 === substr_count( $bar, 'href="#"' ) && 0 === substr_count( $bar, 'href=""' ), 'no link goes nowhere' );

// The wordmark: "plan" white, "web" grey, a link to the Dashboard (the first screen).
t( false !== strpos( $bar, '<a class="planweb-topnav__wordmark" href="' . esc_url( planweb_ui_url( 'dashboard' ) ) . '"><span class="planweb-topnav__plan">plan</span><span class="planweb-topnav__web">web</span></a>' ), 'the wordmark is the two spans (plan, web) and links to the Dashboard' );
t( false === strpos( $bar, 'planweb-brand' ), 'the wordmark does not reuse the channel logo names (planweb-brand, admin/sections/settings/logos.php)' );
t( 1 === preg_match( '#<button type="button" class="planweb-topnav__toggle" aria-expanded="false" aria-controls="planweb-topnav-menu">#', $bar ), 'the Menu button controls the list' );

// Each tab with its icon.
foreach ( array( 'dashboard' => 'dashboard', 'entries' => 'list', 'skills' => 'file-text', 'settings' => 'settings', 'calendar' => 'calendar', 'more' => 'sparkles' ) as $k => $ico ) {
	$url = array_column( $tree, 'url', 'key' )[ $k ];
	t( 1 === preg_match( '#href="' . preg_quote( esc_url( $url ), '#' ) . '"[^>]*><svg class="planweb-ico planweb-ico--' . $ico . '"#', $bar ), "the $k tab carries its icon ($ico)" );
}

// Current state: exactly one aria-current, on the open tab.
foreach ( array( 'dashboard', 'entries', 'skills', 'settings', 'calendar', 'more' ) as $k ) {
	$b = planweb_ui_tab_nav_html( planweb_ui_nav_tree( planweb_ui_tabs( $k ) ), $k );
	t( 1 === substr_count( $b, 'aria-current="page"' ) && 1 === preg_match( '#<a class="planweb-topnav__link is-current" href="[^"]*" aria-current="page"><svg class="planweb-ico planweb-ico--' . planweb_tab_icon( $k ) . '"#', $b ), "one aria-current, on $k, when $k is open" );
}
t( 0 === substr_count( planweb_ui_tab_nav_html( $tree, '' ), 'aria-current' ), 'no aria-current when no tab is open' );

// More from Kits is the lighter promotional item, last.
t( 1 === preg_match( '#<li class="planweb-topnav__promo"><a class="planweb-topnav__link[^"]*" href="[^"]*page=planweb-more"[^>]*>.*</a></li></ul></nav>$#', $bar ), 'More from Kits is the promotional item, last' );

// Who sees what: Settings only for manage_options, More only for install_plugins (the tab list decides; the bar follows it).
$GLOBALS['CAN'] = array( 'edit_planweb_entries' => true );
$b = planweb_ui_tab_nav_html( planweb_ui_nav_tree( planweb_ui_tabs( 'dashboard' ) ), 'dashboard' );
t( false === strpos( $b, 'tab=settings' ) && false === strpos( $b, 'page=planweb-more' ), 'without manage_options and install_plugins the bar has no Settings and no More from Kits' );
$GLOBALS['CAN'] = array( 'edit_planweb_entries' => true, 'manage_options' => true, 'install_plugins' => true );

// The open tab from the address.
$cur = function ( $get ) { $_GET = $get; $r = planweb_ui_current(); $_GET = array(); return $r; };
t( 'dashboard' === $cur( array( 'page' => 'planweb' ) ), 'page=planweb is the Dashboard' );
t( 'entries' === $cur( array( 'page' => 'planweb', 'tab' => 'entries' ) ) && 'skills' === $cur( array( 'page' => 'planweb', 'tab' => 'skills' ) ) && 'settings' === $cur( array( 'page' => 'planweb', 'tab' => 'settings' ) ), 'tab=entries, skills and settings from the address' );
t( 'calendar' === $cur( array( 'page' => 'planweb', 'm' => '2026-12' ) ) && 'calendar' === $cur( array( 'page' => 'planweb', 'edit' => '5' ) ) && 'calendar' === $cur( array( 'page' => 'planweb', 'done' => '1' ) ), 'a month, an edit form or a notice is the Calendar' );
t( 'dashboard' === $cur( array( 'page' => 'planweb', 'tab' => 'nonsense' ) ), 'an unknown tab is the Dashboard, as the screen shows' );
t( 'more' === $cur( array( 'page' => 'planweb-more' ) ), 'page=planweb-more is More from Kits' );
t( '' === $cur( array( 'page' => 'other' ) ) && '' === $cur( array() ), 'another page is no tab' );

// Placement and wiring, in the source files.
$nav   = (string) file_get_contents( $root . '/admin/tab-nav.php' );
$comp  = (string) file_get_contents( $root . '/admin/components.php' );
$css   = (string) file_get_contents( $root . '/../../tools/build/vanilla-css/extras/planweb.admin.css' );
$built = (string) file_get_contents( $root . '/assets/admin.css' );
$js    = (string) file_get_contents( $root . '/assets/js/planweb-nav.js' );
t( 1 === preg_match( "/add_action\\(\\s*'in_admin_header',\\s*'planweb_ui_bar'/", $nav ), 'the bar is registered on the admin header hook (under the admin bar, above the notices)' );
t( 1 === preg_match( "/'planweb-nav', plugins_url\\( 'assets\\/js\\/planweb-nav\\.js', PLANWEB_FILE \\), array\\(\\), PLANWEB_VERSION \\. '-ui6'/", $nav ) && false !== strpos( $nav, "'assets/admin.css', PLANWEB_FILE ), array(), PLANWEB_VERSION . '-ui6'" ), 'the bar\'s script and the stylesheet are enqueued with a new version string (-ui6)' );
$open = substr( $comp, (int) strpos( $comp, 'function planweb_page_open' ) );
$open = substr( $open, 0, (int) strpos( $open, "\n}\n" ) );
t( false === strpos( $open, 'nav-tab' ) && false === strpos( $open, 'planweb_ui_tabs' ) && false !== strpos( $open, 'wp-header-end' ), 'the page frame prints no WordPress tab row; the notice marker stays' );
t( false === strpos( $bar, 'wp-header-end' ), 'the bar does not carry the notice marker' );
t( false !== strpos( $built, '/* ---------- Navigation bar (the same bar as MailWeb\'s) ---------- */' ), 'assets/admin.css is regenerated from the extras file' );
$block = substr( $css, (int) strpos( $css, 'Navigation bar (the same bar as MailWeb' ) );
t( false === (bool) preg_match( '/#[0-9a-fA-F]{3,8}\b|rgba?\(/', $block ), 'the bar\'s rules use tokens only (no colour written out)' );
t( false === (bool) preg_match( '/(?<![\w-])\d+px/', preg_replace( array( '#/\*.*?\*/#s', '/@media \([^)]*\)/' ), '', $block ) ), 'the bar\'s rules write no px length (media queries aside)' );
t( 1 === preg_match( '/body\.pw-ui \.planweb-topnav \{[^}]*\}/', $block, $m ) && false === strpos( $m[0], 'border-radius' ) && false !== strpos( $m[0], 'background: var(--planweb-gray-900)' ), 'the bar is a dark full-width band with no radius' );
t( false !== strpos( $block, '.planweb-topnav__plan { color: var(--planweb-gray-0); }' ) && false !== strpos( $block, '.planweb-topnav__web { color: var(--planweb-gray-400); }' ), 'the wordmark: plan in gray-0 (white), web in gray-400 (grey)' );
t( false !== strpos( $block, '.planweb-topnav__promo .planweb-topnav__link { font-weight: var(--planweb-fw-regular); color: var(--planweb-gray-400); }' ), 'More from Kits is the lighter item' );
// The Menu breakpoint is PlanWeb's own, measured for its tab row (see the note above the rule).
t( 1 === preg_match( '/@media \(max-width: (\d+)px\) \{\n  body\.pw-ui \.planweb-topnav \{ flex-wrap: wrap; \}/', $block, $bp ) && '671' === $bp[1] && 1 === substr_count( $block, '@media (max-width: 671px) {' ) && false !== strpos( $block, 'measured' ), 'the Menu button takes over at 671 px and below (measured: PlanWeb\'s row needs 657 px there, 669 px from 783 px, where the plugin area is always wider)' );
t( false !== strpos( $block, '#wpcontent:has(> .planweb-topnav) { display: flow-root; }' ) && false !== strpos( $block, 'position: sticky; top: 0;' ), 'at 600 px and below the bar takes the admin bar offset and sticks to the top' );

// The Menu script: the button, Escape and a click outside.
t( false !== strpos( $js, "'Escape'" ) && false !== strpos( $js, 'aria-expanded' ) && false !== strpos( $js, 'btn.focus()' ) && false !== strpos( $js, '!bar.contains(e.target)' ), 'the Menu: aria-expanded, Escape returns focus, a click outside closes' );
t( false !== strpos( $css, '.planweb-topnav.is-js .planweb-topnav__list { display: none; }' ), 'with a script the narrow list is closed until the Menu opens it; without one the tabs wrap on the bar' );

echo $fails ? "\n$fails of $count failed\n" : "\nall $count ok\n";
exit( $fails ? 1 : 0 );
