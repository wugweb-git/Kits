<?php
/**
 * Keywords → Sourcing keywords on a throwaway WordPress with InsightWeb active: the sub-tab renders with SourceWeb absent (no rows: one plain
 * empty state, no table, no bulk bar) and with SourceWeb's function present (its report's sourcing-role keywords, never InsightWeb's own role bits) (counts, Search
 * column, the News/Library split as a tooltip); the old address tab=sourcing lands on the sub-tab; the bar holds eleven items (including Ads) and no
 * top-level sourcing item; the page prints no PHP notice. Made-up data only.
 *
 * RUN ON A THROWAWAY INSTALL ONLY: it deletes every keyword and observation.
 *   wp eval-file plugins/insightweb/tests/sourcing-keywords-wp-test.php
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.DB, PluginCheck.Security.DirectDB -- a command-line test runner.

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'insightweb_si_compute' ) ) {
	fwrite( STDOUT, "FAIL setup: run with wp eval-file, on a throwaway install with InsightWeb active.\n" );
	exit( 1 );
}
$fail = 0;
$ok   = function ( $cond, $name ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};
global $wpdb;
insightweb_si_install();
insightweb_kw_install();
wp_set_current_user( 1 );
$K = insightweb_si_table( 'keywords' );
$O = insightweb_si_table( 'obs' );
$wpdb->query( "DELETE FROM {$K}" );
$wpdb->query( "DELETE FROM {$O}" );
$now = current_time( 'mysql' );
foreach ( array( 'Topic Word' => 40, 'Quiet Word' => 0, 'Book' => 7 ) as $label => $impr ) {
	$wpdb->insert( $K, array( 'norm' => insightweb_si_norm( $label ), 'label' => $label, 'roles' => 1, 'impr28' => $impr, 'created' => $now, 'updated' => $now ) );
}
$wpdb->insert( $K, array( 'norm' => 'not sourcing', 'label' => 'Not Sourcing', 'roles' => 4, 'impr28' => 99, 'created' => $now, 'updated' => $now ) );
$wpdb->insert( $K, array( 'norm' => 'canned word', 'label' => 'Canned Word', 'roles' => 16, 'impr28' => 900, 'created' => $now, 'updated' => $now ) ); // role bits, no SourceWeb record
require_once ABSPATH . 'wp-admin/includes/template.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
require_once ABSPATH . 'wp-admin/includes/screen.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
set_current_screen( 'toplevel_page_insightweb' );
require_once INSIGHTWEB_DIR . 'admin/tables/class-insightweb-sourcing-table.php';
require_once INSIGHTWEB_DIR . 'admin/tables/class-insightweb-keywords-table.php'; // loaded on admin_init in a real request

$render = function ( array $get ) {
	$_GET     = $get;
	$_REQUEST = $get; // a real request fills both; the list table reads the search and the page number from $_REQUEST
	ob_start();
	insightweb_page_keywords();
	return (string) ob_get_clean();
};

// SourceWeb absent.
$ok( ! function_exists( 'sourceweb_sourcing_kw_report' ), 'precondition: SourceWeb is not loaded in this run' );
$html = $render( array( 'page' => INSIGHTWEB_SI_SLUG, 'tab' => 'keywords', 'sub' => 'sourcing' ) );
$ok( false !== strpos( $html, 'insightweb-subtabs' ) && false !== strpos( $html, 'Sourcing keywords' ), 'the sub-tab strip shows' );
$ok( false !== strpos( $html, 'It needs SourceWeb active here.' ), 'SourceWeb absent: one plain empty state says what the tab is for and that it needs SourceWeb' );
$ok( false === strpos( $html, 'Topic Word' ) && false === strpos( $html, 'Quiet Word' ) && false === strpos( $html, 'Not Sourcing' ) && false === strpos( $html, 'Canned Word' ), 'SourceWeb absent: none of InsightWeb\'s keywords is listed, whatever role bits they carry' );
$ok( false === strpos( $html, 'wp-list-table' ) && false === strpos( $html, 'name="sk[]"' ) && false === strpos( $html, 'value="export_csv"' ) && false === strpos( $html, 'name="s"' ), 'SourceWeb absent: no table, no checkboxes, no bulk bar, no search box' );
$ok( false === strpos( $html, 'Not available' ), 'SourceWeb absent: no "Not available" cell' );
$ok( ! preg_match( '/(Notice|Warning|Deprecated|Fatal error)[^<]{0,40}:/', $html ), 'no PHP notice in the empty state' );

// SourceWeb present: its function answers in the documented shape. The rows are its report's sourcing-role keywords, joined to
// InsightWeb's row of the same keyword; "Canned Word" and "Not Sourcing" have role bits on InsightWeb's row but no SourceWeb record.
if ( ! function_exists( 'sourceweb_sourcing_kw_report' ) ) {
	function sourceweb_sourcing_kw_report( $days = 30 ) {
		return array(
			'records' => true,
			'rows'    => array(
				array( 'label' => 'TOPIC WORD', 'roles' => 1, 'is_search' => true, 'search_on' => true, 'dismissed' => false, 'estimated' => true, 'news_f' => 3, 'legal_f' => 2, 'news_p' => 1, 'legal_p' => 1, 'pub_ids' => array() ),
				array( 'label' => 'Quiet Word', 'roles' => 1, 'is_search' => false, 'search_on' => true, 'dismissed' => false, 'estimated' => false, 'news_f' => 0, 'legal_f' => 0, 'news_p' => 0, 'legal_p' => 0, 'pub_ids' => array() ),
				array( 'label' => 'Books', 'roles' => 1, 'is_search' => true, 'search_on' => false, 'dismissed' => true, 'estimated' => false, 'news_f' => 0, 'legal_f' => 4, 'news_p' => 0, 'legal_p' => 0, 'pub_ids' => array() ),
				array( 'label' => 'Press Only Word', 'roles' => INSIGHTWEB_KW_ROLE_PRESS, 'is_search' => false, 'search_on' => true, 'dismissed' => false, 'estimated' => false, 'news_f' => 1, 'legal_f' => 0, 'news_p' => 0, 'legal_p' => 0, 'pub_ids' => array() ),
			),
		);
	}
}
$html = $render( array( 'page' => INSIGHTWEB_SI_SLUG, 'tab' => 'keywords', 'sub' => 'sourcing' ) );
$ok( 3 === preg_match_all( '/<strong>(Topic Word|Quiet Word|Book)<\/strong>/', $html ), 'with SourceWeb: the three sourcing-role keywords of its report are the rows' );
$ok( false === strpos( $html, 'Not Sourcing' ) && false === strpos( $html, 'Canned Word' ) && false === strpos( $html, 'Press Only Word' ), 'an InsightWeb keyword SourceWeb has no record for is not listed; a Press-only record is not a sourcing keyword' );
$ok( false !== strpos( $html, '>40<' ) && false !== strpos( $html, '>0<' ), 'the keyword impressions are InsightWeb\'s own: 40 and a measured 0' );
$ok( false !== strpos( $html, 'Pages' ) && false !== strpos( $html, 'colgroup' ), 'two-level head: Keyword and Pages' );
$ok( ! preg_match( '/(Notice|Warning|Deprecated|Fatal error)[^<]{0,40}:/', $html ), 'no PHP notice in the page' );
$ok( false !== strpos( $html, 'period=3m' ) && false !== strpos( $html, 'aria-current="true"' ), 'the 28 days / 3 months switch is links with the choice in the address' );
$h3 = $render( array( 'page' => INSIGHTWEB_SI_SLUG, 'tab' => 'keywords', 'sub' => 'sourcing', 'period' => '3m' ) );
$ok( preg_match( '#<a class="insightweb-pill insightweb-pill--choice is-on"[^>]*>3 months</a>#', $h3 ) === 1, 'period=3m marks 3 months as the open choice' );

// The old address lands on the sub-tab; the plain Keywords address does not.
$old = $render( array( 'page' => INSIGHTWEB_SI_SLUG, 'tab' => 'sourcing' ) );
$_GET['tab'] = 'sourcing';
$ok( 'keywords' === insightweb_si_tab() && false !== strpos( $old, 'Topic Word' ) , 'tab=sourcing: the address resolves to Keywords and shows the sourcing list' );
$plain = $render( array( 'page' => INSIGHTWEB_SI_SLUG, 'tab' => 'keywords' ) );
$ok( false === strpos( $plain, 'Sourcing keywords</h' ) && false === strpos( $plain, 'name="sk[]"' ), 'the plain Keywords address is the keyword list, not the sourcing one' );

// The bar: eleven items (including the Ads tab), no top-level sourcing item.
$tree = insightweb_si_nav_tree( insightweb_si_tab_all() );
$ok( 11 === count( $tree ), 'the bar holds eleven items (' . count( $tree ) . ')' );
$ok( ! in_array( 'sourcing', array_column( $tree, 'key' ), true ), 'no top-level sourcing item' );

// A standard list table: checkbox column with select-all, search, pagination, Screen Options (owner, 18 Dec 2026).
$ok( 3 === preg_match_all( '/<input[^>]*name="sk\[\]"/', $html ), 'every row has a select checkbox (3)' );
$ok( false !== strpos( $html, 'cb-select-all-1' ) && false !== strpos( $html, 'check-column' ), 'the head has the select-all checkbox' );
$ok( 1 === preg_match( '/<input[^>]*type="search"[^>]*name="s"|<input[^>]*name="s"[^>]*type="search"/', $html ), 'there is a search box' );
$ok( false !== strpos( $html, 'name="sub" value="sourcing"' ) && false !== strpos( $html, 'name="tab" value="keywords"' ), 'the search form keeps the sub-tab in the address' );
$hs = $render( array( 'page' => INSIGHTWEB_SI_SLUG, 'tab' => 'keywords', 'sub' => 'sourcing', 's' => 'topic' ) );
$ok( 1 === preg_match_all( '/<strong>(Topic Word|Quiet Word|Book)<\/strong>/', $hs ) && false !== strpos( $hs, '<strong>Topic Word</strong>' ), 'searching "topic" leaves Topic Word only' );
$hn = $render( array( 'page' => INSIGHTWEB_SI_SLUG, 'tab' => 'keywords', 'sub' => 'sourcing', 's' => 'zzz' ) );
$ok( 0 === preg_match_all( '/<strong>(Topic Word|Quiet Word|Book)<\/strong>/', $hn ) && false !== strpos( $hn, 'No keywords match' ), 'a search with no match says so' );
update_user_option( 1, 'insightweb_sourcing_keywords_per_page', 2 );
$p1 = $render( array( 'page' => INSIGHTWEB_SI_SLUG, 'tab' => 'keywords', 'sub' => 'sourcing' ) );
$p2 = $render( array( 'page' => INSIGHTWEB_SI_SLUG, 'tab' => 'keywords', 'sub' => 'sourcing', 'paged' => '2' ) );
$ok( 2 === preg_match_all( '/<strong>(Topic Word|Quiet Word|Book)<\/strong>/', $p1 ) && 1 === preg_match_all( '/<strong>(Topic Word|Quiet Word|Book)<\/strong>/', $p2 ), 'per page 2: page 1 has two rows, page 2 has one' );
$ok( false !== strpos( $p1, 'tablenav-pages' ) && false !== strpos( $p1, '3 items' ), 'the pagination shows "3 items"' );
delete_user_option( 1, 'insightweb_sourcing_keywords_per_page' );

// Screen Options: rows per page and column choices belong to the sub-tab, not to the Keywords list.
$_GET = array( 'page' => INSIGHTWEB_SI_SLUG, 'tab' => 'keywords', 'sub' => 'sourcing' );
insightweb_screen_load();
$ok( 'insightweb_sourcing_keywords_per_page' === get_current_screen()->get_option( 'per_page', 'option' ), 'Screen Options: the sub-tab has its own rows-per-page option' );
$ok( 10 === apply_filters( 'set_screen_option_insightweb_sourcing_keywords_per_page', false, 'insightweb_sourcing_keywords_per_page', 3 ), 'rows per page is kept between 10 and 500' );
do_action( 'current_screen', get_current_screen() );
$cols = apply_filters( 'manage_' . get_current_screen()->id . '_columns', array() );
$ok( isset( $cols['sourcing__fetched'] ) && isset( $cols['sourcing__clicks'] ) && ! isset( $cols['keywords__score'] ) && ! isset( $cols['sourcing__term'] ) && ! isset( $cols['sourcing__cb'] ), 'Screen Options → Columns lists this table\'s columns, not the Keywords list\'s; the keyword column always shows' );
$hid = 'manage' . get_current_screen()->id . 'columnshidden';
update_user_option( 1, $hid, array( 'sourcing__fetched', 'keywords__score' ) );
$hh = $render( array( 'page' => INSIGHTWEB_SI_SLUG, 'tab' => 'keywords', 'sub' => 'sourcing' ) );
$ok( 1 === preg_match( "/<th[^>]*id='fetched'[^>]*class='[^']*\\bhidden\\b/", $hh ) && 1 === preg_match( "/<th[^>]*id='published'[^>]*class='(?![^']*\\bhidden\\b)/", $hh ), 'a column hidden in Screen Options is marked hidden (WordPress\'s own class); the others stay shown' );
preg_match_all( '/<th scope="colgroup" colspan="(\\d+)"/', $hh, $m );
$head = substr( $hh, (int) strpos( $hh, '<thead' ), (int) strpos( $hh, '</thead>' ) - (int) strpos( $hh, '<thead' ) );
$vis  = preg_match_all( "/<th scope=\"col\"[^>]*class='(?![^']*\\bhidden\\b)/", $head ) + substr_count( $head, "<td  id='cb'" );
$ok( 2 === count( $m[1] ) && (int) array_sum( $m[1] ) === $vis, 'the group row spans exactly the visible columns (' . implode( '+', $m[1] ) . ' of ' . $vis . ')' );
delete_user_option( 1, $hid );
$_GET = array( 'page' => INSIGHTWEB_SI_SLUG, 'tab' => 'keywords' );
do_action( 'current_screen', get_current_screen() );
$kcols = apply_filters( 'manage_' . get_current_screen()->id . '_columns', array() );
$ok( isset( $kcols['keywords__score'] ) && ! isset( $kcols['sourcing__fetched'] ), 'the plain Keywords list keeps its own column choices' );

// Search, sort, page and period survive each other in the address.
$ho = $render( array( 'page' => INSIGHTWEB_SI_SLUG, 'tab' => 'keywords', 'sub' => 'sourcing', 'period' => '3m', 'orderby' => 'kw_impr', 'order' => 'asc', 's' => 'o' ) );
$ok( false !== strpos( $ho, 'name="orderby" value="kw_impr"' ) && false !== strpos( $ho, 'name="order" value="asc"' ) && false !== strpos( $ho, 'name="period" value="3m"' ), 'the search form carries the sort and the period' );
preg_match( '#<a class="insightweb-pill insightweb-pill--choice"[^>]*href="([^"]*)"[^>]*>28 days</a>#', $ho, $pm );
$pu = html_entity_decode( $pm[1] ?? '' );
$ok( false !== strpos( $pu, 's=o' ) && false !== strpos( $pu, 'orderby=kw_impr' ) && false !== strpos( $pu, 'order=asc' ) && false === strpos( $pu, 'paged=' ), 'the period link keeps the search and the sort, and starts at page 1' );

// Bulk action: Export selected (CSV), same capability as viewing, nonce checked.
$ok( false !== strpos( $html, 'value="export_csv"' ) && false !== strpos( $html, 'Export selected (CSV)' ), 'the bulk menu offers Export selected (CSV)' );
$ok( 1 === preg_match( '/name="_wpnonce" value="' . preg_quote( wp_create_nonce( 'bulk-sourcing-keywords' ), '/' ) . '"/', $html ), 'the bulk form carries its nonce' );
$req = function ( array $r ) {
	$_REQUEST = $r;
	$_GET     = $r;
};
$good = array( 'page' => INSIGHTWEB_SI_SLUG, 'tab' => 'keywords', 'sub' => 'sourcing', 'action' => 'export_csv', '_wpnonce' => wp_create_nonce( 'bulk-sourcing-keywords' ), 'sk' => array( 'Topic Word', 'Book' ) );
$req( array( 'page' => INSIGHTWEB_SI_SLUG, 'tab' => 'keywords', 'sub' => 'sourcing' ) );
$ok( null === insightweb_sk_export_build(), 'no export action: nothing to do' );
$req( $good );
$ex = insightweb_sk_export_build();
$ok( is_array( $ex ) && false !== strpos( $ex['csv'], 'Topic Word' ) && false !== strpos( $ex['csv'], 'Book' ) && false === strpos( $ex['csv'], 'Quiet Word' ), 'the CSV holds the selected keywords only' );
$ok( is_array( $ex ) && 3 === count( array_filter( explode( "\n", $ex['csv'] ) ) ) && 0 === strpos( $ex['csv'], 'Keyword,Roles' ), 'a title line and one line per selected keyword' );
$ok( is_array( $ex ) && 1 === preg_match( '/^insightweb-sourcing-keywords-\d{4}-\d{2}-\d{2}\.csv$/', $ex['file'] ), 'the file name carries the date' );
$bad = $good;
unset( $bad['_wpnonce'] );
$req( $bad );
$e1 = insightweb_sk_export_build();
$ok( is_wp_error( $e1 ) && 'bad_nonce' === $e1->get_error_code(), 'no nonce: refused' );
$bad['_wpnonce'] = 'zzzz';
$req( $bad );
$e1 = insightweb_sk_export_build();
$ok( is_wp_error( $e1 ) && 'bad_nonce' === $e1->get_error_code(), 'a wrong nonce: refused' );
$sub = wp_insert_user( array( 'user_login' => 'sk_sub_' . wp_generate_password( 6, false ), 'user_pass' => wp_generate_password( 20 ), 'role' => 'subscriber' ) );
wp_set_current_user( $sub );
$g2             = $good;
$g2['_wpnonce'] = wp_create_nonce( 'bulk-sourcing-keywords' );
$req( $g2 );
$e2 = insightweb_sk_export_build();
$ok( is_wp_error( $e2 ) && 'forbidden' === $e2->get_error_code(), 'a user who cannot view the tab cannot export, even with a valid nonce' );
wp_set_current_user( 1 );
$g3             = $good;
$g3['_wpnonce'] = wp_create_nonce( 'bulk-sourcing-keywords' );
$g3['sk']       = array();
$req( $g3 );
$e3 = insightweb_sk_export_build();
$ok( is_wp_error( $e3 ) && 'none' === $e3->get_error_code(), 'nothing selected: no export' );
$g4             = $good;
$g4['_wpnonce'] = wp_create_nonce( 'bulk-sourcing-keywords' );
$req( $g4 );
update_user_option( 1, 'manage' . get_current_screen()->id . 'columnshidden', array( 'sourcing__fetched' ) );
$ex4 = insightweb_sk_export_build();
$ok( is_array( $ex4 ) && false === strpos( explode( "\n", $ex4['csv'] )[0], 'Fetched' ) && false !== strpos( explode( "\n", $ex4['csv'] )[0], 'Published' ), 'the CSV has the visible columns only' );
delete_user_option( 1, 'manage' . get_current_screen()->id . 'columnshidden' );
// The shared gate (admin/components.php) and the shared streaming helper exist for the other tables to reuse.
$ok( function_exists( 'insightweb_table_export_gate' ) && function_exists( 'insightweb_table_export_csv' ), 'the shared export helpers are in components.php' );
$req( array( 'page' => INSIGHTWEB_SI_SLUG ) );
$ok( null === insightweb_table_export_gate( 'sourcing-keywords', 'sk' ), 'gate: not an export request gives null' );
$req( $good );
$g5 = insightweb_table_export_gate( 'sourcing-keywords', 'sk' );
$ok( array( 'Topic Word', 'Book' ) === $g5, 'gate: nonce and capability pass, the selected keys come back' );
$req( array( 'action' => 'export_csv', '_wpnonce' => 'bad', 'sk' => array( 'x' ) ) );
$ok( is_wp_error( insightweb_table_export_gate( 'sourcing-keywords', 'sk' ) ), 'gate: a bad nonce is an error' );
$ok( 2 <= substr_count( $html, 'value="export_csv"' ), 'the bulk menu is on top and at the bottom of the table' );
$hnone = $render( array( 'page' => INSIGHTWEB_SI_SLUG, 'tab' => 'keywords', 'sub' => 'sourcing', 'none' => '1' ) );
$ok( false !== strpos( $hnone, 'Select at least one keyword to export.' ), 'exporting with nothing selected says so' );
$_GET     = array( 'page' => INSIGHTWEB_SI_SLUG, 'tab' => 'keywords', 'sub' => 'sourcing' );
$_REQUEST = $_GET;
do_action( 'current_screen', get_current_screen() );
$oc = apply_filters( 'manage_' . get_current_screen()->id . '_columns', array() );
$ok( 'Keyword: Impressions' === ( $oc['sourcing__kw_impr'] ?? '' ) && 'Pages: Impressions' === ( $oc['sourcing__impr'] ?? '' ) && 'Pages: Clicks' === ( $oc['sourcing__clicks'] ?? '' ), 'Screen Options → Columns tells the two Impressions apart by their group' );
$ok( substr_count( $html, '<span>Impressions</span>' ) >= 2 && false === strpos( $html, 'Pages: Impressions' ), 'the table heads keep the one word' );
$_GET     = array( 'page' => INSIGHTWEB_SI_SLUG, 'tab' => 'keywords' );
$_REQUEST = $_GET;

// SourceWeb present (the stub is defined above): the counts, the Search column, the notes.
$html = $render( array( 'page' => INSIGHTWEB_SI_SLUG, 'tab' => 'keywords', 'sub' => 'sourcing' ) );
$ok( 3 === preg_match_all( '/<strong>(Topic Word|Quiet Word|Book)<\/strong>/', $html ), 'with SourceWeb: still three rows (TOPIC WORD and Books join on the normal form)' );
$ok( false !== strpos( $html, 'title="News 3, Library 2">5<' ), 'Topic Word: fetched 5 with News 3 and Library 2 as the tooltip' );
$ok( false !== strpos( $html, 'title="News 0, Library 4">4<' ), 'Book joins "Books": fetched 4' );
$ok( false !== strpos( $html, '>Search<' ) && false !== strpos( $html, '>On<' ) && false !== strpos( $html, '>Off<' ), 'the Search column shows On and Off' );
$ok( false !== strpos( $html, 'Estimated' ) && false !== strpos( $html, 'Suggestion dismissed' ), 'the Estimated and dismissed notes show' );
$ok( false === strpos( $html, 'Not available: needs SourceWeb' ), 'with SourceWeb present nothing reads "needs SourceWeb"' );
$ok( ! preg_match( '/(Notice|Warning|Deprecated|Fatal error)[^<]{0,40}:/', $html ), 'no PHP notice with SourceWeb present' );

$wpdb->query( "DELETE FROM {$K}" );
echo $fail ? "FAILED: {$fail}\n" : "all ok\n";
