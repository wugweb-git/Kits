<?php
/**
 * Brandfetch is not in Settings (admin/sections/settings/): no entry, no key field, no mention outside the one-time upgrade
 * clean-up in icons.php. The clean-up runs without a fatal when a Brandfetch key is already stored. Plain PHP, no WordPress:
 *   php plugins/insightweb/tests/brandfetch-settings-test.php
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput -- a command-line test runner.

$fail = 0;
$ok   = function ( $name, $cond ) use ( &$fail ) {
	if ( ! $cond ) {
		$fail++;
		echo "FAIL: $name\n";
	}
};

$dir = __DIR__ . '/../admin/sections/settings';
$marker_start = '/* ---------- Brandfetch is removed';
$marker_end   = '/* ---------- Why a fetch failed';

// 1. Settings code: Brandfetch appears only inside the clean-up block, nowhere else.
$outside = '';
foreach ( glob( $dir . '/*.php' ) as $file ) {
	$src = file_get_contents( $file );
	$cut = $src;
	$a   = strpos( $src, $marker_start );
	if ( false !== $a ) {
		$b   = strpos( $src, $marker_end, $a );
		$cut = substr( $src, 0, $a ) . substr( $src, false === $b ? strlen( $src ) : $b );
	}
	if ( false !== stripos( $cut, 'brandfetch' ) ) {
		$outside .= basename( $file ) . ' ';
	}
}
$ok( 'settings files mention Brandfetch only in the clean-up block (found in: ' . trim( $outside ) . ')', '' === trim( $outside ) );

// 2. The clean-up block itself runs without a fatal when a Brandfetch key is stored.
$icons = file_get_contents( $dir . '/icons.php' );
$a     = strpos( $icons, $marker_start );
$b     = strpos( $icons, $marker_end, $a );
$ok( 'clean-up block found in icons.php', false !== $a && false !== $b );

$store   = array( 'insightweb_keys' => array( 'INSIGHTWEB_BRANDFETCH_KEY' => 'made-up-test-value', 'OTHER' => 'x' ), 'insightweb_brandfetch_on' => 1 );
$hooks   = array();
function add_action( $hook, $cb, ...$rest ) {
	global $hooks;
	$hooks[ $hook ][] = $cb;
}
function get_option( $name, $default = false ) {
	global $store;
	return array_key_exists( $name, $store ) ? $store[ $name ] : $default;
}
function update_option( $name, $value, $autoload = null ) {
	global $store;
	$store[ $name ] = $value;
	return true;
}
function delete_option( $name ) {
	global $store;
	unset( $store[ $name ] );
	return true;
}

$block = substr( $icons, $a, $b - $a );
$threw = null;
try {
	eval( $block ); // phpcs:ignore Squiz.PHP.Eval -- the clean-up block under test, taken from the source file.
	foreach ( $hooks['init'] ?? array() as $cb ) {
		$cb();
	}
} catch ( Throwable $e ) {
	$threw = $e->getMessage();
}
$ok( 'clean-up runs with a stored Brandfetch key, no error (' . (string) $threw . ')', null === $threw );
$ok( 'clean-up leaves the other stored keys in place', 'x' === ( $store['insightweb_keys']['OTHER'] ?? null ) );
$ok( 'clean-up marks itself done, so it runs once', 1 === ( $store['insightweb_brandfetch_removed'] ?? null ) );

// 3. Running it again (second load) is a no-op and does not fatal.
$threw = null;
try {
	foreach ( $hooks['init'] ?? array() as $cb ) {
		$cb();
	}
} catch ( Throwable $e ) {
	$threw = $e->getMessage();
}
$ok( 'second load is a no-op without error', null === $threw );

echo $fail ? "$fail FAILED\n" : "all ok\n";
exit( $fail ? 1 : 0 );
