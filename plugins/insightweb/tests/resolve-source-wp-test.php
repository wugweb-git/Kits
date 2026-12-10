<?php
/**
 * Each redirected Pages row says how its address was resolved: 'rank-math' (an active Rank Math redirection), 'old-slug' (a
 * post's previous slug) or 'other' (a rule added by the insightweb_si_redirect_rules filter) (owner observation 14, 12 Dec 2026).
 * Run with wp eval-file on a throwaway install with InsightWeb active:
 *
 *   wp eval-file plugins/insightweb/tests/resolve-source-wp-test.php
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.DB, PluginCheck.Security.DirectDB -- a command-line test runner.

set_exception_handler(
	function ( $e ) {
		fwrite( STDOUT, 'FAIL setup: ' . $e->getMessage() . "\n" );
		exit( 1 );
	}
);
if ( ! defined( 'ABSPATH' ) || ! function_exists( 'add_filter' ) ) {
	fwrite( STDOUT, "FAIL setup: run with wp eval-file, on a throwaway install.\n" );
	exit( 1 );
}
if ( ! function_exists( 'insightweb_si_resolve' ) ) {
	fwrite( STDOUT, "FAIL setup: InsightWeb is not active on this install (or has no insightweb_si_resolve).\n" );
	exit( 1 );
}

$fail = 0;
$ok   = function ( $cond, $name ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};

$slash = insightweb_si_slash_mode();
$key   = function ( $p ) use ( $slash ) {
	return insightweb_si_page_join_key( $p, $slash );
};

// The site's redirect cache, set directly: one Rank Math rule and one old slug.
$map = array(
	'/directory/agra'     => '/directory/uttar-pradesh/agra/',
	'/directory/old-city' => '/directory/uttar-pradesh/agra/',
);
$src = array(
	'/directory/agra'     => 'rank-math',
	'/directory/old-city' => 'old-slug',
);
set_transient( 'insightweb_redirects', $map, 60 );
set_transient( 'insightweb_redirects_src', $src, 60 );

$r = insightweb_si_resolve( '/directory/agra/' );
$ok( $r['key'] === $key( '/directory/uttar-pradesh/agra/' ), 'a Rank Math rule: the address resolves to its target' );
$ok( 'rank-math' === $r['by'], 'a Rank Math rule: the row says rank-math' );

$r = insightweb_si_resolve( '/directory/old-city/' );
$ok( 'old-slug' === $r['by'], 'an old slug: the row says old-slug' );

$r = insightweb_si_resolve( '/directory/uttar-pradesh/agra/' );
$ok( $r['key'] === $key( '/directory/uttar-pradesh/agra/' ) && '' === $r['by'], 'an address with no rule stays as it is, with no source' );

$sources = insightweb_si_redirect_sources();
$ok( 'rank-math' === ( $sources['/directory/agra'] ?? '' ) && 'old-slug' === ( $sources['/directory/old-city'] ?? '' ), 'the source map records each old address' );

// A rule added by the filter has no source of its own: 'other'.
$extra = function ( $rules ) use ( $key ) {
	$rules[ $key( '/directory/extra/' ) ] = $key( '/directory/uttar-pradesh/agra/' );
	return $rules;
};
add_filter( 'insightweb_si_redirect_rules', $extra );
$r = insightweb_si_resolve( '/directory/extra/' );
$ok( 'other' === $r['by'], 'a rule from the filter: the row says other' );
remove_filter( 'insightweb_si_redirect_rules', $extra );

delete_transient( 'insightweb_redirects' );
delete_transient( 'insightweb_redirects_src' );
echo $fail ? "$fail failed\n" : "all ok\n";
exit( $fail ? 1 : 0 );
