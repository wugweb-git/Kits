<?php
/**
 * Overview → campaigns section.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Column headings (th) for the declared campaign roles, in the order given.
 *
 * @param array    $roles Declared roles, as insightweb_si_campaign_events()['roles'].
 * @param string[] $want  Role keys.
 */
function insightweb_overview_campaign_th( array $roles, array $want ): string {
	$out = '';
	foreach ( $want as $k ) {
		if ( isset( $roles[ $k ] ) ) {
			$out .= '<th scope="col">' . esc_html( $roles[ $k ]['label'] ) . '</th>';
		}
	}
	return $out;
}

/**
 * Slug of the published campaign a site path leads to (the campaign page, an address under it, or a short link or old
 * address that redirects there), or ''.
 *
 * @param string $path  Site path.
 * @param array  $slugs Published campaign slug => title.
 */
function insightweb_overview_campaign_of( string $path, array $slugs ): string {
	static $seen = array();
	$prefix      = (string) ( insightweb_si_campaign_events()['path_prefix'] ?? '' );
	if ( '' === $prefix ) {
		return '';
	}
	if ( ! isset( $seen[ $prefix . $path ] ) ) {
		$seen[ $prefix . $path ] = '';
		foreach ( array( $path, insightweb_si_final_path( $path ) ) as $p ) {
			if ( 0 === strpos( $p, $prefix ) && preg_match( '#^' . preg_quote( $prefix, '#' ) . '([^/]+)#', $p, $m ) && isset( $slugs[ $m[1] ] ) ) {
				$seen[ $prefix . $path ] = $m[1];
				break;
			}
		}
	}
	return $seen[ $prefix . $path ];
}

/**
 * Rate (confirmed ÷ sent) per source and per day, for each campaign with declared "sent" events in the window; the
 * labels and events are the site's own (insightweb_campaign_events). Sources: the 10 with the most sent.
 *
 * @param array    $camp  The 28-day campaign rows (page, txt = source, metric, value).
 * @param array    $slugs Campaign slug => title.
 * @param callable $rate  fn( sent, conf ): string.
 */
function insightweb_section_overview_campaigns_rates( array $camp, array $slugs, callable $rate ): void {
	$cfg = insightweb_si_campaign_events();
	$cr  = (array) ( $cfg['roles'] ?? array() );
	if ( ! isset( $cr['sent'], $cr['confirmed'] ) ) {
		return; // The rate needs both events.
	}
	$by = array();
	foreach ( $camp as $r ) {
		$slug = insightweb_overview_campaign_of( (string) $r->page, $slugs );
		if ( '' !== $slug && in_array( $r->metric, array( 'camp_sent', 'camp_conf' ), true ) ) {
			$by[ $slug ][ (string) $r->txt ][ $r->metric ] = ( $by[ $slug ][ (string) $r->txt ][ $r->metric ] ?? 0 ) + (float) $r->value;
		}
	}
	$days = (array) ( insightweb_si_runs()['ga4']['info']['camp']['days'] ?? array() );
	$num  = fn( $v ) => number_format_i18n( (int) round( (float) $v ) );
	foreach ( $by as $slug => $srcs ) {
		uasort( $srcs, fn( $a, $b ) => ( $b['camp_sent'] ?? 0 ) <=> ( $a['camp_sent'] ?? 0 ) );
		$srcs = array_filter( $srcs, fn( $v ) => ( $v['camp_sent'] ?? 0 ) > 0 );
		if ( ! $srcs ) {
			continue;
		}
		/* translators: 1: rate heading, 2: campaign title. */
		echo '<h3>' . esc_html( sprintf( __( '%1$s by source: %2$s', 'insightweb' ), $cfg['rate_label'], $slugs[ $slug ] ) ) . '</h3>';
		echo '<table class="widefat fixed striped"><thead><tr><th scope="col">' . esc_html__( 'Source', 'insightweb' ) . '</th>' . insightweb_overview_campaign_th( $cr, array( 'sent', 'confirmed' ) ) . '<th scope="col">' . esc_html( $cfg['rate_label'] ) . '</th></tr></thead><tbody>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each part is escaped where it is built.
		foreach ( array_slice( $srcs, 0, 10, true ) as $src => $v ) {
			echo '<tr><td>' . esc_html( $src ) . '</td><td>' . esc_html( $num( $v['camp_sent'] ?? 0 ) ) . '</td><td>' . esc_html( $num( $v['camp_conf'] ?? 0 ) ) . '</td><td>' . esc_html( $rate( (float) ( $v['camp_sent'] ?? 0 ), (float) ( $v['camp_conf'] ?? 0 ) ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		$daily = array();
		foreach ( $days as $path => $rows ) {
			if ( insightweb_overview_campaign_of( (string) $path, $slugs ) !== $slug ) {
				continue;
			}
			foreach ( (array) $rows as $d => $m ) {
				$daily[ $d ]['s'] = ( $daily[ $d ]['s'] ?? 0 ) + (int) ( $m['camp_sent'] ?? 0 );
				$daily[ $d ]['c'] = ( $daily[ $d ]['c'] ?? 0 ) + (int) ( $m['camp_conf'] ?? 0 );
			}
		}
		$daily = array_filter( $daily, fn( $v ) => $v['s'] > 0 );
		if ( ! $daily ) {
			continue; // Daily figures arrive with the next GA4 run.
		}
		krsort( $daily );
		/* translators: 1: rate heading, 2: campaign title. */
		echo '<h3>' . esc_html( sprintf( __( '%1$s by day: %2$s', 'insightweb' ), $cfg['rate_label'], $slugs[ $slug ] ) ) . '</h3>';
		echo '<table class="widefat fixed striped"><thead><tr><th scope="col">' . esc_html__( 'Day', 'insightweb' ) . '</th>' . insightweb_overview_campaign_th( $cr, array( 'sent', 'confirmed' ) ) . '<th scope="col">' . esc_html( $cfg['rate_label'] ) . '</th></tr></thead><tbody>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each part is escaped where it is built.
		foreach ( $daily as $d => $v ) {
			$ts = strtotime( (string) $d );
			echo '<tr><td>' . esc_html( $ts ? wp_date( get_option( 'date_format' ), $ts ) : (string) $d ) . '</td><td>' . esc_html( $num( $v['s'] ) ) . '</td><td>' . esc_html( $num( $v['c'] ) ) . '</td><td>' . esc_html( $rate( (float) $v['s'], (float) $v['c'] ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
	if ( $by && ! empty( $cfg['notes']['detail'] ) ) {
		echo '<p class="description">' . esc_html( $cfg['notes']['detail'] ) . '</p>';
	}
}

/**
 * Overview box: what X, all social sources and all sources bring to each campaign (owner, 2 Nov 2026). Landed sessions
 * and key events come from the daily referral rows (ref, ref_key); viewed sessions and the declared events from
 * the 28-day campaign rows (camp_view, camp_sent, camp_conf).
 */
function insightweb_section_overview_campaigns(): void {
	global $wpdb;
	if ( ! insightweb_si_ready() ) {
		echo '<p>' . esc_html__( 'Nothing yet.', 'insightweb' ) . '</p>';
		return;
	}
	$cfg = insightweb_si_campaign_events();
	if ( ! $cfg ) {
		return; // No campaign events declared: nothing to show.
	}
	$cr = (array) $cfg['roles'];
	$slugs = array();
	foreach ( get_posts(
		array(
			'post_type'      => insightweb_si_campaign_types(), // the campaign type and every type the campaign taxonomy is on
			'post_status'    => 'publish',
			'posts_per_page' => 500, // news and library items share these types
			'orderby'        => 'date',
			'order'          => 'DESC',
		)
	) as $post ) {
		$slugs[ $post->post_name ] = get_the_title( $post );
	}
	if ( ! $slugs ) {
		echo '<p>' . esc_html__( 'No published campaigns.', 'insightweb' ) . '</p>';
		return;
	}
	$o    = insightweb_si_table( 'obs' );
	$skip = insightweb_si_ga4_skip_sql();
	// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- fixed conditions only ($skip: insightweb_si_ga4_skip_sql(), esc_sql'd constant dates).
	$camp = (array) $wpdb->get_results( $wpdb->prepare( "SELECT page, txt, metric, value, d FROM %i WHERE src = 'ga4' AND period = '28d' AND metric IN ('camp_view', 'camp_sent', 'camp_conf')", $o ) );
	// The same 28 days as the campaign rows (to yesterday until they arrive).
	$end   = $camp ? (string) $camp[0]->d : ( new DateTimeImmutable( 'yesterday', wp_timezone() ) )->format( 'Y-m-d' );
	$start = ( new DateTimeImmutable( $end, wp_timezone() ) )->modify( '-27 days' )->format( 'Y-m-d' );
	$ref   = (array) $wpdb->get_results( $wpdb->prepare( "SELECT page, txt, metric, SUM(value) value, MIN(d) since FROM %i WHERE src = 'ga4' AND period = 'day' AND metric IN ('ref', 'ref_key') AND d >= %s AND d <= %s{$skip} GROUP BY page, txt, metric", $o, $start, $end ) );
	// phpcs:enable
	$x      = array_map( 'strtolower', insightweb_si_x_sources() );
	$social = array_map( 'strtolower', insightweb_si_social_sources() );
	$cols   = array(
		'ref'       => 'landed',
		'ref_key'   => 'key',
		'camp_view' => 'viewed',
		'camp_sent' => 'sent',
		'camp_conf' => 'conf',
	);
	$t      = array();
	$since  = '';
	foreach ( array_merge( $ref, $camp ) as $r ) {
		$slug = insightweb_overview_campaign_of( (string) $r->page, $slugs );
		if ( '' === $slug ) {
			continue;
		}
		$col     = $cols[ $r->metric ];
		$buckets = array( 'all' );
		if ( in_array( $r->txt, $social, true ) ) {
			$buckets[] = 'social';
		}
		if ( in_array( $r->txt, $x, true ) ) {
			$buckets[] = 'x';
		}
		foreach ( $buckets as $b ) {
			$t[ $slug ][ $b ][ $col ] = ( $t[ $slug ][ $b ][ $col ] ?? 0 ) + (float) $r->value;
		}
		if ( isset( $r->since ) && ( '' === $since || $r->since < $since ) ) {
			$since = (string) $r->since;
		}
	}
	if ( ! $t ) {
		echo '<p>' . esc_html__( 'No visits to these pages recorded yet (GA4 runs daily at 07:20, site time).', 'insightweb' ) . '</p>';
		return;
	}
	uasort( $t, fn( $a, $b ) => ( ( $b['all']['viewed'] ?? 0 ) <=> ( $a['all']['viewed'] ?? 0 ) ) ?: ( ( $b['all']['landed'] ?? 0 ) <=> ( $a['all']['landed'] ?? 0 ) ) );
	$rows = array(
		'x'      => __( 'X', 'insightweb' ),
		'social' => __( 'All social', 'insightweb' ),
		'all'    => __( 'All sources', 'insightweb' ),
	);
	$num  = fn( $v ) => null === $v ? insightweb_missing( 'not_yet' ) : number_format_i18n( (int) round( (float) $v ) );
	$rates = isset( $cr['sent'], $cr['confirmed'] );
	echo '<table class="widefat fixed striped"><thead><tr><th scope="col">' . esc_html__( 'Campaign', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'From', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Sessions (landed)', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Key events', 'insightweb' ) . '</th>' . insightweb_overview_campaign_th( $cr, array( 'view', 'sent', 'confirmed' ) ) . ( $rates ? '<th scope="col">' . esc_html( $cfg['rate_label'] ) . '</th>' : '' ) . '</tr></thead><tbody>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each part is escaped where it is built.
	$rate = fn( $sent, $conf ) => $sent > 0 ? number_format_i18n( 100 * $conf / $sent, 0 ) . '%' : insightweb_missing( 'not_applicable' );
	foreach ( $t as $slug => $b ) {
		$first = true;
		foreach ( $rows as $key => $label ) {
			$v    = $b[ $key ] ?? array();
			$cell = $first ? '<a href="' . esc_url( home_url( $cfg['path_prefix'] . $slug . '/' ) ) . '" target="_blank" rel="noopener">' . esc_html( $slugs[ $slug ] ) . '</a>' : '';
			$all  = 'all' === $key; // Landed sessions and key events are stored for referral and social sources only.
			echo '<tr><td>' . $cell . '</td><td>' . esc_html( $label ) . '</td><td>' . esc_html( $all ? insightweb_missing( 'not_applicable' ) : $num( $v['landed'] ?? 0 ) ) . '</td><td>' . esc_html( $all ? insightweb_missing( 'not_applicable' ) : $num( $v['key'] ?? 0 ) ) . '</td>' . ( isset( $cr['view'] ) ? '<td>' . esc_html( $camp ? $num( $v['viewed'] ?? 0 ) : insightweb_missing( 'not_applicable' ) ) . '</td>' : '' ) . ( isset( $cr['sent'] ) ? '<td>' . esc_html( $camp ? $num( $v['sent'] ?? 0 ) : insightweb_missing( 'not_applicable' ) ) . '</td>' : '' ) . ( isset( $cr['confirmed'] ) ? '<td>' . esc_html( $camp ? $num( $v['conf'] ?? 0 ) : insightweb_missing( 'not_applicable' ) ) . '</td>' : '' ) . ( $rates ? '<td>' . esc_html( $camp ? $rate( (float) ( $v['sent'] ?? 0 ), (float) ( $v['conf'] ?? 0 ) ) : insightweb_missing( 'not_applicable' ) ) . '</td>' : '' ) . '</tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $cell is escaped above.
			$first = false;
		}
	}
	echo '</tbody></table>';
	insightweb_section_overview_campaigns_rates( $camp, $slugs, $rate );
	$from = $since && $since > $start ? $since : $start;
	/* translators: 1: first day, 2: last day. */
	echo '<p class="description">' . esc_html( sprintf( __( '%1$s to %2$s. X: t.co, x.com and twitter.com. All social includes X.', 'insightweb' ), wp_date( get_option( 'date_format' ), strtotime( $from ) ), wp_date( get_option( 'date_format' ), strtotime( $end ) ) ) ) . '</p>';
	echo '<p class="description">' . esc_html__( 'Sessions (landed) and key events: sessions that started on the campaign page or a short link to it, from referral and social sources (direct, search and email visits are not in these rows). Key events count every GA4 key event in those sessions.', 'insightweb' ) . '</p>';
	if ( ! $camp ) {
		echo '<p class="description">' . esc_html__( 'The declared campaign events arrive with the next GA4 run (daily at 07:20, site time).', 'insightweb' ) . '</p>';
	}
	if ( ! empty( $cfg['notes']['campaigns'] ) ) {
		echo '<p class="description">' . esc_html( $cfg['notes']['campaigns'] ) . '</p>';
	}
}
