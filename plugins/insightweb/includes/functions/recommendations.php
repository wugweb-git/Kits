<?php
/**
 * Recommendations on the Overview: a short list of things worth doing, worked out from the stored Search Console rows by
 * rules, with no AI and no request. Three kinds:
 *  - striking distance: a search term that ranks just off page one (positions 4–20 by default, set on Settings) and is shown often. Ordered by the
 *    keyword score of includes/functions/score.php (demand, opportunity, engagement, momentum).
 *  - low click rate: a page that ranks in the top 10 but is clicked far less than that position usually is.
 *  - duplicate address: one page that Search Console reports under more than one spelling (trailing slash, capitals,
 *    index file), so its figures are split.
 *
 * An "Explain with AI" button under each item uses insightweb_ai_generate_text() and only exists while an AI connection
 * is set up. It sends only that item's own text and figures, built here on the server, and only when pressed.
 *
 * Hooks: the box is added with the filter insightweb_si_overview_boxes (callback insightweb_si_box_recommendations()),
 * and the item list can be changed with the filter insightweb_recommendations.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The click rate a page at this position usually gets (a rough curve, only used to spot a page far below it).
 *
 * @param float $pos Average position.
 * @return float 0–1.
 */
function insightweb_rec_expected_ctr( float $pos ): float {
	if ( $pos <= 1.5 ) {
		return 0.28;
	}
	if ( $pos <= 2.5 ) {
		return 0.15;
	}
	if ( $pos <= 3.5 ) {
		return 0.10;
	}
	if ( $pos <= 5.5 ) {
		return 0.06;
	}
	return 0.03;
}

/**
 * The spelling-independent form of a page path: no query, lower case, no index file, no trailing slash.
 *
 * @param string $path A site path.
 */
function insightweb_rec_path_key( string $path ): string {
	$p = strtolower( (string) strtok( $path, '?#' ) );
	$p = (string) preg_replace( '#/index\.(html?|php)$#', '/', $p );
	$p = rtrim( $p, '/' );
	return '' === $p ? '/' : $p;
}

/**
 * Build the list from facts. Pure: no WordPress, so a test can feed it any case.
 *
 * @param array<int,array{label:string,impr:int,clicks:int,pos:float|null,roles?:int,dismissed?:int,growth?:float|null,trends?:int|null}> $keywords Search terms, 28 days.
 * @param array<string,array{clicks:int,impr:int,pos:float|null}>                                                                          $pages    path => figures, 28 days.
 * @param array{min_impr?:int,min_page_impr?:int,limit?:int,from?:int,to?:int}                                                             $opt      Thresholds.
 * @return array<int,array{id:string,type:string,title:string,detail:string,target:string,score:int,facts:string}>
 */
function insightweb_rec_build( array $keywords, array $pages, array $opt = array() ): array {
	$min_impr      = (int) ( $opt['min_impr'] ?? 50 );
	$from          = (float) ( $opt['from'] ?? 8 ); // striking distance; the Overview passes the Settings range
	$to            = (float) ( $opt['to'] ?? 20 );
	$min_page_impr = (int) ( $opt['min_page_impr'] ?? 100 );
	$limit         = (int) ( $opt['limit'] ?? 10 );
	$exclude       = defined( 'INSIGHTWEB_KW_ROLE_EXCLUDE' ) ? (int) INSIGHTWEB_KW_ROLE_EXCLUDE : 128;
	$out           = array();

	foreach ( $keywords as $k ) {
		$pos  = isset( $k['pos'] ) && null !== $k['pos'] ? (float) $k['pos'] : null;
		$impr = (int) ( $k['impr'] ?? 0 );
		if ( null === $pos || $pos < $from || $pos > $to || $impr < $min_impr || ! empty( $k['dismissed'] ) || ( (int) ( $k['roles'] ?? 0 ) & $exclude ) ) {
			continue;
		}
		$clicks = (int) ( $k['clicks'] ?? 0 );
		$score  = insightweb_si_score(
			array(
				'impr'   => $impr,
				'clicks' => $clicks,
				'pos'    => $pos,
				'growth' => $k['growth'] ?? null,
				'trends' => $k['trends'] ?? null,
			)
		)['score'];
		$label  = (string) $k['label'];
		$out[]  = array(
			'id'     => substr( md5( 'striking|' . $label ), 0, 12 ),
			'type'   => 'striking',
			/* translators: %s: a search term. */
			'title'  => sprintf( __( 'Push "%s" onto page one', 'insightweb' ), $label ),
			/* translators: 1: average position, 2: impressions, 3: clicks. */
			'detail' => sprintf( __( 'Average position %1$s, %2$d impressions and %3$d clicks in 28 days. A better title, a closer match in the opening text and a link or two from related pages is the usual next step.', 'insightweb' ), number_format_i18n( $pos, 1 ), $impr, $clicks ),
			'target' => $label,
			'score'  => $score,
			'facts'  => sprintf( 'Search term: "%s". Average position over 28 days: %.1f. Impressions: %d. Clicks: %d.', $label, $pos, $impr, $clicks ),
		);
	}

	$groups = array();
	foreach ( $pages as $path => $f ) {
		$path = (string) $path;
		$impr = (int) ( $f['impr'] ?? 0 );
		$pos  = isset( $f['pos'] ) && null !== $f['pos'] ? (float) $f['pos'] : null;
		$groups[ insightweb_rec_path_key( $path ) ][ $path ] = $f;
		if ( null === $pos || $pos > 10 || $impr < $min_page_impr ) {
			continue;
		}
		$ctr = $impr > 0 ? (int) ( $f['clicks'] ?? 0 ) / $impr : 0.0;
		$exp = insightweb_rec_expected_ctr( $pos );
		if ( $ctr >= $exp / 2 ) {
			continue;
		}
		$out[] = array(
			'id'     => substr( md5( 'ctr|' . $path ), 0, 12 ),
			'type'   => 'low-ctr',
			/* translators: %s: a page address. */
			'title'  => sprintf( __( 'Few people click %s', 'insightweb' ), $path ),
			/* translators: 1: average position, 2: impressions, 3: click rate in percent, 4: usual click rate in percent. */
			'detail' => sprintf( __( 'It averages position %1$s with %2$d impressions, but only %3$s%% click through (about %4$s%% is usual there). Look at its title and description as they appear in search.', 'insightweb' ), number_format_i18n( $pos, 1 ), $impr, number_format_i18n( $ctr * 100, 1 ), number_format_i18n( $exp * 100, 0 ) ),
			'target' => $path,
			'score'  => (int) min( 100, round( ( $exp - $ctr ) / $exp * 60 + min( 40, $impr / 50 ) ) ),
			'facts'  => sprintf( 'Page path: %s. Average position over 28 days: %.1f. Impressions: %d. Click rate: %.1f%% (usual at that position: about %.0f%%).', $path, $pos, $impr, $ctr * 100, $exp * 100 ),
		);
	}

	foreach ( $groups as $key => $variants ) {
		if ( count( $variants ) < 2 ) {
			continue;
		}
		$paths = array_keys( $variants );
		sort( $paths );
		$impr  = array_sum( array_map( fn( $f ) => (int) ( $f['impr'] ?? 0 ), $variants ) );
		if ( $impr < $min_page_impr ) {
			continue;
		}
		$out[] = array(
			'id'     => substr( md5( 'dup|' . $key ), 0, 12 ),
			'type'   => 'duplicate',
			/* translators: %s: a page address. */
			'title'  => sprintf( __( 'One page is counted under more than one address: %s', 'insightweb' ), $key ),
			/* translators: 1: the addresses, 2: impressions. */
			'detail' => sprintf( __( 'Search Console reports %1$s separately (%2$d impressions together), so its figures are split. Check that one address is the canonical one and the others redirect to it.', 'insightweb' ), implode( ', ', $paths ), $impr ),
			'target' => $key,
			'score'  => (int) min( 100, 40 + $impr / 50 ),
			'facts'  => sprintf( 'One page appears in Search Console under these addresses: %s. Together they have %d impressions in 28 days.', implode( ', ', $paths ), $impr ),
		);
	}

	usort( $out, fn( $a, $b ) => $b['score'] <=> $a['score'] );
	return array_slice( $out, 0, max( 1, $limit ) );
}

/**
 * The list for this site, from the stored rows. Empty until Search Console rows are stored.
 *
 * @param int $limit How many at most.
 * @return array<int,array{id:string,type:string,title:string,detail:string,target:string,score:int,facts:string}>
 */
function insightweb_recommendations( int $limit = 10 ): array {
	global $wpdb;
	if ( ! function_exists( 'insightweb_si_ready' ) || ! insightweb_si_ready() ) {
		return array();
	}
	list( $from, $to ) = function_exists( 'insightweb_si_quick_range' ) ? insightweb_si_quick_range() : array( 8, 20 );
	$rows              = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT label, impr28, clicks28, pos28, roles, dismissed FROM %i WHERE impr28 > 0 AND pos28 >= %d AND pos28 <= %d ORDER BY impr28 DESC LIMIT 200', insightweb_si_table( 'keywords' ), $from, $to ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$kw   = array();
	foreach ( $rows as $r ) {
		$kw[] = array(
			'label'     => (string) $r->label,
			'impr'      => (int) $r->impr28,
			'clicks'    => (int) $r->clicks28,
			'pos'       => null === $r->pos28 ? null : (float) $r->pos28,
			'roles'     => (int) $r->roles,
			'dismissed' => (int) $r->dismissed,
		);
	}
	$pages = function_exists( 'insightweb_si_page_metrics' ) ? insightweb_si_page_metrics( array(), 28 ) : array();
	$list  = insightweb_rec_build(
		$kw,
		$pages,
		array(
			'limit' => $limit,
			'from'  => $from,
			'to'    => $to,
		)
	);
	return (array) apply_filters( 'insightweb_recommendations', $list );
}

/** The prompt for one item: only its own facts, no site name, address or visitor data. */
function insightweb_rec_prompt( array $rec ): string {
	return "You advise on search performance for a website. Below are facts about one finding, taken from Search Console. In under 120 words, plain language, say the most likely reasons and the one or two safest things to try first. Do not invent figures. Do not ask for more information.\n\nFinding: " . (string) $rec['title'] . "\n" . (string) $rec['facts'];
}

/** The transient that holds an explanation for one user and item. */
function insightweb_rec_explain_key( string $id ): string {
	return 'insightweb_explain_' . get_current_user_id() . '_' . preg_replace( '/[^a-f0-9]/', '', $id );
}

/** Overview box: the list. Prints nothing when there is nothing to recommend. */
function insightweb_si_box_recommendations(): void {
	$list = insightweb_recommendations( 10 );
	if ( ! $list ) {
		return;
	}
	$ai = current_user_can( 'manage_options' ) && '' !== insightweb_ai_text_source();
	echo '<ul class="insightweb-recs">';
	foreach ( $list as $r ) {
		echo '<li id="insightweb-rec-' . esc_attr( $r['id'] ) . '"><strong>' . esc_html( $r['title'] ) . '</strong><br>' . esc_html( $r['detail'] );
		$ex = $ai ? get_transient( insightweb_rec_explain_key( $r['id'] ) ) : false;
		if ( is_array( $ex ) ) {
			echo '<div class="insightweb-rec-ai"><em>' . esc_html( isset( $ex['error'] ) ? $ex['error'] : __( 'AI explanation', 'insightweb' ) ) . '</em>' . ( isset( $ex['text'] ) ? '<br>' . nl2br( esc_html( $ex['text'] ) ) : '' ) . '</div>';
		}
		if ( $ai ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="insightweb_explain"><input type="hidden" name="rec" value="' . esc_attr( $r['id'] ) . '">';
			wp_nonce_field( 'insightweb_explain' );
			echo '<button type="submit" class="button button-small">' . esc_html__( 'Explain with AI', 'insightweb' ) . '</button></form>';
		}
		echo '</li>';
	}
	echo '</ul>';
	if ( $ai ) {
		echo '<p class="description">' . esc_html( insightweb_ai_sent_notice() ) . '</p>';
	}
}

/**
 * Add the box to the Overview list, after Priorities when it is there. Hooked to insightweb_si_overview_boxes.
 *
 * @param mixed $boxes key => [ title, callback ].
 * @return array
 */
function insightweb_recommendations_register_box( $boxes ) {
	$boxes = is_array( $boxes ) ? $boxes : array();
	$box   = array( 'recommendations' => array( __( 'Recommendations', 'insightweb' ), 'insightweb_si_box_recommendations' ) );
	if ( ! isset( $boxes['priorities'] ) ) {
		return $box + $boxes;
	}
	$out = array();
	foreach ( $boxes as $k => $v ) {
		$out[ $k ] = $v;
		if ( 'priorities' === $k ) {
			$out += $box;
		}
	}
	return $out;
}
add_filter( 'insightweb_si_overview_boxes', 'insightweb_recommendations_register_box' );

// The Explain with AI button: administrators only, nonce checked, one item, the text built here.
add_action(
	'admin_post_insightweb_explain',
	function () {
		check_admin_referer( 'insightweb_explain' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'insightweb' ), '', array( 'response' => 403 ) );
		}
		$id   = isset( $_POST['rec'] ) ? preg_replace( '/[^a-f0-9]/', '', sanitize_text_field( wp_unslash( $_POST['rec'] ) ) ) : '';
		$text = null;
		foreach ( insightweb_recommendations( 10 ) as $r ) {
			if ( $r['id'] === $id ) {
				$text = insightweb_ai_generate_text( insightweb_rec_prompt( $r ) );
				break;
			}
		}
		if ( is_wp_error( $text ) ) {
			set_transient( insightweb_rec_explain_key( $id ), array( 'error' => $text->get_error_message() ), 10 * MINUTE_IN_SECONDS );
		} elseif ( is_string( $text ) && '' !== trim( $text ) ) {
			set_transient( insightweb_rec_explain_key( $id ), array( 'text' => mb_substr( trim( $text ), 0, 2000 ) ), 10 * MINUTE_IN_SECONDS );
		}
		$back = function_exists( 'insightweb_si_url' ) ? insightweb_si_url( 'overview' ) : admin_url( 'admin.php' );
		wp_safe_redirect( $back . '#insightweb-rec-' . $id );
		exit;
	}
);
