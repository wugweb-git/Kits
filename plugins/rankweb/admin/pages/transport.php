<?php
/**
 * The Transport tab (admin.php?page=rankweb-transport): copy SEO fields from another SEO plugin, dry run by default.
 * Loaded by includes/modules/transport/transport.php.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The tab's page: one form, dry run by default. */
function rankweb_page_transport(): void {
	$report = null;
	// The choice made on this request, so the form still shows it after a run (works without a script).
	$chosen_source = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
	$chosen_kind   = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : 'posts';
	if ( 'POST' === ( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) && current_user_can( 'manage_options' ) && check_admin_referer( 'rankweb_transport' ) ) {
		$apply  = ! empty( $_POST['apply'] );
		$source = sanitize_key( wp_unslash( $_POST['source'] ?? '' ) );
		$kind   = sanitize_key( wp_unslash( $_POST['kind'] ?? 'posts' ) );
		$report = array( 'dry' => ! $apply, 'updated' => 0, 'kept' => 0, 'scanned' => 0 );
		$after  = 0;
		do {
			$r = rankweb_transport_run( $source, $apply, $after, in_array( $kind, array( 'posts', 'terms', 'users' ), true ) ? $kind : 'posts' );
			if ( ! empty( $r['error'] ) ) {
				$report = $r;
				break;
			}
			foreach ( array( 'updated', 'kept', 'scanned' ) as $k ) {
				$report[ $k ] += (int) $r[ $k ];
			}
			$after = (int) $r['next'];
		} while ( $after > 0 );
	}
	if ( $report ) {
		if ( ! empty( $report['error'] ) ) {
			wp_admin_notice( esc_html( $report['error'] ), array( 'type' => 'error' ) );
		} else {
			/* translators: 1: items changed or that would change, 2: items looked at, 3: values left because the field was filled. */
			$line = sprintf( __( '%1$d items of %2$d looked at; %3$d values left because the field already had one.', 'rankweb' ), $report['updated'], $report['scanned'], $report['kept'] );
			wp_admin_notice( esc_html( ( $report['dry'] ? __( 'Dry run, nothing was written. ', 'rankweb' ) : __( 'Copied. ', 'rankweb' ) ) . $line ), array( 'type' => 'success' ) );
		}
	}
	echo '<form method="post">';
	wp_nonce_field( 'rankweb_transport' );
	$sel = '<select id="rankweb-transport-source" name="source">';
	foreach ( RankWeb_Transport::sources() as $key => $name ) {
		// The source's own logo, shown in the picker. Bundled with RankWeb; a source with no file gets its name only.
		$logo_file = array( 'rankmath' => 'assets/admin/icons/rank-math.svg', 'aioseo' => 'assets/admin/logos/aioseo.png', 'tsf' => 'assets/admin/logos/tsf.png', 'yoast' => 'assets/admin/logos/yoast.svg', 'seopress' => 'assets/admin/logos/seopress.svg' )[ $key ] ?? '';
		$logo     = '' !== $logo_file ? ' data-logo="' . esc_url( plugins_url( $logo_file, RANKWEB_DIR . 'rankweb.php' ) ) . '"' : '';
		$sel .= '<option value="' . esc_attr( $key ) . '"' . $logo . selected( $chosen_source, $key, false ) . '>' . esc_html( $name ) . '</option>';
	}
	$sel .= '</select>';
	$kind = '<select id="rankweb-transport-kind" name="kind"><option value="posts"' . selected( $chosen_kind, 'posts', false ) . '>' . esc_html__( 'Posts and pages', 'rankweb' ) . '</option><option value="terms"' . selected( $chosen_kind, 'terms', false ) . '>' . esc_html__( 'Categories and tags (title, description, noindex)', 'rankweb' ) . '</option><option value="users">' . esc_html__( 'Authors (title, description, noindex)', 'rankweb' ) . '</option></select>';
	echo '<div class="rankweb-card">';
	echo rankweb_field( 'rankweb-transport-source', __( 'Copy from', 'rankweb' ), $sel ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo rankweb_field( 'rankweb-transport-kind', __( 'What to copy', 'rankweb' ), $kind ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo rankweb_field( '', __( 'Mode', 'rankweb' ), '<label class="rankweb-check"><input type="checkbox" name="apply" value="1"> ' . esc_html__( 'Write the changes (leave empty for a dry run)', 'rankweb' ) . '</label>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</div><p class="submit">' . rankweb_submit( __( 'Run', 'rankweb' ), 'play', 'primary' ) . '</p></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	// The services named above, with their marks: an owner can put their own logo for each in the Media Library.
	echo rankweb_h( 2, __( 'Sources', 'rankweb' ), 'import' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	$rows = array();
	foreach ( RankWeb_Transport::sources() as $key => $name ) {
		$rows[] = rankweb_logo_row( 'rankmath' === $key ? 'rank-math' : $key, $name );
	}
	echo rankweb_rows( $rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}
