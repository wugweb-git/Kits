<?php
/**
 * The WordPress Dashboard widget "SourceWeb" (id sourceweb_dashboard): status, workers with and without AI, efficacy,
 * recent failures and a 7-day chart. Part of the plugin, so a new site has it; it needs no other plugin (its own small
 * card and bar drawing below, plain HTML and inline SVG, no script, no outside request).
 *
 * It reads only what the plugin already stores (the workers' run reports, the retry back-off, the Dashboard's daily
 * log). The figures are worked out by dashboard-widget-model.php and kept in a transient for ten minutes, so opening
 * the Dashboard costs one option read; the hourly Dashboard count refreshes it as well.
 *
 * Extension points: the filter `sourceweb_dashboard_widget_cards` (add stat cards: label, value, optional sub, href,
 * tone) and the action `sourceweb_dashboard_widget_after` (print escaped HTML under the chart; receives the data).
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SOURCEWEB_DASH_WIDGET_ID    = 'sourceweb_dashboard';
const SOURCEWEB_DASH_WIDGET_CACHE = 'sourceweb_dash_widget';

/** The capability that opens the SourceWeb Dashboard screen (the menu's own). */
function sourceweb_dash_widget_cap(): string {
	return defined( 'SOURCEWEB_REVIEW_CAP' ) ? SOURCEWEB_REVIEW_CAP : 'manage_options';
}

/**
 * The widget's data: from the transient, or built from stored options and kept for ten minutes.
 *
 * @param bool $fresh Build again whatever is kept.
 * @return array See sourceweb_dash_widget_build().
 */
function sourceweb_dash_widget_data( bool $fresh = false ): array {
	if ( ! $fresh ) {
		$kept = get_transient( SOURCEWEB_DASH_WIDGET_CACHE );
		if ( is_array( $kept ) && isset( $kept['status'], $kept['efficacy'] ) ) {
			return $kept;
		}
	}
	$now      = time();
	$runs     = function_exists( 'sourceweb_workers_runs' ) ? sourceweb_workers_runs() : array();
	$health   = function_exists( 'sourceweb_workers_health' ) ? sourceweb_workers_health( $now ) : array( 'by_file' => array() );
	$stalled  = 0;
	$running  = 0;
	$backoff  = 0;
	$reported = 0;
	$output   = 0;
	$capacity = 0;
	$named    = array();
	foreach ( $runs as $file => $list ) {
		$def = SOURCEWEB_WORKERS[ $file ] ?? array();
		$def = function_exists( 'sourceweb_worker_def' ) && $def ? sourceweb_worker_def( $file, $def ) : $def;
		$list = is_array( $list ) ? $list : array();
		$named[ (string) ( $def['name'] ?? $file ) ] = $list;
		if ( ! $list ) {
			continue;
		}
		++$reported;
		krsort( $list, SORT_NUMERIC );
		$last  = reset( $list );
		$kinds = (array) ( $health['by_file'][ $file ] ?? array() );
		if ( array_intersect( $kinds, array( 'late', 'stuck' ) ) ) {
			++$stalled;
		} elseif ( 'running' === ( $last['result'] ?? '' ) ) {
			++$running;
		}
		if ( ! empty( $def['crons'] ) ) {
			if ( function_exists( 'sourceweb_worker_is_in_backoff' ) && sourceweb_worker_is_in_backoff( $file, $now ) ) {
				++$backoff;
			}
			$e         = sourceweb_dash_worker_efficacy( (array) $def['crons'], $list, $now );
			$output   += $e['output'];
			$capacity += $e['capacity'];
		}
	}
	$data = sourceweb_dash_widget_build(
		array(
			'now'            => $now,
			'today'          => wp_date( 'Y-m-d', $now ),
			'status'         => compact( 'stalled', 'running', 'backoff' ) + array( 'reporting' => $reported ),
			'workers'        => array_values( function_exists( 'sourceweb_workers_union' ) ? sourceweb_workers_union() : array() ),
			'output'         => $output,
			'capacity'       => $capacity,
			'runs_by_worker' => $named,
			'log'            => (array) get_option( defined( 'SOURCEWEB_DASH_LOG' ) ? SOURCEWEB_DASH_LOG : 'sourceweb_dashboard_log', array() ),
			'reported'       => $reported > 0,
		)
	);
	set_transient( SOURCEWEB_DASH_WIDGET_CACHE, $data, 10 * MINUTE_IN_SECONDS );
	return $data;
}

// The hourly Dashboard count (sourceweb-dashboard.php) keeps it fresh in the background.
add_action(
	SOURCEWEB_DASH_JOB,
	static function () {
		sourceweb_dash_widget_data( true );
	},
	20
);

/**
 * Stat cards (its own code, so no other plugin is needed).
 *
 * @param array[] $cards Each: label, value (already formatted), optional sub, button [label, url] (a button, never a link on the number), tone (warn or error).
 * @return string HTML.
 */
function sourceweb_dash_cards( array $cards ): string {
	$out = '<ul class="sourceweb-dash-cards">';
	foreach ( $cards as $c ) {
		$val = esc_html( (string) ( $c['value'] ?? '' ) ); // a number is text, never a link.
		$out .= '<li class="sourceweb-dash-card"><span class="sourceweb-dash-label">' . sourceweb_icon( (string) ( $c['icon'] ?? 'activity' ) ) . '<span>' . esc_html( (string) ( $c['label'] ?? '' ) ) . '</span></span><span class="sourceweb-dash-value">' . $val . '</span>';
		if ( ! empty( $c['sub'] ) ) {
			$out .= '<span class="sourceweb-dash-sub">' . esc_html( (string) $c['sub'] ) . '</span>';
		}
		if ( in_array( $c['tone'] ?? '', array( 'warn', 'error' ), true ) ) {
			// Said in words and an icon as well as colour.
			$out .= '<span class="sourceweb-dash-tone">' . sourceweb_pill( 'error' === $c['tone'] ? 'error' : 'warning', 'error' === $c['tone'] ? __( 'Not working', 'sourceweb' ) : __( 'Needs attention', 'sourceweb' ) ) . '</span>';
		}
		if ( ! empty( $c['button'] ) && is_array( $c['button'] ) && ! empty( $c['button'][1] ) ) {
			$out .= '<span class="sourceweb-dash-btn">' . sourceweb_btn( (string) $c['button'][0], 'arrow-right', array( 'href' => (string) $c['button'][1], 'size' => 'sm' ) ) . '</span>';
		}
		$out .= '</li>';
	}
	return $out . '</ul>';
}

/**
 * A small bar chart (inline SVG): bars at most 24px wide with a 2px gap, rounded data end, one baseline, only the peak
 * labelled. A null value is a gap (no bar, "no count" in its tooltip). With three bars or fewer each bar is named under it.
 *
 * @param array<string, int|null> $values  Label => number, oldest first.
 * @param string                  $label   What the bars are.
 * @param bool                    $table   Add the exact figures as a table.
 * @param string                  $unit    Column title for the table.
 * @return string HTML.
 */
function sourceweb_dash_bars( array $values, string $label, bool $table = false, string $unit = '' ): string {
	if ( ! $values ) {
		return '';
	}
	$n     = count( $values );
	$known = array_filter( $values, static fn( $v ) => null !== $v );
	$max   = max( 1, $known ? max( array_map( 'floatval', $known ) ) : 1 );
	$named = $n <= 3;
	$w     = 280;
	$h     = 72;
	$top   = 14;
	$gap   = 2;
	$slot  = ( $w - $gap * ( $n - 1 ) ) / $n;
	$bw    = min( 24, max( 2, $slot ) );
	$sum   = $label . ': ' . implode( ', ', array_map( static fn( $k, $v ) => $k . ' ' . ( null === $v ? 'no count' : number_format_i18n( (float) $v ) ), array_keys( $values ), $values ) ) . '.';
	$bars  = '';
	$names = '';
	$peak  = '';
	$i     = 0;
	foreach ( $values as $k => $v ) {
		$x   = round( $i * ( $slot + $gap ) + ( $slot - $bw ) / 2, 1 );
		$tip = '<title>' . esc_html( $k . ': ' . ( null === $v ? 'no count recorded' : number_format_i18n( (float) $v ) ) ) . '</title>';
		$bh  = ( null !== $v && $v > 0 ) ? max( 1, round( ( $v / $max ) * ( $h - $top ), 1 ) ) : 0;
		if ( $bh > 0 ) {
			$y     = $h - $bh;
			$r     = min( 4, $bw / 2, $bh );
			$d     = sprintf( 'M%1$s %2$sV%3$sQ%1$s %4$s %5$s %4$sH%6$sQ%7$s %4$s %7$s %3$sV%2$sZ', $x, $h, $y + $r, $y, $x + $r, $x + $bw - $r, $x + $bw );
			$bars .= '<path class="sourceweb-mark-bar" d="' . esc_attr( $d ) . '">' . $tip . '</path>';
			if ( '' === $peak && $v >= $max ) {
				$peak = '<text class="sourceweb-axis-label" x="' . round( $x + $bw / 2, 1 ) . '" y="' . max( 10, $y - 3 ) . '" text-anchor="middle">' . esc_html( number_format_i18n( (float) $v ) ) . '</text>';
			}
		} elseif ( null === $v ) {
			$bars .= '<rect class="sourceweb-dash-gap" x="' . $x . '" y="' . ( $h - 2 ) . '" width="' . $bw . '" height="2">' . $tip . '</rect>'; // a gap is a thin hollow mark, never a zero bar
		}
		if ( $named ) {
			$names .= '<text class="sourceweb-axis-label" x="' . round( $x + $bw / 2, 1 ) . '" y="' . ( $h + 12 ) . '" text-anchor="middle">' . esc_html( (string) $k ) . '</text>';
		}
		++$i;
	}
	$vh   = $h + 1 + ( $named ? 14 : 0 );
	$base = '<line class="sourceweb-axis-line" x1="0" y1="' . $h . '" x2="' . $w . '" y2="' . $h . '"></line>';
	$out  = '<figure class="sourceweb-dash-chart"><svg viewBox="0 0 ' . $w . ' ' . $vh . '" role="img" aria-label="' . esc_attr( $sum ) . '">' . $bars . $base . $peak . $names . '</svg><figcaption class="description">' . esc_html( $label ) . '</figcaption></figure>';
	if ( $table ) {
		$rows = '';
		foreach ( array_reverse( $values, true ) as $k => $v ) {
			$rows .= '<tr><td>' . esc_html( (string) $k ) . '</td><td>' . esc_html( null === $v ? '–' : number_format_i18n( (float) $v ) ) . '</td></tr>';
		}
		$out .= '<details class="sourceweb-more"><summary>' . esc_html__( 'Figures', 'sourceweb' ) . '</summary><table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Day', 'sourceweb' ) . '</th><th scope="col">' . esc_html( '' !== $unit ? $unit : $label ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table><p class="sourceweb-meta">' . esc_html__( '– means no count was recorded that day.', 'sourceweb' ) . '</p></details>';
	}
	return $out;
}

/**
 * Whether the widget has anything worth showing: a worker, a report, a failure, or a day with fetched items.
 *
 * @param array $d Data from sourceweb_dash_widget_data().
 * @return bool
 */
function sourceweb_dash_widget_has_data( array $d ): bool {
	$week = array_filter( (array) ( $d['week'] ?? array() ), static fn( $v ) => null !== $v && $v > 0 );
	return ( (int) ( $d['workers']['total'] ?? 0 ) > 0 ) || ! empty( $d['reported'] ) || ( (int) ( $d['failures']['count'] ?? 0 ) > 0 ) || ! empty( $week );
}

/**
 * The widget's inside. Only figures with value: with nothing set up it is one short line and one button; each card or
 * chart appears only when it has something to say (a failure stays visible whenever there is one).
 *
 * @param array $d Data from sourceweb_dash_widget_data().
 * @return string HTML.
 */
function sourceweb_dash_widget_html( array $d ): string {
	$workers_url = admin_url( 'admin.php?page=sourceweb-sourcing&tab=workers' );
	$menu_url    = admin_url( 'admin.php?page=' . ( defined( 'SOURCEWEB_SRC_MENU' ) ? SOURCEWEB_SRC_MENU : 'sourceweb' ) );
	$can_src     = current_user_can( defined( 'SOURCEWEB_SRC_CAP' ) ? SOURCEWEB_SRC_CAP : 'manage_options' );
	$extra       = apply_filters( 'sourceweb_dashboard_widget_cards', array(), $d );
	$extra       = array_values(
		array_filter(
			is_array( $extra ) ? $extra : array(),
			static fn( $c ) => is_array( $c ) && isset( $c['label'], $c['value'] )
		)
	);

	if ( ! sourceweb_dash_widget_has_data( $d ) && ! $extra ) {
		$out = '<p class="sourceweb-dash-empty">' . esc_html__( 'No workers are set up yet.', 'sourceweb' ) . '</p>';
		if ( current_user_can( sourceweb_dash_widget_cap() ) ) {
			$out .= '<p class="sourceweb-dash-actions">' . sourceweb_btn( __( 'Set up workers', 'sourceweb' ), 'bot', array( 'href' => $can_src ? $workers_url : $menu_url ) ) . '</p>';
		}
		return $out;
	}

	$states = array(
		'running' => array( __( 'Running', 'sourceweb' ), '' ),
		'paused'  => array( __( 'Paused', 'sourceweb' ), 'warn' ),
		'stopped' => array( __( 'Stopped', 'sourceweb' ), 'error' ),
	);
	$st     = $states[ $d['status']['state'] ] ?? $states['stopped'];
	$wk     = $d['workers'];
	$cards  = array();
	if ( ! empty( $d['reported'] ) ) {
		$cards[] = array(
			'label' => __( 'Status', 'sourceweb' ),
			'icon'  => 'activity',
			'value' => $st[0],
			'sub'   => $d['status']['note'],
			'tone'  => $st[1],
		);
	}
	if ( $wk['total'] > 0 ) {
		$cards[] = array(
			'label'  => __( 'Workers', 'sourceweb' ),
			'icon'   => 'bot',
			'value'  => number_format_i18n( $wk['total'] ),
			/* translators: 1: workers that use AI, 2: workers that do not. */
			'sub'    => sprintf( __( '%1$s use AI, %2$s do not', 'sourceweb' ), number_format_i18n( $wk['ai'] ), number_format_i18n( $wk['other'] ) ),
			'button' => $can_src ? array( __( 'Open workers', 'sourceweb' ), $workers_url ) : null,
		);
	}
	$out = $cards || $extra ? sourceweb_dash_cards( array_merge( $cards, $extra ) ) : '';

	// Efficacy: only once a scheduled worker has something to measure.
	$e = $d['efficacy'];
	if ( null !== $e['pct'] ) {
		$out .= '<h3 class="sourceweb-dash-h">' . sourceweb_icon( 'gauge' ) . ' ' . esc_html__( 'Efficacy', 'sourceweb' ) . '</h3>';
		$out .= sourceweb_dash_bars(
			array(
				__( 'Scheduled', 'sourceweb' ) => $e['capacity'],
				__( 'Completed', 'sourceweb' ) => $e['output'],
			),
			__( 'Runs completed against runs scheduled, last 7 days', 'sourceweb' )
		);
		/* translators: 1: runs completed, 2: runs scheduled, 3: percent. */
		$out .= '<p>' . esc_html( sprintf( __( '%1$s of %2$s scheduled runs finished successfully (%3$s%%). Runs started by hand are not counted.', 'sourceweb' ), number_format_i18n( $e['output'] ), number_format_i18n( $e['capacity'] ), number_format_i18n( $e['pct'] ) ) ) . '</p>';
	}

	// Failed jobs: shown whenever there is one.
	$f = $d['failures'];
	if ( $f['count'] > 0 ) {
		/* translators: 1: number of failed runs, 2: worker name, 3: date and time. */
		$msg  = sprintf( _n( '%1$s job failed in the last 7 days. The latest was %2$s, on %3$s.', '%1$s jobs failed in the last 7 days. The latest was %2$s, on %3$s.', $f['count'], 'sourceweb' ), number_format_i18n( $f['count'] ), $f['worker'], wp_date( 'j M, g:i a', $f['latest'] ) );
		$out .= '<p class="sourceweb-dash-fail">' . sourceweb_icon( 'error' ) . ' ' . esc_html( $msg ) . '</p>';
	}

	// Seven days of work: only when some day fetched something.
	$week = array_filter( (array) $d['week'], static fn( $v ) => null !== $v && $v > 0 );
	if ( $week ) {
		$out .= '<h3 class="sourceweb-dash-h">' . sourceweb_icon( 'bar-chart' ) . ' ' . esc_html__( 'Work done', 'sourceweb' ) . '</h3>';
		$out .= sourceweb_dash_bars( $d['week'], __( 'Items fetched per day, last 7 days', 'sourceweb' ), true, __( 'Items fetched', 'sourceweb' ) );
	}

	ob_start();
	do_action( 'sourceweb_dashboard_widget_after', $d );
	$out .= (string) ob_get_clean();

	if ( current_user_can( sourceweb_dash_widget_cap() ) ) {
		$out .= '<p class="sourceweb-dash-actions">' . sourceweb_btn( __( 'Open SourceWeb', 'sourceweb' ), 'arrow-right', array( 'href' => $menu_url ) ) . '</p>';
	}
	return $out;
}

add_action(
	'wp_dashboard_setup',
	static function () {
		if ( ! current_user_can( sourceweb_dash_widget_cap() ) ) {
			return; // the SourceWeb menu's own capability
		}
		wp_add_dashboard_widget(
			SOURCEWEB_DASH_WIDGET_ID,
			__( 'SourceWeb', 'sourceweb' ),
			static function () {
				echo sourceweb_dash_widget_html( sourceweb_dash_widget_data() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped piece by piece inside.
			}
		);
	}
);

// The styles, once, on the Dashboard only: the plugin's own admin layer scoped to this box (assets/dashboard.css), then the box's own rules, tokens only.
add_action(
	'admin_enqueue_scripts',
	static function ( $hook ) {
		if ( 'index.php' !== $hook || ! current_user_can( sourceweb_dash_widget_cap() ) ) {
			return;
		}
		$v = defined( 'SOURCEWEB_VERSION' ) ? SOURCEWEB_VERSION . '-ui3' : false;
		wp_enqueue_style( 'sourceweb-dashboard-box', plugins_url( 'assets/dashboard.css', SOURCEWEB_FILE ), array(), $v );
		wp_add_inline_style( 'sourceweb-dashboard-box', sourceweb_dash_css() );
	}
);

/**
 * The rules of the cards and the chart in the Dashboard box. Every size, space and colour is a token of assets/dashboard.css.
 *
 * @return string CSS.
 */
function sourceweb_dash_css(): string {
	$box = '#' . SOURCEWEB_DASH_WIDGET_ID;
	return implode(
		"\n",
		array(
			$box . '{border:var(--sourceweb-bw) solid var(--sourceweb-border);border-radius:var(--sourceweb-radius-card);box-shadow:none;background:var(--sourceweb-surface);overflow:hidden}',
			$box . ' .postbox-header{border-bottom:var(--sourceweb-bw) solid var(--sourceweb-border-soft)}',
			$box . ' .postbox-header .hndle{font:var(--sourceweb-text-heading);color:var(--sourceweb-text);margin:0;padding:var(--sourceweb-gap) var(--sourceweb-gap-loose)}',
			$box . ' .inside{margin:0;padding:var(--sourceweb-gap-loose);font:var(--sourceweb-text-body);color:var(--sourceweb-text)}',
			$box . ' .sourceweb-dash-empty{margin:0;color:var(--sourceweb-text-muted)}',
			$box . ' .sourceweb-dash-actions{margin:var(--sourceweb-gap-loose) 0 0}',
			$box . ' .sourceweb-dash-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,11rem),1fr));gap:var(--sourceweb-gap);margin:0 0 var(--sourceweb-gap-loose);padding:0;list-style:none}',
			$box . ' .sourceweb-dash-card{display:flex;flex-direction:column;align-items:flex-start;gap:var(--sourceweb-gap-icon);min-width:0;margin:0;padding:var(--sourceweb-gap);border:var(--sourceweb-bw) solid var(--sourceweb-border);border-radius:var(--sourceweb-radius-card);background:var(--sourceweb-surface)}',
			$box . ' .sourceweb-dash-label{display:flex;align-items:center;gap:var(--sourceweb-gap-icon);font:var(--sourceweb-text-meta);color:var(--sourceweb-text-muted)}',
			$box . ' .sourceweb-dash-value{font:var(--sourceweb-text-display);font-variant-numeric:tabular-nums;white-space:nowrap;max-width:100%;overflow:hidden;text-overflow:ellipsis}',
			$box . ' .sourceweb-dash-sub{font:var(--sourceweb-text-meta);color:var(--sourceweb-text-muted)}',
			$box . ' .sourceweb-dash-btn{margin-top:var(--sourceweb-gap-icon)}',
			$box . ' .sourceweb-dash-fail{display:flex;gap:var(--sourceweb-gap-icon);align-items:flex-start;margin:0 0 var(--sourceweb-gap-loose);font:var(--sourceweb-text-label-strong);color:var(--sourceweb-error-text)}',
			$box . ' .sourceweb-dash-fail .sourceweb-ico{flex:none;color:var(--sourceweb-error-icon)}',
			$box . ' .sourceweb-dash-h{display:flex;align-items:center;gap:var(--sourceweb-gap-icon);margin:var(--sourceweb-gap-loose) 0 var(--sourceweb-gap-tight);font:var(--sourceweb-text-subheading)}',
			$box . ' .sourceweb-dash-chart{margin:0 0 var(--sourceweb-gap-loose)}',
			$box . ' .sourceweb-dash-chart svg{display:block;width:100%;height:auto;overflow:visible}',
			$box . ' .sourceweb-dash-chart .sourceweb-mark-bar{fill:var(--sourceweb-series-1)}',
			$box . ' .sourceweb-dash-chart .sourceweb-axis-label{font:var(--sourceweb-text-caption);fill:var(--sourceweb-text-muted)}',
			$box . ' .sourceweb-dash-chart .sourceweb-axis-line{stroke:var(--sourceweb-border);stroke-width:var(--sourceweb-bw)}',
			$box . ' .sourceweb-dash-chart .sourceweb-dash-gap{fill:var(--sourceweb-text-muted)}',
			$box . ' .sourceweb-dash-chart figcaption{margin-top:var(--sourceweb-gap-icon)}',
			$box . ' details.sourceweb-more>summary{cursor:pointer;font:var(--sourceweb-text-label);margin:0 0 var(--sourceweb-gap-tight)}',
		)
	);
}
