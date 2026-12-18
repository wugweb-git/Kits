<?php
/**
 * Settings → Scheduled jobs: the form that switches the jobs on and sets them (the jobs themselves are
 * includes/modules/jobs/jobs.php; the rules includes/models/jobs-model.php). Also shown on the Calendar.
 *
 * @package planweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Scheduled jobs form (administrators): on PlanWeb → Settings and on the Calendar.
 *
 * @param bool $wrap Draw inside a wrap of its own (the page has none left open).
 */
function planweb_section_settings_jobs( bool $wrap = false, string $back = '' ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$s = planweb_jobs_settings();
	if ( $wrap ) {
		echo '<div class="wrap planweb planweb-jobs">';
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- messages only.
		if ( isset( $_GET['done'] ) && 'jobs' === sanitize_key( wp_unslash( $_GET['done'] ) ) ) {
			wp_admin_notice( esc_html__( 'Scheduled jobs saved.', 'planweb' ), array( 'type' => 'success', 'additional_classes' => array( 'inline' ) ) );
		}
		if ( isset( $_GET['error'] ) ) {
			wp_admin_notice( esc_html( sanitize_text_field( wp_unslash( $_GET['error'] ) ) ), array( 'type' => 'error' ) );
		}
		// phpcs:enable
	}
	echo planweb_h( 2, __( 'Scheduled jobs', 'planweb' ), 'clock', 'planweb-jobs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<p class="planweb-help">' . esc_html__( 'Four small jobs that run once a day or once a week, all off until you switch them on. Nothing is posted to any social network. The two emails go only to people with an account on this site, sent by this site\'s own email (wp_mail), and only when switched on here.', 'planweb' ) . '</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="planweb_jobs_save"><div class="planweb-card">';
	wp_nonce_field( 'planweb_jobs_save' );
	if ( '' !== $back ) {
		echo '<input type="hidden" name="back" value="' . esc_attr( $back ) . '">';
	}
	$rows = array(
		'overdue'   => array( __( 'Overdue sweep', 'planweb' ), __( 'Every day at 06:00 (site time), mark entries whose date has passed and that are still open (idea, draft, approved or due) as overdue, so the Calendar and Dashboard show them. Dates are never changed and nothing is deleted.', 'planweb' ) ),
		'repeats'   => array( __( 'Repeats', 'planweb' ), __( 'Every day at 06:15, make the next entry for an entry set to repeat every week or month, once its date has passed. One is made, with status Idea, and the old entry is marked so it never repeats twice. At most 50 a day.', 'planweb' ) ),
		'reminders' => array( __( 'Reminders by email', 'planweb' ), __( 'Every day at 08:00, email each site user a list of their entries that are due soon and not finished. "Their" means the user who created the entry; an entry with no such user is skipped.', 'planweb' ) ),
		'digest'    => array( __( 'Weekly digest by email', 'planweb' ), __( 'Every Monday at 08:30, email the site administrator address (Settings, General) the next 7 days and what is overdue.', 'planweb' ) ),
	);
	foreach ( $rows as $key => $r ) {
		$on = $s[ $key ] ? planweb_pill( 'success', __( 'On', 'planweb' ) ) : planweb_pill( 'neutral', __( 'Off', 'planweb' ), 'power' );
		$ctl = '<span class="planweb-actions"><label class="planweb-check"><input type="checkbox" name="' . esc_attr( $key ) . '" value="1" aria-label="' . esc_attr( sprintf( /* translators: %s: the job's name. */ __( '%s: on', 'planweb' ), $r[0] ) ) . '"' . checked( $s[ $key ], true, false ) . '> ' . esc_html__( 'On', 'planweb' ) . '</label>' . $on . '</span>';
		echo planweb_field( '', $r[0], $ctl, $r[1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		if ( 'reminders' === $key ) {
			$in = '<input type="number" id="planweb-jobs-days" name="days" min="1" max="14" step="1" class="small-text" value="' . (int) $s['days'] . '">';
			echo planweb_field( 'planweb-jobs-days', __( 'Remind this many days ahead (1 to 14)', 'planweb' ), $in ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		if ( 'digest' === $key ) {
			$in = '<input type="text" id="planweb-jobs-brand" name="brand" class="regular-text" maxlength="120" value="' . esc_attr( $s['brand'] ) . '">';
			echo planweb_field( 'planweb-jobs-brand', __( 'First line of the email (optional)', 'planweb' ), $in ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
	}
	echo '<p class="planweb-actions">' . planweb_submit( __( 'Save scheduled jobs', 'planweb' ), 'save', 'primary' ) . '</p></div></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	if ( $wrap ) {
		echo '</div>';
	}
}
