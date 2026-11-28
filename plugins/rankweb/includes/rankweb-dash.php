<?php
/**
 * RankWeb's own dashboard parts: stat cards and a small bar chart for its WordPress dashboard box. Standalone (no
 * Kits Core function is called, so the box looks the same with or without it): plain HTML and inline SVG, no chart
 * library and no script, the Kits shell look (black, white, greys; red only for a fault), text that says up or down
 * (never colour alone), and the exact figures in a table under the chart. The styles are printed once, on the
 * Dashboard only, under this plugin's own class names.
 *
 * rankweb_dash_cards( $cards ): a row of stat cards. Each card: label, value (already formatted), and optionally delta
 * (number, the change), delta_text (what it is compared with), sub (one small line) and
 * tone ('warn' or 'error': "Needs attention" / "Not working", with an icon).
 * rankweb_dash_bars( $values, $label, $table ): a small bar chart; $values is label => number, oldest first.
 *
 * @package rankweb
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
function rankweb_dash_cards( array $cards ): string {
	$out = '<ul class="rankweb-dash-cards">';
	foreach ( $cards as $c ) {
		$out .= '<li class="rankweb-dash-card"><span class="rankweb-dash-label">' . esc_html( (string) ( $c['label'] ?? '' ) ) . '</span>';
		$val  = esc_html( (string) ( $c['value'] ?? '' ) );
		$out .= '<span class="rankweb-dash-value">' . $val . '</span>';
		if ( ! empty( $c['sub'] ) ) {
			$out .= '<span class="rankweb-dash-sub">' . esc_html( (string) $c['sub'] ) . '</span>';
		}
		if ( in_array( $c['tone'] ?? '', array( 'warn', 'error' ), true ) ) {
			// A tone is said in words and an icon as well as colour.
			$out .= '<span class="rankweb-dash-tone rankweb-dash-tone--' . esc_attr( $c['tone'] ) . '"><span class="dashicons dashicons-' . ( 'error' === $c['tone'] ? 'dismiss' : 'warning' ) . '" aria-hidden="true"></span> ' . esc_html( 'error' === $c['tone'] ? __( 'Not working', 'rankweb' ) : __( 'Needs attention', 'rankweb' ) ) . '</span>';
		}
		if ( isset( $c['delta'] ) && is_numeric( $c['delta'] ) ) {
			$d    = (float) $c['delta'];
			$dir  = $d > 0 ? 'up' : ( $d < 0 ? 'down' : 'flat' );
			$mark = 'up' === $dir ? '▲' : ( 'down' === $dir ? '▼' : '=' );
			$word = 'up' === $dir ? 'Up' : ( 'down' === $dir ? 'Down' : 'Same' );
			$num  = 'flat' === $dir ? '' : ' ' . number_format_i18n( abs( $d ) );
			$out .= '<span class="rankweb-dash-delta rankweb-dash-delta--' . $dir . '"><span aria-hidden="true">' . $mark . '</span> ' . esc_html( $word . $num . ( empty( $c['delta_text'] ) ? '' : ' ' . $c['delta_text'] ) ) . '</span>';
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
function rankweb_dash_bars( array $values, string $label, bool $table = false ): string {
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
	$out  = '<figure class="rankweb-dash-chart"><svg viewBox="0 0 ' . $w . ' ' . ( $h + 1 ) . '" role="img" aria-label="' . esc_attr( $sum ) . '">' . $bars . $base . $peak . '</svg><figcaption class="description">' . esc_html( $label ) . '</figcaption></figure>';
	if ( $table ) { // the exact figures (a table view for every chart).
		$rows = '';
		foreach ( array_reverse( $values, true ) as $k => $v ) {
			$rows .= '<tr><td>' . esc_html( (string) $k ) . '</td><td>' . esc_html( number_format_i18n( (float) $v ) ) . '</td></tr>';
		}
		$out .= '<details><summary>' . esc_html__( 'Figures', 'rankweb' ) . '</summary><table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Day', 'rankweb' ) . '</th><th scope="col">' . esc_html( $label ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table></details>';
	}
	return $out;
}

/**
 * Ratio bars: each row is a count out of a total, drawn as a filled bar (a div with a meter role, so a screen reader hears
 * "n of total"). Rows: label, count, total, value (formatted count), href, tone ('warn' / 'error'), relative (true: the
 * bar is against the largest of several different numbers, so no "of total" is said).
 *
 * @param array $rows Rows.
 * @return string HTML.
 */
function rankweb_dash_meters( array $rows ): string {
	$out = '<ul class="rankweb-dash-meters">';
	foreach ( $rows as $r ) {
		$count = max( 0, (int) ( $r['count'] ?? 0 ) );
		$total = max( 1, (int) ( $r['total'] ?? 1 ), $count );
		$pct   = round( 100 * $count / $total, 1 );
		$rel   = ! empty( $r['relative'] );
		$val   = esc_html( (string) ( $r['value'] ?? number_format_i18n( $count ) ) );
		$of   = $rel ? '' : ' <span class="rankweb-dash-of">' . esc_html( sprintf( /* translators: %s: the total. */ __( 'of %s', 'rankweb' ), number_format_i18n( $total ) ) ) . '</span>';
		$tone = in_array( $r['tone'] ?? '', array( 'warn', 'error' ), true ) ? ' rankweb-dash-meter--' . $r['tone'] : '';
		$say  = $rel ? number_format_i18n( $count ) : sprintf( /* translators: 1: count, 2: total. */ __( '%1$s of %2$s', 'rankweb' ), number_format_i18n( $count ), number_format_i18n( $total ) );
		$out .= '<li class="rankweb-dash-meter' . $tone . '"><span class="rankweb-dash-meter-head"><span class="rankweb-dash-label">' . esc_html( (string) ( $r['label'] ?? '' ) ) . '</span><span class="rankweb-dash-meter-num">' . $val . $of . '</span></span>';
		$out .= '<span class="rankweb-dash-track" role="meter" aria-valuemin="0" aria-valuemax="' . (int) $total . '" aria-valuenow="' . (int) $count . '" aria-valuetext="' . esc_attr( $say ) . '" aria-label="' . esc_attr( (string) ( $r['label'] ?? '' ) ) . '"><span class="rankweb-dash-fill" style="width:' . esc_attr( (string) $pct ) . '%' . ( $count > 0 ? ';min-width:2px' : '' ) . '"></span></span></li>';
	}
	return $out . '</ul>';
}

/**
 * The styles for the cards, the chart and this plugin's own Dashboard box.
 *
 * @return string CSS.
 */
function rankweb_dash_css(): string {
	$box = '#rankweb_dashboard';
	return implode(
		"\n",
		array(
			$box . ',.rankweb-dash-cards,.rankweb-dash-meters,.rankweb-dash-chart' . '{--rankweb-line:color-mix(in srgb,currentColor 16%,transparent);--rankweb-card:color-mix(in srgb,currentColor 5%,transparent);--rankweb-mute:color-mix(in srgb,currentColor 68%,transparent);--rankweb-err:color-mix(in srgb,#d63638 60%,currentColor)}',
			'.rankweb-dash-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,11em),1fr));gap:10px;margin:0 0 16px;padding:0;list-style:none}',
			'.rankweb-dash-card{min-width:0;margin:0;padding:14px 14px 12px;border:1px solid var(--rankweb-line);border-radius:12px;background:var(--rankweb-card);display:flex;flex-direction:column;gap:4px}',
			'.rankweb-dash-label{color:var(--rankweb-mute);font-size:12px;font-weight:500;letter-spacing:.02em;overflow-wrap:anywhere}',
			'.rankweb-dash-value{color:currentColor;font-size:clamp(18px,5.5vw,24px);font-weight:700;line-height:1.1;letter-spacing:-.02em;font-variant-numeric:tabular-nums;white-space:nowrap;overflow-wrap:normal;max-width:100%}',
			'.rankweb-dash-sub{color:var(--rankweb-mute);font-size:12px}',
			'.rankweb-dash-tone{font-size:12px;font-weight:600}',
			'.rankweb-dash-tone .dashicons{font-size:14px;width:14px;height:14px;vertical-align:text-bottom}',
			'.rankweb-dash-tone--warn{color:currentColor}',
			'.rankweb-dash-tone--error{color:currentColor}',
			'.rankweb-dash-delta{font-size:12px;color:var(--rankweb-mute)}',
			'.rankweb-dash-delta--up{color:currentColor}',
			'.rankweb-dash-delta--down{color:currentColor}',
			'.rankweb-dash-chart{margin:0 0 14px}',
			'.rankweb-dash-chart svg{display:block;width:100%;height:auto;max-height:120px;fill:currentColor;overflow:visible}',
			'.rankweb-dash-chart line{stroke:var(--rankweb-line);stroke-width:1}',
			'.rankweb-dash-chart text{fill:var(--rankweb-mute);font-size:10px}',
			'.rankweb-dash-chart figcaption{margin-top:4px}',
			'.rankweb-dash-meters{margin:0 0 16px;padding:0;list-style:none;display:grid;gap:10px}',
			'.rankweb-dash-meter{margin:0;display:flex;flex-direction:column;gap:4px}',
			'.rankweb-dash-meter-head{display:flex;justify-content:space-between;gap:8px;align-items:baseline}',
			'.rankweb-dash-meter-num{color:currentColor;font-size:14px;font-weight:700;font-variant-numeric:tabular-nums;white-space:nowrap}',
			'.rankweb-dash-of{color:var(--rankweb-mute);font-size:12px;font-weight:500}',
			'.rankweb-dash-track{display:block;height:8px;border-radius:4px;background:var(--rankweb-line);overflow:hidden}',
			'.rankweb-dash-fill{display:block;height:100%;border-radius:4px;background:currentColor}',
			'.rankweb-dash-meter--warn .rankweb-dash-fill{background:currentColor}',
			'.rankweb-dash-meter--error .rankweb-dash-fill{background:currentColor}',
			'.rankweb-dash-actions{margin:14px 0 0}',
			'.rankweb-dash-heading{margin:0 0 8px;font-size:13px;font-weight:700;color:currentColor}',
			$box . '{border:1px solid var(--rankweb-line);border-radius:14px;box-shadow:none;overflow:hidden}',
			$box . ' .postbox-header{border-bottom:1px solid var(--rankweb-line)}',
			$box . ' .postbox-header .hndle{font-size:14px;font-weight:700;color:currentColor;letter-spacing:-.01em;padding:12px 16px}',
			$box . ' .inside{margin:0;padding:16px;color:inherit}',  
			$box . ' table.widefat{border:0;box-shadow:none;background:transparent}',
			$box . ' table.widefat th{color:var(--rankweb-mute);font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.04em;border-bottom:1px solid var(--rankweb-line);padding:8px 4px}',
			$box . ' table.widefat td{padding:9px 4px;border-bottom:1px solid var(--rankweb-line)}',
			$box . ' table.widefat tr:last-child td{border-bottom:0}',
			$box . ' table.widefat.striped>tbody>:nth-child(odd){background:transparent}',
			$box . ' details>summary{cursor:pointer;font-weight:600;color:currentColor;margin:0 0 8px}',
			$box . ' .description{color:var(--rankweb-mute)}',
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
		wp_register_style( 'rankweb-dash-cards', false, array(), defined( 'RANKWEB_VERSION' ) ? RANKWEB_VERSION : false ); // No file: the rules only.
		wp_enqueue_style( 'rankweb-dash-cards' );
		wp_add_inline_style( 'rankweb-dash-cards', rankweb_dash_css() );
	}
);
