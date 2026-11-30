<?php
/**
 * The ranking drivers (serp-drivers.php) on a WordPress site, with every HTTP call answered by a stub (no credits used):
 *   wp eval-file plugins/insightweb/tests/serp-drivers-wp-test.php
 *
 * It proves the answer readers, the own-domain match, the budget and keyword rotation, the quota pause and the labels.
 * The driver state option is saved first and put back at the end.
 *
 * @package insightweb
 */

// phpcs:disable WordPress.Security.EscapeOutput, WordPress.WP.AlternativeFunctions -- a command-line test runner.

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'insightweb_drv_specs' ) ) {
	fwrite( STDERR, "Run with wp eval-file on a site with InsightWeb active.\n" );
	exit( 1 );
}

$fail = 0;
$ok   = function ( $name, $cond ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};
$keep = get_option( INSIGHTWEB_DRV_STATE, null );
delete_option( INSIGHTWEB_DRV_STATE );

// Readers.
$d = 'example.com';
$r = insightweb_drv_read_openserp( array( 'results' => array( array( 'rank' => 1, 'url' => 'https://other.com/a' ), array( 'position' => array( 'absolute' => 4 ), 'url' => 'https://www.example.com/blog/x/' ) ) ), 'kw', $d );
$ok( 'openserp: own result found at 4 with its path', 4.0 === $r['position'] && '/blog/x/' === $r['page'] );
$r = insightweb_drv_read_scrapingdog( array( 'organic_results' => array( array( 'rank' => 2, 'link' => 'https://example.com/' ) ) ), 'kw', $d );
$ok( 'scrapingdog: rank 2', 2.0 === $r['position'] );
$r = insightweb_drv_read_cloro( array( 'result' => array( 'organicResults' => array( array( 'position' => 7, 'link' => 'https://blog.example.com/p' ) ) ) ), 'kw', $d );
$ok( 'cloro: a subdomain counts as the site', 7.0 === $r['position'] );
$r = insightweb_drv_read_treg( array( 'tasks' => array( array( 'result' => array( array( 'items' => array( array( 'type' => 'paid', 'rank_group' => 1, 'url' => 'https://example.com/' ), array( 'type' => 'organic', 'rank_group' => 3, 'url' => 'https://example.com/z' ) ) ) ) ) ) ), 'kw', $d );
$ok( 'treg (DataForSEO): paid results are left out, organic 3', 3.0 === $r['position'] );
$r = insightweb_drv_read_treg( array( 'organic_results' => array( array( 'position' => 2, 'link' => 'https://example.com/l' ) ) ), 'kw', $d );
$ok( 'treg (Litescrape): organic_results position 2', 2.0 === $r['position'] );
$r = insightweb_drv_read_treg( array( 'results' => array( array( 'position' => 1, 'url' => 'https://www.example.com/' ) ) ), 'kw', $d );
$ok( 'treg (Crawl4AI): results position 1', 1.0 === $r['position'] );
$ok( 'partial: an OpenSERP partial page is noticed, a full one or another service is not', insightweb_drv_partial( 'openserp', array( 'meta' => array( 'partial' => true ), 'results' => array( 1, 2 ) ) ) && ! insightweb_drv_partial( 'openserp', array( 'meta' => array( 'partial' => false ), 'results' => array( 1 ) ) ) && ! insightweb_drv_partial( 'cloro', array( 'meta' => array( 'partial' => true ) ) ) );
$ok( 'no own result: nothing', null === insightweb_drv_read_openserp( array( 'results' => array( array( 'rank' => 1, 'url' => 'https://notexample.com/' ) ) ), 'kw', $d ) );
$rows = insightweb_drv_read_openrush( array( 'data' => array( 'positions' => array( array( 'keyword' => 'a', 'position' => 5 ), array( 'keyword' => 'b', 'position' => null ), 'c' => 9 ) ) ) );
$ok( 'openrush: list and map shapes, unranked left out', 2 === count( $rows ) && 'c' === $rows[1]['keyword'] && 9.0 === $rows[1]['position'] );
$rows = insightweb_drv_read_openseo( array( 'data' => array( 'results' => array( 'rows' => array( array( 'keyword' => 'a', 'desktop' => array( 'position' => null ), 'mobile' => array( 'position' => 6, 'rankingUrl' => 'https://example.com/m' ) ), array( 'keyword' => 'b', 'desktop' => array( 'position' => null ) ) ) ) ) ) );
$ok( 'openseo: falls back to mobile; empty positions left out', 1 === count( $rows ) && 6.0 === $rows[0]['position'] && '/m' === $rows[0]['page'] );

// Budget, rotation, problems.
$ok( 'allow: a quarter of the budget, at least 1, never past it', 2 === insightweb_drv_allow( 8, 0 ) && 1 === insightweb_drv_allow( 1, 0 ) && 0 === insightweb_drv_allow( 8, 8 ) && 1 === insightweb_drv_allow( 8, 7 ) );
list( $b, $n ) = insightweb_drv_rotate( array( 'a', 'b', 'c' ), 2, 2 );
$ok( 'rotate: wraps round and returns the next offset', array( 'c', 'a' ) === $b && 1 === $n );
$ok( 'problem: 402, Cloro 403 INSUFFICIENT_CREDITS, 429, 401', 'quota' === insightweb_drv_problem( 402, array() ) && 'quota' === insightweb_drv_problem( 403, array( 'error' => array( 'code' => 'INSUFFICIENT_CREDITS' ) ) ) && 'rate' === insightweb_drv_problem( 429, array() ) && 'key' === insightweb_drv_problem( 401, array() ) && 'rate' === insightweb_drv_problem( 503, array( 'detail' => array( 'error' => 'provider_capacity_unavailable' ) ) ) );

// A run with stubbed HTTP: OpenSERP answers twice, then the third (credit check) call is free.
$calls = array();
$mode  = 'ok';
$stub  = function ( $pre, $args, $url ) use ( &$calls, &$mode ) {
	$calls[] = $url;
	if ( false !== strpos( $url, '/v1/me' ) ) {
		return array( 'response' => array( 'code' => 200 ), 'body' => wp_json_encode( array( 'credits_remaining' => 'quota' === $mode ? 0 : 50 ) ), 'headers' => array() );
	}
	if ( 'busy' === $mode ) {
		return array( 'response' => array( 'code' => 503 ), 'body' => wp_json_encode( array( 'detail' => array( 'error' => 'provider_capacity_unavailable', 'message' => 'Out of capacity right now' ) ) ), 'headers' => array() );
	}
	if ( 'quota' === $mode ) {
		return array( 'response' => array( 'code' => 402 ), 'body' => wp_json_encode( array( 'error' => 'insufficient_credits', 'message' => 'No credits' ) ), 'headers' => array() );
	}
	return array( 'response' => array( 'code' => 200 ), 'body' => wp_json_encode( array( 'results' => array( array( 'rank' => 3, 'url' => 'https://' . insightweb_drv_domain() . '/p' ) ) ) ), 'headers' => array() );
};
add_filter( 'pre_http_request', $stub, 10, 3 );
$terms_f = fn() => array( 'one', 'two', 'three' );
add_filter( 'insightweb_drv_terms', $terms_f, 999 );

$rows = insightweb_drv_fetch( 'openserp', array( 'value' => 'osk_test' ) );
$st   = insightweb_drv_state( 'openserp' );
$ok( 'run: 2 searches (a quarter of 8) and a free credit check', ! is_wp_error( $rows ) && 2 === count( $rows ) && 2 === (int) $st['used'] && 3 === count( $calls ) );
$ok( 'run: credits left stored for the label', 50.0 === (float) $st['left'] );
$ok( 'run: the next run starts at the third keyword', 2 === (int) $st['offset'] );

$mode = 'busy';
$r    = insightweb_drv_fetch( 'openserp', array( 'value' => 'osk_test' ) );
$st   = insightweb_drv_state( 'openserp' );
$ok( 'busy (503): no budget used, same keyword next time, not paused', is_wp_error( $r ) && 'insightweb_drv_rate' === $r->get_error_code() && 2 === (int) $st['used'] && 2 === (int) $st['offset'] && empty( $st['paused'] ) );
$ok( 'busy: the service\'s own words are shown', false !== strpos( $r->get_error_message(), 'capacity' ) );

$mode  = 'quota';
$calls = array();
$r     = insightweb_drv_fetch( 'openserp', array( 'value' => 'osk_test' ) );
$st    = insightweb_drv_state( 'openserp' );
$ok( 'quota: the run stops at the first 402 and the driver is paused', is_wp_error( $r ) && 'quota' === $st['paused'] && 2 === count( $calls ) );
$calls = array();
$r     = insightweb_drv_fetch( 'openserp', array( 'value' => 'osk_test' ) );
$ok( 'paused: only the free credit check is made', is_wp_error( $r ) && 1 === count( $calls ) && false !== strpos( $calls[0], '/v1/me' ) );

// Treg: a busy source is skipped for the next one.
$treg_calls = array();
$treg_stub  = function ( $pre, $args, $url ) use ( &$treg_calls ) {
	if ( false === strpos( $url, 'treg.to/call/' ) ) {
		return $pre;
	}
	$treg_calls[] = $url;
	if ( false !== strpos( $url, 'litescrape' ) ) {
		return array( 'response' => array( 'code' => 503 ), 'body' => wp_json_encode( array( 'error_code' => 'service_unavailable', 'billed' => false ) ), 'headers' => array() );
	}
	return array( 'response' => array( 'code' => 200 ), 'body' => wp_json_encode( array( 'results' => array( array( 'position' => 4, 'url' => 'https://example.com/' ) ) ) ), 'headers' => array( 'x-treg-cost-micro' => '380' ) );
};
remove_filter( 'pre_http_request', $stub, 10 ); // the run stub above answers every call
add_filter( 'pre_http_request', $treg_stub, 5, 3 );
$r = insightweb_drv_treg_search( 'kw', 'tk_test', 'IN', 'en' );
$ok( 'treg: Litescrape down, Crawl4AI answers; DataForSEO not called', ! is_wp_error( $r ) && 200 === $r[0] && 2 === count( $treg_calls ) && false !== strpos( $treg_calls[1], 'crawl4ai' ) && false !== strpos( $treg_calls[0], 'gl=in' ) );
$ok( 'treg: its answer reads as position 4', 4.0 === insightweb_drv_read_treg( $r[1], 'kw', 'example.com' )['position'] );
remove_filter( 'pre_http_request', $treg_stub, 5 );
add_filter( 'pre_http_request', $stub, 10, 3 );

// Labels.
$l = insightweb_drv_labels( 'openserp', insightweb_drv_state( 'openserp' ) );
$ok( 'labels: Weekly grey, Quota reached red, One-time', 'neutral' === $l[0][0] && 'Weekly' === $l[0][1] && 'error' === $l[1][0] && 'One-time' === $l[2][1] );
$l = insightweb_drv_labels( 'cloro', array( 'left' => 80, 'total' => 500, 'resets' => time() + DAY_IN_SECONDS ) );
$ok( 'labels: 80 of 500 is amber, reset date blue', 'warning' === $l[1][0] && '80 left' === $l[1][1] && 'info' === $l[2][0] );
$l = insightweb_drv_labels( 'cloro', array( 'left' => 400, 'total' => 500 ) );
$ok( 'labels: 400 of 500 is green', 'success' === $l[1][0] );
$l = insightweb_drv_labels( 'treg', array( 'left' => 970000, 'total' => 1000000 ) );
$ok( 'labels: Treg shows dollars', false !== strpos( $l[1][1], '0.97' ) );
$ok( 'labels: every label is one or two words (numbers aside)', ! array_filter( array_merge( $l, insightweb_drv_labels( 'cloro', array( 'left' => 1, 'total' => 500, 'resets' => time() + 9 ) ) ), fn( $x ) => str_word_count( preg_replace( '/[$0-9.,]+/', '', $x[1] ) ) > 2 ) );

remove_filter( 'pre_http_request', $stub, 10 );
remove_filter( 'insightweb_drv_terms', $terms_f, 999 );
null === $keep ? delete_option( INSIGHTWEB_DRV_STATE ) : update_option( INSIGHTWEB_DRV_STATE, $keep, false );
echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
