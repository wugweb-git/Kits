<?php
/**
 * The SEO Score screen (admin/pages/score.php): the site figures, the six parts, the ten lowest pages, every page with its
 * parts as tooltips, and the empty state. Runs the shipped functions with WordPress stubbed; no database.
 *
 * Run: php plugins/rankweb/tests/seo-score-screen-test.php
 *
 * @package rankweb
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );

function __( $s ) { return $s; }
function _n( $a, $b, $n ) { return 1 === (int) $n ? $a : $b; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $s ) { return esc_html( $s ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function number_format_i18n( $n ) { return number_format( (float) $n ); }
function admin_url( $p = '' ) { return 'https://site.test/wp-admin/' . $p; }
function add_query_arg( $k, $v, $url ) { return $url . '?' . $k . '=' . $v; }
function get_edit_post_link( $id ) { return 'https://site.test/wp-admin/post.php?post=' . (int) $id . '&action=edit'; }
function apply_filters( $hook, $v ) { return $v; }
function rankweb_icon( $name ) { return '<svg class="rankweb-ico rankweb-ico--' . $name . '" aria-hidden="true"></svg>'; }
function rankweb_seo_score_rows() { return $GLOBALS['ROWS']; }

/** Copy one function's source out of a file, so the test runs the code that ships. */
function score_load( string $file, array $names ): void {
	$src = file_get_contents( $file );
	foreach ( $names as $fn ) {
		if ( ! preg_match( '/\nfunction ' . $fn . '\(.*?\n}\n/s', $src, $m ) ) {
			throw new RuntimeException( "missing $fn in $file" );
		}
		eval( $m[0] );
	}
}
$root = dirname( __DIR__ );
require $root . '/includes/modules/content-analysis/class-rankweb-seo-score.php';
score_load( $root . '/includes/modules/content-analysis/seo-score.php', array( 'rankweb_seo_score_option' ) );
score_load( $root . '/admin/tabs.php', array( 'rankweb_ui_url' ) );
score_load( $root . '/admin/components.php', array( 'rankweb_h', 'rankweb_pill', 'rankweb_state_icon', 'rankweb_state', 'rankweb_ring', 'rankweb_score_level', 'rankweb_ring_band', 'rankweb_why', 'rankweb_kpi' ) );
if ( ! function_exists( 'add_action' ) ) { function add_action() {} }
require $root . '/admin/pages/score.php';

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

/** A stored result as RankWeb_Seo_Score::page() keeps it. */
function score_res( ?int $score, string $status = 'scored', array $flags = array(), array $parts = array() ): array {
	$cohorts = array();
	$checks  = array();
	foreach ( $parts as $c => $p ) {
		$cohorts[ $c ] = array( 'score' => $p[0], 'coverage' => 100 );
		$checks[ $c ]  = $p[1];
	}
	return array( 'score' => $score, 'status' => $status, 'coverage' => null === $score ? 40 : 80, 'flags' => $flags, 'cohorts' => $cohorts, 'checks' => $checks, 'governance' => array( 'score' => null ) );
}

$GLOBALS['ROWS'] = array(
	array( 'id' => 1, 'title' => 'Home', 'type' => 'page', 'res' => score_res( 40, 'scored', array( 'not_indexed' ), array( 'C1' => array( 20, array( 'title' => 0, 'description' => 'missing', 'length' => 100 ) ), 'C2' => array( 70, array( 'cwv' => 'na' ) ) ) ) ),
	array( 'id' => 2, 'title' => 'Services <b>', 'type' => 'page', 'res' => score_res( 90, 'scored', array(), array( 'C1' => array( 90, array( 'title' => 100 ) ), 'C2' => array( 90, array( 'cwv' => 100 ) ) ) ) ),
	array( 'id' => 3, 'title' => 'Thin', 'type' => 'post', 'res' => score_res( null, 'not_enough_data' ) ),
	array( 'id' => 4, 'title' => 'Hidden', 'type' => 'post', 'res' => score_res( null, 'not_indexable' ) ),
	array( 'id' => 5, 'title' => 'New', 'type' => 'post', 'res' => null ),
);

// The summary.
$sum = rankweb_score_summary( $GLOBALS['ROWS'] );
t( 65 === $sum['avg'], 'the site score is the mean of the scored pages (40 and 90 → 65)' );
t( 2 === count( $sum['scored'] ) && 2 === count( $sum['other'] ) && 1 === $sum['unscored'], 'scored, unscored and the rest are counted apart' );
t( 1 === $sum['not_indexed'], 'the not-indexed flag is counted' );
t( 40 === (int) $sum['scored'][0]['res']['score'], 'scored pages are lowest first' );
t( 55 === $sum['parts']['C1']['avg'] && 2 === $sum['parts']['C1']['n'] && null === $sum['parts']['C3']['avg'], 'each part has its site average and its page count; a part with no data has none' );

// The checks sentence.
$s = rankweb_score_checks_sentence( array( 'title' => 0, 'description' => 'missing', 'cwv' => 'na', 'length' => 100 ) );
t( 'Title 0 · Description no data · Core Web Vitals does not apply · Length 100' === $s, 'a part\'s tooltip names each check with its value, no data, or does not apply' );

// Accessibility is stored as one figure with no separate checks: its tooltip says where it comes from, not "no data".
$c3 = score_res( 70 );
$c3['cohorts']['C3'] = array( 'score' => 92, 'coverage' => 100 );
t( false !== strpos( rankweb_score_part_sentence( $c3, 'C3' ), 'Accessibility Checker' ) && 'No data for this part yet.' === rankweb_score_part_sentence( $c3, 'C4' ), 'the Accessibility tooltip names its source; a part with nothing says no data' );

// The page.
ob_start();
rankweb_page_score();
$html = (string) ob_get_clean();
t( false !== strpos( $html, 'SEO Score %1$d out of 100' ) || false !== strpos( $html, 'SEO Score 65 out of 100' ), 'the site score ring carries the score in its name' );
$parts_ok = true;
foreach ( rankweb_score_parts() as $c => $p ) {
	$parts_ok = $parts_ok && false !== strpos( $html, '<tr><th scope="row"><span class="rankweb-why" tabindex="0" title="' . esc_attr( $p[1] ) . '"><strong>' . esc_html( $p[0] ) . '</strong>' );
}
t( $parts_ok, 'each of the six parts explains itself on hover or focus' );
t( false !== strpos( $html, 'title="Title 0 · Description no data · Length 100 · coverage 100%"' ), 'a page\'s part cell shows its checks and coverage as a tooltip' );
t( false !== strpos( $html, 'Services &lt;b&gt;' ) && false === strpos( $html, 'Services <b>' ), 'page titles are escaped' );
t( false !== strpos( $html, 'href="https://site.test/wp-admin/post.php?post=1&amp;action=edit"' ), 'each page links to its editor' );
t( false !== strpos( $html, 'Not enough data</td>' ) && false !== strpos( $html, 'Not indexable</td>' ), 'a page with no number shows its reason' );
t( false !== strpos( $html, 'Not indexed by Google' ), 'the not-indexed flag shows as a pill' );
t( false !== strpos( $html, '1 published page has no score yet' ), 'pages never scored are counted under the cards' );
t( 1 === preg_match( '#The 10 lowest pages.*?post=1&amp;action=edit.*?post=2&amp;action=edit#s', $html ), 'the lowest pages list starts with the lowest' );
t( substr_count( $html, '<table' ) === 3 && substr_count( $html, '<th scope="col">' ) > 0, 'three tables: the parts, the lowest pages, every page' );

// Nothing stored yet.
$GLOBALS['ROWS'] = array( array( 'id' => 9, 'title' => 'X', 'type' => 'post', 'res' => null ) );
ob_start();
rankweb_page_score();
$empty = (string) ob_get_clean();
t( false !== strpos( $empty, 'No page scored yet' ) && false === strpos( $empty, '<table' ), 'with nothing scored the screen says so and draws no tables' );

echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
