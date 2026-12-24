<?php
/**
 * Bing Webmaster (owner, 31 Oct 2026), free JSON API, monthly on the 2nd at 07:40 site time. Only with
 * INSIGHTWEB_BING_WEBMASTER_KEY under InsightWeb → Settings → Connections or in wp-config.php (the Webmaster API key, not an IndexNow key); without it nothing runs and the
 * source is not listed. The key is never logged or shown.
 *
 * - Links: GetLinkCounts (our pages with inbound links, paged), then GetUrlLinks for each page (linking page and anchor),
 *   into wp_insightweb_links with source "Bing Webmaster": new rows get first_seen today, rows already there move last_seen.
 *   A new row whose anchor sells links or gambling is typed spam and hidden; the rest stay unsorted for the owner.
 * - Figures: GetQueryStats and GetPageStats into obs, src bing, period week (Bing groups them by week; each row keeps
 *   Bing's own date, and is never spread over days; owner, 31 Oct 2026), as Search Console's:
 *   q (query, matched to an existing keyword record; other queries are skipped, no record is created) and p (page,
 *   kw 0). Weekly rows are not rolled up; a later run replaces the same week's row.
 *
 * A failed run is logged with insightweb_si_run_fail( 'bing' ) and the stored rows stay. A failed or timed-out GetUrlLinks call
 * only makes the run partial: what was read is saved, with a warning.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_SI_BING_CRON   = 'insightweb_bing';
const INSIGHTWEB_SI_BING_API    = 'https://ssl.bing.com/webmaster/api.svc/json/';
const INSIGHTWEB_SI_BING_SOURCE = 'Bing Webmaster';
const INSIGHTWEB_SI_BING_PAGES  = 20; // Pages of GetLinkCounts, and of GetUrlLinks per linked page, at most.
const INSIGHTWEB_SI_BING_BUDGET = 120; // Seconds per run: stop before a host time limit, so the run is always logged.
const INSIGHTWEB_SI_BING_CURSOR = 'insightweb_bing_cursor'; // Option: where the last cut-short link read stopped (targets, next, page, at, fails).
const INSIGHTWEB_SI_BING_TRIES  = 3; // GetUrlLinks failures on one linked page before the read moves past it.
const INSIGHTWEB_SI_BING_DAYS   = 85; // Figures stored: at most this many days, and 5 fewer than the rollup keeps (insightweb_si_bing_days()).

/** Whether the Webmaster API key is set. */
function insightweb_si_bing_on(): bool {
	return '' !== insightweb_si_key( 'INSIGHTWEB_BING_WEBMASTER_KEY' ) && ! ( function_exists( 'insightweb_conn_blocked' ) && insightweb_conn_blocked( 'bing' ) ); // a key that is set, and not disconnected on Settings → Connections
}

add_filter(
	'insightweb_si_sources',
	function ( $s ) {
		if ( insightweb_si_bing_on() ) { // Listed only once the key is set, so it never shows as late or failed before.
			$s['bing'] = array(
				'label' => __( 'Bing Webmaster', 'insightweb' ),
				'every' => 31 * DAY_IN_SECONDS,
			);
		}
		return $s;
	}
);

/**
 * One API call. The answer is inside {"d": …}.
 *
 * @param string $method GetLinkCounts, GetUrlLinks, GetQueryStats or GetPageStats.
 * @param array  $args   Query arguments besides siteUrl and the key.
 * @return mixed|WP_Error The "d" part.
 */
function insightweb_si_bing_call( string $method, array $args = array() ) {
	$key = insightweb_si_key( 'INSIGHTWEB_BING_WEBMASTER_KEY' );
	$url = add_query_arg( array_map( 'rawurlencode', array( 'siteUrl' => home_url( '/' ) ) + $args + array( 'apikey' => $key ) ), INSIGHTWEB_SI_BING_API . $method );
	$res = wp_remote_get(
		$url,
		array(
			'timeout' => 20,
			'headers' => array( 'Accept' => 'application/json' ),
		)
	);
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'insightweb_bing', str_replace( array( $key, rawurlencode( $key ) ), '…', $res->get_error_message() ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	if ( 200 !== $code || ! is_array( $body ) || ! array_key_exists( 'd', $body ) ) {
		$msg = is_array( $body ) && ! empty( $body['Message'] ) ? (string) $body['Message'] : '';
		if ( 400 === $code && false !== stripos( $msg, 'NotAuthorized' ) ) {
			// Bing's answer to a key it does not accept, or a site not in that account. Said in words the owner can act on,
			// on the Connections card and the run log (owner, 11 Dec 2026). No retry: the key does not change with the link.
			return new WP_Error( 'insightweb_bing', insightweb_si_bing_refusal_words( $key ) );
		}
		/* translators: 1: API method, 2: HTTP status, 3: Bing's message. */
		return new WP_Error( 'insightweb_bing', str_replace( array( $key, rawurlencode( $key ) ), '…', trim( sprintf( __( 'Bing %1$s answered %2$d. %3$s', 'insightweb' ), $method, $code, mb_substr( $msg, 0, 200 ) ) ) ) );
	}
	return $body['d'];
}

/**
 * The host of a URL, lower-cased ('' when there is none). A bare host is taken as https. Pure.
 *
 * @param string $url A site URL or host.
 */
function insightweb_si_bing_host( string $url ): string {
	$url = trim( $url );
	if ( '' === $url ) {
		return '';
	}
	if ( false === strpos( $url, '://' ) ) {
		$url = 'https://' . $url;
	}
	$host = parse_url( $url, PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
	return is_string( $host ) ? strtolower( $host ) : '';
}

/**
 * The hosts of the sites in a GetUserSites answer: each site's Url (or the string itself), once each. Pure.
 *
 * @param array $sites The "d" part of the answer.
 */
function insightweb_si_bing_hosts_of( array $sites ): array {
	$out = array();
	foreach ( $sites as $site ) {
		$host = insightweb_si_bing_host( is_array( $site ) ? (string) ( $site['Url'] ?? '' ) : (string) $site );
		if ( '' !== $host ) {
			$out[] = $host;
		}
	}
	return array_values( array_unique( $out ) );
}

/**
 * What the account says about this site, in words the owner can act on. Pure.
 *
 * @param array  $hosts The hosts the account holds (none = no sites).
 * @param string $site  This site's host.
 */
function insightweb_si_bing_account_words( array $hosts, string $site ): string {
	$list = implode( ', ', $hosts );
	if ( in_array( $site, $hosts, true ) ) {
		/* translators: 1: the sites this Bing account holds, 2: this site's host. */
		return sprintf( __( 'This Bing account has: %1$s. This site (%2$s) is in it, but Bing refused this read; check that it is verified there.', 'insightweb' ), $list, $site );
	}
	if ( ! $hosts ) {
		/* translators: %s: this site's host. */
		return sprintf( __( 'This Bing account has no sites. This site (%s) is not in it; add and verify it in Bing Webmaster Tools, or this read stays off.', 'insightweb' ), $site );
	}
	/* translators: 1: the sites this Bing account holds, 2: this site's host. */
	return sprintf( __( 'This Bing account has: %1$s. This site (%2$s) is not in it; add and verify it in Bing Webmaster Tools, or this read stays off.', 'insightweb' ), $list, $site );
}

/**
 * The sites of the Bing account the key belongs to: one GetUserSites call, asked directly (not through
 * insightweb_si_bing_call, so a refusal here cannot ask again). Null when Bing did not answer with a list.
 *
 * @param string $key The API key (never shown).
 * @return array|null Hosts, or null.
 */
function insightweb_si_bing_account_hosts( string $key ): ?array {
	$url = add_query_arg( array_map( 'rawurlencode', array( 'apikey' => $key ) ), INSIGHTWEB_SI_BING_API . 'GetUserSites' );
	$res = wp_remote_get(
		$url,
		array(
			'timeout' => 20,
			'headers' => array( 'Accept' => 'application/json' ),
		)
	);
	if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
		return null;
	}
	$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	if ( ! is_array( $body ) || ! isset( $body['d'] ) || ! is_array( $body['d'] ) ) {
		return null;
	}
	return insightweb_si_bing_hosts_of( $body['d'] );
}

/**
 * The words for a refusal (NotAuthorized): which sites the key's account holds and whether this site is one of them.
 * Falls back to the plain wording when the account cannot be read. The key is never in the words.
 *
 * @param string $key The API key.
 */
function insightweb_si_bing_refusal_words( string $key ): string {
	$hosts = insightweb_si_bing_account_hosts( $key );
	if ( null === $hosts ) {
		return __( 'Bing refused the API key. Check the key in Bing Webmaster Tools and that this site is verified there.', 'insightweb' );
	}
	return insightweb_si_bing_account_words( $hosts, insightweb_si_bing_host( home_url( '/' ) ) );
}

/**
 * A Bing date ("/Date(1729123200000-0700)/") as Y-m-d in the site time zone, or ''.
 *
 * @param string $d Bing date.
 */
function insightweb_si_bing_date( string $d ): string {
	if ( ! preg_match( '/\((-?\d+)/', $d, $m ) ) {
		return '';
	}
	return wp_date( 'Y-m-d', (int) floor( (int) $m[1] / 1000 ) );
}

/** Days of figures stored: fewer than the rollup keeps as days, so a day already rolled up is never stored again. */
function insightweb_si_bing_days(): int {
	return max( 1, min( INSIGHTWEB_SI_BING_DAYS, insightweb_si_keep_days() - 5 ) );
}

/**
 * Inbound links: [linked_url, from_url, anchor] for every page Bing lists, within the time budget. A failed
 * GetLinkCounts call fails the run; a failed GetUrlLinks call stops here and keeps what was read (partial). A read cut
 * short by time, a page cap or an error saves where it stopped (INSIGHTWEB_SI_BING_CURSOR) and the next run carries on there
 * (Codex, PR #91): links are upserted, so reading a page twice only moves its dates.
 *
 * @param float $until Stop time (microtime).
 * @param bool  $dry   Read only: the cursor is neither used up nor saved.
 * @return array|WP_Error array{links: array, partial: bool, warning: string}
 */
function insightweb_si_bing_links( float $until, bool $dry = false ) {
	$partial = false;
	$warning = '';
	$cur     = (array) get_option( INSIGHTWEB_SI_BING_CURSOR, array() );
	$fresh   = ! ( ! empty( $cur['targets'] ) && time() - (int) ( $cur['at'] ?? 0 ) < 45 * DAY_IN_SECONDS );
	if ( ! $fresh ) {
		$ours = array_values( (array) $cur['targets'] ); // Carry on with last run's list of our linked pages.
		$next = (int) ( $cur['next'] ?? 0 );
		$from = (int) ( $cur['page'] ?? 0 );
	} else {
		$ours = array();
		$next = 0;
		$from = 0;
		for ( $page = 0; $page < INSIGHTWEB_SI_BING_PAGES; $page++ ) {
			if ( microtime( true ) > $until ) {
				$partial = true;
				break;
			}
			$d = insightweb_si_bing_call( 'GetLinkCounts', array( 'page' => $page ) );
			if ( is_wp_error( $d ) ) {
				return $d;
			}
			foreach ( (array) ( $d['Links'] ?? array() ) as $l ) {
				if ( ! empty( $l['Url'] ) ) {
					$ours[] = (string) $l['Url'];
				}
			}
			$total = (int) ( $d['TotalPages'] ?? 0 );
			if ( $page + 1 >= $total ) {
				break;
			}
			if ( $page + 1 >= INSIGHTWEB_SI_BING_PAGES ) {
				$partial = true; // More pages of our linked pages than one run reads.
			}
		}
		$ours = array_values( array_unique( $ours ) );
	}
	$out    = array();
	$stop   = null; // [target index, page] where this run stopped.
	$failed = false; // It stopped on a GetUrlLinks error (not on time or the page cap).
	for ( $i = $next; $i < count( $ours ); $i++ ) {
		$to = $ours[ $i ];
		for ( $page = $i === $next ? $from : 0; ; $page++ ) {
			if ( microtime( true ) > $until || $page >= ( $i === $next ? $from : 0 ) + INSIGHTWEB_SI_BING_PAGES ) {
				$partial = true;
				$stop    = array( $i, $page );
				break 2;
			}
			$d = insightweb_si_bing_url_links( $to, $page );
			if ( is_wp_error( $d ) ) {
				$partial = true;
				$warning = $d->get_error_message();
				$stop    = array( $i, $page );
				$failed  = true;
				break 2;
			}
			foreach ( (array) ( $d['Details'] ?? array() ) as $r ) {
				if ( ! empty( $r['Url'] ) ) {
					$out[] = array( $to, (string) $r['Url'], (string) ( $r['AnchorText'] ?? '' ) );
				}
			}
			if ( $page + 1 >= (int) ( $d['TotalPages'] ?? 0 ) ) {
				break;
			}
		}
	}
	$skipped = '';
	$cursor  = insightweb_si_bing_cursor_next( $fresh ? array() : $cur, $ours, $stop, $failed, time(), $skipped );
	if ( '' !== $skipped ) { // also when it was the last linked page and the read is now done
		/* translators: %s: the linked page that was skipped. */
		$warning .= ( '' === $warning ? '' : ' ' ) . sprintf( __( 'Bing refused %s several times; the read moves past it.', 'insightweb' ), $skipped );
	}
	if ( ! $dry ) {
		if ( $cursor ) {
			update_option( INSIGHTWEB_SI_BING_CURSOR, $cursor, false );
		} else {
			delete_option( INSIGHTWEB_SI_BING_CURSOR );
		}
	}
	return array(
		'links'   => $out,
		'partial' => $partial,
		'warning' => $warning,
		'resume'  => null !== $cursor,
	);
}

/**
 * Where the next link read starts, or null when the list is done. Pure: tests feed it every case.
 *
 * The cursor keeps the time its list of linked pages was first read ('at'), so the 45-day limit counts from then and a
 * read that keeps stopping cannot run on for ever. A GetUrlLinks error at the same place as last time adds one to
 * 'fails'; after INSIGHTWEB_SI_BING_TRIES the cursor moves to the next linked page and $skipped names the one passed
 * (also when it was the last, so the read ends and the cursor is null). A page past the end of the list ends the read.
 *
 * @param array      $prev   Last saved cursor ([] when this run read a fresh list).
 * @param array      $ours   This run's list of our linked pages.
 * @param array|null $stop   [target index, page] where this run stopped, or null when it finished.
 * @param bool       $failed It stopped on an error.
 * @param int        $now     Current time.
 * @param string|null $skipped Set to the linked page passed after too many failures, else ''.
 * @return array|null array{targets: array, next: int, page: int, at: int, fails: int}
 */
function insightweb_si_bing_cursor_next( array $prev, array $ours, ?array $stop, bool $failed, int $now, ?string &$skipped = null ): ?array {
	$skipped = '';
	if ( null === $stop ) {
		return null;
	}
	list( $next, $page ) = array( (int) $stop[0], (int) $stop[1] );
	$at    = $prev ? (int) ( $prev['at'] ?? $now ) : $now;
	$fails = 0;
	if ( $failed ) {
		$same  = $prev && (int) ( $prev['next'] ?? -1 ) === $next && (int) ( $prev['page'] ?? -1 ) === $page;
		$fails = ( $same ? (int) ( $prev['fails'] ?? 0 ) : 0 ) + 1;
	}
	if ( $fails >= INSIGHTWEB_SI_BING_TRIES ) {
		$skipped = (string) ( $ours[ $next ] ?? '' );
		++$next;
		$page  = 0;
		$fails = 0;
	}
	if ( $next >= count( $ours ) ) {
		return null;
	}
	return array(
		'targets' => array_values( $ours ),
		'next'    => $next,
		'page'    => $page,
		'at'      => $at,
		'fails'   => $fails,
	);
}

/**
 * GetUrlLinks for one of our pages. Bing's JSON examples pass "link" as a JSON string; a plain URL is tried first and a
 * 400 is retried JSON-quoted (Codex, PR #91), so either form works.
 *
 * @param string $to   Our page.
 * @param int    $page Result page.
 * @return array|WP_Error
 */
function insightweb_si_bing_url_links( string $to, int $page ) {
	$d = insightweb_si_bing_call(
		'GetUrlLinks',
		array(
			'link' => $to,
			'page' => $page,
		)
	);
	if ( is_wp_error( $d ) && false !== strpos( $d->get_error_message(), ' 400' ) ) {
		$d = insightweb_si_bing_call(
			'GetUrlLinks',
			array(
				'link' => (string) wp_json_encode( $to, JSON_UNESCAPED_SLASHES ),
				'page' => $page,
			)
		);
	}
	return $d;
}

/**
 * Query and page figures as obs rows [kw_id, page, metric, d, clicks, impr, pos], merged per key.
 *
 * @param array $queries GetQueryStats rows.
 * @param array $pages   GetPageStats rows.
 * @return array array{rows: array, skipped: int}
 */
function insightweb_si_bing_obs_rows( array $queries, array $pages ): array {
	$since   = wp_date( 'Y-m-d', time() - insightweb_si_bing_days() * DAY_IN_SECONDS );
	$map     = insightweb_si_ready() ? insightweb_si_kw_map() : array();
	$out     = array();
	$skipped = 0;
	$add     = function ( int $kw, string $page, string $metric, array $r ) use ( &$out, $since ) {
		$d = insightweb_si_bing_date( (string) ( $r['Date'] ?? '' ) );
		if ( '' === $d || $d < $since ) {
			return;
		}
		$c   = (int) ( $r['Clicks'] ?? 0 );
		$i   = (int) ( $r['Impressions'] ?? 0 );
		$p   = (float) ( $r['AvgImpressionPosition'] ?? 0 );
		$key = $kw . '|' . $page . '|' . $metric . '|' . $d;
		if ( isset( $out[ $key ] ) ) {
			$m           = $out[ $key ];
			$impr        = $m[5] + $i;
			$out[ $key ] = array( $kw, $page, $metric, $d, $m[4] + $c, $impr, $impr ? ( $m[6] * $m[5] + $p * $i ) / $impr : 0 );
			return;
		}
		$out[ $key ] = array( $kw, $page, $metric, $d, $c, $i, $p );
	};
	foreach ( $queries as $r ) {
		$kw = (int) ( $map[ insightweb_si_norm( (string) ( $r['Query'] ?? '' ) ) ] ?? 0 );
		if ( ! $kw ) {
			++$skipped;
			continue;
		}
		$add( $kw, '', 'q', (array) $r );
	}
	foreach ( $pages as $r ) {
		$path = insightweb_si_page_key( (string) ( $r['Query'] ?? '' ) );
		if ( '' !== $path ) {
			$add( 0, $path, 'p', (array) $r );
		}
	}
	return array(
		'rows'    => array_values( $out ),
		'skipped' => $skipped,
	);
}

/**
 * The monthly run. Never throws; failures go to the run log and stored rows stay. Figures are saved before the
 * per-page link calls, so a link call that fails or runs out of time never loses them.
 *
 * @param array $args dry (fetch and report only).
 * @return array Report.
 */
function insightweb_si_bing_run( array $args = array() ): array {
	return insightweb_si_run_guard( 'bing', 'insightweb_si_bing_run_unguarded', $args );
}

/**
 * The job itself, run under the guard by insightweb_si_bing_run() (A23).
 */
function insightweb_si_bing_run_unguarded( array $args = array() ): array {
	if ( ! insightweb_si_bing_on() ) {
		return array( 'error' => __( 'Bing Webmaster is not set up: add its API key under Settings → Connections.', 'insightweb' ) );
	}
	$dry = ! empty( $args['dry'] );
	if ( ! $dry && get_option( 'insightweb_off' ) ) { // After Delete data nothing is written until Search Insights is switched back on.
		return array( 'error' => __( 'Search Insights is off (its data was deleted), so Bing Webmaster did not run.', 'insightweb' ) );
	}
	@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- long import/AI run
	if ( ! $dry ) {
		insightweb_si_install();
		insightweb_si_run_start( 'bing' );
	}
	$rep = array(
		'rows'     => 0,
		'added'    => 0,
		'updated'  => 0,
		'skipped'  => 0,
		'failed'   => 0,
		'partial'  => false,
		'warnings' => array(),
	);
	try {
		$until = microtime( true ) + INSIGHTWEB_SI_BING_BUDGET;
		$q     = insightweb_si_bing_call( 'GetQueryStats' );
		$p     = is_wp_error( $q ) ? $q : insightweb_si_bing_call( 'GetPageStats' );
		if ( is_wp_error( $p ) ) {
			$rep['error'] = $p->get_error_message();
		} else {
			$obs                  = insightweb_si_bing_obs_rows( (array) $q, (array) $p );
			$rep['queries']       = count( (array) $q );
			$rep['pages']         = count( (array) $p );
			$rep['obs']           = count( $obs['rows'] );
			$rep['queries_no_kw'] = $obs['skipped'];
			if ( ! $dry ) {
				foreach ( $obs['rows'] as $v ) {
					$ok = insightweb_si_obs_put(
						$v[0],
						$v[1],
						'bing',
						$v[2],
						'week', // Bing's own weekly grouping (owner, 31 Oct 2026).
						$v[3],
						array(
							'clicks' => $v[4],
							'impr'   => $v[5],
							'pos'    => round( $v[6], 2 ),
						)
					);
					$ok ? ++$rep['rows'] : ++$rep['failed'];
				}
			}
			$l = insightweb_si_bing_links( $until, $dry );
			if ( is_wp_error( $l ) ) {
				$rep['error'] = $l->get_error_message();
			} else {
				$rep['links']   = count( $l['links'] );
				$rep['partial'] = $l['partial'];
				if ( '' !== $l['warning'] ) {
					/* translators: %s: Bing's error. */
					$rep['warnings'][] = sprintf( __( 'Some linked pages could not be read (%s); the next run carries on from there.', 'insightweb' ), $l['warning'] );
				} elseif ( $l['partial'] ) {
					$rep['warnings'][] = __( 'Not every linked page was read in time; the next run carries on from there.', 'insightweb' );
				}
				if ( ! $dry && ! empty( $l['resume'] ) && ! wp_next_scheduled( INSIGHTWEB_SI_BING_CRON ) ) {
					wp_schedule_single_event( time() + HOUR_IN_SECONDS, INSIGHTWEB_SI_BING_CRON ); // Carry on in an hour, not next month.
				}
				if ( $dry ) {
					$rep['sample'] = array(
						'obs'   => array_slice( $obs['rows'], 0, 5 ),
						'links' => array_slice( $l['links'], 0, 10 ),
					);
					return $rep;
				}
				$batch = array();
				foreach ( $l['links'] as $v ) {
					if ( '' === insightweb_si_link_domain( $v[1] ) || '' === esc_url_raw( $v[0] ) ) {
						++$rep['skipped']; // No usable address: nothing to store.
						continue;
					}
					$batch[] = array(
						'from_url'   => $v[1],
						'linked_url' => $v[0],
						'anchor'     => $v[2],
						'source'     => INSIGHTWEB_SI_BING_SOURCE,
						'type'       => insightweb_si_link_auto_type( $v[2] ),
					);
				}
				foreach ( insightweb_si_link_put_many( $batch ) as $n ) { // A20: statements of up to 200 links
					if ( 1 === $n ) {
						++$rep['added'];
					} elseif ( $n >= 0 ) {
						++$rep['updated'];
					} else {
						++$rep['failed'];
					}
				}
				if ( $rep['skipped'] ) {
					/* translators: %d: links. */
					$rep['warnings'][] = sprintf( __( '%d links had no usable address and were skipped.', 'insightweb' ), $rep['skipped'] );
				}
			}
			if ( empty( $rep['error'] ) && $rep['failed'] ) {
				/* translators: %d: rows. */
				$rep['error'] = sprintf( __( '%d Bing rows could not be saved.', 'insightweb' ), $rep['failed'] );
			}
		}
	} catch ( Throwable $e ) {
		$rep['error'] = str_replace( insightweb_si_key( 'INSIGHTWEB_BING_WEBMASTER_KEY' ), '…', $e->getMessage() );
	}
	if ( ! $dry ) {
		if ( ! empty( $rep['error'] ) ) {
			insightweb_si_run_fail( 'bing', $rep['error'] );
		} else {
			insightweb_si_run_ok( 'bing', $rep );
		}
	}
	return $rep;
}
add_action( INSIGHTWEB_SI_BING_CRON, fn() => get_option( 'insightweb_off' ) || ! insightweb_si_bing_on() ? null : insightweb_si_bing_run() );

/** Next 2nd of the month at 07:40 site time (site time). */
function insightweb_si_bing_next(): int {
	$tz   = wp_timezone();
	$next = ( new DateTimeImmutable( 'first day of this month 07:40', $tz ) )->modify( '+1 day' );
	if ( $next->getTimestamp() <= time() ) {
		$next = ( new DateTimeImmutable( 'first day of next month 07:40', $tz ) )->modify( '+1 day' );
	}
	return $next->getTimestamp();
}

// One event at a time: after it runs, the next 2nd is booked (WP-cron has no monthly schedule).
add_action(
	'init',
	function () {
		if ( get_option( 'insightweb_off' ) || ! insightweb_si_bing_on() || wp_next_scheduled( INSIGHTWEB_SI_BING_CRON ) ) {
			return;
		}
		wp_schedule_single_event( insightweb_si_bing_next(), INSIGHTWEB_SI_BING_CRON );
	}
);

/**
 * Bing searches without a keyword record (1 Nov 2026): Bing's figures are stored only for searches that already have a
 * record, so its own searches were skipped (46 of 57 on 1 Nov). Settings → Bing searches counts them first, then adds a
 * record for each (role "seen in search") and stores Bing's figures for them at once.
 *
 * @return array{labels: string[], error: string} Searches Bing reported that have no record.
 */
function insightweb_si_bing_missing(): array {
	$q = insightweb_si_bing_call( 'GetQueryStats' );
	if ( is_wp_error( $q ) ) {
		return array( 'labels' => array(), 'error' => $q->get_error_message() );
	}
	$map  = insightweb_si_kw_map();
	$want = array();
	foreach ( (array) $q as $r ) {
		$label = trim( (string) ( $r['Query'] ?? '' ) );
		$norm  = insightweb_si_norm( $label );
		if ( '' === $norm || isset( $map[ $norm ] ) || mb_strlen( $label ) < 3 || mb_strlen( $label ) > 100 || preg_match( '/^(?:site|inurl|url):/i', $label ) ) {
			continue;
		}
		$want[ $norm ] = $label;
	}
	return array( 'labels' => array_values( $want ), 'error' => '' );
}

add_action(
	'insightweb_si_settings_rows',
	function () {
		if ( ! insightweb_si_bing_on() ) {
			return;
		}
		echo '<tr><th scope="row">' . esc_html__( 'Bing searches', 'insightweb' ) . '</th><td>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="insightweb_bing_kw">';
		wp_nonce_field( 'insightweb_bing_kw' );
		echo '<p class="insightweb-actions">' . insightweb_btn( __( 'Count Bing searches without a keyword record', 'insightweb' ), 'search', array( 'type' => 'submit', 'name' => 'what', 'value' => 'count' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo insightweb_btn( __( 'Add keyword records for them', 'insightweb' ), 'add', array( 'type' => 'submit', 'name' => 'what', 'value' => 'add' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo '</form>';
		echo '<p class="description">' . esc_html__( 'Bing\'s figures are stored only for searches that have a keyword record. Adding records (role: seen in search) runs Bing Webmaster again, so their figures are stored too. Nothing is added to Rank Math or Sourcing.', 'insightweb' ) . '</p></td></tr>';
	}
);

add_action(
	'admin_post_insightweb_bing_kw',
	function () {
		if ( ! current_user_can( insightweb_si_cap() ) || ! check_admin_referer( 'insightweb_bing_kw' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'insightweb' ), 403 );
		}
		$what = isset( $_POST['what'] ) ? sanitize_key( wp_unslash( $_POST['what'] ) ) : 'count';
		$miss = insightweb_si_bing_missing();
		$res  = array(
			'error' => $miss['error'],
			'count' => count( $miss['labels'] ),
			'added' => 0,
			'list'  => array_slice( $miss['labels'], 0, 60 ),
		);
		if ( '' === $miss['error'] && 'add' === $what && $miss['labels'] && ! get_option( 'insightweb_off' ) ) {
			$res['added'] = count( insightweb_si_kw_ids( $miss['labels'], INSIGHTWEB_SI_ROLE_SEARCHED ) );
			insightweb_si_bing_run();
		}
		set_transient( 'insightweb_bing_kw_' . get_current_user_id(), $res, 10 * MINUTE_IN_SECONDS );
		wp_safe_redirect( add_query_arg( 'bingkw', 1, insightweb_si_return_url( 'settings' ) ) );
		exit;
	}
);

add_action(
	'insightweb_si_settings_notices',
	function () {
		if ( ! isset( $_GET['bingkw'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- message only.
			return;
		}
		$r = get_transient( 'insightweb_bing_kw_' . get_current_user_id() );
		if ( ! is_array( $r ) ) {
			return;
		}
		if ( '' !== $r['error'] ) {
			wp_admin_notice( esc_html( $r['error'] ), array( 'type' => 'error', 'additional_classes' => array( 'inline' ) ) );
			return;
		}
		/* translators: 1: searches without a record, 2: records written, 3: the searches. */
		wp_admin_notice( esc_html( sprintf( __( 'Bing searches without a keyword record: %1$s. Records written: %2$s. %3$s', 'insightweb' ), number_format_i18n( (int) $r['count'] ), number_format_i18n( (int) $r['added'] ), implode( ', ', (array) $r['list'] ) ) ), array( 'type' => 'success', 'additional_classes' => array( 'inline' ) ) );
	}
);

/**
 * Bing Webmaster crawl stats (GetCrawlStats).
 *
 * @return array|WP_Error
 */
function insightweb_si_bing_crawl_stats() {
	return insightweb_si_bing_call( 'GetCrawlStats' );
}

/**
 * Bing Webmaster crawl issues (GetCrawlIssues).
 *
 * @return array|WP_Error
 */
function insightweb_si_bing_crawl_issues() {
	return insightweb_si_bing_call( 'GetCrawlIssues' );
}

/**
 * Bing Webmaster submitted sitemaps/feeds (GetFeeds).
 *
 * @return array|WP_Error
 */
function insightweb_si_bing_feeds() {
	return insightweb_si_bing_call( 'GetFeeds' );
}

/**
 * Bing Webmaster URL submission quota (GetUrlSubmissionQuota).
 *
 * @return array|WP_Error
 */
function insightweb_si_bing_quota() {
	return insightweb_si_bing_call( 'GetUrlSubmissionQuota' );
}

/**
 * Bing Webmaster page/query stats (GetPageQueryStats).
 *
 * @param string $page Page URL.
 * @return array|WP_Error
 */
function insightweb_si_bing_page_queries( string $page ) {
	return insightweb_si_bing_call( 'GetPageQueryStats', array( 'page' => $page ) );
}

/**
 * Bing Webmaster keyword stats (GetKeywordStats).
 *
 * @param string $query Seed keyword.
 * @return array|WP_Error
 */
function insightweb_si_bing_keyword_stats( string $query ) {
	return insightweb_si_bing_call( 'GetKeywordStats', array( 'q' => $query ) );
}
