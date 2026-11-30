<?php
/**
 * Site checks, the parts that need no WordPress (tests/SiteChecksTest.php runs them):
 * - the other addresses of the home page and of one page (http or https, with or without www, the other trailing-slash
 *   form), and what their answers mean;
 * - whether a link points to one of those other forms of a page on this site;
 * - whether robots.txt lets a crawler in;
 * - the IndexNow key and the body of a ping.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Host, address-form, robots.txt and IndexNow checks. */
final class RankWeb_Site_Checks {

	/** Crawlers checked against robots.txt: the AI crawlers RankWeb knows, plus the two big search crawlers. */
	public static function crawlers(): array {
		$out = array(
			'Googlebot' => 'Google Search',
			'Bingbot'   => 'Bing Search (also Copilot)',
		);
		if ( class_exists( 'RankWeb_Site_Tags' ) ) {
			$out += RankWeb_Site_Tags::KNOWN_AI;
		}
		return $out;
	}

	/** Slash rule from a permalink structure: 'add' (ends in /), 'strip', or '' (plain permalinks: no rule). */
	public static function slash_mode( string $permalinks ): string {
		if ( '' === $permalinks ) {
			return '';
		}
		return '/' === substr( $permalinks, -1 ) ? 'add' : 'strip';
	}

	/** A path that has a file extension (sitemap.xml, a.pdf) or is the root: the slash rule does not apply. */
	private static function slash_free( string $path ): bool {
		return '' === $path || '/' === $path || (bool) preg_match( '#\.[a-z0-9]{1,5}$#i', $path );
	}

	/** The path in the other slash form, or '' when the rule does not apply. */
	public static function other_slash( string $path, string $mode ): string {
		if ( '' === $mode || self::slash_free( $path ) ) {
			return '';
		}
		return '/' === substr( $path, -1 ) ? rtrim( $path, '/' ) : $path . '/';
	}

	/**
	 * The other addresses to ask: the home page in the three other scheme and www forms, and one page in the same three
	 * forms plus its other slash form.
	 *
	 * @param string $home   The home address (canonical form).
	 * @param string $sample One published page in its canonical form, or ''.
	 * @param string $mode   slash_mode().
	 * @return array<int, array{url: string, canonical: string, kind: string}>
	 */
	public static function variants( string $home, string $sample, string $mode ): array {
		$out = array();
		foreach ( array_filter( array( $home, $sample ) ) as $canon ) {
			$p = parse_url( $canon ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- runs without WordPress too.
			if ( ! is_array( $p ) || empty( $p['host'] ) ) {
				continue;
			}
			$scheme = strtolower( (string) ( $p['scheme'] ?? 'https' ) );
			$host   = strtolower( (string) $p['host'] );
			$bare   = preg_replace( '/^www\./', '', $host );
			$path   = (string) ( $p['path'] ?? '/' );
			$path   = '' === $path ? '/' : $path;
			foreach ( array( 'http', 'https' ) as $s ) {
				foreach ( array( $bare, 'www.' . $bare ) as $h ) {
					if ( $s === $scheme && $h === $host ) {
						continue;
					}
					$out[] = array(
						'url'       => $s . '://' . $h . $path,
						'canonical' => $canon,
						'kind'      => 'host',
					);
				}
			}
			$other = $canon === $sample ? self::other_slash( $path, $mode ) : '';
			if ( '' !== $other ) {
				$out[] = array(
					'url'       => $scheme . '://' . $host . $other,
					'canonical' => $canon,
					'kind'      => 'slash',
				);
			}
		}
		return $out;
	}

	/** Two addresses are the same page address (case of the host and a missing root path aside). */
	public static function same( string $a, string $b ): bool {
		$n = static function ( string $u ): string {
			$p = parse_url( $u ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- runs without WordPress too.
			if ( ! is_array( $p ) || empty( $p['host'] ) ) {
				return $u;
			}
			$path = (string) ( $p['path'] ?? '' );
			return strtolower( (string) ( $p['scheme'] ?? '' ) ) . '://' . strtolower( (string) $p['host'] ) . ( '' === $path ? '/' : $path );
		};
		return $n( $a ) === $n( $b );
	}

	/**
	 * What the answers to one other address mean.
	 *
	 * @param array  $hops      Each answer in order: { code: int, location: string } (code 0: no answer).
	 * @param string $canonical The address it should end on.
	 * @return string 'ok' (one permanent redirect to the canonical address), 'none' (no answer: the host is not in use),
	 *                'temporary' (a 302 or 307 on the way), 'chain' (more than one redirect), 'elsewhere' (ends on
	 *                another address), 'duplicate' (answers 200 itself), or 'error' (an error status).
	 */
	public static function verdict( array $hops, string $canonical ): string {
		if ( ! $hops || 0 === (int) ( $hops[0]['code'] ?? 0 ) ) {
			return 'none';
		}
		$first = (int) $hops[0]['code'];
		if ( $first >= 200 && $first < 300 ) {
			return 'duplicate';
		}
		if ( $first < 300 || $first >= 400 ) {
			return 'error';
		}
		$redirects = 0;
		$temporary = false;
		$last      = '';
		foreach ( $hops as $h ) {
			$code = (int) ( $h['code'] ?? 0 );
			if ( $code < 300 || $code >= 400 ) {
				break;
			}
			++$redirects;
			$temporary = $temporary || in_array( $code, array( 302, 303, 307 ), true );
			$last      = (string) ( $h['location'] ?? '' );
		}
		if ( ! self::same( $last, $canonical ) ) {
			return 'elsewhere';
		}
		if ( $temporary ) {
			return 'temporary';
		}
		return 1 === $redirects ? 'ok' : 'chain';
	}

	/**
	 * Whether a link points to this site in a form other than the canonical one: http when the site is https, the
	 * www twin, or the other trailing-slash form. A link to another site, a relative link with the right slash, and a
	 * file address are fine.
	 *
	 * @param string $url  The link as written.
	 * @param string $home The home address.
	 * @param string $mode slash_mode().
	 */
	public static function off_form( string $url, string $home, string $mode ): bool {
		$url = trim( html_entity_decode( $url, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		if ( '' === $url || '#' === $url[0] || 0 === strpos( $url, '//' ) ) {
			return false;
		}
		$h = parse_url( $home ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- runs without WordPress too.
		if ( ! is_array( $h ) || empty( $h['host'] ) ) {
			return false;
		}
		$hhost = strtolower( (string) $h['host'] );
		if ( '/' === $url[0] ) {
			$scheme = strtolower( (string) ( $h['scheme'] ?? 'https' ) );
			$host   = $hhost;
			$path   = (string) parse_url( $url, PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- runs without WordPress too.
		} else {
			$p = parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- runs without WordPress too.
			if ( ! is_array( $p ) || empty( $p['host'] ) || ! in_array( strtolower( (string) ( $p['scheme'] ?? '' ) ), array( 'http', 'https' ), true ) ) {
				return false;
			}
			$scheme = strtolower( (string) $p['scheme'] );
			$host   = strtolower( (string) $p['host'] );
			$path   = (string) ( $p['path'] ?? '' );
			if ( preg_replace( '/^www\./', '', $host ) !== preg_replace( '/^www\./', '', $hhost ) ) {
				return false; // another site
			}
			if ( $host !== $hhost || $scheme !== strtolower( (string) ( $h['scheme'] ?? 'https' ) ) ) {
				return true;
			}
		}
		$hpath = rtrim( (string) ( $h['path'] ?? '' ), '/' );
		if ( '' !== $hpath && 0 !== strpos( $path, $hpath . '/' ) ) {
			return false; // outside a site in a sub-folder
		}
		if ( '' === $mode || self::slash_free( $path ) || $path === $hpath . '/' ) {
			return false;
		}
		$ends = '/' === substr( $path, -1 );
		return 'add' === $mode ? ! $ends : $ends;
	}

	/**
	 * Whether robots.txt lets a crawler fetch a path: its own group (by name, case aside) or else the * group; the
	 * longest matching rule wins, Allow on a tie; no rule means allowed.
	 *
	 * @param string $txt   robots.txt.
	 * @param string $agent The crawler's name, e.g. GPTBot.
	 * @param string $path  The path asked for.
	 * @return array{allowed: bool, group: string} group: the crawler's name, '*', or '' when no group applies.
	 */
	public static function robots_allows( string $txt, string $agent, string $path = '/' ): array {
		$groups = array();
		$names  = array();
		$rules  = false; // a rule line ends the list of names
		foreach ( preg_split( '/\R/', $txt ) as $line ) {
			$line = trim( (string) preg_replace( '/#.*$/', '', $line ) );
			if ( ! preg_match( '/^([A-Za-z-]+)\s*:\s*(.*)$/', $line, $m ) ) {
				continue;
			}
			$key = strtolower( $m[1] );
			$val = trim( $m[2] );
			if ( 'user-agent' === $key ) {
				if ( $rules ) {
					$names = array();
					$rules = false;
				}
				$names[] = strtolower( $val );
				foreach ( $names as $n ) {
					$groups[ $n ] = $groups[ $n ] ?? array();
				}
			} elseif ( in_array( $key, array( 'allow', 'disallow' ), true ) && $names ) {
				$rules = true;
				foreach ( $names as $n ) {
					$groups[ $n ][] = array( 'allow' === $key, $val );
				}
			}
		}
		$want = strtolower( $agent );
		$use  = isset( $groups[ $want ] ) ? $want : ( isset( $groups['*'] ) ? '*' : '' );
		if ( '' === $use ) {
			return array(
				'allowed' => true,
				'group'   => '',
			);
		}
		$best = -1;
		$ok   = true;
		foreach ( $groups[ $use ] as $r ) {
			if ( '' === $r[1] ) {
				continue; // "Disallow:" with nothing allows everything
			}
			$re = '#^' . str_replace( array( '\*', '\$' ), array( '.*', '$' ), preg_quote( $r[1], '#' ) ) . '#';
			if ( preg_match( $re, $path ) ) {
				$len = strlen( $r[1] );
				if ( $len > $best || ( $len === $best && $r[0] ) ) {
					$best = $len;
					$ok   = $r[0];
				}
			}
		}
		return array(
			'allowed' => $ok,
			'group'   => $use,
		);
	}

	/** An IndexNow key: 8 to 128 letters, digits or dashes. */
	public static function indexnow_key_ok( string $key ): bool {
		return (bool) preg_match( '/^[A-Za-z0-9-]{8,128}$/', $key );
	}

	/**
	 * The body of one IndexNow ping: this host's addresses only, each once, at most 10,000.
	 *
	 * @param string $home    The home address.
	 * @param string $key     The key.
	 * @param array  $urls    Addresses to send.
	 * @return array Empty when nothing is left to send.
	 */
	public static function indexnow_body( string $home, string $key, array $urls ): array {
		$host = strtolower( (string) parse_url( $home, PHP_URL_HOST ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- runs without WordPress too.
		if ( '' === $host || ! self::indexnow_key_ok( $key ) ) {
			return array();
		}
		$list = array();
		foreach ( $urls as $u ) {
			$u = (string) $u;
			if ( strtolower( (string) parse_url( $u, PHP_URL_HOST ) ) === $host ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- runs without WordPress too.
				$list[ $u ] = true;
			}
		}
		if ( ! $list ) {
			return array();
		}
		return array(
			'host'        => $host,
			'key'         => $key,
			'keyLocation' => rtrim( $home, '/' ) . '/' . $key . '.txt',
			'urlList'     => array_slice( array_keys( $list ), 0, 10000 ),
		);
	}
}
