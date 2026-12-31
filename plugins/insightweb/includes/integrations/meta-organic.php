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
	$parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $url ) : parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- fallback for plain-PHP tests.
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

/**
 * Fetch Meta organic post link clicks from Graph API v21.0 (Section 14.5.4 / IW-21).
 * Strictly organic scope (separate from paid Meta Ads ads_read).
 * Dry-run performs zero HTTP requests and zero DB writes.
 *
 * @param bool $dry_run True to skip HTTP and storage.
 * @return array{ok: bool, skipped?: bool, reason?: string, count?: int}
 */
function insightweb_meta_organic_fetch( bool $dry_run = false ): array {
	$token   = function_exists( 'insightweb_key' ) ? (string) insightweb_key( 'INSIGHTWEB_META_PAGE_TOKEN' ) : ( defined( 'INSIGHTWEB_META_PAGE_TOKEN' ) ? (string) INSIGHTWEB_META_PAGE_TOKEN : '' );
	$page_id = function_exists( 'insightweb_key' ) ? (string) insightweb_key( 'INSIGHTWEB_META_PAGE_ID' ) : ( defined( 'INSIGHTWEB_META_PAGE_ID' ) ? (string) INSIGHTWEB_META_PAGE_ID : '' );
	if ( $dry_run ) {
		return array(
			'ok'      => true,
			'skipped' => true,
			'reason'  => 'dry_run',
			'count'   => 0,
		);
	}
	if ( '' === trim( $token ) || '' === trim( $page_id ) ) {
		return array(
			'ok'      => false,
			'skipped' => true,
			'reason'  => 'missing_page_token_or_id',
		);
	}
	if ( ! function_exists( 'wp_remote_get' ) ) {
		return array( 'ok' => false, 'reason' => 'http_unavailable' );
	}
	$url = 'https://graph.facebook.com/v21.0/' . rawurlencode( trim( $page_id ) ) . '/posts?fields=id,permalink_url,attachments{unshimmed_url,url},insights.metric(post_clicks_by_type)&limit=25';
	$res = wp_remote_get(
		$url,
		array(
			'headers' => array( 'Authorization' => 'Bearer ' . trim( $token ) ),
			'timeout' => 15,
		)
	);
	if ( is_wp_error( $res ) ) {
		return array( 'ok' => false, 'reason' => $res->get_error_message() );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	if ( 200 !== $code ) {
		return array( 'ok' => false, 'reason' => 'http_' . $code );
	}
	$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	$host = function_exists( 'home_url' ) ? (string) wp_parse_url( home_url(), PHP_URL_HOST ) : '';
	$rows = array();
	foreach ( (array) ( $body['data'] ?? array() ) as $post ) {
		$link_clicks = null;
		foreach ( (array) ( $post['insights']['data'] ?? array() ) as $metric ) {
			if ( 'post_clicks_by_type' === (string) ( $metric['name'] ?? '' ) ) {
				$vals = (array) ( $metric['values'][0]['value'] ?? array() );
				if ( isset( $vals['link clicks'] ) && is_numeric( $vals['link clicks'] ) ) {
					$link_clicks = (int) $vals['link clicks'];
				}
			}
		}
		$att        = (array) ( $post['attachments']['data'][0] ?? array() );
		$linked_url = (string) ( $post['link'] ?? ( $att['unshimmed_url'] ?? ( $att['url'] ?? ( $post['permalink_url'] ?? '' ) ) ) );
		$norm       = insightweb_meta_organic_normalize_row(
			array(
				'page_id'        => trim( $page_id ),
				'post_id'        => (string) ( $post['id'] ?? '' ),
				'metric'         => 'post_clicks_link',
				'linked_url'     => $linked_url,
				'value'          => $link_clicks,
				'period'         => gmdate( 'Y-m-d' ),
				'source_version' => 'graph_v21',
			),
			$host
		);
		if ( $norm ) {
			$rows[] = $norm;
		}
	}
	insightweb_meta_organic_store( $rows );
	return array( 'ok' => true, 'count' => count( $rows ) );
}

if ( function_exists( 'add_action' ) ) {
	add_action( 'insightweb_meta_organic_daily', 'insightweb_meta_organic_fetch' );
	add_action(
		'init',
		function () {
			if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_event' ) && ! wp_next_scheduled( 'insightweb_meta_organic_daily' ) ) {
				wp_schedule_event( time() + 1500, 'daily', 'insightweb_meta_organic_daily' );
			}
		}
	);
}
