<?php
/**
 * The AI-search view per page (B5): AI referral sessions (GA4), AI citations (the imported citation files) and AI crawler
 * visits (the Server tab's day options), joined by page path over 28 days. Stored data only: no provider call, no send,
 * nothing read by Recommendations.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Join the three signals by page. Both sides of the join go through insightweb_si_page_key(), so the form with and without
 * the trailing slash is one page, and a page of another domain is left out. Pure.
 *
 * Flags: "crawled-not-cited" when the page had 3 or more search or user-fetch hits and no citation, only when a
 * citation import is present in the window; "cited-not-crawled" when it had 1 or more citations and no search or
 * user-fetch hit. Otherwise ''.
 *
 * @param array $refs        Path => AI referral sessions.
 * @param array $cites       Path => [ engine => citations ].
 * @param array $crawls      Path => [ training, search, user, last ] (insightweb_ai_crawl_rows()).
 * @param bool  $have_cites  Whether a citation import exists in the window.
 * @param bool  $cited_on    Whether the "cited, not crawled lately" flag is on yet (see insightweb_ai_cited_flag_on()).
 * @return array<int,array{path:string,sessions:int,cites:int,engines:array<string,int>,training:int,search:int,user:int,last:string,flag:string}>
 */
function insightweb_ai_search_rows( array $refs, array $cites, array $crawls, bool $have_cites, bool $cited_on = true ): array {
	$map = array();
	$key = function ( string $raw ) use ( &$map ): string {
		$p = insightweb_si_page_key( $raw );
		if ( '' !== $p && ! isset( $map[ $p ] ) ) {
			$map[ $p ] = array(
				'path'     => $p,
				'sessions' => 0,
				'cites'    => 0,
				'engines'  => array(),
				'training' => 0,
				'search'   => 0,
				'user'     => 0,
				'last'     => '',
			);
		}
		return $p;
	};
	foreach ( $refs as $raw => $n ) {
		$p = $key( (string) $raw );
		if ( '' !== $p ) {
			$map[ $p ]['sessions'] += (int) $n;
		}
	}
	foreach ( $cites as $raw => $engines ) {
		$p = $key( (string) $raw );
		if ( '' === $p ) {
			continue;
		}
		foreach ( (array) $engines as $engine => $n ) {
			$map[ $p ]['cites']                    += (int) $n;
			$map[ $p ]['engines'][ (string) $engine ] = ( $map[ $p ]['engines'][ (string) $engine ] ?? 0 ) + (int) $n;
		}
	}
	foreach ( $crawls as $raw => $c ) {
		$p = $key( (string) $raw );
		if ( '' === $p ) {
			continue;
		}
		foreach ( array( 'training', 'search', 'user' ) as $k ) {
			$map[ $p ][ $k ] += (int) ( $c[ $k ] ?? 0 );
		}
		if ( (string) ( $c['last'] ?? '' ) > $map[ $p ]['last'] ) {
			$map[ $p ]['last'] = (string) $c['last'];
		}
	}
	$rows = array();
	foreach ( $map as $r ) {
		$hits = $r['search'] + $r['user'];
		if ( $have_cites && $hits >= 3 && 0 === $r['cites'] ) {
			$r['flag'] = 'crawled-not-cited';
		} elseif ( $cited_on && $r['cites'] >= 1 && 0 === $hits ) {
			$r['flag'] = 'cited-not-crawled';
		} else {
			$r['flag'] = '';
		}
		$rows[] = $r;
	}
	usort(
		$rows,
		function ( $a, $b ) {
			return array( $b['sessions'], $b['cites'], $b['search'] + $b['user'] ) <=> array( $a['sessions'], $a['cites'], $a['search'] + $a['user'] );
		}
	);
	return $rows;
}

/**
 * The day the "cited, not crawled lately" flag can start: 28 days after the oldest stored crawler day (Ymd), so the
 * 28 days it compares are all stored. Pure.
 *
 * @param string $first_ymd Oldest stored crawler day, Ymd.
 * @return string Ymd.
 */
function insightweb_ai_cited_from( string $first_ymd ): string {
	$d = DateTimeImmutable::createFromFormat( '!Ymd', $first_ymd );
	return $d ? $d->modify( '+28 days' )->format( 'Ymd' ) : '';
}

/**
 * Whether the "cited, not crawled lately" flag is on for a day: from its start day on. Pure.
 *
 * @param string $from_ymd  Start day, Ymd (insightweb_ai_cited_from()); '' when no crawler day is stored yet.
 * @param string $today_ymd Today, Ymd.
 */
function insightweb_ai_cited_flag_on( string $from_ymd, string $today_ymd ): bool {
	return '' !== $from_ymd && $today_ymd >= $from_ymd;
}

/**
 * The stored inputs of the view over the last $days days: GA4 AI referrals, citations by engine, crawler visits, whether a
 * citation import exists in the window, and the first day each signal has in the window ("since").
 *
 * @param int $days Days in the window.
 * @return array{refs:array,cites:array,crawls:array,have_cites:bool,since:array<string,string>,cited_from:string}
 */
function insightweb_ai_search_read( int $days = 28 ): array {
	global $wpdb;
	$from  = wp_date( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
	$ymd   = wp_date( 'Ymd', time() - ( $days - 1 ) * DAY_IN_SECONDS );
	$o     = insightweb_si_table( 'obs' );
	$out   = array(
		'refs'       => array(),
		'cites'      => array(),
		'crawls'     => array(),
		'have_cites' => false,
		'since'      => array(),
		'cited_from' => '',
	);
	$refs = (array) $wpdb->get_results( $wpdb->prepare( "SELECT page, SUM(value) AS n, MIN(d) AS since FROM %i WHERE src = 'ga4' AND metric = 'ai' AND period = 'day' AND d >= %s GROUP BY page", $o, $from ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( $refs as $r ) {
		$out['refs'][ (string) $r->page ] = (int) round( (float) $r->n );
		$out['since']['ga4']              = min( $out['since']['ga4'] ?? (string) $r->since, (string) $r->since );
	}
	$cites = (array) $wpdb->get_results( $wpdb->prepare( "SELECT page, metric, SUM(value) AS n, MIN(d) AS since FROM %i WHERE src = 'ai_cite' AND period = 'day' AND d >= %s GROUP BY page, metric", $o, $from ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( $cites as $r ) {
		$out['cites'][ (string) $r->page ][ (string) $r->metric ] = (int) round( (float) $r->n );
		$out['have_cites']                                      = true;
		$out['since']['cite']                                    = min( $out['since']['cite'] ?? (string) $r->since, (string) $r->since );
	}
	$days_kept = array();
	$first     = '';
	foreach ( insightweb_si_srv_days() as $day_ymd => $day ) {
		if ( ! empty( $day['ai_urls'] ) && ( '' === $first || (string) $day_ymd < $first ) ) {
			$first = (string) $day_ymd; // oldest stored crawler day, whole history.
		}
		if ( (string) $day_ymd >= $ymd ) {
			$days_kept[ $day_ymd ] = $day;
			if ( ! empty( $day['ai_urls'] ) ) {
				$out['since']['crawl'] = isset( $out['since']['crawl'] ) ? min( $out['since']['crawl'], (string) $day_ymd ) : (string) $day_ymd;
			}
		}
	}
	$out['cited_from'] = '' !== $first ? insightweb_ai_cited_from( $first ) : '';
	$out['crawls'] = insightweb_ai_crawl_rows( $days_kept );
	return $out;
}
