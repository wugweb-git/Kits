<?php
/**
 * DirectoryWeb's own dashboard parts: stat cards and a small bar chart for its WordPress dashboard box. Standalone (no
 * Kits Core function is called, so the box looks the same with or without it): plain HTML and inline SVG, no chart
 * library and no script, the Kits shell look (black, white, greys; red only for a fault), text that says up or down
 * (never colour alone), and the exact figures in a table under the chart. The styles are printed once, on the
 * Dashboard only, under this plugin's own class names.
 *
 * directoryweb_dash_cards( $cards ): a row of stat cards. Each card: label, value (already formatted), and optionally delta
 * (number, the change), delta_text (what it is compared with), sub (one small line) and
 * tone ('warn' or 'error': "Needs attention" / "Not working", with an icon).
 * directoryweb_dash_bars( $values, $label, $table ): a small bar chart; $values is label => number, oldest first.
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stat cards.
 *
 * @param array $cards Cards: label, value, button [label, url] (the number is never a link), sub, tone, delta, delta_text (all but label and value optional).
 * @return string HTML.
 */
function directoryweb_dash_cards( array $cards ): string {
	$out = '<ul class="directoryweb-dash-cards">';
	foreach ( $cards as $c ) {
		$out .= '<li class="directoryweb-dash-card"><span class="directoryweb-dash-label">' . esc_html( (string) ( $c['label'] ?? '' ) ) . '</span>';
		$val  = esc_html( (string) ( $c['value'] ?? '' ) );
		$out .= '<span class="directoryweb-dash-value">' . $val . '</span>';
		if ( ! empty( $c['sub'] ) ) {
			$out .= '<span class="directoryweb-dash-sub">' . esc_html( (string) $c['sub'] ) . '</span>';
		}
		if ( in_array( $c['tone'] ?? '', array( 'warn', 'error' ), true ) ) {
			// A tone is said in words and an icon as well as colour.
			$out .= '<span class="directoryweb-dash-tone directoryweb-dash-tone--' . esc_attr( $c['tone'] ) . '"><span class="dashicons dashicons-' . ( 'error' === $c['tone'] ? 'dismiss' : 'warning' ) . '" aria-hidden="true"></span> ' . esc_html( 'error' === $c['tone'] ? __( 'Not working', 'directoryweb' ) : __( 'Needs attention', 'directoryweb' ) ) . '</span>';
		}
		if ( isset( $c['delta'] ) && is_numeric( $c['delta'] ) ) {
			$d    = (float) $c['delta'];
			$dir  = $d > 0 ? 'up' : ( $d < 0 ? 'down' : 'flat' );
			$mark = 'up' === $dir ? '▲' : ( 'down' === $dir ? '▼' : '=' );
			$word = 'up' === $dir ? 'Up' : ( 'down' === $dir ? 'Down' : 'Same' );
			$num  = 'flat' === $dir ? '' : ' ' . number_format_i18n( abs( $d ) );
			$out .= '<span class="directoryweb-dash-delta directoryweb-dash-delta--' . $dir . '"><span aria-hidden="true">' . $mark . '</span> ' . esc_html( $word . $num . ( empty( $c['delta_text'] ) ? '' : ' ' . $c['delta_text'] ) ) . '</span>';
		}
		if ( ! empty( $c['button'] ) && is_array( $c['button'] ) && ! empty( $c['button'][1] ) ) {
			$out .= '<span class="directoryweb-dash-btn"><a class="button button-small" href="' . esc_url( (string) $c['button'][1] ) . '">' . esc_html( (string) $c['button'][0] ) . '</a></span>';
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
function directoryweb_dash_bars( array $values, string $label, bool $table = false ): string {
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
	$out  = '<figure class="directoryweb-dash-chart"><svg viewBox="0 0 ' . $w . ' ' . ( $h + 1 ) . '" role="img" aria-label="' . esc_attr( $sum ) . '">' . $bars . $base . $peak . '</svg><figcaption class="description">' . esc_html( $label ) . '</figcaption></figure>';
	if ( $table ) { // the exact figures (a table view for every chart).
		$rows = '';
		foreach ( array_reverse( $values, true ) as $k => $v ) {
			$rows .= '<tr><td>' . esc_html( (string) $k ) . '</td><td>' . esc_html( number_format_i18n( (float) $v ) ) . '</td></tr>';
		}
		$out .= '<details><summary>' . esc_html__( 'Figures', 'directoryweb' ) . '</summary><table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Day', 'directoryweb' ) . '</th><th scope="col">' . esc_html( $label ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table></details>';
	}
	return $out;
}

/**
 * The styles for the cards, the chart and this plugin's own Dashboard box.
 *
 * @return string CSS.
 */
function directoryweb_dash_css(): string {
	$box = '#directoryweb_dashboard';
	return implode(
		"\n",
		array(
			$box . ',.directoryweb-dash-cards,.directoryweb-dash-chart' . '{--directoryweb-line:color-mix(in srgb,currentColor 16%,transparent);--directoryweb-card:color-mix(in srgb,currentColor 5%,transparent);--directoryweb-mute:color-mix(in srgb,currentColor 68%,transparent);--directoryweb-err:color-mix(in srgb,#d63638 60%,currentColor)}',
			'.directoryweb-dash-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,11em),1fr));gap:10px;margin:0 0 16px;padding:0;list-style:none}',
			'.directoryweb-dash-card{min-width:0;margin:0;padding:14px 14px 12px;border:1px solid var(--directoryweb-line);border-radius:12px;background:var(--directoryweb-card);display:flex;flex-direction:column;gap:4px}',
			'.directoryweb-dash-label{color:var(--directoryweb-mute);font-size:12px;font-weight:500;letter-spacing:.02em;overflow-wrap:anywhere}',
			'.directoryweb-dash-value{color:currentColor;font-size:clamp(18px,5.5vw,24px);font-weight:700;line-height:1.1;letter-spacing:-.02em;font-variant-numeric:tabular-nums;white-space:nowrap;overflow-wrap:normal;max-width:100%}',
			'.directoryweb-dash-sub{color:var(--directoryweb-mute);font-size:12px}',
			'.directoryweb-dash-tone{font-size:12px;font-weight:600}',
			'.directoryweb-dash-tone .dashicons{font-size:14px;width:14px;height:14px;vertical-align:text-bottom}',
			'.directoryweb-dash-tone--warn{color:currentColor}',
			'.directoryweb-dash-tone--error{color:currentColor}',
			'.directoryweb-dash-delta{font-size:12px;color:var(--directoryweb-mute)}',
			'.directoryweb-dash-delta--up{color:currentColor}',
			'.directoryweb-dash-delta--down{color:currentColor}',
			'.directoryweb-dash-chart{margin:0 0 14px}',
			'.directoryweb-dash-chart svg{display:block;width:100%;height:auto;max-height:120px;fill:currentColor;overflow:visible}',
			'.directoryweb-dash-chart line{stroke:var(--directoryweb-line);stroke-width:1}',
			'.directoryweb-dash-chart text{fill:var(--directoryweb-mute);font-size:10px}',
			'.directoryweb-dash-chart figcaption{margin-top:4px}',
			'.directoryweb-dash-actions{margin:14px 0 0}',
			'.directoryweb-dash-empty{margin:0;color:var(--directoryweb-mute)}',
			'.directoryweb-dash-btn{margin-top:6px}',
			'.directoryweb-dash-btn .button{white-space:normal;text-align:center;max-width:100%}',
			'.directoryweb-dash-heading{margin:0 0 8px;font-size:13px;font-weight:700;color:currentColor}',
			$box . '{border:1px solid var(--directoryweb-line);border-radius:14px;box-shadow:none;overflow:hidden}',
			$box . ' .postbox-header{border-bottom:1px solid var(--directoryweb-line)}',
			$box . ' .postbox-header .hndle{font-size:14px;font-weight:700;color:currentColor;letter-spacing:-.01em;padding:12px 16px}',
			$box . ' .inside{margin:0;padding:16px;color:inherit}',  
			$box . ' table.widefat{border:0;box-shadow:none;background:transparent}',
			$box . ' table.widefat th{color:var(--directoryweb-mute);font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.04em;border-bottom:1px solid var(--directoryweb-line);padding:8px 4px}',
			$box . ' table.widefat td{padding:9px 4px;border-bottom:1px solid var(--directoryweb-line)}',
			$box . ' table.widefat tr:last-child td{border-bottom:0}',
			$box . ' table.widefat.striped>tbody>:nth-child(odd){background:transparent}',
			$box . ' details>summary{cursor:pointer;font-weight:600;color:currentColor;margin:0 0 8px}',
			$box . ' .description{color:var(--directoryweb-mute)}',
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
		wp_register_style( 'directoryweb-dash-cards', false, array(), defined( 'DIRECTORYWEB_VERSION' ) ? DIRECTORYWEB_VERSION : false ); // No file: the rules only.
		wp_enqueue_style( 'directoryweb-dash-cards' );
		wp_add_inline_style( 'directoryweb-dash-cards', directoryweb_dash_css() );
	}
);
