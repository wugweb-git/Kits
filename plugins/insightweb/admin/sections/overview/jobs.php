<?php
/**
 * Overview → jobs section.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What a source's last run recorded, as short phrases for the Dashboard's sources (insightweb_run_state()): the date of the figures and the rows, plus
 * each source's own counts (keyword roles, the rollup, crawler checks, PageSpeed pages not measured, GA4 warnings).
 *
 * @param string $src  Source key.
 * @param array  $info The run's info.
 * @return string[]
 */
function insightweb_overview_run_detail( string $src, array $info ): array {
	$n   = fn( $k ) => number_format_i18n( (int) ( $info[ $k ] ?? 0 ) );
	$det = array();
	if ( ! empty( $info['up_to'] ) ) {
		/* translators: %s: date. */
		$det[] = sprintf( __( 'figures up to %s', 'insightweb' ), mysql2date( 'j M Y', $info['up_to'] ) );
	}
	if ( ! empty( $info['window_end'] ) ) {
		if ( empty( $info['late'] ) ) {
			/* translators: %s: time of day on the site's clock. */
			$det[] = sprintf( __( '24 hours to %s', 'insightweb' ), (string) $info['window_end'] );
		} else {
			/* translators: %s: time of day on the site's clock. */
			$det[] = sprintf( __( 'late run: window ended %s', 'insightweb' ), (string) $info['window_end'] );
		}
	}
	if ( isset( $info['rows'] ) ) {
		/* translators: %s: number of rows. */
		$det[] = sprintf( __( '%s rows', 'insightweb' ), $n( 'rows' ) );
	}
	if ( ! empty( $info['via'] ) ) {
		$det[] = (string) $info['via']; // The source used instead, e.g. Rank Math Analytics when Site Kit failed.
	}
	if ( 'roles' === $src && isset( $info['focus_kw'] ) ) {
		/* translators: 1: focus keyphrases, 2: posts, 3: terms, 4: listing names, 5: Sourcing keywords, 6: brand searches. */
		$det[] = sprintf( __( '%1$s focus keyphrases on %2$s posts and %3$s terms; %4$s listing names; %5$s included keywords; %6$s brand searches', 'insightweb' ), $n( 'focus_kw' ), $n( 'focus_posts' ), $n( 'focus_terms' ), $n( 'entities' ), $n( 'sourcing' ), $n( 'brand' ) );
		if ( ! empty( $info['prio'] ) ) {
			/* translators: 1–4: keywords at P1, P2, P3, P4. */
			$det[] = sprintf( __( 'priorities worked out over every record: P1 %1$s, P2 %2$s, P3 %3$s, P4 %4$s', 'insightweb' ), number_format_i18n( (int) ( $info['prio']['P1'] ?? 0 ) ), number_format_i18n( (int) ( $info['prio']['P2'] ?? 0 ) ), number_format_i18n( (int) ( $info['prio']['P3'] ?? 0 ) ), number_format_i18n( (int) ( $info['prio']['P4'] ?? 0 ) ) );
			// The Keywords tab and the Priorities box fold listing names (12 Nov 2026: P1 224 here, 203 there).
			$movers = insightweb_si_entity_movers();
			/* translators: 1–3: keywords at P1, P2, P3 with listing names folded, 4: listing names counted one by one. */
			$det[] = sprintf( __( 'with listing names folded as on the Keywords tab: P1 %1$s, P2 %2$s, P3 %3$s (only the %4$s listing names that moved most count one by one)', 'insightweb' ), number_format_i18n( insightweb_si_view_count( 'p1', $movers ) ), number_format_i18n( insightweb_si_view_count( 'p2', $movers ) ), number_format_i18n( insightweb_si_view_count( 'p3', $movers ) ), number_format_i18n( count( $movers ) ) );
		}
	}
	if ( 'rollup' === $src && isset( $info['daily'] ) ) {
		/* translators: 1: daily rows, 2: days, 3: monthly rows. */
		$det[] = sprintf( __( '%1$s daily rows older than %2$d days rolled into %3$s monthly rows', 'insightweb' ), $n( 'daily' ), insightweb_si_keep_days(), $n( 'monthly' ) );
		if ( ! empty( $info['cutoff'] ) ) {
			/* translators: %s: date. */
			$det[] = sprintf( __( 'daily rows kept from %s', 'insightweb' ), mysql2date( 'j M Y', (string) $info['cutoff'] ) );
		}
	}
	if ( isset( $info['checks'] ) && is_numeric( $info['checks'] ) ) {
		/* translators: 1: checks, 2: problems. */
		$det[] = sprintf( __( '%1$s checks, %2$s problems (Crawler access box)', 'insightweb' ), $n( 'checks' ), $n( 'problems' ) );
	}
	if ( 'bing' === $src && isset( $info['queries'] ) ) {
		/* translators: 1: searches, 2: pages. */
		$det[] = sprintf( __( '%1$s searches, %2$s pages', 'insightweb' ), $n( 'queries' ), $n( 'pages' ) );
	}
	if ( 'clarity' === $src && isset( $info['pages'] ) ) {
		/* translators: 1: pages, 2: pages flagged that day. */
		$det[] = sprintf( __( '%1$s pages, %2$s flagged that day', 'insightweb' ), $n( 'pages' ), $n( 'flagged' ) );
	}
	if ( 'ga4' === $src ) {
		if ( isset( $info['nf']['paths'] ) ) {
			/* translators: %s: number of paths. */
			$det[] = sprintf( __( '%s 404 paths', 'insightweb' ), number_format_i18n( (int) $info['nf']['paths'] ) );
		}
		if ( isset( $info['camp']['rows'] ) ) {
			/* translators: %s: number of rows. */
			$det[] = sprintf( __( '%s campaign rows', 'insightweb' ), number_format_i18n( (int) $info['camp']['rows'] ) );
		}
	}
	if ( isset( $info['rising'] ) && 0 === strpos( $src, 'rising_' ) ) {
		/* translators: %s: number of rising terms. */
		$det[] = sprintf( __( '%s rising', 'insightweb' ), $n( 'rising' ) );
	}
	if ( 'inspect' === $src && isset( $info['indexed'] ) ) {
		/* translators: %s: pages indexed. */
		$det[] = sprintf( __( '%s indexed', 'insightweb' ), $n( 'indexed' ) );
		$eta   = function_exists( 'insightweb_si_inspect_info_eta' ) ? insightweb_si_inspect_info_eta( $info ) : '';
		if ( '' !== $eta ) {
			$det[] = $eta; // why pages were not reached is the first warning (insightweb_si_inspect_info())
		}
	}
	if ( ! empty( $info['pasted'] ) ) {
		$det[] = __( 'pasted on the Rising tab', 'insightweb' );
	}
	if ( 'live' === $src ) {
		$det[] = __( 'monthly, by hand (Check list tab)', 'insightweb' );
	}
	foreach ( array( 'errors', 'warnings' ) as $key ) {
		$list = array_filter( array_map( 'strval', (array) ( $info[ $key ] ?? array() ) ) );
		if ( $list ) {
			/* translators: 1: number of problems, 2: the first one. */
			$det[] = sprintf( _n( '%1$s problem: %2$s', '%1$s problems, the first: %2$s', count( $list ), 'insightweb' ), number_format_i18n( count( $list ) ), wp_html_excerpt( (string) reset( $list ), 180, '…' ) );
		}
	}
	return $det;
}

/** Daily jobs: each source's last good run and its state, as on the earlier Overview (the same table as Settings → Schedule, without the Run buttons). */
function insightweb_section_overview_jobs(): void {
	echo function_exists( 'insightweb_si_cron_notice_html' ) ? insightweb_si_cron_notice_html() : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo insightweb_jobs_html( false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}
