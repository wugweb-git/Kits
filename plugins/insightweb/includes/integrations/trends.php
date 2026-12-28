<?php
/**
 * Google Trends read by the site itself (30 Nov 2026), so Rising and the Trends T column fill without the outside worker.
 * Two connections on Settings → Connections, both off until the owner presses Connect:
 *
 * - Google Trends RSS (no key): the "trending now" feed for the site's country (trends.google.com/trending/rss?geo=XX),
 *   once a day. Each item that names one of our topics or keywords, and has no exclude word, becomes a Rising row of
 *   source trends_rss with its approximate search count; the rest are counted as dropped, the same as the worker does.
 * - SerpApi (key INSIGHTWEB_SERPAPI_KEY): Google Trends through serpapi.com. Interest over the last 12 months for the
 *   interest list (P1 and P2 keywords, at most 40), scaled so the anchor topic = 100, once a month (source
 *   trends_interest, the Trends T the daily calculation reads); and the rising related searches of the first five, once a
 *   week (source trends_related). About 10 searches a month for interest and 5 a week for related.
 *
 * Both hand their rows to insightweb_si_rising_receive(), the same path the worker's POST takes, so the run log, the
 * Rising tab and the kept/dropped table read them the same way. When the worker has sent a source recently, the site does
 * not ask again until that source is due.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_SI_TRENDS_CRON    = 'insightweb_trends';
const INSIGHTWEB_SI_TRENDS_RSS_URL = 'https://trends.google.com/trending/rss';
const INSIGHTWEB_SI_SERPAPI_URL    = 'https://serpapi.com/search.json';
const INSIGHTWEB_SI_SERPAPI_KEY    = 'INSIGHTWEB_SERPAPI_KEY';
const INSIGHTWEB_SI_SERPAPI_BATCH  = 4; // keywords per interest search, beside the anchor (Trends compares at most 5)
const INSIGHTWEB_SI_SERPAPI_RELATED = 5; // keywords asked for rising related searches each week

add_filter( 'insightweb_si_cron_hooks', fn( $h ) => array_merge( (array) $h, array( INSIGHTWEB_SI_TRENDS_CRON ) ) );

add_action(
	'init',
	function () {
		if ( get_option( 'insightweb_off' ) ) {
			return;
		}
		if ( ! wp_next_scheduled( INSIGHTWEB_SI_TRENDS_CRON ) ) {
			wp_schedule_event( ( new DateTimeImmutable( 'tomorrow 06:45', wp_timezone() ) )->getTimestamp(), 'twicedaily', INSIGHTWEB_SI_TRENDS_CRON );
		} else {
			$ev = wp_get_scheduled_event( INSIGHTWEB_SI_TRENDS_CRON );
			if ( is_object( $ev ) && 'twicedaily' !== $ev->schedule ) {
				wp_unschedule_event( $ev->timestamp, INSIGHTWEB_SI_TRENDS_CRON );
				wp_schedule_event( time() + HOUR_IN_SECONDS, 'twicedaily', INSIGHTWEB_SI_TRENDS_CRON );
			}
		}
	}
);
add_action( INSIGHTWEB_SI_TRENDS_CRON, fn() => insightweb_si_trends_cron() );

/**
 * On-action Google Trends refresh: bypasses the 12-hour interval for trends_rss when explicitly requested by an owner
 * or WP-CLI command, while keeping paid provider guards intact.
 *
 * @return array<string, mixed>
 */
function insightweb_si_trends_refresh_now(): array {
	$out = array();
	if ( get_option( 'insightweb_off' ) || ! function_exists( 'insightweb_si_rising_receive' ) ) {
		return $out;
	}
	if ( insightweb_si_trends_rss_on() ) {
		$out['trends_rss'] = insightweb_si_trends_rss_run();
	}
	if ( insightweb_si_serpapi_on() ) {
		if ( insightweb_si_trends_due( 'trends_interest' ) ) {
			$out['trends_interest'] = insightweb_si_serpapi_interest_run();
		}
		if ( insightweb_si_trends_due( 'trends_related' ) ) {
			$out['trends_related'] = insightweb_si_serpapi_related_run();
		}
	} elseif ( function_exists( 'insightweb_si_brightdata_on' ) && insightweb_si_brightdata_on() ) {
		if ( insightweb_si_trends_due( 'trends_interest' ) && ! insightweb_si_brightdata_paused( 'trends_interest' ) ) {
			$out['trends_interest_bd'] = insightweb_si_brightdata_interest_run();
		}
		if ( insightweb_si_trends_due( 'trends_related' ) ) {
			$out['trends_related_bd'] = insightweb_si_brightdata_related_run();
		}
	}
	return $out;
}

/** The retry state of the Trends sources (per source: period, retries, day, done terms). */
const INSIGHTWEB_TRENDS_STATE = 'insightweb_trends_state';
/** Retries a paid Trends source may make in a month, one a day at most (owner list, A11). */
const INSIGHTWEB_TRENDS_RETRIES = 3;
/** The Trends sources that are paid, so retried in steps. */
const INSIGHTWEB_SI_TRENDS_PAID = array( 'trends_interest', 'trends_related' );

/** The twicedaily (12-hour) run: the RSS feed, then SerpApi interest and related searches when each is due. */
function insightweb_si_trends_cron(): array {
	$out = array();
	if ( get_option( 'insightweb_off' ) || ! function_exists( 'insightweb_si_rising_receive' ) ) {
		return $out;
	}
	if ( insightweb_si_trends_rss_on() && insightweb_si_trends_due( 'trends_rss' ) ) {
		$out['trends_rss'] = insightweb_si_trends_rss_run();
	}
	if ( insightweb_si_serpapi_on() ) {
		if ( insightweb_si_trends_due( 'trends_interest' ) ) {
			$out['trends_interest'] = insightweb_si_serpapi_interest_run();
		}
		if ( insightweb_si_trends_due( 'trends_related' ) ) {
			$out['trends_related'] = insightweb_si_serpapi_related_run();
		}
	}
	// Bright Data (brightdata.php): asked only when a source is still due, so after a good SerpApi run it is not asked.
	if ( function_exists( 'insightweb_si_brightdata_on' ) && insightweb_si_brightdata_on() ) {
		if ( insightweb_si_trends_due( 'trends_interest' ) && ! insightweb_si_brightdata_paused( 'trends_interest' ) ) {
			$out['trends_interest_bd'] = insightweb_si_brightdata_interest_run();
		}
		if ( insightweb_si_trends_due( 'trends_related' ) ) {
			$out['trends_related_bd'] = insightweb_si_brightdata_related_run();
		}
	}
	// Glimpse (glimpse.php): monthly search volume.
	if ( function_exists( 'insightweb_si_glimpse_on' ) && insightweb_si_glimpse_on() && insightweb_si_glimpse_due() ) {
		$out['glimpse'] = insightweb_si_glimpse_run();
	}
	return $out;
}

/** Whether the RSS connection is on (Connect pressed on Settings → Connections; off by default). */
function insightweb_si_trends_rss_on(): bool {
	return function_exists( 'insightweb_conn_enabled' ) && insightweb_conn_enabled( 'trends_rss' );
}

/** Whether the SerpApi connection is on and its key is set. */
function insightweb_si_serpapi_on(): bool {
	return '' !== insightweb_si_key( INSIGHTWEB_SI_SERPAPI_KEY ) && function_exists( 'insightweb_conn_enabled' ) && insightweb_conn_enabled( 'serpapi' );
}

/**
 * Whether a source is due: its last good run (from the site or the worker) is older than its interval less an hour.
 *
 * @param string $source Rising source key.
 */
function insightweb_si_trends_due( string $source ): bool {
	$run = insightweb_si_runs()[ 'rising_' . $source ] ?? array();
	if ( ! in_array( $source, INSIGHTWEB_SI_TRENDS_PAID, true ) ) {
		unset( $run['info']['partial'] ); // The free feed is not retried in steps: a partial run waits for its schedule.
	}
	return insightweb_si_trends_is_due( $run, insightweb_si_trends_every( $source ), time(), insightweb_si_trends_state()[ $source ] ?? array() );
}

/** The interval of a Trends source, in seconds. */
function insightweb_si_trends_every( string $source ): int {
	return (int) ( insightweb_si_rising_sources()[ $source ]['every'] ?? DAY_IN_SECONDS );
}

/**
 * Whether a Trends source is due, from its run record. A paid run (SerpApi, Bright Data) that stored part of its figures
 * and then failed is retried in the same month: at most INSIGHTWEB_TRENDS_RETRIES retries a month, one a day, asking only
 * the terms not done yet (owner list, A11). After that, or for a billed run that stored nothing (Bright Data rule, A5), the
 * source keeps its schedule. A complete run keeps its schedule too.
 *
 * @param array $run   The source's run record: ok, error, info.
 * @param int   $every Schedule in seconds.
 * @param int   $now   Now (Unix time).
 * @param array $st    The source's retry state (period, retries, day, done), or empty.
 */
function insightweb_si_trends_is_due( array $run, int $every, int $now, array $st = array() ): bool {
	$last = (int) ( $run['ok'] ?? 0 );
	if ( insightweb_si_trends_is_retry( $run, $now ) ) {
		if ( ( $st['period'] ?? '' ) !== gmdate( 'Y-m', $now ) ) {
			$st = array();
		}
		if ( insightweb_si_trends_retry_ok( $st, gmdate( 'Y-m-d', $now ) ) ) {
			return true;
		}
	}
	return $now - $last >= $every - HOUR_IN_SECONDS;
}

/**
 * Whether a source's last run is a partial one that can be retried this month: it stored part of its figures, failed
 * after its last good time, and that time is in this month.
 *
 * @param array $run The source's run record.
 * @param int   $now Now (Unix time).
 */
function insightweb_si_trends_is_retry( array $run, int $now ): bool {
	$last = (int) ( $run['ok'] ?? 0 );
	return $last > 0 && ! empty( $run['info']['partial'] ) && (int) ( $run['error']['time'] ?? 0 ) >= $last && gmdate( 'Y-m', $last ) === gmdate( 'Y-m', $now );
}

/**
 * Whether one more retry is allowed: fewer than INSIGHTWEB_TRENDS_RETRIES this month, and none yet today.
 *
 * @param array  $st    The source's retry state for this month, or empty.
 * @param string $today Y-m-d.
 */
function insightweb_si_trends_retry_ok( array $st, string $today ): bool {
	return (int) ( $st['retries'] ?? 0 ) < INSIGHTWEB_TRENDS_RETRIES && ( $st['day'] ?? '' ) !== $today;
}

/** The retry state of every paid Trends source (option INSIGHTWEB_TRENDS_STATE). */
function insightweb_si_trends_state(): array {
	$s = get_option( INSIGHTWEB_TRENDS_STATE, array() );
	return is_array( $s ) ? $s : array();
}

/**
 * The terms a paid Trends run asks now. A scheduled run asks every term and starts the month's state afresh. A retry asks
 * only the terms not done this month, and counts once (and its day) when it asks something; a retry that is not allowed
 * asks nothing and says when the next try is.
 *
 * @param string $source Trends source key.
 * @param array  $terms  Every term the run would ask, as written.
 * @param int    $now    Now (Unix time); 0 for the clock.
 * @param int    $every  The source's interval in seconds; 0 to read it.
 * @return array{terms: string[], refused: string}
 */
function insightweb_si_trends_plan( string $source, array $terms, int $now = 0, int $every = 0 ): array {
	$now    = $now ? $now : time();
	$every  = $every ? $every : insightweb_si_trends_every( $source );
	$period = gmdate( 'Y-m', $now );
	$today  = gmdate( 'Y-m-d', $now );
	$retry  = insightweb_si_trends_is_retry( insightweb_si_runs()[ 'rising_' . $source ] ?? array(), $now );
	$all    = insightweb_si_trends_state();
	$st     = $all[ $source ] ?? array();
	if ( ! $retry || ( $st['period'] ?? '' ) !== $period ) {
		$st = array(
			'period'  => $period,
			'retries' => 0,
			'day'     => '',
			'done'    => array(),
		);
	}
	if ( $retry && ! insightweb_si_trends_retry_ok( $st, $today ) ) {
		/* translators: %s: when the next try is. */
		return array(
			'terms'   => array(),
			/* translators: %s: date and time of the next allowed try. */
			'refused' => sprintf( __( 'Retry held: the run is partial and no further retry is allowed today. Next try: %s.', 'insightweb' ), insightweb_si_trends_next_try( $source, $now, $every ) ),
		);
	}
	$done    = (array) ( $st['done'] ?? array() );
	$missing = array_values( array_filter( $terms, fn( $t ) => ! isset( $done[ insightweb_si_norm( (string) $t ) ] ) ) );
	if ( $retry && $missing ) {
		$st['retries'] = (int) ( $st['retries'] ?? 0 ) + 1;
		$st['day']     = $today;
	}
	$all[ $source ] = $st;
	update_option( INSIGHTWEB_TRENDS_STATE, $all, false );
	return array(
		'terms'   => $missing,
		'refused' => '',
	);
}

/**
 * Record terms as done this month, after a paid answer came back for them (so a retry does not ask them again).
 *
 * @param string $source Trends source key.
 * @param array  $terms  Terms answered.
 * @param int    $now    Now (Unix time); 0 for the clock.
 */
function insightweb_si_trends_mark_done( string $source, array $terms, int $now = 0 ): void {
	$now = $now ? $now : time();
	$all = insightweb_si_trends_state();
	$st  = $all[ $source ] ?? array();
	if ( ( $st['period'] ?? '' ) !== gmdate( 'Y-m', $now ) ) {
		return;
	}
	foreach ( $terms as $t ) {
		$st['done'][ insightweb_si_norm( (string) $t ) ] = 1;
	}
	$all[ $source ] = $st;
	update_option( INSIGHTWEB_TRENDS_STATE, $all, false );
}

/**
 * When a partial Trends source tries again, in words for its card: tomorrow while a retry is left this month, else its
 * normal schedule.
 *
 * @param string $source Trends source key.
 * @param int    $now    Now (Unix time); 0 for the clock.
 * @param int    $every  The source's interval in seconds; 0 to read it.
 */
function insightweb_si_trends_next_try( string $source, int $now = 0, int $every = 0 ): string {
	$now   = $now ? $now : time();
	$every = $every ? $every : insightweb_si_trends_every( $source );
	$st    = insightweb_si_trends_state()[ $source ] ?? array();
	$left  = ( $st['period'] ?? '' ) === gmdate( 'Y-m', $now ) ? INSIGHTWEB_TRENDS_RETRIES - (int) ( $st['retries'] ?? 0 ) : INSIGHTWEB_TRENDS_RETRIES;
	if ( $left > 0 ) {
		/* translators: %s: the date of tomorrow's try. */
		return sprintf( __( 'tomorrow (%s)', 'insightweb' ), wp_date( 'j M Y', $now + DAY_IN_SECONDS ) );
	}
	/* translators: %s: date and time of the normal schedule's next run. */
	return sprintf( __( 'on its normal schedule, %s', 'insightweb' ), wp_date( 'j M Y, H:i', $now + $every - HOUR_IN_SECONDS ) );
}

/**
 * Whether a term names one of our topics or keywords (the worker's "vocabulary" filter): a topic or keyword appears in the
 * term as whole words, or the term appears in a keyword.
 *
 * @param string   $norm  Normalised term.
 * @param string[] $vocab Normalised topics and keywords.
 */
function insightweb_si_trends_in_vocab( string $norm, array $vocab ): bool {
	$t = ' ' . $norm . ' ';
	foreach ( $vocab as $v ) {
		if ( '' !== $v && ( false !== strpos( $t, ' ' . $v . ' ' ) || false !== strpos( ' ' . $v . ' ', $t ) ) ) {
			return true;
		}
	}
	return false;
}

/**
 * The exclude word a term has, or '' (whole words: "cast" drops "cast list", not "broadcast").
 *
 * @param string   $norm    Normalised term.
 * @param string[] $exclude Exclude words.
 */
function insightweb_si_trends_excluded( string $norm, array $exclude ): string {
	foreach ( $exclude as $w ) {
		$w = insightweb_si_norm( (string) $w );
		if ( '' !== $w && false !== strpos( ' ' . $norm . ' ', ' ' . $w . ' ' ) ) {
			return $w;
		}
	}
	return '';
}

/**
 * "2,000+" or "50K+" as a number.
 *
 * @param string $s Approximate traffic from the feed.
 */
function insightweb_si_trends_traffic( string $s ): ?int {
	if ( ! preg_match( '/([\d.,]+)\s*([KkMm]?)/', $s, $m ) ) {
		return null;
	}
	$n = (float) str_replace( ',', '', $m[1] );
	$n = 'k' === strtolower( $m[2] ) ? $n * 1000 : ( 'm' === strtolower( $m[2] ) ? $n * 1000000 : $n );
	return $n > 0 ? (int) round( $n ) : null;
}

/**
 * The trending-now items of a feed: [ [ title, traffic text, Y-m-d ], … ]. No network: tests give it the XML.
 *
 * @param string $xml The feed.
 * @return array<int, array{0: string, 1: string, 2: string}>|WP_Error
 */
function insightweb_si_trends_rss_parse( string $xml ) {
	if ( '' === trim( $xml ) || ! function_exists( 'simplexml_load_string' ) ) {
		return new WP_Error( 'insightweb_trends', __( 'The Trends feed was empty or could not be read.', 'insightweb' ) );
	}
	$prev = libxml_use_internal_errors( true );
	$doc  = simplexml_load_string( $xml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA );
	libxml_clear_errors();
	libxml_use_internal_errors( $prev );
	if ( false === $doc || ! isset( $doc->channel ) ) {
		return new WP_Error( 'insightweb_trends', __( 'The Trends feed is not an RSS feed.', 'insightweb' ) );
	}
	$out  = array();
	$rank = 0;
	foreach ( $doc->channel->item as $item ) {
		$title = trim( html_entity_decode( wp_strip_all_tags( (string) $item->title ), ENT_QUOTES, 'UTF-8' ) );
		if ( '' === $title ) {
			continue;
		}
		++$rank; // Feed order among the items that have a title.
		$ht   = $item->children( 'ht', true );
		$when = strtotime( (string) $item->pubDate );
		$news = array();
		foreach ( $ht->news_item as $n ) {
			if ( count( $news ) >= 3 ) {
				break;
			}
			$nt    = $n->children( 'ht', true );
			$ntext = trim( html_entity_decode( wp_strip_all_tags( (string) $nt->news_item_title ), ENT_QUOTES, 'UTF-8' ) );
			if ( '' === $ntext ) {
				continue;
			}
			$news[] = array(
				'title'  => $ntext,
				'url'    => trim( (string) $nt->news_item_url ),
				'source' => trim( html_entity_decode( wp_strip_all_tags( (string) $nt->news_item_source ), ENT_QUOTES, 'UTF-8' ) ),
			);
		}
		$out[] = array( $title, isset( $ht->approx_traffic ) ? (string) $ht->approx_traffic : '', $when ? wp_date( 'Y-m-d', $when ) : wp_date( 'Y-m-d' ), $news, $rank );
	}
	return $out;
}

/**
 * Fetch the trending-now feed for the site's country.
 *
 * @return string|WP_Error The XML.
 */
/** Pure: a Google Trends country code is two letters, optionally with a region (US, US-CA). Anything else is refused. */
function insightweb_si_trends_geo_ok( string $geo ): bool {
	return 1 === preg_match( '/^[A-Z]{2}(-[A-Z0-9]{1,3})?$/', strtoupper( $geo ) );
}

/** Pure: a non-200 answer. A 404 or 410 means the address is gone, so the run says the feed is unavailable. */
function insightweb_si_trends_status_error( int $code ) {
	if ( 404 === $code || 410 === $code ) {
		/* translators: %d: HTTP status. */
		return new WP_Error( 'insightweb_trends', sprintf( __( 'Trends feed unavailable: Google answered %d for this address. No trends were read.', 'insightweb' ), $code ) );
	}
	/* translators: %d: HTTP status. */
	return new WP_Error( 'insightweb_trends', sprintf( __( 'Google Trends answered %d.', 'insightweb' ), $code ) );
}

/** Pure: a feed with no items is an error that names the country, so a bad code never looks like a quiet day. */
function insightweb_si_trends_items_check( array $items, string $geo ) {
	if ( array() === $items ) {
		/* translators: %s: country code. */
		return new WP_Error( 'insightweb_trends', sprintf( __( 'The Trends feed had no items for %s. Check the site\'s country code.', 'insightweb' ), $geo ) );
	}
	return $items;
}

/**
 * Returns the configured Google Trends RSS URL, falling back to the default feed URL when unset.
 *
 * @return string
 */
function insightweb_si_trends_rss_urls(): array {
	$urls = array();
	foreach ( array( 'INSIGHTWEB_TRENDS_RSS_URL', 'INSIGHTWEB_TRENDS_RSS_URL_2', 'INSIGHTWEB_TRENDS_RSS_URL_3' ) as $k ) {
		$u = function_exists( 'insightweb_si_key' ) ? trim( (string) insightweb_si_key( $k ) ) : '';
		if ( '' !== $u && preg_match( '#^https?://#i', $u ) && ! in_array( $u, $urls, true ) ) {
			$urls[] = $u;
		}
	}
	return $urls ? $urls : array( INSIGHTWEB_SI_TRENDS_RSS_URL );
}

function insightweb_si_trends_rss_url(): string {
	return insightweb_si_trends_rss_urls()[0];
}

function insightweb_si_trends_rss_fetch( string $base_url = '' ) {
	$geo = (string) insightweb_si_rising_market()['country'];
	if ( ! insightweb_si_trends_geo_ok( $geo ) ) {
		return new WP_Error( 'insightweb_trends', __( 'The site\'s country code is not valid for Google Trends (two letters, for example US).', 'insightweb' ) );
	}
	$url = add_query_arg( 'geo', rawurlencode( strtoupper( $geo ) ), '' !== $base_url ? $base_url : insightweb_si_trends_rss_url() );
	$res = wp_safe_remote_get(
		$url,
		array(
			'timeout'     => 20,
			'redirection' => 2,
			'user-agent'  => 'Mozilla/5.0 (compatible; WordPress)',
		)
	);
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	if ( 200 !== $code ) {
		return insightweb_si_trends_status_error( $code );
	}
	return (string) wp_remote_retrieve_body( $res );
}

/**
 * Read the feed and store what names our topics or keywords.
 *
 * @param bool $dry Count only, store nothing.
 */
function insightweb_si_trends_rss_run( bool $dry = false ): array {
	$all   = array();
	$err   = null;
	$any   = false;
	foreach ( insightweb_si_trends_rss_urls() as $u ) {
		$xml = insightweb_si_trends_rss_fetch( $u );
		if ( is_wp_error( $xml ) ) {
			$err = $err ?? $xml;
			continue;
		}
		$parsed = insightweb_si_trends_rss_parse( $xml );
		if ( is_wp_error( $parsed ) ) {
			$err = $err ?? $parsed;
			continue;
		}
		$any = true;
		foreach ( $parsed as $it ) {
			$all[] = $it;
		}
	}
	$items = $any ? $all : ( $err ?? array() );
	if ( ! is_wp_error( $items ) ) {
		$items = insightweb_si_trends_items_check( $items, (string) insightweb_si_rising_market()['country'] );
	}
	if ( is_wp_error( $items ) ) {
		return insightweb_si_rising_receive(
			array(
				'source'  => 'trends_rss',
				'error'   => $items->get_error_message(),
				'dry_run' => $dry,
			)
		);
	}
	return insightweb_si_rising_receive( insightweb_si_trends_rss_body( $items, insightweb_si_rising_lists(), $dry ) );
}

/**
 * The receive() body for a list of feed items. No network or database: tests call it directly.
 *
 * @param array $items Items from insightweb_si_trends_rss_parse().
 * @param array $lists insightweb_si_rising_lists().
 * @param bool  $dry   Dry run.
 */
function insightweb_si_trends_rss_body( array $items, array $lists, bool $dry = false ): array {
	$vocab = array_values( array_filter( array_map( 'insightweb_si_norm', array_merge( (array) ( $lists['topics'] ?? array() ), (array) ( $lists['keywords'] ?? array() ) ) ) ) );
	$body  = array(
		'source'  => 'trends_rss',
		'rising'  => array(),
		'obs'     => array(),
		'dropped' => array(),
		'dry_run' => $dry,
		'info'    => array(
			'by'       => 'site',
			'trending' => count( $items ),
			'kept'     => 0,
			'excluded' => 0,
		),
	);
	$extra = array(); // Rank and news figures of kept items: stored after the traffic figures.
	foreach ( $items as $item ) {
		list( $title, $traffic, $d ) = $item;
		$news                        = (array) ( $item[3] ?? array() );
		$rank                        = (int) ( $item[4] ?? 0 );
		$norm                        = insightweb_si_norm( $title );
		if ( ! insightweb_si_trends_in_vocab( $norm, $vocab ) ) {
			$body['dropped'][] = array(
				'term'   => $title,
				'filter' => 'vocabulary',
			);
			continue;
		}
		++$body['info']['kept'];
		if ( '' !== insightweb_si_trends_excluded( $norm, (array) ( $lists['exclude'] ?? array() ) ) ) {
			++$body['info']['excluded'];
			$body['dropped'][] = array(
				'term'   => $title,
				'filter' => 'exclude',
			);
			continue;
		}
		$body['rising'][] = array(
			'term'   => $title,
			'd'      => $d,
			'growth' => null,
			/* translators: %s: approximate searches, such as 2,000+. */
			'note'   => '' !== $traffic ? sprintf( __( 'Trends: trending now, %s searches (Google Trends RSS)', 'insightweb' ), $traffic ) : __( 'Trends: trending now (Google Trends RSS)', 'insightweb' ),
		);
		$n = insightweb_si_trends_traffic( $traffic );
		if ( null !== $n ) {
			$body['obs'][] = array(
				'term'   => $title,
				'metric' => 'traffic',
				'period' => 'day',
				'd'      => $d,
				'value'  => $n,
				'txt'    => $traffic,
			);
		}
		if ( $rank > 0 ) {
			$extra[] = array(
				'term'   => $title,
				'metric' => 'rank',
				'period' => 'day',
				'd'      => $d,
				'value'  => $rank,
				'txt'    => '',
			);
		}
		foreach ( $news as $i => $nw ) {
			$extra[] = array(
				'term'   => $title,
				'metric' => 'news' . ( $i + 1 ),
				'period' => 'day',
				'd'      => $d,
				'value'  => $i + 1,
				'txt'    => $nw['title'] . ' | ' . $nw['source'] . ' | ' . $nw['url'],
			);
		}
	}
	$body['obs'] = array_merge( $body['obs'], $extra );
	return $body;
}

/*
 * SerpApi.
 */

/**
 * One SerpApi Google Trends search.
 *
 * @param array $args engine-specific arguments (q, data_type, date).
 * @return array|WP_Error The decoded answer.
 */
function insightweb_si_serpapi_get( array $args ) {
	$key = insightweb_si_key( INSIGHTWEB_SI_SERPAPI_KEY );
	if ( '' === $key ) {
		return new WP_Error( 'insightweb_serpapi', __( 'No SerpApi key is set.', 'insightweb' ) );
	}
	$m   = insightweb_si_rising_market();
	$url = add_query_arg(
		array_map(
			'rawurlencode',
			$args + array(
				'engine'  => 'google_trends',
				'geo'     => $m['country'],
				'hl'      => $m['language'],
				'tz'      => (string) ( (int) round( wp_timezone()->getOffset( new DateTimeImmutable() ) / -60 ) ),
				'api_key' => $key,
			)
		),
		INSIGHTWEB_SI_SERPAPI_URL
	);
	$res = wp_safe_remote_get( $url, array( 'timeout' => 60 ) );
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'insightweb_serpapi', insightweb_key_scrub( $res->get_error_message(), $key ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	$out  = insightweb_si_serpapi_outcome( $code, $data, $key );
	return isset( $out['error'] ) ? new WP_Error( 'insightweb_serpapi', $out['error'] ) : $out['data'];
}

/**
 * Whether a SerpApi error text says the query has no results. That is an answer with nothing in it, not a failure: the
 * term was asked and answered, so it is not asked again. (Live run, 12 Dec 2026: one term with no results failed the
 * whole related-queries source for 8 days.) Pure.
 *
 * @param string $why SerpApi's error text.
 */
function insightweb_si_serpapi_no_results( string $why ): bool {
	return 1 === preg_match( "/hasn'?t returned any results|no results/i", $why );
}

/**
 * The outcome of one SerpApi answer: its data, a no-results answer (data with no_results true and nothing in it), or an
 * error with the key removed. Pure.
 *
 * @param int    $code HTTP status.
 * @param mixed  $data Decoded answer.
 * @param string $key  The key, to remove from any message.
 * @return array{data?: array, error?: string}
 */
function insightweb_si_serpapi_outcome( int $code, $data, string $key ): array {
	if ( 200 === $code && is_array( $data ) && ! empty( $data['error'] ) && insightweb_si_serpapi_no_results( (string) $data['error'] ) ) {
		return array( 'data' => array( 'related_queries' => array(), 'interest_over_time' => array(), 'no_results' => true ) );
	}
	if ( 200 !== $code || ! is_array( $data ) || ! empty( $data['error'] ) ) {
		$why = is_array( $data ) && ! empty( $data['error'] ) ? (string) $data['error'] : __( 'unexpected answer', 'insightweb' );
		/* translators: 1: HTTP status, 2: SerpApi's message. */
		return array( 'error' => sprintf( __( 'SerpApi answered %1$d: %2$s', 'insightweb' ), $code, insightweb_key_scrub( $why, $key ) ) );
	}
	return array( 'data' => $data );
}

/**
 * Each query's average over an interest_over_time answer: norm => average.
 *
 * @param array $data SerpApi answer.
 * @return array<string, float>
 */
function insightweb_si_serpapi_averages( array $data ): array {
	$sum = array();
	$n   = array();
	foreach ( (array) ( $data['interest_over_time']['timeline_data'] ?? array() ) as $point ) {
		foreach ( (array) ( $point['values'] ?? array() ) as $v ) {
			$q = insightweb_si_norm( (string) ( $v['query'] ?? '' ) );
			if ( '' === $q || ! isset( $v['extracted_value'] ) || ! is_numeric( $v['extracted_value'] ) ) {
				continue;
			}
			$sum[ $q ] = ( $sum[ $q ] ?? 0 ) + (float) $v['extracted_value'];
			$n[ $q ]   = ( $n[ $q ] ?? 0 ) + 1;
		}
	}
	$out = array();
	foreach ( $sum as $q => $s ) {
		$out[ $q ] = $s / $n[ $q ];
	}
	return $out;
}

/**
 * The anchor (= 100) and the keywords to compare with it.
 *
 * @param array $lists insightweb_si_rising_lists().
 * @return array{0: string, 1: string[]}
 */
function insightweb_si_serpapi_interest_terms( array $lists ): array {
	$terms  = array_values( array_unique( array_filter( array_map( 'trim', array_map( 'strval', (array) ( $lists['interest'] ?? array() ) ) ) ) ) );
	$anchor = trim( (string) ( $lists['anchor'] ?? '' ) );
	if ( '' === $anchor ) {
		$anchor = (string) array_shift( $terms ); // no anchor set: the first interest keyword is the yardstick
	}
	$terms = array_values( array_filter( $terms, fn( $t ) => insightweb_si_norm( $t ) !== insightweb_si_norm( $anchor ) ) );
	return array( $anchor, $terms );
}

/**
 * Trends interest through SerpApi: each batch of four keywords is searched with the anchor, and each keyword's
 * 12-month average is divided by the anchor's, times 100.
 *
 * @param bool $dry Count only.
 */
function insightweb_si_serpapi_interest_run( bool $dry = false ): array {
	list( $anchor, $terms ) = insightweb_si_serpapi_interest_terms( insightweb_si_rising_lists() );
	$body                   = array(
		'source'  => 'trends_interest',
		'obs'     => array(),
		'dry_run' => $dry,
		'log'     => 'trends_serpapi',
		'info'    => array(
			'by'       => 'site (SerpApi)',
			'anchor'   => $anchor,
			'searches' => 0,
		),
	);
	if ( '' === $anchor ) {
		$body['error'] = __( 'No keyword has priority P1 or P2 yet, so there is nothing to compare.', 'insightweb' );
		return insightweb_si_rising_receive( $body );
	}
	$plan = $dry ? array( 'terms' => $terms, 'refused' => '' ) : insightweb_si_trends_plan( 'trends_interest', $terms );
	if ( '' !== $plan['refused'] ) {
		$body['error'] = $plan['refused'];
		return insightweb_si_rising_receive( $body );
	}
	$day  = wp_date( 'Y-m' ) . '-01';
	$a    = insightweb_si_norm( $anchor );
	$errs = array();
	foreach ( array_chunk( $plan['terms'], INSIGHTWEB_SI_SERPAPI_BATCH ) as $batch ) {
		$data = insightweb_si_serpapi_get(
			array(
				'q'         => implode( ',', array_merge( array( $anchor ), $batch ) ),
				'data_type' => 'TIMESERIES',
				'date'      => 'today 12-m',
			)
		);
		++$body['info']['searches'];
		if ( is_wp_error( $data ) ) {
			$errs[] = $data->get_error_message();
			if ( ! $body['obs'] ) {
				break; // the first search failed (key, quota): do not spend the rest
			}
			continue;
		}
		// answered: a retry does not ask these again
		if ( ! $dry ) {
			insightweb_si_trends_mark_done( 'trends_interest', $batch );
		}
		foreach ( insightweb_si_serpapi_interest_obs( $data, $a, array_merge( array( $anchor ), $batch ), $day, $anchor ) as $o ) {
			$body['obs'][ insightweb_si_norm( $o['term'] ) ] = $o; // the anchor comes back in every batch: once is enough
		}
	}
	$body['obs'] = array_values( $body['obs'] );
	if ( $errs ) {
		$body['error'] = $errs[0];
	}
	return insightweb_si_rising_receive( $body );
}

/**
 * The obs rows of one interest answer. No network: tests call it directly.
 *
 * @param array    $data   SerpApi answer.
 * @param string   $a      Normalised anchor.
 * @param string[] $asked  Terms asked, as written.
 * @param string   $day    Y-m-01.
 * @param string   $anchor Anchor as written.
 */
function insightweb_si_serpapi_interest_obs( array $data, string $a, array $asked, string $day, string $anchor ): array {
	$avg = insightweb_si_serpapi_averages( $data );
	$out = array();
	if ( empty( $avg[ $a ] ) ) {
		return $out; // no anchor figure: nothing can be scaled
	}
	foreach ( $asked as $t ) {
		$q = insightweb_si_norm( $t );
		if ( ! isset( $avg[ $q ] ) ) {
			continue;
		}
		$out[] = array(
			'term'   => $t,
			'metric' => 'index',
			'period' => '12m',
			'd'      => $day,
			'value'  => (int) round( $avg[ $q ] / $avg[ $a ] * 100 ),
			/* translators: %s: the anchor topic. */
			'txt'    => sprintf( __( 'anchor topic = 100 (%s, SerpApi)', 'insightweb' ), $anchor ),
		);
	}
	return $out;
}

/**
 * Rising related searches through SerpApi: one search per keyword, the first five of the related list (else the
 * interest list).
 *
 * @param bool $dry Count only.
 */
function insightweb_si_serpapi_related_run( bool $dry = false ): array {
	$lists = insightweb_si_rising_lists();
	$terms = (array) ( $lists['trends_related'] ?? array() );
	$terms = array_slice( array_values( array_filter( array_map( 'strval', $terms ? $terms : (array) ( $lists['interest'] ?? array() ) ) ) ), 0, INSIGHTWEB_SI_SERPAPI_RELATED );
	$body  = array(
		'source'  => 'trends_related',
		'rising'  => array(),
		'dropped' => array(),
		'dry_run' => $dry,
		'log'     => 'trends_serpapi',
		'info'    => array(
			'by'       => 'site (SerpApi)',
			'searches' => 0,
			'excluded' => 0,
		),
	);
	$plan  = $dry ? array( 'terms' => $terms, 'refused' => '' ) : insightweb_si_trends_plan( 'trends_related', $terms );
	if ( '' !== $plan['refused'] ) {
		$body['error'] = $plan['refused'];
		return insightweb_si_rising_receive( $body );
	}
	$errs  = array();
	foreach ( $plan['terms'] as $t ) {
		$data = insightweb_si_serpapi_get(
			array(
				'q'         => $t,
				'data_type' => 'RELATED_QUERIES',
				'date'      => 'today 3-m',
			)
		);
		++$body['info']['searches'];
		if ( is_wp_error( $data ) ) {
			$errs[] = $data->get_error_message();
			if ( ! $body['rising'] ) {
				break;
			}
			continue;
		}
		if ( ! $dry ) {
			insightweb_si_trends_mark_done( 'trends_related', array( $t ) );
		}
		$rows                     = insightweb_si_serpapi_related_rows( $data, $t, (array) ( $lists['exclude'] ?? array() ) );
		$body['rising']           = array_merge( $body['rising'], $rows['rising'] );
		$body['dropped']          = array_merge( $body['dropped'], $rows['dropped'] );
		$body['info']['excluded'] += count( $rows['dropped'] );
	}
	if ( $errs ) {
		$body['error'] = $errs[0];
	}
	return insightweb_si_rising_receive( $body );
}

/**
 * The rising rows of one related-queries answer. No network: tests call it directly.
 *
 * @param array    $data    SerpApi answer.
 * @param string   $for     The keyword asked.
 * @param string[] $exclude Exclude words.
 * @return array{rising: array, dropped: array}
 */
function insightweb_si_serpapi_related_rows( array $data, string $for, array $exclude ): array {
	$out = array(
		'rising'  => array(),
		'dropped' => array(),
	);
	$d   = wp_date( 'Y-m-d' );
	foreach ( (array) ( $data['related_queries']['rising'] ?? array() ) as $r ) {
		$q = trim( (string) ( $r['query'] ?? '' ) );
		if ( '' === $q ) {
			continue;
		}
		if ( '' !== insightweb_si_trends_excluded( insightweb_si_norm( $q ), $exclude ) ) {
			$out['dropped'][] = array(
				'term'   => $q,
				'filter' => 'exclude',
			);
			continue;
		}
		$fig      = (string) ( $r['value'] ?? '' );
		$breakout = false !== stripos( $fig, 'breakout' );
		$pct      = isset( $r['extracted_value'] ) && is_numeric( $r['extracted_value'] ) ? (float) $r['extracted_value'] : null;
		$out['rising'][] = array(
			'term'   => $q,
			'd'      => $d,
			'growth' => $breakout || null === $pct ? null : round( 1 + $pct / 100, 2 ),
			/* translators: 1: figure such as +250% or Breakout, 2: the keyword asked. */
			'note'   => sprintf( __( 'Trends: rising related search, %1$s, for "%2$s" (SerpApi)', 'insightweb' ), '' !== $fig ? $fig : '?', $for ),
		);
	}
	return $out;
}

/**
 * Settings → Connections "Test" for SerpApi: the account call, which uses no searches.
 *
 * @param string $value Key.
 * @return true|WP_Error
 */
function insightweb_key_test_serpapi( string $value ) {
	$res = wp_safe_remote_get( add_query_arg( 'api_key', rawurlencode( $value ), 'https://serpapi.com/account.json' ), array( 'timeout' => 20 ) );
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'insightweb_key_test', insightweb_key_scrub( $res->get_error_message(), $value ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	if ( 200 === $code && is_array( $data ) && empty( $data['error'] ) ) {
		$left = isset( $data['total_searches_left'] ) ? (int) $data['total_searches_left'] : null;
		return null !== $left && $left <= 0 ? new WP_Error( 'insightweb_key_test', __( 'The key works, but no searches are left this month.', 'insightweb' ) ) : true;
	}
	$why = is_array( $data ) && ! empty( $data['error'] ) ? (string) $data['error'] : __( 'unexpected answer', 'insightweb' );
	/* translators: 1: HTTP status, 2: reason. */
	return new WP_Error( 'insightweb_key_test', sprintf( __( 'SerpApi answered %1$d: %2$s', 'insightweb' ), $code, insightweb_key_scrub( $why, $value ) ) );
}

/**
 * Connections "Check" for the RSS feed: one fetch, nothing stored.
 *
 * @return true|WP_Error
 */
function insightweb_si_trends_rss_check() {
	$xml   = insightweb_si_trends_rss_fetch();
	$items = is_wp_error( $xml ) ? $xml : insightweb_si_trends_rss_parse( $xml );
	return is_wp_error( $items ) ? $items : true;
}
