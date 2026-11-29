<?php
/**
 * DirectoryWeb's own dashboard parts: figure cards and a small bar chart for its WordPress dashboard box. Standalone: plain HTML and
 * inline SVG, no chart library and no script. The cards, buttons, pills and states are the shared admin components
 * (directoryweb-components.php), so the box looks like the plugin's own screens; the styles are the plugin's own admin.css scoped to the
 * box and printed once, on the WordPress Dashboard only. Text says up or down (never colour alone), and the exact figures
 * follow the chart in a table.
 *
 * directoryweb_dash_cards( $cards ): a grid of figure cards. Each card: label, value (already formatted), and optionally sub (one
 * small line), tone ('warn' or 'error': "Needs attention" / "Not working", with an icon) and button [label, url].
 * directoryweb_dash_bars( $values, $label, $table ): a small bar chart; $values is label => number, oldest first.
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The id the box has on the WordPress Dashboard. */
const DIRECTORYWEB_DASH_BOX = 'dashboard_directoryweb';

/**
 * Figure cards.
 *
 * @param array $cards Cards: label, value, button [label, url] (the number is never a link), sub, tone, icon (all but label and value optional).
 * @return string HTML.
 */
function directoryweb_dash_cards( array $cards ): string {
	$out = '<div class="directoryweb-cards">';
	foreach ( $cards as $c ) {
		$extra = '';
		if ( in_array( $c['tone'] ?? '', array( 'warn', 'error' ), true ) ) {
			// A tone is said in words and an icon as well as colour.
			$extra .= directoryweb_pill( 'error' === $c['tone'] ? 'error' : 'warning', 'error' === $c['tone'] ? __( 'Not working', 'directoryweb' ) : __( 'Needs attention', 'directoryweb' ), '', 'sm' );
		}
		if ( ! empty( $c['sub'] ) ) {
			$extra .= ' <span class="directoryweb-hint">' . esc_html( (string) $c['sub'] ) . '</span>';
		}
		if ( ! empty( $c['button'] ) && is_array( $c['button'] ) && ! empty( $c['button'][1] ) ) {
			$extra .= '<span class="directoryweb-btn-group">' . directoryweb_btn( (string) $c['button'][0], (string) ( $c['icon'] ?? 'view' ), array( 'href' => (string) $c['button'][1], 'size' => 'sm' ) ) . '</span>';
		}
		$out .= directoryweb_kpi( (string) ( $c['label'] ?? '' ), (string) ( $c['icon'] ?? 'list' ), (string) ( $c['value'] ?? '' ), $extra );
	}
	return $out . '</div>';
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
	// Mark spec: bars at most 24 wide with a 2 gap, a 4 rounded data-end and a square baseline, one recessive baseline, and only
	// the peak labelled (never a number on every bar). The numbers are in the SVG's own coordinate space.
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
			$bars .= '<path class="directoryweb-mark-bar" d="' . esc_attr( $d ) . '">' . $tip . '</path>';
		}
		if ( '' === $peak && $v >= $max ) {
			$peak = '<text class="directoryweb-axis-label" x="' . round( $x + $bw / 2, 1 ) . '" y="' . max( 10, $y - 3 ) . '" text-anchor="middle">' . esc_html( number_format_i18n( $v ) ) . '</text>';
		}
		++$i;
	}
	$base = '<line class="directoryweb-axis-line" x1="0" y1="' . $h . '" x2="' . $w . '" y2="' . $h . '"></line>';
	$out  = '<figure class="directoryweb-chart directoryweb-s1"><svg class="directoryweb-chart__svg" viewBox="0 0 ' . $w . ' ' . ( $h + 1 ) . '" role="img" aria-label="' . esc_attr( $sum ) . '">' . $bars . $base . $peak . '</svg><figcaption class="directoryweb-meta">' . esc_html( $label ) . '</figcaption></figure>';
	if ( $table ) { // the exact figures (a table view for every chart).
		$rows = '';
		foreach ( array_reverse( $values, true ) as $k => $v ) {
			$rows .= '<tr><td>' . esc_html( (string) $k ) . '</td><td class="directoryweb-num">' . esc_html( number_format_i18n( (float) $v ) ) . '</td></tr>';
		}
		$out .= '<details><summary>' . esc_html__( 'Figures', 'directoryweb' ) . '</summary><table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Day', 'directoryweb' ) . '</th><th scope="col">' . esc_html( $label ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table></details>';
	}
	return $out;
}

/**
 * The rules only the box needs, on top of the plugin's admin layer (tokens only).
 *
 * @return string CSS.
 */
function directoryweb_dash_css(): string {
	$box = '#' . DIRECTORYWEB_DASH_BOX;
	return implode(
		"\n",
		array(
			$box . '{border:var(--directoryweb-bw) solid var(--directoryweb-border);border-radius:var(--directoryweb-radius-card);box-shadow:none;overflow:hidden}',
			$box . ' .postbox-header{border-bottom:var(--directoryweb-bw) solid var(--directoryweb-border-soft)}',
			$box . ' .postbox-header .hndle{font:var(--directoryweb-text-heading);color:var(--directoryweb-text)}',
			$box . ' .inside{margin:0;padding:var(--directoryweb-gap-loose);color:var(--directoryweb-text)}',
			$box . ' .directoryweb-cards{grid-template-columns:repeat(2,minmax(0,1fr));gap:var(--directoryweb-gap);margin:0 0 var(--directoryweb-gap-loose)}',
			$box . ' .directoryweb-kpi{font:var(--directoryweb-text-body);padding:var(--directoryweb-gap)}',
			$box . ' .directoryweb-kpi__value{font:var(--directoryweb-text-title);font-variant-numeric:tabular-nums}',
			$box . ' .directoryweb-kpi__delta{display:flex;flex-wrap:wrap;align-items:center;gap:var(--directoryweb-gap-tight)}',
			$box . ' .directoryweb-btn{font:var(--directoryweb-text-button)}',
			$box . ' .directoryweb-state{padding:var(--directoryweb-gap-loose)}',
			$box . ' .directoryweb-actions{display:flex;flex-wrap:wrap;gap:var(--directoryweb-gap-tight);margin:0}',
			$box . ' table.widefat{border:0;box-shadow:none;background:transparent}',
			$box . ' details>summary{cursor:pointer;font:var(--directoryweb-text-label);color:var(--directoryweb-text)}',
		)
	);
}

/**
 * The plugin's admin layer scoped to the box: assets/admin.css with the page class replaced by the box id, so the box has the same
 * tokens and components as the plugin's screens without the layer touching the rest of the WordPress Dashboard.
 *
 * @return string CSS ('' when the file cannot be read).
 */
function directoryweb_dash_base_css(): string {
	$file = DIRECTORYWEB_DIR . 'assets/admin.css';
	if ( ! is_readable( $file ) ) {
		return '';
	}
	$key = 'directoryweb_dash_css_' . md5( DIRECTORYWEB_VERSION . (string) filemtime( $file ) );
	$css = get_transient( $key );
	if ( ! is_string( $css ) || '' === $css ) {
		$css = str_replace( 'body.pw-ui', '#' . DIRECTORYWEB_DASH_BOX, (string) file_get_contents( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the plugin's own stylesheet.
		set_transient( $key, $css, DAY_IN_SECONDS );
	}
	return $css;
}

// The styles, once, on the Dashboard only.
add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( 'index.php' !== $hook ) {
			return;
		}
		wp_register_style( 'directoryweb-dashboard-box', false, array(), defined( 'DIRECTORYWEB_VERSION' ) ? DIRECTORYWEB_VERSION : false ); // No file: the rules only.
		wp_enqueue_style( 'directoryweb-dashboard-box' );
		wp_add_inline_style( 'directoryweb-dashboard-box', directoryweb_dash_base_css() . "\n" . directoryweb_dash_css() );
	}
);
