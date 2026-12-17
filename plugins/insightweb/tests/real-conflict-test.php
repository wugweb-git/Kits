<?php
/**
 * Real conflicts (B8, rule set 2): the head-term matcher and the rule itself (includes/functions/rec-conflicts.php), pure.
 * Two of this site's addresses share one query's clicks, the leading address swaps between them, and their titles share
 * the query's head term. Under 20 clicks, a leader with over 65% of the clicks, fewer than two changes of the leader, or
 * titles that do not share the head term never fire.
 *
 * Usage: php plugins/insightweb/tests/real-conflict-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
function __( $s, $d = '' ) { return $s; }
require dirname( __DIR__ ) . '/includes/functions/rec-conflicts.php';

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }

$brand = static fn( string $w ): bool => 'acme' === $w;

// Head words: lower case, no stop words, no brand words, each word once.
chk( array( 'running', 'shoes' ) === insightweb_rec_head_words( 'The Running Shoes' ), 'head words drop stop words and keep the rest in order' );
chk( array( 'running', 'shoes' ) === insightweb_rec_head_words( 'Acme running shoes', $brand ), 'head words drop the site brand word' );
chk( array( 'running', 'shoes' ) === insightweb_rec_head_words( 'running SHOES running', null ), 'head words are lower case and unique' );

// Head term: every word for a query of two words or fewer, two words for three or more, in both titles.
chk( true === insightweb_rec_head_term_shared( 'running shoes', 'Best Running Shoes 2026', 'Running Shoes Guide' ), 'two-word query: both titles hold both words' );
chk( false === insightweb_rec_head_term_shared( 'running shoes', 'Best Running Shoes', 'Trail Boots Guide' ), 'two-word query: one title lacks a word' );
chk( true === insightweb_rec_head_term_shared( 'best trail running shoes', 'Trail Running Guide', 'Best Running Shoes for Trail' ), 'three-plus-word query: each title holds two of its words' );
chk( false === insightweb_rec_head_term_shared( 'best trail running shoes', 'Trail Running Guide', 'Boots Guide' ), 'three-plus-word query: one title holds none of them' );
chk( true === insightweb_rec_head_term_shared( 'acme running', 'Running Guide', 'Acme Running Shoes', $brand ), 'brand word dropped from the query; the one word left is in both titles' );
chk( false === insightweb_rec_head_term_shared( 'the and of', 'A guide', 'B guide' ), 'a query of stop words only has no head term' );

// The rule. A clean case: 70 clicks, 40 on /a/ (57%), the lead changes three times, titles share the head term.
$daily = array(
	'2026-12-01' => array( '/a/' => 10, '/b/' => 5 ),
	'2026-12-02' => array( '/a/' => 3, '/b/' => 12 ),
	'2026-12-03' => array( '/a/' => 8, '/b/' => 7 ),
	'2026-12-04' => array( '/a/' => 2, '/b/' => 9 ),
);
$titles = array( '/a/' => 'Best Running Shoes', '/b/' => 'Running Shoes Guide' );
$hit    = insightweb_rec_real_conflict( 'running shoes', array( '/a/' => 40, '/b/' => 30 ), $daily, $titles, $brand );
chk( is_array( $hit ), 'a real overlap fires' );
chk( is_array( $hit ) && '/a/' === $hit['leader'], 'the leading address is the one with most clicks' );
chk( is_array( $hit ) && 30.0 === (float) $hit['impact'], 'impact is the clicks outside the leading address (70 - 40)' );
chk( is_array( $hit ) && 3 === $hit['changes'], 'the changes of the leading address are counted by day' );

chk( null === insightweb_rec_real_conflict( 'running shoes', array( '/a/' => 12, '/b/' => 7 ), $daily, $titles, $brand ), 'under 20 clicks on the query: no item' );
chk( null === insightweb_rec_real_conflict( 'running shoes', array( '/a/' => 50 ), $daily, $titles, $brand ), 'one address with clicks is no conflict' );
chk( null === insightweb_rec_real_conflict( 'running shoes', array( '/a/' => 66, '/b/' => 34 ), $daily, $titles, $brand ), 'a leader with 66% of the clicks is over the limit' );
chk( is_array( insightweb_rec_real_conflict( 'running shoes', array( '/a/' => 65, '/b/' => 35 ), $daily, $titles, $brand ) ), 'a leader with exactly 65% is still allowed' );

$once = array(
	'2026-12-01' => array( '/a/' => 10, '/b/' => 5 ),
	'2026-12-02' => array( '/a/' => 9, '/b/' => 4 ),
	'2026-12-03' => array( '/a/' => 2, '/b/' => 12 ),
);
chk( null === insightweb_rec_real_conflict( 'running shoes', array( '/a/' => 40, '/b/' => 30 ), $once, $titles, $brand ), 'the leader changed once: no item (needs two)' );

$gap = array(
	'2026-12-01' => array( '/a/' => 10, '/b/' => 5 ),
	'2026-12-03' => array( '/a/' => 2, '/b/' => 12 ),
	'2026-12-04' => array( '/a/' => 8, '/b/' => 7 ),
);
chk( is_array( insightweb_rec_real_conflict( 'running shoes', array( '/a/' => 40, '/b/' => 30 ), $gap, $titles, $brand ) ), 'a day with no rows is skipped, not counted as a change' );

chk( null === insightweb_rec_real_conflict( 'running shoes', array( '/a/' => 40, '/b/' => 30 ), $daily, array( '/a/' => 'Best Running Shoes', '/b/' => 'Kitchen Knives' ), $brand ), 'titles that do not share the head term: no item' );
chk( null === insightweb_rec_real_conflict( 'running shoes', array( '/a/' => 40, '/b/' => 30 ), $daily, array( '/a/' => 'Best Running Shoes' ), $brand ), 'a missing title: no item' );

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
