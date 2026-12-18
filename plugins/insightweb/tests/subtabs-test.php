<?php
/**
 * One sub-tab component for every within-screen view switch (owner, 18 Dec 2026: the Pages | AI search switch was two plain links with a bar between
 * them and went unnoticed). The Settings group pills were the look he meant, so they become insightweb_subtabs_html() and the Pages switch uses it too.
 *
 * - Each item is a real link (it changes the address; it works with scripts off); the open one has aria-current and is-on; the row is a labelled group.
 * - Settings and Pages print through the one function; no plain-link view switch with a bar between the links is left in the admin pages.
 * - The open sub-tab is scrolled into view at phone width in either text direction (18 Dec 2026, review of PR 56): the old arithmetic used offsetLeft and
 *   clamped negatives to zero, but a right-to-left row scrolls through negative scrollLeft, so a later tab stayed off screen. The step now moves the row by
 *   the open tab's visual distance from the row's start edge, whichever way the text runs.
 * - The row is a different level from the filter pills under it: a rule under the row and room before what follows (position), same pill size as Settings.
 *
 * Usage: php plugins/insightweb/tests/subtabs-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test.
$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }
$root = dirname( __DIR__ );
$comp = (string) file_get_contents( $root . '/admin/components.php' );
$pg   = (string) file_get_contents( $root . '/admin/pages/pages.php' );
$css  = (string) file_get_contents( dirname( $root, 2 ) . '/tools/build/vanilla-css/extras/insightweb.admin.css' );

t( 1 === preg_match( '/^function insightweb_subtabs_html\(/m', $comp ), 'the component exists' );

if ( ! function_exists( 'esc_attr__' ) ) { function esc_attr__( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); } }
if ( ! function_exists( 'esc_attr' ) ) { function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); } }
if ( ! function_exists( 'esc_html' ) ) { function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); } }
if ( ! function_exists( 'esc_url' ) ) { function esc_url( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); } }
if ( ! function_exists( '__' ) ) { function __( $s, $d = '' ) { return $s; } }
if ( ! function_exists( 'add_query_arg' ) ) { function add_query_arg( $k, $v, $u ) { return $u . ( false === strpos( $u, '?' ) ? '?' : '&' ) . $k . '=' . $v; } }
if ( ! function_exists( 'insightweb_si_url' ) ) { function insightweb_si_url( $t ) { return 'admin.php?page=insightweb&tab=' . $t; } }
if ( ! function_exists( 'insightweb_settings_groups' ) ) { function insightweb_settings_groups() { return array( 'connections' => array( 'Connections' ), 'schedule' => array( 'Schedule' ), 'data' => array( 'Data' ) ); } }
preg_match( '/^function insightweb_subtabs_html\(.*?^}/ms', $comp, $a );
preg_match( '/^function insightweb_settings_tabs_html\(.*?^}/ms', $comp, $b );
if ( $a ) { eval( $a[0] ); }
if ( $b ) { eval( $b[0] ); }

if ( function_exists( 'insightweb_subtabs_html' ) ) {
	$h = insightweb_subtabs_html( 'Pages views', array( array( 'Pages', 'a?x=1&y=2', true ), array( 'AI search', 'b', false ) ) );
	t( 1 === preg_match( '/^<div class="insightweb-pills insightweb-subtabs" role="group" aria-label="Pages views">/', $h ), 'a labelled group with the pill row classes' );
	t( 2 === substr_count( $h, '<a ' ) && 0 === substr_count( $h, '<button' ), 'each item is a link' );
	t( 1 === substr_count( $h, 'aria-current=' ) && 1 === substr_count( $h, ' is-on' ), 'only the open one is marked' );
	t( 1 === preg_match( '/is-on" href="a\?x=1&amp;y=2" aria-current="[a-z]+">Pages</', $h ), 'the open one is the first, with its address escaped' );
	t( false === strpos( $h, '|' ), 'no bar between the items' );
	$s = insightweb_settings_tabs_html( 'schedule' );
	t( 0 === strpos( $s, '<div class="insightweb-pills insightweb-subtabs" role="group" aria-label="Settings groups">' ) && 3 === substr_count( $s, '<a ' ) && 1 === substr_count( $s, 'aria-current=' ), 'the Settings pills keep their markup through the component' );
}
t( false !== strpos( $comp, 'insightweb_subtabs_html(' ) && 1 === preg_match( '/function insightweb_settings_tabs_html.*?insightweb_subtabs_html\(/s', $comp ), 'Settings prints through the component' );
t( 1 === preg_match( '/insightweb_subtabs_html\([^\n]*\n\s*__\(\s*\'Pages views\'/', $pg ), 'Pages prints its view switch through the component' );
t( 0 === preg_match( '/<\/a> \| <a /', $pg ), 'Pages has no plain-link switch with a bar' );
// No other admin file prints links separated by a bar as a view switch.
$bar = array();
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/admin' ) ) as $f ) {
	if ( 'php' === $f->getExtension() && preg_match( '/<\/a> \| <a |<\/a> &#124; <a /', (string) file_get_contents( $f->getPathname() ) ) ) { $bar[] = basename( $f->getPathname() ); }
}
t( ! $bar, 'no link-bar-link view switch in admin/: ' . implode( ', ', $bar ) );
// Level: the row has a rule under it and room before the pills or table that follow.
t( 1 === preg_match( '/\.insightweb-subtabs\s*\{[^}]*border-bottom:\s*var\(--insightweb-bw\)\s+solid\s+var\(--insightweb-border\)/', $css ), 'the sub-tab row has a rule under it (a level above the filter pills)' );
t( 1 === preg_match( '/\.insightweb-subtabs\s*\{[^}]*padding-bottom:/', $css ) && 1 === preg_match( '/\.insightweb-subtabs\s*\{[^}]*margin-bottom:/', $css ), 'room under the rule before the next level' );
// The scroll step.
$js = (string) file_get_contents( $root . '/assets/admin/insightweb-screen.js' );
preg_match( '/function subtabs\(\) \{.*?\n\t\}/s', $js, $fn );
$fn = $fn[0] ?? '';
t( '' !== $fn, 'the subtabs() step is in the screen script' );
t( false === strpos( $fn, 'Math.max(0' ) && false === strpos( $fn, 'offsetLeft' ), 'no left-to-right arithmetic that clamps to zero' );
t( false !== strpos( $fn, 'getBoundingClientRect' ) && false !== strpos( $fn, "'rtl'" ), 'it reads the pill and row on screen and knows the text direction' );
t( 1 === preg_match( '/scrollLeft\s*\+=/', $fn ), 'it moves the row by the distance, so a negative RTL scrollLeft works' );
// The Sourcing keywords page writes no pills of its own: its sub-tab strip and its period switch use the component.
$sk = (string) file_get_contents( $root . '/admin/pages/sourcing-keywords.php' );
t( false === strpos( $sk, 'insightweb-pill' ) && false === strpos( $sk, 'insightweb-subtabs' ), 'sourcing-keywords.php has no pills markup of its own' );
t( 2 === substr_count( $sk, 'insightweb_subtabs_html(' ), 'its sub-tab strip and its period switch both call insightweb_subtabs_html()' );
echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
