<?php
/**
 * Search data (optional): page and keyword figures from a search tool, through three filters (the handshake in
 * ARCHITECTURE.md). SourceWeb calls no other plugin; whoever has the figures answers the filters.
 *
 * - sourceweb_search_providers: who answers (id and label). Nothing here is shown while no one does.
 * - sourceweb_search_page_metrics( $metrics, $paths, $window ): path => impressions and clicks, windows '28d' and '3m'.
 * - sourceweb_search_keyword_metrics( $metrics, $norms, $window ): keyword => impressions, clicks and position.
 * - sourceweb_search_demand_terms (keyword-suggestions.php) is separate and stays as it was.
 *
 * Several providers: each answer starts from what the earlier ones gave (filter priority order, 10 by default) and adds
 * only what is missing, so the first provider to give a path or keyword wins. The built-in Manual import is the last
 * (priority 100) and fills gaps only: a live provider always wins over pasted rows.
 *
 * Manual import: an administrator pastes or uploads a CSV under SourceWeb, Settings, Search data. It is stored in the
 * option sourceweb_search_manual (autoload off), deleted on uninstall with the data-delete switch.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/search-model.php';

const SOURCEWEB_SEARCH_MANUAL_OPTION = 'sourceweb_search_manual';

/**
 * Who provides search data now: id and label, each once, in the order the filter gave them.
 *
 * @return array<int, array{id: string, label: string}>
 */
function sourceweb_search_providers(): array {
	return sourceweb_search_clean_providers( apply_filters( 'sourceweb_search_providers', array() ) );
}

/** Whether any provider answers: the switch for every column, sort and field that shows search data. */
function sourceweb_search_active(): bool {
	return array() !== sourceweb_search_providers();
}

/**
 * Page figures for paths and a window, cleaned (whole numbers, only the paths asked for). Empty when no provider answers.
 *
 * @param string[] $paths  Paths such as /news/a-story/.
 * @param string   $window '28d' or '3m'.
 * @return array<string, array{impressions: int, clicks: int}>
 */
function sourceweb_search_page_metrics( array $paths, string $window = '28d' ): array {
	$paths = array_values( array_unique( array_filter( array_map( 'strval', $paths ), 'strlen' ) ) );
	if ( ! $paths || ! sourceweb_search_active() ) {
		return array();
	}
	$window = sourceweb_search_window( $window );
	return sourceweb_search_clean_page_metrics( apply_filters( 'sourceweb_search_page_metrics', array(), $paths, $window ), $paths );
}

/**
 * Keyword figures for keywords (normal form) and a window, cleaned. Empty when no provider answers.
 *
 * @param string[] $norms  Keywords as sourceweb_kw_norm() writes them.
 * @param string   $window '28d' or '3m'.
 * @return array<string, array{impressions: int, clicks: int, position: float}>
 */
function sourceweb_search_keyword_metrics( array $norms, string $window = '28d' ): array {
	$norms = array_values( array_unique( array_filter( array_map( 'strval', $norms ), 'strlen' ) ) );
	if ( ! $norms || ! sourceweb_search_active() ) {
		return array();
	}
	$window = sourceweb_search_window( $window );
	return sourceweb_search_clean_keyword_metrics( apply_filters( 'sourceweb_search_keyword_metrics', array(), $norms, $window ), $norms );
}

/**
 * The search paths of posts: post ID => path ('' when it has none).
 *
 * @param int[] $ids Post IDs.
 * @return array<int, string>
 */
function sourceweb_search_post_paths( array $ids ): array {
	$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
	if ( $ids ) {
		_prime_post_caches( $ids, false, false ); // one query for every item, not one per permalink
	}
	$out = array();
	foreach ( $ids as $id ) {
		$out[ $id ] = sourceweb_search_path( (string) get_permalink( $id ) );
	}
	return $out;
}

/* ---------- Manual import: stored figures, and the filters that answer from them ---------- */

/**
 * The stored manual import.
 *
 * @return array{pages: array, keywords: array, pages_at: int, keywords_at: int}
 */
function sourceweb_search_manual(): array {
	$o = get_option( SOURCEWEB_SEARCH_MANUAL_OPTION, array() );
	$o = is_array( $o ) ? $o : array();
	return array(
		'pages'       => is_array( $o['pages'] ?? null ) ? $o['pages'] : array(),
		'keywords'    => is_array( $o['keywords'] ?? null ) ? $o['keywords'] : array(),
		'pages_at'    => (int) ( $o['pages_at'] ?? 0 ),
		'keywords_at' => (int) ( $o['keywords_at'] ?? 0 ),
	);
}

/**
 * Replace the stored pages or keywords with a parsed import, and drop the caches that held the old figures.
 *
 * @param string  $kind 'pages' or 'keywords'.
 * @param array[] $rows Rows from sourceweb_search_csv_parse().
 */
function sourceweb_search_manual_save( string $kind, array $rows ): void {
	$kind        = 'keywords' === $kind ? 'keywords' : 'pages';
	$o           = sourceweb_search_manual();
	$o[ $kind ]  = sourceweb_search_pack( $rows, $kind );
	$o[ $kind . '_at' ] = time();
	update_option( SOURCEWEB_SEARCH_MANUAL_OPTION, $o, false );
	delete_transient( 'sourceweb_sourcing_host_stats' );
}

/** Delete every manually imported row. */
function sourceweb_search_manual_clear(): void {
	delete_option( SOURCEWEB_SEARCH_MANUAL_OPTION );
	delete_transient( 'sourceweb_sourcing_host_stats' );
}

/** Rows stored (pages and keywords, all windows). */
function sourceweb_search_manual_count(): int {
	$o = sourceweb_search_manual();
	return sourceweb_search_pack_count( $o['pages'] ) + sourceweb_search_pack_count( $o['keywords'] );
}

add_filter(
	'sourceweb_search_providers',
	static function ( $providers ) {
		$providers = is_array( $providers ) ? $providers : array();
		if ( sourceweb_search_manual_count() > 0 ) {
			$providers[] = array(
				'id'    => 'manual',
				'label' => __( 'Manual import', 'sourceweb' ),
			);
		}
		return $providers;
	},
	100
);

add_filter(
	'sourceweb_search_page_metrics',
	static fn( $metrics, $paths = array(), $window = '28d' ) => sourceweb_search_pack_fill_pages( $metrics, sourceweb_search_manual()['pages'], (array) $paths, sourceweb_search_window( $window ) ),
	100,
	3
);

add_filter(
	'sourceweb_search_keyword_metrics',
	static fn( $metrics, $norms = array(), $window = '28d' ) => sourceweb_search_pack_fill_keywords( $metrics, sourceweb_search_manual()['keywords'], (array) $norms, sourceweb_search_window( $window ) ),
	100,
	3
);

/* ---------- Settings: the Search data section (administrators only) ---------- */

add_action( 'admin_post_sourceweb_search_import', 'sourceweb_search_handle_import' );
add_action( 'admin_post_sourceweb_search_clear', 'sourceweb_search_handle_clear' );

/**
 * The text of an import: the pasted box, or the uploaded file (checked by wp_handle_upload, read, then deleted at once).
 *
 * @return array{0: string, 1: string} The text, and an error ('' when fine).
 */
function sourceweb_search_import_text(): array {
	$file = isset( $_FILES['sourceweb_search_file'] ) && is_array( $_FILES['sourceweb_search_file'] ) ? $_FILES['sourceweb_search_file'] : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the nonce was checked by sourceweb_scr_guard(); wp_handle_upload() validates the file.
	if ( ! empty( $file['name'] ) && UPLOAD_ERR_NO_FILE !== (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) ) {
		if ( (int) ( $file['size'] ?? 0 ) > SOURCEWEB_SEARCH_MAX_BYTES ) {
			return array( '', __( 'The file is larger than 1 MB.', 'sourceweb' ) );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$moved = wp_handle_upload(
			$file,
			array(
				'test_form' => false,
				'mimes'     => array(
					'csv' => 'text/csv',
					'txt' => 'text/plain',
				),
			)
		);
		if ( ! is_array( $moved ) || ! empty( $moved['error'] ) || empty( $moved['file'] ) ) {
			return array( '', is_array( $moved ) && ! empty( $moved['error'] ) ? (string) $moved['error'] : __( 'The file could not be read.', 'sourceweb' ) );
		}
		$text = (string) file_get_contents( (string) $moved['file'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the local file wp_handle_upload() just stored.
		wp_delete_file( (string) $moved['file'] ); // the upload is not kept
		return array( $text, '' );
	}
	$text = isset( $_POST['sourceweb_search_text'] ) ? (string) wp_unslash( $_POST['sourceweb_search_text'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the nonce was checked by sourceweb_scr_guard(); the strict CSV parser cleans every field.
	return array( $text, '' );
}

/** POST: import page or keyword figures. Administrators only; nonce and capability first. */
function sourceweb_search_handle_import(): void {
	sourceweb_scr_guard( 'sourceweb_search_import', 'manage_options' );
	$kind = 'keywords' === sanitize_key( wp_unslash( $_POST['kind'] ?? '' ) ) ? 'keywords' : 'pages'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by the guard above.
	list( $text, $err ) = sourceweb_search_import_text();
	if ( '' === $err ) {
		$res = sourceweb_search_csv_parse( $text, $kind );
		$err = $res['error'];
	}
	if ( '' !== $err ) {
		/* translators: %s: why the import was refused. */
		sourceweb_scr_back( 'settings', 'error', sprintf( __( 'Nothing was imported. %s', 'sourceweb' ), $err ) );
	}
	sourceweb_search_manual_save( $kind, $res['rows'] );
	if ( function_exists( 'sourceweb_src_log' ) ) {
		sourceweb_src_log( 'settings', 'Search data: imported ' . count( $res['rows'] ) . ' ' . $kind . ' rows' );
	}
	/* translators: %s: number of rows imported. */
	sourceweb_scr_back( 'settings', 'success', sprintf( _n( 'Imported %s row.', 'Imported %s rows.', count( $res['rows'] ), 'sourceweb' ), number_format_i18n( count( $res['rows'] ) ) ) );
}

/** POST: delete every manually imported row. */
function sourceweb_search_handle_clear(): void {
	sourceweb_scr_guard( 'sourceweb_search_clear', 'manage_options' );
	sourceweb_search_manual_clear();
	if ( function_exists( 'sourceweb_src_log' ) ) {
		sourceweb_src_log( 'settings', 'Search data: manual import cleared' );
	}
	sourceweb_scr_back( 'settings', 'success', __( 'The manual search data was cleared.', 'sourceweb' ) );
}

/** "Provided by" line: who answers, or none connected. */
function sourceweb_search_provider_line(): string {
	$names = array_map( static fn( $p ) => $p['label'], sourceweb_search_providers() );
	/* translators: %s: provider names, comma separated. */
	return $names ? sprintf( __( 'Search data: provided by %s.', 'sourceweb' ), implode( ', ', $names ) ) : __( 'Search data: none connected.', 'sourceweb' );
}

/**
 * When a stored kind was last imported, in the site's format.
 *
 * @param int $at Time stamp, 0 for never.
 */
function sourceweb_search_when( int $at ): string {
	return $at > 0 ? wp_date( 'j M Y, g:i a', $at ) : __( 'never', 'sourceweb' );
}

/** The Search data section of Settings (the screen prints the section's heading). */
function sourceweb_section_settings_search_data(): void {
	$m = sourceweb_search_manual();
	echo '<p>' . ( sourceweb_search_active() ? sourceweb_pill( 'success', sourceweb_search_provider_line() ) : sourceweb_pill( 'neutral', sourceweb_search_provider_line() ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the pill escapes its text.
	echo '<p class="sourceweb-help">' . esc_html__( 'With search data, Sources shows a Search value column, and the keyword results and the Keywords list show impressions. Any plugin can provide it; you can also paste a CSV below. A plugin that provides live data wins over pasted rows.', 'sourceweb' ) . '</p>';
	$kinds = array(
		'pages'    => array( __( 'Page figures', 'sourceweb' ), 'path,impressions,clicks,window', '/news/a-story/,1200,34,28d' ),
		'keywords' => array( __( 'Keyword figures', 'sourceweb' ), 'keyword,impressions,clicks,position,window', 'example phrase,900,21,7.4,28d' ),
	);
	foreach ( $kinds as $kind => $def ) {
		$count = sourceweb_search_pack_count( $m[ $kind ] );
		echo sourceweb_h( 3, $def[0], 'upload' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		/* translators: 1: number of rows, 2: date. */
		echo '<p>' . esc_html( sprintf( _n( '%1$s row stored. Last updated: %2$s.', '%1$s rows stored. Last updated: %2$s.', $count, 'sourceweb' ), number_format_i18n( $count ), sourceweb_search_when( (int) $m[ $kind . '_at' ] ) ) ) . '</p>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="sourceweb_search_import"><input type="hidden" name="kind" value="' . esc_attr( $kind ) . '">';
		wp_nonce_field( 'sourceweb_search_import' );
		/* translators: 1: header row, 2: an example row. */
		echo '<p class="sourceweb-help">' . esc_html( sprintf( __( 'First row: %1$s. Then one row each, for example %2$s. Window is 28d or 3m. Up to 5,000 rows and 1 MB. Importing replaces what was stored for these figures.', 'sourceweb' ), $def[1], $def[2] ) ) . '</p>';
		echo sourceweb_field( 'sourceweb-search-text-' . $kind, __( 'Paste CSV', 'sourceweb' ), '<textarea id="sourceweb-search-text-' . esc_attr( $kind ) . '" name="sourceweb_search_text" rows="5" spellcheck="false" autocomplete="off"></textarea>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo sourceweb_field( 'sourceweb-search-file-' . $kind, __( 'Or upload a .csv file', 'sourceweb' ), '<input type="file" id="sourceweb-search-file-' . esc_attr( $kind ) . '" name="sourceweb_search_file" accept=".csv,text/csv,text/plain">' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo sourceweb_actions( sourceweb_btn( __( 'Import', 'sourceweb' ), 'upload', array( 'type' => 'submit', 'variant' => 'primary' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo '</form>';
	}
	if ( sourceweb_search_manual_count() > 0 ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="sourceweb_search_clear">';
		wp_nonce_field( 'sourceweb_search_clear' );
		echo sourceweb_actions( sourceweb_btn( __( 'Clear manual search data', 'sourceweb' ), 'delete', array( 'type' => 'submit', 'variant' => 'danger', 'attrs' => ' data-sourceweb-confirm="' . esc_attr__( 'Clear the pasted search data?', 'sourceweb' ) . '"' ) ) ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
}
