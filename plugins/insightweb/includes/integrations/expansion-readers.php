<?php
/**
 * Section 9.30 expansion normalizers & bounded non-autoloaded storage readers.
 *
 * Covers the 11 approved expansion capabilities without modifying existing provider readers
 * or fabricating live credentials/endpoints:
 * - IW-02 GA4 ecommerce / revenue breakdown (currency-isolated)
 * - IW-03 PSI Lighthouse audit history (90-day retention)
 * - IW-04 AdSense clicks / page / ad-unit / fill-rate breakdown
 * - IW-13 Ahrefs backlinks / referring domains / keywords
 * - IW-14 Semrush keyword positions / competitors / backlinks
 * - IW-22 Pinterest top-pin & campaign/ad-group/ad breakdown
 * - IW-23 OpenAI Ads conversion write-log & read-back reconciliation
 * - IW-32/33/34 Google Ads, Microsoft Ads & Supermetrics campaign/ad-group/ad entities
 * - IW-35 SE Ranking keyword-level ranks & backlinks
 * - IW-36 Hotjar privacy-safe server-side aggregate import
 * - IW-37 Amplitude aggregate export (sessions, retention, funnels, cohorts)
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_OPT_GA4_ECOM           = 'insightweb_ga4_ecom';
const INSIGHTWEB_OPT_PSI_HISTORY        = 'insightweb_psi_history';
const INSIGHTWEB_OPT_ADSENSE_BREAKDOWN  = 'insightweb_adsense_breakdown';
const INSIGHTWEB_OPT_AHREFS_BACKLINKS   = 'insightweb_ahrefs_backlinks';
const INSIGHTWEB_OPT_SEMRUSH_EXPANDED   = 'insightweb_semrush_expanded';
const INSIGHTWEB_OPT_PINTEREST_BD       = 'insightweb_pinterest_breakdown';
const INSIGHTWEB_OPT_OPENAI_CONV_LOG    = 'insightweb_openai_conv_log';
const INSIGHTWEB_OPT_ADS_ENTITIES       = 'insightweb_ads_entities';
const INSIGHTWEB_OPT_SERANKING_KW       = 'insightweb_seranking_keywords';
const INSIGHTWEB_OPT_HOTJAR_AGG         = 'insightweb_hotjar_aggregate';
const INSIGHTWEB_OPT_AMPLITUDE_EXPORT   = 'insightweb_amplitude_export';
const INSIGHTWEB_OPT_AI_OBS             = 'insightweb_ai_obs';

/**
 * IW-02: Normalize GA4 ecommerce/revenue rows while keeping currencies strictly separate. Pure.
 *
 * @param array  $rows     Raw rows with date/page/item/revenue/purchases/currency.
 * @param string $currency Default ISO-4217 currency code.
 * @return array<int,array{day:string,page:string,purchases:int,revenue:float,currency:string}>
 */
function insightweb_ga4_shape_ecommerce( array $rows, string $currency = 'USD' ): array {
	$def_cur = strtoupper( preg_replace( '/[^A-Za-z]/', '', $currency ) ?: 'USD' );
	$out     = array();
	foreach ( $rows as $r ) {
		if ( ! is_array( $r ) ) {
			continue;
		}
		$day = (string) ( $r['day'] ?? $r['date'] ?? '' );
		if ( 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) ) {
			continue;
		}
		$cur   = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) ( $r['currency'] ?? $def_cur ) ) ?: $def_cur );
		$out[] = array(
			'day'       => $day,
			'page'      => trim( (string) ( $r['page'] ?? $r['landingPage'] ?? '' ) ),
			'purchases' => max( 0, (int) ( $r['purchases'] ?? $r['ecommercePurchases'] ?? 0 ) ),
			'revenue'   => round( max( 0.0, (float) ( $r['revenue'] ?? $r['purchaseRevenue'] ?? 0.0 ) ), 2 ),
			'currency'  => $cur,
		);
		if ( count( $out ) >= 500 ) {
			break;
		}
	}
	return $out;
}

/**
 * IW-02: Persist GA4 ecommerce rows and currency-isolated totals (non-autoloaded).
 */
function insightweb_ga4_store_ecommerce( array $rows, string $currency = 'USD' ): array {
	$clean  = insightweb_ga4_shape_ecommerce( $rows, $currency );
	$totals = array();
	foreach ( $clean as $r ) {
		$c            = $r['currency'];
		$totals[ $c ] = round( (float) ( $totals[ $c ] ?? 0.0 ) + $r['revenue'], 2 );
	}
	$payload = array(
		'rows'               => $clean,
		'totals_by_currency' => $totals,
		'updated_at'         => gmdate( 'c' ),
	);
	update_option( INSIGHTWEB_OPT_GA4_ECOM, $payload, false );
	return $payload;
}

/**
 * IW-03: Append a Lighthouse audit snapshot into bounded 90-day history. Pure.
 *
 * @param array  $history   Existing list of snapshots.
 * @param string $path      Site path.
 * @param string $strategy  mobile|desktop.
 * @param string $day       Y-m-d date.
 * @param array  $metrics   score, lcp, cls, tbt, etc.
 * @param int    $keep_days Retention window (default 90).
 * @return array<int,array{path:string,strategy:string,day:string,metrics:array}>
 */
function insightweb_psi_append_audit_history( array $history, string $path, string $strategy, string $day, array $metrics, int $keep_days = 90 ): array {
	if ( 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) ) {
		return $history;
	}
	$strat  = 'desktop' === strtolower( $strategy ) ? 'desktop' : 'mobile';
	$cutoff = gmdate( 'Y-m-d', strtotime( $day . ' -' . max( 1, $keep_days ) . ' days' ) );
	$kept   = array();
	foreach ( $history as $h ) {
		if ( ! is_array( $h ) || (string) ( $h['day'] ?? '' ) < $cutoff ) {
			continue;
		}
		if ( (string) ( $h['path'] ?? '' ) === $path && (string) ( $h['strategy'] ?? '' ) === $strat && (string) ( $h['day'] ?? '' ) === $day ) {
			continue; // Replace same day/path/strategy entry.
		}
		$kept[] = $h;
	}
	$kept[] = array(
		'path'     => $path,
		'strategy' => $strat,
		'day'      => $day,
		'metrics'  => $metrics,
	);
	usort( $kept, static fn( array $a, array $b ): int => strcmp( (string) $b['day'], (string) $a['day'] ) );
	return array_slice( $kept, 0, 500 );
}

/**
 * IW-03: Persist one Lighthouse audit snapshot (non-autoloaded).
 */
function insightweb_psi_record_audit( string $path, string $strategy, string $day, array $metrics ): array {
	$existing = get_option( INSIGHTWEB_OPT_PSI_HISTORY, array() );
	$updated  = insightweb_psi_append_audit_history( is_array( $existing ) ? $existing : array(), $path, $strategy, $day, $metrics, 90 );
	update_option( INSIGHTWEB_OPT_PSI_HISTORY, $updated, false );
	return $updated;
}

/**
 * IW-04: Normalize AdSense clicks, ad requests, fill rate, and revenue breakdown. Pure.
 */
function insightweb_adsense_shape_breakdown( array $rows ): array {
	$out = array();
	foreach ( $rows as $r ) {
		if ( ! is_array( $r ) ) {
			continue;
		}
		$requests = max( 0, (int) ( $r['ad_requests'] ?? $r['requests'] ?? 0 ) );
		$matched  = max( 0, (int) ( $r['matched_requests'] ?? $r['impressions'] ?? 0 ) );
		$fill     = isset( $r['fill_rate'] ) && is_numeric( $r['fill_rate'] )
			? round( (float) $r['fill_rate'], 4 )
			: ( $requests > 0 ? round( $matched / $requests, 4 ) : null );
		$out[]    = array(
			'day'         => (string) ( $r['day'] ?? $r['date'] ?? '' ),
			'page'        => trim( (string) ( $r['page'] ?? $r['url'] ?? '' ) ),
			'ad_unit'     => trim( (string) ( $r['ad_unit'] ?? $r['unit'] ?? '' ) ),
			'clicks'      => max( 0, (int) ( $r['clicks'] ?? 0 ) ),
			'ad_requests' => $requests,
			'fill_rate'   => $fill,
			'revenue'     => round( max( 0.0, (float) ( $r['revenue'] ?? $r['earnings'] ?? 0.0 ) ), 4 ),
			'currency'    => strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) ( $r['currency'] ?? 'USD' ) ) ?: 'USD' ),
		);
		if ( count( $out ) >= 500 ) {
			break;
		}
	}
	return $out;
}

/** IW-04: Store AdSense breakdown rows (non-autoloaded). */
function insightweb_adsense_store_breakdown( array $rows ): int {
	$clean = insightweb_adsense_shape_breakdown( $rows );
	update_option( INSIGHTWEB_OPT_ADSENSE_BREAKDOWN, $clean, false );
	return count( $clean );
}

/**
 * IW-13: Normalize Ahrefs backlink / referring-domain / keyword rows. Pure.
 */
function insightweb_ahrefs_shape_backlinks( array $rows ): array {
	$out = array();
	foreach ( $rows as $r ) {
		if ( ! is_array( $r ) ) {
			continue;
		}
		$src = trim( (string) ( $r['url_from'] ?? $r['referring_url'] ?? $r['source'] ?? '' ) );
		if ( '' === $src ) {
			continue;
		}
		$dr_raw = $r['domain_rating_source'] ?? $r['domain_rating'] ?? null;
		$out[]  = array(
			'url_from' => $src,
			'url_to'   => trim( (string) ( $r['url_to'] ?? $r['target'] ?? '' ) ),
			'anchor'   => trim( (string) ( $r['anchor'] ?? '' ) ),
			'dr'       => null !== $dr_raw && is_numeric( $dr_raw ) ? round( (float) $dr_raw, 1 ) : null,
			'nofollow' => ! empty( $r['is_nofollow'] ) || ! empty( $r['nofollow'] ),
		);
		if ( count( $out ) >= 500 ) {
			break;
		}
	}
	return $out;
}

/** IW-13: Store Ahrefs backlink rows (non-autoloaded) and persist new/lost diff against prior snapshot. */
function insightweb_ahrefs_store_backlinks( array $rows ): int {
	$prev  = get_option( INSIGHTWEB_OPT_AHREFS_BACKLINKS, array() );
	$prev  = is_array( $prev ) ? $prev : array();
	$clean = insightweb_ahrefs_shape_backlinks( $rows );
	$diff  = insightweb_backlinks_diff( $prev, $clean );
	update_option( INSIGHTWEB_OPT_AHREFS_BACKLINKS, $clean, false );
	update_option( INSIGHTWEB_OPT_AHREFS_BACKLINKS . '_diff', $diff, false );
	return count( $clean );
}

/**
 * IW-14: Normalize Semrush expanded rows (keywords, competitors, or backlinks). Pure.
 */
function insightweb_semrush_shape_expanded( array $rows, string $kind = 'keywords' ): array {
	$allowed = array( 'keywords', 'competitors', 'backlinks' );
	$kind    = in_array( $kind, $allowed, true ) ? $kind : 'keywords';
	$out     = array();
	foreach ( $rows as $r ) {
		if ( ! is_array( $r ) ) {
			continue;
		}
		$entity = trim( (string) ( $r['keyword'] ?? $r['domain'] ?? $r['url_from'] ?? $r['entity'] ?? '' ) );
		if ( '' === $entity ) {
			continue;
		}
		$out[] = array(
			'kind'     => $kind,
			'entity'   => $entity,
			'position' => isset( $r['position'] ) && is_numeric( $r['position'] ) ? (int) $r['position'] : null,
			'volume'   => isset( $r['volume'] ) && is_numeric( $r['volume'] ) ? (int) $r['volume'] : null,
			'url'      => trim( (string) ( $r['url'] ?? '' ) ),
			'country'  => strtolower( preg_replace( '/[^A-Za-z]/', '', (string) ( $r['country'] ?? 'us' ) ) ?: 'us' ),
			'device'   => 'mobile' === strtolower( (string) ( $r['device'] ?? '' ) ) ? 'mobile' : 'desktop',
		);
		if ( count( $out ) >= 500 ) {
			break;
		}
	}
	return $out;
}

/** IW-14: Store Semrush expanded rows by kind (non-autoloaded). */
function insightweb_semrush_store_expanded( array $rows, string $kind = 'keywords' ): int {
	$existing          = get_option( INSIGHTWEB_OPT_SEMRUSH_EXPANDED, array() );
	$existing          = is_array( $existing ) ? $existing : array();
	$clean             = insightweb_semrush_shape_expanded( $rows, $kind );
	$existing[ $kind ] = $clean;
	update_option( INSIGHTWEB_OPT_SEMRUSH_EXPANDED, $existing, false );
	return count( $clean );
}

/**
 * IW-22: Normalize Pinterest top-pin or campaign/ad-group/ad breakdown rows. Pure.
 */
function insightweb_pinterest_shape_breakdown( array $rows, string $level = 'campaign' ): array {
	$allowed = array( 'top_pin', 'campaign', 'ad_group', 'ad' );
	$level   = in_array( $level, $allowed, true ) ? $level : 'campaign';
	$out     = array();
	foreach ( $rows as $r ) {
		if ( ! is_array( $r ) ) {
			continue;
		}
		$id = trim( (string) ( $r['id'] ?? $r['pin_id'] ?? $r['campaign_id'] ?? '' ) );
		if ( '' === $id ) {
			continue;
		}
		$out[] = array(
			'level'       => $level,
			'id'          => $id,
			'name'        => trim( (string) ( $r['name'] ?? $r['title'] ?? $id ) ),
			'impressions' => max( 0, (int) ( $r['impressions'] ?? 0 ) ),
			'clicks'      => max( 0, (int) ( $r['clicks'] ?? $r['pin_clicks'] ?? 0 ) ),
			'saves'       => max( 0, (int) ( $r['saves'] ?? 0 ) ),
			'spend'       => round( max( 0.0, (float) ( $r['spend'] ?? 0.0 ) ), 2 ),
			'currency'    => strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) ( $r['currency'] ?? 'USD' ) ) ?: 'USD' ),
		);
		if ( count( $out ) >= 500 ) {
			break;
		}
	}
	return $out;
}

/** IW-22: Store Pinterest breakdown rows by level (non-autoloaded). */
function insightweb_pinterest_store_breakdown( array $rows, string $level = 'campaign' ): int {
	$existing           = get_option( INSIGHTWEB_OPT_PINTEREST_BD, array() );
	$existing           = is_array( $existing ) ? $existing : array();
	$clean              = insightweb_pinterest_shape_breakdown( $rows, $level );
	$existing[ $level ] = $clean;
	update_option( INSIGHTWEB_OPT_PINTEREST_BD, $existing, false );
	return count( $clean );
}

/**
 * IW-23: Normalize an OpenAI Ads conversion event for the write log. Pure.
 */
function insightweb_openai_ads_shape_conversion( array $event ): ?array {
	$event_id = trim( (string) ( $event['event_id'] ?? '' ) );
	$name     = trim( (string) ( $event['event_name'] ?? '' ) );
	if ( '' === $event_id || '' === $name ) {
		return null;
	}
	return array(
		'event_id'   => $event_id,
		'event_name' => $name,
		'value'      => isset( $event['value'] ) && is_numeric( $event['value'] ) ? round( (float) $event['value'], 2 ) : null,
		'currency'   => strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) ( $event['currency'] ?? 'USD' ) ) ?: 'USD' ),
		'sent_at'    => (string) ( $event['sent_at'] ?? gmdate( 'c' ) ),
		'status'     => (string) ( $event['status'] ?? 'logged' ),
	);
}

/**
 * IW-23: Reconcile sent conversion events against reported read-back IDs. Pure.
 *
 * @param array $sent     Logged conversion events.
 * @param array $reported Event IDs (or rows containing event_id) returned on read-back.
 * @return array{sent:int,matched:int,missing:string[]}
 */
function insightweb_openai_ads_reconcile_conversions( array $sent, array $reported ): array {
	$seen = array();
	foreach ( $reported as $item ) {
		$id = is_array( $item ) ? (string) ( $item['event_id'] ?? '' ) : (string) $item;
		if ( '' !== trim( $id ) ) {
			$seen[ trim( $id ) ] = true;
		}
	}
	$matched = 0;
	$missing = array();
	foreach ( $sent as $e ) {
		if ( ! is_array( $e ) ) {
			continue;
		}
		$id = (string) ( $e['event_id'] ?? '' );
		if ( isset( $seen[ $id ] ) ) {
			++$matched;
		} elseif ( '' !== $id ) {
			$missing[] = $id;
		}
	}
	return array(
		'sent'    => count( $sent ),
		'matched' => $matched,
		'missing' => $missing,
	);
}

/**
 * IW-32/33/34: Normalize paid Ads entity rows (campaign / ad_group / ad) across Google Ads,
 * Microsoft Ads, and Supermetrics without conflating providers or currencies. Pure.
 */
function insightweb_ads_shape_entity_rows( array $rows, string $provider, string $level = 'campaign' ): array {
	$prov    = strtolower( preg_replace( '/[^a-z0-9_-]/', '', $provider ) );
	$allowed = array( 'campaign', 'ad_group', 'ad' );
	$level   = in_array( $level, $allowed, true ) ? $level : 'campaign';
	$out     = array();
	foreach ( $rows as $r ) {
		if ( ! is_array( $r ) ) {
			continue;
		}
		$id = trim( (string) ( $r['entity_id'] ?? $r['id'] ?? '' ) );
		if ( '' === $id ) {
			continue;
		}
		$out[] = array(
			'provider'    => $prov,
			'level'       => $level,
			'entity_id'   => $id,
			'name'        => trim( (string) ( $r['name'] ?? $id ) ),
			'day'         => (string) ( $r['day'] ?? $r['date'] ?? '' ),
			'spend'       => round( max( 0.0, (float) ( $r['spend'] ?? 0.0 ) ), 2 ),
			'impressions' => max( 0, (int) ( $r['impressions'] ?? 0 ) ),
			'clicks'      => max( 0, (int) ( $r['clicks'] ?? 0 ) ),
			'conversions' => round( max( 0.0, (float) ( $r['conversions'] ?? 0.0 ) ), 2 ),
			'currency'    => strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) ( $r['currency'] ?? 'USD' ) ) ?: 'USD' ),
		);
		if ( count( $out ) >= 1000 ) {
			break;
		}
	}
	return $out;
}

/** IW-32/33/34: Store normalized Ads entity rows by provider & level (non-autoloaded). */
function insightweb_ads_store_entity_rows( array $rows, string $provider, string $level = 'campaign' ): int {
	$existing                         = get_option( INSIGHTWEB_OPT_ADS_ENTITIES, array() );
	$existing                         = is_array( $existing ) ? $existing : array();
	$clean                            = insightweb_ads_shape_entity_rows( $rows, $provider, $level );
	$existing[ $provider . ':' . $level ] = $clean;
	update_option( INSIGHTWEB_OPT_ADS_ENTITIES, $existing, false );
	return count( $clean );
}

/**
 * IW-35: Normalize SE Ranking keyword-level ranks & backlink entries. Pure.
 */
function insightweb_seranking_shape_keywords( array $rows ): array {
	$out = array();
	foreach ( $rows as $r ) {
		if ( ! is_array( $r ) ) {
			continue;
		}
		$kw = trim( (string) ( $r['keyword'] ?? $r['name'] ?? '' ) );
		if ( '' === $kw ) {
			continue;
		}
		$out[] = array(
			'keyword'  => $kw,
			'position' => isset( $r['position'] ) && is_numeric( $r['position'] ) ? (int) $r['position'] : null,
			'volume'   => isset( $r['volume'] ) && is_numeric( $r['volume'] ) ? (int) $r['volume'] : null,
			'url'      => trim( (string) ( $r['url'] ?? $r['link'] ?? '' ) ),
			'day'      => (string) ( $r['day'] ?? $r['date'] ?? '' ),
		);
		if ( count( $out ) >= 500 ) {
			break;
		}
	}
	return $out;
}

/** IW-35: Store SE Ranking keyword rows (non-autoloaded). */
function insightweb_seranking_store_keywords( array $rows ): int {
	$clean = insightweb_seranking_shape_keywords( $rows );
	update_option( INSIGHTWEB_OPT_SERANKING_KW, $clean, false );
	return count( $clean );
}

/**
 * IW-36: Normalize privacy-safe Hotjar server-side aggregate rows (never stores session IDs/recordings). Pure.
 */
function insightweb_hotjar_shape_aggregate( array $rows ): array {
	$out = array();
	foreach ( $rows as $r ) {
		if ( ! is_array( $r ) ) {
			continue;
		}
		$metric = trim( (string) ( $r['metric'] ?? $r['event'] ?? '' ) );
		if ( '' === $metric ) {
			continue;
		}
		$out[] = array(
			'day'    => (string) ( $r['day'] ?? $r['date'] ?? '' ),
			'page'   => trim( (string) ( $r['page'] ?? $r['url'] ?? '' ) ),
			'metric' => $metric,
			'count'  => max( 0, (int) ( $r['count'] ?? 0 ) ),
		);
		if ( count( $out ) >= 500 ) {
			break;
		}
	}
	return $out;
}

/** IW-36: Store Hotjar aggregate rows (non-autoloaded). */
function insightweb_hotjar_store_aggregate( array $rows ): int {
	$clean = insightweb_hotjar_shape_aggregate( $rows );
	update_option( INSIGHTWEB_OPT_HOTJAR_AGG, $clean, false );
	return count( $clean );
}

/**
 * IW-37: Normalize Amplitude aggregate export summary (sessions, retention, funnels, cohorts). Pure.
 */
function insightweb_amplitude_shape_export( array $payload ): array {
	return array(
		'sessions'   => array_values( array_slice( (array) ( $payload['sessions'] ?? array() ), 0, 180 ) ),
		'retention'  => array_values( array_slice( (array) ( $payload['retention'] ?? array() ), 0, 90 ) ),
		'funnels'    => array_values( array_slice( (array) ( $payload['funnels'] ?? array() ), 0, 50 ) ),
		'cohorts'    => array_values( array_slice( (array) ( $payload['cohorts'] ?? array() ), 0, 50 ) ),
		'updated_at' => gmdate( 'c' ),
	);
}

/** IW-37: Store Amplitude aggregate export summary (non-autoloaded). */
function insightweb_amplitude_store_export( array $payload ): array {
	$clean = insightweb_amplitude_shape_export( $payload );
	update_option( INSIGHTWEB_OPT_AMPLITUDE_EXPORT, $clean, false );
	return $clean;
}

/**
 * Backlink intelligence: compute new vs lost links between two snapshots keyed by url_from|url_to. Pure.
 *
 * @param array $previous Prior backlink rows (url_from, url_to, anchor, dr).
 * @param array $current  Current backlink rows (url_from, url_to, anchor, dr).
 * @return array{new:array,lost:array,retained:int}
 */
function insightweb_backlinks_diff( array $previous, array $current ): array {
	$idx = static function ( array $rows ): array {
		$map = array();
		foreach ( $rows as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$k = trim( (string) ( $r['url_from'] ?? '' ) ) . '|' . trim( (string) ( $r['url_to'] ?? '' ) );
			if ( '|' !== $k ) {
				$map[ $k ] = $r;
			}
		}
		return $map;
	};
	$prev = $idx( $previous );
	$curr = $idx( $current );
	return array(
		'new'      => array_values( array_diff_key( $curr, $prev ) ),
		'lost'     => array_values( array_diff_key( $prev, $curr ) ),
		'retained' => count( array_intersect_key( $prev, $curr ) ),
	);
}

/**
 * AI observability: record per-model request, failure, token, latency and cost rollups (non-autoloaded).
 *
 * @param string $model      Model identifier (e.g. openai/gpt-6.2-sol).
 * @param int    $tokens     Total tokens consumed.
 * @param int    $latency_ms Request duration in milliseconds.
 * @param bool   $ok         Whether the call succeeded.
 * @param float|null $cost_usd   Actual cost in USD when returned; null = unknown (distinct from 0.0).
 * @return array<string,mixed> Updated model rollup.
 */
function insightweb_ai_obs_record( string $model, int $tokens, int $latency_ms, bool $ok, ?float $cost_usd = null ): array {
	$key = trim( $model );
	if ( '' === $key ) {
		$key = 'unknown';
	}
	$all = get_option( INSIGHTWEB_OPT_AI_OBS, array() );
	if ( ! is_array( $all ) ) {
		$all = array();
	}
	$cur = is_array( $all[ $key ] ?? null )
		? $all[ $key ]
		: array( 'requests' => 0, 'failures' => 0, 'tokens' => 0, 'total_latency_ms' => 0, 'avg_latency_ms' => 0, 'cost_usd' => 0.0, 'cost_known_requests' => 0, 'updated_at' => '' );

	++$cur['requests'];
	if ( ! $ok ) {
		++$cur['failures'];
	}
	$cur['tokens']           += max( 0, $tokens );
	$cur['total_latency_ms'] += max( 0, $latency_ms );
	$cur['avg_latency_ms']    = (int) round( $cur['total_latency_ms'] / max( 1, $cur['requests'] ) );
	if ( null !== $cost_usd ) {
		$cur['cost_usd'] = round( (float) $cur['cost_usd'] + max( 0.0, $cost_usd ), 6 );
		$cur['cost_known_requests'] = (int) ( $cur['cost_known_requests'] ?? 0 ) + 1;
	}
	$cur['updated_at']        = gmdate( 'c' );
	$all[ $key ]              = $cur;
	if ( count( $all ) > 50 ) {
		$all = array_slice( $all, -50, null, true );
	}
	update_option( INSIGHTWEB_OPT_AI_OBS, $all, false );
	return $cur;
}

/**
 * IW-13: Callable live Ahrefs backlinks fetcher (dry_run & credential gated).
 * Endpoint: https://api.ahrefs.com/v3/site-explorer/all-backlinks
 *
 * @param string $target  Host or URL to inspect.
 * @param bool   $dry_run When true, skips HTTP and DB writes.
 * @return array{ok:bool,skipped:bool,reason?:string,stored?:int,endpoint?:string}
 */
function insightweb_ahrefs_fetch_backlinks( string $target, bool $dry_run = false ): array {
	$key = function_exists( 'insightweb_si_key' ) ? (string) insightweb_si_key( 'INSIGHTWEB_AHREFS_KEY' ) : '';
	if ( '' === $key ) {
		return array( 'ok' => false, 'skipped' => true, 'reason' => 'missing_key' );
	}
	$url = add_query_arg(
		array(
			'target' => $target,
			'limit'  => 100,
			'select' => 'url_from,url_to,anchor,domain_rating_source,is_nofollow',
		),
		'https://api.ahrefs.com/v3/site-explorer/all-backlinks'
	);
	if ( $dry_run ) {
		return array( 'ok' => true, 'skipped' => true, 'reason' => 'dry_run', 'endpoint' => $url );
	}
	$res = wp_remote_get(
		$url,
		array(
			'timeout' => 30,
			'headers' => array(
				'Authorization' => 'Bearer ' . $key,
				'Accept'        => 'application/json',
			),
		)
	);
	if ( is_wp_error( $res ) ) {
		return array( 'ok' => false, 'skipped' => false, 'reason' => $res->get_error_message() );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	if ( 200 !== $code ) {
		return array( 'ok' => false, 'skipped' => false, 'reason' => 'http_' . $code );
	}
	$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	$rows = is_array( $json['backlinks'] ?? null ) ? $json['backlinks'] : array();
	return array(
		'ok'      => true,
		'skipped' => false,
		'stored'  => insightweb_ahrefs_store_backlinks( $rows ),
	);
}

/**
 * IW-35: Callable live SE Ranking keyword positions fetcher (dry_run & credential gated).
 *
 * @param string $site_id SE Ranking site ID.
 * @param bool   $dry_run When true, skips HTTP and DB writes.
 * @return array{ok:bool,skipped:bool,reason?:string,stored?:int,endpoint?:string}
 */
function insightweb_seranking_fetch_keywords( string $site_id, bool $dry_run = false ): array {
	$key = function_exists( 'insightweb_si_key' ) ? (string) insightweb_si_key( 'INSIGHTWEB_SERANKING_KEY' ) : '';
	if ( '' === $key || '' === trim( $site_id ) ) {
		return array( 'ok' => false, 'skipped' => true, 'reason' => 'missing_key_or_site_id' );
	}
	$url = 'https://api4.seranking.com/sites/' . rawurlencode( $site_id ) . '/keywords';
	if ( $dry_run ) {
		return array( 'ok' => true, 'skipped' => true, 'reason' => 'dry_run', 'endpoint' => $url );
	}
	$res = wp_remote_get(
		$url,
		array(
			'timeout' => 30,
			'headers' => array(
				'Authorization' => 'Token ' . $key,
				'Accept'        => 'application/json',
			),
		)
	);
	if ( is_wp_error( $res ) ) {
		return array( 'ok' => false, 'skipped' => false, 'reason' => $res->get_error_message() );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	if ( 200 !== $code ) {
		return array( 'ok' => false, 'skipped' => false, 'reason' => 'http_' . $code );
	}
	$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	$rows = is_array( $json ) ? $json : array();
	return array(
		'ok'      => true,
		'skipped' => false,
		'stored'  => insightweb_seranking_store_keywords( $rows ),
	);
}
