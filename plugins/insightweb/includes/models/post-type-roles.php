<?php
/**
 * Which content type plays which role. InsightWeb runs on any site, so it never names a site's post types: it asks for a role
 * (news, library, campaign, opportunity, listing, press) and the site (or its site layer) says which type that is, through
 * the filter insightweb_post_type_roles. A role nobody filled is '' and every code path that reads it treats it as "not
 * applicable" (no match, no query, no notice). The listing type is DirectoryWeb's own: it comes from directoryweb_post_type()
 * when DirectoryWeb is loaded.
 *
 * @package InsightWeb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The role map: role => post type slug, empty slugs dropped. Filter insightweb_post_type_roles (default: empty array).
 *
 * @return array<string,string>
 */
function insightweb_post_type_roles(): array {
	$map = function_exists( 'apply_filters' ) ? apply_filters( 'insightweb_post_type_roles', array() ) : array();
	$out = array();
	foreach ( is_array( $map ) ? $map : array() as $role => $slug ) {
		if ( is_string( $role ) && '' !== $role && is_string( $slug ) && '' !== $slug ) {
			$out[ $role ] = $slug;
		}
	}
	return $out;
}

/**
 * The post type that plays a role, or '' when this site has none.
 *
 * @param string $role news, library, campaign, opportunity, listing or press.
 */
function insightweb_type( string $role ): string {
	if ( 'listing' === $role && function_exists( 'directoryweb_post_type' ) ) {
		$own = directoryweb_post_type();
		if ( is_string( $own ) && '' !== $own ) {
			return $own;
		}
	}
	return insightweb_post_type_roles()[ $role ] ?? '';
}

/**
 * Whether a post type is the one that plays a role. False when the role has no type (so '' never matches '').
 *
 * @param mixed  $post_type A post type slug.
 * @param string $role      Role name.
 */
function insightweb_is_type( $post_type, string $role ): bool {
	$slug = insightweb_type( $role );
	return '' !== $slug && is_string( $post_type ) && $slug === $post_type;
}

/**
 * The post types that play the roles: non-empty, no repeats, in the order of the roles.
 *
 * @param string[] $roles Role names.
 * @return string[]
 */
function insightweb_types( array $roles ): array {
	$out = array();
	foreach ( $roles as $role ) {
		$slug = insightweb_type( (string) $role );
		if ( '' !== $slug ) {
			$out[] = $slug;
		}
	}
	return array_values( array_unique( $out ) );
}

/**
 * The post types the Rank Math focus-keyphrase sync runs over: post and page, unless the site says otherwise through the
 * filter insightweb_seo_item_types (an array of post type slugs; an empty or non-array answer is ignored).
 *
 * @return string[]
 */
function insightweb_item_types(): array {
	$types = apply_filters( 'insightweb_seo_item_types', array( 'post', 'page' ) );
	$types = is_array( $types ) ? array_values( array_filter( array_map( 'strval', $types ), 'strlen' ) ) : array();
	return $types ? $types : array( 'post', 'page' );
}

/**
 * The same, with extra plain types (WordPress's own post, page) added after them.
 *
 * @param string[] $roles Role names.
 * @param string[] $plain Types every site has.
 * @return string[]
 */
function insightweb_types_with( array $roles, array $plain ): array {
	return array_values( array_unique( array_merge( insightweb_types( $roles ), $plain ) ) );
}

/**
 * Whether a post type plays any of the roles.
 *
 * @param mixed    $post_type A post type slug.
 * @param string[] $roles     Role names.
 */
function insightweb_is_any_type( $post_type, array $roles ): bool {
	return is_string( $post_type ) && '' !== $post_type && in_array( $post_type, insightweb_types( $roles ), true );
}

/**
 * Whether the queried page is a single item of a type that plays one of the roles (never true for a role without a type;
 * WordPress's is_singular() with an empty list would match every page).
 *
 * @param string[] $roles Role names.
 * @param string[] $plain Plain post types to include (for example post).
 */
function insightweb_is_singular( array $roles, array $plain = array() ): bool {
	$types = insightweb_types_with( $roles, $plain );
	return $types && is_singular( $types );
}

/**
 * A SQL condition on a post type column: column IN ('a','b'), or 1=0 when the list is empty. Values are escaped.
 *
 * @param string   $column Column, e.g. p.post_type (code, never user input).
 * @param string[] $types  Post type slugs.
 */
function insightweb_sql_in_types( string $column, array $types ): string {
	$types = array_values( array_filter( array_map( 'strval', $types ), 'strlen' ) );
	if ( ! $types ) {
		return '1=0';
	}
	$quoted = array();
	foreach ( $types as $t ) {
		$quoted[] = "'" . ( function_exists( 'esc_sql' ) ? esc_sql( $t ) : addslashes( $t ) ) . "'";
	}
	return $column . ' IN (' . implode( ',', $quoted ) . ')';
}

/**
 * A quoted, comma-separated list of post types for an SQL IN ( ... ) (escaped; "''" when empty so the query stays valid).
 *
 * @param string[] $types Post type slugs.
 */
function insightweb_sql_list( array $types ): string {
	$types = array_values( array_filter( array_map( 'strval', $types ), 'strlen' ) );
	if ( ! $types ) {
		return "''";
	}
	$quoted = array();
	foreach ( $types as $t ) {
		$quoted[] = "'" . ( function_exists( 'esc_sql' ) ? esc_sql( $t ) : addslashes( $t ) ) . "'";
	}
	return implode( ',', $quoted );
}

/**
 * A site path ('/news/') from a URL on this site, or '' for another host, the home page or a plain-permalink address.
 *
 * @param string $url Absolute URL.
 */
function insightweb_url_site_path( string $url ): string {
	$parts = wp_parse_url( $url );
	$home  = wp_parse_url( home_url( '/' ) );
	if ( ! is_array( $parts ) || ! is_array( $home ) || ( isset( $parts['host'] ) && isset( $home['host'] ) && strtolower( (string) $parts['host'] ) !== strtolower( (string) $home['host'] ) ) ) {
		return '';
	}
	if ( ! empty( $parts['query'] ) ) {
		return ''; // plain permalinks: no address of its own.
	}
	$path = (string) ( $parts['path'] ?? '' );
	$base = (string) ( $home['path'] ?? '/' );
	if ( '/' !== $base && 0 === strpos( $path, $base ) ) {
		$path = '/' . substr( $path, strlen( $base ) );
	}
	return '' === $path || '/' === $path ? '' : $path;
}

/**
 * The site's hub addresses, from the site itself: the blog page, and the archive of every public content type that has one.
 * Neutral default for the crawl and PageSpeed samples; a site names its own through their filters.
 *
 * @return string[] Site paths with a leading slash.
 */
function insightweb_site_hub_paths(): array {
	$out  = array();
	$blog = (int) get_option( 'page_for_posts' );
	if ( $blog && function_exists( 'get_permalink' ) ) {
		$out[] = insightweb_url_site_path( (string) get_permalink( $blog ) );
	}
	if ( function_exists( 'get_post_types' ) && function_exists( 'get_post_type_archive_link' ) ) {
		foreach ( (array) get_post_types( array( 'public' => true, '_builtin' => false ), 'names' ) as $type ) {
			$link = get_post_type_archive_link( (string) $type );
			if ( $link ) {
				$out[] = insightweb_url_site_path( (string) $link );
			}
		}
	}
	return array_values( array_unique( array_filter( $out, 'strlen' ) ) );
}

/**
 * The archive path of the content type that plays a role ('/news/'), or '' when the role has no type or the type has no archive.
 *
 * @param string $role Role name.
 */
function insightweb_role_archive_path( string $role ): string {
	$type = insightweb_type( $role );
	if ( '' === $type || ! function_exists( 'get_post_type_archive_link' ) ) {
		return '';
	}
	$link = get_post_type_archive_link( $type );
	return $link ? insightweb_url_site_path( (string) $link ) : '';
}

/**
 * The address prefixes of the News items and archive, which share topic phrases by nature. Filter insightweb_si_news_paths
 * (default: the archive of the news type, if the site has one).
 *
 * @return string[]
 */
function insightweb_si_news_paths(): array {
	$path = insightweb_role_archive_path( 'news' );
	$out  = apply_filters( 'insightweb_si_news_paths', '' !== $path ? array( $path ) : array() );
	return is_array( $out ) ? array_values( array_filter( array_map( 'strval', $out ), 'strlen' ) ) : array();
}

/**
 * Whether a path starts with one of the prefixes. An empty list never matches.
 *
 * @param string   $path     Site path.
 * @param string[] $prefixes Prefixes such as /news/.
 */
function insightweb_path_in( string $path, array $prefixes ): bool {
	foreach ( $prefixes as $prefix ) {
		if ( '' !== (string) $prefix && 0 === strpos( $path, (string) $prefix ) ) {
			return true;
		}
	}
	return false;
}
