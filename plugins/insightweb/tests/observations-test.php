<?php
/**
 * Tests (no WordPress, no network) for the observations pass of the owner's review (Dec 2026). Each group is one fix:
 *
 * 1. Rising: a linked term's page and action are named after its keyword; a term with no keyword has no keyword figures.
 *
 * Loaded by tests/run.php (the runner's stubs and iw_check()).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	return; // Loaded by run.php only.
}

require_once dirname( __DIR__ ) . '/includes/functions/observations.php';

/* ---------- 1. Rising: a linked term's figures belong to its keyword ---------- */

$linked = insightweb_si_rising_keyword_view( array( 'kw_id' => 7, 'page' => '/guide/x/', 'action' => 'guide-update' ), 'stray dogs' );
iw_check( true === $linked['linked'] && 'stray dogs' === $linked['keyword'] && '/guide/x/' === $linked['page'], 'rising: a term linked to a keyword shows that keyword\'s page' );
iw_check( false !== strpos( $linked['page_note'], 'stray dogs' ) && false !== strpos( $linked['action_note'], 'stray dogs' ), 'rising: the page and the action of a linked term are labelled with the keyword\'s name' );

$free = insightweb_si_rising_keyword_view( array( 'kw_id' => 0, 'page' => '', 'action' => 'gap-page' ), '' );
iw_check( false === $free['linked'] && '' === $free['keyword'], 'rising: a term with no linked keyword has no keyword' );
iw_check( false !== strpos( $free['page_note'], 'No keyword linked' ) && false !== strpos( $free['action_note'], 'No keyword linked' ), 'rising: a term with no keyword says so in place of the keyword figures' );

$gone = insightweb_si_rising_keyword_view( array( 'kw_id' => 9, 'page' => '/x/', 'action' => '' ), '' );
iw_check( false === $gone['linked'], 'rising: a link to a keyword that no longer exists counts as no keyword' );

// A term whose keyword link no longer resolves (the keyword is gone) must not show the keyword's page or action.
$dangling = insightweb_si_rising_keyword_view( array( 'kw_id' => 9, 'page' => '/x/', 'action' => 'guide-update' ), '' );
iw_check( '' === $dangling['page'] && '' === $dangling['action'], 'rising: a link to a keyword that no longer exists shows no page and no action (nothing inherited)' );
iw_check( false !== strpos( $dangling['page_note'], 'no longer exists' ) && false !== strpos( $dangling['action_note'], 'no longer exists' ), 'rising: a dangling link says the keyword is gone, not that the term is a title match' );

$title = insightweb_si_rising_keyword_view( array( 'kw_id' => 0, 'page' => '/news/title-match/', 'action' => 'news-explainer' ), '' );
iw_check( '/news/title-match/' === $title['page'] && false !== strpos( $title['page_note'], 'title' ), 'rising: a page found by its title is kept, and called a title match rather than a keyword page' );

/* ---------- 2. Conflicts: no owner ranking yet is not a conflict; a young owner is not judged ---------- */

require_once dirname( __DIR__ ) . '/includes/functions/owner-age.php';
if ( ! function_exists( 'insightweb_si_final_path' ) ) {
	function insightweb_si_final_path( string $path ): string { // Redirect map: identity for these checks.
		return $path;
	}
}
$GLOBALS['iw_filters'] = array(); // no grace filter in these checks: the default applies
$shown_other          = array( '/other/', 1000 );
iw_check( 28 === insightweb_si_owner_grace_days(), 'conflicts: the grace period defaults to 28 days, the window the daily calculation reads' );
$GLOBALS['iw_filters']['insightweb_si_owner_grace_days'] = 5;
iw_check( 5 === insightweb_si_owner_grace_days(), 'conflicts: the grace period is set by the filter' );
$GLOBALS['iw_filters']['insightweb_si_owner_grace_days'] = -3;
iw_check( 0 === insightweb_si_owner_grace_days(), 'conflicts: a negative grace period is no grace' );
$GLOBALS['iw_filters']['insightweb_si_owner_grace_days'] = 9000;
iw_check( 365 === insightweb_si_owner_grace_days(), 'conflicts: the grace period is capped at a year' );
unset( $GLOBALS['iw_filters']['insightweb_si_owner_grace_days'] );

$none_ranks = insightweb_si_decide( null, 0, null, null, array( '/owner/' ), true, $shown_other, array( 'ranking' => array() ) );
iw_check( false === $none_ranks['conflict'] && 'conflict' !== $none_ranks['status'], 'conflicts: no owner ranks yet (owner has no impressions) is not a conflict, even when another page shows' );

$owner_ranks = insightweb_si_decide( null, 40, 12.0, null, array( '/owner/' ), true, $shown_other, array( 'ranking' => array( '/owner/' ) ) );
iw_check( true === $owner_ranks['conflict'] && 'conflict' === $owner_ranks['status'], 'conflicts: an owner that ranks, beaten by another page with enough impressions, is a conflict' );

$young_owner = insightweb_si_decide( null, 40, 12.0, null, array( '/new/' ), true, $shown_other, array( 'young' => array( '/new/' ), 'ranking' => array(), 'main' => array( '/new/' ) ) );
iw_check( false === $young_owner['conflict'], 'conflicts: a page still in its grace period, ranking poorly, is not reported' );

$two_old = insightweb_si_decide( null, 0, null, null, array( '/a/', '/b/' ), true, $shown_other, array( 'main' => array( '/a/', '/b/' ), 'ranking' => array() ) );
iw_check( false === $two_old['conflict'] && 'owners-unranked' === $two_old['status'], 'conflicts: two owner pages past the grace period and no owner ranking is "no owner ranks yet", not a conflict' );
$two_rank = insightweb_si_decide( null, 40, 12.0, null, array( '/a/', '/b/' ), true, $shown_other, array( 'main' => array( '/a/', '/b/' ), 'ranking' => array( '/a/' ) ) );
iw_check( true === $two_rank['conflict'] && 'conflict' === $two_rank['status'], 'conflicts: two owner pages and one of them ranks is "a different owner ranks": a conflict' );

$one_young_of_two = insightweb_si_decide( null, 0, null, null, array( '/a/', '/new/' ), true, $shown_other, array( 'main' => array( '/a/', '/new/' ), 'young' => array( '/new/' ), 'ranking' => array() ) );
iw_check( false === $one_young_of_two['conflict'], 'conflicts: a young owner does not make two owners; the old one alone does not rank' );

$dry = insightweb_si_decide( null, 40, 12.0, null, array( '/owner/' ), true, $shown_other, array() );
iw_check( true === $dry['conflict'], 'conflicts: without ranking data (the dry run) the owner stands in for it, as before' );

// Ranking helper: impressions and the grace period decide who ranks.
$cands = array(
	array( 'path' => '/owner/', 'impr' => 12 ),
	array( 'path' => '/new/', 'impr' => 30 ),
	array( 'path' => '/quiet/', 'impr' => 0 ),
	array( 'path' => '/other/', 'impr' => 900 ),
);
iw_check( array( '/owner/' ) === insightweb_si_ranking_owners( $cands, array( '/owner/', '/new/', '/quiet/' ), array( '/new/' ) ), 'conflicts: only owners with impressions, past the grace period, rank' );

// The age query: an owner post published within the period is young; an older post, a term and an unknown post are not.
$GLOBALS['wpdb'] = new class() {
	public $posts = 'wp_posts';
	public function prepare( $q, ...$a ) {
		return $q;
	}
	public function get_col( $q ) {
		return array( 7 );
	}
};
$links = array(
	(object) array( 'kw_id' => 3, 'obj_type' => 'post', 'obj_id' => 7, 'path' => '/new/', 'role' => 'owner' ),
	(object) array( 'kw_id' => 4, 'obj_type' => 'post', 'obj_id' => 8, 'path' => '/old/', 'role' => 'owner' ),
	(object) array( 'kw_id' => 5, 'obj_type' => 'term', 'obj_id' => 7, 'path' => '/tag/x/', 'role' => 'owner' ),
	(object) array( 'kw_id' => 6, 'obj_type' => 'post', 'obj_id' => 7, 'path' => '/sec/', 'role' => 'secondary' ),
);
$young = insightweb_si_young_owners( $links, 28 );
iw_check( array( 3 => array( '/new/' => true ) ) === $young, 'conflicts: only an owner post published within the period is young' );
iw_check( array() === insightweb_si_young_owners( $links, 0 ), 'conflicts: no grace period means no page is young' );

/* ---------- 3. Untrack: only the Tracked bit changes, so the other roles and the history stay ---------- */

$tbit = defined( 'INSIGHTWEB_SI_ROLE_TRACKED' ) ? INSIGHTWEB_SI_ROLE_TRACKED : 4;
iw_check( 11 === insightweb_si_roles_with_tracked( 15, false, $tbit ), 'untrack: stopping tracking clears only the Tracked bit' );
iw_check( 15 === insightweb_si_roles_with_tracked( 11, true, $tbit ), 'untrack: track again sets the Tracked bit back' );
iw_check( 9 === insightweb_si_roles_with_tracked( 13, false, $tbit ) && 13 === insightweb_si_roles_with_tracked( 9, true, $tbit ), 'untrack: the other role bits survive a stop and a restart' );
iw_check( 9 === insightweb_si_roles_with_tracked( 9, false, $tbit ), 'untrack: a keyword not tracked stays as it is' );

/* ---------- 4. Decided, no action: the reason is cleaned and length-checked ---------- */

if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( $s ) { // Runner stub: tags out.
		return strip_tags( (string) $s );
	}
}
iw_check( 'brand term' === insightweb_si_decision_reason( '  brand   term ' ), 'decision: extra spaces are collapsed and trimmed' );
iw_check( 'covered by guide' === insightweb_si_decision_reason( '<b>covered</b> by guide' ), 'decision: tags are removed from the reason' );
iw_check( '' === insightweb_si_decision_reason( 'ok' ), 'decision: a reason under 3 characters is refused' );
iw_check( '' === insightweb_si_decision_reason( str_repeat( 'a', 161 ) ), 'decision: a reason over 160 characters is refused' );
iw_check( str_repeat( 'a', 160 ) === insightweb_si_decision_reason( str_repeat( 'a', 160 ) ), 'decision: a 160-character reason is kept' );
iw_check( '' === insightweb_si_decision_reason( '<b></b>' ), 'decision: a reason that is only tags is refused' );

/* ---------- 6. Not indexed: pages are grouped by their first path section ---------- */

iw_check( '/guide/' === insightweb_si_path_section( '/guide/x/?a=1' ), 'index status: a page is grouped by its first path section, query dropped' );
iw_check( '/guide/' === insightweb_si_path_section( '/guide' ), 'index status: a path without a trailing slash groups the same way' );
iw_check( '/news/' === insightweb_si_path_section( '/news/2026/a/#top' ), 'index status: the fragment is dropped and only the first section is kept' );
iw_check( '/' === insightweb_si_path_section( '/' ) && '/' === insightweb_si_path_section( '' ), 'index status: the home page is its own section' );

/* ---------- 7a. Clarity (and every source): the failure date and the date of the data kept ---------- */

require_once dirname( __DIR__ ) . '/includes/db/run-log.php';
$GLOBALS['iw_options']['insightweb_runs'] = array(
	'clarity' => array(
		'ok'    => 1764633600,
		'error' => array(
			'time'    => 1764720000,
			'message' => 'Clarity answered 403.',
		),
	),
);
$dates = insightweb_si_run_failure_dates( 'clarity' );
iw_check( false !== strpos( $dates, 'Last failure: ' . gmdate( 'j M Y, H:i', 1764720000 ) ), 'clarity: the failure carries its date and time' );
iw_check( false !== strpos( $dates, 'Last good data: ' . gmdate( 'j M Y, H:i', 1764633600 ) ), 'clarity: the last good data carries its date and time' );
iw_check( false !== strpos( insightweb_si_run_failure_dates( 'never-ran' ), 'Last good data: none yet' ), 'clarity: a source with no good data says none yet' );
unset( $GLOBALS['iw_options']['insightweb_runs'] );

/* ---------- 7b. Trends: one run-level notice, a dash per row, decided from the run log ---------- */

iw_check( true === insightweb_si_failed_since_good( array( 'ok' => 5, 'error' => array( 'time' => 10 ) ) ), 'trends: a failure after the last good run counts as failed' );
iw_check( false === insightweb_si_failed_since_good( array( 'ok' => 10, 'error' => array( 'time' => 5 ) ) ), 'trends: a good run after an old failure is not failed' );
iw_check( false === insightweb_si_failed_since_good( array( 'ok' => 5 ) ) && false === insightweb_si_failed_since_good( array() ), 'trends: no error recorded is not failed' );

/* ---------- 7c. Bing: a blank cell says why ---------- */

iw_check( 'off' === insightweb_si_bing_blank( false, false, '' ), 'bing: with Bing not connected the blank says so' );
iw_check( 'refused' === insightweb_si_bing_blank( true, true, 'x' ), 'bing: a refused request is named before a failure' );
iw_check( 'failed' === insightweb_si_bing_blank( true, false, 'Bing answered 500.' ), 'bing: a failed run is named' );
iw_check( 'none' === insightweb_si_bing_blank( true, false, '' ), 'bing: a connected Bing with no figure for the keyword is no data, not a fault' );

/* ---------- 7d. Pages: Analytics and Search Console keys join on one form ---------- */

iw_check( '/guide/x/' === insightweb_si_page_join_key( '/Guide/X?utm=1', 'add' ), 'pages join: query dropped, case folded, slash added on an add-slash site' );
iw_check( '/guide/x' === insightweb_si_page_join_key( '/guide/x/', 'strip' ), 'pages join: the trailing slash is removed on a strip-slash site' );
iw_check( '/café/' === insightweb_si_page_join_key( '/caf%C3%A9', 'add' ), 'pages join: percent-encoding is decoded before the join' );
iw_check( '/a/logo.png' === insightweb_si_page_join_key( '/a/logo.png', 'add' ), 'pages join: a file path keeps no slash' );
iw_check( '/' === insightweb_si_page_join_key( '/', 'strip' ) && '/guide/x/' === insightweb_si_page_join_key( 'guide/x/', 'add' ), 'pages join: the home page stays a slash, and a path without one gets it' );
iw_check( '/guide/x' === insightweb_si_page_join_key( '/guide/x', '' ), 'pages join: with plain permalinks the path is left as it is' );
