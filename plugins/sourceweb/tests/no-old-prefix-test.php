<?php
/**
 * Guard: SourceWeb carries no name of the earlier short prefix: no function, class, constant, option, meta key, hook,
 * shortcode or CSS class in the shipped files starts with it (WordPress.org wants a project prefix of four or more
 * characters; the plugin's own is sourceweb_ / SOURCEWEB_).
 *
 * Usage: php plugins/sourceweb/tests/no-old-prefix-test.php
 *
 * @package sourceweb
 */

$root   = dirname( __DIR__ );
$old    = 'a' . 'w'; // the earlier prefix, built here so this file does not carry it.
$failed = 0;
$total  = 0;
$it     = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $file ) {
	$path = str_replace( '\\', '/', (string) $file );
	if ( ! preg_match( '/\.php$/', $path ) || false !== strpos( $path, '/tests/' ) || false !== strpos( $path, '/vendor/' ) || false !== strpos( $path, '/node_modules/' ) || '/includes/core/migrate.php' === substr( $path, -26 ) ) { // migrate.php names the old stored names on purpose, to copy them
		continue;
	}
	++$total;
	$code = (string) file_get_contents( $path );
	// DirectoryWeb's ACF group and field keys (group_/field_ + the old prefix + listing) are another plugin's, read by the enrichment screens; they follow its files.
	$code = (string) preg_replace( '/\b(?:group|field)_' . $old . '_listing[A-Za-z0-9_]*/', '', $code );
	if ( preg_match_all( '/(?<![A-Za-z0-9])' . $old . '[_-][A-Za-z0-9_-]+/i', $code, $m ) ) {
		++$failed;
		echo 'FAIL ' . substr( $path, strlen( $root ) + 1 ) . ' names ' . implode( ', ', array_unique( $m[0] ) ) . "\n";
	}
	if ( preg_match_all( '/^\s*function\s+(?:' . $old . ')_[A-Za-z0-9_]+\s*\(/mi', $code, $f ) ) {
		++$failed;
		echo 'FAIL ' . substr( $path, strlen( $root ) + 1 ) . ' defines ' . implode( ', ', $f[0] ) . "\n";
	}
}
echo $total . ' files checked, ' . $failed . " failed\n";
exit( $failed ? 1 : 0 );
