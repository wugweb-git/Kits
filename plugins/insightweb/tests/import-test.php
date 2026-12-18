<?php
/**
 * The Import screen's reading (parser, kind detection, preview): semicolon, tab and bar files, UTF-16 and Windows-1252
 * exports, quoted cells with line breaks, JSON, headers that do not say "keyword", and the preview's counts and reasons.
 * Run through tests/run.php (it defines the stubs this uses).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	/** Stub. */
	function wp_strip_all_tags( $s ) {
		return strip_tags( (string) $s );
	}
}
if ( ! function_exists( 'wp_date' ) ) {
	/** Stub. */
	function wp_date( $f, $t = null ) {
		return gmdate( $f, $t ?? 1764374400 );
	}
}

$iw_kinds = insightweb_si_import_kinds(); // kp, trends, gov, keywords, links (tool-imports.php is not loaded here)
iw_check( isset( $iw_kinds['keywords'], $iw_kinds['links'], $iw_kinds['kp'] ), 'import kinds: keyword list and backlinks are kinds beside Keyword Planner' );

// Delimiters.
iw_check( ';' === insightweb_si_csv_delim( "Keyword;Volume\nbuy shoes;1200\nrun fast;800\n" ), 'delimiter: semicolon' );
iw_check( "\t" === insightweb_si_csv_delim( "Keyword\tVolume\nbuy, shoes\t1,200\nrun fast\t800\n" ), 'delimiter: tab wins over commas inside cells' );
iw_check( ',' === insightweb_si_csv_delim( "Keyword,Volume\nbuy shoes,1200\n" ), 'delimiter: comma' );
iw_check( '|' === insightweb_si_csv_delim( "Keyword|Volume\nbuy shoes|1200\nrun|3\n" ), 'delimiter: bar' );

// Semicolon file with a title line, a BOM and a header that never says "keyword".
list( $h, $r ) = insightweb_si_parse_table( "\xEF\xBB\xBFSearch Console export\nQuery;Impressions;Position\nbuy shoes;1200;4,5\nrun fast;800;12\n" );
iw_check( array( 'query', 'impressions', 'position' ) === $h && 2 === count( $r ) && 'buy shoes' === $r[0]['query'] && '4,5' === $r[0]['position'], 'parse: semicolon, BOM, title line, no "keyword" in the header' );

// UTF-16 (Keyword Planner) with a title line.
$kp = "Keyword Stats 2026-11-01 - 2026-11-30\nKeyword\tCurrency\tAvg. monthly searches\nbuy shoes\tUSD\t1K – 10K\nrun fast\tUSD\t100 – 1K\n";
$u16 = "\xFF\xFE" . mb_convert_encoding( $kp, 'UTF-16LE', 'UTF-8' );
list( $h, $r ) = insightweb_si_parse_table( $u16 );
iw_check( array( 'keyword', 'currency', 'avg. monthly searches' ) === $h && 2 === count( $r ) && '1K – 10K' === $r[0]['avg. monthly searches'], 'parse: UTF-16 export with a title line' );
iw_check( 'kp' === insightweb_si_import_detect( $u16 )['kind'], 'detect: Keyword Planner export' );

// Windows-1252.
$cp = mb_convert_encoding( "Keyword;Volume\ncaf\u{e9} au lait;900\n", 'Windows-1252', 'UTF-8' );
list( $h, $r ) = insightweb_si_parse_table( $cp );
iw_check( "caf\u{e9} au lait" === $r[0]['keyword'], 'parse: Windows-1252 accents survive' );

// Quoted cells with a comma, doubled quotes and a line break.
list( $h, $r ) = insightweb_si_parse_table( "Keyword,Note,Volume\n\"shoes, red\",\"says \"\"hi\"\"\nsecond line\",300\nplain,x,5\n" );
iw_check( 2 === count( $r ) && 'shoes, red' === $r[0]['keyword'] && "says \"hi\"\nsecond line" === $r[0]['note'] && '300' === $r[0]['volume'], 'parse: quoted comma, doubled quote and line break stay in one cell' );

// JSON.
$jr = insightweb_si_import_read( 'kp', '[{"keyword":"buy shoes","volume":1200},{"keyword":"run fast","volume":"n/a"}]' );
iw_check( '' === $jr['error'] && 2 === count( $jr['recs'] ) && 1200.0 === $jr['recs'][0]['value'] && '' !== $jr['recs'][1]['why'], 'JSON list of objects is read like a table; a bad volume names its reason' );
iw_check( 'keywords' === insightweb_si_import_detect( '["buy shoes","run fast"]' )['kind'], 'detect: a JSON list of terms is a keyword list' );

// Kind detection.
$d = fn( string $raw ) => insightweb_si_import_detect( $raw )['kind'];
iw_check( 'keywords' === $d( "buy shoes\nrun fast\n" ) && 'keywords' === $d( "Keyword\nbuy shoes\n" ), 'detect: one column is a keyword list, with or without a header' );
iw_check( 'trends' === $d( "buy shoes,100\nrun fast,40\n" ) && 'kp' === $d( "buy shoes,1200\nrun fast,40\n" ), 'detect: headerless keyword and number: Trends up to 100, volumes above' );
iw_check( 'gov' === $d( "Kerala,Cases,120,Nov 2026,https://example.org/\n" ), 'detect: three columns with a number third are official figures' );
iw_check( 'links' === $d( "Site,Linking pages,Target pages\nexample.org,3,1\n" ) && 'links' === $d( "Linking page,Last crawled\nhttps://a.example/x,2026-11-02\n" ), 'detect: Search Console Links exports and lists are backlinks' );
iw_check( '' === $d( "Top queries,Clicks,Impressions,CTR,Position\nbuy,1,20,5%,4\n" ) && false !== strpos( insightweb_si_import_detect( "Top queries,Clicks,Impressions,CTR,Position\nbuy,1,20,5%,4\n" )['note'], 'Search Console connection' ), 'detect: a Search Console performance export is refused with the reason' );
iw_check( 'openseo_serp' === $d( "Query,Position,URL\nbuy,4,https://a.example/\n" ), 'detect: keyword and position are search positions' );
iw_check( '' === $d( "Name,Colour\nbuy,red\n" ) && '' === $d( '' ), 'detect: nothing recognisable gives no kind' );

// Reading figures: reasons for rows that cannot be stored.
$rd = insightweb_si_import_read( 'kp', "Keyword;Search Volume\nbuy shoes;1.200\n;50\nrun fast;lots\nok;7\n" );
iw_check( '' === $rd['error'] && 4 === count( $rd['recs'] ) && '' !== $rd['recs'][1]['why'] && false !== strpos( $rd['recs'][2]['why'], 'lots' ) && 7.0 === $rd['recs'][3]['value'], 'read: an empty keyword and a text volume are skipped with the reason' );
iw_check( 'Keyword' === array_key_first( $rd['cols'] ) && 'search volume' === $rd['cols']['Volume'], 'read: reports which column was used for what' );
iw_check( '' !== insightweb_si_import_read( 'kp', "Name,Colour\nbuy,red\n" )['error'] && '' !== insightweb_si_import_read( 'kp', "Keyword,Colour\nbuy,red\n" )['error'], 'read: a missing keyword or volume column is an error in plain words' );

// Preview counts (our keywords passed in).
$map = array( insightweb_si_norm( 'buy shoes' ) => 1, insightweb_si_norm( 'run fast' ) => 2 ); // keys are the normalised text, as insightweb_si_kw_map() returns them
$pv  = insightweb_si_import_preview( 'kp', "Keyword,Volume\nBuy Shoes,1200\nbrand new term,50\nrun fast,x\n,9\n", $map );
iw_check( 4 === $pv['total'] && 1 === $pv['known'] && 1 === $pv['fresh'] && 2 === $pv['skipped'] && 2 === count( $pv['bad'] ), 'preview: counts keywords, new terms and skipped rows' );
iw_check( 'Buy Shoes' === $pv['sample'][0][0] && 'your keyword' === $pv['sample'][0][2] && 'new keyword' === $pv['sample'][1][2], 'preview: first rows say what happens to each' );
$pk = insightweb_si_import_preview( 'keywords', "Keyword\nbuy shoes\nbrand new\n\nbrand new\n", $map );
iw_check( 1 === $pk['known'] && 1 === $pk['fresh'] && 0 === $pk['skipped'], 'preview: a keyword list counts a repeated term once' );
$pg = insightweb_si_import_preview( 'gov', "Kerala,Cases,120\nGoa,Cases,x\n", $map );
iw_check( 2 === $pg['total'] && 1 === $pg['known'] && 1 === $pg['skipped'], 'preview: official figures need a number' );
iw_check( 1900.0 === insightweb_si_import_number( '1.900' ) && 1300.0 === insightweb_si_import_number( '1,300' ) && 2400.0 === insightweb_si_import_number( '2.4K' ) && 1000.0 === insightweb_si_import_number( '1K – 10K' ) && 4.5 === insightweb_si_import_number( '4.5' ), 'volume numbers: 1.900 is a thousand in a European file; 1,300, 2.4K, a range and a decimal still read as before' );
iw_check( mb_check_encoding( insightweb_si_import_decode( $u16 ), 'UTF-8' ) && mb_check_encoding( insightweb_si_import_decode( $cp ), 'UTF-8' ) && false === strpos( insightweb_si_import_decode( $u16 ), "\0" ), 'decode: UTF-16 and Windows-1252 files come out as clean UTF-8, safe to keep for the preview' );
