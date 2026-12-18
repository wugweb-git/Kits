<?php
/**
 * One styled confirm dialog for every destructive action (18 Dec 2026). The shared UI script asks with the browser's own window.confirm() for any form or
 * control that carries data-insightweb-confirm; InsightWeb's screen script now asks first, in a modal <dialog> (focus held inside, Escape cancels, Cancel has
 * focus, the action button is the danger button named after the action, focus returns where it was), and the browser prompt is used only where <dialog> is missing.
 * Removing an own skill asks too (it did not). The dialog's look is tokens only.
 *
 * Usage: php plugins/insightweb/tests/confirm-dialog-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test.
$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }
$dir = dirname( __DIR__ );
$js  = (string) file_get_contents( $dir . '/assets/admin/insightweb-screen.js' );
$css = (string) file_get_contents( dirname( $dir, 2 ) . '/tools/build/vanilla-css/extras/insightweb.admin.css' );
$own = (string) file_get_contents( $dir . '/admin/sections/skills/own.php' );
$ast = (string) file_get_contents( $dir . '/admin/assets.php' );

t( false !== strpos( $js, "typeof HTMLDialogElement" ), 'the dialog is used only where <dialog> exists (else the shared script keeps its browser prompt)' );
t( 1 === preg_match( '#window\.addEventListener\(\'submit\'.*?, true\)#s', $js ) && 1 === preg_match( '#window\.addEventListener\(\'click\'.*?, true\)#s', $js ), 'submit and click are caught on window in the capture phase, before the shared script on document' );
t( false !== strpos( $js, 'stopImmediatePropagation' ) && false !== strpos( $js, 'showModal()' ), 'the native prompt is pre-empted and a modal dialog opens' );
t( 1 === preg_match( '#cancel[^;]*\.focus\(\)#i', $js ), 'Cancel takes focus (the safe default)' );
t( false !== strpos( $js, "setAttribute('role', 'alertdialog')" ) && false !== strpos( $js, 'aria-labelledby' ), 'it is an alertdialog named by its message' );
t( false !== strpos( $js, 'requestSubmit' ) && false !== strpos( $js, 'removeAttribute' ), 'on confirm the form is submitted again with its own button (name and value kept), without asking twice' );
t( false !== strpos( $js, 'insightwebConfirm' ), 'its two labels come from a translated object' );
t( false !== strpos( $ast, 'insightwebConfirm' ) && false !== strpos( $ast, "__( 'Cancel', 'insightweb' )" ), 'assets.php hands the script the translated Cancel and Confirm' );
t( 1 === preg_match( '#insightweb-skill__remove" method="post" action="[^"]*"\' \. \( .*?data-insightweb-confirm|insightweb-skill__remove"[^>]*data-insightweb-confirm|data-insightweb-confirm.*?insightweb-skill__remove#s', $own ), 'removing an own skill asks first' );
t( 1 === preg_match( '#body\.pw-ui \.insightweb-dialog \{[^}]*background: var\(--insightweb-surface\);[^}]*box-shadow: var\(--insightweb-shadow-overlay\);#', $css ), 'the dialog uses the surface, radius and overlay shadow tokens' );
t( 1 === preg_match( '#body\.pw-ui \.insightweb-dialog::backdrop \{ background: color-mix\(in srgb, var\(--insightweb-text\) 45%, transparent\); \}#', $css ), 'its scrim is made from the text token, not a colour literal' );
t( 1 === preg_match( '#body\.pw-ui \.insightweb-dialog__actions \{[^}]*justify-content: flex-end;#', $css ), 'its buttons sit at the end of the row' );
echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
