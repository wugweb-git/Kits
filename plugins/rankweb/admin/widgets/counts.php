<?php
/**
 * RankWeb's WordPress dashboard box: the same counts as RankWeb → Dashboard, read from the stored count (never counted
 * while the dashboard loads), grouped by what RankWeb does. Every number is a stored one: the hourly count
 * (rankweb_health), the last link audit, the redirect rule count, the hourly sitemap and file check. Stat cards and the
 * small bar chart come from the plugin's own renderer (counts-cards.php), so the box looks the same everywhere.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/counts-cards.php';

/**
 * The box's numbers as groups of rows (pure: formatting only, nothing is read or counted here).
 *
 * @param array $d {
 *     Stored numbers; a missing or null one leaves its row out.
 *
 *     @type array $numbers   rankweb_health_numbers() of the hourly count.
 *     @type int|null $faq_drafts Draft questions waiting for approval.
 *     @type array $redirects active (rules), hits (all rules), log404 (paths in the 404 log; null when the log is off).
 *     @type array|null $links  at, orphan, broken, flagged from the last link audit.
 *     @type array $files     on (hourly check on), at (last check), problems (addresses not answering), filtered (URLs in the filtered sitemap).
 *     @type array $urls      Screen links: dashboard, faq, links, redirects, settings.
 * }
 * @return array[] Each: heading, rows (label, value, href, tone).
 */
function rankweb_widget_kpis( array $d ): array {
	$n    = (array) ( $d['numbers'] ?? array() );
	$u    = (array) ( $d['urls'] ?? array() );
	$t    = (array) ( $d['totals'] ?? array() );
	// A row; with a total (from the stored counts) it also carries 'count' and 'total' so the box can draw it as a bar.
	$row  = static function ( string $label, $v, string $href, string $tone = '', $total = null ): array {
		$r = array(
			'label' => $label,
			'value' => number_format_i18n( (int) $v ),
			'href'  => $href,
			'tone'  => $tone,
		);
		if ( null !== $total && (int) $total > 0 ) {
			$r['count'] = (int) $v;
			$r['total'] = max( (int) $total, (int) $v );
		}
		return $r;
	};
	$warn = static fn( $v ): string => (int) $v > 0 ? 'warn' : '';
	$out  = array();

	$rows = array();
	foreach ( array( 'titles' => __( 'Missing a title', 'rankweb' ), 'descs' => __( 'Missing a description', 'rankweb' ), 'focus' => __( 'Missing a focus keyword', 'rankweb' ) ) as $k => $label ) {
		$rows[] = $row( $label, $n[ $k ] ?? 0, (string) ( $u['dashboard'] ?? '' ), $warn( $n[ $k ] ?? 0 ), $t['items'] ?? null );
	}
	if ( isset( $n['schema'] ) ) {
		$rows[] = $row( __( 'Schema gaps', 'rankweb' ), $n['schema'], (string) ( $u['dashboard'] ?? '' ), $warn( $n['schema'] ), $t['items'] ?? null );
	}
	if ( isset( $n['noindex'] ) ) {
		$rows[] = $row( __( 'Kept out of search', 'rankweb' ), $n['noindex'], (string) ( $u['settings'] ?? '' ), '', $t['items'] ?? null );
	}
	$out[] = array( 'heading' => __( 'Titles, descriptions and schema', 'rankweb' ), 'rows' => $rows );

	$links = $d['links'] ?? null;
	$rows  = array();
	if ( is_array( $links ) && ! empty( $links['at'] ) ) {
		$rows[] = $row( __( 'Orphan pages', 'rankweb' ), $links['orphan'] ?? 0, (string) ( $u['links'] ?? '' ), $warn( $links['orphan'] ?? 0 ), $t['links'] ?? null );
		$rows[] = $row( __( 'Broken internal links', 'rankweb' ), $links['broken'] ?? 0, (string) ( $u['links'] ?? '' ), $warn( $links['broken'] ?? 0 ), $t['links'] ?? null );
	}
	$out[] = array( 'heading' => __( 'Internal links', 'rankweb' ), 'rows' => $rows );

	$rows = array();
	if ( isset( $d['faq_drafts'] ) ) {
		$rows[] = $row( __( 'Questions waiting for approval', 'rankweb' ), $d['faq_drafts'], (string) ( $u['faq'] ?? '' ), '', $t['faq'] ?? null );
	}
	$out[] = array( 'heading' => __( 'FAQ', 'rankweb' ), 'rows' => $rows );

	$r    = (array) ( $d['redirects'] ?? array() );
	$rows = array();
	if ( isset( $r['active'] ) ) {
		$rows[] = $row( __( 'Active redirects', 'rankweb' ), $r['active'], (string) ( $u['redirects'] ?? '' ) );
	}
	if ( isset( $r['hits'] ) ) {
		$rows[] = $row( __( 'Redirect hits', 'rankweb' ), $r['hits'], (string) ( $u['redirects'] ?? '' ) );
	}
	if ( isset( $r['log404'] ) ) {
		$rows[] = $row( __( 'Missing pages logged', 'rankweb' ), $r['log404'], (string) ( $u['redirects'] ?? '' ) );
	}
	$rmax = max( 1, (int) ( $r['active'] ?? 0 ), (int) ( $r['hits'] ?? 0 ), (int) ( $r['log404'] ?? 0 ) );
	foreach ( $rows as $i => $rr ) { // three different things, so the bars are drawn against the largest of them (no "of")
		$rows[ $i ] += array(
			'count'    => (int) preg_replace( '/\D/', '', (string) $rr['value'] ),
			'total'    => $rmax,
			'relative' => true,
		);
	}
	$out[] = array( 'heading' => __( 'Redirects', 'rankweb' ), 'rows' => $rows );

	$f    = (array) ( $d['files'] ?? array() );
	$rows = array();
	if ( isset( $f['filtered'] ) ) {
		$rows[] = $row( __( 'Filtered list URLs in the sitemap', 'rankweb' ), $f['filtered'], '' );
	}
	if ( ! empty( $f['on'] ) && ! empty( $f['at'] ) ) { // the hourly check has run at least once
		$rows[] = $row( __( 'Sitemap or llms.txt not answering', 'rankweb' ), $f['problems'] ?? 0, (string) ( $u['dashboard'] ?? '' ), (int) ( $f['problems'] ?? 0 ) > 0 ? 'error' : '' );
	}
	$out[] = array( 'heading' => __( 'Sitemaps and files', 'rankweb' ), 'rows' => $rows );

	return array_values( array_filter( $out, static fn( array $g ): bool => ! empty( $g['rows'] ) ) );
}

/**
 * Per-day total of items missing a title, description or focus keyword, from the stored day log (oldest first).
 *
 * @param array $log  rankweb_health_log option: date => numbers.
 * @param int   $days Most recent days to keep.
 * @return array<string,int> 'j M' label => total; empty when fewer than two days are stored.
 */
function rankweb_widget_trend( array $log, int $days = 14 ): array {
	ksort( $log );
	$out = array();
	foreach ( array_slice( $log, -max( 1, $days ), null, true ) as $day => $nums ) {
		$nums = (array) $nums;
		$ts   = strtotime( (string) $day . ' 12:00:00 UTC' );
		$out[ $ts ? gmdate( 'j M', $ts ) : (string) $day ] = (int) ( $nums['titles'] ?? 0 ) + (int) ( $nums['descs'] ?? 0 ) + (int) ( $nums['focus'] ?? 0 );
	}
	return count( $out ) > 1 ? $out : array();
}

/**
 * Reads the stored numbers the box shows (options and the hourly count; no table is read, no request is made).
 *
 * @param array $c The stored count (transient rankweb_health).
 * @return array Input for rankweb_widget_kpis().
 */
function rankweb_widget_gather( array $c ): array {
	$page = static fn( string $slug ): string => function_exists( 'add_query_arg' ) ? add_query_arg( 'page', $slug, admin_url( 'admin.php' ) ) : '';
	$d    = array(
		'numbers' => rankweb_health_numbers( $c ),
		'urls'    => array(
			'dashboard' => function_exists( 'rankweb_ui_url' ) ? rankweb_ui_url( 'dashboard' ) : admin_url( 'admin.php?page=rankweb' ),
			'settings'  => function_exists( 'rankweb_ui_url' ) ? rankweb_ui_url( 'settings' ) : $page( 'rankweb-settings' ),
			'faq'       => $page( 'rankweb-faq' ),
			'links'     => $page( 'rankweb-links' ),
			'redirects' => $page( 'rankweb-redirects' ),
		),
	);
	if ( isset( $c['faq']['on'] ) && $c['faq']['on'] ) {
		$d['faq_drafts']       = (int) ( $c['faq']['drafts'] ?? 0 );
		$d['totals']['faq']    = (int) ( $c['faq']['questions'] ?? 0 ) + (int) ( $c['faq']['drafts'] ?? 0 ); // every question: shown plus waiting
	}
	$d['totals']['items'] = (int) array_sum( (array) ( $c['items'] ?? array() ) ); // published items, from the hourly count
	if ( function_exists( 'rankweb_link_audit_summary' ) ) {
		$la         = rankweb_link_audit_summary();
		$by         = (array) $la['by'];
		$d['links'] = array(
			'at'      => (int) $la['at'],
			'orphan'  => (int) ( $by['orphan'] ?? 0 ),
			'broken'  => (int) ( $by['broken'] ?? 0 ),
			'flagged' => (int) $la['flagged'],
		);
		$d['totals']['links'] = (int) $la['items']; // pages the last audit went through
	}
	if ( function_exists( 'rankweb_redirect_store' ) && 'native' === rankweb_redirect_store() ) { // with Rank Math's list the rules are Rank Math's: not counted here
		$d['redirects'] = array(
			'active' => (int) get_option( 'rankweb_redirect_active', 0 ),
			'hits'   => isset( $c['redirects']['hits'] ) ? (int) $c['redirects']['hits'] : null,
			'log404' => isset( $c['redirects']['log404'] ) ? (int) $c['redirects']['log404'] : null,
		);
	}
	$last           = (array) get_option( 'rankweb_seo_endpoints_last', array() );
	$d['files']     = array(
		'on'       => function_exists( 'rankweb_seo_module_on' ) && rankweb_seo_module_on( 'health' ),
		'at'       => (int) ( $last['at'] ?? 0 ),
		'problems' => count( (array) ( $last['problems'] ?? array() ) ),
	);
	$filtered       = get_option( 'rankweb_sitemap_filtered' ); // the daily job's stored list; read, never built here
	if ( is_array( $filtered ) ) {
		$d['files']['filtered'] = count( $filtered );
	}
	return $d;
}

/** The RankWeb box on the WordPress Dashboard: the stored counts as bars and cards, the day trend, a link to RankWeb. */
function rankweb_widget_counts(): void {
	$c = get_transient( defined( 'RANKWEB_HEALTH' ) ? RANKWEB_HEALTH : 'rankweb_health' );
	if ( ! is_array( $c ) ) {
		if ( function_exists( 'rankweb_health_request' ) ) {
			rankweb_health_request(); // one background count; this view writes nothing else
		}
		echo rankweb_state( 'loading', __( 'Counting', 'rankweb' ), __( 'Come back in a minute.', 'rankweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	} else {
		$d      = rankweb_widget_gather( $c );
		$groups = rankweb_widget_kpis( $d );
		foreach ( $groups as $g ) {
			echo '<h3>' . esc_html( $g['heading'] ) . '</h3>';
			$bars  = array_values( array_filter( $g['rows'], static fn( array $r ): bool => isset( $r['total'] ) ) );
			$cards = array_values( array_filter( $g['rows'], static fn( array $r ): bool => ! isset( $r['total'] ) ) );
			if ( $bars ) {
				echo rankweb_dash_meters( $bars ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
			}
			if ( $cards ) {
				echo rankweb_dash_cards( $cards ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
			}
		}
		if ( ! empty( $c['at'] ) ) {
			/* translators: %s: time of the last hourly count, e.g. 2:05 pm. */
			echo '<p class="rankweb-meta">' . rankweb_icon( 'clock' ) . ' ' . esc_html( sprintf( __( 'From the hourly count, updated %s', 'rankweb' ), wp_date( 'g:i a', (int) $c['at'] ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- icon markup and an escaped text.
		}
		$trend = rankweb_widget_trend( (array) get_option( defined( 'RANKWEB_HEALTH_LOG' ) ? RANKWEB_HEALTH_LOG : 'rankweb_health_log', array() ) );
		if ( $trend ) {
			echo rankweb_dash_bars( $trend, __( 'Titles, descriptions and keywords missing, per day', 'rankweb' ), true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		}
	}
	echo '<p class="rankweb-actions">' . rankweb_btn( __( 'Open RankWeb', 'rankweb' ), 'arrow-right', array( 'href' => function_exists( 'rankweb_ui_url' ) ? rankweb_ui_url( 'dashboard' ) : admin_url( 'admin.php?page=rankweb' ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}

add_action(
	'wp_dashboard_setup',
	function () {
		if ( ! current_user_can( defined( 'RANKWEB_CAP' ) ? RANKWEB_CAP : 'manage_options' ) ) {
			return;
		}
		wp_add_dashboard_widget(
			'rankweb_dashboard',
			'RankWeb',
			'rankweb_widget_counts'
		);
	},
	20
);
