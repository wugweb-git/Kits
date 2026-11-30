<?php
/**
 * RankWeb's own dashboard parts: stat cards, ratio bars and a small bar chart for its WordPress dashboard box. Standalone: plain
 * HTML and inline SVG, no chart library and no script. They are the plugin's screen components (components.php): a
 * status is said in words and an icon as well as colour, and the exact figures follow the chart in a table. The look comes
 * from assets/dashboard.css (the plugin's admin layer scoped to the box), loaded on the WordPress Dashboard only.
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

require_once __DIR__ . '/../../includes/rankweb-icons.php';
require_once __DIR__ . '/../views/components.php';

/**
 * Stat cards.
 *
 * @param array $cards Cards: label, value, href, sub, tone, delta, delta_text (all but label and value optional).
 * @return string HTML.
 */
function rankweb_dash_cards( array $cards ): string {
	$out = '<div class="rankweb-cards rankweb-dash-cards">';
	foreach ( $cards as $c ) {
		$note = '';
		if ( in_array( $c['tone'] ?? '', array( 'warn', 'error' ), true ) ) {
			// A tone is said in words and an icon as well as colour.
			$note = 'error' === $c['tone'] ? rankweb_pill( 'error', __( 'Not working', 'rankweb' ) ) : rankweb_pill( 'warning', __( 'Needs attention', 'rankweb' ) );
		} elseif ( isset( $c['delta'] ) && is_numeric( $c['delta'] ) ) {
			$d    = (float) $c['delta'];
			$dir  = $d > 0 ? 'up' : ( $d < 0 ? 'down' : 'flat' );
			$word = 'up' === $dir ? __( 'Up', 'rankweb' ) : ( 'down' === $dir ? __( 'Down', 'rankweb' ) : __( 'Same', 'rankweb' ) );
			$num  = 'flat' === $dir ? '' : ' ' . number_format_i18n( abs( $d ) );
			$note = rankweb_delta_html( $word . $num . ( empty( $c['delta_text'] ) ? '' : ' ' . $c['delta_text'] ), $dir, false );
		} elseif ( ! empty( $c['sub'] ) ) {
			$note = '<span class="rankweb-meta">' . esc_html( (string) $c['sub'] ) . '</span>';
		}
		$out .= rankweb_kpi( (string) ( $c['label'] ?? '' ), rankweb_heading_icon( (string) ( $c['label'] ?? '' ) ), (string) ( $c['value'] ?? '' ), $note );
	}
	return $out . '</div>';
}

/**
 * A small bar chart (inline SVG). Screen readers get one sentence; the exact figures can follow as a table.
 *
 * @param array  $values Label => number, oldest first.
 * @param string $label  What the bars are, e.g. "Clicks per day, last 14 days".
 * @param bool   $table  Kept for callers; the chart always carries its figures as a table only screen readers see.
 * @return string HTML.
 */
function rankweb_dash_bars( array $values, string $label, bool $table = false ): string {
	unset( $table );
	if ( ! $values ) {
		return '';
	}
	$points = array();
	foreach ( $values as $k => $v ) {
		$points[] = array( 'label' => (string) $k, 'value' => (float) $v );
	}
	return '<div class="rankweb-dash-chart">' . rankweb_chart( $points, $label ) . '</div>';
}

/**
 * Ratio bars: each row is a count out of a total, drawn as a filled bar (a meter, so a screen reader hears "n of total").
 * Rows: label, count, total, value (formatted count), href, tone ('warn' / 'error'), relative (true: the bar is against the
 * largest of several different numbers, so no "of total" is said).
 *
 * @param array $rows Rows.
 * @return string HTML.
 */
function rankweb_dash_meters( array $rows ): string {
	$out = '<ul class="rankweb-meters">';
	foreach ( $rows as $r ) {
		$count = max( 0, (int) ( $r['count'] ?? 0 ) );
		$total = max( 1, (int) ( $r['total'] ?? 1 ), $count );
		$pct   = 100 * $count / $total;
		$rel   = ! empty( $r['relative'] );
		$val   = esc_html( (string) ( $r['value'] ?? number_format_i18n( $count ) ) );
		$of    = $rel ? '' : ' <span class="rankweb-meta">' . esc_html( sprintf( /* translators: %s: the total. */ __( 'of %s', 'rankweb' ), number_format_i18n( $total ) ) ) . '</span>';
		$say   = $rel ? number_format_i18n( $count ) : sprintf( /* translators: 1: count, 2: total. */ __( '%1$s of %2$s', 'rankweb' ), number_format_i18n( $count ), number_format_i18n( $total ) );
		$tone  = in_array( $r['tone'] ?? '', array( 'warn', 'error' ), true ) ? ' ' . rankweb_pill( 'error' === $r['tone'] ? 'error' : 'warning', 'error' === $r['tone'] ? __( 'Not working', 'rankweb' ) : __( 'Needs attention', 'rankweb' ), '', 'sm' ) : '';
		$out  .= '<li class="rankweb-meter"><span class="rankweb-meter__head"><span class="rankweb-meter__label">' . esc_html( (string) ( $r['label'] ?? '' ) ) . '</span><span class="rankweb-meter__num">' . $val . $of . '</span></span>' . rankweb_progress( $pct, (string) ( $r['label'] ?? '' ) . ': ' . $say ) . $tone . '</li>';
	}
	return $out . '</ul>';
}

// The box's look: the plugin's admin layer scoped to the box (assets/dashboard.css), on the WordPress Dashboard only.
add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( 'index.php' !== $hook || ! defined( 'RANKWEB_DIR' ) ) {
			return;
		}
		wp_enqueue_style( 'rankweb-dashboard', plugins_url( 'assets/dashboard.css', RANKWEB_DIR . 'rankweb.php' ), array(), defined( 'RANKWEB_VERSION' ) ? RANKWEB_VERSION : false );
	}
);
