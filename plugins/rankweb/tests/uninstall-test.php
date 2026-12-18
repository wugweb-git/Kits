<?php
/**
 * uninstall.php, as documented in its header: with "Delete data" off nothing is deleted (but RankWeb's scheduled events
 * are taken off); with it on, the backup is written first, then the listed options, transients, capability, tables and
 * events go and nothing else; if the backup cannot be written nothing is deleted. A stand-in wpdb and WordPress
 * functions record the calls; the real includes/core/uninstall-backup.php writes a real file in a temp folder.
 *
 * Usage: php plugins/rankweb/tests/uninstall-test.php
 *
 * @package rankweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.PHP.DiscouragedPHPFunctions, WordPress.NamingConventions.PrefixAllGlobals, Universal.Files.SeparateFunctionsFromOO, Squiz.Commenting -- a command-line test with WordPress stand-ins.
if ( 'cli' !== PHP_SAPI ) {
	exit;
}

$root = dirname( __DIR__ );
$tmp  = sys_get_temp_dir() . '/rankweb-uninstall-' . getmypid();
@mkdir( $tmp . '/abspath/wp-admin/includes', 0777, true );
file_put_contents( $tmp . '/abspath/wp-admin/includes/file.php', "<?php\n" );

define( 'ABSPATH', $tmp . '/abspath/' );
define( 'WP_CONTENT_DIR', $tmp . '/content' );
define( 'WP_UNINSTALL_PLUGIN', 'rankweb/rankweb.php' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'ARRAY_A', 'ARRAY_A' );

$failed = 0;
$check  = function ( bool $ok, string $what ) use ( &$failed ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$failed;
	}
};

$GLOBALS['t'] = array();
function t_reset( array $opts ): void {
	$GLOBALS['t'] = array(
		'opts'       => $opts,
		'deleted'    => array(),
		'updated'    => array(),
		'transients' => array(),
		'cleared'    => array(),
		'queries'    => array(),
		'roles'      => array(),
		'fs_deleted' => array(),
		'uploads'    => $GLOBALS['t_uploads'],
	);
}
function get_option( $name, $fallback = false ) {
	return array_key_exists( $name, $GLOBALS['t']['opts'] ) ? $GLOBALS['t']['opts'][ $name ] : $fallback;
}
function update_option( $name, $value, $autoload = null ) {
	$GLOBALS['t']['opts'][ $name ] = $value;
	$GLOBALS['t']['updated'][]     = $name;
	return true;
}
function delete_option( $name ) {
	unset( $GLOBALS['t']['opts'][ $name ] );
	$GLOBALS['t']['deleted'][] = $name;
	return true;
}
function delete_transient( $name ) {
	$GLOBALS['t']['transients'][] = $name;
	return true;
}
function wp_clear_scheduled_hook( $hook, $args = array() ) {
	$GLOBALS['t']['cleared'][] = $hook . ( $args ? '(' . implode( ',', $args ) . ')' : '' );
	return 1;
}
function wp_get_upload_dir() {
	return array( 'basedir' => $GLOBALS['t']['uploads'], 'error' => false );
}
function wp_upload_dir( $time = null, $create = true ) {
	return array( 'basedir' => $GLOBALS['t']['uploads'], 'error' => false );
}
function wp_mkdir_p( $d ) {
	return is_dir( $d ) || @mkdir( $d, 0777, true );
}
function trailingslashit( $s ) {
	return rtrim( (string) $s, '/\\' ) . '/';
}
function get_file_data( $f, $h ) {
	preg_match( '/^\s*\*\s*Version:\s*(\S+)/m', (string) file_get_contents( $f ), $m );
	return array( 'Version' => $m[1] ?? '' );
}
function esc_sql( $s ) {
	return addslashes( $s );
}
function home_url( $p = '' ) {
	return 'https://example.org' . $p;
}
function wp_delete_file( $f ) {
	@unlink( $f );
}
function WP_Filesystem() {
	$GLOBALS['wp_filesystem'] = new class() {
		public function is_dir( $d ) {
			return in_array( $d, $GLOBALS['t']['fs_dirs'] ?? array(), true );
		}
		public function delete( $d, $recursive = false ) {
			$GLOBALS['t']['fs_deleted'][] = $d;
			return true;
		}
	};
	return true;
}
class T_Role {
	public $caps;
	public function __construct( array $caps ) {
		$this->caps = $caps;
	}
	public function has_cap( $c ) {
		return in_array( $c, $this->caps, true );
	}
	public function remove_cap( $c ) {
		$this->caps = array_values( array_diff( $this->caps, array( $c ) ) );
		$GLOBALS['t']['roles'][] = $c;
	}
}
function wp_roles() {
	return (object) array( 'role_objects' => $GLOBALS['t_roles'] );
}
$GLOBALS['wpdb'] = new class() {
	public $prefix     = 'wp_';
	public $options    = 'wp_options';
	public $last_error = '';
	public function prepare( $q, ...$a ) {
		$a = is_array( $a[0] ?? null ) ? $a[0] : $a;
		$i = 0;
		return preg_replace_callback( '/%[sid]/', function ( $m ) use ( &$i, $a ) {
			$v = $a[ $i++ ] ?? '';
			return '%i' === $m[0] || '%s' === $m[0] ? "'" . $v . "'" : (string) $v;
		}, str_replace( '%i', '%s', $q ) );
	}
	public function esc_like( $s ) {
		return addcslashes( $s, '_%\\' );
	}
	public function query( $q ) {
		$GLOBALS['t']['queries'][] = $q;
		return 0;
	}
	public function get_var( $q ) {
		if ( preg_match( "/SHOW TABLES LIKE '(.*)'/", $q, $m ) && 0 === strpos( stripslashes( $m[1] ), 'wp_rankweb_' ) ) {
			return stripslashes( $m[1] ); // the two redirect tables exist in this stand-in (empty); the other custom tables do not, so they are not copied
		}
		return null;
	}
	public function get_results( $q, $out = null ) {
		$rows = array();
		foreach ( $GLOBALS['t']['opts'] as $name => $value ) {
			if ( false !== strpos( $q, "'" . $name . "'" ) ) {
				$rows[] = array( 'option_name' => $name, 'option_value' => is_scalar( $value ) ? (string) $value : serialize( $value ), 'autoload' => 'yes' );
			}
		}
		return $rows;
	}
};

// Posts for the /sitemap/ page check: id => object; wp_trash_post() records the id.
function get_post( $id ) {
	return $GLOBALS['t_posts'][ (int) $id ] ?? null;
}
function wp_trash_post( $id ) {
	$GLOBALS['t']['trashed'][] = (int) $id;
	return true;
}

function t_run( string $root ): void {
	include $root . '/uninstall.php';
}

$documented = array( 'rankweb_faq_off_types', 'rankweb_seo_keep_listings', 'rankweb_default_share_image', 'rankweb_seo_endpoints_last', 'rankweb_seo_cache_gen', 'rankweb_seo_press_kw_1103', 'rankweb_seed_redirects_version', 'rankweb_sitemap_filtered', 'rankweb_html_sitemap_page', 'rankweb_faq_experiment', 'rankweb_health_log', 'rankweb_health_schema', 'rankweb_link_db', 'rankweb_link_index_version', 'rankweb_link_page_version', 'rankweb_link_index_built', 'rankweb_link_audit_state', 'rankweb_link_audit_summary', 'rankweb_link_audit_checks', 'rankweb_caps', 'rankweb_redirect_categories', 'rankweb_redirect_db', 'rankweb_redirect_active', 'rankweb_brand_logos', 'rankweb_conn_rankmath', 'rankweb_seo_delete_data' );
$events     = array( 'rankweb_seo_fill_daily', 'rankweb_seo_endpoints_watchdog', 'rankweb_seo_sitemap_daily', 'rankweb_faq_index_build', 'rankweb_health_build', 'rankweb_link_index_build', 'rankweb_link_audit', 'rankweb_video_sync' );
$seed       = function ( bool $delete ): array {
	$o = array(
		'rankweb_seo_settings'          => 'a:1:{s:3:"foo";s:3:"bar";}',
		'rankweb_caps'             => 'x',
		'rankweb_redirect_categories' => 'a:1:{s:1:"k";s:3:"Old";}',
		'rankweb_redirect_db'      => '1',
		'rankweb_redirect_active'  => '3',
		'rankweb_faq_off_types'         => 'a:0:{}',
		'blogname'                 => 'Keep Me',
		'unrelated_plugin_option'  => 'keep',
		'rank_math_modules'        => 'keep',
	);
	if ( $delete ) {
		$o['rankweb_seo_delete_data'] = 1;
	}
	return $o;
};

// 1. Delete data off: options and tables stay; events are still taken off.
$GLOBALS['t_uploads'] = $tmp . '/uploads-1';
$GLOBALS['t_roles']   = array( new T_Role( array( 'manage_rankweb' ) ) );
$GLOBALS['t_posts'] = array( 9 => (object) array( 'post_type' => 'page', 'post_status' => 'publish', 'post_content' => '<!-- wp:shortcode -->[rankweb_html_sitemap]<!-- /wp:shortcode -->' ) );
$o = $seed( false );
$o['rankweb_html_sitemap_page'] = 9;
t_reset( $o );
t_run( $root );
$check( empty( $GLOBALS['t']['trashed'] ), 'switch off: the sitemap page stays' );
$check( array() === $GLOBALS['t']['deleted'] && array() === $GLOBALS['t']['queries'], 'switch off: no option deleted, no query run' );
$check( ! is_dir( $tmp . '/uploads-1' ), 'switch off: no backup folder is made' );
$missing = array_diff( $events, $GLOBALS['t']['cleared'] );
$check( ! $missing, 'switch off: every scheduled event is taken off' . ( $missing ? ' (missing: ' . implode( ', ', $missing ) . ')' : '' ) );
$check( array() === $GLOBALS['t']['roles'], 'switch off: the capability stays on the roles' );

// 2. Delete data on.
$GLOBALS['t_uploads']  = $tmp . '/uploads-2';
$GLOBALS['t_roles']    = array( new T_Role( array( 'manage_rankweb', 'read' ) ), new T_Role( array( 'read' ) ) );
$o = $seed( true );
$o['rankweb_html_sitemap_page'] = 9;
$o['rankweb_brand_logos']       = array( 'google' => 5 );
$o['rankweb_conn_rankmath']     = '1';
t_reset( $o );
$GLOBALS['t']['fs_dirs'] = array( WP_CONTENT_DIR . '/cache/rankweb', $tmp . '/uploads-2/rankweb-fonts', WP_CONTENT_DIR . '/cache/other' );
t_run( $root );
$t = $GLOBALS['t'];
$check( ! array_diff( $documented, $t['deleted'] ), 'switch on: every documented option is deleted' . ( array_diff( $documented, $t['deleted'] ) ? ' (missing: ' . implode( ', ', array_diff( $documented, $t['deleted'] ) ) . ')' : '' ) );
$check( in_array( 'rankweb_seo_settings', $t['deleted'], true ), 'switch on: rankweb_seo_settings is deleted' );
$check( array( 9 ) === ( $t['trashed'] ?? array() ), 'switch on: the /sitemap/ page RankWeb made goes to the Trash' );
$check( ! array_intersect( array( 'blogname', 'unrelated_plugin_option', 'rank_math_modules' ), $t['deleted'] ), 'switch on: options that are not RankWeb\'s are untouched' );
$check( ! array_diff( array( 'rankweb_health', 'rankweb_faq_counts', 'rankweb_faq_index', 'rankweb_html_sitemap', 'rankweb_seed_redirects_wait', 'rankweb_sitemap_dir_pairs' ), $t['transients'] ), 'switch on: the named transients are deleted' );
$like = str_replace( '\\', '', implode( ' | ', $t['queries'] ) ); // esc_like() escapes the underscores
$check( false !== strpos( $like, '_transient_rankweb_seo_' ) && false !== strpos( $like, '_transient_timeout_rankweb_seo_' ), 'switch on: rankweb_seo_ transients and their timeouts are deleted by prefix' );
$check( false !== strpos( $like, '_transient_rankweb_' ) && false !== strpos( $like, '_transient_rankweb_faq_' ) && false !== strpos( $like, '_transient_rankweb_silo_error_' ) && false !== strpos( $like, '_transient_rankweb_link_audit_lock' ), 'switch on: rankweb_, rankweb_faq_, rankweb_silo_error_ and rankweb_link_audit_lock transients are deleted by prefix' );
$check( ! array_diff( $events, $t['cleared'] ) && in_array( 'rankweb_health_build(now)', $t['cleared'], true ) && in_array( 'rankweb_link_audit(more)', $t['cleared'], true ), 'switch on: every event is taken off, with and without its argument' );
$check( array( 'manage_rankweb' ) === $t['roles'] && ! $GLOBALS['t_roles'][0]->has_cap( 'manage_rankweb' ) && $GLOBALS['t_roles'][0]->has_cap( 'read' ), 'switch on: manage_rankweb is taken off the role that had it, other caps stay' );
sort( $t['fs_deleted'] );
$check( array( WP_CONTENT_DIR . '/cache/rankweb', $tmp . '/uploads-2/rankweb-fonts' ) === $t['fs_deleted'], 'switch on: only the cache and font folders are deleted' );
$drops = array_values( array_filter( $t['queries'], fn( $q ) => 0 === strpos( $q, 'DROP TABLE' ) ) );
$check( 7 === count( $drops ) && false !== strpos( implode( ' ', $drops ), 'wp_rankweb_link_keywords' ) && false !== strpos( implode( ' ', $drops ), 'wp_rankweb_silo_items' ), 'switch on: the five Internal links tables and the two redirect tables are dropped' );
$check( false !== strpos( implode( ' ', $drops ), 'wp_rankweb_redirects' ) && false !== strpos( implode( ' ', $drops ), 'wp_rankweb_404_log' ), 'switch on: RankWeb\'s own redirect list and 404 log tables are among them' );

$files = glob( $tmp . '/uploads-2/wugweb-backups/rankweb-uninstall-*.jsonl.gz' );
$check( 1 === count( $files ), 'backup: one file is written before anything is deleted' );
$lines = $files ? array_map( fn( $l ) => json_decode( $l, true ), array_filter( explode( "\n", (string) implode( '', gzfile( $files[0] ) ) ) ) ) : array();
$check( 'header' === ( $lines[0]['type'] ?? '' ) && 'rankweb' === ( $lines[0]['plugin'] ?? '' ), 'backup: the header names the plugin' );
$saved = array_column( array_filter( $lines, fn( $l ) => 'option' === ( $l['type'] ?? '' ) ), 'value', 'name' );
$check( isset( $saved['rankweb_seo_settings'], $saved['rankweb_caps'], $saved['rankweb_redirect_categories'], $saved['rankweb_faq_off_types'] ), 'backup: rankweb_seo_settings and the options about to be deleted are in the file' );
$check( isset( $saved['rankweb_redirect_db'], $saved['rankweb_redirect_active'] ), 'backup: the redirect store\'s options are in the file' );
$header = $lines[0] ?? array();
$check( in_array( 'wp_rankweb_redirects', (array) ( $header['tables'] ?? array() ), true ) && in_array( 'wp_rankweb_404_log', (array) ( $header['tables'] ?? array() ), true ), 'backup: the header names the two redirect tables, so their rows are copied before they are dropped' );
$check( ! isset( $saved['blogname'] ) && ! isset( $saved['rank_math_modules'] ), 'backup: only RankWeb\'s options are in it' );
$check( file_exists( $tmp . '/uploads-2/wugweb-backups/.htaccess' ), 'backup: the folder is closed to the web' );

// 3. InsightWeb's numbers stay inside rankweb_seo_settings.
$GLOBALS['t_uploads'] = $tmp . '/uploads-3';
$GLOBALS['t_roles']   = array();
$o                    = $seed( true );
$o['rankweb_seo_settings'] = array( 'search-insights' => array( 'n' => 1 ), 'other' => 2 );
t_reset( $o );
t_run( $root );
$check( array( 'search-insights' => array( 'n' => 1 ) ) === $GLOBALS['t']['opts']['rankweb_seo_settings'] && ! in_array( 'rankweb_seo_settings', $GLOBALS['t']['deleted'], true ), 'switch on: rankweb_seo_settings keeps only the search-insights key' );

// 3b. A sitemap page the owner has written in stays.
$GLOBALS['t_uploads'] = $tmp . '/uploads-3b';
$GLOBALS['t_posts']   = array( 9 => (object) array( 'post_type' => 'page', 'post_status' => 'publish', 'post_content' => '<p>Our pages</p>[rankweb_html_sitemap]' ) );
$o                    = $seed( true );
$o['rankweb_html_sitemap_page'] = 9;
t_reset( $o );
t_run( $root );
$check( empty( $GLOBALS['t']['trashed'] ), 'switch on: a sitemap page with the owner\'s own text stays' );
$GLOBALS['t_posts'] = array();

// 4. No backup, no delete.
$blocked = $tmp . '/blocked';
file_put_contents( $blocked, 'a file where the uploads folder should be' );
$GLOBALS['t_uploads'] = $blocked;
$GLOBALS['t_roles']   = array( new T_Role( array( 'manage_rankweb' ) ) );
t_reset( $seed( true ) );
$log = ini_get( 'error_log' );
ini_set( 'error_log', $tmp . '/errors.log' );
t_run( $root );
ini_set( 'error_log', (string) $log );
$check( array() === $GLOBALS['t']['deleted'] && array() === $GLOBALS['t']['queries'] && array() === $GLOBALS['t']['roles'], 'no backup: nothing is deleted, dropped or taken off' );
$check( false !== strpos( (string) @file_get_contents( $tmp . '/errors.log' ), 'backup not written' ), 'no backup: the reason is in the error log' );

// Clean up.
$rm = function ( string $d ) use ( &$rm ): void {
	foreach ( (array) glob( $d . '/{,.}*', GLOB_BRACE ) as $f ) {
		if ( in_array( basename( $f ), array( '.', '..' ), true ) ) {
			continue;
		}
		is_dir( $f ) ? $rm( $f ) : @unlink( $f );
	}
	@rmdir( $d );
};
$rm( $tmp );

echo $failed ? "\n$failed failed\n" : "\nAll passed\n";
exit( $failed ? 1 : 0 );
