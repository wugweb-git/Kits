<?php
/**
 * Unit tests for Section 14.5 evidence helpers (no WordPress runtime required):
 * - 14.5.1: GA4 key events by landing page normalizer.
 * - 14.5.2: Rank Math SEO Score recommendation evidence (missing vs 0).
 * - 14.5.3: Canonical URL evidence shaping in duplicate safeguard rows.
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $s ) {
		return trim( strip_tags( (string) $s ) );
	}
}
if ( ! function_exists( 'add_action' ) ) {
	function add_action( $h, $c, $p = 10, $a = 1 ) {}
}
if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( $h, $c, $p = 10, $a = 1 ) {}
}
if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $url, $component = -1 ) {
		return parse_url( $url, $component );
	}
}

if ( ! function_exists( 'home_url' ) ) {
	function home_url( $path = '' ) {
		return 'https://example.com' . ( '/' === substr( (string) $path, 0, 1 ) ? $path : '/' . $path );
	}
}
if ( ! function_exists( 'insightweb_si_page_key' ) ) {
	function insightweb_si_page_key( string $url ): string {
		$path = (string) ( parse_url( $url, PHP_URL_PATH ) ?: '' );
		return '' === $path ? '' : '/' . ltrim( strtolower( rtrim( $path, '/' ) ) . '/', '/' );
	}
}

require_once dirname( __DIR__ ) . '/includes/integrations/ga4.php';
require_once dirname( __DIR__ ) . '/includes/functions/rec-sources.php';

$pass = 0;
$fail = 0;

function t145_ok( bool $cond, string $name ): void {
	global $pass, $fail;
	if ( $cond ) {
		++$pass;
		echo "ok   $name\n";
	} else {
		++$fail;
		echo "FAIL $name\n";
	}
}

// 14.5.1: GA4 key events by landing page.
$ga_rows = array(
	array( array( 'generate_lead', '/Services/?utm_source=google' ), array( '2' ) ),
	array( array( 'generate_lead', '/services/?ref=nav' ), array( '3' ) ),
	array( array( 'book_call', '/services/' ), array( '1' ) ),
	array( array( '(not set)', '/about/' ), array( '5' ) ),
	array( array( 'generate_lead', '' ), array( '4' ) ),
	array( array( 'generate_lead', '/contact/' ), array( '0' ) ),
);
$norm = insightweb_si_ga4_key_event_rows( $ga_rows );
t145_ok( count( $norm ) === 2, 'ga4 key events merges query-string dupes and drops invalid rows' );
$by_key = array();
foreach ( $norm as $r ) {
	$by_key[ $r[0] . '|' . $r[1] ] = $r[2];
}
t145_ok( ( $by_key['/services/|generate_lead'] ?? 0 ) === 5.0, 'ga4 key events sums generate_lead across query strings' );
t145_ok( ( $by_key['/services/|book_call'] ?? 0 ) === 1.0, 'ga4 key events preserves distinct event name on same page' );

// 14.5.2: Rank Math SEO Score evidence (missing vs 0).
$scores = array(
	'/zero/'    => 0,
	'/good/'    => 82,
	'/over/'    => 140,
	'/under/'   => -5,
	'/badstr/'  => 'n/a',
);
$e_zero = insightweb_rec_rankmath_score_evidence( '/zero/', $scores );
t145_ok( true === $e_zero['available'] && 0 === $e_zero['score'] && 'scored' === $e_zero['status'], 'rank math score 0 stays available and distinct from missing' );

$e_miss = insightweb_rec_rankmath_score_evidence( '/missing/', $scores );
t145_ok( false === $e_miss['available'] && null === $e_miss['score'] && 'missing' === $e_miss['status'], 'rank math missing path returns available=false and score=null' );

$e_good = insightweb_rec_rankmath_score_evidence( '/good/', $scores );
t145_ok( true === $e_good['available'] && 82 === $e_good['score'] && 'rank_math' === $e_good['source'], 'rank math valid score preserved without threshold' );

$e_over = insightweb_rec_rankmath_score_evidence( '/over/', $scores );
$e_und  = insightweb_rec_rankmath_score_evidence( '/under/', $scores );
t145_ok( 100 === $e_over['score'] && 0 === $e_und['score'], 'rank math score clamped to 0..100' );

$e_bad = insightweb_rec_rankmath_score_evidence( '/badstr/', $scores );
t145_ok( false === $e_bad['available'] && null === $e_bad['score'] && 'missing' === $e_bad['status'], 'rank math non-numeric value treated as missing' );

// 14.5.3: Canonical URL evidence shaping.
$dup_empty = insightweb_rec_shape_duplicates( array( '/old/' => '/new/' ), array( '/old/' => array( 'impr' => 12 ) ), true );
t145_ok( false === $dup_empty['canonical_available'] && 'not_available' === $dup_empty['canonical'], 'duplicate evidence keeps canonical_available=false when empty' );
t145_ok( true === $dup_empty['redirect_available'] && 'not_available' === $dup_empty['rows'][0]['canonical'], 'duplicate evidence row reports not_available canonical when empty' );

$dup_canon = insightweb_rec_shape_duplicates(
	array( '/old/' => '/new/' ),
	array( '/old/' => array( 'impr' => 12 ), '/alt/' => array( 'impr' => 7 ) ),
	true,
	array(
		'/old/' => array(
			'canonical' => 'https://example.com/new/',
			'source'    => 'rank_math',
			'at'        => '2026-12-27 10:00:00',
		),
		'/alt/' => 'https://example.com/main/',
	)
);
t145_ok( true === $dup_canon['canonical_available'] && 'available' === $dup_canon['canonical'], 'duplicate evidence flips canonical_available=true when canonicals stored' );
t145_ok( count( $dup_canon['rows'] ) === 2, 'duplicate evidence includes canonical-only rows' );
$rows_by_target = array();
foreach ( $dup_canon['rows'] as $row ) {
	$rows_by_target[ $row['target'] ] = $row;
}
t145_ok(
	'https://example.com/new/' === $rows_by_target['/old/']['canonical'] &&
	'rank_math' === $rows_by_target['/old/']['canonical_source'] &&
	'2026-12-27 10:00:00' === $rows_by_target['/old/']['canonical_at'],
	'duplicate evidence preserves canonical URL, source, and timestamp'
);
t145_ok(
	'https://example.com/main/' === $rows_by_target['/alt/']['canonical'] &&
	'' === $rows_by_target['/alt/']['redirects_to'] &&
	7 === $rows_by_target['/alt/']['impr'],
	'duplicate evidence keeps string canonical shorthand and impressions'
);

echo "\nTotal: $pass passed, $fail failed\n";
exit( $fail > 0 ? 1 : 0 );
