<?php
/**
 * The Image SEO tab (admin.php?page=rankweb-images): find and replace, fill missing captions, and the report of the
 * last run. Loaded by includes/modules/media/media-seo.php.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The tab's page. */
function rankweb_page_images(): void {
	$post = admin_url( 'admin-post.php' );
	echo '<p>' . esc_html( sprintf( /* translators: %s: a number. */ __( 'Each run works on the %s most recent attachments.', 'rankweb' ), number_format_i18n( RANKWEB_MEDIA_BATCH ) ) ) . '</p>';
	$report = get_transient( 'rankweb_seo_media_report_' . get_current_user_id() );
	if ( is_array( $report ) ) {
		delete_transient( 'rankweb_seo_media_report_' . get_current_user_id() );
		rankweb_media_report( $report );
	}

	echo '<h2>' . esc_html__( 'Find and replace', 'rankweb' ) . '</h2>';
	echo '<form method="post" action="' . esc_url( $post ) . '"><input type="hidden" name="action" value="rankweb_media_replace">';
	wp_nonce_field( 'rankweb_media_replace' );
	echo '<div class="rankweb-card">';
	echo rankweb_field( 'rankweb-media-search', __( 'Find', 'rankweb' ), '<input type="text" id="rankweb-media-search" name="search">' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo rankweb_field( 'rankweb-media-replace', __( 'Replace with', 'rankweb' ), '<input type="text" id="rankweb-media-replace" name="replace">' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	$fields = '<div class="rankweb-choices">';
	foreach ( rankweb_media_fields() as $key => $label ) {
		$fields .= '<label class="rankweb-check"><input type="checkbox" name="fields[]" value="' . esc_attr( $key ) . '"' . checked( 'caption' !== $key, true, false ) . '> ' . esc_html( $label ) . '</label>';
	}
	echo rankweb_field( '', __( 'Fields', 'rankweb' ), $fields . '</div>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo rankweb_field( '', __( 'Options', 'rankweb' ), '<div class="rankweb-choices"><label class="rankweb-check"><input type="checkbox" name="regex" value="1"> ' . esc_html__( 'Regular expression', 'rankweb' ) . '</label><label class="rankweb-check"><input type="checkbox" name="ci" value="1"> ' . esc_html__( 'Ignore case', 'rankweb' ) . '</label></div>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo rankweb_field( '', __( 'Apply', 'rankweb' ), '<label class="rankweb-check"><input type="checkbox" name="rankweb_apply" value="1"> ' . esc_html__( 'Apply the changes (otherwise it is a dry run)', 'rankweb' ) . '</label>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</div><p class="submit">' . rankweb_submit( __( 'Find and replace', 'rankweb' ), 'search', 'primary' ) . '</p></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.

	echo '<h2>' . esc_html__( 'Fill missing captions', 'rankweb' ) . '</h2>';
	echo '<p>' . esc_html( sprintf( /* translators: %s: the caption pattern. */ __( 'Fills the caption of attachments that have none, from the pattern: %s. Existing captions are left alone. Change the pattern in RankWeb → Settings → Images.', 'rankweb' ), (string) RANKWEB_MEDIA_CAPTION ) ) . '</p>';
	echo '<form method="post" action="' . esc_url( $post ) . '"><input type="hidden" name="action" value="rankweb_media_captions">';
	wp_nonce_field( 'rankweb_media_captions' );
	echo '<div class="rankweb-card">' . rankweb_field( '', __( 'Apply', 'rankweb' ), '<label class="rankweb-check"><input type="checkbox" name="rankweb_apply" value="1"> ' . esc_html__( 'Apply the changes (otherwise it is a dry run)', 'rankweb' ) . '</label>' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<p class="submit">' . rankweb_submit( __( 'Fill captions', 'rankweb' ), 'pen-line' ) . '</p></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}

/**
 * Show a media tool's report.
 *
 * @param array $report The report.
 */
function rankweb_media_report( array $report ): void {
	if ( '' !== (string) $report['error'] ) {
		wp_admin_notice( esc_html( (string) $report['error'] ), array( 'type' => 'error' ) );
		return;
	}
	$head = $report['dry']
		/* translators: %d: number of attachments. */
		? sprintf( __( 'Dry run: %d attachments would change. Nothing was written.', 'rankweb' ), (int) $report['updated'] )
		/* translators: %d: number of attachments. */
		: sprintf( __( '%d attachments updated.', 'rankweb' ), (int) $report['updated'] );
	wp_admin_notice( esc_html( $head ), array( 'type' => $report['dry'] ? 'info' : 'success' ) );
	if ( empty( $report['changes'] ) ) {
		return;
	}
	echo '<table class="widefat rankweb-table"><thead><tr><th scope="col">' . esc_html__( 'Attachment', 'rankweb' ) . '</th><th scope="col">' . esc_html__( 'Field', 'rankweb' ) . '</th><th scope="col">' . esc_html__( 'From', 'rankweb' ) . '</th><th scope="col">' . esc_html__( 'To', 'rankweb' ) . '</th></tr></thead><tbody>';
	$fields = rankweb_media_fields();
	foreach ( (array) $report['changes'] as $c ) {
		echo '<tr><td><a href="' . esc_url( (string) get_edit_post_link( (int) $c['id'] ) ) . '">' . esc_html( '#' . (int) $c['id'] ) . '</a></td><td>' . esc_html( $fields[ $c['field'] ] ?? $c['field'] ) . '</td><td>' . esc_html( (string) $c['from'] ) . '</td><td>' . esc_html( (string) $c['to'] ) . '</td></tr>';
	}
	echo '</tbody></table>';
}
