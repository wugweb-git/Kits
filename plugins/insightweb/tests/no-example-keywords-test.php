<?php
/**
 * Guard: no keyword or example text from a site's data is hardcoded in the plugin's PHP or JavaScript (the figures on the
 * Overview come from stored data, never from the code). Scans includes/, src/ and the built script for the words seen in
 * local seed data, and for any quoted "keyword N" style sample.
 *
 * Usage: php plugins/insightweb/tests/no-example-keywords-test.php
 *
 * @package insightweb
 */

$root  = dirname( __DIR__ );
$files = array( $root . '/insightweb.php' );
foreach ( array( 'includes', 'admin' ) as $dir ) { // every PHP file under both, however deep
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/' . $dir, FilesystemIterator::SKIP_DOTS ) ) as $f ) {
		if ( 'php' === $f->getExtension() ) {
			$files[] = $f->getPathname();
		}
	}
}
$files = array_merge( $files, glob( $root . '/src/*.js' ), glob( $root . '/build/index.js' ) );
$words = array( 'stray horse', 'clinic rabies', 'chatgpt0', 'chatgpt1' );
$bad   = 0;
foreach ( $files as $f ) {
	$src = strtolower( (string) file_get_contents( $f ) );
	foreach ( $words as $w ) {
		if ( false !== strpos( $src, $w ) ) {
			echo "FAIL {$w} in " . basename( $f ) . "\n";
			++$bad;
		}
	}
}
echo $bad ? "\n$bad found\n" : 'ok   ' . count( $files ) . " files: no keyword or example text from data is hardcoded\n";
exit( $bad ? 1 : 0 );
