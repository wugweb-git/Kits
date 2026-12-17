<?php
/**
 * Pages meant to stay out of search (bug 12 of the 18 Dec list): a page that Google reports as "URL is unknown to Google"
 * is an intended page when the page's own no-index setting is on, or its last path segment is on the slug list. Any other
 * reason, and any other unknown page, is classed as before. This is the pure decision only; the live classifier does not
 * use it yet (that changes the rule's output and needs a rule-set decision).
 *
 * Usage: php plugins/insightweb/tests/rec-intended-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! function_exists( '__' ) ) {
	/** Stub: translation passthrough. */
	function __( $s, $d = '' ) {
		unset( $d );
		return $s;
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

$fail = 0;
$n    = 0;
function ri_check( $ok, $what ) {
	global $fail, $n;
	++$n;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$fail;
	}
}

$unknown = 'URL is unknown to Google';
$slugs   = array( 'thank-you', 'thanks', 'thankyou', '404', 'not-found', 'offline', 'contact-error', 'order-received' );
$none    = array( 'robots_noindex' => false, 'yoast_noindex' => false );

// 1. Each listed slug, as the last segment of an unknown page, is intended.
foreach ( $slugs as $slug ) {
	ri_check( 'intended' === insightweb_rec_intended_class( $unknown, '/' . $slug . '/', $none, $slugs ), "slug $slug is intended" );
}

// 2. A near miss is not: the slug must be the whole last segment, not part of one.
foreach ( array( '/thanks-giving-recipes/', '/blog/thanks-giving-recipes/', '/thank-you-2/', '/404-history/', '/offline-coffee/', '/my-thanks/' ) as $near ) {
	ri_check( 'unknown' === insightweb_rec_intended_class( $unknown, $near, $none, $slugs ), "near miss $near stays unknown" );
}

// 3. The whole last segment counts wherever it sits in the path, and case, a trailing slash and a query do not matter.
ri_check( 'intended' === insightweb_rec_intended_class( $unknown, '/news/thanks/', $none, $slugs ), 'a listed last segment deep in the path is intended' );
ri_check( 'intended' === insightweb_rec_intended_class( $unknown, '/Thanks/', $none, $slugs ), 'the slug match ignores case' );
ri_check( 'intended' === insightweb_rec_intended_class( $unknown, '/thanks?utm=1', $none, $slugs ), 'a query does not hide the slug' );

// 4. Each meta flag makes an ordinary unknown page intended.
ri_check( 'intended' === insightweb_rec_intended_class( $unknown, '/ordinary/', array( 'robots_noindex' => true, 'yoast_noindex' => false ), $slugs ), 'Rank Math no-index meta makes the page intended' );
ri_check( 'intended' === insightweb_rec_intended_class( $unknown, '/ordinary/', array( 'robots_noindex' => false, 'yoast_noindex' => true ), $slugs ), 'Yoast no-index meta makes the page intended' );

// 5. Meta absent: the flags say nothing, so an ordinary unknown page is unknown.
ri_check( 'unknown' === insightweb_rec_intended_class( $unknown, '/ordinary/', array(), $slugs ), 'meta absent, ordinary page: unknown' );
ri_check( 'unknown' === insightweb_rec_intended_class( $unknown, '/ordinary/', $none, $slugs ), 'meta off, ordinary page: unknown' );

// 6. Another reason with a matching slug keeps the class the reason gives.
ri_check( 'google_choice' === insightweb_rec_intended_class( 'Discovered - currently not indexed', '/thanks/', $none, $slugs ), 'found-not-indexed on a thanks page stays google_choice' );
ri_check( 'error' === insightweb_rec_intended_class( 'Server error (5xx)', '/offline/', array( 'robots_noindex' => true, 'yoast_noindex' => true ), $slugs ), 'server error on an offline page stays error even with no-index meta' );
ri_check( 'other' === insightweb_rec_intended_class( 'Duplicate, Google chose different canonical than user', '/thanks/', $none, $slugs ), 'a duplicate on a thanks page stays other' );

// 7. An ordinary unknown page is unknown.
ri_check( 'unknown' === insightweb_rec_intended_class( $unknown, '/news/a-story/', $none, $slugs ), 'ordinary unknown page: unknown' );

// 8. The slug list is an input: a site that changes it through the filter gets its own words, and the defaults stop.
ri_check( 'intended' === insightweb_rec_intended_class( $unknown, '/welcome/', $none, array( 'welcome' ) ), 'a slug added by the filter list is intended' );
ri_check( 'unknown' === insightweb_rec_intended_class( $unknown, '/thanks/', $none, array( 'welcome' ) ), 'a default slug left out of the filter list is unknown' );

echo $fail ? "$fail of $n failed\n" : "all $n ok\n";
exit( $fail ? 1 : 0 );
