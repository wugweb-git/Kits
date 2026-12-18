<?php
/**
 * Server tab, daily checks (owner, 3 Nov 2026), in place of numbers typed from hPanel. Nothing is entered by hand.
 *
 * - Speed: PageSpeed Insights performance (0–100) of the home page, mobile and desktop, once a day, through the same
 *   free call as the weekly run (psi.php: Site Kit's module, else the public API with the free INSIGHTWEB_PSI_KEY). Each
 *   strategy is its own cron event, as one call can take up to 40 seconds.
 * - AI visibility: the site asks itself, once a day, for the items hPanel scores. Score = items passed / items × 100.
 *   1. robots.txt has a Content-Signal line.
 *   2. robots.txt does not block the AI crawlers (their own group, else User-agent: *).
 *   3. The home page answers Markdown to Accept: text/markdown.
 *   4. The site script with the WebMCP tools is on the home page.
 *   5. The home page's JSON-LD decodes and has one Organization node with the site's @id, name and URL.
 *   6. llms.txt answers with text.
 *   The home page is asked with a query string, so the CDN's cached copy is not the one checked.
 * - Stored in option insightweb_srv_checks (Ymd => speed, ai), every day kept.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_SI_CHK_SPEED = 'insightweb_srv_speed';
const INSIGHTWEB_SI_CHK_AI    = 'insightweb_srv_ai';

/**
 * Store one day's result.
 *
 * @param string $part  speed or ai.
 * @param array  $value What to keep.
 */
function insightweb_si_chk_put( string $part, array $value ): void {
	$all = get_option( 'insightweb_srv_checks', array() );
	$all = is_array( $all ) ? $all : array();
	$ymd = wp_date( 'Ymd' );

	$all[ $ymd ]          = (array) ( $all[ $ymd ] ?? array() );
	$all[ $ymd ][ $part ] = 'speed' === $part ? array_merge( (array) ( $all[ $ymd ]['speed'] ?? array() ), $value ) : $value;
	krsort( $all );
	update_option( 'insightweb_srv_checks', $all, false );
}

/** The daily step: the checks, each in its own run a few minutes apart. */
function insightweb_si_chk_daily(): void {
	if ( ! wp_next_scheduled( INSIGHTWEB_SI_CHK_AI ) ) {
		wp_schedule_single_event( time() + 60, INSIGHTWEB_SI_CHK_AI );
	}
	foreach ( array(
		'mobile'  => 180,
		'desktop' => 480,
	) as $strategy => $in ) {
		if ( ! wp_next_scheduled( INSIGHTWEB_SI_CHK_SPEED, array( $strategy ) ) ) {
			wp_schedule_single_event( time() + $in, INSIGHTWEB_SI_CHK_SPEED, array( $strategy ) );
		}
	}
}
/**
 * The WebMCP script address from the home page as one absolute http(s) address, or '' when it is not one. A relative or
 * protocol-relative address is resolved against the home address. Pure.
 *
 * @param string $addr Address as found in the page.
 * @param string $home The site's home address.
 */
function insightweb_si_chk_script_url( string $addr, string $home ): string {
	$addr = trim( $addr );
	$base = wp_parse_url( $home );
	if ( '' === $addr || ! is_array( $base ) || empty( $base['host'] ) ) {
		return '';
	}
	$scheme = strtolower( (string) ( $base['scheme'] ?? 'https' ) );
	$origin = $scheme . '://' . $base['host'] . ( isset( $base['port'] ) ? ':' . $base['port'] : '' );
	if ( 0 === strpos( $addr, '//' ) ) {
		$url = $scheme . ':' . $addr;
	} elseif ( preg_match( '#^[a-z][a-z0-9+.\-]*:#i', $addr ) ) {
		$url = $addr;
	} elseif ( 0 === strpos( $addr, '/' ) ) {
		$url = $origin . $addr;
	} else {
		$url = $origin . '/' . $addr;
	}
	$p = wp_parse_url( $url );
	return is_array( $p ) && ! empty( $p['host'] ) && in_array( strtolower( (string) ( $p['scheme'] ?? '' ) ), array( 'http', 'https' ), true ) ? $url : '';
}

/**
 * How the WebMCP script is fetched: 'same' (its host and port are the site's: fetched as before, so local and intranet sites
 * keep working), 'safe' (another host: fetched with wp_safe_remote_get) or 'skip' (not an http or https address). Pure.
 *
 * @param string $addr Address as found in the page.
 * @param string $home The site's home address.
 */
function insightweb_si_chk_script_mode( string $addr, string $home ): string {
	$url = insightweb_si_chk_script_url( $addr, $home );
	if ( '' === $url ) {
		return 'skip';
	}
	$port = static function ( array $p ): int {
		return isset( $p['port'] ) ? (int) $p['port'] : ( 'http' === strtolower( (string) ( $p['scheme'] ?? '' ) ) ? 80 : 443 );
	};
	$a = wp_parse_url( $url );
	$h = wp_parse_url( $home );
	return strtolower( (string) $a['host'] ) === strtolower( (string) ( $h['host'] ?? '' ) ) && $port( $a ) === $port( (array) $h ) ? 'same' : 'safe';
}

add_action( INSIGHTWEB_SI_CRON_DAILY, 'insightweb_si_chk_daily', 22 );
add_filter( 'insightweb_si_cron_hooks', fn( $h ) => array_merge( (array) $h, array( INSIGHTWEB_SI_CHK_SPEED, INSIGHTWEB_SI_CHK_AI ) ) );

add_action(
	INSIGHTWEB_SI_CHK_SPEED,
	function ( $strategy ) {
		$strategy = 'desktop' === $strategy ? 'desktop' : 'mobile';
		if ( ! function_exists( 'insightweb_si_psi_call' ) ) {
			return;
		}
		$fig = insightweb_si_psi_call( '/', $strategy );
		insightweb_si_chk_put( 'speed', array( $strategy => is_wp_error( $fig ) ? null : (int) $fig['score'] ) );
	}
);

/**
 * A page of the site, fresh (not the CDN's copy).
 *
 * @param string $path   Path.
 * @param array  $headers Request headers.
 * @param bool   $fresh  Add a query string.
 * @return array{code:int,type:string,body:string}
 */
function insightweb_si_chk_fetch( string $path, array $headers = array(), bool $fresh = false ): array {
	$url = home_url( $path );
	$url = $fresh ? add_query_arg( 'insightweb_check', time(), $url ) : $url;
	$r   = wp_remote_get(
		$url,
		array(
			'timeout' => 20,
			'headers' => $headers,
		)
	);
	return array(
		'code' => is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r ),
		'type' => is_wp_error( $r ) ? '' : (string) wp_remote_retrieve_header( $r, 'content-type' ),
		'body' => is_wp_error( $r ) ? '' : (string) wp_remote_retrieve_body( $r ),
	);
}

/**
 * Whether robots.txt blocks a crawler from the whole site (its own group, else User-agent: *).
 *
 * @param string $txt robots.txt.
 * @param string $bot Crawler name.
 */
function insightweb_si_chk_robots_blocks( string $txt, string $bot ): bool {
	$groups = array();
	$agents = array();
	$rules  = false;
	foreach ( preg_split( '/\R/', $txt ) as $line ) {
		$line = trim( (string) preg_replace( '/#.*$/', '', $line ) );
		if ( ! preg_match( '/^([A-Za-z-]+)\s*:\s*(.*)$/', $line, $m ) ) {
			continue;
		}
		$k = strtolower( $m[1] );
		if ( 'user-agent' === $k ) {
			if ( $rules ) {
				$agents = array();
				$rules  = false;
			}
			$agents[] = strtolower( trim( $m[2] ) );
			continue;
		}
		$rules = true;
		foreach ( $agents as $a ) {
			$groups[ $a ][] = array( $k, trim( $m[2] ) );
		}
	}
	$use = $groups[ strtolower( $bot ) ] ?? ( $groups['*'] ?? array() );
	foreach ( $use as $r ) {
		if ( 'disallow' === $r[0] && '/' === $r[1] ) {
			return true;
		}
	}
	return false;
}

add_action(
	INSIGHTWEB_SI_CHK_AI,
	function () {
		$robots = insightweb_si_chk_fetch( '/robots.txt' );
		$home   = insightweb_si_chk_fetch( '/', array(), true );
		$md     = insightweb_si_chk_fetch( '/', array( 'Accept' => 'text/markdown' ), true );
		$llms   = insightweb_si_chk_fetch( '/llms.txt' );

		$blocked = array();
		foreach ( array( 'GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'ClaudeBot', 'Claude-SearchBot', 'Claude-User', 'PerplexityBot', 'Perplexity-User', 'Google-Extended', 'Applebot-Extended' ) as $bot ) {
			if ( 200 !== $robots['code'] || insightweb_si_chk_robots_blocks( $robots['body'], $bot ) ) {
				$blocked[] = $bot;
			}
		}

		$webmcp = false;
		// The script that registers the site's WebMCP tools: a site names its own with the filter insightweb_webmcp_script_pattern (the regex has one group, the address).
		$webmcp_rx = (string) apply_filters( 'insightweb_webmcp_script_pattern', '#<script[^>]+src="([^"]*webmcp[^"]*)"#' );
		if ( '' !== $webmcp_rx && preg_match( $webmcp_rx, $home['body'], $m ) ) {
			$addr   = html_entity_decode( $m[1] );
			$how    = insightweb_si_chk_script_mode( $addr, home_url() );
			$js     = 'skip' === $how ? '' : ( 'same' === $how ? wp_remote_get( insightweb_si_chk_script_url( $addr, home_url() ), array( 'timeout' => 20 ) ) : wp_safe_remote_get( insightweb_si_chk_script_url( $addr, home_url() ), array( 'timeout' => 20 ) ) ); // another host: the safe call, which refuses private addresses
			$js     = is_wp_error( $js ) || '' === $js ? '' : (string) wp_remote_retrieve_body( $js );
			$webmcp = false !== strpos( $js, 'modelContext' ) && false !== strpos( $js, 'registerTool' );
		}

		$org = false;
		if ( preg_match_all( '#<script[^>]+type="application/ld\+json"[^>]*>(.*?)</script>#s', $home['body'], $mm ) ) {
			$ok    = true;
			$found = 0;
			foreach ( $mm[1] as $block ) {
				$d = json_decode( $block, true );
				if ( ! is_array( $d ) ) {
					$ok = false;
					continue;
				}
				foreach ( isset( $d['@graph'] ) ? (array) $d['@graph'] : array( $d ) as $node ) {
					$type = (array) ( $node['@type'] ?? array() );
					if ( in_array( 'Organization', $type, true ) && home_url( '/#organization' ) === ( $node['@id'] ?? '' ) && ! empty( $node['name'] ) && ! empty( $node['url'] ) ) {
						++$found;
					}
				}
			}
			$org = $ok && 1 === $found;
		}

		$items = array(
			'content_signal' => 200 === $robots['code'] && (bool) preg_match( '/^\s*Content-Signal\s*:/mi', $robots['body'] ),
			'ai_allowed'     => ! $blocked,
			'markdown'       => 200 === $md['code'] && 0 === stripos( $md['type'], 'text/markdown' ) && 0 === strpos( ltrim( $md['body'] ), '# ' ),
			'webmcp'         => $webmcp,
			'organization'   => $org,
			'llms'           => 200 === $llms['code'] && '' !== trim( $llms['body'] ) && 0 === stripos( $llms['type'], 'text/' ),
		);
		insightweb_si_chk_put(
			'ai',
			array(
				'items'   => $items,
				'blocked' => $blocked,
				'score'   => (int) round( 100 * count( array_filter( $items ) ) / count( $items ) ),
			)
		);
	}
);

/** Item labels. */
function insightweb_si_chk_labels(): array {
	return array(
		'content_signal' => __( 'robots.txt has a Content-Signal line', 'insightweb' ),
		'ai_allowed'     => __( 'robots.txt lets the AI crawlers in', 'insightweb' ),
		'markdown'       => __( 'Markdown answered for Accept: text/markdown', 'insightweb' ),
		'webmcp'         => __( 'WebMCP tools on the home page', 'insightweb' ),
		'organization'   => __( 'Organization JSON-LD valid', 'insightweb' ),
		'llms'           => __( 'llms.txt present', 'insightweb' ),
	);
}

/** The checks section of the Server tab: the last 7 days, and the newest AI check item by item. */
function insightweb_si_chk_section(): void {
	$all = get_option( 'insightweb_srv_checks', array() );
	$all = is_array( $all ) ? $all : array();
	krsort( $all );
	echo '<h2>' . esc_html__( 'Speed and AI visibility', 'insightweb' ) . '</h2>';
	echo '<p class="description">' . esc_html__( 'Checked every morning: PageSpeed performance of the home page, and the site asking itself for the AI visibility items.', 'insightweb' ) . '</p>';
	if ( ! $all ) {
		echo '<p>' . esc_html__( 'The first check runs tomorrow morning.', 'insightweb' ) . '</p>';
		return;
	}
	$cell  = fn( $v ) => null === $v || '' === $v ? insightweb_missing( 'not_yet' ) : number_format_i18n( (int) $v );
	$raw   = fn( $v ) => null === $v || '' === $v ? -1 : (int) $v;
	$cells = array();
	foreach ( array_slice( $all, 0, 7, true ) as $ymd => $d ) {
		$t       = strtotime( (string) $ymd );
		$cells[] = array(
			'day'     => esc_html( $t ? wp_date( 'j M Y', $t ) : (string) $ymd ),
			'mobile'  => esc_html( $cell( $d['speed']['mobile'] ?? null ) ),
			'desktop' => esc_html( $cell( $d['speed']['desktop'] ?? null ) ),
			'ai'      => esc_html( $cell( $d['ai']['score'] ?? null ) ),
			'_sort'   => array(
				'day'     => (string) $ymd,
				'mobile'  => $raw( $d['speed']['mobile'] ?? null ),
				'desktop' => $raw( $d['speed']['desktop'] ?? null ),
				'ai'      => $raw( $d['ai']['score'] ?? null ),
			),
		);
	}
	insightweb_si_simple_table(
		'speed-checks',
		array(
			'day'     => esc_html__( 'Day', 'insightweb' ),
			'mobile'  => esc_html__( 'Speed, mobile', 'insightweb' ),
			'desktop' => esc_html__( 'Speed, desktop', 'insightweb' ),
			'ai'      => esc_html__( 'AI visibility', 'insightweb' ),
		),
		$cells,
		array(
			'sortable' => array(
				'day'     => true,
				'mobile'  => true,
				'desktop' => true,
				'ai'      => true,
			),
		)
	);
	$last = null;
	foreach ( $all as $d ) {
		if ( isset( $d['ai']['items'] ) ) {
			$last = $d['ai'];
			break;
		}
	}
	if ( $last ) {
		echo '<ul>';
		foreach ( insightweb_si_chk_labels() as $k => $label ) {
			$pass = ! empty( $last['items'][ $k ] );
			$more = 'ai_allowed' === $k && ! empty( $last['blocked'] ) ? ' (' . implode( ', ', (array) $last['blocked'] ) . ')' : '';
			echo '<li>' . esc_html( ( $pass ? __( 'Pass', 'insightweb' ) : __( 'Fail', 'insightweb' ) ) . ': ' . $label . $more ) . '</li>';
		}
		echo '</ul>';
	}
}
