<?php
/**
 * Source types: the ways an item can enter SourceWeb (step 1 and 2). One list, so Sources can show them together and a
 * plugin can add its own through the `sourceweb_source_types` filter. No WordPress here, so tests/run.php checks it.
 *
 * A type: id, label, method (how it fetches: feed, search, api, page, manual, social, push), runner (a workflow file id,
 * 'site' for the site itself, 'person' for someone adding it, or a plugin slug), screen (the tab where its list is kept),
 * and whether it is on by default.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SOURCEWEB_SOURCE_METHODS = array( 'feed', 'search', 'api', 'page', 'manual', 'social', 'push' );

/** The built-in types, from what the workers and screens do today. */
const SOURCEWEB_SOURCE_TYPES = array(
	array( 'id' => 'feed', 'label' => 'Feeds and hosts', 'method' => 'feed', 'runner' => 'sourcing', 'screen' => 'sources' ),
	array( 'id' => 'keyword-search', 'label' => 'Keyword searches', 'method' => 'search', 'runner' => 'sourcing', 'screen' => 'keywords' ),
	array( 'id' => 'press-search', 'label' => 'Press searches', 'method' => 'search', 'runner' => 'sourcing', 'screen' => 'keywords' ),
	array( 'id' => 'research-api', 'label' => 'Research papers (Europe PMC, Crossref)', 'method' => 'api', 'runner' => 'research', 'screen' => 'sources' ),
	array( 'id' => 'trends-api', 'label' => 'Rising terms (Trends, Wikipedia, GDELT)', 'method' => 'api', 'runner' => 'search-insights', 'screen' => 'keywords' ),
	array( 'id' => 'site-page', 'label' => 'Pages fetched from a site', 'method' => 'page', 'runner' => 'site', 'screen' => 'sources' ),
	array( 'id' => 'manual-link', 'label' => 'Add by link', 'method' => 'manual', 'runner' => 'person', 'screen' => 'review' ),
	array( 'id' => 'candidate-push', 'label' => 'Pushed by another plugin', 'method' => 'push', 'runner' => 'site', 'screen' => 'keywords' ),
);

/**
 * One type, tidied, or null when it cannot be one.
 *
 * @param array $t id, label, method, runner, screen.
 * @return array{id:string,label:string,method:string,runner:string,screen:string}|null
 */
function sourceweb_source_type_clean( array $t ): ?array {
	$id     = strtolower( preg_replace( '/[^a-z0-9_-]/i', '', (string) ( $t['id'] ?? '' ) ) );
	$method = (string) ( $t['method'] ?? '' );
	if ( '' === $id || ! in_array( $method, SOURCEWEB_SOURCE_METHODS, true ) ) {
		return null;
	}
	return array(
		'id'     => $id,
		'label'  => '' !== trim( (string) ( $t['label'] ?? '' ) ) ? trim( (string) $t['label'] ) : $id,
		'method' => $method,
		'runner' => strtolower( preg_replace( '/[^a-z0-9_.-]/i', '', (string) ( $t['runner'] ?? '' ) ) ),
		'screen' => strtolower( preg_replace( '/[^a-z0-9_-]/i', '', (string) ( $t['screen'] ?? '' ) ) ),
	);
}

/**
 * A list of types, tidied: bad ones dropped, a later one with the same id replaces an earlier one.
 *
 * @param array $types Raw types.
 * @return array<string, array> id => type.
 */
function sourceweb_source_types_clean( array $types ): array {
	$out = array();
	foreach ( $types as $t ) {
		$c = is_array( $t ) ? sourceweb_source_type_clean( $t ) : null;
		if ( $c ) {
			$out[ $c['id'] ] = $c;
		}
	}
	return $out;
}

/**
 * Item types: what a source's items are and where they land. The site keeps its own list (Sources → Types); these are
 * the starting list. A type lands in a content type by its role on this site (post-type-roles.php) or by name.
 * `log` is the tab its changes were logged under before 24 Oct 2026 (feeds, library, opportunities).
 */
const SOURCEWEB_ITEM_KINDS = array(
	array( 'id' => 'news', 'label' => 'News', 'role' => 'news', 'log' => 'feeds' ),
	array( 'id' => 'legal', 'label' => 'Legal', 'role' => 'library', 'log' => 'library' ),
	array( 'id' => 'research', 'label' => 'Research', 'post_type' => 'post', 'log' => 'feeds' ),
	array( 'id' => 'opportunity', 'label' => 'Opportunity', 'role' => 'opportunity', 'log' => 'opportunities' ),
	array( 'id' => 'listing', 'label' => 'Listing', 'role' => 'listing', 'log' => 'feeds' ),
);

/**
 * One item type, tidied, or null when it cannot be one (no id, or neither a role nor a content type).
 *
 * @param array $k id, label, role or post_type, log.
 * @return array{id:string,label:string,role:string,post_type:string,log:string}|null
 */
function sourceweb_item_kind_clean( array $k ): ?array {
	$key  = static fn( $v ) => strtolower( (string) preg_replace( '/[^a-z0-9_-]/i', '', (string) $v ) );
	$id   = $key( $k['id'] ?? '' );
	$role = $key( $k['role'] ?? '' );
	$type = substr( $key( $k['post_type'] ?? '' ), 0, 20 );
	if ( '' === $id || ( '' === $role && '' === $type ) ) {
		return null;
	}
	$label = trim( (string) ( $k['label'] ?? '' ) );
	$log   = $key( $k['log'] ?? '' );
	return array(
		'id'        => $id,
		'label'     => '' !== $label ? $label : $id,
		'role'      => '' !== $type ? '' : $role,
		'post_type' => $type,
		'log'       => '' !== $log ? $log : 'feeds',
	);
}

/**
 * A list of item types, tidied: bad ones dropped, a later one with the same id replaces an earlier one.
 *
 * @param array $kinds Raw types.
 * @return array<string, array> id => type.
 */
function sourceweb_item_kinds_clean( array $kinds ): array {
	$out = array();
	foreach ( $kinds as $k ) {
		$c = is_array( $k ) ? sourceweb_item_kind_clean( $k ) : null;
		if ( $c ) {
			$out[ $c['id'] ] = $c;
		}
	}
	return $out;
}

/**
 * One coverage watch, tidied, or null without a name: what the workers look for in the news and on the web, how
 * often, and the item type the finds become. The site names it (press, mentions of a product, a campaign, anything).
 *
 * @param array $w id, name, enabled, every_days (1 to 60, default 7), queries (list or text, one per line), type.
 * @return array{id:string,name:string,enabled:bool,every_days:int,queries:string[],type:string}|null
 */
function sourceweb_coverage_clean( array $w ): ?array {
	$name = trim( (string) ( $w['name'] ?? '' ) );
	$id   = strtolower( (string) preg_replace( '/[^a-z0-9_-]/i', '', (string) ( $w['id'] ?? '' ) ) );
	if ( '' === $name && '' === $id ) {
		return null;
	}
	if ( '' === $id ) {
		$id = trim( strtolower( (string) preg_replace( '/[^a-z0-9]+/i', '-', $name ) ), '-' );
		$id = '' !== $id ? $id : 'coverage-' . substr( md5( $name ), 0, 6 );
	}
	$q    = $w['queries'] ?? array();
	$q    = is_array( $q ) ? $q : preg_split( '/\R/', (string) $q );
	$q    = array_values( array_unique( array_filter( array_map( static fn( $s ) => trim( (string) $s ), (array) $q ), 'strlen' ) ) );
	$days = (int) ( $w['every_days'] ?? 7 );
	return array(
		'id'         => $id,
		'name'       => '' !== $name ? $name : $id,
		'enabled'    => ! empty( $w['enabled'] ),
		'every_days' => $days >= 1 && $days <= 60 ? $days : 7,
		'queries'    => $q,
		'type'       => strtolower( (string) preg_replace( '/[^a-z0-9_-]/i', '', (string) ( $w['type'] ?? '' ) ) ),
	);
}
