<?php
/**
 * Overview status cards say a thing once (18 Dec 2026). "Last Search Console import" showed Never in large type, then a Never pill, then the reason; "Daily jobs" showed
 * "1 needs attention" twice. The pill is gone: the card carries its tone (error or warning) and colours its value from the state token.
 *
 * Usage: php plugins/insightweb/tests/health-card-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test.
$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }
$dir  = dirname( __DIR__ );
$top  = (string) file_get_contents( $dir . '/admin/sections/overview/top.php' );
$comp = (string) file_get_contents( $dir . '/admin/components.php' );
$css  = (string) file_get_contents( dirname( $dir, 2 ) . '/tools/build/vanilla-css/extras/insightweb.admin.css' );

preg_match( '/function insightweb_overview_health_html.*?^}/ms', $top, $m );
$fn = $m[0] ?? '';
t( '' !== $fn && false === strpos( $fn, 'insightweb_pill(' ), 'the health cards no longer print a pill that repeats the value' );
t( false !== strpos( $fn, 'insightweb_kpi(' ) && 1 === preg_match( '/insightweb_kpi\([^;]*\$tone/', $fn ), 'the tone goes to the card itself' );
if ( preg_match( '/^function insightweb_kpi\(.*?^}/ms', $comp, $k ) ) {
	if ( ! function_exists( 'esc_html' ) ) { function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); } }
	if ( ! function_exists( 'insightweb_icon' ) ) { function insightweb_icon( $n ) { return ''; } }
	eval( $k[0] );
	$err = insightweb_kpi( 'Last import', 'refresh', 'Never', '', 'error' );
	$non = insightweb_kpi( 'Clicks', 'click', '1,200' );
	t( false !== strpos( $err, 'class="insightweb-kpi insightweb-kpi--error"' ), 'a tone adds a modifier class to the card' );
	t( false !== strpos( $non, 'class="insightweb-kpi"' ), 'no tone, no modifier' );
	t( false === strpos( insightweb_kpi( 'x', 'y', 'z', '', 'bogus' ), 'bogus' ), 'an unknown tone is ignored' );
}
t( 1 === preg_match( '#\.insightweb-kpi--error \.insightweb-kpi__value \{ color: var\(--insightweb-error-text\); \}#', $css ), 'error: the value takes the error text token' );
t( 1 === preg_match( '#\.insightweb-kpi--warning \.insightweb-kpi__value \{ color: var\(--insightweb-warning-text\); \}#', $css ), 'warning: the value takes the warning text token' );
echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
