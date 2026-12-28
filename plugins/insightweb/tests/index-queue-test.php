<?php
/**
 * The not-indexed queue order (O9 phase 2, approved 5-signal deterministic model) with no WordPress:
 *
 * 1. Rejected hub:3 / article:2 / listing:1 / other:1 weights and filter override are removed.
 * 2. All five signals are separate, measurable values (no incompatible-unit addition).
 * 3. Precedence: existence -> function -> consumption -> discovery -> importance -> deterministic id tie-break.
 * 4. Unknown consumption (null) stays distinguishable from zero (0); unknown discovery (1) stays distinct from orphaned (0).
 * 5. Intended groups are listed apart and never enter the active queue.
 * 6. The live rule output hashes from insightweb_rec_not_indexed_group() remain unchanged.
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

// 1. Rejected weights and filter override are gone.
$GLOBALS['iq_filters']['insightweb_index_role_weights'] = fn( $v ) => array( 'listing' => 999 );
iq_chk( array() === insightweb_index_role_weights(), 'rejected role weights removed and filter override ignored' );
unset( $GLOBALS['iq_filters']['insightweb_index_role_weights'] );

// 2. Five signals stay separate and preserve unknown vs zero.
$s_unk = insightweb_index_five_signals( array( 'id' => 'u', 'class' => 'unknown', 'function' => 'commercial', 'impr' => null, 'clicks' => null ) );
iq_chk( 2 === $s_unk['existence'] && 3 === $s_unk['function'] && false === $s_unk['consumption_known'] && null === $s_unk['impr'] && 1 === $s_unk['discovery'] && 0 === $s_unk['importance'], 'signals: unknown consumption stays null (distinct from 0) and unknown discovery is 1' );

$s_zero = insightweb_index_five_signals( array( 'id' => 'z', 'class' => 'unknown', 'function' => 'commercial', 'impr' => 0, 'clicks' => 0, 'in_sitemap' => false, 'linked' => false, 'active_entity' => true ) );
iq_chk( true === $s_zero['consumption_known'] && 0 === $s_zero['impr'] && 0 === $s_zero['discovery'] && 1 === $s_zero['importance'], 'signals: known zero consumption, orphaned discovery (0), and active_entity importance (1) preserved' );

// 3. Action text by class.
$classes = array( 'unknown', 'google_choice', 'intended', 'other' );
$texts   = array_map( 'insightweb_index_action', $classes );
iq_chk( count( array_unique( $texts ) ) === 4 && array_reduce( $texts, fn( $ok, $t ) => $ok && '' !== $t, true ), 'action: a distinct, non-empty text for each class' );
iq_chk( insightweb_index_action( 'no-such-class' ) === insightweb_index_action( 'other' ), 'action: an unknown class reads as other' );
iq_chk( false !== stripos( insightweb_index_action( 'unknown' ), 'sitemap' ), 'action: unknown mentions the sitemap' );

// 4. Queue ordering: existence -> function -> consumption -> discovery -> importance -> id; intended apart.
$items = array(
	array( 'id' => 'content-clicks', 'class' => 'unknown', 'function' => 'content', 'clicks' => 20, 'impr' => 500, 'discovery' => 'full', 'active_entity' => true ),
	array( 'id' => 'service-nodata', 'class' => 'unknown', 'function' => 'commercial', 'clicks' => null, 'impr' => null, 'discovery' => 'partial', 'active_entity' => true ),
	array( 'id' => 'case-full',      'class' => 'unknown', 'function' => 'case_study', 'clicks' => 0, 'impr' => 10, 'discovery' => 'full' ),
	array( 'id' => 'case-orphaned',  'class' => 'unknown', 'function' => 'case_study', 'clicks' => 0, 'impr' => 10, 'discovery' => 'orphaned' ),
	array( 'id' => 'intended-high',  'class' => 'intended', 'function' => 'commercial', 'clicks' => 999, 'impr' => 9000, 'discovery' => 'full', 'active_entity' => true ),
	array( 'id' => 'utility-tie-b',  'class' => 'other', 'function' => 'utility', 'clicks' => 0, 'impr' => 0, 'discovery' => 'orphaned' ),
	array( 'id' => 'utility-tie-a',  'class' => 'other', 'function' => 'utility', 'clicks' => 0, 'impr' => 0, 'discovery' => 'orphaned' ),
);
$q   = insightweb_index_queue( $items );
$ids = array_column( $q['queue'], 'id' );
iq_chk(
	array( 'service-nodata', 'case-full', 'case-orphaned', 'content-clicks', 'utility-tie-a', 'utility-tie-b' ) === $ids,
	'queue: ordered by 5-signal precedence (commercial w/o GSC ahead of content, full discovery ahead of orphaned, ties by id)'
);
iq_chk( array( 'intended-high' ) === array_column( $q['intended'], 'id' ), 'queue: intended listed apart' );
iq_chk( ! in_array( 'intended-high', $ids, true ), 'queue: intended never in the queue' );
iq_chk( isset( $q['queue'][0]['signals']['function'] ) && 3 === $q['queue'][0]['signals']['function'], 'queue: each entry carries its 5-signal tuple' );

// 5. The live rule output matches the recorded bytes (unchanged).
$g1 = array( 'section' => 'news', 'class' => 'google_choice', 'members' => array( '/news/a/', '/news/b/', '/news/a/', '/news/c/' ), 'reasons' => array( 'Crawled - currently not indexed' => 3, 'Discovered - currently not indexed' => 1 ), 'impr' => 120, 'impr_known' => 3 );
$g2 = array( 'section' => 'home', 'class' => 'intended', 'members' => array( '/' ), 'reasons' => array(), 'impr' => null, 'impr_known' => 0 );
iq_chk( 'cfd461ba5b91028757632d66034a6096' === md5( serialize( insightweb_rec_not_indexed_group( 'news|google_choice', $g1 ) ) ), 'rule output: a google_choice group is byte-identical to before' );
iq_chk( 'e60b02100e7ce38a0e24ce0fe1b8d321' === md5( serialize( insightweb_rec_not_indexed_group( 'home|intended', $g2 ) ) ), 'rule output: an intended group is byte-identical to before' );

echo $GLOBALS['iq_fail'] ? "\n{$GLOBALS['iq_fail']} FAILED\n" : "\nAll passed\n";
exit( $GLOBALS['iq_fail'] ? 1 : 0 );
