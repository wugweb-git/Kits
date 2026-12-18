<?php
/**
 * Tests (no WordPress) for the Rank Math score read (audit item 17):
 *
 * 1. The scored posts are read in batches of 500 by post ID (keyset paging), never in one unbounded query.
 * 2. Every scored, published post still gets its path and score, clamped to 0–100; a non-numeric score is skipped.
 * 3. The batch's post caches are primed per batch, not for every post at once.
 *
 * Usage: php plugins/insightweb/tests/rankmath-scores-batch-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
define( 'INSIGHTWEB_DIR', dirname( __DIR__ ) . '/' );
const HOUR_IN_SECONDS = 3600;

$GLOBALS['T']     = array();
$GLOBALS['PRIME'] = array();
function __( $s ) { return $s; }
function insightweb_conn_blocked() { return false; }
function get_transient( $k ) { return $GLOBALS['T'][ $k ] ?? false; }
function set_transient( $k, $v ) { $GLOBALS['T'][ $k ] = $v; return true; }
function wp_list_pluck( $list, $f ) { return array_map( fn( $r ) => $r->$f, $list ); }
function _prime_post_caches( $ids, $a, $b ) { $GLOBALS['PRIME'][] = count( $ids ); }
function insightweb_si_object_path( $type, $id ) { return $id > 1200 ? '' : '/p/' . $id; }

/** A stand-in for $wpdb that answers the scored-post query by keyset: post_id > %d, LIMIT %d. */
class FakeDb {
	public $postmeta = 'wp_postmeta';
	public $posts    = 'wp_posts';
	public $queries  = array();
	public $rows     = array();
	public function prepare( $sql, ...$args ) {
		foreach ( $args as $a ) {
			$sql = preg_replace( '/%d/', (string) (int) $a, $sql, 1 );
		}
		return $sql;
	}
	public function get_results( $sql ) {
		$this->queries[] = $sql;
		preg_match( '/m\.post_id > (\d+) ORDER BY m\.post_id ASC LIMIT (\d+)/', $sql, $m );
		if ( ! $m ) {
			return array();
		}
		$after = (int) $m[1];
		$limit = (int) $m[2];
		$out   = array();
		foreach ( $this->rows as $r ) {
			if ( $r->post_id > $after ) {
				$out[] = $r;
				if ( count( $out ) === $limit ) {
					break;
				}
			}
		}
		return $out;
	}
}
$GLOBALS['wpdb'] = new FakeDb();

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

require_once INSIGHTWEB_DIR . 'includes/integrations/rank-math.php';

// 1,200 scored posts (IDs 1..1200) with scores 0..150 (clamped), plus one with a non-numeric score.
$rows = array();
for ( $i = 1; $i <= 1200; $i++ ) {
	$rows[] = (object) array( 'post_id' => $i, 'meta_value' => (string) ( $i % 151 ) );
}
$rows[] = (object) array( 'post_id' => 1201, 'meta_value' => 'n/a' );
$GLOBALS['wpdb']->rows = $rows;

$scores = insightweb_si_rankmath_scores();
$q      = $GLOBALS['wpdb']->queries;

t( 3 === count( $q ), 'the 1,201 scored posts are read in three batches' );
t( 0 === substr_count( implode( "\n", $q ), 'LIMIT -1' ) && 0 === count( array_filter( $q, fn( $s ) => false === strpos( $s, 'LIMIT' ) ) ), 'no query is unbounded' );
t( false !== strpos( $q[0], 'm.post_id > 0 ' ) && false !== strpos( $q[1], 'm.post_id > 500 ' ) && false !== strpos( $q[2], 'm.post_id > 1000 ' ), 'each batch starts after the last ID of the one before' );
t( array( 500, 500, 201 ) === $GLOBALS['PRIME'], 'post caches are primed per batch, not for every post at once' );
t( 1200 === count( $scores ) && '/p/1' === array_key_first( $scores ), 'every scored post (with a path) is in the result' );
t( 50 === $scores['/p/50'] && 100 === $scores['/p/150'] && 0 === $scores['/p/151'], 'scores are kept, clamped to 0–100 (150 becomes 100; 151 mod 151 is 0)' );
t( ! isset( $scores['/p/1201'] ), 'a non-numeric score is skipped' );
t( ! isset( $scores['/p/1201'] ) && 1200 === count( $scores ), 'a post with no path is left out' );
t( 1200 === count( $GLOBALS['T']['insightweb_rm_scores'] ?? array() ), 'the result is cached for 12 hours' );

echo $fails ? "\n$fails failed\n" : "\nall passed\n";
exit( $fails ? 1 : 0 );
