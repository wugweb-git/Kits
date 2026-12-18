<?php
/**
 * Words the audit changed (Batch B, DECISIONS section 4): terms a site owner reads, in the plugin's own sentences.
 * B12: the icon chooser for a custom integration says "Default icon", not "Fallback icon".
 *
 * Usage: php plugins/insightweb/tests/wording-b-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test.
$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }
$root = dirname( __DIR__ );

// B12.
$ci = (string) file_get_contents( $root . '/includes/integrations/custom-integrations.php' );
t( false !== strpos( $ci, "esc_html__( 'Default icon', 'insightweb' )" ), 'B12: the legend reads Default icon' );
t( false === strpos( $ci, 'Fallback icon' ), 'B12: no Fallback icon is left' );

echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
