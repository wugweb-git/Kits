<?php
/**
 * Pure helpers for the screen fixes of the observations pass (owner's review, Dec 2026). Each function takes plain
 * values and returns plain values: no WordPress calls except the translation and escaping-free text, so
 * tests/observations-test.php can load this file on its own. Screens and tables call them; they do not query.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the Rising list says about a term's keyword. A linked term's page and suggested action belong to its keyword
 * record (rising.php copies them at the sighting), so they are named after that keyword. A term with no linked keyword
 * has no keyword figures: its page is the title match (if any) and its action is the rule for new terms.
 *
 * @param array  $row      Rising row: kw_id, page, action.
 * @param string $kw_label Label of the linked keyword record, '' when there is none.
 * @return array{linked: bool, keyword: string, page: string, action: string, page_note: string, action_note: string}
 */
function insightweb_si_rising_keyword_view( array $row, string $kw_label ): array {
	// The keyword exists when the row says so (kw_found, from the query); a label alone does not say it, since a keyword
	// can have an empty label and still exist (audit nit 7).
	$exists = array_key_exists( 'kw_found', $row ) ? (bool) $row['kw_found'] : '' !== $kw_label;
	$linked = (int) ( $row['kw_id'] ?? 0 ) > 0 && $exists;
	$page   = (string) ( $row['page'] ?? '' );
	$action = (string) ( $row['action'] ?? '' );
	if ( $linked ) {
		/* translators: %s: keyword. */
		$page_note = sprintf( __( 'Page of keyword "%s"', 'insightweb' ), $kw_label );
		/* translators: %s: keyword. */
		$action_note = sprintf( __( 'Suggested for keyword "%s"', 'insightweb' ), $kw_label );
		return array(
			'linked'      => true,
			'keyword'     => $kw_label,
			'page'        => $page,
			'action'      => $action,
			'page_note'   => $page_note,
			'action_note' => $action_note,
		);
	}
	if ( (int) ( $row['kw_id'] ?? 0 ) > 0 ) {
		// The link points at a keyword that no longer exists: the page and action copied from it are not shown (observations, item 2).
		return array(
			'linked'      => false,
			'keyword'     => '',
			'page'        => '',
			'action'      => '',
			'page_note'   => __( 'Linked keyword no longer exists: no page shown', 'insightweb' ),
			'action_note' => __( 'Linked keyword no longer exists: no suggested action', 'insightweb' ),
		);
	}
	return array(
		'linked'      => false,
		'keyword'     => '',
		'page'        => $page,
		'action'      => $action,
		'page_note'   => '' === $page ? __( 'No keyword linked, and no page title has the term', 'insightweb' ) : __( 'Page whose title has the term; no keyword linked', 'insightweb' ),
		'action_note' => __( 'No keyword linked: the rule for new terms', 'insightweb' ),
	);
}

/**
 * Owner pages that Google shows for a keyword (impressions over the window), past the grace period: the owners that
 * "rank" for the Conflicts rule (observations, item 2). An owner with no impressions is "no owner ranks yet", not a
 * conflict.
 *
 * @param array    $cands  Candidate rows of one keyword: path, impr.
 * @param string[] $owners Owner paths.
 * @param string[] $young  Owner paths still in their grace period.
 * @return string[]
 */
function insightweb_si_ranking_owners( array $cands, array $owners, array $young ): array {
	$out = array();
	foreach ( $cands as $c ) {
		$path = (string) ( $c['path'] ?? '' );
		if ( (int) ( $c['impr'] ?? 0 ) > 0 && in_array( $path, $owners, true ) && ! in_array( $path, $young, true ) ) {
			$out[] = $path;
		}
	}
	return array_values( array_unique( $out ) );
}

/**
 * A roles value with the Tracked bit set or cleared; every other bit stays as it is (observations, item 3: stop tracking
 * clears only this bit, and track again sets it back, so nothing is lost).
 *
 * @param int  $roles   Current roles.
 * @param bool $tracked True to track, false to stop tracking.
 * @param int  $bit     The Tracked bit.
 */
function insightweb_si_roles_with_tracked( int $roles, bool $tracked, int $bit ): int {
	return $tracked ? ( $roles | $bit ) : ( $roles & ~$bit );
}

/**
 * The owner's reason for a "decided, no action" decision, cleaned: tags and extra spaces out, 3 to 160 characters.
 * Returns '' when the reason is too short or too long, so nothing is stored (observations, item 4).
 *
 * @param string $raw Reason as typed.
 */
function insightweb_si_decision_reason( string $raw ): string {
	$r = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $raw ) ) ?? '' );
	$n = mb_strlen( $r );
	return $n >= 3 && $n <= 160 ? $r : '';
}

/**
 * Adds a figure to a page row under its join key (owner observation 14). Analytics rows whose addresses join to the same
 * page add up; the later one no longer overwrites the earlier. An empty key adds nothing.
 *
 * @param array  $out   Page rows by join key (changed).
 * @param string $key   The page's join key (insightweb_si_page_join_key()).
 * @param string $field The field, such as organic, ai or ref.
 * @param int    $value The figure to add.
 */
function insightweb_si_page_sum( array &$out, string $key, string $field, int $value ): void {
	if ( '' === $key ) {
		return;
	}
	$out[ $key ][ $field ] = (int) ( $out[ $key ][ $field ] ?? 0 ) + $value;
}

/**
 * The first path section of a page: "/guide/" for "/guide/x/?a=1", "/" for the home page. Groups the pages of a list by
 * where they sit on the site (observations, items 6 and 8). The query and fragment are dropped; case is kept.
 *
 * @param string $path Page path or address.
 */
function insightweb_si_path_section( string $path ): string {
	$p     = strtok( strtok( $path, '?' ), '#' );
	$parts = array_values( array_filter( explode( '/', trim( (string) $p, '/' ) ), 'strlen' ) );
	return $parts ? '/' . $parts[0] . '/' : '/';
}

/**
 * Whether a source's last run failed with nothing good stored after the failure (a run-log entry, run-log.php).
 *
 * @param array $r One source's run-log entry: ok (time of the last good run), error (time, message).
 */
function insightweb_si_failed_since_good( array $r ): bool {
	return ! empty( $r['error'] ) && (int) ( $r['error']['time'] ?? 0 ) >= (int) ( $r['ok'] ?? 0 );
}

/**
 * Why a keyword has no Bing figure (observations, item 7c): 'off' (Bing is not connected), 'refused' (Bing refused the
 * last request), 'failed' (the last Bing keyword run failed) or 'none' (Bing has no figure for this keyword). The Keywords
 * list shows the reason in place of a bare dash.
 *
 * @param bool   $on      Whether Bing Webmaster is connected.
 * @param bool   $refused Whether Bing refused the last request (HTTP 429 or 403).
 * @param string $problem The last Bing keyword run's problem, '' when it did not fail.
 */
function insightweb_si_bing_blank( bool $on, bool $refused, string $problem ): string {
	if ( ! $on ) {
		return 'off';
	}
	if ( $refused ) {
		return 'refused';
	}
	return '' !== $problem ? 'failed' : 'none';
}

/**
 * The key a page is joined on across Analytics (GA4) and Search Console (observations, item 7d): query and fragment
 * dropped, percent-encoding decoded, lower case, a leading slash, and the site's trailing slash rule ('add' adds it to
 * a page path without a file extension, 'strip' removes it, '' leaves the path as it is). Both sources use it, so the
 * same page is one row.
 *
 * @param string $page  Page path or address as stored.
 * @param string $slash The site's rule: 'add', 'strip' or ''.
 */
function insightweb_si_page_join_key( string $page, string $slash ): string {
	$parts = explode( '?', (string) strtok( $page, '#' ), 2 );
	$p     = strtolower( rawurldecode( $parts[0] ) );
	if ( '' === $p ) {
		return '';
	}
	if ( '/' !== $p[0] ) {
		$p = '/' . $p;
	}
	if ( 'add' === $slash && '/' !== substr( $p, -1 ) && ! preg_match( '/\.[a-z0-9]{2,5}$/', $p ) ) {
		$p .= '/';
	} elseif ( 'strip' === $slash && strlen( $p ) > 1 && '/' === substr( $p, -1 ) ) {
		$p = rtrim( $p, '/' );
	}
	// The rule '' is the plain-permalink one (no trailing slash rule): there the ?p= or ?page_id= is part of the key, as in
	// the stored page key (insightweb_si_page_key()).
	$keep = '' === $slash && isset( $parts[1] ) ? insightweb_si_query_keep( strtolower( $parts[1] ) ) : '';
	return '' === $keep ? $p : $p . '?' . $keep;
}

/**
 * Where a page's address ends up after its redirects (owner observation 14). Follows $map (join key => join key of the
 * target) for at most $max hops and stops at a loop. A page with no redirect comes back unchanged.
 *
 * @param string                $key The page's join key.
 * @param array<string, string> $map Join key => join key of its redirect target.
 * @param int                   $max Most hops to follow.
 */
function insightweb_si_follow_redirects( string $key, array $map, int $max = 5 ): string {
	$seen = array();
	$cur  = $key;
	for ( $i = 0; $i < $max; $i++ ) {
		if ( ! isset( $map[ $cur ] ) || isset( $seen[ $cur ] ) ) {
			break;
		}
		$seen[ $cur ] = true;
		$cur          = (string) $map[ $cur ];
	}
	return $cur;
}
