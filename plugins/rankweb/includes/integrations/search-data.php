<?php
/**
 * Google Search Console data for RankWeb, from whatever the site already has. RankWeb holds no Google key and makes no
 * Google connection of its own; it reads, in this order (owner, 19 Dec 2026: "rankmath can save both GSC and GA4 ... and
 * rankweb can take from them"):
 *
 *   1. InsightWeb (Search Insights), when it is active and has data: its own tables, read only.
 *   2. Rank Math's Analytics, when Rank Math is connected to Google: its tables rank_math_analytics_gsc (queries per page)
 *      and rank_math_analytics_inspections (Google's URL Inspection), read only. Rank Math stores pages as paths.
 *   3. Site Kit by Google, when its Search Console module is connected: a searchanalytics request through Site Kit's own
 *      module, run as that module's owner (RankWeb never reads Site Kit's tokens), kept for 12 hours per page.
 *
 * With none of them, the screens say what to connect (rankweb_search_source_status()). Core Web Vitals stay InsightWeb's
 * only: neither Rank Math nor Site Kit stores them per page.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Whether a table of this site exists (a table found is remembered for the request; a missing one is asked again). */
function rankweb_search_table_exists( string $table ): bool {
	static $seen = array();
	if ( empty( $seen[ $table ] ) ) {
		global $wpdb;
		$seen[ $table ] = $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	return $seen[ $table ];
}

/** Whether Rank Math's Analytics has Search Console rows to read. */
function rankweb_search_rank_math_ready(): bool {
	if ( ! defined( 'RANK_MATH_VERSION' ) ) {
		return false;
	}
	global $wpdb;
	$t = $wpdb->prefix . 'rank_math_analytics_gsc';
	if ( ! rankweb_search_table_exists( $t ) ) {
		return false;
	}
	$has = get_transient( 'rankweb_search_rm_rows' );
	if ( false === $has ) {
		$has = $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i LIMIT 1', $t ) ) ? 'yes' : 'no'; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		set_transient( 'rankweb_search_rm_rows', $has, HOUR_IN_SECONDS );
	}
	return 'yes' === $has;
}

/** Site Kit's Search Console module settings, when it is connected (an owner and a property). */
function rankweb_search_site_kit_settings(): array {
	if ( ! defined( 'GOOGLESITEKIT_VERSION' ) && ! class_exists( '\Google\Site_Kit\Plugin' ) ) {
		return array();
	}
	$s = get_option( 'googlesitekit_search-console_settings' );
	return is_array( $s ) && ! empty( $s['ownerID'] ) && ! empty( $s['propertyID'] ) && get_userdata( (int) $s['ownerID'] ) ? $s : array();
}

/**
 * Where RankWeb reads Search Console from: 'insightweb', 'rankmath', 'sitekit' or '' (none).
 * The filter rankweb_search_source can pick another (or '' to read none).
 */
function rankweb_search_source(): string {
	$src = '';
	if ( function_exists( 'insightweb_si_ready' ) && insightweb_si_ready() ) {
		$src = 'insightweb';
	} elseif ( rankweb_search_rank_math_ready() ) {
		$src = 'rankmath';
	} elseif ( rankweb_search_site_kit_settings() ) {
		$src = 'sitekit';
	}
	return (string) apply_filters( 'rankweb_search_source', $src );
}

/**
 * The source in words, for the screens: { source, label, icon (the service's logo markup), next } where next is the
 * step to take when there is no source ('' when there is one).
 */
function rankweb_search_source_status(): array {
	$src    = rankweb_search_source();
	$labels = array(
		'insightweb' => __( 'InsightWeb', 'rankweb' ),
		'rankmath'   => __( 'Rank Math Analytics', 'rankweb' ),
		'sitekit'    => __( 'Site Kit by Google', 'rankweb' ),
	);
	$next = '';
	if ( '' === $src ) {
		if ( defined( 'RANK_MATH_VERSION' ) ) {
			$next = __( 'Connect Google in Rank Math → General Settings → Analytics, or connect Search Console in Site Kit.', 'rankweb' );
		} elseif ( defined( 'GOOGLESITEKIT_VERSION' ) || class_exists( '\Google\Site_Kit\Plugin' ) ) {
			$next = __( 'Connect Search Console in Site Kit → Settings.', 'rankweb' );
		} else {
			$next = __( 'Install InsightWeb, Rank Math or Site Kit by Google and connect Search Console.', 'rankweb' );
		}
	}
	$label = $labels[ $src ] ?? '';
	return array(
		'source' => $src,
		'label'  => $label,
		'icon'   => '' !== $src && function_exists( 'rankweb_brand_icon' ) ? rankweb_brand_icon( $src, 'source', '', $label ) : '', // the service's logo (owner rule: a logo beside every brand), cleaned to an svg/img allowlist
		'next'   => $next,
	);
}

/** A post's path on this site, as Search Console tools store it ('' when it has none). */
function rankweb_search_path( int $post_id ): string {
	$url = (string) get_permalink( $post_id );
	if ( '' === $url ) {
		return '';
	}
	$path = (string) wp_parse_url( $url, PHP_URL_PATH );
	return '' === $path ? '/' : $path;
}

/**
 * The searches a page was shown for, newest $days days, most impressions first.
 *
 * @param int $post_id Post ID.
 * @param int $days    Days back.
 * @param int $limit   Rows.
 * @return array[] [ { query, clicks, impr, pos } ]
 */
function rankweb_search_queries( int $post_id, int $days = 28, int $limit = 15 ): array {
	$src  = rankweb_search_source();
	$path = rankweb_search_path( $post_id );
	if ( '' === $src || '' === $path ) {
		return array();
	}
	global $wpdb;
	$since = gmdate( 'Y-m-d', time() - $days * DAY_IN_SECONDS );
	$out   = array();
	if ( 'insightweb' === $src && function_exists( 'insightweb_si_object_path' ) && function_exists( 'insightweb_si_table' ) ) {
		$p = insightweb_si_object_path( 'post', $post_id );
		if ( '' === $p ) {
			return array();
		}
		$rows = (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Search Insights' own tables, read only.
			$wpdb->prepare(
				"SELECT k.label AS q, SUM( o.clicks ) AS clicks, SUM( o.impr ) AS impr, SUM( o.pos * o.impr ) / NULLIF( SUM( o.impr ), 0 ) AS pos FROM %i o JOIN %i k ON k.id = o.kw_id WHERE o.src = 'gsc' AND o.metric = 'qp' AND o.page_key = %s AND o.d >= %s GROUP BY o.kw_id ORDER BY impr DESC LIMIT %d",
				insightweb_si_table( 'obs' ),
				insightweb_si_table( 'keywords' ),
				md5( $p ),
				$since,
				$limit
			)
		);
	} elseif ( 'rankmath' === $src ) {
		$paths = array_unique( array( $path, trailingslashit( $path ), untrailingslashit( $path ) ) );
		$in    = implode( ',', array_fill( 0, count( $paths ), '%s' ) );
		$rows  = (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Rank Math's own table, read only.
			$wpdb->prepare(
				"SELECT query AS q, SUM( clicks ) AS clicks, SUM( impressions ) AS impr, SUM( position * impressions ) / NULLIF( SUM( impressions ), 0 ) AS pos FROM %i WHERE page IN ($in) AND created >= %s GROUP BY query ORDER BY impr DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is placeholders only.
				array_merge( array( $wpdb->prefix . 'rank_math_analytics_gsc' ), array_values( $paths ), array( $since, $limit ) )
			)
		);
	} elseif ( 'sitekit' === $src ) {
		$rows = rankweb_search_site_kit_queries( (string) get_permalink( $post_id ), $since, $limit );
	} else {
		$rows = array();
	}
	foreach ( $rows as $r ) {
		$r     = (object) $r;
		$out[] = array(
			'query'  => (string) $r->q,
			'clicks' => (int) $r->clicks,
			'impr'   => (int) $r->impr,
			'pos'    => null === $r->pos ? null : round( (float) $r->pos, 1 ),
		);
	}
	return $out;
}

/**
 * One page's queries through Site Kit's Search Console module, as its owner, kept 12 hours.
 *
 * @param string $url   The page's full address.
 * @param string $since First date (Y-m-d).
 * @param int    $limit Rows.
 * @return array[] [ { q, clicks, impr, pos } ] (empty on any error)
 */
function rankweb_search_site_kit_queries( string $url, string $since, int $limit ): array {
	$key  = 'rankweb_sk_q_' . md5( $url . '|' . $since . '|' . $limit );
	$kept = get_transient( $key );
	if ( is_array( $kept ) ) {
		return $kept;
	}
	$rows = rankweb_search_site_kit_call(
		static function ( $module ) use ( $url, $since, $limit ) {
			return $module->get_data(
				'searchanalytics',
				array(
					'dimensions' => array( 'query' ),
					'startDate'  => $since,
					'endDate'    => gmdate( 'Y-m-d' ),
					'url'        => $url,
					'limit'      => $limit,
				)
			);
		}
	);
	$out = array();
	foreach ( is_array( $rows ) || $rows instanceof Traversable ? $rows : array() as $row ) {
		if ( is_object( $row ) && method_exists( $row, 'getKeys' ) ) {
			$out[] = array( 'q' => (string) ( $row->getKeys()[0] ?? '' ), 'clicks' => (int) $row->getClicks(), 'impr' => (int) $row->getImpressions(), 'pos' => (float) $row->getPosition() );
		} elseif ( is_array( $row ) ) {
			$out[] = array( 'q' => (string) ( $row['keys'][0] ?? '' ), 'clicks' => (int) ( $row['clicks'] ?? 0 ), 'impr' => (int) ( $row['impressions'] ?? 0 ), 'pos' => (float) ( $row['position'] ?? 0 ) );
		}
	}
	set_transient( $key, $out, 12 * HOUR_IN_SECONDS ); // an empty answer is kept too, so a failing call is not repeated on every view
	return $out;
}

/**
 * Run $callback( $module ) with Site Kit's Search Console module, built as its owner (Site Kit binds the Google client to
 * the current user when the module is built). Returns the callback's result, or null when Site Kit cannot be used.
 * Tests can supply a module with the rankweb_search_site_kit_module filter.
 *
 * @param callable $callback Receives the module.
 * @return mixed
 */
function rankweb_search_site_kit_call( callable $callback ) {
	$module = apply_filters( 'rankweb_search_site_kit_module', null );
	if ( is_object( $module ) ) {
		try {
			return $callback( $module );
		} catch ( Throwable $e ) {
			return null;
		}
	}
	$settings = rankweb_search_site_kit_settings();
	if ( ! $settings || ! class_exists( '\Google\Site_Kit\Core\Modules\Modules' ) || ! class_exists( '\Google\Site_Kit\Context' ) || ! defined( 'GOOGLESITEKIT_PLUGIN_MAIN_FILE' ) ) {
		return null;
	}
	$was = get_current_user_id();
	wp_set_current_user( (int) $settings['ownerID'] );
	try {
		$module = ( new \Google\Site_Kit\Core\Modules\Modules( new \Google\Site_Kit\Context( GOOGLESITEKIT_PLUGIN_MAIN_FILE ) ) )->get_module( 'search-console' );
		if ( method_exists( $module, 'is_connected' ) && ! $module->is_connected() ) {
			return null;
		}
		$r = $callback( $module );
		return is_wp_error( $r ) ? null : $r;
	} catch ( Throwable $e ) {
		return null;
	} finally {
		wp_set_current_user( $was );
	}
}

/**
 * Whether Google has the page indexed: true, false, or null when no source knows. InsightWeb's index states first, then
 * Rank Math's latest URL Inspection (PASS indexed; FAIL not; anything else unknown). Site Kit offers no URL Inspection.
 *
 * @param int $post_id Post ID.
 */
function rankweb_search_indexed( int $post_id ): ?bool {
	$src = rankweb_search_source();
	if ( 'insightweb' === $src && function_exists( 'insightweb_si_object_path' ) && function_exists( 'insightweb_si_index_states' ) ) {
		$p      = insightweb_si_object_path( 'post', $post_id );
		$states = '' !== $p ? (array) insightweb_si_index_states() : array();
		return isset( $states[ $p ] ) ? (bool) $states[ $p ][0] : null;
	}
	if ( ! defined( 'RANK_MATH_VERSION' ) ) {
		return null;
	}
	global $wpdb;
	$t    = $wpdb->prefix . 'rank_math_analytics_inspections';
	$path = rankweb_search_path( $post_id );
	if ( '' === $path || ! rankweb_search_table_exists( $t ) ) {
		return null;
	}
	$paths   = array_unique( array( $path, trailingslashit( $path ), untrailingslashit( $path ) ) );
	$in      = implode( ',', array_fill( 0, count( $paths ), '%s' ) );
	$verdict = (string) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Rank Math's own table, read only.
		$wpdb->prepare( "SELECT index_verdict FROM %i WHERE page IN ($in) ORDER BY created DESC LIMIT 1", array_merge( array( $t ), array_values( $paths ) ) ) // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is placeholders only.
	);
	return 'PASS' === $verdict ? true : ( 'FAIL' === $verdict ? false : null );
}

/**
 * Other published posts that Search Console shows for a phrase (Rank Math's table; InsightWeb is read by its own owner
 * map in focus-keywords.php). Up to $limit post IDs, excluding $not.
 *
 * @param string $phrase Search phrase.
 * @param int    $not    Post ID to leave out.
 * @param int    $limit  Rows.
 * @return int[]
 */
function rankweb_search_pages_for_phrase( string $phrase, int $not, int $limit = 5 ): array {
	if ( 'rankmath' !== rankweb_search_source() || '' === trim( $phrase ) ) {
		return array();
	}
	global $wpdb;
	$pages = (array) $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Rank Math's own table, read only.
		$wpdb->prepare(
			'SELECT page FROM %i WHERE query = %s AND created >= %s GROUP BY page ORDER BY SUM( impressions ) DESC LIMIT %d',
			$wpdb->prefix . 'rank_math_analytics_gsc',
			mb_strtolower( trim( $phrase ) ),
			gmdate( 'Y-m-d', time() - 90 * DAY_IN_SECONDS ),
			$limit + 1
		)
	);
	$ids = array();
	foreach ( $pages as $p ) {
		$id = url_to_postid( home_url( (string) $p ) );
		if ( $id && $id !== $not && 'publish' === get_post_status( $id ) ) {
			$ids[] = $id;
		}
	}
	return array_slice( array_values( array_unique( $ids ) ), 0, $limit );
}
