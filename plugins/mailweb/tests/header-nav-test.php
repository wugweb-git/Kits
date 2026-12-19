<?php
/**
 * The MailWeb navigation bar and header: the bar holds exactly the current tab list (same slugs, order, labels and addresses),
 * one aria-current on the open tab, Settings as a drop-down of its screens (a button with aria-expanded and aria-controls), the
 * wordmark, the tab name as the page title on every tab, the meta line beside it, and the version in one quiet line at the
 * bottom, not in the header.
 *
 * Usage: php plugins/mailweb/tests/header-nav-test.php
 *
 * @package mailweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
if ( 'cli' !== PHP_SAPI ) {
	exit;
}
define( 'ABSPATH', '/' );
define( 'MAILWEB_VERSION', '3.9.0' );
define( 'MAILWEB_CAP', 'manage_mailweb' );
$GLOBALS['CAN']     = array( 'manage_mailweb' => true, 'manage_options' => true, 'install_plugins' => true );
$GLOBALS['OPTIONS'] = array();
$GLOBALS['STATE']   = array( 'configured' => true, 'label' => 'Hostinger', 'kind' => 'hostinger' );
$GLOBALS['PAUSED']  = false;
function __( $s ) { return $s; }
function _n( $one, $many, $n ) { return 1 === $n ? $one : $many; }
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
function get_option( $k, $d = false ) { return $GLOBALS['OPTIONS'][ $k ] ?? $d; }
function is_email( $s ) { return false !== strpos( (string) $s, '@' ); }
function mailweb_icon( $name, $args = array() ) { return '<svg class="mailweb-ico mailweb-ico--' . $name . '" aria-hidden="true"></svg>'; }
function mailweb_provider_state() { return $GLOBALS['STATE']; }
function mailweb_paused() { return $GLOBALS['PAUSED']; }
function apply_filters( $tag, $v ) { return ! empty( $GLOBALS['SKILLS_ON'] ) && 'mailweb_skills_enabled' === $tag ? true : $v; }
function mailweb_section_settings_sending() {} // the Site sending module is loaded.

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
header_nav_load( $root . '/includes/more-from-kits.php', array( 'mailweb_more_allowed', 'mailweb_more_rel', 'mailweb_more_tab' ) );
header_nav_load( $root . '/admin/components.php', array( 'mailweb_label', 'mailweb_tab_icon', 'mailweb_head_meta', 'mailweb_head_html', 'mailweb_foot_html' ) );
header_nav_load( $root . '/admin/tab-nav.php', array( 'mailweb_skills_enabled', 'mailweb_ui_url', 'mailweb_ui_tabs', 'mailweb_ui_current', 'mailweb_ui_settings_subs', 'mailweb_ui_nav_tree', 'mailweb_ui_tab_labels', 'mailweb_ui_tab_nav_html', 'mailweb_ui_nav_class', 'mailweb_ui_nav_link_html', 'mailweb_ui_nav_group_html' ) );

$fails = 0;
$count = 0;
function t( $ok, $name ) { global $fails, $count; ++$count; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

// Skills is off for now (owner, 19 Dec 2026). The bar is Inbox, Delivery (Overview, Email Logs), Settings, More from Kits.
$tabs = mailweb_ui_tabs( 'inbox' );
$tree = mailweb_ui_nav_tree( $tabs );
t( array( 'inbox', 'dashboard', 'settings', 'more' ) === array_column( $tree, 'key' ), 'the bar is Inbox, Delivery, Settings, More from Kits (Email Logs lives inside Delivery; no Skills while it is off)' );
$GLOBALS['SKILLS_ON'] = true;
t( array( 'inbox', 'dashboard', 'settings', 'skills', 'more' ) === array_column( mailweb_ui_nav_tree( mailweb_ui_tabs( 'inbox' ) ), 'key' ), 'the filter mailweb_skills_enabled turns the Skills tab back on' );
$GLOBALS['SKILLS_ON'] = false;
$labels = mailweb_ui_tab_labels( $tree );
t( array( 'inbox', 'dashboard', 'logs', 'settings', 'more' ) === array_keys( $labels ) && 'Overview' === $labels['dashboard'] && 'Email Logs' === $labels['logs'], 'every tab has a title: Overview and Email Logs are titled by their own names' );
$delivery = $tree[1];
t( 'delivery' === ( $delivery['group'] ?? '' ) && 'Delivery' === $delivery['label'] && array( 'dashboard', 'logs' ) === array_column( $delivery['children'], 'tab' ), 'Delivery is a group: Overview and Email Logs' );
$settings = $tree[2];
t( 'settings' === ( $settings['group'] ?? '' ) && array( '', 'provider', 'sending' ) === array_column( $settings['children'], 'sub' ), 'Settings is the one group: All settings, Mail provider, Site sending (the screens its Connections rows open)' );
t( 2 === count( array_filter( $tree, fn( $i ) => isset( $i['children'] ) ) ), 'two groups, Delivery and Settings: the other tabs stay single links' );

// The bar: one nav, one list, and each address exactly as today.
$bar = mailweb_ui_tab_nav_html( $tree, 'inbox' );
t( 1 === substr_count( $bar, '<nav ' ) && 1 === substr_count( $bar, 'id="mailweb-topnav-menu"' ), 'one navigation landmark and one list' );
foreach ( $tabs as $tb ) {
	t( false !== strpos( $bar, 'href="' . esc_url( $tb['url'] ) . '"' ), "the address of {$tb['slug']} is unchanged ({$tb['url']})" );
}
t( false !== strpos( $bar, 'href="' . esc_url( 'https://site.test/wp-admin/admin.php?page=mailweb-settings&sub=provider' ) . '"' ), 'Mail provider keeps its address (page=mailweb-settings&sub=provider)' );
t( false !== strpos( $bar, 'href="' . esc_url( 'https://site.test/wp-admin/admin.php?page=mailweb-settings&sub=sending' ) . '"' ), 'Site sending keeps its address (page=mailweb-settings&sub=sending)' );
t( false !== strpos( $bar, 'href="https://site.test/wp-admin/admin.php?page=mailweb-more"' ), 'More from Kits keeps its address (page=mailweb-more)' );
t( 0 === substr_count( $bar, 'href="#"' ) && 0 === substr_count( $bar, 'href=""' ), 'no link goes nowhere' );

// The wordmark: "mail" white, "web" grey, a link to the Inbox (the first screen).
t( false !== strpos( $bar, '<a class="mailweb-topnav__brand" href="' . esc_url( mailweb_ui_url( 'inbox' ) ) . '"><span class="mailweb-topnav__mail">mail</span><span class="mailweb-topnav__web">web</span></a>' ), 'the wordmark is the two spans (mail, web) and links to the Inbox' );
t( 1 === preg_match( '#<button type="button" class="mailweb-topnav__toggle" aria-expanded="false" aria-controls="mailweb-topnav-menu">#', $bar ), 'the Menu button controls the list' );

// Each tab with its icon.
foreach ( array( 'inbox' => 'inbox', 'more' => 'sparkles' ) as $k => $ico ) {
	t( 1 === preg_match( '#href="[^"]*' . preg_quote( esc_url( $k === 'more' ? 'page=mailweb-more' : explode( '?', mailweb_ui_url( $k ) )[1] ), '#' ) . '"[^>]*><svg class="mailweb-ico mailweb-ico--' . $ico . '"#', $bar ), "the $k tab carries its icon ($ico)" );
}

// The parent is a button with aria-expanded and aria-controls; the controlled list exists once.
preg_match_all( '#<button type="button" class="mailweb-topnav__link mailweb-topnav__parent(?: is-current)?" aria-expanded="false" aria-controls="([a-z0-9-]+)">#', $bar, $pm );
t( array( 'mailweb-topnav-sub-dashboard', 'mailweb-topnav-sub-settings' ) === array_map( fn( $x ) => str_replace( 'delivery', 'dashboard', $x ), $pm[1] ) || array( 'mailweb-topnav-sub-delivery', 'mailweb-topnav-sub-settings' ) === $pm[1], 'two parents (Delivery, Settings), each a button with aria-expanded="false" and aria-controls' );
t( 1 === substr_count( $bar, 'id="mailweb-topnav-sub-settings"' ), 'the parent controls a list that exists once in the bar' );
preg_match_all( '#<a class="mailweb-topnav__link mailweb-topnav__parent-link(?: is-current)?" href="([^"]+)"#', $bar, $fm );
t( array( esc_url( mailweb_ui_url( 'dashboard' ) ), esc_url( mailweb_ui_url( 'settings' ) ) ) === $fm[1], 'without a script each parent is a link to its first child (Overview, All settings)' );

// Current state: exactly one aria-current, on the open tab or Settings screen; the group holding it is current.
t( 1 === substr_count( $bar, 'aria-current="page"' ), 'exactly one aria-current in the bar (Inbox open)' );
t( 1 === preg_match( '#<a class="mailweb-topnav__link is-current" href="[^"]*page=mailweb"[^>]*aria-current="page"#', $bar ) && false === strpos( $bar, 'mailweb-topnav__group is-current' ), 'Inbox is current on its own, and no group is' );
foreach ( array( 'dashboard' => 'Overview', 'logs' => 'Email Logs' ) as $k => $lbl ) {
	$b = mailweb_ui_tab_nav_html( mailweb_ui_nav_tree( mailweb_ui_tabs( $k ) ), $k );
	t( 1 === substr_count( $b, 'aria-current="page"' ) && 1 === preg_match( '#<a class="mailweb-topnav__link is-current" href="[^"]*" aria-current="page">' . $lbl . '</a>#', $b ) && false !== strpos( $b, '<li class="mailweb-topnav__group is-current" data-group="delivery">' ), "one aria-current, on $lbl inside Delivery, and Delivery is current" );
}
foreach ( array( 'more' ) as $k ) {
	$b = mailweb_ui_tab_nav_html( mailweb_ui_nav_tree( mailweb_ui_tabs( $k ) ), $k );
	t( 1 === substr_count( $b, 'aria-current="page"' ) && 1 === preg_match( '#<a class="mailweb-topnav__link is-current" href="[^"]*"[^>]*aria-current="page"><svg class="mailweb-ico mailweb-ico--' . mailweb_tab_icon( $k ) . '"#', $b ), "one aria-current, on $k, when $k is open" );
}
foreach ( array( '' => 'page=mailweb-settings"', 'provider' => 'sub=provider"', 'sending' => 'sub=sending"' ) as $sub => $tail ) {
	$b = mailweb_ui_tab_nav_html( mailweb_ui_nav_tree( mailweb_ui_tabs( 'settings' ) ), 'settings', $sub );
	t( 1 === substr_count( $b, 'aria-current="page"' ) && 1 === preg_match( '#href="[^"]*' . preg_quote( $tail, '#' ) . ' aria-current="page"#', $b ) && false !== strpos( $b, '<li class="mailweb-topnav__group is-current" data-group="settings">' ), 'Settings ' . ( '' === $sub ? '(main)' : $sub ) . ': the group is current and its screen has the one aria-current' );
}

// With Skills off, More from Kits is the lighter promotional item, last, and starts the right-hand group.
t( false === strpos( $bar, 'page=mailweb-skills' ), 'no Skills link in the bar while it is off' );
t( 1 === preg_match( '#<li class="mailweb-topnav__promo mailweb-topnav__end"><a class="mailweb-topnav__link[^"]*" href="[^"]*page=mailweb-more"[^>]*>.*</a></li></ul></nav>$#', $bar ), 'More from Kits is the promotional item, last' );

// Who sees what: Settings only for manage_options, More only for install_plugins (the tab list decides; the bar follows it).
$GLOBALS['CAN'] = array( 'manage_mailweb' => true );
$b = mailweb_ui_tab_nav_html( mailweb_ui_nav_tree( mailweb_ui_tabs( 'inbox' ) ), 'inbox' );
t( false === strpos( $b, 'page=mailweb-settings' ) && false === strpos( $b, 'page=mailweb-more' ) && false === strpos( $b, 'mailweb-topnav-sub-settings' ), 'without manage_options and install_plugins the bar has no Settings and no More from Kits (Delivery stays)' );
$GLOBALS['CAN'] = array( 'manage_mailweb' => true, 'manage_options' => true, 'install_plugins' => true );

// The open tab from the address.
$cur = function ( $get ) { $_GET = $get; $r = mailweb_ui_current(); $_GET = array(); return $r; };
t( array( 'inbox', '' ) === $cur( array( 'page' => 'mailweb', 'uid' => '5' ) ), 'page=mailweb is the Inbox (a message too)' );
t( array( 'dashboard', '' ) === $cur( array( 'page' => 'mailweb-overview' ) ), 'page=mailweb-overview is the Dashboard' );
t( array( 'settings', 'provider' ) === $cur( array( 'page' => 'mailweb-settings', 'sub' => 'provider' ) ), 'page=mailweb-settings&sub=provider is Settings, Mail provider' );
t( array( 'settings', '' ) === $cur( array( 'page' => 'mailweb-settings', 'sub' => 'nonsense' ) ), 'an unknown sub is the main Settings screen' );
t( array( 'logs', '' ) === $cur( array( 'page' => 'mailweb-logs' ) ) && array( 'more', '' ) === $cur( array( 'page' => 'mailweb-more' ) ), 'Email Logs, Skills and More from Kits from their pages' );
t( array( '', '' ) === $cur( array( 'page' => 'other' ) ), 'another page is no tab' );

// The title is the tab name, on every tab.
foreach ( mailweb_ui_tab_labels( $tree ) as $key => $label ) {
	$h = mailweb_head_html( $label, $label );
	t( 1 === substr_count( $h, '<h1 class="mailweb-head__title">' . esc_html( $label ) . '</h1>' ) && false === strpos( $h, '>MailWeb</h1>' ), "page title on $key is its tab name" );
}

// Header: the meta line keeps the provider (and a pause, and the open screen when it is not the tab); no version.
$GLOBALS['OPTIONS']['mailweb_box_addresses'] = array( 'a@site.test', 'b@site.test', 'not-an-address' );
$head = mailweb_head_html( 'Inbox', 'Inbox' );
t( false !== strpos( $head, 'Hostinger: 2 mailboxes' ), 'the provider and its mailbox count stay beside the title' );
t( false === strpos( $head, '3.9.0' ) && false === strpos( $head, '<span>Inbox</span>' ), 'the header has no version, and no screen name that repeats the title' );
$GLOBALS['PAUSED'] = true;
$head = mailweb_head_html( 'Settings', 'Mail provider' );
t( false !== strpos( $head, '<span>Mail provider</span>' ) && false !== strpos( $head, 'Sending paused' ), 'a sub-screen (Mail provider) and a pause show in the meta line' );
$GLOBALS['STATE'] = array( 'configured' => false, 'label' => '', 'kind' => '' );
t( false !== strpos( mailweb_head_html( 'Dashboard', 'Dashboard' ), 'Not connected' ), 'with no provider the meta line says Not connected' );

// Footer: one quiet line with the version, at the bottom.
$foot = mailweb_foot_html();
t( '<p class="mailweb-foot"><span>v3.9.0</span></p>' === $foot, 'the footer line has the version' );
t( false === strpos( $foot, '<h1' ) && false === strpos( $foot, 'mailweb-topnav' ), 'the footer is not a heading and not the bar' );

// Placement and wiring, in the source files.
$nav    = (string) file_get_contents( $root . '/admin/tab-nav.php' );
$comp   = (string) file_get_contents( $root . '/admin/components.php' );
$css    = (string) file_get_contents( $root . '/../../tools/build/vanilla-css/extras/mailweb.admin.css' );
$built  = (string) file_get_contents( $root . '/assets/admin.css' );
$js     = (string) file_get_contents( $root . '/assets/js/mailweb-nav.js' );
t( 1 === preg_match( "/add_action\\(\\s*'in_admin_header',\\s*'mailweb_ui_bar'/", $nav ), 'the bar is registered on the admin header hook (under the admin bar, above the notices)' );
t( false !== strpos( $nav, "'assets/js/mailweb-nav.js'" ), 'the bar\'s script is enqueued on MailWeb\'s screens' );
$open = substr( $comp, (int) strpos( $comp, 'function mailweb_screen_open' ) );
$open = substr( $open, 0, (int) strpos( $open, "\n}\n" ) );
t( false === strpos( $open, 'nav-tab' ) && false !== strpos( $open, 'mailweb_head_html' ) && strpos( $open, 'mailweb_head_html' ) < strpos( $open, 'wp-header-end' ), 'the screen prints no WordPress tab row; the title comes before the notice marker' );
$close = substr( $comp, (int) strpos( $comp, 'function mailweb_screen_close' ) );
t( strpos( $close, 'mailweb_foot_html' ) < strpos( $close, "echo '</div>'" ), 'the footer line closes every screen, inside .wrap' );
t( false === strpos( $bar, 'wp-header-end' ), 'the bar does not carry the notice marker' );
t( false !== strpos( $built, '/* ---------- Header and navigation bar (the same bar as InsightWeb\'s) ---------- */' ), 'assets/admin.css is regenerated from the extras file' );
// The lengths are written with tokens; px() reads one declaration of the bar inside a media query and works it out from the token values.
preg_match_all( '/--mailweb-(space-[a-z0-9]+|bw): (\d+)px;/', $built, $tm );
$tokens = array_combine( $tm[1], array_map( 'intval', $tm[2] ) );
$px     = function ( string $media, string $prop ) use ( $css, $tokens ) {
	if ( ! preg_match( '/@media \(' . preg_quote( $media, '/' ) . '\) \{ body\.pw-ui \.mailweb-topnav \{[^}]*?' . preg_quote( $prop, '/' ) . ': ([^;]+);/', $css, $mm ) && ! preg_match( '/@media \(' . preg_quote( $media, '/' ) . '\) \{\n  body\.pw-ui \.mailweb-topnav \{ ' . preg_quote( $prop, '/' ) . ': ([^;]+);/', $css, $mm ) ) {
		return null;
	}
	$expr = preg_replace_callback( '/var\(--mailweb-([a-z0-9-]+)\)/', fn( $v ) => (string) ( $tokens[ $v[1] ] ?? 'x' ), str_replace( 'calc', '', $mm[1] ) );
	return preg_match( '/^[\d\s+\-*()]+$/', $expr ) ? eval( 'return ' . $expr . ';' ) : null;
};
t( -20 === $px( 'min-width: 783px', 'margin-left' ) && -10 === $px( 'max-width: 782px', 'margin-left' ) && false !== strpos( $css, 'margin-right: 0; } }' ), 'the bar bleeds out of #wpcontent padding (20 px and 10 px left, 0 right)' );
t( 1 === preg_match( '/body\.pw-ui \.mailweb-topnav \{[^}]*\}/', $css, $m ) && false === strpos( $m[0], 'border-radius' ) && false !== strpos( $m[0], 'background: var(--mailweb-gray-900)' ), 'the bar is a dark full-width band with no radius' );
t( false !== strpos( $css, '.mailweb-topnav__mail { color: var(--mailweb-gray-0); }' ) && false !== strpos( $css, '.mailweb-topnav__web { color: var(--mailweb-gray-400); }' ), 'the wordmark: mail in gray-0 (white), web in gray-400 (grey)' );
t( false === (bool) preg_match( '/#[0-9a-fA-F]{3,8}\b|rgba?\(/', substr( $css, (int) strpos( $css, 'Header and navigation bar' ) ) ), 'the bar\'s rules use tokens only (no colour written out)' );
t( 46 === $px( 'max-width: 600px', 'margin-top' ) && false !== strpos( $css, '#wpcontent:has(> .mailweb-topnav) { display: flow-root; }' ) && false !== strpos( $css, 'position: sticky; top: 0;' ), 'at 600 px and below the bar takes the admin bar offset and sticks to the top' );
t( 2 === substr_count( $css, '@media (max-width: 699px) {' ) && 1 === preg_match( '/@media \(max-width: 699px\) \{\n  body\.pw-ui \.mailweb-topnav \{ flex-wrap: wrap; \}/', $css ) && false === strpos( $css, '.folded' ), 'the Menu button takes over at 699 px and below (measured: the row needs 685 px there, 697 px from 783 px, where the plugin area is always wider, menu open or folded)' );
t( 18 === $px( 'min-width: 783px', 'padding-left' ) && 6 === $px( 'max-width: 782px', 'padding-left' ), 'the wordmark text starts where the page title starts: 18 px from 783 px up, 6 px at 782 px and below' );

// The drop-down script: keyboard, pointer and focus.
t( false !== strpos( $js, "'ArrowDown'" ) && false !== strpos( $js, "'Escape'" ) && false !== strpos( $js, "'focusout'" ) && false !== strpos( $js, "'Home'" ) && false !== strpos( $js, "'End'" ) && false !== strpos( $js, 'aria-expanded' ), 'the drop-down: Escape, arrow keys, Home and End, focus leaving the group, aria-expanded' );
t( false !== strpos( $js, "'pointerenter'" ) && false !== strpos( $js, "'pointerleave'" ) && false !== strpos( $js, "if (held) { return; }" ), 'hover opens it on the desktop row and never closes a panel the keyboard or a click opened' );
t( false !== strpos( $css, '.mailweb-topnav.is-js .mailweb-topnav__sub { display: none; }' ) && false !== strpos( $css, '.mailweb-topnav:not(.is-js) .mailweb-topnav__group:focus-within .mailweb-topnav__sub' ), 'with a script the list is closed until opened; without one it shows on focus or hover' );

echo $fails ? "\n$fails of $count failed\n" : "\nall $count ok\n";
exit( $fails ? 1 : 0 );
