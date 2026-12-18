<?php
/**
 * DirectoryWeb → Import / Export (page=directoryweb-transfer): the structure as JSON, and listings as CSV. Drawn inside the
 * Setup frame (admin/setup-forms.php), whose save and download handlers run the import and the export.
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function directoryweb_page_transfer(): void {
	$types  = directoryweb_schema_types();
	$export = static fn( array $args ) => wp_nonce_url( add_query_arg( array_merge( array( 'action' => 'directoryweb_native_export' ), $args ), admin_url( 'admin-post.php' ) ), 'directoryweb_native_export' );

	echo '<section class="directoryweb-section">' . directoryweb_h( 3, __( 'Export the structure', 'directoryweb' ), 'download' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<p>' . esc_html__( 'Fields, listing types and form mappings as one file, to move to another site. Listings themselves are not in it.', 'directoryweb' ) . '</p>';
	echo '<p>' . directoryweb_btn( __( 'Download the structure', 'directoryweb' ), 'download', array( 'href' => $export( array( 'what' => 'structure' ) ) ) ) . '</p></section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.

	echo '<section class="directoryweb-section">' . directoryweb_h( 3, __( 'Import a structure', 'directoryweb' ), 'upload' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<p>' . esc_html__( 'Paste an exported file. It replaces this site\'s fields, listing types and form mappings.', 'directoryweb' ) . '</p>';
	directoryweb_native_form_open( 'transfer', 'structure' );
	echo '<div class="directoryweb-card">' . directoryweb_field( 'dw-structure', __( 'Structure file contents', 'directoryweb' ), '<textarea class="code" rows="8" id="dw-structure" name="dw_structure"></textarea>' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<p class="submit">' . directoryweb_submit_btn( __( 'Import the structure', 'directoryweb' ), 'upload', 'primary' ) . '</p></form></section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.

	echo '<section class="directoryweb-section">' . directoryweb_h( 3, __( 'Export listings (CSV)', 'directoryweb' ), 'download' ) . '<div class="directoryweb-actions">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	foreach ( $types as $id => $t ) {
		echo directoryweb_btn( sprintf( /* translators: %s: listing type label. */ __( 'Download %s as CSV', 'directoryweb' ), $t['label'] ), 'download', array( 'href' => $export( array( 'what' => 'csv', 'type' => $id ) ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	echo '</div></section>';

	echo '<section class="directoryweb-section">' . directoryweb_h( 3, __( 'Import listings (CSV)', 'directoryweb' ), 'upload' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<p>' . esc_html__( 'The first row names the columns, which are field keys of the chosen listing type. Every row is checked like a form submission. At most 500 rows. Leave "Only check" ticked to see what would happen first.', 'directoryweb' ) . '</p>';
	directoryweb_native_form_open( 'transfer', 'csv', 'multipart/form-data' );
	$sel = '<select id="dw-csv-type" name="dw_csv_type">';
	foreach ( $types as $id => $t ) {
		$sel .= '<option value="' . esc_attr( $id ) . '">' . esc_html( $t['label'] ) . '</option>';
	}
	echo '<div class="directoryweb-card">';
	echo directoryweb_field( 'dw-csv-type', __( 'Listing type', 'directoryweb' ), $sel . '</select>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo directoryweb_field( 'dw-csv-file', __( 'CSV file', 'directoryweb' ), '<input type="file" id="dw-csv-file" name="dw_csv_file" accept=".csv,text/csv">' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo directoryweb_field( 'dw-csv-text', __( 'Or paste the CSV', 'directoryweb' ), '<textarea class="code" rows="6" id="dw-csv-text" name="dw_csv_text"></textarea>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo directoryweb_field( 'dw-csv-status', __( 'New listings are', 'directoryweb' ), '<select id="dw-csv-status" name="dw_csv_status"><option value="pending">' . esc_html__( 'Pending review', 'directoryweb' ) . '</option><option value="draft">' . esc_html__( 'Draft', 'directoryweb' ) . '</option></select>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo directoryweb_field( '', __( 'Only check', 'directoryweb' ), '<label class="directoryweb-check"><input type="checkbox" name="dw_csv_dry" value="1" checked> ' . esc_html__( 'Check every row but create nothing', 'directoryweb' ) . '</label>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</div>';
	echo '<p class="submit">' . directoryweb_submit_btn( __( 'Check or import', 'directoryweb' ), 'check', 'primary' ) . '</p></form></section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}

/** The report of a CSV import, as a card and a list of the problem rows. */
function directoryweb_section_transfer_report( array $r ): void {
	echo '<div class="directoryweb-card">';
	/* translators: 1: rows read, 2: rows that passed, 3: listings created. */
	echo '<p>' . esc_html( sprintf( __( 'Rows read: %1$d. Rows that passed: %2$d. Listings created: %3$d.', 'directoryweb' ), (int) ( $r['rows'] ?? 0 ), (int) ( $r['ok'] ?? 0 ), count( (array) ( $r['created'] ?? array() ) ) ) ) . '</p>';
	if ( ! empty( $r['ignored'] ) ) {
		echo '<p>' . esc_html( __( 'Columns that are not fields of this type were ignored:', 'directoryweb' ) . ' ' . implode( ', ', array_map( 'strval', (array) $r['ignored'] ) ) ) . '</p>';
	}
	if ( ! empty( $r['problems'] ) ) {
		echo '<ul>';
		foreach ( (array) $r['problems'] as $row => $list ) {
			/* translators: %d: row number. */
			echo '<li>' . esc_html( sprintf( __( 'Row %d:', 'directoryweb' ), (int) $row ) . ' ' . implode( ' ', array_map( 'strval', (array) $list ) ) ) . '</li>';
		}
		echo '</ul>';
	}
	echo '</div>';
}

/** The structure as the REST route /config gives it. */
function directoryweb_native_structure(): array {
	return array(
		'fields'   => array_values( directoryweb_schema_fields() ),
		'types'    => array_values( directoryweb_schema_types() ),
		'mappings' => directoryweb_form_mappings(),
	);
}

/** Imports a structure (the same rules as POST directoryweb/v1/config). @return array{0:string,1:string} */
function directoryweb_native_structure_import( string $text ): array {
	$data = json_decode( $text, true );
	if ( ! is_array( $data ) ) {
		return array( 'error', __( 'That is not valid JSON.', 'directoryweb' ) );
	}
	$fields = directoryweb_fields_clean( (array) ( $data['fields'] ?? array() ) );
	if ( ! $fields ) {
		return array( 'error', __( 'That file has no valid fields.', 'directoryweb' ) );
	}
	$types = directoryweb_listing_types_clean( (array) ( $data['types'] ?? array() ), array_keys( $fields ) );
	if ( ! $types ) {
		return array( 'error', __( 'That file has no valid listing types.', 'directoryweb' ) );
	}
	$maps = array();
	foreach ( (array) ( $data['mappings'] ?? array() ) as $m ) {
		$c = is_array( $m ) ? directoryweb_mapping_clean( $m, $types ) : null;
		if ( $c ) {
			$maps[] = $c;
		}
	}
	update_option( DIRECTORYWEB_FIELDS_OPTION, array_values( $fields ), false );
	update_option( DIRECTORYWEB_TYPES_OPTION, array_values( $types ), false );
	update_option( DIRECTORYWEB_MAPPINGS_OPTION, $maps, false );
	/* translators: 1: fields, 2: listing types, 3: mappings. */
	return array( 'success', sprintf( __( 'Imported %1$d fields, %2$d listing types and %3$d mappings.', 'directoryweb' ), count( $fields ), count( $types ), count( $maps ) ) );
}
