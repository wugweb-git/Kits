<?php
/**
 * Tests (no WordPress) for the page key shared by every writer and reader (plain-permalink page keys).
 *
 * On plain permalinks a post's address names it by ?p= or ?page_id=, so the key keeps that digits-only query, or every
 * post is one row on "/". On pretty permalinks the stored key is exactly insightweb_si_path() and the join key is exactly
 * insightweb_si_page_join_key(), as they were before this change. The expected pretty values below were recorded from the
 * code before the change, one permalink mode per process.
 *
 * Usage: php plugins/insightweb/tests/plain-page-keys-test.php   (runs each scenario in its own process)
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );

$scenario = $argv[1] ?? '';
if ( '' === $scenario ) {
	// The trailing-slash rule is read once per process, so each permalink mode runs on its own.
	$code = 0;
	foreach ( array( 'plain', 'add', 'strip' ) as $s ) {
		passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . $s, $rc );
		if ( 0 !== $rc ) {
			$code = 1;
		}
	}
	exit( $code );
}

$perma = array(
	'plain' => '',
	'add'   => '/%postname%/',
	'strip' => '/%postname%',
);
$GLOBALS['perma'] = $perma[ $scenario ] ?? '';
function get_option( $n, $d = false ) { return 'permalink_structure' === $n ? $GLOBALS['perma'] : $d; }
function apply_filters( $h, $v ) { return $v; }
function home_url( $p = '' ) { return 'https://example.test' . $p; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function add_action() {}
function add_filter() {}
require dirname( __DIR__ ) . '/includes/db/keyword-sync.php';
require dirname( __DIR__ ) . '/includes/functions/observations.php';

$fail = 0;
function chk( $ok, $what ) {
	global $fail;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$fail;
	}
}
function pk( $url ) { return function_exists( 'insightweb_si_page_key' ) ? insightweb_si_page_key( $url ) : '(missing)'; }
function jk( $page ) { return insightweb_si_page_join_key( $page, insightweb_si_slash_mode() ); }

echo "scenario: $scenario\n";
chk( function_exists( 'insightweb_si_page_key' ), 'the shared page-key helper exists' );

if ( 'plain' === $scenario ) {
	// Two posts on plain permalinks are two keys, and the join keeps each one.
	chk( '/?p=4' === pk( 'https://example.test/?p=4' ), 'plain: ?p= is kept in the stored key' );
	chk( '/?p=5' === pk( 'https://example.test/?p=5' ), 'plain: a second post keeps its own key' );
	chk( '/?page_id=12' === pk( 'https://example.test/?page_id=12' ), 'plain: ?page_id= is kept' );
	chk( '/?p=4' === pk( 'https://example.test/?p=4&utm_source=x' ), 'plain: tracking is cut, ?p= stays' );
	chk( '/?p=4' === pk( 'https://example.test/?p=4#top' ), 'plain: the fragment is cut' );
	chk( '/' === pk( 'https://example.test/?p=abc' ), 'plain: a query that is not a number is dropped' );
	chk( '/' === pk( 'https://example.test/' ), 'plain: the home page stays /' );
	chk( '' === pk( 'https://other.test/?p=4' ), 'plain: another host is not the site' );
	chk( '/?p=4' === jk( '/?p=4' ), 'plain: the join key keeps ?p=' );
	chk( '/?p=5' === jk( '/?p=5' ), 'plain: the join key keeps ?p= of the second post' );
	chk( jk( '/?p=4' ) !== jk( '/?p=5' ), 'plain: two posts are two rows on the join (not both /)' );
	chk( '/?p=4' === jk( '/?p=4&utm_source=x' ), 'plain: the join cuts tracking, keeps ?p=' );
	chk( '/?page_id=12' === jk( '/?page_id=12#x' ), 'plain: the join keeps ?page_id= and cuts the fragment' );
	chk( '/' === jk( '/' ), 'plain: the home page joins as /' );
	chk( '/' === jk( '/?p=abc' ), 'plain: the join drops a query that is not a number' );
	chk( '/?p=4' === insightweb_si_qp_page( 'https://example.test/?p=4' ), 'plain: the query-page writer agrees with the helper' );
}

if ( 'add' === $scenario || 'strip' === $scenario ) {
	// Pretty permalinks: the stored key and the join key are byte-identical to what they are today.
	$rows = 'add' === $scenario ? array(
		array( 'https://example.test/guide/', '/guide/', '/guide/' ),
		array( 'https://example.test/guide', '/guide/', '/guide/' ),
		array( 'https://EXAMPLE.test/Guide/Page/', '/Guide/Page/', '/guide/page/' ),
		array( 'https://example.test/guide/?utm_source=news&utm_medium=email', '/guide/', '/guide/' ),
		array( 'https://example.test/guide/#section-2', '/guide/', '/guide/' ),
		array( 'https://www.example.test/guide/', '/guide/', '/guide/' ),
		array( 'https://example.test/wp-content/uploads/a.pdf', '/wp-content/uploads/a.pdf', '/wp-content/uploads/a.pdf' ),
		array( 'https://example.test/', '/', '/' ),
		array( 'https://example.test/?p=4', '/', '/' ),
		array( 'https://example.test/?page_id=12', '/', '/' ),
		array( 'https://example.test/?p=4&utm_source=x', '/', '/' ),
		array( 'https://example.test/?p=abc', '/', '/' ),
		array( 'https://other.test/guide/', '', '' ),
		array( '/guide/?utm_campaign=x', '/guide/', '/guide/' ),
		array( 'https://example.test/guide/%C3%A9t%C3%A9/', '/guide/%C3%A9t%C3%A9/', '/guide/été/' )
	) : array(
		array( 'https://example.test/guide/', '/guide', '/guide' ),
		array( 'https://example.test/guide', '/guide', '/guide' ),
		array( 'https://EXAMPLE.test/Guide/Page/', '/Guide/Page', '/guide/page' ),
		array( 'https://example.test/guide/?utm_source=news&utm_medium=email', '/guide', '/guide' ),
		array( 'https://example.test/guide/#section-2', '/guide', '/guide' ),
		array( 'https://www.example.test/guide/', '/guide', '/guide' ),
		array( 'https://example.test/wp-content/uploads/a.pdf', '/wp-content/uploads/a.pdf', '/wp-content/uploads/a.pdf' ),
		array( 'https://example.test/', '/', '/' ),
		array( 'https://example.test/?p=4', '/', '/' ),
		array( 'https://example.test/?page_id=12', '/', '/' ),
		array( 'https://example.test/?p=4&utm_source=x', '/', '/' ),
		array( 'https://example.test/?p=abc', '/', '/' ),
		array( 'https://other.test/guide/', '', '' ),
		array( '/guide/?utm_campaign=x', '/guide', '/guide' ),
		array( 'https://example.test/guide/%C3%A9t%C3%A9/', '/guide/%C3%A9t%C3%A9', '/guide/été' )
	);
	foreach ( $rows as $r ) {
		list( $url, $path, $key ) = $r;
		chk( $path === pk( $url ), "pretty $scenario: the stored key of $url is as today ($path)" );
		chk( $key === jk( pk( $url ) ), "pretty $scenario: the join key of $url is as today ($key)" );
	}
	chk( jk( '/guide/?p=4' ) === jk( '/guide/' ), 'pretty: a ?p= on a path does not split the join' );
	chk( jk( '/?p=4' ) === jk( '/' ), 'pretty: the join cuts ?p= as today' );
	// The one deliberate difference on pretty sites: a ?p= address is the page path (WordPress redirects it), where the
	// query-page writer used to store /?p=N. See the notes file.
	chk( '/' === insightweb_si_qp_page( 'https://example.test/?p=4' ), 'pretty: a ?p= address is stored as the page path (the one change, see notes)' );
}

echo $fail ? "FAIL: $fail\n" : "all ok\n";
exit( $fail ? 1 : 0 );
