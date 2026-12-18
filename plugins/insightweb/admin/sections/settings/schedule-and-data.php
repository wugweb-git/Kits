<?php
/**
 * Settings → Schedule and Settings → Data: the schedule and run now, the keyword map seed, the import rows, keeping data and deleting it.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings tab rows: schedule, seed, run now, imports, delete data (the keys have their own section, keys.php). The Settings screen saves the numbers
 * itself.
 */
function insightweb_section_settings_schedule_and_data(): void {
	$seeded = (int) get_option( 'insightweb_seeded' ); // the notices are printed once, by the Settings screen (screen.php)
	ob_start();
	echo '<table class="form-table" role="presentation"><tbody>';
	// The Schedule is a table built from the job registry and the real cron events (jobs.php).
	echo '<tr><th scope="row">' . esc_html__( 'Schedule and run now', 'insightweb' ) . '</th><td>' . insightweb_jobs_html( true ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built.
	echo '<tr><th scope="row">' . esc_html__( 'Keyword map seed', 'insightweb' ) . '</th><td><p>';
	echo $seeded
		/* translators: %s: date. */
		? esc_html( sprintf( __( 'Seeded once on %s from the keyword map seed. The table here is the source of truth now.', 'insightweb' ), wp_date( 'j M Y, H:i', $seeded ) ) )
		: esc_html( function_exists( 'insightweb_si_seed_data' ) && insightweb_si_seed_data() ? __( 'Not seeded yet: the first run seeds it.', 'insightweb' ) : __( 'No keyword map seed is bundled. Keywords are added from Search Console, Rank Math and the Keywords tab.', 'insightweb' ) );
	echo '</p></td></tr>';
	do_action( 'insightweb_si_settings_rows' ); // More rows: imports and paste forms (imports.php).
	echo '<tr><th scope="row">' . esc_html__( 'Keeping data', 'insightweb' ) . '</th><td><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="insightweb_keep_data">';
	wp_nonce_field( 'insightweb_keep_data' );
	echo '<p>' . insightweb_switch( 'delete_data', __( 'Delete this plugin\'s data when it is deleted', 'insightweb' ), (bool) insightweb_delete_data_on() ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<p class="description">' . esc_html__( 'Off: deleting the plugin keeps every table, setting and key, so installing it again finds everything as it was.', 'insightweb' ) . '</p>';
	echo '<p class="insightweb-actions">' . insightweb_btn( __( 'Save', 'insightweb' ), 'save', array( 'type' => 'submit', 'variant' => 'primary', 'size' => 'sm' ) ) . '</p></form></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<tr><th scope="row"><label for="insightweb-confirm">' . esc_html__( 'Delete Search Insights data', 'insightweb' ) . '</label></th><td>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="insightweb_delete">';
	wp_nonce_field( 'insightweb_delete' );
	echo '<p>' . esc_html__( 'Drops the Search Insights tables and settings. Deactivating or deleting the plugin never does this. Type DELETE to confirm.', 'insightweb' ) . '</p>';
	echo '<input type="text" id="insightweb-confirm" name="confirm" class="regular-text" autocomplete="off"> ';
	echo insightweb_btn( __( 'Delete data', 'insightweb' ), 'delete', array( 'type' => 'submit', 'name' => 'submit', 'value' => '1', 'variant' => 'danger' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form></td></tr>';
	echo '</tbody></table>';
	echo insightweb_settings_sections( (string) ob_get_clean(), insightweb_settings_section() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every row escapes its own output.
}
