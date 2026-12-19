<?php
/**
 * Tests (no WordPress) for the RankWeb SEO score read (SEO score (RankWeb) column, Pages tab):
 *
 * 1. With RankWeb inactive the reader returns nothing and makes no query at all (InsightWeb works standalone).
 * 2. With RankWeb active it reads the per-page integer _rankweb_score, keyed by the page's address.
 * 3. A real 0 is kept as 0; a page with no stored score is absent (the cell then shows the missing-value word, never 0);
 *    a non-numeric value is skipped; values are clamped to 0–100 for display only.
 * 4. The scored posts are read in batches of 500 by post ID (keyset paging), and the result is cached for an hour.
 *
 * Usage: php plugins/insightweb/tests/rankweb-score-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
define( 'INSIGHTWEB_DIR', dirname( __DIR__ ) . '/' );
const HOUR_IN_SECONDS = 3600;

$GLOBALS['T']     = array();
$GLOBALS['PRIME'] = array();
$GLOBALS['Q']     = 0;
function __( $s ) { return $s; }
function get_transient( $k ) { return $GLOBALS['T'][ $k ] ?? false; }
function set_transient( $k, $v ) { $GLOBALS['T'][ $k ] = $v; return true; }
function wp_list_pluck( $list, $f ) { return array_map( fn( $r ) => $r->$f, $list ); }
function _prime_post_caches( $ids, $a, $b ) { $GLOBALS['PRIME'][] = count( $ids ); }
function insightweb_si_object_path( $type, $id ) { return $id > 1200 ? '' : '/p/' . $id; }

/** Stand-in for $wpdb: answers the keyset query for the postmeta key it is asked for. */
class FakeDb {
	public $postmeta = 'wp_postmeta';
	public $posts    = 'wp_posts';
	public $rows     = array(); // post_id => meta_value (published, with the key)
	public $key      = '';
	public function prepare( $sql, ...$args ) {
		$i = 0;
		return preg_replace_callback( '/%[sd]/', function ( $m ) use ( &$i, $args ) {
			$a = $args[ $i++ ];
			return '%d' === $m[0] ? (string) (int) $a : "'" . $a . "'";
		}, $sql );
	}
	public function get_results( $sql ) {
		++$GLOBALS['Q'];
		if ( ! preg_match( "/m\.meta_key = '([^']+)'/", $sql, $k ) || ! preg_match( '/m\.post_id > (\d+) ORDER BY m\.post_id ASC LIMIT (\d+)/', $sql, $m ) ) {
			return array();
		}
		$after = (int) $m[1];
		$limit = (int) $m[2];
		$out   = array();
		ksort( $this->rows );
		foreach ( $this->rows as $id => $v ) {
			if ( $id > $after && count( $out ) < $limit ) {
				$out[] = (object) array( 'post_id' => $id, 'meta_value' => $v );
			}
		}
		return $out;
	}
}
$GLOBALS['wpdb'] = new FakeDb();

$fail = 0;
$check = function ( $cond, $name ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};

require_once INSIGHTWEB_DIR . 'includes/integrations/rankweb.php';

// 1. RankWeb inactive: nothing is read, no query is made.
$check( false === insightweb_si_rankweb_active(), 'inactive: RankWeb is not reported active' );
$GLOBALS['Q'] = 0;
$check( array() === insightweb_si_rankweb_scores() && 0 === $GLOBALS['Q'], 'inactive: no scores and no query at all' );

// RankWeb active: its constant and its site-average function are present.
define( 'RANKWEB_VERSION', '2.7.0' );
function rankweb_seo_score_site() { return array( 'score' => null, 'count' => 0 ); }

// 2 and 3. Stored scores: a real 0, a value, a page with no score (no row), a non-numeric value, and an out-of-range value.
$GLOBALS['wpdb']->rows = array( 3 => '0', 4 => '72', 5 => 'n/a', 6 => '140' );
$check( true === insightweb_si_rankweb_active(), 'active: RankWeb is reported active' );
$s = insightweb_si_rankweb_scores();
$check( isset( $s['/p/3'] ) && 0 === $s['/p/3'], 'a real 0 is kept as 0' );
$check( 72 === ( $s['/p/4'] ?? null ), 'a stored value is read by the page address' );
$check( ! array_key_exists( '/p/5', $s ), 'a non-numeric value is skipped' );
$check( 100 === ( $s['/p/6'] ?? null ), 'an out-of-range value is clamped to 100 for display' );
$check( ! array_key_exists( '/p/7', $s ), 'a page with no stored score is absent (its cell shows the missing word)' );

// 4. Batches of 500 by ID, and the cache.
$GLOBALS['T']    = array();
$GLOBALS['Q']    = 0;
$GLOBALS['PRIME'] = array();
$GLOBALS['wpdb']->rows = array();
for ( $i = 1; $i <= 1100; $i++ ) {
	$GLOBALS['wpdb']->rows[ $i ] = (string) ( $i % 101 );
}
$big = insightweb_si_rankweb_scores();
$check( 1100 === count( $big ), 'large set: every page with a score is read' );
$check( 3 === $GLOBALS['Q'], 'large set: read in three keyset batches (500, 500, 100), not one unbounded query' );
$check( array( 500, 500, 100 ) === $GLOBALS['PRIME'], 'large set: post caches primed per batch' );
$before = $GLOBALS['Q'];
insightweb_si_rankweb_scores();
$check( $before === $GLOBALS['Q'], 'the second call is served from the cache (no query)' );
$check( isset( $GLOBALS['T']['insightweb_rw_scores'] ), 'the result is cached under insightweb_rw_scores' );

// The brand icon: a copy of RankWeb's icon is shipped in InsightWeb's own icon folder and registered beside the Rank Math tile.
$root = dirname( __DIR__ );
$check( is_file( $root . '/assets/admin/icons/rankweb.svg' ), 'the RankWeb tile is shipped in assets/admin/icons (no read from RankWeb at run time)' );
$comp = file_get_contents( $root . '/admin/components.php' );
$check( 1 === preg_match( "/'rankweb' => 'rankweb'/", $comp ), 'the RankWeb tile is registered in insightweb_brand_files()' );
$check( 1 === preg_match( "/'rankmath' => 'rank-math'/", $comp ), 'the Rank Math tile is registered beside it' );

echo $fail ? "\n$fail FAILED\n" : "\nall ok\n";
exit( $fail ? 1 : 0 );
