<?php
/**
 * PlanWeb's menu and the Calendar: the month grid from Dates, the add and edit form, and the import check, reached
 * with m, edit, done or error (the plain page is the Dashboard; Entries, Skills and Settings are tabs of it, screens.php). Server-rendered with core markup.
 * The old address admin.php?page=planweb-dates opens the Calendar on its month.
 *
 * @package planweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const PLANWEB_MENU = 'planweb';

add_action(
	'admin_menu',
	function () {
		if ( ! planweb_on() ) {
			return;
		}
		// Plugins → PlanWeb, opening the Calendar (owner, 11 Nov 2026: "all plugins" under Plugins). Its one screen keeps
		// its address and screen id (toplevel_page_planweb).
		// The Wugweb block (owner, 12 Nov 2026): DirectoryWeb, SourceWeb, RankWeb, InsightWeb, MailWeb, PlanWeb at 58.1-58.7,
		// after one separator (58.05), before WordPress's second separator (59).
		// The icon is the plugin's one-colour SVG as a data URI, which WordPress paints in the admin colour scheme.
		$icon = dirname( __DIR__ ) . '/assets/menu-icon.svg';
		$icon = is_readable( $icon ) ? 'data:image/svg+xml;base64,' . base64_encode( (string) file_get_contents( $icon ) ) : 'dashicons-calendar-alt'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the plugin's own small SVG file.
		add_menu_page( __( 'Calendar', 'planweb' ), __( 'PlanWeb', 'planweb' ), 'edit_planweb_entries', PLANWEB_MENU, 'planweb_screen', $icon, '58.7' );
		$GLOBALS['admin_page_hooks'][ PLANWEB_MENU ] = 'planweb'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the screens' hook prefix (planweb_page_…), whatever the title.
		if ( ! isset( $GLOBALS['menu']['58.05'] ) ) {
			$GLOBALS['menu']['58.05'] = array( '', 'read', 'separator-wugweb', '', 'wp-menu-separator', 'separator-wugweb' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- one separator above the block, as core adds its own.
		}
		add_submenu_page( PLANWEB_MENU, __( 'Calendar', 'planweb' ), __( 'Calendar', 'planweb' ), 'edit_planweb_entries', PLANWEB_MENU, 'planweb_screen' );
	}
);

add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( planweb_on() && 'index.php' === $hook ) {
			planweb_dashboard_style(); // the Dashboard box's styles (admin/dashboard/widget.php); PlanWeb's own screens load assets/admin.css (admin/tab-nav.php)
		}
	}
);

/**
 * A month (Y-m) from the request, or ''.
 *
 * @param mixed $raw Raw request value.
 */
function planweb_month_arg( $raw ): string {
	$m = is_string( $raw ) ? sanitize_text_field( wp_unslash( $raw ) ) : '';
	return preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $m ) ? $m : '';
}

/**
 * The Calendar's address.
 *
 * @param array $args Query arguments (m, edit, type, status, done).
 */
function planweb_url( array $args = array() ): string {
	return add_query_arg( $args, admin_url( 'admin.php?page=' . PLANWEB_MENU ) );
}

/**
 * A date in the site's one format, j M Y.
 *
 * @param string $ymd Y-m-d.
 */
function planweb_date_label( string $ymd ): string {
	return wp_date( 'j M Y', strtotime( $ymd . ' 12:00:00' ) );
}

/**
 * "today", "tomorrow", "in 12 days" or "3 days ago".
 *
 * @param string $ymd Y-m-d.
 */
function planweb_when( string $ymd ): string {
	$days = (int) round( ( strtotime( $ymd . ' 12:00:00' ) - strtotime( wp_date( 'Y-m-d' ) . ' 12:00:00' ) ) / DAY_IN_SECONDS );
	if ( 0 === $days ) {
		return __( 'today', 'planweb' );
	}
	if ( 1 === $days ) {
		return __( 'tomorrow', 'planweb' );
	}
	/* translators: %d: number of days. */
	return $days > 0 ? sprintf( _n( 'in %d day', 'in %d days', $days, 'planweb' ), $days ) : sprintf( _n( '%d day ago', '%d days ago', abs( $days ), 'planweb' ), abs( $days ) );
}

/**
 * The Type as a pill: an icon and the word, so colour is never the only signal.
 *
 * @param string $type Type slug.
 */
function planweb_type_badge( string $type ): string {
	$type = isset( PLANWEB_TYPES[ $type ] ) ? $type : 'reminder';
	return planweb_type_pill( $type, PLANWEB_TYPES[ $type ] );
}

/**
 * The Status as a status pill (icon, word and tone).
 *
 * @param string $status Status slug.
 */
function planweb_status_badge( string $status ): string {
	return planweb_status_pill( $status, PLANWEB_STATUSES[ $status ] ?? $status );
}

/** PlanWeb: the Dashboard, Entries, Skills or Settings (screens.php), or the Calendar for a month, an edit form or a notice. */
function planweb_screen() {
	if ( ! current_user_can( 'edit_planweb_entries' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'planweb' ), 403 );
	}
	$screen = planweb_ui_wanted();
	if ( '' !== $screen ) {
		if ( ! current_user_can( planweb_ui_cap( $screen ) ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'planweb' ), 403 );
		}
		planweb_page_screen( $screen ); // Core markup (screens.php).
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- filters and messages only; every change is a nonce-checked admin-post.
	$month = planweb_month_arg( $_GET['m'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- planweb_month_arg() sanitizes.
	$month = '' !== $month ? $month : wp_date( 'Y-m' );
	$edit  = isset( $_GET['edit'] ) && 'publish' === get_post_status( absint( $_GET['edit'] ) ) ? planweb_entry( absint( $_GET['edit'] ) ) : null; // Not from the Trash.
	$done  = isset( $_GET['done'] ) ? sanitize_key( $_GET['done'] ) : '';
	$week  = isset( $_GET['w'] ) && planweb_is_date( sanitize_text_field( wp_unslash( $_GET['w'] ) ) ) ? planweb_week_start( sanitize_text_field( wp_unslash( $_GET['w'] ) ) ) : '';
	$f     = planweb_calendar_filters_arg( $_GET ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each value is checked against its list.
	$line  = isset( $_GET['view'] ) && 'timeline' === sanitize_key( wp_unslash( $_GET['view'] ) );
	$error = isset( $_GET['error'] ) ? sanitize_text_field( wp_unslash( $_GET['error'] ) ) : '';
	// phpcs:enable

	planweb_page_open( 'calendar', __( 'Calendar', 'planweb' ) );
	echo '<p class="planweb-actions">' . planweb_btn( __( 'Add entry', 'planweb' ), 'add', array( 'href' => planweb_url( array( 'm' => $month ) ) . '#planweb-form', 'variant' => 'primary' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	$messages = array(
		'saved'  => __( 'Entry saved.', 'planweb' ),
		'import' => __( 'Import run.', 'planweb' ),
		'jobs'   => __( 'Scheduled jobs saved.', 'planweb' ),
	);
	if ( isset( $messages[ $done ] ) ) {
		wp_admin_notice( esc_html( $messages[ $done ] ), array( 'type' => 'success' ) ); // becomes a toast
	}
	if ( '' !== $error ) {
		wp_admin_notice( esc_html( $error ), array( 'type' => 'error' ) );
	}
	echo '<p class="planweb-help">' . esc_html__( 'Nothing on this calendar is posted to any social network: it is the team\'s plan. Approved and Sent are set by an administrator.', 'planweb' ) . '</p>';

	planweb_calendar_filter_form( $month, $week, $f, $line );
	if ( $line ) {
		planweb_timeline_view( $f );
	} elseif ( '' !== $week ) {
		planweb_week_view( $week, $f );
	} else {
		planweb_month_grid( $month, $f );
	}

	echo '<p class="planweb-actions">' . planweb_btn( __( 'All entries', 'planweb' ), 'list', array( 'href' => planweb_ui_url( 'entries' ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.

	if ( '' !== $error ) {
		$draft = get_transient( 'planweb_draft_' . get_current_user_id() );
		delete_transient( 'planweb_draft_' . get_current_user_id() );
		if ( is_array( $draft ) && (int) ( $draft['id'] ?? 0 ) === (int) ( $edit['id'] ?? 0 ) ) {
			$edit = array_merge( $edit ? $edit : array(), $draft );
		}
	}
	planweb_form( $edit, $month );
	if ( current_user_can( 'manage_options' ) ) {
		planweb_import_panel();
		planweb_jobs_panel();
	}
	planweb_page_close();
}

/**
 * The month grid (as Dates had it): Monday first, today marked, each item with its Type and Status.
 *
 * @param string $month Y-m.
 */
function planweb_month_grid( string $month, array $f = array() ) {
	$first = strtotime( $month . '-01 12:00:00' );
	$prev  = wp_date( 'Y-m', strtotime( '-1 month', $first ) );
	$next  = wp_date( 'Y-m', strtotime( '+1 month', $first ) );
	$days  = (int) wp_date( 't', $first );
	$lead  = (int) wp_date( 'N', $first ) - 1;
	$today = wp_date( 'Y-m-d' );
	$by    = array();
	foreach ( planweb_calendar_filter( planweb_entries( $month . '-01', sprintf( '%s-%02d', $month, $days ) ), $f ) as $e ) {
		$by[ $e['date'] ][] = $e;
	}
	$keep = array_filter( $f );
	$pm   = wp_date( 'F', strtotime( $prev . '-01 12:00:00' ) );
	$nm   = wp_date( 'F', strtotime( $next . '-01 12:00:00' ) );
	echo '<p class="planweb-nav">' . planweb_btn( $pm, 'chevron-left', array( 'href' => planweb_url( array( 'm' => $prev ) + $keep ), 'size' => 'sm', 'aria_label' => sprintf( /* translators: %s: month name. */ __( 'Previous month, %s', 'planweb' ), $pm ) ) ) . '<span>' . esc_html( wp_date( 'F Y', $first ) ) . '</span>' . planweb_btn( $nm, 'chevron-right', array( 'href' => planweb_url( array( 'm' => $next ) + $keep ), 'size' => 'sm', 'aria_label' => sprintf( /* translators: %s: month name. */ __( 'Next month, %s', 'planweb' ), $nm ) ) ) . planweb_btn( __( 'Today', 'planweb' ), 'calendar', array( 'href' => planweb_url( array( 'm' => wp_date( 'Y-m' ) ) + $keep ), 'size' => 'sm' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<table class="widefat fixed planweb-month"><caption class="screen-reader-text">' . esc_html( wp_date( 'F Y', $first ) ) . '</caption><thead><tr>';
	foreach ( array( __( 'Mon', 'planweb' ), __( 'Tue', 'planweb' ), __( 'Wed', 'planweb' ), __( 'Thu', 'planweb' ), __( 'Fri', 'planweb' ), __( 'Sat', 'planweb' ), __( 'Sun', 'planweb' ) ) as $h ) {
		echo '<th scope="col">' . esc_html( $h ) . '</th>';
	}
	echo '</tr></thead><tbody><tr>';
	for ( $i = 0; $i < $lead; $i++ ) {
		echo '<td class="planweb-blank"></td>';
	}
	for ( $day = 1; $day <= $days; $day++ ) {
		$ymd = sprintf( '%s-%02d', $month, $day );
		if ( 0 === ( $lead + $day - 1 ) % 7 && $day > 1 ) {
			echo '</tr><tr>';
		}
		$class = $ymd === $today ? 'planweb-today' : ( $ymd < $today ? 'planweb-past' : '' );
		echo '<td class="' . esc_attr( $class ) . '"' . ( $ymd === $today ? ' aria-current="date"' : '' ) . '><strong class="planweb-daynum">' . (int) $day . ( $ymd === $today ? ' <span class="screen-reader-text">' . esc_html__( '(today)', 'planweb' ) . '</span>' : '' ) . '</strong>';
		foreach ( $by[ $ymd ] ?? array() as $e ) {
			$href = planweb_url(
				array(
					'm'    => $month,
					'edit' => $e['id'],
				)
			) . '#planweb-form';
			$item = planweb_type_badge( $e['type'] ) . ' <a href="' . esc_url( $href ) . '">' . esc_html( ( '' !== $e['time'] ? $e['time'] . ' ' : '' ) . $e['title'] ) . '</a> ' . planweb_status_badge( $e['status'] );
			echo '<p class="planweb-item">' . $item . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the badges escape their parts.
		}
		echo '</td>';
	}
	for ( $i = ( 7 - ( $lead + $days ) % 7 ) % 7; $i > 0; $i-- ) {
		echo '<td class="planweb-blank"></td>';
	}
	echo '</tr></tbody></table>';
}

/**
 * The Calendar's filters from the address: each must be a known slug, anything else is ignored.
 *
 * @param array $get The query string.
 * @return array{type: string, status: string, owner: string, channel: string, from: string, to: string}
 */
function planweb_calendar_filters_arg( array $get ): array {
	$pick = static function ( string $key, array $allowed ) use ( $get ): string {
		$v = isset( $get[ $key ] ) && is_string( $get[ $key ] ) ? sanitize_key( wp_unslash( $get[ $key ] ) ) : '';
		return isset( $allowed[ $v ] ) ? $v : '';
	};
	$date = static function ( string $key ) use ( $get ): string {
		$v = isset( $get[ $key ] ) && is_string( $get[ $key ] ) ? sanitize_text_field( wp_unslash( $get[ $key ] ) ) : '';
		return planweb_is_date( $v ) ? $v : '';
	};
	$from = $date( 'from' );
	$to   = $date( 'to' );
	if ( '' !== $from && '' !== $to && $to < $from ) {
		list( $from, $to ) = array( $to, $from );
	}
	return array(
		'type'    => $pick( 'type', PLANWEB_TYPES ),
		'status'  => $pick( 'status', PLANWEB_STATUSES ),
		'owner'   => $pick( 'owner', PLANWEB_OWNERS ),
		'channel' => $pick( 'channel', PLANWEB_CHANNELS ),
		'from'    => $from,
		'to'      => $to,
	);
}

/**
 * The filter bar above the Calendar (a GET form, so it changes nothing) and the Month / Week switch.
 *
 * @param string $month Y-m.
 * @param string $week  Monday of the shown week, or '' for the month.
 * @param array  $f     Current filters.
 * @param bool   $line  Whether the Timeline is shown.
 */
function planweb_calendar_filter_form( string $month, string $week, array $f, bool $line = false ) {
	$any = array(
		'type'    => __( 'Any type', 'planweb' ),
		'status'  => __( 'Any status', 'planweb' ),
		'owner'   => __( 'Any owner', 'planweb' ),
		'channel' => __( 'Any channel', 'planweb' ),
	);
	$lists = array(
		'type'    => PLANWEB_TYPES,
		'status'  => PLANWEB_STATUSES,
		'owner'   => PLANWEB_OWNERS,
		'channel' => PLANWEB_CHANNELS,
	);
	echo '<form method="get" class="planweb-filters planweb-toolbar"><input type="hidden" name="page" value="' . esc_attr( PLANWEB_MENU ) . '">';
	echo '<input type="hidden" name="m" value="' . esc_attr( $month ) . '">';
	if ( '' !== $week && ! $line ) {
		echo '<input type="hidden" name="w" value="' . esc_attr( $week ) . '">';
	}
	if ( $line ) {
		echo '<input type="hidden" name="view" value="timeline">';
	}
	foreach ( $lists as $key => $values ) {
		echo '<label class="screen-reader-text" for="planweb-' . esc_attr( $key ) . '">' . esc_html( $any[ $key ] ) . '</label>' . planweb_select( $key, $values, $f[ $key ], $any[ $key ] ) . ' '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- planweb_select() escapes.
	}
	echo '<label for="planweb-from">' . esc_html__( 'From', 'planweb' ) . '</label> <input type="date" name="from" id="planweb-from" value="' . esc_attr( $f['from'] ) . '"> ';
	echo '<label for="planweb-to">' . esc_html__( 'To', 'planweb' ) . '</label> <input type="date" name="to" id="planweb-to" value="' . esc_attr( $f['to'] ) . '"> ';
	echo planweb_submit( __( 'Filter', 'planweb' ), 'filter', '', '' ) . ' '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	if ( array_filter( $f ) ) {
		/* translators: %d: number of filters in use. */
		echo planweb_pill( 'info', sprintf( _n( '%d filter active', '%d filters active', count( array_filter( $f ) ), 'planweb' ), count( array_filter( $f ) ) ), 'filter' ) . ' ' . planweb_btn( __( 'Clear filters', 'planweb' ), 'x', array( 'href' => planweb_url( array_filter( array( 'm' => $month, 'w' => $line ? '' : $week, 'view' => $line ? 'timeline' : '' ) ) ) ) ) . ' '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	$keep  = array_filter( $f );
	$views = array(
		'month'    => array( __( 'Month view', 'planweb' ), array( 'm' => $line ? $month : substr( '' !== $week ? $week : $month, 0, 7 ) ) ),
		'week'     => array( __( 'Week view', 'planweb' ), array( 'm' => $month, 'w' => planweb_week_start( $month === wp_date( 'Y-m' ) ? wp_date( 'Y-m-d' ) : $month . '-01' ) ) ),
		'timeline' => array( __( 'Timeline', 'planweb' ), array( 'm' => $month, 'view' => 'timeline' ) ),
	);
	$now = $line ? 'timeline' : ( '' !== $week ? 'week' : 'month' );
	$view_icons = array( 'month' => 'calendar', 'week' => 'list', 'timeline' => 'history' );
	echo '<span class="planweb-filters__views">';
	foreach ( $views as $key => $v ) {
		if ( $key !== $now ) {
			echo planweb_btn( $v[0], $view_icons[ $key ], array( 'href' => planweb_url( $v[1] + $keep ) ) ) . ' '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
	}
	echo '</span></form>';
}

/**
 * The Timeline: one lane for each Type, each entry a marker placed by its date along the range (the From and To
 * filters; without them eight weeks from this week's Monday). Every entry is also listed below, in date order, so the
 * picture is never the only way to read it. Nothing here changes an entry.
 *
 * @param array $f Filters (the range is its from and to).
 */
function planweb_timeline_view( array $f ) {
	$today = wp_date( 'Y-m-d' );
	$r     = planweb_timeline_range( $f['from'] ?? '', $f['to'] ?? '', $today );
	$rest  = array_filter( array_diff_key( $f, array( 'from' => 1, 'to' => 1 ) ) );
	$all   = planweb_calendar_filter( planweb_entries( $r['from'], $r['to'] ), $f );
	$lanes = planweb_timeline_lanes( $all, $r['from'], $r['to'] );
	$step  = $r['days'] * DAY_IN_SECONDS;
	$at    = strtotime( $r['from'] . ' 12:00:00 UTC' );
	$link  = static function ( int $from_ts, string $label, string $icon ) use ( $r, $rest ) {
		return planweb_btn( $label, $icon, array( 'href' => planweb_url( array( 'view' => 'timeline', 'from' => gmdate( 'Y-m-d', $from_ts ), 'to' => gmdate( 'Y-m-d', $from_ts + ( $r['days'] - 1 ) * DAY_IN_SECONDS ) ) + $rest ), 'size' => 'sm' ) );
	};
	echo '<p class="planweb-nav">' . $link( $at - $step, __( 'Earlier', 'planweb' ), 'chevron-left' ) . '<span>' . esc_html( planweb_date_label( $r['from'] ) . ' – ' . planweb_date_label( $r['to'] ) ) . '</span>' . $link( $at + $step, __( 'Later', 'planweb' ), 'chevron-right' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $link() escapes.
	if ( ! $lanes ) {
		echo planweb_state( 'empty', __( 'No entries in this range', 'planweb' ), __( 'Change the dates, or clear the filters.', 'planweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		return;
	}
	// Axis ticks: a mark each Monday in the range, so the weeks can be counted.
	$ticks = '';
	for ( $t = strtotime( planweb_week_start( $r['from'] ) . ' 12:00:00 UTC' ); $t <= strtotime( $r['to'] . ' 12:00:00 UTC' ); $t += 7 * DAY_IN_SECONDS ) {
		$day = (int) round( ( $t - $at ) / DAY_IN_SECONDS );
		if ( $day < 0 ) {
			continue;
		}
		$ticks .= '<span class="planweb-timeline-tick" style="--planweb-x:' . esc_attr( (string) round( ( $day / $r['days'] ) * 100, 2 ) ) . '">' . esc_html( wp_date( 'j M', $t ) ) . '</span>';
	}
	echo '<div class="planweb-timeline"><div class="planweb-timeline-row planweb-timeline-axis"><span class="planweb-timeline-label"></span><div class="planweb-timeline-track" aria-hidden="true">' . $ticks . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above with esc_attr / esc_html.
	foreach ( $lanes as $slug => $rows ) {
		echo '<div class="planweb-timeline-row"><span class="planweb-timeline-label">' . planweb_type_badge( $slug ) . '</span><div class="planweb-timeline-track">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the badge escapes its parts.
		foreach ( $rows as $e ) {
			$href  = planweb_url( array( 'm' => substr( $e['date'], 0, 7 ), 'edit' => $e['id'] ) ) . '#planweb-form';
			$title = planweb_date_label( $e['date'] ) . ': ' . $e['title'];
			echo '<a class="planweb-timeline-mark is-' . esc_attr( $e['status'] ) . '" style="--planweb-x:' . esc_attr( (string) $e['left_pct'] ) . '" href="' . esc_url( $href ) . '" title="' . esc_attr( $title ) . '"><span class="screen-reader-text">' . esc_html( $title ) . '</span></a>';
		}
		echo '</div></div>';
	}
	echo '</div>';
	echo '<table class="widefat striped planweb-timeline-list"><caption class="screen-reader-text">' . esc_html__( 'Entries in this range', 'planweb' ) . '</caption><tbody>';
	foreach ( $all as $e ) {
		$href = planweb_url( array( 'm' => substr( $e['date'], 0, 7 ), 'edit' => $e['id'] ) ) . '#planweb-form';
		echo '<tr><th scope="row">' . esc_html( planweb_date_label( $e['date'] ) . ( '' !== $e['time'] ? ' ' . $e['time'] : '' ) ) . '</th><td>' . planweb_type_badge( $e['type'] ) . ' <a href="' . esc_url( $href ) . '">' . esc_html( $e['title'] ) . '</a> ' . planweb_status_badge( $e['status'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the badges escape their parts.
	}
	echo '</tbody></table>';
}

/**
 * One week, Monday to Sunday, one row per day with its entries (the same entry line as the month grid).
 *
 * @param string $week Monday, Y-m-d.
 * @param array  $f    Filters.
 */
function planweb_week_view( string $week, array $f ) {
	$start = strtotime( $week . ' 12:00:00 UTC' );
	$end   = gmdate( 'Y-m-d', $start + 6 * DAY_IN_SECONDS );
	$prev  = gmdate( 'Y-m-d', $start - 7 * DAY_IN_SECONDS );
	$next  = gmdate( 'Y-m-d', $start + 7 * DAY_IN_SECONDS );
	$today = wp_date( 'Y-m-d' );
	$by    = array();
	foreach ( planweb_calendar_filter( planweb_entries( $week, $end ), $f ) as $e ) {
		$by[ $e['date'] ][] = $e;
	}
	$m = substr( $week, 0, 7 );
	echo '<p class="planweb-nav">' . planweb_btn( __( 'Previous week', 'planweb' ), 'chevron-left', array( 'href' => planweb_url( array( 'm' => $m, 'w' => $prev ) + array_filter( $f ) ), 'size' => 'sm' ) ) . '<span>' . esc_html( planweb_date_label( $week ) . ' – ' . planweb_date_label( $end ) ) . '</span>' . planweb_btn( __( 'Next week', 'planweb' ), 'chevron-right', array( 'href' => planweb_url( array( 'm' => $m, 'w' => $next ) + array_filter( $f ) ), 'size' => 'sm' ) ) . planweb_btn( __( 'This week', 'planweb' ), 'calendar', array( 'href' => planweb_url( array( 'm' => wp_date( 'Y-m' ), 'w' => planweb_week_start( $today ) ) + array_filter( $f ) ), 'size' => 'sm' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<table class="widefat striped planweb-week"><caption class="screen-reader-text">' . esc_html( planweb_date_label( $week ) . ' – ' . planweb_date_label( $end ) ) . '</caption><tbody>';
	for ( $i = 0; $i < 7; $i++ ) {
		$ymd = gmdate( 'Y-m-d', $start + $i * DAY_IN_SECONDS );
		echo '<tr' . ( $ymd === $today ? ' class="planweb-today" aria-current="date"' : '' ) . '><th scope="row">' . esc_html( wp_date( 'D j M', strtotime( $ymd . ' 12:00:00' ) ) ) . '</th><td>';
		foreach ( $by[ $ymd ] ?? array() as $e ) {
			$href = planweb_url( array( 'm' => $m, 'w' => $week, 'edit' => $e['id'] ) ) . '#planweb-form';
			echo '<p class="planweb-item">' . planweb_type_badge( $e['type'] ) . ' <a href="' . esc_url( $href ) . '">' . esc_html( ( '' !== $e['time'] ? $e['time'] . ' ' : '' ) . $e['title'] ) . '</a> ' . planweb_status_badge( $e['status'] ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the badges escape their parts.
		}
		echo '</td></tr>';
	}
	echo '</tbody></table>';
}

/**
 * A select box over a fixed list.
 *
 * @param string $name     Field name.
 * @param array  $values   slug => label.
 * @param string $value    Current slug.
 * @param string $none     Label of the empty choice, or '' for none.
 * @param array  $disabled Slugs shown but not selectable.
 */
function planweb_select( string $name, array $values, string $value, string $none = '', array $disabled = array() ): string {
	$h = '<select name="' . esc_attr( $name ) . '" id="planweb-' . esc_attr( $name ) . '">';
	if ( '' !== $none ) {
		$h .= '<option value="">' . esc_html( $none ) . '</option>';
	}
	foreach ( $values as $slug => $label ) {
		$h .= '<option value="' . esc_attr( $slug ) . '"' . selected( $value, $slug, false ) . disabled( in_array( $slug, $disabled, true ) && $slug !== $value, true, false ) . '>' . esc_html( $label ) . '</option>';
	}
	return $h . '</select>';
}

/**
 * The Channels boxes: one per channel, several may be ticked.
 *
 * @param string[] $checked Ticked slugs.
 */
function planweb_channel_boxes( array $checked ): string {
	$h = '<fieldset id="planweb-channel" class="planweb-channel-boxes"><legend class="screen-reader-text">' . esc_html__( 'Channels', 'planweb' ) . '</legend>';
	foreach ( PLANWEB_CHANNELS as $slug => $label ) {
		$h .= '<label class="planweb-channel-box"><input type="checkbox" name="channels[]" value="' . esc_attr( $slug ) . '"' . checked( in_array( $slug, $checked, true ), true, false ) . '> ' . planweb_brand_chip( $slug, $label ) . esc_html( $label ) . '</label>';
	}
	return $h . '<input type="hidden" name="channels[]" value=""></fieldset>';
}

/**
 * The add or edit form.
 *
 * @param array|null $e     Entry being edited.
 * @param string     $month Month shown (to come back to).
 */
function planweb_form( $e, string $month ) {
	$e   = $e ? $e : array(
		'id'       => 0,
		'date'     => '',
		'time'     => '',
		'title'    => '',
		'note'     => '',
		'type'     => 'reminder',
		'channel'  => '',
		'channels' => array(),
		'owner'    => '',
		'status'   => 'idea',
		'link'     => '',
		'repeat'   => 'none',
	);
	$off = array( 'due' );
	if ( ! current_user_can( 'planweb_approve' ) ) {
		$off = array_merge( $off, PLANWEB_APPROVE_STATUSES );
	}
	echo '<div class="planweb-card">';
	echo planweb_h( 2, $e['id'] ? __( 'Edit entry', 'planweb' ) : __( 'Add an entry', 'planweb' ), $e['id'] ? 'pen-line' : 'add', 'planweb-form' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="planweb_save"><input type="hidden" name="id" value="' . (int) $e['id'] . '"><input type="hidden" name="m" value="' . esc_attr( $month ) . '">';
	wp_nonce_field( 'planweb_save_' . (int) $e['id'] );
	$date = '<input type="date" name="date" id="planweb-date" required value="' . esc_attr( $e['date'] ) . '"> <label for="planweb-time" class="screen-reader-text">' . esc_html__( 'Time', 'planweb' ) . '</label><input type="time" name="time" id="planweb-time" value="' . esc_attr( $e['time'] ) . '">';
	echo planweb_field( 'planweb-date', __( 'Date', 'planweb' ), $date, __( 'Time is optional (site time).', 'planweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo planweb_field( 'planweb-title', __( 'Title', 'planweb' ), '<input type="text" name="title" id="planweb-title" required maxlength="120" value="' . esc_attr( $e['title'] ) . '">' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo planweb_field( 'planweb-note', __( 'Note', 'planweb' ), '<textarea name="note" id="planweb-note" rows="3">' . esc_textarea( $e['note'] ) . '</textarea>', __( 'No email addresses, names or phone numbers.', 'planweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo planweb_field( 'planweb-type', __( 'Type', 'planweb' ), planweb_select( 'type', PLANWEB_TYPES, $e['type'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo planweb_field( '', __( 'Channels', 'planweb' ), planweb_channel_boxes( (array) ( $e['channels'] ?? array( $e['channel'] ) ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo planweb_field( 'planweb-owner', __( 'Owner', 'planweb' ), planweb_select( 'owner', PLANWEB_OWNERS, $e['owner'], __( '—', 'planweb' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo planweb_field( 'planweb-status', __( 'Status', 'planweb' ), planweb_select( 'status', PLANWEB_STATUSES, $e['status'], '', $off ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo planweb_field( 'planweb-repeat', __( 'Repeat', 'planweb' ), planweb_select( 'repeat', planweb_repeat_labels(), (string) ( $e['repeat'] ?? 'none' ) ), __( 'Once the date has passed, PlanWeb makes the next one, a week or a month later, if "Repeats" is switched on under Scheduled jobs in Settings. It is made once and the old entry is left as it is.', 'planweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo planweb_field( 'planweb-link', __( 'Link', 'planweb' ), '<input type="url" name="link" id="planweb-link" value="' . esc_attr( $e['link'] ) . '">', __( 'A page on this site, or an X, LinkedIn, Instagram, Facebook, Threads, Bluesky, Reddit or WhatsApp channel address.', 'planweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<p class="planweb-actions">' . planweb_submit( $e['id'] ? __( 'Save entry', 'planweb' ) : __( 'Add entry', 'planweb' ), 'save', 'primary' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	if ( $e['id'] ) {
		echo planweb_btn( __( 'Cancel', 'planweb' ), 'x', array( 'href' => planweb_url( array( 'm' => $month ) ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	echo '</p></form></div>';
}

/**
 * The entry's fields from a form or a request, cleaned (the Calendar's form and the planweb/v1 routes).
 *
 * @param array $raw Unslashed values: date, time, title, note, type, channels (list) or channel, owner, status, link.
 * @return array The same keys, as planweb_save_entry() takes them.
 */
function planweb_clean_form( array $raw ): array {
	$f = array();
	foreach ( array( 'date', 'time', 'title', 'type', 'channel', 'owner', 'status', 'link' ) as $k ) {
		$f[ $k ] = sanitize_text_field( is_scalar( $raw[ $k ] ?? '' ) ? (string) ( $raw[ $k ] ?? '' ) : '' );
	}
	// Channels: a list (several allowed); a request that sends only channel keeps working.
	$f['channels'] = array_map( 'sanitize_key', planweb_channel_list( array_key_exists( 'channels', $raw ) ? $raw['channels'] : ( $raw['channel'] ?? '' ) ) );
	$f['channel']  = $f['channels'][0] ?? '';
	if ( array_key_exists( 'repeat', $raw ) ) {
		$f['repeat'] = is_scalar( $raw['repeat'] ) ? sanitize_key( (string) $raw['repeat'] ) : ''; // planweb_check_fields() refuses an unknown one.
	}
	$f['link']     = esc_url_raw( is_scalar( $raw['link'] ?? '' ) ? (string) ( $raw['link'] ?? '' ) : '' );
	$f['note']     = sanitize_textarea_field( is_scalar( $raw['note'] ?? '' ) ? (string) ( $raw['note'] ?? '' ) : '' );
	return $f;
}

add_action(
	'admin_post_planweb_save',
	function () {
		$id = absint( $_POST['id'] ?? 0 );
		if ( ! check_admin_referer( 'planweb_save_' . $id ) || ! current_user_can( $id ? 'edit_post' : 'edit_planweb_entries', $id ) || ( $id && ( ! planweb_entry( $id ) || 'publish' !== get_post_status( $id ) ) ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'planweb' ), 403 );
		}
		$f     = planweb_clean_form( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- planweb_clean_form() sanitizes each field.
		$month = planweb_month_arg( $_POST['m'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- planweb_month_arg() sanitizes.
		$saved = planweb_save_entry( $f, $id );
		if ( is_wp_error( $saved ) ) {
			// Keep what was typed for the form that comes back (this user only, read once, gone after 5 minutes).
			set_transient( 'planweb_draft_' . get_current_user_id(), $f + array( 'id' => $id ), 5 * MINUTE_IN_SECONDS );
			wp_safe_redirect(
				planweb_url(
					array_filter(
						array(
							'm'     => $month,
							'edit'  => $id ? $id : '',
							'error' => rawurlencode( $saved->get_error_message() ),
						)
					)
				) . '#planweb-form'
			);
			exit;
		}
		wp_safe_redirect(
			planweb_url(
				array(
					'm'    => substr( $f['date'], 0, 7 ),
					'done' => 'saved',
				)
			)
		);
		exit;
	}
);

add_action(
	'admin_post_planweb_import',
	function () {
		if ( ! check_admin_referer( 'planweb_import' ) || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'planweb' ), 403 );
		}
		planweb_import();
		wp_safe_redirect( planweb_url( array( 'done' => 'import' ) ) . '#planweb-import' );
		exit;
	}
);

/** Import from Dates: what the import did, and the one-for-one check (administrators). */
function planweb_import_panel() {
	if ( '' === planweb_import_source()['option'] ) {
		return; // No earlier Dates list is named (filter planweb_import_source).
	}
	$r = (array) get_option( 'planweb_import_result', array() );
	$v = planweb_verify();
	echo '<h2 id="planweb-import">' . esc_html__( 'Import from Dates', 'planweb' ) . '</h2>';
	if ( ! $r ) {
		echo '<p>' . esc_html__( 'Not run yet: it runs on the first admin page after PlanWeb is switched on.', 'planweb' ) . '</p>';
	} else {
		/* translators: 1: date and time, 2: elements in Dates, 3: entries made, 4: already there. */
		echo '<p>' . esc_html( sprintf( __( 'Last run %1$s: %2$d dates in Dates, %3$d entries made, %4$d already there.', 'planweb' ), wp_date( 'j M Y, g:i a', (int) $r['time'] ), (int) $r['stored'], (int) $r['created'], (int) $r['skipped'] ) ) . '</p>';
		foreach ( (array) ( $r['failed'] ?? array() ) as $f ) {
			wp_admin_notice(
				/* translators: 1: position in the Dates list, 2: error. */
				esc_html( sprintf( __( 'Date %1$d was not imported: %2$s', 'planweb' ), (int) $f['index'] + 1, (string) $f['error'] ) ),
				array(
					'type'               => 'error',
					'additional_classes' => array( 'inline' ),
				)
			);
		}
		if ( ! empty( $r['personal'] ) ) {
			wp_admin_notice(
				/* translators: %s: entry IDs. */
				esc_html( sprintf( __( 'These imported entries look as if they hold an email address or a phone number; check them: %s', 'planweb' ), implode( ', ', array_map( 'intval', (array) $r['personal'] ) ) ) ),
				array(
					'type'               => 'warning',
					'additional_classes' => array( 'inline' ),
				)
			);
		}
	}
	$ok = 0 === $v['differs'] + $v['missing'] + $v['extra'];
	/* translators: 1: same, 2: differs, 3: missing, 4: extra. */
	$line = sprintf( __( 'Check now: %1$d the same, %2$d different, %3$d missing, %4$d extra.', 'planweb' ), $v['same'], $v['differs'], $v['missing'], $v['extra'] );
	wp_admin_notice(
		esc_html( $line ) . ' ' . esc_html__( 'An entry changed or moved to the Trash since the import shows as different or missing.', 'planweb' ),
		array(
			'type'               => ( $ok ? 'success' : 'warning' ),
			'additional_classes' => array( 'inline' ),
		)
	);
	foreach ( $v['invalid'] as $bad ) {
		/* translators: 1: position in the Dates list, 2: the stored value. */
		echo '<p>' . planweb_pill( 'warning', sprintf( __( 'Dates element %1$d is not a date and was not imported: %2$s', 'planweb' ), (int) $bad['index'] + 1, (string) $bad['value'] ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	$odd = array_filter( $v['lines'], fn( $l ) => 'same' !== $l['state'] );
	if ( $odd ) {
		$side  = fn( $x ) => $x ? esc_html( $x['date'] . ' · ' . $x['title'] ) . ( '' !== $x['note'] ? '<br><span class="planweb-hint">' . esc_html( $x['note'] ) . '</span>' : '' ) : '—';
		$cells = array();
		foreach ( $odd as $l ) {
			$cells[] = array(
				'check' => esc_html( $l['state'] ),
				'dates' => $side( $l['dates'] ),
				'entry' => $side( $l['entry'] ),
				'_sort' => array(
					'dates' => $l['dates'] ? $l['dates']['date'] . ' ' . $l['dates']['title'] : '',
					'entry' => $l['entry'] ? $l['entry']['date'] . ' ' . $l['entry']['title'] : '',
				),
			);
		}
		planweb_simple_table(
			'planweb-check',
			array(
				'check' => esc_html__( 'Check', 'planweb' ),
				'dates' => esc_html__( 'In Dates', 'planweb' ),
				'entry' => esc_html__( 'In PlanWeb', 'planweb' ),
			),
			$cells,
			array(
				'per_page' => 20,
				'sortable' => array(
					'check' => false,
					'dates' => false,
					'entry' => false,
				),
			)
		);
	}
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="planweb_import">';
	wp_nonce_field( 'planweb_import' );
	echo '<p class="planweb-actions">' . planweb_submit( __( 'Run the import again', 'planweb' ), 'refresh' ) . '<span class="planweb-hint">' . esc_html__( 'Adds only dates not imported yet; changes nothing in Dates.', 'planweb' ) . '</span></p></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}
