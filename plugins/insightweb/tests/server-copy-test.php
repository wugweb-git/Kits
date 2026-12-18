<?php
/**
 * The Server tab's introduction is in plain words (18 Dec 2026): no file path of the project's own notes ("docs/cdn.md, step C" is not in this repository), no
 * host-specific panel name (hPanel), two short paragraphs instead of one long one.
 *
 * Usage: php plugins/insightweb/tests/server-copy-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test.
$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }
$src = (string) file_get_contents( dirname( __DIR__ ) . '/admin/pages/server.php' );
$i   = strpos( $src, 'What the server sees' );
$seg = false === $i ? '' : substr( $src, (int) strrpos( substr( $src, 0, $i ), "\n" ), 1400 );
t( '' !== $seg, 'the introduction is found' );
t( false === strpos( $seg, 'docs/cdn.md' ), 'no path to a file that is not in the repository' );
t( false === strpos( $seg, 'hPanel' ), 'no host-specific panel name on screen' );
t( false !== strpos( $seg, "control panel" ), 'bandwidth points to the host\'s control panel' );
t( 2 <= substr_count( $seg, "echo '<p>'" ), 'two paragraphs' );
echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
