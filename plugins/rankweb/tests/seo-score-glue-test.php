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
	public $post_author = 0;
}

$GLOBALS['posts']   = array();
$GLOBALS['meta']    = array();
$GLOBALS['filters'] = array();
$GLOBALS['options'] = array();

function add_action() {}
function add_filter( $tag, $cb, $prio = 10, $args = 1 ) { $GLOBALS['filters'][ $tag ][] = $cb; return true; }
function metadata_exists( $type, $id, $key ) { return isset( $GLOBALS['meta'][ $id ][ $key ] ); }
function get_userdata( $id ) { return $GLOBALS['users'][ $id ] ?? false; }
function get_post_time( $f, $gmt, $post ) { return $post->mod; }
function get_current_blog_id() { return 1; }
/** A stand-in for $wpdb's reads used by the SEO Score (Accessibility Checker table, AI log count); tests replace it. */
class Rw_Fake_Db {
	public $prefix   = 'wp_';
	public $postmeta = 'wp_postmeta';
	public $posts    = 'wp_posts';
	public $tables   = array();
	public $var      = null;
	public $col      = array();
	public function prepare( $q, ...$a ) { return vsprintf( str_replace( array( '%i', '%d', '%s' ), array( '%s', '%s', "'%s'" ), $q ), $a ); }
	public function esc_like( $s ) { return $s; }
	public $shows    = 0;
	public function get_var( $q ) {
		if ( 0 === strpos( $q, 'SHOW TABLES' ) ) {
			++$this->shows;
			foreach ( $this->tables as $t ) {
				if ( false !== strpos( $q, $t ) ) {
					return $t;
				}
			}
			return null;
		}
		return $this->var;
	}
	public function get_col( $q ) { return $this->col; }
	public function get_results( $q ) { return array(); }
	public function get_row( $q ) { return null; }
}
$GLOBALS['wpdb'] = new Rw_Fake_Db();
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
function get_post_custom_keys( $id ) { return array_keys( $GLOBALS['meta'][ $id ] ?? array() ); }
function has_blocks( $c ) { return false !== strpos( (string) $c, '<!-- wp:' ); }
function do_blocks( $c ) { return (string) preg_replace_callback( '#<!-- wp:pattern \{"slug":"([a-z-]+)"\} /-->#', fn( $m ) => $GLOBALS['patterns'][ $m[1] ] ?? '', (string) $c ); }
function wp_cache_get( $k, $g = '' ) { return $GLOBALS['wpcache'][ $g ][ $k ] ?? false; }
function wp_cache_set( $k, $v, $g = '', $t = 0 ) { $GLOBALS['wpcache'][ $g ][ $k ] = $v; return true; }
function wp_cache_add_non_persistent_groups( $groups ) { $GLOBALS['wpcache_np'] = array_merge( $GLOBALS['wpcache_np'] ?? array(), (array) $groups ); }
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
t( null === $r['governance']['score'] && array() === $r['flags'], 'no AI log: no Governance figure; no flag' );
t( 'missing' === $r['checks']['C5']['ai_summary'] && 'missing' === $r['checks']['C5']['takeaways'] && 'missing' === $r['checks']['C5']['citability'] && 'missing' === $r['checks']['C5']['aeo'], 'SEO-C5 fields not named or stored: Missing' );
t( null === $r['cohorts']['C3']['score'], 'no Accessibility Checker table: SEO-C3 Missing' );
t( 'A' === $r['option'] && '2026-12-18' === $r['weights_version'], 'the approved option and the weights version are stored with the score' );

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

// S2: Google says not indexed: still scored, with the flag beside it.
$GLOBALS['filters']['rankweb_seo_score_reads'][] = function ( $out ) {
	$out['indexed'] = false;
	return $out;
};
$ni = rankweb_seo_score_compute( 1 );
t( 'scored' === $ni['status'] && array( 'not_indexed' ) === $ni['flags'], 'not indexed by Google: scored, flagged beside the score' );
$GLOBALS['filters']['rankweb_seo_score_reads'] = array();

// S1: with no SEO-C2 data the page is "not enough data", whatever the page coverage.
$GLOBALS['filters']['rankweb_seo_score_checks'][] = function ( $checks ) {
	foreach ( $checks['C2'] as $k => $v ) {
		$checks['C2'][ $k ] = 'missing';
	}
	return $checks;
};
t( 'not_enough_data' === rankweb_seo_score_compute( 1 )['status'], 'no SEO-C2 data: not enough data (S1)' );
$GLOBALS['filters']['rankweb_seo_score_checks'] = array();

// SEO-C5 from the fields the settings name, and stored citability and AEO results.
define( 'RANKWEB_SEO_SCORE_SUMMARY_META', array( 'site_summary', 'site_cs_summary' ) );
define( 'RANKWEB_SEO_SCORE_TAKEAWAYS_META', array( 'site_takeaways' ) );
$GLOBALS['meta'][1]['site_cs_summary']     = trim( str_repeat( 'summary ', 50 ) );
$GLOBALS['meta'][1]['site_takeaways']      = array( 'One', 'Two', array( 'row' => 'x' ), 'Three' );
$GLOBALS['meta'][1]['_rankweb_citability'] = '64';
$GLOBALS['meta'][1]['_rankweb_aeo']        = '80';
$c5 = rankweb_seo_score_compute( 1 )['checks']['C5'];
t( 100.0 === $c5['ai_summary'], 'the first filled summary field is read: 50 words, 100' );
t( 100.0 === $c5['takeaways'], 'three takeaways, one per line: 100' );
t( 64.0 === $c5['citability'] && 80.0 === $c5['aeo'], 'stored citability and AEO results are read as they are' );
make( 4 );
$c5b = rankweb_seo_score_compute( 4 )['checks']['C5'];
t( 0.0 === $c5b['ai_summary'] && 0.0 === $c5b['takeaways'], 'fields named but empty on this item: 0' );
unset( $GLOBALS['meta'][1]['site_cs_summary'], $GLOBALS['meta'][1]['site_takeaways'], $GLOBALS['meta'][1]['_rankweb_citability'], $GLOBALS['meta'][1]['_rankweb_aeo'] );

// SEO-C3 from the Accessibility Checker table, scanned after the last change (the plugin's _edac_post_checked_js).
$GLOBALS['wpdb']->tables = array( 'wp_accessibility_checker' );
$GLOBALS['wpcache']      = array(); // a new request, on a site with the plugin.
$GLOBALS['wpdb']->shows  = 0;
$GLOBALS['wpdb']->col    = array( 'img_alt_missing', 'color_contrast_failure' );
$never = rankweb_seo_score_compute( 1 )['cohorts']['C3'];
t( null === $never['score'] && 0 === $never['coverage'], 'plugin present, never scanned: Missing (coverage 0), not "does not apply"' );
$GLOBALS['meta'][1]['_edac_post_checked_js'] = $GLOBALS['posts'][1]->mod + 60;
$c3 = rankweb_seo_score_compute( 1 )['cohorts']['C3'];
t( 93 === $c3['score'] && 100 === $c3['coverage'], 'Accessibility Checker issues read: the worked example, 93' );
$GLOBALS['meta'][1]['_edac_post_checked_js'] = $GLOBALS['posts'][1]->mod - 60;
$stale = rankweb_seo_score_compute( 1 )['cohorts']['C3'];
t( null === $stale['score'] && 0 === $stale['coverage'], 'a scan older than the last change is stale: Missing (coverage 0)' );
t( in_array( 'rankweb_seo_score_tables', $GLOBALS['wpcache_np'] ?? array(), true ), 'the table answer is never kept in a persistent object cache, so a plugin installed later is seen on the next request' );
t( 1 === $GLOBALS['wpdb']->shows, 'the table is looked for once a request, not once per item (' . $GLOBALS['wpdb']->shows . ' looks for 3 scores)' );
$GLOBALS['meta'][1]['_edac_post_checked_js'] = $GLOBALS['posts'][1]->mod + 60;
$GLOBALS['wpdb']->tables = array();
$GLOBALS['wpcache']      = array(); // a new request on a site without the plugin.
t( null === rankweb_seo_score_compute( 1 )['cohorts']['C3']['coverage'], 'no table: the plugin is not on the site, SEO-C3 does not apply' );
unset( $GLOBALS['meta'][1]['_edac_post_checked_js'] );
$GLOBALS['wpdb']->col = array();

// SEO-C6 from the AI log: the Governance figure, not in the score.
$plain = rankweb_seo_score_compute( 1 );
$GLOBALS['transients']['rankweb_seo_score_ai_log'] = 'yes';
t( array_unique( array_values( rankweb_seo_score_compute( 1 )['checks']['C6'] ) ) === array( 'na' ), 'AI log readable, item has no AI-written field: not applicable' );
$GLOBALS['users'][1]                         = (object) array( 'display_name' => 'Asha Rao', 'user_login' => 'asha', 'description' => 'Editor.' );
$GLOBALS['posts'][1]->post_author            = 1;
$GLOBALS['meta'][1]['_sourceweb_ai_log']     = '{"fields":["summary","title"]}';
$GLOBALS['meta'][1]['_sourceweb_ai_review']  = '{"reviewed":true,"date":"2020-01-01"}';
$GLOBALS['meta'][1]['_sourceweb_ai_disclosure'] = 'Parts of this item were drafted with AI.';
$gv = rankweb_seo_score_compute( 1 );
t( 100.0 === $gv['checks']['C6']['review'] && 100.0 === $gv['checks']['C6']['disclosure'] && 100.0 === $gv['checks']['C6']['author'] && 100.0 === $gv['checks']['C6']['scale'], 'reviewed before publishing, disclosed, real author' );
t( 100 === $gv['governance']['score'], 'Governance figure 100 from the checks with data' );
t( $plain['score'] === $gv['score'] && $plain['coverage'] === $gv['coverage'], 'SEO-C6 does not move the SEO Score (S5)' );
$GLOBALS['meta'][1]['_sourceweb_ai_log'] = '["title"]';
t( 100.0 === rankweb_seo_score_compute( 1 )['checks']['C6']['review'], 'an AI log written as a list of field names counts' );
$GLOBALS['meta'][1]['_sourceweb_ai_review'] = '{"date":"2020-01-01"}';
t( 'missing' === rankweb_seo_score_compute( 1 )['checks']['C6']['review'], 'a review record that does not say reviewed or not: Missing' );
$GLOBALS['meta'][1]['_sourceweb_ai_review'] = 'no';
t( 0.0 === rankweb_seo_score_compute( 1 )['checks']['C6']['review'], 'not reviewed: 0' );
rankweb_seo_score_store( 1 );
unset( $GLOBALS['meta'][1]['_sourceweb_ai_log'], $GLOBALS['meta'][1]['_sourceweb_ai_review'], $GLOBALS['meta'][1]['_sourceweb_ai_disclosure'] );
$GLOBALS['transients']['rankweb_seo_score_ai_log'] = 'no';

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
$GLOBALS['wpdb'] = new class() extends Rw_Fake_Db {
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
t( false !== strpos( $cell, 'Governance' ), 'the list cell shows the Governance figure beside the score' );
$saved = json_decode( $GLOBALS['meta'][1]['_rankweb_seo_score'], true );
$saved['flags'] = array( 'not_indexed' );
$GLOBALS['meta'][1]['_rankweb_seo_score'] = json_encode( $saved );
ob_start();
rankweb_seo_score_cell( 1 );
t( false !== strpos( ob_get_clean(), 'Not indexed by Google' ), 'the list cell shows the not-indexed flag (S2)' );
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

// Schema that Rank Math prints (19 Dec 2026): before, only RankWeb's own field was read, so every such page scored 0 here.
make( 5, array(), array( '_rankweb_schema_type' => '', 'rank_math_schema_WebPage' => 'a', 'rank_math_schema_Service' => 'b' ) );
$sd = rankweb_seo_score_compute( 5 )['checks'];
t( 100.0 === (float) $sd['C2']['structured_data'] && 100.0 === (float) $sd['C5']['schema_type'], "Rank Math's own schema on the item counts (Service over WebPage)" );
make( 6, array(), array( '_rankweb_schema_type' => '' ) );
$GLOBALS['options']['rank-math-options-titles'] = array( 'pt_page_default_rich_snippet' => 'service' );
t( 100.0 === (float) rankweb_seo_score_compute( 6 )['checks']['C2']['structured_data'], "no schema on the item: Rank Math's default for the post type counts" );
$GLOBALS['options']['rank-math-options-titles'] = array( 'pt_page_default_rich_snippet' => 'off' );
t( 0.0 === (float) rankweb_seo_score_compute( 6 )['checks']['C2']['structured_data'], "Rank Math's default off and nothing on the item: 0" );
make( 6, array(), array( '_rankweb_schema_type' => '', 'rank_math_schema_FAQPage' => 'a' ) );
t( 0.0 === (float) rankweb_seo_score_compute( 6 )['checks']['C2']['structured_data'], 'only a FAQPage (a retired rich result): 0' );
unset( $GLOBALS['options']['rank-math-options-titles'] );

// A page made of a pattern is read with the pattern's text (19 Dec 2026): before, its stored comment counted 0 words.
$GLOBALS['patterns']['landing'] = '<h2>Why a stray dog needs help</h2><p>Helping a stray dog starts with staying calm. ' . str_repeat( 'word ', 700 ) . '</p>';
make( 7, array( 'post_content' => '<!-- wp:pattern {"slug":"landing"} /-->' ) );
$pc = rankweb_seo_score_compute( 7 )['checks']['C1'];
t( (float) $pc['length'] > 0 && (float) $pc['kw_early_body'] > 0, 'a pattern page is read with its text: length and keyword in the body count' );

// The site average for the navigation bar reads the stored numbers only.
$GLOBALS['wpdb'] = new class() extends Rw_Fake_Db {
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

// RankWeb's own robots, schema and share fields count only when RankWeb writes the head; under Rank Math they are never printed.
function rankweb_prints_head() { return ! empty( $GLOBALS['own_head'] ); }
$GLOBALS['meta'][1]['_rankweb_nosnippet']   = '1';
$GLOBALS['meta'][1]['_rankweb_schema_type'] = 'NotAType';
$GLOBALS['own_head'] = false;
$r = rankweb_seo_score_compute( 1 );
t( 100.0 === (float) $r['checks']['C5']['snippet'], 'under Rank Math, RankWeb\'s own nosnippet is not counted (it is never printed)' );
t( 'NotAType' !== rankweb_seo_score_schema_type( $GLOBALS['posts'][1] )['type'], 'under Rank Math, RankWeb\'s own schema type is not read' );
$GLOBALS['own_head'] = true;
$r = rankweb_seo_score_compute( 1 );
t( 0.0 === (float) $r['checks']['C5']['snippet'], 'when RankWeb writes the head, its nosnippet is counted' );
t( 'NotAType' === rankweb_seo_score_schema_type( $GLOBALS['posts'][1] )['type'], 'when RankWeb writes the head, its schema type is read' );
$GLOBALS['own_head'] = false;
unset( $GLOBALS['meta'][1]['_rankweb_nosnippet'], $GLOBALS['meta'][1]['_rankweb_schema_type'] );

// A save scores from the saved content; only the background rescore fetches the page as visitors see it.
$GLOBALS['fetches'] = 0;
function rankweb_seo_analysis_content( $post ) { $GLOBALS['fetches'] = ( $GLOBALS['fetches'] ?? 0 ) + 1; return ''; }
rankweb_seo_score_quick( true );
rankweb_seo_score_compute( 1 );
rankweb_seo_score_quick( false );
t( 0 === $GLOBALS['fetches'], 'while saving, the score does not fetch the page' );
rankweb_seo_score_compute( 1 );
t( 1 === $GLOBALS['fetches'], 'the background rescore reads the page as visitors see it' );
t( false === rankweb_seo_score_quick(), 'the quick mode is off again after a save' );

// Score all: every published page of the scored types, five a batch, by a chain of scheduled events.
function update_option( $k, $v, $a = null ) { $GLOBALS['options'][ $k ] = $v; return true; }
function wp_next_scheduled( $h, $a = array() ) { return false; }
function wp_schedule_single_event( $t, $h, $a = array() ) { $GLOBALS['scheduled'][] = $h; return true; }
$GLOBALS['transients']['rankweb_seo_score_rows'] = array_map( static fn( $i ) => array( 'id' => 1, 'title' => 't' . $i, 'type' => 'page', 'res' => null ), range( 1, 23 ) );
$GLOBALS['scheduled'] = array();
t( 23 === rankweb_seo_score_start_all() && rankweb_seo_score_running(), 'Score all lists every page and starts a run' );
t( 0 === rankweb_seo_score_start_all(), 'a second Score all while one runs starts nothing' );
rankweb_seo_score_batch();
t( 5 === rankweb_seo_score_run()['done'] && in_array( 'rankweb_seo_score_batch', $GLOBALS['scheduled'], true ), 'a batch scores five and schedules the next' );
for ( $i = 0; $i < 4; $i++ ) {
	rankweb_seo_score_batch();
}
$run = rankweb_seo_score_run();
t( 23 === $run['done'] && ! empty( $run['finished'] ) && array() === $run['ids'] && ! rankweb_seo_score_running(), 'the last batch finishes the run and drops the list' );
unset( $GLOBALS['transients']['rankweb_seo_score_rows'] );

// The Cohort B setting.
define( 'RANKWEB_SEO_SCORE_COHORT_B', 1 );
t( 'B' === rankweb_seo_score_option(), 'the setting turns Cohort B on' );
t( 'B' === rankweb_seo_score_compute( 1 )['option'], 'and the stored result says which weights were used' );

echo $fails ? "$fails of $n checks failed\n" : "all $n checks passed\n";
exit( $fails ? 1 : 0 );
