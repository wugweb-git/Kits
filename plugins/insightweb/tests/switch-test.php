<?php
/**
 * One switch for on/off settings (18 Dec 2026). A setting that is on or off was a bare checkbox with a sentence beside it; it is now insightweb_switch(): the same
 * native checkbox (so it submits, tabs and toggles with Space as before) with role="switch", drawn as a track and thumb from tokens, 44 px tall to touch, with the
 * plugin focus ring, a reduced-motion rule and a forced-colours fallback. Row-selection boxes in tables and one-off "do this on save" boxes stay checkboxes.
 *
 * Usage: php plugins/insightweb/tests/switch-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test.
$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }
$dir = dirname( __DIR__ );
$comp = (string) file_get_contents( $dir . '/admin/components.php' );
$css  = (string) file_get_contents( dirname( $dir, 2 ) . '/tools/build/vanilla-css/extras/insightweb.admin.css' );

t( 1 === preg_match( '/^function insightweb_switch\(/m', $comp ), 'the helper insightweb_switch() exists in components.php' );
if ( preg_match( '/^function insightweb_switch\(.*?^}/ms', $comp, $m ) ) {
	if ( ! function_exists( 'esc_attr' ) ) { function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); } }
	if ( ! function_exists( 'esc_html' ) ) { function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); } }
	if ( ! function_exists( 'checked' ) ) { function checked( $a, $b = true, $e = true ) { return $a === $b ? " checked='checked'" : ''; } }
	eval( $m[0] );
	$on  = insightweb_switch( 'on', 'Read every day', true );
	$off = insightweb_switch( 'reader[on]', 'Read every day', false, array( 'id' => 'sw1' ) );
	t( false !== strpos( $on, 'type="checkbox"' ) && false !== strpos( $on, 'role="switch"' ), 'it is a native checkbox with role="switch"' );
	t( false !== strpos( $on, 'name="on"' ) && false !== strpos( $on, 'value="1"' ), 'it submits under its name with value 1, as the checkbox did' );
	t( false !== strpos( $on, "checked='checked'" ) && false === strpos( $off, 'checked' ), 'on is checked, off is not' );
	t( false !== strpos( $on, 'class="insightweb-switch"' ) && false !== strpos( $on, 'insightweb-switch__track' ) && false !== strpos( $on, 'insightweb-switch__label' ), 'label, track and text carry the switch classes' );
	t( 1 === preg_match( '#<label[^>]*>.*<input.*<span class="insightweb-switch__track" aria-hidden="true"></span>.*Read every day.*</label>#s', $on ), 'the whole switch is one label (the text is its name; the track is decoration)' );
	t( false !== strpos( $off, 'id="sw1"' ), 'an id can be passed' );
	t( false !== strpos( insightweb_switch( 'x', '<b>x</b>', false ), '&lt;b&gt;' ), 'the label text is escaped' );
}
foreach ( array(
	'includes/cron/report-email.php'              => "'on'",
	'includes/functions/rising.php'                => 'GDELT',
	'includes/integrations/rest-reader.php'        => 'reader[on]',
	'admin/sections/settings/schedule-and-data.php' => 'delete_data',
) as $file => $needle ) {
	$src = (string) file_get_contents( $dir . '/' . $file );
	t( false !== strpos( $src, 'insightweb_switch(' ) && false !== strpos( $src, $needle ), "$file uses insightweb_switch() for its on/off setting" );
	t( 1 !== preg_match( '#<label[^>]*><input type="checkbox" name="(on|delete_data|reader\[on\])"#', $src ), "$file no longer writes a bare checkbox for it" );
}
t( 1 === preg_match( '#body\.pw-ui \.insightweb-switch \{[^}]*min-height: var\(--insightweb-h-control-lg\);#', $css ), 'the switch is 44 px tall (touch target)' );
t( 1 === preg_match( '#\.insightweb-switch__track \{[^}]*background: var\(--insightweb-border-strong\);#', $css ), 'off track: the strong border token' );
t( 1 === preg_match( '#\.insightweb-switch input:checked \+ \.insightweb-switch__track \{[^}]*background: var\(--insightweb-accent\);#', $css ), 'on track: the accent token' );
t( 1 === preg_match( '#\.insightweb-switch input:focus-visible \+ \.insightweb-switch__track \{[^}]*outline: 2px solid var\(--insightweb-focus\);#', $css ), 'keyboard focus: the plugin focus ring' );
t( 1 === preg_match( '#\.insightweb-switch input:disabled \+ \.insightweb-switch__track#', $css ), 'a disabled switch is dimmed' );
t( 1 === preg_match( '#@media \(prefers-reduced-motion: reduce\) \{[^}]*\.insightweb-switch__track[^}]*transition: none#s', $css ), 'no motion under reduced motion' );
t( 1 === preg_match( '#@media \(forced-colors: active\) \{[^}]*\.insightweb-switch#s', $css ), 'a forced-colours rule keeps the on state visible' );
t( false === strpos( preg_replace( '#/\*.*?\*/#s', '', substr( $css, (int) strpos( $css, '.insightweb-switch {' ) ) ), 'gray-' ), 'no grey from the primitive scale in the switch rules' );
echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
