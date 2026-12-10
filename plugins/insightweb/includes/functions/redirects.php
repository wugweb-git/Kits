<?php
/**
 * Redirected pages for Pages (owner observation 14, 11 Dec 2026). A Search Console address with no Analytics row of its own
 * follows its redirect to the page its visitors land on, so its Analytics come from there. The rules are the site's own
 * (insightweb_si_redirect_map() in core/sources.php: Rank Math's exact redirections and old post slugs, cached for 12 hours),
 * joined to the Pages join key; a filter (insightweb_si_redirect_rules) can add rules. With no rule, WordPress's current
 * address for the post at the path is used. Each address is resolved once per request.
 */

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
 * Where a Search Console page's visitors land: the last page of its redirect chain, or else WordPress's current address for
 * the post at this path. Returns the join key. Memoised per request.
 *
 * @param string $path Site path of the page.
 */
function insightweb_si_resolve_final( string $path ): string {
	static $memo = array();
	$slash = insightweb_si_slash_mode();
	$key   = insightweb_si_page_join_key( $path, $slash );
	if ( isset( $memo[ $key ] ) ) {
		return $memo[ $key ];
	}
	$final = insightweb_si_follow_redirects( $key, insightweb_si_redirect_join_map() );
	if ( $final === $key && function_exists( 'url_to_postid' ) ) {
		$id   = (int) url_to_postid( home_url( $key ) );
		$link = $id > 0 ? get_permalink( $id ) : '';
		$p    = is_string( $link ) && '' !== $link ? insightweb_si_path( $link ) : '';
		if ( '' !== $p ) {
			$final = insightweb_si_page_join_key( $p, $slash );
		}
	}
	$memo[ $key ] = $final;
	return $final;
}
