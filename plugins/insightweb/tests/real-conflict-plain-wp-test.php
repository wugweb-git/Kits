<?php
/**
 * The real-conflict rule (B8) on a WordPress install with PLAIN permalinks, read from the stored rows. The page of each
 * query-page row is stored with insightweb_si_qp_page(), the same function the Search Console writer uses: the query-page clicks feed and the live
 * Recommendations list. Two queries are seeded over the last 28 days:
 *
 * - "running shoes": two posts share its clicks, the leader swaps on two days, and both titles hold the head words.
 *   It must come out as a real-conflict item.
 * - "trail boots": one post holds every click. It is a near miss and must not come out as a real-conflict item.
 *
 * RUN ON A THROWAWAY INSTALL ONLY. It writes two posts, keyword rows and daily Search Console rows, and removes them at the
 * end. Run with wp eval-file on a throwaway install with InsightWeb active:
 *
 *   wp eval-file plugins/insightweb/tests/real-conflict-plain-wp-test.php
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.DB, PluginCheck.Security.DirectDB -- a command-line test runner.

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'add_filter' ) ) {
	fwrite( STDERR, "Run with wp eval-file, on a throwaway install.\n" );
	exit( 1 );
}
$dir = defined( 'INSIGHTWEB_DIR' ) ? INSIGHTWEB_DIR : dirname( __DIR__ ) . '/';
require_once $dir . 'includes/functions/rec-conflicts.php';
require_once $dir . 'includes/functions/rec-sources.php';
require_once $dir . 'includes/db/keyword-sync.php';
require_once $dir . 'includes/functions/recommendations.php';

$fail = 0;
$ok   = function ( $cond, $name ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};

global $wpdb;
insightweb_si_install();
// url_to_postid() needs the rewrite rules. A command-line run has none until they are built, so build them as a request would.
global $wp_rewrite;
update_option( 'permalink_structure', '' );
$wp_rewrite->set_permalink_structure( '' );
$wp_rewrite->init();
$wp_rewrite->flush_rules( true );

// The posts the addresses point at. Two share the head words; the trail page is the only one for its query.
$titles = array(
	'rc-best-running-shoes'  => 'Best Running Shoes',
	'rc-running-shoes-guide' => 'Running Shoes Guide',
	'rc-trail-boots'         => 'Trail Boots Guide',
);
$post_ids = array();
foreach ( $titles as $slug => $title ) {
	$post_ids[] = wp_insert_post( array( 'post_title' => $title, 'post_name' => $slug, 'post_status' => 'publish', 'post_type' => 'post' ) );
}
$ok( ! in_array( 0, $post_ids, true ), 'posts: three seeded posts are published' );
// Plain permalinks: each post's address is ?p=ID, and its stored page keeps that query.
$page_of = array_map( function ( $pid ) { return insightweb_si_qp_page( (string) get_permalink( $pid ) ); }, $post_ids );
$ok( count( array_unique( $page_of ) ) === 3 && ! in_array( '/', $page_of, true ), 'pages: each post is stored under its own ?p= page, not "/"' );

// The keywords for the two queries (ids read back by label).
insightweb_si_kw_ids( array( 'running shoes', 'trail boots' ), INSIGHTWEB_KW_OWNER_ROLES );
$kid = function ( string $label ) use ( $wpdb ) {
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE label = %s LIMIT 1', insightweb_si_table( 'keywords' ), $label ) );
};
$run = $kid( 'running shoes' );
$trl = $kid( 'trail boots' );
$ok( $run > 0 && $trl > 0, 'keywords: both queries have an id' );

// Daily query-page clicks over the last 28 days: two days in the window for the leader swap, one day for the trail page.
$obs    = insightweb_si_table( 'obs' );
$day    = function ( int $ago ) {
	return gmdate( 'Y-m-d', time() - $ago * DAY_IN_SECONDS );
};
$row = function ( int $kw, string $page, string $d, int $clicks ) use ( $wpdb, $obs ) {
	$wpdb->replace( $obs, array( 'kw_id' => $kw, 'page' => $page, 'page_key' => md5( $page ), 'src' => 'gsc', 'metric' => 'qp', 'period' => 'day', 'd' => $d, 'clicks' => $clicks, 'impr' => 0, 'pos' => 1.0, 'fetched' => gmdate( 'Y-m-d H:i:s' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
};
$row( $run, $page_of[0], $day( 6 ), 10 );
$row( $run, $page_of[1], $day( 6 ), 5 );
$row( $run, $page_of[0], $day( 5 ), 3 );
$row( $run, $page_of[1], $day( 5 ), 12 );
$row( $run, $page_of[0], $day( 4 ), 8 );
$row( $run, $page_of[1], $day( 4 ), 7 );
for ( $i = 2; $i <= 5; $i++ ) {
	$row( $trl, $page_of[2], $day( $i ), 8 );
}

// The feed is cached for six hours, keyed by the window's first day: clear it so the seeded rows are read.
delete_transient( 'insightweb_rec_qp_' . md5( gmdate( 'Y-m-d', time() - 28 * DAY_IN_SECONDS ) ) );
$feed = insightweb_rec_feed_query_pages( true );
$by_q = array();
foreach ( $feed as $q ) {
	$by_q[ $q['query'] ] = $q;
}
$ok( isset( $by_q['running shoes'] ) && 2 === count( $by_q['running shoes']['pages'] ), 'feed: "running shoes" has two addresses with clicks' );
$ok( isset( $by_q['running shoes'] ) && 'Best Running Shoes' === ( $by_q['running shoes']['titles'][ $page_of[0] ] ?? '' ), 'feed: the title of each address is read from its post' );
$ok( isset( $by_q['trail boots'] ) && 1 === count( $by_q['trail boots']['pages'] ), 'feed: "trail boots" has one address with clicks' );

// The builder with the feed just read: the conflict is an item; the near miss is not. The live list gives the builder the
// same feed, but only once Search Console is connected and has rows (the source state), so the builder is called directly
// here with the state set to ok.
$items = insightweb_rec_build(
	array(),
	array(),
	array(
		'query_pages'      => $feed,
		'source_states'    => array( 'gsc' => 'ok', 'search_console' => 'ok' ),
		'brand_check'      => 'insightweb_si_is_brand',
		'limit'            => 200,
		'min_impr'         => 50,
		'per_rule'         => 0,
		'from'             => 8,
		'to'               => 20,
		'term_curve'       => array(),
		'page_curve'       => array(),
		'rule_set_version' => 2,
		'ease'             => array(),
	)
);
$hits  = array();
foreach ( $items as $it ) {
	if ( is_array( $it ) && 'real-conflict' === ( $it['type'] ?? '' ) ) {
		$hits[] = (string) ( $it['target'] ?? '' );
	}
}
$ok( in_array( 'running shoes', $hits, true ), 'builder: the "running shoes" conflict is an item of type real-conflict' );
$ok( ! in_array( 'trail boots', $hits, true ), 'builder: the "trail boots" near miss is not an item' );

// Cleanup: the posts, the keyword rows, and the daily rows this test wrote.
foreach ( $post_ids as $pid ) {
	wp_delete_post( (int) $pid, true );
}
$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE src = 'gsc' AND metric = 'qp' AND kw_id IN (%d, %d)", $obs, $run, $trl ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
delete_transient( 'insightweb_rec_qp_' . md5( gmdate( 'Y-m-d', time() - 28 * DAY_IN_SECONDS ) ) );

echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
echo 'EXIT-STATUS ' . ( $fail ? 1 : 0 ) . "\n";
