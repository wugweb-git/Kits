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
 * (admin.php?page=directoryweb-place-intros, manage_options; admin/pages/place-intros.php) or with `wp directoryweb-place-intro`.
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

/** A place's name as the Place intros page and WP-CLI show it: "Mumbai, Maharashtra" or "Kerala". */
function directoryweb_place_intro_label( $place ): string {
	return 'district' === $place->kind ? $place->name . ', ' . directoryweb_place_state( $place->state )->name : $place->name;
}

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
