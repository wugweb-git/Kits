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
		$out .= '<li class="insightweb-dash-card"><span class="insightweb-dash-label">' . insightweb_icon( 'bar-chart' ) . ' ' . esc_html( (string) ( $c['label'] ?? '' ) ) . '</span>';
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
			$out .= '<span class="insightweb-dash-tone insightweb-dash-tone--' . esc_attr( $c['tone'] ) . '">' . insightweb_pill( 'error' === $c['tone'] ? 'error' : 'warning', 'error' === $c['tone'] ? __( 'Not working', 'insightweb' ) : __( 'Needs attention', 'insightweb' ), '', 'sm' ) . '</span>';
		}
		if ( isset( $c['delta'] ) && is_numeric( $c['delta'] ) ) {
			$d    = (float) $c['delta'];
			$dir  = $d > 0 ? 'up' : ( $d < 0 ? 'down' : 'flat' );
			$word = 'up' === $dir ? __( 'Up', 'insightweb' ) : ( 'down' === $dir ? __( 'Down', 'insightweb' ) : __( 'Same', 'insightweb' ) );
			$num  = 'flat' === $dir ? '' : ' ' . number_format_i18n( abs( $d ) );
			$out .= '<span class="insightweb-dash-delta">' . insightweb_delta_html( $word . $num . ( empty( $c['delta_text'] ) ? '' : ' ' . $c['delta_text'] ), $dir ) . '</span>';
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
	$points = array();
	foreach ( $values as $k => $v ) {
		$points[] = array( 'label' => (string) $k, 'value' => (float) $v );
	}
	$out = '<div class="insightweb-dash-chart">' . insightweb_chart( $points, $label, 'bar' ) . '</div>';
	if ( $table ) { // the exact figures (a table view for every chart).
		$rows = '';
		foreach ( array_reverse( $values, true ) as $k => $v ) {
			$rows .= '<tr><td>' . esc_html( (string) $k ) . '</td><td>' . esc_html( number_format_i18n( (float) $v ) ) . '</td></tr>';
		}
		$out .= '<div class="insightweb-more"><p class="insightweb-subhead">' . esc_html__( 'Figures', 'insightweb' ) . '</p><table class="insightweb-table"><thead><tr><th scope="col">' . esc_html__( 'Day', 'insightweb' ) . '</th><th scope="col">' . esc_html( $label ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table></div>';
	}
	return $out;
}

/**
 * The styles for the cards, the chart and this plugin's own Dashboard box.
 *
 * @return string CSS.
 */
function insightweb_dash_css(): string {
	$box = '#insightweb_dashboard';
	return implode(
		"\n",
		array(
			$box . ' .insightweb-dash-cards{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:var(--insightweb-gap);margin:0 0 var(--insightweb-gap-loose);padding:0;list-style:none}',
			$box . ' .insightweb-dash-card{display:flex;flex-direction:column;gap:var(--insightweb-gap-icon);min-width:0;margin:0;padding:var(--insightweb-gap);border:var(--insightweb-bw) solid var(--insightweb-border);border-radius:var(--insightweb-radius-card);background:var(--insightweb-surface)}',
			$box . ' .insightweb-dash-label{display:flex;align-items:center;gap:var(--insightweb-gap-icon);font:var(--insightweb-text-meta);color:var(--insightweb-text-muted)}',
			$box . ' .insightweb-dash-value{font:var(--insightweb-text-display);font-variant-numeric:tabular-nums;white-space:nowrap}',
			$box . ' .insightweb-dash-value a{color:inherit;text-decoration:none}',
			$box . ' .insightweb-dash-sub{font:var(--insightweb-text-caption);color:var(--insightweb-text-muted)}',
			$box . '{border:var(--insightweb-bw) solid var(--insightweb-border);border-radius:var(--insightweb-radius-card);box-shadow:none;background:var(--insightweb-surface)}',
			$box . ' .postbox-header{border-bottom:var(--insightweb-bw) solid var(--insightweb-border-soft)}',
			$box . ' .inside{margin:0;padding:var(--insightweb-gap-loose);font:var(--insightweb-text-body);color:var(--insightweb-text)}',
			$box . ' .insightweb-dash-chart{margin:0 0 var(--insightweb-gap)}',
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
		wp_enqueue_style( 'insightweb-dashboard-box', plugins_url( 'assets/dashboard.css', INSIGHTWEB_DIR . 'insightweb.php' ), array(), defined( 'INSIGHTWEB_VERSION' ) ? INSIGHTWEB_VERSION : false );
		wp_add_inline_style( 'insightweb-dashboard-box', insightweb_dash_css() );
	}
);
