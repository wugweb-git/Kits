<?php
/**
 * The SEO CSV tab (admin.php?page=rankweb-csv): export and import SEO fields, and the report of the last import.
 * Loaded by includes/modules/bulk/bulk-csv.php.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The tab's page. */
function rankweb_page_csv(): void {
	$post = admin_url( 'admin-post.php' );
	if ( ! rankweb_bulk_types() ) {
		wp_admin_notice( esc_html__( 'No post types are set for bulk SEO work (RankWeb → Settings → Bulk edit).', 'rankweb' ), array( 'type' => 'warning' ) );
	}
	$report = get_transient( 'rankweb_seo_bulk_report_' . get_current_user_id() );
	if ( is_array( $report ) ) {
		delete_transient( 'rankweb_seo_bulk_report_' . get_current_user_id() );
		rankweb_bulk_csv_report( $report );
	}

	echo '<h2>' . esc_html__( 'Export', 'rankweb' ) . '</h2><p>' . esc_html__( 'Download every item\'s SEO fields as a CSV.', 'rankweb' ) . '</p>';
	echo '<form method="post" action="' . esc_url( $post ) . '"><input type="hidden" name="action" value="rankweb_bulk_export">';
	wp_nonce_field( 'rankweb_bulk_export' );
	echo rankweb_submit( __( 'Export CSV', 'rankweb' ), 'download' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form>';

	echo '<h2>' . esc_html__( 'Import', 'rankweb' ) . '</h2>';
	echo '<p>' . esc_html__( 'Upload a CSV with an "id" column. Only the columns in the file are written; a blank cell clears that field. The dry run reports what would change and writes nothing.', 'rankweb' ) . '</p>';
	echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( $post ) . '"><input type="hidden" name="action" value="rankweb_bulk_import">';
	wp_nonce_field( 'rankweb_bulk_import' );
	echo '<div class="rankweb-card">';
	echo rankweb_field( 'rankweb-bulk-csv', __( 'CSV file', 'rankweb' ), '<input type="file" id="rankweb-bulk-csv" name="rankweb_csv" accept=".csv,text/csv" required>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo rankweb_field( 'rankweb-bulk-apply', __( 'Mode', 'rankweb' ), '<label class="rankweb-check"><input type="checkbox" id="rankweb-bulk-apply" name="rankweb_apply" value="1"> ' . esc_html__( 'Apply the changes (otherwise it is a dry run)', 'rankweb' ) . '</label>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</div><p class="submit">' . rankweb_submit( __( 'Import CSV', 'rankweb' ), 'upload', 'primary' ) . '</p></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}

/**
 * Show an import report.
 *
 * @param array $report The report.
 */
function rankweb_bulk_csv_report( array $report ): void {
	if ( '' !== (string) $report['error'] ) {
		wp_admin_notice( esc_html( (string) $report['error'] ), array( 'type' => 'error' ) );
		return;
	}
	$head = $report['dry']
		/* translators: %d: number of items. */
		? sprintf( __( 'Dry run: %d items would change. Nothing was written.', 'rankweb' ), (int) $report['updated'] )
		/* translators: %d: number of items. */
		: sprintf( __( '%d items updated.', 'rankweb' ), (int) $report['updated'] );
	wp_admin_notice( esc_html( $head ), array( 'type' => $report['dry'] ? 'info' : 'success' ) );
	foreach ( array(
		'changes' => __( 'Changes', 'rankweb' ),
		'skipped' => __( 'Skipped', 'rankweb' ),
	) as $key => $label ) {
		if ( ! empty( $report[ $key ] ) ) {
			echo '<details class="rankweb-more" open><summary>' . esc_html( $label ) . ' (' . esc_html( number_format_i18n( count( $report[ $key ] ) ) ) . ')</summary><ul>';
			foreach ( (array) $report[ $key ] as $line ) {
				echo '<li>' . esc_html( (string) $line ) . '</li>';
			}
			echo '</ul></details>';
		}
	}
}
