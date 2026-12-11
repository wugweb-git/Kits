<?php
/**
 * Tests (no WordPress, no network) for the site's own Google Trends readers (includes/integrations/trends.php):
 *
 * 1. The RSS feed is parsed: titles, approximate traffic, day; a broken feed is an error.
 * 2. Only items that name a topic or keyword are kept; exclude words drop a term; counts match the worker's.
 * 3. "2,000+" and "50K+" become numbers.
 * 4. SerpApi interest: 12-month averages, scaled so the anchor = 100; a missing anchor stores nothing.
 * 5. The anchor: the site's own, else the first interest keyword, never compared with itself.
 * 6. SerpApi related searches: +250% is growth 3.5, Breakout has no growth, exclude words drop a term.
 * 7. Bright Data (brightdata.php): series matched to keywords by place and scaled to the anchor; one series for several
 *    keywords stores nothing; the rising list of related queries is read and noted as Bright Data.
 * 8. Glimpse (glimpse.php): months read from several answer shapes, weeks summed by month, the running month left out;
 *    the keywords asked are the interest list, once each, at most 40.
 *
 * Usage: php plugins/insightweb/tests/trends-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
const DAY_IN_SECONDS  = 86400;
const HOUR_IN_SECONDS = 3600;
class WP_Error {
	public $m;
	public function __construct( $c = '', $m = '' ) { $this->m = $m; }
	public function get_error_message() { return $this->m; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function __( $s ) { return $s; }
function add_action() {}
function add_filter() {}
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function wp_date( $f, $t = null ) { return gmdate( $f, null === $t ? time() : $t ); }
function insightweb_si_not_plural_words() { return array(); }
function insightweb_si_rising_market() { return array( 'country' => 'IN', 'language' => 'en' ); }
function insightweb_si_brightdata_trends_url_test() { return insightweb_si_brightdata_trends_url( array( 'animal welfare', 'stray dogs' ), 'today 12-m' ); }
function insightweb_si_norm( string $s ): string {
	$s = mb_strtolower( wp_strip_all_tags( $s ) );
	$s = str_replace( array( '.', "'", '’' ), '', $s );
	$s = (string) preg_replace( '/[^\p{L}\p{M}\p{N}{}]+/u', ' ', $s );
	$w = preg_split( '/\s+/u', trim( $s ) );
	foreach ( (array) $w as $i => $word ) {
		if ( preg_match( '/^[a-z]{4,}s$/', $word ) && ! preg_match( '/(ss|us|is|ous)$/', $word ) ) {
			$w[ $i ] = substr( $word, 0, -1 );
		}
	}
	return trim( implode( ' ', (array) $w ) );
}
require dirname( __DIR__ ) . '/includes/integrations/trends.php';
require dirname( __DIR__ ) . '/includes/integrations/brightdata.php';
require dirname( __DIR__ ) . '/includes/integrations/glimpse.php';

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }

// 1. Parsing.
$xml   = '<?xml version="1.0" encoding="UTF-8"?><rss xmlns:ht="https://trends.google.com/trending/rss" version="2.0"><channel><title>Daily Search Trends</title>'
	. '<item><title>Stray dogs rule</title><ht:approx_traffic>2,000+</ht:approx_traffic><pubDate>Mon, 30 Nov 2026 06:10:00 +0000</pubDate></item>'
	. '<item><title>Tiger census 2026</title><ht:approx_traffic>50K+</ht:approx_traffic><pubDate>Mon, 30 Nov 2026 05:00:00 +0000</pubDate></item>'
	. '<item><title>Big film trailer</title><ht:approx_traffic>500K+</ht:approx_traffic><pubDate>Mon, 30 Nov 2026 05:00:00 +0000</pubDate></item>'
	. '<item><title>Cricket final</title><ht:approx_traffic>1M+</ht:approx_traffic><pubDate>Mon, 30 Nov 2026 04:00:00 +0000</pubDate></item>'
	. '<item><title>Tiger movie cast</title><ht:approx_traffic>10K+</ht:approx_traffic><pubDate>Mon, 30 Nov 2026 04:00:00 +0000</pubDate></item>'
	. '<item><title></title></item></channel></rss>';
$items = insightweb_si_trends_rss_parse( $xml );
chk( is_array( $items ) && 5 === count( $items ), 'five items with a title are read; an empty title is skipped' );
chk( array( 'Stray dogs rule', '2,000+', '2026-11-30' ) === array_slice( $items[0], 0, 3 ), 'title, approximate traffic (ht: namespace) and day' );
chk( is_wp_error( insightweb_si_trends_rss_parse( '<html>blocked</html>' ) ) && is_wp_error( insightweb_si_trends_rss_parse( '' ) ), 'an HTML page or an empty answer is an error' );

// 2. Filters.
$lists = array(
	'topics'   => array( 'Stray dogs' ),
	'keywords' => array( 'tiger' ),
	'exclude'  => array( 'movie', 'film', 'cast' ),
);
$body  = insightweb_si_trends_rss_body( $items, $lists );
$terms = array_column( $body['rising'], 'term' );
chk( array( 'Stray dogs rule', 'Tiger census 2026' ) === $terms, 'kept: the items that name a topic or keyword and have no exclude word' );
chk( 5 === $body['info']['trending'] && 3 === $body['info']['kept'] && 1 === $body['info']['excluded'], 'counts: 5 trending, 3 name our vocabulary, 1 has an exclude word' );
$why = array_column( $body['dropped'], 'filter', 'term' );
chk( 'vocabulary' === $why['Cricket final'] && 'vocabulary' === $why['Big film trailer'] && 'exclude' === $why['Tiger movie cast'], 'each drop says which filter' );
chk( 'trends_rss' === $body['source'] && null === $body['rising'][0]['growth'] && false !== strpos( $body['rising'][0]['note'], '2,000+' ), 'source trends_rss, no growth, the traffic in the note' );
chk( 2 === count( array_filter( $body['obs'], fn( $o ) => 'traffic' === $o['metric'] ) ) && 'traffic' === $body['obs'][0]['metric'] && 'day' === $body['obs'][0]['period'] && 50000 === $body['obs'][1]['value'], 'a traffic figure per kept term' );
chk( ! insightweb_si_trends_in_vocab( 'tigerland', array( 'tiger' ) ), 'whole words only: "tigerland" does not name "tiger"' );
chk( '' === insightweb_si_trends_excluded( 'broadcast news', array( 'cast' ) ), 'an exclude word matches whole words only' );

// 3. Traffic.
chk( 2000 === insightweb_si_trends_traffic( '2,000+' ) && 50000 === insightweb_si_trends_traffic( '50K+' ) && 1000000 === insightweb_si_trends_traffic( '1M+' ) && null === insightweb_si_trends_traffic( '' ), 'traffic text becomes a number' );

// 4. Interest.
$data = array(
	'interest_over_time' => array(
		'timeline_data' => array(
			array( 'values' => array( array( 'query' => 'animal welfare', 'extracted_value' => 40 ), array( 'query' => 'stray dogs', 'extracted_value' => 80 ), array( 'query' => 'rabies', 'extracted_value' => 10 ) ) ),
			array( 'values' => array( array( 'query' => 'animal welfare', 'extracted_value' => 60 ), array( 'query' => 'stray dogs', 'extracted_value' => 100 ), array( 'query' => 'rabies', 'extracted_value' => 0 ) ) ),
		),
	),
);
$obs  = insightweb_si_serpapi_interest_obs( $data, 'animal welfare', array( 'animal welfare', 'stray dogs', 'rabies', 'not asked back' ), '2026-11-01', 'animal welfare' );
$by   = array_column( $obs, 'value', 'term' );
chk( 100 === $by['animal welfare'] && 180 === $by['stray dogs'] && 10 === $by['rabies'], 'averages scaled to the anchor = 100 (90/50, 5/50)' );
chk( ! isset( $by['not asked back'] ) && '12m' === $obs[0]['period'] && 'index' === $obs[0]['metric'] && '2026-11-01' === $obs[0]['d'], 'a term with no figures is left out; period 12m, metric index, first of the month' );
chk( array() === insightweb_si_serpapi_interest_obs( $data, 'missing anchor', array( 'stray dogs' ), '2026-11-01', 'missing anchor' ), 'no anchor figure: nothing stored' );

// 5. Anchor.
list( $a, $t ) = insightweb_si_serpapi_interest_terms( array( 'interest' => array( 'stray dogs', 'rabies', 'stray dogs' ), 'anchor' => '' ) );
chk( 'stray dogs' === $a && array( 'rabies' ) === $t, 'with no anchor set, the first interest keyword is the anchor, once' );
list( $a, $t ) = insightweb_si_serpapi_interest_terms( array( 'interest' => array( 'Animal Welfare', 'rabies' ), 'anchor' => 'animal welfare' ) );
chk( 'animal welfare' === $a && array( 'rabies' ) === $t, 'the site\'s anchor is used and not compared with itself' );

// 6. Related.
$rel  = array(
	'related_queries' => array(
		'rising' => array(
			array( 'query' => 'rabies vaccine price', 'value' => '+250%', 'extracted_value' => 250 ),
			array( 'query' => 'dog bite law', 'value' => 'Breakout', 'extracted_value' => 5000 ),
			array( 'query' => 'rabies movie', 'value' => '+90%', 'extracted_value' => 90 ),
			array( 'query' => '' ),
		),
	),
);
$rows = insightweb_si_serpapi_related_rows( $rel, 'rabies', array( 'movie' ) );
chk( 2 === count( $rows['rising'] ) && 1 === count( $rows['dropped'] ), 'two kept, one dropped by an exclude word, an empty one skipped' );
chk( 3.5 === $rows['rising'][0]['growth'] && null === $rows['rising'][1]['growth'], '+250% is growth 3.5; Breakout has no growth' );
chk( false !== strpos( $rows['rising'][1]['note'], 'Breakout' ) && false !== strpos( $rows['rising'][1]['note'], 'rabies' ), 'the note gives the figure and the keyword asked' );

// 7. Bright Data.
$bd   = array(
	'widgets' => array(
		array(
			'id'   => 'TIMESERIES',
			'data' => array( 'default' => array( 'timelineData' => array( array( 'time' => '1700000000', 'value' => array( 40, 80, 10 ) ), array( 'time' => '1700600000', 'value' => array( 60, 100, 0 ) ) ) ) ),
		),
	),
);
$obs  = insightweb_si_brightdata_interest_obs( $bd, 'animal welfare', array( 'animal welfare', 'stray dogs', 'rabies' ), '2026-11-01', 'animal welfare' );
$by   = array_column( $obs, 'value', 'term' );
chk( 100 === $by['animal welfare'] && 180 === $by['stray dogs'] && 10 === $by['rabies'] && 'index' === $obs[0]['metric'] && '12m' === $obs[0]['period'], 'Bright Data: value[i] is the i-th keyword, scaled to the anchor = 100' );
$one  = array( 'widgets' => array( array( 'id' => 'TIMESERIES', 'data' => array( 'default' => array( 'timelineData' => array( array( 'time' => '1', 'value' => array( 50 ) ) ) ) ) ) ) );
chk( array() === insightweb_si_brightdata_interest_obs( $one, 'animal welfare', array( 'animal welfare', 'stray dogs' ), '2026-11-01', 'animal welfare' ), 'Bright Data: one series for two keywords stores nothing' );
chk( array() === insightweb_si_brightdata_interest_obs( array(), 'a', array( 'a' ), '2026-11-01', 'a' ), 'Bright Data: no TIMESERIES widget stores nothing' );
$rq   = array(
	'widgets' => array(
		array(
			'id'   => 'RELATED_QUERIES',
			'data' => array(
				'default' => array(
					'rankedList' => array(
						array( 'rankedKeyword' => array( array( 'query' => 'rabies symptoms', 'value' => 100, 'formattedValue' => '100' ) ) ),
						array( 'rankedKeyword' => array( array( 'query' => 'rabies vaccine price', 'value' => 2650, 'formattedValue' => '+2,650%' ), array( 'query' => 'dog bite law', 'value' => 9000, 'formattedValue' => 'Breakout' ) ) ),
					),
				),
			),
		),
	),
);
$rows = insightweb_si_serpapi_related_rows( insightweb_si_brightdata_rising( $rq ), 'rabies', array() );
chk( 2 === count( $rows['rising'] ) && 'rabies vaccine price' === $rows['rising'][0]['term'], 'Bright Data: only the rising list is read (the top list has no % or Breakout)' );
chk( 27.5 === $rows['rising'][0]['growth'] && null === $rows['rising'][1]['growth'], 'Bright Data: +2,650% is growth 27.5; Breakout has no growth' );
chk( false !== strpos( insightweb_si_brightdata_trends_url_test(), 'q=animal%20welfare%2Cstray%20dogs' ), 'Bright Data: the keywords go in one q, comma-separated' );

// 8. Glimpse.
$g = array(
	'data' => array(
		array( 'date' => '2026-09-01', 'absolute_volume' => 1200 ),
		array( 'date' => '2026-10-01', 'absolute_volume' => 1500.4 ),
		array( 'date' => '2026-11-01', 'absolute_volume' => 900 ),
	),
);
chk( array( '2026-09-01' => 1200, '2026-10-01' => 1500 ) === insightweb_si_glimpse_months( $g, '2026-11-30' ), 'Glimpse: monthly volumes under data; the running month is left out' );
$w = array(
	array( 'week' => '2026-10-04', 'search_volume' => 100 ),
	array( 'week' => '2026-10-11', 'search_volume' => 150 ),
	array( 'timestamp' => (string) ( strtotime( '2026-09-15' ) * 1000 ), 'volume' => 70 ),
	array( 'date' => 'not a date', 'volume' => 5 ),
	array( 'date' => '2026-08-01' ),
);
chk( array( '2026-09-01' => 70, '2026-10-01' => 250 ) === insightweb_si_glimpse_months( $w, '2026-11-30' ), 'Glimpse: a root list, weeks summed by month, epoch milliseconds read, bad points skipped' );
chk( array() === insightweb_si_glimpse_months( array( 'message' => 'ok' ), '2026-11-30' ), 'Glimpse: an answer with no points gives no months' );
$many = array_map( fn( $i ) => 'kw ' . $i, range( 1, 50 ) );
$t    = insightweb_si_glimpse_terms( array( 'interest' => array_merge( array( 'Stray Dogs', 'stray dogs' ), $many ) ) );
chk( 40 === count( $t ) && 'Stray Dogs' === $t[0] && 'kw 1' === $t[1], 'Glimpse: the interest list, once each, at most 40' );

// 9. The RSS feed for the record: rank in feed order, up to three news items (title, url, source), and what is stored.
$rich = '<?xml version="1.0" encoding="UTF-8"?><rss xmlns:ht="https://trends.google.com/trending/rss" version="2.0"><channel>'
	. '<item><title>Stray dogs rule</title><ht:approx_traffic>2,000+</ht:approx_traffic><pubDate>Mon, 30 Nov 2026 06:10:00 +0000</pubDate>'
	. '<ht:news_item><ht:news_item_title>Council plan</ht:news_item_title><ht:news_item_url>https://news.example/a</ht:news_item_url><ht:news_item_source>Daily News</ht:news_item_source></ht:news_item>'
	. '<ht:news_item><ht:news_item_title>Shelter opens</ht:news_item_title><ht:news_item_url>https://news.example/b</ht:news_item_url><ht:news_item_source>City Paper</ht:news_item_source></ht:news_item>'
	. '<ht:news_item><ht:news_item_title>Vet fund</ht:news_item_title><ht:news_item_url>https://news.example/c</ht:news_item_url><ht:news_item_source>Vet Times</ht:news_item_source></ht:news_item>'
	. '<ht:news_item><ht:news_item_title>Fourth story</ht:news_item_title><ht:news_item_url>https://news.example/d</ht:news_item_url><ht:news_item_source>Other</ht:news_item_source></ht:news_item>'
	. '</item>'
	. '<item><title></title></item>'
	. '<item><title>Tiger census 2026</title><ht:approx_traffic>50K+</ht:approx_traffic><pubDate>Mon, 30 Nov 2026 05:00:00 +0000</pubDate></item>'
	. '</channel></rss>';
$ri = insightweb_si_trends_rss_parse( $rich );
chk( is_array( $ri ) && 2 === count( $ri ), 'rich feed: the empty title is skipped' );
chk( 1 === $ri[0][4] && 2 === $ri[1][4], 'rank is the feed position among titled items' );
chk( 3 === count( $ri[0][3] ) && 'Council plan' === $ri[0][3][0]['title'] && 'https://news.example/a' === $ri[0][3][0]['url'] && 'City Paper' === $ri[0][3][1]['source'], 'up to three news items with title, url and source' );
chk( array() === $ri[1][3], 'an item with no news items has none' );
chk( array( 'Stray dogs rule', '2,000+', '2026-11-30' ) === array_slice( $ri[0], 0, 3 ), 'the first three fields are unchanged' );
$rb = insightweb_si_trends_rss_body( $ri, array( 'topics' => array( 'Stray dogs' ), 'keywords' => array(), 'exclude' => array() ) );
$rk = array_values( array_filter( $rb['obs'], fn( $o ) => 'rank' === $o['metric'] ) );
chk( 1 === count( $rk ) && 'Stray dogs rule' === $rk[0]['term'] && 1 === $rk[0]['value'], 'a matched item stores its rank as an observation' );
$nw = array_values( array_filter( $rb['obs'], fn( $o ) => 0 === strpos( $o['metric'], 'news' ) ) );
chk( 3 === count( $nw ) && 'news1' === $nw[0]['metric'] && false !== strpos( $nw[0]['txt'], 'https://news.example/a' ) && 'news3' === $nw[2]['metric'], 'three news observations, each with its url in the text' );
chk( ! array_filter( $rb['obs'], fn( $o ) => 'Tiger census 2026' === $o['term'] ), 'an unmatched item stores no rank or news' );

// 10. Feed errors and the country code.
chk( insightweb_si_trends_geo_ok( 'US' ) && insightweb_si_trends_geo_ok( 'US-CA' ) && ! insightweb_si_trends_geo_ok( 'USA' ) && ! insightweb_si_trends_geo_ok( '' ), 'a country code is two letters (optionally -region); anything else is refused before a request' );
$e404 = insightweb_si_trends_status_error( 404 );
chk( is_wp_error( $e404 ) && false !== strpos( $e404->get_error_message(), 'feed unavailable' ), 'a 404 says the feed is unavailable, not that there are no trends' );
chk( is_wp_error( insightweb_si_trends_status_error( 500 ) ) && false !== strpos( insightweb_si_trends_status_error( 500 )->get_error_message(), '500' ), 'other statuses keep the number' );
$empty = insightweb_si_trends_items_check( array(), 'XX' );
chk( is_wp_error( $empty ) && false !== strpos( $empty->get_error_message(), 'no items' ) && false !== strpos( $empty->get_error_message(), 'XX' ), 'a feed with no items is an error naming the country, not an empty run' );
chk( array( 1 ) === insightweb_si_trends_items_check( array( 1 ), 'US' ), 'a feed with items passes through' );
/* 11. A Trends run that stored part of its figures and then failed is due again; a complete run keeps its schedule (owner list, A11). */
$now   = 1800000000;
$day   = 86400;
$every = 31 * $day;
chk( insightweb_si_trends_is_due( array( 'ok' => $now - 3600, 'error' => array( 'time' => $now - 3600 ), 'info' => array( 'partial' => true ) ), $every, $now ), 'Trends: a run that stored part of its month and then failed is due again' );
chk( ! insightweb_si_trends_is_due( array( 'ok' => $now - $day, 'error' => null, 'info' => array( 'partial' => false ) ), $every, $now ), 'Trends: a complete run a day ago is not due (its schedule is 31 days)' );
chk( ! insightweb_si_trends_is_due( array( 'ok' => $now - 25 * $day, 'error' => array( 'time' => $now - 60 ), 'info' => array( 'partial' => false ) ), $every, $now ), 'Trends: a run that failed before storing anything keeps the schedule (no daily retry of a refused key)' );
chk( ! insightweb_si_trends_is_due( array( 'ok' => $now - 60, 'error' => null, 'info' => array( 'partial' => false ) ), $every, $now ), 'Trends: a complete run after a partial one is not due' );
chk( insightweb_si_trends_is_due( array(), $every, $now ), 'Trends: a source that has never run is due' );

/* 12. A paid Trends run that stopped part way (A11, owner list): a retry asks only the terms not done this month, at most three
 *     retries a month and one a day; a billed run that stored nothing is not retried (Bright Data rule, A5). Clock injected. */
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
	function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
}
if ( ! function_exists( 'insightweb_si_runs' ) ) {
	function insightweb_si_runs() { return $GLOBALS['runs']; }
}
$GLOBALS['opts'] = array();
$GLOBALS['runs'] = array();
$now2   = 1800000000; // 15 Jan 2027, 08:00 UTC
$yest   = $now2 - DAY_IN_SECONDS;
$every2 = 31 * DAY_IN_SECONDS;
$part   = array( 'ok' => $yest, 'error' => array( 'time' => $yest + 60, 'message' => 'quota' ), 'info' => array( 'partial' => true ) );
$whole  = array( 'ok' => $yest, 'error' => array( 'time' => $yest + 60, 'message' => 'refused' ), 'info' => array( 'partial' => false ) );

chk( ! insightweb_si_trends_is_due( $whole, $every2, $now2 ), 'Trends retry: a billed run that stored nothing is not retried the next day (A5)' );
chk( insightweb_si_trends_is_due( $part, $every2, $now2, array() ), 'Trends retry: a partial run is retried the next day while retries are left' );
chk( ! insightweb_si_trends_is_due( $part, $every2, $now2, array( 'period' => '2027-01', 'retries' => 3, 'day' => '2027-01-13' ) ), 'Trends retry: after three retries this month the source waits for its schedule' );
chk( ! insightweb_si_trends_is_due( $part, $every2, $now2, array( 'period' => '2027-01', 'retries' => 1, 'day' => '2027-01-15' ) ), 'Trends retry: no second retry on the same day' );
chk( insightweb_si_trends_is_due( $part, $every2, $now2, array( 'period' => '2027-01', 'retries' => 2, 'day' => '2027-01-14' ) ), 'Trends retry: the third retry is allowed on a later day' );
chk( ! insightweb_si_trends_is_retry( array( 'ok' => $now2 - 40 * DAY_IN_SECONDS, 'error' => array( 'time' => $now2 - 40 * DAY_IN_SECONDS + 60 ), 'info' => array( 'partial' => true ) ), $now2 ), 'Trends retry: a partial run from last month is not a retry this month' );

// The plan: which terms a paid run asks.
$GLOBALS['runs']['rising_trends_interest'] = $part;
$GLOBALS['opts']['insightweb_trends_state'] = array( 'trends_interest' => array( 'period' => '2027-01', 'retries' => 0, 'day' => '', 'done' => array( 'alpha' => 1 ) ) );
$pl = insightweb_si_trends_plan( 'trends_interest', array( 'Alpha', 'Beta', 'Gamma' ), $now2, $every2 );
chk( array( 'Beta', 'Gamma' ) === $pl['terms'] && '' === $pl['refused'], 'Trends retry: the retry asks only the terms not done this month' );
$st1 = insightweb_si_trends_state()['trends_interest'];
chk( 1 === $st1['retries'] && '2027-01-15' === $st1['day'], 'Trends retry: a retry that asks something counts once, with its day' );
$pl2 = insightweb_si_trends_plan( 'trends_interest', array( 'Alpha', 'Beta', 'Gamma' ), $now2 + 3600, $every2 );
chk( array() === $pl2['terms'] && '' !== $pl2['refused'], 'Trends retry: a second retry on the same day asks nothing and says why' );
chk( 1 === insightweb_si_trends_state()['trends_interest']['retries'], 'Trends retry: a refused retry does not count' );
insightweb_si_trends_mark_done( 'trends_interest', array( 'Beta', 'Gamma' ), $now2 );
$GLOBALS['opts']['insightweb_trends_state']['trends_interest']['day'] = '2027-01-14';
$pl3 = insightweb_si_trends_plan( 'trends_interest', array( 'Alpha', 'Beta', 'Gamma' ), $now2, $every2 );
chk( array() === $pl3['terms'] && '' === $pl3['refused'], 'Trends retry: when every term is done the retry asks nothing and is not refused' );

$GLOBALS['runs']['rising_trends_interest'] = array( 'ok' => $yest, 'error' => null, 'info' => array( 'partial' => false ) );
$pl4 = insightweb_si_trends_plan( 'trends_interest', array( 'Alpha', 'Beta', 'Gamma' ), $now2, $every2 );
chk( 3 === count( $pl4['terms'] ), 'Trends retry: a scheduled run after a complete one asks every term again' );

$GLOBALS['runs']['rising_trends_interest'] = $part;
$GLOBALS['opts']['insightweb_trends_state'] = array( 'trends_interest' => array( 'period' => '2027-01', 'retries' => 3, 'day' => '2027-01-13', 'done' => array() ) );
$pl5 = insightweb_si_trends_plan( 'trends_interest', array( 'Alpha' ), $now2, $every2 );
chk( array() === $pl5['terms'] && false !== strpos( $pl5['refused'], 'Retry held' ), 'Trends retry: a manual run past the cap is refused, with the next try' );

$GLOBALS['opts']['insightweb_trends_state']['trends_interest']['retries'] = 1;
$nt1 = insightweb_si_trends_next_try( 'trends_interest', $now2, $every2 );
chk( false !== strpos( $nt1, 'tomorrow' ), 'Trends retry: the card names tomorrow while a retry is left' );
$GLOBALS['opts']['insightweb_trends_state']['trends_interest']['retries'] = 3;
$nt2 = insightweb_si_trends_next_try( 'trends_interest', $now2, $every2 );
chk( false === strpos( $nt2, 'tomorrow' ) && false !== strpos( $nt2, 'Feb 2027' ), 'Trends retry: with no retry left the card gives the scheduled date' );

echo $fail ? "FAILED\n" : "All passed\n";
exit( $fail ? 1 : 0 );
