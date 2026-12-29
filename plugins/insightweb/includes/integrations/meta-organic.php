<?php
/**
 * Meta organic Page clicks per linked page (Section 14.5.5).
 * Strictly separate from paid Meta Ads (ads_read). Never fabricates per-page allocations
 * from Page-level aggregates; joins only canonicalized URLs actually present in the response.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_META_ORGANIC_OPT = 'insightweb_meta_organic';

/**
 * Normalize a site URL or Meta link target to a canonical relative path (e.g. '/blog/post/'). Pure.
 * Returns null for external hosts or empty/invalid URLs.
 *
 * @param string $url       Link URL from Meta response.
 * @param string $site_host Site host (e.g. 'wugweb.com').
 */
function insightweb_meta_organic_canonical_path( string $url, string $site_host ): ?string {
	$url = trim( $url );
	if ( '' === $url ) {
		return null;
	}
	$parts = parse_url( $url );
	if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
		return null;
	}
	$host      = strtolower( preg_replace( '/^www\./', '', (string) $parts['host'] ) );
	$site_norm = strtolower( preg_replace( '/^www\./', '', trim( $site_host ) ) );
	if ( '' === $site_norm || $host !== $site_norm ) {
		return null;
	}
	$path = (string) ( $parts['path'] ?? '/' );
	$path = '/' . ltrim( $path, '/' );
	return $path;
}

/**
 * Normalize one Meta organic post/content click insight row. Pure.
 * Distinguishes page-level aggregates from traceable per-post link clicks.
 *
 * @param array<string,mixed> $raw       Raw Graph API insight/post payload.
 * @param string              $site_host Expected site host for canonical URL matching.
 * @return array<string,mixed>|null
 */
function insightweb_meta_organic_normalize_row( array $raw, string $site_host ): ?array {
	$page_id = trim( (string) ( $raw['page_id'] ?? '' ) );
	if ( '' === $page_id ) {
		return null;
	}
	$metric = sanitize_key( (string) ( $raw['metric'] ?? 'post_clicks_link' ) );
	$value  = isset( $raw['value'] ) && is_numeric( $raw['value'] ) ? (int) $raw['value'] : null;
	$url    = (string) ( $raw['linked_url'] ?? '' );
	$canon  = '' !== $url ? insightweb_meta_organic_canonical_path( $url, $site_host ) : null;
	$scope  = null !== $canon ? 'linked_page' : 'page_aggregate';

	return array(
		'page_id'        => $page_id,
		'post_id'        => (string) ( $raw['post_id'] ?? '' ),
		'metric'         => $metric,
		'organic_scope'  => $scope,
		'paid_or_organic'=> 'organic',
		'linked_url'     => $url,
		'page_path'      => $canon,
		'period'         => (string) ( $raw['period'] ?? '' ),
		'value'          => $value,
		'source_version' => (string) ( $raw['source_version'] ?? 'graph_v21' ),
		'fetched_at'     => (int) ( $raw['fetched_at'] ?? time() ),
		'availability'   => null === $value ? 'unavailable' : ( 'linked_page' === $scope ? 'attributed' : 'aggregate_only' ),
	);
}

/**
 * Join normalized organic rows to site pages strictly by canonical page_path. Pure.
 * Aggregate-only rows without a matching site URL are returned separately so they are never fabricated into per-page splits.
 *
 * @param array<int,array<string,mixed>> $rows       Normalized rows.
 * @param array<int,string>              $site_paths Known canonical site paths (e.g. ['/', '/services/']).
 * @return array{by_page:array<string,array{clicks:int,posts:int,metric:string}>,unattributed:array<int,array<string,mixed>>}
 */
function insightweb_meta_organic_join_pages( array $rows, array $site_paths ): array {
	$known        = array_fill_keys( $site_paths, true );
	$by_page      = array();
	$unattributed = array();

	foreach ( $rows as $r ) {
		$path = isset( $r['page_path'] ) ? (string) $r['page_path'] : '';
		if ( 'organic' !== ( $r['paid_or_organic'] ?? '' ) || 'linked_page' !== ( $r['organic_scope'] ?? '' ) || '' === $path || ! isset( $known[ $path ] ) || null === ( $r['value'] ?? null ) ) {
			$unattributed[] = $r;
			continue;
		}
		if ( ! isset( $by_page[ $path ] ) ) {
			$by_page[ $path ] = array(
				'clicks' => 0,
				'posts'  => 0,
				'metric' => (string) ( $r['metric'] ?? 'post_clicks_link' ),
			);
		}
		$by_page[ $path ]['clicks'] += (int) $r['value'];
		++$by_page[ $path ]['posts'];
	}

	return array(
		'by_page'      => $by_page,
		'unattributed' => $unattributed,
	);
}

/**
 * Persist Meta organic click rows (non-autoloaded).
 *
 * @param array<int,array<string,mixed>> $rows Normalized rows.
 */
function insightweb_meta_organic_store( array $rows ): bool {
	return function_exists( 'update_option' )
		? (bool) update_option( INSIGHTWEB_META_ORGANIC_OPT, array( 'rows' => array_values( $rows ), 'updated_at' => time() ), false )
		: false;
}

/**
 * Read stored Meta organic click snapshot.
 *
 * @return array{rows:array<int,array<string,mixed>>,updated_at:int}
 */
function insightweb_meta_organic_get(): array {
	$raw = function_exists( 'get_option' ) ? get_option( INSIGHTWEB_META_ORGANIC_OPT, array() ) : array();
	if ( ! is_array( $raw ) ) {
		return array( 'rows' => array(), 'updated_at' => 0 );
	}
	return array(
		'rows'       => isset( $raw['rows'] ) && is_array( $raw['rows'] ) ? $raw['rows'] : array(),
		'updated_at' => (int) ( $raw['updated_at'] ?? 0 ),
	);
}
