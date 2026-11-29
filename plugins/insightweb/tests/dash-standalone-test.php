<?php
/**
 * InsightWeb's SEO dashboard box draws its own cards and bars: with no Kits Core function defined the box still prints
 * them, no kits_dash_* call is left in the plugin, and the widget id (insightweb_dashboard) has no aw_ prefix.
 *
 * Usage: php plugins/insightweb/tests/dash-standalone-test.php
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) && 'cli' === PHP_SAPI ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.EscapeOutput, Universal.Files.SeparateFunctionsFromOO, Squiz.Commenting, WordPress.WP.AlternativeFunctions -- a command-line test with WordPress stubs.
$GLOBALS['iw_actions'] = array();
$GLOBALS['iw_widgets'] = array();
function add_action( $tag, $fn ) {
	$GLOBALS['iw_actions'][ $tag ][] = $fn;
}
function wp_add_dashboard_widget( $id, $name, $cb ) {
	$GLOBALS['iw_widgets'][ $id ] = $cb;
}
function current_user_can() {
	return true;
}
function insightweb_si_cap() {
	return 'manage_options';
}
function insightweb_si_ready() {
	return true;
}
function insightweb_si_table() {
	return 't';
}
function insightweb_si_url() {
	return 'https://example.test/si';
}
function insightweb_si_runs() {
	return array();
}
function insightweb_si_sources() {
	return array( 'gsc' => array( 'label' => 'Search Console' ) );
}
function insightweb_si_run_problem() {
	return '';
}
function insightweb_si_rising_blocked() {
	return false;
}
function insightweb_si_stale() {
	return false;
}
function insightweb_si_nf_is_test() {
	return false;
}
function insightweb_si_final_path( $p ) {
	return $p;
}
function untrailingslashit( $p ) {
	return rtrim( $p, '/' );
}
function get_user_meta() {
	return '';
}
function get_current_user_id() {
	return 1;
}
function wp_create_nonce() {
	return 'n';
}
function add_query_arg( $a, $u ) {
	return $u . '?' . http_build_query( $a );
}
function admin_url( $p = '' ) {
	return 'https://example.test/wp-admin/' . $p;
}
function wp_date( $f, $ts = null ) {
	return gmdate( $f, $ts ?? 0 );
}
function __( $t ) {
	return $t;
}
function esc_html__( $t ) {
	return $t;
}
function esc_attr__( $t ) {
	return $t;
}
function esc_html( $t ) {
	return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' );
}
function esc_attr( $t ) {
	return esc_html( $t );
}
function esc_url( $t ) {
	return (string) $t;
}
function number_format_i18n( $n ) {
	return number_format( (float) $n );
}
/** A database that has Search Console rows for 56 days ending 2026-11-26. */
class Iw_Fake_Db {
	public function prepare( $q ) {
		return $q;
	}
	public function get_var() {
		return '2026-11-26';
	}
	public function get_results( $q ) {
		if ( false !== strpos( $q, "metric = 'nf'" ) ) {
			return array();
		}
		$out = array();
		$end = new DateTimeImmutable( '2026-11-26', new DateTimeZone( 'UTC' ) );
		for ( $n = 55; $n >= 0; $n-- ) {
			$out[] = (object) array( 'd' => $end->modify( "-$n days" )->format( 'Y-m-d' ), 'c' => 10 + $n, 'i' => 100 + $n );
		}
		return $out;
	}
}
$GLOBALS['wpdb'] = new Iw_Fake_Db();
define( 'INSIGHTWEB_VERSION', '0' );

$fails = 0;
$chk   = function ( $ok, $msg ) use ( &$fails ) {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $msg . "\n";
	if ( ! $ok ) {
		++$fails;
	}
};

$chk( ! function_exists( 'kits_dash_cards' ) && ! function_exists( 'kits_dash_bars' ), 'Kits Core functions are undefined in this run' );
if ( ! function_exists( 'add_filter' ) ) { function add_filter() {} }
if ( ! function_exists( 'esc_attr' ) ) { function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); } }
if ( ! function_exists( 'esc_url' ) ) { function esc_url( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); } }
if ( ! function_exists( 'wp_strip_all_tags' ) ) { function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); } }
if ( ! function_exists( 'number_format_i18n' ) ) { function number_format_i18n( $n, $d = 0 ) { return number_format( (float) $n, $d ); } }
require_once dirname( __DIR__ ) . '/includes/insightweb-icons.php';
require_once dirname( __DIR__ ) . '/includes/insightweb-ui.php';
require dirname( __DIR__ ) . '/includes/search-insights/dashboard.php';
foreach ( $GLOBALS['iw_actions']['wp_dashboard_setup'] as $fn ) {
	$fn();
}
$chk( array( 'insightweb_dashboard' ) === array_keys( $GLOBALS['iw_widgets'] ), 'one widget, id insightweb_dashboard (no aw_ prefix)' );
ob_start();
( $GLOBALS['iw_widgets']['insightweb_dashboard'] )();
$html = ob_get_clean();
$chk( false !== strpos( $html, 'class="insightweb-dash-cards"' ) && 2 === substr_count( $html, 'class="insightweb-dash-card"' ), 'cards, not a plain list: clicks and impressions only (the zero 404 and source cards are hidden)' );
$chk( false !== strpos( $html, 'insightweb-dash-delta' ), 'the change against the window before is shown' );
$chk( false !== strpos( $html, 'class="insightweb-dash-chart"' ) && false !== strpos( $html, '<svg' ) && false !== strpos( $html, 'insightweb-mark-bar' ), 'clicks per day bars are drawn without Kits Core' );
$chk( false === strpos( $html, '<ul><li>' ), 'no plain-list fallback' );
$css = insightweb_dash_css();
$chk( false !== strpos( $css, '.insightweb-dash-card{' ) && false !== strpos( $css, '#insightweb_dashboard{' ) && is_file( dirname( __DIR__ ) . '/assets/dashboard.css' ) && false !== strpos( (string) file_get_contents( dirname( __DIR__ ) . '/assets/dashboard.css' ), '#insightweb_dashboard {' ), 'own CSS for the cards and the box, and the shared tokens scoped to the box (assets/dashboard.css)' );

// No Kits Core call and no aw_ widget id or selector anywhere in the plugin's PHP.
$bad = array();
$it  = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( dirname( __DIR__ ), FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $f ) {
	if ( 'php' !== $f->getExtension() || false !== strpos( $f->getPathname(), '/tests/' ) ) {
		continue;
	}
	if ( preg_match( '/kits_dash_|aw-dash-|aw_seo_dashboard|wp_add_dashboard_widget\(\s*[\'"]aw_/', (string) file_get_contents( $f->getPathname() ) ) ) {
		$bad[] = $f->getPathname();
	}
}
$chk( ! $bad, 'no kits_dash_*, aw-dash-*, aw_seo_dashboard in the plugin' . ( $bad ? ': ' . implode( ', ', $bad ) : '' ) );

echo $fails ? "FAILED ($fails)\n" : "OK\n";
exit( $fails ? 1 : 0 );
