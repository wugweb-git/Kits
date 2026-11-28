<?php
/**
 * InsightWeb's own dashboard parts: stat cards and a small bar chart for its WordPress dashboard box. Standalone: plain HTML and inline SVG, no chart
 * library and no script, its own look (black, white, greys; red only for a fault), text that says up or down
 * (never colour alone), and the exact figures in a table under the chart. The styles are printed once, on the
 * Dashboard only, under this plugin's own class names.
 *
 * insightweb_dash_cards( $cards ): a row of stat cards. Each card: label, value (already formatted), and optionally delta
 * (number, the change), delta_text (what it is compared with), href (the number links there), sub (one small line) and
 * tone ('warn' or 'error': "Needs attention" / "Not working", with an icon).
 * insightweb_dash_bars( $values, $label, $table ): a small bar chart; $values is label => number, oldest first.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stat cards.
 *
 * @param array $cards Cards: label, value, href, sub, tone, delta, delta_text (all but label and value optional).
 * @return string HTML.
 */
function insightweb_dash_cards( array $cards ): string {
	$out = '<ul class="insightweb-dash-cards">';
	foreach ( $cards as $c ) {
		$out .= '<li class="insightweb-dash-card"><span class="insightweb-dash-label">' . esc_html( (string) ( $c['label'] ?? '' ) ) . '</span>';
		$val  = esc_html( (string) ( $c['value'] ?? '' ) );
		if ( ! empty( $c['href'] ) ) {
			$val = '<a href="' . esc_url( (string) $c['href'] ) . '">' . $val . '</a>'; // the number opens the screen behind it.
		}
		$out .= '<span class="insightweb-dash-value">' . $val . '</span>';
		if ( ! empty( $c['sub'] ) ) {
			$out .= '<span class="insightweb-dash-sub">' . esc_html( (string) $c['sub'] ) . '</span>';
		}
		if ( in_array( $c['tone'] ?? '', array( 'warn', 'error' ), true ) ) {
			// A tone is said in words and an icon as well as colour.
			$out .= '<span class="insightweb-dash-tone insightweb-dash-tone--' . esc_attr( $c['tone'] ) . '">' . insightweb_icon( 'error' === $c['tone'] ? 'error' : 'warning' ) . ' ' . esc_html( 'error' === $c['tone'] ? __( 'Not working', 'insightweb' ) : __( 'Needs attention', 'insightweb' ) ) . '</span>';
		}
		if ( isset( $c['delta'] ) && is_numeric( $c['delta'] ) ) {
			$d    = (float) $c['delta'];
			$dir  = $d > 0 ? 'up' : ( $d < 0 ? 'down' : 'flat' );
			$mark = 'up' === $dir ? '▲' : ( 'down' === $dir ? '▼' : '=' );
			$word = 'up' === $dir ? 'Up' : ( 'down' === $dir ? 'Down' : 'Same' );
			$num  = 'flat' === $dir ? '' : ' ' . number_format_i18n( abs( $d ) );
			$out .= '<span class="insightweb-dash-delta insightweb-dash-delta--' . $dir . '"><span aria-hidden="true">' . $mark . '</span> ' . esc_html( $word . $num . ( empty( $c['delta_text'] ) ? '' : ' ' . $c['delta_text'] ) ) . '</span>';
		}
		$out .= '</li>';
	}
	return $out . '</ul>';
}

/**
 * A small bar chart (inline SVG). Screen readers get one sentence; the figures themselves can follow as a table.
 *
 * @param array  $values Label => number, oldest first.
 * @param string $label  What the bars are, e.g. "Clicks per day, last 14 days".
 * @param bool   $table  Whether to add the exact figures as a table.
 * @return string HTML.
 */
function insightweb_dash_bars( array $values, string $label, bool $table = false ): string {
	if ( ! $values ) {
		return '';
	}
	// Mark spec: bars at most 24px wide with a 2px surface gap, a 4px rounded data-end and a square baseline, one
	// recessive baseline, and only the peak labelled (never a number on every bar).
	$n    = count( $values );
	$max  = max( 1, max( array_map( 'floatval', $values ) ) );
	$w    = 280;
	$h    = 72;
	$top  = 14; // room for the peak label.
	$gap  = 2;
	$slot = ( $w - $gap * ( $n - 1 ) ) / $n;
	$bw   = min( 24, max( 2, $slot ) );
	$keys = array_keys( $values );
	$sum  = sprintf( '%1$s: from %2$s (%3$s) to %4$s (%5$s), highest %6$s.', $label, $keys[0], number_format_i18n( (float) reset( $values ) ), end( $keys ), number_format_i18n( (float) end( $values ) ), number_format_i18n( $max ) );
	$bars = '';
	$peak = '';
	$i    = 0;
	foreach ( $values as $k => $v ) {
		$v   = (float) $v;
		$bh  = $v > 0 ? max( 1, round( ( $v / $max ) * ( $h - $top ), 1 ) ) : 0;
		$x   = round( $i * ( $slot + $gap ) + ( $slot - $bw ) / 2, 1 );
		$y   = $h - $bh;
		$r   = min( 4, $bw / 2, $bh );
		$tip = '<title>' . esc_html( $k . ': ' . number_format_i18n( $v ) ) . '</title>';
		if ( $bh > 0 ) {
			// Rounded top corners, square at the baseline.
			$d     = sprintf( 'M%1$s %2$sV%3$sQ%1$s %4$s %5$s %4$sH%6$sQ%7$s %4$s %7$s %3$sV%2$sZ', $x, $h, $y + $r, $y, $x + $r, $x + $bw - $r, $x + $bw );
			$bars .= '<path d="' . esc_attr( $d ) . '">' . $tip . '</path>';
		}
		if ( '' === $peak && $v >= $max ) {
			$peak = '<text x="' . round( $x + $bw / 2, 1 ) . '" y="' . max( 10, $y - 3 ) . '" text-anchor="middle">' . esc_html( number_format_i18n( $v ) ) . '</text>';
		}
		++$i;
	}
	$base = '<line x1="0" y1="' . $h . '" x2="' . $w . '" y2="' . $h . '"></line>';
	$out  = '<figure class="insightweb-dash-chart"><svg viewBox="0 0 ' . $w . ' ' . ( $h + 1 ) . '" role="img" aria-label="' . esc_attr( $sum ) . '">' . $bars . $base . $peak . '</svg><figcaption class="description">' . esc_html( $label ) . '</figcaption></figure>';
	if ( $table ) { // the exact figures (a table view for every chart).
		$rows = '';
		foreach ( array_reverse( $values, true ) as $k => $v ) {
			$rows .= '<tr><td>' . esc_html( (string) $k ) . '</td><td>' . esc_html( number_format_i18n( (float) $v ) ) . '</td></tr>';
		}
		$out .= '<details><summary>' . esc_html__( 'Figures', 'insightweb' ) . '</summary><table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Day', 'insightweb' ) . '</th><th scope="col">' . esc_html( $label ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table></details>';
	}
	return $out;
}

/**
 * The styles for the cards, the chart and this plugin's own Dashboard box.
 *
 * @return string CSS.
 */
function insightweb_dash_css(): string {
	$box  = '#insightweb_dashboard';
	$root = $box . ',.insightweb-dash-cards,.insightweb-dash-chart,.insightweb-dash-heading';
	return implode(
		"\n",
		array(
			// Tokens, declared once; every rule below reads them.
			$root . '{--insightweb-ink:#1a1a1a;--insightweb-mute:#52575c;--insightweb-line:#d0d0d0;--insightweb-line-soft:#ececec;--insightweb-soft:#f6f6f6;--insightweb-surface:#fff;--insightweb-r-card:16px;--insightweb-r-btn:8px;--insightweb-s1:4px;--insightweb-s2:8px;--insightweb-s3:12px;--insightweb-s4:16px;--insightweb-fs-xs:12px;--insightweb-fs-s:13px;--insightweb-fs-m:14px;--insightweb-fs-xl:22px;--insightweb-warning-ink:#6a4300;--insightweb-error-ink:#9f1f1c}',
			'.insightweb-dash-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,8.5em),1fr));gap:var(--insightweb-s3);margin:0 0 var(--insightweb-s4);padding:0;list-style:none}',
			'.insightweb-dash-card{min-width:0;margin:0;padding:var(--insightweb-s3);border:1px solid var(--insightweb-line);border-radius:var(--insightweb-r-card);background:var(--insightweb-surface);display:flex;flex-direction:column;gap:var(--insightweb-s1)}',
			'.insightweb-dash-label{color:var(--insightweb-mute);font-size:var(--insightweb-fs-xs);font-weight:500;overflow-wrap:anywhere}',
			'.insightweb-dash-value{color:var(--insightweb-ink);font-size:var(--insightweb-fs-xl);font-weight:600;line-height:1.1;font-variant-numeric:tabular-nums;white-space:nowrap}',
			'.insightweb-dash-value a{color:inherit;text-decoration:none}',
			'.insightweb-dash-value a:hover{text-decoration:underline}',
			'.insightweb-dash-value a:focus-visible,' . $box . ' a:focus-visible{outline:2px solid var(--insightweb-ink);outline-offset:2px}',
			'.insightweb-dash-sub{color:var(--insightweb-mute);font-size:var(--insightweb-fs-xs)}',
			'.insightweb-dash-tone{font-size:var(--insightweb-fs-xs);font-weight:600}',
			'.insightweb-ico{display:inline-block;flex:none;width:1em;height:1em;vertical-align:-.125em}',
			'.insightweb-dash-tone--warn{color:var(--insightweb-warning-ink)}',
			'.insightweb-dash-tone--error{color:var(--insightweb-error-ink)}',
			'.insightweb-dash-delta{font-size:var(--insightweb-fs-xs);color:var(--insightweb-mute)}',
			'.insightweb-dash-delta--up,.insightweb-dash-delta--down{color:var(--insightweb-ink)}',
			'.insightweb-dash-chart{margin:0 0 var(--insightweb-s3)}',
			'.insightweb-dash-chart svg{display:block;width:100%;height:auto;max-height:120px;fill:var(--insightweb-ink);overflow:visible}',
			'.insightweb-dash-chart line{stroke:var(--insightweb-line);stroke-width:1}',
			'.insightweb-dash-chart text{fill:var(--insightweb-mute);font-size:10px}',
			'.insightweb-dash-chart figcaption{margin-top:var(--insightweb-s1)}',
			'.insightweb-dash-heading{margin:0 0 var(--insightweb-s2);font-size:var(--insightweb-fs-s);font-weight:600;color:var(--insightweb-ink)}',
			$box . '{border:1px solid var(--insightweb-line);border-radius:var(--insightweb-r-card);box-shadow:none;background:var(--insightweb-surface);overflow:hidden}',
			$box . ' .postbox-header{border-bottom:1px solid var(--insightweb-line-soft)}',
			$box . ' .postbox-header .hndle{font-size:var(--insightweb-fs-m);font-weight:600;color:var(--insightweb-ink);padding:var(--insightweb-s3) var(--insightweb-s4)}',
			$box . ' .inside{margin:0;padding:var(--insightweb-s4);color:var(--insightweb-ink)}',
			$box . ' a{color:var(--insightweb-ink);text-decoration:underline;text-underline-offset:2px}',
			$box . ' a:hover{text-decoration-thickness:2px}',
			$box . ' .insightweb-dash-value a,' . $box . ' .insightweb-dash-value a:hover{text-decoration:none}',
			$box . ' table.widefat{border:0;box-shadow:none;background:transparent}',
			$box . ' table.widefat th{color:var(--insightweb-mute);font-size:var(--insightweb-fs-xs);font-weight:600;border-bottom:1px solid var(--insightweb-line);padding:var(--insightweb-s2) var(--insightweb-s1)}',
			$box . ' table.widefat td{padding:var(--insightweb-s2) var(--insightweb-s1);border-bottom:1px solid var(--insightweb-line-soft);font-variant-numeric:tabular-nums}',
			$box . ' table.widefat tr:last-child td{border-bottom:0}',
			$box . ' table.widefat.striped>tbody>:nth-child(odd){background:transparent}',
			$box . ' details>summary{cursor:pointer;font-weight:600;color:var(--insightweb-ink);margin:0 0 var(--insightweb-s2)}',
			$box . ' .description{color:var(--insightweb-mute)}',
		)
	);
}

// The styles, once, on the Dashboard only.
add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( 'index.php' !== $hook ) {
			return;
		}
		wp_register_style( 'insightweb-dash-cards', false, array(), defined( 'INSIGHTWEB_VERSION' ) ? INSIGHTWEB_VERSION : false ); // No file: the rules only.
		wp_enqueue_style( 'insightweb-dash-cards' );
		wp_add_inline_style( 'insightweb-dash-cards', insightweb_dash_css() );
	}
);
