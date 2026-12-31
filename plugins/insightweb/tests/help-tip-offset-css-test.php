<?php
/**
 * The "?" tip clears the controls beside its button (UI programme, 19 Dec 2026).
 *
 * A form control is taller than the 1.25 rem "?" button and sits on the same line (the "Keep backup files" select), so a tip placed only a
 * few pixels above the button overlaps the top of that control (7 px at 375 px). The tip's offset is therefore half the height difference
 * between a control and the button, plus a small gap, read from the control-height token, so it holds at every width where that token changes.
 *
 * Usage: php plugins/insightweb/tests/help-tip-offset-css-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test.
$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }
$css = (string) file_get_contents( dirname( __DIR__, 3 ) . '/tools/build/vanilla-css/extras/insightweb.admin.css' );
preg_match( '/\.insightweb-help-tip__text \{([^}]*)\}/', $css, $m );
$rule = $m[1] ?? '';
t( '' !== $rule, 'the tip text rule exists' );
t( 1 === preg_match( '/bottom:\s*calc\(100% \+ \(var\(--insightweb-h-control\) - var\(--insightweb-space-5\)\) \/ 2 \+ var\(--insightweb-space-1\)\)/', $rule ), 'the tip sits above the button by half the control-height difference plus a small gap' );
t( 1 === preg_match( '/\.insightweb-help-tip__btn \{[^}]*width:\s*var\(--insightweb-space-5\);[^}]*height:\s*var\(--insightweb-space-5\)/', $css ), 'the button is 24 px (--insightweb-space-5) square (the offset assumes it)' );
echo $fails ? "\n$fails FAILED\n" : "\nAll passed\n";
exit( $fails ? 1 : 0 );
