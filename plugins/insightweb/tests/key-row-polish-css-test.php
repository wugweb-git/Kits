<?php
/**
 * Tests (no WordPress) for the key row styles in tools/build/vanilla-css/extras/insightweb.admin.css: the help tip and the eye
 * button use tokens only; the tooltip shows on hover and on keyboard focus; below 783 px a key row's controls start at the left
 * edge of its text, the field fills the width; the key's name keeps the line height of the text around it.
 *
 * Usage: php plugins/insightweb/tests/key-row-polish-css-test.php
 *
 * @package insightweb
 */
// phpcs:disable -- a command-line test.
$css  = (string) file_get_contents( dirname( __DIR__, 3 ) . '/tools/build/vanilla-css/extras/insightweb.admin.css' );
$js   = (string) file_get_contents( dirname( __DIR__ ) . '/assets/admin/insightweb-screen.js' );
$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }
function rule( $css, $sel ) { return preg_match( '/' . preg_quote( $sel, '/' ) . '\s*\{([^}]*)\}/', $css, $m ) ? $m[1] : null; }

$text = rule( $css, 'body.pw-ui .insightweb-helptip__text' );
chk( null !== $text, 'a rule for the tooltip text' );
chk( null !== $text && 0 === preg_match( '/#[0-9a-f]{3,8}\b|\b\d+(\.\d+)?px/i', $text ), 'the tooltip uses tokens, no colour or pixel literal' );
chk( null !== $text && false !== strpos( $text, 'position: absolute' ) && false !== strpos( $text, 'max-width: min(20rem, calc(100vw - 8rem))' ), 'the tooltip is placed from its host and never wider than the screen allows' );
chk( false !== strpos( $css, '.insightweb-helptip__btn:focus-visible + .insightweb-helptip__text' ), 'the tooltip shows on keyboard focus' );
chk( false !== strpos( $css, '.insightweb-rows:has(.insightweb-helptip) { overflow: visible; }' ), 'a list with tips does not clip them at its bottom edge' );
chk( false !== strpos( $css, '.insightweb-helptip:hover .insightweb-helptip__text' ), 'the tooltip shows on hover and stays while the pointer is on it' );
chk( false !== strpos( $css, '.insightweb-helptip.is-open .insightweb-helptip__text' ), 'the tooltip shows when a tap opens it' );
chk( false !== strpos( $css, '.insightweb-helptip-host { position: relative; }' ) && false !== strpos( $css, '.insightweb-row__name.insightweb-helptip-host { overflow: visible; }' ), 'the host of a tip is positioned, and a clipping name does not clip its tip' );
$btn = rule( $css, 'body.pw-ui .insightweb-helptip__btn' );
chk( null !== $btn && 0 === preg_match( '/#[0-9a-f]{3,8}\b/i', $btn ) && false !== strpos( $btn, 'color: var(--insightweb-text-muted)' ), 'the help button is a muted icon from the tokens' );
chk( false !== strpos( $css, '.insightweb-helptip__btn:focus-visible' ) && false !== strpos( $css, 'outline: 2px solid var(--insightweb-focus)' ), 'the help button shows the shared focus ring' );
chk( false !== strpos( $css, '.insightweb-secret__toggle[aria-pressed="true"] .insightweb-ico--view' ) && false !== strpos( $css, '.insightweb-secret__toggle[aria-pressed="false"] .insightweb-ico--eye-off' ), 'the eye button shows one icon at a time, by its pressed state' );
chk( false !== strpos( $css, '.insightweb-secret { position: relative;' ), 'the eye button sits inside the field' );
chk( 1 === preg_match( '/@media \(max-width: 782px\)\s*\{[^@]*insightweb-row__actions \{[^}]*justify-content: flex-start/s', $css ), 'below 783 px the controls of a key row start at the left edge' );
chk( 1 === preg_match( '/insightweb-row__main code \{[^}]*line-height: inherit/', $css ), 'the key name keeps the line height of the text around it' );
chk( false !== strpos( $js, 'insightweb-helptip' ) && false !== strpos( $js, "aria-pressed" ) && false !== strpos( $js, 'insightweb-secret__toggle' ), 'the script works the tip and the eye button' );
chk( false !== strpos( $js, "e.key === 'Escape'" ) && false !== strpos( $js, 'insightweb-helptip.is-open' ), 'Escape closes an open tip' );

echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
exit( $fail ? 1 : 0 );
