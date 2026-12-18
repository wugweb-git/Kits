<?php
/**
 * Overview status cards say a thing once (18 Dec 2026). "Last Search Console import" showed Never in large type, then a Never pill, then the reason; "Daily jobs" showed
 * "1 needs attention" twice. The pill is gone: the card carries its tone (error or warning) and colours its value from the state token.
 * Colour is not the only sign: a card with a tone also says its state in words ("Failed." or "Late.", the first words of the line under the
 * value) and shows a small decorative state icon beside its label. The word comes from the same decision as the tone (the run log's status:
 * insightweb_seo_dash_sources(), Failed or Late); the Needs attention alert uses the same word for each card it names.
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
	if ( ! function_exists( 'insightweb_icon' ) ) { function insightweb_icon( $n, $a = array() ) { return '<svg class="insightweb-ico insightweb-ico--' . $n . '" aria-hidden="true"></svg>'; } }
	eval( $k[0] );
	$err  = insightweb_kpi( 'Last import', 'refresh', 'Not yet', '<a href="#">Daily at 07:10</a>', 'error', 'Failed' );
	$late = insightweb_kpi( 'Daily jobs', 'checklist', '1 needs attention', '<span class="description">x</span>', 'warning', 'Late' );
	$non  = insightweb_kpi( 'Clicks', 'click', '1,200', '', '', 'Failed' );
	$notone = insightweb_kpi( 'Last import', 'refresh', 'Not yet', '', 'error' );
	t( false !== strpos( $err, 'class="insightweb-kpi insightweb-kpi--error"' ), 'a tone adds a modifier class to the card' );
	t( false !== strpos( $non, 'class="insightweb-kpi"' ), 'no tone, no modifier' );
	t( false === strpos( insightweb_kpi( 'x', 'y', 'z', '', 'bogus', 'Failed' ), 'bogus' ), 'an unknown tone is ignored' );
	// A card with a tone carries its state word in its text and its icon.
	t( 1 === preg_match( '#<span class="insightweb-kpi__delta"><strong class="insightweb-kpi__state">Failed\.</strong> <a href="\#">Daily at 07:10</a></span>#', $err ), 'error: the line under the value starts with "Failed." and then the existing line' );
	t( 1 === preg_match( '#<span class="insightweb-kpi__delta"><strong class="insightweb-kpi__state">Late\.</strong> <span class="description">x</span></span>#', $late ), 'warning: the line under the value starts with "Late." and then the existing line' );
	t( 1 === preg_match( '#<span class="insightweb-kpi__label"><svg class="insightweb-ico insightweb-ico--refresh"[^>]*></svg><span>Last import</span><span class="insightweb-kpi__stateico" aria-hidden="true"><svg class="insightweb-ico insightweb-ico--error" aria-hidden="true"></svg></span></span>#', $err ), 'error: a crossed-circle icon sits beside the label, hidden from assistive technology' );
	t( 1 === preg_match( '#<span>Daily jobs</span><span class="insightweb-kpi__stateico" aria-hidden="true"><svg class="insightweb-ico insightweb-ico--warning"#', $late ), 'warning: a triangle icon sits beside the label, hidden from assistive technology' );
	t( 1 === substr_count( $err, 'Not yet' ), 'the value is printed once' );
	// No tone: neither the word nor the icon, even when a word is handed in.
	t( false === strpos( $non, 'insightweb-kpi__state' ) && false === strpos( $non, 'Failed' ) && false === strpos( $non, 'insightweb-ico--error' ), 'no tone: no state word and no state icon' );
	// A tone with no word is not a toned card (colour alone is not a state).
	t( false === strpos( $notone, 'insightweb-kpi--error' ) && false === strpos( $notone, 'insightweb-kpi__stateico' ) && false === strpos( $notone, 'insightweb-kpi__state"' ), 'a tone with no state word is not shown as a state at all' );
}
// The word is decided with the tone, from the same status (insightweb_health_shape(): failed or late, the words the sources rows use).
$routes = (string) file_get_contents( $dir . '/includes/rest/routes.php' );
if ( ! function_exists( '__' ) ) { function __( $s ) { return $s; } }
if ( ! function_exists( '_n' ) ) { function _n( $a, $b, $n ) { return 1 === (int) $n ? $a : $b; } }
if ( ! function_exists( 'number_format_i18n' ) ) { function number_format_i18n( $n ) { return (string) $n; } }
if ( ! function_exists( 'wp_list_pluck' ) ) { function wp_list_pluck( $a, $k ) { return array_column( $a, $k ); } }
if ( ! function_exists( 'wp_date' ) ) { function wp_date( $f, $t = null ) { return gmdate( $f, (int) $t ); } }
if ( ! function_exists( 'insightweb_missing' ) ) { function insightweb_missing( $s ) { return 'Not yet'; } }
foreach ( array( 'insightweb_health_verdict', 'insightweb_import_tile_text', 'insightweb_health_shape' ) as $f ) {
	if ( preg_match( '/^function ' . $f . '\(.*?^}/ms', $routes, $fm ) ) { eval( $fm[0] ); }
}
if ( function_exists( 'insightweb_health_shape' ) ) {
	$src = fn( $name, $status, $problem ) => array( 'name' => $name, 'last' => 1700000000, 'status' => $status, 'problem' => $problem, 'why' => '' );
	$shape = fn( array $sources, string $gsc_state ) => insightweb_health_shape( $sources, array( 'ok' => 1700000000, 'error' => array(), 'info' => array() ), $gsc_state, array( 'settings' => 'https://x/s', 'overview' => 'https://x/o' ) );
	$tile  = fn( array $h, string $key ) => array_values( array_filter( $h['tiles'], fn( $t ) => $key === $t['key'] ) )[0] ?? array();
	$failed = $shape( array( $src( 'Search Console', 'failed', true ), $src( 'Bing', 'ok', false ) ), 'failed' );
	t( 'error' === $tile( $failed, 'import' )['tone'] && 'Failed' === ( $tile( $failed, 'import' )['state'] ?? null ), 'a failed import: tone error, state word Failed' );
	t( 'error' === $tile( $failed, 'jobs' )['tone'] && 'Failed' === ( $tile( $failed, 'jobs' )['state'] ?? null ), 'a failed source: the jobs card is error, state word Failed' );
	$late = $shape( array( $src( 'Search Console', 'late', true ), $src( 'Bing', 'ok', false ) ), 'late' );
	t( 'warn' === $tile( $late, 'import' )['tone'] && 'Late' === ( $tile( $late, 'import' )['state'] ?? null ), 'a late import: tone warn, state word Late' );
	t( 'warn' === $tile( $late, 'jobs' )['tone'] && 'Late' === ( $tile( $late, 'jobs' )['state'] ?? null ), 'only late sources: the jobs card is warn, state word Late' );
	$mixed = $shape( array( $src( 'Search Console', 'failed', true ), $src( 'Bing', 'late', true ) ), 'failed' );
	t( 'Failed' === ( $tile( $mixed, 'jobs' )['state'] ?? null ), 'a failed and a late source: the worst, Failed' );
	$ok = $shape( array( $src( 'Search Console', 'ok', false ), $src( 'Bing', 'ok', false ) ), 'ok' );
	t( '' === $tile( $ok, 'import' )['tone'] && '' === ( $tile( $ok, 'import' )['state'] ?? 'missing' ) && '' === $tile( $ok, 'jobs' )['tone'] && '' === ( $tile( $ok, 'jobs' )['state'] ?? 'missing' ), 'healthy: no tone and no state word on either card' );
} else {
	t( false, 'insightweb_health_shape could be loaded for the test' );
}

// The cards and the alert use the word.
preg_match( '/function insightweb_overview_attention_html.*?^}/ms', $top, $am );
$alert = $am[0] ?? '';
t( 1 === preg_match( "/\\\$t\\['state'\\]/", $fn ) && 1 === preg_match( '/insightweb_kpi\\([^;]*\\$state/', $fn ), 'the cards pass the state word to the card' );
t( 1 === preg_match( "/\\\$t\\['state'\\]/", $alert ), 'the Needs attention alert names each card with the same state word' );

t( 1 === preg_match( '#\.insightweb-kpi--error \.insightweb-kpi__value \{ color: var\(--insightweb-error-text\); \}#', $css ), 'error: the value takes the error text token' );
t( 1 === preg_match( '#\.insightweb-kpi--warning \.insightweb-kpi__value \{ color: var\(--insightweb-warning-text\); \}#', $css ), 'warning: the value takes the warning text token' );
t( 1 === preg_match( '#\.insightweb-kpi--error \.insightweb-kpi__stateico \{ color: var\(--insightweb-error-text\); \}#', $css ) && 1 === preg_match( '#\.insightweb-kpi--warning \.insightweb-kpi__stateico \{ color: var\(--insightweb-warning-text\); \}#', $css ), 'the state icon takes the state text token' );
echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
