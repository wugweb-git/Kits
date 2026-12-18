<?php
/**
 * The "Silos" view of the Internal links tab: the list of silos and the form to add or change one. Loaded by
 * includes/modules/internal-links/silos.php.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The "Silos" view of RankWeb → Internal links. */
function rankweb_section_links_silos(): void {
	$admin = current_user_can( 'manage_options' );
	$base  = admin_url( 'admin.php?page=rankweb-links&view=silos' );
	$d     = rankweb_silo_data();
	$edit  = isset( $_GET['silo'] ) ? sanitize_text_field( wp_unslash( $_GET['silo'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- shows a form, changes nothing.
	if ( isset( $_GET['saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- only a notice.
		wp_admin_notice( esc_html__( 'Silo saved.', 'rankweb' ), array( 'type' => 'success' ) );
	}
	if ( isset( $_GET['deleted'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- only a notice.
		wp_admin_notice( esc_html__( 'Silo deleted. No item was changed.', 'rankweb' ), array( 'type' => 'success' ) );
	}
	$err = get_transient( 'rankweb_silo_error_' . get_current_user_id() );
	if ( is_string( $err ) && '' !== $err ) {
		delete_transient( 'rankweb_silo_error_' . get_current_user_id() );
		wp_admin_notice( esc_html( $err ), array( 'type' => 'error' ) );
	}
	echo '<p>' . esc_html__( 'A silo is one hub item and its supporting items. Supporting items link to the hub and to each other; an item in one silo links to another silo\'s hub only. An item is in one silo only.', 'rankweb' ) . '</p>';
	if ( $admin ) {
		echo '<p>' . rankweb_btn( __( 'Add a silo', 'rankweb' ), 'add', array( 'href' => add_query_arg( 'silo', 'new', $base ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	if ( '' !== $edit && $admin && ( 'new' === $edit || isset( $d['silos'][ (int) $edit ] ) ) ) {
		rankweb_silo_form( 'new' === $edit ? 0 : (int) $edit, $d, $base );
	}
	$labels = array(
		'virtual' => __( 'Virtual: each links to the hub and the others', 'rankweb' ),
		'circle'  => __( 'Circle: each links to the next and back to the hub', 'rankweb' ),
	);
	$cells  = array();
	foreach ( $d['silos'] as $sid => $s ) {
		$c     = rankweb_silo_checks( $s );
		$notes = array();
		if ( $c['few'] ) {
			/* translators: 1: items in the silo, 2: fewest items. */
			$notes[] = esc_html( sprintf( __( 'Only %1$s items; at least %2$s are better.', 'rankweb' ), number_format_i18n( $c['few'] ), number_format_i18n( (int) RANKWEB_SILO_MIN ) ) );
		}
		if ( $c['deep'] ) {
			/* translators: 1: item IDs, 2: most folders deep. */
			$notes[] = esc_html( sprintf( __( 'Deeper than %2$s folders: %1$s.', 'rankweb' ), implode( ', ', $c['deep'] ), number_format_i18n( (int) RANKWEB_SILO_DEPTH ) ) );
		}
		$cells[] = array(
			'name'  => ( $admin ? '<a href="' . esc_url( add_query_arg( 'silo', $sid, $base ) ) . '">' . esc_html( $s['name'] ) . '</a>' : esc_html( $s['name'] ) ),
			'hub'   => esc_html( rankweb_silo_item_label( $s['hub'] ) ),
			'mode'  => esc_html( $labels[ $s['mode'] ] ?? $s['mode'] ),
			'items' => esc_html( number_format_i18n( count( $s['items'] ) ) ),
			'check' => implode( '<br>', $notes ),
		);
	}
	rankweb_seo_extras_simple_table(
		'rankweb-silos',
		array(
			'name'  => __( 'Silo', 'rankweb' ),
			'hub'   => __( 'Hub', 'rankweb' ),
			'mode'  => __( 'Mode', 'rankweb' ),
			'items' => __( 'Supporting items', 'rankweb' ),
			'check' => __( 'Address checks', 'rankweb' ),
		),
		$cells,
		array(
			'primary' => 'name',
			'empty'   => __( 'No silos yet.', 'rankweb' ),
		)
	);
}

/**
 * The form to add or change a silo.
 *
 * @param int    $id   Silo ID, 0 for a new one.
 * @param array  $d    rankweb_silo_data().
 * @param string $base The Silos view address.
 */
function rankweb_silo_form( int $id, array $d, string $base ): void {
	$s = $d['silos'][ $id ] ?? array(
		'name'  => '',
		'hub'   => 0,
		'mode'  => 'virtual',
		'items' => array(),
	);
	echo '<h2>' . esc_html( $id ? __( 'Change the silo', 'rankweb' ) : __( 'Add a silo', 'rankweb' ) ) . '</h2>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="rankweb_silo_save"><input type="hidden" name="silo" value="' . esc_attr( (string) $id ) . '">';
	wp_nonce_field( 'rankweb_silo_save' );
	echo '<div class="rankweb-card">';
	echo rankweb_field( 'rankweb-silo-name', __( 'Name', 'rankweb' ), '<input type="text" id="rankweb-silo-name" name="name" maxlength="120" value="' . esc_attr( $s['name'] ) . '">' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo rankweb_field( 'rankweb-silo-hub', __( 'Hub item ID', 'rankweb' ), '<input type="number" id="rankweb-silo-hub" name="hub" min="1" value="' . esc_attr( $s['hub'] ? (string) $s['hub'] : '' ) . '">', $s['hub'] ? rankweb_silo_item_label( $s['hub'] ) : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo rankweb_field( 'rankweb-silo-mode', __( 'Mode', 'rankweb' ), '<select id="rankweb-silo-mode" name="mode"><option value="virtual"' . selected( $s['mode'], 'virtual', false ) . '>' . esc_html__( 'Virtual: each links to the hub and the others', 'rankweb' ) . '</option><option value="circle"' . selected( $s['mode'], 'circle', false ) . '>' . esc_html__( 'Circle: each links to the next and back to the hub', 'rankweb' ) . '</option></select>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	$hint = __( 'One item ID per line, in the order of the circle. Published items with their own page only.', 'rankweb' );
	if ( $s['items'] ) {
		$hint .= ' ' . implode( ' · ', array_map( 'rankweb_silo_item_label', array_slice( $s['items'], 0, 30 ) ) ) . ( count( $s['items'] ) > 30 ? '…' : '' );
	}
	echo rankweb_field( 'rankweb-silo-items', __( 'Supporting item IDs', 'rankweb' ), '<textarea id="rankweb-silo-items" name="items" rows="8">' . esc_textarea( implode( "\n", $s['items'] ) ) . '</textarea>', $hint ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</div><p class="submit">' . rankweb_submit( __( 'Save the silo', 'rankweb' ), 'save', 'primary' ) . ' ' . rankweb_btn( __( 'Cancel', 'rankweb' ), 'x', array( 'href' => $base ) ) . '</p></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	if ( $id ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="rankweb_silo_delete"><input type="hidden" name="silo" value="' . esc_attr( (string) $id ) . '">';
		wp_nonce_field( 'rankweb_silo_delete' );
		echo '<p class="description">' . esc_html__( 'Deleting a silo removes its settings only. No item is changed or deleted.', 'rankweb' ) . '</p>';
		echo '<p class="submit">' . rankweb_submit( __( 'Delete this silo', 'rankweb' ), 'delete', 'danger' ) . '</p></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
}
