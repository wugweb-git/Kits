<?php
/**
 * The frame and the forms of the Setup pages: Listing Types, Schema & Fields, Form Integrations and Import / Export. Each
 * page is its own file (admin/pages/types.php, schema.php, forms.php, transfer.php); this file draws the frame around
 * them, the notice after a save, the hidden fields every form carries, and holds the one save handler and the download
 * handler. The Claims list is on the Claims page (admin/pages/claims.php).
 *
 * The pages print DirectoryWeb's shared components (admin/components.php) and core tables and forms, the same functions the React screens call through REST
 * (schema.php, csv.php, integrations-model.php, directoryweb-shape.php), and every save is a POST through admin-post.php
 * with a nonce and a capability check (manage_options; Claims: manage_directoryweb). No style tag and no inline style; the one script
 * is the small select all / none button of each group on Listing Types.
 *
 * Not built here: the interactive filtering of the Claims list (it shows the status tabs and 20 rows a page), and a drag
 * and drop file box for imports (a file input and a text box).
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The Setup pages drawn in this frame, by screen name. */
function directoryweb_native_screens(): array {
	return array(
		'types'    => __( 'Listing Types', 'directoryweb' ),
		'schema'   => __( 'Schema & Fields', 'directoryweb' ),
		'forms'    => __( 'Form Integrations', 'directoryweb' ),
		'transfer' => __( 'Import / Export', 'directoryweb' ),
	);
}

/**
 * Draws one of the four settings screens.
 *
 * @param string $screen types, schema, forms or transfer.
 */
function directoryweb_native_screen( string $screen ): void {
	$titles = directoryweb_native_screens();
	if ( ! isset( $titles[ $screen ] ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'directoryweb' ), 403 );
	}
	directoryweb_screen_open();
	directoryweb_native_flash( $screen );
	echo directoryweb_h( 2, $titles[ $screen ], directoryweb_tab_icon( $screen ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	switch ( $screen ) {
		case 'types':
			directoryweb_page_types();
			break;
		case 'schema':
			directoryweb_page_schema();
			break;
		case 'forms':
			directoryweb_page_forms();
			break;
		default:
			directoryweb_page_transfer();
	}
	directoryweb_screen_close();
}

/** The notice after a save, and the report of an import, shown once. */
function directoryweb_native_flash( string $screen ): void {
	$done = sanitize_key( wp_unslash( $_GET['dw_done'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which notice to show; nothing is saved here
	$key  = 'directoryweb_native_flash_' . get_current_user_id();
	$flash = get_transient( $key );
	if ( '' === $done || ! is_array( $flash ) || ( $flash['screen'] ?? '' ) !== $screen ) {
		return;
	}
	delete_transient( $key );
	wp_admin_notice( esc_html( (string) ( $flash['message'] ?? '' ) ), array( 'type' => 'error' === ( $flash['tone'] ?? '' ) ? 'error' : 'success', 'dismissible' => true ) );
	if ( ! empty( $flash['report'] ) ) {
		directoryweb_section_transfer_report( (array) $flash['report'] );
	}
}

/**
 * Keeps a message (and an import report) for the next page load, then goes back to the screen.
 *
 * @param string $screen  Screen.
 * @param string $tone    success or error.
 * @param string $message Plain text.
 * @param array  $report  Optional import report.
 */
function directoryweb_native_back( string $screen, string $tone, string $message, array $report = array() ): void {
	set_transient(
		'directoryweb_native_flash_' . get_current_user_id(),
		array(
			'screen'  => $screen,
			'tone'    => $tone,
			'message' => $message,
			'report'  => $report,
		),
		5 * MINUTE_IN_SECONDS
	);
	wp_safe_redirect( add_query_arg( 'dw_done', 'error' === $tone ? 'error' : 'saved', directoryweb_ui_url( $screen ) ) );
	exit;
}

/** The hidden fields every form here carries. */
function directoryweb_native_form_open( string $screen, string $op = '', string $enctype = '' ): void {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( '' !== $enctype ? ' enctype="' . esc_attr( $enctype ) . '"' : '' ) . '>';
	echo '<input type="hidden" name="action" value="directoryweb_native_save">';
	echo '<input type="hidden" name="dw_screen" value="' . esc_attr( $screen ) . '">';
	echo '<input type="hidden" name="dw_op" value="' . esc_attr( $op ) . '">';
	wp_nonce_field( 'directoryweb_native_save_' . $screen );
}

/** The posted array called $name, unslashed (values are sanitised one by one where they are used). */
function directoryweb_native_post_rows( string $name ): array {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the nonce is checked in directoryweb_native_save(); every value is sanitised where it is read.
	$rows = isset( $_POST[ $name ] ) && is_array( $_POST[ $name ] ) ? wp_unslash( $_POST[ $name ] ) : array();
	return array_values( array_filter( $rows, 'is_array' ) );
}

/** A comma or line separated list as trimmed, sanitised items. */
function directoryweb_native_list( $text ): array {
	$out = array();
	foreach ( preg_split( '/[,\r\n]+/', (string) $text ) as $item ) {
		$item = sanitize_text_field( $item );
		if ( '' !== $item ) {
			$out[] = $item;
		}
	}
	return $out;
}

/* ---------- The one save handler, and the download handler ---------- */

add_action(
	'admin_post_directoryweb_native_save',
	static function (): void {
		$screen = sanitize_key( wp_unslash( $_POST['dw_screen'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked just below, once the screen is known
		if ( ! isset( directoryweb_native_screens()[ $screen ] ) ) {
			wp_die( esc_html__( 'Unknown screen.', 'directoryweb' ), 400 );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'directoryweb' ), 403 );
		}
		check_admin_referer( 'directoryweb_native_save_' . $screen );
		$op     = sanitize_key( wp_unslash( $_POST['dw_op'] ?? '' ) );
		$report = array();
		if ( 'schema' === $screen && 'presets' === $op ) {
			$res = directoryweb_native_presets_add();
		} elseif ( 'schema' === $screen ) {
			$res = directoryweb_native_schema_save();
		} elseif ( 'types' === $screen ) {
			$res = directoryweb_native_types_save();
		} elseif ( 'forms' === $screen ) {
			$res = directoryweb_native_forms_save();
		} elseif ( 'structure' === $op ) {
			$res = directoryweb_native_structure_import( (string) wp_unslash( $_POST['dw_structure'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON text, decoded and cleaned field by field
		} else {
			list( $res, $report ) = directoryweb_native_csv_run();
		}
		directoryweb_native_back( $screen, $res[0], $res[1], $report );
	}
);

/** Reads the posted CSV (file or text) and checks or imports it. @return array{0:array{0:string,1:string},1:array} */
function directoryweb_native_csv_run(): array {
	$type = sanitize_key( wp_unslash( $_POST['dw_csv_type'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce was checked by the caller
	$text = '';
	// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- as above; the upload is validated below
	$file = isset( $_FILES['dw_csv_file'] ) && is_array( $_FILES['dw_csv_file'] ) ? $_FILES['dw_csv_file'] : array();
	if ( ! empty( $file['name'] ) ) {
		$tmp = (string) ( $file['tmp_name'] ?? '' );
		$ext = strtolower( pathinfo( sanitize_file_name( (string) $file['name'] ), PATHINFO_EXTENSION ) );
		if ( UPLOAD_ERR_OK !== (int) ( $file['error'] ?? 1 ) || '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			return array( array( 'error', __( 'The file could not be uploaded.', 'directoryweb' ) ), array() );
		}
		if ( ! in_array( $ext, array( 'csv', 'txt' ), true ) || (int) ( $file['size'] ?? 0 ) > 2 * MB_IN_BYTES ) {
			return array( array( 'error', __( 'Use a .csv file of 2 MB or less.', 'directoryweb' ) ), array() );
		}
		$text = (string) file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- an uploaded temporary file
	} else {
		$text = (string) wp_unslash( $_POST['dw_csv_text'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- CSV text, read by the importer and checked per field
	}
	if ( '' === trim( $text ) ) {
		return array( array( 'error', __( 'Choose a CSV file or paste the CSV.', 'directoryweb' ) ), array() );
	}
	if ( wp_check_invalid_utf8( $text ) !== $text ) {
		return array( array( 'error', __( 'The CSV must be UTF-8.', 'directoryweb' ) ), array() );
	}
	$dry    = ! empty( $_POST['dw_csv_dry'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- as above
	$status = 'draft' === sanitize_key( wp_unslash( $_POST['dw_csv_status'] ?? '' ) ) ? 'draft' : 'pending'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- as above
	$report = directoryweb_import_csv( $type, $text, $dry, $status );
	if ( '' !== $report['error'] ) {
		return array( array( 'error', $report['error'] ), $report );
	}
	return array( array( 'success', $dry ? __( 'Checked. Nothing was created.', 'directoryweb' ) : __( 'Import finished.', 'directoryweb' ) ), $report );
}

add_action(
	'admin_post_directoryweb_native_export',
	static function (): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'directoryweb' ), 403 );
		}
		check_admin_referer( 'directoryweb_native_export' );
		$what = sanitize_key( wp_unslash( $_GET['what'] ?? '' ) );
		if ( 'csv' === $what ) {
			$type = sanitize_key( wp_unslash( $_GET['type'] ?? '' ) );
			$csv  = directoryweb_export_csv( $type );
			if ( null === $csv ) {
				wp_die( esc_html__( 'Unknown listing type.', 'directoryweb' ), 404 );
			}
			nocache_headers();
			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="directoryweb-' . sanitize_file_name( $type ) . '.csv"' );
			echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a CSV download, cells are formula-escaped by directoryweb_csv_build()
			exit;
		}
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="directoryweb-schema.json"' );
		echo wp_json_encode( directoryweb_native_structure(), JSON_PRETTY_PRINT ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a JSON download
		exit;
	}
);
