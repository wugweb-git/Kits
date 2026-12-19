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
 * Read since 18 Dec 2026 (owner: "fix it"):
 *  - SEO-C3 from the Accessibility Checker plugin's own issues table, when that plugin has scanned the item and the scan
 *    (`_edac_post_checked_js`) is not older than the item's last change (else Missing).
 *  - SEO-C5 AI summary and key takeaways from the post meta keys named in the settings RANKWEB_SEO_SCORE_SUMMARY_META and
 *    RANKWEB_SEO_SCORE_TAKEAWAYS_META (none named: Missing); citability and the AEO check from `_rankweb_citability` and
 *    `_rankweb_aeo` (0 to 100), stored by the run that makes them (none stored: Missing).
 *  - SEO-C6 (the Governance figure) from the AI log `_sourceweb_ai_log` and `_sourceweb_ai_review`,
 *    `_sourceweb_ai_disclosure`, `_sourceweb_ai_overlap`; the log counts as readable on a site once any item has one, or
 *    the filter rankweb_seo_score_ai_log_available says so.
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
	if ( null === $out['indexed'] && function_exists( 'rankweb_search_indexed' ) ) { // else Rank Math's URL Inspection (search-data.php)
		$out['indexed'] = rankweb_search_indexed( $id );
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
 * SEO-C3 from the Accessibility Checker plugin: the rules with open issues on this item in its table
 * `<prefix>accessibility_checker` (an issue ignored for the item or for the whole site counts as passed, as in the plugin).
 * With the plugin's table present, an item never scanned, or last scanned before its last change, is Missing (scanned
 * false: coverage 0 for SEO-C3). Without the table the plugin is not on the site and SEO-C3 does not apply (null). The scan time is the plugin's own `_edac_post_checked_js` (Unix time, written after each scan); the table's
 * `created` column is not used, because a rescan updates rows in place and keeps the time an issue was first found.
 *
 * @param WP_Post $post The item.
 * @return array|null { scanned, failed, na } for RankWeb_Seo_Score::c3(), or null.
 */
function rankweb_seo_score_c3_edac( WP_Post $post ): ?array {
	global $wpdb;
	$id    = (int) $post->ID;
	$table = $wpdb->prefix . 'accessibility_checker';
	// Asked once per request, not once per item. The group is kept out of a persistent object cache, so a
	// plugin installed a minute ago is seen on the next request.
	static $grouped = false;
	if ( ! $grouped && function_exists( 'wp_cache_add_non_persistent_groups' ) ) {
		wp_cache_add_non_persistent_groups( array( 'rankweb_seo_score_tables' ) ); // registered before the first read or write.
		$grouped = true;
	}
	$present = wp_cache_get( $table, 'rankweb_seo_score_tables' );
	if ( 'yes' !== $present && 'no' !== $present ) {
		$present = $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ? 'yes' : 'no'; // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a table check, read only.
		wp_cache_set( $table, $present, 'rankweb_seo_score_tables' );
	}
	if ( 'yes' !== $present ) {
		return null; // the plugin is not on the site.
	}
	$checked = (int) get_post_meta( $id, '_edac_post_checked_js', true );
	if ( $checked <= 0 || $checked < (int) get_post_modified_time( 'U', true, $post ) ) {
		return array( 'scanned' => false ); // never scanned, or the scan is older than the item's last change: Missing.
	}
	$site  = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 1;
	$rules = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT rule FROM %i WHERE postid = %d AND siteid = %d AND ignre = 0 AND ignre_global = 0', $table, $id, $site ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's table, read only.
	return array( 'scanned' => true ) + RankWeb_Seo_Score::c3_from_rules( $rules, defined( 'ANWW_VERSION' ) );
}
add_filter(
	'rankweb_seo_score_c3',
	function ( $c3, $post ) {
		return null === $c3 && $post instanceof WP_Post ? rankweb_seo_score_c3_edac( $post ) : $c3;
	},
	5,
	2
);

/**
 * The first filled value among the post meta keys a setting names, or null when the setting names none.
 *
 * @param int    $id      Post ID.
 * @param string $setting The setting's constant name.
 * @return mixed|null '' when keys are named and none is filled.
 */
function rankweb_seo_score_meta_from_setting( int $id, string $setting ) {
	$flat = static function ( $v ) {
		return is_array( $v ) ? array_values( array_filter( $v, 'is_scalar' ) ) : $v; // rows with sub-fields are not read as text.
	};
	$keys = defined( $setting ) ? array_filter( array_map( 'trim', array_map( 'strval', (array) constant( $setting ) ) ) ) : array();
	if ( ! $keys ) {
		return null;
	}
	foreach ( $keys as $k ) {
		$v = $flat( get_post_meta( $id, $k, true ) );
		if ( ( is_array( $v ) && $v ) || ( is_string( $v ) && '' !== trim( $v ) ) ) {
			return $v;
		}
	}
	return '';
}

/** Whether the AI log can be read on this site: any item has one, or the filter says. Kept a day ("no" an hour). */
function rankweb_seo_score_ai_log_available(): bool {
	$said = apply_filters( 'rankweb_seo_score_ai_log_available', null );
	if ( null !== $said ) {
		return (bool) $said;
	}
	$kept = get_transient( 'rankweb_seo_score_ai_log' );
	if ( 'yes' === $kept || 'no' === $kept ) {
		return 'yes' === $kept;
	}
	global $wpdb;
	$any = (int) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = %s LIMIT 1", '_sourceweb_ai_log' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- stops at the first row, kept a day; core table name.
	set_transient( 'rankweb_seo_score_ai_log', $any > 0 ? 'yes' : 'no', $any > 0 ? DAY_IN_SECONDS : HOUR_IN_SECONDS ); // a first log is picked up within the hour.
	return $any > 0;
}

/**
 * The SEO-C6 inputs for one item from the AI log.
 *
 * @param WP_Post $post The item.
 * @return array For RankWeb_Seo_Score::c6().
 */
function rankweb_seo_score_c6_inputs( WP_Post $post ): array {
	$id  = (int) $post->ID;
	$log = get_post_meta( $id, '_sourceweb_ai_log', true );
	$log = is_string( $log ) && '' !== $log && null !== json_decode( $log, true ) ? json_decode( $log, true ) : $log;
	$fields = array();
	if ( is_array( $log ) ) {
		if ( isset( $log['fields'] ) ) {
			$fields = (array) $log['fields'];
		} elseif ( array_keys( $log ) === range( 0, count( $log ) - 1 ) ) {
			$fields = $log; // a list of field names.
		} else {
			$fields = array_keys( array_filter( $log ) ); // field => true
		}
		$fields = array_values( array_filter( array_map( 'strval', array_filter( $fields, 'is_scalar' ) ), 'strlen' ) );
	} elseif ( is_string( $log ) && '' !== trim( $log ) ) {
		$fields = array_filter( array_map( 'trim', explode( ',', $log ) ) );
	}
	$review = get_post_meta( $id, '_sourceweb_ai_review', true );
	$review = is_string( $review ) && null !== json_decode( $review, true ) && is_array( json_decode( $review, true ) ) ? json_decode( $review, true ) : $review;
	$reviewed = null;
	$rtime    = null;
	if ( is_array( $review ) ) {
		$reviewed = array_key_exists( 'reviewed', $review ) ? ! empty( $review['reviewed'] ) : null; // a record that does not say: Missing.
		$rtime    = isset( $review['date'] ) && false !== strtotime( (string) $review['date'] ) ? (int) strtotime( (string) $review['date'] ) : null;
	} elseif ( '' !== (string) $review ) {
		$reviewed = in_array( strtolower( (string) $review ), array( '1', 'yes', 'true' ), true );
	} elseif ( metadata_exists( 'post', $id, '_sourceweb_ai_review' ) ) {
		$reviewed = false;
	} elseif ( $fields ) {
		$reviewed = false; // an item with AI-written fields and no review record has not been reviewed.
	}
	$disclosure = metadata_exists( 'post', $id, '_sourceweb_ai_disclosure' ) || $fields ? (string) get_post_meta( $id, '_sourceweb_ai_disclosure', true ) : null;
	$overlap    = get_post_meta( $id, '_sourceweb_ai_overlap', true );
	$author     = get_userdata( (int) $post->post_author );
	$profile    = $author ? ( '' !== trim( (string) $author->display_name ) && $author->display_name !== $author->user_login && '' !== trim( (string) $author->description ) ) : null;
	return array(
		'log_available'  => rankweb_seo_score_ai_log_available(),
		'ai_fields'      => $fields,
		'reviewed'       => $reviewed,
		'review_time'    => $rtime,
		'published'      => 'publish' === $post->post_status ? (int) get_post_time( 'U', true, $post ) : null,
		'disclosure'     => $disclosure,
		'author_profile' => $profile,
		'overlap'        => is_numeric( $overlap ) ? (float) $overlap : null,
		'ai_images'      => apply_filters( 'rankweb_seo_score_ai_images', null, $post ),
	);
}

/**
 * The body the score reads, as visitors see it (the Notion page: "read from the rendered page"). A Page built at run time
 * (the front page, a hub, or one made of patterns or shortcodes) and the rendered types use the published page's <main>,
 * as Rank Math's analysis in RankWeb does (analysis.php, kept 12 hours). Anything else has its blocks rendered, so a
 * pattern or a reusable block counts with its text, not as one comment. Until 19 Dec 2026 the stored text was read raw: the
 * home page of wugweb.com (a pattern) counted 0 words, where visitors see about 750.
 *
 * @param WP_Post $post The item.
 * @return string HTML.
 */
function rankweb_seo_score_body_html( WP_Post $post ): string {
	if ( function_exists( 'rankweb_seo_analysis_content' ) && ! rankweb_seo_score_quick() ) {
		$main = (string) rankweb_seo_analysis_content( $post );
		if ( '' !== trim( $main ) ) {
			return $main;
		}
	}
	$content = (string) $post->post_content;
	if ( function_exists( 'do_blocks' ) && function_exists( 'has_blocks' ) && has_blocks( $content ) ) {
		$content = do_blocks( $content );
	}
	return strip_shortcodes( $content );
}

/**
 * While on, scoring reads the saved content instead of fetching the page as visitors see it: a save must not wait for a
 * request to the site (up to 30 seconds). The page itself is read a moment later by a scheduled rescore.
 *
 * @param bool|null $set Turn it on or off; null reads it.
 */
function rankweb_seo_score_quick( ?bool $set = null ): bool {
	static $on = false;
	if ( null !== $set ) {
		$on = $set;
	}
	return $on;
}

/** Whether a post's score reads the page as visitors see it (a built Page or a rendered type), which takes a request to the site. */
function rankweb_seo_score_needs_page( WP_Post $post ): bool {
	if ( 'publish' !== $post->post_status || ! function_exists( 'rankweb_seo_analysis_content' ) ) {
		return false;
	}
	$types = defined( 'RANKWEB_SEO_RENDERED_TYPES' ) ? (array) RANKWEB_SEO_RENDERED_TYPES : array();
	return in_array( $post->post_type, $types, true ) || ( function_exists( 'rankweb_seo_page_is_built' ) && rankweb_seo_page_is_built( $post ) );
}

/**
 * The schema type the item prints, and whether it is one a printer emits. RankWeb's own choice first; with Rank Math
 * active, the types of the item's Rank Math schemas (post meta rank_math_schema_<Type>), else Rank Math's default for the
 * post type (Titles & Meta). Rank Math prints whatever it stores, so its types count as valid. A type that is only FAQPage
 * or HowTo is kept as such (the model scores it 0: those rich results are retired). Until 19 Dec 2026 only RankWeb's own field
 * was read, so every page whose schema Rank Math prints scored 0 here.
 *
 * @param WP_Post $post The item.
 * @return array{type:string,valid:bool}
 */
function rankweb_seo_score_schema_type( WP_Post $post ): array {
	$id  = (int) $post->ID;
	$own = rankweb_seo_score_own_head() ? (string) get_post_meta( $id, '_rankweb_schema_type', true ) : ''; // under Rank Math, RankWeb's choice is never printed
	if ( '' !== $own ) {
		$known = function_exists( 'rankweb_schema_types' ) ? (array) rankweb_schema_types() : array();
		return array(
			'type'  => $own,
			'valid' => in_array( $own, $known, true ),
		);
	}
	if ( ! defined( 'RANK_MATH_VERSION' ) ) {
		return array(
			'type'  => '',
			'valid' => false,
		);
	}
	$types = array();
	foreach ( (array) get_post_custom_keys( $id ) as $key ) {
		if ( 0 === strpos( (string) $key, 'rank_math_schema_' ) ) {
			$types[] = substr( (string) $key, strlen( 'rank_math_schema_' ) );
		}
	}
	if ( ! $types ) {
		$titles  = (array) get_option( 'rank-math-options-titles', array() );
		$default = strtolower( (string) ( $titles[ 'pt_' . $post->post_type . '_default_rich_snippet' ] ?? '' ) );
		$map     = array(
			'article'    => 'Article',
			'blogposting' => 'BlogPosting',
			'newsarticle' => 'NewsArticle',
			'service'    => 'Service',
			'product'    => 'Product',
			'course'     => 'Course',
			'event'      => 'Event',
			'jobposting' => 'JobPosting',
			'book'       => 'Book',
			'recipe'     => 'Recipe',
			'music'      => 'MusicGroup',
			'person'     => 'Person',
			'restaurant' => 'Restaurant',
			'video'      => 'VideoObject',
			'software'   => 'SoftwareApplication',
		);
		if ( '' !== $default && 'off' !== $default ) {
			$types[] = $map[ $default ] ?? ucfirst( $default );
		}
	}
	// A type beyond the retired FAQPage / HowTo, when there is one; WebPage only when nothing more specific is printed.
	$specific = array_values( array_diff( $types, array( 'FAQPage', 'HowTo', 'WebPage' ) ) );
	$type     = $specific ? $specific[0] : ( in_array( 'WebPage', $types, true ) ? 'WebPage' : ( $types[0] ?? '' ) );
	return array(
		'type'  => $type,
		'valid' => '' !== $type,
	);
}

/** Whether RankWeb writes the page head. Only then are its own robots, schema and share fields printed, and counted here. */
function rankweb_seo_score_own_head(): bool {
	return function_exists( 'rankweb_prints_head' ) && rankweb_prints_head();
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
	$content  = rankweb_seo_score_body_html( $post );
	if ( function_exists( 'wp_filter_content_tags' ) ) {
		$content = wp_filter_content_tags( $content, 'the_content' ); // width, height and loading as WordPress prints them
	}
	$facts    = RankWeb_Seo_Score_Facts::from_html( $content, rankweb_seo_score_host() );
	$rendered = in_array( $post->post_type, rankweb_seo_score_rendered_types(), true );
	$own_head = rankweb_seo_score_own_head();
	$noindex  = rankweb_is_noindex_item( $id ) || ( $own_head && '1' === (string) get_post_meta( $id, '_rankweb_noindex', true ) );

	// Share text: RankWeb's own fields (only when RankWeb writes the head, as only then are they printed), then Rank Math's;
	// an empty one falls back to the SEO title and description, as the page prints. The image is the first of: RankWeb's
	// share image (own head only), Rank Math's share image, the featured image. A share image given only as an address (no
	// attachment to read its size from) cannot be measured: the check is then Missing, never a fail.
	$og_title = $own_head ? trim( (string) get_post_meta( $id, '_rankweb_og_title', true ) ) : '';
	$og_title = '' !== $og_title ? $og_title : trim( (string) get_post_meta( $id, 'rank_math_facebook_title', true ) );
	$og_desc  = $own_head ? trim( (string) get_post_meta( $id, '_rankweb_og_description', true ) ) : '';
	$og_desc  = '' !== $og_desc ? $og_desc : trim( (string) get_post_meta( $id, 'rank_math_facebook_description', true ) );
	$att      = (int) get_post_meta( $id, 'rank_math_facebook_image_id', true );
	$att      = $att ? $att : (int) get_post_thumbnail_id( $id );
	$own_url  = $own_head ? trim( (string) get_post_meta( $id, '_rankweb_og_image', true ) ) : '';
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
	$schema      = rankweb_seo_score_schema_type( $post );
	$schema_type = $schema['type'];
	$https       = 'https' === (string) wp_parse_url( home_url(), PHP_URL_SCHEME );
	$reads       = rankweb_seo_score_reads( $id );
	$c2          = array(
		'cwv'             => RankWeb_Seo_Score::cwv( null === $reads['lcp_ms'] ? null : $reads['lcp_ms'] / 1000, $reads['inp_ms'], $reads['cls'] ),
		'indexed'         => null === $reads['indexed'] ? RankWeb_Seo_Score::MISSING : ( $reads['indexed'] ? 100.0 : 0.0 ),
		'canonical'       => RankWeb_Seo_Score::canonical( rankweb_seo_score_site_canonical() ),
		'sitemap'         => rankweb_seo_score_in_sitemap( $post, $noindex ),
		'structured_data' => RankWeb_Seo_Score::structured_data( $schema_type, true, $schema['valid'] ),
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

	// SEO-C5: snippet allowed and a schema type set from RankWeb's own fields; AI summary and key takeaways from the fields the
	// settings name; citability and the AEO check as stored by the run that makes them. Anything not read is Missing.
	$summary   = rankweb_seo_score_meta_from_setting( $id, 'RANKWEB_SEO_SCORE_SUMMARY_META' );
	$takeaways = rankweb_seo_score_meta_from_setting( $id, 'RANKWEB_SEO_SCORE_TAKEAWAYS_META' );
	if ( is_string( $takeaways ) ) {
		$decoded   = json_decode( $takeaways, true );
		$takeaways = is_array( $decoded ) ? $decoded : preg_split( '/\r\n|\r|\n/', $takeaways );
	}
	$robots  = (array) get_post_meta( $id, 'rank_math_robots', true );
	$blocked = in_array( 'nosnippet', $robots, true ) || ( $own_head && ( '1' === (string) get_post_meta( $id, '_rankweb_nosnippet', true ) || '0' === (string) get_post_meta( $id, '_rankweb_max_snippet', true ) ) );
	$c5      = array(
		'snippet'     => $blocked ? 0.0 : 100.0,
		'citability'  => RankWeb_Seo_Score::stored_percent( get_post_meta( $id, '_rankweb_citability', true ) ),
		'ai_summary'  => RankWeb_Seo_Score::ai_summary( null === $summary ? null : ( is_array( $summary ) ? implode( ' ', array_map( 'strval', $summary ) ) : (string) $summary ) ),
		'takeaways'   => RankWeb_Seo_Score::takeaways( null === $takeaways ? null : array_map( 'strval', (array) $takeaways ) ),
		'schema_type' => '' !== $schema_type ? 100.0 : 0.0,
		'aeo'         => RankWeb_Seo_Score::stored_percent( get_post_meta( $id, '_rankweb_aeo', true ) ),
	);

	// SEO-C6 from the AI log: the Governance figure beside the score (weight 0 in the score itself, S5).
	$c6 = RankWeb_Seo_Score::c6( rankweb_seo_score_c6_inputs( $post ) );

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
		$to = ( '' !== $to && function_exists( 'rankweb_item_redirect_allowed' ) && ! rankweb_item_redirect_allowed( $to ) ) ? '' : $to; // a refused address does not redirect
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
		'flags'           => $res['flags'],
		'governance'      => array(
			'score'    => null === $res['governance']['score'] ? null : (int) RankWeb_Seo_Score::round( $res['governance']['score'] ),
			'coverage' => null === $res['governance']['coverage'] ? null : (int) RankWeb_Seo_Score::round( $res['governance']['coverage'] ),
		),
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
	// The scored types only (the same as the SEO Score screen), so the Dashboard, the bar and the screen show one figure.
	$types = function_exists( 'rankweb_sidebar_post_types' ) ? array_values( array_filter( array_map( 'strval', (array) rankweb_sidebar_post_types() ) ) ) : array();
	$types = $types ? $types : array( 'post', 'page' );
	$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
	$row   = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one aggregate, kept an hour.
		$wpdb->prepare(
			"SELECT AVG( CAST( pm.meta_value AS UNSIGNED ) ) AS avg_score, COUNT(*) AS n FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND p.post_status = 'publish' AND p.post_type IN ($in)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- core table names; $in is placeholders only.
			array_merge( array( '_rankweb_seo_score_n' ), $types )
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
	delete_transient( 'rankweb_seo_score_rows' );
	return $res;
}

/**
 * Every stored score, for the SEO Score screen: published items of the scored types, each with its stored result. One query;
 * kept an hour and dropped whenever a score is stored. Nothing is worked out here: an item never scored has 'res' null.
 *
 * @return array[] [ { id, title, type, res } ], in title order.
 */
function rankweb_seo_score_rows(): array {
	$kept = get_transient( 'rankweb_seo_score_rows' );
	if ( is_array( $kept ) ) {
		return $kept;
	}
	global $wpdb;
	$types = array_values( array_filter( array_map( 'strval', (array) rankweb_sidebar_post_types() ) ) );
	if ( ! $types ) {
		return array();
	}
	$in   = implode( ',', array_fill( 0, count( $types ), '%s' ) );
	$rows = (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one read for the screen, kept an hour.
		$wpdb->prepare(
			"SELECT p.ID, p.post_title, p.post_type, m.meta_value FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.post_status = 'publish' AND p.post_type IN ($in) ORDER BY p.post_title", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is placeholders only.
			array_merge( array( RANKWEB_SEO_SCORE_META ), $types )
		),
		ARRAY_A
	);
	$out = array();
	foreach ( $rows as $r ) {
		$res   = null === $r['meta_value'] ? null : json_decode( (string) $r['meta_value'], true );
		$out[] = array(
			'id'    => (int) $r['ID'],
			'title' => (string) $r['post_title'],
			'type'  => (string) $r['post_type'],
			'res'   => is_array( $res ) ? $res : null,
		);
	}
	set_transient( 'rankweb_seo_score_rows', $out, HOUR_IN_SECONDS );
	return $out;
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
		// Score now from the saved content, without a request to the site; a page that is read as visitors see it is
		// scored again from that page a few seconds later, in the background.
		rankweb_seo_score_quick( true );
		rankweb_seo_score_store( (int) $post_id );
		rankweb_seo_score_quick( false );
		if ( rankweb_seo_score_needs_page( $post ) && ! wp_next_scheduled( 'rankweb_seo_score_refresh', array( (int) $post_id ) ) ) {
			wp_schedule_single_event( time() + 10, 'rankweb_seo_score_refresh', array( (int) $post_id ) );
		}
	},
	100,
	2
);

/** The background rescore after a save: reads the page as visitors see it. */
add_action(
	'rankweb_seo_score_refresh',
	function ( $post_id ) {
		rankweb_seo_score_store( (int) $post_id );
	}
);

/* ---------- Score all: every published page of the scored types, in the background ---------- */

const RANKWEB_SEO_SCORE_RUN   = 'rankweb_seo_score_run';
const RANKWEB_SEO_SCORE_BATCH = 5;

/** The run's state: { ids[], done, total, started, finished } ('' when none has run). */
function rankweb_seo_score_run(): array {
	$run = get_option( RANKWEB_SEO_SCORE_RUN, array() );
	return is_array( $run ) ? $run : array();
}

/** Whether a run is going. */
function rankweb_seo_score_running(): bool {
	$run = rankweb_seo_score_run();
	return ! empty( $run['total'] ) && empty( $run['finished'] );
}

/**
 * Start scoring every published page of the scored types: the IDs are listed now and scored RANKWEB_SEO_SCORE_BATCH at a time
 * by a chain of scheduled events, so no request scores more than one batch. A run already going is left alone.
 *
 * @return int Pages queued (0 when a run is already going).
 */
function rankweb_seo_score_start_all(): int {
	if ( rankweb_seo_score_running() ) {
		return 0;
	}
	$ids = array_map( static fn( $r ) => (int) $r['id'], function_exists( 'rankweb_seo_score_rows' ) ? rankweb_seo_score_rows() : array() );
	$ids = array_values( array_filter( $ids ) );
	update_option(
		RANKWEB_SEO_SCORE_RUN,
		array(
			'ids'      => $ids,
			'done'     => 0,
			'total'    => count( $ids ),
			'started'  => time(),
			'finished' => $ids ? 0 : time(),
		),
		false
	);
	if ( $ids && ! wp_next_scheduled( 'rankweb_seo_score_batch' ) ) {
		wp_schedule_single_event( time(), 'rankweb_seo_score_batch' );
	}
	return count( $ids );
}

/**
 * One batch of the run; schedules the next until every page is scored.
 *
 * @param int $size Pages in this batch (the screen's own nudge takes fewer than a scheduled batch).
 */
function rankweb_seo_score_batch( int $size = RANKWEB_SEO_SCORE_BATCH ): void {
	$run = rankweb_seo_score_run();
	if ( empty( $run['total'] ) || ! empty( $run['finished'] ) ) {
		return;
	}
	$ids  = array_values( (array) ( $run['ids'] ?? array() ) );
	$done = (int) ( $run['done'] ?? 0 );
	foreach ( array_slice( $ids, $done, $size ) as $id ) {
		rankweb_seo_score_store( (int) $id ); // reads the page as visitors see it: a request each
		++$done;
		$run['done']    = $done;
		$run['touched'] = time();
		update_option( RANKWEB_SEO_SCORE_RUN, $run, false ); // progress kept page by page, so a request cut short loses one page at most
	}
	if ( $done >= count( $ids ) ) {
		$run['finished'] = time();
		$run['ids']      = array(); // the list is not kept once the run is over
	}
	update_option( RANKWEB_SEO_SCORE_RUN, $run, false );
	if ( empty( $run['finished'] ) ) {
		wp_schedule_single_event( time() + 5, 'rankweb_seo_score_batch' );
	}
}
add_action( 'rankweb_seo_score_batch', static fn() => rankweb_seo_score_batch() );

/**
 * A run whose scheduled batch has not come for a minute (WP-Cron needs visits, and some hosts block its loopback):
 * the SEO Score screen runs the next batch itself when it is opened, so a run always finishes.
 */
function rankweb_seo_score_nudge(): void {
	$run = rankweb_seo_score_run();
	if ( rankweb_seo_score_running() && time() - (int) ( $run['touched'] ?? $run['started'] ?? 0 ) > 60 ) {
		rankweb_seo_score_batch( 2 ); // a small step, so the screen still opens quickly
	}
}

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
