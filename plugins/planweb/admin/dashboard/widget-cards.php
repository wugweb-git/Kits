<?php
/**
 * Dashboard stat cards, the plugin's own (owner, 28 Nov 2026: every plugin stands alone and looks the same).
 * Plain HTML, no script, no chart library, and no call into any other plugin. The cards use the shared kpi/pill/button
 * helpers (admin/views/components.php); a state is said in words and an icon, never by colour alone.
 *
 * Each card: label, value (already formatted), and optionally sub (one small line), button [label, url] and
 * tone ('warn' or 'error'; 'tone_text' replaces the words shown with it, '' shows the icon only).
 *
 * @package planweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stat cards, in the shared card grid: each is a planweb_kpi() (label with icon, one figure) with, when it has a tone, a
 * status pill (icon and words) and, when it has a button, a small shared button.
 *
 * @param array $cards Cards.
 * @return string HTML.
 */
function planweb_dash_cards( array $cards ): string {
	$icons = array(
		'overdue' => 'alert-circle',
	);
	$out   = '<div class="planweb-cards">';
	foreach ( $cards as $c ) {
		$tone  = in_array( $c['tone'] ?? '', array( 'warn', 'error' ), true ) ? (string) $c['tone'] : '';
		$extra = '';
		if ( ! empty( $c['sub'] ) ) {
			$extra .= '<span class="planweb-hint">' . esc_html( (string) $c['sub'] ) . '</span>';
		}
		if ( '' !== $tone ) {
			$default = 'error' === $tone ? __( 'Not working', 'planweb' ) : __( 'Needs attention', 'planweb' );
			$text    = array_key_exists( 'tone_text', $c ) ? (string) $c['tone_text'] : $default;
			$extra  .= '<span class="planweb-dash-tone">' . planweb_pill( 'error' === $tone ? 'error' : 'warning', '' !== $text ? $text : $default, 'error' === $tone ? 'error' : 'warning', 'sm' ) . '</span>';
		}
		if ( ! empty( $c['button'] ) && is_array( $c['button'] ) && ! empty( $c['button'][1] ) ) {
			$extra .= '<span class="planweb-dash-btn">' . planweb_btn( (string) $c['button'][0], 'arrow-right', array( 'href' => (string) $c['button'][1], 'size' => 'sm' ) ) . '</span>';
		}
		$out .= planweb_kpi( (string) ( $c['label'] ?? '' ), (string) ( $c['icon'] ?? ( $icons[ $c['key'] ?? '' ] ?? 'calendar' ) ), (string) ( $c['value'] ?? '' ), $extra );
	}
	return $out . '</div>';
}

/**
 * The Dashboard box's KPI cards from the stored counts (includes/cron/dashboard-counts.php), never counted here. Formatting only.
 * Only figures with value: a count of zero gets no card. Each card is a number, a label and one button to its screen
 * (the number itself is never a link). The calendar feed is mentioned only when it is on, and only beside other cards.
 *
 * @param array    $c       Counts from planweb_count_entries() (+ 'site' when the site schedule is on).
 * @param bool     $feed_on Whether the calendar feed has a key.
 * @param callable $url     fn( array $args ): string, a PlanWeb screen's address.
 * @return array Cards for planweb_dash_cards(); empty when every figure is zero.
 */
function planweb_dash_kpis( array $c, bool $feed_on, callable $url ): array {
	$num     = fn( $n ) => number_format_i18n( (int) $n );
	$today   = (int) ( $c['today'] ?? 0 );
	$week    = (int) ( $c['ahead'][7]['total'] ?? 0 );
	$overdue = (int) ( $c['overdue']['total'] ?? 0 );
	$cards   = array();
	if ( $today > 0 ) {
		$cards[] = array(
			'label'  => __( 'Due today', 'planweb' ),
			'icon'   => 'clock',
			'value'  => $num( $today ),
			'button' => array( __( 'See today', 'planweb' ), $url( array( 'when' => 'next7' ) ) ),
		);
	}
	if ( $week > 0 ) {
		$cards[] = array(
			'label'  => __( 'Next 7 days', 'planweb' ),
			'icon'   => 'calendar',
			'value'  => $num( $week ),
			'button' => array( __( 'See the week', 'planweb' ), $url( array( 'when' => 'next7' ) ) ),
		);
	}
	if ( $overdue > 0 ) {
		$cards[] = array(
			'label'  => __( 'Overdue', 'planweb' ),
			'icon'   => 'alert-circle',
			'value'  => $num( $overdue ),
			'tone'   => 'warn',
			'button' => array( __( 'See overdue', 'planweb' ), $url( array( 'view' => 'overdue' ) ) ),
		);
	}
	if ( isset( $c['site'] ) && is_array( $c['site'] ) ) {
		$site   = (int) ( $c['site']['ahead'][7] ?? 0 );
		$missed = (int) ( $c['site']['missed'] ?? 0 );
		if ( $site > 0 || $missed > 0 ) {
			$cards[] = array(
				'label' => __( 'Scheduled on the site', 'planweb' ),
				'icon'  => 'globe',
				'value' => $num( $site ),
				/* translators: %s: number of scheduled items that did not go out. */
				'sub'   => $missed ? sprintf( __( '%s missed', 'planweb' ), $num( $missed ) ) : __( 'In the next 7 days', 'planweb' ),
				'tone'  => $missed ? 'warn' : '',
			);
		}
	}
	if ( $cards && $feed_on ) {
		$cards[] = array(
			'label' => __( 'Calendar feed', 'planweb' ),
			'icon'  => 'rss',
			'value' => __( 'On', 'planweb' ),
			'sub'   => __( 'Subscribers can read it', 'planweb' ),
		);
	}
	return $cards;
}
