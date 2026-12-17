<?php
/**
 * The hand-list of pages to request indexing for (O9 phase 4), from stored data only, with no WordPress:
 *
 * 1. Noindex is never listed: a stored state that says noindex is recognised; crawled and discovered are not.
 * 2. A page requested is left off the list for 14 days, and listed again after that (the boundary is exactly 14 days).
 * 3. Up to 10 rows, in the order given.
 * 4. The request log: only a page path is written, the newest 500 are kept, and the latest request per page is the one
 *    the list reads.
 *
 * Usage: php plugins/insightweb/tests/request-list-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with no WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/' );
}

$GLOBALS['rl_fail'] = 0;

/** One check: prints ok or FAIL, counts failures. */
function rl_chk( bool $ok, string $what ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		$GLOBALS['rl_fail']++;
	}
}

require_once __DIR__ . '/../includes/functions/request-list.php';

$day = 86400;
$now = 1800000000;

// 1. Noindex.
rl_chk( true === insightweb_request_is_noindex( "Excluded by 'noindex' tag" ), 'noindex: the Google reason with a noindex tag is noindex' );
rl_chk( true === insightweb_request_is_noindex( 'Excluded by noindex' ), 'noindex: the coverage label is noindex' );
rl_chk( false === insightweb_request_is_noindex( 'Crawled - currently not indexed' ), 'noindex: crawled, not indexed, is not noindex' );
rl_chk( false === insightweb_request_is_noindex( 'Discovered - currently not indexed' ), 'noindex: discovered, not indexed, is not noindex' );
rl_chk( false === insightweb_request_is_noindex( '' ), 'noindex: an empty reason is not noindex' );

// 2 and 3. The filter.
$rows = array(
	array( 'path' => '/a/', 'reason' => 'Crawled - currently not indexed', 'impr' => 90 ),
	array( 'path' => '/b/', 'reason' => "Excluded by 'noindex' tag", 'impr' => 80 ),
	array( 'path' => '/c/', 'reason' => 'Discovered - currently not indexed', 'impr' => 70 ),
	array( 'path' => '/d/', 'reason' => 'Crawled - currently not indexed', 'impr' => 60 ),
	array( 'path' => '/e/', 'reason' => 'Crawled - currently not indexed', 'impr' => 50 ),
);
$requested = array(
	'/c/' => $now - 13 * $day, // 13 days ago: still left off.
	'/d/' => $now - 14 * $day, // exactly 14 days: listed again.
	'/e/' => $now - 15 * $day, // 15 days ago: listed again.
);
$out = insightweb_request_filter( $rows, $requested, $now, 10 );
rl_chk( array( '/a/', '/d/', '/e/' ) === array_column( $out, 'path' ), 'filter: noindex (/b/) and requested 13 days ago (/c/) are left off; 14 days and older are listed' );

$many = array();
for ( $i = 1; $i <= 12; $i++ ) {
	$many[] = array( 'path' => '/p' . $i . '/', 'reason' => 'Crawled - currently not indexed', 'impr' => 0 );
}
$out = insightweb_request_filter( $many, array(), $now, 10 );
rl_chk( 10 === count( $out ) && '/p1/' === $out[0]['path'] && '/p10/' === $out[9]['path'], 'filter: at most 10 rows, in the order given' );

// 4. The request log.
rl_chk( true === insightweb_request_path_ok( '/news/alpha/' ), 'log: a site path is accepted' );
rl_chk( false === insightweb_request_path_ok( 'https://example.com/a/' ), 'log: a full URL is refused' );
rl_chk( false === insightweb_request_path_ok( '/a/' . str_repeat( 'x', 200 ) ), 'log: a path over 200 characters is refused' );
rl_chk( false === insightweb_request_path_ok( '' ), 'log: an empty path is refused' );

$log = insightweb_request_log_add( array(), '/x/', $now, 7 );
rl_chk( 1 === count( $log ) && array( 'path' => '/x/', 'at' => $now, 'user' => 7 ) === $log[0], 'log: one line with path, time and user' );
$log = insightweb_request_log_add( $log, 'not a path', $now, 7 );
rl_chk( 1 === count( $log ), 'log: a bad path adds nothing' );

$big = array();
for ( $i = 0; $i < 500; $i++ ) {
	$big[] = array( 'path' => '/old' . $i . '/', 'at' => $now - $day, 'user' => 1 );
}
$big = insightweb_request_log_add( $big, '/new/', $now, 1 );
rl_chk( 500 === count( $big ) && '/new/' === $big[499]['path'] && '/old0/' !== $big[0]['path'], 'log: the newest 500 are kept, the oldest dropped' );

$log = array(
	array( 'path' => '/z/', 'at' => $now - 20 * $day, 'user' => 1 ),
	array( 'path' => '/z/', 'at' => $now - 2 * $day, 'user' => 1 ),
);
rl_chk( array( '/z/' => $now - 2 * $day ) === insightweb_request_requested_map( $log ), 'log: the latest request per page is the one the list reads' );

echo $GLOBALS['rl_fail'] ? "\n{$GLOBALS['rl_fail']} FAILED\n" : "\nAll passed\n";
exit( $GLOBALS['rl_fail'] ? 1 : 0 );
