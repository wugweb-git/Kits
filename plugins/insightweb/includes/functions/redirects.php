<?php
/**
 * Redirected pages for Pages (owner observation 14, 11 Dec 2026). A Search Console address with no Analytics row of its own
 * follows its redirect to the page its visitors land on, so its Analytics come from there. The rules are the site's own
 * (insightweb_si_redirect_map() in core/sources.php: Rank Math's exact redirections and old post slugs, cached for 12 hours),
 * joined to the Pages join key; a filter (insightweb_si_redirect_rules) can add rules. With no rule, WordPress's current
 * address for the post at the path is used. Each address is resolved once per request.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The site's redirect rules as join key => join key of the target.
 *
 * @return array<string, string>
 */
function insightweb_si_redirect_join_map(): array {
	$slash = insightweb_si_slash_mode();
	$out   = array();
	foreach ( insightweb_si_redirect_map() as $from => $to ) {
		$out[ insightweb_si_page_join_key( (string) $from, $slash ) ] = insightweb_si_page_join_key( (string) $to, $slash );
	}
	return (array) apply_filters( 'insightweb_si_redirect_rules', $out );
}

/**
 * Each rule's source as join key => 'rank-math' | 'old-slug' | 'other' (a rule the filter added has no source of its own).
 *
 * @return array<string, string>
 */
function insightweb_si_redirect_source_join_map(): array {
	$slash = insightweb_si_slash_mode();
	$out   = array();
	foreach ( insightweb_si_redirect_sources() as $from => $by ) {
		$out[ insightweb_si_page_join_key( (string) $from, $slash ) ] = (string) $by;
	}
	return $out;
}

/**
 * Where a Search Console page's visitors land, and how that was found (owner observation 14). The address is followed
 * through its rules; the "by" is the source of the first rule that moves it: 'rank-math', 'old-slug' or 'other' (a filter
 * rule). With no rule, WordPress's current address for the post at this path gives 'permalink'. An address that stays where
 * it is has no source (''). Returns the join key and the source. Memoised per request.
 *
 * @param string $path Site path of the page.
 * @return array{key: string, by: string}
 */
function insightweb_si_resolve( string $path ): array {
	static $memo = array();
	$slash = insightweb_si_slash_mode();
	$key   = insightweb_si_page_join_key( $path, $slash );
	if ( isset( $memo[ $key ] ) ) {
		return $memo[ $key ];
	}
	$final = insightweb_si_follow_redirects( $key, insightweb_si_redirect_join_map() );
	$by    = '';
	if ( $final !== $key ) {
		$sources = insightweb_si_redirect_source_join_map();
		$by      = $sources[ $key ] ?? 'other';
	} elseif ( function_exists( 'url_to_postid' ) ) {
		$id   = (int) url_to_postid( home_url( $key ) );
		$link = $id > 0 ? get_permalink( $id ) : '';
		$p    = is_string( $link ) && '' !== $link ? insightweb_si_page_key( $link ) : '';
		if ( '' !== $p && insightweb_si_page_join_key( $p, $slash ) !== $key ) {
			$final = insightweb_si_page_join_key( $p, $slash );
			$by    = 'permalink';
		}
	}
	$memo[ $key ] = array( 'key' => $final, 'by' => $by );
	return $memo[ $key ];
}

/**
 * Where a Search Console page's visitors land: the join key (insightweb_si_resolve() without its source).
 *
 * @param string $path Site path of the page.
 */
function insightweb_si_resolve_final( string $path ): string {
	return insightweb_si_resolve( $path )['key'];
}
