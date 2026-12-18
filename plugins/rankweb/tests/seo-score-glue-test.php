<?php
/**
 * The SEO Score glue (includes/modules/content-analysis/seo-score.php) with WordPress stood in by small stubs (owner rule:
 * no local WordPress): what is read from a post, which gate applies, what is stored, and how a source added through the
 * filters changes coverage. The model itself is tested in SeoScoreTest.php.
 *
 * Usage: php plugins/rankweb/tests/seo-score-glue-test.php
 *
 * @package rankweb
 */

// phpcs:disable -- a command-line test.

define( 'ABSPATH', __DIR__ . '/' );

class WP_Post {
	public $ID = 0;
	public $post_type = 'page';
	public $post_status = 'publish';
	public $post_password = '';
	public $post_content = '';
	public $post_name = '';
	public $post_title = '';
	public $mod = 0;
}

$GLOBALS['posts']   = array();
$GLOBALS['meta']    = array();
$GLOBALS['filters'] = array();
$GLOBALS['options'] = array();

function add_action() {}
function apply_filters( $tag, $value, ...$args ) {
	foreach ( $GLOBALS['filters'][ $tag ] ?? array() as $cb ) {
		$value = $cb( $value, ...$args );
	}
	return $value;
}
function get_post( $id ) { return $GLOBALS['posts'][ (int) $id ] ?? null; }
function get_post_meta( $id, $key, $single = false ) { return $GLOBALS['meta'][ $id ][ $key ] ?? ( $single ? '' : array() ); }
function update_post_meta( $id, $key, $v ) { $GLOBALS['meta'][ $id ][ $key ] = $v; return true; }
function delete_post_meta( $id, $key ) { unset( $GLOBALS['meta'][ $id ][ $key ] ); return true; }
function get_the_title( $id ) { return $GLOBALS['posts'][ $id ]->post_title; }
function strip_shortcodes( $s ) { return $s; }
function wp_slash( $v ) { return $v; }
function delete_transient( $k ) { unset( $GLOBALS['transients'][ $k ] ); return true; }
function get_transient( $k ) { return $GLOBALS['transients'][ $k ] ?? false; }
function set_transient( $k, $v, $t ) { $GLOBALS['transients'][ $k ] = $v; return true; }
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
function get_post_modified_time( $f, $gmt, $post ) { return $post->mod; }
function home_url( $p = '' ) { return 'https://example.org' . $p; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function get_permalink( $id ) { return 'https://example.org/' . $GLOBALS['posts'][ $id ]->post_name . '/'; }
function get_post_thumbnail_id( $id ) { return (int) ( $GLOBALS['meta'][ $id ]['_thumbnail_id'] ?? 0 ); }
function attachment_url_to_postid( $u ) { return 0; }
function wp_get_attachment_metadata( $id ) { return array( 'width' => 1200, 'height' => 630 ); }
function get_option( $k, $d = false ) { return $GLOBALS['options'][ $k ] ?? $d; }
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_is_post_revision() { return false; }
function wp_is_post_autosave() { return false; }
function rankweb_is_noindex_item( $id ) { return in_array( 'noindex', (array) ( $GLOBALS['meta'][ $id ]['rank_math_robots'] ?? array() ), true ); }
function rankweb_types_with( array $roles, array $plain ) { return $plain; }
function rankweb_schema_types() { return array( 'Article', 'WebPage' ); }
function __( $s ) { return $s; }

require dirname( __DIR__ ) . '/includes/modules/content-analysis/seo-score.php';

$fails = 0;
$n     = 0;
function t( $ok, $label ) {
	global $fails, $n;
	++$n;
	if ( ! $ok ) {
		++$fails;
		echo "FAIL: $label\n";
	}
}

function make( int $id, array $over = array(), array $meta = array() ): WP_Post {
	$p               = new WP_Post();
	$p->ID           = $id;
	$p->post_type    = 'page';
	$p->post_name    = 'help-a-stray-dog';
	$p->post_title   = 'How to help a stray dog in the monsoon season';
	$p->post_content = '<h2>Why a stray dog needs help</h2><p>Helping a stray dog starts with staying calm. ' . str_repeat( 'word ', 700 ) . '</p><img src="a.jpg" alt="A stray dog"><a href="/other/">more</a><a href="https://other.test/">source</a>';
	$p->mod          = time() - 30 * 86400;
	foreach ( $over as $k => $v ) {
		$p->$k = $v;
	}
	$GLOBALS['posts'][ $id ] = $p;
	$GLOBALS['meta'][ $id ]  = $meta + array(
		'rank_math_description'   => 'A short guide to keeping a stray dog safe and dry in the monsoon, with the first steps to take and who to call.',
		'rank_math_focus_keyword' => 'stray dog',
		'_rankweb_schema_type'    => 'Article',
		'_thumbnail_id'           => 7,
	);
	return $p;
}

make( 1 );
$r = rankweb_seo_score_compute( 1 );
t( 'scored' === $r['status'], 'a published page with its fields is scored' );
t( is_int( $r['score'] ) && $r['score'] >= 0 && $r['score'] <= 100, 'the score is a whole number from 0 to 100' );
t( is_int( $r['coverage'] ) && $r['coverage'] >= 60, 'coverage is at or above the 60% minimum' );
t( 100.0 === $r['checks']['C1']['title'] && 100.0 === $r['checks']['C1']['freshness'] && 100.0 === $r['checks']['C1']['share'], 'SEO-C1 reads title, freshness and share text from the page' );
t( 'missing' === $r['checks']['C2']['cwv'] && 'missing' === $r['checks']['C2']['indexed'], 'Core Web Vitals and indexed are Missing until a source supplies them' );
t( 'missing' === $r['checks']['C4']['not_orphan'], 'with no link audit run the link checks are Missing, not 0' );
t( array_unique( array_values( $r['checks']['C6'] ) ) === array( 'missing' ), 'SEO-C6 is Missing without an AI log' );
t( 'A' === $r['option'] && '2026-12-02' === $r['weights_version'], 'the approved option and the weights version are stored with the score' );

$s = rankweb_seo_score_store( 1 );
t( isset( $GLOBALS['meta'][1]['_rankweb_seo_score'] ) && json_decode( $GLOBALS['meta'][1]['_rankweb_seo_score'], true )['status'] === 'scored', 'the result is stored as JSON' );
t( $GLOBALS['meta'][1]['_rankweb_score'] === $s['score'], 'the integer the sidebar read is kept in step' );

// A source added through the filter raises coverage; Missing never lowers the score.
$before = $r['coverage'];
$GLOBALS['filters']['rankweb_seo_score_checks'][] = function ( $checks ) {
	$checks['C2']['cwv']     = 100.0;
	$checks['C2']['indexed'] = 100.0;
	return $checks;
};
$after = rankweb_seo_score_compute( 1 );
t( $after['coverage'] > $before, 'a source supplied through the filter raises coverage' );
$GLOBALS['filters']['rankweb_seo_score_checks'] = array();

// The weights option.
$GLOBALS['filters']['rankweb_seo_score_option'][] = fn() => 'B';
t( 'B' === rankweb_seo_score_compute( 1 )['option'], 'the filter can ask for Cohort B (for the weight check)' );
$GLOBALS['filters']['rankweb_seo_score_option'] = array();

// Gates.
make( 2, array(), array( 'rank_math_robots' => array( 'noindex' ) ) );
$g = rankweb_seo_score_store( 2 );
t( 'not_indexable' === $g['status'] && null === $g['score'], 'noindex shows "not indexable", no number' );
t( ! isset( $GLOBALS['meta'][2]['_rankweb_score'] ), 'a gated page keeps no number' );

make( 3, array( 'post_status' => 'draft' ) );
t( 'not_enough_data' === rankweb_seo_score_compute( 3 )['status'], 'a draft has no status read: not enough data' );

$GLOBALS['filters']['rankweb_seo_score_status'][] = fn() => 404;
t( 'not_indexable' === rankweb_seo_score_compute( 1 )['status'], 'a 404 is a gate' );
$GLOBALS['filters']['rankweb_seo_score_status'] = array( fn() => 301 );
t( 'redirects' === rankweb_seo_score_compute( 1 )['status'], 'a 301 is shown as a redirect, not scored' );
$GLOBALS['filters']['rankweb_seo_score_status'] = array( fn() => 410 );
t( 'removed' === rankweb_seo_score_compute( 1 )['status'], 'a 410 is shown as removed' );
$GLOBALS['filters']['rankweb_seo_score_status'] = array();

// robots.txt.
$GLOBALS['options']['blog_public'] = '1';
$GLOBALS['filters']['robots_txt'][] = fn( $t ) => $t . "Disallow: /help-a-stray-dog/\n";
t( 'not_indexable' === rankweb_seo_score_compute( 1 )['status'], 'a page blocked by robots.txt is a gate' );
$GLOBALS['filters']['robots_txt'] = array();

// The score is Missing-tolerant: an unknown post gives nothing.
t( null === rankweb_seo_score_compute( 99 ), 'an unknown post has no score' );

// The address check: the worst answer wins; an address nobody uses is not a problem.
$GLOBALS['options']['rankweb_host_check'] = array( 'rows' => array( array( 'verdict' => 'ok' ), array( 'verdict' => 'none' ), array( 'verdict' => 'duplicate' ) ) );
t( 'duplicate' === rankweb_seo_score_site_canonical(), 'the worst address verdict wins' );
$GLOBALS['options']['rankweb_host_check'] = array( 'rows' => array( array( 'verdict' => 'none' ) ) );
t( null === rankweb_seo_score_site_canonical(), 'no address answered: canonical is Missing' );

// Core Web Vitals and indexed from Search Insights' stored figures (supplied here through the reads filter).
$GLOBALS['filters']['rankweb_seo_score_reads'][] = fn( $r ) => array( 'lcp_ms' => 2000.0, 'inp_ms' => 300.0, 'cls' => 0.3, 'indexed' => false ) + $r;
$r2 = rankweb_seo_score_compute( 1 );
t( abs( $r2['checks']['C2']['cwv'] - 50.0 ) < 0.001, 'Core Web Vitals: LCP good (100), INP needs improvement (50), CLS poor (0) = 50' );
t( 0.0 === $r2['checks']['C2']['indexed'], 'not indexed is a fail (0), not Missing' );
$GLOBALS['filters']['rankweb_seo_score_reads'] = array( fn( $r ) => array( 'lcp_ms' => 2000.0, 'indexed' => true ) + $r );
$r3 = rankweb_seo_score_compute( 1 );
t( 'missing' === $r3['checks']['C2']['cwv'], 'one Web Vital not read: Missing, never a fail' );
t( 100.0 === $r3['checks']['C2']['indexed'], 'indexed is 100' );
$GLOBALS['filters']['rankweb_seo_score_reads'] = array();

// The real read of Search Insights' tables, with its functions and $wpdb stood in. Newest figure of a metric wins.
function insightweb_si_ready() { return ! empty( $GLOBALS['si_on'] ); }
function insightweb_si_object_path( $type, $id ) { return '/' . $GLOBALS['posts'][ $id ]->post_name . '/'; }
function insightweb_si_table( $n ) { return 'wp_insightweb_' . $n; }
function insightweb_si_index_states() { return array( '/help-a-stray-dog/' => array( true, 'Submitted and indexed', '2026-12-01' ) ); }
$GLOBALS['si_on'] = true;
$GLOBALS['wpdb'] = new class() {
	public function prepare( $q, ...$a ) { return $q; }
	public function get_results( $q ) {
		return array(
			(object) array( 'metric' => 'field-lcp-mobile', 'value' => '3000' ),
			(object) array( 'metric' => 'field-lcp-mobile', 'value' => '1000' ), // older, ignored
			(object) array( 'metric' => 'field-inp-mobile', 'value' => '150' ),
			(object) array( 'metric' => 'field-cls-mobile', 'value' => '0.05' ),
		);
	}
};
$rd = rankweb_seo_score_reads( 1 );
t( 3000.0 === $rd['lcp_ms'] && 150.0 === $rd['inp_ms'] && 0.05 === $rd['cls'] && true === $rd['indexed'], 'the reader takes the newest figure of each metric and the stored index state' );
t( abs( rankweb_seo_score_compute( 1 )['checks']['C2']['cwv'] - 83.33333 ) < 0.001, 'LCP 3 s (50), INP 150 ms (100), CLS 0.05 (100) = 83' );
$GLOBALS['si_on'] = false;
t( null === rankweb_seo_score_reads( 1 )['lcp_ms'], 'Search Insights not ready: Missing, nothing read' );

// Redirects, removed pages, the sitemap and the viewport cache.
class RankWeb_Post_Overrides {
	const KEYS = array( 'redirect' => '_rankweb_redirect' );
	public static function redirect_to( $t, $cur ) { return $t === $cur ? '' : $t; }
}
$GLOBALS['meta'][1]['_rankweb_redirect'] = 'https://example.org/new/';
t( 'redirects' === rankweb_seo_score_compute( 1 )['status'], 'an item with its own redirect address shows "redirects", not a score' );
unset( $GLOBALS['meta'][1]['_rankweb_redirect'] );
function rankweb_redirect_store() { return 'native'; }
function rankweb_redirect_resolve_uri( $uri ) { return $GLOBALS['hit'] ?? array( 'result' => 'none' ); }
$GLOBALS['hit'] = array( 'result' => 'redirect', 'code' => 302 );
t( 'redirects' === rankweb_seo_score_compute( 1 )['status'], 'a native 302 rule shows "redirects"' );
$GLOBALS['hit'] = array( 'result' => 'gone', 'code' => 410 );
t( 'removed' === rankweb_seo_score_compute( 1 )['status'], 'a native gone rule shows "removed"' );
$GLOBALS['hit'] = array( 'result' => 'gone', 'code' => 451 );
t( 'not_indexable' === rankweb_seo_score_compute( 1 )['status'], 'a native 451 rule is kept as 451 (an error), not shown as removed' );
$GLOBALS['hit'] = array( 'result' => 'none' );
t( 'scored' === rankweb_seo_score_compute( 1 )['status'], 'no rule: scored' );
t( 100.0 === rankweb_seo_score_compute( 1 )['checks']['C2']['sitemap'], 'sitemap: a published public page without Rank Math is in it' );
$GLOBALS['filters']['rankweb_seo_score_in_sitemap'][] = fn() => false;
t( 0.0 === rankweb_seo_score_compute( 1 )['checks']['C2']['sitemap'], 'a source that says the page is left out of the sitemap gives 0' );
$GLOBALS['filters']['rankweb_seo_score_in_sitemap'] = array();
$GLOBALS['transients']['rankweb_seo_score_viewport'] = 'no';
t( 50.0 === rankweb_seo_score_compute( 1 )['checks']['C2']['https_mobile'], 'viewport cached as absent: 50' );
unset( $GLOBALS['transients']['rankweb_seo_score_viewport'] );
t( 'missing' === rankweb_seo_score_compute( 1 )['checks']['C2']['https_mobile'], 'viewport not fetched yet: Missing, nothing fetched inside the save' );

// Images and the viewport tag.
$GLOBALS['filters']['rankweb_seo_score_viewport'][] = fn() => true;
$r4 = rankweb_seo_score_compute( 1 );
t( 100.0 === $r4['checks']['C2']['https_mobile'], 'https and a viewport tag: 100' );
t( 0.0 === $r4['checks']['C2']['images'], 'an image with no width and height fails the images check' );
$GLOBALS['filters']['rankweb_seo_score_viewport'] = array( fn() => false );
t( 50.0 === rankweb_seo_score_compute( 1 )['checks']['C2']['https_mobile'], 'no viewport tag: 50' );
$GLOBALS['filters']['rankweb_seo_score_viewport'] = array();

// The post-list cell (bulk-edit.php) reads what was stored.
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
require dirname( __DIR__ ) . '/includes/modules/bulk/bulk-edit.php';
ob_start();
rankweb_seo_score_cell( 1 );
$cell = ob_get_clean();
t( false !== strpos( $cell, '/ 100' ) && false !== strpos( $cell, 'coverage' ), 'the list cell shows the score and its coverage' );
ob_start();
rankweb_seo_score_cell( 2 );
$cell = ob_get_clean();
t( false !== strpos( $cell, 'Not indexable' ) && false === strpos( $cell, '/ 100' ), 'a gated item shows the reason, no number' );
ob_start();
rankweb_seo_score_cell( 3 );
t( '' === ob_get_clean(), 'an item never scored shows nothing (no number made up)' );

// With Rank Math building the sitemap, RankWeb cannot read its exclusions: Missing, never a guess.
define( 'RANK_MATH_VERSION', '1.0' );
t( 'missing' === rankweb_seo_score_compute( 1 )['checks']['C2']['sitemap'], 'sitemap with Rank Math active and no source: Missing' );

// The site average for the navigation bar reads the stored numbers only.
$GLOBALS['wpdb'] = new class() {
	public $postmeta = 'wp_postmeta';
	public $posts = 'wp_posts';
	public function prepare( $q, ...$a ) { return $q; }
	public function get_row( $q ) { return (object) array( 'avg_score' => '72.5', 'n' => '4' ); }
};
unset( $GLOBALS['transients']['rankweb_seo_score_site'] );
$site = rankweb_seo_score_site();
t( 73 === $site['score'] && 4 === $site['count'], 'site average 72.5 over 4 items shows 73 (half up)' );
t( 'rankweb_seo_score_site' !== '' && isset( $GLOBALS['transients']['rankweb_seo_score_site'] ), 'the average is kept for an hour' );
rankweb_seo_score_store( 1 );
t( ! isset( $GLOBALS['transients']['rankweb_seo_score_site'] ) || false === ( $GLOBALS['transients']['rankweb_seo_score_site'] ?? false ), 'storing a score drops the kept average' );
t( isset( $GLOBALS['meta'][1]['_rankweb_seo_score_n'] ), 'a scored item keeps its number for the average' );

// The Cohort B setting.
define( 'RANKWEB_SEO_SCORE_COHORT_B', 1 );
t( 'B' === rankweb_seo_score_option(), 'the setting turns Cohort B on' );
t( 'B' === rankweb_seo_score_compute( 1 )['option'], 'and the stored result says which weights were used' );

echo $fails ? "$fails of $n checks failed\n" : "all $n checks passed\n";
exit( $fails ? 1 : 0 );
