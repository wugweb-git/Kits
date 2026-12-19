<?php
/**
 * The site-email shell (templates/emails/base.php): same markup as before the move, the style from a filter, and the signature and
 * after-signature block in the right places.
 *
 * @package mailweb
 */
// phpcs:disable -- a command-line test with WordPress stand-ins.
define( 'ABSPATH', __DIR__ . '/' );
define( 'MAILWEB_DIR', dirname( __DIR__ ) . '/' );
$GLOBALS['f'] = array();
function apply_filters( $t, $v ) { return isset( $GLOBALS['f'][ $t ] ) ? $GLOBALS['f'][ $t ]( $v ) : $v; }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function wp_kses_post( $s ) { return (string) $s; }
function sanitize_file_name( $s ) { return preg_replace( '/[^A-Za-z0-9._-]/', '', (string) $s ); }
$src = file_get_contents( dirname( __DIR__ ) . '/includes/modules/mailboxes/profiles.php' );
foreach ( array( 'mailweb_after_signature', 'mailweb_layout', 'mailweb_email_style', 'mailweb_render_email' ) as $fn ) {
	preg_match( '/function ' . $fn . '\(.*?\n\}\n/s', $src, $m );
	eval( $m[0] );
}
$fails = 0;
function t( $ok, $label ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n"; $fails += $ok ? 0 : 1; }

$old = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0;padding:24px 12px;background:#f4f4f4"><div style="max-width:600px;margin:0 auto;background:#ffffff;padding:28px 24px;font:15px/1.6 Arial,Helvetica,sans-serif;color:#1a1a1a"><p>Hi</p><div class="signature" style="margin-top:28px"><b>Sig</b></div></div></body></html>';
t( mailweb_layout( '<p>Hi</p>', '<b>Sig</b>' ) === $old, 'the layout is the same markup as before the move' );
t( false === strpos( mailweb_layout( '<p>Hi</p>', '' ), 'class="signature"' ), 'no signature, no signature block' );
$GLOBALS['f']['mailweb_after_signature'] = fn( $v ) => '<p class="x">After</p>';
t( false !== strpos( mailweb_layout( '<p>Hi</p>', '' ), '<p class="x">After</p></div></body>' ), 'the block a site adds sits inside the card, last' );
$GLOBALS['f'] = array();
$GLOBALS['f']['mailweb_email_style'] = function ( $s ) { $s['card_bg'] = '#000000'; $s['width'] = '480px'; return $s; };
t( false !== strpos( mailweb_layout( 'x', '' ), 'max-width:480px' ) && false !== strpos( mailweb_layout( 'x', '' ), 'background:#000000' ), 'a site can change the look with mailweb_email_style' );
$GLOBALS['f'] = array();
$GLOBALS['f']['mailweb_email_style'] = fn( $s ) => array_merge( $s, array( 'text' => 'red;" onload="x' ) );
t( false === strpos( mailweb_layout( 'x', '' ), '" onload="x' ), 'a style value is escaped, so it cannot break out of the attribute' );
$GLOBALS['f'] = array();
t( '' === mailweb_render_email( 'no-such-template' ), 'a missing template renders nothing, never an error' );
t( '' === mailweb_render_email( '../mailweb' ), 'a template name cannot climb out of the folder' );
echo $fails ? "\n$fails failed\n" : "\nall passed\n";
exit( $fails ? 1 : 0 );
