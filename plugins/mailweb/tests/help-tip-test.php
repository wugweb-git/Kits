<?php
/**
 * The "?" help tip: a field with a hint gets a button beside its label (aria-label, aria-expanded) and a tooltip the control
 * names in aria-describedby; no hint paragraph is left under the field; a control that already names a description keeps it.
 *
 * Usage: php plugins/mailweb/tests/help-tip-test.php
 *
 * @package mailweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
if ( 'cli' !== PHP_SAPI ) {
	exit;
}
define( 'ABSPATH', '/' );
function __( $s ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
$src = file_get_contents( dirname( __DIR__ ) . '/admin/components.php' );
foreach ( array( 'mailweb_field', 'mailweb_help_tip', 'mailweb_describe_control' ) as $fn ) {
	preg_match( '/\nfunction ' . $fn . '\(.*?\n}\n/s', $src, $m ) or die( "missing $fn\n" );
	eval( $m[0] );
}
$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

$h = mailweb_field( 'f-x', 'Server', '<input type="text" id="f-x" name="x">', 'The mail server\'s host name.' );
t( 1 === preg_match( '#<button type="button" class="mailweb-help__btn" aria-label="About Server" aria-describedby="f-x-hint" aria-expanded="false">\?</button>#', $h ), 'a hint becomes a "?" button named for its label' );
t( 1 === preg_match( '~role="tooltip" id="f-x-hint">The mail server&#039;s host name\.</span>~', $h ), 'the sentence is the tooltip, escaped' );
t( 1 === preg_match( '#<input aria-describedby="f-x-hint" type="text"#', $h ), 'the control names the tooltip in aria-describedby' );
t( false === strpos( $h, 'mailweb-hint' ), 'no hint paragraph is printed under the field' );
$g = mailweb_field( 'f-y', 'Pass', '<input type="password" id="f-y" aria-describedby="other">', 'Stored encrypted.' );
t( 1 === substr_count( $g, 'aria-describedby="other"' ) && 1 === preg_match( '#<input type="password" id="f-y" aria-describedby="other">#', $g ), 'a control that names its own description keeps it' );
$n = mailweb_field( 'f-z', 'Plain', '<input id="f-z">' );
t( false === strpos( $n, 'mailweb-help' ), 'no hint, no "?"' );
$grp = mailweb_field( '', 'Group', '<input type="hidden" name="a"><input type="checkbox" name="b">', 'One of these.' );
t( 1 === preg_match( '#<input type="hidden" name="a"><input aria-describedby="mailweb-field-[0-9a-f]{8}-hint" type="checkbox"#', $grp ), 'a hidden input is skipped; the first real control is described' );
echo "\n" . ( $fails ? "$fails failed\n" : "all ok\n" );
exit( $fails ? 1 : 0 );
