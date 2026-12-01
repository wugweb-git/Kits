<?php
/**
 * Guard: InsightWeb names no campaign, event, date or wording of one site. With no filters the campaign tables and the GA4
 * notes are not shown, and no plugin string (includes/, src/, readme.txt; comments excluded) holds a site-only token.
 *
 * Usage: php plugins/insightweb/tests/no-tenant-content-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
$GLOBALS['F'] = array();
function add_filter( $t, $cb ) { $GLOBALS['F'][ $t ][] = $cb; }
function add_action() {}
function apply_filters( $t, $v ) { foreach ( $GLOBALS['F'][ $t ] ?? array() as $cb ) { $v = $cb( $v ); } return $v; }
function __( $s ) { return $s; }
function esc_html__( $s ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s ); }
function esc_url( $s ) { return (string) $s; }
function admin_url( $p = '' ) { return 'https://site.example/wp-admin/' . $p; }
function add_query_arg( $a, $u ) { return $u . '?' . http_build_query( $a ); }
function esc_sql( $s ) { return $s; }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function get_option( $k, $d = false ) { return $d; }
function wp_date( $f, $ts = null ) { return gmdate( 'j M Y', (int) $ts ); }
function number_format_i18n( $n ) { return (string) $n; }
function wp_list_pluck( $a, $k ) { return array_map( fn( $o ) => $o->$k, $a ); }
function wp_timezone() { return new DateTimeZone( 'UTC' ); }
function home_url( $p = '' ) { return 'https://site.example' . $p; }
function insightweb_si_ready() { return true; }
function insightweb_si_table( $n ) { return 'wp_' . $n; }
function insightweb_si_keep_days() { return 90; }
function insightweb_si_ref_merge( $rows ) { foreach ( $rows as $r ) { $r->label = $r->txt ?? ''; } return $rows; }
function insightweb_si_referrer_label( $t ) { return $t; }
function insightweb_si_ref_html( $t ) { return esc_html( $t ); }
function insightweb_si_final_path( $p ) { return $p; }
function insightweb_si_runs() { return array(); }
function insightweb_type( $r ) { return 'camp_type'; }
if ( ! function_exists( 'post_type_exists' ) ) { function post_type_exists( $t ) { return true; } }
if ( ! function_exists( 'wp_count_posts' ) ) { function wp_count_posts( $t ) { return (object) array( 'publish' => 1 ); } } // one published campaign
if ( ! function_exists( 'has_filter' ) ) { function has_filter( $h ) { return false; } }
function get_posts() { $p = new stdClass(); $p->post_name = 'one'; $p->ID = 1; return array( $p ); }
function get_the_title() { return 'Campaign one'; }
class FakeDb {
	public function prepare( $q ) { return $q; }
	public function get_results( $q ) {
		$r = new stdClass();
		if ( false !== strpos( $q, 'camp_view' ) ) {
			foreach ( array( 'page' => '/campaigns/one/', 'txt' => 'x.com', 'metric' => 'camp_sent', 'value' => 5, 'd' => '2026-11-20' ) as $k => $v ) { $r->$k = $v; }
		} elseif ( false !== strpos( $q, "'camp_sent'" ) ) {
			foreach ( array( 'txt' => 'x.com', 'sent' => 4, 'conf' => 2 ) as $k => $v ) { $r->$k = $v; }
		} else {
			foreach ( array( 'txt' => 'x.com', 's28' => 3, 'e28' => 2, 'k28' => 1, 's90' => 9, 'since' => '2026-11-01', 'page' => '/campaigns/one/', 'metric' => 'ref', 'value' => 3 ) as $k => $v ) { $r->$k = $v; }
		}
		return array( $r );
	}
}
$GLOBALS['wpdb'] = new FakeDb();
define( 'INSIGHTWEB_SI_QUICK_MIN', 50 );

$dir = dirname( __DIR__ );
if ( ! function_exists( 'add_filter' ) ) { function add_filter() {} }
if ( ! function_exists( 'esc_attr' ) ) { function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); } }
if ( ! function_exists( 'esc_url' ) ) { function esc_url( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); } }
if ( ! function_exists( 'wp_strip_all_tags' ) ) { function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); } }
if ( ! function_exists( 'number_format_i18n' ) ) { function number_format_i18n( $n, $d = 0 ) { return number_format( (float) $n, $d ); } }
require_once $dir . '/includes/insightweb-icons.php';
require_once $dir . '/admin/components.php';
require $dir . '/includes/integrations/ga4.php';
require $dir . '/admin/menu.php';
require $dir . '/admin/tab-nav.php';
require $dir . '/admin/screen.php';
require $dir . '/admin/pages/overview.php';
foreach ( glob( $dir . '/admin/sections/overview/*.php' ) as $insightweb_section ) {
	if ( 'top.php' !== basename( $insightweb_section ) ) {
		require_once $insightweb_section;
	}
}

$fails = 0;
function chk( $ok, $label ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n"; $fails += $ok ? 0 : 1; }
$tokens = array( 'objection', 'newsletter_optin', '22 Oct', '25 Oct', 'one GA4 tag', 'Animal' );
$has    = function ( string $text ) use ( $tokens ) { foreach ( $tokens as $t ) { if ( false !== stripos( $text, $t ) ) { return $t; } } return ''; };

// (a) No filters.
chk( array() === insightweb_si_campaign_events() && array() === insightweb_si_ga4_skip_days() && array() === insightweb_si_ga4_notes(), 'no filters: no campaign events, no skipped days, no GA4 notes' );
chk( '' === insightweb_si_ga4_skip_sql() && array() === insightweb_si_ga4_camp_events(), 'no filters: no skip SQL, no campaign event names' );
chk( ! isset( insightweb_overview_sections()['campaigns'] ), 'no filters: the campaign box is not in the Overview' );
ob_start();
insightweb_section_overview_referrers();
insightweb_section_overview_campaigns();
$out = ob_get_clean();
chk( '' === $has( $out ), 'no filters: Overview referrers and campaign output hold none of the tokens ' . $has( $out ) );
chk( false === strpos( $out, 'Confirmed' ) && false === strpos( $out, 'Events' ), 'no filters: no campaign columns' );
chk( '' === insightweb_overview_campaign_of( '/campaigns/one/', array( 'one' => 'x' ) ), 'no filters: no path is a campaign page' );
chk( ! is_array( insightweb_si_ga4_fetch_camp( null, '2026-11-20' ) ) || array() === insightweb_si_ga4_fetch_camp( null, '2026-11-20' )['rows'], 'no filters: the campaign fetch returns nothing without a request' );

// (b) With the Animal Writes site layer's filters.
require dirname( $dir, 2 ) . '/sites/animalwrites/insightweb/campaign-events.php';
$c = insightweb_si_campaign_events();
chk( '/campaigns/' === $c['path_prefix'] && 'objection_sent' === $c['roles']['sent']['event'] && 'Objections sent' === $c['roles']['sent']['label'], 'site layer: the declared events and labels return' );
chk( array( '2026-10-22' ) === insightweb_si_ga4_skip_days() && false !== strpos( insightweb_si_ga4_skip_sql(), '2026-10-22' ), 'site layer: the 22 Oct 2026 day is skipped' );
chk( array( 'campaign_view' => 'camp_view', 'objection_sent' => 'camp_sent', 'objection_confirmed' => 'camp_conf' ) === insightweb_si_ga4_camp_events(), 'site layer: the three GA4 events map to the stored metrics' );
chk( isset( insightweb_overview_sections()['campaigns'] ), 'site layer: the campaign box is in the Overview' );
ob_start();
insightweb_section_overview_referrers();
insightweb_section_overview_campaigns();
$out = ob_get_clean();
foreach ( array( 'Objections sent', 'objection_sent and newsletter_optin', '22 Oct 2026', '25 Oct 2026', 'one GA4 tag', 'Confirm rate' ) as $t ) {
	chk( false !== strpos( $out, $t ), 'site layer: the Overview shows "' . $t . '"' );
}

// Source scan: strings of includes/ and src/ (comments excluded) and readme.txt hold no site-only token.
$bad = array();
$re  = '/objection|newsletter_optin|\b\d{1,2} (?:Oct|Nov) 2026|one GA4 tag|Animal|campaign_view|\bIST\b|\b21 Oct|docs\/seo|Indian news|\bIndia\b/';
$it  = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $f ) {
	$p = str_replace( '\\', '/', (string) $f );
	if ( preg_match( '#/(node_modules|build|tests|languages|vendor)/#', $p ) ) {
		continue;
	}
	$rel = substr( $p, strlen( $dir ) + 1 );
	if ( preg_match( '/\.php$/', $p ) && 0 === strpos( $rel, 'includes/' ) ) {
		foreach ( token_get_all( (string) file_get_contents( $p ) ) as $t ) {
			if ( 'includes/rest/country.php' === $rel ) {
				continue; // The country-name list (data: ISO code to name) names every country, India among them.
			}
			if ( is_array( $t ) && in_array( $t[0], array( T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML ), true ) && preg_match( $re, $t[1], $m ) ) {
				$bad[] = $rel . ':' . $t[2] . ' ' . $m[0];
			}
		}
	} elseif ( preg_match( '/\.js$/', $p ) && 0 === strpos( $rel, 'src/' ) ) {
		$code = preg_replace( '#/\*.*?\*/|(?<![:"\'])//[^\n]*#s', '', (string) file_get_contents( $p ) );
		if ( preg_match( $re, $code, $m ) ) {
			$bad[] = $rel . ' ' . $m[0];
		}
	} elseif ( 'readme.txt' === $rel ) {
		foreach ( file( $p ) as $i => $l ) {
			if ( preg_match( '/objection|newsletter_optin|one GA4 tag|Animal|\b2[25] Oct|\bIST\b|\b21 Oct|docs\/seo|Indian news|\bIndia\b/', $l, $m ) ) {
				$bad[] = $rel . ':' . ( $i + 1 ) . ' ' . $m[0];
			}
		}
	}
}
chk( ! $bad, 'no site-only token in includes/, src/ or readme.txt strings' . ( $bad ? ': ' . implode( '; ', $bad ) : '' ) );
// Source scan: no address, place or content type of one site in includes/, in strings or in code (comments excluded).
$names = array( '/library/', '/campaigns/', '/news/', 'kerala', 'pune', 'aw_news', 'aw_legal', 'aw_campaign', 'aw_opportunity', 'aw_listing' );
$names = array_merge( $names, array( '/directory/', '/resources/', '/legal-watch/', '/opportunities/', 'aw_rel_resource', 'Asia/Kolkata', 'en-IN' ) );
$hits  = array();
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir . '/includes', FilesystemIterator::SKIP_DOTS ) ) as $f ) {
	if ( ! preg_match( '/\.php$/', (string) $f ) ) {
		continue;
	}
	foreach ( token_get_all( (string) file_get_contents( (string) $f ) ) as $t ) {
		if ( ! is_array( $t ) || in_array( $t[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
			continue;
		}
		foreach ( $names as $n ) {
			if ( false !== stripos( $t[1], $n ) ) {
				$hits[] = substr( str_replace( '\\', '/', (string) $f ), strlen( $dir ) + 1 ) . ':' . $t[2] . ' ' . $n;
			}
		}
	}
}
chk( ! $hits, 'no site address, place or content type name in includes/ strings or code (comments excluded)' . ( $hits ? ': ' . implode( '; ', $hits ) : '' ) );

// Neutral defaults on a fresh site, and the Animal Writes values only with its layer: neutral-defaults-test.php and the site layer's search-paths-test.php.
chk( is_file( __DIR__ . '/neutral-defaults-test.php' ) && is_file( dirname( $dir, 2 ) . '/sites/animalwrites/insightweb/tests/search-paths-test.php' ), 'the filter-default tests exist' );
exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/neutral-defaults-test.php' ) . ' 2>&1', $o1, $r1 );
chk( 0 === $r1, 'neutral defaults on a fresh site: ' . ( $r1 ? implode( ' | ', array_filter( $o1, fn( $l ) => 0 === strpos( $l, 'FAIL' ) ) ) : 'all ok' ) );
exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( dirname( $dir, 2 ) . '/sites/animalwrites/insightweb/tests/search-paths-test.php' ) . ' 2>&1', $o2, $r2 );
chk( 0 === $r2, 'with the Animal Writes layer the old values return: ' . ( $r2 ? implode( ' | ', array_filter( $o2, fn( $l ) => 0 === strpos( $l, 'FAIL' ) ) ) : 'all ok' ) );

echo $fails ? "FAILED\n" : "all ok\n";
exit( $fails ? 1 : 0 );
