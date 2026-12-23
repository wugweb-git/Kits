<?php
/**
 * Reads data from an integration you added, with no driver written for it.
 *
 * An integration (custom-integrations.php) holds a key. This file adds the call that uses it: the address, the method,
 * an optional JSON body (POST only), where the list of results sits in the response, and which field of each result is
 * the keyword, the position, the page and the date. "Fetch sample" shows the real response and guesses the fields;
 * "Save" keeps the setup; a daily job then reads it and writes the rows through insightweb_integration_ingest().
 *
 * Named values: {domain} (this site), {start} and {end} (the last 28 days, filled in at each call) and any value the
 * owner gives under "Values in the address" ({account}, {api_version} ...). A placeholder nothing fills is refused before
 * anything is sent. "Presets" give the address, method, body and key placement of a documented service.
 *
 * Settings live in one option, insightweb_readers (slug => setup, no secrets, not autoloaded).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_READERS_OPTION = 'insightweb_readers';
const INSIGHTWEB_READER_EVENT   = 'insightweb_reader_run';
const INSIGHTWEB_CHECKS_OPTION  = 'insightweb_checks'; // id => { ok, message, at } of the last Check (no secrets, not autoloaded)

/** The names the plugin fills in itself. Pure. */
function insightweb_reader_builtin_vars(): array {
	return array( 'domain', 'start', 'end' );
}

/** The fields a result can give, in the order shown: key => label. Pure. */
function insightweb_reader_fields(): array {
	return array(
		'keyword'     => __( 'Keyword', 'insightweb' ),
		'position'    => __( 'Position', 'insightweb' ),
		'page'        => __( 'Page', 'insightweb' ),
		'date'        => __( 'Date', 'insightweb' ),
		'clicks'      => __( 'Clicks', 'insightweb' ),
		'impressions' => __( 'Impressions', 'insightweb' ),
	);
}

/**
 * The placeholders an address or body still holds, as written: {name}, the upper case stand-ins a copied example leaves
 * (API_VERSION, act_AD_ACCOUNT_ID, PIXEL_ID, YOUR_...) and <angle> brackets. The names the plugin fills itself are not
 * placeholders. Pure.
 *
 * @param string $text Address or body.
 * @return string[]
 */
function insightweb_reader_tokens( string $text ): array {
	$out = array();
	foreach ( insightweb_reader_names( $text ) as $name ) {
		$out[] = '{' . $name . '}';
	}
	if ( preg_match_all( '/<[A-Za-z][^<>\s]*>/', $text, $m ) ) {
		foreach ( $m[0] as $token ) {
			$out[] = $token;
		}
	}
	$bare = (string) preg_replace( '/<[A-Za-z][^<>\s]*>/', ' ', $text ); // angle-bracket tokens were named above
	if ( preg_match_all( '/YOUR_[A-Z0-9_]+|(?:[A-Z]+_)*(?:ACCOUNT|VERSION|PIXEL)(?:_[A-Z0-9]+)*/', $bare, $m ) ) {
		foreach ( $m[0] as $token ) {
			$out[] = $token;
		}
	}
	return array_values( array_unique( $out ) );
}

/** The name a value is saved under for a placeholder: lower case letters, digits and underscores ({account} gives account). Pure. */
function insightweb_reader_key( string $token ): string {
	return strtolower( (string) preg_replace( '/[^A-Za-z0-9_]/', '', $token ) );
}

/** A plain-words label for a placeholder: API_VERSION gives "API version", AD_ACCOUNT_ID gives "Ad account ID". Pure. */
function insightweb_reader_label( string $token ): string {
	$core  = trim( $token, '{}<>' );
	$keep  = array( 'API', 'ID', 'URL' );
	$words = array();
	foreach ( preg_split( '/[_\-\s]+/', $core, -1, PREG_SPLIT_NO_EMPTY ) as $w ) {
		$words[] = in_array( strtoupper( $w ), $keep, true ) ? strtoupper( $w ) : strtolower( $w );
	}
	return ucfirst( implode( ' ', $words ) );
}

/** The empty fields in words, each with its placeholder: "API version (API_VERSION), Ad account ID (AD_ACCOUNT_ID)". Pure. */
function insightweb_reader_missing_text( array $tokens ): string {
	return implode( ', ', array_map( static fn( $t ) => insightweb_reader_label( (string) $t ) . ' (' . $t . ')', array_values( array_unique( $tokens ) ) ) );
}

/**
 * The placeholders an address or body still holds that no value fills. A value is looked up by insightweb_reader_key(). Pure.
 *
 * @param string $text Address or body.
 * @param array  $vars Values given, name => value.
 * @return string[]
 */
function insightweb_reader_unfilled( string $text, array $vars = array() ): array {
	$out = array();
	foreach ( insightweb_reader_tokens( $text ) as $token ) {
		if ( '' === trim( (string) ( $vars[ insightweb_reader_key( $token ) ] ?? '' ) ) ) {
			$out[] = $token;
		}
	}
	return $out;
}

/**
 * The {name} placeholders in a text that are not built in, without the braces. Pure.
 *
 * @param string $text Address or body.
 * @return string[]
 */
function insightweb_reader_names( string $text ): array {
	$out = array();
	if ( preg_match_all( '/\{([A-Za-z_][A-Za-z0-9_]*)\}/', $text, $m ) ) {
		foreach ( $m[1] as $name ) {
			if ( ! in_array( $name, insightweb_reader_builtin_vars(), true ) ) {
				$out[] = $name;
			}
		}
	}
	return array_values( array_unique( $out ) );
}

/**
 * Fill the named values in an address or body: {domain}, {start} and {end} (the last 28 days up to $now), then the
 * owner's values. Pure apart from the clock passed in.
 *
 * @param string $text   Address or body.
 * @param array  $vars   name => value.
 * @param string $domain This site's host.
 * @param int    $now    Unix time.
 */
function insightweb_reader_expand( string $text, array $vars, string $domain, int $now ): string {
	$map = array(
		'{domain}' => $domain,
		'{start}'  => gmdate( 'Y-m-d', $now - 27 * 86400 ),
		'{end}'    => gmdate( 'Y-m-d', $now ),
	);
	foreach ( insightweb_reader_tokens( $text ) as $token ) {
		$value = trim( (string) ( $vars[ insightweb_reader_key( $token ) ] ?? '' ) );
		if ( '' === $value ) {
			continue;
		}
		$map[ $token ] = $value;
		if ( 0 === stripos( $value, 'act_' ) ) { // A value that already says act_ is not given the prefix twice.
			$map[ 'act_' . $token ] = $value;
		}
	}
	return strtr( $text, $map );
}

/**
 * The message a service gives with an error, trimmed and without the key. Pure.
 *
 * @param int    $code   HTTP status.
 * @param string $body   Response body.
 * @param string $secret The key, never shown.
 */
function insightweb_service_message( int $code, string $body, string $secret = '' ): string {
	$json = json_decode( $body, true );
	$msg  = '';
	if ( is_array( $json ) ) {
		$e = $json['error'] ?? null;
		if ( is_array( $e ) ) {
			$msg = (string) ( $e['message'] ?? '' );
		} elseif ( is_string( $e ) ) {
			$msg = $e;
		}
		if ( '' === $msg ) {
			$msg = is_string( $json['message'] ?? null ) ? (string) $json['message'] : '';
		}
	}
	$msg  = mb_substr( trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $msg ) ) ), 0, 160 );
	$text = sprintf( /* translators: %d: HTTP status. */ __( 'The service answered %d.', 'insightweb' ), $code );
	if ( '' !== $msg ) {
		$text .= ' ' . $msg;
	}
	return '' !== $secret ? insightweb_key_scrub( $text, $secret ) : $text;
}

/**
 * One value out of a decoded structure by dotted path ("data.0.rank"). Null when it is not there. Pure.
 *
 * @param mixed  $data Decoded JSON.
 * @param string $path Dotted path.
 * @return mixed
 */
function insightweb_reader_get( $data, string $path ) {
	if ( '' === $path ) {
		return $data;
	}
	foreach ( explode( '.', $path ) as $part ) {
		if ( is_array( $data ) && array_key_exists( $part, $data ) ) {
			$data = $data[ $part ];
		} else {
			return null;
		}
	}
	return $data;
}

/**
 * The list of results in a decoded response. With a path it is what the path names; without, the response itself when it
 * is a list, else the first list of records found up to two levels down. Null when there is none. Pure.
 *
 * @param mixed  $data Decoded JSON.
 * @param string $path Dotted path or ''.
 * @return array|null
 */
function insightweb_reader_list( $data, string $path = '' ): ?array {
	$is_list = static fn( $v ) => is_array( $v ) && $v && array_keys( $v ) === range( 0, count( $v ) - 1 ) && is_array( $v[0] );
	if ( '' !== $path ) {
		$v = insightweb_reader_get( $data, $path );
		return $is_list( $v ) ? $v : null;
	}
	if ( $is_list( $data ) ) {
		return $data;
	}
	if ( is_array( $data ) ) {
		foreach ( $data as $v ) {
			if ( $is_list( $v ) ) {
				return $v;
			}
			if ( is_array( $v ) ) {
				foreach ( $v as $w ) {
					if ( $is_list( $w ) ) {
						return $w;
					}
				}
			}
		}
	}
	return null;
}

/** Every dotted path of scalar fields in one record, to pick from. Pure. */
function insightweb_reader_paths( array $rec, string $prefix = '', int $depth = 0 ): array {
	$out = array();
	foreach ( $rec as $k => $v ) {
		$p = '' === $prefix ? (string) $k : $prefix . '.' . $k;
		if ( is_array( $v ) ) {
			if ( $depth < 2 ) {
				$out = array_merge( $out, insightweb_reader_paths( $v, $p, $depth + 1 ) );
			}
		} elseif ( is_scalar( $v ) ) {
			$out[] = $p;
		}
	}
	return $out;
}

/** A first guess of the mapping from the field names of one record. Pure. */
function insightweb_reader_guess( array $rec ): array {
	$words = array(
		'keyword'     => array( 'keyword', 'query', 'term', 'phrase', 'search' ),
		'position'    => array( 'position', 'rank', 'pos' ),
		'page'        => array( 'url', 'page', 'link', 'landing' ),
		'date'        => array( 'date', 'day', 'month', 'updated', 'checked' ),
		'clicks'      => array( 'click' ),
		'impressions' => array( 'impression' ),
	);
	$paths = insightweb_reader_paths( $rec );
	$map   = array();
	foreach ( $words as $field => $needles ) {
		$map[ $field ] = '';
		foreach ( $needles as $n ) {
			foreach ( $paths as $p ) {
				$leaf = strtolower( (string) substr( strrchr( '.' . $p, '.' ), 1 ) );
				if ( false !== strpos( $leaf, $n ) && ! in_array( $p, $map, true ) ) {
					$map[ $field ] = $p;
					break 2;
				}
			}
		}
	}
	return $map;
}

/**
 * The rows for insightweb_integration_ingest() out of a decoded response. Records without a keyword are left out. Pure.
 *
 * @param mixed $data   Decoded JSON.
 * @param array $reader Setup: path, map.
 * @return array<int, array>
 */
function insightweb_reader_rows( $data, array $reader ): array {
	$list = insightweb_reader_list( $data, (string) ( $reader['path'] ?? '' ) );
	$map  = (array) ( $reader['map'] ?? array() );
	$rows = array();
	foreach ( (array) $list as $rec ) {
		if ( ! is_array( $rec ) ) {
			continue;
		}
		$row = array();
		foreach ( array_keys( insightweb_reader_fields() ) as $f ) {
			$v = '' !== (string) ( $map[ $f ] ?? '' ) ? insightweb_reader_get( $rec, (string) $map[ $f ] ) : null;
			if ( is_scalar( $v ) && '' !== trim( (string) $v ) ) {
				$row[ $f ] = is_string( $v ) ? trim( $v ) : $v;
			}
		}
		if ( isset( $row['keyword'] ) && '' !== (string) $row['keyword'] ) {
			$rows[] = $row;
		}
	}
	return $rows;
}

/**
 * Check what the form sent. Refuses what would be sent wrong: a placeholder nothing fills, a body with GET, a body
 * that is not JSON. Pure.
 *
 * @param array $in Posted: url, method, body, path, map[field], vars[name].
 * @return array{0: array, 1: string[]} [clean setup, errors]
 */
function insightweb_reader_validate( array $in, string $secret = '' ): array {
	$err    = array();
	$url    = trim( (string) ( $in['url'] ?? '' ) );
	$method = 'POST' === strtoupper( (string) ( $in['method'] ?? 'GET' ) ) ? 'POST' : 'GET';
	$body   = trim( (string) ( $in['body'] ?? '' ) );
	$path   = (string) preg_replace( '/[^A-Za-z0-9_.\-]/', '', (string) ( $in['path'] ?? '' ) );
	if ( ! preg_match( '#^https://[^\s/]+[^\s]*$#i', $url ) || '' === (string) wp_parse_url( $url, PHP_URL_HOST ) ) {
		$err[] = __( 'Give the address to read, starting with https://.', 'insightweb' );
	}
	$vars        = array();
	$key_refused = false;
	foreach ( (array) ( $in['vars'] ?? array() ) as $name => $value ) {
		$name = insightweb_reader_key( (string) $name );
		if ( '' === $name || in_array( $name, insightweb_reader_builtin_vars(), true ) || ! is_scalar( $value ) ) {
			continue;
		}
		$raw   = trim( (string) $value );
		$value = mb_substr( trim( (string) preg_replace( '/[^A-Za-z0-9_.,:\-]/', '', (string) $value ) ), 0, 200 );
		if ( '' !== $secret && in_array( $secret, array( $raw, $value ), true ) ) {
			$key_refused = true; // a value field never takes the saved key
			continue;
		}
		if ( '' !== $value ) {
			$vars[ $name ] = $value;
		}
	}
	if ( $key_refused ) {
		$err[] = __( 'A value field cannot hold the key. Keep the key in the key field only.', 'insightweb' );
	}
	$left = array_merge( insightweb_reader_unfilled( $url, $vars ), insightweb_reader_unfilled( $body, $vars ) );
	if ( $left ) {
		/* translators: %s: the empty fields, in plain words with their placeholders. */
		$err[] = sprintf( __( 'Nothing is sent while these fields are empty: %s. Fill them in under Address.', 'insightweb' ), insightweb_reader_missing_text( $left ) );
	}
	if ( 'GET' === $method && '' !== $body ) {
		$err[] = __( 'A body is sent only with POST. This screen reads data: leave Body empty for GET, or choose POST if the service asks for one.', 'insightweb' );
	}
	if ( '' !== $body && null === json_decode( $body, true ) ) {
		$err[] = __( 'The body is not valid JSON.', 'insightweb' );
	}
	$map = array();
	foreach ( array_keys( insightweb_reader_fields() ) as $f ) {
		$map[ $f ] = (string) preg_replace( '/[^A-Za-z0-9_.\-]/', '', (string) ( $in['map'][ $f ] ?? '' ) );
	}
	return array(
		array(
			'url'    => $url,
			'method' => $method,
			'body'   => mb_substr( $body, 0, 4000 ),
			'path'   => $path,
			'map'    => $map,
			'vars'   => $vars,
			'on'     => ! empty( $in['on'] ),
		),
		$err,
	);
}

/**
 * Things that are allowed but worth a warning on Save. Pure.
 *
 * @param array $setup Clean setup from insightweb_reader_validate().
 * @return string[]
 */
function insightweb_reader_warnings( array $setup ): array {
	$out  = array();
	$url  = (string) ( $setup['url'] ?? '' );
	$host = (string) wp_parse_url( $url, PHP_URL_HOST );
	$path = (string) wp_parse_url( $url, PHP_URL_PATH );
	if ( 'bzr.openai.com' === $host || preg_match( '#/events?(/|$)#', $path ) ) {
		$out[] = __( 'This address looks like the one that sends events. This screen reads data: check that the address lists results.', 'insightweb' );
	}
	$body = (string) ( $setup['body'] ?? '' );
	$json = json_decode( $body, true );
	$json_warned  = false;
	$range_warned = false;
	if ( is_array( $json ) ) {
		foreach ( $json as $key => $value ) {
			foreach ( is_array( $value ) ? $value : array( $value ) as $item ) {
				$decoded = is_string( $item ) ? json_decode( $item, true ) : null;
				if ( ! is_array( $decoded ) ) {
					continue;
				}
				if ( ! $json_warned ) {
					/* translators: %s: the body's field name. */
					$out[]       = sprintf( __( 'The value of %s holds JSON inside a string. Some services want that (OpenAI\'s conversion insights do); most want an object. Check it against the service\'s documentation.', 'insightweb' ), (string) $key );
					$json_warned = true;
				}
				if ( ! $range_warned && 'date_range' === ( $decoded['type'] ?? '' ) && ! isset( $decoded['since'] ) && ( isset( $decoded['start'] ) || isset( $decoded['end'] ) ) ) {
					/* translators: %s: the body's field name. */
					$out[]        = sprintf( __( 'The value of %s has a date_range with start and end. A date_range takes since and until (YYYY-MM-DD). Check the service\'s documentation.', 'insightweb' ), (string) $key );
					$range_warned = true;
				}
			}
		}
	}
	if ( preg_match( '/\b\d{4}-\d{2}-\d{2}\b/', $url . ' ' . $body ) ) {
		$out[] = __( 'The address or body holds fixed dates (YYYY-MM-DD). They go stale: use {start} and {end} (the last 28 days) instead.', 'insightweb' );
	}
	return $out;
}

/**
 * The plain status of automatic reading for one integration. $when is the last run's time, already formatted. Pure.
 *
 * @param array  $reader Saved setup (url, on, last).
 * @param string $when   Formatted time of the last run, or ''.
 * @return array{state: string, message: string}
 */
function insightweb_reader_status( array $reader, string $when ): array {
	if ( '' === trim( (string) ( $reader['url'] ?? '' ) ) ) {
		return array(
			'state'   => 'not_set',
			'message' => __( 'Automatic reading is not set up. Add an address under Read automatically, tick Read every day and Save.', 'insightweb' ),
		);
	}
	if ( empty( $reader['on'] ) ) {
		return array(
			'state'   => 'off',
			'message' => __( 'Automatic reading is off. Tick Read every day and Save to start it.', 'insightweb' ),
		);
	}
	$last = is_array( $reader['last'] ?? null ) ? $reader['last'] : array();
	if ( empty( $last['at'] ) ) {
		return array(
			'state'   => 'never',
			'message' => __( 'Set to read every day. No read has run yet.', 'insightweb' ),
		);
	}
	if ( isset( $last['error'] ) ) {
		return array(
			'state'   => 'failed',
			/* translators: 1: date and time of the read, 2: the reason. */
			'message' => sprintf( __( 'Last read %1$s failed: %2$s', 'insightweb' ), $when, (string) $last['error'] ),
		);
	}
	return array(
		'state'   => 'ok',
		/* translators: 1: date and time of the read, 2: rows stored, 3: rows skipped. */
		'message' => sprintf( __( 'Last read %1$s: %2$d stored, %3$d skipped.', 'insightweb' ), $when, (int) ( $last['rows'] ?? 0 ), (int) ( $last['skipped'] ?? 0 ) ),
	);
}

/**
 * The row's status line for a custom integration, from its key check and its automatic reading. The key is never
 * part of it. Pure apart from the formatted times passed in.
 *
 * @param array       $reader     Reader status (state, message).
 * @param array|null  $check      Last Check: ok, message; or null.
 * @param string      $check_when Formatted time of the check.
 * @return array{label: string, tone: string, note: string}
 */
function insightweb_custom_status( array $reader, ?array $check, string $check_when ): array {
	$join       = static fn( string ...$parts ) => trim( implode( ' ', array_filter( $parts ) ) );
	$check_line = '';
	if ( is_array( $check ) ) {
		$check_line = ! empty( $check['ok'] )
			/* translators: %s: date and time of the check. */
			? sprintf( __( 'Key check %s: OK.', 'insightweb' ), $check_when )
			/* translators: 1: date and time of the check, 2: the reason. */
			: sprintf( __( 'Key check %1$s failed: %2$s', 'insightweb' ), $check_when, (string) ( $check['message'] ?? '' ) );
	}
	$state = (string) ( $reader['state'] ?? '' );
	if ( 'failed' === $state ) {
		return array( 'label' => __( 'Read failed', 'insightweb' ), 'tone' => 'error', 'note' => $join( $check_line ) ); // the reason is in the red box under Read automatically
	}
	if ( is_array( $check ) && empty( $check['ok'] ) ) {
		return array( 'label' => __( 'Check failed', 'insightweb' ), 'tone' => 'error', 'note' => $join( $check_line, (string) $reader['message'] ) );
	}
	if ( 'ok' === $state ) {
		return array( 'label' => __( 'Reading', 'insightweb' ), 'tone' => 'ok', 'note' => $join( (string) $reader['message'], $check_line ) );
	}
	if ( is_array( $check ) ) {
		return array( 'label' => __( 'Key checked', 'insightweb' ), 'tone' => 'ok', 'note' => $join( $check_line, (string) $reader['message'] ) );
	}
	return array( 'label' => __( 'Key saved', 'insightweb' ), 'tone' => 'warn', 'note' => $join( (string) $reader['message'] ) );
}

/**
 * Named presets for documented services. A preset gives the address, method, body and where the key goes; the values
 * the address needs (an ad account id, an API version) are filled in on the row. Pure.
 *
 * Only what the providers' documentation states is used. A preset marked 'verify' has a path or fields not yet read in
 * the provider's reference, and says so.
 *
 * @return array<string, array>
 */
function insightweb_reader_presets(): array {
	return array(
		'meta-insights'  => array(
			'label'     => __( 'Meta Marketing API: ad account insights', 'insightweb' ),
			'help'      => __( 'Campaign insights for one ad account. Needs the account id (digits only, without act_) and an API version such as v27.0 from Meta\'s versions page. Meta takes the key as the access_token parameter.', 'insightweb' ),
			'url'       => 'https://graph.facebook.com/{api_version}/act_{account}/insights?level=campaign&time_increment=1&fields={fields}&time_range=%7B%22since%22%3A%22{start}%22%2C%22until%22%3A%22{end}%22%7D',
			'method'    => 'GET',
			'body'      => '',
			'path'      => 'data',
			'placement' => 'query',
			'param'     => 'access_token',
		),
		'pinterest-ads'  => array(
			'label'     => __( 'Pinterest API v5: ad account analytics (unverified path and columns)', 'insightweb' ),
			'help'      => __( 'Unverified: the path and the column names are not checked against Pinterest\'s analytics reference yet. The key goes in the Authorization header as Bearer, as Pinterest documents. Use Fetch sample first, and check the path and columns, before you tick Read every day.', 'insightweb' ),
			'url'       => 'https://api.pinterest.com/v5/ad_account/analytics?ad_account_id={account}&start_date={start}&end_date={end}&columns={columns}&granularity=DAY',
			'method'    => 'GET',
			'body'      => '',
			'path'      => '',
			'placement' => 'bearer',
			'param'     => '',
		),
		'openai-conversion-insights' => array(
			'label'     => __( 'OpenAI Ads API: conversion insights', 'insightweb' ),
			'help'      => __( 'Conversion insights per campaign for the last 28 days. The key goes in the Authorization header as Bearer, as OpenAI documents for api.ads.openai.com.', 'insightweb' ),
			'url'       => 'https://api.ads.openai.com/v1/conversions/insights',
			'method'    => 'POST',
			'body'      => '{"aggregation_level":"campaign","time_ranges":["{\"type\":\"date_range\",\"since\":\"{start}\",\"until\":\"{end}\"}"]}',
			'path'      => 'data',
			'placement' => 'bearer',
			'param'     => '',
		),
	);
}

/** The saved setups: slug => setup. */
function insightweb_readers(): array {
	$all = get_option( INSIGHTWEB_READERS_OPTION, array() );
	return is_array( $all ) ? $all : array();
}

/** Keep the last read's outcome on the setup (a success or a failure), without touching the rest. */
function insightweb_reader_note( string $slug, array $last ): void {
	$all = insightweb_readers();
	if ( ! isset( $all[ $slug ] ) ) {
		return;
	}
	$all[ $slug ]['last'] = $last;
	update_option( INSIGHTWEB_READERS_OPTION, $all, false );
}

/**
 * Call the service once. The key goes where the integration says (its query parameter, its header, else Bearer). A
 * body is sent only with POST.
 *
 * @param string $slug   Integration slug.
 * @param array  $reader Setup (url, method, body, vars).
 * @return array|WP_Error Decoded JSON.
 */
function insightweb_reader_call( string $slug, array $reader ) {
	$data = (array) apply_filters( 'insightweb_custom_integration_data', array(), 'custom-' . $slug );
	if ( ! $data ) {
		return new WP_Error( 'insightweb_reader', __( 'The integration is off or unknown.', 'insightweb' ) );
	}
	$vars = is_array( $reader['vars'] ?? null ) ? $reader['vars'] : array();
	$url  = insightweb_reader_expand( (string) $reader['url'], $vars, (string) wp_parse_url( home_url(), PHP_URL_HOST ), time() );
	$left = array_merge( insightweb_reader_unfilled( $url, $vars ), insightweb_reader_unfilled( (string) ( $reader['body'] ?? '' ), $vars ) );
	if ( $left ) {
		/* translators: %s: the empty fields, in plain words with their placeholders. */
		return new WP_Error( 'insightweb_reader', sprintf( __( 'Nothing was sent: these fields are empty: %s. Fill them in under Address.', 'insightweb' ), insightweb_reader_missing_text( $left ) ) );
	}
	$value                   = (string) ( $data['value'] ?? '' );
	list( $url, $headers )   = insightweb_custom_auth_parts( $data, $value, $url );
	$headers['Accept']       = 'application/json';
	$method                  = 'POST' === (string) ( $reader['method'] ?? 'GET' ) ? 'POST' : 'GET';
	$args                    = array(
		'method'              => $method,
		'timeout'             => 30,
		'redirection'         => 0,
		'headers'             => $headers,
		'limit_response_size' => 2097152,
	);
	if ( 'POST' === $method && '' !== (string) ( $reader['body'] ?? '' ) ) {
		$args['headers']['Content-Type'] = 'application/json';
		$args['body']                    = insightweb_reader_expand( (string) $reader['body'], $vars, (string) wp_parse_url( home_url(), PHP_URL_HOST ), time() );
	}
	$res = wp_safe_remote_request( $url, $args );
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'insightweb_reader', insightweb_key_scrub( $res->get_error_message(), $value ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	if ( $code < 200 || $code >= 300 ) {
		return new WP_Error( 'insightweb_reader', insightweb_service_message( $code, (string) wp_remote_retrieve_body( $res ), $value ) );
	}
	$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	return null === $json ? new WP_Error( 'insightweb_reader', __( 'The answer is not JSON.', 'insightweb' ) ) : $json;
}

/**
 * Read one integration now and store the rows. A failure is kept on the setup, so the row can say what went wrong.
 *
 * @return array{rows: int, skipped: int}|WP_Error
 */
function insightweb_reader_run( string $slug ) {
	$reader = insightweb_readers()[ $slug ] ?? null;
	if ( ! is_array( $reader ) || empty( $reader['on'] ) ) {
		return new WP_Error( 'insightweb_reader', __( 'Automatic reading is not set up for this integration. Add an address, tick Read every day and Save.', 'insightweb' ) );
	}
	$fail = static function ( WP_Error $e ) use ( $slug ) {
		insightweb_reader_note( $slug, array( 'at' => time(), 'error' => $e->get_error_message() ) );
		return $e;
	};
	$json = insightweb_reader_call( $slug, $reader );
	if ( is_wp_error( $json ) ) {
		return $fail( $json );
	}
	$rows = insightweb_reader_rows( $json, $reader );
	if ( ! $rows ) {
		return $fail( new WP_Error( 'insightweb_reader', __( 'The answer had no rows with a keyword. Check the field names and "Where the results are".', 'insightweb' ) ) );
	}
	$res = insightweb_integration_ingest( $rows, substr( 'ext_' . $slug, 0, 24 ), true );
	insightweb_reader_note( $slug, array( 'at' => time(), 'rows' => $res['rows'], 'skipped' => $res['skipped'] ) );
	return $res;
}

/** The daily job: every integration with automatic reading on. A failure of one never stops the others. */
function insightweb_reader_cron(): void {
	$custom = function_exists( 'insightweb_custom_all' ) ? insightweb_custom_all() : array();
	foreach ( array_keys( insightweb_readers() ) as $slug ) {
		$kind = (string) ( $custom[ $slug ]['kind'] ?? '' );
		if ( in_array( $kind, array( 'meta', 'openai-ads', 'pinterest' ), true ) || ( function_exists( 'insightweb_drv_specs' ) && isset( insightweb_drv_specs()[ $kind ] ) ) ) {
			continue; // driver-owned integrations read via their own scheduled jobs
		}
		$reader = insightweb_readers()[ $slug ] ?? array();
		if ( ! empty( $reader['on'] ) ) {
			insightweb_reader_run( (string) $slug ); // records its own outcome
		}
	}
}
add_action( INSIGHTWEB_READER_EVENT, 'insightweb_reader_cron' );
add_action(
	'admin_init',
	function () {
		if ( insightweb_readers() && ! wp_next_scheduled( INSIGHTWEB_READER_EVENT ) ) {
			wp_schedule_event( time() + 600, 'daily', INSIGHTWEB_READER_EVENT );
		}
	}
);

/**
 * The "Read automatically" block for one custom integration row: its status in one line, then the address, the method,
 * the body, where the results are, the values the address needs, the sample, the daily tick and the actions.
 *
 * @param string $slug Integration slug.
 */
function insightweb_reader_form( string $slug ): string {
	if ( ! current_user_can( 'manage_options' ) ) {
		return '';
	}
	$saved  = insightweb_readers()[ $slug ] ?? array();
	$tkey   = 'insightweb_reader_sample_' . get_current_user_id() . '_' . $slug;
	$sample = get_transient( $tkey );
	$draft  = is_array( $sample ) && isset( $sample['draft'] ) ? (array) $sample['draft'] : array();
	$cur    = array_merge( array( 'url' => '', 'method' => 'GET', 'body' => '', 'path' => '', 'map' => array(), 'on' => false, 'vars' => array() ), $saved, $draft );
	$id     = 'iw-r-' . $slug;
	$when   = ! empty( $saved['last']['at'] ) ? wp_date( 'j M Y, H:i', (int) $saved['last']['at'] ) : '';
	$status = insightweb_reader_status( $saved, $when );
	$tone   = array( 'failed' => 'error', 'ok' => 'success' )[ $status['state'] ] ?? 'neutral';
	$names  = insightweb_reader_tokens( (string) $cur['url'] . ' ' . (string) $cur['body'] );
	$open   = is_array( $sample );
	$label  = __( 'Read automatically', 'insightweb' );
	if ( 'failed' === $status['state'] ) {
		$label .= ' · ' . __( 'failed', 'insightweb' );
	} elseif ( 'ok' === $status['state'] ) {
		$label .= ' · ' . __( 'connected', 'insightweb' );
	} elseif ( ! empty( $saved['on'] ) ) {
		$label .= ' · ' . __( 'active', 'insightweb' );
	} elseif ( $saved ) {
		$label .= ' · ' . __( 'saved', 'insightweb' );
	}
	$out    = '<details class="insightweb-row__keys"' . ( $open ? ' open' : '' ) . '><summary class="insightweb-row__keys-summary">' . esc_html( $label ) . '</summary>';
	$out   .= '<div class="insightweb-readform" id="' . esc_attr( $id ) . '">';
	$out   .= '<h4 class="insightweb-readform__title">' . esc_html__( 'Read automatically', 'insightweb' ) . '</h4>';
	$out   .= '<p class="insightweb-readstatus insightweb-readstatus--' . esc_attr( $tone ) . '" role="status">' . esc_html( $status['message'] ) . '</p>';
	$out   .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'insightweb_reader', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="insightweb_reader"><input type="hidden" name="slug" value="' . esc_attr( $slug ) . '">';
	$out   .= '<p class="description insightweb-readform__help">' . esc_html__( 'The key saved above is sent with each call. A sample shows the real answer; nothing is stored until you Save.', 'insightweb' ) . '</p>';
	$out   .= '<div class="insightweb-field insightweb-field--wide"><label for="' . esc_attr( $id ) . '-url">' . esc_html__( 'Address', 'insightweb' ) . '</label>'
		. '<input type="url" id="' . esc_attr( $id ) . '-url" name="reader[url]" value="' . esc_attr( (string) $cur['url'] ) . '" placeholder="https://" spellcheck="false">'
		. '<p class="description">' . esc_html__( 'Starts with https://. {domain} is this site; {start} and {end} are the last 28 days.', 'insightweb' ) . '</p>'
		. ( $names ? '' : '<p class="description">' . esc_html__( 'Save or fetch a sample to get a box for each placeholder.', 'insightweb' ) . '</p>' )
		. '</div>';
	if ( $names ) {
		$out .= '<div class="insightweb-field-row">';
		foreach ( $names as $token ) {
			$key = insightweb_reader_key( $token );
			$fid = $id . '-v-' . $key;
			$out .= '<div class="insightweb-field"><label for="' . esc_attr( $fid ) . '">' . esc_html( insightweb_reader_label( $token ) ) . '<span class="description insightweb-readform__token">' . esc_html( $token ) . '</span></label><input type="text" id="' . esc_attr( $fid ) . '" name="reader[vars][' . esc_attr( $key ) . ']" value="' . esc_attr( (string) ( $cur['vars'][ $key ] ?? '' ) ) . '" spellcheck="false"></div>';
		}
		$out .= '</div>';
	}
	$out   .= '<div class="insightweb-field-row">'
		. '<div class="insightweb-field"><label for="' . esc_attr( $id ) . '-method">' . esc_html__( 'Method', 'insightweb' ) . '</label><select id="' . esc_attr( $id ) . '-method" name="reader[method]"><option' . selected( $cur['method'], 'GET', false ) . '>GET</option><option' . selected( $cur['method'], 'POST', false ) . '>POST</option></select><p class="description">' . esc_html__( 'GET reads. POST sends the body.', 'insightweb' ) . '</p></div>'
		. '<div class="insightweb-field insightweb-field--grow"><label for="' . esc_attr( $id ) . '-path">' . esc_html__( 'Where the results are', 'insightweb' ) . '</label><input type="text" id="' . esc_attr( $id ) . '-path" name="reader[path]" value="' . esc_attr( (string) $cur['path'] ) . '" placeholder="data"><p class="description">' . esc_html__( 'Blank: found automatically.', 'insightweb' ) . '</p></div>'
		. '</div>';
	$out   .= '<div class="insightweb-field insightweb-field--wide"><label for="' . esc_attr( $id ) . '-body">' . esc_html__( 'Body (JSON)', 'insightweb' ) . '</label><textarea id="' . esc_attr( $id ) . '-body" name="reader[body]" rows="3" class="large-text code" spellcheck="false">' . esc_textarea( (string) $cur['body'] ) . '</textarea><p class="description">' . esc_html__( 'Sent only with POST. {domain}, {start} and {end} are filled in.', 'insightweb' ) . '</p></div>';
	if ( is_array( $sample ) && ! empty( $sample['paths'] ) ) {
		$out .= '<div class="insightweb-field-row insightweb-field-row--map">';
		foreach ( insightweb_reader_fields() as $f => $label ) {
			$out .= '<div class="insightweb-field"><label>' . esc_html( $label ) . '</label><select name="reader[map][' . esc_attr( $f ) . ']"><option value="">—</option>';
			foreach ( $sample['paths'] as $p ) {
				$out .= '<option value="' . esc_attr( $p ) . '"' . selected( (string) ( $cur['map'][ $f ] ?? '' ), $p, false ) . '>' . esc_html( $p ) . '</option>';
			}
			$out .= '</select></div>';
		}
		$out .= '</div>';
		$out .= '<p class="description">' . esc_html( sprintf( /* translators: %d: number of records. */ __( 'The sample has %d records. The first one:', 'insightweb' ), (int) $sample['count'] ) ) . '</p><pre class="insightweb-sample">' . esc_html( (string) $sample['first'] ) . '</pre>';
	}
	if ( is_array( $sample ) && ! empty( $sample['message'] ) ) {
		$out .= ! empty( $sample['error'] )
			? '<div class="notice notice-error inline insightweb-readform__note"><p>' . esc_html( (string) $sample['message'] ) . '</p></div>'
			: '<p class="description insightweb-readform__note">' . esc_html( (string) $sample['message'] ) . '</p>';
	}
	$out .= insightweb_switch( 'reader[on]', __( 'Read every day', 'insightweb' ), ! empty( $cur['on'] ), array( 'class' => 'insightweb-check' ) );
	$out .= '<div class="insightweb-readform__actions">' . insightweb_btn( __( 'Fetch sample', 'insightweb' ), 'test', array( 'type' => 'submit', 'name' => 'do', 'value' => 'sample', 'size' => 'sm' ) )
		. insightweb_btn( __( 'Save', 'insightweb' ), 'save', array( 'type' => 'submit', 'name' => 'do', 'value' => 'save', 'variant' => 'primary', 'size' => 'sm' ) )
		. ( $saved ? insightweb_btn( __( 'Read now', 'insightweb' ), 'play', array( 'type' => 'submit', 'name' => 'do', 'value' => 'run', 'size' => 'sm' ) ) : '' ) . '</div>';
	$out .= '</form></div></details>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	return $out;
}

add_action(
	'admin_post_insightweb_reader',
	function () {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'insightweb_reader' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'insightweb' ), 403 );
		}
		$slug = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';
		$do   = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		if ( ! isset( insightweb_custom_all()[ $slug ] ) ) {
			wp_die( esc_html__( 'Unknown integration.', 'insightweb' ), 404 );
		}
		$tkey = 'insightweb_reader_sample_' . get_current_user_id() . '_' . $slug;
		$msg  = '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified above; every field is cleaned in insightweb_reader_validate().
		$in = isset( $_POST['reader'] ) ? (array) wp_unslash( $_POST['reader'] ) : array();
		if ( 'run' === $do ) {
			$r   = insightweb_reader_run( $slug );
			$msg = is_wp_error( $r ) ? $r->get_error_message() : sprintf( /* translators: 1: rows stored, 2: rows skipped. */ __( 'Read: %1$d stored, %2$d skipped.', 'insightweb' ), $r['rows'], $r['skipped'] );
		} else {
			$saved_key = (array) apply_filters( 'insightweb_custom_integration_data', array(), 'custom-' . $slug );
			list( $setup, $errors ) = insightweb_reader_validate( $in, (string) ( $saved_key['value'] ?? '' ) );
			if ( $errors ) {
				// Shown once, in the red box in the form; the form keeps what was typed on the row.
				set_transient( $tkey, array( 'draft' => $setup, 'paths' => array(), 'count' => 0, 'first' => '', 'message' => implode( ' ', $errors ), 'error' => true ), 600 );
			} elseif ( 'sample' === $do ) {
				$json = insightweb_reader_call( $slug, $setup );
				if ( is_wp_error( $json ) ) {
					$msg = $json->get_error_message();
					set_transient( $tkey, array( 'draft' => $setup, 'paths' => array(), 'count' => 0, 'first' => '', 'message' => '' ), 600 );
				} else {
					$list = insightweb_reader_list( $json, $setup['path'] );
					if ( ! $list ) {
						$msg = __( 'The answer has no list of results at that place. Set "Where the results are".', 'insightweb' );
						set_transient( $tkey, array( 'draft' => $setup, 'paths' => array(), 'count' => 0, 'first' => '', 'message' => '' ), 600 );
					} else {
						$guess        = insightweb_reader_guess( $list[0] );
						$setup['map'] = array_filter( $setup['map'] ) ? $setup['map'] : $guess;
						set_transient( $tkey, array( 'draft' => $setup, 'paths' => insightweb_reader_paths( $list[0] ), 'count' => count( $list ), 'first' => wp_json_encode( $list[0], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ), 'message' => '' ), 600 );
						$msg = __( 'Sample read. Check the fields, then Save.', 'insightweb' );
					}
				}
			} else {
				$all          = insightweb_readers();
				$all[ $slug ] = array_merge( (array) ( $all[ $slug ] ?? array() ), $setup );
				update_option( INSIGHTWEB_READERS_OPTION, $all, false );
				delete_transient( $tkey );
				$warn = insightweb_reader_warnings( $setup );
				$msg  = trim( implode( ' ', array_merge( array( __( 'Saved.', 'insightweb' ) ), $warn ) ) );
			}
		}
		if ( '' !== $msg ) {
			set_transient( 'insightweb_reader_msg_' . get_current_user_id(), $msg, 60 );
		}
		wp_safe_redirect( insightweb_si_url( 'settings' ) . '#iw-row-custom-' . $slug );
		exit;
	}
);

/** The one-line result of the last reader action, shown once above the Connections list. */
function insightweb_reader_notice(): string {
	$k   = 'insightweb_reader_msg_' . get_current_user_id();
	$msg = get_transient( $k );
	if ( ! is_string( $msg ) || '' === $msg ) {
		return '';
	}
	delete_transient( $k );
	return '<div class="notice notice-info inline"><p>' . esc_html( $msg ) . '</p></div>';
}

/**
 * The status line of a custom integration's row: its key check (the last Check) and its automatic reading.
 *
 * @param string $slug Integration slug.
 * @return array{label: string, tone: string, note: string}
 */
function insightweb_custom_row_status( string $slug ): array {
	$readers = insightweb_readers();
	$saved   = $readers[ $slug ] ?? array();
	$at      = (int) ( $saved['last']['at'] ?? 0 );
	$when    = $at ? wp_date( 'j M Y, H:i', $at ) : '';
	$checks  = get_option( INSIGHTWEB_CHECKS_OPTION, array() );
	$check   = is_array( $checks[ 'custom-' . $slug ] ?? null ) ? $checks[ 'custom-' . $slug ] : null;
	$cwhen   = is_array( $check ) && ! empty( $check['at'] ) ? wp_date( 'j M Y, H:i', (int) $check['at'] ) : '';
	if ( 'meta' === (string) ( insightweb_custom_all()[ $slug ]['kind'] ?? '' ) && function_exists( 'insightweb_meta_row_status' ) ) { // Meta reads by its own job: its own status, not the reader's.
		return insightweb_meta_row_status( insightweb_meta_state( $slug ), $check, $cwhen );
	}
	if ( 'pinterest' === (string) ( insightweb_custom_all()[ $slug ]['kind'] ?? '' ) && function_exists( 'insightweb_pinterest_row_status' ) ) { // Pinterest reads by its own job: its own status.
		return insightweb_pinterest_row_status( insightweb_pinterest_state( $slug ), $check, $cwhen );
	}
	$kind = (string) ( insightweb_custom_all()[ $slug ]['kind'] ?? '' );
	if ( 'openai-ads' === $kind && function_exists( 'insightweb_openai_row_status' ) ) { // OpenAI ads reads by its own job: its own status.
		return insightweb_openai_row_status( insightweb_openai_state( $slug ), $check, $cwhen );
	}
	if ( '' !== $kind && function_exists( 'insightweb_drv_specs' ) && isset( insightweb_drv_specs()[ $kind ] ) && function_exists( 'insightweb_drv_state' ) ) {
		$st = insightweb_drv_state( $kind, 'custom-' . $slug );
		if ( ! empty( $st['error'] ) ) {
			return array( 'label' => __( 'Key failed', 'insightweb' ), 'tone' => 'error', 'note' => (string) $st['error'] );
		}
		if ( ! empty( $st['last_at'] ) ) {
			return array( 'label' => __( 'Connected', 'insightweb' ), 'tone' => 'ok', 'note' => '' );
		}
	}
	return insightweb_custom_status( insightweb_reader_status( $saved, $when ), $check, $cwhen );
}
