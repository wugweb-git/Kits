<?php
/**
 * Pages tab (plan §8): one row per page over the last 28 days. Search Console clicks, impressions and position, the
 * keywords it owns and their conflicts, GA4 organic sessions and AI referrals, Clarity totals and the page-quality
 * flag, the latest PageSpeed scores and the owner's Clarity note. Added through the insightweb_si_tabs filter.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter(
	'insightweb_si_tabs',
	function ( $tabs ) {
		return array( 'pages' => __( 'Pages', 'insightweb' ) ) + (array) $tabs;
	},
	5
);

add_filter(
	'set_screen_option_insightweb_pages_per_page',
	function ( $keep, $option, $value ) {
		return max( 10, min( 500, (int) $value ) );
	},
	10,
	3
);

add_action(
	'insightweb_si_load_tab_pages',
	function () {
		add_screen_option(
			'per_page',
			array(
				'label'   => __( 'Pages per page', 'insightweb' ),
				'default' => 50,
				'option'  => 'insightweb_pages_per_page',
			)
		);
		require_once __DIR__ . '/../tables/class-insightweb-pages-table.php';
	}
);

/**
 * Everything the Pages tab shows, per site path, for the 28 days ending yesterday.
 *
 * @return array<string, array<string, mixed>> path => figures.
 */
function insightweb_si_pages_data( ?int $days = null ): array {
	global $wpdb;
	if ( ! insightweb_si_ready() ) {
		return array();
	}
	if ( null === $days ) {
		$days = isset( $_GET['range'] ) ? (int) $_GET['range'] : 28; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display range filter.
	}
	$days = in_array( $days, array( 7, 28, 90 ), true ) ? $days : 28;
	$o    = insightweb_si_table( 'obs' );
	$k    = insightweb_si_table( 'keywords' );
	$end  = ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( '-1 day' );
	$from = $end->modify( '-' . ( $days - 1 ) . ' days' )->format( 'Y-m-d' );
	$to   = $end->format( 'Y-m-d' );
	$out  = array();
	$set  = function ( string $path, string $field, $value ) use ( &$out ) {
		if ( '' === $path ) {
			return;
		}
		$out[ $path ][ $field ] = $value;
	};
	// Every page key goes through one join form, so Analytics, Search Console and the rest give one row per page (item 7d).
	$key  = fn( $page ) => insightweb_si_page_join_key( (string) $page, insightweb_si_slash_mode() );
	// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $skip only (insightweb_si_ga4_skip_sql(), esc_sql'd constant dates).
	foreach ( insightweb_si_page_metrics( array(), $days ) as $page => $m ) { // the same figures as the Overview's pages
		foreach ( $m as $field => $v ) {
			$set( $key( $page ), $field, $v );
		}
	}
	// Keywords the page owns (keyword map or Rank Math focus), and how many of them are in conflict.
	$p = insightweb_si_table( 'kw_pages' );
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT l.path page, COUNT(DISTINCT l.kw_id) n, COUNT(DISTINCT IF(k.status = 'conflict', k.id, NULL)) c FROM %i l JOIN %i k ON k.id = l.kw_id WHERE l.role = 'owner' AND l.path LIKE %s GROUP BY l.path", $p, $k, '/%' ) ) as $r ) {
		$set( $key( $r->page ), 'keywords', (int) $r->n );
		$set( $key( $r->page ), 'conflicts', (int) $r->c );
	}
	$skip = insightweb_si_ga4_skip_sql(); // Without the GA4 test-event days.
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT page, metric, txt, SUM(value) v FROM %i WHERE src = 'ga4' AND metric IN ('organic', 'ai') AND period = 'day' AND d BETWEEN %s AND %s{$skip} GROUP BY page, metric, txt", $o, $from, $to ) ) as $r ) {
		$r->page = insightweb_si_ga4_page( (string) $r->page );
		$pk      = $key( $r->page ); // Sums under the join key, so two addresses of one page add up (observation 14).
		if ( 'organic' === $r->metric ) {
			insightweb_si_page_sum( $out, $pk, 'organic', (int) $r->v );
			continue;
		}
		insightweb_si_page_sum( $out, $pk, 'ai', (int) $r->v );
		if ( '' !== $pk ) {
			$out[ $pk ]['ai_by'][ (string) $r->txt ] = (int) ( $out[ $pk ]['ai_by'][ (string) $r->txt ] ?? 0 ) + (int) $r->v;
		}
	}
	// Referral and social sessions (owner, 31 Oct 2026).
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT page, txt, SUM(value) v FROM %i WHERE src = 'ga4' AND metric = 'ref' AND period = 'day' AND d BETWEEN %s AND %s{$skip} GROUP BY page, txt", $o, $from, $to ) ) as $r ) {
		$r->page = insightweb_si_ga4_page( (string) $r->page );
		$pk      = $key( $r->page );
		insightweb_si_page_sum( $out, $pk, 'ref', (int) $r->v );
		if ( '' !== $pk ) {
			$out[ $pk ]['ref_by'][ (string) $r->txt ] = (int) ( $out[ $pk ]['ref_by'][ (string) $r->txt ] ?? 0 ) + (int) $r->v;
		}
	}
	// A Clarity flag counts only on enough flagged days (filter insightweb_si_quality_min_days, as in insightweb_si_quality_pages()).
	$c_min = max( 1, (int) apply_filters( 'insightweb_si_quality_min_days', 3 ) );
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT page, metric, SUM(value) s, AVG(value) a, SUM(value > 0) n FROM %i WHERE src = 'clarity' AND page <> '' AND period = 'day' AND d BETWEEN %s AND %s GROUP BY page, metric", $o, $from, $to ) ) as $r ) {
		$set( $key( $r->page ), 'c_' . $r->metric, 'sessions' === $r->metric ? (int) $r->s : ( 'flag' === $r->metric ? (int) ( (int) $r->n >= $c_min ) : round( (float) $r->a, 1 ) ) );
	}
	// Latest PageSpeed run, latest Clarity note.
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT o.page, o.metric, o.value, o.d FROM %i o JOIN (SELECT page_key, metric, MAX(d) d FROM %i WHERE src = 'psi' AND metric IN ('score-mobile', 'score-desktop', 'flag', 'lcp-mobile', 'cls-mobile', 'field-lcp-mobile', 'field-inp-mobile', 'field-cls-mobile') GROUP BY page_key, metric) l ON l.page_key = o.page_key AND l.metric = o.metric AND l.d = o.d WHERE o.src = 'psi'", $o, $o ) ) as $r ) {
		$set( $key( $r->page ), 'psi_' . $r->metric, (float) $r->value );
		$set( $key( $r->page ), 'psi_d', $r->d );
	}
	// Bing Webmaster per page (bing.php stores Bing's weekly rows): the last 90 days.
	$b_from = ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( '-90 days' )->format( 'Y-m-d' );
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT page, SUM(impr) i, SUM(clicks) c FROM %i WHERE src = 'bing' AND metric = 'p' AND page <> '' AND d >= %s GROUP BY page", $o, $b_from ) ) as $r ) {
		$set( $key( $r->page ), 'bing_impr', (int) $r->i );
		$set( $key( $r->page ), 'bing_clicks', (int) $r->c );
	}
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT o.page, o.txt, o.d FROM %i o JOIN (SELECT page_key, MAX(d) d FROM %i WHERE src = 'clarity-note' GROUP BY page_key) l ON l.page_key = o.page_key AND l.d = o.d WHERE o.src = 'clarity-note'", $o, $o ) ) as $r ) {
		$set( $key( $r->page ), 'note', (string) $r->txt );
		$set( $key( $r->page ), 'note_d', $r->d );
	}
	// phpcs:enable
	// Google's index state from URL Inspection (gsc-types.php), each page by its latest result. A page found not indexed
	// is listed even without other figures, so the Not indexed view counts the same pages as the Overview's "pages we
	// inspected" figure (12 Nov 2026: it counted only pages that had figures, 579 of 3,653). Before the Rank Math
	// scores, so those pages get theirs too.
	if ( function_exists( 'insightweb_si_index_states' ) ) {
		foreach ( insightweb_si_index_states() as $path => $st ) {
			if ( isset( $out[ $path ] ) || ( ! $st[0] && '' !== (string) $path ) ) {
				$out[ $path ]['index']   = $st[0] ? 1 : 0;
				$out[ $path ]['index_t'] = $st[1];
				$out[ $path ]['index_d'] = $st[2];
			}
		}
	}
	// Rank Math SEO score of the item at that address (rankmath.php).
	foreach ( insightweb_si_rankmath_scores() as $path => $score ) {
		if ( isset( $out[ $path ] ) ) {
			$out[ $path ]['rm_score'] = $score;
		}
	}
	// RankWeb SEO score of the item at that address (rankweb.php), only while RankWeb is active: no column without it.
	foreach ( insightweb_si_rankweb_scores() as $path => $score ) {
		if ( isset( $out[ $path ] ) ) {
			$out[ $path ]['rw_score'] = $score;
		}
	}
	// Redirected addresses (observation 14): a Search Console page with no Analytics of its own takes its final page's, and
	// says so. Bounded: at most 200 such pages are resolved per view, each once.
	$cand = 0;
	foreach ( $out as $k => $v ) {
		if ( $cand >= 200 ) {
			break;
		}
		if ( ! empty( $v['organic'] ) || ! empty( $v['ai'] ) || ! empty( $v['ref'] ) || empty( $v['impr'] ) ) {
			continue;
		}
		++$cand;
		$res   = insightweb_si_resolve( (string) $k );
		$final = $res['key'];
		if ( $final === (string) $k || ! isset( $out[ $final ] ) ) {
			continue;
		}
		foreach ( array( 'organic', 'ai', 'ref', 'ai_by', 'ref_by' ) as $f ) {
			if ( isset( $out[ $final ][ $f ] ) ) {
				$out[ $k ][ $f ] = $out[ $final ][ $f ];
			}
		}
		$out[ $k ]['redirected_to'] = $final;
		$out[ $k ]['resolved_by']   = $res['by']; // rank-math | old-slug | permalink | other (see insightweb_si_resolve())
	}
	foreach ( $out as $path => $f ) {
		$out[ $path ]['path']    = $path;
		$out[ $path ]['flagged'] = ! empty( $f['c_flag'] ) || ! empty( $f['psi_flag'] );
	}
	return $out;
}

/**
 * The AI search view of the Pages tab (B5): per page, AI referral sessions (GA4), citations from the imported citation
 * files and AI crawler visits, over 28 days. Stored data only; nothing is sent.
 */
function insightweb_si_ai_search_section(): void {
	$in   = insightweb_ai_search_read( 28 );
	$cited_on = insightweb_ai_cited_flag_on( $in['cited_from'], wp_date( 'Ymd' ) );
	$rows     = insightweb_ai_search_rows( $in['refs'], $in['cites'], $in['crawls'], $in['have_cites'], $cited_on );
	$when = function ( string $ymd ): string {
		$d = DateTimeImmutable::createFromFormat( 'Ymd', $ymd, wp_timezone() );
		return $d ? wp_date( 'j M Y', $d->getTimestamp() ) : insightweb_missing( 'not_yet' );
	};
	$since_line = array();
	foreach ( array( 'ga4' => __( 'AI referrals', 'insightweb' ), 'cite' => __( 'citations', 'insightweb' ), 'crawl' => __( 'crawler visits', 'insightweb' ) ) as $sig => $label ) {
		$from = $in['since'][ $sig ] ?? '';
		if ( '' !== $from ) {
			$since_line[] = sprintf(
				/* translators: 1: signal, e.g. "AI referrals", 2: first day with data. */
				__( '%1$s from %2$s', 'insightweb' ),
				$label,
				'crawl' === $sig ? $when( $from ) : wp_date( 'j M Y', strtotime( $from ) )
			);
		}
	}
	echo '<h2 id="insightweb-ai-heading">' . esc_html__( 'AI search by page', 'insightweb' ) . '</h2>';
	echo '<p class="description">' . esc_html__( 'Counts by AI user agent, not checked against an address. Pages a CDN or the server\'s page cache answers from a stored copy never reach WordPress, so they are not counted. More than 100 AI-crawled pages a day are counted as "(other)".', 'insightweb' ) . '</p>';
	echo '<p class="description">' . esc_html( $since_line ? __( 'Data since: ', 'insightweb' ) . implode( '; ', $since_line ) . '.' : __( 'No AI search data stored yet.', 'insightweb' ) ) . '</p>';
	if ( ! $cited_on ) {
		echo '<p class="description">' . esc_html(
			'' !== $in['cited_from']
				/* translators: %s: date the flag starts. */
				? sprintf( __( 'The "Cited, not crawled lately" flag starts on %s, once 28 days of crawler visits are stored.', 'insightweb' ), $when( $in['cited_from'] ) )
				: __( 'The "Cited, not crawled lately" flag starts once 28 days of crawler visits are stored. No crawler visits are stored yet.', 'insightweb' )
		) . '</p>';
	}
	if ( ! $in['have_cites'] ) {
		echo '<p>' . esc_html__( 'No citation file imported in 28 days. Add an AI citations export under Settings → Import to see citations here.', 'insightweb' ) . '</p>';
	}
	if ( ! $rows ) {
		echo '<p>' . esc_html__( 'No AI referrals, citations or crawler visits in the last 28 days yet.', 'insightweb' ) . '</p>';
		return;
	}
	$flags = array(
		'crawled-not-cited' => __( 'Crawled, never cited', 'insightweb' ),
		'cited-not-crawled' => __( 'Cited, not crawled lately', 'insightweb' ),
		''                  => '',
	);
	$ai_rows = array();
	foreach ( array_slice( $rows, 0, 200 ) as $r ) {
		arsort( $r['engines'] );
		$eng_html = '';
		foreach ( $r['engines'] as $name => $n ) {
			$eng_html .= '<span class="insightweb-ai-engine">' . esc_html( $name . ' ' . number_format_i18n( $n ) ) . '</span>';
		}
		$ai_rows[] = array(
			'path'     => esc_html( $r['path'] ),
			'sessions' => esc_html( number_format_i18n( $r['sessions'] ) ),
			'cites'    => esc_html( number_format_i18n( $r['cites'] ) ),
			'engines'  => $r['engines'] ? $eng_html : esc_html( insightweb_missing( 'none' ) ), // each name escaped above.
			'training' => esc_html( number_format_i18n( $r['training'] ) ),
			'search'   => esc_html( number_format_i18n( $r['search'] ) ),
			'user'     => esc_html( number_format_i18n( $r['user'] ) ),
			'last'     => esc_html( '' !== $r['last'] ? $when( $r['last'] ) : insightweb_missing( 'not_yet' ) ),
			'flag'     => esc_html( $flags[ $r['flag'] ] ),
			'_sort'    => array(
				'path'     => $r['path'],
				'sessions' => $r['sessions'],
				'cites'    => $r['cites'],
				'training' => $r['training'],
				'search'   => $r['search'],
				'user'     => $r['user'],
				'last'     => $r['last'],
			),
		);
	}
	insightweb_si_ai_table( $ai_rows, 'insightweb-ai-heading' );
	if ( count( $rows ) > 200 ) {
		/* translators: %s: number of pages. */
		echo '<p class="description">' . esc_html( sprintf( __( 'The first 200 of %s pages are shown.', 'insightweb' ), number_format_i18n( count( $rows ) ) ) ) . '</p>';
	}
}

/**
 * The AI search table: the standard list table, named by the heading above it (aria-labelledby; the caption is the fallback), the page cell of each row
 * its row header.
 *
 * @param array[] $ai_rows    Rows: column => escaped HTML, plus _sort.
 * @param string  $heading_id The id of the heading that names the table.
 */
function insightweb_si_ai_table( array $ai_rows, string $heading_id ): void {
	insightweb_si_simple_table(
		'ai-search-pages',
		array(
			'path'     => __( 'Page', 'insightweb' ),
			'sessions' => __( 'AI referral sessions', 'insightweb' ),
			'cites'    => __( 'Citations', 'insightweb' ),
			'engines'  => __( 'Engines', 'insightweb' ),
			'training' => __( 'Training visits', 'insightweb' ),
			'search'   => __( 'Search visits', 'insightweb' ),
			'user'     => __( 'User-fetch visits', 'insightweb' ),
			'last'     => __( 'Last crawled', 'insightweb' ),
			'flag'     => __( 'Flag', 'insightweb' ),
		),
		$ai_rows,
		array(
			'sortable' => array(
				'path'     => false,
				'sessions' => true,
				'cites'    => true,
				'training' => true,
				'search'   => true,
				'user'     => true,
				'last'     => true,
			),
			'caption'    => __( 'Pages seen by AI assistants', 'insightweb' ),
			'labelledby' => $heading_id,
		)
	);
}

add_action(
	'insightweb_si_tab_pages',
	function () {
		if ( isset( $_GET['noted'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- message only.
			wp_admin_notice( esc_html__( 'Clarity note saved.', 'insightweb' ), array( 'type' => 'success', 'additional_classes' => array( 'inline' ) ) );
		}
		if ( isset( $_GET['not_noted'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- message only.
			wp_admin_notice( esc_html__( 'The note was empty or the page unknown, so nothing was saved.', 'insightweb' ), array( 'type' => 'warning', 'additional_classes' => array( 'inline' ) ) );
		}
		if ( ! insightweb_si_clarity_on() ) {
			wp_admin_notice( esc_html__( 'Clarity figures start once the Clarity token is added under Settings → Connections as INSIGHTWEB_CLARITY_TOKEN (Clarity → Settings → Data Export → Generate new API token).', 'insightweb' ), array( 'type' => 'info', 'additional_classes' => array( 'inline' ) ) );
		}
		$note = isset( $_GET['note'] ) ? insightweb_si_page_key( home_url( sanitize_text_field( wp_unslash( $_GET['note'] ) ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- opens a form only.
		if ( '' !== $note ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="insightweb_note"><input type="hidden" name="path" value="' . esc_attr( $note ) . '">';
			wp_nonce_field( 'insightweb_note' );
			/* translators: %s: page path. */
			$note_label = sprintf( __( 'Clarity note for %s', 'insightweb' ), $note );
			echo '<div class="insightweb-card">';
			echo insightweb_field( 'insightweb-note', $note_label, '<textarea id="insightweb-note" name="note" rows="3" maxlength="255"></textarea>', __( 'A short summary of what the recordings show (Clarity Copilot or your own), dated today. Never paste personal data.', 'insightweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
			echo '<p class="insightweb-actions">' . insightweb_submit( __( 'Save note', 'insightweb' ), 'save', 'primary', 'submit' ) . insightweb_btn( __( 'Cancel', 'insightweb' ), 'x', array( 'href' => insightweb_si_url( 'pages' ) ) ) . '</p></div></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		$base  = add_query_arg( array( 'page' => INSIGHTWEB_SI_SLUG, 'tab' => 'pages' ), admin_url( 'admin.php' ) );
		$ai_on = 'ai' === ( isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification -- navigation only.
		echo insightweb_subtabs_html( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
			__( 'Pages views', 'insightweb' ),
			array(
				array( __( 'Pages', 'insightweb' ), $base, ! $ai_on ),
				array( __( 'AI search', 'insightweb' ), add_query_arg( 'view', 'ai', $base ), $ai_on ),
			)
		);
		if ( $ai_on ) {
			insightweb_si_ai_search_section();
			return;
		}
		$range = isset( $_GET['range'] ) ? (int) $_GET['range'] : 28; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display range filter.
		if ( ! in_array( $range, array( 7, 28, 90 ), true ) ) {
			$range = 28;
		}
		echo '<div class="insightweb-toolbar">' . insightweb_time_filter( $range, $base, array( 7, 28, 90 ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		$table = new InsightWeb_SI_Pages_Table();
		$table->prepare_items();
		$table->views();
		if ( 'unindexed' === ( isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- navigation only.
			echo '<p class="description">' . esc_html__( 'Pages whose latest URL Inspection result is not indexed: the same rule, and the same count, as the Overview\'s "pages we inspected, latest result" figure. Pages with no search figures in 28 days are listed too. Search Console\'s own Page indexing total counts the whole site, so it differs.', 'insightweb' ) . '</p>';
			if ( function_exists( 'insightweb_index_coverage_site' ) && function_exists( 'insightweb_si_index_states' ) ) { // Owner observations 9 and 10 (phase 1): what the count covers.
				$cov   = insightweb_index_coverage_site( insightweb_si_index_states() );
				/* translators: 1: checked pages that are indexed, 2: pages checked, 3: published pages not checked yet, 4: age of the checks, e.g. "3 days". */
				$line  = __( '%1$s of %2$s checked pages are indexed (%3$s published pages not checked yet; checks are up to %4$s old)', 'insightweb' );
				/* translators: %d: number of days. */
				echo '<p class="description">' . esc_html( insightweb_index_coverage_line( $cov, $line, __( '%d day', 'insightweb' ), __( '%d days', 'insightweb' ), 'number_format_i18n' ) ) . '</p>';
			}
		}
		echo '<form method="get"><input type="hidden" name="page" value="' . esc_attr( INSIGHTWEB_SI_SLUG ) . '"><input type="hidden" name="tab" value="pages"><input type="hidden" name="range" value="' . esc_attr( (string) $range ) . '">';
		insightweb_table_toolbar( $table, __( 'Search pages', 'insightweb' ), 'insightweb-pages' );
		echo '</form>';

		echo '<h3>' . esc_html__( 'PageSpeed audit history (90 days)', 'insightweb' ) . '</h3>';
		$psi_hist = defined( 'INSIGHTWEB_OPT_PSI_HISTORY' ) ? get_option( INSIGHTWEB_OPT_PSI_HISTORY, array() ) : array();
		if ( ! is_array( $psi_hist ) || ! $psi_hist ) {
			echo insightweb_state( 'empty', __( 'No PageSpeed snapshots yet', 'insightweb' ), __( 'Up to 90 days of mobile and desktop audit snapshots appear here after the next scheduled PageSpeed run completes.', 'insightweb' ), insightweb_btn( __( 'Open Connections', 'insightweb' ), 'plug', array( 'href' => insightweb_si_url( 'settings' ) . '#iw-conn', 'variant' => 'ghost', 'size' => 'sm' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		} else {
			echo '<div class="iw-summary-card"><table class="widefat striped"><thead><tr>'
				. '<th scope="col">' . esc_html__( 'Date', 'insightweb' ) . '</th>'
				. '<th scope="col">' . esc_html__( 'Page', 'insightweb' ) . '</th>'
				. '<th scope="col">' . esc_html__( 'Strategy', 'insightweb' ) . '</th>'
				. '<th scope="col">' . esc_html__( 'Score', 'insightweb' ) . '</th>'
				. '<th scope="col">' . esc_html__( 'LCP', 'insightweb' ) . '</th>'
				. '<th scope="col">' . esc_html__( 'CLS', 'insightweb' ) . '</th>'
				. '<th scope="col">' . esc_html__( 'TBT', 'insightweb' ) . '</th>'
				. '</tr></thead><tbody>';
			foreach ( array_slice( $psi_hist, 0, 25 ) as $h ) {
				if ( ! is_array( $h ) ) {
					continue;
				}
				$m = (array) ( $h['metrics'] ?? array() );
				echo '<tr>'
					. '<td>' . esc_html( (string) ( $h['day'] ?? '' ) ) . '</td>'
					. '<td><code>' . esc_html( (string) ( $h['path'] ?? '' ) ) . '</code></td>'
					. '<td>' . esc_html( (string) ( $h['strategy'] ?? '' ) ) . '</td>'
					. '<td>' . esc_html( isset( $m['score'] ) ? (string) $m['score'] : insightweb_missing( 'not_yet' ) ) . '</td>'
					. '<td>' . esc_html( isset( $m['lcp'] ) ? (string) $m['lcp'] : insightweb_missing( 'not_yet' ) ) . '</td>'
					. '<td>' . esc_html( isset( $m['cls'] ) ? (string) $m['cls'] : insightweb_missing( 'not_yet' ) ) . '</td>'
					. '<td>' . esc_html( isset( $m['tbt'] ) ? (string) $m['tbt'] : insightweb_missing( 'not_yet' ) ) . '</td>'
					. '</tr>';
			}
			echo '</tbody></table></div>';
		}
		if ( function_exists( 'insightweb_si_ga4_day_reports' ) && function_exists( 'insightweb_si_sitekit_module' ) ) {
			$ga_snap = get_transient( 'insightweb_ga4_slices_summary' );
			if ( ! is_array( $ga_snap ) ) {
				$mod = insightweb_si_sitekit_module( 'analytics-4' );
				if ( $mod ) {
					$day = gmdate( 'Y-m-d', time() - ( 2 * DAY_IN_SECONDS ) );
					$rep = insightweb_si_ga4_day_reports( $mod, $day );
					if ( is_array( $rep ) ) {
						$ga_snap = array(
							'day'        => $day,
							'device'     => array_slice( (array) ( $rep['device'] ?? array() ), 0, 10 ),
							'country'    => array_slice( (array) ( $rep['country'] ?? array() ), 0, 10 ),
							'engagement' => array_slice( (array) ( $rep['engagement'] ?? array() ), 0, 10 ),
						);
						set_transient( 'insightweb_ga4_slices_summary', $ga_snap, HOUR_IN_SECONDS );
					}
				}
			}
			if ( is_array( $ga_snap ) && ( ! empty( $ga_snap['device'] ) || ! empty( $ga_snap['country'] ) || ! empty( $ga_snap['engagement'] ) ) ) {
				echo '<section class="insightweb-section insightweb-ga4-slices"><h2>' . esc_html__( 'GA4 device, country & engagement snapshot', 'insightweb' ) . '</h2>';
				/* translators: %s: date string. */
				echo '<p class="description">' . esc_html( sprintf( __( 'Cached for 1 hour · sample day %s.', 'insightweb' ), (string) ( $ga_snap['day'] ?? '' ) ) ) . '</p>';
				echo '<table class="widefat striped"><thead><tr>'
					. '<th scope="col">' . esc_html__( 'Slice', 'insightweb' ) . '</th>'
					. '<th scope="col">' . esc_html__( 'Rows returned (top 10)', 'insightweb' ) . '</th>'
					. '</tr></thead><tbody>'
					. '<tr><td><strong>' . esc_html__( 'Device category', 'insightweb' ) . '</strong></td><td>' . esc_html( number_format_i18n( count( (array) ( $ga_snap['device'] ?? array() ) ) ) ) . '</td></tr>'
					. '<tr><td><strong>' . esc_html__( 'Country', 'insightweb' ) . '</strong></td><td>' . esc_html( number_format_i18n( count( (array) ( $ga_snap['country'] ?? array() ) ) ) ) . '</td></tr>'
					. '<tr><td><strong>' . esc_html__( 'Engagement & new/returning', 'insightweb' ) . '</strong></td><td>' . esc_html( number_format_i18n( count( (array) ( $ga_snap['engagement'] ?? array() ) ) ) ) . '</td></tr>'
					. '</tbody></table></section>';
			}
		}
	}
);

/**
 * A GA4 landing path as the Pages tab keys it (12 Nov 2026): GA4 reports landing pages without the trailing slash
 * (/campaigns/some-campaign-2026), the site's addresses have one, so only / matched and every other page showed
 * no organic, AI or referral sessions. Paths with a file extension (.pdf, .xml) stay as they are.
 *
 * @param string $path Stored GA4 landing path.
 */
function insightweb_si_ga4_page( string $path ): string {
	// The same join form as the Search Console pages (observations.php): the site's slash rule, not a fixed one.
	return insightweb_si_page_join_key( $path, insightweb_si_slash_mode() );
}
