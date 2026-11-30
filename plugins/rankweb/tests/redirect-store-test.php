<?php
/**
 * RankWeb's own redirect store (includes/modules/redirects/redirect-store.php) against a stand-in wpdb that keeps the two tables in memory
 * and reads the prepared SQL it is given: installing the tables, adding, changing, deleting and switching rules, the
 * checks that refuse a duplicate, a loop or a host that is not allowed, the lookup a page view makes, hits, the 410 and
 * the redirect answers, the 404 log (path only, 1000 rows at most, purge, off unless set), Rank Math taking over the
 * list, pausing redirects to a trashed item, and the routes' callbacks. WordPress is not loaded; the matcher itself is
 * tested in RedirectEngineTest.php, the routes' permissions in ToolScreensRedirectsTest.php.
 *
 * Usage: php plugins/rankweb/tests/redirect-store-test.php
 *
 * @package rankweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.PHP.DiscouragedPHPFunctions, WordPress.NamingConventions.PrefixAllGlobals, Universal.Files.SeparateFunctionsFromOO, Squiz.Commenting, WordPress.WP.GlobalVariablesOverride, Generic.Files.OneObjectStructurePerFile -- a command-line test with WordPress stand-ins.
if ( 'cli' !== PHP_SAPI ) {
	exit;
}

$tmp = sys_get_temp_dir() . '/rankweb-redirect-store-' . getmypid();
@mkdir( $tmp . '/wp-admin/includes', 0777, true );
file_put_contents( $tmp . '/wp-admin/includes/upgrade.php', "<?php\n" );
define( 'ABSPATH', $tmp . '/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'ARRAY_A', 'ARRAY_A' );

$failed = 0;
$check  = function ( bool $ok, string $what ) use ( &$failed ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$failed;
	}
};

/* ---------- WordPress stand-ins ---------- */

$GLOBALS['t'] = array();
function t_reset(): void {
	$GLOBALS['t'] = array(
		'opts'      => array(),
		'cache'     => array(),
		'rm_on'     => false,
		'dbdelta'   => array(),
		'next_id'   => 1,
		'red'       => array(),
		'log'       => array(),
		'log_id'    => 1,
		'queries'   => 0,
		'is_404'    => true,
		'preview'   => false,
		'filters'   => array(),
		'actions'   => array(),
		'sent'      => null,
		'insert_id' => 0,
	);
	$_SERVER['REQUEST_URI']    = '/';
	$_SERVER['REQUEST_METHOD'] = 'GET';
}
function get_option( $n, $d = false ) {
	return array_key_exists( $n, $GLOBALS['t']['opts'] ) ? $GLOBALS['t']['opts'][ $n ] : $d;
}
function update_option( $n, $v, $a = null ) {
	$GLOBALS['t']['opts'][ $n ] = $v;
	return true;
}
function wp_cache_get( $k, $g = '' ) {
	return $GLOBALS['t']['cache'][ $g ][ $k ] ?? false;
}
function wp_cache_set( $k, $v, $g = '', $e = 0 ) {
	$GLOBALS['t']['cache'][ $g ][ $k ] = $v;
	return true;
}
function wp_cache_delete( $k, $g = '' ) {
	unset( $GLOBALS['t']['cache'][ $g ][ $k ] );
	return true;
}
function apply_filters( $tag, $value, ...$rest ) {
	return isset( $GLOBALS['t']['filters'][ $tag ] ) ? ( $GLOBALS['t']['filters'][ $tag ] )( $value ) : $value;
}
function add_action( $tag, $fn, $prio = 10, $args = 1 ) {
	$GLOBALS['t']['actions'][ $tag ][ $prio ] = $fn;
	return true;
}
function add_filter( $tag, $fn, $prio = 10, $args = 1 ) {
	$GLOBALS['t']['added_filters'][ $tag ][] = $fn;
	return true;
}
function home_url( $p = '' ) {
	return 'https://example.org' . $p;
}
function wp_parse_url( $u, $c = -1 ) {
	return parse_url( (string) $u, $c );
}
function untrailingslashit( $s ) {
	return rtrim( (string) $s, '/\\' );
}
function __( $s, $d = '' ) {
	return $s;
}
function esc_html( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES );
}
function sanitize_text_field( $s ) {
	return trim( (string) $s );
}
function wp_unslash( $s ) {
	return $s;
}
function current_user_can( $c ) {
	return ! empty( $GLOBALS['t']['can'] ) && 'manage_options' === $c;
}
function is_user_logged_in() {
	return false;
}
function is_admin() {
	return false;
}
function wp_doing_ajax() {
	return false;
}
function wp_doing_cron() {
	return false;
}
function is_preview() {
	return $GLOBALS['t']['preview'];
}
function is_customize_preview() {
	return false;
}
function is_404() {
	return $GLOBALS['t']['is_404'];
}
function nocache_headers() {}
function dbDelta( $sql ) {
	$GLOBALS['t']['dbdelta'][] = $sql;
	return array();
}
function rest_ensure_response( $v ) {
	return $v;
}
function wp_safe_redirect( $url, $status = 302, $by = '' ) {
	$GLOBALS['t']['sent'] = array( 'redirect', $url, $status, $by );
	throw new RuntimeException( 'sent' );
}
function wp_die( $msg = '', $title = '', $args = array() ) {
	$GLOBALS['t']['sent'] = array( 'die', $msg, $title, (int) ( $args['response'] ?? 0 ) );
	throw new RuntimeException( 'sent' );
}
function rankweb_rank_math_redirect( $p, $t, $c = 'exact', $code = 301 ) {
	$GLOBALS['t']['rm_added'][] = array( $p, $t, $c, $code );
	return 99;
}
function rankweb_redirect_category_of( $s, $c ) {
	return 'Seasonal';
}
class WP_Error {
	public $code;
	public $message;
	public $data;
	public function __construct( $code = '', $message = '', $data = '' ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}
}
function is_wp_error( $v ) {
	return $v instanceof WP_Error;
}
class WP_REST_Request {
	public $params = array();
	public function __construct( array $p = array() ) {
		$this->params = $p;
	}
	public function get_param( $k ) {
		return $this->params[ $k ] ?? null;
	}
}
eval( 'namespace RankMath; class Helper { public static function is_module_active( $m ) { return ! empty( $GLOBALS["t"]["rm_on"] ); } }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- a Rank Math stand-in

/** wpdb with the two tables in memory; it reads the SQL that prepare() built. */
class T_Wpdb {
	public $prefix     = 'wp_';
	public $insert_id  = 0;
	public $last_error = '';
	public function get_charset_collate() {
		return 'DEFAULT CHARACTER SET utf8mb4';
	}
	public function esc_like( $s ) {
		return addcslashes( $s, '_%\\' );
	}
	public function prepare( $q, ...$a ) {
		$a = is_array( $a[0] ?? null ) ? $a[0] : $a;
		$i = 0;
		return preg_replace_callback(
			'/%[sid]/',
			function ( $m ) use ( &$i, $a ) {
				$v = $a[ $i++ ] ?? '';
				if ( '%i' === $m[0] ) {
					return '`' . $v . '`';
				}
				return '%s' === $m[0] ? "'" . str_replace( "'", "''", (string) $v ) . "'" : (string) (int) $v;
			},
			$q
		);
	}
	private function red_rows(): array {
		return array_values( $GLOBALS['t']['red'] );
	}
	public function insert( $table, $data, $fmt = null ) {
		if ( 'wp_rankweb_redirects' === $table ) {
			$id                         = $GLOBALS['t']['next_id']++;
			$GLOBALS['t']['red'][ $id ] = $data + array( 'id' => $id, 'hits' => 0, 'last_hit' => null );
			$this->insert_id            = $id;
			return 1;
		}
		return false;
	}
	public function update( $table, $data, $where, $f = null, $wf = null ) {
		$id = (int) $where['id'];
		if ( isset( $GLOBALS['t']['red'][ $id ] ) ) {
			$GLOBALS['t']['red'][ $id ] = $data + $GLOBALS['t']['red'][ $id ];
			return 1;
		}
		return 0;
	}
	public function delete( $table, $where, $f = null ) {
		$id = (int) $where['id'];
		if ( 'wp_rankweb_redirects' === $table ) {
			unset( $GLOBALS['t']['red'][ $id ] );
		} else {
			unset( $GLOBALS['t']['log'][ $id ] );
		}
		return 1;
	}
	public function query( $q ) {
		++$GLOBALS['t']['queries'];
		if ( preg_match( '/^UPDATE `wp_rankweb_redirects` SET hits = hits \+ 1, last_hit = \'([^\']*)\' WHERE id = (\d+)/', $q, $m ) ) {
			$GLOBALS['t']['red'][ (int) $m[2] ]['hits']++;
			$GLOBALS['t']['red'][ (int) $m[2] ]['last_hit'] = $m[1];
			return 1;
		}
		if ( preg_match( "/^INSERT INTO `wp_rankweb_404_log` \( path, hits, last_seen \) VALUES \( '([^']*)', 1, '([^']*)' \)/", $q, $m ) ) {
			foreach ( $GLOBALS['t']['log'] as $id => $row ) {
				if ( $row['path'] === $m[1] ) {
					$GLOBALS['t']['log'][ $id ]['hits']++;
					$GLOBALS['t']['log'][ $id ]['last_seen'] = $m[2];
					return 2;
				}
			}
			$id                         = $GLOBALS['t']['log_id']++;
			$GLOBALS['t']['log'][ $id ] = array( 'id' => $id, 'path' => $m[1], 'hits' => 1, 'last_seen' => $m[2] );
			return 1;
		}
		if ( preg_match( '/^DELETE FROM `wp_rankweb_404_log` WHERE id NOT IN .*LIMIT (\d+)/', $q, $m ) ) {
			$rows = $GLOBALS['t']['log'];
			uasort( $rows, fn( $a, $b ) => array( $b['last_seen'], $b['id'] ) <=> array( $a['last_seen'], $a['id'] ) );
			$keep = array_slice( array_keys( $rows ), 0, (int) $m[1] );
			foreach ( array_keys( $GLOBALS['t']['log'] ) as $id ) {
				if ( ! in_array( $id, $keep, true ) ) {
					unset( $GLOBALS['t']['log'][ $id ] );
				}
			}
			return 1;
		}
		if ( 0 === strpos( $q, 'TRUNCATE TABLE `wp_rankweb_404_log`' ) ) {
			$GLOBALS['t']['log'] = array();
			return 0;
		}
		return false;
	}
	public function get_var( $q ) {
		++$GLOBALS['t']['queries'];
		if ( preg_match( '/^SELECT COUNT\(\*\) FROM `wp_rankweb_redirects` WHERE (.*)$/', $q, $m ) ) {
			return count( $this->filtered( $m[1] ) );
		}
		if ( preg_match( "/^SELECT id FROM `wp_rankweb_redirects` WHERE source_hash = '([^']*)' AND match_type = '([^']*)' LIMIT 1/", $q, $m ) ) {
			foreach ( $this->red_rows() as $r ) {
				if ( $r['source_hash'] === $m[1] && $r['match_type'] === $m[2] ) {
					return $r['id'];
				}
			}
			return null;
		}
		if ( preg_match( "/^SELECT id FROM `wp_rankweb_404_log` WHERE path = '([^']*)'/", $q, $m ) ) {
			foreach ( $GLOBALS['t']['log'] as $r ) {
				if ( $r['path'] === $m[1] ) {
					return $r['id'];
				}
			}
			return null;
		}
		return null;
	}
	public function get_row( $q, $out = null ) {
		if ( preg_match( '/^SELECT \* FROM `wp_rankweb_redirects` WHERE id = (\d+)/', $q, $m ) ) {
			return $GLOBALS['t']['red'][ (int) $m[1] ] ?? null;
		}
		return null;
	}
	private function by_destination( $q ) {
		if ( preg_match( '/^SELECT id, source, match_type FROM `wp_rankweb_redirects` WHERE active = 1 AND destination IN \( (.*) \) LIMIT 50$/', $q, $m ) ) {
			preg_match_all( "/'([^']*)'/", $m[1], $d );
			return array_values( array_filter( $this->red_rows(), fn( $r ) => $r['active'] && in_array( $r['destination'], $d[1], true ) ) );
		}
		return null;
	}
	/** Rows matching the WHERE parts the store builds (active, LIKE). */
	private function filtered( string $where ): array {
		$rows = $this->red_rows();
		if ( preg_match( '/active = (\d)/', $where, $a ) && false === strpos( $where, 'AND active = 1 AND' ) ) {
			$rows = array_filter( $rows, fn( $r ) => (int) $r['active'] === (int) $a[1] );
		}
		if ( preg_match( "/LIKE '%(.*?)%' OR destination/", $where, $l ) ) {
			$term = str_replace( '\\', '', $l[1] );
			$rows = array_filter( $rows, fn( $r ) => false !== stripos( $r['source'] . ' ' . $r['destination'], $term ) );
		}
		return array_values( $rows );
	}
	public function get_results( $q, $out = null ) {
		++$GLOBALS['t']['queries'];
		$by = $this->by_destination( $q );
		if ( null !== $by ) {
			return $by;
		}
		if ( preg_match( "/FROM `wp_rankweb_redirects` WHERE active = 1 AND match_type = 'exact' AND source_hash IN \( (.*) \) ORDER BY id$/", $q, $m ) ) {
			preg_match_all( "/'([0-9a-f]{32})'/", $m[1], $h );
			return array_values( array_filter( $this->red_rows(), fn( $r ) => $r['active'] && 'exact' === $r['match_type'] && in_array( $r['source_hash'], $h[1], true ) ) );
		}
		if ( preg_match( "/FROM `wp_rankweb_redirects` WHERE active = 1 AND match_type = 'regex' ORDER BY id LIMIT (\d+)/", $q, $m ) ) {
			return array_slice( array_values( array_filter( $this->red_rows(), fn( $r ) => $r['active'] && 'regex' === $r['match_type'] ) ), 0, (int) $m[1] );
		}
		if ( preg_match( '/^SELECT source, match_type, destination, status_code FROM `wp_rankweb_redirects` WHERE active = 1 ORDER BY id/', $q ) ) {
			return array_values( array_filter( $this->red_rows(), fn( $r ) => $r['active'] ) );
		}
		if ( preg_match( '/^SELECT \* FROM `wp_rankweb_redirects` WHERE (.*) ORDER BY `(\w+)` (ASC|DESC), id DESC LIMIT (\d+) OFFSET (\d+)$/', $q, $m ) ) {
			$rows = $this->filtered( $m[1] );
			$col  = $m[2];
			usort( $rows, fn( $a, $b ) => 'ASC' === $m[3] ? ( $a[ $col ] <=> $b[ $col ] ) : ( $b[ $col ] <=> $a[ $col ] ) );
			return array_slice( $rows, (int) $m[5], (int) $m[4] );
		}
		if ( preg_match( '/^SELECT id, path, hits, last_seen FROM `wp_rankweb_404_log` ORDER BY last_seen DESC, id DESC LIMIT (\d+)/', $q, $m ) ) {
			$rows = $GLOBALS['t']['log'];
			uasort( $rows, fn( $a, $b ) => array( $b['last_seen'], $b['id'] ) <=> array( $a['last_seen'], $a['id'] ) );
			return array_slice( array_values( $rows ), 0, (int) $m[1] );
		}
		return array();
	}
}

t_reset();
$GLOBALS['wpdb'] = new T_Wpdb();
require_once dirname( __DIR__ ) . '/includes/modules/redirects/redirect-store.php';

$save = fn( array $in, int $id = 0 ) => rankweb_redirect_native_save( $id, $in );
$req  = fn( array $p ) => new WP_REST_Request( $p );
$sent = function ( callable $fn ) {
	$GLOBALS['t']['sent'] = null;
	try {
		$fn();
	} catch ( RuntimeException $e ) {
		unset( $e );
	}
	return $GLOBALS['t']['sent'];
};

/* ---------- Which list ---------- */

$check( 'native' === rankweb_redirect_store(), 'Rank Math off: the list is RankWeb\'s own' );
$GLOBALS['t']['rm_on'] = true;
$check( 'rankmath' === rankweb_redirect_store(), 'Rank Math\'s Redirections on: the list is Rank Math\'s' );
$check( 99 === rankweb_redirect_store_add( 'a', '/b/' ) && array( 'a', '/b/', 'exact', 301 ) === $GLOBALS['t']['rm_added'][0], 'adding goes through Rank Math\'s call while it is the list' );
$check( 0 === count( $GLOBALS['t']['red'] ), 'nothing is written to RankWeb\'s table then' );
$r = rankweb_redirect_rest_list( $req( array() ) );
$check( is_wp_error( $r ) && 409 === $r->data['status'], 'the list routes answer 409 while Rank Math\'s list is in use' );
$check( is_wp_error( rankweb_redirect_rest_save( $req( array( 'source' => '/a', 'destination' => '/b' ) ) ) ) && is_wp_error( rankweb_redirect_rest_purge() ), 'so do save and purge' );
$GLOBALS['t']['rm_on'] = false;

/* ---------- Tables ---------- */

rankweb_redirect_maybe_install();
$sql = implode( ' ', $GLOBALS['t']['dbdelta'] );
$check( 2 === count( $GLOBALS['t']['dbdelta'] ) && false !== strpos( $sql, 'CREATE TABLE wp_rankweb_redirects' ) && false !== strpos( $sql, 'CREATE TABLE wp_rankweb_404_log' ), 'both tables are created with dbDelta' );
$check( '1' === get_option( 'rankweb_redirect_db' ), 'the version is stored' );
rankweb_redirect_maybe_install();
$check( 2 === count( $GLOBALS['t']['dbdelta'] ), 'with the version current nothing runs again' );
$check( false === strpos( $sql, 'user_agent' ) && false === strpos( $sql, 'referer' ) && false === strpos( $sql, 'ip' . ' ' ) && false !== strpos( $sql, 'path varchar(191)' ), 'the 404 table has a path and counts, no address, browser or referrer' );

/* ---------- Adding, changing, deleting ---------- */

$r = $save( array( 'source' => 'Old-Page/', 'destination' => 'https://example.org/new/' ) );
$check( $r['ok'] && 1 === $r['id'], 'a rule is added' );
$row = rankweb_redirect_native_get( 1 );
$check( '/Old-Page' === $row['source'] && '/new/' === $row['destination'] && 301 === $row['status_code'] && 1 === $row['active'] && 0 === $row['hits'], 'it is stored tidied: source as a path, destination relative to the site' );
$check( 1 === get_option( 'rankweb_redirect_active' ), 'the count of active rules a page view reads is kept' );
$d = $save( array( 'source' => '/old-page', 'destination' => '/other/' ) );
$check( ! $d['ok'] && false !== strpos( implode( ' ', $d['errors'] ), 'already in the list' ), 'the same source (any case, with or without the slash) is refused' );
$d = $save( array( 'source' => '/x', 'destination' => 'https://elsewhere.test/' ) );
$check( ! $d['ok'] && false !== strpos( implode( ' ', $d['errors'] ), 'allowed list' ), 'a host that is not allowed is refused' );
$GLOBALS['t']['filters']['rankweb_redirect_allowed_hosts'] = fn( $h ) => array_merge( $h, array( 'elsewhere.test', 'bad host!', 'https://shop.example.net/' ) );
$check( array( 'elsewhere.test', 'shop.example.net' ) === rankweb_redirect_allowed_hosts(), 'the filter adds hosts; entries that are not hosts are dropped' );
$d = $save( array( 'source' => '/x', 'destination' => 'https://elsewhere.test/' ) );
$check( $d['ok'] && 'https://elsewhere.test/' === rankweb_redirect_native_get( $d['id'] )['destination'], 'an allowed host is accepted' );
$d = $save( array( 'source' => '/loop-a', 'destination' => '/loop-b/' ) );
$e = $save( array( 'source' => '/loop-b', 'destination' => '/loop-a/' ) );
$check( $d['ok'] && ! $e['ok'] && false !== strpos( implode( ' ', $e['errors'] ), 'loop' ), 'a rule that would close a loop with the list is refused' );
$save( array( 'source' => '/c1', 'destination' => '/c2/' ) );
$save( array( 'source' => '/c2', 'destination' => '/c3/' ) );
$save( array( 'source' => '/c3', 'destination' => '/c4/' ) );
$save( array( 'source' => '/c4', 'destination' => '/c5/' ) );
$e = $save( array( 'source' => '/c5', 'destination' => '/c6/' ) );
$check( ! $e['ok'] && false !== strpos( implode( ' ', $e['errors'] ), 'more than 4' ), 'a chain longer than four is refused' );
$e = $save( array( 'source' => '/wp-admin/x', 'destination' => '/b/' ) );
$check( ! $e['ok'], 'a blocked path is refused' );
$e = $save( array( 'source' => '^(.*)$', 'match_type' => 'regex', 'destination' => '/n/$1' ) );
$check( ! $e['ok'] && false !== strpos( implode( ' ', $e['errors'] ), 'own destination' ), 'a regex that matches its own destination is refused' );
$m = $save( array( 'source' => '^news/(.*)$', 'match_type' => 'regex', 'destination' => '/blog/$1' ) );
$check( $m['ok'], 'a good regex is stored' );
$g = $save( array( 'source' => '/retired', 'destination' => '', 'status_code' => 410 ) );
$check( $g['ok'] && '' === rankweb_redirect_native_get( $g['id'] )['destination'], 'a 410 needs no destination' );

$u = $save( array_merge( rankweb_redirect_native_get( 1 ), array( 'destination' => '/newer/' ) ), 1 );
$check( $u['ok'] && '/newer/' === rankweb_redirect_native_get( 1 )['destination'] && 1 === $u['id'], 'a rule can be changed (its own source is not a duplicate of itself)' );
$ids = array_keys( $GLOBALS['t']['red'] );

$list = rankweb_redirect_native_list( array( 'per_page' => 3, 'page' => 1, 'orderby' => 'id', 'order' => 'asc' ) );
$check( count( $ids ) === $list['total'] && 3 === count( $list['items'] ) && (int) ceil( count( $ids ) / 3 ) === $list['pages'] && 1 === $list['items'][0]['id'], 'the list is paged and ordered' );
$s = rankweb_redirect_native_list( array( 'search' => 'retired' ) );
$check( 1 === $s['total'] && '/retired' === $s['items'][0]['source'], 'search finds by source' );
$s = rankweb_redirect_native_list( array( 'search' => 'blog/' ) );
$check( 1 === $s['total'], 'search finds by destination' );
$s = rankweb_redirect_native_list( array( 'search' => "x'; DROP TABLE y;--" ) );
$check( 0 === $s['total'], 'a search with SQL in it is only a search' );
$s = rankweb_redirect_native_list( array( 'orderby' => 'evil; DROP', 'order' => 'sideways', 'per_page' => 9999 ) );
$check( count( $ids ) === $s['total'] && 100 >= count( $s['items'] ), 'an unknown column or direction falls back; a page is 100 at most' );

$a = rankweb_redirect_rest_active( $req( array( 'id' => 1, 'active' => false ) ) );
$check( 0 === $a['item']['active'] && count( $ids ) - 1 === get_option( 'rankweb_redirect_active' ), 'a rule can be switched off (and the count follows)' );
$s = rankweb_redirect_native_list( array( 'status' => 'inactive' ) );
$check( 1 === $s['total'], 'the list can show the inactive ones' );
$a = rankweb_redirect_rest_active( $req( array( 'id' => 1, 'active' => true ) ) );
$check( 1 === $a['item']['active'], 'and back on' );
$check( is_wp_error( rankweb_redirect_rest_active( $req( array( 'id' => 999, 'active' => true ) ) ) ) && 404 === rankweb_redirect_rest_active( $req( array( 'id' => 999, 'active' => true ) ) )->data['status'], 'an unknown id is a 404' );

/* ---------- The routes' own checks ---------- */

$r = rankweb_redirect_rest_save( $req( array( 'source' => '/z', 'destination' => 'javascript:alert(1)' ) ) );
$check( is_wp_error( $r ) && 400 === $r->data['status'] && ! empty( $r->data['errors'] ), 'a bad destination is a 400 with the reasons' );
$r = rankweb_redirect_rest_save( $req( array( 'source' => '/z', 'destination' => '/y/', 'status_code' => 200 ) ) );
$check( is_wp_error( $r ) && 400 === $r->data['status'], 'a bad status code is a 400' );
$r = rankweb_redirect_rest_save( $req( array( 'source' => '/z', 'destination' => '/y/', 'status_code' => 302 ) ) );
$check( ! is_wp_error( $r ) && 302 === $r['item']['status_code'], 'a good one is saved and returned' );
$zid = $r['item']['id'];
$r   = rankweb_redirect_rest_save( $req( array( 'id' => $zid, 'destination' => '/w/' ) ) );
$check( ! is_wp_error( $r ) && '/z' === $r['item']['source'] && '/w/' === $r['item']['destination'] && 302 === $r['item']['status_code'], 'a change sends only what changed; the rest is kept' );
$r = rankweb_redirect_rest_save( $req( array( 'id' => 999, 'destination' => '/w/' ) ) );
$check( is_wp_error( $r ) && 404 === $r->data['status'], 'changing a rule that is not there is a 404' );
$r = rankweb_redirect_rest_delete( $req( array( 'id' => $zid ) ) );
$check( true === $r['deleted'] && null === rankweb_redirect_native_get( $zid ), 'a rule is deleted' );
$check( is_wp_error( rankweb_redirect_rest_delete( $req( array( 'id' => $zid ) ) ) ), 'deleting it twice is an error' );

/* ---------- The page view ---------- */

$go = fn( string $uri ) => rankweb_redirect_resolve_uri( $uri );
$r  = $go( '/OLD-page/' );
$check( 'redirect' === $r['result'] && '/newer/' === $r['target'] && 301 === $r['code'], 'a request is matched by its path: case and the slash do not matter' );
$r = $go( '/news/2024/hello?utm=1' );
$check( 'redirect' === $r['result'] && '/blog/2024/hello' === $r['target'], 'a pattern with a capture group, the query string ignored' );
$r = $go( '/retired/' );
$check( 'gone' === $r['result'] && 410 === $r['code'], '410 is a status, not a redirect' );
$check( 'none' === $go( '/nothing-here' )['result'] && 'none' === $go( '/' )['result'], 'a request with no rule is left alone' );
$check( 'none' === $go( '/wp-admin/anything' )['result'] && 'none' === $go( '/wp-json/x' )['result'], 'admin and REST paths are never redirected' );
$check( 'redirect' === $go( '/x' )['result'] && 'https://elsewhere.test/' === $go( '/x' )['target'] && $go( '/x' )['external'], 'an allowed external destination is flagged external' );
unset( $GLOBALS['t']['filters']['rankweb_redirect_allowed_hosts'] );
$check( 'none' === $go( '/x' )['result'], 'when the host leaves the allowlist the redirect stops being served' );
$GLOBALS['t']['filters']['rankweb_redirect_allowed_hosts'] = fn( $h ) => array_merge( $h, array( 'elsewhere.test' ) );

$q0 = $GLOBALS['t']['queries'];
$go( '/definitely-not-a-rule' );
$check( $GLOBALS['t']['queries'] - $q0 <= 2, 'a request no exact rule matches costs two reads (exact hash, then the cached patterns)' );
$q0 = $GLOBALS['t']['queries'];
$go( '/definitely-not-a-rule-2' );
$check( 1 === $GLOBALS['t']['queries'] - $q0, 'the patterns come from the cache the second time' );

$s = $sent( fn() => rankweb_redirect_send( $go( '/old-page' ) ) );
$check( array( 'redirect', 'https://example.org/newer/', 301, 'RankWeb' ) === $s, 'a redirect goes through wp_safe_redirect with the status and the X-Redirect-By name' );
$check( 1 === rankweb_redirect_native_get( 1 )['hits'] && '' !== rankweb_redirect_native_get( 1 )['last_hit'], 'the hit is counted (one UPDATE)' );
$s = $sent( fn() => rankweb_redirect_send( $go( '/retired' ) ) );
$check( 'die' === $s[0] && 410 === $s[3], 'a 410 prints its status' );
$k = $save( array( 'source' => '/legal', 'destination' => '', 'status_code' => 451 ) );
$s = $sent( fn() => rankweb_redirect_send( $go( '/legal' ) ) );
$check( 'die' === $s[0] && 451 === $s[3], 'a 451 prints its status' );
$s = $sent( fn() => rankweb_redirect_send( $go( '/x' ) ) );
$check( 'redirect' === $s[0] && 'https://elsewhere.test/' === $s[1] && ! empty( $GLOBALS['t']['added_filters']['allowed_redirect_hosts'] ), 'an allowed external host is added to WordPress\'s allowed hosts for that redirect only' );

$GLOBALS['t']['preview'] = true;
$check( true === rankweb_redirect_skip_request(), 'a preview is left alone' );
$GLOBALS['t']['preview'] = false;
$check( false === rankweb_redirect_skip_request(), 'a normal GET is not skipped' );
$_SERVER['REQUEST_METHOD'] = 'POST';
$check( true === rankweb_redirect_skip_request(), 'a POST is left alone' );
$_SERVER['REQUEST_METHOD'] = 'GET';
$hook = $GLOBALS['t']['actions']['template_redirect'][1] ?? null;
update_option( 'rankweb_redirect_active', 0 );
$_SERVER['REQUEST_URI'] = '/old-page';
$q0                     = $GLOBALS['t']['queries'];
$check( null === $sent( $hook ) && $GLOBALS['t']['queries'] === $q0, 'with no active rule the page view runs no query' );
update_option( 'rankweb_redirect_active', 5 );
$s = $sent( $hook );
$check( is_array( $s ) && 'redirect' === $s[0], 'the template_redirect hook (priority 1) sends the redirect' );
$GLOBALS['t']['rm_on'] = true;
$check( null === $sent( $hook ), 'with Rank Math\'s list in use the hook does nothing' );
$GLOBALS['t']['rm_on'] = false;

/* ---------- 404 log ---------- */

$log_hook = $GLOBALS['t']['actions']['template_redirect'][99] ?? null;
$check( false === rankweb_404_enabled(), 'the 404 log is off unless the setting is on' );
$_SERVER['REQUEST_URI'] = '/Missing-Page/?token=secret&utm=x';
$log_hook();
$check( array() === $GLOBALS['t']['log'], 'off: nothing is written' );
define( 'RANKWEB_404_LOG', 1 );
$check( true === rankweb_404_enabled(), 'on with the setting' );
$log_hook();
$rows = array_values( $GLOBALS['t']['log'] );
$check( 1 === count( $rows ) && '/missing-page' === $rows[0]['path'] && 1 === $rows[0]['hits'], 'a missing page is logged by path' );
$check( array( 'id', 'path', 'hits', 'last_seen' ) === array_keys( $rows[0] ) && false === strpos( json_encode( $rows ), 'secret' ), 'only the path and counts are kept: no query string, address, browser or referrer' );
$log_hook();
$check( 1 === count( $GLOBALS['t']['log'] ) && 2 === array_values( $GLOBALS['t']['log'] )[0]['hits'], 'the same path counts one more hit' );
$GLOBALS['t']['is_404'] = false;
$_SERVER['REQUEST_URI'] = '/real-page/';
$log_hook();
$check( 1 === count( $GLOBALS['t']['log'] ), 'a page that exists is not logged' );
$GLOBALS['t']['is_404'] = true;
foreach ( array( '/wp-admin/x', '/', '/wp-login.php' ) as $uri ) {
	$_SERVER['REQUEST_URI'] = $uri;
	$log_hook();
}
$check( 1 === count( $GLOBALS['t']['log'] ), 'admin, login and the home page are never logged' );
$check( false === rankweb_404_record( '/' . str_repeat( 'a', 200 ) ), 'a path too long for the column is not logged' );
$GLOBALS['t']['preview'] = true;
$_SERVER['REQUEST_URI']  = '/preview-missing';
$log_hook();
$GLOBALS['t']['preview'] = false;
$check( 1 === count( $GLOBALS['t']['log'] ), 'a preview is not logged' );
for ( $i = 1; $i <= 1005; $i++ ) {
	rankweb_404_record( '/gone-' . $i );
}
$paths = array_column( $GLOBALS['t']['log'], 'path' );
$check( RANKWEB_404_LOG_CAP === count( $GLOBALS['t']['log'] ), 'the log holds 1000 rows at most' );
$check( ! in_array( '/missing-page', $paths, true ) && in_array( '/gone-1005', $paths, true ), 'the oldest rows are the ones dropped' );
$rows = rankweb_404_native_rows( 50 );
$check( 50 === count( $rows ) && '/gone-1005' === $rows[0]['path'], 'the screen lists the most recent first' );

$r = rankweb_redirect_rest_from_404( $req( array( 'path' => '/gone-7', 'destination' => '/seven/' ) ) );
$check( ! is_wp_error( $r ) && '/gone-7' === $r['item']['source'] && ! in_array( '/gone-7', array_column( $GLOBALS['t']['log'], 'path' ), true ), 'a redirect is made from a logged 404 and the path leaves the log' );
$r = rankweb_redirect_rest_from_404( $req( array( 'path' => '/never-logged', 'destination' => '/seven/' ) ) );
$check( is_wp_error( $r ) && 404 === $r->data['status'], 'a path that is not in the log is refused' );
$r = rankweb_redirect_rest_from_404( $req( array( 'path' => '/gone-8', 'destination' => 'javascript:x' ) ) );
$check( is_wp_error( $r ) && 400 === $r->data['status'] && in_array( '/gone-8', array_column( $GLOBALS['t']['log'], 'path' ), true ), 'a refused redirect leaves the log row where it was' );

$r = rankweb_redirect_rest_purge();
$check( true === $r['purged'] && array() === $GLOBALS['t']['log'], 'purge empties the log' );

/* ---------- Export, trash, relative addresses ---------- */

$rows = rankweb_redirect_native_rows();
$by   = array_column( $rows, null, 'source' );
$check( isset( $by['/Old-Page'] ) && 'regex' === $by['^news/(.*)$']['comparison'] && '410' === $by['/retired']['code'] && 'Seasonal' === $by['/Old-Page']['category'], 'the export rows are the active rules, with the category label' );

$save( array( 'source' => '/to-trash', 'destination' => '/post-one/' ) );
$save( array( 'source' => '/to-trash-2', 'destination' => 'https://example.org/post-one' ) );
$paused = rankweb_redirect_native_pause( 'https://example.org/post-one/' );
$check( 2 === count( $paused ) && 0 === rankweb_redirect_native_get( $paused[0] )['active'], 'redirects to a trashed item are switched off (a redirect never leads to the trash)' );
rankweb_redirect_native_resume( $paused );
$check( 1 === rankweb_redirect_native_get( $paused[0] )['active'] && 1 === rankweb_redirect_native_get( $paused[1] )['active'], 'and back on when it is restored' );

$check( '/new/?a=1' === rankweb_redirect_relativise( 'https://www.example.org/new/?a=1' ) && '/' === rankweb_redirect_relativise( 'http://example.org' ) && 'https://other.test/x' === rankweb_redirect_relativise( 'https://other.test/x' ) && 'https://example.org.evil.com/x' === rankweb_redirect_relativise( 'https://example.org.evil.com/x' ), 'an address on this site becomes a path; another host (even one that starts with this one) is left alone' );

/* ---------- The plain list on the Redirect tools screen (admin/sections/redirects/list.php) ---------- */

define( 'MINUTE_IN_SECONDS', 60 );
function sanitize_key( $k ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) );
}
function esc_html__( $s, $d = '' ) {
	return $s;
}
function _n( $one, $many, $n, $d = '' ) {
	return 1 === (int) $n ? $one : $many;
}
function rankweb_redirect_rest_text( $v ) {
	return trim( (string) $v );
}
function get_current_user_id() {
	return 7;
}
function set_transient( $k, $v, $t = 0 ) {
	$GLOBALS['t']['transients'][ $k ] = $v;
	return true;
}
function check_admin_referer( $a ) {
	$GLOBALS['t']['nonce_checked'] = $a;
	return 1;
}
function add_query_arg( $args, $url = '' ) {
	return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args );
}
function admin_url( $p = '' ) {
	return 'https://example.org/wp-admin/' . $p;
}
require_once dirname( __DIR__ ) . '/admin/sections/redirects/list.php';

// The store, emptied and refilled with what the screen must show: nothing in it may be dropped or rewritten by the list.
$GLOBALS['t']['red'] = array();
$GLOBALS['t']['next_id'] = 1;
$GLOBALS['wpdb']     = new T_Wpdb();
$GLOBALS['t']['opts']['rankweb_redirect_db'] = '1';
foreach ( range( 1, 25 ) as $i ) {
	$save( array( 'source' => '/seed-' . $i, 'destination' => '/target-' . $i . '/' ) );
}
$save( array( 'source' => '^promo/(.*)$', 'match_type' => 'regex', 'destination' => '/offers/$1', 'status_code' => 302 ) );
$save( array( 'source' => '/gone-for-good', 'destination' => '', 'status_code' => 410, 'active' => 0 ) );
$before = $GLOBALS['t']['red'];

$p1 = rankweb_redirect_native_list( array( 'per_page' => RANKWEB_REDIRECT_LIST_PER_PAGE, 'page' => 1 ) );
$p2 = rankweb_redirect_native_list( array( 'per_page' => RANKWEB_REDIRECT_LIST_PER_PAGE, 'page' => 2 ) );
$check( 20 === RANKWEB_REDIRECT_LIST_PER_PAGE && 27 === $p1['total'] && 20 === count( $p1['items'] ) && 7 === count( $p2['items'] ) && 2 === $p1['pages'], 'the list shows 20 to a page and every rule of the store (27)' );
$inactive = rankweb_redirect_native_list( array( 'status' => 'inactive', 'per_page' => 20 ) );
$check( 1 === $inactive['total'] && '/gone-for-good' === $inactive['items'][0]['source'], 'the status filter finds the one switched off' );
$found = rankweb_redirect_native_list( array( 'search' => 'promo', 'per_page' => 20 ) );
$check( 1 === $found['total'] && 'regex' === $found['items'][0]['match_type'] && 302 === $found['items'][0]['status_code'], 'the search finds a pattern rule by its source, with its match type and code' );

$st = rankweb_redirect_list_state( array( 's' => str_repeat( 'seed', 40 ), 'status' => 'bogus', 'paged' => '-3' ) );
$check( 100 === strlen( $st['search'] ) && 'all' === $st['status'] && 1 === $st['paged'], 'the search, filter and page are cleaned' );
$check( 'https://example.org/wp-admin/admin.php?page=rankweb-redirects&s=a&status=active&paged=3' === rankweb_redirect_list_url( array( 'search' => 'a', 'status' => 'active', 'paged' => 3 ) ), 'the screen address keeps the search, filter and page' );

$res = rankweb_redirect_list_apply( 'add', array(), array( 'source' => '/brand-new', 'destination' => '/landing/', 'status_code' => 307, 'match_type' => 'exact' ) );
$new = rankweb_redirect_native_find( 'exact', '/brand-new' );
$check( 'success' === $res['type'] && $new > 0 && 307 === rankweb_redirect_native_get( $new )['status_code'] && 1 === rankweb_redirect_native_get( $new )['active'], 'add: a new rule is stored, on, with the chosen code' );
$res = rankweb_redirect_list_apply( 'add', array(), array( 'source' => '/Brand-New/', 'destination' => '/x/', 'status_code' => 301, 'match_type' => 'exact' ) );
$check( 'error' === $res['type'] && false !== strpos( $res['message'], 'already in the list' ), 'add: a source that is in the list is refused, with the store\'s own message' );
$res = rankweb_redirect_list_apply( 'add', array(), array( 'source' => '/ext', 'destination' => 'https://not-allowed.test/', 'status_code' => 301, 'match_type' => 'exact' ) );
$check( 'error' === $res['type'] && false !== strpos( $res['message'], 'allowed list' ), 'add: a host that is not allowed is refused' );
$res = rankweb_redirect_list_apply( 'add', array(), array( 'source' => '/seed-3', 'destination' => '/seed-3/', 'status_code' => 301, 'match_type' => 'exact' ) );
$check( 'error' === $res['type'], 'add: the same source and destination is refused' );
$res = rankweb_redirect_list_apply( 'add', array(), array( 'source' => '/bad', 'destination' => '/y/', 'status_code' => 999, 'match_type' => 'exact' ) );
$check( 'error' === $res['type'] && false !== strpos( $res['message'], 'status code' ), 'add: a code the store does not know is refused' );
$res = rankweb_redirect_list_apply( 'edit', array( $new ), array( 'source' => '/brand-new', 'destination' => '/landing-two/', 'status_code' => 302, 'match_type' => 'exact' ) );
$row = rankweb_redirect_native_get( $new );
$check( 'success' === $res['type'] && '/landing-two/' === $row['destination'] && 302 === $row['status_code'], 'edit: the rule is changed' );
$res = rankweb_redirect_list_apply( 'edit', array( 99999 ), array( 'source' => '/z', 'destination' => '/y/' ) );
$check( 'error' === $res['type'], 'edit: a rule that is not there is an error, not an add' );
$res = rankweb_redirect_list_apply( 'disable', array( $new ), array() );
$check( 'success' === $res['type'] && 0 === rankweb_redirect_native_get( $new )['active'] && '/landing-two/' === rankweb_redirect_native_get( $new )['destination'] && 0 === (int) get_option( 'rankweb_redirect_active', 0 ) - 26, 'disable: switched off, nothing else changed, the active count follows' );
$res = rankweb_redirect_list_apply( 'edit', array( $new ), array( 'source' => '/brand-new', 'destination' => '/landing-three/', 'status_code' => 301, 'match_type' => 'exact' ) );
$check( 'success' === $res['type'] && 0 === rankweb_redirect_native_get( $new )['active'], 'edit: a switched-off rule stays off' );
$res = rankweb_redirect_list_apply( 'enable', array( $new ), array() );
$check( 'success' === $res['type'] && 1 === rankweb_redirect_native_get( $new )['active'], 'enable: switched back on' );

$ids = array( 1, 2, 3 );
$res = rankweb_redirect_list_apply( 'disable', $ids, array() );
$check( 'success' === $res['type'] && '3 redirects switched off.' === $res['message'] && 0 === rankweb_redirect_native_get( 2 )['active'], 'bulk disable counts what it did' );
$res = rankweb_redirect_list_apply( 'enable', $ids, array() );
$check( '3 redirects switched on.' === $res['message'] && 1 === rankweb_redirect_native_get( 3 )['active'], 'bulk enable' );
$res = rankweb_redirect_list_apply( 'delete', array( $new, 99999 ), array() );
$check( 'success' === $res['type'] && '1 redirect deleted.' === $res['message'] && null === rankweb_redirect_native_get( $new ), 'delete: removes the chosen rule; an id that is not there is skipped' );
$res = rankweb_redirect_list_apply( 'delete', array(), array() );
$check( 'error' === $res['type'], 'a bulk action with nothing selected is an error' );
$res = rankweb_redirect_list_apply( 'explode', array( 1 ), array() );
$check( 'error' === $res['type'] && isset( $GLOBALS['t']['red'][1] ), 'an unknown action does nothing' );
$after = $GLOBALS['t']['red'];
$check( $before === $after, 'after all of that the 27 original rules are byte for byte as they were' );

$GLOBALS['t']['rm_on'] = true;
$res = rankweb_redirect_list_apply( 'delete', array( 1 ), array() );
$check( 'error' === $res['type'] && isset( $GLOBALS['t']['red'][1] ), 'with Rank Math\'s list in use the list screen changes nothing' );
$GLOBALS['t']['rm_on'] = false;

$o = rankweb_redirect_list_op( array( 'row_action' => 'delete:12', 'bulk' => 'enable', 'ids' => array( 1, 2 ) ) );
$check( array( 'op' => 'delete', 'ids' => array( 12 ) ) === $o, 'a row\'s own button wins over the bulk menu' );
$o = rankweb_redirect_list_op( array( 'do' => 'bulk', 'bulk' => 'disable', 'ids' => array( '4', '5' ) ) );
$check( array( 'op' => 'disable', 'ids' => array( 4, 5 ) ) === $o, 'the bulk menu acts on the ticked rows' );
$o = rankweb_redirect_list_op( array( 'do' => 'save', 'id' => '9' ) );
$check( array( 'op' => 'edit', 'ids' => array( 9 ) ) === $o && 'add' === rankweb_redirect_list_op( array( 'do' => 'add' ) )['op'], 'the edit form saves one rule, the add form adds one' );

// The POST handler: nonce, capability, then the change and a redirect back with the notice.
$handler = $GLOBALS['t']['actions']['admin_post_rankweb_redirect_list'][10];
$_POST   = array( 'do' => 'add', 'source' => '/via-post', 'destination' => '/landing/', 'status_code' => '301', 'match_type' => 'exact', 's' => 'seed', 'status' => 'active', 'paged' => '2' );
$GLOBALS['t']['can'] = false;
$out = $sent( $handler );
$check( 'rankweb_redirect_list' === ( $GLOBALS['t']['nonce_checked'] ?? '' ) && 'die' === $out[0] && 403 === $out[3] && 0 === rankweb_redirect_native_find( 'exact', '/via-post' ), 'the handler checks the nonce, then refuses without manage_options, and writes nothing' );
$GLOBALS['t']['can'] = true;
$out = $sent( $handler );
$check( 'redirect' === $out[0] && false !== strpos( $out[1], 'page=rankweb-redirects' ) && false !== strpos( $out[1], 's=seed' ) && false !== strpos( $out[1], 'paged=2' ) && rankweb_redirect_native_find( 'exact', '/via-post' ) > 0, 'with it, the change is made and it goes back to the same search, filter and page' );
$check( 'success' === $GLOBALS['t']['transients']['rankweb_redirect_list_notice_7']['type'], 'and the notice waits for the next page' );
$_POST = array( 'row_action' => 'edit:' . rankweb_redirect_native_find( 'exact', '/via-post' ) );
$out   = $sent( $handler );
$check( false !== strpos( $out[1], 'edit=' ) && 'success' === $GLOBALS['t']['transients']['rankweb_redirect_list_notice_7']['type'], 'the Edit button only opens the form (writes nothing)' );
$_POST = array( 'do' => 'save', 'id' => (string) rankweb_redirect_native_find( 'exact', '/via-post' ), 'source' => '/via-post', 'destination' => '', 'status_code' => '301', 'match_type' => 'exact' );
$out   = $sent( $handler );
$check( false !== strpos( $out[1], 'edit=' ) && 'error' === $GLOBALS['t']['transients']['rankweb_redirect_list_notice_7']['type'], 'a failed edit goes back to the form with the error' );
rankweb_redirect_native_delete( rankweb_redirect_native_find( 'exact', '/via-post' ) );
$GLOBALS['t']['can'] = false;
$_POST = array();
$check( $before === array_intersect_key( $GLOBALS['t']['red'], $before ) && 27 === count( $GLOBALS['t']['red'] ), 'the test redirects are gone and the 27 original rules are still there' );

$rm = function ( string $d ) use ( &$rm ): void {
	foreach ( (array) glob( $d . '/*' ) as $f ) {
		is_dir( $f ) ? $rm( $f ) : @unlink( $f );
	}
	@rmdir( $d );
};
$rm( $tmp );

echo $failed ? "\n$failed failed\n" : "\nAll passed\n";
exit( $failed ? 1 : 0 );
