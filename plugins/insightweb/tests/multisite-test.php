<?php
/**
 * Multisite (audit A27): a network activation sets up the other sites (at most 100 in the pass), a new site is set up when it
 * is created, and uninstall cleans every site in its own context, a page of 100 at a time. A site that fails is logged and the
 * pass goes on, with the current site restored each time. A single site is not switched at all.
 *
 * uninstall.php defines a function, so each uninstall case runs in its own process (IW_MODE selects it).
 *
 * Plain PHP with stand-ins for WordPress. Usage: php plugins/insightweb/tests/multisite-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
$GLOBALS['multi']       = true;
$GLOBALS['sites']       = array( 1, 2, 3 );
$GLOBALS['blog']        = 1;
$GLOBALS['stack']       = array();
$GLOBALS['log']         = array();
$GLOBALS['hooks']       = array();
$GLOBALS['delete_data'] = 0;
$GLOBALS['fail_blog']   = 0;
function __( $s ) { return $s; }
function is_multisite() { return $GLOBALS['multi']; }
function get_current_blog_id() { return $GLOBALS['blog']; }
function get_sites( $args = array() ) {
	$n      = (int) ( $args['number'] ?? 100 );
	$offset = (int) ( $args['offset'] ?? 0 );
	return -1 === $n ? array_slice( $GLOBALS['sites'], $offset ) : array_slice( $GLOBALS['sites'], $offset, $n );
}
function switch_to_blog( $id ) { $GLOBALS['stack'][] = $GLOBALS['blog']; $GLOBALS['blog'] = (int) $id; $GLOBALS['log'][] = 'switch ' . (int) $id; return true; }
function restore_current_blog() { $GLOBALS['blog'] = array_pop( $GLOBALS['stack'] ); $GLOBALS['log'][] = 'restore ' . $GLOBALS['blog']; return true; }
function add_action( $hook, $cb, $p = 10, $a = 1 ) { $GLOBALS['hooks'][ $hook ][] = $cb; $GLOBALS['prio'][ $hook ][] = $p; }
function plugin_basename( $file ) { return 'insightweb/insightweb.php'; }
function is_plugin_active_for_network( $plugin ) { return $GLOBALS['net_active']; }
$GLOBALS['net_active'] = true; // the plugin is network-active (the default); the one-site case sets it false
function add_filter( $hook, $cb, $p = 10, $a = 1 ) { $GLOBALS['hooks'][ $hook ][] = $cb; }
function apply_filters( $t, $v ) { return $v; }
function get_site_option( $name, $default = false ) { return $GLOBALS['site_opts'][ $name ] ?? $default; } // the network pass keeps its progress here (uninstall.php).
function update_site_option( $name, $value ) { $GLOBALS['site_opts'][ $name ] = $value; return true; }
function delete_site_option( $name ) { unset( $GLOBALS['site_opts'][ $name ] ); return true; }
function esc_html( $s ) { return $s; }
function esc_html__( $s, $domain = '' ) { return $s; }
function wp_die( $message = '', $title = '', $args = array() ) { throw new RuntimeException( (string) $message ); } // a delete that cannot finish stops here (uninstall.php).
function wp_doing_ajax() { return false; } // the stop is a wp_die here, as on the Delete page (uninstall-network.php).
function register_activation_hook( $f, $cb ) {}
function insightweb_si_install() { $GLOBALS['log'][] = 'install ' . $GLOBALS['blog']; }
function insightweb_caps_grant() { $GLOBALS['log'][] = 'caps ' . $GLOBALS['blog']; }
function reset_log() { $GLOBALS['log'] = array(); $GLOBALS['blog'] = 1; $GLOBALS['stack'] = array(); }
function installs() { return count( array_filter( $GLOBALS['log'], fn( $l ) => 0 === strpos( $l, 'install ' ) ) ); }
function get_option( $k, $d = false ) { return 'insightweb_delete_data' === $k ? $GLOBALS['delete_data'] : $d; }
function add_option( $k, $v = '', $d = '', $a = null ) { return true; }
function delete_option( $k ) { return true; }
function delete_transient( $k ) { return true; }
function delete_site_transient( $k ) { $GLOBALS['log'][] = 'delete_site_transient ' . $k; return true; }
function wp_unschedule_hook( $h ) { $GLOBALS['log'][] = 'unschedule ' . $h . '@' . $GLOBALS['blog']; return 0; }
function wp_upload_dir( $d = null, $c = true ) { return array( 'basedir' => '/tmp/iw-uploads' ); }
function trailingslashit( $s ) { return rtrim( $s, '/' ) . '/'; }
function wp_delete_file( $f ) { return true; }
function wp_cache_flush() { $GLOBALS['log'][] = 'cache flush'; return true; }
class WpdbStub {
	public $prefix  = 'wp_';
	public $options = 'wp_options';
	public $usermeta = 'wp_usermeta';
	public function prepare( $q, ...$a ) { return $q; }
	public function query( $q ) {
		if ( $GLOBALS['fail_blog'] && $GLOBALS['fail_blog'] === $GLOBALS['blog'] ) {
			throw new RuntimeException( 'database gone' );
		}
		$GLOBALS['log'][] = 'query@' . $GLOBALS['blog'];
		return 0;
	}
	public function esc_like( $s ) { return $s; }
}
$GLOBALS['wpdb'] = new WpdbStub();

$fail = 0;
$t    = function ( bool $ok, string $what ) use ( &$fail ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$fail;
	}
};

require_once dirname( __DIR__ ) . '/includes/core/multisite.php';

$mode = (string) getenv( 'IW_MODE' ); // '' (the network cases), 'single', 'fail' or 'pages': each uninstall case is its own process.

if ( '' === $mode ) {
	// 1. A single site: network activation does nothing (the activation hooks set up the current site).
	$GLOBALS['multi'] = false;
	reset_log();
	insightweb_si_network_activate( true );
	$t( array() === $GLOBALS['log'], 'single site: network activation switches to no site' );
	$GLOBALS['multi'] = true;

	// 2. Network activation from the main site: each other site is set up while it is current, then the main site is restored.
	reset_log();
	insightweb_si_network_activate( true );
	$want = array( 'switch 2', 'install 2', 'caps 2', 'restore 1', 'switch 3', 'install 3', 'caps 3', 'restore 1' );
	$t( $want === $GLOBALS['log'], 'network: each other site is set up while current (' . implode( ', ', $GLOBALS['log'] ) . ')' );
	$t( 1 === $GLOBALS['blog'], 'network: the main site is current again afterwards' );

	// 3. Not network-wide: nothing more than the activation hooks of the current site.
	reset_log();
	insightweb_si_network_activate( false );
	$t( array() === $GLOBALS['log'], 'network: activation for one site only switches to none' );

	// 4. At most 100 sites in the pass: the first 100 ids, not counting the current site.
	$GLOBALS['sites'] = range( 1, 150 );
	reset_log();
	insightweb_si_network_activate( true );
	$t( 99 === installs(), 'network: at most 100 sites in the pass, the current one excluded (' . installs() . ' installed)' );
	$t( ! in_array( 'install 101', $GLOBALS['log'], true ), 'network: a site past the first 100 is left to its first load' );
	$GLOBALS['sites'] = array( 1, 2, 3 );

	// 5. A new site: set up while it is current.
	reset_log();
	$cb = $GLOBALS['hooks']['wp_initialize_site'][0];
	$cb( (object) array( 'blog_id' => 5 ) );
	$t( array( 'switch 5', 'install 5', 'caps 5', 'restore 1' ) === $GLOBALS['log'], 'new site: wp_initialize_site sets it up while it is current' );

	// 5b. Active on one site only (not network-wide): a new site gets nothing, not even a switch.
	$GLOBALS['net_active'] = false;
	reset_log();
	$cb( (object) array( 'blog_id' => 6 ) );
	$t( array() === $GLOBALS['log'], 'new site, active on one site only: a new site gets nothing (' . implode( ', ', $GLOBALS['log'] ) . ')' );
	$GLOBALS['net_active'] = true;

	// 5c. The new-site hook runs after core's own wp_initialize_site callback (priority 10), so the roles exist when we grant.
	$t( 20 <= (int) ( $GLOBALS['prio']['wp_initialize_site'][0] ?? 0 ), 'new site: hooked at priority 20 or later, after core\'s callback at 10 (' . (int) ( $GLOBALS['prio']['wp_initialize_site'][0] ?? 0 ) . ')' );

	// 6. Uninstall on a network of sites 1 and 2: each site's schedules are removed in its context; the registry cache once.
	$GLOBALS['sites'] = array( 1, 2 );
	reset_log();
	define( 'WP_UNINSTALL_PLUGIN', true );
	global $wpdb;
	$wpdb = $GLOBALS['wpdb'];
	require dirname( __DIR__ ) . '/uninstall.php';
	$unsched = array_values( array_unique( array_filter( $GLOBALS['log'], fn( $l ) => 0 === strpos( $l, 'unschedule insightweb_geo_refresh@' ) ) ) );
	$t( array( 'unschedule insightweb_geo_refresh@1', 'unschedule insightweb_geo_refresh@2' ) === $unsched, 'uninstall: each site\'s schedules are removed while it is current' );
	$t( 1 === count( array_filter( $GLOBALS['log'], fn( $l ) => 'delete_site_transient insightweb_reg_registry' === $l ) ), 'uninstall: the network registry cache is deleted once' );
	$t( 1 === $GLOBALS['blog'] && array() === $GLOBALS['stack'], 'uninstall: the main site is current afterwards, nothing left switched' );
	// The object cache is flushed once, after the last site, not once per site (the cache is shared by the network).
	$flush_at = array_keys( array_filter( $GLOBALS['log'], fn( $l ) => 'cache flush' === $l ) );
	$last_restore = max( array_keys( array_filter( $GLOBALS['log'], fn( $l ) => 0 === strpos( $l, 'restore ' ) ) ) );
	$t( 1 === count( $flush_at ) && $flush_at[0] > $last_restore, 'uninstall: the object cache is flushed once, after the last site (' . count( $flush_at ) . ' flushes)' );

	// 7. The other uninstall cases, each in its own process.
	foreach ( array( 'single', 'fail', 'pages' ) as $case ) {
		$out = (string) shell_exec( 'IW_MODE=' . $case . ' ' . escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' 2>&1' );
		$t( false !== strpos( $out, 'All passed' ) && false === strpos( $out, 'FAIL' ), $case . ': the uninstall case passes in its own process' );
		if ( false === strpos( $out, 'All passed' ) ) {
			echo $out;
		}
	}
	// 8. A deleted site: WordPress offers its tables to the wpmu_drop_tables filter (the site is current then).
	$GLOBALS['blog']        = 5;
	$GLOBALS['wpdb']->prefix = 'wp_5_';
	$drop = null;
	foreach ( $GLOBALS['hooks']['wpmu_drop_tables'] ?? array() as $cb ) {
		$drop = $cb;
	}
	$base = array( 'wp_5_posts', 'wp_5_options' );
	$GLOBALS['delete_data'] = 0;
	$kept = is_callable( $drop ) ? (array) $drop( $base, 5 ) : array();
	$t( is_callable( $drop ) && array( 'wp_5_posts', 'wp_5_options', 'wp_5_insightweb_visits' ) === $kept, 'drop: with the data switch off, only the visitor table goes with a deleted site (' . implode( ', ', $kept ) . ')' );
	$GLOBALS['delete_data'] = 1;
	$all = is_callable( $drop ) ? (array) $drop( $base, 5 ) : array();
	$names = insightweb_si_site_table_names();
	$iw = array_values( array_filter( $all, fn( $name ) => 0 === strpos( $name, 'wp_5_insightweb_' ) ) );
	$t( count( $names ) + 1 === count( $iw ) && 2 + count( $iw ) === count( $all ) && in_array( 'wp_5_insightweb_rec_links', $iw, true ), 'drop: with the data switch on, the site\'s ' . count( $iw ) . ' InsightWeb tables go too (11 plus the visits table), beside its 2 base tables' );
	$t( ! in_array( 'wp_5_insightweb_keywords', $all, true ) && ! in_array( 'wp_5_insightweb_kw_map', $all, true ), 'drop: the keyword tables, shared with SourceWeb, are never dropped' );
	$src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/core/site-cleanup.php' ); // the clean-up moved here from uninstall.php.
	$same = true;
	foreach ( $names as $name ) {
		$same = $same && false !== strpos( $src, "'" . $name . "'" );
	}
	$t( $same, 'drop: the table names are the ones uninstall.php drops' );
	$GLOBALS['blog']        = 1;
	$GLOBALS['wpdb']->prefix = 'wp_';
	$GLOBALS['delete_data'] = 0;

} elseif ( 'single' === $mode ) {
	$GLOBALS['multi'] = false;
	define( 'WP_UNINSTALL_PLUGIN', true );
	global $wpdb;
	$wpdb = $GLOBALS['wpdb'];
	require dirname( __DIR__ ) . '/uninstall.php';
	$unsched = array_values( array_unique( array_filter( $GLOBALS['log'], fn( $l ) => 0 === strpos( $l, 'unschedule insightweb_geo_refresh@' ) ) ) );
	$t( array( 'unschedule insightweb_geo_refresh@1' ) === $unsched, 'single site: uninstall unschedules on the current site only' );
	$t( ! in_array( 'delete_site_transient insightweb_reg_registry', $GLOBALS['log'], true ), 'single site: no network cache call' );
	$t( 1 === $GLOBALS['blog'] && array() === $GLOBALS['stack'], 'single site: nothing switched' );
} elseif ( 'fail' === $mode ) {
	// Sites 1, 2 and 3; the database fails on site 2. Its error is logged, sites 1 and 3 are cleaned, the main site is restored.
	$GLOBALS['sites']     = array( 1, 2, 3 );
	$GLOBALS['fail_blog'] = 2;
	$file                 = tempnam( sys_get_temp_dir(), 'iw-errlog' );
	ini_set( 'error_log', $file );
	define( 'WP_UNINSTALL_PLUGIN', true );
	global $wpdb;
	$wpdb = $GLOBALS['wpdb'];
	// A site that is not cleaned keeps the plugin (uninstall.php): the delete goes on to the sites after it, then stops.
	$stop = '';
	try {
		require dirname( __DIR__ ) . '/uninstall.php';
	} catch ( RuntimeException $e ) {
		$stop = $e->getMessage();
	}
	$unsched = array_values( array_unique( array_filter( $GLOBALS['log'], fn( $l ) => 0 === strpos( $l, 'unschedule insightweb_geo_refresh@' ) ) ) );
	$t( array( 'unschedule insightweb_geo_refresh@1', 'unschedule insightweb_geo_refresh@3' ) === $unsched, 'failing site: the sites after it are still cleaned (' . implode( ', ', $unsched ) . ')' );
	$t( 1 === $GLOBALS['blog'] && array() === $GLOBALS['stack'], 'failing site: the main site is restored, nothing left switched' );
	$logged = (string) file_get_contents( $file );
	$t( false !== strpos( $logged, 'site 2 was not cleaned: database gone' ), 'failing site: its error is logged with its id' );
	$t( false !== strpos( $stop, '1 site(s) could not be cleaned (ids 2)' ), 'failing site: the delete stops and names the id (' . $stop . ')' );
	$t( isset( $GLOBALS['site_opts']['insightweb_uninstall_progress'] ), 'failing site: the progress is kept, so the next delete retries site 2' );
	unlink( $file );
} elseif ( 'pages' === $mode ) {
	// 250 sites: three pages of 100, 100 and 50. Every site is cleaned, and each page extends the time limit.
	$GLOBALS['sites'] = range( 1, 250 );
	define( 'WP_UNINSTALL_PLUGIN', true );
	global $wpdb;
	$wpdb = $GLOBALS['wpdb'];
	require dirname( __DIR__ ) . '/uninstall.php';
	$unsched = array_values( array_unique( array_filter( $GLOBALS['log'], fn( $l ) => 0 === strpos( $l, 'unschedule insightweb_geo_refresh@' ) ) ) );
	$t( 250 === count( $unsched ), 'pages: all 250 sites are cleaned, across three pages (' . count( $unsched ) . ')' );
	$t( 1 === $GLOBALS['blog'] && array() === $GLOBALS['stack'], 'pages: the main site is restored afterwards' );
}

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
