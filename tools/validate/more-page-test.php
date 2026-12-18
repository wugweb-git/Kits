<?php
/**
 * The "More from Kits" tab of one plugin (the file tools/build/gen-more-page.py makes), run on its own with stand-ins for
 * WordPress. It checks, for the generated file and the plugin's own tab list:
 *   - no menu or submenu entry: the only registration is the hidden screen (no parent), none at all for InsightWeb;
 *   - the tab is present and the LAST one, once, with the label "More from Kits", and absent without the capability;
 *   - the screen lists the other six plugins and not itself, links an active plugin to its screen and the rest to the public page;
 *   - the file makes no request, installs nothing and has no tracking (no remote call, no download, no admin-post handler).
 *
 * Usage: php tools/validate/more-page-test.php <slug> <function prefix> <file relative to the plugin> [<tab function> <source file>]
 * tools/validate/more-page-test.sh runs it for every plugin; each plugin's tests/more-from-kits-test.php runs it for itself.
 */
// phpcs:disable -- a command-line test runner with WordPress stubs.
list( , $slug, $p, $rel ) = $argv + array( '', '', '', '' );
$tabs_fn  = $argv[4] ?? '';
$tabs_src = $argv[5] ?? '';
define( 'ABSPATH', __DIR__ . '/' );
$GLOBALS['hooks']   = array();
$GLOBALS['menus']   = array();
$GLOBALS['plugins'] = array();
$GLOBALS['active']  = array();
$GLOBALS['can']     = true;
function add_action( $n, $cb, $pri = 10, $args = 1 ) { $GLOBALS['hooks'][ $n ][] = $cb; }
function add_filter( $n, $cb, $pri = 10, $args = 1 ) { $GLOBALS['hooks'][ $n ][] = $cb; }
function add_submenu_page( $parent, $title, $menu, $cap, $slug, $cb = '' ) { $GLOBALS['menus'][] = array( 'submenu', $parent, $slug ); }
function add_menu_page() { $GLOBALS['menus'][] = array( 'menu' ); }
function __( $s ) { return $s; }
function esc_html__( $s ) { return htmlspecialchars( $s ); }
function esc_attr__( $s ) { return htmlspecialchars( $s ); }
function esc_html( $s ) { return htmlspecialchars( $s ); }
function esc_attr( $s ) { return htmlspecialchars( $s ); }
function esc_url( $s ) { return htmlspecialchars( $s ); }
function admin_url( $s = '' ) { return 'http://example.test/wp-admin/' . $s; }
function current_user_can( $c ) { return $GLOBALS['can'] && ( $GLOBALS['can_cap'][ $c ] ?? true ); }
function get_plugins() { return $GLOBALS['plugins']; }
function is_plugin_active( $f ) { return in_array( $f, $GLOBALS['active'], true ); }
function wp_nonce_field( $a ) { echo '<input type="hidden" name="_wpnonce" value="nonce-' . $a . '">'; }
function check_admin_referer( $a ) { $GLOBALS['checked'] = $a; return true; }
function activate_plugin( $f ) { $GLOBALS['activated'][] = $f; return null; }
function is_wp_error( $x ) { return false; }
function sanitize_text_field( $s ) { return (string) $s; }
function wp_admin_notice( $m, $a = array() ) { echo '<div class="notice notice-' . ( $a['type'] ?? '' ) . '">' . $m . '</div>'; }
function wp_register_style() {}
function wp_enqueue_style() {}
function wp_add_inline_style() {}
function wp_die( $m ) { throw new Exception( 'die' ); }
function wp_safe_redirect( $u ) { $GLOBALS['redirect'] = $u; throw new Exception( 'redirect' ); } // the code exits after it
function sanitize_key( $k ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $k ) ); }
function wp_unslash( $v ) { return $v; }
function add_query_arg( $a, $b = '', $c = '' ) { return is_array( $a ) ? $b . '?' . http_build_query( $a ) : $c . ( false === strpos( $c, '?' ) ? '?' : '&' ) . $a . '=' . $b; }

$root = dirname( __DIR__, 2 );
$fail = 0;
$ok   = function ( $n, $c ) use ( &$fail, $slug ) { if ( ! $c ) { $fail++; echo "FAIL: $slug: $n\n"; } };

// The plugin's own tab list, when the test names one: its function and the file it is in.
if ( '' !== $tabs_fn ) {
	if ( function_exists( 'more_test_stubs' ) ) {
		more_test_stubs();
	}
	$src = file_get_contents( "$root/plugins/$slug/$tabs_src" );
	$ok( "$tabs_fn is in $tabs_src", (bool) preg_match( '/^function ' . preg_quote( $tabs_fn, '/' ) . '\(.*?^}\n/ms', $src, $m ) );
	eval( $m[0] );
}
// The plugin's own shared components, as small stand-ins (the real ones are in its includes/*-components.php).
eval( strtr( '
function @P@_h( $l, $t, $i = "" ) { return "<h$l>" . htmlspecialchars( $t ) . "</h$l>"; }
function @P@_pill( $s, $t, $i = "", $z = "" ) { return "<span class=\"pill pill-$s\">" . htmlspecialchars( $t ) . "</span>"; }
function @P@_brand_chip( $s, $n = "" ) { return "<span class=\"chip\">" . htmlspecialchars( $n ) . "</span>"; }
function @P@_btn( $label, $icon, $a = array() ) {
	$attr = ( isset( $a["aria_label"] ) ? " aria-label=\"" . htmlspecialchars( $a["aria_label"] ) . "\"" : "" ) . ( $a["attrs"] ?? "" );
	return isset( $a["href"] ) ? "<a class=\"btn\" href=\"" . htmlspecialchars( $a["href"] ) . "\"$attr>" . htmlspecialchars( $label ) . "</a>" : "<button type=\"" . ( $a["type"] ?? "button" ) . "\"$attr>" . htmlspecialchars( $label ) . "</button>";
}', array( '@P@' => $p ) ) );
$file = "$root/plugins/$slug/$rel";
$code = file_get_contents( $file );
require $file;
$f = fn( $name ) => $p . '_more_' . $name;
// No menu entry: nothing but the hidden screen (no parent), and for a tab-only plugin nothing at all.
foreach ( $GLOBALS['hooks']['admin_menu'] ?? array() as $cb ) {
	$cb();
}
$tab_only = ! function_exists( $f( 'page' ) );
$ok( 'no top-level menu', ! array_filter( $GLOBALS['menus'], fn( $m ) => 'menu' === $m[0] ) );
$ok( 'no submenu entry under any menu (only the hidden screen, parent empty)', ! array_filter( $GLOBALS['menus'], fn( $m ) => '' !== $m[1] ) );
$hidden = array_filter( $GLOBALS['menus'], fn( $m ) => '' === $m[1] && "$slug-more" === $m[2] );
$ok( $tab_only ? 'tab-only plugin registers no screen' : 'the hidden screen is registered once', $tab_only ? ! $GLOBALS['menus'] : 1 === count( $hidden ) );
$ok( 'the file never passes the plugin menu as a parent', ! preg_match( '/add_submenu_page\(\s*+(?!\'\'\s*,)/', $code ) );

// The others, not itself.
$prods = $f( 'products' )();
$all = array( 'directoryweb', 'rankweb', 'insightweb', 'sourceweb', 'mailweb', 'planweb' );
$want_n = 'kits-core' === $slug ? 6 : 5;
$ok( "lists the other $want_n plugins, not itself, never Kits Core", ! isset( $prods[ $slug ] ) && ! isset( $prods['kits-core'] ) && $want_n === count( $prods ) );
$ok( 'the six are exactly the other Kits plugins', array_values( array_diff( $all, array( $slug ) ) ) === array_keys( $prods ) );
$ok( 'every address is a Kits product page', ! array_filter( $prods, fn( $x ) => 0 !== strpos( $x[2], 'https://wugweb.com/plugins/' ) ) );

// States and links.
$GLOBALS['plugins'] = array( 'mailweb/mailweb.php' => array(), 'planweb/planweb.php' => array(), 'sourceweb/sourceweb.php' => array() );
$GLOBALS['active']  = array( 'mailweb/mailweb.php' );
$ok( 'active', array( 'active', 'mailweb/mailweb.php' ) === $f( 'state' )( 'mailweb' ) );
$ok( 'installed, not active', array( 'installed', 'planweb/planweb.php' ) === $f( 'state' )( 'planweb' ) );
$ok( 'not installed', array( 'none', '' ) === $f( 'state' )( 'rankweb' ) );
ob_start();
$f( 'body' )();
$html = ob_get_clean();
foreach ( $prods as $k => $x ) {
	$ok( "the row for $k is there", false !== strpos( $html, '<h3 class="' . $p . '-row__name">' . $x[0] . '</h3>' ) );
}
$ok( 'does not list itself or Kits Core', ! preg_match( '#row__name">' . preg_quote( ucfirst( $slug ), '#' ) . '</h3>#i', $html ) && false === stripos( $html, 'Kits Core' ) );
// The three states: active -> Open, installed -> Activate (a nonce form), not installed -> Get it (the public page).
$card = function ( $name ) use ( $html ) { return preg_match( '#row__name">' . $name . '</h3>.*?</li>#s', $html, $m ) ? $m[0] : ''; };
$cm = $card( 'MailWeb' ); $cp = $card( 'PlanWeb' ); $cr = $card( 'RankWeb' );
if ( 'mailweb' !== $slug ) { $ok( 'active: Open, to its admin screen, no form', false !== strpos( $cm, '>Open<' ) && false !== strpos( $cm, 'href="http://example.test/wp-admin/admin.php?page=mailweb"' ) && false === strpos( $cm, '<form' ) ); }
if ( 'planweb' !== $slug ) { $ok( 'installed, not active: Activate, a post form with a nonce, no link out', false !== strpos( $cp, '>Activate<' ) && false !== strpos( $cp, 'admin-post.php' ) && false !== strpos( $cp, 'nonce-' . $p . '_more_activate_planweb' ) && false !== strpos( $cp, 'value="' . $p . '_more_activate"' ) && false === strpos( $cp, 'wugweb.com' ) ); }
if ( 'rankweb' !== $slug ) { $ok( 'not installed: Get it, to the public page, nothing about installing', false !== strpos( $cr, '>Get it<' ) && false !== strpos( $cr, 'href="https://wugweb.com/plugins/rankweb/"' ) && false === strpos( $cr, '<form' ) && false === stripos( $cr, '>Install' ) ); }
$ok( 'no tracking in any link', ! preg_match( '/utm_|[?&]ref=|[?&]source=/', $html ) );
$GLOBALS['can'] = false;
ob_start(); $f( 'body' )(); $nocap = ob_get_clean();
$ok( 'without activate_plugins there is no Activate button', false === strpos( $nocap, '>Activate<' ) );
$GLOBALS['can'] = true;
$inst = 'planweb' === $slug ? 'sourceweb' : 'planweb';
// The Activate handler: a post, the capability, the nonce, one of the listed folders, installed; then back to the tab.
$_SERVER['REQUEST_METHOD'] = 'POST'; $_POST = array( 'folder' => $inst ); $GLOBALS['activated'] = array(); $GLOBALS['redirect'] = '';
try { $f( 'activate' )(); } catch ( Throwable $e ) {}
$ok( 'activate: checks the nonce for that folder', ( $p . '_more_activate_' . $inst ) === ( $GLOBALS['checked'] ?? '' ) );
$ok( 'activate: activates the installed plugin once', array( $inst . '/' . $inst . '.php' ) === $GLOBALS['activated'] );
$ok( 'activate: returns to the tab', false !== strpos( $GLOBALS['redirect'], $f( 'rel' )() ) && false !== strpos( $GLOBALS['redirect'], $p . '_more=activated' ) );
$GLOBALS['activated'] = array(); $_POST = array( 'folder' => 'rankweb' ); // not installed
try { $f( 'activate' )(); } catch ( Throwable $e ) {}
$ok( 'activate: a plugin that is not installed is not touched', ! $GLOBALS['activated'] && false !== strpos( $GLOBALS['redirect'], '=failed' ) );
$_POST = array( 'folder' => 'kits-core' );
try { $f( 'activate' )(); } catch ( Throwable $e ) {}
$ok( 'activate: Kits Core and unknown folders are refused', ! $GLOBALS['activated'] );
$GLOBALS['can'] = false; $died = false; $_POST = array( 'folder' => $inst );
try { $f( 'activate' )(); } catch ( Throwable $e ) { $died = 'die' === $e->getMessage(); }
$ok( 'activate: refused without the capability', $died && ! $GLOBALS['activated'] );
$GLOBALS['can'] = true; $_SERVER['REQUEST_METHOD'] = 'GET'; $died = false;
try { $f( 'activate' )(); } catch ( Throwable $e ) { $died = true; }
$ok( 'activate: refused unless it is a post', $died );
$ok( 'the activate action is hooked to admin-post', ! empty( $GLOBALS['hooks'][ 'admin_post_' . $p . '_more_activate' ] ) );

// No request, no install, no tracking: nothing in the file can do it.
foreach ( array( 'wp_remote_', 'download_url', 'Plugin_Upgrader', 'curl_', 'file_get_contents', 'update_option', 'set_transient' ) as $bad ) {
	$ok( "the file has no $bad", false === strpos( $code, $bad ) );
}

// The tab: last, once, labelled, only with the capability.
$base = array(
	array( 'slug' => 'dashboard', 'label' => 'Dashboard', 'url' => 'u1', 'current' => true ),
	array( 'slug' => 'settings', 'label' => 'Settings', 'url' => 'u2', 'current' => false ),
);
$t = $f( 'tab' )( $base );
$ok( 'the tab is added last, labelled More from Kits', 3 === count( $t ) && 'more' === $t[2]['slug'] && 'More from Kits' === $t[2]['label'] && 'Dashboard' === $t[0]['label'] );
$ok( 'the tab goes to the screen', false !== strpos( $t[2]['url'], $f( 'rel' )() ) );
$ok( 'the tab is quiet: not open on other screens', false === $t[2]['current'] && true === $t[0]['current'] );
$ok( 'adding it twice leaves one tab, still last', 3 === count( $f( 'tab' )( $t ) ) && 'more' === $f( 'tab' )( $t )[2]['slug'] );
$o = $f( 'tab' )( $base, true );
$ok( 'on its own screen it is the open tab and the others are not', true === $o[2]['current'] && false === $o[0]['current'] );
$GLOBALS['can'] = false;
$ok( 'without the capability there is no tab', 2 === count( $f( 'tab' )( $base ) ) && 2 === count( $f( 'tab' )( $t ) ) );
$GLOBALS['can'] = true;

if ( $tab_only ) {
	$mixed = array( array( 'slug' => 'a' ), array( 'slug' => 'more' ), array( 'slug' => 'settings' ) );
	$ok( 'more_last puts the tab after Settings in a tab list', array( 'a', 'settings', 'more' ) === array_column( $f( 'last' )( $mixed ), 'slug' ) );
	$ok( 'more_last puts the tab last in a label map', array( 'a', 'settings', 'more' ) === array_keys( $f( 'last' )( array( 'a' => 'A', 'more' => 'M', 'settings' => 'S' ) ) ) );
}
// The plugin's own tab list (where it has one): More from Kits is its last tab, once.
if ( '' !== $tabs_fn ) {
	$own = $tabs_fn( '' );
	$last = end( $own );
	$ok( "$tabs_fn: More from Kits is the last tab", 'more' === ( $last['slug'] ?? '' ) && 'More from Kits' === $last['label'] );
	$ok( "$tabs_fn: exactly one More from Kits tab", 1 === count( array_filter( $own, fn( $x ) => 'more' === $x['slug'] ) ) );
	$ok( "$tabs_fn: the plugin's own tabs come first", count( $own ) >= 2 );
	$GLOBALS['can'] = false;
	$none = $tabs_fn( '' );
	$ok( "$tabs_fn: no More tab without the capability", ! array_filter( $none, fn( $x ) => 'more' === $x['slug'] ) );
	$GLOBALS['can'] = true;
}
if ( ! $tab_only ) {
	$GLOBALS['can'] = false;
	$died = false;
	try { $f( 'page' )(); } catch ( Exception $e ) { $died = true; }
	$ok( 'the screen refuses a user without the capability', $died );
	$GLOBALS['can'] = true;
}
echo $fail ? "$fail failed\n" : "$slug: more tab ok\n";
exit( $fail ? 1 : 0 );
