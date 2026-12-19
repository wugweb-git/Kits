<?php
/**
 * The Redirect tools tab (admin.php?page=rankweb-redirects): the redirect list (sections/redirects/list.php), export
 * and import, and the .htaccess block. Loaded by includes/modules/redirects/redirect-tools.php.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The tab's page. */
function rankweb_page_redirects(): void {
	$post = admin_url( 'admin-post.php' );
	if ( 'rankmath' === rankweb_redirect_store() ) {
		echo '<p>' . esc_html__( 'Using Rank Math\'s list: redirects live in Rank Math → Redirections. These tools read and write that one list.', 'rankweb' ) . '</p>';
		rankweb_section_redirects_list(); // the button to Rank Math
	} else {
		rankweb_section_redirects_list();
		/* translators: %d: number of redirects. */
		echo '<p>' . esc_html( sprintf( __( 'Rank Math is not active, so RankWeb keeps this site\'s redirect list (%d active). The list is above; below you can import a CSV, export, and write .htaccess.', 'rankweb' ), (int) get_option( 'rankweb_redirect_active', 0 ) ) ) . '</p>';
	}
	$report = get_transient( 'rankweb_seo_redirect_report_' . get_current_user_id() );
	if ( is_array( $report ) ) {
		delete_transient( 'rankweb_seo_redirect_report_' . get_current_user_id() );
		rankweb_redirect_report( $report );
	}

	$cats = rankweb_redirect_category_counts();
	if ( $cats ) {
		$line = array();
		foreach ( $cats as $name => $n ) {
			$line[] = $name . ' (' . number_format_i18n( $n ) . ')';
		}
		echo '<p>' . esc_html__( 'Categories in the CSV:', 'rankweb' ) . ' ' . esc_html( implode( ', ', $line ) ) . '</p>';
	}
	echo rankweb_h( 2, __( 'Export and import', 'rankweb' ), 'download' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	echo '<div class="rankweb-actions"><form method="post" action="' . esc_url( $post ) . '"><input type="hidden" name="action" value="rankweb_redirect_export">';
	wp_nonce_field( 'rankweb_redirect_export' );
	echo rankweb_submit( __( 'Export redirects CSV', 'rankweb' ), 'download' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form>';
	echo '<form method="post" action="' . esc_url( $post ) . '"><input type="hidden" name="action" value="rankweb_redirect_404export">';
	wp_nonce_field( 'rankweb_redirect_404export' );
	echo rankweb_submit( __( 'Export 404 log CSV', 'rankweb' ), 'download' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form></div>';
	echo '<p>' . esc_html__( 'Import a CSV with a "source" column, and target, code (301, 302, 307, 308, 410, 451), comparison (exact or regex) and category (a label of your own; it stays in RankWeb; the Rank Math list is not changed). The dry run reports what would be added and writes nothing.', 'rankweb' ) . '</p>';
	echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( $post ) . '"><input type="hidden" name="action" value="rankweb_redirect_import">';
	wp_nonce_field( 'rankweb_redirect_import' );
	echo '<div class="rankweb-card">';
	echo rankweb_field( 'rankweb-redirect-csv', __( 'CSV file', 'rankweb' ), '<input type="file" id="rankweb-redirect-csv" name="rankweb_csv" accept=".csv,text/csv" required>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo rankweb_field( 'rankweb-redirect-apply', __( 'Mode', 'rankweb' ), '<label class="rankweb-check"><input type="checkbox" id="rankweb-redirect-apply" name="rankweb_apply" value="1"> ' . esc_html__( 'Add the redirects (otherwise it is a dry run)', 'rankweb' ) . '</label>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</div><p class="submit">' . rankweb_submit( __( 'Import redirects', 'rankweb' ), 'upload', 'primary' ) . '</p></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.

	echo rankweb_h( 2, __( 'Apache .htaccess', 'rankweb' ), 'file-text' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	$count = count( rankweb_redirect_htaccess_lines() );
	/* translators: %d: number of redirects. */
	echo '<p>' . esc_html( sprintf( __( '%d exact redirects can go in .htaccess (regex rules stay in Rank Math).', 'rankweb' ), $count ) ) . '</p>';
	echo '<div class="rankweb-actions"><form method="post" action="' . esc_url( $post ) . '"><input type="hidden" name="action" value="rankweb_redirect_htaccess_download">';
	wp_nonce_field( 'rankweb_redirect_htaccess' );
	echo rankweb_submit( __( 'Download the .htaccess block', 'rankweb' ), 'download' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form></div>';
	if ( RANKWEB_REDIRECT_HTACCESS && rankweb_redirect_apache() ) {
		echo '<form method="post" action="' . esc_url( $post ) . '"><input type="hidden" name="action" value="rankweb_redirect_htaccess_write">';
		wp_nonce_field( 'rankweb_redirect_htaccess' );
		echo '<div class="rankweb-card">';
		echo rankweb_field( 'rankweb-ht-confirm', __( 'Write', 'rankweb' ), '<label class="rankweb-check"><input type="checkbox" id="rankweb-ht-confirm" name="rankweb_confirm" value="1"> ' . esc_html__( 'Yes, edit .htaccess (a backup is made first)', 'rankweb' ) . '</label>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo rankweb_field( 'rankweb-ht-remove', __( 'Remove', 'rankweb' ), '<label class="rankweb-check"><input type="checkbox" id="rankweb-ht-remove" name="rankweb_remove" value="1"> ' . esc_html__( 'Remove the block instead of writing it', 'rankweb' ) . '</label>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo '</div><p class="submit">' . rankweb_submit( __( 'Write to .htaccess now', 'rankweb' ), 'save', 'danger' ) . '</p></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	} else {
		echo rankweb_state( 'partial', __( 'RankWeb cannot write the .htaccess file', 'rankweb' ), __( 'Writing is turned off, or this server is not Apache or LiteSpeed. To turn it on, go to RankWeb → Settings → Redirect tools. Or download the block and paste it into .htaccess by hand.', 'rankweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	}
}

/**
 * Show a redirect-tool report.
 *
 * @param array $report The report.
 */
function rankweb_redirect_report( array $report ): void {
	if ( '' !== (string) $report['error'] ) {
		wp_admin_notice( esc_html( (string) $report['error'] ), array( 'type' => 'error' ) );
		return;
	}
	if ( 'htaccess' === ( $report['kind'] ?? '' ) ) {
		wp_admin_notice( esc_html( (string) ( $report['ok'] ?? '' ) ), array( 'type' => 'success' ) );
		return;
	}
	$head = $report['dry']
		/* translators: %d: number of redirects. */
		? sprintf( __( 'Dry run: %d redirects would be added. Nothing was written.', 'rankweb' ), (int) $report['added'] )
		/* translators: %d: number of redirects. */
		: sprintf( __( '%d redirects added.', 'rankweb' ), (int) $report['added'] );
	wp_admin_notice( esc_html( $head ), array( 'type' => $report['dry'] ? 'info' : 'success' ) );
	foreach ( array(
		'lines'   => __( 'Redirects', 'rankweb' ),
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
