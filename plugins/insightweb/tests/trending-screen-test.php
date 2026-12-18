<?php
/**
 * The Trending screen's presentation fixes (18 Dec 2026): looks and wording only, no behaviour or data.
 * 1. The "What it is" radios sit on the first line of their label (WordPress's own -4px radio margin put them about 6 px high).
 * 2. The intro is two short paragraphs (where the terms come from; how to read the table), and says "a dash", not a bare "–".
 *
 * Usage: php plugins/insightweb/tests/trending-screen-test.php
 *
 * @package insightweb
 */

$root  = dirname( __DIR__ );
$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

$page = (string) file_get_contents( $root . '/admin/pages/rising.php' );
t( false !== strpos( $page, '<fieldset class="insightweb-choices insightweb-choices--aligned">' ), 'the paste form\'s choices carry the alignment class' );
t( false === strpos( $page, '(– when the source gives no ratio)' ) && false !== strpos( $page, '(a dash when the source gives no ratio)' ), 'the growth note says "a dash", not a bare en dash' );
t( 1 === preg_match( "#esc_html__\\( 'Trending terms from free sources:[^']*weekly\\.', 'insightweb' \\) \\. '</p>';\\s*echo '<p>' \\. esc_html__\\( 'Growth is how many times the usual level#", $page ), 'the intro is two paragraphs: the sources, then how to read the table' );

$css = (string) file_get_contents( $root . '/assets/admin.css' );
t( 1 === preg_match( '#body\.pw-ui \.insightweb-choices--aligned label input\[type="radio"\] \{[^}]*margin: calc\(\(var\(--insightweb-lh-body\) \* var\(--insightweb-fs-3\) - 1rem\) / 2\) var\(--insightweb-gap-icon\) 0 0;#', $css ), 'the radio is centred on the first line of its label (line height minus the 1rem radio, halved)' );
t( 0 === preg_match( '#(^|\})\s*body\.pw-ui \.insightweb-choices label input#', $css ), 'the shared choices rule is not changed: only the aligned variant is' );

echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
