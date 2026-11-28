<?php
/**
 * Search data, the rules as plain functions (no WordPress calls bar sourceweb_kw_norm()'s wp_strip_all_tags), so
 * tests/search-data-test.php checks them without WordPress or MySQL.
 *
 * The handshake (see ARCHITECTURE.md, "Search data"): any plugin may answer three filters with page and keyword
 * figures. SourceWeb cleans every answer here before it uses it: figures are cast to integers or floats, only the
 * paths and keywords asked for are kept, and no text from an answer is ever used as HTML.
 *
 * - Window: '28d' (the last 28 days) or '3m' (the last 90 days). Anything else means '28d'.
 * - Path: the path of a page's address, such as /news/a-story/. Host, query and fragment are not part of it. A trailing slash
 *   is kept as the permalink has it, but matching ignores it (/a and /a/ are one page).
 * - Keyword: the normal form of sourceweb_kw_norm() (lower case, punctuation folded, plurals folded).
 * - CSV (manual import): strict, headers required, whole file refused on the first bad row.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SOURCEWEB_SEARCH_WINDOWS   = array( '28d', '3m' );
const SOURCEWEB_SEARCH_MAX_ROWS  = 5000;
const SOURCEWEB_SEARCH_MAX_BYTES = 1048576;

/**
 * A window the contract knows.
 *
 * @param mixed $w Window as given.
 */
function sourceweb_search_window( $w ): string {
	$w = strtolower( trim( (string) $w ) );
	return in_array( $w, SOURCEWEB_SEARCH_WINDOWS, true ) ? $w : '28d';
}

/**
 * The path of an address: no host, query or fragment, a leading slash; '' when it is not a usable path.
 *
 * @param string $url An address or a path.
 */
function sourceweb_search_path( string $url ): string {
	$u = trim( $url );
	if ( preg_match( '#^(https?:)?//#i', $u ) ) {
		$u = (string) parse_url( $u, PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- WordPress-free model (tests); the scheme and host are dropped.
	}
	$u = (string) preg_replace( '/[?#].*$/s', '', $u );
	if ( '' === $u ) {
		return '/';
	}
	if ( '/' !== $u[0] || preg_match( '/[\x00-\x20\x7f]/', $u ) || strlen( $u ) > 500 ) {
		return '';
	}
	return $u;
}

/**
 * The key two spellings of one page share: the path without a trailing slash ('/' stays).
 *
 * @param string $path A path.
 */
function sourceweb_search_path_key( string $path ): string {
	return '/' === $path || '' === $path ? '/' : rtrim( $path, '/' );
}

/**
 * A figure as a whole number, never below 0; anything not numeric is 0.
 *
 * @param mixed $n Value.
 */
function sourceweb_search_int( $n ): int {
	return is_numeric( $n ) ? max( 0, (int) round( (float) $n ) ) : 0;
}

/**
 * The providers an answer names: id (letters, digits, hyphen, underscore) and label (plain text), each id once.
 *
 * @param mixed $raw What the filter returned.
 * @return array<int, array{id: string, label: string}>
 */
function sourceweb_search_clean_providers( $raw ): array {
	$out = array();
	foreach ( is_array( $raw ) ? $raw : array() as $d ) {
		if ( ! is_array( $d ) ) {
			continue;
		}
		$id = substr( (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) ( $d['id'] ?? '' ) ) ), 0, 40 );
		if ( '' === $id || isset( $out[ $id ] ) ) {
			continue;
		}
		$label       = trim( (string) preg_replace( '/[\x00-\x1f\x7f\s]+/u', ' ', preg_replace( '/<[^>]*>/', '', (string) ( $d['label'] ?? '' ) ) ) );
		$out[ $id ]  = array(
			'id'    => $id,
			'label' => '' === $label ? $id : mb_substr( $label, 0, 60 ),
		);
	}
	return array_values( $out );
}

/**
 * The page figures an answer gave, for the paths asked: path => {impressions, clicks}, whole numbers. The first row of a
 * path wins (an earlier provider's), a row that is not an array is dropped, a path nobody asked for is dropped.
 *
 * @param mixed    $raw   What the filter returned.
 * @param string[] $paths Paths asked for.
 * @return array<string, array{impressions: int, clicks: int}>
 */
function sourceweb_search_clean_page_metrics( $raw, array $paths ): array {
	$by_key = array();
	foreach ( is_array( $raw ) ? $raw : array() as $p => $m ) {
		if ( ! is_array( $m ) || ! is_string( $p ) ) {
			continue;
		}
		$k = sourceweb_search_path_key( sourceweb_search_path( $p ) );
		if ( '' !== sourceweb_search_path( $p ) && ! isset( $by_key[ $k ] ) ) {
			$by_key[ $k ] = $m;
		}
	}
	$out = array();
	foreach ( $paths as $p ) {
		$k = sourceweb_search_path_key( (string) $p );
		if ( isset( $by_key[ $k ] ) ) {
			$out[ (string) $p ] = array(
				'impressions' => sourceweb_search_int( $by_key[ $k ]['impressions'] ?? 0 ),
				'clicks'      => sourceweb_search_int( $by_key[ $k ]['clicks'] ?? 0 ),
			);
		}
	}
	return $out;
}

/**
 * The keyword figures an answer gave, for the keywords asked for: norm => {impressions, clicks, position}.
 *
 * @param mixed    $raw   What the filter returned.
 * @param string[] $norms Keywords (normal form) asked for.
 * @return array<string, array{impressions: int, clicks: int, position: float}>
 */
function sourceweb_search_clean_keyword_metrics( $raw, array $norms ): array {
	$raw = is_array( $raw ) ? $raw : array();
	$out = array();
	foreach ( $norms as $n ) {
		$n = (string) $n;
		if ( isset( $raw[ $n ] ) && is_array( $raw[ $n ] ) ) {
			$pos      = $raw[ $n ]['position'] ?? 0;
			$out[ $n ] = array(
				'impressions' => sourceweb_search_int( $raw[ $n ]['impressions'] ?? 0 ),
				'clicks'      => sourceweb_search_int( $raw[ $n ]['clicks'] ?? 0 ),
				'position'    => is_numeric( $pos ) ? round( max( 0.0, min( 1000.0, (float) $pos ) ), 1 ) : 0.0,
			);
		}
	}
	return $out;
}

/**
 * What a manual import must have: its columns, in any order, no others.
 *
 * @param string $kind 'pages' or 'keywords'.
 * @return string[]
 */
function sourceweb_search_csv_columns( string $kind ): array {
	return 'keywords' === $kind
		? array( 'keyword', 'impressions', 'clicks', 'position', 'window' )
		: array( 'path', 'impressions', 'clicks', 'window' );
}

/**
 * Parse a manual import, strictly. The header row must name exactly the columns of the kind. Every row must be valid or
 * the whole file is refused, with the first problem and its row number.
 *
 * Pages: path (a path or an address on any host), impressions, clicks (whole numbers, not above impressions), window
 * (28d or 3m). Keywords: keyword (1 to 200 characters), impressions, clicks, position (0 to 1000), window. A page or
 * keyword may appear once per window. At most SOURCEWEB_SEARCH_MAX_ROWS rows and SOURCEWEB_SEARCH_MAX_BYTES bytes.
 *
 * @param string $csv  The text.
 * @param string $kind 'pages' or 'keywords'.
 * @return array{rows: array<int, array<string, mixed>>, error: string}
 */
function sourceweb_search_csv_parse( string $csv, string $kind ): array {
	$kind = 'keywords' === $kind ? 'keywords' : 'pages';
	$fail = static fn( string $m ): array => array( 'rows' => array(), 'error' => $m );
	if ( strlen( $csv ) > SOURCEWEB_SEARCH_MAX_BYTES ) {
		return $fail( 'The file is larger than 1 MB.' );
	}
	if ( ! mb_check_encoding( $csv, 'UTF-8' ) ) {
		return $fail( 'The file is not UTF-8 text.' );
	}
	$csv = (string) preg_replace( '/^\xEF\xBB\xBF/', '', $csv );
	if ( '' === trim( $csv ) ) {
		return $fail( 'The file is empty.' );
	}
	$h = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- an in-memory stream for fgetcsv.
	fwrite( $h, $csv ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
	rewind( $h );
	$want   = sourceweb_search_csv_columns( $kind );
	$header = null;
	$rows   = array();
	$seen   = array();
	$n      = 0;
	while ( false !== ( $cells = fgetcsv( $h, 4000, ',', '"', '' ) ) ) {
		if ( array( null ) === $cells ) {
			continue; // a blank line
		}
		$cells = array_map( static fn( $c ) => trim( (string) $c ), $cells );
		if ( null === $header ) {
			$header = array_map( 'strtolower', $cells );
			if ( count( $header ) !== count( array_unique( $header ) ) || array_diff( $want, $header ) || array_diff( $header, $want ) ) {
				fclose( $h ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				return $fail( 'The first row must be the headers: ' . implode( ', ', $want ) . '.' );
			}
			continue;
		}
		++$n;
		if ( $n > SOURCEWEB_SEARCH_MAX_ROWS ) {
			fclose( $h ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return $fail( 'More than ' . SOURCEWEB_SEARCH_MAX_ROWS . ' rows.' );
		}
		if ( count( $cells ) !== count( $header ) ) {
			fclose( $h ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return $fail( 'Row ' . $n . ': ' . count( $cells ) . ' columns, expected ' . count( $header ) . '.' );
		}
		$r = array_combine( $header, $cells );
		$e = sourceweb_search_csv_row( $r, $kind );
		if ( is_string( $e ) ) {
			fclose( $h ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return $fail( 'Row ' . $n . ': ' . $e );
		}
		$key = ( 'keywords' === $kind ? $e['norm'] : sourceweb_search_path_key( $e['path'] ) ) . '|' . $e['window'];
		if ( isset( $seen[ $key ] ) ) {
			fclose( $h ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return $fail( 'Row ' . $n . ': the same ' . ( 'keywords' === $kind ? 'keyword' : 'page' ) . ' and window appear twice.' );
		}
		$seen[ $key ] = true;
		$rows[]       = $e;
	}
	fclose( $h ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	if ( null === $header ) {
		return $fail( 'The file is empty.' );
	}
	if ( ! $rows ) {
		return $fail( 'The file has headers but no rows.' );
	}
	return array( 'rows' => $rows, 'error' => '' );
}

/**
 * One row, checked and cleaned; the cleaned row, or the reason (a string).
 *
 * @param array  $r    Column => text.
 * @param string $kind 'pages' or 'keywords'.
 * @return array<string, mixed>|string
 */
function sourceweb_search_csv_row( array $r, string $kind ) {
	foreach ( array( 'impressions', 'clicks' ) as $c ) {
		if ( ! preg_match( '/^\d{1,12}$/', (string) $r[ $c ] ) ) {
			return $c . ' must be a whole number.';
		}
	}
	$impr   = (int) $r['impressions'];
	$clicks = (int) $r['clicks'];
	if ( $clicks > $impr ) {
		return 'clicks are more than impressions.';
	}
	$window = strtolower( (string) $r['window'] );
	if ( ! in_array( $window, SOURCEWEB_SEARCH_WINDOWS, true ) ) {
		return 'window must be 28d or 3m.';
	}
	if ( 'keywords' === $kind ) {
		$kw = trim( (string) preg_replace( '/[\x00-\x1f\x7f\s]+/u', ' ', preg_replace( '/<[^>]*>/', '', (string) $r['keyword'] ) ) );
		if ( '' === $kw || mb_strlen( $kw ) > 200 ) {
			return 'keyword must be 1 to 200 characters.';
		}
		$norm = sourceweb_kw_norm( $kw );
		if ( '' === $norm ) {
			return 'keyword has no letters or numbers.';
		}
		if ( ! preg_match( '/^\d{1,4}(\.\d{1,4})?$/', (string) $r['position'] ) || (float) $r['position'] > 1000 ) {
			return 'position must be a number from 0 to 1000.';
		}
		return array(
			'keyword'     => $kw,
			'norm'        => $norm,
			'impressions' => $impr,
			'clicks'      => $clicks,
			'position'    => round( (float) $r['position'], 1 ),
			'window'      => $window,
		);
	}
	$path = sourceweb_search_path( (string) $r['path'] );
	if ( '' === (string) $r['path'] || '' === $path || ( '/' !== $r['path'][0] && ! preg_match( '#^https?://#i', (string) $r['path'] ) ) ) {
		return 'path must start with / or be a web address.';
	}
	return array(
		'path'        => $path,
		'impressions' => $impr,
		'clicks'      => $clicks,
		'window'      => $window,
	);
}

/**
 * Parsed rows as the stored shape: window => key => figures (pages by path key, keywords by norm).
 *
 * @param array[]  $rows Rows from sourceweb_search_csv_parse().
 * @param string   $kind 'pages' or 'keywords'.
 * @return array<string, array<string, array<int|float>>>
 */
function sourceweb_search_pack( array $rows, string $kind ): array {
	$out = array();
	foreach ( $rows as $r ) {
		if ( 'keywords' === $kind ) {
			$out[ $r['window'] ][ $r['norm'] ] = array( $r['impressions'], $r['clicks'], $r['position'], $r['keyword'] );
		} else {
			$out[ $r['window'] ][ sourceweb_search_path_key( $r['path'] ) ] = array( $r['impressions'], $r['clicks'] );
		}
	}
	return $out;
}

/**
 * Rows in a stored set (all windows).
 *
 * @param array $packed Result of sourceweb_search_pack().
 */
function sourceweb_search_pack_count( $packed ): int {
	$n = 0;
	foreach ( is_array( $packed ) ? $packed : array() as $w ) {
		$n += is_array( $w ) ? count( $w ) : 0;
	}
	return $n;
}

/**
 * Add the stored page figures for the paths asked, for a path no earlier answer has (the manual import fills gaps only).
 *
 * @param array    $metrics What earlier answers gave (path => figures).
 * @param array    $packed  Stored pages.
 * @param string[] $paths   Paths asked for.
 * @param string   $window  Window.
 */
function sourceweb_search_pack_fill_pages( $metrics, $packed, array $paths, string $window ): array {
	$metrics = is_array( $metrics ) ? $metrics : array();
	$have    = array();
	foreach ( array_keys( $metrics ) as $p ) {
		$have[ sourceweb_search_path_key( sourceweb_search_path( (string) $p ) ) ] = true;
	}
	$mine = is_array( $packed ) && isset( $packed[ $window ] ) && is_array( $packed[ $window ] ) ? $packed[ $window ] : array();
	foreach ( $paths as $p ) {
		$k = sourceweb_search_path_key( (string) $p );
		if ( ! isset( $have[ $k ] ) && isset( $mine[ $k ] ) ) {
			$metrics[ (string) $p ] = array(
				'impressions' => (int) $mine[ $k ][0],
				'clicks'      => (int) $mine[ $k ][1],
			);
		}
	}
	return $metrics;
}

/**
 * Add the stored keyword figures for the keywords asked, for a keyword no earlier answer has.
 *
 * @param array    $metrics What earlier answers gave (norm => figures).
 * @param array    $packed  Stored keywords.
 * @param string[] $norms   Keywords asked for.
 * @param string   $window  Window.
 */
function sourceweb_search_pack_fill_keywords( $metrics, $packed, array $norms, string $window ): array {
	$metrics = is_array( $metrics ) ? $metrics : array();
	$mine    = is_array( $packed ) && isset( $packed[ $window ] ) && is_array( $packed[ $window ] ) ? $packed[ $window ] : array();
	foreach ( $norms as $n ) {
		$n = (string) $n;
		if ( ! isset( $metrics[ $n ] ) && isset( $mine[ $n ] ) ) {
			$metrics[ $n ] = array(
				'impressions' => (int) $mine[ $n ][0],
				'clicks'      => (int) $mine[ $n ][1],
				'position'    => (float) $mine[ $n ][2],
			);
		}
	}
	return $metrics;
}
