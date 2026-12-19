<?php
/**
 * The keyword score sits in the centre of its ring (19 Dec 2026, owner: "color to change as per score" and "score should come in the centre of the ring").
 * The ring keeps its band colours (green, amber, grey); the number is real text inside the ring element, 14 px (the table's text size), tabular figures, and the ring has one
 * accessible name, so the number is not read twice. The share ring on the Server tab (a count beside it, not a score) is unchanged.
 *
 * Usage: php plugins/insightweb/tests/score-ring-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test.
$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }
$dir   = dirname( __DIR__ );
$comp  = (string) file_get_contents( $dir . '/admin/components.php' );
$table = (string) file_get_contents( $dir . '/admin/tables/class-insightweb-keywords-table.php' );
$css   = (string) file_get_contents( dirname( $dir, 2 ) . '/tools/build/vanilla-css/extras/insightweb.admin.css' );

if ( ! function_exists( 'esc_attr' ) ) { function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); } }
if ( ! function_exists( 'esc_html' ) ) { function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); } }
t( 1 === preg_match( '/^function insightweb_ring\(.*?^}/ms', $comp, $m ), 'insightweb_ring() is in components.php' );
eval( $m[0] );

$name = 'Score 55 of 100: Worth acting on (worth acting on from 55).';

// Without a centre: the share ring of the Server tab, as before (an svg that is the image, with its own title).
$plain = insightweb_ring( 40, 'Googlebot: 40% of the busiest crawler', 'insightweb-s1' );
t( 0 === strpos( $plain, '<svg class="insightweb-ring insightweb-s1"' ) && false !== strpos( $plain, 'role="img"' ) && false !== strpos( $plain, '<title>' ), 'no centre: the share ring is unchanged (svg, role img, title)' );
t( false === strpos( $plain, 'insightweb-ringnum' ), 'no centre: nothing is placed in the middle' );

// With a centre: the number is text inside the ring element.
$ring = insightweb_ring( 55, $name, 'insightweb-ring--hi', '55' );
t( 1 === preg_match( '#^<span class="insightweb-ringnum insightweb-ring--hi" role="img" aria-label="' . preg_quote( esc_attr( $name ), '#' ) . '">#', $ring ), 'the ring element is one image with the accessible name, and carries the band class' );
t( 1 === preg_match( '#<span class="insightweb-ringnum__text">55</span></span>$#', $ring ), 'the number is a text span inside the ring element, the last thing in it' );
t( 1 === preg_match( '#<svg class="insightweb-ring" [^>]*aria-hidden="true" focusable="false">#', $ring ) && false === strpos( $ring, '<title>' ), 'the drawing is hidden from assistive technology and has no title of its own' );
t( 1 === substr_count( $ring, 'aria-label=' ), 'one accessible name' );
t( '55' === trim( strip_tags( $ring ) ), 'the only text in the ring is the number' );
t( false !== strpos( $ring, 'stroke-dasharray="55 100"' ), 'the arc still shows the score' );
$full = insightweb_ring( 100, 'Score 100 of 100', 'insightweb-ring--hi', '100' );
t( '100' === trim( strip_tags( $full ) ) && false !== strpos( $full, 'stroke-dasharray="100 100"' ), '100 is shown whole, with a full ring' );
$zero = insightweb_ring( 0, 'Score 0 of 100', 'insightweb-ring--lo', '0' );
t( '0' === trim( strip_tags( $zero ) ), '0 is shown' );

// The Keywords score cell: the ring is the cell; the number is not repeated beside it; the hover title stays on the cell.
preg_match( '/protected function column_score\(.*?^\t}/ms', $table, $cm );
$col = $cm[0] ?? '';
t( 1 === preg_match( '/insightweb_ring\(\s*\$score,\s*\$title,\s*\'insightweb-ring--\' \. \$band,\s*esc_html\( number_format_i18n\( \$score \) \)\s*\)/', $col ), 'the score cell hands the number to the ring' );
t( false === strpos( $col, '<strong>' ), 'the number is not printed a second time beside the ring' );
t( 1 === preg_match( '/class="insightweb-score insightweb-score--\' \. esc_attr\( \$band \) \. \'" title="\' \. esc_attr\( \$title \)/', $col ), 'the hover title stays on the score cell' );
t( false !== strpos( $col, "insightweb_missing( 'not_yet' )" ) && 1 === preg_match( '/not_enough_data.*?insightweb-score--none/s', $col ), 'a missing score still shows the missing-value word, with no ring' );
t( false !== strpos( $col, "'hi' === \$band && ! insightweb_si_kr_eligible" ), 'the bands are decided as before (worth acting on needs the unrounded floor)' );

// CSS: size, 14 px (the table's text size), tabular figures, band colours kept, no animation.
preg_match_all( '/^[^\n]*insightweb-ringnum[^\n]*$/m', $css, $rules );
$all = implode( "\n", $rules[0] );
t( '' !== $all, 'the extras file styles the ring number' );
t( 1 === preg_match( '/\.insightweb-ringnum__text \{[^}]*font-size: var\(--insightweb-fs-3\)/', $css ), 'the number is 14 px (fs-3), the table text size, so it reads clearly in a 48 px ring' );
t( 1 === preg_match( '/\.insightweb-ringnum__text \{[^}]*font-variant-numeric: tabular-nums/', $css ), 'the number uses tabular figures' );
t( 1 === preg_match( '/\.insightweb-ringnum \{[^}]*display: inline-grid/', $css ) && 1 === preg_match( '/\.insightweb-ringnum \{[^}]*width: var\(--insightweb-ringnum-size/', $css ), 'the ring is a grid with the number in the middle, one size' );
// The ring is one size on the 4 px base the extras file writes its control sizes on (1.5, 1.75, 2.5, 2.75 rem), and fits three digits at 14 px (about 25 px wide) inside the arc of a 48 px ring (inner width about 38 px).
preg_match( '/--insightweb-ringnum-size, ([0-9.]+)rem\)/', $css, $sz );
$px = isset( $sz[1] ) ? (float) $sz[1] * 16 : 0;
t( $px >= 48 && 0.0 === fmod( $px, 4.0 ), 'the ring is 48 px or more (owner: a 48 by 48 minimum) and a whole multiple of the 4 px base (got ' . $px . ' px)' );
t( 1 === preg_match( '/\.insightweb-ringnum__text \{[^}]*color: var\(--insightweb-text\)/', $css ), 'the number is the body text colour (not the band colour)' );
t( false === strpos( $all, 'transition' ) && false === strpos( $all, 'animation' ), 'no animation on the ring' );
t( 1 === preg_match( '/\.insightweb-ring--hi \{ --s: var\(--insightweb-success-icon\)/', $css ) && 1 === preg_match( '/\.insightweb-ring--mid \{ --s: var\(--insightweb-warning-icon\)/', $css ) && 1 === preg_match( '/\.insightweb-ring--lo \{ --s: var\(--insightweb-text-muted\)/', $css ), 'the band colours are the ones on main (green, amber, grey)' );

echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
