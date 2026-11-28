<?php
/**
 * The market a SourceWeb install works in: the country and language of its Google News edition, its time zone and the
 * label shown after times, and the site-specific word lists and hosts that a site supplies through filters.
 *
 * Nothing here names a country, a zone or a publisher. Every default comes from the site (WordPress locale and time zone),
 * and a site that needs something else says so through a filter; its own values live in that site's own layer, never in
 * this plugin. No WordPress is needed to load this file (tests/run.php does): it guards the few WordPress functions it
 * calls.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The market: country, language, hl, ceid, timezone, tz_label, query_term and places.
 *
 * Default: the site language, from the WordPress locale (en_GB gives GB, en, en-GB and GB:en; a locale with no country
 * gives US), the site's time zone, the label "site time", and no query term or places. A site says otherwise with the
 * filter sourceweb_market (a missing part keeps its default). The parts are country, language, hl, ceid and timezone (the
 * Google News edition and the time zone), tz_label (what follows a time on screen), query_term (a word added to each
 * Google News keyword search, e.g. a country name, empty by default) and places (place names that mark a headline's own
 * news section).
 *
 * @return array{country: string, language: string, hl: string, ceid: string, timezone: string, tz_label: string, query_term: string, places: string[]}
 */
function sourceweb_market(): array {
	$locale = function_exists( 'get_locale' ) ? (string) get_locale() : 'en_US';
	$parts  = explode( '_', $locale );
	$lang   = strtolower( (string) preg_replace( '/[^A-Za-z]/', '', (string) ( $parts[0] ?? '' ) ) );
	$lang   = '' !== $lang ? $lang : 'en';
	$cc     = isset( $parts[1] ) && 2 === strlen( $parts[1] ) && ctype_alpha( $parts[1] ) ? strtoupper( $parts[1] ) : 'US';
	$tz     = function_exists( 'wp_timezone_string' ) ? (string) wp_timezone_string() : 'UTC';
	$def    = array(
		'country'    => $cc,
		'language'   => $lang,
		'hl'         => $lang . '-' . $cc,
		'ceid'       => $cc . ':' . $lang,
		'timezone'   => '' !== $tz ? $tz : 'UTC',
		'tz_label'   => 'site time',
		'query_term' => '',
		'places'     => array(),
	);
	$set    = apply_filters( 'sourceweb_market', array() );
	$set    = is_array( $set ) ? $set : array();
	$out    = array();
	foreach ( $def as $key => $value ) {
		if ( 'places' === $key ) {
			$given        = isset( $set[ $key ] ) && is_array( $set[ $key ] ) ? array_values( array_filter( array_map( static fn( $p ) => trim( (string) $p ), $set[ $key ] ), 'strlen' ) ) : array();
			$out[ $key ] = $given ? $given : $value;
			continue;
		}
		$given        = isset( $set[ $key ] ) ? trim( (string) $set[ $key ] ) : '';
		$out[ $key ] = '' !== $given ? ( 'country' === $key ? strtoupper( $given ) : $given ) : $value;
	}
	return $out;
}

/**
 * The market's time zone as an object (an unknown name falls back to UTC).
 */
function sourceweb_market_timezone(): DateTimeZone {
	try {
		return new DateTimeZone( sourceweb_market()['timezone'] );
	} catch ( Exception $e ) {
		return new DateTimeZone( 'UTC' );
	}
}

/**
 * The market's offset from UTC now, in minutes (330 for +05:30).
 */
function sourceweb_market_offset_minutes(): int {
	return (int) ( sourceweb_market_timezone()->getOffset( new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ) ) / 60 );
}

/**
 * The timestamp of noon on a date (Y-m-d) in the market's time zone, or 0 when the date is not one.
 *
 * @param string $date Y-m-d.
 */
function sourceweb_market_noon( string $date ): int {
	try {
		return ( new DateTimeImmutable( $date . ' 12:00:00', sourceweb_market_timezone() ) )->getTimestamp();
	} catch ( Exception $e ) {
		return 0;
	}
}

/**
 * Extra words a site supplies through a filter: a clean list of non-empty strings.
 *
 * @param string $filter Filter name (the default is always the empty list).
 * @return string[]
 */
function sourceweb_site_words( string $filter ): array {
	$words = apply_filters( $filter, array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- every caller passes its own sourceweb_ filter name.
	return is_array( $words ) ? array_values( array_filter( array_map( static fn( $w ) => trim( (string) $w ), $words ), 'strlen' ) ) : array();
}

/**
 * Sites whose press releases carry a number (the same release comes under several addresses): host => rules. Empty unless
 * a site supplies them through the filter sourceweb_release_hosts. Each rule: id_param (the query parameter holding the
 * number), source_type (the worker's source type for these releases), kind (the Library tag they get) and image (a
 * regular expression, with one group, that finds the release's own picture in its page).
 *
 * @return array<string, array{id_param: string, source_type: string, kind: string, image: string}>
 */
function sourceweb_release_hosts(): array {
	$in  = apply_filters( 'sourceweb_release_hosts', array() );
	$out = array();
	foreach ( is_array( $in ) ? $in : array() as $host => $rule ) {
		$host = strtolower( trim( (string) $host ) );
		$rule = is_array( $rule ) ? $rule : array();
		if ( '' === $host || empty( $rule['id_param'] ) ) {
			continue;
		}
		$out[ $host ] = array(
			'id_param'    => strtolower( (string) $rule['id_param'] ),
			'source_type' => (string) ( $rule['source_type'] ?? '' ),
			'kind'        => (string) ( $rule['kind'] ?? '' ),
			'image'       => (string) ( $rule['image'] ?? '' ),
		);
	}
	return $out;
}

/**
 * The rule of the release host a URL belongs to (the host itself or a subdomain), with its host, or null.
 *
 * @param string $url URL.
 * @return array<string, string>|null
 */
function sourceweb_release_host_of( $url ): ?array {
	$host = strtolower( (string) ( parse_url( (string) $url, PHP_URL_HOST ) ?: '' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- pure function
	foreach ( sourceweb_release_hosts() as $h => $rule ) {
		if ( $host === $h || str_ends_with( $host, '.' . $h ) ) {
			return $rule + array( 'host' => $h );
		}
	}
	return null;
}

/**
 * The Library tag a press release of the given worker source type gets when it arrives with none ('' when no host the site
 * named uses that source type).
 *
 * @param string $source_type The worker's source type.
 */
function sourceweb_release_kind( string $source_type ): string {
	foreach ( sourceweb_release_hosts() as $rule ) {
		if ( '' !== $source_type && $rule['source_type'] === $source_type ) {
			return $rule['kind'];
		}
	}
	return '';
}

/**
 * Hosts whose documents a site may keep a copy of, as regular expressions with delimiters: hostable (documents the site
 * may host) and mirror (documents it copies into its Media Library). Both are empty unless a site supplies them through
 * the filter sourceweb_document_host_patterns.
 *
 * @return array{hostable: string, mirror: string}
 */
function sourceweb_document_host_patterns(): array {
	$in = apply_filters( 'sourceweb_document_host_patterns', array() );
	$in = is_array( $in ) ? $in : array();
	return array(
		'hostable' => (string) ( $in['hostable'] ?? '' ),
		'mirror'   => (string) ( $in['mirror'] ?? '' ),
		'refetch'  => (string) ( $in['refetch'] ?? '' ), // hosts whose lost PDF is fetched again (a narrower set than the mirror's)
	);
}

/**
 * Whether a host matches one of those patterns ('' never matches).
 *
 * @param string $pattern Regular expression with delimiters, or ''.
 * @param string $host    Host.
 */
function sourceweb_document_host_match( string $pattern, string $host ): bool {
	return '' !== $pattern && (bool) @preg_match( $pattern, $host ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a bad pattern from a site matches nothing.
}

/**
 * The key of the workers' relevance verdict that says "about this site's own market" (country or region). Default
 * in_market; a site whose workers write another key says so through the filter sourceweb_relevance_market_key.
 */
function sourceweb_relevance_market_key(): string {
	$key = sourceweb_plain_key( (string) apply_filters( 'sourceweb_relevance_market_key', 'in_market' ) );
	return '' !== $key ? $key : 'in_market';
}

/**
 * A key reduced to lower-case letters, digits and underscores (WordPress's sanitize_key() is not loaded in tests/run.php).
 *
 * @param string $key Key.
 */
function sourceweb_plain_key( string $key ): string {
	return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) );
}
