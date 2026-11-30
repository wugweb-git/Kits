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
chk( array( 'Stray dogs rule', '2,000+', '2026-11-30' ) === $items[0], 'title, approximate traffic (ht: namespace) and day' );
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
chk( 2 === count( $body['obs'] ) && 'traffic' === $body['obs'][1]['metric'] && 'day' === $body['obs'][1]['period'] && 50000 === $body['obs'][1]['value'], 'a traffic figure per kept term' );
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

echo $fail ? "FAILED\n" : "All passed\n";
exit( $fail ? 1 : 0 );
