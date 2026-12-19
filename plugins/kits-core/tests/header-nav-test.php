<?php
/**
 * The Kits Core navigation bar: the bar holds Kits Core's screens in menu order (same page slugs and addresses), each with its
 * icon, one aria-current on the open screen, the wordmark (kits + core) linking to the Design system, a Menu button for narrow
 * screens; it prints in the admin header on Kits Core's own screens only, and its stylesheet and script load there alone.
 *
 * Usage: php plugins/kits-core/tests/header-nav-test.php
 *
 * @package kits-core
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
if ( 'cli' !== PHP_SAPI ) {
	exit;
}
define( 'ABSPATH', '/' );
define( 'KITS_MENU', 'kits' );
define( 'KITS_CORE_DIR', dirname( __DIR__ ) . '/' );
define( 'KITS_CORE_VERSION', '9.9.9' );
$GLOBALS['CAN']     = array( 'manage_options' => true, 'unfiltered_html' => true );
$GLOBALS['HOOKS']   = array();
$GLOBALS['ENQUEUE'] = array();
function __( $s ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $s ) { return esc_html( $s ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_attr__( $s ) { return esc_attr( $s ); }
function esc_url( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function admin_url( $p = '' ) { return 'https://site.test/wp-admin/' . $p; }
function add_query_arg( $args, $url = null ) { return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args ); }
function wp_unslash( $s ) { return $s; }
function sanitize_key( $k ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $k ) ); }
function current_user_can( $cap ) { return ! empty( $GLOBALS['CAN'][ $cap ] ); }
function add_action( $hook, $fn, $prio = 10 ) { $GLOBALS['HOOKS'][ $hook ][] = $fn; }
function add_filter( $hook, $fn, $prio = 10 ) { $GLOBALS['HOOKS'][ $hook ][] = $fn; }
function plugins_url( $path, $file ) { return 'https://site.test/wp-content/plugins/kits-core/' . $path; }
function wp_enqueue_style( $h, $src, $deps, $ver ) { $GLOBALS['ENQUEUE'][ $h ] = array( $src, $ver ); }
function wp_enqueue_script( $h, $src, $deps, $ver, $args ) { $GLOBALS['ENQUEUE'][ $h ] = array( $src, $ver ); }

$root = dirname( __DIR__ );
require $root . '/includes/kits-core-icons.php';
require $root . '/includes/tab-nav.php';

$fails = 0;
$count = 0;
function t( $ok, $name ) { global $fails, $count; ++$count; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

// Without the screens' page functions loaded, there are no tabs (a screen that is not there gets none).
t( array() === kits_ui_tabs( 'kits' ), 'no tab for a screen whose page function is not loaded' );

// Kits Core's screens (admin-native.php, preview.php, brand-customizer.php, onboarding-wizard.php) and the theme's Scripts & Pixels,
// declared at run time (eval), so the checks before them see them missing.
eval( 'function kits_design_system_page() {} function kits_options_page() {} function kits_preview_page() {} function kits_brand_customizer_render_page() {} function kits_onboarding_page() {}' );
$tabs = kits_ui_tabs( 'kits' );
t( array( 'kits', 'kits-options', 'kits-preview', 'kits-brand', 'kits-onboarding' ) === array_column( $tabs, 'slug' ), 'without the theme, five tabs: no Scripts & Pixels' );
eval( 'function kits_scripts_page() {}' );

// The bar's items are the menu, in its order.
$order = array( 'kits', 'kits-options', 'kits-preview', 'kits-brand', 'kits-onboarding', 'kits-scripts' );
$tabs  = kits_ui_tabs( 'kits' );
$tree  = kits_ui_nav_tree( $tabs );
t( $order === array_column( $tree, 'key' ), 'the bar order is the Kits menu: Design system, Theme Options, Preview access, Brand Customizer, Setup Wizard, Scripts & Pixels' );
t( array( 'Design system', 'Theme Options', 'Preview access', 'Brand Customizer', 'Setup Wizard', 'Scripts & Pixels' ) === array_column( $tree, 'label' ), 'the labels are the menu labels' );
t( count( $tree ) <= 6 && 0 === count( array_filter( $tree, fn( $i ) => isset( $i['children'] ) ) ), 'six tabs at most, so no drop-down' );

// Menu order in the source: the priorities the screens register at.
$native = (string) file_get_contents( $root . '/includes/admin-native.php' );
$p_ds   = strpos( $native, "'manage_options', KITS_MENU, 'kits_design_system_page' );" );
$p_to   = strpos( $native, "'kits-options'" );
$p_pa   = strpos( $native, "'kits-preview'" );
t( false !== $p_ds && $p_ds < $p_to && $p_to < $p_pa, 'admin-native.php registers Design system, Theme Options, Preview access in that order' );
t( 1 === preg_match( "/\n\t8 \/\/ before the screens/", $native ) && false !== strpos( (string) file_get_contents( $root . '/includes/brand-customizer.php' ), "\n\t15\n);" ) && false !== strpos( (string) file_get_contents( $root . '/includes/onboarding-wizard.php' ), "add_action( 'admin_menu', 'kits_onboarding_menu', 20 );" ), 'then Brand Customizer (15) and Setup Wizard (20); Scripts & Pixels registers at 25 in the theme' );

// The bar: one nav, one list, and each address exactly as today.
$bar = kits_ui_tab_nav_html( $tree, 'kits' );
t( 1 === substr_count( $bar, '<nav ' ) && 1 === substr_count( $bar, 'id="kits-topnav-menu"' ), 'one navigation landmark and one list' );
t( false !== strpos( $bar, '<nav class="kits-topnav" aria-label="Kits Core">' ), 'the landmark is named Kits Core' );
foreach ( $order as $slug ) {
	t( false !== strpos( $bar, 'href="https://site.test/wp-admin/admin.php?page=' . $slug . '"' ), "$slug keeps its address (admin.php?page=$slug)" );
}
t( 0 === substr_count( $bar, 'href="#"' ) && 0 === substr_count( $bar, 'href=""' ), 'no link goes nowhere' );

// The wordmark: "kits" white, "core" grey, a link to the Design system.
t( false !== strpos( $bar, '<a class="kits-topnav__wordmark" href="https://site.test/wp-admin/admin.php?page=kits"><span class="kits-topnav__kits">kits</span><span class="kits-topnav__core">core</span></a>' ), 'the wordmark is the two spans (kits, core) and links to the Design system' );
t( 1 === preg_match( '#<button type="button" class="kits-topnav__toggle" aria-expanded="false" aria-controls="kits-topnav-menu"><svg class="kits-ico kits-ico--list"#', $bar ), 'the Menu button controls the list' );

// Each tab with its icon.
foreach ( array( 'kits' => 'dashboard', 'kits-options' => 'settings', 'kits-preview' => 'view', 'kits-brand' => 'pen-line', 'kits-onboarding' => 'checklist', 'kits-scripts' => 'file-text' ) as $k => $ico ) {
	t( 1 === preg_match( '#href="https://site\.test/wp-admin/admin\.php\?page=' . preg_quote( $k, '#' ) . '"[^>]*><svg class="kits-ico kits-ico--' . $ico . '"#', $bar ), "the $k tab carries its icon ($ico)" );
}
t( false === strpos( $bar, 'kits-ico--dot' ), 'every icon name is in the icon set (none falls back to a dot)' );

// Current state: exactly one aria-current, on the open screen.
foreach ( $order as $k ) {
	$b = kits_ui_tab_nav_html( kits_ui_nav_tree( kits_ui_tabs( $k ) ), $k );
	t( 1 === substr_count( $b, 'aria-current="page"' ) && 1 === preg_match( '#<a class="kits-topnav__link is-current" href="https://site\.test/wp-admin/admin\.php\?page=' . preg_quote( $k, '#' ) . '" aria-current="page">#', $b ), "one aria-current, on $k, when $k is open" );
}
t( 0 === substr_count( kits_ui_tab_nav_html( $tree, '' ), 'aria-current' ), 'no aria-current when no tab is open' );

// Who sees what.
$GLOBALS['CAN'] = array( 'manage_options' => true );
t( ! in_array( 'kits-scripts', array_column( kits_ui_tabs( 'kits' ), 'slug' ), true ) && 5 === count( kits_ui_tabs( 'kits' ) ), 'without unfiltered_html there is no Scripts & Pixels tab' );
$GLOBALS['CAN'] = array();
t( array() === kits_ui_tabs( 'kits' ), 'without manage_options there are no tabs' );
$_GET = array( 'page' => 'kits' );
ob_start();
kits_ui_bar();
t( '' === ob_get_clean(), 'without manage_options the bar does not print' );
$GLOBALS['CAN'] = array( 'manage_options' => true, 'unfiltered_html' => true );

// The open screen from the address, and the bar only on Kits Core's own screens.
$cur = function ( $get ) { $_GET = $get; $r = kits_ui_current(); $_GET = array(); return $r; };
foreach ( $order as $k ) {
	t( $k === $cur( array( 'page' => $k ) ), "page=$k is the $k tab" );
}
t( '' === $cur( array( 'page' => 'kits-other' ) ) && '' === $cur( array( 'page' => 'mailweb' ) ) && '' === $cur( array() ), 'another page is no tab' );
$_GET = array( 'page' => 'kits-options' );
ob_start();
kits_ui_bar();
$printed = ob_get_clean();
t( 1 === substr_count( $printed, '<nav class="kits-topnav"' ) && 1 === substr_count( $printed, 'aria-current="page"' ) && false !== strpos( $printed, 'page=kits-options" aria-current="page"' ), 'on Theme Options the bar prints once, Theme Options current' );
$_GET = array( 'page' => 'other' );
ob_start();
kits_ui_bar();
t( '' === ob_get_clean(), 'on another screen the bar does not print' );

// Hooks: the bar in the admin header, the body class and the assets on Kits Core's screens only, with versioned handles.
t( in_array( 'kits_ui_bar', $GLOBALS['HOOKS']['in_admin_header'] ?? array(), true ), 'the bar is on the admin header hook (under the admin bar, above the notices)' );
$body = $GLOBALS['HOOKS']['admin_body_class'][0];
$enq  = $GLOBALS['HOOKS']['admin_enqueue_scripts'][0];
$_GET = array( 'page' => 'kits-brand' );
t( 'x kits-ui' === $body( 'x' ), 'Kits Core\'s screens get the kits-ui body class' );
$enq();
t( array( 'https://site.test/wp-content/plugins/kits-core/assets/admin.css', '9.9.9-ui1' ) === ( $GLOBALS['ENQUEUE']['kits-core-admin-ui'] ?? null ) && array( 'https://site.test/wp-content/plugins/kits-core/assets/js/kits-nav.js', '9.9.9-ui1' ) === ( $GLOBALS['ENQUEUE']['kits-core-nav'] ?? null ), 'the stylesheet and the nav script load with versioned handles (-ui1)' );
$GLOBALS['ENQUEUE'] = array();
$_GET               = array( 'page' => 'mailweb' );
$enq();
t( 'x' === $body( 'x' ) && array() === $GLOBALS['ENQUEUE'], 'on another screen: no body class, no stylesheet, no script' );
$_GET = array();

// Wiring in the source files.
$main  = (string) file_get_contents( $root . '/kits-core.php' );
$css   = (string) file_get_contents( $root . '/../../tools/build/vanilla-css/extras/kits-core.admin.css' );
$built = (string) file_get_contents( $root . '/assets/admin.css' );
$js    = (string) file_get_contents( $root . '/assets/js/kits-nav.js' );
$gen   = (string) file_get_contents( $root . '/../../tools/build/gen-vanilla-css.py' );
t( false !== strpos( $main, "'includes/tab-nav.php'" ) && false !== strpos( $main, "'includes/kits-core-icons.php'" ), 'kits-core.php loads the bar and the icon helper' );
t( false !== strpos( $native, 'per the owner\'s 19 Dec 2026 decision' ) && false === strpos( $native, 'No shell, no' ), 'admin-native.php\'s header records the 19 Dec 2026 decision' );
t( false !== strpos( $gen, '"kits-core": {' ) && false !== strpos( $gen, '"tokens_only": True' ), 'kits-core is in the CSS generator, token block only' );
t( false !== strpos( $built, '/* ---------- Navigation bar (the same bar as MailWeb\'s) ---------- */' ), 'assets/admin.css is regenerated from the extras file' );
$rules = (string) preg_replace( '#/\*.*?\*/#s', '', $built );
t( false === strpos( $rules, 'pw-ui' ) && false === strpos( $rules, '.wrap' ) && false === strpos( $rules, '.form-table' ) && false === strpos( $rules, '.button' ) && false === strpos( $rules, '.notice' ),'the stylesheet restyles none of WordPress\'s own markup (.wrap, form tables, buttons)' );
t( false === (bool) preg_match( '/#[0-9a-fA-F]{3,8}\b|rgba?\(/', $css ), 'the bar\'s rules use tokens only (no colour written out)' );
t( false === (bool) preg_match( '/(?<![\w-])\d+px/', preg_replace( array( '#/\*.*?\*/#s', '/@media \([^)]*\)/' ), '', $css ) ), 'the bar\'s rules write no px length (media queries aside)' );
t( 1 === preg_match( '/body\.kits-ui \.kits-topnav \{[^}]*\}/', $css, $m ) && false === strpos( $m[0], 'border-radius' ) && false !== strpos( $m[0], 'background: var(--kits-gray-900)' ), 'the bar is a dark full-width band with no radius' );
t( false !== strpos( $css, '.kits-topnav__kits { color: var(--kits-gray-0); }' ) && false !== strpos( $css, '.kits-topnav__core { color: var(--kits-gray-400); }' ), 'the wordmark: kits in gray-0 (white), core in gray-400 (grey)' );
t( 1 === substr_count( $css, '@media (max-width: 1072px) {' ) && false !== strpos( $css, 'measured' ), 'the Menu button takes over at 1072 px and below (measured: the row needs 898 px, 913 px with 15 px to spare, beside the 160 px menu)' );
t( false !== strpos( $css, '#wpcontent:has(> .kits-topnav) { display: flow-root; }' ) && false !== strpos( $css, 'position: sticky; top: 0;' ), 'at 600 px and below the bar takes the admin bar offset and sticks to the top' );

// The Menu script: the button, Escape and a click outside.
t( false !== strpos( $js, "'Escape'" ) && false !== strpos( $js, 'aria-expanded' ) && false !== strpos( $js, 'btn.focus()' ) && false !== strpos( $js, '!bar.contains(e.target)' ), 'the Menu: aria-expanded, Escape returns focus, a click outside closes' );
t( false !== strpos( $css, '.kits-topnav.is-js .kits-topnav__list { display: none; }' ), 'with a script the narrow list is closed until the Menu opens it; without one the tabs wrap on the bar' );

echo $fails ? "\n$fails of $count failed\n" : "\nall $count ok\n";
exit( $fails ? 1 : 0 );
