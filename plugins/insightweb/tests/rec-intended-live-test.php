<?php
/**
 * Pages meant to stay out of search, live (bug 12, rule set 2): the classifier that the not-indexed items use now reads the
 * page's own no-index settings (Rank Math only when INSIGHTWEB_RANKMATH_ACTIVE; Yoast's meta flag) and the slug list
 * (through insightweb_rec_intended_slugs()). Checked here with made-up posts:
 *
 * 1. An unknown page with a Yoast no-index flag, or a listed slug, moves to intended; the same page without them stays unknown.
 * 2. No post at the address and no listed slug: unknown (no evidence, no change).
 * 3. Rank Math's robots list is not read when Rank Math is off (the constant), and is read when it is on.
 * 4. Every other reason keeps the class insightweb_rec_index_class() gives it, whatever the page's settings are.
 * 5. The slug list: the defaults, and the filter insightweb_rec_intended_slugs adds to it.
 *
 * Usage: php plugins/insightweb/tests/rec-intended-live-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! defined( 'INSIGHTWEB_RANKMATH_ACTIVE' ) ) {
	define( 'INSIGHTWEB_RANKMATH_ACTIVE', false );
}
if ( ! function_exists( '__' ) ) {
	/** Stub: translation passthrough. */
	function __( $s, $d = '' ) {
		unset( $d );
		return $s;
	}
}
if ( ! function_exists( 'home_url' ) ) {
	/** Stub: the site address, as the posts below are keyed by path. */
	function home_url( $path = '' ) {
		return 'https://example.test' . $path;
	}
}
if ( ! function_exists( 'url_to_postid' ) ) {
	/** Stub: the post at an address, from the seeded posts (0 when there is none). */
	function url_to_postid( $url ) {
		$path = (string) parse_url( $url, PHP_URL_PATH );
		return (int) ( $GLOBALS['ril_posts'][ $path ] ?? 0 );
	}
}
if ( ! function_exists( 'get_post_meta' ) ) {
	/** Stub: a post's meta; every read is recorded so a test can see whether a key was read at all. */
	function get_post_meta( $id, $key = '', $single = false ) {
		unset( $single );
		$GLOBALS['ril_meta_reads'][] = $key;
		return $GLOBALS['ril_meta'][ $id ][ $key ] ?? '';
	}
}
if ( ! function_exists( 'apply_filters' ) ) {
	/** Stub: the one filter these tests add to; the others pass their value through. */
	function apply_filters( $hook, $value ) {
		if ( 'insightweb_rec_intended_slugs' === $hook ) {
			return array_merge( (array) $value, array( 'welcome' ) );
		}
		return $value;
	}
}
if ( ! function_exists( 'add_action' ) ) {
	/** Stub: hooks are not run here. */
	function add_action() {}
}
if ( ! function_exists( 'add_filter' ) ) {
	/** Stub: filters are not run here. */
	function add_filter() {}
}
require_once __DIR__ . '/../includes/functions/rec-sources.php';

// Seeded pages: path => post id; post id => meta.
$GLOBALS['ril_posts'] = array(
	'/news/rm-noindex/'    => 11,
	'/news/yoast-noindex/' => 12,
	'/news/yoast-off/'     => 13,
	'/news/ordinary/'      => 14,
);
$GLOBALS['ril_meta'] = array(
	11 => array( 'rank_math_robots' => array( 'noindex', 'nofollow' ) ),
	12 => array( '_yoast_wpseo_meta-robots-noindex' => '1' ),
	13 => array( '_yoast_wpseo_meta-robots-noindex' => '0' ),
	14 => array(),
);

$fail = 0;
$n    = 0;
function ril_check( $ok, $what ) {
	global $fail, $n;
	++$n;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$fail;
	}
}

$unknown = 'URL is unknown to Google';

// 1. An unknown page with a no-index flag, or a listed slug, moves to intended. Without them it stays unknown.
$GLOBALS['ril_meta_reads'] = array();
ril_check( 'unknown' === insightweb_rec_index_class( $unknown ), 'before the rule: the reason is unknown' );
ril_check( 'intended' === insightweb_rec_not_indexed_class( $unknown, '/news/yoast-noindex/' ), 'live: Yoast no-index page moves out of unknown' );
ril_check( 'intended' === insightweb_rec_not_indexed_class( $unknown, '/news/thanks/' ), 'live: a listed slug on a page with no post moves out of unknown' );
ril_check( 'unknown' === insightweb_rec_not_indexed_class( $unknown, '/news/yoast-off/' ), 'live: Yoast flag set to 0 leaves the page unknown' );
ril_check( 'unknown' === insightweb_rec_not_indexed_class( $unknown, '/news/ordinary/' ), 'live: an ordinary page with no settings stays unknown' );

// 2. No post at the address and no listed slug: unknown, never intended.
ril_check( 'unknown' === insightweb_rec_not_indexed_class( $unknown, '/news/missing-page/' ), 'live: no post found and no listed slug stays unknown' );
ril_check( 'unknown' === insightweb_rec_not_indexed_class( $unknown, '/news/thanks-for-nothing/' ), 'live: a slug that only starts like a listed one stays unknown' );

// 3. Rank Math: its robots list is read only when Rank Math is active.
$GLOBALS['ril_meta_reads'] = array();
ril_check( 'unknown' === insightweb_rec_not_indexed_class( $unknown, '/news/rm-noindex/' ), 'live: Rank Math no-index with the constant off stays unknown' );
ril_check( ! in_array( 'rank_math_robots', $GLOBALS['ril_meta_reads'], true ), 'live: Rank Math constant off, its meta is not read' );
ril_check( true === insightweb_rec_page_meta( '/news/rm-noindex/', true )['robots_noindex'], 'reader: Rank Math active, a noindex robots list is read' );
ril_check( false === insightweb_rec_page_meta( '/news/rm-noindex/', false )['robots_noindex'], 'reader: Rank Math not active, the robots list is not read' );
ril_check( false === insightweb_rec_page_meta( '/news/missing-page/', true )['robots_noindex'], 'reader: no post found, no flags' );
ril_check( true === insightweb_rec_page_meta( '/news/yoast-noindex/', false )['yoast_noindex'], 'reader: Yoast flag 1 is read with Rank Math off' );

// 4. Every other reason keeps its index class, whatever the page's settings are.
$others = array(
	'Discovered - currently not indexed',
	'Crawled - currently not indexed',
	'Server error (5xx)',
	'Not found (404)',
	'Soft 404',
	'Blocked by robots.txt',
	"Excluded by \u{2018}noindex\u{2019} tag",
	'Page with redirect',
	'Alternate page with proper canonical tag',
	'Duplicate, Google chose different canonical than user',
	'Something Google says that we have never seen',
);
$same = true;
foreach ( $others as $reason ) {
	foreach ( array( '/news/yoast-noindex/', '/news/thanks/', '/news/ordinary/' ) as $target ) {
		if ( insightweb_rec_index_class( $reason ) !== insightweb_rec_not_indexed_class( $reason, $target ) ) {
			$same = false;
		}
	}
}
ril_check( $same, 'other reasons: the live class equals the index class, for every page' );

// 5. The slug list: the defaults, and the filter adds to them.
$slugs = insightweb_rec_intended_slugs();
foreach ( array( 'thank-you', 'thanks', 'thankyou', '404', 'not-found', 'offline', 'contact-error', 'order-received' ) as $want ) {
	ril_check( in_array( $want, $slugs, true ), "slug list has the default $want" );
}
ril_check( in_array( 'welcome', $slugs, true ), 'slug list: the filter adds welcome' );
ril_check( 'intended' === insightweb_rec_not_indexed_class( $unknown, '/welcome/' ), 'live: a slug added by the filter is intended' );

echo "\n" . ( $fail ? "$fail FAILED of $n\n" : "all ok ($n)\n" );
exit( $fail ? 1 : 0 );
