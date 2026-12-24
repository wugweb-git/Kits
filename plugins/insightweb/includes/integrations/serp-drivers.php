<?php
/**
 * Drivers for the ranking services an owner adds on Settings → Connections (30 Nov 2026): OpenSERP, Scrapingdog, OpenRush,
 * Cloro, Treg (DataForSEO through the Treg gateway) and OpenSEO (its read-only embed link). Each reads where the site ranks
 * on Google for its P1 and P2 keywords and stores the positions beside the other sources (obs source per kind, below).
 *
 * Every account is on a free tier, so each driver has a monthly call budget well inside the free credits, spread over a
 * weekly run (Monday 05:40), and the keywords rotate so each run asks for different ones. A "no credits" answer (402, or
 * Cloro's 403 INSUFFICIENT_CREDITS) pauses the driver until its credits come back (the next month for a refilling plan,
 * else until a check shows credits again); a "too many requests" answer (429) ends that run only. Credits are read from
 * each service's free balance call (OpenSERP /v1/me, Scrapingdog /account, OpenRush /v1/me/credits, Cloro /v1/credits);
 * Treg has none, so its spend is added up from the X-Treg-Cost-Micro header of each call.
 *
 * The Connections row shows short coloured labels: how often it runs (grey), credits left (green, amber at 20% or less,
 * red when used up), when they reset (blue), and a red label when the key was refused.
 *
 * Docs read (30 Nov 2026): openserp.org/docs/cloud-endpoints, scrapingdog.com/documentation/google-search-api and
 * /account-api, openrush.com/docs/api-reference/tools, cloro.dev/docs/api-reference/endpoint/monitor-google and
 * /get-credits, treg.to/llms.txt, github.com/every-app/open-seo (src/server/features/embeds). Field names that the docs
 * do not show (OpenRush positions) are read under the usual names.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_DRV_CRON  = 'insightweb_drivers_weekly';
const INSIGHTWEB_DRV_STATE = 'insightweb_driver_state';
const INSIGHTWEB_DRV_BUDGET = 40; // seconds a run keeps starting calls (a call can take 45 s; hosts end a request at 30 to 60 s: 14 Dec 2026, "stopped before it finished")

/**
 * The drivers: kind => spec. budget = calls a month; per_call = credits one call costs; refill = the free credits come
 * back each month; quota = the free credits (null when the service does not say).
 *
 * @return array<string, array>
 */
function insightweb_drv_specs(): array {
	return array(
		'openserp'    => array(
			'label'    => __( 'OpenSERP', 'insightweb' ),
			'src'      => 'ext_openserp',
			'budget'   => 8, // 60 free credits, once: 1 credit a 10-result search, so about seven months
			'per_call' => 1,
			'quota'    => 60,
			'refill'   => false,
			'batch'    => false,
			'note'     => __( 'Reads your Google position (top 10) for P1 and P2 keywords, 8 searches a month (free: 60 credits, once).', 'insightweb' ),
		),
		'scrapingdog' => array(
			'label'    => __( 'Scrapingdog', 'insightweb' ),
			'src'      => 'ext_scrapingdog',
			'budget'   => 15, // 5 credits a Google search; the free plan gives 100 to 200 a month
			'per_call' => 5,
			'quota'    => null,
			'refill'   => true,
			'batch'    => false,
			'note'     => __( 'Reads your Google position (top 10) for P1 and P2 keywords, 15 searches a month (5 credits each).', 'insightweb' ),
		),
		'openrush'    => array(
			'label'    => __( 'OpenRush', 'insightweb' ),
			'src'      => 'ext_openrush',
			'budget'   => 1, // one visibility check covers up to 100 keywords for 14 credits
			'per_call' => 14,
			'quota'    => null,
			'refill'   => false,
			'batch'    => true,
			'note'     => __( 'Reads your Google positions for up to 40 P1 and P2 keywords in one check a month (14 credits).', 'insightweb' ),
		),
		'cloro'       => array(
			'label'    => __( 'Cloro', 'insightweb' ),
			'src'      => 'ext_cloro',
			'budget'   => 40, // about 5 credits a search; the free plan gives 500 a month
			'per_call' => 5,
			'quota'    => 500,
			'refill'   => true,
			'batch'    => false,
			'note'     => __( 'Reads your Google position (first page) for P1 and P2 keywords, 40 searches a month (free: 500 credits a month).', 'insightweb' ),
		),
		'treg'        => array(
			'label'    => __( 'Treg', 'insightweb' ),
			'src'      => 'ext_treg',
			'budget'   => 10, // a search costs $0.00015 to $0.0006 by source; the free credit is $1, once
			'per_call' => 0,
			'quota'    => 1000000, // micro-dollars
			'refill'   => false,
			'batch'    => false,
			'note'     => __( 'Reads your Google position (top 10) through Litescrape, Crawl4AI or DataForSEO, cheapest first, 10 searches a month (free: $1 credit, once).', 'insightweb' ),
		),
		'openseo'     => array(
			'label'    => __( 'OpenSEO', 'insightweb' ),
			'src'      => defined( 'INSIGHTWEB_SI_OPENSEO_POS' ) ? INSIGHTWEB_SI_OPENSEO_POS : 'openseo_serp',
			'budget'   => 4, // the embed link is free (rate limited): one read a week
			'per_call' => 0,
			'quota'    => null,
			'refill'   => false,
			'batch'    => true,
			'note'     => __( 'Reads the positions of your OpenSEO rank trackers from its embed link, once a week (free). On the free plan OpenSEO does not run rank checks, so positions may be empty.', 'insightweb' ),
		),
	);
}

/* ---------- The kinds ---------- */

add_filter(
	'insightweb_integration_kinds',
	function ( $list ) {
		foreach ( insightweb_drv_specs() as $kind => $s ) {
			$list[ $kind ] = array_merge(
				(array) ( $list[ $kind ] ?? array() ),
				array(
					'label'    => $s['label'],
					'provides' => 'openseo' === $kind ? array( 'keywords', 'positions' ) : array( 'positions' ),
					'driver'   => static fn( array $data ) => insightweb_drv_fetch( $kind, $data ),
					'src'      => $s['src'],
					'note'     => $s['note'],
					'test'     => static fn( string $value, $ctx = '' ) => insightweb_drv_test( $kind, $value, insightweb_drv_entry_key( $ctx ) ),
				)
			);
		}
		return $list;
	}
);

/* ---------- Small helpers ---------- */

/** The site's own domain (no www.): Site Kit's Search Console property, else the site address. Filter insightweb_drv_domain. */
function insightweb_drv_domain(): string {
	$set = strtolower( trim( (string) get_option( 'insightweb_drv_domain', '' ) ) ); // a test copy checks the live site's domain
	if ( '' !== $set ) {
		return (string) apply_filters( 'insightweb_drv_domain', (string) preg_replace( '/^www\./', '', $set ) );
	}
	$p    =(string) ( ( (array) get_option( 'googlesitekit_search-console_settings', array() ) )['propertyID'] ?? '' );
	$host = 0 === strpos( $p, 'sc-domain:' ) ? substr( $p, 10 ) : (string) wp_parse_url( '' !== $p ? $p : home_url( '/' ), PHP_URL_HOST );
	$host = (string) preg_replace( '/^www\./', '', strtolower( $host ) );
	return (string) apply_filters( 'insightweb_drv_domain', $host );
}

/**
 * Whether a result address is on the site's domain (or a subdomain of it). Pure.
 *
 * @param string $url    Result address or bare host.
 * @param string $domain Site domain.
 */
function insightweb_drv_is_own( string $url, string $domain ): bool {
	$host = strtolower( (string) ( false !== strpos( $url, '//' ) ? wp_parse_url( $url, PHP_URL_HOST ) : preg_replace( '#/.*$#', '', $url ) ) );
	$host = (string) preg_replace( '/^www\./', '', $host );
	return '' !== $domain && '' !== $host && ( $host === $domain || substr( $host, -strlen( '.' . $domain ) ) === '.' . $domain );
}

/**
 * The Google market the rank checks search: the Rising market, with the country from the option insightweb_drv_country
 * when set (the site's locale can say US while its readers are elsewhere). The Rising and Trends market is not changed.
 */
function insightweb_drv_market(): array {
	$m  = insightweb_si_rising_market();
	$cc = strtoupper( trim( (string) get_option( 'insightweb_drv_country', '' ) ) );
	if ( 2 === strlen( $cc ) && ctype_alpha( $cc ) ) {
		$m['country'] = $cc;
	}
	return $m;
}

/** The English name of a country code, for services that want a name (DataForSEO, OpenRush). The list is in rest/country.php. */
function insightweb_drv_country_name( string $cc ): string {
	return function_exists( 'insightweb_country_name_iso2' ) ? insightweb_country_name_iso2( $cc ) : 'United States';
}

/**
 * The first result on the site's domain in a list of [position, url] pairs, as a driver row. Pure.
 *
 * @param string $keyword Keyword asked.
 * @param array  $pairs   list of array{0: int|float, 1: string}.
 * @param string $domain  Site domain.
 * @return array|null keyword, position, page.
 */
function insightweb_drv_pick( string $keyword, array $pairs, string $domain ): ?array {
	$best = null;
	foreach ( $pairs as $p ) {
		$pos = is_numeric( $p[0] ?? null ) ? (float) $p[0] : 0;
		$url = (string) ( $p[1] ?? '' );
		if ( $pos > 0 && insightweb_drv_is_own( $url, $domain ) && ( null === $best || $pos < $best['position'] ) ) {
			$path = (string) wp_parse_url( $url, PHP_URL_PATH );
			$best = array(
				'keyword'  => $keyword,
				'position' => $pos,
				'page'     => '' !== $path ? $path : '/',
			);
		}
	}
	return $best;
}

/* ---------- Answer readers (pure: tests call them) ---------- */

/** OpenSERP /v1/google/search: results[] {rank|position.absolute, url}. */
function insightweb_drv_read_openserp( array $j, string $kw, string $domain ): ?array {
	return insightweb_drv_pick( $kw, insightweb_drv_pairs( 'openserp', $j ), $domain );
}

/** True when the answer says only part of the results page came back (OpenSERP meta.partial). Pure. */
function insightweb_drv_partial( string $kind, array $j ): bool {
	return 'openserp' === $kind && ! empty( $j['meta']['partial'] ) && count( (array) ( $j['results'] ?? array() ) ) < 10;
}

/** Scrapingdog /google: organic_results[] {rank, link}. */
function insightweb_drv_read_scrapingdog( array $j, string $kw, string $domain ): ?array {
	return insightweb_drv_pick( $kw, insightweb_drv_pairs( 'scrapingdog', $j ), $domain );
}

/** Cloro /v1/monitor/google: result.organicResults[] {position, link}. */
function insightweb_drv_read_cloro( array $j, string $kw, string $domain ): ?array {
	return insightweb_drv_pick( $kw, insightweb_drv_pairs( 'cloro', $j ), $domain );
}

/**
 * Treg answers, by source: Litescrape organic_results[] {position, link}; Crawl4AI results[] {position, url};
 * DataForSEO tasks[0].result[0].items[] {type organic, rank_group, url}.
 */
function insightweb_drv_read_treg( array $j, string $kw, string $domain ): ?array {
	return insightweb_drv_pick( $kw, insightweb_drv_pairs( 'treg', $j ), $domain );
}

/**
 * OpenRush inspect_search_visibility: data.positions[] (keyword, position or rank, url). The docs do not show the fields,
 * so the usual names are read; a map keyword => position also works.
 *
 * @return array[] rows.
 */
function insightweb_drv_read_openrush( array $j ): array {
	$out = array();
	foreach ( (array) ( $j['data']['positions'] ?? array() ) as $k => $r ) {
		if ( is_numeric( $r ) ) {
			$r = array( 'keyword' => (string) $k, 'position' => $r );
		}
		if ( ! is_array( $r ) ) {
			continue;
		}
		$kw  = trim( (string) ( $r['keyword'] ?? ( $r['query'] ?? ( is_string( $k ) ? $k : '' ) ) ) );
		$pos = $r['position'] ?? ( $r['rank'] ?? ( $r['rank_absolute'] ?? null ) );
		if ( '' === $kw || ! is_numeric( $pos ) || (float) $pos <= 0 ) {
			continue;
		}
		$url   = (string) ( $r['url'] ?? ( $r['ranking_url'] ?? '' ) );
		$path  = '' !== $url ? (string) wp_parse_url( $url, PHP_URL_PATH ) : '';
		$out[] = array(
			'keyword'  => $kw,
			'position' => (float) $pos,
			'page'     => $path,
		);
	}
	return $out;
}

/** OpenSEO embed get_rank_tracker (one tracker): data.results.rows[] {keyword, desktop|mobile {position, rankingUrl, checkedAt}}. */
function insightweb_drv_read_openseo( array $j ): array {
	$out = array();
	foreach ( (array) ( $j['data']['results']['rows'] ?? array() ) as $r ) {
		$kw = trim( (string) ( $r['keyword'] ?? '' ) );
		$at = is_array( $r['desktop'] ?? null ) && is_numeric( $r['desktop']['position'] ?? null ) ? $r['desktop'] : ( is_array( $r['mobile'] ?? null ) ? $r['mobile'] : array() );
		if ( '' === $kw || ! is_numeric( $at['position'] ?? null ) ) {
			continue;
		}
		$url   = (string) ( $at['rankingUrl'] ?? '' );
		$out[] = array(
			'keyword'  => $kw,
			'position' => (float) $at['position'],
			'page'     => '' !== $url ? (string) wp_parse_url( $url, PHP_URL_PATH ) : '',
			'date'     => (string) ( $at['checkedAt'] ?? '' ),
		);
	}
	return $out;
}

/* ---------- HTTP ---------- */

/**
 * One call. Returns [code, decoded body, headers] or WP_Error (network).
 *
 * @param string     $method GET or POST.
 * @param string     $url    Address.
 * @param array      $headers Headers.
 * @param array|null $body    JSON body for POST.
 * @param string     $secret  Scrubbed from any message.
 */
function insightweb_drv_http( string $method, string $url, array $headers, ?array $body, string $secret ) {
	$args = array(
		'timeout'             => false !== strpos( $url, 'cloro.dev/v1/monitor' ) || false !== strpos( $url, 'treg.to/call' ) ? 100 : 45, // a live Google check can take a minute
		'redirection'         => 2,
		'headers'             => array_merge( array( 'Accept' => 'application/json' ), $headers ),
		'limit_response_size' => 2097152,
	);
	if ( 'POST' === $method ) {
		$args['headers']['Content-Type'] = 'application/json';
		$args['body']                    = wp_json_encode( null === $body ? array() : $body );
		$res                             = wp_safe_remote_post( $url, $args );
	} else {
		$res = wp_safe_remote_get( $url, $args );
	}
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'insightweb_drv', insightweb_key_scrub( $res->get_error_message(), $secret ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	return array( $code, is_array( $data ) ? $data : array(), wp_remote_retrieve_headers( $res ) );
}

/**
 * What a failed answer means: '' (fine), 'quota' (no credits left), 'rate' (too many requests or the service is busy), 'key' (refused), 'error'. Pure.
 *
 * @param int   $code HTTP status.
 * @param array $data Decoded body.
 */
function insightweb_drv_problem( int $code, array $data ): string {
	if ( $code >= 200 && $code < 300 ) {
		return '';
	}
	$flat = strtolower( (string) wp_json_encode( $data ) );
	if ( 402 === $code || false !== strpos( $flat, 'insufficient_credits' ) || false !== strpos( $flat, 'insufficient credits' ) || false !== strpos( $flat, 'out of credits' ) ) {
		return 'quota';
	}
	if ( 429 === $code || 503 === $code || false !== strpos( $flat, 'capacity_unavailable' ) ) { // busy for now; tried again next run
		return 'rate';
	}
	if ( 401 === $code || 403 === $code ) {
		return 'key';
	}
	return 'error';
}

/** The service's own words from an error body, short. Pure. */
function insightweb_drv_message( int $code, array $data ): string {
	$m = $data['error']['message'] ?? ( $data['detail']['message'] ?? $data['message'] ?? ( is_string( $data['error'] ?? null ) ? $data['error'] : ( is_string( $data['detail'] ?? null ) ? $data['detail'] : '' ) ) );
	/* translators: 1: HTTP status, 2: the service's message. */
	return trim( sprintf( __( 'Answered %1$d. %2$s', 'insightweb' ), $code, mb_substr( wp_strip_all_tags( (string) $m ), 0, 140 ) ) );
}

/* ---------- Credits (free calls) ---------- */

/**
 * The credits left, read from the service's free balance call: array{left: ?float, total: ?float, resets: int} or WP_Error.
 * Treg and OpenSEO have no such call: left comes from the stored state (Treg) or stays unknown (OpenSEO).
 *
 * @param string $kind  Driver kind.
 * @param string $value Key, token or embed address.
 */
function insightweb_drv_credits( string $kind, string $value, string $key = '' ) {
	$st  = insightweb_drv_state( $kind, $key );
	$out = array(
		'left'   => null,
		'total'  => null,
		'resets' => 0,
	);
	if ( 'openserp' === $kind ) {
		$r = insightweb_drv_http( 'GET', 'https://api.openserp.org/v1/me', array( 'Authorization' => 'Bearer ' . $value ), null, $value );
		if ( ! is_wp_error( $r ) && 200 === $r[0] ) {
			$hdr          = $r[2]['x-credits-remaining'] ?? null;
			$val          = $r[1]['credits_remaining'] ?? ( $r[1]['data']['credits_remaining'] ?? $hdr );
			$out['left']  = is_numeric( $val ) ? (float) $val : null; // unknown is not zero
			$out['total'] = 60.0;
		}
	} elseif ( 'scrapingdog' === $kind ) {
		$r = insightweb_drv_http( 'GET', add_query_arg( 'api_key', rawurlencode( $value ), 'https://api.scrapingdog.com/account' ), array(), null, $value );
		if ( ! is_wp_error( $r ) && 200 === $r[0] && isset( $r[1]['requestLimit'] ) ) {
			$out['total'] = (float) $r[1]['requestLimit'];
			$out['left']  = max( 0.0, (float) $r[1]['requestLimit'] - (float) ( $r[1]['requestUsed'] ?? 0 ) );
			$v            = (string) ( $r[1]['validity'] ?? '' );
			$out['resets'] = is_numeric( $v ) ? 0 : (int) strtotime( $v );
		}
	} elseif ( 'openrush' === $kind ) {
		$r = insightweb_drv_http( 'GET', 'https://api.openrush.com/v1/me/credits', array( 'Authorization' => 'Bearer ' . $value ), null, $value );
		if ( ! is_wp_error( $r ) && 200 === $r[0] ) {
			$val         = $r[1]['balance'] ?? ( $r[1]['data']['balance'] ?? null );
			$out['left'] = is_numeric( $val ) ? (float) $val : null;
		}
	} elseif ( 'cloro' === $kind ) {
		$r = insightweb_drv_http( 'GET', 'https://api.cloro.dev/v1/credits', array( 'Authorization' => 'Bearer ' . $value ), null, $value );
		if ( ! is_wp_error( $r ) && 200 === $r[0] ) {
			$d             = isset( $r[1]['remaining'] ) ? $r[1] : (array) ( $r[1]['data'] ?? array() );
			$out['left']   = is_numeric( $d['remaining'] ?? null ) ? (float) $d['remaining'] : null; // unknown is not zero
			$out['total']  = isset( $d['perCycle'] ) ? (float) $d['perCycle'] : 500.0;
			$out['resets'] = ! empty( $d['cycleResetsAt'] ) ? (int) strtotime( (string) $d['cycleResetsAt'] ) : 0;
		}
	} elseif ( 'treg' === $kind ) {
		$out['total'] = 1000000.0;
		$out['left']  = max( 0.0, 1000000.0 - (float) ( $st['spent'] ?? 0 ) );
		return $out;
	} else {
		return $out;
	}
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	if ( 200 !== $r[0] ) {
		return new WP_Error( 'insightweb_drv_' . insightweb_drv_problem( $r[0], $r[1] ), insightweb_key_scrub( insightweb_drv_message( $r[0], $r[1] ), $value ) );
	}
	return $out;
}

/**
 * Settings → Connections and the row's Test: the free balance call (OpenSEO: the embed link's tracker list; Treg: a free catalog
 * read). Nothing that costs credits.
 *
 * @param string $kind  Driver kind.
 * @param string $value Key, token or embed address.
 * @return true|WP_Error
 */
function insightweb_drv_test( string $kind, string $value, string $key = '' ) {
	if ( '' === $value ) {
		return new WP_Error( 'insightweb_key_test', __( 'Nothing is saved to test.', 'insightweb' ) );
	}
	if ( 'openseo' === $kind ) {
		$r = insightweb_drv_openseo_call( $value, array(), 'tools/list' );
		return is_wp_error( $r ) ? new WP_Error( 'insightweb_key_test', $r->get_error_message() ) : true;
	}
	if ( 'treg' === $kind ) {
		$r = insightweb_drv_http( 'GET', 'https://treg.to/call/dataforseo/serp/google/locations/us', array( 'X-Treg-Token' => $value ), null, $value );
		if ( is_wp_error( $r ) ) {
			return new WP_Error( 'insightweb_key_test', $r->get_error_message() );
		}
		return in_array( $r[0], array( 401, 403 ), true ) ? new WP_Error( 'insightweb_key_test', insightweb_drv_message( $r[0], $r[1] ) ) : true;
	}
	$c = insightweb_drv_credits( $kind, $value, $key );
	if ( is_wp_error( $c ) ) {
		if ( 'insightweb_drv_key' === $c->get_error_code() ) {
			insightweb_drv_state_save( $kind, array( 'key_bad' => true ), $key ); // the row says "Key failed"
		}
		return new WP_Error( 'insightweb_key_test', $c->get_error_message() );
	}
	insightweb_drv_state_save( $kind, array_merge( array_filter( $c, fn( $v ) => null !== $v && 0 !== $v ), array( 'checked' => time(), 'key_bad' => false ) ), $key ); // an unknown balance keeps the last known one
	return true;
}

/* ---------- State and budget ---------- */

/** The stored state of one driver: month, used, left, total, resets, paused (quota|''), key_bad, offset, spent, checked, empty. */
function insightweb_drv_state( string $kind, string $key = '' ): array {
	$all = get_option( INSIGHTWEB_DRV_STATE, array() );
	$all = is_array( $all ) ? $all : array();
	$k   = '' !== $key ? $key : $kind;
	$st  = is_array( $all[ $k ] ?? null ) ? $all[ $k ] : array();
	if ( '' !== $key && $key !== $kind && ! isset( $all[ $key ] ) && is_array( $all[ $kind ] ?? null ) && insightweb_drv_entries_of( $kind ) <= 1 ) {
		$st = $all[ $kind ]; // carry-over: the one saved entry of this kind keeps the count it already has this month
	}
	$now = gmdate( 'Y-m' );
	if ( ( $st['month'] ?? '' ) !== $now ) { // a new month: the budget starts again; a refilling plan is no longer paused
		$st['month'] = $now;
		$st['used']  = 0;
		if ( ! empty( insightweb_drv_specs()[ $kind ]['refill'] ) ) {
			$st['paused'] = '';
		}
	}
	return $st;
}

/**
 * How many saved custom entries use this driver kind (1 when the list is not there, so a single entry is assumed). Pure.
 *
 * @param string $kind Driver kind.
 */
function insightweb_drv_entries_of( string $kind ): int {
	if ( ! function_exists( 'insightweb_custom_all' ) ) {
		return 1;
	}
	return count( array_filter( insightweb_custom_all(), static fn( $d ) => (string) ( $d['kind'] ?? '' ) === $kind ) );
}

/**
 * The driver state key for a saved entry: its connection id (custom-<slug>), or '' (the kind's own record) when there is none.
 *
 * @param array|string $ctx The entry's definition, or its slug.
 */
function insightweb_drv_entry_key( $ctx ): string {
	$slug = is_array( $ctx ) ? (string) ( $ctx['slug'] ?? '' ) : (string) $ctx;
	return '' !== $slug ? 'custom-' . $slug : '';
}

/** Merge values into a driver's stored state: the entry's own record when it has a key, else the kind's. */
function insightweb_drv_state_save( string $kind, array $set, string $key = '' ): void {
	$all       = get_option( INSIGHTWEB_DRV_STATE, array() );
	$all       = is_array( $all ) ? $all : array();
	$k         = '' !== $key ? $key : $kind;
	$all[ $k ] = array_merge( insightweb_drv_state( $kind, $key ), $set );
	update_option( INSIGHTWEB_DRV_STATE, $all, false );
}

/**
 * How many calls this run may make: a quarter of the month's budget (at least 1), never past what is left of it. Pure.
 *
 * @param int $budget Calls a month.
 * @param int $used   Calls made this month.
 */
function insightweb_drv_allow( int $budget, int $used ): int {
	return max( 0, min( (int) max( 1, ceil( $budget / 4 ) ), $budget - $used ) );
}

/**
 * The keywords for this run: the P1 and P2 list, rotated from the stored offset. Pure.
 *
 * @param string[] $terms  All terms.
 * @param int      $offset Where the last run stopped.
 * @param int      $n      How many.
 * @return array{0: string[], 1: int} [terms, next offset]
 */
function insightweb_drv_rotate( array $terms, int $offset, int $n ): array {
	$terms = array_values( $terms );
	$c     = count( $terms );
	if ( ! $c || $n <= 0 ) {
		return array( array(), $offset );
	}
	$n   = min( $n, $c );
	$out = array();
	for ( $i = 0; $i < $n; $i++ ) {
		$out[] = $terms[ ( $offset + $i ) % $c ];
	}
	return array( $out, ( $offset + $n ) % $c );
}

/**
 * The keywords to check, at most 40: P1 and P2 first (any role: tracked, focus keyphrase or searched), then the keywords
 * with the most impressions in the last 28 days.
 *
 * @return string[]
 */
function insightweb_drv_terms(): array {
	global $wpdb;
	$out = array();
	if ( function_exists( 'insightweb_si_ready' ) && insightweb_si_ready() ) {
		$k   = insightweb_si_table( 'keywords' );
		$eff = insightweb_si_eff_sql();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $eff is insightweb_si_eff_sql(), a fixed column expression.
		$out = (array) $wpdb->get_col( $wpdb->prepare( "SELECT label FROM %i WHERE entity = 0 AND roles > 0 AND label NOT LIKE %s ORDER BY ( {$eff} IN ('P1', 'P2') ) DESC, {$eff}, impr28 DESC, id LIMIT 40", $k, '%{%' ) );
		// phpcs:enable
	}
	$seen = array();
	foreach ( $out as $t ) {
		$t = trim( (string) $t );
		$n = function_exists( 'insightweb_si_norm' ) ? insightweb_si_norm( $t ) : strtolower( $t );
		if ( '' !== $n && ! isset( $seen[ $n ] ) && ! ( function_exists( 'insightweb_si_is_brand' ) && insightweb_si_is_brand( $t ) ) ) {
			$seen[ $n ] = $t;
		}
	}
	return (array) apply_filters( 'insightweb_drv_terms', array_values( $seen ) );
}

/**
 * The organic results of one answer as [position, address] pairs, read by the service's shape. Pure.
 *
 * @param string $kind Driver kind (openserp, scrapingdog, cloro or treg).
 * @param array  $j    Decoded answer.
 * @return array<int, array{0: mixed, 1: string}>
 */
function insightweb_drv_pairs( string $kind, array $j ): array {
	$pairs = array();
	if ( 'openserp' === $kind ) {
		foreach ( (array) ( $j['results'] ?? array() ) as $r ) {
			$pairs[] = array( $r['position']['absolute'] ?? ( $r['rank'] ?? 0 ), (string) ( $r['url'] ?? ( $r['domain'] ?? '' ) ) );
		}
	} elseif ( 'scrapingdog' === $kind ) {
		foreach ( (array) ( $j['organic_results'] ?? array() ) as $i => $r ) {
			$pairs[] = array( $r['rank'] ?? ( $i + 1 ), (string) ( $r['link'] ?? '' ) );
		}
	} elseif ( 'cloro' === $kind ) {
		foreach ( (array) ( $j['result']['organicResults'] ?? array() ) as $r ) {
			$pairs[] = array( $r['position'] ?? 0, (string) ( $r['link'] ?? '' ) );
		}
	} elseif ( 'treg' === $kind ) {
		foreach ( (array) ( $j['organic_results'] ?? array() ) as $r ) {
			$pairs[] = array( $r['position'] ?? 0, (string) ( $r['link'] ?? '' ) );
		}
		foreach ( (array) ( isset( $j['results'][0]['url'] ) ? $j['results'] : array() ) as $r ) {
			$pairs[] = array( $r['position'] ?? 0, (string) ( $r['url'] ?? '' ) );
		}
		foreach ( (array) ( $j['tasks'][0]['result'][0]['items'] ?? array() ) as $r ) {
			if ( 'organic' === ( $r['type'] ?? '' ) ) {
				$pairs[] = array( $r['rank_group'] ?? ( $r['rank_absolute'] ?? 0 ), (string) ( $r['url'] ?? ( $r['domain'] ?? '' ) ) );
			}
		}
	}
	return $pairs;
}

/**
 * What the last driver run counted: asked, answered, organic, found, budget_left, credits_left, credits_unit, reason, unit.
 * The run log keeps it (insightweb_drv_run_one_unguarded); the card says it in words (insightweb_drv_run_words).
 *
 * @param array|null $set Counts to keep for this run; null reads them.
 * @return array
 */
function insightweb_drv_report( ?array $set = null ): array {
	static $last = array();
	if ( null !== $set ) {
		$last = $set;
	}
	return $last;
}

/**
 * Keep this run's counts, with the budget and the credits as they stand now.
 *
 * @param string $kind Driver kind.
 * @param array  $set  The counts of the run.
 */
function insightweb_drv_note( string $kind, array $set, string $key = '' ): void {
	$spec = insightweb_drv_specs()[ $kind ] ?? array( 'budget' => 0 );
	$st   = insightweb_drv_state( $kind, $key );
	$left = isset( $st['left'] ) && is_numeric( $st['left'] ) ? (float) $st['left'] : null;
	if ( null !== $left && 'treg' === $kind ) {
		$left = $left / 1000000; // micro-dollars
	}
	insightweb_drv_report(
		array_merge(
			$set,
			array(
				'budget_left'  => max( 0, (int) $spec['budget'] - (int) ( $st['used'] ?? 0 ) ),
				'credits_left' => $left,
				'credits_unit' => 'treg' === $kind ? 'dollars' : 'credits',
			)
		)
	);
}

/**
 * The run line in words, from a run's counts. '' when the counts are missing (a run logged before they were kept). Pure.
 *
 * @param array $i The counts of a run (insightweb_drv_report()).
 */
function insightweb_drv_run_words( array $i ): string {
	if ( ! isset( $i['asked'] ) ) {
		return '';
	}
	$unit     = (string) ( $i['unit'] ?? 'keyword' );
	$asked    = (int) $i['asked'];
	$found    = (int) ( $i['found'] ?? 0 );
	$answered = (int) ( $i['answered'] ?? 0 );
	$reason   = (string) ( $i['reason'] ?? '' );
	$parts    = array();
	if ( 0 === $asked ) {
		if ( 'budget' === $reason ) {
			$parts[] = __( 'Nothing asked: month budget used', 'insightweb' );
		} elseif ( 'no keywords' === $reason ) {
			$parts[] = __( 'Nothing asked: no keywords', 'insightweb' );
		} elseif ( 'no trackers' === $reason ) {
			$parts[] = __( 'Nothing asked: no trackers', 'insightweb' );
		} else {
			$parts[] = __( 'Nothing asked this run', 'insightweb' );
		}
	} elseif ( 'tracker' === $unit ) {
		/* translators: %d: trackers read. */
		$parts[] = sprintf( _n( 'Read %d tracker', 'Read %d trackers', $asked, 'insightweb' ), $asked );
		if ( $found > 0 ) {
			/* translators: %d: keyword positions found in the trackers. */
			$parts[] = sprintf( _n( '%d keyword position found', '%d keyword positions found', $found, 'insightweb' ), $found );
		} else {
			$parts[] = __( 'no keyword positions in them', 'insightweb' );
		}
	} else {
		$batch   = 'batch' === $unit;
		/* translators: %d: keywords asked. */
		$parts[] = $batch ? sprintf( _n( 'Asked %d keyword in one check', 'Asked %d keywords in one check', $asked, 'insightweb' ), $asked ) : sprintf( _n( 'Asked %d keyword', 'Asked %d keywords', $asked, 'insightweb' ), $asked );
		if ( $found > 0 ) {
			$parts[] = $batch
				/* translators: %d: keywords the site was in. */
				? sprintf( __( 'the site was in %d of them', 'insightweb' ), $found )
				/* translators: 1: answers the site was in, 2: answers received. */
				: sprintf( __( 'the site was in %1$d of the %2$d answers', 'insightweb' ), $found, $answered );
		} else {
			$parts[] = $batch ? __( 'the site was in none of them', 'insightweb' ) : __( 'the site was in none of the answers', 'insightweb' );
		}
	}
	if ( 'time' === $reason && $asked > 0 ) {
		$parts[] = __( 'stopped at the time limit; the rest is asked next run', 'insightweb' );
	}
	if ( isset( $i['credits_left'] ) && is_numeric( $i['credits_left'] ) ) {
		$parts[] = 'dollars' === ( $i['credits_unit'] ?? '' )
			/* translators: %s: amount in dollars left. */
			? sprintf( __( '$%s left', 'insightweb' ), number_format_i18n( (float) $i['credits_left'], 2 ) )
			/* translators: %s: credits left. */
			: sprintf( __( '%s credits left', 'insightweb' ), number_format_i18n( (float) $i['credits_left'] ) );
	}
	return implode( '; ', $parts ) . '.';
}

/* ---------- The fetch ---------- */

/**
 * One keyword search on a per-keyword service: [code, body, headers] or WP_Error.
 *
 * @param string $kind  Driver kind.
 * @param string $kw    Keyword.
 * @param string $value Key.
 * @param array  $m     insightweb_si_rising_market().
 */
function insightweb_drv_search( string $kind, string $kw, string $value, array $m ) {
	$cc   = strtoupper( (string) $m['country'] );
	$lang = strtolower( (string) $m['language'] );
	switch ( $kind ) {
		case 'openserp':
			$url = add_query_arg(
				array(
					'text'     => rawurlencode( $kw ),
					'limit'    => 10,
					'lang'     => rawurlencode( $lang ),
					'region'   => rawurlencode( $cc ),
					'features' => 'false',
				),
				'https://api.openserp.org/v1/google/search'
			);
			return insightweb_drv_http( 'GET', $url, array( 'Authorization' => 'Bearer ' . $value ), null, $value );
		case 'scrapingdog':
			$url = add_query_arg(
				array(
					'api_key'  => rawurlencode( $value ),
					'query'    => rawurlencode( $kw ),
					'country'  => rawurlencode( strtolower( $cc ) ),
					'language' => rawurlencode( $lang ),
					'page'     => 0,
				),
				'https://api.scrapingdog.com/google'
			);
			return insightweb_drv_http( 'GET', $url, array(), null, $value );
		case 'cloro':
			return insightweb_drv_http(
				'POST',
				'https://api.cloro.dev/v1/monitor/google',
				array( 'Authorization' => 'Bearer ' . $value ),
				array(
					'query'   => $kw,
					'country' => $cc,
					'hl'      => $lang,
					'pages'   => 1,
				),
				$value
			);
		case 'treg':
			return insightweb_drv_treg_search( $kw, $value, $cc, $lang );
	}
	return new WP_Error( 'insightweb_drv', __( 'Unknown service.', 'insightweb' ) );
}

/**
 * One Google search through Treg, cheapest source first: Litescrape ($0.00015), Crawl4AI ($0.00038), then DataForSEO.
 * A source that is busy or down (5xx, or no answer) is skipped for the next; a failed call is not charged.
 *
 * @return array|WP_Error [code, decoded, headers] from the source that answered, or the last failure.
 */
function insightweb_drv_treg_search( string $kw, string $value, string $cc, string $lang ) {
	$cc     = strtolower( $cc );
	$routes = array(
		array( 'GET', add_query_arg( array( 'q' => rawurlencode( $kw ), 'gl' => rawurlencode( $cc ), 'hl' => rawurlencode( $lang ), 'fast_mode' => 'true' ), 'https://treg.to/call/litescrape.google.serp.organic' ), null ),
		array( 'GET', add_query_arg( array( 'q' => rawurlencode( $kw ), 'country' => rawurlencode( $cc ), 'language' => rawurlencode( $lang ), 'num' => 10 ), 'https://treg.to/call/crawl4ai.google.serp.organic' ), null ),
		array(
			'POST',
			'https://treg.to/call/dataforseo/serp/google/organic/live/advanced',
			array(
				array(
					'keyword'       => $kw,
					'location_name' => insightweb_drv_country_name( $cc ),
					'language_code' => $lang,
					'depth'         => 10,
				),
			),
		),
	);
	$r = new WP_Error( 'insightweb_drv', __( 'Treg did not answer.', 'insightweb' ) );
	foreach ( (array) apply_filters( 'insightweb_drv_treg_routes', $routes ) as $route ) {
		$r = insightweb_drv_http( $route[0], $route[1], array( 'X-Treg-Token' => $value ), $route[2], $value );
		if ( ! is_wp_error( $r ) && $r[0] < 500 ) {
			return $r;
		}
	}
	return $r;
}

/**
 * OpenSEO embed data call: POST <embed>/data. With no tracker id the answer lists the trackers.
 *
 * @param string $embed https://app.openseo.so/e/<token>.
 * @param array  $args  Tool arguments.
 * @return array|WP_Error Decoded answer.
 */
function insightweb_drv_openseo_call( string $cred, array $args, string $method = 'tools/call', string $tool = 'get_rank_tracker' ) {
	$cred = trim( $cred );
	// API key mode (https://openseo.so/docs/mcp#connect-with-an-api-key): Bearer token on https://app.openseo.so/mcp.
	if ( 0 === strpos( $cred, 'oseo_' ) || ( '' !== $cred && 0 !== strpos( $cred, 'https://' ) ) ) {
		$payload = 'tools/list' === $method
			? array(
				'jsonrpc' => '2.0',
				'id'      => 1,
				'method'  => 'tools/list',
				'params'  => (object) array(),
			)
			: array(
				'jsonrpc' => '2.0',
				'id'      => 1,
				'method'  => 'tools/call',
				'params'  => array(
					'name'      => $tool,
					'arguments' => (object) $args,
				),
			);
		$r = insightweb_drv_http(
			'POST',
			'https://app.openseo.so/mcp',
			array(
				'Authorization' => 'Bearer ' . $cred,
				'Accept'        => 'application/json, text/event-stream',
			),
			$payload,
			$cred
		);
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		if ( 200 !== $r[0] ) {
			return new WP_Error( 'insightweb_drv_' . insightweb_drv_problem( $r[0], $r[1] ), in_array( $r[0], array( 401, 403 ), true ) ? __( 'OpenSEO rejected the API key. Create a new key under OpenSEO → Settings → API keys and save it here.', 'insightweb' ) : insightweb_drv_message( $r[0], $r[1] ) );
		}
		$body = is_array( $r[1] ) ? $r[1] : array();
		if ( isset( $body['error']['message'] ) ) {
			return new WP_Error( 'insightweb_drv', (string) $body['error']['message'] );
		}
		if ( 'tools/list' === $method ) {
			return is_array( $body['result'] ?? null ) ? $body['result'] : $body;
		}
		$res = is_array( $body['result'] ?? null ) ? $body['result'] : $body;
		if ( isset( $res['structuredContent'] ) && is_array( $res['structuredContent'] ) ) {
			return $res['structuredContent'];
		}
		if ( isset( $res['content'][0]['text'] ) && is_string( $res['content'][0]['text'] ) ) {
			$decoded = json_decode( $res['content'][0]['text'], true );
			if ( is_array( $decoded ) ) {
				return $decoded;
			}
		}
		return $res;
	}
	// Legacy embed URL mode.
	$embed = untrailingslashit( preg_replace( '#/(rankings|search-console)$#', '', $cred ) );
	if ( ! preg_match( '#^https://[a-z0-9.-]*openseo\.so/e/[A-Za-z0-9_-]+$#i', $embed ) ) {
		return new WP_Error( 'insightweb_drv', __( 'Save an OpenSEO API key (oseo_…) from OpenSEO → Settings → API keys, or an embed link (https://app.openseo.so/e/…).', 'insightweb' ) );
	}
	$r = insightweb_drv_http(
		'POST',
		$embed . '/data',
		array(),
		array(
			'tool'      => 'get_rank_tracker',
			'arguments' => (object) $args,
		),
		$embed
	);
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	if ( 200 !== $r[0] ) {
		if ( 400 === $r[0] ) {
			return new WP_Error( 'insightweb_drv', __( 'OpenSEO embed link rejected the request (400). Use an OpenSEO API key (oseo_…) from Settings → API keys instead (https://openseo.so/docs/mcp#connect-with-an-api-key).', 'insightweb' ) );
		}
		return new WP_Error( 'insightweb_drv_' . insightweb_drv_problem( $r[0], $r[1] ), 404 === $r[0] ? __( 'OpenSEO says the embed link no longer exists. Make a new one in OpenSEO and save it here.', 'insightweb' ) : insightweb_drv_message( $r[0], $r[1] ) );
	}
	return $r[1];
}

/**
 * The driver: read positions within the budget, keep the state, return rows for insightweb_integration_ingest().
 *
 * @param string $kind Driver kind.
 * @param array  $data What insightweb_custom_integration_data returned.
 * @return array|WP_Error Rows.
 */
function insightweb_drv_fetch( string $kind, array $data ) {
	$key = (string) ( $data['id'] ?? '' ); // one budget per saved entry
	$spec  = insightweb_drv_specs()[ $kind ] ?? null;
	$value = trim( (string) ( $data['value'] ?? '' ) );
	if ( ! $spec || '' === $value ) {
		return new WP_Error( 'insightweb_drv', __( 'No key is saved for this integration.', 'insightweb' ) );
	}
	$st = insightweb_drv_state( $kind, $key );
	if ( 'quota' === ( $st['paused'] ?? '' ) ) {
		$c = insightweb_drv_credits( $kind, $value, $key ); // free: has the balance come back?
		if ( is_wp_error( $c ) || null === $c['left'] || $c['left'] < max( 1, (int) $spec['per_call'] ) ) {
			return new WP_Error( 'insightweb_drv_quota', __( 'Paused: the free credits are used up. It starts again when they come back.', 'insightweb' ) );
		}
		insightweb_drv_state_save( $kind, array_merge( $c, array( 'paused' => '' ) ), $key );
	}
	$allow = insightweb_drv_allow( (int) $spec['budget'], (int) ( $st['used'] ?? 0 ) );
	if ( $allow < 1 ) {
		insightweb_drv_note( $kind, array( 'asked' => 0, 'reason' => 'budget' ), $key );
		return array(); // this month's budget is spent; nothing to do
	}
	$domain = insightweb_drv_domain();
	$rows   = array();
	$used   = 0;
	$stop   = null;

	if ( 'openseo' === $kind ) {
		$list = insightweb_drv_openseo_call( $value, array() );
		if ( is_wp_error( $list ) ) {
			return $list;
		}
		$found = 0;
		$cfgs  = array_slice( (array) ( $list['data']['configs'] ?? array() ), 0, 3 );
		$read  = 0;
		foreach ( $cfgs as $cfg ) {
			$one = insightweb_drv_openseo_call( $value, array( 'trackerId' => (string) ( $cfg['id'] ?? '' ), 'offset' => 0, 'limit' => 100 ) );
			if ( is_wp_error( $one ) ) {
				$stop = $one;
				break;
			}
			++$read;
			$found += count( (array) ( $one['data']['results']['rows'] ?? array() ) );
			$rows   = array_merge( $rows, insightweb_drv_read_openseo( $one ) );
		}
		insightweb_drv_state_save( $kind, array( 'used' => (int) ( $st['used'] ?? 0 ) + 1, 'empty' => $found > 0 && ! $rows, 'last' => time() ), $key );
		insightweb_drv_note( $kind, array( 'unit' => 'tracker', 'asked' => $read, 'answered' => $read, 'found' => count( $rows ), 'reason' => ! $cfgs ? 'no trackers' : ( $rows ? '' : 'no positions' ) ), $key );
		return $stop && ! $rows ? $stop : $rows;
	}

	$terms = insightweb_drv_terms();
	if ( ! $terms ) {
		insightweb_drv_note( $kind, array( 'asked' => 0, 'reason' => 'no keywords' ), $key );
		return array(); // nothing to check yet: a reason in the run log, not a failure
	}
	$m = insightweb_drv_market();

	if ( 'openrush' === $kind ) {
		insightweb_drv_state_save( $kind, array( 'used' => (int) ( $st['used'] ?? 0 ) + 1 ), $key ); // counted before the call, so a run the host cuts off mid-call still counts it
		$r = insightweb_drv_http(
			'POST',
			'https://api.openrush.com/v1/tools/inspect_search_visibility',
			array( 'Authorization' => 'Bearer ' . $value ),
			array(
				'domain'   => $domain,
				'keywords' => array_slice( $terms, 0, 40 ),
				'location' => insightweb_drv_country_name( (string) $m['country'] ),
			),
			$value
		);
		$used = 1;
		$note = array( 'unit' => 'batch', 'asked' => count( array_slice( $terms, 0, 40 ) ), 'answered' => is_wp_error( $r ) || 200 !== $r[0] ? 0 : 1 );
		if ( is_wp_error( $r ) ) {
			$stop = $r;
		} elseif ( 200 !== $r[0] ) {
			$stop = new WP_Error( 'insightweb_drv_' . insightweb_drv_problem( $r[0], $r[1] ), insightweb_key_scrub( insightweb_drv_message( $r[0], $r[1] ), $value ) );
		} else {
			$rows = insightweb_drv_read_openrush( $r[1] );
		}
	} else {
		list( $batch, $next ) = insightweb_drv_rotate( $terms, (int) ( $st['offset'] ?? 0 ), $allow );
		$spent                = (float) ( $st['spent'] ?? 0 );
		$done                 = 0;
		$cut                  = false; // the time budget ended the run before every keyword was asked
		$t_run                = microtime( true );
		$seconds              = (float) apply_filters( 'insightweb_drv_run_budget', INSIGHTWEB_DRV_BUDGET, $kind ); // 0: no limit
		$over                 = static fn(): bool => $seconds > 0 && microtime( true ) - $t_run >= $seconds;
		$asked                = 0;
		$answered             = 0;
		$organic              = 0;
		// Saved before every call and after every answer: a run the host cuts off mid-loop has already recorded the calls
		// it paid for and the keywords it reached, so next week neither is paid for again.
		$mark = function () use ( $kind, $key, $st, $terms, &$used, &$done, &$spent ) {
			insightweb_drv_state_save(
				$kind,
				array(
					'used'   => (int) ( $st['used'] ?? 0 ) + $used,
					'offset' => ( (int) ( $st['offset'] ?? 0 ) + $done ) % max( 1, count( $terms ) ),
					'spent'  => $spent,
				),
				$key
			);
		};
		foreach ( $batch as $kw ) {
			if ( $over() ) { // no new call after the budget: what is left comes first next run (the offset is kept below)
				$cut = true;
				break;
			}
			++$used;
			++$asked;
			$mark();
			$r = insightweb_drv_search( $kind, $kw, $value, $m );
			if ( is_wp_error( $r ) ) {
				$stop = $r;
				break;
			}
			if ( 'treg' === $kind ) {
				$spent += (float) ( $r[2]['x-treg-cost-micro'] ?? 0 );
			}
			if ( is_numeric( $r[2]['x-credits-remaining'] ?? null ) ) { // OpenSERP sends the balance with each search
				insightweb_drv_state_save( $kind, array( 'left' => (float) $r[2]['x-credits-remaining'] ), $key );
			}
			if ( 200 !== $r[0] ) {
				$why = insightweb_drv_problem( $r[0], $r[1] );
				if ( 'rate' === $why ) {
					--$used; // nothing was charged
				}
				$stop = new WP_Error( 'insightweb_drv_' . $why, insightweb_key_scrub( insightweb_drv_message( $r[0], $r[1] ), $value ) );
				break;
			}
			++$done;
			++$answered;
			if ( array_filter( insightweb_drv_pairs( $kind, (array) $r[1] ), fn( $p ) => '' !== $p[1] ) ) {
				++$organic;
			}
			$mark();
			$fn  = 'insightweb_drv_read_' . $kind;
			$row = $fn( $r[1], $kw, $domain );
			if ( ! $row && insightweb_drv_partial( $kind, (array) $r[1] ) && ! $over() ) { // OpenSERP got only part of the page: ask once more
				++$used;
				$mark();
				$again = insightweb_drv_search( $kind, $kw, $value, $m );
				if ( ! is_wp_error( $again ) && 200 === $again[0] ) {
					$row = $fn( $again[1], $kw, $domain );
					if ( is_numeric( $again[2]['x-credits-remaining'] ?? null ) ) {
						insightweb_drv_state_save( $kind, array( 'left' => (float) $again[2]['x-credits-remaining'] ), $key );
					}
				}
			}
			if ( $row ) {
				$rows[] = $row;
			}
		}
		if ( ! $stop && $answered > 0 && 0 === $organic ) { // answers came back, none with an organic result: the reader does not understand them
			$stop = new WP_Error( 'insightweb_drv_noresults', __( 'The answers had no results the reader understands.', 'insightweb' ) );
		}
		if ( $stop || $cut ) { // the keywords not reached come first next time
			$next = ( (int) ( $st['offset'] ?? 0 ) + $done ) % max( 1, count( $terms ) );
		}
		insightweb_drv_state_save( $kind, array( 'offset' => $next, 'spent' => $spent ), $key );
		$note = array( 'asked' => $asked, 'answered' => $answered, 'organic' => $organic );
		if ( $cut ) {
			$note['reason'] = 'time';
		}
	}

	$save = array(
		'used' => (int) ( $st['used'] ?? 0 ) + $used,
		'last' => time(),
	);
	if ( $stop ) {
		$why = (string) preg_replace( '/^insightweb_drv_/', '', (string) $stop->get_error_code() );
		if ( 'quota' === $why ) {
			$save['paused'] = 'quota';
			$save['left']   = 0;
		} elseif ( 'key' === $why ) {
			$save['key_bad'] = true;
		}
	} else {
		$save['key_bad'] = false;
	}
	insightweb_drv_state_save( $kind, $save, $key );
	if ( empty( $cut ) ) { // a run that ran out of time makes no extra call: the label is refreshed next run
		$c = insightweb_drv_credits( $kind, $value, $key ); // free: keep the label current
		if ( ! is_wp_error( $c ) && null !== $c['left'] ) {
			insightweb_drv_state_save( $kind, $c, $key );
		}
	}
	$note['found'] = count( $rows );
	insightweb_drv_note( $kind, $note, $key );
	return $stop && ! $rows ? $stop : $rows;
}

/* ---------- The weekly run ---------- */

add_filter( 'insightweb_si_cron_hooks', fn( $h ) => array_merge( (array) $h, array( INSIGHTWEB_DRV_CRON ) ) );

add_action(
	'init',
	function () {
		if ( ! get_option( 'insightweb_off' ) && ! wp_next_scheduled( INSIGHTWEB_DRV_CRON ) ) {
			wp_schedule_event( ( new DateTimeImmutable( 'next monday 05:40', wp_timezone() ) )->getTimestamp(), 'weekly', INSIGHTWEB_DRV_CRON );
		}
	}
);
add_action( INSIGHTWEB_DRV_CRON, fn() => insightweb_drv_run_all() );

/**
 * Run every added integration whose kind has a driver here. The run log keeps each under its connection id.
 *
 * @return array<string, array|string> Per connection: counts or the problem.
 */
function insightweb_drv_run_all(): array {
	$out = array();
	if ( get_option( 'insightweb_off' ) || ! function_exists( 'insightweb_custom_all' ) ) {
		return $out;
	}
	$specs = insightweb_drv_specs();
	foreach ( insightweb_custom_all() as $slug => $d ) {
		$id = 'custom-' . $slug;
		if ( ! isset( $specs[ (string) $d['kind'] ] ) || ! insightweb_conn_enabled( $id ) ) {
			continue;
		}
		$out[ $id ] = insightweb_drv_run_one( $id );
	}
	return $out;
}

/**
 * Run one added integration now and log the result under its connection id.
 *
 * @param string $id custom-<slug>.
 * @return array|string Counts, or the problem in words.
 */
function insightweb_drv_run_one( string $id ) {
	return insightweb_si_run_guard( $id, 'insightweb_drv_run_one_unguarded', $id );
}

/**
 * The job itself, run under the guard by insightweb_drv_run_one() (A23).
 */
function insightweb_drv_run_one_unguarded( string $id ) {
	insightweb_si_run_start( $id );
	insightweb_drv_report( array() ); // this run's counts only
	$r = insightweb_integration_run( $id );
	if ( is_wp_error( $r ) ) {
		insightweb_si_run_fail( $id, $r->get_error_message() );
		return $r->get_error_message();
	}
	$info = array_merge( (array) $r, insightweb_drv_report() );
	insightweb_si_run_ok( $id, $info );
	return $info;
}

/* ---------- Labels ---------- */

/**
 * The short labels for a row: list of [state, text, title]. state is a pill state (neutral, success, warning, error, info).
 * Pure apart from the stored state passed in.
 *
 * @param string $kind Driver kind.
 * @param array  $st   insightweb_drv_state().
 * @return array<int, array{0: string, 1: string, 2: string}>
 */
function insightweb_drv_labels( string $kind, array $st ): array {
	$spec = insightweb_drv_specs()[ $kind ] ?? null;
	if ( ! $spec ) {
		return array();
	}
	$out   = array();
	$left  = isset( $st['left'] ) && is_numeric( $st['left'] ) ? (float) $st['left'] : null;
	$total = isset( $st['total'] ) && is_numeric( $st['total'] ) && (float) $st['total'] > 0 ? (float) $st['total'] : ( null !== $spec['quota'] ? (float) $spec['quota'] : null );
	/* translators: 1: calls used, 2: calls a month. */
	$plan  = sprintf( __( 'Runs every Monday. %1$d of %2$d calls used this month, kept inside the free tier.', 'insightweb' ), (int) ( $st['used'] ?? 0 ), (int) $spec['budget'] );
	$out[] = array( 'neutral', 'openrush' === $kind ? __( 'Monthly', 'insightweb' ) : __( 'Weekly', 'insightweb' ), $plan );
	if ( ! empty( $st['key_bad'] ) ) {
		$out[] = array( 'error', __( 'Key failed', 'insightweb' ), __( 'The service refused the key. Save a new one and press Test.', 'insightweb' ) );
	} elseif ( 'quota' === ( $st['paused'] ?? '' ) || ( null !== $left && $left <= 0 ) ) {
		$out[] = array( 'error', __( 'Quota reached', 'insightweb' ), __( 'The free credits are used up. Reading starts again when they come back.', 'insightweb' ) );
	} elseif ( null !== $left ) {
		$low   = null !== $total ? $left / $total <= 0.2 : $left < 3 * max( 1, (int) $spec['per_call'] );
		$text  = 'treg' === $kind ? '$' . number_format_i18n( $left / 1000000, 2 ) . ' ' . __( 'left', 'insightweb' ) : number_format_i18n( $left ) . ' ' . __( 'left', 'insightweb' );
		/* translators: 1: credits left, 2: credits in the free tier. */
		$title = null !== $total ? sprintf( __( '%1$s of %2$s free credits left.', 'insightweb' ), number_format_i18n( 'treg' === $kind ? $left / 1000000 : $left, 'treg' === $kind ? 2 : 0 ), number_format_i18n( 'treg' === $kind ? $total / 1000000 : $total, 'treg' === $kind ? 2 : 0 ) ) : __( 'Credits left on the account.', 'insightweb' );
		$out[] = array( $low ? 'warning' : 'success', $text, $title );
	} elseif ( 'openseo' === $kind ) {
		$out[] = array( 'success', __( 'Free', 'insightweb' ), __( 'The embed link costs no credits.', 'insightweb' ) );
	}
	if ( 'openseo' === $kind && ! empty( $st['empty'] ) ) {
		$out[] = array( 'warning', __( 'No checks', 'insightweb' ), __( 'The trackers have no positions: OpenSEO does not run rank checks on the free plan.', 'insightweb' ) );
	}
	$resets = (int) ( $st['resets'] ?? 0 );
	if ( ! $resets && ! empty( $spec['refill'] ) ) {
		$resets = (int) strtotime( 'first day of next month 00:00 UTC' );
	}
	if ( $resets > time() ) {
		/* translators: %s: date. */
		$out[] = array( 'info', sprintf( __( 'Resets %s', 'insightweb' ), wp_date( 'j M', $resets ) ), __( 'When the free credits come back.', 'insightweb' ) );
	} elseif ( empty( $spec['refill'] ) && 'openseo' !== $kind ) {
		$out[] = array( 'neutral', __( 'One-time', 'insightweb' ), __( 'The free credits do not come back each month.', 'insightweb' ) );
	}
	return $out;
}

/**
 * The labels' HTML for a connection row ('' when it has no driver here).
 *
 * @param string $conn_id custom-<slug>.
 */
function insightweb_drv_labels_html( string $conn_id ): string {
	if ( 0 !== strpos( $conn_id, 'custom-' ) || ! function_exists( 'insightweb_custom_all' ) ) {
		return '';
	}
	$d = insightweb_custom_all()[ substr( $conn_id, 7 ) ] ?? null;
	if ( ! $d || ! isset( insightweb_drv_specs()[ (string) $d['kind'] ] ) ) {
		return '';
	}
	$out = '';
	foreach ( insightweb_drv_labels( (string) $d['kind'], insightweb_drv_state( (string) $d['kind'], $conn_id ) ) as $l ) {
		$out .= '<span class="insightweb-drv-label" title="' . esc_attr( $l[2] ) . '">' . insightweb_pill( $l[0], $l[1], '', 'sm' ) . '<span class="screen-reader-text">' . esc_html( $l[2] ) . '</span></span> ';
	}
	$runs = function_exists( 'insightweb_si_runs' ) ? insightweb_si_runs() : array();
	$info = is_array( $runs[ $conn_id ]['info'] ?? null ) ? $runs[ $conn_id ]['info'] : array();
	$line = insightweb_drv_run_words( $info );
	return '<span class="insightweb-drv-labels">' . $out . '</span>' . ( '' !== $line ? ' <span class="insightweb-drv-run">' . esc_html( $line ) . '</span>' : '' );
}
