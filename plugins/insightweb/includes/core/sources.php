<?php
/**
 * Phase 2 sources (plan §5.1, §5.2, §5.5): their entries in the run log and Site Health, their schedule (site time), how the
 * rollup keeps their monthly values, and the redirect map that counts an old address as the page it redirects to.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter(
	'insightweb_si_sources',
	function ( $s ) {
		$s['ga4'] = array(
			'label' => __( 'GA4 (Site Kit)', 'insightweb' ),
			'every' => DAY_IN_SECONDS,
		);
		$s['psi'] = array(
			'label' => __( 'PageSpeed (Site Kit)', 'insightweb' ),
			'every' => WEEK_IN_SECONDS,
		);
		if ( insightweb_si_clarity_on() ) { // Listed only once the owner has added the token, so it never shows as late before.
			$s['clarity'] = array(
				'label' => __( 'Clarity', 'insightweb' ),
				'every' => DAY_IN_SECONDS,
			);
		}
		return $s;
	}
);

// Monthly rows keep the last value of rates, scores and notes (sums would mean nothing); counts are summed.
add_filter(
	'insightweb_si_last_value_metrics',
	function ( $last ) {
		// Lab figures, then Chrome's 28-day real-user figures for the page (field-*) and the site (site-*).
		foreach ( array( 'score', 'lcp', 'tbt', 'cls', 'field-lcp', 'field-inp', 'field-cls', 'site-lcp', 'site-inp', 'site-cls' ) as $m ) {
			$last[] = 'psi:' . $m . '-mobile';
			$last[] = 'psi:' . $m . '-desktop';
		}
		foreach ( array( 'scroll', 'rage', 'dead', 'quickback', 'jserror', 'flag' ) as $m ) {
			$last[] = 'clarity:' . $m;
		}
		$last[] = 'psi:flag';
		$last[] = 'clarity-note:note';
		return $last;
	}
);

/** Days the daily figures are kept before they become monthly totals (RankWeb → Settings, INSIGHTWEB_SI_KEEP_DAYS). */
function insightweb_si_keep_days(): int {
	return max( 1, defined( 'INSIGHTWEB_SI_KEEP_DAYS' ) ? (int) INSIGHTWEB_SI_KEEP_DAYS : 90 );
}

/** Cron hooks of every Search Insights job, for scheduling, Delete data and deactivation. */
function insightweb_si_cron_hooks(): array {
	return (array) apply_filters( 'insightweb_si_cron_hooks', array( 'insightweb_daily', 'insightweb_rollup', INSIGHTWEB_SI_GA4_CRON, INSIGHTWEB_SI_ADSENSE_CRON, INSIGHTWEB_SI_PSI_CRON, INSIGHTWEB_SI_PSI_MORE, INSIGHTWEB_SI_CLARITY_CRON, INSIGHTWEB_SI_CLARITY_RETRY, INSIGHTWEB_SI_BING_CRON, 'insightweb_ai_spend_daily', 'insightweb_gsc_branded_daily', 'insightweb_index_recheck_daily', 'insightweb_meta_organic_daily', 'insightweb_reader_run', 'insightweb_fetch_favicons' ) );
}

add_action(
	'init',
	function () {
		if ( get_option( 'insightweb_off' ) ) {
			return;
		}
		$tz = wp_timezone();
		if ( ! wp_next_scheduled( INSIGHTWEB_SI_GA4_CRON ) ) {
			wp_schedule_event( ( new DateTimeImmutable( 'tomorrow 07:20', $tz ) )->getTimestamp(), 'daily', INSIGHTWEB_SI_GA4_CRON );
		}
		if ( ! wp_next_scheduled( INSIGHTWEB_SI_ADSENSE_CRON ) ) {
			wp_schedule_event( ( new DateTimeImmutable( 'tomorrow 07:40', $tz ) )->getTimestamp(), 'daily', INSIGHTWEB_SI_ADSENSE_CRON );
		}
		if ( ! wp_next_scheduled( INSIGHTWEB_SI_PSI_CRON ) ) {
			wp_schedule_event( ( new DateTimeImmutable( 'next sunday 06:00', $tz ) )->getTimestamp(), 'weekly', INSIGHTWEB_SI_PSI_CRON );
		}
		if ( insightweb_si_clarity_on() && ! wp_next_scheduled( INSIGHTWEB_SI_CLARITY_CRON ) ) {
			wp_schedule_event( insightweb_si_clarity_next_slot( new DateTimeImmutable( 'now', $tz ) ), 'daily', INSIGHTWEB_SI_CLARITY_CRON ); // A14: 00:10 on the site's clock.
		}
	}
);

/**
 * Old addresses and where they lead now: active Rank Math redirections with an exact source, and posts' old slugs.
 * Cached for 12 hours. Keys have no trailing slash, so /old and /old/ both match.
 *
 * @return array<string, string> old path => new path.
 */
function insightweb_si_redirect_map(): array {
	$map = get_transient( 'insightweb_redirects' );
	$src = get_transient( 'insightweb_redirects_src' );
	if ( is_array( $map ) && is_array( $src ) ) {
		return $map;
	}
	global $wpdb;
	$map   = array();
	$src   = array(); // old path => how it was found: 'rank-math' or 'old-slug' (insightweb_si_redirect_sources())
	$table = $wpdb->prefix . 'rank_math_redirections';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT sources, url_to FROM %i WHERE status = 'active' AND header_code IN (301, 302, 307, 308)", $table ) ) as $r ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$to = insightweb_si_page_key( (string) $r->url_to );
			foreach ( (array) maybe_unserialize( $r->sources ) as $s ) {
				if ( 'exact' === ( $s['comparison'] ?? '' ) && '' !== (string) ( $s['pattern'] ?? '' ) && '' !== $to ) {
					$map[ '/' . trim( (string) $s['pattern'], '/' ) ] = $to;
					$src[ '/' . trim( (string) $s['pattern'], '/' ) ] = 'rank-math';
				}
			}
		}
	}
	// Old slugs WordPress itself redirects (wp_old_slug_redirect): the same path with the old slug.
	$old = $wpdb->get_results( "SELECT m.post_id, m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_status = 'publish' WHERE m.meta_key = '_wp_old_slug' LIMIT 5000" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	// One query for the posts (and their terms, a permalink with %category% needs them) instead of one per row: up to 5,000 rows.
	_prime_post_caches( array_values( array_unique( array_map( 'intval', wp_list_pluck( (array) $old, 'post_id' ) ) ) ), true, false );
	foreach ( (array) $old as $r ) {
		$now  = insightweb_si_object_path( 'post', (int) $r->post_id );
		$slug = basename( untrailingslashit( $now ) );
		if ( '' !== $now && '' !== $slug && (string) $r->meta_value !== $slug ) {
			$map[ substr( untrailingslashit( $now ), 0, -strlen( $slug ) ) . $r->meta_value ] = $now;
			$src[ substr( untrailingslashit( $now ), 0, -strlen( $slug ) ) . $r->meta_value ] = 'old-slug';
		}
	}
	set_transient( 'insightweb_redirects', $map, 12 * HOUR_IN_SECONDS );
	set_transient( 'insightweb_redirects_src', $src, 12 * HOUR_IN_SECONDS );
	return $map;
}

/**
 * Where each old address in insightweb_si_redirect_map() came from: 'rank-math' (an active exact Rank Math redirection) or
 * 'old-slug' (a post's previous slug). Read with the map, from the same cache.
 *
 * @return array<string, string> old path => 'rank-math' | 'old-slug'.
 */
function insightweb_si_redirect_sources(): array {
	insightweb_si_redirect_map();
	$src = get_transient( 'insightweb_redirects_src' );
	return is_array( $src ) ? $src : array();
}

/**
 * Active Rank Math redirections with a regex source, in their order. Cached for 12 hours like the exact map.
 *
 * @return array<int, array{0: string, 1: string}> [PHP pattern, target path with $1 …].
 */
function insightweb_si_redirect_rules(): array {
	$rules = get_transient( 'insightweb_redirects_rx' );
	if ( is_array( $rules ) ) {
		return $rules;
	}
	global $wpdb;
	$rules = array();
	$table = $wpdb->prefix . 'rank_math_redirections';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT sources, url_to FROM %i WHERE status = 'active' AND header_code IN (301, 302, 307, 308) AND sources LIKE %s ORDER BY id", $table, '%' . $wpdb->esc_like( 'regex' ) . '%' ) ) as $r ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$to = insightweb_si_page_key( (string) $r->url_to );
			foreach ( (array) maybe_unserialize( $r->sources ) as $s ) {
				$pattern = (string) ( $s['pattern'] ?? '' );
				// Rank Math matches the path without its leading slash; "ignore case" is the source's own option.
				$rx = '@' . str_replace( '@', '\\@', $pattern ) . '@' . ( 'case' === ( $s['ignore'] ?? '' ) ? 'i' : '' );
				// A pattern PHP cannot compile is skipped here, so the lookups never hit it.
				if ( 'regex' === ( $s['comparison'] ?? '' ) && '' !== $pattern && '' !== $to && false !== @preg_match( $rx, '' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an invalid pattern only returns false.
					$rules[] = array( $rx, $to );
				}
			}
		}
	}
	set_transient( 'insightweb_redirects_rx', $rules, 12 * HOUR_IN_SECONDS );
	return $rules;
}

/**
 * Where an address leads now: its redirect target (following up to 5 hops), or the address itself. Exact redirections
 * and old slugs come first, then regex redirections ($1 … filled from the match).
 *
 * @param string $path Site path.
 */
function insightweb_si_final_path( string $path ): string {
	static $map   = null;
	static $rules = null;
	if ( null === $map ) {
		$map   = insightweb_si_redirect_map();
		$rules = insightweb_si_redirect_rules();
	}
	$seen = array();
	$key  = untrailingslashit( $path );
	$hops = 0;
	while ( '' !== $key && ! isset( $seen[ $key ] ) && $hops < 5 ) {
		$seen[ $key ] = true;
		$next         = $map[ $key ] ?? '';
		if ( '' === $next ) {
			$subject = trim( $key, '/' );
			foreach ( $rules as $rule ) {
				if ( @preg_match( $rule[0], $subject, $m ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- checked when cached; false means no match.
					$next = preg_replace_callback(
						'/\$(\d)/',
						function ( $d ) use ( $m ) {
							return trim( (string) ( $m[ (int) $d[1] ] ?? '' ), '/' );
						},
						$rule[1]
					);
					$next = (string) preg_replace( '#/{2,}#', '/', $next );
					break;
				}
			}
		}
		if ( '' === $next ) {
			break;
		}
		++$hops;
		$path = $next;
		$key  = untrailingslashit( $path );
	}
	return $path;
}

// The old Search demand screen (removed 25 Oct 2026): the one-time clean-up of its daily job and stored figures ran and
// was removed (audit item 16, flag confirmed on live 25 Oct 2026; see git history).
