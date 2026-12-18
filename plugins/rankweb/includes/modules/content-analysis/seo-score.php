<?php
/**
 * The SEO Score for a page: gathers what RankWeb can read for the six cohorts, hands it to the model
 * (class-rankweb-seo-score.php), stores the result and serves it. The model and the weights are the ones approved on the
 * Notion page "SEO Score" (owner, 2 Dec 2026, rules of 3 Dec 2026); nothing is tuned here.
 *
 * What RankWeb reads itself: SEO-C1 (the page's own fields and text), the SEO-C2 parts it knows (structured data type,
 * HTTPS, listed in the sitemap, the address check), SEO-C4 (its link audit and anchor mix), the SEO-C5 parts it knows
 * (snippet allowed, schema type set). Everything else is Missing until a source supplies it through the filters below, and
 * Missing lowers coverage but never scores a page 0 (a failed or absent source is never a fail):
 *
 *  - `rankweb_seo_score_checks`  ( $checks, $post, $facts ): add or replace check values per cohort, for example
 *                                  `$checks['C2']['cwv']` and `['indexed']` from PageSpeed and URL Inspection,
 *                                  SEO-C5 citability, SEO-C6 from the AI log.
 *  - `rankweb_seo_score_c3`      ( null, $post ): the Accessibility Checker result { scanned, failed: weight => rules, na }.
 *  - `rankweb_seo_score_status`  ( $status, $post ): the HTTP status when it was read (default 200 for a published page).
 *  - `rankweb_seo_score_option`  ( 'A' ): the cohort weight option ('A' approved, 'B' judgment).
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-rankweb-seo-score.php';
require_once __DIR__ . '/class-rankweb-seo-score-facts.php';
require_once __DIR__ . '/../site-checks/class-rankweb-site-checks.php'; // robots.txt rules, also when the site-checks module is off.

const RANKWEB_SEO_SCORE_META = '_rankweb_seo_score'; // JSON: the last result for the page.

/** The cohort weight option in use: 'A' (approved) unless the setting RANKWEB_SEO_SCORE_COHORT_B or a filter says 'B'. */
function rankweb_seo_score_option(): string {
	$default = defined( 'RANKWEB_SEO_SCORE_COHORT_B' ) && RANKWEB_SEO_SCORE_COHORT_B ? 'B' : 'A';
	return 'B' === apply_filters( 'rankweb_seo_score_option', $default ) ? 'B' : 'A';
}

/** Types where length, subheadings and the table of contents do not apply: the post type by default, and the types that play a role. */
function rankweb_seo_score_rendered_types(): array {
	$types = array( 'post' );
	if ( function_exists( 'rankweb_types_with' ) ) {
		$types = array_merge( $types, rankweb_types_with( array( 'news', 'library', 'campaign', 'opportunity', 'listing', 'press' ), array() ) );
	}
	return array_values( array_unique( array_map( 'strval', (array) apply_filters( 'rankweb_seo_score_rendered_types', $types ) ) ) );
}

/** The site's host, without www. */
function rankweb_seo_score_host(): string {
	$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	return strtolower( (string) preg_replace( '/^www\./i', '', $host ) );
}

/** One row of RankWeb's link audit for a page, or null when the audit has not run for it. */
function rankweb_seo_score_link_row( int $id ): ?array {
	if ( ! defined( 'RANKWEB_LINK_AUDIT_DB' ) || get_option( RANKWEB_LINK_AUDIT_DB ) !== RANKWEB_LINK_AUDIT_DB_VER || ! function_exists( 'rankweb_link_table' ) ) {
		return null;
	}
	global $wpdb;
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT links_in, links_out, depth, flags, detail FROM %i WHERE post_id = %d', rankweb_link_table( 'audit' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- RankWeb's own table, read once per score.
	if ( ! is_array( $row ) ) {
		return null;
	}
	$detail = (array) json_decode( (string) $row['detail'], true );
	return array(
		'links_in'   => (int) $row['links_in'],
		'links_out'  => (int) $row['links_out'],
		'depth'      => (int) $row['depth'],
		'flags'      => array_values( array_filter( explode( ',', (string) $row['flags'] ) ) ),
		'broken'     => count( (array) ( $detail['broken'] ?? array() ) ), // the audit keeps a short list of each finding, so a page with very many broken links is counted at that list's length.
		'redirected' => count( (array) ( $detail['redirect'] ?? array() ) ),
	);
}

/** The address check's verdict for the whole site (null: never run, or no address answered). The worst answer wins; an address nobody uses is not a problem. */
function rankweb_seo_score_site_canonical(): ?string {
	$run  = get_option( 'rankweb_host_check' );
	$rows = is_array( $run ) ? (array) ( $run['rows'] ?? array() ) : array();
	$seen = array();
	foreach ( $rows as $r ) {
		$v = (string) ( $r['verdict'] ?? '' );
		if ( '' !== $v && 'none' !== $v ) {
			$seen[ $v ] = true;
		}
	}
	foreach ( array( 'error', 'duplicate', 'elsewhere', 'chain', 'temporary', 'ok' ) as $v ) {
		if ( isset( $seen[ $v ] ) ) {
			return $v;
		}
	}
	return null;
}

/**
 * Whether the site's pages carry a viewport tag: the home page's head, fetched once a day from this site by a scheduled event
 * (never inside a save; until it has run, and after a failed fetch, the check is Missing, never a fail). Filter rankweb_seo_score_viewport supplies it instead.
 */
function rankweb_seo_score_viewport(): ?bool {
	$pre = apply_filters( 'rankweb_seo_score_viewport', null );
	if ( null !== $pre ) {
		return (bool) $pre;
	}
	$kept = get_transient( 'rankweb_seo_score_viewport' );
	if ( 'yes' === $kept || 'no' === $kept ) {
		return 'yes' === $kept;
	}
	if ( false === $kept && function_exists( 'wp_schedule_single_event' ) && ! wp_next_scheduled( 'rankweb_seo_score_viewport_fetch' ) ) {
		wp_schedule_single_event( time() + 10, 'rankweb_seo_score_viewport_fetch' ); // never fetched inside a save
	}
	return null;
}

/** Fetch the home page and keep whether it has a viewport tag (a day); a failed fetch is tried again in an hour. */
function rankweb_seo_score_viewport_fetch(): void {
	$res  = wp_remote_get( home_url( '/' ), array( 'timeout' => 5, 'redirection' => 3 ) );
	$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
	if ( $code < 200 || $code >= 300 ) {
		set_transient( 'rankweb_seo_score_viewport', 'unknown', HOUR_IN_SECONDS );
		return;
	}
	$head = (string) substr( (string) wp_remote_retrieve_body( $res ), 0, 60000 );
	set_transient( 'rankweb_seo_score_viewport', preg_match( '/<meta[^>]+name=["\']viewport["\'][^>]*>/i', $head ) ? 'yes' : 'no', DAY_IN_SECONDS );
}
add_action( 'rankweb_seo_score_viewport_fetch', 'rankweb_seo_score_viewport_fetch' );

/**
 * What Search Insights (InsightWeb) already stored for an item, read only: Chrome's real-user Core Web Vitals (mobile, 75th
 * percentile, from the weekly PageSpeed run) and Google's index state (URL Inspection). Anything not stored is null, which
 * the score treats as Missing, never a fail. Filter rankweb_seo_score_reads can supply or replace the figures.
 *
 * @param int $id Post ID.
 * @return array{lcp_ms: ?float, inp_ms: ?float, cls: ?float, indexed: ?bool}
 */
function rankweb_seo_score_reads( int $id ): array {
	$out = array(
		'lcp_ms'  => null,
		'inp_ms'  => null,
		'cls'     => null,
		'indexed' => null,
	);
	if ( function_exists( 'insightweb_si_ready' ) && insightweb_si_ready() && function_exists( 'insightweb_si_object_path' ) && function_exists( 'insightweb_si_table' ) ) {
		$path = insightweb_si_object_path( 'post', $id );
		if ( '' !== $path ) {
			global $wpdb;
			$rows = (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Search Insights' own table, read only.
				$wpdb->prepare(
					"SELECT metric, value FROM %i WHERE src = 'psi' AND period = 'day' AND page = %s AND metric IN ( 'field-lcp-mobile', 'field-inp-mobile', 'field-cls-mobile' ) AND value IS NOT NULL ORDER BY d DESC",
					insightweb_si_table( 'obs' ),
					$path
				)
			);
			$map  = array(
				'field-lcp-mobile' => 'lcp_ms',
				'field-inp-mobile' => 'inp_ms',
				'field-cls-mobile' => 'cls',
			);
			foreach ( $rows as $r ) { // newest first: the first row of a metric is the one used
				$key = $map[ (string) $r->metric ] ?? '';
				if ( '' !== $key && null === $out[ $key ] ) {
					$out[ $key ] = (float) $r->value;
				}
			}
			if ( function_exists( 'insightweb_si_index_states' ) ) {
				$states = (array) insightweb_si_index_states();
				if ( isset( $states[ $path ] ) ) {
					$out['indexed'] = (bool) $states[ $path ][0];
				}
			}
		}
	}
	return (array) apply_filters( 'rankweb_seo_score_reads', $out, $id ) + $out;
}

/**
 * SEO-C2 sitemap: 100 when the page is in the sitemap, 0 when it is not. Rank Math builds the sitemap when it is active and
 * RankWeb cannot read its exclusions, so the check is then Missing (never a guess) unless the filter rankweb_seo_score_in_sitemap
 * says. Without Rank Math: published, public, not noindex and no password.
 *
 * @param WP_Post $post    The page.
 * @param bool    $noindex The page is noindex.
 * @return float|string
 */
function rankweb_seo_score_in_sitemap( WP_Post $post, bool $noindex ) {
	$said = apply_filters( 'rankweb_seo_score_in_sitemap', null, $post );
	if ( null !== $said ) {
		return $said ? 100.0 : 0.0;
	}
	if ( 'publish' !== $post->post_status || $noindex || '' !== $post->post_password ) {
		return 0.0;
	}
	if ( defined( 'RANK_MATH_VERSION' ) ) {
		return RankWeb_Seo_Score::MISSING;
	}
	return ( ! function_exists( 'is_post_type_viewable' ) || is_post_type_viewable( $post->post_type ) ) ? 100.0 : 0.0;
}

/**
 * The inputs for the model, for one post. Anything not read stays Missing.
 *
 * @param WP_Post $post The page.
 * @return array The page for RankWeb_Seo_Score::page(), plus 'facts'.
 */
function rankweb_seo_score_inputs( WP_Post $post ): array {
	$id       = (int) $post->ID;
	$title    = (string) get_post_meta( $id, 'rank_math_title', true );
	$title    = '' !== trim( $title ) ? $title : (string) get_the_title( $id ); // as the SEO Bar: an empty SEO title falls back to the item's own.
	$desc     = (string) get_post_meta( $id, 'rank_math_description', true );
	$desc     = '' !== trim( $desc ) ? $desc : (string) get_post_meta( $id, '_rankweb_description', true );
	$focus    = trim( explode( ',', (string) get_post_meta( $id, 'rank_math_focus_keyword', true ) )[0] );
	$content  = strip_shortcodes( (string) $post->post_content );
	if ( function_exists( 'wp_filter_content_tags' ) ) {
		$content = wp_filter_content_tags( $content, 'the_content' ); // width, height and loading as WordPress prints them
	}
	$facts    = RankWeb_Seo_Score_Facts::from_html( $content, rankweb_seo_score_host() );
	$rendered = in_array( $post->post_type, rankweb_seo_score_rendered_types(), true );
	$noindex  = rankweb_is_noindex_item( $id ) || '1' === (string) get_post_meta( $id, '_rankweb_noindex', true );

	// Share text: RankWeb's own fields, then Rank Math's; an empty one falls back to the SEO title and description, as the page prints.
	// The image is the first of: Rank Math's share image, the featured image. A share image given only as an address (no
	// attachment to read its size from) cannot be measured: the check is then Missing, never a fail.
	$og_title = trim( (string) get_post_meta( $id, '_rankweb_og_title', true ) );
	$og_desc  = trim( (string) get_post_meta( $id, '_rankweb_og_description', true ) );
	$og_desc  = '' !== $og_desc ? $og_desc : trim( (string) get_post_meta( $id, 'rank_math_facebook_description', true ) );
	$att      = (int) get_post_meta( $id, 'rank_math_facebook_image_id', true );
	$att      = $att ? $att : (int) get_post_thumbnail_id( $id );
	$own_url  = trim( (string) get_post_meta( $id, '_rankweb_og_image', true ) );
	$own_att  = '' !== $own_url ? (int) attachment_url_to_postid( $own_url ) : 0;
	$att      = $own_att ? $own_att : $att;
	$meta     = $att ? wp_get_attachment_metadata( $att ) : array();
	$share    = ( '' !== $own_url && ! $own_att ) ? null : array(
		'title'       => '' !== $og_title ? $og_title : $title,
		'description' => '' !== $og_desc ? $og_desc : $desc,
		'image_w'     => (int) ( is_array( $meta ) ? ( $meta['width'] ?? 0 ) : 0 ),
		'image_h'     => (int) ( is_array( $meta ) ? ( $meta['height'] ?? 0 ) : 0 ),
	);

	$c1 = RankWeb_Seo_Score::c1(
		array(
			'title'           => $title,
			'description'     => $desc,
			'keyword'         => $focus,
			'body'            => $facts['body'],
			'headings'        => $facts['headings'],
			'images'          => $facts['images'],
			'videos'          => $facts['videos'],
			'paragraph_words' => $facts['paragraph_words'],
			'has_toc'         => $facts['has_toc'],
			'slug'            => (string) $post->post_name,
			'modified'        => (int) get_post_modified_time( 'U', true, $post ),
			'now'             => time(),
			'share'           => $share,
			'rendered'        => $rendered,
		)
	);

	// SEO-C2: what RankWeb knows. Core Web Vitals and indexed come from Search Insights when it has them; images come from the page's own images and the viewport from the home page's head.
	$schema_type = (string) get_post_meta( $id, '_rankweb_schema_type', true );
	$known       = function_exists( 'rankweb_schema_types' ) ? (array) rankweb_schema_types() : array();
	$https       = 'https' === (string) wp_parse_url( home_url(), PHP_URL_SCHEME );
	$reads       = rankweb_seo_score_reads( $id );
	$c2          = array(
		'cwv'             => RankWeb_Seo_Score::cwv( null === $reads['lcp_ms'] ? null : $reads['lcp_ms'] / 1000, $reads['inp_ms'], $reads['cls'] ),
		'indexed'         => null === $reads['indexed'] ? RankWeb_Seo_Score::MISSING : ( $reads['indexed'] ? 100.0 : 0.0 ),
		'canonical'       => RankWeb_Seo_Score::canonical( rankweb_seo_score_site_canonical() ),
		'sitemap'         => rankweb_seo_score_in_sitemap( $post, $noindex ),
		'structured_data' => RankWeb_Seo_Score::structured_data( $schema_type, true, in_array( $schema_type, $known, true ) ),
		'images'          => RankWeb_Seo_Score::images( $facts['img_tags'] ),
		'https_mobile'    => RankWeb_Seo_Score::https_mobile( $https, rankweb_seo_score_viewport() ),
	);

	// SEO-C4: the link audit and the anchor mix.
	$anchor_warn = null;
	if ( function_exists( 'rankweb_anchor_snapshot' ) && class_exists( 'RankWeb_Anchor' ) ) {
		$snap = rankweb_anchor_snapshot();
		if ( $snap ) {
			$anchor_warn = (bool) RankWeb_Anchor::mix( (array) ( $snap[ $id ] ?? array() ), rankweb_anchor_limits() )['warn'];
		}
	}
	$c4 = RankWeb_Seo_Score::c4(
		rankweb_seo_score_link_row( $id ),
		array(
			'anchor_warn'    => $anchor_warn,
			'external'       => $facts['external'],
			'links_internal' => $facts['internal'],
		)
	);

	// SEO-C5: snippet allowed and a schema type set. The rest (citability, AI summary, key takeaways, AEO check) is Missing.
	$robots  = (array) get_post_meta( $id, 'rank_math_robots', true );
	$blocked = in_array( 'nosnippet', $robots, true ) || '1' === (string) get_post_meta( $id, '_rankweb_nosnippet', true ) || '0' === (string) get_post_meta( $id, '_rankweb_max_snippet', true );
	$c5      = array(
		'snippet'     => $blocked ? 0.0 : 100.0,
		'citability'  => RankWeb_Seo_Score::MISSING,
		'ai_summary'  => RankWeb_Seo_Score::MISSING,
		'takeaways'   => RankWeb_Seo_Score::MISSING,
		'schema_type' => '' !== $schema_type ? 100.0 : 0.0,
		'aeo'         => RankWeb_Seo_Score::MISSING,
	);

	// SEO-C6: the AI log is not read here: every check Missing (the cohort is Missing for this run).
	$c6 = array_fill_keys( array_keys( RankWeb_Seo_Score::check_weights()['C6'] ), RankWeb_Seo_Score::MISSING );

	$checks = array(
		'C1' => $c1,
		'C2' => $c2,
		'C4' => $c4,
		'C5' => $c5,
		'C6' => $c6,
	);
	$checks = (array) apply_filters( 'rankweb_seo_score_checks', $checks, $post, $facts );

	// Gates: noindex, robots.txt, HTTP status. A published page without a password answers 200 unless a redirect says otherwise:
	// the item's own redirect address (301), or a rule of RankWeb's own redirect list (301/302/307/308, or 410 when it says gone).
	// With Rank Math's redirections in use RankWeb cannot read its rules: the filter rankweb_seo_score_status supplies the status then.
	$status = 'publish' === $post->post_status && '' === $post->post_password ? 200 : null;
	$path   = (string) wp_parse_url( (string) get_permalink( $id ), PHP_URL_PATH );
	$query  = (string) wp_parse_url( (string) get_permalink( $id ), PHP_URL_QUERY );
	if ( 200 === $status ) {
		$to = class_exists( 'RankWeb_Post_Overrides' ) ? RankWeb_Post_Overrides::redirect_to( (string) get_post_meta( $id, RankWeb_Post_Overrides::KEYS['redirect'], true ), (string) get_permalink( $id ) ) : '';
		if ( '' !== $to ) {
			$status = 301;
		} elseif ( function_exists( 'rankweb_redirect_resolve_uri' ) && function_exists( 'rankweb_redirect_store' ) && 'native' === rankweb_redirect_store() ) {
			$hit = rankweb_redirect_resolve_uri( $path . ( '' !== $query ? '?' . $query : '' ) );
			if ( 'redirect' === ( $hit['result'] ?? '' ) ) {
				$status = (int) $hit['code'];
			} elseif ( 'gone' === ( $hit['result'] ?? '' ) ) {
				$status = in_array( (int) ( $hit['code'] ?? 410 ), array( 410, 451 ), true ) ? (int) $hit['code'] : 410; // 451 (legal reasons) stays 451: an error, not "removed"
			}
		}
	}
	$status         = apply_filters( 'rankweb_seo_score_status', $status, $post );
	$status         = null === $status ? null : (int) $status;
	$robots_blocked = ! RankWeb_Site_Checks::robots_allows( rankweb_seo_score_robots_txt(), 'Googlebot', '' === $path ? '/' : $path )['allowed'];

	return array(
		'gate'   => RankWeb_Seo_Score::gate( $noindex, $robots_blocked, $status ),
		'checks' => $checks,
		'c3'     => apply_filters( 'rankweb_seo_score_c3', null, $post ),
		'facts'  => $facts,
	);
}

/** robots.txt as visitors get it: RankWeb's own reader when the site-checks module is on, else what WordPress builds. */
function rankweb_seo_score_robots_txt(): string {
	if ( function_exists( 'rankweb_site_robots_txt' ) ) {
		return rankweb_site_robots_txt();
	}
	if ( file_exists( ABSPATH . 'robots.txt' ) ) {
		return (string) file_get_contents( ABSPATH . 'robots.txt' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file.
	}
	$public = (string) get_option( 'blog_public' );
	$txt    = "User-agent: *\n" . ( '0' === $public ? "Disallow: /\n" : "Disallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n" );
	return (string) apply_filters( 'robots_txt', $txt, $public ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter.
}

/**
 * The SEO Score of a post, worked out now.
 *
 * @param int $post_id Post ID.
 * @return array|null status, score, coverage, cohorts, checks, option, weights_version, at; null for an unknown post.
 */
function rankweb_seo_score_compute( int $post_id ): ?array {
	$post = get_post( $post_id );
	if ( ! $post instanceof WP_Post ) {
		return null;
	}
	$in     = rankweb_seo_score_inputs( $post );
	$option = rankweb_seo_score_option();
	$res    = RankWeb_Seo_Score::page( $in, $option );
	$cohort = array();
	foreach ( $res['cohorts'] as $c => $r ) {
		$cohort[ $c ] = array(
			'score'    => null === $r['score'] ? null : (int) RankWeb_Seo_Score::round( $r['score'] ),
			'coverage' => null === $r['coverage'] ? null : (int) RankWeb_Seo_Score::round( $r['coverage'] ),
		);
	}
	return array(
		'status'          => $res['status'],
		'score'           => $res['score'],
		'coverage'        => $res['coverage'],
		'gate'            => (string) $in['gate'],
		'cohorts'         => $cohort,
		'checks'          => $in['checks'],
		'option'          => $option,
		'weights_version' => RankWeb_Seo_Score::WEIGHTS_VERSION,
		'at'              => time(),
	);
}

/**
 * The site's SEO Score for the navigation bar: the average of the scores stored for published items (a whole number, half up),
 * and how many items that is. Items not scored yet, or shown as "not enough data" or a gate, are not in it. Kept an hour and
 * dropped whenever a score is stored.
 *
 * @return array{score: ?int, count: int}
 */
function rankweb_seo_score_site(): array {
	$kept = get_transient( 'rankweb_seo_score_site' );
	if ( is_array( $kept ) && isset( $kept['count'] ) ) {
		return $kept;
	}
	global $wpdb;
	$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one aggregate, kept an hour.
		$wpdb->prepare(
			"SELECT AVG( CAST( pm.meta_value AS UNSIGNED ) ) AS avg_score, COUNT(*) AS n FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND p.post_status = 'publish'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- core table names.
			'_rankweb_seo_score_n'
		)
	);
	$n   = $row ? (int) $row->n : 0;
	$out = array(
		'score' => $n > 0 ? (int) RankWeb_Seo_Score::round( (float) $row->avg_score ) : null,
		'count' => $n,
	);
	set_transient( 'rankweb_seo_score_site', $out, HOUR_IN_SECONDS );
	return $out;
}

/** Work out a post's score and keep it. Also keeps the integer the sidebar already read as `_rankweb_score`. */
function rankweb_seo_score_store( int $post_id ): ?array {
	$res = rankweb_seo_score_compute( $post_id );
	if ( null === $res ) {
		return null;
	}
	update_post_meta( $post_id, RANKWEB_SEO_SCORE_META, wp_slash( wp_json_encode( $res ) ) ); // update_post_meta strips backslashes
	if ( null !== $res['score'] ) {
		update_post_meta( $post_id, '_rankweb_score', (int) $res['score'] );
		update_post_meta( $post_id, '_rankweb_seo_score_n', (int) $res['score'] ); // the number the site average reads (written only here)
	} else {
		delete_post_meta( $post_id, '_rankweb_score' ); // "not enough data" or a gate has no number.
		delete_post_meta( $post_id, '_rankweb_seo_score_n' );
	}
	delete_transient( 'rankweb_seo_score_site' );
	return $res;
}

/**
 * Score a post once it is saved, for the types the sidebar covers. wp_after_insert_post runs after RankWeb fills blank SEO
 * titles and descriptions (priority 99) and, for the block editor, after the REST request has saved the meta.
 */
add_action(
	'wp_after_insert_post',
	function ( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! $post instanceof WP_Post ) {
			return;
		}
		if ( ! in_array( $post->post_type, rankweb_sidebar_post_types(), true ) ) {
			return;
		}
		rankweb_seo_score_store( (int) $post_id );
	},
	100,
	2
);

/** GET rankweb/v1/seo-score/<id>: the score worked out now (fresh=1, the default; nothing is written) or as stored on the last save. */
add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'rankweb/v1',
			'/seo-score/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'permission_callback' => function ( WP_REST_Request $req ) {
					return current_user_can( 'edit_post', (int) $req['id'] );
				},
				'args'                => array(
					'fresh' => array(
						'type'    => 'boolean',
						'default' => true,
					),
				),
				'callback'            => function ( WP_REST_Request $req ) {
					$id  = (int) $req['id'];
					$res = null;
					if ( ! $req['fresh'] ) {
						$res = json_decode( (string) get_post_meta( $id, RANKWEB_SEO_SCORE_META, true ), true );
					}
					$res = is_array( $res ) ? $res : rankweb_seo_score_compute( $id );
					if ( null === $res ) {
						return new WP_Error( 'rankweb_no_post', __( 'No such item.', 'rankweb' ), array( 'status' => 404 ) );
					}
					return rest_ensure_response( $res );
				},
			)
		);
	}
);
