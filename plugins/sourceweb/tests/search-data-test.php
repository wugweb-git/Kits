<?php
/**
 * Search data (the handshake and the manual import), without WordPress or MySQL:
 *
 * 1. No provider: nothing is active, every ask returns an empty answer, and a stored manual import is the only way in.
 * 2. A stub provider (a filter, as any plugin would add): providers are listed (cleaned), page and keyword figures come
 *    back cast to whole numbers and floats, rows nobody asked for and values that are not numbers are dropped, and no
 *    markup reaches a label.
 * 3. The manual import: valid CSV (pages, keywords), headers required, bad rows refuse the whole file, size and row caps,
 *    store, replace, clear.
 * 4. Several providers: the first provider to give a path or keyword wins, the manual import fills gaps only, and a live
 *    provider that answers wins over manual rows whatever the order the files were loaded in.
 * 5. The consumers: the Sources list rows and the keyword rows carry search fields only when a provider answers.
 *
 * Usage: php plugins/sourceweb/tests/search-data-test.php
 *
 * @package sourceweb
 */

define( 'ABSPATH', __DIR__ . '/' );

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, Universal.Files.SeparateFunctions -- a command-line test with WordPress stubs.
$GLOBALS['t_filters'] = array();
$GLOBALS['t_options'] = array();
$GLOBALS['t_trans']   = array( 'sourceweb_sourcing_host_stats' => array( 'stale' => true ) );

function add_filter( $tag, $cb, $prio = 10, $args = 1 ) {
	$GLOBALS['t_filters'][ $tag ][ $prio ][] = array( $cb, $args );
}
function add_action( $tag, $cb, $prio = 10, $args = 1 ) {
	unset( $tag, $cb, $prio, $args );
}
function remove_all_test_filters( $tag ) {
	unset( $GLOBALS['t_filters'][ $tag ] );
}
function apply_filters( $tag, $value = null, ...$rest ) {
	$by = $GLOBALS['t_filters'][ $tag ] ?? array();
	ksort( $by );
	foreach ( $by as $list ) {
		foreach ( $list as $f ) {
			$value = call_user_func_array( $f[0], array_slice( array_merge( array( $value ), $rest ), 0, $f[1] ) );
		}
	}
	return $value;
}
function get_option( $n, $d = false ) {
	return $GLOBALS['t_options'][ $n ] ?? $d;
}
function update_option( $n, $v, $a = null ) {
	unset( $a );
	$GLOBALS['t_options'][ $n ] = $v;
	return true;
}
function delete_option( $n ) {
	unset( $GLOBALS['t_options'][ $n ] );
	return true;
}
function delete_transient( $n ) {
	unset( $GLOBALS['t_trans'][ $n ] );
	return true;
}
function __( $s ) {
	return $s;
}
function _n( $a, $b, $n ) {
	return 1 === (int) $n ? $a : $b;
}
function wp_strip_all_tags( $s ) {
	return trim( strip_tags( (string) $s ) );
}
function _prime_post_caches() {}
function get_permalink( $id ) {
	return 'https://example.test/news/post-' . (int) $id . '/';
}

require_once dirname( __DIR__ ) . '/includes/keywords/keyword-store-model.php';
require_once dirname( __DIR__ ) . '/includes/search/search-data.php';

$fails = 0;
$total = 0;
function chk( $ok, $what ) {
	global $fails, $total;
	++$total;
	if ( ! $ok ) {
		++$fails;
		echo "FAIL $what\n";
	}
}

// A stub provider, as any plugin would add it.
function t_stub_provider( $id = 'stub', $label = 'Stub tool', $prio = 10 ) {
	add_filter(
		'sourceweb_search_providers',
		function ( $p ) use ( $id, $label ) {
			$p[] = array( 'id' => $id, 'label' => $label );
			return $p;
		},
		$prio
	);
}
function t_reset() {
	$GLOBALS['t_filters'] = $GLOBALS['t_base']; // only what the plugin file registers itself (the manual import's three filters)
	$GLOBALS['t_options'] = array();
}
$GLOBALS['t_base'] = $GLOBALS['t_filters'];

/* 1. No provider */
t_reset();
chk( false === sourceweb_search_active(), 'no provider: not active' );
chk( array() === sourceweb_search_providers(), 'no provider: empty list' );
chk( array() === sourceweb_search_page_metrics( array( '/a/' ), '28d' ), 'no provider: no page figures' );
chk( array() === sourceweb_search_keyword_metrics( array( 'a' ), '28d' ), 'no provider: no keyword figures' );
chk( 0 === sourceweb_search_manual_count(), 'no provider: nothing stored' );
// a plugin answering the metric filters without being listed as a provider is not trusted either
add_filter( 'sourceweb_search_page_metrics', fn( $m ) => array( '/a/' => array( 'impressions' => 5, 'clicks' => 1 ) ) );
chk( array() === sourceweb_search_page_metrics( array( '/a/' ), '28d' ), 'no provider listed: figures are ignored' );

/* 2. A stub provider */
t_reset();
t_stub_provider( 'Stub Tool!', '<b>Stub</b> tool' );
add_filter( 'sourceweb_search_providers', fn( $p ) => array_merge( (array) $p, array( 'junk', array( 'label' => 'no id' ), array( 'id' => 'stub tool!', 'label' => 'dup' ) ) ) );
$prov = sourceweb_search_providers();
chk( 1 === count( $prov ) && 'stubtool' === $prov[0]['id'], 'providers: id cleaned, junk and duplicates dropped' );
chk( 'Stub tool' === $prov[0]['label'], 'providers: label has no markup' );
chk( true === sourceweb_search_active(), 'a provider makes it active' );
$calls = array();
add_filter(
	'sourceweb_search_page_metrics',
	function ( $m, $paths, $window ) use ( &$calls ) {
		$calls[] = array( $paths, $window );
		return $m + array(
			'/news/a/'    => array( 'impressions' => '120', 'clicks' => 3.9 ),
			'/news/b'     => array( 'impressions' => -4, 'clicks' => 'x' ),
			'/news/c/'    => 'not an array',
			'/not-asked/' => array( 'impressions' => 9, 'clicks' => 1 ),
		);
	},
	10,
	3
);
$pm = sourceweb_search_page_metrics( array( '/news/a/', '/news/b/', '/news/c/', '/news/d/', '/news/a/' ), 'bogus' );
chk( array( '/news/a/', '/news/b/', '/news/c/', '/news/d/' ) === $calls[0][0], 'page ask: paths unique' );
chk( '28d' === $calls[0][1], 'page ask: an unknown window means 28d' );
chk( array( 'impressions' => 120, 'clicks' => 4 ) === $pm['/news/a/'], 'page figures cast to whole numbers' );
chk( array( 'impressions' => 0, 'clicks' => 0 ) === $pm['/news/b/'], 'page figures: negative or text is 0; /news/b matches /news/b/' );
chk( ! isset( $pm['/news/c/'] ) && ! isset( $pm['/news/d/'] ) && ! isset( $pm['/not-asked/'] ), 'page figures: not an array, missing and not asked are dropped' );
sourceweb_search_page_metrics( array( '/x/' ), '3m' );
chk( '3m' === end( $calls )[1], 'page ask: 3m passes through' );
add_filter(
	'sourceweb_search_keyword_metrics',
	fn( $m, $n, $w ) => $m + array(
		'tea'    => array( 'impressions' => '40', 'clicks' => '2', 'position' => '7.46' ),
		'coffee' => array( 'impressions' => 1.4, 'clicks' => null, 'position' => 'high' ),
		'other'  => array( 'impressions' => 5 ),
		'huge'   => array( 'impressions' => 1, 'clicks' => 0, 'position' => 99999 ),
	),
	10,
	3
);
$km = sourceweb_search_keyword_metrics( array( 'tea', 'coffee', 'huge', 'missing' ), '28d' );
chk( array( 'impressions' => 40, 'clicks' => 2, 'position' => 7.5 ) === $km['tea'], 'keyword figures cast (int, int, float)' );
chk( array( 'impressions' => 1, 'clicks' => 0, 'position' => 0.0 ) === $km['coffee'], 'keyword figures: bad values become 0' );
chk( 1000.0 === $km['huge']['position'], 'keyword position is capped' );
chk( ! isset( $km['other'] ) && ! isset( $km['missing'] ), 'keyword figures: only the keywords asked for' );

/* 3. The manual import */
$ok = sourceweb_search_csv_parse( "path,impressions,clicks,window\n/news/a/,100,5,28d\nhttps://example.test/news/b/?x=1#y,200,10,3M\n\n/,9,0,28d\n", 'pages' );
chk( '' === $ok['error'] && 3 === count( $ok['rows'] ), 'pages csv: valid, a blank line skipped' );
chk( '/news/b/' === $ok['rows'][1]['path'] && '3m' === $ok['rows'][1]['window'], 'pages csv: an address becomes its path, window lower-cased' );
$ok2 = sourceweb_search_csv_parse( "\xEF\xBB\xBFWindow,Clicks,Impressions,Keyword,Position\n28d,3,50,\"Green, Tea\",4.25\n", 'keywords' );
chk( '' === $ok2['error'] && 'green tea' === $ok2['rows'][0]['norm'] && 4.3 === $ok2['rows'][0]['position'] && 'Green, Tea' === $ok2['rows'][0]['keyword'], 'keywords csv: BOM, any column order, quotes, norm' );
$bad = array(
	'no headers'         => array( "/a/,1,1,28d\n", 'pages' ),
	'missing column'     => array( "path,impressions,window\n/a/,1,28d\n", 'pages' ),
	'extra column'       => array( "path,impressions,clicks,window,note\n/a/,1,1,28d,x\n", 'pages' ),
	'duplicate column'   => array( "path,path,clicks,window\n/a/,/a/,1,28d\n", 'pages' ),
	'text impressions'   => array( "path,impressions,clicks,window\n/a/,many,1,28d\n", 'pages' ),
	'negative clicks'    => array( "path,impressions,clicks,window\n/a/,5,-1,28d\n", 'pages' ),
	'clicks > impr'      => array( "path,impressions,clicks,window\n/a/,5,6,28d\n", 'pages' ),
	'bad window'         => array( "path,impressions,clicks,window\n/a/,5,1,7d\n", 'pages' ),
	'path not a path'    => array( "path,impressions,clicks,window\nnews/a,5,1,28d\n", 'pages' ),
	'wrong cell count'   => array( "path,impressions,clicks,window\n/a/,5,1\n", 'pages' ),
	'duplicate page'     => array( "path,impressions,clicks,window\n/a/,5,1,28d\n/a,6,1,28d\n", 'pages' ),
	'one bad row of two' => array( "path,impressions,clicks,window\n/a/,5,1,28d\n/b/,x,1,28d\n", 'pages' ),
	'empty'              => array( '', 'pages' ),
	'headers only'       => array( "path,impressions,clicks,window\n", 'pages' ),
	'bad position'       => array( "keyword,impressions,clicks,position,window\ntea,5,1,pos,28d\n", 'keywords' ),
	'position too big'   => array( "keyword,impressions,clicks,position,window\ntea,5,1,1001,28d\n", 'keywords' ),
	'punctuation only'   => array( "keyword,impressions,clicks,position,window\n!!!,5,1,2,28d\n", 'keywords' ),
	'pages csv as kw'    => array( "path,impressions,clicks,window\n/a/,5,1,28d\n", 'keywords' ),
	'not utf-8'          => array( "path,impressions,clicks,window\n/a\xFF/,5,1,28d\n", 'pages' ),
);
foreach ( $bad as $what => $c ) {
	$r = sourceweb_search_csv_parse( $c[0], $c[1] );
	chk( '' !== $r['error'] && array() === $r['rows'], "bad csv refused: $what" );
}
$r = sourceweb_search_csv_parse( "path,impressions,clicks,window\n/a/,5,1,28d\n/b/,x,1,28d\n", 'pages' );
chk( 0 === strpos( $r['error'], 'Row 2:' ), 'bad csv: the error names the row' );
$big = "path,impressions,clicks,window\n";
for ( $i = 0; $i <= SOURCEWEB_SEARCH_MAX_ROWS; $i++ ) {
	$big .= "/p$i/,1,0,28d\n";
}
$r = sourceweb_search_csv_parse( $big, 'pages' );
chk( '' !== $r['error'], 'more than the row cap is refused' );
$r = sourceweb_search_csv_parse( str_repeat( 'a', SOURCEWEB_SEARCH_MAX_BYTES + 1 ), 'pages' );
chk( '' !== $r['error'], 'more than the size cap is refused' );
$r = sourceweb_search_csv_parse( "keyword,impressions,clicks,position,window\n<b>tea</b> time,5,1,2,28d\n", 'keywords' );
chk( 'tea time' === $r['rows'][0]['keyword'], 'keyword markup is stripped' );

// store, answer, replace, clear
t_reset();
chk( false === sourceweb_search_active(), 'manual: empty store, not active' );
sourceweb_search_manual_save( 'pages', $ok['rows'] );
chk( 3 === sourceweb_search_manual_count() && true === sourceweb_search_active(), 'manual: stored rows make it active' );
chk( 'manual' === sourceweb_search_providers()[0]['id'], 'manual: listed as a provider' );
chk( ! isset( $GLOBALS['t_trans']['sourceweb_sourcing_host_stats'] ), 'manual: the Sources cache is dropped on import' );
$pm = sourceweb_search_page_metrics( array( '/news/a/', '/news/a', '/news/b/', '/zzz/' ), '28d' );
chk( array( 'impressions' => 100, 'clicks' => 5 ) === $pm['/news/a/'] && array( 'impressions' => 100, 'clicks' => 5 ) === $pm['/news/a'], 'manual: a page answers with or without a trailing slash' );
chk( ! isset( $pm['/news/b/'] ), 'manual: a page has figures for its own window only (b is 3m)' );
chk( array( 'impressions' => 200, 'clicks' => 10 ) === sourceweb_search_page_metrics( array( '/news/b/' ), '3m' )['/news/b/'], 'manual: the 3m figures answer 3m' );
chk( array() === sourceweb_search_keyword_metrics( array( 'green tea' ), '28d' ), 'manual: no keyword rows yet' );
sourceweb_search_manual_save( 'keywords', $ok2['rows'] );
chk( 3 === sourceweb_search_pack_count( sourceweb_search_manual()['pages'] ) && 1 === sourceweb_search_pack_count( sourceweb_search_manual()['keywords'] ), 'manual: pages and keywords are kept apart' );
chk( array( 'impressions' => 50, 'clicks' => 3, 'position' => 4.3 ) === sourceweb_search_keyword_metrics( array( 'green tea' ), '28d' )['green tea'], 'manual: keyword answers' );
sourceweb_search_manual_save( 'pages', sourceweb_search_csv_parse( "path,impressions,clicks,window\n/new/,7,1,28d\n", 'pages' )['rows'] );
chk( 1 === sourceweb_search_pack_count( sourceweb_search_manual()['pages'] ) && 1 === sourceweb_search_pack_count( sourceweb_search_manual()['keywords'] ), 'manual: an import replaces its own kind only' );
sourceweb_search_manual_clear();
chk( 0 === sourceweb_search_manual_count() && false === sourceweb_search_active() && array() === sourceweb_search_providers(), 'clear: nothing stored, no provider' );
chk( false === get_option( SOURCEWEB_SEARCH_MANUAL_OPTION, false ), 'clear: the option is gone' );

/* 4. Several providers */
t_reset();
sourceweb_search_manual_save( 'pages', sourceweb_search_csv_parse( "path,impressions,clicks,window\n/news/a/,1,0,28d\n/news/m/,50,5,28d\n", 'pages' )['rows'] );
sourceweb_search_manual_save( 'keywords', sourceweb_search_csv_parse( "keyword,impressions,clicks,position,window\ntea,1,0,9,28d\nmanual only,30,3,2,28d\n", 'keywords' )['rows'] );
t_stub_provider( 'live', 'Live tool' );
add_filter( 'sourceweb_search_page_metrics', fn( $m, $p = array(), $w = '28d' ) => $m + array( '/news/a' => array( 'impressions' => 900, 'clicks' => 90 ) ), 10, 3 );
add_filter( 'sourceweb_search_keyword_metrics', fn( $m, $n = array(), $w = '28d' ) => $m + array( 'tea' => array( 'impressions' => 700, 'clicks' => 70, 'position' => 3.2 ) ), 10, 3 );
chk( array( 'live', 'manual' ) === array_column( sourceweb_search_providers(), 'id' ), 'merge: every provider is listed, the live one first, manual last' );
$pm = sourceweb_search_page_metrics( array( '/news/a/', '/news/m/' ), '28d' );
chk( 900 === $pm['/news/a/']['impressions'], 'merge: the live provider wins over a manual row for the same page (even with another trailing slash)' );
chk( 50 === $pm['/news/m/']['impressions'], 'merge: the manual row fills a page the live one lacks' );
$km = sourceweb_search_keyword_metrics( array( 'tea', 'manual only' ), '28d' );
chk( 700 === $km['tea']['impressions'] && 30 === $km['manual only']['impressions'], 'merge: keywords, live wins, manual fills' );
// two live providers: the one that runs first wins
t_stub_provider( 'second', 'Second tool', 20 );
add_filter( 'sourceweb_search_page_metrics', fn( $m, $p = array(), $w = '28d' ) => $m + array( '/news/a/' => array( 'impressions' => 5, 'clicks' => 5 ) ), 20, 3 );
chk( 900 === sourceweb_search_page_metrics( array( '/news/a/' ), '28d' )['/news/a/']['impressions'], 'merge: of two live providers the earlier (lower priority number) wins' );
chk( array( 'live', 'second', 'manual' ) === array_column( sourceweb_search_providers(), 'id' ), 'merge: providers listed in priority order' );

/* 5. Consumers: the shapes that carry search fields */
$src_rows = array( 'impr' => 10, 'clicks' => 2, 'impr3' => 30, 'clicks3' => 6 );
$read     = file_get_contents( dirname( __DIR__ ) . '/includes/rest/sourceweb-rest-sources.php' );
chk( false !== strpos( $read, "if ( \$search ) {" ) && false !== strpos( $read, "\$row['search']" ), 'sources rows: the search fields are added only inside "if search"' );
$read = file_get_contents( dirname( __DIR__ ) . '/includes/rest/sourceweb-rest-keywords.php' );
chk( false !== strpos( $read, 'if ( $search )' ) && false !== strpos( $read, "'impr' => fn( \$x ) => \$x['impr'] ) : array()" ), 'keyword rows and sort: impr only with a provider' );
unset( $src_rows );

echo $total . ' checks, ' . $fails . " failed\n";
exit( $fails ? 1 : 0 );
