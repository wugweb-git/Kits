<?php
/**
 * The RankWeb navigation bar and header: the bar holds exactly the tab list (same slugs, order, labels and addresses), Tools and
 * Settings as drop-downs (parents with aria-expanded and aria-controls), one aria-current on the open tab, the wordmark, the tab
 * name as the page title on every screen, the screen's own sub-navigation under it, and the modules switched on, the last count
 * and the version in one quiet line at the bottom, not in the header.
 *
 * Usage: php plugins/rankweb/tests/header-nav-test.php
 *
 * @package rankweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
if ( 'cli' !== PHP_SAPI ) {
	exit;
}
define( 'ABSPATH', '/' );
define( 'RANKWEB_VERSION', '2.7.0' );
const RANKWEB_SEO_MENU = 'rankweb';
const RANKWEB_CAP      = 'manage_rankweb';
$GLOBALS['CAPS']      = array( 'manage_options' => true, 'install_plugins' => true, 'manage_rankweb' => true );
$GLOBALS['TRANSIENT'] = false;
$GLOBALS['MODULES']   = array();
$GLOBALS['submenu']   = array(
	RANKWEB_SEO_MENU => array(
		array( 'Dashboard', RANKWEB_CAP, RANKWEB_SEO_MENU ),
		array( 'Internal links', RANKWEB_CAP, 'rankweb-links' ),
		array( 'Image SEO', 'manage_options', 'rankweb-images' ),
		array( 'SEO CSV', 'manage_options', 'rankweb-csv' ),
		array( 'Redirect tools', 'manage_options', 'rankweb-redirects' ),
		array( 'Transport', 'manage_options', 'rankweb-transport' ),
		array( 'Convert to WebP', 'manage_options', 'rankweb-webp' ),
	),
);
function __( $s ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $s ) { return esc_html( $s ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_attr__( $s ) { return esc_attr( $s ); }
function esc_url( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function admin_url( $p = '' ) { return 'https://site.test/wp-admin/' . $p; }
function add_query_arg( $args, $url = null ) { if ( ! is_array( $args ) ) { $args = array( $args => $url ); $url = func_get_arg( 2 ); } return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args ); }
function wp_unslash( $s ) { return $s; }
function sanitize_key( $k ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $k ) ); }
function current_user_can( $cap ) { return ! empty( $GLOBALS['CAPS'][ $cap ] ); }
function get_transient( $k ) { return $GLOBALS['TRANSIENT']; }
function _n( $a, $b, $n ) { return 1 === $n ? $a : $b; }
if ( ! function_exists( 'wp_unique_id' ) ) { function wp_unique_id( $p = '' ) { static $n = 0; return $p . ( ++$n ); } }
function wp_date( $format, $ts ) { return gmdate( $format, $ts ); }
function rankweb_icon( $name, $args = array() ) { return '<svg class="rankweb-ico rankweb-ico--' . $name . '" aria-hidden="true"></svg>'; }
function rankweb_seo_modules() { return $GLOBALS['MODULES']; }
function rankweb_seo_module_on( $key ) { return ! empty( $GLOBALS['MODULES'][ $key ]['on'] ); }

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
header_nav_load( $root . '/includes/more-from-kits.php', array( 'rankweb_more_allowed', 'rankweb_more_rel', 'rankweb_more_tab' ) );
header_nav_load( $root . '/includes/settings/settings.php', array( 'rankweb_seo_setting_tabs' ) );
header_nav_load( $root . '/admin/tabs.php', array( 'rankweb_screen_registry', 'rankweb_ui_url', 'rankweb_ui_tool_screens', 'rankweb_ui_screen_label' ) );
header_nav_load( $root . '/admin/screen.php', array( 'rankweb_admin_page_url' ) );
header_nav_load( $root . '/admin/pages/settings.php', array( 'rankweb_settings_nav' ) );
header_nav_load( $root . '/admin/components.php', array( 'rankweb_label', 'rankweb_btn', 'rankweb_subnav', 'rankweb_score_level', 'rankweb_help' ) );
header_nav_load( $root . '/admin/tab-nav.php', array( 'rankweb_tab_icon', 'rankweb_skills_enabled', 'rankweb_ui_tabs', 'rankweb_nav_tree', 'rankweb_nav_class', 'rankweb_nav_link_html', 'rankweb_nav_group_html', 'rankweb_topnav_score_html', 'rankweb_topnav_html' ) );

header_nav_load( $root . '/admin/header.php', array( 'rankweb_screen_footer_parts', 'rankweb_screen_footer_html', 'rankweb_screen_header' ) );

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

/** The bar for one open screen, built the way rankweb_screen_bar() builds it. */
function bar_for( string $screen, bool $sections = true ): string {
	return rankweb_topnav_html( bar_tree( $screen, $sections ) );
}
function bar_tree( string $screen, bool $sections = true ): array {
	return rankweb_nav_tree( rankweb_ui_tabs( $screen ), rankweb_ui_tool_screens(), $sections ? rankweb_settings_nav() : array(), $screen );
}
$h = function ( $url ) { return 'href="' . esc_url( $url ) . '"'; };
if ( ! function_exists( 'apply_filters' ) ) { function apply_filters( $hook, $v ) { return 'rankweb_skills_enabled' === $hook ? ! empty( $GLOBALS['skills_on'] ) : $v; } }

// The bar equals the tab list: the same top-level items, in the same order, with the same labels and addresses.
$tabs = rankweb_ui_tabs( 'dashboard' );
$tree = bar_tree( 'dashboard' );
t( array( 'dashboard', 'insights', 'score', 'faq', 'tools', 'settings', 'more' ) === array_column( $tabs, 'slug' ), 'the tabs: Dashboard, Insights, SEO Score, FAQ, Tools, Settings, More from Kits (Modules is a Settings tab; Skills is off by default)' );
$GLOBALS['skills_on'] = true;
t( in_array( 'skills', array_column( rankweb_ui_tabs( 'dashboard' ), 'slug' ), true ), 'the rankweb_skills_enabled filter turns the Skills tab back on' );
$GLOBALS['skills_on'] = false;
t( array_column( $tabs, 'slug' ) === array_column( $tree, 'slug' ) && array_column( $tabs, 'label' ) === array_column( $tree, 'label' ) && array_column( $tabs, 'url' ) === array_column( $tree, 'url' ), 'the bar\'s top level is the tab list: same slugs, order, labels and addresses' );
$groups = array();
foreach ( $tree as $item ) {
	if ( isset( $item['children'] ) ) {
		$groups[ $item['group'] ] = $item['children'];
	}
}
t( array( 'tools', 'settings' ) === array_keys( $groups ), 'Tools and Settings are the drop-downs, nothing else' );
t( array( 'images', 'csv', 'transport', 'webp', 'links', 'redirects' ) === array_column( $groups['tools'], 'slug' ), 'Tools holds the tool screens in rankweb_ui_tool_screens() order: Content, then Site' );
t( array_column( $groups['settings'], 'label' ) === array_column( rankweb_settings_nav(), 'label' ), 'Settings holds the sections rankweb_settings_nav() gives, with their names' );

$bar = bar_for( 'dashboard' );
t( 1 === substr_count( $bar, '<nav ' ) && 1 === substr_count( $bar, 'id="rankweb-topnav-menu"' ), 'one navigation landmark and one list' );
foreach ( $tabs as $tab ) {
	if ( ! in_array( $tab['slug'], array( 'tools', 'settings' ), true ) ) {
		t( false !== strpos( $bar, $h( $tab['url'] ) ), "the address of {$tab['slug']} is unchanged" );
	}
}
foreach ( rankweb_ui_tool_screens() as $slug => $tool ) {
	t( false !== strpos( $bar, $h( $tool['url'] ) ), "the address of the $slug tool is unchanged (?page=rankweb-$slug)" );
}
foreach ( rankweb_settings_nav() as $sec ) {
	t( false !== strpos( $bar, $h( $sec['url'] ) ), "the Settings address for {$sec['label']} is the one the Settings row uses" );
}
t( false !== strpos( $bar, 'href="https://site.test/wp-admin/admin.php?page=rankweb-faq"' ) && false !== strpos( $bar, 'href="https://site.test/wp-admin/admin.php?page=rankweb-more"' ), 'FAQ and More from Kits keep their own page slugs' );

// The wordmark: "rank" and "web", linking to the Dashboard.
t( 1 === preg_match( '#<a class="rankweb-topnav__brand" href="' . preg_quote( esc_url( rankweb_ui_url( 'dashboard' ) ), '#' ) . '"><span class="rankweb-topnav__rank">rank</span><span class="rankweb-topnav__web">web</span></a>#', $bar ), 'the wordmark is rank + web, linking to the Dashboard' );
t( 1 === preg_match( '#<button type="button" class="rankweb-topnav__toggle" aria-expanded="false" aria-controls="rankweb-topnav-menu">#', $bar ), 'a Menu button controls the list' );

// Parents are buttons with aria-expanded and aria-controls; the controlled list exists once.
preg_match_all( '#<button type="button" class="rankweb-topnav__link rankweb-topnav__parent(?: is-current)?" aria-expanded="false" aria-controls="([a-z0-9-]+)"#', $bar, $pm );
t( array( 'rankweb-topnav-sub-tools', 'rankweb-topnav-sub-settings' ) === $pm[1], 'two parents (Tools, Settings), each a button with aria-expanded="false" and aria-controls' );
$ok_ids = true;
foreach ( $pm[1] as $id ) { $ok_ids = $ok_ids && 1 === substr_count( $bar, 'id="' . $id . '"' ); }
t( $ok_ids, 'each parent controls a list that exists once in the bar' );
t( 0 === substr_count( $bar, 'href="#"' ) && 0 === substr_count( $bar, 'href=""' ), 'no link goes nowhere' );

// Without a script: Tools links to its first tool, Settings to Settings.
preg_match_all( '#<a class="rankweb-topnav__link rankweb-topnav__parent-link(?: is-current)?" href="([^"]+)"#', $bar, $fm );
t( $fm[1] === array( esc_url( rankweb_ui_tool_screens()['images']['url'] ), esc_url( rankweb_ui_url( 'settings' ) ) ), 'without a script Tools is a link to its first tool and Settings to Settings' );

// Exactly one aria-current in the bar, on every screen.
foreach ( array( 'dashboard', 'insights', 'score', 'faq', 'links', 'images', 'csv', 'redirects', 'transport', 'webp', 'settings', 'more' ) as $screen ) {
	t( 1 === substr_count( bar_for( $screen ), 'aria-current="page"' ), "exactly one aria-current in the bar on $screen" );
}
$bar_t = bar_for( 'redirects' );
t( 1 === preg_match( '#<li class="rankweb-topnav__group is-current" data-group="tools">#', $bar_t ) && 1 === preg_match( '#<a class="rankweb-topnav__link is-current" href="[^"]*page=rankweb-redirects"[^>]*aria-current="page"#', $bar_t ), 'on a tool, Tools is current and the tool has aria-current' );
$_GET['tab'] = 'schema';
$bar_s = bar_for( 'settings' );
t( 1 === preg_match( '#<li class="rankweb-topnav__group is-current" data-group="settings">#', $bar_s ) && 1 === preg_match( '#<a class="rankweb-topnav__link is-current" href="[^"]*tab=schema"[^>]*aria-current="page"#', $bar_s ), 'on Settings, Settings is current and the open section (Schema and FAQ) has aria-current' );
unset( $_GET['tab'] );
t( 1 === preg_match( '#href="[^"]*tab=titles"[^>]*aria-current="page"#', bar_for( 'settings' ) ), 'Settings with no section open shows its first section as open' );
$bar_d = bar_for( 'dashboard' );
t( 0 === preg_match( '#data-group="[a-z]+"[^>]*is-current|topnav__group is-current#', $bar_d ) && 1 === preg_match( '#<a class="rankweb-topnav__link is-current" href="[^"]*page=rankweb"[^>]*aria-current="page"#', $bar_d ), 'a top-level tab is current on its own, and no group is' );
t( 1 === preg_match( '#<li class="rankweb-topnav__promo"><a class="rankweb-topnav__link is-current"[^>]*aria-current="page"#', bar_for( 'more' ) ), 'on More from Kits, More from Kits is the open tab' );

// Settings with no sections is a plain tab; a user who cannot manage options has no Settings; More needs install_plugins.
$plain = bar_for( 'dashboard', false );
t( false === strpos( $plain, 'data-group="settings"' ) && false !== strpos( $plain, $h( rankweb_ui_url( 'settings' ) ) ), 'with no sections Settings is a plain tab' );
$GLOBALS['CAPS'] = array( 'manage_rankweb' => true );
$editor          = bar_for( 'dashboard' );
t( false === strpos( $editor, 'page=rankweb-settings' ) && false === strpos( $editor, 'page=rankweb-more' ) && false === strpos( $editor, 'page=rankweb-csv' ) && false !== strpos( $editor, 'page=rankweb-links' ), 'without manage_options and install_plugins: no Settings, no More from Kits, only the tools the user can open' );
$GLOBALS['CAPS'] = array( 'manage_options' => true, 'install_plugins' => true, 'manage_rankweb' => true );

// Icons: every top-level tab and every tool carries its icon; group parents carry the chevron.
t( 1 === preg_match( '#page=rankweb-links"><svg class="rankweb-ico rankweb-ico--link"#', $bar ) && 1 === preg_match( '#page=rankweb-insights"><svg class="rankweb-ico rankweb-ico--line-chart"#', $bar ), 'each tab and tool link carries its icon' );
t( 2 === substr_count( $bar, 'rankweb-ico--chevron-down' ), 'each parent carries a chevron' );

// Skills starts the set-apart group on the right; More from Kits is the lighter promotional item, last.
t( false === strpos( $bar, 'page=rankweb-skills' ), 'Skills is not in the bar while it is off' );
t( 1 === preg_match( '#<li class="rankweb-topnav__promo"><a class="rankweb-topnav__link[^"]*" href="[^"]*page=rankweb-more"[^>]*>.*</a></li></ul></nav>$#', $bar ), 'More from Kits is the promotional item, last' );


// The title is the tab name, on every screen; the header holds no bar, no tab strip and no meta line.
foreach ( array( 'dashboard', 'insights', 'score', 'faq', 'settings', 'links', 'images', 'csv', 'redirects', 'transport', 'webp', 'more' ) as $screen ) {
	$label = rankweb_ui_screen_label( $screen );
	$head  = rankweb_screen_header( $screen, $label );
	t( '' !== $label && 1 === substr_count( $head, '<h1 class="rankweb-head__title">' . esc_html( $label ) . '</h1>' ) && 1 === substr_count( $head, '<h1' ), "page title on $screen is its tab name ($label)" );
}
$head = rankweb_screen_header( 'dashboard', 'Dashboard' );
t( false === strpos( $head, 'rankweb-topnav' ) && false === strpos( $head, 'nav-tab' ) && false === strpos( $head, 'rankweb-head__meta' ), 'the header has no bar, no tab strip and no meta line' );
t( false === strpos( $head, 'RankWeb tools' ), 'the tools row is gone from under the title (Tools is a drop-down)' );
t( 1 === preg_match( '#</h1></header><hr class="wp-header-end">$#', $head ), 'the title comes before WordPress\'s notice marker' );
$extra = array( array( 'url' => 'https://site.test/x', 'label' => 'View one', 'icon' => 'dot', 'current' => true ) );
$head  = rankweb_screen_header( 'links', 'Internal links', $extra, 'Link views' );
t( 1 === preg_match( '#</h1></header><nav class="rankweb-subnav" aria-label="Link views">.*View one.*</nav><hr class="wp-header-end">$#', $head ), 'a screen\'s own sub-navigation stays, under the title, before the notice marker' );

// Footer: one quiet line with the modules switched on, the last count and the version.
$GLOBALS['MODULES']   = array( 'a' => array( 'switch' => true, 'on' => true ), 'b' => array( 'switch' => true ), 'c' => array( 'switch' => false ) );
$GLOBALS['TRANSIENT'] = array( 'at' => 1766000000 );
$foot                 = rankweb_screen_footer_html();
t( 1 === substr_count( $foot, '<p class="rankweb-foot">' ) && false !== strpos( $foot, '<span>1 of 2 modules on</span>' ) && false !== strpos( $foot, '<span>Counted ' ) && false !== strpos( $foot, '<span>v2.7.0</span>' ), 'the footer line has the modules on, the last count and the version' );
t( false === strpos( $foot, '<h1' ) && false === strpos( $foot, 'rankweb-topnav' ), 'the footer is not a heading and not the bar' );
$head = rankweb_screen_header( 'dashboard', 'Dashboard' );
t( false === strpos( $head, 'modules on' ) && false === strpos( $head, 'Counted' ) && false === strpos( $head, '2.7.0' ), 'the header has no module count, no last count and no version' );
$GLOBALS['MODULES']   = array();
$GLOBALS['TRANSIENT'] = false;
t( '<p class="rankweb-foot"><span>v2.7.0</span></p>' === rankweb_screen_footer_html(), 'with nothing counted yet the footer shows the version only' );

// Placement, checked in the source files: the bar prints in the admin header after the legacy strip is dropped; the footer prints
// after the body; the script is loaded.
$nav_src = (string) file_get_contents( $root . '/admin/tab-nav.php' );
$cmp_src = (string) file_get_contents( $root . '/admin/components.php' );
$css     = (string) file_get_contents( $root . '/../../tools/build/vanilla-css/extras/rankweb.admin.css' );
$js      = (string) file_get_contents( $root . '/assets/admin/rankweb-nav.js' );
$assets  = (string) file_get_contents( $root . '/admin/assets.php' );
t( 1 === preg_match( "/add_action\\(\\s*'in_admin_header',\\s*'rankweb_screen_bar',\\s*10000\\s*\\)/", $nav_src ) && 1 === preg_match( "/ob_end_clean\\(\\);\\s*}\\s*},\\s*9999\\s*\\)/", $cmp_src ), 'the bar is on the admin header hook, after the legacy strip is dropped (9999), so it is printed' );
$screen_fn = substr( $cmp_src, (int) strpos( $cmp_src, 'function rankweb_screen(' ) );
t( strpos( $screen_fn, '$body();' ) < strpos( $screen_fn, 'rankweb_screen_footer_html()' ), 'the footer line prints after the body, inside .wrap' );
t( false !== strpos( $assets, "'assets/admin/rankweb-nav.js'" ), 'the bar\'s script is loaded on RankWeb\'s screens' );
t( false === strpos( $bar, 'wp-header-end' ), 'the bar does not carry the notice marker' );

// The CSS: full-width band, the breakpoints, the phone layout.
t( false !== strpos( $css, 'margin-left: calc(-1 * var(--rankweb-wp-pad)); margin-right: 0;' ) && false !== strpos( $css, '--rankweb-wp-pad: 20px;' ) && false !== strpos( $css, '--rankweb-wp-pad: 10px;' ), 'the bar bleeds out of #wpcontent padding (20 px and 10 px left, 0 right)' );
t( false !== strpos( $css, '--rankweb-topnav-inset: 18px;' ) && false !== strpos( $css, '--rankweb-topnav-inset: 6px;' ), 'the wordmark text starts where the page title starts (WordPress\'s own .wrap margin): 18 px from 783 px up, 6 px at 782 px and below' );
t( false !== strpos( $css, '@media (max-width: 1038px) {' ) && false !== strpos( $css, '@media (max-width: 914px) {' ), 'the tabs switch to the Menu button at 1038 px and below (menu open) and 914 px and below (menu folded): the row needs 812 px, measured, plus 52 px for the SEO Score ring, with 15 px to spare' );
t( 1 === preg_match( '/body\\.pw-ui \\.rankweb-topnav \\{[^}]*\\}/', $css, $m ) && false === strpos( $m[0], 'border-radius' ), 'the bar has no radius (a full-width band)' );
t( 1 === preg_match( '/@media \\(max-width: (\\d+)px\\) \\{\\s*body\\.pw-ui:not\\(\\.folded\\) \\.rankweb-topnav \\{ flex-wrap: wrap; \\}/', $css, $bo ) && 1 === preg_match( '/@media \\(max-width: (\\d+)px\\) \\{\\s*body\\.pw-ui\\.folded \\.rankweb-topnav \\{ flex-wrap: wrap; \\}/', $css, $bf ) && (int) $bo[1] - (int) $bf[1] === 124, 'the Menu breakpoints: menu open and menu folded, 124 px apart (the WordPress menu is 160 px open, 36 px folded)' );
$narrow = strpos( $css, '@media (max-width: 600px) {' . "\n" . '  body.pw-ui .rankweb-topnav { margin-top' );
t( false !== $narrow && false !== strpos( $css, 'margin-top: var(--rankweb-adminbar-h); }', $narrow ) && false !== strpos( $css, '#wpcontent:has(> .rankweb-topnav) > #wpbody { padding-top: 0; }', $narrow ) && false !== strpos( $css, '#wpcontent:has(> .rankweb-topnav) { display: flow-root; }', $narrow ), 'at 600 px and below the bar takes the admin bar offset, #wpbody gives up its padding, and the wrapper is a flow-root' );
t( false !== strpos( $css, 'body.pw-ui .rankweb-topnav { position: sticky; top: 0; z-index: 50; }', (int) $narrow ), 'the bar is sticky on phones' );
t( false !== strpos( $css, 'body.pw-ui .rankweb-topnav__rank { color: var(--rankweb-gray-0); }' ) && false !== strpos( $css, 'body.pw-ui .rankweb-topnav__web { color: var(--rankweb-gray-400); }' ) && false !== strpos( $css, '--rankweb-fs-brand: 1.07rem;' ), 'the wordmark: rank in gray-0, web in gray-400, 1.07rem' );
t( false !== strpos( $css, '.rankweb-topnav.is-js .rankweb-topnav__sub { display: none; }' ) && false !== strpos( $css, 'body.pw-ui .rankweb-topnav__sub { display: none;' ), 'the drop-down lists are closed until opened, with or without a script' );
t( false !== strpos( $css, '.rankweb-topnav:not(.is-js) .rankweb-topnav__group:focus-within .rankweb-topnav__sub' ) && false !== strpos( $css, '.rankweb-topnav:not(.is-js) .rankweb-topnav__group:hover .rankweb-topnav__sub' ), 'without a script a group shows its children in a panel on focus-within or hover' );
t( false !== strpos( $css, '@keyframes rankweb-nav-in { from { opacity: 0; } to { opacity: 1; } }' ) && 1 === preg_match( '/@media \(prefers-reduced-motion: reduce\) \{[^}]*rankweb-topnav__sub[^}]*animation: none/', $css ), 'the drop-down opens with opacity only, and not under reduced motion' );

// The script: keyboard, pointer and focus.
t( false !== strpos( $js, "'ArrowDown'" ) && false !== strpos( $js, "'ArrowUp'" ) && false !== strpos( $js, "'Escape'" ) && false !== strpos( $js, "'focusout'" ) && false !== strpos( $js, "'Home'" ) && false !== strpos( $js, "'End'" ) && false !== strpos( $js, 'aria-expanded' ), 'the drop-downs: Escape, arrow keys, Home and End, focus leaving the group, aria-expanded' );
t( false !== strpos( $js, 'p.focus();' ) && false !== strpos( $js, 'btn.focus();' ), 'Escape returns focus to the parent or the Menu button' );
t( false !== strpos( $js, "d.addEventListener('click'" ) && false !== strpos( $js, '!groups[i].contains(e.target)' ), 'a click outside closes an open group' );
t( false !== strpos( $js, "'pointerenter'" ) && false !== strpos( $js, "'pointerleave'" ) && false !== strpos( $js, "if (held) { return; }" ), 'hover opens a drop-down with a mouse on the desktop row, and never closes one the keyboard or a click opened' );

echo $fails ? "\n$fails failed\n" : "\nall ok\n";
// The SEO Score ring at the right end of the bar.
$ring = rankweb_topnav_score_html( array( 'score' => 72, 'count' => 5 ) );
t( 1 === preg_match( '#stroke-dasharray="72 100"#', $ring ) && false !== strpos( $ring, '>72</text>' ), 'the ring fills to the score with the number in the middle' );
t( false !== strpos( $ring, 'rankweb-topnav__score--ok' ) && false !== strpos( $ring, 'out of 100, the average of 5 scored items' ), 'the band and the accessible name say the score and how many items' );
t( false !== strpos( rankweb_topnav_score_html( array( 'score' => 91, 'count' => 1 ) ), 'score--good' ) && false !== strpos( rankweb_topnav_score_html( array( 'score' => 30, 'count' => 2 ) ), 'score--bad' ), 'good from 80, bad under 50' );
$none = rankweb_topnav_score_html( array( 'score' => null, 'count' => 0 ) );
t( false === strpos( $none, 'score-arc' ) && false !== strpos( $none, '>–</text>' ) && false !== strpos( $none, 'no item scored yet' ), 'no scored item: an empty ring and a dash, no made-up number' );
t( '' === rankweb_topnav_score_html(), 'nothing prints when the SEO Score is not loaded' );
t( false === strpos( rankweb_topnav_score_html( array( 'score' => 250, 'count' => 1 ) ), 'dasharray="250' ), 'a score above 100 is held at 100' );


// Modules is a tab of Settings (19 Dec 2026): the old address opens it, and the Settings tab bar lists it.
t( false !== strpos( bar_for( 'settings' ), 'tab=modules' ), 'Settings\' drop-down lists Modules' );

// The drop-down heads its tools by group: Content, then Site, and the heading is not a link.
$tools_html = $bar;
t( false !== strpos( $tools_html, 'rankweb-topnav__sub-head' ) && false !== strpos( $tools_html, '>Content<' ) && false !== strpos( $tools_html, '>Site<' ), 'the Tools drop-down heads Content and Site' );

// The "?" help tip: one button, its sentence in a tooltip, the two linked by aria-describedby; nothing without a sentence.
$tip = rankweb_help( 'Explains the screen.' );
preg_match( '/aria-describedby="([^"]+)"/', $tip, $m );
t( isset( $m[1] ) && false !== strpos( $tip, 'role="tooltip" id="' . $m[1] . '"' ), 'the help button is linked to its tooltip by aria-describedby' );
t( false !== strpos( $tip, '>?</button>' ) && false !== strpos( $tip, 'Explains the screen.' ), 'the help tip is a "?" button with the sentence in the tooltip' );
t( '' === rankweb_help( '' ), 'no help tip without a sentence' );
t( false !== strpos( rankweb_screen_header( 'transport', 'Transport', array(), '', 'Copies fields.' ), 'rankweb-help' ), 'the screen header carries the help tip beside the title' );
t( false === strpos( rankweb_screen_header( 'transport', 'Transport' ), 'rankweb-help' ), 'a screen with no help has no tip' );

exit( $fails ? 1 : 0 );
