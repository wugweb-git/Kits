<?php
/**
 * The Recommendations tab: every recommendation with its state (open, done, checked, rejected), the buttons that set it,
 * and the track record of what helped (owner, 1 Dec 2026). The Overview keeps the top open ones. The rules are in
 * includes/functions/recommendations.php; the states and the check in includes/functions/recommendation-log.php.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'insightweb_si_tabs', fn( $tabs ) => array( 'recommendations' => __( 'Recommendations', 'insightweb' ) ) + (array) $tabs );

add_action( 'insightweb_si_load_tab_recommendations', 'insightweb_rec_check_due' );

/** The type names: type => label. */
function insightweb_rec_type_labels(): array {
	return array(
		'striking'  => __( 'Terms to push onto page one', 'insightweb' ),
		'low-ctr'   => __( 'Pages few people click', 'insightweb' ),
		'duplicate' => __( 'Pages under more than one address', 'insightweb' ),
	);
}

/**
 * A small form that sets the state.
 *
 * @param string $id     Recommendation id.
 * @param string $state  done, rejected or open.
 * @param string $label  Button text.
 * @param string $icon   Button icon.
 * @param string $view   The view to come back to.
 * @param bool   $reason Show the reason list (rejected).
 */
function insightweb_rec_form( string $id, string $state, string $label, string $icon, string $view, bool $reason = false ): string {
	$out  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="insightweb-field insightweb-field--inline">';
	$out .= wp_nonce_field( 'insightweb_rec', '_wpnonce', true, false );
	$out .= '<input type="hidden" name="action" value="insightweb_rec"><input type="hidden" name="rec" value="' . esc_attr( $id ) . '"><input type="hidden" name="state" value="' . esc_attr( $state ) . '"><input type="hidden" name="view" value="' . esc_attr( $view ) . '">';
	if ( $reason ) {
		$out .= '<label class="screen-reader-text" for="iw-why-' . esc_attr( $id ) . '">' . esc_html__( 'Reason', 'insightweb' ) . '</label><select id="iw-why-' . esc_attr( $id ) . '" name="reason">';
		foreach ( insightweb_rec_reasons() as $k => $l ) {
			$out .= '<option value="' . esc_attr( $k ) . '">' . esc_html( $l ) . '</option>';
		}
		$out .= '</select> ';
	}
	return $out . insightweb_btn( $label, $icon, array( 'type' => 'submit', 'size' => 'sm' ) ) . '</form>';
}

/**
 * Figures in one line: position, click rate, impressions (or the number of addresses).
 *
 * @param array $f Figures.
 */
function insightweb_rec_figures_text( array $f ): string {
	if ( isset( $f['addresses'] ) ) {
		/* translators: %d: number of addresses. */
		return sprintf( _n( '%d address', '%d addresses', (int) $f['addresses'], 'insightweb' ), (int) $f['addresses'] );
	}
	if ( ! $f ) {
		return __( 'no figures', 'insightweb' );
	}
	$impr = (int) ( $f['impr'] ?? 0 );
	/* translators: 1: position, 2: click rate in percent, 3: impressions. */
	return sprintf( __( 'position %1$s, %2$s%% click through, %3$s impressions', 'insightweb' ), null === ( $f['pos'] ?? null ) ? '–' : number_format_i18n( (float) $f['pos'], 1 ), number_format_i18n( $impr ? (int) ( $f['clicks'] ?? 0 ) / $impr * 100 : 0, 1 ), number_format_i18n( $impr ) );
}

/** The tab. */
function insightweb_page_recommendations(): void {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- view and message only.
	$view  = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'open';
	$saved = isset( $_GET['rec_saved'] ) ? sanitize_key( wp_unslash( $_GET['rec_saved'] ) ) : '';
	// phpcs:enable
	if ( '' !== $saved ) {
		$msg = array(
			'done'     => sprintf( /* translators: %d: days. */ __( 'Marked done. The same figures are checked in %d days.', 'insightweb' ), insightweb_rec_check_days() ),
			'rejected' => __( 'Rejected. It stays under Rejected and can be put back.', 'insightweb' ),
			'open'     => __( 'Put back as open.', 'insightweb' ),
		);
		wp_admin_notice( esc_html( $msg[ $saved ] ?? __( 'That recommendation is no longer in the list, so nothing changed.', 'insightweb' ) ), array( 'type' => isset( $msg[ $saved ] ) ? 'success' : 'warning', 'additional_classes' => array( 'inline' ) ) );
	}
	echo '<p>' . esc_html( sprintf( /* translators: %d: days. */ __( 'What the Search Console figures suggest, best first. Mark one done when you have acted on it: the same figures are read again %d days later and the result is kept, so you can see which kinds of change help.', 'insightweb' ), insightweb_rec_check_days() ) ) . '</p>';

	$log  = insightweb_rec_log();
	$sets = array(
		'open'     => insightweb_rec_open( 200 ),
		'done'     => array_filter( $log, fn( $e ) => 'done' === ( $e['state'] ?? '' ) && ! isset( $e['result'] ) ),
		'checked'  => array_filter( $log, fn( $e ) => isset( $e['result'] ) ),
		'rejected' => array_filter( $log, fn( $e ) => 'rejected' === ( $e['state'] ?? '' ) ),
	);
	$names = array(
		'open'     => __( 'Open', 'insightweb' ),
		'done'     => __( 'Done', 'insightweb' ),
		'checked'  => __( 'Checked', 'insightweb' ),
		'rejected' => __( 'Rejected', 'insightweb' ),
	);
	$view  = isset( $sets[ $view ] ) ? $view : 'open';

	// The track record.
	$rec = insightweb_rec_record();
	$n   = array_sum( $rec['all'] );
	if ( $n ) {
		/* translators: 1: checked count, 2: helped, 3: no change, 4: worse. */
		$line = sprintf( __( 'Track record: of %1$d checked, %2$d helped, %3$d no change, %4$d worse.', 'insightweb' ), $n, $rec['all']['helped'], $rec['all']['same'], $rec['all']['worse'] );
		foreach ( $rec['type'] as $type => $c ) {
			/* translators: 1: kind of recommendation, 2: helped count, 3: checked count. */
			$line .= ' ' . sprintf( __( '%1$s: helped %2$d of %3$d.', 'insightweb' ), insightweb_rec_type_labels()[ $type ] ?? $type, (int) ( $c['helped'] ?? 0 ), array_sum( $c ) );
		}
		echo '<p class="description">' . esc_html( $line ) . '</p>';
	}

	// Views, the WordPress way.
	$links = array();
	foreach ( $names as $k => $label ) {
		$links[] = '<li><a href="' . esc_url( add_query_arg( 'view', $k, insightweb_si_url( 'recommendations' ) ) ) . '"' . ( $k === $view ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $label ) . ' <span class="count">(' . count( $sets[ $k ] ) . ')</span></a></li>';
	}
	echo '<ul class="subsubsub">' . implode( ' | ', $links ) . '</ul><br class="clear">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.

	if ( ! $sets[ $view ] ) {
		$empty = array(
			'open'     => array( __( 'Nothing to recommend', 'insightweb' ), __( 'No term or page stands out in the last 28 days.', 'insightweb' ) ),
			'done'     => array( __( 'Nothing waiting', 'insightweb' ), __( 'Mark an open recommendation done after you act on it.', 'insightweb' ) ),
			'checked'  => array( __( 'Nothing checked yet', 'insightweb' ), sprintf( /* translators: %d: days. */ __( 'A done recommendation is checked %d days after you mark it.', 'insightweb' ), insightweb_rec_check_days() ) ),
			'rejected' => array( __( 'Nothing rejected', 'insightweb' ), __( 'Recommendations you reject are kept here with their reason.', 'insightweb' ) ),
		);
		echo insightweb_state( 'empty', $empty[ $view ][0], $empty[ $view ][1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		return;
	}

	$results = array(
		'helped' => array( 'success', __( 'Helped', 'insightweb' ) ),
		'same'   => array( 'neutral', __( 'No change', 'insightweb' ) ),
		'worse'  => array( 'error', __( 'Worse', 'insightweb' ) ),
	);
	echo '<ul class="insightweb-recs">';
	foreach ( array_slice( $sets[ $view ], 0, 50, true ) as $key => $r ) { // at most 50 rows; the count above is all of them
		$id = 'open' === $view ? (string) $r['id'] : (string) $key;
		echo '<li id="insightweb-rec-' . esc_attr( $id ) . '"><strong>' . esc_html( (string) $r['title'] ) . '</strong>';
		$at = isset( $r['at'] ) ? wp_date( get_option( 'date_format' ), (int) $r['at'] ) : '';
		if ( 'done' === $view ) {
			/* translators: 1: date marked done, 2: date of the check. */
			echo ' <span class="insightweb-status insightweb-status--warning">' . esc_html( sprintf( __( 'Done %1$s, checks %2$s', 'insightweb' ), $at, wp_date( get_option( 'date_format' ), (int) $r['at'] + insightweb_rec_check_days() * DAY_IN_SECONDS ) ) ) . '</span>';
			/* translators: 1: figures then, 2: figures now. */
			echo '<br>' . esc_html( sprintf( __( 'When marked: %1$s. Now: %2$s.', 'insightweb' ), insightweb_rec_figures_text( (array) ( $r['before'] ?? array() ) ), insightweb_rec_figures_text( insightweb_rec_figures( (string) $r['type'], (string) $r['target'] ) ) ) );
			echo insightweb_rec_form( $id, 'open', __( 'Put back', 'insightweb' ), 'refresh', $view ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		} elseif ( 'checked' === $view ) {
			$res = $results[ (string) $r['result'] ] ?? $results['same'];
			echo ' <span class="insightweb-status insightweb-status--' . esc_attr( $res[0] ) . '">' . esc_html( $res[1] ) . '</span>';
			/* translators: 1: figures when marked done, 2: figures when checked. */
			echo '<br>' . esc_html( sprintf( __( 'When marked (%1$s): %2$s. When checked: %3$s.', 'insightweb' ), $at, insightweb_rec_figures_text( (array) ( $r['before'] ?? array() ) ), insightweb_rec_figures_text( (array) ( $r['after'] ?? array() ) ) ) );
		} elseif ( 'rejected' === $view ) {
			/* translators: 1: date, 2: reason. */
			echo ' <span class="insightweb-status insightweb-status--neutral">' . esc_html( sprintf( __( 'Rejected %1$s: %2$s', 'insightweb' ), $at, insightweb_rec_reasons()[ (string) ( $r['reason'] ?? '' ) ] ?? __( 'no reason', 'insightweb' ) ) ) . '</span>';
			echo insightweb_rec_form( $id, 'open', __( 'Put back', 'insightweb' ), 'refresh', $view ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		} else {
			echo '<br>' . esc_html( (string) $r['detail'] );
			echo '<div class="insightweb-actions">' . insightweb_rec_form( $id, 'done', __( 'Mark done', 'insightweb' ), 'check', $view ) . insightweb_rec_form( $id, 'rejected', __( 'Reject', 'insightweb' ), 'x', $view, true ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		echo '</li>';
	}
	echo '</ul>';
}

add_action( 'insightweb_si_tab_recommendations', 'insightweb_page_recommendations' );
