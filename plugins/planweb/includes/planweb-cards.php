<?php
/**
 * Dashboard stat cards, the plugin's own (owner, 28 Nov 2026: every plugin stands alone and looks the same with or
 * without Kits Core). Plain HTML, no script, no chart library, and no call into any other plugin. Same look as the
 * Kits cards (black, white and greys; red only for a fault); a state is said in words and an icon, never by colour alone.
 * Class names carry the plugin's prefix so nothing clashes when Kits Core's cards are on the same screen.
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
 * Stat cards.
 *
 * @param array $cards Cards.
 * @return string HTML.
 */
function planweb_dash_cards( array $cards ): string {
	$out = '<ul class="planweb-dash-cards">';
	foreach ( $cards as $c ) {
		$tone = in_array( $c['tone'] ?? '', array( 'warn', 'error' ), true ) ? (string) $c['tone'] : '';
		$out .= '<li class="planweb-dash-card' . ( '' !== $tone ? ' planweb-dash-card--' . $tone : '' ) . '"><span class="planweb-dash-label">' . esc_html( (string) ( $c['label'] ?? '' ) ) . '</span>';
		$val  = esc_html( (string) ( $c['value'] ?? '' ) );
		$out .= '<span class="planweb-dash-value">' . $val . '</span>';
		if ( ! empty( $c['sub'] ) ) {
			$out .= '<span class="planweb-dash-sub">' . esc_html( (string) $c['sub'] ) . '</span>';
		}
		if ( '' !== $tone ) {
			$text = array_key_exists( 'tone_text', $c ) ? (string) $c['tone_text'] : ( 'error' === $tone ? __( 'Not working', 'planweb' ) : __( 'Needs attention', 'planweb' ) );
			$out .= '<span class="planweb-dash-tone planweb-dash-tone--' . esc_attr( $tone ) . '"><span class="dashicons dashicons-' . ( 'error' === $tone ? 'dismiss' : 'warning' ) . '" aria-hidden="true"></span>' . ( '' !== $text ? ' ' . esc_html( $text ) : '<span class="screen-reader-text">' . esc_html( 'error' === $tone ? __( 'Not working', 'planweb' ) : __( 'Needs attention', 'planweb' ) ) . '</span>' ) . '</span>';
		}
		if ( ! empty( $c['button'] ) && is_array( $c['button'] ) && ! empty( $c['button'][1] ) ) {
			$out .= '<span class="planweb-dash-btn"><a class="button button-small" href="' . esc_url( (string) $c['button'][1] ) . '">' . esc_html( (string) $c['button'][0] ) . '</a></span>';
		}
		$out .= '</li>';
	}
	return $out . '</ul>';
}

/**
 * The Dashboard box's KPI cards from the stored counts (planweb-dashboard.php), never counted here. Formatting only.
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
			'value'  => $num( $today ),
			'button' => array( __( 'See today', 'planweb' ), $url( array( 'when' => 'next7' ) ) ),
		);
	}
	if ( $week > 0 ) {
		$cards[] = array(
			'label'  => __( 'Next 7 days', 'planweb' ),
			'value'  => $num( $week ),
			'button' => array( __( 'See the week', 'planweb' ), $url( array( 'when' => 'next7' ) ) ),
		);
	}
	if ( $overdue > 0 ) {
		$cards[] = array(
			'label'  => __( 'Overdue', 'planweb' ),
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
			'value' => __( 'On', 'planweb' ),
			'sub'   => __( 'Subscribers can read it', 'planweb' ),
		);
	}
	return $cards;
}

/** The card rules, one string. */
function planweb_dash_css(): string {
	return implode(
		"\n",
		array(
			'#planweb_next' . ',.planweb-dash-cards' . '{--planweb-line:color-mix(in srgb,currentColor 16%,transparent);--planweb-card:color-mix(in srgb,currentColor 5%,transparent);--planweb-mute:color-mix(in srgb,currentColor 68%,transparent);--planweb-err:color-mix(in srgb,#d63638 60%,currentColor)}',
			'.planweb-dash-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,11em),1fr));gap:10px;margin:0 0 14px;padding:0;list-style:none}',
			'.planweb-dash-card{min-width:0;margin:0;padding:12px 12px 10px;border:1px solid var(--planweb-line);border-radius:12px;background:var(--planweb-card);display:flex;flex-direction:column;gap:4px}',
			'.planweb-dash-label{color:var(--planweb-mute);font-size:12px;font-weight:500;letter-spacing:.02em;overflow-wrap:anywhere}',
			'.planweb-dash-value{color:currentColor;font-size:clamp(18px,5.5vw,26px);font-weight:700;line-height:1.1;letter-spacing:-.02em;font-variant-numeric:tabular-nums;white-space:nowrap;overflow-wrap:normal;max-width:100%}',
			'.planweb-dash-card--error .planweb-dash-value{color:var(--planweb-err);font-size:18px}',
			'.planweb-dash-sub{color:var(--planweb-mute);font-size:12px}',
			'.planweb-dash-tone{font-size:12px;font-weight:600}',
			'.planweb-dash-tone .dashicons{font-size:14px;width:14px;height:14px;vertical-align:text-bottom}',
			'.planweb-dash-tone--warn{color:currentColor}',
			'.planweb-dash-tone--error{color:var(--planweb-err)}',
			'.planweb-dash-actions{margin:14px 0 0}',
			'.planweb-dash-empty{margin:0;color:var(--planweb-mute)}',
			'.planweb-dash-btn{margin-top:6px}',
			'.planweb-dash-btn .button{white-space:normal;text-align:center;max-width:100%}',
			'#planweb_next .planweb-tile{background:var(--planweb-card);border-color:var(--planweb-line)}',
			'#planweb_next .planweb-tile-mon{background:color-mix(in srgb,currentColor 14%,transparent);color:inherit}',
			'#planweb_next .planweb-tile-row--today .planweb-tile{border-color:currentColor;box-shadow:none}',
			'#planweb_next .planweb-tile-text,#planweb_next .planweb-tile-meta{min-width:0;overflow-wrap:anywhere}',
			'#planweb_next .planweb-tile-day{color:inherit}',
			'#planweb_next .planweb-tile-meta{color:var(--planweb-mute)}',
			'#planweb_next .planweb-status{background:transparent;color:inherit;border-color:var(--planweb-line)}',
			'.planweb-dash-box{margin:0 0 6px;font-size:13px;font-weight:600;color:currentColor;overflow-wrap:anywhere}',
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
		wp_register_style( 'planweb-dash-cards', false, array(), PLANWEB_VERSION ); // No file: the rules above only.
		wp_enqueue_style( 'planweb-dash-cards' );
		wp_add_inline_style( 'planweb-dash-cards', planweb_dash_css() );
	}
);
