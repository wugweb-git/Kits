<?php
/**
 * Place intros: a short paragraph on a Directory state or district page, under the page's fixed intro line
 * (directoryweb_directory_intro()). On place pages the meta and share description come from rankweb_seo_dir_description() (RankWeb).
 *
 * Kept in the option directoryweb_place_intros, one entry per place, keyed by kind and LGD code, because states and districts
 * have separate code lists ("state:27", "district:519"; Delhi is a state page):
 *   {text, sources (list of URLs), checked (Y-m-d)}
 * The text is plain words with links (<a href> only). Sources and the checked date are for the editor; the page shows
 * only the text. An entry with no text is removed, and a place with no entry shows nothing.
 *
 * Shown on page 1 of a place view with no filter (type, service, name, Claimed or Verified). Edited on DirectoryWeb → Place intros
 * (admin.php?page=directoryweb-place-intros, manage_options) or with `wp directoryweb-place-intro`.
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const DIRECTORYWEB_PLACE_INTROS      = 'directoryweb_place_intros';
const DIRECTORYWEB_PLACE_INTROS_PAGE = 'directoryweb-place-intros';
const DIRECTORYWEB_PLACE_INTRO_MAX   = 1000; // characters of visible text: a short paragraph, not an article
const DIRECTORYWEB_PLACE_INTRO_SRCS  = 10;

/* ---------- Store ---------- */

/** The entry key of a place: "state:{code}" or "district:{code}". */
function directoryweb_place_intro_key( $place ): string {
	return ( 'district' === $place->kind ? 'district' : 'state' ) . ':' . (int) $place->code;
}

/** The place an entry key names, or null when the key is not a state or district in the LGD file. */
function directoryweb_place_intro_place_of( $key ) {
	if ( ! is_string( $key ) || ! preg_match( '/^(state|district):(\d{1,6})$/', $key, $m ) ) {
		return null;
	}
	$place = 'state' === $m[1] ? directoryweb_place_state( (int) $m[2] ) : directoryweb_place_district( (int) $m[2] );
	return $place && $m[1] === $place->kind ? $place : null;
}

/** Every stored entry, key => {text, sources, checked}. */
function directoryweb_place_intros(): array {
	$all = get_option( DIRECTORYWEB_PLACE_INTROS, array() );
	return is_array( $all ) ? $all : array();
}

/** One place's entry ({text, sources, checked}), or an empty array. */
function directoryweb_place_intro( $place ): array {
	$all = directoryweb_place_intros();
	$e   = $all[ directoryweb_place_intro_key( $place ) ] ?? array();
	return is_array( $e ) && '' !== trim( (string) ( $e['text'] ?? '' ) ) ? $e : array();
}

/** The text with links only (<a href>); every other tag is removed. */
function directoryweb_place_intro_kses( $text ): string {
	return wp_kses( (string) $text, array( 'a' => array( 'href' => true ) ) );
}

/**
 * A clean entry from raw input, or a WP_Error.
 *
 * @param string       $text    Text (links allowed).
 * @param string|array $sources URLs, a list or one per line.
 * @param string       $checked Date, Y-m-d or ''.
 * @return array|WP_Error {text, sources, checked}; text '' means "remove".
 */
function directoryweb_place_intro_clean( $text, $sources, $checked ) {
	$text = (string) $text;
	$flat = '' === wp_check_invalid_utf8( $text ) ? null : preg_replace( '/\s+/u', ' ', force_balance_tags( directoryweb_place_intro_kses( $text ) ) ); // one paragraph, every link closed
	if ( null === $flat && '' !== trim( $text ) ) { // a stray byte (text pasted from another encoding) must not turn a save into a removal
		return new WP_Error( 'directoryweb_place_intro_utf8', __( 'The intro has characters that are not text (often from a paste). Type them again. Nothing was saved.', 'directoryweb' ) );
	}
	$text = trim( (string) $flat );
	if ( mb_strlen( html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' ) ) > DIRECTORYWEB_PLACE_INTRO_MAX ) {
		/* translators: %d: number of characters. */
		return new WP_Error( 'directoryweb_place_intro_long', sprintf( __( 'The intro is longer than %d characters. Nothing was saved.', 'directoryweb' ), DIRECTORYWEB_PLACE_INTRO_MAX ) );
	}
	$list = is_array( $sources ) ? $sources : preg_split( '/[\r\n]+/', (string) $sources );
	$urls = array();
	foreach ( $list as $u ) {
		$u = esc_url_raw( trim( (string) $u ), array( 'http', 'https' ) );
		if ( '' !== $u && ! in_array( $u, $urls, true ) ) {
			$urls[] = $u;
		}
	}
	$checked = trim( (string) $checked );
	if ( '' !== $checked ) {
		$d = DateTime::createFromFormat( '!Y-m-d', $checked );
		if ( ! $d || $d->format( 'Y-m-d' ) !== $checked ) {
			return new WP_Error( 'directoryweb_place_intro_date', __( 'The checked date is not a date (YYYY-MM-DD). Nothing was saved.', 'directoryweb' ) );
		}
	}
	return array(
		'text'    => $text,
		'sources' => array_slice( $urls, 0, DIRECTORYWEB_PLACE_INTRO_SRCS ),
		'checked' => $checked,
	);
}

/**
 * Store a clean entry for a key; an entry with no text removes the key.
 *
 * @param string $key   Entry key (directoryweb_place_intro_key()).
 * @param array  $entry Clean entry (directoryweb_place_intro_clean()).
 * @return bool False when the key is not a place.
 */
function directoryweb_place_intro_store( $key, array $entry ): bool {
	if ( ! directoryweb_place_intro_place_of( $key ) ) {
		return false;
	}
	$all = directoryweb_place_intros();
	if ( '' === (string) ( $entry['text'] ?? '' ) ) {
		unset( $all[ $key ] );
	} else {
		$all[ $key ] = $entry;
	}
	ksort( $all, SORT_NATURAL );
	update_option( DIRECTORYWEB_PLACE_INTROS, $all, false ); // read only on place pages and this screen
	do_action( 'litespeed_purge_url', directoryweb_directory_url( directoryweb_place_intro_place_of( $key )->slug ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- another plugin's or core's hook, only invoked here (the page shows the change now, not when its cached copy runs out)
	return true;
}

/* ---------- Page ---------- */

/** The place whose page shows its intro on this request (page 1, no type, service, name, Claimed or Verified filter), or null. */
function directoryweb_place_intro_place() {
	if ( ! directoryweb_is_directory_view() || get_query_var( 'directoryweb_dir_type' ) || directoryweb_request_tags() || ! empty( $_GET['q'] ) || ! empty( $_GET['verified'] ) || ! empty( $_GET['gov'] ) || (int) get_query_var( 'paged' ) > 1 ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only: is the list filtered (paged > 1: page 2 on, as Core's directoryweb_hub_page())
		return null;
	}
	return directoryweb_current_place();
}

/** The intro paragraph for the current place page, or ''. */
function directoryweb_place_intro_html(): string {
	$place = directoryweb_place_intro_place();
	$entry = $place ? directoryweb_place_intro( $place ) : array();
	if ( ! $entry ) {
		return '';
	}
	directoryweb_use_style( 'directoryweb-front' );
	return '<p class="directoryweb-section-desc">' . directoryweb_place_intro_kses( $entry['text'] ) . '</p>';
}

/* ---------- DirectoryWeb → Place intros ---------- */

add_action(
	'admin_menu',
	function () {
		add_submenu_page( DIRECTORYWEB_PAGE, __( 'Place intros', 'directoryweb' ), __( 'Place intros', 'directoryweb' ), 'manage_options', DIRECTORYWEB_PLACE_INTROS_PAGE, 'directoryweb_place_intros_page' );
	},
	11 // after DirectoryWeb's own menu (directoryweb-ui.php)
);

/** The screen's address, with extra query args. */
function directoryweb_place_intros_url( array $args = array() ): string {
	return add_query_arg( array_merge( array( 'page' => DIRECTORYWEB_PLACE_INTROS_PAGE ), $args ), admin_url( 'admin.php' ) );
}

/** A place's name as the screen shows it: "Mumbai, Maharashtra" or "Kerala". */
function directoryweb_place_intro_label( $place ): string {
	return 'district' === $place->kind ? $place->name . ', ' . directoryweb_place_state( $place->state )->name : $place->name;
}

/** The screen: the stored intros and a place picker, or one place's form. */
function directoryweb_place_intros_page(): void {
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
		directoryweb_place_intro_form( $place );
	} else {
		directoryweb_place_intros_list();
	}
	directoryweb_screen_close();
}

/** The stored intros as a table with its toolbar, and the picker that opens a place's form. */
function directoryweb_place_intros_list(): void {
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
function directoryweb_place_intro_form( $place ): void {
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

/* ---------- WP-CLI ---------- */

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	/**
	 * Place intros on Directory state and district pages.
	 *
	 *     wp directoryweb-place-intro list
	 *     wp directoryweb-place-intro get district:519
	 *     wp directoryweb-place-intro set district:519 --text="…" [--sources="https://a https://b"] [--checked=2026-11-12]
	 *     wp directoryweb-place-intro delete district:519
	 */
	WP_CLI::add_command(
		'directoryweb-place-intro',
		function ( $args, $assoc ) {
			$cmd = $args[0] ?? 'list';
			if ( 'list' === $cmd ) {
				foreach ( directoryweb_place_intros() as $k => $e ) {
					$p = directoryweb_place_intro_place_of( (string) $k );
					WP_CLI::line( $k . "\t" . ( $p ? directoryweb_place_intro_label( $p ) : '?' ) . "\t" . ( $e['checked'] ?? '' ) . "\t" . wp_trim_words( wp_strip_all_tags( (string) ( $e['text'] ?? '' ) ), 12 ) );
				}
				return;
			}
			$key = (string) ( $args[1] ?? '' );
			if ( ! directoryweb_place_intro_place_of( $key ) ) {
				WP_CLI::error( 'Give a place as state:{code} or district:{code} (the codes of the places file).' );
			}
			if ( 'get' === $cmd ) {
				WP_CLI::line( (string) wp_json_encode( directoryweb_place_intros()[ $key ] ?? null, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
				return;
			}
			if ( 'delete' === $cmd ) {
				directoryweb_place_intro_store( $key, array( 'text' => '' ) );
				WP_CLI::success( 'Removed ' . $key . '.' );
				return;
			}
			if ( 'set' !== $cmd ) {
				WP_CLI::error( 'Use list, get, set or delete.' );
			}
			$entry = directoryweb_place_intro_clean( (string) ( $assoc['text'] ?? '' ), preg_split( '/\s+/', trim( (string) ( $assoc['sources'] ?? '' ) ) ), (string) ( $assoc['checked'] ?? '' ) );
			if ( is_wp_error( $entry ) ) {
				WP_CLI::error( $entry->get_error_message() );
			}
			directoryweb_place_intro_store( $key, $entry );
			WP_CLI::success( ( '' === $entry['text'] ? 'Removed ' : 'Saved ' ) . $key . '.' );
		}
	);
}
