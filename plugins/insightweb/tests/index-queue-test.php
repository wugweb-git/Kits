<?php
/**
 * The not-indexed queue order (O9 phase 2, the pure part) with no WordPress:
 *
 * 1. The weights: hub 3, article 2, listing 1, other 1, through the filter insightweb_index_role_weights.
 * 2. The value: 28-day impressions plus role weight x min(pages, 50); unknown impressions count as 0.
 * 3. A large group with no impressions does not outrank a small group people see; two groups with no impressions rank
 *    by role weight x capped page count.
 * 4. The action text by class: one for each class, and an unknown class reads as "other".
 * 5. The queue: sorted by value, ties by id; intended groups listed apart and never in the queue.
 * 6. The live rule output is unchanged: insightweb_rec_not_indexed_group() returns the same bytes as before this change
 *    (the hashes were taken from origin/main before the change).
 *
 * Usage: php plugins/insightweb/tests/index-queue-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/' );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}
if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}

$GLOBALS['iq_fail']    = 0;
$GLOBALS['iq_filters'] = array();

if ( ! function_exists( '__' ) ) {
	function __( $s, $d = '' ) {
		unset( $d );
		return $s;
	}
}
if ( ! function_exists( '_n' ) ) {
	function _n( $one, $many, $n, $d = '' ) {
		unset( $d );
		return 1 === (int) $n ? $one : $many;
	}
}
if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $s ) {
		return (string) $s;
	}
}
if ( ! function_exists( 'add_action' ) ) {
	function add_action() {}
}
if ( ! function_exists( 'add_filter' ) ) {
	function add_filter() {}
}
if ( ! function_exists( 'apply_filters' ) ) {
	/** Stub: a filter runs only when a test has added one to $GLOBALS['iq_filters']. */
	function apply_filters( $hook, $value = null ) {
		if ( isset( $GLOBALS['iq_filters'][ $hook ] ) ) {
			return $GLOBALS['iq_filters'][ $hook ]( $value );
		}
		return $value;
	}
}
if ( ! function_exists( 'get_transient' ) ) {
	function get_transient( $k ) {
		unset( $k );
		return false;
	}
}
if ( ! function_exists( 'set_transient' ) ) {
	function set_transient( $k, $v, $t = 0 ) {
		unset( $k, $v, $t );
		return true;
	}
}

/** One check: prints ok or FAIL, counts failures. */
function iq_chk( bool $ok, string $what ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		$GLOBALS['iq_fail']++;
	}
}

require_once __DIR__ . '/../includes/functions/rec-sources.php';
require_once __DIR__ . '/../includes/functions/recommendation-log.php';
require_once __DIR__ . '/../includes/functions/recommendations.php';
require_once __DIR__ . '/../includes/functions/index-queue.php';

// 1. Weights.
$w = insightweb_index_role_weights();
iq_chk( 3 === $w['hub'] && 2 === $w['article'] && 1 === $w['listing'] && 1 === $w['other'], 'weights: hub 3, article 2, listing 1, other 1' );
$GLOBALS['iq_filters']['insightweb_index_role_weights'] = fn( $v ) => array_merge( $v, array( 'listing' => 10 ) );
iq_chk( 10 === insightweb_index_role_weights()['listing'], 'weights: the filter changes a weight' );
unset( $GLOBALS['iq_filters']['insightweb_index_role_weights'] );

// 2. Value.
$w = insightweb_index_role_weights();
iq_chk( 315.0 === insightweb_index_value( 300, 'hub', 5, $w ), 'value: 300 impressions, hub of 5 pages = 315' );
iq_chk( 50.0 === insightweb_index_value( 0, 'listing', 400, $w ), 'value: listing of 400 pages, no impressions = 50 (pages capped at 50)' );
iq_chk( 0.0 === insightweb_index_value( 0, 'other', 0, $w ), 'value: nothing known, nothing counted = 0' );

// 3. No-impression groups rank by role x capped pages; a seen page group outranks them.
$hub   = insightweb_index_value( 0, 'hub', 4, $w );
$list  = insightweb_index_value( 0, 'listing', 60, $w );
$art   = insightweb_index_value( 0, 'article', 3, $w );
iq_chk( $list > $hub && $hub > $art, 'no impressions: listing of 60 (50) > hub of 4 (12) > article of 3 (6)' );
iq_chk( insightweb_index_value( 300, 'hub', 5, $w ) > insightweb_index_value( 0, 'listing', 400, $w ), 'a hub of 5 pages with 300 impressions outranks a listing of 400 with none' );
iq_chk( insightweb_index_value( 0, 'other', 7, $w ) === insightweb_index_value( 0, 'other', 7, $w ), 'value is the same for the same input' );

// 4. Action text by class.
$classes = array( 'unknown', 'google_choice', 'intended', 'other' );
$texts   = array_map( 'insightweb_index_action', $classes );
iq_chk( count( array_unique( $texts ) ) === 4 && array_reduce( $texts, fn( $ok, $t ) => $ok && '' !== $t, true ), 'action: a distinct, non-empty text for each class' );
iq_chk( insightweb_index_action( 'no-such-class' ) === insightweb_index_action( 'other' ), 'action: an unknown class reads as other' );
iq_chk( false !== stripos( insightweb_index_action( 'unknown' ), 'sitemap' ), 'action: unknown mentions the sitemap' );

// 5. Queue: sorted by value, ties by id, intended apart.
$items = array(
	array( 'id' => 'b', 'class' => 'google_choice', 'impr' => 300, 'role' => 'hub', 'pages' => 5 ),
	array( 'id' => 'a', 'class' => 'unknown', 'impr' => 0, 'role' => 'listing', 'pages' => 400 ),
	array( 'id' => 'c', 'class' => 'intended', 'impr' => 9000, 'role' => 'hub', 'pages' => 50 ),
	array( 'id' => 'd', 'class' => 'other', 'impr' => 0, 'role' => 'listing', 'pages' => 400 ),
	array( 'id' => 'e', 'class' => 'unknown', 'impr' => 10, 'role' => 'other', 'pages' => 1 ),
);
$q = insightweb_index_queue( $items, $w );
$ids = array_column( $q['queue'], 'id' );
iq_chk( array( 'b', 'a', 'd', 'e' ) === $ids, 'queue: by value, ties by id (b 315, a and d 50 tie so a first, e 11)' );
iq_chk( array( 'c' ) === array_column( $q['intended'], 'id' ), 'queue: intended listed apart' );
iq_chk( ! in_array( 'c', $ids, true ), 'queue: intended never in the queue' );
iq_chk( isset( $q['queue'][0]['value'] ) && 315.0 === $q['queue'][0]['value'], 'queue: each entry carries its value' );

// 6. The live rule output matches the recorded bytes (the expected values follow rule set 4; G2 raised it from 2 and G7 from 3, and each time the only byte change is the rule_set number).
$g1 = array( 'section' => 'news', 'class' => 'google_choice', 'members' => array( '/news/a/', '/news/b/', '/news/a/', '/news/c/' ), 'reasons' => array( 'Crawled - currently not indexed' => 3, 'Discovered - currently not indexed' => 1 ), 'impr' => 120, 'impr_known' => 3 );
$g2 = array( 'section' => 'home', 'class' => 'intended', 'members' => array( '/' ), 'reasons' => array(), 'impr' => null, 'impr_known' => 0 );
iq_chk( '737aac568d46083e1e5bd55ef04e57fd' === md5( serialize( insightweb_rec_not_indexed_group( 'news|google_choice', $g1 ) ) ), 'rule output: a google_choice group is byte-identical to before' );
iq_chk( '99f69b954be918788a1f8bde98920e81' === md5( serialize( insightweb_rec_not_indexed_group( 'home|intended', $g2 ) ) ), 'rule output: an intended group is byte-identical to before' );

echo $GLOBALS['iq_fail'] ? "\n{$GLOBALS['iq_fail']} FAILED\n" : "\nAll passed\n";
exit( $GLOBALS['iq_fail'] ? 1 : 0 );
