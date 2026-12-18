<?php
/**
 * The hand-list of pages to request indexing for (O9 phase 4). Pure: it reads only what it is given (the stored rows,
 * the request log and the time); it sends nothing. A page the owner has marked "Requested" is left off for 14 days,
 * and a page Google reports as noindex is never listed.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'INSIGHTWEB_REQUEST_DAYS' ) ) {
	define( 'INSIGHTWEB_REQUEST_DAYS', 14 );
}
/** Seconds in a day (WordPress's DAY_IN_SECONDS, kept here so the file runs on its own). */
const INSIGHTWEB_REQUEST_DAY = 86400;
if ( ! defined( 'INSIGHTWEB_REQUEST_LOG_MAX' ) ) {
	define( 'INSIGHTWEB_REQUEST_LOG_MAX', 500 );
}

/** The option that keeps the request log (one line per "Requested" press). Not autoloaded. */
const INSIGHTWEB_REQUEST_LOG_OPTION = 'insightweb_gsc_request_log';

/**
 * Whether a stored state reason says the page is noindex (never listed).
 *
 * @param string $reason The stored reason (Google's coverage text).
 */
function insightweb_request_is_noindex( string $reason ): bool {
	return false !== stripos( $reason, 'noindex' );
}

/**
 * Whether a path can be written to the log: a site path only, at most 200 characters.
 *
 * @param string $path The page path.
 */
function insightweb_request_path_ok( string $path ): bool {
	return 1 === preg_match( '#^/[^\s]*$#', $path ) && strlen( $path ) <= 200;
}

/**
 * The latest "Requested" time per page, from the log.
 *
 * @param array[] $log Lines of path, at (unix) and user.
 * @return array<string,int> path => unix time.
 */
function insightweb_request_requested_map( array $log ): array {
	$map = array();
	foreach ( $log as $line ) {
		$p = (string) ( $line['path'] ?? '' );
		$t = (int) ( $line['at'] ?? 0 );
		if ( '' !== $p && $t > ( $map[ $p ] ?? 0 ) ) {
			$map[ $p ] = $t;
		}
	}
	return $map;
}

/**
 * The log with one more line. A bad path adds nothing; the newest INSIGHTWEB_REQUEST_LOG_MAX lines are kept.
 *
 * @param array[] $log  Lines so far.
 * @param string  $path The page path.
 * @param int     $at   When it was requested (unix).
 * @param int     $user The user who pressed Requested.
 * @return array[]
 */
function insightweb_request_log_add( array $log, string $path, int $at, int $user ): array {
	if ( ! insightweb_request_path_ok( $path ) ) {
		return $log;
	}
	$log[] = array( 'path' => $path, 'at' => $at, 'user' => $user );
	return array_slice( $log, -INSIGHTWEB_REQUEST_LOG_MAX );
}

/**
 * The rows to show: noindex pages and pages requested less than 14 days ago left off; at most $n, in the order given.
 * A page requested exactly 14 days ago is listed again.
 *
 * @param array[]         $rows      Rows with path, reason and impr.
 * @param array<string,int> $requested path => unix time of its latest "Requested".
 * @param int             $now       Now (unix).
 * @param int             $n         How many at most.
 * @return array[]
 */
function insightweb_request_filter( array $rows, array $requested, int $now, int $n = 10 ): array {
	$out = array();
	foreach ( $rows as $r ) {
		if ( insightweb_request_is_noindex( (string) ( $r['reason'] ?? '' ) ) ) {
			continue;
		}
		$at = (int) ( $requested[ (string) $r['path'] ] ?? 0 );
		if ( $at > 0 && $now - $at < INSIGHTWEB_REQUEST_DAYS * INSIGHTWEB_REQUEST_DAY ) {
			continue;
		}
		$out[] = $r;
		if ( count( $out ) >= $n ) {
			break;
		}
	}
	return $out;
}

/**
 * How many pages are "Requested" within the last 14 days (the list asks for this many more rows, so it can still show
 * up to 10 after leaving them off).
 *
 * @param array<string,int> $requested path => unix time.
 * @param int               $now       Now (unix).
 */
function insightweb_request_recent_count( array $requested, int $now ): int {
	$n = 0;
	foreach ( $requested as $at ) {
		if ( $now - (int) $at < INSIGHTWEB_REQUEST_DAYS * INSIGHTWEB_REQUEST_DAY ) {
			++$n;
		}
	}
	return $n;
}
