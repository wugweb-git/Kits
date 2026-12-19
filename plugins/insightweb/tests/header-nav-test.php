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
function add_query_arg( $args, $url = null ) { if ( ! is_array( $args ) ) { $args = array( $args => $url ); $url = func_get_arg( 2 ); } return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args ); }
function wp_unslash( $s ) { return $s; }
function sanitize_key( $k ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $k ) ); }
function apply_filters( $tag, $value ) { if ( 'insightweb_skills_enabled' === $tag ) { return ! empty( $GLOBALS['SKILLS_ON'] ); } return 'insightweb_si_tabs' === $tag ? $GLOBALS['TABS'] : $value; }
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
header_nav_load( $root . '/admin/components.php', array( 'insightweb_label', 'insightweb_tab_icon', 'insightweb_head_connected', 'insightweb_settings_groups' ) );
header_nav_load( $root . '/admin/tab-nav.php', array( 'insightweb_si_url', 'insightweb_si_extra_tabs', 'insightweb_si_tab_all', 'insightweb_si_nav_tree', 'insightweb_si_tab_labels', 'insightweb_si_nav_class', 'insightweb_si_nav_link_html', 'insightweb_si_nav_group_html', 'insightweb_si_tab_nav_html' ) );
header_nav_load( $root . '/admin/header.php', array( 'insightweb_si_header_html', 'insightweb_si_footer_html' ) );
header_nav_load( $root . '/admin/pages/skills.php', array( 'insightweb_skills_enabled', 'insightweb_skills_tab_label' ) );

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

// The bar's tree: its groups, their order and their children. The tabs come from the same filter the screen reads.
// The switch on: the tab list is the other sources' tabs plus Skills, added by its own registration (the same call the filter makes).
$GLOBALS['SKILLS_ON'] = true;
$GLOBALS['TABS'] = insightweb_skills_tab_label( array( 'recommendations' => 'Recommendations', 'rising' => 'Trending', 'pages' => 'Pages', 'links' => 'Backlinks', 'clarity' => 'Clarity', 'server' => 'Server', 'checklist' => 'Check list', 'extra_tab' => 'Extra tab', 'more' => 'More from Kits' ) );
$tree = insightweb_si_nav_tree( insightweb_si_tab_all() );
$top  = array();
foreach ( $tree as $item ) { $top[] = $item['group'] ?? $item['key']; }
t( array( 'overview', 'keywords', 'rising', 'pages', 'recommendations', 'links', 'clarity', 'extra_tab', 'health', 'settings', 'more' ) === $top, 'the bar order: Overview, Keywords, Trending, Pages, Recommendations, Backlinks, Clarity, the filter\'s own tab, Site Health, Settings, More from Kits (Skills is inside Settings, not on the bar) (no Search group)' );
$kids = function ( $slug ) use ( $tree ) {
	foreach ( $tree as $item ) {
		if ( ( $item['group'] ?? '' ) === $slug ) {
			return array_map( function ( $c ) { return $c['key'] ?? $c['section']; }, $item['children'] );
		}
	}
	return null;
};
t( null === $kids( 'search' ), 'there is no Search group: Keywords, Trending and Pages are top-level items' );
$native = $GLOBALS['TABS'];
unset( $GLOBALS['TABS']['extra_tab'] );
$ten = insightweb_si_nav_tree( insightweb_si_tab_all() );
$GLOBALS['TABS'] = $native;
t( 10 === count( $ten ), 'the bar holds ten items (Overview, Keywords, Trending, Pages, Recommendations, Backlinks, Clarity, Site Health, Settings, More from Kits)' );
t( 2 === count( array_filter( $ten, function ( $i ) { return isset( $i['children'] ); } ) ), 'two of them are groups: Site Health and Settings' );
t( array( 'server', 'checklist' ) === $kids( 'health' ), 'Site Health holds Server and Check list, in that order' );
t( array( 'connections', 'schedule', 'numbers', 'import', 'reports', 'types', 'data', 'skills' ) === $kids( 'settings' ), 'Settings holds the seven sections in the owner\'s order, then Skills (its own screen) last' );
$sec_labels = array();
foreach ( $tree as $item ) { if ( ( $item['group'] ?? '' ) === 'settings' ) { foreach ( $item['children'] as $c ) { $sec_labels[] = $c['label']; } } }
t( array( 'Connections', 'Schedule', 'Numbers', 'Import', 'Reports and counting', 'Content types', 'Data', 'Skills' ) === $sec_labels, 'the Settings drop-down shows the section names as they are on the Settings page' );

// The flat list the screen title reads: every tab once, in bar order.
$labels = insightweb_si_tab_labels();
t( array( 'overview', 'keywords', 'rising', 'pages', 'recommendations', 'links', 'clarity', 'extra_tab', 'server', 'checklist', 'settings', 'skills', 'more' ) === array_keys( $labels ), 'every tab is listed once, in bar order (Skills still has its own title)' );

// The bar: one nav, one list, and each address exactly as today.
$bar = insightweb_si_tab_nav_html( $tree, 'keywords' );
t( 1 === substr_count( $bar, '<nav ' ) && 1 === substr_count( $bar, 'id="insightweb-topnav-menu"' ), 'one navigation landmark and one list' );
foreach ( array_keys( $labels ) as $k ) {
	t( false !== strpos( $bar, 'href="' . esc_url( insightweb_si_url( $k ) ) . '"' ), "the address of $k is unchanged (?page=insightweb&tab=$k)" );
}
foreach ( array( 'connections', 'schedule', 'numbers', 'import', 'reports', 'types', 'data' ) as $sec ) {
	t( false !== strpos( $bar, 'href="' . esc_url( add_query_arg( 'section', $sec, insightweb_si_url( 'settings' ) ) ) . '"' ), "the Settings address for $sec is the one the pill uses today (&section=$sec)" );
}

// Parents are buttons with aria-expanded and aria-controls; the controlled list exists once.
preg_match_all( '#<button type="button" class="insightweb-topnav__link insightweb-topnav__parent(?: is-current)?" aria-expanded="false" aria-controls="([a-z0-9-]+)"#', $bar, $pm );
t( 2 === count( $pm[1] ), 'two parents (Site Health, Settings), each a button with aria-expanded="false" and aria-controls' );
$ok_ids = true;
foreach ( $pm[1] as $id ) { $ok_ids = $ok_ids && 1 === substr_count( $bar, 'id="' . $id . '"' ); }
t( $ok_ids, 'each parent controls a list that exists once in the bar' );
t( 0 === substr_count( $bar, 'href="#"' ) && 0 === substr_count( $bar, 'href=""' ), 'no link goes nowhere' );

// Without a script the parent is a link to its first child; the children are in the markup, so they stay reachable.
preg_match_all( '#<a class="insightweb-topnav__link insightweb-topnav__parent-link(?: is-current)?" href="([^"]+)"#', $bar, $fm );
t( $fm[1] === array( esc_url( insightweb_si_url( 'server' ) ), esc_url( insightweb_si_url( 'settings' ) ) ), 'without a script each parent is a link to its first child (Server, Settings)' );

// Current state: the parent when a child is open, the child with aria-current, and the title names the child.
t( 1 === substr_count( $bar, 'aria-current="page"' ), 'exactly one aria-current in the bar' );
t( 0 === substr_count( $bar, 'insightweb-topnav__group is-current' ), 'no group is current while Keywords is open: it is a top-level item' );
t( 1 === preg_match( '#<a class="insightweb-topnav__link is-current" href="[^"]*tab=keywords"[^>]*aria-current="page"#', $bar ), 'the open item (Keywords) has aria-current="page"' );
$bar_r = insightweb_si_tab_nav_html( $tree, 'rising' );
t( 1 === preg_match( '#<a class="insightweb-topnav__link is-current" href="[^"]*tab=rising" aria-current="page">.*?Trending</a>#', $bar_r ), 'the Trending item is labelled Trending, at the address ?tab=rising, and has aria-current when open' );
t( 1 === preg_match( '#tab=keywords"[^>]*>.*?ico--search.*?Keywords#', $bar ) && 1 === preg_match( '#tab=rising"[^>]*>.*?ico--trending-up.*?Trending#', $bar ) && 1 === preg_match( '#tab=pages"[^>]*>.*?ico--file-text.*?Pages#', $bar ), 'Keywords, Trending and Pages keep the icons they had in the Search panel' );
t( false === strpos( $bar, 'Rising' ) && false === strpos( $bar, '>Search<' ), 'the bar says neither Rising nor Search' );
$bar_s = insightweb_si_tab_nav_html( $tree, 'settings', 'schedule' );
t( 1 === preg_match( '#<li class="insightweb-topnav__group is-current" data-group="settings">#', $bar_s ) && 1 === preg_match( '#<a class="insightweb-topnav__link is-current" href="[^"]*section=schedule"[^>]*aria-current="page"#', $bar_s ), 'Settings and its open section (Schedule) are current; the section has aria-current' );
$bar_d = insightweb_si_tab_nav_html( $tree, 'settings' );
t( 1 === preg_match( '#href="[^"]*section=connections"[^>]*aria-current="page"#', $bar_d ), 'Settings with no section shows Connections as the open section' );
$bar_c = insightweb_si_tab_nav_html( $tree, 'clarity' );
t( 1 === preg_match( '#<a class="insightweb-topnav__link is-current" href="[^"]*tab=clarity"[^>]*aria-current="page"#', $bar_c ) && 0 === substr_count( $bar_c, 'insightweb-topnav__group is-current' ), 'a top-level tab is current on its own, and no group is' );

// Skills is the last entry of the Settings drop-down, set apart from the seven sections (its own screen, not a section); More from Kits is the lighter promotional item, last on the bar.
t( 0 === preg_match( '#<li class="insightweb-topnav__end"#', $bar ) && 0 === preg_match( '#</li><li><a class="insightweb-topnav__link[^"]*" href="[^"]*tab=skills"#', $bar ), 'Skills is no longer an item of the bar' );
t( 1 === preg_match( '#section=data"[^>]*>Data</a></li><li class="insightweb-topnav__sub-end"><a class="insightweb-topnav__link[^"]*" href="[^"]*tab=skills"[^>]*>.*?Skills</a></li></ul></li><li class="insightweb-topnav__promo">#', $bar ), 'Skills is the last entry of the Settings drop-down, after Data, set apart by its own class, and More from Kits follows the group' );
t( 1 === preg_match( '#<li class="insightweb-topnav__promo"><a class="insightweb-topnav__link[^"]*" href="[^"]*tab=more"#', $bar ), 'More from Kits is the promotional item, last' );
$bar_k = insightweb_si_tab_nav_html( $tree, 'skills' );
t( 1 === preg_match( '#<li class="insightweb-topnav__group is-current" data-group="settings">#', $bar_k ), 'on the Skills screen the Settings group is the current one' );
t( 1 === preg_match( '#<button type="button" class="insightweb-topnav__link insightweb-topnav__parent is-current"[^>]*aria-current="true">Settings#', $bar_k ), 'the Settings button carries aria-current="true" on the Skills screen' );
t( 1 === substr_count( $bar_k, 'aria-current="page"' ) && 1 === preg_match( '#<li class="insightweb-topnav__sub-end"><a class="insightweb-topnav__link is-current" href="[^"]*tab=skills" aria-current="page">#', $bar_k ), 'exactly one aria-current="page" on the Skills screen: the Skills entry' );
t( 1 === preg_match( '#insightweb-topnav__parent is-current".*?Settings<span[^>]*>[^<]*Skills#s', $bar_k ), 'the narrow Menu names the open entry beside the group (Settings, Skills)' );
t( 0 === substr_count( insightweb_si_tab_nav_html( $tree, 'settings', 'data' ), 'tab=skills" aria-current' ), 'Skills is not marked current on the Settings screen' );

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
t( false !== strpos( $css, '@media (max-width: 1154px) {' ) && false !== strpos( $css, '@media (max-width: 1030px) {' ) && false === strpos( $css, '@media (max-width: 1298px) {' ) && false === strpos( $css, '@media (max-width: 1174px) {' ), 'the tabs switch to the Menu button at 1154 px and below (menu open) and 1030 px and below (menu folded): the ten items with the icons off need 994 px, so the row fits from 1155 px and 1031 px with 1 px to spare' );
// The compact tier (18 Dec 2026): between the full row (1299 px / 1175 px) and the Menu button the bar stays a row, with the same labels and the
// icons before the top-level labels off. Nothing is hidden: every label and route stays. Menu rows and drop-down children keep theirs.
t( false !== strpos( $css, '@media (min-width: 1155px) and (max-width: 1298px) {' ) && false !== strpos( $css, '@media (min-width: 1031px) and (max-width: 1174px) {' ), 'a compact tier keeps the row from 1155 px (menu open) and 1031 px (menu folded) up to the full row' );
t( 1 === preg_match( '#@media \(min-width: 1155px\) and \(max-width: 1298px\) \{\s*body\.pw-ui:not\(\.folded\) \.insightweb-topnav__list > li > a\.insightweb-topnav__link > \.insightweb-ico:first-child \{ display: none; \}#', $css ) && 1 === preg_match( '#@media \(min-width: 1031px\) and \(max-width: 1174px\) \{\s*body\.pw-ui\.folded \.insightweb-topnav__list > li > a\.insightweb-topnav__link > \.insightweb-ico:first-child \{ display: none; \}#', $css ), 'the compact tier hides only the icon before each top-level label, not the chevrons, the Menu button or the drop-down children' );

$narrow = strpos( $css, '@media (max-width: 600px) {' );
t( false !== $narrow && false !== strpos( $css, 'margin-top: 46px; }', $narrow ) && false !== strpos( $css, '#wpcontent:has(> .insightweb-topnav) { display: flow-root; }', $narrow ), 'at 600 px and below the bar sits 46 px down, and its wrapper is a flow-root so that margin cannot move the wrapper and the absolute admin bar inside it (the bar is at the top, under the admin bar)' );

// The drop-downs: a script opens and closes them from the keyboard, the mouse and focus; with no script every child stays in the markup.
$js = (string) file_get_contents( $root . '/assets/admin/insightweb-screen.js' );
t( false !== strpos( $js, "'ArrowDown'" ) && false !== strpos( $js, "'Escape'" ) && false !== strpos( $js, "'focusout'" ) && false !== strpos( $js, "'Home'" ) && false !== strpos( $js, "'End'" ) && false !== strpos( $js, 'aria-expanded' ), 'the drop-downs: Escape, arrow keys, Home and End, focus leaving the group, aria-expanded' );
t( false !== strpos( $js, "'pointerenter'" ) && false !== strpos( $js, "'pointerleave'" ) && false !== strpos( $js, "'mouse'" ) && false !== strpos( $js, 'hover' ), 'hover opens a drop-down with a mouse on the desktop row and closes after the pointer leaves, unless focus is inside' );
t( false !== strpos( $css, '.insightweb-topnav.is-js .insightweb-topnav__sub { display: none; }' ), 'with a script the drop-down lists are closed until opened' );
t( false !== strpos( $css, 'body.pw-ui .insightweb-topnav__sub { display: none;' ) && false === strpos( $css, 'insightweb-topnav__sub { display: contents' ), 'without a script the drop-down children are not in the row (no flat overflow)' );
t( false !== strpos( $css, '.insightweb-topnav:not(.is-js) .insightweb-topnav__group:focus-within .insightweb-topnav__sub' ) && false !== strpos( $css, '.insightweb-topnav:not(.is-js) .insightweb-topnav__group:hover .insightweb-topnav__sub' ), 'without a script a group shows its children in a panel on focus-within or hover' );
t( false !== strpos( $js, "if (held) { return; }" ) && false !== strpos( $js, "o.dataset.hover !== '1'" ), 'hover never closes a panel the keyboard or a click opened' );
t( false !== strpos( $css, '@keyframes insightweb-nav-in { from { opacity: 0; } to { opacity: 1; } }' ) && 1 === preg_match( '/@media \(prefers-reduced-motion: reduce\) \{[^}]*insightweb-topnav__sub[^}]*animation: none/', $css ), 'the drop-down opens with opacity only, and not under reduced motion' );

// Orientation: the open group's button says it holds the open page, and the narrow Menu can show the open section's name beside it.
$bar_h = insightweb_si_tab_nav_html( $tree, 'server' );
t( 1 === preg_match( '#<button type="button" class="insightweb-topnav__link insightweb-topnav__parent is-current" aria-expanded="false" aria-controls="insightweb-topnav-sub-health" aria-current="true">Site Health<span class="insightweb-topnav__where" aria-hidden="true">Server</span>#', $bar_h ), 'the Site Health button is aria-current="true" and names Server while Server is open' );
t( 1 === substr_count( $bar_h, 'aria-current="true"' ) && 1 === substr_count( $bar_h, 'insightweb-topnav__where"' ) && 0 === substr_count( $bar, 'aria-current="true"' ), 'only the open group carries aria-current="true" and a name beside it; none on a top-level item' );
t( 1 === preg_match( '#data-group="settings">.*?>Settings<span class="insightweb-topnav__where" aria-hidden="true">Schedule</span>#s', $bar_s ), 'the Settings button names the open section (Schedule)' );
t( 0 === substr_count( $bar_c, 'aria-current="true"' ) && 0 === substr_count( $bar_c, 'insightweb-topnav__where' ), 'a top-level tab leaves every group without a current mark or a name' );
t( false !== strpos( $css, '.insightweb-topnav__parent[aria-expanded="true"] .insightweb-ico { transform: rotate(180deg); }' ) && false !== strpos( $css, 'transition: transform 150ms ease-out' ), 'an open group turns its chevron over (transform only)' );
t( 2 === substr_count( $css, '.insightweb-topnav__group:not(.is-open) .insightweb-topnav__where { display: inline;' ), 'the narrow Menu shows the open section beside a closed group, with the menu open and folded' );
t( 1 === preg_match( '/@media \(forced-colors: active\) \{[^@]*text-decoration: underline;[^@]*border: 1px solid CanvasText;/s', $css ), 'forced colours: an underline and a border replace the box-shadow cues' );
t( 1 === preg_match( '/@media \(prefers-reduced-motion: reduce\) \{[^@]*insightweb-ico \{ transition: none; \}[^@]*is-pending::after \{ animation: none;/s', $css ), 'the turning chevron and the pending line stop under reduced motion' );
t( false !== strpos( $css, 'body.pw-ui.rtl .insightweb-topnav__toggle { margin-right: auto; margin-left: 0; }' ) && false !== strpos( $css, 'body.pw-ui.rtl .insightweb-topnav.is-js .insightweb-topnav__group.is-open .insightweb-topnav__sub' ) && false !== strpos( $css, 'inset -3px 0 0' ), 'right to left: the panel, the Menu button and the current-section bar mirror' );
t( false !== strpos( $js, "classList.add('is-pending')" ) && false !== strpos( $js, "'pageshow'" ) && false !== strpos( $js, 'e.defaultPrevented' ) && false !== strpos( $js, 'e.ctrlKey' ), 'a click on a tab marks the bar pending, skips modified and cancelled clicks, and clears on pageshow' );
// A brand name is never mirrored: the wordmark keeps "insight" before "web" in right-to-left, at every width.
t( 1 === preg_match( '/body\.pw-ui \.insightweb-topnav__brand \{[^}]*direction: ltr;[^}]*unicode-bidi: isolate;/', $css ) && false === strpos( $css, 'rtl .insightweb-topnav__brand' ), 'the wordmark is direction: ltr and isolated, with no right-to-left override, so it reads insightweb in RTL' );
// Right to left: WordPress pads #wpcontent on the right, so the bar's offset and the wordmark's inset move to the right too (else the bar sits 10 to 20 px off and the page is wider than the window).
t( false !== strpos( $css, '@media (min-width: 783px) { body.pw-ui.rtl .insightweb-topnav { margin-right: -20px; margin-left: 0; padding-right: 36px; padding-left: var(--insightweb-gap-loose); } }' ) && false !== strpos( $css, '@media (max-width: 782px) { body.pw-ui.rtl .insightweb-topnav { margin-right: -10px; margin-left: 0; padding-right: 18px; padding-left: var(--insightweb-gap-loose); } }' ), 'right to left: the bar takes WordPress\'s right padding offset (20 px, 10 px at 782 px and below) and the wordmark inset on the right' );
$built = (string) file_get_contents( $root . '/assets/admin.css' );
t( false !== strpos( $built, 'unicode-bidi: isolate' ) && false !== strpos( $built, '@keyframes insightweb-nav-wait' ) && false !== strpos( $built, '@media (forced-colors: active)' ) && false !== strpos( $built, 'body.pw-ui.rtl .insightweb-topnav__toggle' ), 'the built admin.css carries the same rules (gen-vanilla-css.py --check)' );

// The switch off (its default): the bar, the title list and the Settings drop-down hold no Skills; everything else is as it was.
$on_tabs              = $GLOBALS['TABS'];
$GLOBALS['SKILLS_ON'] = false;
$GLOBALS['TABS']      = insightweb_skills_tab_label( array_diff_key( $on_tabs, array( 'skills' => 1 ) ) );
$off_tree   = insightweb_si_nav_tree( insightweb_si_tab_all() );
$off_labels = insightweb_si_tab_labels();
$off_bar    = insightweb_si_tab_nav_html( $off_tree, 'keywords' );
t( ! array_key_exists( 'skills', $off_labels ) && false === strpos( $off_bar, 'tab=skills' ) && false === strpos( $off_bar, '>Skills<' ), 'switch off: the bar and the title list hold no Skills and no tab=skills address' );
$off_settings = null;
foreach ( $off_tree as $item ) {
	if ( ( $item['group'] ?? '' ) === 'settings' ) {
		$off_settings = array_map( function ( $c ) { return $c['key'] ?? $c['section']; }, $item['children'] );
	}
}
t( array( 'connections', 'schedule', 'numbers', 'import', 'reports', 'types', 'data' ) === $off_settings, 'switch off: Settings holds the seven sections and nothing after them' );
t( 1 === preg_match( '#section=data"[^>]*>Data</a></li></ul></li><li class="insightweb-topnav__promo">#', $off_bar ), 'switch off: Data is the last item of Settings and More from Kits is still last on the bar' );
t( array( 'overview', 'keywords', 'rising', 'pages', 'recommendations', 'links', 'clarity', 'extra_tab', 'server', 'checklist', 'settings', 'more' ) === array_keys( $off_labels ), 'switch off: the other tabs keep their order' );
$GLOBALS['TABS']      = $on_tabs;
$GLOBALS['SKILLS_ON'] = true;

echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
