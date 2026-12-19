<?php
/**
 * The SEO Score tab (admin.php?page=rankweb-score): the site's score, its six parts with what each checks, the ten lowest pages,
 * and every page with its parts. Each part and each page cell explains itself on hover or keyboard focus (rankweb_why()).
 * Reads only the stored results (rankweb_seo_score_rows()); nothing is worked out while the page loads.
 * Owner, 19 Dec 2026: "i need to see it and its breakout (tooltipped)"; reuse InsightWeb's UI (cards, ring, why).
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The six parts, as the Notion page "SEO Score" names them, with what each looks at. */
function rankweb_score_parts(): array {
	return array(
		'C1' => array( __( 'Content and on-page', 'rankweb' ), __( 'The title, description and focus keyword, the text: its length, readability, subheadings and images, the address, freshness and the share card.', 'rankweb' ) ),
		'C2' => array( __( 'Technical and indexing', 'rankweb' ), __( 'Core Web Vitals, whether Google has indexed the page, the canonical address, the sitemap, structured data, image sizes, HTTPS and the mobile viewport. A page needs data here to be scored.', 'rankweb' ) ),
		'C3' => array( __( 'Accessibility', 'rankweb' ), __( 'Open issues from the Accessibility Checker plugin, after a scan newer than the page\'s last change. No data until that plugin is installed and has scanned the page.', 'rankweb' ) ),
		'C4' => array( __( 'Links', 'rankweb' ), __( 'Links to the page from the site, its links out, broken links, how deep it sits, the anchor text mix and external links.', 'rankweb' ) ),
		'C5' => array( __( 'AI and answer readiness', 'rankweb' ), __( 'Whether snippets are allowed, a schema type, an AI summary and key takeaways, citability and the answer check.', 'rankweb' ) ),
		'C6' => array( __( 'AI-made content and provenance', 'rankweb' ), __( 'Review, overlap, disclosure, author and image labels for AI-made content, from the AI log. Shown as Governance beside the score, not counted in it.', 'rankweb' ) ),
	);
}

/** The name of each check, for the tooltips. */
function rankweb_score_check_names(): array {
	return array(
		'title'           => __( 'Title', 'rankweb' ),
		'description'     => __( 'Description', 'rankweb' ),
		'kw_early_body'   => __( 'Keyword early in the text', 'rankweb' ),
		'kw_subheading'   => __( 'Keyword in a subheading', 'rankweb' ),
		'length'          => __( 'Length', 'rankweb' ),
		'images_alt'      => __( 'Images and alt text', 'rankweb' ),
		'readability'     => __( 'Readability', 'rankweb' ),
		'url'             => __( 'Address', 'rankweb' ),
		'freshness'       => __( 'Freshness', 'rankweb' ),
		'share'           => __( 'Share card', 'rankweb' ),
		'cwv'             => __( 'Core Web Vitals', 'rankweb' ),
		'indexed'         => __( 'Indexed by Google', 'rankweb' ),
		'canonical'       => __( 'Canonical address', 'rankweb' ),
		'sitemap'         => __( 'In the sitemap', 'rankweb' ),
		'structured_data' => __( 'Structured data', 'rankweb' ),
		'images'          => __( 'Image sizes', 'rankweb' ),
		'https_mobile'    => __( 'HTTPS and mobile', 'rankweb' ),
		'not_orphan'      => __( 'Linked from the site', 'rankweb' ),
		'links_fine'      => __( 'No broken links', 'rankweb' ),
		'links_out'       => __( 'Links out', 'rankweb' ),
		'anchor'          => __( 'Anchor text mix', 'rankweb' ),
		'depth'           => __( 'Click depth', 'rankweb' ),
		'external'        => __( 'External links', 'rankweb' ),
		'snippet'         => __( 'Snippets allowed', 'rankweb' ),
		'citability'      => __( 'Citability', 'rankweb' ),
		'ai_summary'      => __( 'AI summary', 'rankweb' ),
		'takeaways'       => __( 'Key takeaways', 'rankweb' ),
		'schema_type'     => __( 'Schema type', 'rankweb' ),
		'aeo'             => __( 'Answer check', 'rankweb' ),
		'review'          => __( 'Reviewed', 'rankweb' ),
		'overlap'         => __( 'Overlap', 'rankweb' ),
		'disclosure'      => __( 'Disclosure', 'rankweb' ),
		'author'          => __( 'Author profile', 'rankweb' ),
		'scale'           => __( 'Scale', 'rankweb' ),
		'ai_images'       => __( 'AI images labelled', 'rankweb' ),
	);
}

/**
 * One line per check of a part, for its tooltip: "Title 100 · Description 0 · Length no data". Pure.
 *
 * @param array $checks check => number | 'na' | 'missing'.
 */
function rankweb_score_checks_sentence( array $checks ): string {
	$names = rankweb_score_check_names();
	$parts = array();
	foreach ( $checks as $key => $v ) {
		$name = $names[ $key ] ?? (string) $key;
		if ( 'na' === $v ) {
			$val = __( 'does not apply', 'rankweb' );
		} elseif ( 'missing' === $v || null === $v ) {
			$val = __( 'no data', 'rankweb' );
		} else {
			$val = number_format_i18n( (float) $v );
		}
		/* translators: 1: check name, 2: its value (a number, "no data" or "does not apply"). */
		$parts[] = sprintf( __( '%1$s %2$s', 'rankweb' ), $name, $val );
	}
	return implode( ' · ', $parts );
}

/**
 * A part's tooltip for one page: its checks, or for Accessibility (stored as one figure, no separate checks) where it comes from.
 *
 * @param array  $res Stored result.
 * @param string $c   Part key.
 */
function rankweb_score_part_sentence( array $res, string $c ): string {
	$checks = (array) ( $res['checks'][ $c ] ?? array() );
	if ( $checks ) {
		return rankweb_score_checks_sentence( $checks );
	}
	if ( 'C3' === $c && isset( $res['cohorts']['C3']['score'] ) && null !== $res['cohorts']['C3']['score'] ) {
		return __( 'From the Accessibility Checker plugin\'s open issues on this page, weighted by how serious each is.', 'rankweb' );
	}
	return __( 'No data for this part yet.', 'rankweb' );
}

/** What a page that has no number shows instead, by its stored status. */
function rankweb_score_status_label( string $status ): string {
	return array(
		'not_indexable'   => __( 'Not indexable', 'rankweb' ),
		'redirects'       => __( 'Redirects', 'rankweb' ),
		'removed'         => __( 'Removed', 'rankweb' ),
		'not_enough_data' => __( 'Not enough data', 'rankweb' ),
	)[ $status ] ?? __( 'Not scored yet', 'rankweb' );
}

/**
 * The site's figures from the stored rows. Pure.
 *
 * @param array[] $rows From rankweb_seo_score_rows().
 * @return array { scored[], other[], unscored, not_indexed, avg, parts: C => { avg, n }, governance: { avg, n } }
 */
function rankweb_score_summary( array $rows ): array {
	$out = array(
		'scored'      => array(),
		'other'       => array(),
		'unscored'    => 0,
		'not_indexed' => 0,
		'avg'         => null,
		'parts'       => array(),
		'governance'  => array(
			'avg' => null,
			'n'   => 0,
		),
	);
	$sum  = array();
	$cnt  = array();
	$gsum = 0;
	foreach ( $rows as $r ) {
		$res = $r['res'];
		if ( ! is_array( $res ) ) {
			++$out['unscored'];
			continue;
		}
		if ( in_array( 'not_indexed', (array) ( $res['flags'] ?? array() ), true ) ) {
			++$out['not_indexed'];
		}
		if ( isset( $res['governance']['score'] ) && null !== $res['governance']['score'] ) {
			$gsum += (float) $res['governance']['score'];
			++$out['governance']['n'];
		}
		if ( 'scored' !== ( $res['status'] ?? '' ) || null === ( $res['score'] ?? null ) ) {
			$out['other'][] = $r;
			continue;
		}
		$out['scored'][] = $r;
		foreach ( (array) ( $res['cohorts'] ?? array() ) as $c => $co ) {
			if ( isset( $co['score'] ) && null !== $co['score'] ) {
				$sum[ $c ] = ( $sum[ $c ] ?? 0 ) + (float) $co['score'];
				$cnt[ $c ] = ( $cnt[ $c ] ?? 0 ) + 1;
			}
		}
	}
	if ( $out['scored'] ) {
		$total      = array_sum( array_map( fn( $r ) => (float) $r['res']['score'], $out['scored'] ) );
		$out['avg'] = (int) floor( $total / count( $out['scored'] ) + 0.5 );
	}
	foreach ( array_keys( rankweb_score_parts() ) as $c ) {
		$out['parts'][ $c ] = array(
			'avg' => empty( $cnt[ $c ] ) ? null : (int) floor( $sum[ $c ] / $cnt[ $c ] + 0.5 ),
			'n'   => (int) ( $cnt[ $c ] ?? 0 ),
		);
	}
	if ( $out['governance']['n'] ) {
		$out['governance']['avg'] = (int) floor( $gsum / $out['governance']['n'] + 0.5 );
	}
	usort( $out['scored'], fn( $a, $b ) => (int) $a['res']['score'] <=> (int) $b['res']['score'] );
	return $out;
}

/** A score as ring and number, with its accessible name. */
function rankweb_score_figure( ?int $score, string $name ): string {
	if ( null === $score ) {
		return '<span class="rankweb-meta">' . esc_html__( 'No data', 'rankweb' ) . '</span>';
	}
	return '<span class="rankweb-score">' . rankweb_ring( (float) $score, $name, rankweb_ring_band( $score ) ) . '<span aria-hidden="true">' . esc_html( number_format_i18n( $score ) ) . '</span></span>';
}

/** The page's title linked to its editor. */
function rankweb_score_page_link( array $r ): string {
	$title = '' !== trim( $r['title'] ) ? $r['title'] : __( '(no title)', 'rankweb' );
	$edit  = get_edit_post_link( $r['id'], 'raw' );
	return $edit ? '<a href="' . esc_url( $edit ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title );
}

/** One page's cell for a part: its score with the checks as the tooltip. */
function rankweb_score_part_cell( array $res, string $c ): string {
	$co     = $res['cohorts'][ $c ] ?? array();
	$score  = isset( $co['score'] ) && null !== $co['score'] ? (int) $co['score'] : null;
	$value  = null === $score ? '<span class="rankweb-meta">–</span>' : esc_html( number_format_i18n( $score ) );
	$text   = rankweb_score_part_sentence( $res, $c );
	if ( isset( $co['coverage'] ) && null !== $co['coverage'] ) {
		/* translators: %d: percent of this part's checks that had data. */
		$text .= ' · ' . sprintf( __( 'coverage %d%%', 'rankweb' ), (int) $co['coverage'] );
	}
	return rankweb_why( $value, $text );
}

/**
 * Score all pages: the button, or the run's progress while it goes, and when the last run finished.
 * The run scores every published page in the background, five at a time (rankweb_seo_score_start_all()).
 */
function rankweb_score_run_panel(): string {
	if ( ! function_exists( 'rankweb_seo_score_run' ) ) {
		return '';
	}
	rankweb_seo_score_nudge();
	$run = rankweb_seo_score_run();
	if ( rankweb_seo_score_running() ) {
		/* translators: 1: pages scored so far, 2: pages in the run. */
		$text = sprintf( __( 'Scoring all pages: %1$s of %2$s done. Reload to see progress.', 'rankweb' ), number_format_i18n( (int) $run['done'] ), number_format_i18n( (int) $run['total'] ) );
		return '<div class="rankweb-score-run" role="status"><progress max="' . (int) $run['total'] . '" value="' . (int) $run['done'] . '"></progress> <span>' . esc_html( $text ) . '</span></div>';
	}
	$out = '';
	if ( current_user_can( RANKWEB_CAP ) ) {
		$out .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="rankweb-score-run">'
			. '<input type="hidden" name="action" value="rankweb_score_all">' . wp_nonce_field( 'rankweb_score_all', '_wpnonce', true, false )
			. rankweb_submit( __( 'Score all pages', 'rankweb' ), 'refresh', 'secondary', 'score_all' );
		if ( ! empty( $run['finished'] ) ) {
			/* translators: 1: pages scored, 2: when the run finished. */
			$out .= ' <span class="rankweb-meta">' . esc_html( sprintf( __( 'Last run: %1$s pages, finished %2$s.', 'rankweb' ), number_format_i18n( (int) $run['total'] ), wp_date( 'j M, H:i', (int) $run['finished'] ) ) ) . '</span>';
		}
		$out .= '</form>';
	}
	return $out;
}

add_action( // phpcs:ignore -- the Score all button's handler
	'admin_post_rankweb_score_all',
	function () {
		check_admin_referer( 'rankweb_score_all' );
		if ( ! current_user_can( RANKWEB_CAP ) ) {
			wp_die( esc_html__( 'You cannot score pages here.', 'rankweb' ), '', array( 'response' => 403 ) );
		}
		if ( function_exists( 'rankweb_seo_score_start_all' ) && rankweb_seo_score_start_all() > 0 ) {
			spawn_cron(); // the batches run in the background; the screen shows progress
		}
		wp_safe_redirect( rankweb_admin_page_url( 'rankweb-score' ) );
		exit;
	}
);

/** SEO Score: the site's score, its parts, the lowest pages and every page. */
function rankweb_page_score(): void {
	if ( ! function_exists( 'rankweb_seo_score_rows' ) ) {
		echo rankweb_state( 'empty', __( 'The SEO Score is not loaded', 'rankweb' ), __( 'RankWeb\'s score file did not load. Reinstall the plugin, or tell whoever looks after the site.', 'rankweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		return;
	}
	$rows  = rankweb_seo_score_rows();
	$sum   = rankweb_score_summary( $rows );
	$parts = rankweb_score_parts();
	$wts   = RankWeb_Seo_Score::cohort_weights()[ rankweb_seo_score_option() ] ?? array();

	echo '<p>' . esc_html__( 'One score from 0 to 100 for each page, from six parts. Each part is the weighted mean of its checks that have data; a page needs data for at least 60% of the weighted checks, and for Technical and indexing, to get a number. Point at a part or a cell to see its checks.', 'rankweb' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped.

	echo rankweb_score_run_panel(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.

	if ( ! $sum['scored'] && ! $sum['other'] ) {
		echo rankweb_state( 'empty', __( 'No page scored yet', 'rankweb' ), __( 'Use Score all pages above, or save a page.', 'rankweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		return;
	}

	// The site.
	echo rankweb_h( 2, __( 'Site score', 'rankweb' ), 'gauge' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	$n = count( $sum['scored'] );
	if ( function_exists( 'rankweb_seo_score_site' ) ) { // the same figure as the Dashboard and the navigation bar
		$site       = rankweb_seo_score_site();
		$sum['avg'] = isset( $site['score'] ) && null !== $site['score'] ? (int) $site['score'] : $sum['avg'];
		$n          = isset( $site['count'] ) && (int) $site['count'] > 0 ? (int) $site['count'] : $n;
	}
	echo '<div class="rankweb-cards">';
	/* translators: 1: the site score, 2: pages averaged. */
	$ring = null === $sum['avg'] ? '' : rankweb_ring( (float) $sum['avg'], sprintf( _n( 'SEO Score %1$d out of 100, the average of %2$d page', 'SEO Score %1$d out of 100, the average of %2$d pages', $n, 'rankweb' ), $sum['avg'], $n ), rankweb_ring_band( $sum['avg'] ) );
	/* translators: %d: pages averaged. */
	echo rankweb_kpi( __( 'SEO Score', 'rankweb' ), 'gauge', null === $sum['avg'] ? '–' : number_format_i18n( $sum['avg'] ), $ring . ' <span class="rankweb-meta">' . esc_html( sprintf( _n( 'average of %d page', 'average of %d pages', $n, 'rankweb' ), $n ) ) . '</span>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	$not_enough = count( array_filter( $sum['other'], fn( $r ) => 'not_enough_data' === ( $r['res']['status'] ?? '' ) ) );
	$gated      = count( $sum['other'] ) - $not_enough;
	echo rankweb_kpi( __( 'Not enough data', 'rankweb' ), 'info', number_format_i18n( $not_enough ), '<span class="rankweb-meta">' . esc_html__( 'under 60% coverage, no number', 'rankweb' ) . '</span>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	echo rankweb_kpi( __( 'Not indexable, redirects or removed', 'rankweb' ), 'ban', number_format_i18n( $gated ), '<span class="rankweb-meta">' . esc_html__( 'shown with the reason, not scored', 'rankweb' ) . '</span>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	echo rankweb_kpi( __( 'Not indexed by Google', 'rankweb' ), 'eye-off', number_format_i18n( $sum['not_indexed'] ), '<span class="rankweb-meta">' . esc_html__( 'a flag beside the score', 'rankweb' ) . '</span>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	echo rankweb_kpi( __( 'Governance', 'rankweb' ), 'shield-check', null === $sum['governance']['avg'] ? __( 'No data', 'rankweb' ) : number_format_i18n( $sum['governance']['avg'] ), '<span class="rankweb-meta">' . esc_html__( 'AI-made content; beside the score, not in it', 'rankweb' ) . '</span>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	echo '</div>';
	if ( $sum['unscored'] ) {
		/* translators: %d: pages with no stored score. */
		echo '<p class="rankweb-meta">' . esc_html( sprintf( _n( '%d published page has no score yet: it is scored when it is next saved.', '%d published pages have no score yet: each is scored when it is next saved.', $sum['unscored'], 'rankweb' ), $sum['unscored'] ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped.
	}

	// The six parts.
	echo rankweb_h( 2, __( 'The six parts', 'rankweb' ), 'checklist' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	echo '<table class="rankweb-table"><thead><tr><th scope="col">' . esc_html__( 'Part', 'rankweb' ) . '</th><th scope="col">' . esc_html__( 'Weight in the score', 'rankweb' ) . '</th><th scope="col">' . esc_html__( 'Site average', 'rankweb' ) . '</th><th scope="col">' . esc_html__( 'Pages with data', 'rankweb' ) . '</th></tr></thead><tbody>';
	foreach ( $parts as $c => $p ) {
		$avg    = $sum['parts'][ $c ]['avg'];
		$weight = (int) ( $wts[ $c ] ?? 0 );
		/* translators: 1: part name, 2: its site average. */
		$name = null === $avg ? '' : sprintf( __( '%1$s: %2$d out of 100', 'rankweb' ), $p[0], $avg );
		echo '<tr><th scope="row">' . rankweb_why( '<strong>' . esc_html( $p[0] ) . '</strong> <span class="rankweb-meta">' . esc_html( 'SEO-' . $c ) . '</span>', $p[1] ) . '</th><td>' . ( $weight ? esc_html( $weight . '%' ) : rankweb_why( esc_html__( 'Not counted', 'rankweb' ), 'C6' === $c ? __( 'Shown as Governance beside the score.', 'rankweb' ) : __( 'Shown, not counted, in this weighting.', 'rankweb' ) ) ) . '</td><td>' . rankweb_score_figure( $avg, $name ) . '</td><td>' . esc_html( number_format_i18n( $sum['parts'][ $c ]['n'] ) . ' / ' . number_format_i18n( count( $sum['scored'] ) ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	echo '</tbody></table>';

	// The ten lowest.
	if ( $sum['scored'] ) {
		echo rankweb_h( 2, __( 'The 10 lowest pages', 'rankweb' ), 'trending-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		echo '<table class="rankweb-table"><thead><tr><th scope="col">' . esc_html__( 'Page', 'rankweb' ) . '</th><th scope="col">' . esc_html__( 'Score', 'rankweb' ) . '</th><th scope="col">' . esc_html__( 'Weakest part', 'rankweb' ) . '</th></tr></thead><tbody>';
		foreach ( array_slice( $sum['scored'], 0, 10 ) as $r ) {
			$res  = $r['res'];
			$weak = '';
			$low  = 101;
			foreach ( (array) ( $res['cohorts'] ?? array() ) as $c => $co ) {
				if ( isset( $co['score'] ) && null !== $co['score'] && ! empty( $wts[ $c ] ) && (int) $co['score'] < $low ) {
					$low  = (int) $co['score'];
					$weak = $c;
				}
			}
			$weak_html = '' === $weak ? '–' : rankweb_why( esc_html( sprintf( /* translators: 1: part name, 2: its score. */ __( '%1$s %2$d', 'rankweb' ), $parts[ $weak ][0], $low ) ), rankweb_score_part_sentence( $res, $weak ) );
			/* translators: 1: page title, 2: score. */
			echo '<tr><th scope="row">' . rankweb_score_page_link( $r ) . '</th><td>' . rankweb_score_figure( (int) $res['score'], sprintf( __( '%1$s: %2$d out of 100', 'rankweb' ), $r['title'], (int) $res['score'] ) ) . '</td><td>' . $weak_html . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		echo '</tbody></table>';
	}

	// Every page.
	echo rankweb_h( 2, __( 'Every page', 'rankweb' ), 'list' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	echo '<table class="rankweb-table"><thead><tr><th scope="col">' . esc_html__( 'Page', 'rankweb' ) . '</th><th scope="col">' . esc_html__( 'Score', 'rankweb' ) . '</th><th scope="col">' . esc_html__( 'Coverage', 'rankweb' ) . '</th>';
	foreach ( $parts as $c => $p ) {
		echo '<th scope="col">' . rankweb_why( esc_html( 'SEO-' . $c ), $p[0] ) . '</th>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	echo '<th scope="col">' . esc_html__( 'Flags', 'rankweb' ) . '</th></tr></thead><tbody>';
	foreach ( array_merge( $sum['scored'], $sum['other'] ) as $r ) {
		$res   = $r['res'];
		$score = 'scored' === ( $res['status'] ?? '' ) && null !== ( $res['score'] ?? null ) ? (int) $res['score'] : null;
		/* translators: 1: page title, 2: score. */
		$cell  = null === $score ? esc_html( rankweb_score_status_label( (string) ( $res['status'] ?? '' ) ) ) : rankweb_score_figure( $score, sprintf( __( '%1$s: %2$d out of 100', 'rankweb' ), $r['title'], $score ) );
		$flags = in_array( 'not_indexed', (array) ( $res['flags'] ?? array() ), true ) ? rankweb_pill( 'warning', __( 'Not indexed by Google', 'rankweb' ), '', 'sm' ) : '';
		echo '<tr><th scope="row">' . rankweb_score_page_link( $r ) . '</th><td>' . $cell . '</td><td>' . esc_html( isset( $res['coverage'] ) && null !== $res['coverage'] ? (int) $res['coverage'] . '%' : '–' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		foreach ( array_keys( $parts ) as $c ) {
			echo '<td>' . rankweb_score_part_cell( $res, $c ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		echo '<td>' . $flags . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	echo '</tbody></table>';
}
