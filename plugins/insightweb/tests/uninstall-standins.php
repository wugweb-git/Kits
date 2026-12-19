<?php
/**
 * Stand-ins for the WordPress functions and $wpdb that the uninstall clean-up calls, for the uninstall tests. Two blogs
 * (1 and 3) each keep their own options and table prefix, so a test can see which site a clean-up touched.
 *
 * @package insightweb
 */

// phpcs:disable -- command-line stand-ins for WordPress.
$GLOBALS['iw_blog']     = 1;
$GLOBALS['iw_stack']    = array();
$GLOBALS['iw_opts']     = array();
$GLOBALS['iw_dropped']  = array();
$GLOBALS['iw_unsched']  = array();
$GLOBALS['iw_backups']  = array();
$GLOBALS['iw_usermeta'] = array(); // user meta keys (the whole usermeta table: keys carry the table prefix when WordPress stores them with update_user_option)

/** LIKE with the escapes esc_like() adds: \\_ and \\% are literal, % is any run, _ is any one character. */
function iw_like( $pattern, $key ) {
	$re = '';
	for ( $i = 0, $n = strlen( $pattern ); $i < $n; $i++ ) {
		$c = $pattern[ $i ];
		if ( '\\' === $c && $i + 1 < $n ) { $re .= preg_quote( $pattern[ ++$i ], '/' ); continue; }
		$re .= '%' === $c ? '.*' : ( '_' === $c ? '.' : preg_quote( $c, '/' ) );
	}
	return (bool) preg_match( '/^' . $re . '$/s', (string) $key );
}
function delete_metadata( $type, $id, $key, $value = '', $all = false ) {
	if ( 'user' === $type && $all ) {
		unset( $GLOBALS['iw_usermeta'][ $key ] );
	}
	return true;
}

function is_multisite() { return $GLOBALS['iw_multi'] ?? true; } // A test may set iw_multi to false for a single site; a network is the default.
function get_current_blog_id() { return $GLOBALS['iw_blog']; }
function iw_set_blog( $id ) {
	$GLOBALS['iw_blog']      = (int) $id;
	$GLOBALS['wpdb']->prefix = 1 === (int) $id ? 'wp_' : 'wp_' . (int) $id . '_';
}
function switch_to_blog( $id ) {
	$GLOBALS['iw_stack'][] = $GLOBALS['iw_blog'];
	iw_set_blog( $id );
	return true;
}
function restore_current_blog() {
	iw_set_blog( array_pop( $GLOBALS['iw_stack'] ) );
	return true;
}
function get_option( $name, $fallback = false ) {
	$b = $GLOBALS['iw_blog'];
	return isset( $GLOBALS['iw_opts'][ $b ] ) && array_key_exists( $name, $GLOBALS['iw_opts'][ $b ] ) ? $GLOBALS['iw_opts'][ $b ][ $name ] : $fallback;
}
function add_option( $name, $value, $deprecated = '', $autoload = null ) {
	$GLOBALS['iw_opts'][ $GLOBALS['iw_blog'] ][ $name ] = $value;
	return true;
}
function delete_option( $name ) {
	unset( $GLOBALS['iw_opts'][ $GLOBALS['iw_blog'] ][ $name ] );
	return true;
}
function delete_transient( $name ) {
	return delete_option( '_transient_' . $name );
}
function wp_unschedule_hook( $hook ) {
	$GLOBALS['iw_unsched'][] = $GLOBALS['iw_blog'] . ':' . $hook;
	return 1;
}
function wp_upload_dir( $time = null, $create = true ) {
	return array( 'basedir' => sys_get_temp_dir() . '/iw-uninstall-' . $GLOBALS['iw_blog'], 'error' => '' );
}
function trailingslashit( $s ) { return rtrim( $s, '/' ) . '/'; }
function wp_delete_file( $f ) { return true; }
// The attachments the uninstall lists and deletes (includes/core/uninstall-attachments.php): none in these stand-ins.
function get_posts( $args = array() ) { return array(); }
function get_post( $id ) { return null; }
function get_post_type( $id ) { return false; }
function get_post_meta( $id, $key = '', $single = false ) { return ''; }
function update_post_meta( $id, $key, $value ) { return true; }
function get_attached_file( $id ) { return ''; }
function wp_delete_attachment( $id, $force = false ) { return false; }

class IW_Test_DB {
	public $prefix     = 'wp_';
	public $options    = 'wp_options';
	public $usermeta   = 'wp_usermeta';
	public $last_error = '';
	public function esc_like( $s ) { return addcslashes( $s, '_%\\' ); }
	public function get_blog_prefix( $blog_id = null ) { return $this->prefix; }
	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		return json_encode( array( 'q' => $query, 'a' => $args ) );
	}
	private function unpack( $packed ) { return json_decode( (string) $packed, true ) ?: array( 'q' => (string) $packed, 'a' => array() ); }
	public function query( $packed ) {
		$d = $this->unpack( $packed );
		if ( 0 === strpos( $d['q'], 'DELETE FROM' ) && false !== strpos( $d['q'], 'usermeta' ) ) {
			$n = 0;
			foreach ( array_keys( $GLOBALS['iw_usermeta'] ) as $key ) {
				foreach ( $d['a'] as $pattern ) {
					// IN (...) is an exact match on each value; LIKE uses the escapes esc_like() adds.
					$hit = false !== strpos( $d['q'], ' IN (' ) ? $key === $pattern : iw_like( $pattern, $key );
					if ( $hit ) { unset( $GLOBALS['iw_usermeta'][ $key ] ); $n++; break; }
				}
			}
			return $n;
		}
		if ( 0 === strpos( $d['q'], 'DROP TABLE' ) ) {
			$GLOBALS['iw_dropped'][] = $GLOBALS['iw_blog'] . ':' . $d['a'][0];
		}
		return 0;
	}
	public function get_col( $packed ) {
		$d = $this->unpack( $packed );
		$out = array();
		if ( 0 !== strpos( $d['q'], 'SELECT option_name' ) ) {
			return $out;
		}
		foreach ( (array) $GLOBALS['iw_opts'][ $GLOBALS['iw_blog'] ] as $name => $value ) {
			foreach ( $d['a'] as $pattern ) {
				$prefix = stripcslashes( substr( (string) $pattern, 0, -1 ) );
				if ( 0 === strpos( (string) $name, $prefix ) ) {
					$out[] = $name;
					break;
				}
			}
		}
		return $out;
	}
	public function get_results( $packed, $output = null ) { return array(); }
	public function get_var( $packed ) { return null; }
}
$GLOBALS['wpdb'] = new IW_Test_DB();
