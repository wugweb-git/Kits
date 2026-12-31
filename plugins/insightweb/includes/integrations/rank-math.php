<?php
/**
 * What Search Insights reads from Rank Math (read only; nothing is written to Rank Math):
 * - the SEO score of each published item (post meta rank_math_seo_score), for the Pages tab;
 * - Rank Math Analytics' Search Console rows (table rank_math_analytics_gsc, one row per day, query and page), as a
 *   backup for the daily Search Console run when Site Kit can't be used. Rank Math keeps only positions up to its
 *   position filter and rounds positions, and leaves out pages with a query string, so Site Kit stays the first choice.
 * Focus keyphrases and redirections were already read (keywords.php, sources.php).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// INSIGHTWEB_SI_RM_LOW: RankWeb → Settings (settings.php).

/**
 * Rank Math SEO score per site path, for published items that have one. Cached for 12 hours.
 *
 * @return array<string, int> path => score (0–100).
 */
function insightweb_si_rankmath_scores(): array {
	if ( function_exists( 'insightweb_conn_blocked' ) && insightweb_conn_blocked( 'rankmath' ) ) {
		return array(); // disconnected on Settings → Connections: the stored scores stay in Rank Math, none are read.
	}
	$cached = get_transient( 'insightweb_rm_scores' );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	global $wpdb;
	// The scored posts in batches of 500 by ID (13 Dec 2026: one query and one cache priming for every scored post at once).
	$out  = array();
	$last = 0;
	do {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read only, cached below.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT m.post_id, m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_status = 'publish' WHERE m.meta_key = 'rank_math_seo_score' AND m.meta_value <> '' AND m.post_id > %d ORDER BY m.post_id ASC LIMIT %d", $last, 500 ) );
		if ( ! $rows ) {
			break;
		}
		$ids = array_map( 'intval', wp_list_pluck( $rows, 'post_id' ) );
		_prime_post_caches( $ids, true, false ); // with terms: a permalink with %category% asks for them per post otherwise
		foreach ( $rows as $r ) {
			$path = insightweb_si_object_path( 'post', (int) $r->post_id );
			if ( '' !== $path && is_numeric( $r->meta_value ) ) {
				$out[ $path ] = max( 0, min( 100, (int) $r->meta_value ) );
			}
		}
		$last = max( $ids );
	} while ( count( $rows ) === 500 );
	set_transient( 'insightweb_rm_scores', $out, 12 * HOUR_IN_SECONDS );
	return $out;
}

/** Whether Rank Math Analytics has its Search Console table. */
function insightweb_si_rankmath_gsc_table(): string {
	global $wpdb;
	$t = $wpdb->prefix . 'rank_math_analytics_gsc';
	return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) === $t ? $t : ''; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/**
 * One day of Search Console from Rank Math Analytics, in the shape insightweb_si_gsc_fetch_day() returns.
 *
 * @param string $day Date (Y-m-d).
 * @return array|WP_Error array{total: array, q: array, qp: array, p: array, truncated: array}
 */
function insightweb_si_rankmath_gsc_day( string $day ) {
	global $wpdb;
	$t = insightweb_si_rankmath_gsc_table();
	if ( '' === $t ) {
		return new WP_Error( 'insightweb_rm', __( 'Rank Math Analytics is not connected (no rank_math_analytics_gsc table).', 'insightweb' ) );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT query, page, SUM(clicks) c, SUM(impressions) i, SUM(position * impressions) / NULLIF(SUM(impressions), 0) p FROM %i WHERE created >= %s AND created < %s GROUP BY query, page', $t, $day . ' 00:00:00', gmdate( 'Y-m-d', strtotime( $day . ' +1 day' ) ) . ' 00:00:00' ) );
	if ( ! $rows ) {
		/* translators: %s: date. */
		return new WP_Error( 'insightweb_rm', sprintf( __( 'Rank Math Analytics has no Search Console rows for %s.', 'insightweb' ), $day ) );
	}
	$out = array(
		'total'     => array(),
		'q'         => array(),
		'qp'        => array(),
		'p'         => array(),
		'truncated' => array(),
	);
	$agg = array(
		'q' => array(),
		'p' => array(),
	);
	$sum = array( 0, 0, 0.0 );
	foreach ( $rows as $r ) {
		$c           = (int) $r->c;
		$i           = (int) $r->i;
		$pos         = (float) $r->p;
		$url         = home_url( (string) $r->page );
		$out['qp'][] = array( array( $day, (string) $r->query, $url ), $c, $i, $pos );
		foreach ( array(
			'q' => (string) $r->query,
			'p' => $url,
		) as $kind => $key ) {
			$v                    = $agg[ $kind ][ $key ] ?? array( 0, 0, 0.0 );
			$agg[ $kind ][ $key ] = array( $v[0] + $c, $v[1] + $i, $v[2] + $pos * $i );
		}
		$sum = array( $sum[0] + $c, $sum[1] + $i, $sum[2] + $pos * $i );
	}
	foreach ( $agg as $kind => $bag ) {
		foreach ( $bag as $key => $v ) {
			$out[ $kind ][] = array( array( $day, $key ), $v[0], $v[1], $v[1] ? $v[2] / $v[1] : 0 );
		}
	}
	// The site total is the sum of the query rows: searches Google hides are not in Rank Math's table.
	$out['total'][] = array( array( $day ), $sum[0], $sum[1], $sum[1] ? $sum[2] / $sum[1] : 0 );
	return $out;
}

/**
 * The daily Search Console run from Rank Math Analytics, used when Site Kit can't be used. Logged as a good run with
 * the Site Kit problem and "via Rank Math" in its detail, so the screen says where the figures came from.
 *
 * @param string[] $days    Days to read.
 * @param bool     $dry     Read only.
 * @param string   $sitekit Why Site Kit could not be used.
 * @return array|null The run report, or null when Rank Math has none of the days (the caller then logs the failure).
 */
function insightweb_si_rankmath_gsc_run( array $days, bool $dry, string $sitekit ): ?array {
	if ( function_exists( 'insightweb_conn_blocked' ) && insightweb_conn_blocked( 'rankmath' ) ) {
		return null;
	}
	if ( '' === insightweb_si_rankmath_gsc_table() ) {
		return null;
	}
	$rep = array(
		'days'    => array(),
		'rows'    => 0,
		'error'   => '',
		'via'     => 'rank-math',
		'sitekit' => $sitekit,
		'kept'    => array(),
	);
	// A day Search Console already stored is kept: Rank Math has no country rows and no hidden searches, so replacing
	// that day would delete them. Only days with nothing stored are filled from Rank Math.
	$fill        = insightweb_si_rankmath_days_to_fill( $days, insightweb_si_gsc_days_stored( $days ) );
	$rep['kept'] = array_values( array_diff( $days, $fill ) );
	foreach ( $fill as $day ) {
		$data = insightweb_si_rankmath_gsc_day( $day );
		if ( is_wp_error( $data ) ) {
			continue; // Rank Math may not have every day; the others are still stored.
		}
		$n = $dry ? count( $data['qp'] ) : insightweb_si_gsc_store_day( $day, $data );
		if ( is_wp_error( $n ) ) {
			$rep['error'] = $n->get_error_message();
			break;
		}
		$rep['days'][ $day ] = array(
			'q'    => count( $data['q'] ),
			'qp'   => count( $data['qp'] ),
			'p'    => count( $data['p'] ),
			'impr' => (int) array_sum( array_column( $data['total'], 2 ) ),
		);
		$rep['rows']        += $n;
	}
	if ( ! $rep['days'] && '' === $rep['error'] ) {
		return null; // nothing filled: the caller logs why Site Kit could not be used
	}
	if ( ! $dry ) {
		if ( '' !== $rep['error'] ) {
			insightweb_si_run_fail( 'gsc', $rep['error'] );
		} else {
			insightweb_si_run_ok(
				'gsc',
				array(
					'days'  => count( $rep['days'] ),
					'rows'  => $rep['rows'],
					'up_to' => max( array_keys( $rep['days'] ) ),
					'kept'  => count( $rep['kept'] ),
					/* translators: %s: why Site Kit could not be used. */
					'via'   => sprintf( __( 'Rank Math Analytics (Site Kit: %s)', 'insightweb' ), $sitekit ),
				)
			);
		}
	}
	return $rep;
}

/**
 * The days the Rank Math fallback may write: those with no Search Console total stored. Pure: tests feed it.
 *
 * @param string[] $days   Days asked for.
 * @param string[] $stored Days that already have a stored Search Console total.
 * @return string[]
 */
function insightweb_si_rankmath_days_to_fill( array $days, array $stored ): array {
	return array_values( array_diff( $days, $stored ) );
}

/**
 * Which of these days already have a Search Console total row (src gsc, metric total, period day).
 *
 * @param string[] $days Dates (Y-m-d).
 * @return string[]
 */
function insightweb_si_gsc_days_stored( array $days ): array {
	global $wpdb;
	if ( ! $days ) {
		return array();
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- one %s per day.
	return array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT d FROM %i WHERE src = 'gsc' AND metric = 'total' AND period = 'day' AND d IN (" . implode( ', ', array_fill( 0, count( $days ), '%s' ) ) . ')', array_merge( array( insightweb_si_table( 'obs' ) ), array_values( $days ) ) ) ) );
}

/**
 * Read-only snapshot of Rank Math Content AI options stored locally in WordPress (never writes to Rank Math).
 *
 * @return array{active: bool, outputs: int, prompts: int, viewed: bool}
 */
function insightweb_rm_content_ai_snapshot(): array {
	if ( ! defined( 'RANK_MATH_VERSION' ) ) {
		return array(
			'active'  => false,
			'outputs' => 0,
			'prompts' => 0,
			'viewed'  => false,
		);
	}
	$outputs = get_option( 'rank_math_content_ai_outputs', array() );
	$prompts = get_option( 'rank_math_content_ai_prompts', array() );
	return array(
		'active'  => true,
		'outputs' => is_array( $outputs ) ? count( $outputs ) : 0,
		'prompts' => is_array( $prompts ) ? count( $prompts ) : 0,
		'viewed'  => (bool) get_option( 'rank_math_content_ai_viewed', false ),
	);
}

/**
 * Evaluate individual Rank Math SEO score components & analysis checks (IW-05).
 * Pure: no WordPress DB or HTTP calls. Never writes to Rank Math.
 *
 * @param array $meta Keys: score (?int), focus_keyword (string), title (string), description (string),
 *                    slug (string), content (string), canonical (string), robots (string|array), pillar (bool).
 * @return array{score: ?int, focus_keywords: string[], has_custom_title: bool, has_custom_description: bool, has_canonical: bool, is_pillar: bool, is_noindex: bool, content_word_count: int, title_length: int, description_length: int, checks: array<string, array{status: string, value: mixed}>, passed: int, total: int}
 */
function insightweb_rm_evaluate_checks( array $meta ): array {
	$raw_score = $meta['score'] ?? null;
	$score     = is_numeric( $raw_score ) ? max( 0, min( 100, (int) $raw_score ) ) : null;
	$kw_raw    = (string) ( $meta['focus_keyword'] ?? '' );
	$kws       = array_values( array_filter( array_map( 'trim', explode( ',', $kw_raw ) ), fn( $k ) => '' !== $k ) );
	$primary   = $kws[0] ?? '';
	$primary_l = strtolower( $primary );

	$title       = trim( (string) ( $meta['title'] ?? '' ) );
	$description = trim( (string) ( $meta['description'] ?? '' ) );
	$slug        = trim( (string) ( $meta['slug'] ?? '' ) );
	$content     = trim( (string) ( $meta['content'] ?? '' ) );
	$stripped    = function_exists( 'wp_strip_all_tags' ) ? wp_strip_all_tags( $content ) : strip_tags( $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- fallback for plain-PHP tests.
	$plain       = trim( (string) preg_replace( '/\s+/', ' ', $stripped ) );
	$words       = '' === $plain ? 0 : count( preg_split( '/\s+/', $plain ) ?: array() );
	$canonical   = trim( (string) ( $meta['canonical'] ?? '' ) );

	$robots_raw = $meta['robots'] ?? array();
	$robots     = is_array( $robots_raw ) ? array_map( 'strtolower', array_map( 'strval', $robots_raw ) ) : array_map( 'trim', explode( ',', strtolower( (string) $robots_raw ) ) );
	$is_noindex = in_array( 'noindex', $robots, true );
	$is_pillar  = ! empty( $meta['pillar'] );

	$title_len = function_exists( 'mb_strlen' ) ? mb_strlen( $title ) : strlen( $title );
	$desc_len  = function_exists( 'mb_strlen' ) ? mb_strlen( $description ) : strlen( $description );

	$has_kw    = '' !== $primary_l;
	$slug_norm = str_replace( array( '-', '_' ), ' ', strtolower( $slug ) );
	$checks    = array(
		'focus_keyword_set'            => array(
			'status' => $has_kw ? 'pass' : 'fail',
			'value'  => count( $kws ),
		),
		'focus_keyword_in_title'       => array(
			'status' => ! $has_kw ? 'missing' : ( false !== strpos( strtolower( $title ), $primary_l ) ? 'pass' : 'fail' ),
			'value'  => $has_kw ? ( false !== strpos( strtolower( $title ), $primary_l ) ) : null,
		),
		'focus_keyword_in_description' => array(
			'status' => ! $has_kw ? 'missing' : ( false !== strpos( strtolower( $description ), $primary_l ) ? 'pass' : 'fail' ),
			'value'  => $has_kw ? ( false !== strpos( strtolower( $description ), $primary_l ) ) : null,
		),
		'focus_keyword_in_url'         => array(
			'status' => ! $has_kw ? 'missing' : ( false !== strpos( $slug_norm, $primary_l ) ? 'pass' : 'fail' ),
			'value'  => $has_kw ? ( false !== strpos( $slug_norm, $primary_l ) ) : null,
		),
		'focus_keyword_in_content'     => array(
			'status' => ! $has_kw ? 'missing' : ( false !== strpos( strtolower( $plain ), $primary_l ) ? 'pass' : 'fail' ),
			'value'  => $has_kw ? ( false !== strpos( strtolower( $plain ), $primary_l ) ) : null,
		),
		'title_length'                 => array(
			'status' => 0 === $title_len ? 'missing' : ( ( $title_len >= 30 && $title_len <= 60 ) ? 'pass' : 'warn' ),
			'value'  => $title_len,
		),
		'description_length'           => array(
			'status' => 0 === $desc_len ? 'missing' : ( ( $desc_len >= 70 && $desc_len <= 160 ) ? 'pass' : 'warn' ),
			'value'  => $desc_len,
		),
		'content_length'               => array(
			'status' => $words >= 600 ? 'pass' : ( $words >= 300 ? 'warn' : 'fail' ),
			'value'  => $words,
		),
		'canonical_set'                => array(
			'status' => '' !== $canonical ? 'pass' : 'missing',
			'value'  => '' !== $canonical,
		),
		'indexable'                    => array(
			'status' => $is_noindex ? 'warn' : 'pass',
			'value'  => ! $is_noindex,
		),
	);

	$passed = 0;
	foreach ( $checks as $c ) {
		if ( 'pass' === $c['status'] ) {
			++$passed;
		}
	}

	return array(
		'score'                  => $score,
		'focus_keywords'         => $kws,
		'has_custom_title'       => '' !== $title,
		'has_custom_description' => '' !== $description,
		'has_canonical'          => '' !== $canonical,
		'is_pillar'              => $is_pillar,
		'is_noindex'             => $is_noindex,
		'content_word_count'     => $words,
		'title_length'           => $title_len,
		'description_length'     => $desc_len,
		'checks'                 => $checks,
		'passed'                 => $passed,
		'total'                  => count( $checks ),
	);
}

/**
 * Read-only Rank Math score component breakdown for one published post (IW-05).
 * Respects Connections disconnect state; never writes to Rank Math.
 *
 * @param int $post_id WordPress post ID.
 * @return array|null Null when disconnected or post does not exist.
 */
function insightweb_rm_score_components( int $post_id ): ?array {
	if ( function_exists( 'insightweb_conn_blocked' ) && insightweb_conn_blocked( 'rankmath' ) ) {
		return null;
	}
	$post = get_post( $post_id );
	if ( ! $post ) {
		return null;
	}
	$rm_title = (string) get_post_meta( $post_id, 'rank_math_title', true );
	$rm_desc  = (string) get_post_meta( $post_id, 'rank_math_description', true );
	return insightweb_rm_evaluate_checks(
		array(
			'score'         => get_post_meta( $post_id, 'rank_math_seo_score', true ),
			'focus_keyword' => (string) get_post_meta( $post_id, 'rank_math_focus_keyword', true ),
			'title'         => '' !== trim( $rm_title ) ? $rm_title : (string) $post->post_title,
			'description'   => '' !== trim( $rm_desc ) ? $rm_desc : (string) $post->post_excerpt,
			'slug'          => (string) $post->post_name,
			'content'       => (string) $post->post_content,
			'canonical'     => (string) get_post_meta( $post_id, 'rank_math_canonical_url', true ),
			'robots'        => get_post_meta( $post_id, 'rank_math_robots', true ),
			'pillar'        => 'on' === (string) get_post_meta( $post_id, 'rank_math_pillar_content', true ),
		)
	);
}
