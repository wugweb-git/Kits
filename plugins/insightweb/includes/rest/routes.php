<?php
/**
 * The Overview's figures: the Dashboard payload (tiles, ranges, sources and the health verdict) shaped from the counts
 * includes/rest/dashboard-counts.php stores. The Overview screen reads it (admin/sections/overview/top.php).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------- Dashboard ---------- */

/**
 * A change in plain words: "+12% on the 7 days before".
 *
 * @param float|int|null $now    This window.
 * @param float|int|null $before The window before.
 * @param int            $days   Window length.
 * @param string         $kind   'pct' (percent change), 'points' (a rate's change in points) or 'diff' (the plain difference).
 */
function insightweb_delta( $now, $before, int $days, string $kind = 'pct' ): string {
	if ( null === $now || null === $before ) {
		return '';
	}
	if ( 'pct' === $kind ) {
		if ( ! $before ) {
			return '';
		}
		$d    = round( ( $now - $before ) / $before * 100 );
		$text = ( $d > 0 ? '+' : '' ) . number_format_i18n( $d ) . '%';
	} else {
		$d    = round( $now - $before, 1 );
		$text = ( $d > 0 ? '+' : '' ) . number_format_i18n( $d, floor( $d ) === $d ? 0 : 1 ) . ( 'points' === $kind ? ' ' . __( 'points', 'insightweb' ) : '' );
	}
	/* translators: 1: change (+12%), 2: number of days. */
	return sprintf( __( '%1$s on the %2$d days before', 'insightweb' ), $text, $days );
}

/**
 * One range of the Dashboard, from the stored counts: the tiles, the clicks per day and the two lists. Formatting only.
 *
 * @param array $r     A range from insightweb_dash_count().
 * @param array $links pages, keywords: addresses of the current tabs.
 */
function insightweb_dash_shape( array $r, array $links ): array {
	$n     = (int) $r['days'];
	$full  = (int) $r['prevStored'] >= $n; // Compare only with a fully stored window before.
	$is_empty  = ! empty( $r['empty'] ) || 0 === (int) ( $r['stored'] ?? 0 );
	$empty_msg = $is_empty ? __( 'Not yet. Search Console figures appear after the first daily run.', 'insightweb' ) : '';
	$num   = fn( $v ) => number_format_i18n( (int) $v );
	$ctr   = fn( $c, $i ) => $i > 0 ? round( $c / $i * 100, 1 ) : null;
	$now_r = $ctr( (int) $r['clicks'], (int) $r['impr'] );
	$was_r = $ctr( (int) $r['prevClicks'], (int) $r['prevImpr'] );
	$pos   = null === $r['pos'] ? null : (float) $r['pos'];
	$ppos  = null === $r['prevPos'] ? null : (float) $r['prevPos'];
	$sub   = (int) $r['stored'] < $n
		/* translators: 1: days stored, 2: days in the range. */
		? sprintf( __( '%1$d of %2$d days stored so far', 'insightweb' ), (int) $r['stored'], $n )
		/* translators: %d: number of days. */
		: sprintf( __( 'Search Console, %d days', 'insightweb' ), $n );
	$tiles = array(
		array(
			'key'     => 'clicks',
			'label'   => __( 'Clicks', 'insightweb' ),
			'value'   => $num( $r['clicks'] ),
			'delta'   => $full ? insightweb_delta( (int) $r['clicks'], (int) $r['prevClicks'], $n ) : '',
			'sub'     => $sub,
			'href'    => $links['pages'] ?? '',
			'empty'   => $is_empty,
			'is_mock' => false,
			'message' => $empty_msg,
		),
		array(
			'key'     => 'impr',
			'label'   => __( 'Impressions', 'insightweb' ),
			'value'   => $num( $r['impr'] ),
			'delta'   => $full ? insightweb_delta( (int) $r['impr'], (int) $r['prevImpr'], $n ) : '',
			'sub'     => __( 'Times a page of ours showed in Google', 'insightweb' ),
			'href'    => $links['pages'] ?? '',
			'empty'   => $is_empty,
			'is_mock' => false,
			'message' => $empty_msg,
		),
		array(
			'key'     => 'ctr',
			'label'   => __( 'Click rate', 'insightweb' ),
			'value'   => null === $now_r ? insightweb_missing( 'not_yet' ) : number_format_i18n( $now_r, 1 ) . '%',
			'delta'   => $full ? insightweb_delta( $now_r, $was_r, $n, 'points' ) : '',
			'sub'     => __( 'Clicks for every 100 impressions', 'insightweb' ),
			'href'    => '',
			'empty'   => $is_empty,
			'is_mock' => false,
			'message' => $empty_msg,
		),
		array(
			'key'     => 'pos',
			'label'   => __( 'Average position', 'insightweb' ),
			'value'   => null === $pos ? insightweb_missing( 'not_yet' ) : number_format_i18n( $pos, 1 ),
			'delta'   => $full ? insightweb_delta( $pos, $ppos, $n, 'diff' ) : '',
			'sub'     => __( '1 is the top of Google; lower is better', 'insightweb' ),
			'href'    => $links['keywords'] ?? '',
			'empty'   => $is_empty,
			'is_mock' => false,
			'message' => $empty_msg,
		),
		array(
			'key'     => 'pages',
			'label'   => __( 'Pages in search', 'insightweb' ),
			'value'   => $num( $r['pages'] ),
			'delta'   => $full ? insightweb_delta( (int) $r['pages'], (int) $r['prevPages'], $n ) : '',
			'sub'     => __( 'Pages with at least one impression', 'insightweb' ),
			'href'    => $links['pages'] ?? '',
			'empty'   => $is_empty,
			'is_mock' => false,
			'message' => $empty_msg,
		),
		array(
			'key'     => 'queries',
			'label'   => __( 'Searches', 'insightweb' ),
			'value'   => $num( $r['queries'] ),
			'delta'   => $full ? insightweb_delta( (int) $r['queries'], (int) $r['prevQuery'], $n ) : '',
			'sub'     => __( 'Different searches we showed for', 'insightweb' ),
			'href'    => $links['keywords'] ?? '',
			'empty'   => $is_empty,
			'is_mock' => false,
			'message' => $empty_msg,
		),
	);
	$chart = array();
	foreach ( (array) $r['chart'] as $d => $v ) {
		$chart[] = array(
			'label' => wp_date( 'j M', strtotime( (string) $d . ' 12:00:00' ) ),
			'value' => (int) $v,
			'd'     => (string) $d,
		);
	}
	// The same days for the other two chart chips (older stored counts have only clicks: those chips then stay hidden).
	$series = array( 'clicks' => $chart );
	foreach ( array( 'impr' => 'chartImpr', 'pos' => 'chartPos' ) as $name => $key ) {
		if ( empty( $r[ $key ] ) ) {
			continue;
		}
		$series[ $name ] = array();
		foreach ( (array) $r[ $key ] as $d => $v ) {
			$series[ $name ][] = array(
				'label' => wp_date( 'j M', strtotime( (string) $d . ' 12:00:00' ) ),
				'value' => null === $v ? 0 : (float) $v,
				'd'     => (string) $d,
			);
		}
	}
	$row   = fn( array $x, int $i ) => array(
		'id'     => $i,
		'title'  => (string) $x[0],
		'clicks' => $num( $x[1] ),
		'impr'   => $num( $x[2] ),
		'pos'    => null === $x[3] ? insightweb_missing( 'not_yet' ) : number_format_i18n( (float) $x[3], 1 ),
	);
	$pages = array();
	foreach ( (array) $r['topPages'] as $i => $x ) {
		$p        = $row( $x, (int) $i );
		$p['url'] = ( '' !== $p['title'] && '/' === $p['title'][0] && false === strpos( $p['title'], '{' ) ) ? home_url( $p['title'] ) : '';
		$pages[]  = $p;
	}
	$queries = array();
	foreach ( (array) $r['topQueries'] as $i => $x ) {
		$queries[] = $row( $x, (int) $i );
	}
	return array(
		'tiles'      => $tiles,
		'chart'      => $chart,
		'series'     => $series,
		'topPages'   => $pages,
		'topQueries' => $queries,
		'compared'   => $full,
		'empty'      => $is_empty,
		'is_mock'    => false,
		'message'    => $empty_msg,
	);
}

/**
 * The verdict on the daily jobs, from the sources' own states and nowhere else: the headline, the line under it and
 * the tone. A source counts as running when its last run was good, as failing when it has a problem, and as waiting
 * when it has never run.
 *
 * @param array $sources Rows from insightweb_seo_dash_sources(): name, status, problem.
 * @return array{state:string,value:string,sub:string,tone:string,total:int,ran:int,failing:int,waiting:int} state is none (no source), unrun, failing, partial or ok.
 */
function insightweb_health_verdict( array $sources ): array {
	$total   = count( $sources );
	$need    = array_values( array_filter( $sources, fn( $s ) => ! empty( $s['problem'] ) ) );
	$failing = count( $need );
	$ran     = count( array_filter( $sources, fn( $s ) => 'ok' === ( $s['status'] ?? '' ) && empty( $s['problem'] ) ) );
	$waiting = count( array_filter( $sources, fn( $s ) => 'notrun' === ( $s['status'] ?? '' ) && empty( $s['problem'] ) ) );
	$n       = fn( $v ) => number_format_i18n( (int) $v );
	$out     = array(
		'state'   => 'ok',
		'value'   => '',
		'sub'     => '',
		'tone'    => '',
		'total'   => $total,
		'ran'     => $ran,
		'failing' => $failing,
		'waiting' => $waiting,
	);
	if ( $failing ) {
		$out['state'] = 'failing';
		/* translators: %s: number of sources. */
		$out['value'] = sprintf( _n( '%s needs attention', '%s need attention', $failing, 'insightweb' ), $n( $failing ) );
		/* translators: 1: sources that have run, 2: all sources, 3: sources failing, 4: their names. */
		$out['sub']  = sprintf( __( '%1$s of %2$s have run, %3$s failing: %4$s', 'insightweb' ), $n( $ran ), $n( $total ), $n( $failing ), implode( ', ', wp_list_pluck( $need, 'name' ) ) );
		$out['tone'] = in_array( 'failed', wp_list_pluck( $need, 'status' ), true ) ? 'error' : 'warn';
	} elseif ( 0 === $total ) {
		$out['state'] = 'none';
		$out['value'] = __( 'No sources to check', 'insightweb' );
	} elseif ( 0 === $ran ) {
		$out['state'] = 'unrun';
		$out['value'] = __( 'No source has run yet', 'insightweb' );
		/* translators: %s: number of sources. */
		$out['sub'] = sprintf( _n( '%s source is waiting for its first run', '%s sources are waiting for their first run', $total, 'insightweb' ), $n( $total ) );
	} elseif ( $ran < $total ) {
		$out['state'] = 'partial';
		/* translators: 1: sources that have run, 2: all sources. */
		$out['value'] = sprintf( __( '%1$s of %2$s have run', 'insightweb' ), $n( $ran ), $n( $total ) );
		/* translators: %s: number of sources. */
		$out['sub'] = sprintf( _n( '%s is still waiting for its first run', '%s are still waiting for their first run', $waiting, 'insightweb' ), $n( $waiting ) );
	} else {
		$out['value'] = __( 'All working', 'insightweb' );
		/* translators: %s: number of sources. */
		$out['sub'] = sprintf( _n( '%s source checked', '%s sources checked', $total, 'insightweb' ), $n( $total ) );
	}
	return $out;
}

/**
 * The value and line of the Last Search Console import tile when no import time is stored (with a time the tile shows
 * the time). "Not yet" only stands where nothing else on the screen contradicts it: beside stored figures the tile says
 * the time was not recorded and names the date the figures run to.
 *
 * @param int    $ok          Time of the last good import, 0 when none is logged.
 * @param string $upto        Date (Y-m-d) the run log says the figures run to, or ''.
 * @param bool   $figures     True when the Dashboard shows stored figures.
 * @param string $figures_end Date (Y-m-d) of the newest stored figures, or ''.
 * @return array{value:string,sub:string}
 */
function insightweb_import_tile_text( int $ok, string $upto, bool $figures, string $figures_end = '' ): array {
	$day = fn( string $d ) => wp_date( 'j M Y', strtotime( $d . ' 12:00:00' ) );
	if ( '' !== $upto ) {
		/* translators: %s: date. */
		$sub = sprintf( __( 'Figures up to %s', 'insightweb' ), $day( $upto ) );
		return array(
			'value' => $ok ? '' : __( 'Not yet', 'insightweb' ), // figures run to a date, so an import did happen
			'sub'   => $sub,
		);
	}
	if ( $ok ) {
		return array(
			'value' => '',
			'sub'   => __( 'Daily at 07:10', 'insightweb' ),
		);
	}
	if ( $figures ) {
		return array(
			'value' => __( 'Not recorded', 'insightweb' ),
			'sub'   => '' !== $figures_end
				/* translators: %s: date. */
				? sprintf( __( 'The figures shown run up to %s; the time of the import was not stored.', 'insightweb' ), $day( $figures_end ) )
				: __( 'The time of the import is not stored.', 'insightweb' ),
		);
	}
	return array(
		'value' => insightweb_missing( 'not_yet' ),
		'sub'   => __( 'No successful import recorded. It runs daily at 07:10.', 'insightweb' ),
	);
}

/**
 * The two health tiles and the sources list, from the run log (stored state; nothing is counted here).
 *
 * @param array  $sources Rows from insightweb_seo_dash_sources(): name, last, status, problem, why.
 * @param array  $gsc     The run log's gsc entry (ok, error, info).
 * @param string $state   The Search Console source's status (failed, late, refused, notrun, ok).
 * @param array  $links   overview, settings: addresses of the current tabs.
 * @param bool   $figures True when the Dashboard shows stored figures; with no import time stored the tile then says so
 *                        instead of "Not yet" beside figures.
 * @param string $figures_end Date (Y-m-d) of the newest stored figures, or ''.
 */
function insightweb_health_shape( array $sources, array $gsc, string $state, array $links, bool $figures = false, string $figures_end = '' ): array {
	$words = array(
		'failed'  => __( 'Failed', 'insightweb' ),
		'late'    => __( 'Late', 'insightweb' ),
		'refused' => __( 'Refused by the service', 'insightweb' ),
		'notrun'  => __( 'Not yet', 'insightweb' ),
		'ok'      => __( 'OK', 'insightweb' ),
	);
	$tones = array(
		'failed' => 'error',
		'late'   => 'warn',
	);
	$tone_status = array_flip( $tones ); // error is failed and warn is late: the card's word is the status word the sources rows use, not a second rule
	$state_word  = fn( string $tone ): string => isset( $tone_status[ $tone ] ) ? $words[ $tone_status[ $tone ] ] : '';
	$need  = array_values( array_filter( $sources, fn( $s ) => ! empty( $s['problem'] ) ) );
	$ok    = (int) ( $gsc['ok'] ?? 0 );
	$upto  = (string) ( $gsc['info']['up_to'] ?? '' );
	$verdict = insightweb_health_verdict( $sources );
	$import  = insightweb_import_tile_text( $ok, $upto, $figures, $figures_end );
	if ( ! empty( $gsc['error']['message'] ) && 'failed' === $state ) {
		$import['sub'] = (string) $gsc['error']['message'];
	}
	$tiles = array(
		array(
			'key'   => 'import',
			'label' => __( 'Last Search Console import', 'insightweb' ),
			'value' => $ok ? wp_date( 'j M, H:i', $ok ) : $import['value'],
			'delta' => '',
			'sub'   => $import['sub'],
			'href'  => $links['settings'] ?? '',
			'tone'  => $tones[ $state ] ?? '',
			'state' => $state_word( $tones[ $state ] ?? '' ),
		),
		array(
			'key'   => 'jobs',
			'label' => __( 'Daily jobs', 'insightweb' ),
			'value' => $verdict['value'],
			'delta' => '',
			'sub'   => $verdict['sub'],
			'href'  => $links['overview'] ?? '',
			'tone'  => $verdict['tone'],
			'state' => $state_word( $verdict['tone'] ),
		),
	);
	$rows  = array();
	foreach ( $sources as $i => $s ) {
		$rows[] = array(
			'id'     => (int) $i,
			'title'  => (string) $s['name'],
			'last'   => ! empty( $s['last'] ) ? wp_date( 'j M Y, H:i', (int) $s['last'] ) : insightweb_missing( 'not_yet' ),
			'status' => $words[ $s['status'] ] ?? (string) $s['status'],
			'tone'   => $tones[ $s['status'] ] ?? '',
			'why'    => (string) ( $s['why'] ?? '' ), // The failed run's own message.
		);
	}
	return array(
		'tiles'    => $tiles,
		'sources'  => $rows,
		'problems' => count( $need ),
	);
}

/**
 * What the Overview shows besides the figures: small counters that each answer a decision, or one setup prompt when
 * nothing is set up. A counter with a zero or no value is not shown (owner, 28 Nov 2026). Pure.
 *
 * @param array $f gsc_ok (time of the last good import or 0), figures (bool), problems (int), blocked (int),
 *                 gsc_conn (Search Console connection state), links (settings, server), at (time).
 * @return array{setup: array|null, counters: array}
 */
function insightweb_overview_shape( array $f ): array {
	$links = (array) ( $f['links'] ?? array() );
	$set   = (string) ( $links['settings'] ?? '' );
	if ( empty( $f['gsc_ok'] ) && empty( $f['figures'] ) ) {
		// Owner, 29 Nov 2026: connecting a service belongs to Settings > Connections, not to the Overview. Nothing to show yet: no prompt, no button.
		return array(
			'setup'    => array(
				'text'   => __( 'Not yet. Connect a source under Settings, Connections; its figures appear after its first daily run.', 'insightweb' ),
				'button' => null,
			),
			'counters' => array(),
		);
	}
	$c = array();
	if ( ! empty( $f['problems'] ) ) {
		$c[] = array(
			'key'     => 'jobs',
			'label'   => __( 'Jobs needing attention', 'insightweb' ),
			'value'   => (string) (int) $f['problems'],
			'purpose' => __( 'Imports that failed or are late. A failed run keeps the figures it had.', 'insightweb' ),
			'button'  => array(
				'label' => __( 'Open Schedule', 'insightweb' ),
				'href'  => $set . '#schedule',
			),
		);
	}
	if ( ! empty( $f['blocked'] ) ) {
		$c[] = array(
			'key'     => 'crawler',
			'label'   => __( 'Crawler blocked', 'insightweb' ),
			'value'   => (string) (int) $f['blocked'],
			'purpose' => __( 'A weekly check found a search or AI crawler that cannot reach a page.', 'insightweb' ),
			'button'  => array(
				'label' => __( 'Open Server', 'insightweb' ),
				'href'  => (string) ( $links['server'] ?? '' ),
			),
		);
	}
	return array(
		'setup'    => null,
		'counters' => $c,
	);
}

/** The facts the Overview's counters and setup prompt are built from, from stored state. */
function insightweb_overview_facts(): array {
	$runs    = insightweb_si_runs();
	$c       = get_transient( INSIGHTWEB_DASH );
	$gsc     = function_exists( 'insightweb_connections' ) && isset( insightweb_connections()['gsc'] ) ? insightweb_conn_row( insightweb_connections()['gsc'] )['state'] : '';
	return array(
		'gsc_ok'   => (int) ( $runs['gsc']['ok'] ?? 0 ),
		'figures'  => is_array( $c ) && ! empty( $c['ranges'] ),
		'problems' => count( array_filter( insightweb_seo_dash_sources(), fn( $s ) => ! empty( $s['problem'] ) ) ),
		'blocked'  => function_exists( 'insightweb_si_crawl_blocked_count' ) ? insightweb_si_crawl_blocked_count() : 0,
		'gsc_conn' => $gsc,
		'links'    => array(
			'settings' => insightweb_si_url( 'settings' ),
			'server'   => insightweb_si_url( 'server' ),
		),
	);
}

/** The Dashboard: every range from the stored counts, the health tiles and the sources. */
function insightweb_dashboard_payload(): array {
	$off = (bool) get_option( 'insightweb_off' );
	if ( $off ) { // After Delete data: no stored figures are shown and no count is booked.
		delete_transient( INSIGHTWEB_DASH );
	}
	$c        = $off ? array() : get_transient( INSIGHTWEB_DASH );
	$counting = ! is_array( $c );
	if ( $counting ) {
		insightweb_dash_request(); // The first view after a deploy: count in the background.
		$c = array();
	}
	$links  = array(
		'overview' => insightweb_si_url( 'overview' ),
		'keywords' => insightweb_si_url( 'keywords' ),
		'pages'    => isset( insightweb_si_extra_tabs()['pages'] ) ? insightweb_si_url( 'pages' ) : insightweb_si_url( 'keywords' ),
		'settings' => insightweb_si_url( 'settings' ),
	);
	$ranges = array();
	foreach ( (array) ( $c['ranges'] ?? array() ) as $n => $r ) {
		$ranges[ (string) $n ] = insightweb_dash_shape( (array) $r, $links );
	}
	$runs    = insightweb_si_runs();
	$end     = (string) ( $c['end'] ?? '' );
	$figures = (bool) array_filter( $ranges, fn( $r ) => empty( $r['empty'] ) );
	$state = 'ok';
	if ( '' !== insightweb_si_run_problem( 'gsc' ) ) {
		$state = 'failed';
	} elseif ( empty( $runs['gsc']['ok'] ) ) {
		$state = 'notrun';
	} elseif ( insightweb_si_stale( 'gsc' ) ) {
		$state = 'late';
	}
	return array(
		'counting' => $counting,
		'off'      => (bool) get_option( 'insightweb_off' ),
		'at'       => (int) ( $c['at'] ?? 0 ),
		'atText'   => ! empty( $c['at'] ) ? wp_date( 'j M Y, H:i', (int) $c['at'] ) : '',
		'endText'  => '' !== $end ? wp_date( 'j M Y', strtotime( $end . ' 12:00:00' ) ) : '',
		'ranges'   => (object) $ranges,
		'health'   => insightweb_health_shape( insightweb_seo_dash_sources(), (array) ( $runs['gsc'] ?? array() ), $state, $links, $figures, $end ),
		'overview' => insightweb_overview_shape(
			array(
				'gsc_ok'   => (int) ( $runs['gsc']['ok'] ?? 0 ),
				'figures'  => $figures,
				'problems' => count( array_filter( insightweb_seo_dash_sources(), fn( $s ) => ! empty( $s['problem'] ) ) ),
				'blocked'  => function_exists( 'insightweb_si_crawl_blocked_count' ) ? insightweb_si_crawl_blocked_count() : 0,
				'gsc_conn' => function_exists( 'insightweb_conn_row' ) && isset( insightweb_connections()['gsc'] ) ? insightweb_conn_row( insightweb_connections()['gsc'] )['state'] : '',
				'links'    => $links + array( 'server' => insightweb_si_url( 'server' ) ),
				'at'       => $runs['gsc']['ok'] ?? 0,
			)
		),
		'countries' => function_exists( 'insightweb_country_list' ) ? insightweb_country_list() : array(),
		'links'    => $links,
	);
}

