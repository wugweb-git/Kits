<?php
/**
 * The key rows on Settings → Connections: help text sits in a "?" tooltip (not poured under the name), the key field has a
 * show/hide eye button, and Amplitude and Hotjar have a place in the logo list.
 *
 * RUN ON A THROWAWAY INSTALL ONLY. Run with wp eval-file, on an install with InsightWeb active:
 *
 *   wp eval-file plugins/insightweb/tests/key-row-polish-wp-test.php
 *
 * @package insightweb
 */

// phpcs:disable WordPress.Security.EscapeOutput, WordPress.DB -- a command-line test.

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'add_filter' ) ) {
	fwrite( STDERR, "Run with wp eval-file, on a throwaway install.\n" );
	exit( 1 );
}
$fail = 0;
$ok   = function ( bool $cond, string $what ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};
if ( ! function_exists( 'insightweb_help_tip' ) || ! function_exists( 'insightweb_secret_input' ) ) {
	echo "FAIL the help tip and the secret input helpers are not defined\n";
	exit( 1 );
}

// The help tip: a button with a name, tied to a tooltip, nothing else on the page.
$tip = insightweb_help_tip( 'Where to find it.', 'iw-tip-x', 'Hotjar Site ID' );
$ok( 1 === preg_match( '#<button type="button" class="insightweb-helptip__btn"[^>]*aria-describedby="iw-tip-x"#', $tip ), 'tip: a real button, tied to its tooltip with aria-describedby' );
$ok( 1 === preg_match( '#aria-label="[^"]*Hotjar Site ID[^"]*"#', $tip ), 'tip: the button has a name that says what it explains' );
$ok( 1 === preg_match( '#<span role="tooltip" id="iw-tip-x" class="insightweb-helptip__text">Where to find it\.</span>#', $tip ), 'tip: the tooltip has its id, its role and the sentence' );
$ok( 1 === preg_match( '#<svg[^>]*aria-hidden="true"#', $tip ) && 1 === substr_count( $tip, '<svg' ), 'tip: one decorative icon' );
$ok( false === strpos( insightweb_help_tip( '<b>x</b>', 'a', 'b' ), '<b>' ), 'tip: the text is escaped' );
$ok( '' === insightweb_help_tip( '', 'a', 'b' ), 'tip: no text, no tip' );

// The secret input: the field, and a button that is hidden until a script can work it.
$in = insightweb_secret_input( 'keys[X]', 'iw-secret-x', 'Key for X', 'Paste key…' );
$ok( 1 === preg_match( '#<input type="password" id="iw-secret-x" name="keys\[X\]"#', $in ), 'secret: a password field with its id and name' );
$ok( 1 === preg_match( '#<button type="button" class="insightweb-secret__toggle" hidden aria-controls="iw-secret-x" aria-pressed="false" aria-label="Show key"#', $in ), 'secret: the eye button is hidden without script, names the field, says Show key, is not pressed' );
$ok( 1 === preg_match( '#data-hide-label="Hide key"#', $in ) && 1 === preg_match( '#data-show-label="Show key"#', $in ), 'secret: both labels are on the button for the script' );
$ok( 2 === substr_count( $in, '<svg' ), 'secret: the eye and the crossed eye' );
$ok( 1 === preg_match( '#aria-label="Key for X"#', $in ), 'secret: the field keeps its own name' );

// The Other keys rows.
wp_set_current_user( get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0]->ID );
$keys = get_option( INSIGHTWEB_KEYS_OPTION, array() );
unset( $keys[ INSIGHTWEB_HOTJAR_KEY ] );
update_option( INSIGHTWEB_KEYS_OPTION, $keys, false );
ob_start();
do_action( 'insightweb_si_settings_rows' );
$html = (string) ob_get_clean();
$help = 'Hotjar → your Sites page: the Site ID is the number to the left of your site\'s address. It runs only after a consent tool allows analytics. A check looks at the shape of the ID only.';
$ok( 1 === substr_count( $html, esc_html( $help ) ), 'rows: the Hotjar help sentence is on the page once' );
$ok( 1 === preg_match( '#<span role="tooltip" id="[^"]+" class="insightweb-helptip__text">' . preg_quote( esc_html( $help ), '#' ) . '</span>#', $html ), 'rows: ...and it is inside a tooltip' );
$ok( 0 === preg_match( '#<p class="insightweb-row__desc insightweb-row__help">' . preg_quote( esc_html( $help ), '#' ) . '#', $html ), 'rows: it is not a paragraph under the name' );
$keys_src = (string) file_get_contents( INSIGHTWEB_DIR . 'admin/sections/settings/keys.php' );
$ok( false !== strpos( $keys_src, "'<code>' . esc_html( \$name ) . '</code>'" ), 'rows: the wp-config.php name stays visible on Other-keys rows' );
$ok( 0 === preg_match( '#<li class="insightweb-row">(?:(?!</li>).)*Hotjar(?:(?!</li>).)*title="[^"]*Hotjar → #s', $html ), 'rows: the help is not also a title attribute' );
$ok( 1 === preg_match( '#<label class="insightweb-keyrow__label" for="iw-key-insightweb_hotjar_site_id">Hotjar Site ID \(website analytics\)</label><span class="insightweb-helptip">#', $html ) || 1 === preg_match( '#<h3 class="insightweb-row__name insightweb-helptip-host">Hotjar Site ID \(website analytics\)<span class="insightweb-helptip">#', $html ), 'rows: the tip sits right after the name' );
$ok( 1 === preg_match( '#<input type="password" id="[^"]+" name="keys\[' . INSIGHTWEB_HOTJAR_KEY . '\]"[^>]*>\s*<button type="button" class="insightweb-secret__toggle"#', $html ), 'rows: the Hotjar field has its eye button' );

// The Connections row's own key form uses the same field.
$form = insightweb_conn_key_form( 'ahrefs', array( 'INSIGHTWEB_AHREFS_API_KEY' ) );
$ok( '' === $form || false !== strpos( $form, 'insightweb-secret__toggle' ), 'connections: a key form has the eye button too' );

// The logo list: Amplitude and Hotjar can have their logo fetched like the other services.
$svc = insightweb_logo_services();
$ok( isset( $svc['amplitude'] ) && 'amplitude.com' === $svc['amplitude'][1], 'logos: Amplitude is in the list, with its domain' );
$ok( isset( $svc['hotjar'] ) && 'hotjar.com' === $svc['hotjar'][1], 'logos: Hotjar is in the list, with its domain' );

echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
exit( $fail ? 1 : 0 );
