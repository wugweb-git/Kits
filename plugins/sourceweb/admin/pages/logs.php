<?php
/**
 * The Logs tab (admin.php?page=sourceweb-sourcing&tab=logs): three read-only views, Rejected, Relay log and Change log
 * (&view=rejected|relay-log|log), with the manual re-check of published items on Rejected.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The views of the Logs screen: view => [ label, callback, capability ], in the order of the sub-navigation. The first is
 * the one shown when the address names none.
 *
 * @return array<string, array{0: string, 1: callable, 2: string}>
 */
function sourceweb_scr_log_views(): array {
	$src = defined( 'SOURCEWEB_SRC_CAP' ) ? SOURCEWEB_SRC_CAP : 'manage_options';
	return array(
		'rejected'  => array( __( 'Rejected', 'sourceweb' ), 'sourceweb_section_logs_rejected', $src ),
		'relay-log' => array( __( 'Relay log', 'sourceweb' ), 'sourceweb_section_logs_relay_log', $src ),
		'log'       => array( __( 'Change log', 'sourceweb' ), 'sourceweb_section_logs_change_log', $src ),
	);
}

/**
 * The view the address asks for (&view=…): one the person may open, else the first of those they may.
 *
 * @param array $views sourceweb_scr_log_views().
 * @return string The view, or '' when they may open none.
 */
function sourceweb_scr_log_view( array $views ): string {
	$ask = sanitize_key( wp_unslash( $_GET['view'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which view to show; nothing is saved here
	if ( isset( $views[ $ask ] ) && current_user_can( $views[ $ask ][2] ) ) {
		return $ask;
	}
	foreach ( $views as $k => $v ) {
		if ( current_user_can( $v[2] ) ) {
			return $k;
		}
	}
	return '';
}

/** Logs: a small sub-navigation (links) over the Rejected, Relay log and Change log views; each view keeps its own capability. */
function sourceweb_page_logs(): void {
	$views = sourceweb_scr_log_views();
	$now   = sourceweb_scr_log_view( $views );
	if ( '' === $now ) {
		return;
	}
	$items = array();
	foreach ( $views as $k => $v ) {
		if ( current_user_can( $v[2] ) ) {
			$items[] = array(
				'url'     => sourceweb_ui_url( $k ),
				'label'   => $v[0],
				'current' => $k === $now,
				'count'   => null,
			);
		}
	}
	sourceweb_ui_pills( $items, __( 'Logs', 'sourceweb' ) );
	call_user_func( $views[ $now ][1] );
}

/* ---------- Rejected, Relay log, Change log (read only) ---------- */

/** Rejected: the items the relevance check refused, and the manual re-check of published items. */
function sourceweb_section_logs_rejected(): void {
	$q   = sourceweb_scr_query();
	$res = sourceweb_scr_data( 'sourceweb_rest_rejected', $q );
	echo '<p>' . esc_html__( 'Items the relevance check refused, with the reason. They were never created. An item from an allowed publisher is rarely refused: worth a look.', 'sourceweb' ) . '</p>';
	sourceweb_scr_list(
		'rejected',
		$res,
		array(
			'title'  => array(
				__( 'Item', 'sourceweb' ),
				false,
				static function ( $r ) {
					$link = '' !== (string) $r['url'] ? '<a href="' . esc_url( (string) $r['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( (string) $r['title'] ) . '</a>' : esc_html( (string) $r['title'] );
					return $link . ' <span class="description">— ' . esc_html( (string) $r['host'] ) . '</span>' . ( '' !== (string) $r['problem'] ? '<br><strong>' . esc_html( (string) $r['problem'] ) . '</strong>' : '' );
				},
			),
			'type'   => array( __( 'Type', 'sourceweb' ), true, static fn( $r ) => esc_html( (string) $r['type'] ) ),
			'found'  => array( __( 'Found by', 'sourceweb' ), true, static fn( $r ) => esc_html( (string) $r['found'] ) ),
			'reason' => array( __( 'Reason', 'sourceweb' ), false, static fn( $r ) => esc_html( (string) $r['reason'] ) ),
			'at'     => array( __( 'Date', 'sourceweb' ), true, static fn( $r ) => esc_html( (string) $r['at'] ) ),
		),
		$q,
		__( 'Search rejected items', 'sourceweb' ),
		__( 'Nothing rejected.', 'sourceweb' )
	);

	echo '<h2>' . esc_html__( 'Check published items against the rules', 'sourceweb' ) . '</h2>';
	echo '<p>' . esc_html__( 'Looks at the newest 300 published news items and lists those the current rules would refuse (archive or tag pages, job vacancies). Nothing is changed.', 'sourceweb' ) . '</p>';
	$found = get_transient( 'sourceweb_scr_recheck_' . get_current_user_id() );
	if ( is_array( $found ) ) {
		if ( ! $found['flagged'] ) {
			/* translators: %d: items looked at. */
			echo sourceweb_state( 'empty', sprintf( __( 'Checked %d items: none would be refused.', 'sourceweb' ), (int) $found['checked'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		} else {
			echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Item', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'Reason', 'sourceweb' ) . '</th></tr></thead><tbody>';
			foreach ( $found['flagged'] as $f ) {
				echo '<tr><td><a href="' . esc_url( (string) $f['edit'] ) . '">' . esc_html( (string) $f['title'] ) . '</a></td><td>' . esc_html( (string) $f['reason'] ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
	}
	sourceweb_scr_form( 'sourceweb_scr_recheck' );
	echo sourceweb_actions( sourceweb_btn( __( 'Check now', 'sourceweb' ), 'checklist', array( 'type' => 'submit' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form>';
}

// Re-check: runs the read-only check and keeps its answer for this person for ten minutes.
add_action( 'admin_post_sourceweb_scr_recheck', 'sourceweb_scr_handle_recheck' );

/** The re-check button. */
function sourceweb_scr_handle_recheck(): void {
	sourceweb_scr_guard( 'sourceweb_scr_recheck', defined( 'SOURCEWEB_SRC_CAP' ) ? SOURCEWEB_SRC_CAP : 'manage_options' );
	$out = function_exists( 'sourceweb_recheck_published' ) ? sourceweb_recheck_published() : array( 'checked' => 0, 'flagged' => array() );
	set_transient( 'sourceweb_scr_recheck_' . get_current_user_id(), $out, 10 * MINUTE_IN_SECONDS );
	sourceweb_scr_back( 'rejected', 'success', __( 'Checked. The list is below. Nothing was changed.', 'sourceweb' ) );
}

/** Relay log: every request the workers made through this site. */
function sourceweb_section_logs_relay_log(): void {
	$q   = sourceweb_scr_query();
	$res = sourceweb_scr_data( 'sourceweb_rest_relay_log', $q );
	echo '<p>' . esc_html__( 'Every request the workers made through this site for a publisher that refuses GitHub (the last 200). Each source has its relay switch on Sources.', 'sourceweb' ) . '</p>';
	sourceweb_scr_list(
		'relay-log',
		$res,
		array(
			'at'     => array( __( 'Time', 'sourceweb' ), true, static fn( $r ) => esc_html( (string) $r['when'] ) ),
			'host'   => array( __( 'Host', 'sourceweb' ), true, static fn( $r ) => esc_html( (string) $r['host'] ) ),
			'path'   => array( __( 'Path', 'sourceweb' ), false, static fn( $r ) => esc_html( (string) $r['path'] ) ),
			'status' => array( __( 'Result', 'sourceweb' ), true, static fn( $r ) => ( $r['ok'] ? '' : '<strong>' ) . esc_html( (string) $r['status'] ) . ( $r['ok'] ? '' : '</strong>' ) ),
			'bytes'  => array( __( 'Size', 'sourceweb' ), true, static fn( $r ) => esc_html( (string) $r['size'] ) ),
			'ms'     => array( __( 'Time taken', 'sourceweb' ), true, static fn( $r ) => esc_html( (int) $r['ms'] . ' ms' ) ),
			'note'   => array( __( 'Note', 'sourceweb' ), false, static fn( $r ) => esc_html( (string) $r['note'] ) ),
		),
		$q,
		__( 'Search requests', 'sourceweb' ),
		__( 'None yet.', 'sourceweb' )
	);
}

/** Change log: who changed what, when. */
function sourceweb_section_logs_change_log(): void {
	$q   = sourceweb_scr_query();
	$res = sourceweb_scr_data( 'sourceweb_rest_changes', $q );
	echo '<p>' . esc_html__( 'Who changed what on these screens and when, with the value before and after (newest first, the last 1,000).', 'sourceweb' ) . '</p>';
	sourceweb_scr_list(
		'log',
		$res,
		array(
			'at'     => array( __( 'When', 'sourceweb' ), true, static fn( $r ) => esc_html( (string) $r['at'] ) ),
			'user'   => array( __( 'Who', 'sourceweb' ), true, static fn( $r ) => esc_html( (string) $r['user'] ) ),
			'tab'    => array( __( 'Tab', 'sourceweb' ), true, static fn( $r ) => esc_html( (string) $r['tab'] ) ),
			'what'   => array( __( 'What changed', 'sourceweb' ), false, static fn( $r ) => esc_html( (string) $r['what'] ) ),
			'change' => array( __( 'Old → new', 'sourceweb' ), false, static fn( $r ) => '' !== (string) $r['change'] ? esc_html( (string) $r['change'] ) : '—' ),
		),
		$q,
		__( 'Search changes', 'sourceweb' ),
		__( 'No changes yet.', 'sourceweb' )
	);
}
