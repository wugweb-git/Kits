<?php
/**
 * No visible "Kits Core" in a standalone plugin: no string literal (what users can read, and what gets translated) in the
 * plugin's PHP names the product. Comments and code may. Usage: php tools/validate/no-visible-kits-core-test.php <plugin folder>
 */
// phpcs:disable -- a command-line test runner.
$slug = $argv[1] ?? '';
$dir  = dirname( __DIR__, 2 ) . "/plugins/$slug";
$bad  = 0;
$n    = 0;
$it   = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $file ) {
	$path = $file->getPathname();
	if ( 'php' !== $file->getExtension() || preg_match( '#/(tests|node_modules|build|vendor|languages)/#', $path ) ) {
		continue;
	}
	++$n;
	foreach ( token_get_all( file_get_contents( $path ) ) as $t ) {
		if ( is_array( $t ) && in_array( $t[0], array( T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML ), true ) && preg_match( '/Kits Core/i', $t[1] ) ) {
			++$bad;
			echo "FAIL: $slug: visible string names Kits Core: " . substr( str_replace( $dir . '/', '', $path ), 0, 80 ) . ':' . $t[2] . ' ' . substr( trim( $t[1] ), 0, 90 ) . "\n";
		}
	}
}
echo $bad ? "$bad failed\n" : "$slug: no visible Kits Core in $n files\n";
exit( $bad ? 1 : 0 );
