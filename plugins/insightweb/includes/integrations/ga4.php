<?php
/**
 * GA4 through Site Kit (plan §5.1), read only, daily at 07:20 site time, as the analytics-4 module's own owner. Nothing is sent
 * to GA4 and nothing in GA4 or GTM changes. Three reports per day, for the last 3 days (GA4 finishes processing late;
 * stored days are replaced):
 * - search: view_search_results events by search term (terms that look like personal data are dropped);
 * - ai: sessions from AI assistants (chatgpt.com, perplexity.ai, gemini.google.com, copilot …) by landing page;
 * - organic: sessions from Organic Search by landing page;
 * - ref, social: every referral (channel Referral, Organic Social, Paid Social) and the social sources below, by source
 *   and landing page, with sessions, engaged sessions and key events (owner, 31 Oct 2026);
 * - nf: 404_view events by path for the last 28 days, one report per run (1 Nov 2026). The path is the event's own
 *   parameter (custom dimension customEvent:path); while that dimension is not registered in GA4, or any event in the
 *   window has no path ("(not set)", sent before it was registered), the report uses pagePath, the same address on a
 *   404 page;
 * - camp: the campaign events a site declares through the filter insightweb_campaign_events (none by default: no camp
 *   report runs), on the pages whose path begins with the declared prefix, by session source, for the last 28 days, one
 *   report per run (keyEvents alone mixes every key event). The view event counts sessions, the other two count events.
 *
 * Rows in obs: src ga4, period day; search (txt = term, page_key = md5 of the term), ai (page = landing path,
 * txt = source), organic (page = landing path), ref / ref_eng / ref_key (page = landing path, txt = source). value =
 * events or sessions. Referral counts leave out the days from insightweb_si_ga4_skip_days() (filter insightweb_ga4_skip_days, none by default). nf rows: period 28d,
 * d = the last day of the window, page = txt = path, value = events; each run replaces the earlier window, and a failed
 * report keeps it.
 * camp rows: period 28d, d = the last day of the window, metric camp_view (sessions), camp_sent or camp_conf (events),
 * page = page path, txt = source; replaced and kept the same way as nf.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_SI_GA4_DAYS = 3;
const INSIGHTWEB_SI_GA4_CRON = 'insightweb_ga4';
const INSIGHTWEB_SI_GA4_ROWS = 10000; // Rows per report; a report that returns this many is marked truncated.

/**
 * Days left out of referral counts (Y-m-d), for example a day of GA4 test events. None by default: a site names its own
 * through the filter insightweb_ga4_skip_days.
 *
 * @return string[]
 */
function insightweb_si_ga4_skip_days(): array {
	$days = array();
	foreach ( (array) apply_filters( 'insightweb_ga4_skip_days', array() ) as $d ) {
		if ( is_string( $d ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ) {
			$days[] = $d;
		}
	}
	return array_values( array_unique( $days ) );
}

/**
 * Notes about the GA4 figures a site wants shown under them (for example a change of tag). None by default: a site
 * adds its own through the filter insightweb_ga4_notes.
 *
 * @return string[]
 */
function insightweb_si_ga4_notes(): array {
	return array_values( array_filter( array_map( 'strval', (array) apply_filters( 'insightweb_ga4_notes', array() ) ), fn( $n ) => '' !== trim( $n ) ) );
}

/**
 * The post types of the campaign content (owner, 1 Dec 2026): the campaign role's type, plus every type the site's campaign
 * taxonomy is registered on (Settings → Content types, else this site's filter insightweb_campaign_taxonomy). Ordinary pages when that gives none.
 *
 * @return string[]
 */
function insightweb_si_campaign_types(): array {
	$types = array();
	$role  = function_exists( 'insightweb_type' ) ? insightweb_type( 'campaign' ) : '';
	if ( '' !== $role && post_type_exists( $role ) ) {
		$types[] = $role;
	}
	$tax = function_exists( 'insightweb_campaign_taxonomy' ) ? insightweb_campaign_taxonomy() : '';
	$obj = '' !== $tax && taxonomy_exists( $tax ) ? get_taxonomy( $tax ) : null;
	foreach ( $obj ? (array) $obj->object_type : array() as $type ) {
		if ( is_string( $type ) && post_type_exists( $type ) ) {
			$types[] = $type;
		}
	}
	return $types ? array_values( array_unique( $types ) ) : array( 'page' );
}

/**
 * Whether the site has published campaign content: at least one published post of the campaign types
 * (insightweb_si_campaign_types()) that the filter
 * insightweb_campaign_is_live( true, $post_id ) keeps. Published is the only state the plugin reads; it reads no dates.
 */
function insightweb_si_campaigns_live(): bool {
	$type = insightweb_si_campaign_types();
	if ( ! has_filter( 'insightweb_campaign_is_live' ) ) {
		foreach ( $type as $t ) {
			if ( (int) ( wp_count_posts( $t )->publish ?? 0 ) > 0 ) {
				return true;
			}
		}
		return false;
	}
	// A site whose campaigns open and close (a state on the post) says which are running: filter insightweb_campaign_is_live.
	$ids = get_posts(
		array(
			'post_type'      => $type,
			'post_status'    => 'publish',
			'posts_per_page' => 200,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);
	foreach ( (array) $ids as $id ) {
		if ( apply_filters( 'insightweb_campaign_is_live', true, (int) $id ) ) {
			return true;
		}
	}
	return false;
}

/**
 * The campaign events a site declares for the campaign reports, through the filter insightweb_campaign_events. Empty by
 * default: with none declared no campaign report is fetched and the campaign tables are not shown.
 *
 * A declaration is an array:
 * - path_prefix: the pages the events happen on, for example '/offers/' (required);
 * - view, sent, confirmed: each array( 'event' => GA4 event name, 'label' => column heading ); at least one needs an event.
 *   view counts sessions, sent and confirmed count events;
 * - title: the Overview box title; rate_label: heading of confirmed ÷ sent (shown when both are declared);
 * - notes: array( 'referrers' => text under the referrers table, 'detail' => text under the rate tables,
 *   'campaigns' => text under the campaign table ).
 *
 * @return array{path_prefix: string, roles: array<string, array{event: string, label: string, metric: string}>, title: string, rate_label: string, notes: array<string, string>}|array{}
 */
function insightweb_si_campaign_events(): array {
	$c = apply_filters( 'insightweb_campaign_events', array() );
	if ( ! is_array( $c ) || ! $c ) {
		return array();
	}
	$prefix = trim( (string) ( $c['path_prefix'] ?? '' ), "/ \t" );
	if ( '' === $prefix ) {
		return array();
	}
	$roles   = array();
	$metrics = array(
		'view'      => 'camp_view',
		'sent'      => 'camp_sent',
		'confirmed' => 'camp_conf',
	);
	$default = array(
		'view'      => __( 'Sessions (viewed)', 'insightweb' ),
		'sent'      => __( 'Events', 'insightweb' ),
		'confirmed' => __( 'Confirmed', 'insightweb' ),
	);
	foreach ( $metrics as $role => $metric ) {
		$event = sanitize_text_field( (string) ( $c[ $role ]['event'] ?? '' ) );
		if ( '' === $event ) {
			continue;
		}
		$label          = sanitize_text_field( (string) ( $c[ $role ]['label'] ?? '' ) );
		$roles[ $role ] = array(
			'event'  => $event,
			'label'  => '' !== $label ? $label : $default[ $role ],
			'metric' => $metric,
		);
	}
	if ( ! $roles ) {
		return array();
	}
	$notes = array();
	foreach ( array( 'referrers', 'detail', 'campaigns' ) as $k ) {
		$notes[ $k ] = sanitize_text_field( (string) ( $c['notes'][ $k ] ?? '' ) );
	}
	$title = sanitize_text_field( (string) ( $c['title'] ?? '' ) );
	$rate  = sanitize_text_field( (string) ( $c['rate_label'] ?? '' ) );
	return array(
		'path_prefix' => '/' . $prefix . '/',
		'roles'       => $roles,
		'title'       => '' !== $title ? $title : __( 'Campaign events by source (GA4, 28 days)', 'insightweb' ),
		'rate_label'  => '' !== $rate ? $rate : __( 'Rate', 'insightweb' ),
		'notes'       => $notes,
	);
}

/**
 * GA4 event name => stored metric for the declared campaign events (empty when none are declared).
 *
 * @return array<string, string>
 */
function insightweb_si_ga4_camp_events(): array {
	$out = array();
	foreach ( (array) ( insightweb_si_campaign_events()['roles'] ?? array() ) as $r ) {
		$out[ $r['event'] ] = $r['metric'];
	}
	return $out;
}

/** Addresses opened on purpose to test the 404 page; never counted as 404s (12 Nov 2026). */
const INSIGHTWEB_SI_NF_TEST_PATHS = array( '/no-such-page/', '/no-such-page-xyz/' );

/** Whether a 404 path is one of the test addresses (with or without the trailing slash). */
function insightweb_si_nf_is_test( string $path ): bool {
	return in_array( trailingslashit( $path ), INSIGHTWEB_SI_NF_TEST_PATHS, true );
}

/** Social sources counted as referrals even when GA4 files them under another channel. Filter insightweb_si_social_sources. */
function insightweb_si_social_sources(): array {
	return (array) apply_filters( 'insightweb_si_social_sources', array( 'ig', 'instagram.com', 'l.instagram.com', 'instagram', 'facebook.com', 'm.facebook.com', 'l.facebook.com', 'lm.facebook.com', 'facebook', 't.co', 'x.com', 'twitter.com', 'linkedin.com', 'lnkd.in', 'linkedin', 'reddit.com', 'out.reddit.com', 'reddit', 'whatsapp', 'wa.me', 'web.whatsapp.com', 'telegram', 't.me', 'web.telegram.org', 'linktr.ee' ) );
}

/** Sources counted as X (Twitter). Filter insightweb_si_x_sources. */
function insightweb_si_x_sources(): array {
	return (array) apply_filters( 'insightweb_si_x_sources', array( 't.co', 'x.com', 'twitter.com' ) );
}

/** SQL condition that leaves out the days from insightweb_si_ga4_skip_days() (column d). */
function insightweb_si_ga4_skip_sql(): string {
	$days = insightweb_si_ga4_skip_days();
	return $days ? " AND d NOT IN ('" . implode( "', '", array_map( 'esc_sql', $days ) ) . "')" : '';
}

/** Session sources counted as AI referrals. Filter insightweb_si_ai_sources adds more. */
function insightweb_si_ai_sources(): array {
	return (array) apply_filters( 'insightweb_si_ai_sources', array( 'chatgpt.com', 'chat.openai.com', 'perplexity.ai', 'www.perplexity.ai', 'gemini.google.com', 'copilot.microsoft.com', 'copilot.com', 'claude.ai' ) );
}

/**
 * Rows of a GA4 report response as [dimension values, metric values]. Accepts Site Kit's response object or an array.
 *
 * @param mixed $resp Report response.
 * @return array<int, array{0: string[], 1: float[]}>
 */
function insightweb_si_ga4_rows( $resp ): array {
	if ( is_object( $resp ) && method_exists( $resp, 'toSimpleObject' ) ) {
		$resp = json_decode( (string) wp_json_encode( $resp->toSimpleObject() ), true );
	} elseif ( is_object( $resp ) ) {
		$resp = json_decode( (string) wp_json_encode( $resp ), true );
	}
	$out = array();
	foreach ( (array) ( $resp['rows'] ?? array() ) as $row ) {
		$dims  = array_map( fn( $v ) => (string) ( $v['value'] ?? '' ), (array) ( $row['dimensionValues'] ?? array() ) );
		$mets  = array_map( fn( $v ) => (float) ( $v['value'] ?? 0 ), (array) ( $row['metricValues'] ?? array() ) );
		$out[] = array( $dims, $mets );
	}
	return $out;
}

/**
 * One report.
 *
 * @param object $module Site Kit's analytics-4 module.
 * @param array  $args   Report arguments (Site Kit's report datapoint).
 * @return array|WP_Error Rows, as insightweb_si_ga4_rows().
 */
function insightweb_si_ga4_report( $module, array $args ) {
	try {
		$resp = $module->get_data( 'report', $args + array( 'limit' => INSIGHTWEB_SI_GA4_ROWS ) );
	} catch ( Throwable $e ) {
		return new WP_Error( 'insightweb_ga4', $e->getMessage() );
	}
	return is_wp_error( $resp ) ? $resp : insightweb_si_ga4_rows( $resp );
}

/**
 * The reports for one day.
 *
 * @param object $module Site Kit's analytics-4 module.
 * @param string $day    Date (Y-m-d).
 * @return array|WP_Error array{search: array, ai: array, organic: array, ref: array, social: array}
 */
function insightweb_si_ga4_fetch_day( $module, string $day ) {
	$base = array(
		'startDate' => $day,
		'endDate'   => $day,
	);
	$reqs = array(
		'search'  => array(
			'dimensions'       => array( 'searchTerm' ),
			'metrics'          => array( 'eventCount' ),
			'dimensionFilters' => array( 'eventName' => 'view_search_results' ),
		),
		'ai'      => array(
			'dimensions'       => array( 'sessionSource', 'landingPage' ),
			'metrics'          => array( 'sessions' ),
			'dimensionFilters' => array( 'sessionSource' => array_values( insightweb_si_ai_sources() ) ),
		),
		'organic' => array(
			'dimensions'       => array( 'landingPage' ),
			'metrics'          => array( 'sessions' ),
			'dimensionFilters' => array( 'sessionDefaultChannelGroup' => 'Organic Search' ),
		),
		'ref'     => array(
			'dimensions'       => array( 'sessionSource', 'landingPage' ),
			'metrics'          => array( 'sessions', 'engagedSessions', 'keyEvents' ),
			'dimensionFilters' => array( 'sessionDefaultChannelGroup' => array( 'Referral', 'Organic Social', 'Paid Social' ) ),
		),
		'social'     => array(
			'dimensions'       => array( 'sessionSource', 'landingPage', 'sessionDefaultChannelGroup' ),
			'metrics'          => array( 'sessions', 'engagedSessions', 'keyEvents' ),
			'dimensionFilters' => array( 'sessionSource' => array_values( insightweb_si_social_sources() ) ),
		),
		'device'     => array(
			'dimensions' => array( 'deviceCategory', 'landingPage' ),
			'metrics'    => array( 'sessions', 'engagedSessions', 'engagementRate', 'userEngagementDuration', 'keyEvents' ),
		),
		'country'    => array(
			'dimensions' => array( 'country' ),
			'metrics'    => array( 'sessions', 'engagedSessions', 'engagementRate', 'keyEvents' ),
		),
		'engagement' => array(
			'dimensions' => array( 'landingPage', 'newVsReturning' ),
			'metrics'    => array( 'sessions', 'bounceRate', 'engagementRate', 'userEngagementDuration', 'keyEvents' ),
		),
		'key_events' => array(
			'dimensions' => array( 'eventName', 'landingPage' ),
			'metrics'    => array( 'keyEvents' ),
		),
	);
	$out  = array();
	foreach ( $reqs as $key => $args ) {
		$rows = insightweb_si_ga4_report( $module, $base + $args );
		if ( is_wp_error( $rows ) && in_array( $key, array( 'ref', 'social', 'device', 'country', 'engagement', 'key_events' ), true ) ) {
			$out['warnings'][] = $key . ': ' . $rows->get_error_message(); // Optional slices never stop the core three.
			$rows              = array();
		} elseif ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$out[ $key ] = $rows;
	}
	return $out;
}

/**
 * GA4 rows of one day as obs rows: [kw_id 0, page, page_key, metric, value, txt]. Merges duplicates (two landing
 * pages with different query strings are one path).
 *
 * @param array $data What insightweb_si_ga4_fetch_day() returned.
 */
function insightweb_si_ga4_obs_rows( array $data ): array {
	$out = array();
	$add = function ( string $metric, string $page, string $txt, float $value ) use ( &$out ) {
		$key = $metric . '|' . $page . '|' . $txt;
		if ( isset( $out[ $key ] ) ) {
			$out[ $key ][4] += $value;
			return;
		}
		$pk          = 'search' === $metric ? md5( 'term:' . $txt ) : md5( $page . ( '' !== $txt ? '|' . $txt : '' ) );
		$out[ $key ] = array( 0, $page, $pk, $metric, $value, $txt );
	};
	foreach ( (array) ( $data['search'] ?? array() ) as $r ) {
		$term = insightweb_si_term_ok( (string) ( $r[0][0] ?? '' ) );
		if ( '' !== $term ) {
			$add( 'search', '', $term, (float) ( $r[1][0] ?? 0 ) );
		}
	}
	foreach ( (array) ( $data['ai'] ?? array() ) as $r ) {
		$path = insightweb_si_landing_path( (string) ( $r[0][1] ?? '' ) );
		if ( '' !== $path ) {
			$add( 'ai', $path, mb_substr( (string) ( $r[0][0] ?? '' ), 0, 100 ), (float) ( $r[1][0] ?? 0 ) );
		}
	}
	foreach ( (array) ( $data['organic'] ?? array() ) as $r ) {
		$path = insightweb_si_landing_path( (string) ( $r[0][0] ?? '' ) );
		if ( '' !== $path ) {
			$add( 'organic', $path, '', (float) ( $r[1][0] ?? 0 ) );
		}
	}
	// Referrals: the channel report, then the social sources' sessions in any other channel (the social report is split
	// by channel, so sessions the channel report already has are not counted twice).
	$channels = array( 'Referral', 'Organic Social', 'Paid Social' );
	foreach ( array( 'ref', 'social' ) as $rep_key ) {
		foreach ( (array) ( $data[ $rep_key ] ?? array() ) as $r ) {
			$path = insightweb_si_landing_path( (string) ( $r[0][1] ?? '' ) );
			$src  = mb_substr( strtolower( (string) ( $r[0][0] ?? '' ) ), 0, 100 );
			if ( '' === $path || '' === $src || ( 'social' === $rep_key && in_array( (string) ( $r[0][2] ?? '' ), $channels, true ) ) ) {
				continue;
			}
			$add( 'ref', $path, $src, (float) ( $r[1][0] ?? 0 ) );
			$add( 'ref_eng', $path, $src, (float) ( $r[1][1] ?? 0 ) );
			$add( 'ref_key', $path, $src, (float) ( $r[1][2] ?? 0 ) );
		}
	}
	foreach ( insightweb_si_ga4_key_event_rows( (array) ( $data['key_events'] ?? array() ) ) as $row ) {
		$add( 'key_event', $row[0], $row[1], $row[2] );
	}
	return array_values( $out );
}

/**
 * Normalize GA4 keyEvents rows (dimensions: eventName, landingPage; metrics: keyEvents) into [path, event, count].
 * Pure: merges duplicate paths (query strings stripped). Never invents query-level conversion attribution.
 *
 * @param array $rows Raw rows from insightweb_si_ga4_report().
 * @return array<int, array{0: string, 1: string, 2: float}>
 */
function insightweb_si_ga4_key_event_rows( array $rows ): array {
	$agg = array();
	foreach ( $rows as $r ) {
		$event = mb_substr( sanitize_text_field( (string) ( $r[0][0] ?? '' ) ), 0, 100 );
		$path  = function_exists( 'insightweb_si_landing_path' )
			? insightweb_si_landing_path( (string) ( $r[0][1] ?? '' ) )
			: (string) ( wp_parse_url( (string) ( $r[0][1] ?? '' ), PHP_URL_PATH ) ?: '' );
		$val   = (float) ( $r[1][0] ?? 0 );
		if ( '' === $event || '(not set)' === $event || '' === $path || $val <= 0 ) {
			continue;
		}
		$k = $path . '|' . $event;
		if ( ! isset( $agg[ $k ] ) ) {
			$agg[ $k ] = array( $path, $event, 0.0 );
		}
		$agg[ $k ][2] += $val;
	}
	return array_values( $agg );
}

/**
 * Stored daily GA4 key events aggregated by canonical landing page path and event name.
 *
 * @param string $path Optional single landing page path filter.
 * @param int    $days Lookback window in days (default 28).
 * @return array<string, array{total: float, events: array<string, float>}>
 */
function insightweb_si_ga4_key_events_by_page( string $path = '', int $days = 28 ): array {
	global $wpdb;
	if ( ! isset( $wpdb ) || ! function_exists( 'insightweb_si_table' ) ) {
		return array();
	}
	$days  = max( 1, min( 365, $days ) );
	$since = gmdate( 'Y-m-d', strtotime( '-' . ( $days - 1 ) . ' days' ) );
	$table = insightweb_si_table( 'obs' );
	if ( '' !== $path ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only aggregate.
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT page, txt, SUM(value) AS total FROM %i WHERE src = 'ga4' AND metric = 'key_event' AND d >= %s AND page = %s GROUP BY page, txt",
				$table,
				$since,
				$path
			)
		);
	} else {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only aggregate.
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT page, txt, SUM(value) AS total FROM %i WHERE src = 'ga4' AND metric = 'key_event' AND d >= %s GROUP BY page, txt",
				$table,
				$since
			)
		);
	}
	$out = array();
	foreach ( $rows as $r ) {
		$p = (string) ( $r->page ?? '' );
		$e = (string) ( $r->txt ?? '' );
		$v = (float) ( $r->total ?? 0 );
		if ( '' === $p || '' === $e ) {
			continue;
		}
		if ( ! isset( $out[ $p ] ) ) {
			$out[ $p ] = array(
				'total'  => 0.0,
				'events' => array(),
			);
		}
		$out[ $p ]['total']       += $v;
		$out[ $p ]['events'][ $e ] = ( $out[ $p ]['events'][ $e ] ?? 0.0 ) + $v;
	}
	return $out;
}

/**
 * 404_view events by path for the 28 days up to $end, without the days from insightweb_si_ga4_skip_days().
 *
 * @param object $module Site Kit's analytics-4 module.
 * @param string $end    Last day (Y-m-d).
 * @return array|WP_Error array{dim: string, rows: array<string, float>} Path => events.
 */
function insightweb_si_ga4_fetch_nf( $module, string $end ) {
	$args = array(
		'startDate'        => ( new DateTimeImmutable( $end, wp_timezone() ) )->modify( '-27 days' )->format( 'Y-m-d' ),
		'endDate'          => $end,
		'metrics'          => array( 'eventCount' ),
		'dimensionFilters' => array( 'eventName' => '404_view' ),
	);
	$err  = null;
	foreach ( array( 'customEvent:path', 'pagePath' ) as $dim ) {
		$res = insightweb_si_ga4_report( $module, $args + array( 'dimensions' => array( $dim, 'date' ) ) );
		if ( is_wp_error( $res ) ) {
			$err = $res; // The custom dimension was missing (it is registered since 12 Nov 2026) or the report failed. Try pagePath.
			continue;
		}
		// Events sent before the custom dimension was registered have no path ("(not set)"). While any row lacks it,
		// pagePath is used for the whole window: on a 404 page it is the same address.
		$unset = array_filter( $res, fn( $r ) => '(not set)' === (string) ( $r[0][0] ?? '' ) );
		if ( 'pagePath' === $dim || ! $unset ) {
			break;
		}
	}
	if ( is_wp_error( $res ) ) {
		return $err;
	}
	$skip = array_map( fn( $d ) => str_replace( '-', '', $d ), insightweb_si_ga4_skip_days() );
	$out  = array();
	foreach ( $res as $r ) {
		$path = insightweb_si_landing_path( (string) ( $r[0][0] ?? '' ) );
		if ( '' === $path || insightweb_si_nf_is_test( $path ) || in_array( (string) ( $r[0][1] ?? '' ), $skip, true ) ) {
			continue;
		}
		$path         = mb_substr( $path, 0, 255 );
		$out[ $path ] = ( $out[ $path ] ?? 0 ) + (float) ( $r[1][0] ?? 0 );
	}
	return array(
		'dim'       => $dim,
		'rows'      => $out,
		'truncated' => count( $res ) >= INSIGHTWEB_SI_GA4_ROWS,
	);
}

/**
 * Store a 28-day 404 window, replacing the earlier one.
 *
 * @param string $end  Last day of the window (Y-m-d).
 * @param array  $rows Path => events.
 * @return int|WP_Error Rows written.
 */
function insightweb_si_ga4_store_nf( string $end, array $rows ) {
	global $wpdb;
	$obs = array();
	foreach ( $rows as $path => $n ) {
		$obs[] = array( 0, (string) $path, md5( 'nf|' . $path ), 'nf', (float) $n, (string) $path );
	}
	$n = insightweb_si_obs_replace_day( 'ga4', $end, $obs, '28d', array( 'nf' ) );
	if ( ! is_wp_error( $n ) ) {
		$o = insightweb_si_table( 'obs' );
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE src = 'ga4' AND metric = 'nf' AND period = '28d' AND d <> %s", $o, $end ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	return $n;
}

/**
 * Campaign events by session source and page for the 28 days up to $end, without the skipped days: the events a site
 * declares through insightweb_campaign_events (see insightweb_si_campaign_events()).
 *
 * @param object $module Site Kit's analytics-4 module.
 * @param string $end    Last day (Y-m-d).
 * @return array|WP_Error array{rows: array<string, array{0: string, 1: string, 2: string, 3: float}>, days: array, truncated: bool}
 *                        Rows as [metric, path, source, value]; days as path => Ymd => [camp_sent, camp_conf].
 */
function insightweb_si_ga4_fetch_camp( $module, string $end ) {
	$events = insightweb_si_ga4_camp_events();
	$conf   = insightweb_si_campaign_events();
	if ( ! $events || ! $conf ) {
		return array(
			'rows'      => array(),
			'days'      => array(),
			'truncated' => false,
		);
	}
	$res = insightweb_si_ga4_report(
		$module,
		array(
			'startDate'        => ( new DateTimeImmutable( $end, wp_timezone() ) )->modify( '-27 days' )->format( 'Y-m-d' ),
			'endDate'          => $end,
			'dimensions'       => array( 'sessionSource', 'eventName', 'pagePath', 'date' ),
			'metrics'          => array( 'eventCount', 'sessions' ),
			'dimensionFilters' => array(
				'eventName' => array_keys( $events ),
				'pagePath'  => array(
					'filterType' => 'stringFilter',
					'matchType'  => 'BEGINS_WITH',
					'value'      => $conf['path_prefix'],
				),
			),
		)
	);
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$skip = array_map( fn( $d ) => str_replace( '-', '', $d ), insightweb_si_ga4_skip_days() );
	$out  = array();
	$days = array();
	foreach ( $res as $r ) {
		$metric = $events[ (string) ( $r[0][1] ?? '' ) ] ?? '';
		$path   = mb_substr( insightweb_si_landing_path( (string) ( $r[0][2] ?? '' ) ), 0, 255 );
		$src    = mb_substr( strtolower( (string) ( $r[0][0] ?? '' ) ), 0, 100 );
		if ( '' === $metric || '' === $path || '' === $src || in_array( (string) ( $r[0][3] ?? '' ), $skip, true ) ) {
			continue;
		}
		$key = $metric . '|' . $path . '|' . $src;
		if ( ! isset( $out[ $key ] ) ) {
			$out[ $key ] = array( $metric, $path, $src, 0.0 );
		}
		$out[ $key ][3] += (float) ( $r[1][ 'camp_view' === $metric ? 1 : 0 ] ?? 0 ); // Views as sessions, the rest as events.
		// Sent and confirmed per day, all sources (the confirm rate per day; kept in the run's info, not in obs).
		if ( 'camp_view' !== $metric ) {
			$day                           = (string) ( $r[0][3] ?? '' );
			$days[ $path ][ $day ][ $metric ] = ( $days[ $path ][ $day ][ $metric ] ?? 0 ) + (int) ( $r[1][0] ?? 0 );
		}
	}
	return array(
		'rows'      => array_values( $out ),
		'days'      => $days,
		'truncated' => count( $res ) >= INSIGHTWEB_SI_GA4_ROWS,
	);
}

/**
 * Store a 28-day campaign window, replacing the earlier one (the nf rows are left alone).
 *
 * @param string $end  Last day of the window (Y-m-d).
 * @param array  $rows As insightweb_si_ga4_fetch_camp()['rows'].
 * @return int|WP_Error Rows written.
 */
function insightweb_si_ga4_store_camp( string $end, array $rows ) {
	global $wpdb;
	$metrics = array( 'camp_view', 'camp_sent', 'camp_conf' ); // every campaign metric, so rows of an event no longer declared are replaced too.
	$obs     = array();
	foreach ( $rows as $r ) {
		$obs[] = array( 0, $r[1], md5( $r[0] . '|' . $r[1] . '|' . $r[2] ), $r[0], (float) $r[3], $r[2] );
	}
	$n = insightweb_si_obs_replace_day( 'ga4', $end, $obs, '28d', $metrics );
	if ( ! is_wp_error( $n ) ) {
		$o = insightweb_si_table( 'obs' );
		$in = implode( ', ', array_fill( 0, count( $metrics ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- table name and one %s per metric, built above.
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE src = 'ga4' AND metric IN ({$in}) AND period = '28d' AND d <> %s", array_merge( array( $o ), array_values( $metrics ), array( $end ) ) ) );
	}
	return $n;
}

/**
 * A day's new GA4 rows without referral rows, plus the referral rows already stored for that day (a referral report
 * failed, so the day's replace must not delete them).
 *
 * @param string $day  Date (Y-m-d).
 * @param array  $rows New rows, as insightweb_si_ga4_obs_rows().
 */
function insightweb_si_ga4_keep_ref( string $day, array $rows ): array {
	global $wpdb;
	$o    = insightweb_si_table( 'obs' );
	$rows = array_values( array_filter( $rows, fn( $r ) => ! in_array( $r[3], array( 'ref', 'ref_eng', 'ref_key' ), true ) ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT kw_id, page, page_key, metric, value, txt FROM %i WHERE src = 'ga4' AND period = 'day' AND d = %s AND metric IN ('ref', 'ref_eng', 'ref_key')", $o, $day ) ) as $r ) {
		$rows[] = array( (int) $r->kw_id, (string) $r->page, (string) $r->page_key, (string) $r->metric, (float) $r->value, (string) $r->txt );
	}
	return $rows;
}

/**
 * Site path of a GA4 landing page ('/news/x/?utm…' → '/news/x/'), or '' for "(not set)".
 *
 * @param string $lp Landing page as GA4 reports it.
 */
function insightweb_si_landing_path( string $lp ): string {
	if ( '' === $lp || '(' === $lp[0] ) {
		return '';
	}
	return insightweb_si_page_key( 0 === strpos( $lp, '/' ) ? home_url( $lp ) : $lp );
}

/**
 * How many rows each GA4 report gave over the days read, summed: the days, and search, ai, organic and ref. Pure.
 *
 * @param array $days Per day (the run's days): the rows of each report.
 */
function insightweb_si_ga4_report_counts( array $days ): array {
	$out = array(
		'days'    => count( $days ),
		'search'  => 0,
		'ai'      => 0,
		'organic' => 0,
		'ref'     => 0,
	);
	foreach ( $days as $d ) {
		foreach ( array( 'search', 'ai', 'organic', 'ref' ) as $k ) {
			$out[ $k ] += (int) ( $d[ $k ] ?? 0 );
		}
	}
	return $out;
}

/**
 * The daily GA4 run. Never throws; failures go to the run log and the stored data stays.
 *
 * @param array $args days (override), dry (fetch only).
 * @return array Report: days, rows, error.
 */
function insightweb_si_ga4_run( array $args = array() ): array {
	return insightweb_si_run_guard( 'ga4', 'insightweb_si_ga4_run_unguarded', $args );
}

/**
 * The job itself, run under the guard by insightweb_si_ga4_run() (A23).
 */
function insightweb_si_ga4_run_unguarded( array $args = array() ): array {
	if ( function_exists( 'insightweb_conn_blocked' ) && insightweb_conn_blocked( 'ga4' ) && empty( $args['days'] ) ) {
		return array(
			'off'   => true,
			'error' => '',
		); // Disconnected: nothing is read or logged.
	}
	$dry  = ! empty( $args['dry'] );
	$days = $args['days'] ?? array_map( fn( $i ) => ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( "-{$i} days" )->format( 'Y-m-d' ), range( 1, INSIGHTWEB_SI_GA4_DAYS ) );
	if ( ! $dry ) {
		insightweb_si_run_start( 'ga4' );
	}
	$rep = insightweb_si_with_module(
		'analytics-4',
		function ( $module ) use ( $days, $dry ) {
			$rep = array(
				'days'  => array(),
				'rows'  => 0,
				'error' => '',
			);
			foreach ( $days as $day ) {
				$data = insightweb_si_ga4_fetch_day( $module, $day );
				if ( is_wp_error( $data ) ) {
					/* translators: 1: date, 2: error message. */
					$rep['error'] = sprintf( __( 'GA4 could not be read for %1$s: %2$s', 'insightweb' ), $day, $data->get_error_message() );
					break;
				}
				$rows = insightweb_si_ga4_obs_rows( $data );
				if ( ! empty( $data['warnings'] ) && ! $dry ) {
					$rows = insightweb_si_ga4_keep_ref( $day, $rows ); // A referral report failed: the day's earlier referral rows stay.
				}
				$n    = $dry ? count( $rows ) : insightweb_si_obs_replace_day( 'ga4', $day, $rows );
				if ( is_wp_error( $n ) ) {
					$rep['error'] = $n->get_error_message();
					break;
				}
				foreach ( array( 'search', 'ai', 'organic', 'ref', 'social' ) as $key ) {
					if ( count( $data[ $key ] ) >= INSIGHTWEB_SI_GA4_ROWS ) {
						$rep['truncated'][ $day ][] = $key;
					}
				}
				if ( ! empty( $data['warnings'] ) ) {
					$rep['warnings'][ $day ] = $data['warnings'];
				}
				$rep['days'][ $day ] = array(
					'search'  => count( $data['search'] ),
					'ai'      => count( $data['ai'] ),
					'organic' => count( $data['organic'] ),
					'ref'     => count( $data['ref'] ) + count( $data['social'] ),
				);
				$rep['rows']        += $n;
				if ( $dry ) {
					$rep['sample'][ $day ] = array_slice( $rows, 0, 5 );
				}
			}
			if ( '' === $rep['error'] ) {
				// 404s, 28 days to yesterday. A failure is a warning: the earlier window stays.
				$end = ( new DateTimeImmutable( 'yesterday', wp_timezone() ) )->format( 'Y-m-d' );
				$nf  = insightweb_si_ga4_fetch_nf( $module, $end );
				if ( ! is_wp_error( $nf ) && ! $dry ) {
					$w  = insightweb_si_ga4_store_nf( $end, $nf['rows'] );
					$nf = is_wp_error( $w ) ? $w : $nf;
				}
				if ( is_wp_error( $nf ) ) {
					$rep['nf_error'] = $nf->get_error_message();
				} else {
					$rep['nf'] = array(
						'dim'       => $nf['dim'],
						'paths'     => count( $nf['rows'] ),
						'truncated' => $nf['truncated'],
					);
					if ( $dry ) {
						$rep['sample']['nf'] = array_slice( $nf['rows'], 0, 5, true );
					}
				}
				// Campaign events, the same 28 days. A failure is a warning: the earlier window stays.
				// With no campaign events declared nothing is fetched or stored, and earlier rows stay.
				$camp = insightweb_si_campaign_events() ? insightweb_si_ga4_fetch_camp( $module, $end ) : null;
				if ( ! is_wp_error( $camp ) && ! is_null( $camp ) && ! $dry ) {
					$w    = insightweb_si_ga4_store_camp( $end, $camp['rows'] );
					$camp = is_wp_error( $w ) ? $w : $camp;
				}
				if ( null === $camp ) {
					unset( $rep['camp'] );
				} elseif ( is_wp_error( $camp ) ) {
					$rep['camp_error'] = $camp->get_error_message();
				} else {
					$rep['camp'] = array(
						'rows'      => count( $camp['rows'] ),
						'days'      => $camp['days'],
						'truncated' => $camp['truncated'],
					);
					if ( $dry ) {
						$rep['sample']['camp'] = array_slice( $camp['rows'], 0, 5 );
					}
				}
			}
			return $rep;
		}
	);
	if ( is_wp_error( $rep ) ) {
		$rep = array( 'error' => $rep->get_error_message() );
	}
	if ( ! $dry ) {
		if ( ! empty( $rep['error'] ) ) {
			insightweb_si_run_fail( 'ga4', $rep['error'] );
		} else {
			insightweb_si_run_ok(
				'ga4',
				array(
					'rows'      => $rep['rows'],
					'truncated' => $rep['truncated'] ?? array(),
					'warnings'  => $rep['warnings'] ?? array(),
					'up_to'     => $rep['days'] ? max( array_keys( $rep['days'] ) ) : '',
					'nf'        => $rep['nf'] ?? array(),
					'camp'      => $rep['camp'] ?? array(),
					'reports'   => insightweb_si_ga4_report_counts( (array) ( $rep['days'] ?? array() ) ), // rows each report gave, so 0 rows says which report was empty
				)
			);
			if ( ! empty( $rep['warnings'] ) ) {
				/* translators: 1: dates, 2: GA4's error. */
				insightweb_si_run_fail( 'ga4', sprintf( __( 'GA4 referral figures could not be read for %1$s (the earlier figures were kept): %2$s', 'insightweb' ), implode( ', ', array_keys( $rep['warnings'] ) ), (string) reset( $rep['warnings'] )[0] ) );
			}
			if ( ! empty( $rep['nf_error'] ) ) {
				/* translators: %s: GA4's error. */
				insightweb_si_run_fail( 'ga4', sprintf( __( 'GA4 404 figures could not be read (the earlier figures were kept): %s', 'insightweb' ), $rep['nf_error'] ) );
			}
			if ( ! empty( $rep['camp_error'] ) ) {
				/* translators: %s: GA4's error. */
				insightweb_si_run_fail( 'ga4', sprintf( __( 'GA4 campaign figures could not be read (the earlier figures were kept): %s', 'insightweb' ), $rep['camp_error'] ) );
			}
		}
	}
	return $rep;
}
add_action( INSIGHTWEB_SI_GA4_CRON, fn() => get_option( 'insightweb_off' ) ? null : insightweb_si_ga4_run() );
