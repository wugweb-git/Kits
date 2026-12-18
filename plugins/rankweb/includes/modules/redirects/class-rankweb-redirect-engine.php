<?php
/**
 * The redirect matcher, with no WordPress in it: normalising a request address, exact and regex matching, the loop
 * guards, checking a rule before it is stored, the destination allowlist and the skip rules. redirect-store.php (the
 * table, the hook, the routes) calls this; tests/RedirectEngineTest.php runs it on its own.
 *
 * Rules are arrays with id, source, match_type (exact | regex), destination, status_code, active. A request is a path
 * and a query string; matching is case-insensitive and ignores the trailing slash. An exact source with a query string
 * ("/old?id=5") matches only that query (parameters in any order) and wins over the same path without one.
 *
 * The guards: a rule whose destination is the request itself is skipped; a chain of rules is followed to its end and
 * answered with one redirect, up to MAX_HOPS rules (a longer chain or a loop gets no redirect at all); at most
 * MAX_REGEX_RULES patterns are tried per request; a stored regex that matches its own destination is refused.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The redirect matcher. */
final class RankWeb_Redirect_Engine {

	/** The status codes a rule may carry. */
	const CODES = array( 301, 302, 307, 308, 410, 451 );

	/** The codes that print a status and do not redirect. */
	const GONE = array( 410, 451 );

	/** Match types. */
	const TYPES = array( 'exact', 'regex' );

	/** Rules a chain may pass through before it counts as a loop. */
	const MAX_HOPS = 4;

	/** Patterns tried for one request. */
	const MAX_REGEX_RULES = 200;

	/** Longest source and destination. */
	const MAX_SOURCE = 500;
	const MAX_DEST   = 2000;

	/** First path segments no redirect touches. */
	const BLOCKED = array( 'wp-admin', 'wp-login.php', 'wp-json', 'wp-cron.php', 'xmlrpc.php' );

	/* ---------- Addresses ---------- */

	/**
	 * A request path tidied: percent-decoded, no control characters, one slash between segments, a leading slash and no
	 * trailing one ('/' is the home page). Case is kept.
	 *
	 * @param string $path A path (no query string).
	 */
	public static function clean_path( string $path ): string {
		$path = rawurldecode( $path );
		$path = (string) preg_replace( '/[\x00-\x1F\x7F]/', '', $path );
		$path = str_replace( '\\', '/', $path );
		$path = (string) preg_replace( '#/{2,}#', '/', $path );
		return '/' . trim( $path, '/' );
	}

	/**
	 * A query string with its empty parts dropped and its parameters in order, so ?b=2&a=1 equals ?a=1&b=2.
	 *
	 * @param string $query A query string, without the question mark.
	 */
	public static function clean_query( string $query ): string {
		$parts = array_values( array_filter( explode( '&', (string) preg_replace( '/[\x00-\x1F\x7F]/', '', $query ) ), 'strlen' ) );
		sort( $parts, SORT_STRING );
		return implode( '&', $parts );
	}

	/**
	 * A request address as path, query and the lower-case key rules are compared by.
	 *
	 * @param string $uri A REQUEST_URI (path, optional query, optional fragment).
	 * @return array{path: string, query: string, key: string}
	 */
	public static function normalise_request( string $uri ): array {
		$uri  = (string) strtok( $uri, '#' );
		$pos  = strpos( $uri, '?' );
		$path = self::clean_path( false === $pos ? $uri : substr( $uri, 0, $pos ) );
		$qry  = self::clean_query( false === $pos ? '' : substr( $uri, $pos + 1 ) );
		return array(
			'path'  => $path,
			'query' => $qry,
			'key'   => strtolower( $path ),
		);
	}

	/**
	 * A request path with the folder the site lives in taken off (a site at example.org/blog: /blog/old becomes /old).
	 *
	 * @param string $path Cleaned path.
	 * @param string $base The home path ('' or '/blog').
	 */
	public static function strip_base( string $path, string $base ): string {
		$base = '' === trim( $base, '/' ) ? '' : '/' . trim( $base, '/' );
		if ( '' === $base ) {
			return $path;
		}
		if ( 0 === strcasecmp( $path, $base ) ) {
			return '/';
		}
		return 0 === stripos( $path, $base . '/' ) ? substr( $path, strlen( $base ) ) : $path;
	}

	/**
	 * The key an exact source is compared by: the lower-case path, then ?query when the source has one.
	 *
	 * @param string $source A stored exact source (path with an optional query).
	 */
	public static function source_key( string $source ): string {
		$n = self::normalise_request( $source );
		return $n['key'] . ( '' !== $n['query'] ? '?' . $n['query'] : '' );
	}

	/**
	 * The hashes a request can match an exact rule by: with its query first, then the path alone.
	 *
	 * @param string $path  Cleaned path.
	 * @param string $query Cleaned query.
	 * @return string[]
	 */
	public static function lookup_hashes( string $path, string $query ): array {
		$key    = strtolower( $path );
		$hashes = array();
		if ( '' !== $query ) {
			$hashes[] = md5( $key . '?' . $query );
		}
		$hashes[] = md5( $key );
		return $hashes;
	}

	/**
	 * Whether no redirect may touch this path (the admin, the login, the REST API, cron).
	 *
	 * @param string $path A path.
	 */
	public static function is_blocked( string $path ): bool {
		$first = strtolower( (string) strtok( ltrim( self::clean_path( $path ), '/' ), '/' ) );
		return in_array( $first, self::BLOCKED, true );
	}

	/**
	 * Whether a request is left alone whatever the rules say.
	 *
	 * @param array $flags admin, ajax, cron, rest, preview (bools) and method (string).
	 */
	public static function skip_request( array $flags ): bool {
		foreach ( array( 'admin', 'ajax', 'cron', 'rest', 'preview' ) as $k ) {
			if ( ! empty( $flags[ $k ] ) ) {
				return true;
			}
		}
		return ! in_array( strtoupper( (string) ( $flags['method'] ?? 'GET' ) ), array( 'GET', 'HEAD' ), true );
	}

	/**
	 * Whether a code redirects, prints a status ('gone') or is not allowed.
	 *
	 * @param int $code Status code.
	 */
	public static function code_kind( int $code ): string {
		if ( in_array( $code, self::GONE, true ) ) {
			return 'gone';
		}
		return in_array( $code, self::CODES, true ) ? 'redirect' : 'invalid';
	}

	/* ---------- Destinations ---------- */

	/**
	 * Sorts a destination: a path on this site, a page on an allowed host, or not allowed.
	 *
	 * @param string   $dest      The destination as stored or built.
	 * @param string   $home_host This site's host.
	 * @param string[] $allowed   Other hosts a redirect may go to (the rankweb_redirect_allowed_hosts filter).
	 * @return array{kind: string, url: string, host: string, error: string} kind: internal | external | invalid. An internal url is root-relative (path, query, fragment).
	 */
	public static function classify( string $dest, string $home_host, array $allowed ): array {
		$bad  = fn( string $why ) => array(
			'kind'  => 'invalid',
			'url'   => '',
			'host'  => '',
			'error' => $why,
		);
		$dest = trim( $dest );
		if ( '' === $dest ) {
			return $bad( 'No destination.' );
		}
		if ( strlen( $dest ) > self::MAX_DEST ) {
			return $bad( 'The destination is too long.' );
		}
		if ( preg_match( '/[\x00-\x20\x7F\\\\<>"]/', $dest ) ) {
			return $bad( 'The destination has a space, a backslash, a quote or a control character: encode it (%20).' );
		}
		if ( '/' === $dest[0] && ( 1 === strlen( $dest ) || '/' !== $dest[1] ) ) {
			return array(
				'kind'  => 'internal',
				'url'   => $dest,
				'host'  => '',
				'error' => '',
			);
		}
		$probe = 0 === strpos( $dest, '//' ) ? 'https:' . $dest : $dest;
		$parts = parse_url( $probe ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- pure PHP, no WordPress here
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return $bad( 'Start the destination with / (a path on this site) or https:// (a full address).' );
		}
		$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return $bad( 'Only http and https destinations are allowed.' );
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return $bad( 'A destination with a user name or password in it is not allowed.' );
		}
		$host  = strtolower( (string) $parts['host'] );
		$store = $host . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' );
		$bare  = fn( string $h ) => (string) preg_replace( '/^www\./', '', strtolower( $h ) );
		if ( '' !== $home_host && $bare( $store ) === $bare( $home_host ) ) {
			$path = ( $parts['path'] ?? '' ) === '' ? '/' : (string) $parts['path'];
			return array(
				'kind'  => 'internal',
				'url'   => $path . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' ) . ( isset( $parts['fragment'] ) ? '#' . $parts['fragment'] : '' ),
				'host'  => '',
				'error' => '',
			);
		}
		foreach ( $allowed as $ok ) {
			if ( '' !== (string) $ok && $bare( $store ) === $bare( (string) $ok ) ) {
				return array(
					'kind'  => 'external',
					'url'   => $scheme . '://' . $store . ( $parts['path'] ?? '' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' ) . ( isset( $parts['fragment'] ) ? '#' . $parts['fragment'] : '' ),
					'host'  => $host,
					'error' => '',
				);
			}
		}
		return $bad( 'The host ' . $store . ' is not on the allowed list (Settings → Redirect tools, or the rankweb_redirect_allowed_hosts filter).' );
	}

	/**
	 * The key (lower-case path, ?query when there is one) of a destination that stays on this site, or null.
	 *
	 * @param string $dest      A destination.
	 * @param string $home_host This site's host.
	 */
	private static function internal_key( string $dest, string $home_host ): ?string {
		$c = self::classify( $dest, $home_host, array() );
		return 'internal' === $c['kind'] ? self::source_key( $c['url'] ) : null;
	}

	/* ---------- Patterns ---------- */

	/**
	 * A stored pattern as a PCRE pattern (case-insensitive, delimited by a control character so nothing inside it needs
	 * escaping).
	 *
	 * @param string $source The stored pattern.
	 */
	public static function compile( string $source ): string {
		return "\x01" . $source . "\x01i";
	}

	/**
	 * Why a pattern is refused, or '' when it is fine.
	 *
	 * @param string $source The pattern.
	 */
	public static function pattern_error( string $source ): string {
		if ( '' === $source ) {
			return 'No pattern.';
		}
		if ( preg_match( '/[\x00-\x1F\x7F]/', $source ) ) {
			return 'The pattern has a control character.';
		}
		if ( preg_match( '/\((?:[^()\\\\]|\\\\.)*[+*](?:[^()\\\\]|\\\\.)*\)[+*{]/', $source ) ) {
			return 'The pattern repeats a repeated group, which can hang the server. Simplify it.';
		}
		set_error_handler( static fn() => true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- a pattern that does not compile warns; the answer is the false below
		$ok = preg_match( self::compile( $source ), '' );
		restore_error_handler();
		return false === $ok ? 'The pattern is not a valid regular expression.' : '';
	}

	/**
	 * A destination with $1 and ${1} filled from the captures (each capture is percent-encoded, slashes kept).
	 *
	 * @param string   $dest The destination.
	 * @param string[] $caps preg_match's captures.
	 */
	public static function substitute( string $dest, array $caps ): string {
		return (string) preg_replace_callback(
			'/\$\{(\d{1,2})\}|\$(\d{1,2})/',
			static function ( array $m ) use ( $caps ): string {
				$n = (int) ( '' !== $m[1] ? $m[1] : $m[2] );
				return str_replace( '%2F', '/', rawurlencode( (string) ( $caps[ $n ] ?? '' ) ) );
			},
			$dest
		);
	}

	/* ---------- Matching ---------- */

	/**
	 * The first rule that answers a request: an exact rule (one with this query first), then a pattern.
	 *
	 * @param array  $rules     Rules, in the order they apply.
	 * @param string $path      Request path.
	 * @param string $query     Request query string.
	 * @param string $home_host This site's host (a destination on it is read as this site).
	 * @return array{rule: array, code: int, target: string, gone: bool}|null
	 */
	public static function match( array $rules, string $path, string $query = '', string $home_host = '' ): ?array {
		$req   = self::normalise_request( $path . ( '' !== $query ? '?' . $query : '' ) );
		$key   = $req['key'];
		$kq    = '' !== $req['query'] ? $key . '?' . $req['query'] : null;
		$plain = null;
		$withq = null;
		$regex = array();
		foreach ( $rules as $rule ) {
			if ( empty( $rule['active'] ) ) {
				continue;
			}
			if ( 'regex' === ( $rule['match_type'] ?? 'exact' ) ) {
				$regex[] = $rule;
				continue;
			}
			$rk = self::source_key( (string) ( $rule['source'] ?? '' ) );
			if ( null !== $kq && $rk === $kq && null === $withq && ! self::loops_to_itself( $rule, (string) $rule['destination'], $key, $req['query'], $home_host ) ) {
				$withq = $rule;
			} elseif ( $rk === $key && null === $plain && ! self::loops_to_itself( $rule, (string) $rule['destination'], $key, $req['query'], $home_host ) ) {
				$plain = $rule;
			}
		}
		$hit = $withq ?? $plain;
		if ( null !== $hit ) {
			return self::answer( $hit, (string) $hit['destination'] );
		}
		$subject = trim( $req['path'], '/' );
		$tried   = 0;
		foreach ( $regex as $rule ) {
			if ( ++$tried > self::MAX_REGEX_RULES ) {
				break;
			}
			$caps = array();
			set_error_handler( static fn() => true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- a stored pattern that fails to run is skipped, not reported to the visitor
			$ok = preg_match( self::compile( (string) $rule['source'] ), $subject, $caps );
			restore_error_handler();
			if ( 1 !== $ok ) {
				continue;
			}
			$target = self::substitute( (string) $rule['destination'], $caps );
			if ( self::loops_to_itself( $rule, $target, $key, $req['query'], $home_host ) ) {
				continue;
			}
			return self::answer( $rule, $target );
		}
		return null;
	}

	/**
	 * Whether a redirect rule's destination is the very address asked for.
	 *
	 * @param array  $rule      The rule.
	 * @param string $dest      Its destination.
	 * @param string $key       Request key.
	 * @param string $query     Request query.
	 * @param string $home_host This site's host.
	 */
	private static function loops_to_itself( array $rule, string $dest, string $key, string $query, string $home_host ): bool {
		if ( 'gone' === self::code_kind( (int) ( $rule['status_code'] ?? 301 ) ) ) {
			return false;
		}
		$dk = self::internal_key( $dest, $home_host );
		return null !== $dk && ( $dk === $key . ( '' !== $query ? '?' . $query : '' ) || $dk === $key );
	}

	/**
	 * The shape match() returns.
	 *
	 * @param array  $rule   The rule.
	 * @param string $target Destination with the captures filled.
	 * @return array{rule: array, code: int, target: string, gone: bool}
	 */
	private static function answer( array $rule, string $target ): array {
		$code = (int) ( $rule['status_code'] ?? 301 );
		$gone = 'gone' === self::code_kind( $code );
		return array(
			'rule'   => $rule,
			'code'   => $code,
			'target' => $gone ? '' : $target,
			'gone'   => $gone,
		);
	}

	/**
	 * Follows a chain of rules to its end. Gives what to send for a request.
	 *
	 * @param callable $lookup    ( path, query ) => match() result or null; the store's lookup (a test passes its own).
	 * @param string   $path      Request path.
	 * @param string   $query     Request query.
	 * @param string   $home_host This site's host.
	 * @param string[] $allowed   Allowed external hosts.
	 * @param int      $max_hops  Most rules one answer may pass through.
	 * @return array{result: string, code: int, target: string, rule_ids: int[], external: bool} result: none | redirect | gone | loop.
	 */
	public static function resolve( callable $lookup, string $path, string $query, string $home_host, array $allowed, int $max_hops = self::MAX_HOPS ): array {
		$out = array(
			'result'   => 'none',
			'code'     => 0,
			'target'   => '',
			'rule_ids' => array(),
			'external' => false,
		);
		$cur = self::normalise_request( $path . ( '' !== $query ? '?' . $query : '' ) );
		if ( self::is_blocked( $cur['path'] ) ) {
			return $out;
		}
		$seen  = array( $cur['key'] . ( '' !== $cur['query'] ? '?' . $cur['query'] : '' ) );
		$codes = array();
		$hops  = 0;
		while ( true ) {
			$m = $lookup( $cur['path'], $cur['query'] );
			if ( ! is_array( $m ) ) {
				break;
			}
			if ( $m['gone'] ) {
				if ( 0 === $hops ) {
					$out['result']   = 'gone';
					$out['code']     = (int) $m['code'];
					$out['rule_ids'] = array( (int) ( $m['rule']['id'] ?? 0 ) );
				}
				break; // later in a chain: the visitor reaches that address and gets its status there
			}
			$c = self::classify( (string) $m['target'], $home_host, $allowed );
			if ( 'invalid' === $c['kind'] ) {
				break;
			}
			++$hops;
			if ( $hops > $max_hops ) {
				return array_merge( $out, array( 'result' => 'loop' ) );
			}
			$codes[]           = (int) $m['code'];
			$out['rule_ids'][] = (int) ( $m['rule']['id'] ?? 0 );
			$out['target']     = $c['url'];
			$out['external']   = 'external' === $c['kind'];
			$out['result']     = 'redirect';
			if ( $out['external'] ) {
				break;
			}
			$cur = self::normalise_request( $c['url'] );
			$sk  = $cur['key'] . ( '' !== $cur['query'] ? '?' . $cur['query'] : '' );
			if ( in_array( $sk, $seen, true ) ) {
				return array_merge( $out, array( 'result' => 'loop' ) );
			}
			$seen[] = $sk;
			if ( self::is_blocked( $cur['path'] ) ) {
				break;
			}
		}
		if ( 'redirect' === $out['result'] ) {
			$temporary   = array_values( array_diff( $codes, array( 301, 308 ) ) );
			$out['code'] = $temporary ? $temporary[0] : $codes[0];
		}
		return $out;
	}

	/* ---------- Checking a rule before it is stored ---------- */

	/**
	 * Checks one rule from a form, an import or a request, and tidies it.
	 *
	 * @param array    $in        source, match_type, destination, status_code, active.
	 * @param string   $home_host This site's host.
	 * @param string[] $allowed   Allowed external hosts.
	 * @return array{rule: array, errors: string[]}
	 */
	public static function validate( array $in, string $home_host, array $allowed ): array {
		$errors = array();
		$type   = strtolower( trim( (string) ( $in['match_type'] ?? 'exact' ) ) );
		if ( ! in_array( $type, self::TYPES, true ) ) {
			$errors[] = 'The match type must be exact or regex.';
			$type     = 'exact';
		}
		$code = (int) ( isset( $in['status_code'] ) && '' !== $in['status_code'] ? $in['status_code'] : 301 );
		if ( 'invalid' === self::code_kind( $code ) ) {
			$errors[] = 'The status code must be 301, 302, 307, 308, 410 or 451.';
			$code     = 301;
		}
		$source = trim( (string) ( $in['source'] ?? '' ) );
		if ( '' === $source ) {
			$errors[] = 'No source.';
		} elseif ( strlen( $source ) > self::MAX_SOURCE ) {
			$errors[] = 'The source is too long.';
			$source   = '';
		} elseif ( 'regex' === $type ) {
			$why = self::pattern_error( $source );
			if ( '' !== $why ) {
				$errors[] = $why;
			}
		} else {
			$source = self::exact_source( $source, $home_host, $errors );
		}
		$dest = '';
		if ( 'gone' !== self::code_kind( $code ) ) {
			$c = self::classify( (string) ( $in['destination'] ?? '' ), $home_host, $allowed );
			if ( 'invalid' === $c['kind'] ) {
				$errors[] = $c['error'];
			} else {
				$dest = $c['url'];
			}
		}
		if ( '' !== $dest && '' !== $source && ! $errors ) {
			if ( 'exact' === $type ) {
				$dk = self::internal_key( $dest, $home_host );
				$sk = self::source_key( $source );
				if ( null !== $dk && $dk === $sk ) {
					$errors[] = 'The destination is the same as the source.';
				}
			} elseif ( 'internal' === self::classify( $dest, $home_host, array() )['kind'] ) {
				$probe = self::substitute( $dest, array_fill( 0, 100, 'x' ) );
				$path  = trim( self::clean_path( (string) strtok( $probe, '?#' ) ), '/' );
				set_error_handler( static fn() => true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- the pattern was checked above; this only keeps a failure quiet
				$hit = preg_match( self::compile( $source ), $path );
				restore_error_handler();
				if ( 1 === $hit ) {
					$errors[] = 'The pattern matches its own destination, which would loop.';
				}
			}
		}
		return array(
			'rule'   => array(
				'source'      => $source,
				'match_type'  => $type,
				'destination' => $dest,
				'status_code' => $code,
				'active'      => ! isset( $in['active'] ) || ! empty( $in['active'] ) ? 1 : 0,
			),
			'errors' => $errors,
		);
	}

	/**
	 * An exact source tidied (path, then ?query), or '' with an error added.
	 *
	 * @param string   $source    What was entered: a path, or an address on this site.
	 * @param string   $home_host This site's host.
	 * @param string[] $errors    Errors so far (added to).
	 */
	private static function exact_source( string $source, string $home_host, array &$errors ): string {
		if ( preg_match( '/[\x00-\x20\x7F\\\\<>"]/', $source ) ) {
			$errors[] = 'The source has a space, a backslash, a quote or a control character.';
			return '';
		}
		if ( '/' !== $source[0] && preg_match( '~^[a-z][a-z0-9+.-]*://|^//~i', $source ) ) {
			$c = self::classify( $source, $home_host, array() );
			if ( 'internal' !== $c['kind'] ) {
				$errors[] = 'The source must be a path on this site.';
				return '';
			}
			$source = $c['url'];
		}
		$n = self::normalise_request( $source );
		if ( self::is_blocked( $n['path'] ) ) {
			$errors[] = 'The admin, login, REST and cron addresses cannot be redirected.';
			return '';
		}
		if ( '/' === $n['path'] ) {
			$errors[] = 'The home page cannot be the source: a mistake there locks visitors out.';
			return '';
		}
		return $n['path'] . ( '' !== $n['query'] ? '?' . $n['query'] : '' );
	}
}
