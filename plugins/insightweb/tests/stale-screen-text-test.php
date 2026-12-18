<?php
/**
 * Test (no WordPress): screen text and comments do not name settings that moved. "Settings → Keys" is now Settings →
 * Connections, "Settings → Visitor counting" is now Settings → Reports and counting, and the Clarity run is at 00:10, not 06:30.
 * Scans admin/, includes/ and public/ for the old strings; the Overview setup button must link to the Connections section.
 *
 * Usage: php plugins/insightweb/tests/stale-screen-text-test.php
 *
 * @package insightweb
 */

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

$root = dirname( __DIR__ );
$old  = array(
	'Settings → Keys'             => 'now Settings → Connections',
	'Settings &rarr; Keys'        => 'now Settings → Connections',
	'Settings → Visitor counting' => 'now Settings → Reports and counting',
	'imports daily at 06:30'      => 'Clarity runs at 00:10',
	'(06:30 site time)'           => 'Clarity runs at 00:10',
	'daily at 06:30 site time'    => 'Clarity runs at 00:10',
);
$hits = array();
foreach ( array( 'admin', 'includes', 'public' ) as $dir ) {
	$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/' . $dir, FilesystemIterator::SKIP_DOTS ) );
	foreach ( $it as $f ) {
		if ( 'php' !== $f->getExtension() ) {
			continue;
		}
		foreach ( file( $f->getPathname() ) as $n => $line ) {
			foreach ( $old as $s => $why ) {
				if ( false !== strpos( $line, $s ) ) {
					$hits[] = substr( $f->getPathname(), strlen( $root ) + 1 ) . ':' . ( $n + 1 ) . ' "' . $s . '" (' . $why . ')';
				}
			}
		}
	}
}
foreach ( $hits as $h ) { echo '  ' . $h . "\n"; }
t( ! $hits, 'no old setting name or Clarity time remains (' . count( $hits ) . ' found)' );
$setup = (string) file_get_contents( $root . '/admin/sections/overview/setup.php' );
t( false !== strpos( $setup, "'section', 'connections'" ) || false !== strpos( $setup, 'section=connections' ), 'the Overview setup button links to the Connections section' );

echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
