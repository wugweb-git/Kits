<?php
/**
 * The cache of the Overview's heavy boxes and of the Request indexing list.
 *
 * Why it exists (28 Nov 2026): the first Overview load after a deploy took 44 s on a site with 15,686 keywords and 294,656
 * observation rows, the second 1 s. The slow part is work that was only ever cached in a transient (the redirect map, the
 * Request indexing list, each box's own queries): a transient lives in the object cache, and a host that flushes that cache
 * on a file update (or an expired entry) makes the next viewer pay for all of it in one request.
 *
 * Here a box's finished parts are kept in a plain option (autoload off), so a flushed object cache costs one cheap option
 * read, not a rebuild. An entry is valid while its token matches (the stored data did not change: the run log, the entered
 * Search Console totals, the numbers, the newest post change) and it is under 12 hours old. The token has no plugin
 * version and no file time in it, so a plugin update does not invalidate anything; a run (daily, or Run now) does, by
 * changing the run log. The twice-daily Dashboard job (insightweb-dashboard.php) and the one after the daily import
 * build the entries again in the background, so a viewer rarely meets a cold box.
 *
 * Nothing stored is changed: the cache holds a copy of what the box would draw, never data.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_CACHE_PREFIX = 'aw_si_cache_';
const INSIGHTWEB_CACHE_TTL    = 12 * HOUR_IN_SECONDS;

/**
 * The boxes whose parts are cached: the ones that aggregate the observation table or look pages up. The others read the
 * keyword table only (a few milliseconds, and the owner's priority edits show at once) or have a user-dependent
 * output (setup).
 *
 * @return string[] Box keys.
 */
function insightweb_cache_boxes(): array {
	return array( 'rising-week', 'ai', 'referrers', 'campaigns', 'nf', 'index', 'request', 'gsc-types', 'clarity', 'site-search', 'crawl', 'bing-crawl' );
}

/**
 * Whether a stored entry can be served: same token, written under $ttl seconds ago, not from the future.
 *
 * @param mixed  $entry Stored value: array( at, token, data ).
 * @param string $token The token the data is wanted under.
 * @param int    $now   Unix time now.
 * @param int    $ttl   Seconds an entry lives.
 */
function insightweb_cache_valid( $entry, string $token, int $now, int $ttl = INSIGHTWEB_CACHE_TTL ): bool {
	return is_array( $entry )
		&& isset( $entry['at'], $entry['token'] )
		&& array_key_exists( 'data', $entry )
		&& $entry['token'] === $token
		&& (int) $entry['at'] <= $now
		&& (int) $entry['at'] > $now - $ttl;
}

/**
 * The token of the stored data: changes when a run logs anything, when the entered Search Console totals or the
 * numbers change, or when any post changes (pages the boxes link to). Not the plugin version, not a file time.
 *
 * @param array $parts The values it stands for (insightweb_cache_token_parts()).
 */
function insightweb_cache_token_of( array $parts ): string {
	return md5( (string) wp_json_encode( $parts ) );
}

/** The values the token stands for. */
function insightweb_cache_token_parts(): array {
	return array(
		'runs'     => get_option( defined( 'INSIGHTWEB_SI_RUNS' ) ? INSIGHTWEB_SI_RUNS : 'aw_si_runs', array() ),
		'coverage' => get_option( 'aw_si_gsc_coverage', array() ),
		'numbers'  => function_exists( 'insightweb_si_settings_saved' ) ? insightweb_si_settings_saved() : array(),
		'posts'    => function_exists( 'get_lastpostmodified' ) ? (string) get_lastpostmodified( 'gmt' ) : '',
		'db'       => defined( 'INSIGHTWEB_SI_DB_VERSION' ) ? INSIGHTWEB_SI_DB_VERSION : '',
		'locale'   => function_exists( 'determine_locale' ) ? determine_locale() : '',
	);
}

/**
 * The cached value for a name, or null. A miss or a stale entry gives null.
 *
 * @param string $name Cache name.
 * @return mixed|null
 */
function insightweb_cache_get( string $name ) {
	$entry = get_option( INSIGHTWEB_CACHE_PREFIX . $name, null );
	if ( ! insightweb_cache_valid( $entry, insightweb_cache_token_of( insightweb_cache_token_parts() ), time() ) ) {
		return null;
	}
	return $entry['data'];
}

/**
 * Keep a value under the current token (an option, autoload off: it survives an object cache flush).
 *
 * @param string $name Cache name.
 * @param mixed  $data The value (arrays and strings).
 */
function insightweb_cache_set( string $name, $data ): void {
	update_option(
		INSIGHTWEB_CACHE_PREFIX . $name,
		array(
			'at'    => time(),
			'token' => insightweb_cache_token_of( insightweb_cache_token_parts() ),
			'data'  => $data,
		),
		false
	);
}

/** Forget every cached entry (Delete data, and a hand-made change a token cannot see). */
function insightweb_cache_flush(): void {
	foreach ( insightweb_cache_boxes() as $key ) {
		delete_option( INSIGHTWEB_CACHE_PREFIX . 'box_' . $key );
	}
	delete_option( INSIGHTWEB_CACHE_PREFIX . 'request_10' );
}

/**
 * One box's parts: from the cache when it is a cached box and the entry is valid, else worked out now (and kept).
 *
 * @param string   $key      Box key.
 * @param callable $callback The box's own function (it echoes).
 * @return array[] The parts (insightweb_html_blocks()).
 */
function insightweb_box_blocks( string $key, callable $callback ): array {
	$cached_box = in_array( $key, insightweb_cache_boxes(), true );
	if ( $cached_box ) {
		$hit = insightweb_cache_get( 'box_' . $key );
		if ( is_array( $hit ) ) {
			return $hit;
		}
	}
	ob_start();
	call_user_func( $callback );
	$blocks = insightweb_html_blocks( (string) ob_get_clean() );
	if ( $cached_box ) {
		insightweb_cache_set( 'box_' . $key, $blocks );
	}
	return $blocks;
}

/**
 * Build every cached box and the Request indexing list again, in the background (the twice-daily Dashboard job and the
 * one after the daily import). Each box is separate: one that fails leaves the others built.
 */
function insightweb_boxes_warm(): void {
	if ( get_option( 'aw_si_off' ) || ! function_exists( 'insightweb_si_overview_boxes' ) || ! function_exists( 'insightweb_si_ready' ) || ! insightweb_si_ready() ) {
		return;
	}
	if ( function_exists( 'insightweb_si_request_build' ) ) {
		try {
			insightweb_cache_set( 'request_10', insightweb_si_request_build( 10 ) );
		} catch ( Throwable $e ) { // A failed build keeps the old entry; the next view builds it.
			unset( $e );
		}
	}
	$boxes = insightweb_si_overview_boxes();
	foreach ( insightweb_cache_boxes() as $key ) {
		if ( ! isset( $boxes[ $key ] ) || ! is_callable( $boxes[ $key ][1] ) ) {
			continue;
		}
		try {
			ob_start();
			call_user_func( $boxes[ $key ][1] );
			insightweb_cache_set( 'box_' . $key, insightweb_html_blocks( (string) ob_get_clean() ) );
		} catch ( Throwable $e ) {
			if ( ob_get_level() > 0 ) {
				ob_end_clean();
			}
			unset( $e );
		}
	}
}
add_action( 'insightweb_dash_build', 'insightweb_boxes_warm', 20 ); // After the counts, in the same background request.
