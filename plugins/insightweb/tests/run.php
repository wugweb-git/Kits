<?php
/**
 * InsightWeb tests that need no WordPress, for the Dashboard and Settings:
 *
 * 1. The numbers: an unchanged Save writes nothing (option absent, or holding values in any order, beside RankWeb's
 *    own keys); a changed number is stored; a number back at its default is taken out; Restore defaults; a field not
 *    sent keeps its value.
 * 2. GDELT and the seeds: an unchanged Save writes nothing; a change is written once.
 * 3. The Dashboard shaper: six tiles, a change only against a fully stored window before, click rate and position
 *    worked out from the stored sums, page addresses only for site paths.
 * 4. The health shaper: the import tile and the jobs tile with their tones.
 * 5. The Overview boxes as plain parts: paragraphs, notes, lists with links, tables, notices; no markup or script
 *    goes out, and only http(s) or relative links are kept.
 * 6. Index status: the URL Inspection queue's not-reached line and estimate, and the Search Console totals.
 * 7. Rising: the terms a run dropped and the filter that dropped each.
 * 8. Links import: Search Console's Links exports (top linking sites, top linked pages, latest links) and a list
 *    with DR, validated row by row.
 *
 * Usage: php plugins/insightweb/tests/run.php
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) && 'cli' === PHP_SAPI ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.PHP.DiscouragedPHPFunctions, WordPress.WP.GlobalVariablesOverride, WordPress.DateTime.RestrictedFunctions, Squiz.Commenting.FunctionComment.MissingParamTag, Universal.Files.SeparateFunctionsFromOO -- a command-line test runner with WordPress stubs.
const DAY_IN_SECONDS    = 86400;
const MINUTE_IN_SECONDS = 60;

$GLOBALS['iw_options'] = array();
$GLOBALS['iw_filters'] = array( 'insightweb_numbers_in_rankweb_option' => true ); // the numbers tests below run as with RankWeb active
$GLOBALS['iw_writes']  = 0;

/** Stub: options in memory. */
function get_option( $name, $fallback = false ) {
	return array_key_exists( $name, $GLOBALS['iw_options'] ) ? $GLOBALS['iw_options'][ $name ] : $fallback;
}

/** Stub: counts writes. */
function update_option( $name, $value, $autoload = null ) {
	unset( $autoload );
	++$GLOBALS['iw_writes'];
	$GLOBALS['iw_options'][ $name ] = $value;
	return true;
}

/** JSON for the checks. */
function wp_json_encode_stub( $v ) {
	return json_encode( $v );
}

/** Stubs: hooks are not run here. */
function add_action() {}
/** Stub. */
function add_filter() {}
/** Stub: default passthrough (no filters registered in the test). */
function apply_filters( $hook, $value = null ) {
	return array_key_exists( $hook, $GLOBALS['iw_filters'] ?? array() ) ? $GLOBALS['iw_filters'][ $hook ] : $value;
}
/** Stub. */
function __( $s ) {
	return $s;
}
/** Stub. */
function _n( $one, $many, $n ) {
	return 1 === (int) $n ? $one : $many;
}
/** Stub. */
function number_format_i18n( $n, $d = 0 ) {
	return number_format( (float) $n, $d );
}
/** Stub. */
function wp_date( $f, $t ) {
	return gmdate( $f, (int) $t );
}
/** Stub. */
function home_url( $p = '' ) {
	return 'https://example.invalid' . $p;
}
/** Stub. */
function wp_list_pluck( $items, $key ) {
	return array_map( fn( $x ) => $x[ $key ], $items );
}

require dirname( __DIR__ ) . '/includes/post-type-roles.php';
$GLOBALS['iw_filters']['insightweb_post_type_roles'] = array( 'news' => 'aw_news', 'library' => 'aw_legal', 'campaign' => 'aw_campaign', 'opportunity' => 'aw_opportunity', 'listing' => 'aw_listing' ); // what the site layer feeds
require dirname( __DIR__ ) . '/includes/settings.php';
require dirname( __DIR__ ) . '/includes/insightweb-rest.php';

/** Stubs for the moved Search Insights functions the saves use (same bodies). */
function insightweb_si_gdelt_on(): bool {
	return (bool) get_option( 'aw_si_gdelt_on', 0 );
}
/** Same as rising.php. */
function insightweb_si_gdelt_save( bool $on ): bool {
	if ( insightweb_si_gdelt_on() === $on ) {
		return false;
	}
	update_option( 'aw_si_gdelt_on', $on ? 1 : 0, false );
	return true;
}

$GLOBALS['iw_fail'] = 0;

/** One check. */
function iw_check( bool $ok, string $what ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		$GLOBALS['iw_fail'] = 1;
	}
}

/** The numbers as the screen shows them (text per field). */
function iw_texts(): array {
	$out = array();
	foreach ( insightweb_numbers_group( insightweb_si_settings_saved() )['blocks'] as $b ) {
		foreach ( $b['fields'] as $f ) {
			$out[ $f['const'] ] = $f['text'];
		}
	}
	return $out;
}

// 1. Numbers.
$w = $GLOBALS['iw_writes'];
iw_check( false === insightweb_si_settings_save( iw_texts() ) && $GLOBALS['iw_writes'] === $w && ! array_key_exists( 'aw_seo_settings', $GLOBALS['iw_options'] ), 'unchanged Save with nothing stored writes nothing' );
$GLOBALS['iw_options']['aw_seo_settings'] = array(
	'titles'          => array( 'RANKWEB_OWN_KEY' => 3 ),
	'search-insights' => array(
		'on'           => 1,
		insightweb_stored_name( 'INSIGHTWEB_SI_MOVERS' ) => 30, // A real (non-default) value; only these are stored.
	),
);
$before                                   = serialize( $GLOBALS['iw_options']['aw_seo_settings'] );
$w                                        = $GLOBALS['iw_writes'];
iw_check( false === insightweb_si_settings_save( iw_texts() ) && serialize( $GLOBALS['iw_options']['aw_seo_settings'] ) === $before && $GLOBALS['iw_writes'] === $w, 'unchanged Save with values stored writes nothing (byte for byte)' );
// A value stored though equal to its default (a stale key) is taken out on the next Save, so a later default change is
// followed (docs/pending.md, fixed b3cd3a0d). The Save writes once; the other stored key is kept.
$GLOBALS['iw_options']['aw_seo_settings']['search-insights'][ insightweb_stored_name( 'INSIGHTWEB_SI_HIGH_IMPR' ) ] = 50; // Equal to the default.
$w = $GLOBALS['iw_writes'];
iw_check( true === insightweb_si_settings_save( iw_texts() ) && ! isset( $GLOBALS['iw_options']['aw_seo_settings']['search-insights'][ insightweb_stored_name( 'INSIGHTWEB_SI_HIGH_IMPR' ) ] ) && 30 === $GLOBALS['iw_options']['aw_seo_settings']['search-insights'][ insightweb_stored_name( 'INSIGHTWEB_SI_MOVERS' ) ] && $GLOBALS['iw_writes'] === $w + 1, 'a stored value equal to the default is taken out on the next Save (follows a later default change)' );
iw_check( false === insightweb_si_settings_save( array() ), 'a Save sending nothing writes nothing' );
iw_check( insightweb_si_settings_save( array( 'INSIGHTWEB_SI_QUICK_MIN' => '15' ) ) && 15 === $GLOBALS['iw_options']['aw_seo_settings']['search-insights'][ insightweb_stored_name( 'INSIGHTWEB_SI_QUICK_MIN' ) ] && 30 === $GLOBALS['iw_options']['aw_seo_settings']['search-insights'][ insightweb_stored_name( 'INSIGHTWEB_SI_MOVERS' ) ], 'a changed number is stored; one not sent keeps its value' );
iw_check( insightweb_si_settings_save( array( 'INSIGHTWEB_SI_MOVERS' => '20' ) ) && ! isset( $GLOBALS['iw_options']['aw_seo_settings']['search-insights'][ insightweb_stored_name( 'INSIGHTWEB_SI_MOVERS' ) ] ), 'a number set back to its default is taken out' );
iw_check( 3 === $GLOBALS['iw_options']['aw_seo_settings']['titles']['RANKWEB_OWN_KEY'], "RankWeb's own keys are untouched" );
insightweb_si_settings_save( array(), true );
iw_check( array( 'on' => 1 ) === $GLOBALS['iw_options']['aw_seo_settings']['search-insights'], "Restore defaults keeps only RankWeb's old switch" );
iw_check( '90' === iw_texts()['INSIGHTWEB_SI_KEEP_DAYS'], 'the screen shows the default as text' );

// 1b. Without RankWeb: the numbers go to InsightWeb's own option; RankWeb's option is never written.
$GLOBALS['iw_filters']['insightweb_numbers_in_rankweb_option'] = false;
$GLOBALS['iw_options']['aw_seo_settings'] = array( 'titles' => array( 'RANKWEB_OWN_KEY' => 3 ), 'search-insights' => array( insightweb_stored_name( 'INSIGHTWEB_SI_MOVERS' ) => 30 ) );
$rank_before = serialize( $GLOBALS['iw_options']['aw_seo_settings'] );
iw_check( 30 === insightweb_si_settings_saved()['INSIGHTWEB_SI_MOVERS'], 'no RankWeb: an earlier stored value is still read' );
iw_check( insightweb_si_settings_save( array( 'INSIGHTWEB_SI_QUICK_MIN' => '15' ) ) && 15 === $GLOBALS['iw_options']['insightweb_numbers'][ insightweb_stored_name( 'INSIGHTWEB_SI_QUICK_MIN' ) ] && serialize( $GLOBALS['iw_options']['aw_seo_settings'] ) === $rank_before, 'no RankWeb: a change goes to insightweb_numbers, aw_seo_settings is untouched' );
insightweb_si_settings_save( array(), true );
iw_check( array() === $GLOBALS['iw_options']['insightweb_numbers'] && array() === insightweb_si_settings_saved() && serialize( $GLOBALS['iw_options']['aw_seo_settings'] ) === $rank_before, 'no RankWeb: Restore defaults empties the own option and does not bring the old key back' );
$GLOBALS['iw_filters']['insightweb_numbers_in_rankweb_option'] = true;

// 2. GDELT.
$w = $GLOBALS['iw_writes'];
iw_check( false === insightweb_si_gdelt_save( false ) && $GLOBALS['iw_writes'] === $w, 'GDELT: unchanged Save writes nothing' );
iw_check( insightweb_si_gdelt_save( true ) && false === insightweb_si_gdelt_save( true ), 'GDELT: a change is written once' );

// 3. Dashboard shaper.
$range = array(
	'days'       => 7,
	'stored'     => 7,
	'prevStored' => 7,
	'clicks'     => 110,
	'impr'       => 2000,
	'pos'        => 12.4,
	'prevClicks' => 100,
	'prevImpr'   => 2000,
	'prevPos'    => 13.0,
	'pages'      => 40,
	'queries'    => 300,
	'prevPages'  => 40,
	'prevQuery'  => 250,
	'chart'      => array(
		'2026-11-01' => 10,
		'2026-11-02' => 20,
	),
	'topPages'   => array( array( '/news/x/', 30, 400, 4.2 ), array( 'https://other.invalid/', 1, 2, null ) ),
	'topQueries' => array( array( 'stray dogs', 12, 100, 6.0 ) ),
);
$s     = insightweb_dash_shape(
	$range,
	array(
		'pages'    => 'P',
		'keywords' => 'K',
	)
);
$t     = array_column( $s['tiles'], null, 'key' );
iw_check( array( 'clicks', 'impr', 'ctr', 'pos', 'pages', 'queries' ) === array_keys( $t ), 'six tiles in order' );
iw_check( '+10% on the 7 days before' === $t['clicks']['delta'] && '0% on the 7 days before' === $t['impr']['delta'], 'changes against the 7 days before' );
iw_check( '5.5%' === $t['ctr']['value'], 'click rate from the sums' );
iw_check( '-0.6 on the 7 days before' === $t['pos']['delta'], 'position change as a difference' );
iw_check( 'https://example.invalid/news/x/' === $s['topPages'][0]['url'] && '' === $s['topPages'][1]['url'] && '–' === $s['topPages'][1]['pos'], 'page addresses only for site paths' );
iw_check( 2 === count( $s['chart'] ) && 20 === $s['chart'][1]['value'], 'clicks per day' );
$range['prevStored'] = 3;
$s2                  = insightweb_dash_shape( $range, array() );
iw_check( '' === $s2['tiles'][0]['delta'] && false === $s2['compared'], 'no change against a window not fully stored' );
$range['stored'] = 4;
iw_check( '4 of 7 days stored so far' === insightweb_dash_shape( $range, array() )['tiles'][0]['sub'], 'days stored so far' );

// 4. Health shaper.
$h = insightweb_health_shape(
	array(
		array(
			'name'    => 'GA4',
			'last'    => 0,
			'status'  => 'failed',
			'problem' => true,
			'why'     => 'HTTP 403',
		),
		array(
			'name'    => 'Search Console',
			'last'    => 1762800000,
			'status'  => 'ok',
			'problem' => false,
		),
	),
	array(
		'ok'   => 1762800000,
		'info' => array( 'up_to' => '2026-11-08' ),
	),
	'ok',
	array()
);
iw_check( 'Figures up to 8 Nov 2026' === $h['tiles'][0]['sub'] && '' === $h['tiles'][0]['tone'], 'import tile: date of the figures, no tone when working' );
iw_check( 'error' === $h['tiles'][1]['tone'] && '1 needs attention' === $h['tiles'][1]['value'] && '1 of 2 have run, 1 failing: GA4' === $h['tiles'][1]['sub'], 'jobs tile names the failed source' );
iw_check( 'Failed' === $h['sources'][0]['status'] && 'Never' === $h['sources'][0]['last'], 'sources list in plain words' );
iw_check( 'HTTP 403' === $h['sources'][0]['why'] && '' === $h['sources'][1]['why'], 'a failed source says why' );

// The verdict over sources that have never run, and the import tile beside figures with no timestamp.
$none = array_map(
	fn( $n ) => array(
		'name'    => 'Source ' . $n,
		'last'    => 0,
		'status'  => 'notrun',
		'problem' => false,
	),
	range( 1, 9 )
);
$h0   = insightweb_health_shape( $none, array(), 'notrun', array() );
iw_check( 'No source has run yet' === $h0['tiles'][1]['value'] && false === strpos( $h0['tiles'][1]['sub'], 'checked' ) && 'All working' !== $h0['tiles'][1]['value'], 'jobs tile: nine never-run sources are not "All working"' );
iw_check( 'Never' === $h0['tiles'][0]['value'], 'import tile: no figures and no import says Never' );
$h1 = insightweb_health_shape( $none, array(), 'notrun', array(), true );
iw_check( 'Not recorded' === $h1['tiles'][0]['value'] && false === strpos( $h1['tiles'][0]['sub'], 'No import is logged' ), 'import tile: figures on screen and no timestamp stored: no "Never"' );
$h2 = insightweb_health_shape( $none, array(), 'notrun', array(), true, '2026-11-20' );
iw_check( 'Not recorded' === $h2['tiles'][0]['value'] && false !== strpos( $h2['tiles'][0]['sub'], '20 Nov 2026' ), 'import tile: beside figures it names the date the figures run to' );
$h3 = insightweb_health_shape( $none, array( 'info' => array( 'up_to' => '2026-11-08' ) ), 'notrun', array() );
iw_check( 'Never' !== $h3['tiles'][0]['value'] && 'Figures up to 8 Nov 2026' === $h3['tiles'][0]['sub'], 'import tile: a figures date and no timestamp is not "Never"' );
$h4 = insightweb_health_shape( $none, array( 'ok' => 1762800000 ), 'ok', array() );
iw_check( '10 Nov, 18:40' === $h4['tiles'][0]['value'], 'import tile: a stored time is shown as it is' );
iw_check( 'Never' === insightweb_import_tile_text( 0, '', false )['value'] && 'Not recorded' === insightweb_import_tile_text( 0, '', true )['value'], 'import text: Never only without figures' );

// One verdict for the jobs headline: never-run, partial, all ok, failing, none.
$mk = fn( array $states ) => array_map( fn( $st, $i ) => array( 'name' => 'S' . $i, 'last' => 'ok' === $st ? 1762800000 : 0, 'status' => $st, 'problem' => in_array( $st, array( 'failed', 'late' ), true ) ), $states, array_keys( $states ) );
$v = insightweb_health_verdict( $mk( array_fill( 0, 9, 'notrun' ) ) );
iw_check( 'unrun' === $v['state'] && 'No source has run yet' === $v['value'] && '9 sources are waiting for their first run' === $v['sub'], 'verdict: nine never-run sources' );
$v = insightweb_health_verdict( $mk( array_merge( array_fill( 0, 4, 'ok' ), array_fill( 0, 5, 'notrun' ) ) ) );
iw_check( 'partial' === $v['state'] && '4 of 9 have run' === $v['value'] && '5 are still waiting for their first run' === $v['sub'] && '' === $v['tone'], 'verdict: four of nine have run' );
$v = insightweb_health_verdict( $mk( array_fill( 0, 9, 'ok' ) ) );
iw_check( 'ok' === $v['state'] && 'All working' === $v['value'] && '9 sources checked' === $v['sub'], 'verdict: all nine ok' );
$v = insightweb_health_verdict( $mk( array_merge( array_fill( 0, 5, 'ok' ), array( 'failed', 'late' ), array_fill( 0, 2, 'notrun' ) ) ) );
iw_check( 'failing' === $v['state'] && '2 need attention' === $v['value'] && '5 of 9 have run, 2 failing: S5, S6' === $v['sub'] && 'error' === $v['tone'] && 2 === $v['failing'], 'verdict: failing sources are counted and named' );
$v = insightweb_health_verdict( $mk( array_merge( array_fill( 0, 8, 'ok' ), array( 'late' ) ) ) );
iw_check( 'failing' === $v['state'] && 'warn' === $v['tone'], 'verdict: a late source is a warning, never "All working"' );
iw_check( 'none' === insightweb_health_verdict( array() )['state'], 'verdict: no sources' );

// 5. The Overview boxes as plain parts.
if ( ! function_exists( 'esc_url_raw' ) ) {
	/** Stub. */
	function esc_url_raw( $u ) {
		return (string) $u;
	}
}
require dirname( __DIR__, 2 ) . '/kits-core/includes/admin-shell-parts.php'; // the page parts the boxes use
require dirname( __DIR__ ) . '/includes/insightweb-boxes.php';
$b     = insightweb_html_blocks(
	'<p>Hello <strong>there</strong></p><p class="description">A note</p><ul><li><a href="https://x.test/k">P1</a>: 3</li><li><a href="javascript:alert(1)">bad</a></li></ul>'
	. '<table class="widefat striped"><thead><tr><th scope="col">Keyword</th><th scope="col">Page</th></tr></thead><tbody><tr><td>dog</td><td><a href="/news/x/" target="_blank">/news/x/</a></td></tr></tbody></table>'
	. '<div class="notice notice-warning inline"><p>Careful</p></div><form><input name="x"></form><script>alert(1)</script><details><summary>More</summary><p>Inside</p></details>'
);
$types = array_column( $b, 'type' );
iw_check( array( 'p', 'note', 'list', 'table', 'notice', 'heading', 'p' ) === $types, 'box parts in order: ' . implode( ', ', $types ) );
iw_check( 'Hello there' === $b[0]['text'] && 'A note' === $b[1]['text'], 'paragraph and note as text' );
iw_check( 'https://x.test/k' === $b[2]['items'][0]['href'] && 'P1: 3' === $b[2]['items'][0]['text'] && ! isset( $b[2]['items'][1]['href'] ), 'list links kept for http(s) only' );
iw_check( array( 'Keyword', 'Page' ) === $b[3]['head'] && '/news/x/' === $b[3]['rows'][0][1]['href'] && true === $b[3]['rows'][0][1]['external'], 'table head, rows and a relative link' );
iw_check( 'warn' === $b[4]['tone'] && 'Careful' === $b[4]['text'], 'notice tone and text' );
iw_check( false === strpos( wp_json_encode_stub( $b ), 'alert' ) && false === strpos( wp_json_encode_stub( $b ), '<' ), 'no script, form or markup goes out' );
iw_check( array() === insightweb_html_blocks( '   ' ), 'an empty box has no parts' );

// 6. Index status (12 Nov 2026): the URL Inspection queue's info, the estimate, and the Search Console totals.
require dirname( __DIR__ ) . '/includes/search-insights/gsc-types.php';
$qi = insightweb_si_inspect_info(
	array(
		'd'       => '2026-11-11',
		'todo'    => array( '/a/', '/b/', '/c/' ),
		'never'   => 2500,
		'done'    => 1000,
		'indexed' => 300,
		'errors'  => array(),
		'refused' => '',
	)
);
iw_check( 3 === $qi['left'] && 1500 === $qi['never_left'] && 1000 === $qi['rows'] && 300 === $qi['indexed'], 'inspect info: pages left, never-inspected left, done' );
iw_check( 0 === strpos( $qi['warnings'][0], '3 pages not reached that day: the time budget' ), 'not reached: says the time budget when Google did not refuse' );
$qr = insightweb_si_inspect_info(
	array(
		'd'       => '2026-11-11',
		'todo'    => array( '/a/' ),
		'done'    => 5,
		'indexed' => 1,
		'errors'  => array(),
		'refused' => 'Google refused URL Inspection (HTTP 429), so it stops for today.',
		'quota'   => true,
	)
);
iw_check( false !== strpos( $qr['warnings'][0], 'its quota' ) && 2 === count( $qr['warnings'] ) && ! isset( $qr['never_left'] ), 'not reached: says the quota when Google refused; no estimate without the never count' );
iw_check( '' === insightweb_si_inspect_info_eta( $qr ) && false !== strpos( insightweb_si_inspect_info_eta( $qi ), 'by about 13 Nov 2026' ), 'estimate from a run: none without the never count' );
$qe = insightweb_si_inspect_info(
	array(
		'todo'    => array( '/a/' ),
		'done'    => 2,
		'refused' => 'Site Kit is not connected.',
	)
);
iw_check( false !== strpos( $qe['warnings'][0], 'could not be reached' ) && false === strpos( $qe['warnings'][0], 'quota' ), 'not reached: another error is not called the quota' );
$ql = insightweb_si_inspect_queue_lines( $qi );
iw_check( 2 === count( $ql ) && $qi['warnings'][0] === $ql[0] && false !== strpos( $ql[1], 'by about 13 Nov 2026' ) && array() === insightweb_si_inspect_queue_lines( array( 'left' => 0 ) ), 'queue lines: the not-reached reason, then the estimate; none for a finished old run' );
iw_check( false !== strpos( $qi['warnings'][0], '15 s of calls per step, a step every 5 min' ) && false !== strpos( $qi['warnings'][0], '2,000-a-day' ), 'not reached: the budget, gap and cap come from the constants' );
iw_check(
	array() === insightweb_si_inspect_info(
		array(
			'todo' => array(),
			'done' => 4,
		)
	)['warnings'],
	'a finished queue has no not-reached line'
);
iw_check( false !== strpos( insightweb_si_inspect_eta( 1500, 1000, '2026-11-11' ), 'by about 13 Nov 2026' ), 'estimate: 1,500 pages at 1,000 a day end two days on' );
iw_check( 0 === strpos( insightweb_si_inspect_eta( 0, 1000, '2026-11-11' ), 'every page has been inspected' ) && '' === insightweb_si_inspect_eta( 10, 0, '2026-11-11' ), 'estimate: done, or nothing without a rate' );
iw_check(
	array( 4390, 4803, '2026-11-12', false ) === insightweb_si_coverage_totals(
		array(
			'indexed'     => 4390,
			'not_indexed' => 4803,
			'discovered'  => 10,
			'day'         => '2026-11-12',
		)
	),
	'Search Console totals: the typed Not indexed total wins'
);
iw_check(
	array( 10, 7, '', true ) === insightweb_si_coverage_totals(
		array(
			'indexed'    => 10,
			'discovered' => 3,
			'crawled'    => 4,
		)
	) && null === insightweb_si_coverage_totals( array( 'crawled' => 4 ) ),
	'Search Console totals: reasons added up when no total; none without Indexed'
);

// 7. Rising (12 Nov 2026): what a run dropped and why.
/** Stub. */
function sanitize_text_field( $s ) {
	return trim( strip_tags( (string) $s ) );
}
/** Stub. */
function sanitize_key( $s ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) );
}
require dirname( __DIR__ ) . '/includes/search-insights/rising-drops.php';
$wd = insightweb_si_rising_worker_dropped(
	array(
		array(
			'term'   => 'Tiger Shroff film',
			'filter' => 'exclude',
		),
		array( 'term' => '' ),
		'x',
		array( 'term' => 'ok' ),
	)
);
iw_check( array( array( 'Tiger Shroff film', 'worker:exclude' ) ) === $wd, 'worker drops: only rows with a term and a filter' );
iw_check(
	101 > count(
		insightweb_si_rising_worker_dropped(
			array_fill(
				0,
				500,
				array(
					'term'   => 't',
					'filter' => 'old',
				)
			)
		)
	),
	'worker drops: capped'
);
iw_check( array() === insightweb_si_rising_worker_dropped( 'nonsense' ), 'worker drops: anything but a list is ignored' );
$dc = insightweb_si_rising_drop_counts(
	array(
		'rising'  => 2,
		'worker'  => array(
			'trending' => '20',
			'kept'     => '3',
			'excluded' => '1',
		),
		'dropped' => array( array( 'चाय', 'not-english' ), array( 'x', 'worker:vocabulary' ) ),
	)
);
iw_check( 20 === $dc['seen'] && 17 === $dc['worker_dropped'] && 1 === $dc['excluded'] && 2 === $dc['sent'] && 1 === $dc['stored'] && 2 === count( $dc['terms'] ), 'drop counts: seen, dropped by the worker, excluded, sent and stored' );
iw_check( null === insightweb_si_rising_drop_counts( array( 'rising' => 0 ) )['seen'] && null === insightweb_si_rising_drop_counts( array() )['worker_dropped'], 'drop counts: unknown without the worker counts' );
iw_check( false !== strpos( insightweb_si_rising_drop_label( 'not-english' ), 'not English' ) && 'worker filter: odd' === insightweb_si_rising_drop_label( 'worker:odd' ), 'drop labels in plain words' );

// 8. Links import (12 Nov 2026): Search Console's Links exports and a pasted list with DR.
/** Stub. */
function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component );
}
require dirname( __DIR__ ) . '/includes/search-insights/imports.php';
require dirname( __DIR__ ) . '/includes/search-insights/links-import.php';
$home = 'https://ownsite.example/';
$src  = 'Search Console Links, read 12 Nov 2026';
$ls   = insightweb_si_links_import_parse( "\xEF\xBB\xBFSite,Linking pages,Target pages\nexample.org,\"1,204\",3\nwww.News.example.in,2,1\nnot a domain,1,1\nownsite.example,9,9\n", $home, $src, '2026-11-12', '2026-11-12' );
iw_check( 'sites' === $ls['kind'] && 2 === count( $ls['rows'] ) && 2 === $ls['skipped'], 'top linking sites: two sites kept; a bad name and our own site skipped' );
iw_check( 'example.org' === $ls['rows'][0]['domain'] && 1204 === $ls['rows'][0]['links'] && $home === $ls['rows'][0]['linked_url'] && false !== strpos( $ls['rows'][0]['note'], '3 of our pages' ) && 'news.example.in' === $ls['rows'][1]['domain'], 'top linking sites: domain without www, links, home page with a note' );
iw_check( '2026-11-12' === $ls['rows'][0]['last_seen'] && $src === $ls['rows'][0]['source'], 'top linking sites: the day read and the source' );
$lp = insightweb_si_links_import_parse( "Target page,Incoming links,Linking sites\nhttps://ownsite.example/campaigns/x/,40,7\nhttps://other.example/,5,1\n", $home, $src, '2026-11-12', '2026-11-12' );
iw_check( 'pages' === $lp['kind'] && array() === $lp['rows'] && array( array( 'https://ownsite.example/campaigns/x/', 40, 7 ) ) === $lp['pages'] && 1 === $lp['skipped'], 'top linked pages: a summary of our pages, no link rows' );
$ll = insightweb_si_links_import_parse( "Linking page,Last crawled\nhttps://blog.example.com/post/,2026-11-02\nhttps://blog.example.com/b/,2027-01-01\n", $home, $src, '2026-11-12', '2026-11-12' );
iw_check( 'latest' === $ll['kind'] && '2026-11-02' === $ll['rows'][0]['last_seen'] && '2026-11-12' === $ll['rows'][1]['last_seen'] && 'https://blog.example.com/post/' === $ll['rows'][0]['from_url'], 'latest links: last crawled as last seen; a date in the future falls back to the day read' );
$lx = insightweb_si_links_import_parse( "Linking page\tLinked page\tAnchor\tDR\nhttps://a.example.org/x\thttps://ownsite.example/about/\tExample Site\t54\nhttps://b.example.org/\thttps://evil.example/\tx\t20\nhttps://c.example.org/\t\t\t140\n", $home, 'Pasted list, read 12 Nov 2026', '2026-11-12', '2026-11-12' );
iw_check( 'list' === $lx['kind'] && 2 === count( $lx['rows'] ) && 1 === $lx['skipped'] && 'https://ownsite.example/about/' === $lx['rows'][0]['linked_url'] && 'Example Site' === $lx['rows'][0]['anchor'], 'list: tab separated; a linked page not ours is skipped' );
iw_check( array( 'a.example.org' => 54 ) === $lx['dr'], 'list: DR kept per domain, only 0–100' );
iw_check( '' !== insightweb_si_links_import_parse( "Keyword,Volume\ndog,10\n", $home, $src, '2026-11-12', '2026-11-12' )['error'] && '' !== insightweb_si_links_import_parse( 'just text', $home, $src, '2026-11-12', '2026-11-12' )['error'], 'unknown columns or no header: an error, nothing stored' );
iw_check( 'Search Console Links' === insightweb_si_link_source_key( 'Search Console Links, read 2 Nov 2026' ) && 'Bing Webmaster' === insightweb_si_link_source_key( 'Bing Webmaster' ), 'reads group by source without the read date' );
$l1 = insightweb_si_links_import_parse( "Site\nexample.org\nwww.xn--p1ai.xn--p1ai\nownsite.example\n", $home, $src, '2026-11-12', '2026-11-12' );
iw_check( 'list' === $l1['kind'] && 2 === count( $l1['rows'] ) && 'xn--p1ai.xn--p1ai' === $l1['rows'][1]['domain'] && 1 === $l1['skipped'], 'one-column list; an IDN (punycode) domain is a domain' );
$lr = insightweb_si_links_import_parse( "\"Linking page\",\"Last crawled\"\r\n\"https://blog.example.com/post/\",\"Nov 2, 2026\"\r\n\"https://blog.example.com/post/\",\"Nov 2, 2026\"\r\n\"https://www.ownsite.example/x/\",\"Nov 3, 2026\"\r\n", $home, $src, '2026-11-12', '2026-11-12' );
iw_check( 'latest' === $lr['kind'] && 2 === count( $lr['rows'] ) && '2026-11-02' === $lr['rows'][0]['last_seen'] && 1 === $lr['skipped'], 'a real Latest links export: quoted, CRLF, US dates; our own site with www skipped; a repeated row stays one link (same key in insightweb_si_link_put)' );
iw_check( '2026-11-02' === insightweb_si_links_import_date( '2 Nov 2026', '2026-11-12' ) && '' === insightweb_si_links_import_date( '1999-12-31', '2026-11-12' ) && '' === insightweb_si_links_import_date( 'soon', '2026-11-12' ), 'import dates: read, too old, not a date' );
iw_check( 'example.org' === insightweb_si_link_domain( 'https://WWW.Example.org/x' ) && '' === insightweb_si_links_import_host( 'not a domain' ), 'one domain rule for links and the import' );
$GLOBALS['iw_options']['aw_si_link_dr'] = array( 'a.example.org' => array( 60, '2026-11-20' ) );
$dr_in                                  = array(
	'rows'    => array(),
	'dr'      => array(
		'a.example.org' => 40,
		'b.example.org' => 10,
	),
	'pages'   => array(),
	'skipped' => 0,
	'kind'    => 'list',
	'error'   => '',
);
insightweb_si_links_import_store( $dr_in, 'Pasted list', '2026-11-12' );
iw_check( array( 60, '2026-11-20' ) === $GLOBALS['iw_options']['aw_si_link_dr']['a.example.org'] && array( 10, '2026-11-12' ) === $GLOBALS['iw_options']['aw_si_link_dr']['b.example.org'], 'DR: an older read never replaces a newer one' );


// Backup before uninstall deletes (includes/uninstall-backup.php): the lines, the 500-row batches, the folder guard.
require_once dirname( __DIR__ ) . '/includes/uninstall-backup.php';
$ub_t = static function ( bool $ok, string $what ): void {
	iw_check( $ok, $what );
};
$ub_h = json_decode( insightweb_backup_header( 'insightweb', '1.2.3', 'https://example.org/', 1763000000, array( 'a_opt', 'b_opt' ), array( 'wp_x' ) ), true );
$ub_t( 'header' === $ub_h['type'] && 'insightweb' === $ub_h['plugin'] && '1.2.3' === $ub_h['version'] && 'https://example.org/' === $ub_h['site'], 'backup: header names the plugin, version and site' );
$ub_t( '2025-11-13T02:13:20Z' === $ub_h['time'] && array( 'a_opt', 'b_opt' ) === $ub_h['options'] && array( 'wp_x' ) === $ub_h['tables'], 'backup: header has the time, the options and the tables' );
$ub_l = insightweb_backup_option_line( 'a_opt', 'a:1:{s:1:"k";s:3:"é/";}', 'yes' );
$ub_o = json_decode( $ub_l, true );
$ub_t( "\n" === substr( $ub_l, -1 ) && 1 === substr_count( $ub_l, "\n" ), 'backup: one line per option' );
$ub_t( 'option' === $ub_o['type'] && 'a:1:{s:1:"k";s:3:"é/";}' === $ub_o['value'] && 'yes' === $ub_o['autoload'] && ! isset( $ub_o['b64'] ), 'backup: option value kept exactly as stored' );
$ub_o = json_decode( insightweb_backup_option_line( 'bin', "\xff\x00\xfe", 'no' ), true );
$ub_t( array( 'value' ) === $ub_o['b64'] && "\xff\x00\xfe" === base64_decode( $ub_o['value'] ), 'backup: a value that is not UTF-8 is kept base64-encoded' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- the test reads the value back
$ub_r = json_decode(
	insightweb_backup_row_line(
		'wp_x',
		array(
			'id'   => '7',
			'note' => null,
			'blob' => "\x80",
		)
	),
	true
);
$ub_t( 'row' === $ub_r['type'] && 'wp_x' === $ub_r['table'] && '7' === $ub_r['row']['id'] && null === $ub_r['row']['note'] && array( 'blob' ) === $ub_r['b64'], 'backup: row line keeps every column, null and binary' );
$ub_t( '{}' === substr( trim( insightweb_backup_row_line( 'wp_x', array() ) ), -3, 2 ), 'backup: an empty row is an object' );
$ub_t( 500 === INSIGHTWEB_BACKUP_BATCH, 'backup: tables are read 500 rows at a time' );
$ub_calls = array();
$ub_seen  = 0;
$ub_fetch = static function ( int $offset, int $limit ) use ( &$ub_calls ) {
	$ub_calls[] = array( $offset, $limit );
	return array_fill( 0, max( 0, min( $limit, 1203 - $offset ) ), array( 'id' => '1' ) );
};
$ub_n     = insightweb_backup_rows(
	$ub_fetch,
	static function ( array $row ) use ( &$ub_seen ): bool {
		++$ub_seen;
		return true;
	}
);
$ub_t( 1203 === $ub_n && 1203 === $ub_seen && array( array( 0, 500 ), array( 500, 500 ), array( 1000, 500 ) ) === $ub_calls, 'backup: 1203 rows in batches of 500' );
$ub_calls = array();
$ub_n     = insightweb_backup_rows( static fn( int $o, int $l ) => $o < 1000 ? array_fill( 0, $l, array() ) : array(), static fn( array $r ): bool => true );
$ub_t( 1000 === $ub_n, 'backup: an exact multiple of 500 ends on the empty batch' );
$ub_t( false === insightweb_backup_rows( static fn( int $o, int $l ) => null, static fn( array $r ): bool => true ), 'backup: a read error stops the backup' );
$ub_w = 0;
$ub_n = insightweb_backup_rows(
	static fn( int $o, int $l ) => array_fill( 0, $l, array() ),
	static function ( array $r ) use ( &$ub_w ): bool {
		return ++$ub_w < 3;
	}
);
$ub_t( false === $ub_n && 3 === $ub_w, 'backup: a write error stops the backup at once' );
$ub_t( 1 === preg_match( '/^insightweb-uninstall-\d{8}-\d{6}\.jsonl\.gz$/', insightweb_backup_name( 'insightweb', 1763000000 ) ) && 'insightweb-uninstall-20251113-021320.jsonl.gz' === insightweb_backup_name( 'insightweb', 1763000000 ), 'backup: file name' );
$ub_dir = sys_get_temp_dir() . '/insightweb-ub-' . getmypid();
@mkdir( $ub_dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions -- a temporary folder for the test
file_put_contents( $ub_dir . '/index.php', 'kept' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the test's own file
$ub_t( insightweb_backup_protect( $ub_dir ) && false !== strpos( (string) file_get_contents( $ub_dir . '/.htaccess' ), 'Require all denied' ) && 'kept' === file_get_contents( $ub_dir . '/index.php' ), 'backup: folder guarded by .htaccess and index.php, an existing file kept' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the test's own files
$ub_gz = gzopen( $ub_dir . '/t.jsonl.gz', 'wb6' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the test's own file
gzwrite( $ub_gz, insightweb_backup_header( 'insightweb', '1', 's', 0, array( 'a' ), array() ) . insightweb_backup_option_line( 'a', 'v', 'yes' ) );
gzclose( $ub_gz );
$ub_lines = gzfile( $ub_dir . '/t.jsonl.gz' );
$ub_t( 2 === count( $ub_lines ) && 'header' === json_decode( $ub_lines[0], true )['type'] && 'v' === json_decode( $ub_lines[1], true )['value'], 'backup: gzip JSON lines read back' );
foreach ( array( 'index.php', '.htaccess', 't.jsonl.gz' ) as $ub_f ) {
	unlink( $ub_dir . '/' . $ub_f ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the test's own files
}
rmdir( $ub_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the test's own folder
$ub_dir = sys_get_temp_dir() . '/insightweb-ub-ro-' . getmypid();
@mkdir( $ub_dir, 0555 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions -- a read-only folder for the test
$ub_t( 0 === getmyuid() || ! @insightweb_backup_protect( $ub_dir ), 'backup: a folder that cannot be written is refused' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- the warning is the expected failure
rmdir( $ub_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the test's own folder

// Keyword scoring, recommendations, focus-keyphrase reconciliation and the canonical-owner ladder (score.php).
require dirname( __DIR__ ) . '/includes/search-insights/compute.php'; // insightweb_si_is_news() for intent
require dirname( __DIR__ ) . '/includes/search-insights/score.php';

iw_check( 0 === insightweb_si_score_demand( 0, 0 ) && 100 === insightweb_si_score_demand( 5000, 0 ) && 46 === insightweb_si_score_demand( 50, 0 ), 'demand sub-score: 0 / full at the cap / log-scaled between' );
iw_check( 0 === insightweb_si_score_opportunity( null ) && 20 === insightweb_si_score_opportunity( 2.0 ) && 100 === insightweb_si_score_opportunity( 12.0 ) && 65 === insightweb_si_score_opportunity( 35.0 ) && 12 === insightweb_si_score_opportunity( 80.0 ), 'opportunity sub-score: 0 unranked, 20 top-3, 100 in 5-20, tapering past 20' );
iw_check( 0 === insightweb_si_score_engagement( 0, 0 ) && 100 === insightweb_si_score_engagement( 5, 50 ) && 20 === insightweb_si_score_engagement( 1, 50 ), 'engagement sub-score: CTR, 10% = full' );
iw_check( 100 === insightweb_si_score_momentum( 5.0, null ) && 50 === insightweb_si_score_momentum( 2.5, null ) && 50 === insightweb_si_score_momentum( null, 50 ) && 0 === insightweb_si_score_momentum( null, null ), 'momentum sub-score: growth first, then trends' );
$sc = insightweb_si_score(
	array(
		'impr'   => 5000,
		'clicks' => 500,
		'pos'    => 12.0,
		'growth' => 5.0,
	)
);
iw_check( 100 === $sc['score'] && 100 === $sc['demand'] && 100 === $sc['opportunity'], 'score: all signals at full = 100' );
$sc = insightweb_si_score(
	array(
		'impr'   => 50,
		'clicks' => 1,
		'pos'    => 80.0,
	)
);
iw_check( 23 === $sc['score'], 'score: weak keyword scores low (weighted blend)' );

iw_check(
	array( 'exclude' ) === insightweb_si_recommended_use(
		array(
			'roles' => 128,
			'score' => 90,
		)
	),
	'recommended-use: the Exclude role wins outright'
);
iw_check(
	array( 'focus-page' ) === insightweb_si_recommended_use(
		array(
			'score'    => 70,
			'pos'      => 12.0,
			'has_page' => true,
			'impr'     => 100,
		)
	),
	'recommended-use: owning page at a winnable position → focus keyphrase'
);
iw_check(
	array( 'write-page' ) === insightweb_si_recommended_use(
		array(
			'score'    => 70,
			'pos'      => null,
			'has_page' => false,
			'impr'     => 100,
		)
	),
	'recommended-use: demand, no page → write a new page'
);
iw_check(
	array( 'secondary' ) === insightweb_si_recommended_use(
		array(
			'score'    => 60,
			'pos'      => 2.0,
			'has_page' => true,
		)
	),
	'recommended-use: already top-3 → secondary keyphrase'
);
iw_check(
	array( 'focus-page', 'sourcing:library' ) === insightweb_si_recommended_use(
		array(
			'score'    => 70,
			'pos'      => 12.0,
			'has_page' => true,
			'impr'     => 100,
			'topic'    => 'Rabies',
		),
		array( 'rabies' => 'library' )
	),
	'recommended-use: a sourcing topic adds a sourcing candidate of that type'
);

iw_check( 'poor-rank' === insightweb_si_focus_health( true, false ) && 'should-be' === insightweb_si_focus_health( false, true ) && '' === insightweb_si_focus_health( true, true ) && '' === insightweb_si_focus_health( false, false ), 'focus health: in-A-not-B / in-B-not-A / agree' );
iw_check( insightweb_si_is_focus_candidate( 60, 12.0, true ) && ! insightweb_si_is_focus_candidate( 40, 12.0, true ) && ! insightweb_si_is_focus_candidate( 60, 2.0, true ) && ! insightweb_si_is_focus_candidate( 60, 12.0, false ), 'focus candidate: strong score + winnable position + a page' );

iw_check( 'evergreen' === insightweb_si_query_intent( 'rabies symptoms' ) && 'dated' === insightweb_si_query_intent( 'dog attack 2024' ) && 'local' === insightweb_si_query_intent( 'animal shelter near me' ) && 'campaign' === insightweb_si_query_intent( 'donate to animals' ), 'query intent: evergreen / dated / local / campaign' );
iw_check( '' === insightweb_type( 'press' ) && ! insightweb_is_type( '', 'press' ) && array( 'post' ) === insightweb_types_with( array( 'press' ), array( 'post' ) ) && '1=0' === insightweb_sql_in_types( 'p.post_type', array() ), 'an unfilled role never matches and drops out of lists' );
$GLOBALS['iw_filters']['insightweb_si_page_class_paths'] = array( 'resource' => array( '*/resources/' ), 'news' => array( '/news/' ) ); // what a site layer feeds
iw_check( 'library' === insightweb_si_page_class( '/x/', 'aw_legal' ) && 'resource' === insightweb_si_page_class( '/resources/y/', 'page' ) && 'news' === insightweb_si_page_class( '/news/z/', '' ) && 'directory' === insightweb_si_page_class( '/d/', 'aw_listing' ), 'page class from post type and path' );

$own = insightweb_si_canonical_owner(
	array(
		array(
			'path'      => '/news/x',
			'post_type' => 'aw_news',
			'pos'       => 3.0,
			'impr'      => 100,
		),
		array(
			'path'      => '/resources/y',
			'post_type' => 'page',
			'pos'       => 8.0,
			'impr'      => 60,
		),
	),
	'evergreen'
);
iw_check( '/resources/y' === $own['owner']['path'] && 'news-should-be-evergreen' === $own['flag'], 'canonical owner: evergreen query a news page holds → owner is the resource, flagged' );
$own = insightweb_si_canonical_owner(
	array(
		array(
			'path'      => '/a/',
			'post_type' => 'post',
			'pos'       => 6.0,
			'impr'      => 50,
		),
		array(
			'path'      => '/b/',
			'post_type' => 'post',
			'pos'       => 7.0,
			'impr'      => 50,
		),
	),
	'evergreen'
);
iw_check( 'no-owner' === $own['flag'], 'canonical owner: two pages split the query with no majority → no canonical owner' );

// The stored score row the recompute writes (insightweb_si_score_row) and the sourcing-types filter.
$row = insightweb_si_score_row(
	array(
		'impr'     => 5000,
		'clicks'   => 500,
		'pos'      => 12.0,
		'growth'   => 5.0,
		'has_page' => true,
		'roles'    => 2,
		'topic'    => '',
	)
);
iw_check( 100 === $row['score'] && 'focus-page' === $row['recommended'] && '' === $row['focus_health'], 'score row: strong owned keyword → full score, focus-page, agrees with Rank Math' );
$row = insightweb_si_score_row(
	array(
		'impr'     => 5000,
		'clicks'   => 300,
		'pos'      => null,
		'growth'   => 5.0,
		'has_page' => false,
		'roles'    => 0,
	)
);
iw_check( $row['score'] >= 55 && 'write-page' === $row['recommended'], 'score row: demand, no page, not ranking → write a new page' );
$row = insightweb_si_score_row(
	array(
		'impr'     => 100,
		'clicks'   => 5,
		'pos'      => 2.0,
		'has_page' => true,
		'roles'    => 2,
	)
);
iw_check( 'poor-rank' === $row['focus_health'] && 'secondary' === $row['recommended'], 'score row: a focus keyphrase already top-3 → poor-rank + secondary' );
$row = insightweb_si_score_row(
	array(
		'impr'     => 100,
		'clicks'   => 5,
		'pos'      => 12.0,
		'has_page' => true,
		'topic'    => 'rabies',
	),
	array( 'rabies' => 'library' )
);
iw_check( false !== strpos( $row['recommended'], 'sourcing:library' ), 'score row: a sourcing topic adds sourcing:library' );
iw_check( is_array( insightweb_si_sourcing_types() ), 'sourcing types: a map (empty until SourceWeb fills the filter)' );

// The SourceWeb emit side (sourcing-push.php): threshold + the per-candidate context.
require dirname( __DIR__ ) . '/includes/search-insights/sourcing-push.php';
iw_check( 70 === insightweb_si_sourcing_push_min(), 'sourcing push: default threshold 70' );
$ctx = insightweb_si_push_context(
	array(
		'score'       => 80,
		'recommended' => 'write-page,sourcing:news',
		'impr'        => 500,
		'clicks'      => 20,
		'pos'         => 6.0,
		'topic'       => 'Rabies',
		'roles'       => 2,
	)
);
iw_check( 'insightweb' === $ctx['source'] && 80 === $ctx['score'] && 'news' === $ctx['recommended_type'] && 6.0 === $ctx['position'] && 6.0 === $ctx['rank'] && true === $ctx['focus_keyphrase'] && 'Rabies' === $ctx['topic'], 'sourcing push: the context carries score, type, rank and the focus-keyphrase flag' );
$ctx = insightweb_si_push_context(
	array(
		'score'       => 60,
		'recommended' => 'secondary',
		'impr'        => 100,
		'pos'         => 12.0,
		'roles'       => 0,
	)
);
iw_check( 'news' === $ctx['recommended_type'] && false === $ctx['focus_keyphrase'], 'sourcing push: no sourcing: recommendation → type defaults to news, not a focus keyphrase' );

/* ---------- 9. Keys: the copy from the old vault (insightweb-keys.php) ---------- */

require dirname( __DIR__ ) . '/includes/insightweb-keys.php';
$GLOBALS['iw_options']['aw_keys'] = array( insightweb_stored_name( 'INSIGHTWEB_CLARITY_TOKEN' ) => 'old-clarity', insightweb_stored_name( 'INSIGHTWEB_BING_WEBMASTER_KEY' ) => 'old-bing', 'OTHER_PLUGIN_KEY' => 'not-ours' );
unset( $GLOBALS['iw_options']['insightweb_keys'] );
$writes = $GLOBALS['iw_writes'];
$res    = insightweb_keys_copy( false );
iw_check( 'copied' === $res['INSIGHTWEB_CLARITY_TOKEN'] && 'copied' === $res['INSIGHTWEB_BING_WEBMASTER_KEY'] && 'not in the old place' === $res['INSIGHTWEB_PSI_KEY'] && $writes === $GLOBALS['iw_writes'] && ! isset( $GLOBALS['iw_options']['insightweb_keys'] ), 'keys copy: a rehearsal names what it would copy and writes nothing' );
$res = insightweb_keys_copy( true );
iw_check( 'copied' === $res['INSIGHTWEB_CLARITY_TOKEN'] && 'old-clarity' === ( $GLOBALS['iw_options']['insightweb_keys'][ insightweb_stored_name( 'INSIGHTWEB_CLARITY_TOKEN' ) ] ?? '' ) && 'old-bing' === ( $GLOBALS['iw_options']['insightweb_keys'][ insightweb_stored_name( 'INSIGHTWEB_BING_WEBMASTER_KEY' ) ] ?? '' ), 'keys copy: the vault\'s InsightWeb keys are copied into InsightWeb\'s own option' );
iw_check( ! isset( $GLOBALS['iw_options']['insightweb_keys']['OTHER_PLUGIN_KEY'] ) && isset( $GLOBALS['iw_options']['aw_keys']['OTHER_PLUGIN_KEY'] ) && 'old-clarity' === $GLOBALS['iw_options']['aw_keys'][ insightweb_stored_name( 'INSIGHTWEB_CLARITY_TOKEN' ) ], 'keys copy: a key InsightWeb does not own is not copied, and the old vault is left as it was' );
$writes = $GLOBALS['iw_writes'];
$res    = insightweb_keys_copy( true );
iw_check( 'already set' === $res['INSIGHTWEB_CLARITY_TOKEN'] && 'already set' === $res['INSIGHTWEB_BING_WEBMASTER_KEY'] && $writes === $GLOBALS['iw_writes'], 'keys copy: run again, it copies nothing and writes nothing' );
$GLOBALS['iw_options']['insightweb_keys'][ insightweb_stored_name( 'INSIGHTWEB_CLARITY_TOKEN' ) ] = 'new-clarity';
insightweb_keys_copy( true );
iw_check( 'new-clarity' === $GLOBALS['iw_options']['insightweb_keys'][ insightweb_stored_name( 'INSIGHTWEB_CLARITY_TOKEN' ) ], 'keys copy: a key already set in InsightWeb is never overwritten by the old one' );
iw_check( ! in_array( 'old-clarity', array_map( 'strval', array_values( $res ) ), true ), 'keys copy: the result carries names and words, never a value' );

// Tab order: reading screens, then site screens; unknown tabs last; missing tabs skipped.
require_once dirname( __DIR__ ) . '/includes/insightweb-tabs.php';
$in = array( 'pages' => 'P', 'checklist' => 'C', 'rising' => 'R', 'links' => 'L', 'sourcing' => 'S', 'clarity' => 'Cl', 'server' => 'Sv', 'mine' => 'M' );
iw_check( array( 'rising', 'pages', 'links', 'clarity', 'server', 'checklist', 'sourcing', 'mine' ) === array_keys( insightweb_tab_order( $in ) ), 'tab order: rising, pages, links, clarity, server, check list, then other tabs (InsightWeb itself has no Sourcing tab any more)' );
unset( $in['sourcing'] );
iw_check( array( 'rising', 'pages', 'links', 'clarity', 'server', 'checklist', 'mine' ) === array_keys( insightweb_tab_order( $in ) ), 'tab order: the rest keeps its order' );
iw_check( 'R' === insightweb_tab_order( $in )['rising'] && 'M' === insightweb_tab_order( $in )['mine'], 'tab order: labels are kept' );

require_once dirname( __DIR__ ) . '/includes/insightweb-dashboard.php'; // the ranges and the window sums (also defines INSIGHTWEB_DASH)

// Search report by email: the builder, and a run that sends once per period and only records a successful send.
if ( ! defined( 'INSIGHTWEB_DASH' ) ) {
	define( 'INSIGHTWEB_DASH', 'insightweb_dash' );
}
$GLOBALS['iw_mail'] = array( 'ok' => true, 'sent' => array() );
if ( ! function_exists( 'wp_mail' ) ) {
	/** Stub. */
	function wp_mail( $to, $subject, $body ) {
		$GLOBALS['iw_mail']['sent'][] = array( $to, $subject, $body );
		return $GLOBALS['iw_mail']['ok'];
	}
}
if ( ! function_exists( 'get_transient' ) ) {
	/** Stub. */
	function get_transient( $k ) {
		return $GLOBALS['iw_options'][ 'tr_' . $k ] ?? false;
	}
}
if ( ! function_exists( 'get_bloginfo' ) ) {
	/** Stub. */
	function get_bloginfo() {
		return 'Test Site';
	}
}
if ( ! function_exists( 'insightweb_si_url' ) ) {
	/** Stub. */
	function insightweb_si_url() {
		return 'https://example.invalid/wp-admin/admin.php?page=search-insights';
	}
}
require dirname( __DIR__ ) . '/includes/search-insights/report-email.php';
$range = array( 'days' => 7, 'stored' => 7, 'prevStored' => 7, 'clicks' => 120, 'impr' => 4000, 'pos' => 8.4, 'prevClicks' => 100, 'prevImpr' => 4000, 'prevPos' => 9.0, 'pages' => 30, 'queries' => 90, 'topPages' => array( array( '/a/', 50, 900, 5.0 ) ), 'topQueries' => array( array( 'kw', 20, 400, 4.0 ) ) );
$mail  = insightweb_report_build( $range, 'Test Site', 'example.invalid', 'Prepared by Studio', 'weekly', 'https://x.invalid/' );
iw_check( is_array( $mail ) && 'Test Site: weekly search report' === $mail['subject'], 'report: subject names the site and the period' );
iw_check( 0 === strpos( $mail['body'], 'Prepared by Studio' ) && false !== strpos( $mail['body'], 'Clicks: 120 (+20% on the 7 days before)' ), 'report: the brand line leads and a change is shown against a full window' );
$half = $range;
$half['prevStored'] = 3;
iw_check( false === strpos( insightweb_report_build( $half, 'S', 'h', '', 'weekly', 'u' )['body'], 'days before' ), 'report: no change is shown against a part-stored window' );
$none = $range;
$none['stored'] = 0;
iw_check( null === insightweb_report_build( $none, 'S', 'h', '', 'weekly', 'u' ), 'report: nothing is built before any day is stored' );
iw_check( '2026-W48' === insightweb_report_period( 'weekly', gmmktime( 12, 0, 0, 11, 26, 2026 ) ) && '2026-11' === insightweb_report_period( 'monthly', gmmktime( 12, 0, 0, 11, 26, 2026 ) ), 'report: the period is the ISO week or the month' );
$GLOBALS['iw_options']['aw_si_off'] = 0;
iw_check( 'off' === insightweb_report_run(), 'report: off by default, nothing is sent' );
$GLOBALS['iw_options']['insightweb_report_on']  = 1;
$GLOBALS['iw_options']['tr_insightweb_dash'] = array( 'ranges' => array( 7 => $range ) );
$GLOBALS['iw_mail']['ok'] = false;
iw_check( 'failed' === insightweb_report_run() && ! isset( $GLOBALS['iw_options']['insightweb_report_sent'] ), 'report: a failed send is not recorded, so the next run tries again' );
$GLOBALS['iw_mail']['ok'] = true;
iw_check( 'sent' === insightweb_report_run() && isset( $GLOBALS['iw_options']['insightweb_report_sent'] ), 'report: a successful send is recorded' );
iw_check( 'already' === insightweb_report_run(), 'report: a second run in the same period sends nothing' );
iw_check( 'sent' === insightweb_report_run( true ), 'report: Send now ignores the period' );
unset( $GLOBALS['iw_options']['tr_insightweb_dash'] );
iw_check( 'nodata' === insightweb_report_run( true ), 'report: no stored counts, nothing to send' );

require_once dirname( __DIR__ ) . '/includes/search-insights/telemetry-404.php';
iw_check( '/missing-page' === insightweb_normalize_404_path( '/missing-page?utm_source=x#top' ), 'telemetry: 404 path strips query string and fragment' );
$movers = insightweb_keyword_movers(
	array(
		array( 'keyword' => 'rising term', 'clicks_delta' => 18, 'clicks' => 42 ),
		array( 'keyword' => 'dropping term', 'clicks_delta' => -12, 'clicks' => 15 ),
	)
);
iw_check( 'rising term' === ( $movers['rising'][0]['keyword'] ?? '' ) && 'dropping term' === ( $movers['declining'][0]['keyword'] ?? '' ), 'telemetry: keyword movers split rising and declining queries' );

// No runtime file names the content types of one site (they come from the filter insightweb_post_type_roles).
$iw_named = array();
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( dirname( __DIR__ ) . '/includes' ) ) as $iw_f ) {
	if ( 'php' === $iw_f->getExtension() ) {
		$iw_code = '';
		foreach ( token_get_all( (string) file_get_contents( $iw_f->getPathname() ) ) as $iw_t ) {
			if ( ! is_array( $iw_t ) || ! in_array( $iw_t[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
				$iw_code .= is_array( $iw_t ) ? $iw_t[1] : $iw_t;
			}
		}
		if ( preg_match( '/aw_(news|legal|campaign|opportunity|listing|press)\b/', $iw_code, $iw_m ) ) {
			$iw_named[] = basename( $iw_f->getPathname() ) . ' ' . $iw_m[0];
		}
	}
}
iw_check( ! $iw_named, 'no runtime file names the site content types ' . implode( '; ', $iw_named ) );

/* ---------- Dashboard by country (insightweb-country.php) ---------- */
require dirname( __DIR__ ) . '/includes/insightweb-country.php';
iw_check( 'ind' === insightweb_country_code( ' IND ' ) && '' === insightweb_country_code( 'in' ) && '' === insightweb_country_code( 'india' ) && '' === insightweb_country_code( "ind'--" ) && '' === insightweb_country_code( '' ), 'country: a code is three letters, anything else is refused' );
iw_check( 'India' === insightweb_country_name( 'ind' ) && 'United States' === insightweb_country_name( 'USA' ), 'country: the names of common codes' );
iw_check( 'ZZZ' === insightweb_country_name( 'zzz' ) && '' === insightweb_country_name( 'x1' ), 'country: a code with no name shows the code; a bad code shows nothing' );
$cr = insightweb_country_store_rows( array( array( array( '2026-11-20', 'ind' ), 12, 340, 7.5 ), array( array( '2026-11-20', 'USA' ), 3, 90, 12.1 ), array( array( '2026-11-20', '' ), 9, 9, 1 ), array( array( '2026-11-20', "x'; DROP" ), 9, 9, 1 ) ) );
iw_check( 2 === count( $cr ) && array( 0, 'ind', 'c', 12, 340, 7.5 ) === $cr[0] && 'usa' === $cr[1][1], 'country: rows are stored under metric c with the lower-case code; blank and bad codes are dropped' );
iw_check( array() === insightweb_country_store_rows( array() ), 'country: no rows, nothing stored' );


// Pages and searches by country: stored rows and the REST payload.
$day_rows = array(
	array( array( '2026-11-20', 'ind', 'https://example.invalid/news/a/' ), 10, 200, 4.0 ),
	array( array( '2026-11-20', 'USA', 'https://example.invalid/news/a/' ), 2, 50, 9.0 ),
	array( array( '2026-11-20', 'ind', 'https://other.invalid/x/' ), 5, 500, 2.0 ),
	array( array( '2026-11-20', '', 'https://example.invalid/news/b/' ), 1, 1, 1.0 ),
	array( array( '2026-11-20', "x'; DROP", 'https://example.invalid/news/b/' ), 1, 1, 1.0 ),
);
$to_path = fn( $u ) => 0 === strpos( $u, 'https://example.invalid' ) ? (string) substr( $u, strlen( 'https://example.invalid' ) ) : '';
$cpr     = insightweb_country_page_store_rows( $day_rows, $to_path );
iw_check( 2 === count( $cpr ) && array( 0, 'ind/news/a/', 'cp', 10, 200, 4.0 ) === $cpr[0] && 'usa/news/a/' === $cpr[1][1], 'country pages: rows under metric cp, code then path, most impressions first; off-site pages, blank and bad codes dropped' );
$many = array();
for ( $i = 0; $i < INSIGHTWEB_COUNTRY_DETAIL_ROWS + 25; $i++ ) {
	$many[] = array( array( '2026-11-20', 'ind', 'https://example.invalid/p' . $i . '/' ), 1, $i + 1, 5.0 );
}
$cpm = insightweb_country_page_store_rows( $many, $to_path );
iw_check( INSIGHTWEB_COUNTRY_DETAIL_ROWS === count( $cpm ) && 525 === $cpm[0][4], 'country pages: only the most-shown rows of a day are kept' );
$ids = array( 'dog food' => 7, 'cat toys' => 8 );
$cqr = insightweb_country_query_store_rows(
	array(
		array( array( '2026-11-20', 'ind', 'Dog Food' ), 4, 90, 3.0 ),
		array( array( '2026-11-20', 'ind', 'unknown search' ), 9, 900, 1.0 ),
		array( array( '2026-11-20', 'gbr', 'cat toys' ), 1, 120, 6.0 ),
		array( array( '2026-11-20', 'b4d', 'cat toys' ), 1, 1, 6.0 ),
	),
	fn( $q ) => $ids[ strtolower( $q ) ] ?? 0
);
iw_check( 2 === count( $cqr ) && array( 8, 'gbr', 'cq', 1, 120, 6.0 ) === $cqr[0] && array( 7, 'ind', 'cq', 4, 90, 3.0 ) === $cqr[1], 'country searches: rows under metric cq with the keyword id and the code; searches with no record and bad codes dropped' );
iw_check( array() === insightweb_country_page_store_rows( array(), $to_path ) && array() === insightweb_country_query_store_rows( array(), fn() => 1 ), 'country detail: no rows, nothing stored' );
iw_check( false !== strpos( (string) file_get_contents( dirname( __DIR__ ) . '/includes/search-insights/schema.php' ), "const INSIGHTWEB_SI_DB_VERSION = '4'" ), 'schema version is 4 (country detail)' );

// The country payload: a fake database answering the three reads.
$GLOBALS['iw_sql'] = array();
$wpdb = new class() {
	public function prepare( $q, ...$a ) {
		$a = is_array( $a[0] ?? null ) ? $a[0] : $a;
		$q = str_replace( array( '%i', '%s', '%d' ), array( '`%s`', "'%s'", '%s' ), $q );
		return vsprintf( $q, array_map( fn( $v ) => is_string( $v ) ? addslashes( $v ) : $v, $a ) );
	}
	public function get_var( $q ) {
		$GLOBALS['iw_sql'][] = $q;
		return false !== strpos( $q, 'MAX(d)' ) ? '2026-11-20' : '';
	}
	public function get_results( $q ) {
		$GLOBALS['iw_sql'][] = $q;
		if ( false !== strpos( $q, "metric = 'cp'" ) ) {
			return false !== strpos( $q, "= 'ind'" ) ? array( (object) array( 'path' => '/news/a/', 'c' => '30', 'i' => '600', 'p' => '4.04' ) ) : array();
		}
		if ( false !== strpos( $q, "metric = 'cq'" ) ) {
			return false !== strpos( $q, "= 'ind'" ) ? array( (object) array( 'label' => 'dog food', 'c' => '12', 'i' => '250', 'p' => null ) ) : array();
		}
		return array( (object) array( 'd' => '2026-11-20', 'c' => '5', 'i' => '100', 'pw' => '400' ) );
	}
};
function wp_timezone() {
	return new DateTimeZone( 'UTC' );
}
function insightweb_si_table( $n ) {
	return 'wp_aw_si_' . $n;
}
$f = insightweb_country_figures( 'ind' );
$r = (array) $f['ranges'];
$r = array_map( fn( $x ) => (array) $x, $r );
iw_check( null !== $f && array( 'clicks', 'impr', 'ctr', 'pos' ) === array_column( $r['28']['tiles'], 'key' ), 'country payload: four tiles, no page or search counts' );
iw_check( 1 === count( $r['28']['topPages'] ) && '/news/a/' === $r['28']['topPages'][0]['title'] && '30' === $r['28']['topPages'][0]['clicks'] && '4.0' === $r['28']['topPages'][0]['pos'] && 'https://example.invalid/news/a/' === $r['28']['topPages'][0]['url'], 'country payload: top pages of the country from the cp rows' );
iw_check( 1 === count( $r['28']['topQueries'] ) && 'dog food' === $r['28']['topQueries'][0]['title'] && '12' === $r['28']['topQueries'][0]['clicks'] && '–' === $r['28']['topQueries'][0]['pos'], 'country payload: top searches of the country from the cq rows' );
$g = insightweb_country_figures( 'usa' );
$g7 = (array) $g['ranges']->{'7'};
iw_check( array() === $g7['topPages'] && array() === $g7['topQueries'], 'country payload: a country with no detail rows has empty lists, its totals still show' );
$sql = implode( "\n", $GLOBALS['iw_sql'] );
iw_check( false !== strpos( $sql, "LEFT(page, 3) = 'ind'" ) && false === strpos( $sql, '%s' ), 'country payload: the code goes into the query as a prepared value' );


// 9. The box cache (insightweb-cache.php) and the Dashboard's distinct counts (28 Nov 2026: the cold Overview took 44 s).
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
}
if ( ! function_exists( 'wp_json_encode' ) ) {
	/** Stub. */
	function wp_json_encode( $v ) {
		return json_encode( $v );
	}
}
if ( ! function_exists( 'delete_option' ) ) {
	/** Stub. */
	function delete_option( $name ) {
		unset( $GLOBALS['iw_options'][ $name ] );
		return true;
	}
}
require_once dirname( __DIR__ ) . '/includes/insightweb-cache.php';
$now = 1_800_000_000;
$ok  = array( 'at' => $now - 100, 'token' => 'T', 'data' => array( 'x' ) );
iw_check( insightweb_cache_valid( $ok, 'T', $now ), 'cache: a fresh entry under its token is served' );
iw_check( ! insightweb_cache_valid( $ok, 'U', $now ), 'cache: another token (the stored data changed) is a miss' );
iw_check( ! insightweb_cache_valid( array( 'at' => $now - INSIGHTWEB_CACHE_TTL, 'token' => 'T', 'data' => 1 ), 'T', $now ), 'cache: an entry as old as the lifetime is a miss' );
iw_check( insightweb_cache_valid( array( 'at' => $now - INSIGHTWEB_CACHE_TTL + 1, 'token' => 'T', 'data' => 1 ), 'T', $now ), 'cache: one second inside the lifetime is a hit' );
iw_check( ! insightweb_cache_valid( array( 'at' => $now + 60, 'token' => 'T', 'data' => 1 ), 'T', $now ), 'cache: an entry from the future (clock change) is a miss' );
iw_check( ! insightweb_cache_valid( null, 'T', $now ) && ! insightweb_cache_valid( 'junk', 'T', $now ) && ! insightweb_cache_valid( array( 'at' => $now, 'token' => 'T' ), 'T', $now ), 'cache: nothing stored, junk, or an entry without data is a miss' );
iw_check( insightweb_cache_valid( array( 'at' => $now - 1, 'token' => 'T', 'data' => array() ), 'T', $now ), 'cache: an empty list is a valid value (a box with nothing to show is cached too)' );
$parts = array( 'runs' => array( 'gsc' => array( 'ok' => 1 ) ), 'coverage' => array(), 'numbers' => array(), 'posts' => '2026-11-28', 'db' => '4', 'locale' => 'en_US' );
iw_check( insightweb_cache_token_of( $parts ) === insightweb_cache_token_of( $parts ), 'cache token: the same data gives the same token' );
$p2 = $parts;
$p2['runs']['gsc']['ok'] = 2;
iw_check( insightweb_cache_token_of( $parts ) !== insightweb_cache_token_of( $p2 ), 'cache token: a new run changes it' );
iw_check( false === array_key_exists( 'version', $parts ) && false === strpos( implode( ' ', array_keys( insightweb_cache_token_parts() ) ), 'version' ) && false === strpos( implode( ' ', array_keys( insightweb_cache_token_parts() ) ), 'mtime' ), 'cache token: no plugin version and no file time in it, so an update does not drop the cache' );
// A cached box is worked out once per token; an uncached box every time.
$GLOBALS['iw_options'] = array();
$calls = 0;
$box   = function () use ( &$calls ) {
	++$calls;
	echo '<p>Sessions: ' . $calls . '</p>';
};
$first  = insightweb_box_blocks( 'ai', $box );
$second = insightweb_box_blocks( 'ai', $box );
iw_check( 1 === $calls && $first === $second && 'Sessions: 1' === $second[0]['text'], 'cache: the second view of a cached box does not run it again and draws the same parts' );
$GLOBALS['iw_options']['aw_si_runs'] = array( 'ga4' => array( 'ok' => 5 ) );
$third = insightweb_box_blocks( 'ai', $box );
iw_check( 2 === $calls && 'Sessions: 2' === $third[0]['text'], 'cache: after a run is logged the box is worked out again' );
insightweb_box_blocks( 'priorities', $box );
insightweb_box_blocks( 'priorities', $box );
iw_check( 4 === $calls && ! isset( $GLOBALS['iw_options'][ INSIGHTWEB_CACHE_PREFIX . 'box_priorities' ] ), 'cache: a keyword-table box is never cached, so priority edits show at once' );
iw_check( ! in_array( 'setup', insightweb_cache_boxes(), true ) && ! in_array( 'priorities', insightweb_cache_boxes(), true ), 'cache: the setup box (user dependent) and the keyword boxes are not in the cached list' );
insightweb_cache_flush();
iw_check( ! isset( $GLOBALS['iw_options'][ INSIGHTWEB_CACHE_PREFIX . 'box_ai' ] ), 'cache: flush forgets every entry (Delete data)' );
$GLOBALS['iw_options'] = array();

// The Dashboard's distinct counts: one scan for all windows gives the same figures as one query per window.
if ( extension_loaded( 'pdo_sqlite' ) ) {
	$pdo = new PDO( 'sqlite::memory:' );
	$pdo->exec( 'CREATE TABLE obs (src TEXT, metric TEXT, period TEXT, d TEXT, kw_id INT, page_key TEXT, impr INT)' );
	mt_srand( 11 );
	for ( $i = 0; $i < 6000; $i++ ) {
		$day = gmdate( 'Y-m-d', strtotime( '2026-11-20' ) - mt_rand( 0, 199 ) * 86400 );
		$pdo->exec( sprintf( "INSERT INTO obs VALUES ('gsc','%s','%s','%s',%d,'k%d',%d)", array( 'p', 'q', 'c' )[ $i % 3 ], 0 === $i % 40 ? 'month' : 'day', $day, mt_rand( 0, 400 ), mt_rand( 0, 400 ), mt_rand( 0, 4 ) ) );
	}
	$end  = new DateTimeImmutable( '2026-11-20' );
	$wins = array();
	foreach ( INSIGHTWEB_DASH_RANGES as $n ) {
		$wins[ 'now' . $n ]  = array( $end->modify( '-' . ( $n - 1 ) . ' days' )->format( 'Y-m-d' ), '2026-11-20' );
		$wins[ 'prev' . $n ] = array( $end->modify( '-' . ( 2 * $n - 1 ) . ' days' )->format( 'Y-m-d' ), $end->modify( '-' . $n . ' days' )->format( 'Y-m-d' ) );
	}
	foreach ( array( 'p' => 'page_key', 'q' => 'kw_id' ) as $metric => $col ) {
		list( $sel, $args ) = insightweb_dash_distinct_select( $col, $wins );
		$sql                = str_replace( '%s', '?', $sel );
		$st                 = $pdo->prepare( "SELECT {$sql} FROM obs WHERE src = 'gsc' AND metric = ? AND period = 'day' AND d BETWEEN ? AND ? AND impr > 0" );
		$st->execute( array_merge( $args, array( $metric, min( array_column( $wins, 0 ) ), max( array_column( $wins, 1 ) ) ) ) );
		$got = array_map( 'intval', $st->fetch( PDO::FETCH_NUM ) );
		$old = array();
		foreach ( $wins as $w ) { // the earlier code: one COUNT(DISTINCT col) per window
			$one = $pdo->prepare( "SELECT COUNT(DISTINCT {$col}) FROM obs WHERE src = 'gsc' AND metric = ? AND period = 'day' AND d BETWEEN ? AND ? AND impr > 0" );
			$one->execute( array( $metric, $w[0], $w[1] ) );
			$old[] = (int) $one->fetchColumn();
		}
		iw_check( $got === $old && array_sum( $old ) > 0, "dashboard distinct {$metric}: one scan for six windows equals six queries (" . implode( ',', $old ) . ')' );
	}
	list( $sel ) = insightweb_dash_distinct_select( 'name; DROP TABLE x', array( 'a' => array( '2026-01-01', '2026-01-02' ) ) );
	iw_check( false === strpos( $sel, 'DROP' ) && false !== strpos( $sel, 'page_key' ), 'dashboard distinct: only the two known columns are ever put in the query' );
}

exit( $GLOBALS['iw_fail'] );
