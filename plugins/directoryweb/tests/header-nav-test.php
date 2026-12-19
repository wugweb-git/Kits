<?php
/**
 * The DirectoryWeb navigation bar: the bar holds exactly the current tab list (same slugs, order, labels and addresses), one
 * aria-current on the open tab or Setup screen, Setup as a drop-down of its screens (a button with aria-expanded and
 * aria-controls, and a link to its first screen without a script), the wordmark (directory + web) linking to the Dashboard, a
 * Menu button for narrow screens, More from Kits as the lighter item last; it prints first in the page top on the admin
 * header hook, and the old WordPress tab row and the Setup sub-row are gone.
 *
 * Usage: php plugins/directoryweb/tests/header-nav-test.php
 *
 * @package directoryweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
if ( 'cli' !== PHP_SAPI ) {
	exit;
}
define( 'ABSPATH', '/' );
define( 'DIRECTORYWEB_VERSION', '1.7.0' );
define( 'DIRECTORYWEB_CAP', 'manage_directoryweb' );
define( 'DIRECTORYWEB_PAGE', 'directoryweb' );
define( 'DIRECTORYWEB_SETTINGS_PAGE', 'directoryweb-settings' );
define( 'DIRECTORYWEB_LISTINGS_PAGE', 'directoryweb-listings' );
define( 'DIRECTORYWEB_LISTINGS_CAP', 'edit_posts' );
define( 'DIRECTORYWEB_PLACE_INTROS_PAGE', 'directoryweb-place-intros' );
$GLOBALS['CAN'] = array( 'manage_directoryweb' => true, 'edit_posts' => true, 'manage_options' => true, 'install_plugins' => true );
function __( $s ) { return $s; }
function _n( $one, $many, $n ) { return 1 === $n ? $one : $many; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $s ) { return esc_html( $s ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_attr__( $s ) { return esc_attr( $s ); }
function esc_url( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function admin_url( $p = '' ) { return 'https://site.test/wp-admin/' . $p; }
function add_query_arg( $args, $url = null ) {
	if ( is_string( $args ) ) {
		$args = array( $args => $url );
		$url  = func_get_arg( 2 );
	}
	return $args ? $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args ) : $url;
}
function wp_unslash( $s ) { return $s; }
function sanitize_key( $k ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $k ) ); }
function current_user_can( $cap ) { return ! empty( $GLOBALS['CAN'][ $cap ] ); }
function directoryweb_post_type() { return 'directoryweb_listing'; }
function directoryweb_icon( $name, $args = array() ) { return '<svg class="directoryweb-ico directoryweb-ico--' . $name . '" aria-hidden="true"></svg>'; }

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
header_nav_load( $root . '/admin/menu.php', array( 'directoryweb_ui_url' ) );
header_nav_load( $root . '/admin/pages/place-intros.php', array( 'directoryweb_place_intros_url' ) );
header_nav_load( $root . '/includes/more-from-kits.php', array( 'directoryweb_more_allowed', 'directoryweb_more_rel', 'directoryweb_more_tab' ) );
header_nav_load( $root . '/admin/components.php', array( 'directoryweb_icon_text', 'directoryweb_tab_icon', 'directoryweb_screen_labels', 'directoryweb_setup_screens', 'directoryweb_current_screen', 'directoryweb_head_meta', 'directoryweb_print_head' ) );
header_nav_load( $root . '/admin/tab-nav.php', array( 'directoryweb_ui_tabs', 'directoryweb_ui_current', 'directoryweb_ui_setup_subs', 'directoryweb_ui_nav_tree', 'directoryweb_ui_tab_nav_html', 'directoryweb_ui_nav_link_html', 'directoryweb_ui_nav_group_html', 'directoryweb_ui_bar_html' ) );

$fails = 0;
$count = 0;
function t( $ok, $name ) { global $fails, $count; ++$count; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

// The bar's tree is the tab list, in its order.
$tabs = directoryweb_ui_tabs( 'dashboard' );
$tree = directoryweb_ui_nav_tree( $tabs );
t( array( 'dashboard', 'listings', 'setup', 'claims', 'transfer', 'skills', 'settings', 'more' ) === array_column( $tree, 'key' ), 'the bar order is the tab list: Dashboard, Listings, Setup, Claims, Import / Export, Skills, Settings, More from Kits' );
t( array_column( $tabs, 'label', 'slug' ) === array_column( $tree, 'label', 'key' ), 'the bar has the same labels as directoryweb_ui_tabs()' );
$setup = $tree[2];
t( 'setup' === ( $setup['group'] ?? '' ) && array( 'types', 'schema', 'forms', 'place-intros' ) === array_column( $setup['children'], 'sub' ), 'Setup is the one group: Listing Types, Schema & Fields, Form Integrations, Place intros' );
t( array( 'Listing Types', 'Schema & Fields', 'Form Integrations', 'Place intros' ) === array_column( $setup['children'], 'label' ), 'the Setup screens keep their names' );
t( 1 === count( array_filter( $tree, fn( $i ) => isset( $i['children'] ) ) ), 'no other group is made: the other tabs stay single links' );

// The bar: one nav, one list, and each address exactly as today.
$bar = directoryweb_ui_tab_nav_html( $tree, 'dashboard' );
t( 1 === substr_count( $bar, '<nav ' ) && 1 === substr_count( $bar, 'id="directoryweb-topnav-menu"' ), 'one navigation landmark and one list' );
t( false !== strpos( $bar, '<nav class="directoryweb-topnav" aria-label="DirectoryWeb">' ), 'the landmark is named DirectoryWeb' );
foreach ( $tabs as $tb ) {
	t( false !== strpos( $bar, 'href="' . esc_url( $tb['url'] ) . '"' ), "the address of {$tb['slug']} is unchanged ({$tb['url']})" );
}
foreach ( array( 'directoryweb' => 'Dashboard', 'directoryweb-listings' => 'Listings', 'directoryweb-types' => 'Listing Types', 'directoryweb-schema' => 'Schema & Fields', 'directoryweb-forms' => 'Form Integrations', 'directoryweb-place-intros' => 'Place intros', 'directoryweb-transfer' => 'Import / Export', 'directoryweb-skills' => 'Skills', 'directoryweb-settings' => 'Settings', 'directoryweb-more' => 'More from Kits' ) as $page => $name ) {
	t( false !== strpos( $bar, 'href="https://site.test/wp-admin/admin.php?page=' . $page . '"' ), "$name keeps its address (page=$page)" );
}
t( false !== strpos( $bar, 'href="' . esc_url( 'https://site.test/wp-admin/edit.php?post_type=directoryweb_listing&page=directoryweb-claims' ) . '"' ), 'Claims keeps its address (edit.php?post_type=directoryweb_listing&page=directoryweb-claims)' );
t( 0 === substr_count( $bar, 'href="#"' ) && 0 === substr_count( $bar, 'href=""' ), 'no link goes nowhere' );

// The wordmark: "directory" white, "web" grey, a link to the Dashboard (the first screen).
t( false !== strpos( $bar, '<a class="directoryweb-topnav__wordmark" href="' . esc_url( directoryweb_ui_url( 'dashboard' ) ) . '"><span class="directoryweb-topnav__directory">directory</span><span class="directoryweb-topnav__web">web</span></a>' ), 'the wordmark is the two spans (directory, web) and links to the Dashboard' );
t( 1 === preg_match( '#<button type="button" class="directoryweb-topnav__toggle" aria-expanded="false" aria-controls="directoryweb-topnav-menu">#', $bar ), 'the Menu button controls the list' );

// Each tab with its icon.
foreach ( array( 'dashboard' => 'dashboard', 'listings' => 'list', 'claims' => 'shield-check', 'transfer' => 'upload', 'skills' => 'file-text', 'settings' => 'settings', 'more' => 'sparkles' ) as $k => $ico ) {
	$url = array_column( $tree, 'url', 'key' )[ $k ];
	t( 1 === preg_match( '#href="' . preg_quote( esc_url( $url ), '#' ) . '"[^>]*><svg class="directoryweb-ico directoryweb-ico--' . $ico . '"#', $bar ), "the $k tab carries its icon ($ico)" );
}
t( 2 === substr_count( $bar, 'directoryweb-ico--sliders' ), 'Setup carries its icon (sliders), on its link and its button' );

// The parent is a button with aria-expanded and aria-controls; the controlled list exists once.
preg_match_all( '#<button type="button" class="directoryweb-topnav__link directoryweb-topnav__parent(?: is-current)?" aria-expanded="false" aria-controls="([a-z0-9-]+)">#', $bar, $pm );
t( array( 'directoryweb-topnav-sub-setup' ) === $pm[1], 'one parent (Setup), a button with aria-expanded="false" and aria-controls' );
t( 1 === substr_count( $bar, 'id="directoryweb-topnav-sub-setup"' ), 'the parent controls a list that exists once in the bar' );
preg_match_all( '#<a class="directoryweb-topnav__link directoryweb-topnav__parent-link(?: is-current)?" href="([^"]+)"#', $bar, $fm );
t( array( esc_url( directoryweb_ui_url( 'types' ) ) ) === $fm[1], 'without a script the parent is a link to its first screen (Listing Types)' );
t( false !== strpos( $bar, 'directoryweb-ico--chevron-down' ), 'the parent button carries a chevron' );

// Current state: exactly one aria-current, on the open tab or Setup screen; the group holding it is current.
t( 1 === substr_count( $bar, 'aria-current="page"' ), 'exactly one aria-current in the bar (Dashboard open)' );
t( false === strpos( $bar, 'directoryweb-topnav__group is-current' ), 'no group is current while the Dashboard is open' );
foreach ( array( 'dashboard', 'listings', 'claims', 'transfer', 'skills', 'settings', 'more' ) as $k ) {
	$b = directoryweb_ui_bar_html( $k );
	t( 1 === substr_count( $b, 'aria-current="page"' ) && 1 === preg_match( '#<a class="directoryweb-topnav__link is-current" href="[^"]*" aria-current="page"><svg class="directoryweb-ico directoryweb-ico--' . directoryweb_tab_icon( $k ) . '"#', $b ), "one aria-current, on $k, when $k is open" );
}
foreach ( array( 'types' => 'page=directoryweb-types"', 'schema' => 'page=directoryweb-schema"', 'forms' => 'page=directoryweb-forms"', 'place-intros' => 'page=directoryweb-place-intros"' ) as $sub => $tail ) {
	$b = directoryweb_ui_bar_html( $sub );
	t( 1 === substr_count( $b, 'aria-current="page"' ) && 1 === preg_match( '#href="[^"]*' . preg_quote( $tail, '#' ) . ' aria-current="page"#', $b ) && false !== strpos( $b, '<li class="directoryweb-topnav__group is-current" data-group="setup">' ), "Setup / $sub: the group is current and its screen has the one aria-current" );
}
t( '' === directoryweb_ui_bar_html( '' ), 'no bar when no DirectoryWeb screen is open' );
t( array( 'setup', 'schema' ) === directoryweb_ui_current( 'schema' ) && array( 'claims', '' ) === directoryweb_ui_current( 'claims' ), 'a Setup screen opens the Setup tab; another screen is its own tab' );

// More from Kits is the lighter promotional item, last.
t( 1 === preg_match( '#<li class="directoryweb-topnav__promo"><a class="directoryweb-topnav__link[^"]*" href="[^"]*page=directoryweb-more"[^>]*>.*</a></li></ul></nav>$#', $bar ), 'More from Kits is the promotional item, last' );

// Who sees what: the tab list decides; the bar follows it.
$GLOBALS['CAN'] = array( 'manage_directoryweb' => true, 'edit_posts' => true );
$b = directoryweb_ui_bar_html( 'dashboard' );
t( false === strpos( $b, 'directoryweb-topnav__group' ) && false === strpos( $b, 'page=directoryweb-settings' ) && false === strpos( $b, 'page=directoryweb-transfer' ) && false === strpos( $b, 'page=directoryweb-more' ), 'without manage_options and install_plugins the bar has no Setup, Import / Export, Settings or More from Kits' );
$GLOBALS['CAN'] = array( 'manage_directoryweb' => true, 'edit_posts' => true, 'manage_options' => true, 'install_plugins' => true );

// The page top: the bar first, then the title, then the notice marker; no WordPress tab row and no Setup sub-row.
ob_start();
directoryweb_print_head( 'forms' );
$head = (string) ob_get_clean();
t( 0 === strpos( $head, '<nav class="directoryweb-topnav"' ), 'the page top starts with the bar (the first thing under the admin bar)' );
t( strpos( $head, '</nav>' ) < strpos( $head, '<h1 class="directoryweb-head__title">' ) && strpos( $head, '<h1 ' ) < strpos( $head, 'wp-header-end' ), 'the bar comes before the title, the title before the notice marker' );
t( false === strpos( $head, 'nav-tab' ) && false === strpos( $head, 'directoryweb-subnav' ) && 1 === substr_count( $head, '<nav ' ), 'no WordPress tab row and no Setup sub-row: the bar is the one navigation' );
t( false !== strpos( $head, '<span>Setup / Form Integrations</span>' ), 'the meta line still names the open Setup screen' );
t( false === strpos( $bar, 'wp-header-end' ), 'the bar does not carry the notice marker' );

// Placement and wiring, in the source files.
$ui    = (string) file_get_contents( $root . '/admin/header.php' );
$comp  = (string) file_get_contents( $root . '/admin/components.php' );
$assets = (string) file_get_contents( $root . '/admin/assets.php' );
$css   = (string) file_get_contents( $root . '/../../tools/build/vanilla-css/extras/directoryweb.admin.css' );
$built = (string) file_get_contents( $root . '/assets/admin/admin.css' );
$js    = (string) file_get_contents( $root . '/assets/admin/directoryweb-nav.js' );
t( 1 === preg_match( "/'in_admin_header',\\s*function \\(\\) \\{.*?directoryweb_print_head\\( \\\$screen \\);/s", $ui ), 'the page top (and so the bar) prints on the admin header hook (under the admin bar, above the notices)' );
$ph = substr( $comp, (int) strpos( $comp, 'function directoryweb_print_head' ) );
$ph = substr( $ph, 0, (int) strpos( $ph, "\n}\n" ) );
t( false !== strpos( $ph, 'directoryweb_ui_bar_html( $screen )' ) && strpos( $ph, 'directoryweb_ui_bar_html' ) < strpos( $ph, 'directoryweb-shell' ), 'directoryweb_print_head() prints the bar before the page wrapper' );
t( 1 === preg_match( "/'directoryweb-nav', plugins_url\\( 'assets\\/admin\\/directoryweb-nav\\.js', DIRECTORYWEB_FILE \\), array\\(\\), DIRECTORYWEB_VERSION \\. '-ui4'/", $assets ) && false !== strpos( $assets, "'assets/admin/admin.css', DIRECTORYWEB_FILE ), array(), DIRECTORYWEB_VERSION . '-ui4'" ), 'the bar\'s script and the stylesheet are enqueued with a new version string (-ui4)' );
t( false !== strpos( $built, '/* ---------- Navigation bar (the same bar as MailWeb\'s) ---------- */' ), 'assets/admin/admin.css is regenerated from the extras file' );
$block = substr( $css, (int) strpos( $css, 'Navigation bar (the same bar as MailWeb' ) );
t( false === (bool) preg_match( '/#[0-9a-fA-F]{3,8}\b|rgba?\(/', $block ), 'the bar\'s rules use tokens only (no colour written out)' );
t( false === (bool) preg_match( '/(?<![\w-])\d+px/', preg_replace( array( '#/\*.*?\*/#s', '/@media \([^)]*\)/' ), '', $block ) ), 'the bar\'s rules write no px length (media queries aside)' );
t( 1 === preg_match( '/body\.pw-ui \.directoryweb-topnav \{[^}]*\}/', $block, $m ) && false === strpos( $m[0], 'border-radius' ) && false !== strpos( $m[0], 'background: var(--directoryweb-gray-900)' ), 'the bar is a dark full-width band with no radius' );
t( false !== strpos( $block, '.directoryweb-topnav__directory { color: var(--directoryweb-gray-0); }' ) && false !== strpos( $block, '.directoryweb-topnav__web { color: var(--directoryweb-gray-400); }' ), 'the wordmark: directory in gray-0 (white), web in gray-400 (grey)' );
t( false !== strpos( $block, '.directoryweb-topnav__promo .directoryweb-topnav__link { font-weight: var(--directoryweb-fw-regular); color: var(--directoryweb-gray-400); }' ), 'More from Kits is the lighter item' );
t( false !== strpos( $block, '.directoryweb-topnav.is-js .directoryweb-topnav__sub { display: none; }' ) && false !== strpos( $block, '.directoryweb-topnav:not(.is-js) .directoryweb-topnav__group:focus-within .directoryweb-topnav__sub' ), 'with a script the Setup list is closed until opened; without one it shows on focus or hover' );
// The Menu breakpoints are DirectoryWeb's own, measured for its tab row (see the note above the rules).
t( 1 === preg_match( '/@media \(max-width: (\d+)px\) \{\n  body\.pw-ui \.directoryweb-topnav \{ flex-wrap: wrap; \}/', $block, $bp ) && '1088' === $bp[1] && 2 === substr_count( $block, '@media (max-width: 1088px) {' ) && false !== strpos( $block, 'measured' ) && false === strpos( $block, '.folded' ), 'the Menu button takes over at 1088 px and below (measured: the row needs 914 px from 783 px, so with the menu open it fits from 1089 px; folded or hidden below that it never fits)' );
t( false !== strpos( $block, '#wpcontent:has(> .directoryweb-topnav) { display: flow-root; }' ) && false !== strpos( $block, 'position: sticky; top: 0;' ), 'at 600 px and below the bar takes the admin bar offset and sticks to the top' );

// The script: the drop-down (keyboard, pointer, focus, a click outside) and the Menu.
t( false !== strpos( $js, "'ArrowDown'" ) && false !== strpos( $js, "'ArrowUp'" ) && false !== strpos( $js, "'Escape'" ) && false !== strpos( $js, "'focusout'" ) && false !== strpos( $js, "'Home'" ) && false !== strpos( $js, "'End'" ) && false !== strpos( $js, 'aria-expanded' ) && false !== strpos( $js, 'p.focus()' ), 'the drop-down: Escape returns focus, arrow keys, Home and End, focus leaving the group, aria-expanded' );
t( false !== strpos( $js, '!groups[i].contains(e.target)' ) && false !== strpos( $js, '!bar.contains(e.target)' ) && false !== strpos( $js, 'btn.focus()' ), 'a click outside closes the drop-down and the Menu; Escape returns focus to the Menu button' );
t( false === strpos( $js, 'mailweb' ), 'the script names only DirectoryWeb\'s classes' );

echo $fails ? "\n$fails of $count failed\n" : "\nall $count ok\n";
exit( $fails ? 1 : 0 );
