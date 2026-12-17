<?php
/**
 * Tests (no WordPress) for the AI-search view per page (B5, task 2): the join of AI referrals, citations and crawler
 * visits by page, and the two flags. Usage: php plugins/insightweb/tests/ai-search-test.php
 *
 * 1. A page with 4 search hits, no citations and a citation import is "crawled, not cited".
 * 2. The same page with no citation import has no flag.
 * 3. A page with 2 citations and no crawler hits is "cited, not crawled lately".
 * 4. A path with and without its trailing slash is one page, and the counts add up.
 * 5. A citation for another domain's page is not shown.
 * 6. Rows are sorted by sessions, then citations, then crawler hits.
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
$GLOBALS['perma'] = '/%postname%/';
function get_option( $n, $d = false ) { return 'permalink_structure' === $n ? $GLOBALS['perma'] : $d; }
function apply_filters( $h, $v ) { return $v; }
function home_url( $p = '' ) { return 'https://example.test' . $p; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function add_action() {}
function add_filter() {}
require dirname( __DIR__ ) . '/includes/db/keyword-sync.php';
require dirname( __DIR__ ) . '/includes/db/path-merge.php';
require dirname( __DIR__ ) . '/includes/functions/ai-search.php';

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }
function row_for( array $rows, string $path ): ?array {
	foreach ( $rows as $r ) {
		if ( $r['path'] === $path ) {
			return $r;
		}
	}
	return null;
}

// 1 and 2. Crawled, not cited: only with a citation import in the window.
$crawls = array( '/guide' => array( 'training' => 0, 'search' => 4, 'user' => 0, 'last' => '20261215' ) );
$rows   = insightweb_ai_search_rows( array(), array(), $crawls, true );
$r      = row_for( $rows, '/guide/' );
chk( null !== $r && 'crawled-not-cited' === $r['flag'], 'search hits with no citations and an import: crawled, not cited' );
$rows = insightweb_ai_search_rows( array(), array(), $crawls, false );
$r    = row_for( $rows, '/guide/' );
chk( null !== $r && '' === $r['flag'], 'the same without a citation import: no flag' );

// 3. Cited, not crawled lately.
$rows = insightweb_ai_search_rows( array(), array( '/news/' => array( 'chatgpt' => 1, 'perplexity' => 1 ) ), array(), true );
$r    = row_for( $rows, '/news/' );
chk( null !== $r && 2 === $r['cites'] && 'cited-not-crawled' === $r['flag'], 'two citations and no hits: cited, not crawled lately' );

// 4. One page, two forms of its path.
$rows = insightweb_ai_search_rows(
	array( '/guide/' => 10 ),
	array( '/guide' => array( 'chatgpt' => 2 ) ),
	array( '/guide/' => array( 'training' => 1, 'search' => 3, 'user' => 0, 'last' => '20261214' ) ),
	true
);
$r = row_for( $rows, '/guide/' );
chk( 1 === count( $rows ) && null !== $r && 10 === $r['sessions'] && 2 === $r['cites'] && 3 === $r['search'] && 1 === $r['training'], 'a path with and without its slash is one page, counts added up' );
chk( '' === $r['flag'], 'cited and crawled: no flag' );

// 5. Another domain's citation is not shown.
$rows = insightweb_ai_search_rows( array(), array( 'https://other.test/guide/' => array( 'chatgpt' => 5 ) ), array(), true );
chk( array() === $rows, 'a citation for another domain is not shown' );

// 6. Sorting.
$rows = insightweb_ai_search_rows(
	array( '/a/' => 5, '/b/' => 9, '/c/' => 5 ),
	array( '/c/' => array( 'chatgpt' => 1 ) ),
	array( '/a/' => array( 'training' => 0, 'search' => 1, 'user' => 0, 'last' => '20261215' ) ),
	true
);
chk( '/b/' === $rows[0]['path'] && '/c/' === $rows[1]['path'] && '/a/' === $rows[2]['path'], 'sessions first, then citations, then crawler hits' );

// 7. The "cited, not crawled lately" flag waits for 28 days of crawler visits (the oldest stored crawler day is at least
// 28 days old). The flag switches on the day the 28 days are complete.
$today = '20261218';
chk( '20261229' === insightweb_ai_cited_from( '20261201' ), 'the flag starts 28 days after the oldest crawler day' );
chk( false === insightweb_ai_cited_flag_on( '20261229', '20261228' ) && true === insightweb_ai_cited_flag_on( '20261229', '20261229' ), 'the flag is off the day before its start date and on from it' );
$first10 = '20261208'; // ten days of crawler data
$first28 = '20261120'; // twenty-eight days of crawler data
$rows10  = insightweb_ai_search_rows( array(), array( '/news/' => array( 'chatgpt' => 1 ) ), array(), true, insightweb_ai_cited_flag_on( insightweb_ai_cited_from( $first10 ), $today ) );
chk( '' === row_for( $rows10, '/news/' )['flag'], '10 days of crawler data: a cited, uncrawled page gets no flag' );
$rows28  = insightweb_ai_search_rows( array(), array( '/news/' => array( 'chatgpt' => 1 ) ), array(), true, insightweb_ai_cited_flag_on( insightweb_ai_cited_from( $first28 ), $today ) );
chk( 'cited-not-crawled' === row_for( $rows28, '/news/' )['flag'], '28 days of crawler data: the same page gets the flag' );
$rows10c = insightweb_ai_search_rows( array(), array(), array( '/guide' => array( 'training' => 0, 'search' => 4, 'user' => 0, 'last' => $today ) ), true, false );
chk( 'crawled-not-cited' === row_for( $rows10c, '/guide/' )['flag'], 'the crawled-never-cited flag is not gated' );

echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
exit( $fail ? 1 : 0 );
