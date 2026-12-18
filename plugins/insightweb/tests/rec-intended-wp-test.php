<?php
/**
 * Pages meant to stay out of search, live, on a WordPress install (bug 12, rule set 2): one seeded page per case, read
 * back through the real url_to_postid() and get_post_meta() that the live not-indexed classifier uses.
 *
 * RUN ON A THROWAWAY INSTALL ONLY. It creates pages, writes their meta, changes the permalink structure and deletes
 * the pages it made. Do not run it on a site with data you keep, and not on any staging or production site:
 *   wp --path=/path/to/throwaway eval-file plugins/insightweb/tests/rec-intended-wp-test.php
 *
 * It proves: an unknown page with Yoast's no-index flag, or a listed slug, is intended; the same page with the flag at 0,
 * or an ordinary page, stays unknown; no post at the address stays unknown; Rank Math's robots list is not read while
 * Rank Math is off; Rank Math's list is read when it is on; every other reason keeps its class; the filter adds a slug.
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.DB, PluginCheck.Security.DirectDB -- a command-line test runner.

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'add_filter' ) ) {
	fwrite( STDERR, "Run with wp eval-file, on a throwaway install.\n" );
	exit( 1 );
}
$dir = defined( 'INSIGHTWEB_DIR' ) ? INSIGHTWEB_DIR : dirname( __DIR__ ) . '/';
require_once $dir . 'includes/functions/rec-sources.php';

$fail = 0;
$ok   = function ( $cond, $name ) use ( &$fail ) { // called as $ok( condition, name )
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};

// Pages at plain paths, so url_to_postid() resolves them as the site does.
update_option( 'permalink_structure', '/%postname%/' );
global $wp_rewrite;
$wp_rewrite->set_permalink_structure( '/%postname%/' );
flush_rewrite_rules( true );

$made = array();
$page = function ( $slug, array $meta ) use ( &$made ) {
	$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $slug, 'post_name' => $slug ) );
	foreach ( $meta as $key => $value ) {
		update_post_meta( $id, $key, $value );
	}
	$made[] = $id;
	return $id;
};

$unknown = 'URL is unknown to Google';
$page( 'wp-yoast-noindex', array( '_yoast_wpseo_meta-robots-noindex' => '1' ) );
$page( 'wp-yoast-off', array( '_yoast_wpseo_meta-robots-noindex' => '0' ) );
$page( 'wp-rm-noindex', array( 'rank_math_robots' => array( 'noindex', 'nofollow' ) ) );
$page( 'wp-ordinary', array() );

$ok( false === INSIGHTWEB_RANKMATH_ACTIVE, 'premise: Rank Math is not active on this install (the constant is off)' );

// 1. Yoast's flag on an unknown page: intended. Flag at 0 or no flag: unknown.
$ok( 'intended' === insightweb_rec_not_indexed_class( $unknown, '/wp-yoast-noindex/' ), 'Yoast no-index page moves out of unknown' );
$ok( 'unknown' === insightweb_rec_not_indexed_class( $unknown, '/wp-yoast-off/' ), 'Yoast flag at 0: stays unknown' );
$ok( 'unknown' === insightweb_rec_not_indexed_class( $unknown, '/wp-ordinary/' ), 'ordinary page with no settings: stays unknown' );

// 2. A listed slug on a page with no post: intended. No post and no listed slug: unknown.
$ok( 'intended' === insightweb_rec_not_indexed_class( $unknown, '/thanks/' ), 'listed slug with no post at the address: intended' );
$ok( 'unknown' === insightweb_rec_not_indexed_class( $unknown, '/wp-missing-page/' ), 'no post and no listed slug: stays unknown' );

// 3. Rank Math is off here, so its robots list is not read: the page stays unknown, and the reader sees no list.
$ok( 'unknown' === insightweb_rec_not_indexed_class( $unknown, '/wp-rm-noindex/' ), 'Rank Math noindex with the constant off: stays unknown' );
$ok( false === insightweb_rec_page_meta( '/wp-rm-noindex/', false )['robots_noindex'], 'reader with Rank Math off: robots list not read' );
// Rank Math on (the reader's own switch): the saved list is read back as a list and found.
$ok( true === insightweb_rec_page_meta( '/wp-rm-noindex/', true )['robots_noindex'], 'reader with Rank Math on: saved noindex list is read' );

// 4. Every other reason keeps its class, on a page with a Yoast no-index flag.
$ok( 'google_choice' === insightweb_rec_not_indexed_class( 'Discovered - currently not indexed', '/wp-yoast-noindex/' ), 'found-not-indexed on a no-index page: google_choice' );
$ok( 'error' === insightweb_rec_not_indexed_class( 'Server error (5xx)', '/wp-yoast-noindex/' ), 'server error on a no-index page: error' );
$ok( 'other' === insightweb_rec_not_indexed_class( 'Duplicate, Google chose different canonical than user', '/wp-yoast-noindex/' ), 'a duplicate on a no-index page: other' );

// 5. The filter adds a slug, and only that filter does.
add_filter( 'insightweb_rec_intended_slugs', function ( $slugs ) { $slugs[] = 'welcome'; return $slugs; } );
$ok( 'intended' === insightweb_rec_not_indexed_class( $unknown, '/welcome/' ), 'a slug added by the filter: intended' );
$ok( 'unknown' === insightweb_rec_not_indexed_class( $unknown, '/welcome-back-now/' ), 'a longer slug is not the listed one: stays unknown' );
remove_all_filters( 'insightweb_rec_intended_slugs' );

// Clean up the pages this test made.
foreach ( $made as $id ) {
	wp_delete_post( $id, true );
}

echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
echo 'EXIT-STATUS ' . ( $fail ? 1 : 0 ) . "\n";
