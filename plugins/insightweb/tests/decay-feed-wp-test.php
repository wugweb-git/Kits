<?php
/**
 * The content decay feed on a WordPress install (Plan B9): insightweb_rec_decay_read() and insightweb_rec_feed_decay() in
 * includes/functions/rec-sources.php, reading the obs table.
 *
 * RUN ON A THROWAWAY INSTALL ONLY. It writes gsc rows into the obs table and sets a transient. Not on any site with data
 * you keep, and not on staging or production:
 *   wp --path=/path/to/throwaway eval-file plugins/insightweb/tests/decay-feed-wp-test.php
 * Or in a Playground (rec-wp/run-all.sh in the working notes runs it with the plugin mounted).
 *
 * It proves: a full month is the monthly row plus the daily rows of that month (no double count); the current, partial
 * month is never read; the page and the site are summed per month over both kinds of row; the year-earlier baseline and
 * the page's losing search terms come from the same rows; a blocked address is left out; no Search Console gives nothing.
 *
 * Seeded months (page /wf-decay/; site = the page plus /wf-other/ at 1,000 a month, 2025-09 to 2026-11, 15 months):
 *   2025-09..11: 100 a month (monthly rows); the term "wf decay term" 100 in 2025-10.
 *   2026-07: 50 (monthly); 2026-08: 20 (monthly) + 17 and 13 (daily rows) = 50.
 *   2026-09..11: 60 a month, each from one daily row; the term 40 in 2026-10 (monthly row).
 *   2026-12-05: 999 (daily, the current partial month): must not be read.
 *   So: recent (2026-09..11) 180, earlier (2025-09..11) 300, term lost 60.
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.DB, PluginCheck.Security.DirectDB -- a command-line test runner.

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'add_filter' ) ) {
	fwrite( STDERR, "Run with wp eval-file, on a throwaway install.\n" );
	exit( 1 );
}
$dir = defined( 'INSIGHTWEB_DIR' ) ? INSIGHTWEB_DIR : dirname( __DIR__ ) . '/';
require_once $dir . 'includes/functions/recommendation-log.php';
require_once $dir . 'includes/functions/rec-sources.php';

$fail = 0;
$ok   = function ( $cond, $name ) use ( &$fail ) { // called as $ok( condition, name )
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};

insightweb_si_install();
global $wpdb;
$obs = insightweb_si_table( 'obs' );
$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE src = 'gsc' AND page IN (%s, %s)", $obs, '/wf-decay/', '/wf-other/' ) );
delete_transient( 'insightweb_rec_decay_' . md5( '2026-11' ) );

$ids = insightweb_si_kw_ids( array( 'wf decay term' ), INSIGHTWEB_SI_ROLE_SEARCHED );
$kw  = (int) reset( $ids );

$seed_err = null;
$put      = function ( string $day, string $period, array $rows, array $metrics ) use ( &$seed_err ) {
	$r = insightweb_si_obs_replace_day( 'gsc', $day, $rows, $period, $metrics, 'gsc' );
	if ( is_wp_error( $r ) && null === $seed_err ) {
		$seed_err = $r->get_error_message();
	}
};

// Monthly rows, one write per month for both pages (a write replaces every row of its month and metrics).
$plan = array(
	'2025-09' => array( 'p' => 100 ),
	'2025-10' => array( 'p' => 100, 'term' => 100 ),
	'2025-11' => array( 'p' => 100 ),
	'2026-07' => array( 'p' => 50 ),
	'2026-08' => array( 'p' => 20 ),
	'2026-10' => array( 'term' => 40 ),
);
$ym_list  = array();
$i        = insightweb_rec_month_index( '2025-09' );
for ( $k = 0; $k < 15; $k++ ) {
	$ym_list[] = insightweb_rec_month_of( $i + $k );
}
foreach ( $ym_list as $ym ) {
	$rows = array( array( 0, '/wf-other/', md5( '/wf-other/' ), 'p', 1000, 10000, 5.0 ) );
	$p    = $plan[ $ym ]['p'] ?? null;
	$t    = $plan[ $ym ]['term'] ?? null;
	if ( null !== $p ) {
		$rows[] = array( 0, '/wf-decay/', md5( '/wf-decay/' ), 'p', $p, $p * 10, 5.0 );
	}
	if ( null !== $t ) {
		$rows[] = array( $kw, '/wf-decay/', md5( '/wf-decay/' ), 'qp', $t, $t * 10, 6.0 );
	}
	$put( $ym . '-01', 'month', $rows, array( 'p', 'qp' ) );
}

// Daily rows: two in August (a full month that also has a monthly row), one for each recent month, and the partial month.
$daily = array(
	'2026-08-05' => 17,
	'2026-08-06' => 13,
	'2026-09-15' => 60,
	'2026-10-15' => 60,
	'2026-11-15' => 60,
	'2026-12-05' => 999,
);
foreach ( $daily as $day => $c ) {
	$put( $day, 'day', array( array( 0, '/wf-decay/', md5( '/wf-decay/' ), 'p', $c, $c * 10, 5.0 ) ), array( 'p' ) );
}
$ok( null === $seed_err, 'seed: the rows are written (' . ( $seed_err ?? 'ok' ) . ')' );

$last_idx = insightweb_rec_month_index( '2026-11' );
$raw      = insightweb_rec_decay_read( $last_idx );
$m        = $raw['months']['/wf-decay/'] ?? array();

$ok( 100 === ( $m['2025-09'] ?? null ), 'read: a month with only a monthly row reads that row (2025-09 = 100)' );
$ok( 50 === ( $m['2026-08'] ?? null ), 'read: a month with a monthly row and daily rows adds them (2026-08 = 20 + 17 + 13 = 50)' );
$ok( 60 === ( $m['2026-10'] ?? null ), 'read: a month with only daily rows sums them (2026-10 = 60)' );
$ok( ! array_key_exists( '2026-12', $m ), 'read: the current partial month (2026-12) is not read for the page' );
$ok( ! array_key_exists( '2026-12', (array) ( $raw['site'] ?? array() ) ), 'read: the current partial month is not read for the site' );
$ok( 1100 === ( $raw['site']['2025-09'] ?? null ), 'read: the site is the page plus the other page (2025-09 = 1,100)' );
$ok( 'wf decay term' === array_key_first( (array) ( $raw['terms']['/wf-decay/'] ?? array() ) ), 'read: the page\'s search terms come from its qp rows, joined to the term label' );
$ok( 100 === ( $raw['terms']['/wf-decay/']['wf decay term']['2025-10'] ?? null ), 'read: the term\'s monthly clicks are kept by month (2025-10 = 100)' );

// The feed: the shaped row, from the same rows.
$rows = insightweb_rec_feed_decay( true, array(), '2026-12-18' );
$row  = null;
foreach ( $rows as $r ) {
	if ( '/wf-decay/' === $r['target'] ) {
		$row = $r;
	}
}
$ok( null !== $row, 'feed: /wf-decay/ fires (page down 40%, site flat)' );
$ok( null !== $row && 180 === $row['recent'] && 300 === $row['earlier'], 'feed: recent 180 and earlier 300 over the same three months each' );
$ok( null !== $row && true === $row['yoy'] && '2025-09' === $row['baseline_from'] && '2025-11' === $row['baseline_to'], 'feed: the year-earlier baseline (2025-09 to 2025-11), the site has 15 months' );
$ok( null !== $row && isset( $row['terms'][0] ) && 'wf decay term' === $row['terms'][0]['term'] && 60 === $row['terms'][0]['lost'], 'feed: the losing term is listed with the clicks it lost (60)' );
$ok( null !== $row && '2026-09' === $row['recent_from'] && '2026-11' === $row['recent_to'], 'feed: the recent months are the last three full months (2026-09 to 2026-11)' );

// A blocked address is left out.
$blocked = insightweb_rec_feed_decay( true, array( '/wf-decay/' ), '2026-12-18' );
$ok( ! in_array( '/wf-decay/', array_column( $blocked, 'target' ), true ), 'blocked: an address with an open issue or a redirect gets no row' );

// No Search Console: nothing.
$ok( array() === insightweb_rec_feed_decay( false, array(), '2026-12-18' ), 'no Search Console: the feed is empty' );

// The wiring the daily run and the Overview use: the feeds carry the decay feed, and the redirect map reads here.
$all = insightweb_rec_feeds();
$ok( array_key_exists( 'decay', $all ) && is_array( $all['decay'] ), 'wiring: insightweb_rec_feeds() carries the decay feed' );
$ok( is_array( insightweb_rec_redirect_map() ), 'wiring: the redirect map reads on this install' );

echo ( $fail ? 'FAILED ' : 'All passed ' ) . "decay-feed-wp: $fail failing\n";
