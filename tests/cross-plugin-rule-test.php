<?php
/**
 * One rule for every Kits plugin: another plugin is an optional integration, reached the WordPress way.
 *
 * In a plugin's PHP code, a name of another Kits plugin may appear only as:
 *   1. a hook name, given to add_action, add_filter, remove_action, remove_filter, has_action, has_filter,
 *      do_action, apply_filters or did_action (hooks first);
 *   2. a public function, called only in a file that checks that plugin is there: function_exists() or is_callable() on
 *      one of its functions, or defined() on one of its constants (one check may stand for the plugin, as Site Kit does);
 *   3. a constant, read only in a file that guards it with defined() on that name;
 *   4. a class, used only in a file that guards it with class_exists() on that name;
 *   5. a name in quotes used as WordPress data: a post type, a taxonomy, a post meta key (they live in WordPress's own
 *      registry and tables, open to every plugin).
 * Never: writing, adding or deleting another plugin's option, or naming its own tables. Comments are not read.
 * Kits Core (kits_ / KITS_) is not a sibling plugin here; plugins/kits-core has its own tests.
 *
 * Usage: php tests/cross-plugin-rule-test.php
 *
 * @package wugweb-kits
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$root    = dirname( __DIR__ ) . '/plugins';
$plugins = array( 'directoryweb', 'insightweb', 'mailweb', 'planweb', 'rankweb', 'sourceweb' );
$hooks   = 'add_action|add_filter|remove_action|remove_filter|has_action|has_filter|do_action|do_action_ref_array|apply_filters|apply_filters_ref_array|did_action';
$failed  = 0;
$total   = 0;

foreach ( $plugins as $self ) {
	$others = array_values( array_diff( $plugins, array( $self ) ) );
	$pat    = '/\b(?:' . implode( '|', $others ) . ')_[A-Za-z0-9_]*|\b(?:' . strtoupper( implode( '|', $others ) ) . ')_[A-Z0-9_]*|\b(?:' . implode( '|', array_map( 'ucfirst', $others ) ) . ')_[A-Za-z0-9_]*/';
	$it     = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/' . $self, FilesystemIterator::SKIP_DOTS ) );
	foreach ( $it as $file ) {
		$path = str_replace( '\\', '/', (string) $file );
		if ( ! preg_match( '/\.php$/', $path ) || preg_match( '#/(node_modules|vendor|languages|tests)/#', $path ) ) {
			continue;
		}
		++$total;
		$rel = substr( $path, strlen( $root ) + 1 );
		// Code without comments; strings kept so hook names and guards can be read.
		$code = '';
		foreach ( token_get_all( (string) file_get_contents( $path ) ) as $t ) {
			if ( is_array( $t ) && in_array( $t[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
				$code .= str_repeat( "\n", substr_count( $t[1], "\n" ) ); // keep the line numbers.
				continue;
			}
			$code .= is_array( $t ) ? $t[1] : $t;
		}
		if ( ! preg_match_all( $pat, $code, $m, PREG_OFFSET_CAPTURE ) ) {
			continue;
		}
		foreach ( $m[0] as $hit ) {
			list( $name, $at ) = $hit;
			$q      = preg_quote( $name, '/' );
			$before = substr( $code, max( 0, $at - 80 ), min( 80, $at ) );
			$after  = substr( $code, $at + strlen( $name ), 3 );
			$ok     = false;
			if ( preg_match( '/\b(?:' . $hooks . ')\s*\(\s*[\'"]$/', $before ) ) {
				$ok = true; // 1. a hook name.
			} elseif ( preg_match( '/\b(?:function_exists|is_callable|defined|class_exists)\s*\(\s*[\'"\\\\]*$/', $before ) ) {
				$ok = true; // the guard itself.
			} elseif ( preg_match( '/(?:update_option|add_option|delete_option|update_site_option|delete_site_option)\s*\(\s*[\'"]$/', $before ) || preg_match( '/(?:prefix\}?\s*\.?\s*[\'"]?|\{prefix\})$/', $before ) ) {
				$ok = false; // another plugin's option written, or its table.
			} elseif ( preg_match( '/[\'"]$/', $before ) ) {
				$ok = true; // 5. WordPress data.
			} elseif ( preg_match( '/^\s*\(/', $after ) ) {
				$owner = strtolower( (string) strtok( $name, '_' ) );
				$ok    = (bool) preg_match( '/\b(?:function_exists|is_callable)\s*\(\s*[\'"]' . $owner . '_|\bdefined\s*\(\s*[\'"]' . strtoupper( $owner ) . '_/i', $code ); // 2.
			} elseif ( strtoupper( $name ) === $name ) {
				$ok = (bool) preg_match( '/\bdefined\s*\(\s*[\'"]' . $q . '[\'"]/', $code ); // 3.
			} else {
				$ok = (bool) preg_match( '/\bclass_exists\s*\(\s*[\'"\\\\]*' . $q . '[\'"]/', $code ); // 4.
			}
			if ( ! $ok ) {
				++$failed;
				$line = substr_count( substr( $code, 0, $at ), "\n" ) + 1;
				echo 'FAIL ' . $rel . ':' . $line . ' names ' . $name . " without a hook or a guard\n";
			}
		}
	}
}
echo $total . ' files checked, ' . $failed . " failed\n";
exit( $failed ? 1 : 0 );
