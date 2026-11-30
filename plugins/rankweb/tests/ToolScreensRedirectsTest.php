<?php
/**
 * RankWeb → Redirect tools on the shell: CSV import, the 404 log and the .htaccess write as functions that return a
 * report (includes/modules/redirects/redirect-tools.php), their REST routes, and each route's permission. The real file is loaded;
 * WordPress, Rank Math and the database are stubbed. The .htaccess file itself is not written here (that needs
 * WP_Filesystem); what is tested is that the server refuses without the confirm flag and reaches the writer with it.
 *
 * @package rankweb
 */

// phpcs:disable WordPress.Files.FileName, WordPress.NamingConventions.ValidFunctionName, Squiz.Commenting.FunctionComment.Missing, Universal.Files.SeparateFunctionsFromOO, WordPress.DB, WordPress.PHP.DiscouragedPHPFunctions -- test harness.

require_once __DIR__ . '/tool-stubs.php';

if ( ! defined( 'RANKWEB_REDIRECT_HTACCESS' ) ) {
	define( 'RANKWEB_REDIRECT_HTACCESS', 0 ); // the option is off: a confirmed write stops at "the option is off", before any file is touched
}
if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}
if ( ! class_exists( 'RankMath\Helper' ) ) {
	eval( 'namespace RankMath; class Helper { public static function is_module_active( $m ) { return ! empty( $GLOBALS["rw_rm_on"] ); } }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- a Rank Math stand-in
}

foreach ( array( 'esc_html', 'esc_url', 'esc_attr' ) as $rw_fn ) {
	if ( ! function_exists( $rw_fn ) ) {
		eval( 'function ' . $rw_fn . '( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- an escaping stand-in
	}
}
if ( ! function_exists( 'wp_nonce_field' ) ) {
	function wp_nonce_field( $action ) {
		echo '<input type="hidden" name="_wpnonce" value="' . $action . '">';
	}
}
if ( ! function_exists( 'submit_button' ) ) {
	function submit_button( $text = '' ) {
		echo '<button>' . $text . '</button>';
	}
}

if ( ! function_exists( 'esc_attr__' ) ) {
	function esc_attr__( $t ) {
		return htmlspecialchars( (string) $t, ENT_QUOTES );
	}
}
foreach ( array( 'wp_register_style', 'wp_enqueue_style', 'wp_add_inline_style' ) as $rw_fn ) {
	if ( ! function_exists( $rw_fn ) ) {
		eval( 'function ' . $rw_fn . '() { return true; }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- style stand-ins
	}
}
if ( ! function_exists( 'wp_admin_notice' ) ) {
	function wp_admin_notice( $message, $args = array() ) {
		echo '<div class="notice">' . $message . '</div>';
	}
}
if ( ! function_exists( 'wp_kses_post' ) ) {
	function wp_kses_post( $t ) {
		return $t;
	}
}

/** A stand-in for $wpdb: Rank Math's redirections and 404 tables. */
class RW_Redirect_Wpdb {
	public $prefix = 'wp_';
	public function prepare( $q, ...$args ) {
		$args = is_array( $args[0] ?? null ) ? $args[0] : $args;
		return vsprintf( str_replace( array( '%i', '%s', '%d' ), '%s', $q ), $args );
	}
	public function get_var( $sql ) {
		return ! empty( $GLOBALS['rw_404_table'] ) ? 'wp_rank_math_404_logs' : null;
	}
	public function get_results( $sql, $out = null ) {
		if ( false !== strpos( $sql, 'rank_math_redirections' ) ) {
			return $GLOBALS['rw_rm_rows'];
		}
		if ( false !== strpos( $sql, 'rankweb_404_log' ) ) {
			return $GLOBALS['rw_native_404'] ?? array();
		}
		if ( false !== strpos( $sql, 'rank_math_404_logs' ) ) {
			return $GLOBALS['rw_404_rows'];
		}
		return array();
	}
}

$GLOBALS['rw_rm_calls'] = array(); // what rankweb_rank_math_redirect() was asked to add
if ( ! function_exists( 'maybe_unserialize' ) ) {
	function maybe_unserialize( $v ) {
		return @unserialize( (string) $v );
	}
}
if ( ! function_exists( 'rankweb_rank_math_redirect' ) ) {
	function rankweb_rank_math_redirect( $pattern, $target, $comparison, $code ) {
		if ( 'taken' === $pattern ) {
			return 0; // already in the list
		}
		$GLOBALS['rw_rm_calls'][] = array( $pattern, $target, $comparison, $code );
		return count( $GLOBALS['rw_rm_calls'] );
	}
}

require_once dirname( __DIR__ ) . '/includes/modules/redirects/redirect-tools.php';

/** The Redirect tools screen's functions and routes. */
final class ToolScreensRedirectsTest extends PHPUnit\Framework\TestCase {

	protected function setUp(): void {
		$GLOBALS['wpdb']          = new RW_Redirect_Wpdb();
		$GLOBALS['rw_rm_on']      = true;
		$GLOBALS['rw_rm_calls']   = array();
		$GLOBALS['rw_opts']       = array( 'rankweb_redirect_db' => '1' ); // the tables are taken as installed
		$GLOBALS['rw_404_table']  = true;
		$GLOBALS['rw_404_rows']   = array(
			array( 'uri' => '/old-page', 'times_accessed' => 4, 'accessed' => '2026-11-20 10:00:00', 'referer' => '=HYPERLINK("x")', 'user_agent' => 'Bot' ),
			array( 'uri' => '/gone', 'times_accessed' => 1, 'accessed' => '2026-11-19 09:00:00', 'referer' => '', 'user_agent' => '' ),
		);
		$GLOBALS['rw_rm_rows']    = array(
			array( 'sources' => serialize( array( array( 'pattern' => 'old-a', 'comparison' => 'exact' ), array( 'pattern' => '^x/(.*)$', 'comparison' => 'regex' ) ) ), 'url_to' => 'https://example.org/new-a/', 'header_code' => '301' ),
		);
		unset( $_SERVER['SERVER_SOFTWARE'] );
		rw_user( true, array( 'manage_options' ) );
	}

	private function csv_file( string $text ): array {
		$tmp = tempnam( sys_get_temp_dir(), 'rwred' );
		file_put_contents( $tmp, $text );
		return array( 'tmp_name' => $tmp, 'size' => strlen( $text ), 'error' => 0 );
	}

	private function import( string $text, bool $apply ): array {
		$f = $this->csv_file( $text );
		$r = rankweb_redirect_import_file( $f, $apply, fn() => true );
		unlink( $f['tmp_name'] );
		return $r;
	}

	/* ---------- Import ---------- */

	public function testImportDryRunReportsEachRowAndAddsNothing(): void {
		$r = $this->import( "source,target,code\n/old/,/new/,301\n/gone/,,410\n", false );
		$this->assertTrue( $r['dry'] );
		$this->assertSame( '', $r['error'] );
		$this->assertSame( 2, $r['added'] );
		$this->assertSame( array(), $GLOBALS['rw_rm_calls'], 'a dry run writes nothing' );
		$this->assertSame( '/old/ → https://example.org/new/', $r['lines'][0] );
		$this->assertSame( '/gone/ → 410', $r['lines'][1] );
	}

	public function testImportApplyAddsToRankMathWithTheSourceTidiedAndSetsTheCategory(): void {
		$r = $this->import( "source,target,code,comparison,category\n/old/,/new/,301,exact,Seasonal\n^x/(.*)\$,https://other.test/\$1,302,regex,\n", true );
		$this->assertFalse( $r['dry'] );
		$this->assertSame( 2, $r['added'] );
		$this->assertSame( array( 'old', 'https://example.org/new/', 'exact', 301 ), $GLOBALS['rw_rm_calls'][0], 'slashes trimmed from an exact source' );
		$this->assertSame( '^x/(.*)$', $GLOBALS['rw_rm_calls'][1][0], 'a pattern is kept as it is' );
		$this->assertSame( array( 'Seasonal' => 1 ), rankweb_redirect_category_counts() );
	}

	public function testImportSkipsBadRowsAndSourcesAlreadyInTheList(): void {
		$r = $this->import( "source,target,code\n/a/,,301\n/b/,/x/,999\ntaken,/y/,301\n/ok/,/z/,301\n", true );
		$this->assertSame( 1, $r['added'] );
		$this->assertCount( 3, $r['skipped'] );
		$this->assertStringContainsString( 'No target', $r['skipped'][0] );
		$this->assertStringContainsString( 'Unknown status code 999', $r['skipped'][1] );
		$this->assertStringContainsString( 'already in the list', $r['skipped'][2] );
	}

	public function testImportWithoutRankMathGoesToRankWebsOwnListAndChecksHostsAndPatterns(): void {
		$GLOBALS['rw_rm_on'] = false;
		$r = $this->import( "source,target,code,comparison\n/a/,/b/,301,exact\n/c/,https://other.test/,301,exact\n^x/(.*)\$,/y/\$1,301,regex\n^(.*)\$,/n/\$1,301,regex\n", false );
		$this->assertSame( '', $r['error'] );
		$this->assertSame( 2, $r['added'], 'a dry run counts what the own list would take: ' . implode( ' | ', $r['skipped'] ) );
		$this->assertCount( 2, $r['skipped'] );
		$this->assertStringContainsString( 'allowed list', $r['skipped'][0], 'another host is not on the allowlist' );
		$this->assertStringContainsString( 'matches its own destination', $r['skipped'][1] );
		$this->assertSame( array(), $GLOBALS['rw_rm_calls'], 'Rank Math is not written to' );
		$GLOBALS['rw_rm_on'] = true;
		$r = rankweb_redirect_import_file( null, true );
		$this->assertStringContainsString( 'Choose a CSV file', $r['error'] );
		$f = $this->csv_file( "source,target\n/a/,/b/\n" );
		$r = rankweb_redirect_import_file( $f, true ); // on disk, but not received as an upload
		$this->assertStringContainsString( 'Choose a CSV file', $r['error'] );
		$this->assertSame( array(), $GLOBALS['rw_rm_calls'] );
		$r = rankweb_redirect_import_file( array( 'tmp_name' => $f['tmp_name'], 'size' => 6 * MB_IN_BYTES, 'error' => 0 ), true, fn() => true );
		$this->assertStringContainsString( '5 MB', $r['error'] );
		unlink( $f['tmp_name'] );
		$r = $this->import( "target,code\n/b/,301\n", true );
		$this->assertStringContainsString( '"source" column', $r['error'] );
	}

	/* ---------- 404 log ---------- */

	public function testTheFourOhFourLogIsReadFromRankMathsTable(): void {
		$r = rankweb_redirect_404_rows( 100 );
		$this->assertTrue( $r['exists'] );
		$this->assertSame( '/old-page', $r['rows'][0]['uri'] );
		$this->assertSame( 4, $r['rows'][0]['hits'] );
		$GLOBALS['rw_404_table'] = false;
		$r                       = rankweb_redirect_404_rows( 100 );
		$this->assertFalse( $r['exists'], 'Rank Math has no 404 table' );
		$this->assertSame( array(), $r['rows'] );
	}

	public function testTheFourOhFourCsvNeutralisesSpreadsheetFormulas(): void {
		$csv = rankweb_redirect_404_csv();
		$this->assertTrue( str_starts_with( $csv, 'uri,hits,last_seen,referer,user_agent' ) );
		$this->assertStringContainsString( '\'=HYPERLINK', $csv, 'an attacker-set referer cannot be a formula' );
		$this->assertStringNotContainsString( ',"=HYPERLINK', $csv );
	}

	/* ---------- .htaccess ---------- */

	public function testTheHtaccessBlockHoldsTheExactRedirectsBetweenRankWebsMarkers(): void {
		$block = rankweb_redirect_htaccess_block();
		$this->assertTrue( str_starts_with( $block, "# BEGIN RankWeb Redirects\n" ) );
		$this->assertTrue( str_ends_with( $block, "# END RankWeb Redirects\n" ) );
		$this->assertStringContainsString( 'old-a', $block );
		$this->assertStringNotContainsString( '^x/', $block, 'a regex rule stays in Rank Math' );
	}

	public function testTheServerRefusesToEditHtaccessWithoutTheConfirmFlag(): void {
		foreach ( array( false, true ) as $remove ) {
			$r = rankweb_redirect_htaccess_write( false, $remove );
			$this->assertSame( 'htaccess', $r['kind'] );
			$this->assertStringContainsString( 'Nothing was changed', $r['error'] );
			$this->assertSame( '', $r['ok'] );
		}
	}

	public function testAConfirmedWriteReachesTheWriterAndItsOwnChecksStillApply(): void {
		$r = rankweb_redirect_htaccess_write( true, false );
		$this->assertStringContainsString( 'The .htaccess option is off', $r['error'], 'confirmed, so it went on to the setting check' );
		$this->assertSame( 'htaccess', $r['kind'] );
	}

	public function testTheRouteRefusesAWriteSentWithoutConfirm(): void {
		$routes = rw_routes( 'rankweb_redirect_register_routes' );
		$cb     = $routes['POST /redirects/htaccess']['callback'];
		$req    = new WP_REST_Request( 'POST' );
		$req->params = array( 'confirm' => false, 'remove' => false );
		$r = $cb( $req );
		$this->assertStringContainsString( 'Nothing was changed', $r['error'] );
		$req->params['confirm'] = true;
		$r = $cb( $req );
		$this->assertStringContainsString( 'option is off', $r['error'] );
		$this->assertFalse( $routes['POST /redirects/htaccess']['args']['confirm']['default'], 'confirm is off unless sent' );
	}

	/* ---------- The screen's data and the routes ---------- */

	public function testPayloadSaysWhichListIsInUseAndWhereTheDownloadsAre(): void {
		$GLOBALS['rw_opts']['rankweb_redirect_categories'] = array( 'k1' => 'Seasonal', 'k2' => 'Seasonal', 'k3' => 'Old' );
		$p = rankweb_redirect_payload();
		$this->assertSame( 'rankmath', $p['store'] );
		$this->assertSame( array( 'Old' => 1, 'Seasonal' => 2 ), array_column( $p['categories'], 'count', 'name' ) );
		$this->assertSame( 1, $p['htaccess']['count'] );
		$this->assertFalse( $p['htaccess']['can'], 'the option is off' );
		$this->assertStringContainsString( 'action=rankweb_redirect_export', $p['export']['redirects'] );
		$this->assertStringContainsString( '_wpnonce=nonce-rankweb_redirect_export', $p['export']['redirects'] );
		$this->assertStringContainsString( '_wpnonce=nonce-rankweb_redirect_404export', $p['export']['log404'] );
		$this->assertStringContainsString( 'action=rankweb_redirect_htaccess_download', $p['export']['htaccess'] );
		$GLOBALS['rw_rm_on'] = false;
		$p = rankweb_redirect_payload();
		$this->assertSame( 'native', $p['store'] );
		$this->assertFalse( $p['log404']['enabled'], 'the own 404 log is off unless the setting is on' );
		$this->assertSame( array(), $p['hosts'] );
	}

	public function testWithoutRankMathTheListIsRankWebsOwn(): void {
		$GLOBALS['rw_rm_on'] = false;
		$this->assertSame( 'native', rankweb_redirect_store() );
		$this->assertSame( array(), rankweb_redirect_rows(), 'RankWeb\'s own list, empty here: no query against Rank Math\'s table' );
		$this->assertSame( array(), rankweb_redirect_htaccess_lines() );
		$log = rankweb_redirect_404_rows( 100 );
		$this->assertSame( 'native', $log['store'] );
		$this->assertSame( array(), $log['rows'] );
		if ( ! function_exists( 'wp_admin_notice' ) ) {
			function wp_admin_notice( $message, $args = array() ) {
				echo '<div class="notice">' . $message . '</div>';
			}
		}
		ob_start();
		rankweb_redirect_tools_body();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'RankWeb keeps this site', $html );
		$this->assertStringContainsString( 'rankweb_redirect_import', $html, 'import and export are there without Rank Math' );
		$this->assertStringNotContainsString( 'Needs Rank Math', $html );
	}

	public function testWithoutRankMathTheFourOhFourLogIsRankWebsOwnAndHasNoReferrerOrAgent(): void {
		$GLOBALS['rw_rm_on']       = false;
		$GLOBALS['rw_native_404']  = array( array( 'id' => 3, 'path' => '/lost', 'hits' => 5, 'last_seen' => '2026-11-27 08:00:00' ) );
		$r                         = rankweb_redirect_404_rows( 100 );
		$this->assertSame( 'native', $r['store'] );
		$this->assertFalse( $r['enabled'], 'off unless the setting is on' );
		$this->assertSame( array( 'uri' => '/lost', 'hits' => 5, 'last_seen' => '2026-11-27 08:00:00', 'referer' => '', 'user_agent' => '' ), $r['rows'][0] );
		$this->assertStringContainsString( '/lost,5,', rankweb_redirect_404_csv() );
		$GLOBALS['rw_rm_on'] = true;
		$this->assertSame( 'rankmath', rankweb_redirect_404_rows( 100 )['store'], 'Rank Math on: its own log again' );
	}

	/* ---------- The plain list ---------- */

	private function list_html(): string {
		ob_start();
		rankweb_redirect_list_render();
		return (string) ob_get_clean();
	}

	public function testWithoutRankMathTheListHasItsFormsAndPostsToAdminPostWithANonce(): void {
		$GLOBALS['rw_rm_on'] = false;
		$_GET                = array();
		$html                = $this->list_html();
		$this->assertStringContainsString( 'name="action" value="rankweb_redirect_list"', $html );
		$this->assertStringContainsString( 'value="rankweb_redirect_list"', $html, 'the nonce field of the form' );
		$this->assertStringContainsString( 'admin-post.php', $html );
		$this->assertStringContainsString( 'Add redirect', $html );
		$this->assertStringContainsString( 'name="source"', $html );
		$this->assertStringContainsString( 'name="destination"', $html );
		$this->assertStringContainsString( '<option value="410"', $html, 'every code the store accepts is offered' );
		$this->assertStringContainsString( 'name="bulk"', $html );
		$this->assertStringContainsString( 'name="s"', $html, 'the search box' );
		$this->assertStringContainsString( 'name="status"', $html, 'the status filter' );
		$this->assertStringContainsString( 'No redirects yet', $html, 'the one empty state' );
		$this->assertStringNotContainsString( 'Open Rank Math redirections', $html );
		$this->assertStringNotContainsString( 'Kits Core', $html );
	}

	public function testWithRankMathTheListGivesWayToAButtonToRankMath(): void {
		$GLOBALS['rw_rm_on'] = true;
		$html                = $this->list_html();
		$this->assertStringContainsString( 'rankweb-btn--primary', $html );
		$this->assertStringContainsString( 'page=rank-math-redirections', $html );
		$this->assertStringContainsString( 'Open Rank Math redirections', $html );
		$this->assertStringNotContainsString( 'rankweb_redirect_list', $html, 'no form: Rank Math\'s list is not edited here' );
		$res = rankweb_redirect_list_apply( 'delete', array( 1 ), array() );
		$this->assertSame( 'error', $res['type'], 'and the handler refuses to change anything' );
		ob_start();
		rankweb_redirect_tools_body();
		$body = (string) ob_get_clean();
		$this->assertStringContainsString( 'Using Rank Math', $body, 'today\'s note is still there' );
		$this->assertStringContainsString( 'Open Rank Math redirections', $body );
	}

	public function testTheListScreenIsForAdministratorsOnly(): void {
		$GLOBALS['rw_rm_on'] = false;
		$src                 = (string) file_get_contents( dirname( __DIR__ ) . '/admin/pages/redirects-page.php' );
		$this->assertTrue( false !== strpos( $src, "check_admin_referer( 'rankweb_redirect_list' )" ) );
		$this->assertTrue( false !== strpos( $src, "current_user_can( 'manage_options' )" ) );
		$this->assertTrue( false !== strpos( $src, 'wp_safe_redirect' ) );
		$this->assertTrue( false === strpos( $src, 'Kits Core' ) );
	}

	public function testEveryRouteChecksItsOwnArguments(): void {
		$routes = rw_routes( 'rankweb_redirect_register_routes' );
		$post   = $routes['POST /redirects/items']['args'];
		$this->assertTrue( $post['source']['required'] );
		$this->assertSame( array( 301, 302, 307, 308, 410, 451 ), $post['status_code']['enum'] );
		$this->assertSame( array( 'exact', 'regex' ), $post['match_type']['enum'] );
		$this->assertSame( 500, $post['source']['maxLength'] );
		$this->assertTrue( ( $post['source']['validate_callback'] )( '/a' ) );
		$this->assertFalse( ( $post['source']['validate_callback'] )( array( '/a' ) ), 'an array is not a source' );
		$this->assertFalse( ( $post['destination']['validate_callback'] )( str_repeat( 'a', 2001 ) ) );
		$this->assertSame( '/a', ( $post['source']['sanitize_callback'] )( "  /a \n" ) );
		$put = $routes['POST /redirects/items/(?P<id>\\d+)']['args'];
		$this->assertSame( 1, $put['id']['minimum'] );
		$this->assertFalse( $put['source']['required'], 'a change sends only what changed' );
		$this->assertFalse( array_key_exists( 'default', $put['status_code'] ), 'an unsent field must not be reset to its default' );
		$list = $routes['GET /redirects/items']['args'];
		$this->assertSame( 100, $list['per_page']['maximum'] );
		$this->assertSame( array( 'id', 'source', 'hits', 'last_hit', 'created' ), $list['orderby']['enum'] );
		$this->assertSame( array( 'asc', 'desc' ), $list['order']['enum'] );
		$this->assertTrue( $routes['POST /redirects/items/(?P<id>\\d+)/active']['args']['active']['required'] );
		$this->assertTrue( $routes['POST /redirects/404/redirect']['args']['path']['required'] );
	}

	public function testRankMathsListAnswers409ToTheListRoutesAndPurge(): void {
		$GLOBALS['rw_rm_on'] = true;
		$routes              = rw_routes( 'rankweb_redirect_register_routes' );
		foreach ( array( 'GET /redirects/items', 'POST /redirects/items', 'POST /redirects/404/purge' ) as $key ) {
			$req = new WP_REST_Request( 'POST' );
			$res = ( $routes[ $key ]['callback'] )( $req );
			$this->assertTrue( is_wp_error( $res ), $key );
			$this->assertSame( 409, $res->data['status'], $key );
		}
	}

	public function testApacheIsReadFromTheServerSoftware(): void {
		$this->assertFalse( rankweb_redirect_apache() );
		$_SERVER['SERVER_SOFTWARE'] = 'Apache/2.4';
		$this->assertTrue( rankweb_redirect_apache() );
		$_SERVER['SERVER_SOFTWARE'] = 'LiteSpeed';
		$this->assertTrue( rankweb_redirect_apache() );
		$_SERVER['SERVER_SOFTWARE'] = 'nginx/1.25';
		$this->assertFalse( rankweb_redirect_apache() );
	}

	public function testEveryRedirectRouteIsForAdministrators(): void {
		$routes = rw_routes( 'rankweb_redirect_register_routes' );
		$this->assertSame(
			array(
				'GET /redirects',
				'GET /redirects/items',
				'POST /redirects/items',
				'POST /redirects/items/(?P<id>\\d+)',
				'DELETE /redirects/items/(?P<id>\\d+)',
				'POST /redirects/items/(?P<id>\\d+)/active',
				'GET /redirects/404',
				'POST /redirects/404/purge',
				'POST /redirects/404/redirect',
				'POST /redirects/import',
				'POST /redirects/htaccess',
			),
			array_keys( $routes )
		);
		foreach ( $routes as $key => $args ) {
			$this->assertSame( '', rw_matrix( $key, $args, 'manage_options' ) );
		}
		$this->assertFalse( $routes['POST /redirects/import']['args']['apply']['default'], 'a dry run is the default' );
		rw_user( true, array( RANKWEB_CAP ) );
		foreach ( $routes as $key => $args ) {
			$this->assertTrue( is_wp_error( rw_can( $args, 'good' ) ), $key . ': managing RankWeb is not enough' );
		}
	}

	public function testTheImportRouteReadsItsFileFromTheRequestsFileParams(): void {
		$routes = rw_routes( 'rankweb_redirect_register_routes' );
		$cb     = $routes['POST /redirects/import']['callback'];
		$req    = new WP_REST_Request( 'POST' );
		$req->params = array( 'apply' => true );
		$this->assertStringContainsString( 'Choose a CSV file', $cb( $req )['error'], 'no file in the request' );
		$f          = $this->csv_file( "source,target\n/a/,/b/\n" );
		$req->files = array( 'rankweb_csv' => $f );
		$this->assertStringContainsString( 'Choose a CSV file', $cb( $req )['error'], 'not an upload PHP received' );
		$this->assertSame( array(), $GLOBALS['rw_rm_calls'] );
		unlink( $f['tmp_name'] );
	}
}
