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
	// Backup files: how long the uninstall backups are kept (includes/core/backup-retention.php). The folder is said here, so the owner knows where the last one is.
	$insightweb_keep  = insightweb_backup_keep_days();
	$insightweb_dir   = insightweb_backup_dir();
	$insightweb_names = array(
		0   => __( 'Until I delete them', 'insightweb' ),
		30  => __( '30 days', 'insightweb' ),
		90  => __( '90 days', 'insightweb' ),
		365 => __( '365 days', 'insightweb' ),
	);
	echo '<p><label for="insightweb-backup-keep">' . esc_html__( 'Keep backup files', 'insightweb' ) . '</label> ' . insightweb_help_tip( __( 'Backups older than this are deleted once a day while InsightWeb is installed.', 'insightweb' ) ) . ' <select id="insightweb-backup-keep" class="insightweb-backup-keep" name="backup_keep">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the help tip is escaped where built.
	foreach ( $insightweb_names as $insightweb_value => $insightweb_label ) {
		echo '<option value="' . (int) $insightweb_value . '"' . selected( $insightweb_keep, $insightweb_value, false ) . '>' . esc_html( $insightweb_label ) . '</option>';
	}
	echo '</select></p>';
	echo '<p class="insightweb-actions">' . insightweb_btn( __( 'Save', 'insightweb' ), 'save', array( 'type' => 'submit', 'variant' => 'primary', 'size' => 'sm' ) ) . '</p></form></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	$insightweb_sum = insightweb_backup_summary( $insightweb_dir );
	echo '<tr><th scope="row">' . esc_html__( 'Uninstall backups', 'insightweb' ) . '</th><td>';
	if ( $insightweb_sum['count'] > 0 ) {
		echo '<p>' . esc_html( sprintf( /* translators: 1: number of backup files, 2: their total size, e.g. 2 MB. */ _n( '%1$d backup file, %2$s in total.', '%1$d backup files, %2$s in total.', $insightweb_sum['count'], 'insightweb' ), $insightweb_sum['count'], size_format( $insightweb_sum['bytes'] ) ) ) . '</p>';
	} else {
		echo '<p>' . esc_html__( 'No backup files.', 'insightweb' ) . '</p>';
	}
	echo '<p>' . esc_html__( 'A backup made when InsightWeb is deleted stays here until you remove it.', 'insightweb' ) . '</p>';
	echo '<p>' . esc_html__( 'Folder:', 'insightweb' ) . ' <code>' . esc_html( '' === $insightweb_dir ? __( 'no uploads folder', 'insightweb' ) : $insightweb_dir ) . '</code></p>';
	if ( $insightweb_sum['count'] > 0 ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-insightweb-confirm="' . esc_attr( sprintf( /* translators: %d: number of backup files. */ _n( 'Delete %d InsightWeb backup file now? This cannot be undone.', 'Delete %d InsightWeb backup files now? This cannot be undone.', $insightweb_sum['count'], 'insightweb' ), $insightweb_sum['count'] ) ) . '">';
		echo '<input type="hidden" name="action" value="insightweb_backups_delete">';
		wp_nonce_field( 'insightweb_backups_delete' );
		echo '<p class="insightweb-actions">' . insightweb_btn( __( 'Delete backups now', 'insightweb' ), 'delete', array( 'type' => 'submit', 'variant' => 'danger', 'size' => 'sm' ) ) . '</p></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	echo '</td></tr>';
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
