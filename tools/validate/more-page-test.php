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
$noshell  = (bool) getenv( 'MORE_NOSHELL' ); // the child run: no Kits shell, the plugin's own strip
$tabs_fn  = $noshell ? '' : ( $argv[4] ?? '' );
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
if ( ! $noshell ) {
	function kits_shell_app() {}
}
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
$file = "$root/plugins/$slug/$rel";
$code = file_get_contents( $file );
require $file;
$f = fn( $name ) => $p . '_more_' . $name;
if ( $noshell ) {
	// Without Kits Core's shell: the plugin's own strip above its screens, one tab per menu item, More from Kits last.
	global $submenu, $parent_file, $submenu_file, $plugin_page;
	$parent = $slug; // the plugin's menu slug
	define( strtoupper( $p ) . ( 'rankweb' === $p ? '_SEO_MENU' : ( 'sourceweb' === $p ? '_SRC_MENU' : '_PAGE' ) ), $parent );
	$submenu[ $parent ] = array(
		array( 'Dashboard', 'read', $parent ),
		array( 'Things <span class="count">3</span>', 'read', $parent . '-things' ),
		array( 'Admin only', 'manage_everything', $parent . '-admin' ),
		array( 'Posts', 'read', 'edit.php?post_type=x' ),
	);
	$strip = function ( $page, $pf, $sf ) use ( $parent ) {
		global $parent_file, $submenu_file, $plugin_page;
		list( $plugin_page, $parent_file, $submenu_file ) = array( $page, $pf, $sf );
		ob_start();
		foreach ( $GLOBALS['hooks']['in_admin_header'] ?? array() as $cb ) { $cb(); }
		return ob_get_clean();
	};
	$GLOBALS['can_cap'] = array( 'manage_everything' => false );
	$h = $strip( $parent . '-things', $parent, $parent . '-things' );
	preg_match_all( '#<a class="nav-tab( nav-tab-active)?" href="([^"]*)"[^>]*>([^<]*)</a>#', $h, $m, PREG_SET_ORDER );
	$labels = array_column( $m, 3 );
	if ( 'rankweb' !== $p ) { $ok( 'strip: one tab per menu item (no count bubble text, no tab for a screen the user may not open), More from Kits last', array( 'Dashboard', 'Things', 'Posts', 'More from Kits' ) === $labels ); } // RankWeb's bar is a fixed list, not built from the menu
	if ( 'rankweb' !== $p ) { $ok( 'strip: the open screen is the highlighted tab, only one', 1 === substr_count( $h, 'class="nav-tab nav-tab-active"' ) && 'Things' === $m[1][3] && ' nav-tab-active' === $m[1][1] ); } // RankWeb's bar is a fixed list, not built from the menu
	if ( 'rankweb' !== $p ) { $ok( 'strip: addresses are the menu\'s (page= or a file address), More goes to its screen', false !== strpos( $m[0][2], 'admin.php?page=' . $parent ) && false !== strpos( $m[2][2], 'edit.php?post_type=x' ) && false !== strpos( $m[3][2], $f( 'rel' )() ) ); } // RankWeb's bar is a fixed list, not built from the menu
	$ok( 'strip: not printed on another plugin\'s screen', '' === $strip( 'other', 'other-menu', 'other' ) );
	$h = $strip( $slug . '-more', 'whatever', 'x' );
	$ok( 'strip: on the More screen More from Kits is the open tab', 1 === substr_count( $h, 'class="nav-tab nav-tab-active"' ) && (bool) preg_match( '#nav-tab nav-tab-active" href="[^"]*" aria-current="page">More from Kits</a>#', $h ) );
	$ok( 'strip: black, white and grey only (no colour but the plugin-neutral accent bar)', false === stripos( $h, 'gradient' ) );
	echo $fail ? "$fail failed\n" : "$slug: strip ok\n";
	exit( $fail ? 1 : 0 );
}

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
	$ok( "the card for $k is there", false !== strpos( $html, '<h2>' . $x[0] . '</h2>' ) );
}
$ok( 'does not list itself or Kits Core', ! preg_match( '#<h2>' . preg_quote( ucfirst( $slug ), '#' ) . '</h2>#i', $html ) && false === stripos( $html, 'Kits Core' ) );
// The three states: active -> Open, installed -> Activate (a nonce form), not installed -> Get it (the public page).
$card = function ( $name ) use ( $html ) { return preg_match( '#<h2>' . $name . '</h2>.*?</div>#s', $html, $m ) ? $m[0] : ''; };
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
// The row Kits Core prints above plain screens: last there too, and only for this plugin's menu.
$rows = array( array( 'Dashboard', 'admin.php?page=x', true ), array( 'Settings', 'admin.php?page=y', false ) );
// A plugin that does not integrate with that row (MailWeb) registers no hook, and then there is nothing to check.
if ( ! empty( $GLOBALS['hooks']['kits_fold_row_tabs'][0] ) ) {
	$flt = $GLOBALS['hooks']['kits_fold_row_tabs'][0];
	$r   = $flt( $rows, $slug );
	$ok( 'the fold row gets the tab last', 3 === count( $r ) && 'More from Kits' === $r[2][0] && $f( 'rel' )() === $r[2][1] );
	$ok( 'another menu\'s row is left alone', $rows === $flt( $rows, 'some-other-menu' ) );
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
	if ( ! $tab_only ) {
		ob_start();
		$f( 'page' )();
		$page = ob_get_clean();
		if ( false === strpos( $page, 'nav-tab' ) ) {
			$page = ''; // the bar is printed by the plugin's in_admin_header hook, not inside the screen: the strip checks of the child run cover it
		}
		$ok( 'the screen shows the plugin\'s tab bar with More from Kits last and open', '' === $page || ( (bool) preg_match( '#nav-tab nav-tab-active" href="[^"]*" aria-current="page">More from Kits</a></nav>#', $page ) && 1 === substr_count( $page, 'nav-tab-active' ) ) );
	}
}
if ( ! $tab_only ) {
	$GLOBALS['can'] = false;
	$died = false;
	try { $f( 'page' )(); } catch ( Exception $e ) { $died = true; }
	$ok( 'the screen refuses a user without the capability', $died );
	$GLOBALS['can'] = true;
}
if ( 'rankweb' === $slug ) {
	putenv( 'MORE_NOSHELL=1' );
	passthru( PHP_BINARY . ' ' . escapeshellarg( __FILE__ ) . ' ' . implode( ' ', array_map( 'escapeshellarg', array_slice( $argv, 1, 3 ) ) ), $rc );
	$fail += $rc ? 1 : 0;
}
echo $fail ? "$fail failed\n" : "$slug: more tab ok\n";
exit( $fail ? 1 : 0 );
