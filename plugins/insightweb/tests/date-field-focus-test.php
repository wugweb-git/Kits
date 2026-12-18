<?php
/**
 * The Site notes date field (Overview): the browser's own calendar button gets the plugin's focus ring (18 Dec 2026).
 *
 * In Chromium the calendar button sits in the input's shadow tree. While a day, month or year part has focus the input matches :focus (and the plugin's
 * ring); while the button has focus the input matches :focus-within but not :focus, so no plugin ring showed, only the browser's blue one. The
 * rule below follows that state. The native control is kept. The rule is scoped to the field's own class, so no other screen changes.
 *
 * Usage: php plugins/insightweb/tests/date-field-focus-test.php
 *
 * @package insightweb
 */

$root  = dirname( __DIR__ );
$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

$notes = (string) file_get_contents( $root . '/admin/sections/overview/site-notes.php' );
t( 1 === preg_match( '#<input type="date" name="note_day" class="insightweb-date"#', $notes ), 'the Site notes date input carries the class insightweb-date and stays a native type="date"' );

$css = (string) file_get_contents( $root . '/assets/admin.css' );
t( 1 === preg_match( '#body\.pw-ui input\.insightweb-date:focus-within:not\(:focus\) \{[^}]*outline: 2px solid var\(--insightweb-focus\)[^}]*\}#', $css ), 'the field shows the plugin ring while its calendar button has focus' );
t( 1 === preg_match( '#body\.pw-ui input\.insightweb-date:focus-within:not\(:focus\)::-webkit-calendar-picker-indicator \{[^}]*outline: 2px solid var\(--insightweb-focus\)[^}]*\}#', $css ), 'the calendar button itself takes the plugin ring in place of the browser blue (Chromium)' );
t( 0 === preg_match( '#(^|[^.\w-])input\[type="?date"?\][^{]*\{[^}]*outline#', $css ), 'no rule styles every date input on the page (other screens are untouched)' );
t( false === strpos( $css, 'appearance: none' ) || 0 === preg_match( '#insightweb-date[^{]*\{[^}]*appearance: none#', $css ), 'the native control is not replaced' );

echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
