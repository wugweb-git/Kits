<?php
/**
 * DirectoryWeb → Setup → Place intros (admin.php?page=directoryweb-place-intros, manage_options): the stored intros
 * with a place picker, one place's form, and its save. The intros themselves (store, rules, the text on the page, WP-CLI)
 * are includes/directory/place-intros.php.
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'admin_menu',
	function () {
		add_submenu_page( DIRECTORYWEB_PAGE, __( 'Place intros', 'directoryweb' ), __( 'Place intros', 'directoryweb' ), 'manage_options', DIRECTORYWEB_PLACE_INTROS_PAGE, 'directoryweb_page_place_intros' );
	},
	11 // after DirectoryWeb's own menu (admin/menu.php)
);

/** The screen's address, with extra query args. */
function directoryweb_place_intros_url( array $args = array() ): string {
	return add_query_arg( array_merge( array( 'page' => DIRECTORYWEB_PLACE_INTROS_PAGE ), $args ), admin_url( 'admin.php' ) );
}

/** The screen: the stored intros and a place picker, or one place's form. */
function directoryweb_page_place_intros(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'directoryweb' ), 403 );
	}
	$key   = sanitize_text_field( wp_unslash( $_GET['place'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which form to show; saving checks its own nonce
	$place = '' !== $key ? directoryweb_place_intro_place_of( $key ) : null;
	$msg   = sanitize_key( wp_unslash( $_GET['directoryweb_msg'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the notice after a save
	directoryweb_screen_open();
	$notices = array(
		'saved'   => array( 'success', __( 'Intro saved.', 'directoryweb' ) ),
		'removed' => array( 'success', __( 'Intro removed. The page shows only its usual line.', 'directoryweb' ) ),
		'long'    => array( 'error', sprintf( /* translators: %d: number of characters. */ __( 'The intro is longer than %d characters. Nothing was saved.', 'directoryweb' ), DIRECTORYWEB_PLACE_INTRO_MAX ) ),
		'date'    => array( 'error', __( 'The checked date is not a date (YYYY-MM-DD). Nothing was saved.', 'directoryweb' ) ),
		'utf8'    => array( 'error', __( 'The intro has characters that are not text (often from a paste). Type them again. Nothing was saved.', 'directoryweb' ) ),
	);
	if ( isset( $notices[ $msg ] ) ) {
		wp_admin_notice( esc_html( $notices[ $msg ][1] ), array( 'type' => $notices[ $msg ][0], 'dismissible' => true ) );
	}
	if ( '' !== $key && ! $place ) {
		wp_admin_notice( esc_html__( 'That place is not in the list of states and districts.', 'directoryweb' ), array( 'type' => 'error' ) );
	}
	echo directoryweb_h( 2, __( 'Place intros', 'directoryweb' ), 'map-pin' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	if ( $place ) {
		directoryweb_section_place_intros_form( $place );
	} else {
		directoryweb_section_place_intros_list();
	}
	directoryweb_screen_close();
}

/** The stored intros as a table with its toolbar, and the picker that opens a place's form. */
function directoryweb_section_place_intros_list(): void {
	echo '<p>' . esc_html__( 'A short paragraph under the usual line on a state or district page of the Directory, on its first page only. A place with no intro shows only its usual line.', 'directoryweb' ) . '</p>';
	$pick = '<select id="directoryweb-pi-place" name="place"><optgroup label="' . esc_attr__( 'States and union territories', 'directoryweb' ) . '">';
	foreach ( directoryweb_place_states() as $s ) {
		$pick .= '<option value="' . esc_attr( directoryweb_place_intro_key( $s ) ) . '">' . esc_html( $s->name ) . '</option>';
	}
	$pick .= '</optgroup>';
	foreach ( directoryweb_place_states() as $s ) {
		$pick .= '<optgroup label="' . esc_attr( $s->name ) . '">';
		foreach ( directoryweb_place_districts( $s->code ) as $d ) {
			$pick .= '<option value="' . esc_attr( directoryweb_place_intro_key( $d ) ) . '">' . esc_html( $d->name ) . '</option>';
		}
		$pick .= '</optgroup>';
	}
	$pick .= '</select>';
	echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="directoryweb-card">';
	echo directoryweb_field( 'directoryweb-pi-place', __( 'Place', 'directoryweb' ), $pick ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<input type="hidden" name="page" value="' . esc_attr( DIRECTORYWEB_PLACE_INTROS_PAGE ) . '">';
	echo '<p class="submit">' . directoryweb_submit_btn( __( 'Write or edit', 'directoryweb' ), 'pen-line', 'primary', '' ) . '</p></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.

	$all  = array();
	$hay  = array();
	foreach ( directoryweb_place_intros() as $k => $e ) {
		$p = directoryweb_place_intro_place_of( (string) $k );
		if ( ! $p || ! is_array( $e ) ) {
			continue;
		}
		$text  = wp_strip_all_tags( (string) ( $e['text'] ?? '' ) );
		$all[] = array( $k, $p, $e, $text );
		$hay[] = directoryweb_place_intro_label( $p ) . ' ' . $text;
	}
	echo directoryweb_h( 3, __( 'Intros on the site', 'directoryweb' ), 'map-pin' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	$w = directoryweb_list_window( $hay, 20 );
	directoryweb_list_toolbar( $w, __( 'Search intros', 'directoryweb' ), 'directoryweb-pi-s', array( 'page' => DIRECTORYWEB_PLACE_INTROS_PAGE ) );
	$rows = array();
	foreach ( $all as $i => $row ) {
		if ( empty( $w['show'][ $i ] ) ) {
			continue;
		}
		list( $k, $p, $e, $text ) = $row;
		$label  = directoryweb_place_intro_label( $p );
		$rows[] = array(
			'place'   => '<strong>' . esc_html( $label ) . '</strong>',
			'kind'    => esc_html( 'district' === $p->kind ? __( 'District', 'directoryweb' ) : __( 'State', 'directoryweb' ) ),
			'text'    => esc_html( wp_trim_words( $text, 24 ) ),
			'sources' => esc_html( number_format_i18n( count( (array) ( $e['sources'] ?? array() ) ) ) ),
			'checked' => esc_html( (string) ( $e['checked'] ?? '' ) ),
			'actions' => '<span class="directoryweb-btn-group">' . directoryweb_btn( __( 'Edit', 'directoryweb' ), 'edit', array( 'href' => directoryweb_place_intros_url( array( 'place' => $k ) ), 'size' => 'sm', 'aria_label' => sprintf( /* translators: %s: place name. */ __( 'Edit the intro of %s', 'directoryweb' ), $label ) ) ) . directoryweb_btn( __( 'View page', 'directoryweb' ), 'external-link', array( 'href' => directoryweb_directory_url( $p->slug ), 'size' => 'sm', 'aria_label' => sprintf( /* translators: %s: place name. */ __( 'View the page of %s', 'directoryweb' ), $label ) ) ) . '</span>',
		);
	}
	if ( ! $rows ) {
		echo directoryweb_state( 'empty', '' !== $w['s'] ? __( 'No intro matches that search', 'directoryweb' ) : __( 'No place has an intro yet', 'directoryweb' ), __( 'Pick a place above and write its first intro.', 'directoryweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		return;
	}
	directoryweb_simple_table(
		'directoryweb-place-intros',
		array(
			'place'   => esc_html__( 'Place', 'directoryweb' ),
			'kind'    => esc_html__( 'Kind', 'directoryweb' ),
			'text'    => esc_html__( 'Intro', 'directoryweb' ),
			'sources' => esc_html__( 'Sources', 'directoryweb' ),
			'checked' => esc_html__( 'Checked', 'directoryweb' ),
			'actions' => '<span class="screen-reader-text">' . esc_html__( 'Actions', 'directoryweb' ) . '</span>',
		),
		$rows,
		array( 'empty' => __( 'No place has an intro yet.', 'directoryweb' ) )
	);
}

/** One place's form (label and field rows). */
function directoryweb_section_place_intros_form( $place ): void {
	$key   = directoryweb_place_intro_key( $place );
	$entry = directoryweb_place_intros()[ $key ] ?? array();
	$entry = is_array( $entry ) ? $entry : array();
	$draft = get_transient( 'directoryweb_place_intro_draft_' . get_current_user_id() );
	if ( is_array( $draft ) && ( $draft['key'] ?? '' ) === $key ) { // after a save that was refused: what the editor typed
		delete_transient( 'directoryweb_place_intro_draft_' . get_current_user_id() );
		$entry = $draft;
	}
	echo directoryweb_h( 3, directoryweb_place_intro_label( $place ), 'map-pin' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<div class="directoryweb-actions">' . directoryweb_btn( __( 'All place intros', 'directoryweb' ), 'chevron-left', array( 'href' => directoryweb_place_intros_url(), 'size' => 'sm' ) ) . directoryweb_btn( __( 'View page', 'directoryweb' ), 'external-link', array( 'href' => directoryweb_directory_url( $place->slug ), 'size' => 'sm' ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	echo '<input type="hidden" name="action" value="directoryweb_place_intro_save"><input type="hidden" name="place" value="' . esc_attr( $key ) . '">';
	wp_nonce_field( 'directoryweb_place_intro_save_' . $key );
	echo '<div class="directoryweb-card">';
	/* translators: %d: number of characters. */
	echo directoryweb_field( 'directoryweb-pi-text', __( 'Intro', 'directoryweb' ), '<textarea id="directoryweb-pi-text" name="directoryweb_text" rows="6">' . esc_textarea( (string) ( $entry['text'] ?? '' ) ) . '</textarea>', sprintf( __( 'One short paragraph, up to %d characters. Links as <a href="https://…">words</a>; no other formatting. Leave empty to remove the intro.', 'directoryweb' ), DIRECTORYWEB_PLACE_INTRO_MAX ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	/* translators: %d: number of addresses. */
	echo directoryweb_field( 'directoryweb-pi-src', __( 'Sources', 'directoryweb' ), '<textarea id="directoryweb-pi-src" name="directoryweb_sources" rows="4" class="code">' . esc_textarea( implode( "\n", (array) ( $entry['sources'] ?? array() ) ) ) . '</textarea>', sprintf( __( 'Where the facts come from, one address per line (up to %d). Kept for editors; not shown on the page.', 'directoryweb' ), DIRECTORYWEB_PLACE_INTRO_SRCS ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo directoryweb_field( 'directoryweb-pi-checked', __( 'Checked', 'directoryweb' ), '<input type="date" id="directoryweb-pi-checked" name="directoryweb_checked" value="' . esc_attr( (string) ( $entry['checked'] ?? '' ) ) . '">', __( 'The day the facts were last checked against the sources.', 'directoryweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</div>';
	echo '<p class="submit">' . directoryweb_submit_btn( __( 'Save intro', 'directoryweb' ), 'save', 'primary' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form>';
}

add_action(
	'admin_post_directoryweb_place_intro_save',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'directoryweb' ), 403 );
		}
		$key = sanitize_text_field( wp_unslash( $_POST['place'] ?? '' ) );
		check_admin_referer( 'directoryweb_place_intro_save_' . $key );
		if ( ! directoryweb_place_intro_place_of( $key ) ) {
			wp_die( esc_html__( 'That place is not in the list of states and districts.', 'directoryweb' ), 400 );
		}
		$entry = directoryweb_place_intro_clean(
			wp_unslash( $_POST['directoryweb_text'] ?? '' ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- kept to links by directoryweb_place_intro_clean() (wp_kses)
			sanitize_textarea_field( wp_unslash( $_POST['directoryweb_sources'] ?? '' ) ),
			sanitize_text_field( wp_unslash( $_POST['directoryweb_checked'] ?? '' ) )
		);
		if ( is_wp_error( $entry ) ) {
			$msg = array(
				'directoryweb_place_intro_long' => 'long',
				'directoryweb_place_intro_utf8' => 'utf8',
			)[ $entry->get_error_code() ] ?? 'date';
			set_transient(
				'directoryweb_place_intro_draft_' . get_current_user_id(),
				array(
					'key'     => $key,
					'text'    => directoryweb_place_intro_kses( wp_unslash( $_POST['directoryweb_text'] ?? '' ) ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- kept to links by wp_kses
					'sources' => array_filter( array_map( 'esc_url_raw', preg_split( '/[\r\n]+/', sanitize_textarea_field( wp_unslash( $_POST['directoryweb_sources'] ?? '' ) ) ) ) ),
					'checked' => sanitize_text_field( wp_unslash( $_POST['directoryweb_checked'] ?? '' ) ),
				),
				10 * MINUTE_IN_SECONDS
			); // the form shows what was typed again, not the stored text
		} else {
			directoryweb_place_intro_store( $key, $entry );
			$msg = '' === $entry['text'] ? 'removed' : 'saved';
		}
		wp_safe_redirect(
			directoryweb_place_intros_url(
				array(
					'place'  => $key,
					'directoryweb_msg' => $msg,
				)
			)
		);
		exit;
	}
);
