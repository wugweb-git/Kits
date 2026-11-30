<?php
/**
 * DirectoryWeb → Setup → Schema & Fields (page=directoryweb-schema): the fields every listing type chooses from, and the
 * presets library. Drawn inside the Setup frame (admin/setup-forms.php), which also saves it.
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function directoryweb_page_schema(): void {
	$saved  = array_values( directoryweb_schema_fields() );
	$fields = $saved;
	$hay    = array_map( static fn( $f ) => $f['key'] . ' ' . $f['label'] . ' ' . $f['group'] . ' ' . $f['type'], $saved );
	$w      = directoryweb_list_window( $hay, 20 );
	for ( $i = 0; $i < 3; $i++ ) {
		$fields[] = array(
			'key'      => '',
			'label'    => '',
			'group'    => '',
			'type'     => 'text',
			'required' => false,
			'help'     => '',
			'options'  => array(),
			'min'      => null,
			'max'      => null,
			'pattern'  => '',
		);
	}
	echo '<p>' . esc_html__( 'The fields every listing type draws from. A key is letters, numbers and underscores. A choice field needs choices, separated by commas. Tick Remove to drop a field; the stored values on listings are not deleted. The three empty rows at the end add new fields.', 'directoryweb' ) . '</p>';
	directoryweb_list_toolbar( $w, __( 'Search fields', 'directoryweb' ), 'directoryweb-schema-s', array( 'page' => 'directoryweb-schema' ) );
	directoryweb_native_form_open( 'schema' );
	echo '<table class="wp-list-table widefat striped directoryweb-edit-table"><thead><tr>';
	foreach ( array( __( 'Key', 'directoryweb' ), __( 'Label', 'directoryweb' ), __( 'Group', 'directoryweb' ), __( 'Type', 'directoryweb' ), __( 'Required', 'directoryweb' ), __( 'Choices', 'directoryweb' ), __( 'Help', 'directoryweb' ), __( 'Min', 'directoryweb' ), __( 'Max', 'directoryweb' ), __( 'Pattern', 'directoryweb' ), __( 'Remove', 'directoryweb' ) ) as $th ) {
		echo '<th scope="col">' . esc_html( $th ) . '</th>';
	}
	echo '</tr></thead><tbody>';
	foreach ( $fields as $n => $f ) {
		$existing = '' !== $f['key'];
		$p        = 'fields[' . $n . ']';
		// A row that is not on this page of the list stays in the form, hidden, so saving never drops a field.
		echo '<tr' . ( $existing && empty( $w['show'][ $n ] ) ? ' hidden' : '' ) . '>';
		echo '<td><label class="screen-reader-text" for="dw-f-key-' . (int) $n . '">' . esc_html__( 'Key', 'directoryweb' ) . '</label><input type="text" class="code" id="dw-f-key-' . (int) $n . '" name="' . esc_attr( $p ) . '[key]" value="' . esc_attr( $f['key'] ) . '"' . ( $existing ? ' readonly' : '' ) . '></td>';
		echo '<td><label class="screen-reader-text" for="dw-f-label-' . (int) $n . '">' . esc_html__( 'Label', 'directoryweb' ) . '</label><input type="text" id="dw-f-label-' . (int) $n . '" name="' . esc_attr( $p ) . '[label]" value="' . esc_attr( $f['label'] ) . '"></td>';
		echo '<td><label class="screen-reader-text" for="dw-f-group-' . (int) $n . '">' . esc_html__( 'Group', 'directoryweb' ) . '</label><select id="dw-f-group-' . (int) $n . '" name="' . esc_attr( $p ) . '[group]"><option value="">' . esc_html( directoryweb_field_groups()['other'] ?? __( 'Other', 'directoryweb' ) ) . '</option>';
		foreach ( directoryweb_field_groups() as $gid => $glabel ) {
			if ( 'other' !== $gid ) {
				echo '<option value="' . esc_attr( $gid ) . '"' . selected( (string) $f['group'], $gid, false ) . '>' . esc_html( $glabel ) . '</option>';
			}
		}
		echo '</select></td>';
		echo '<td><label class="screen-reader-text" for="dw-f-type-' . (int) $n . '">' . esc_html__( 'Type', 'directoryweb' ) . '</label><select id="dw-f-type-' . (int) $n . '" name="' . esc_attr( $p ) . '[type]">';
		foreach ( DIRECTORYWEB_FIELD_TYPES as $t ) {
			echo '<option value="' . esc_attr( $t ) . '"' . selected( $f['type'], $t, false ) . '>' . esc_html( $t ) . '</option>';
		}
		echo '</select></td>';
		echo '<td><label class="screen-reader-text" for="dw-f-req-' . (int) $n . '">' . esc_html__( 'Required', 'directoryweb' ) . '</label><input type="checkbox" id="dw-f-req-' . (int) $n . '" name="' . esc_attr( $p ) . '[required]" value="1"' . checked( ! empty( $f['required'] ), true, false ) . '></td>';
		echo '<td><label class="screen-reader-text" for="dw-f-opt-' . (int) $n . '">' . esc_html__( 'Choices', 'directoryweb' ) . '</label><input type="text" id="dw-f-opt-' . (int) $n . '" name="' . esc_attr( $p ) . '[options]" value="' . esc_attr( implode( ', ', (array) $f['options'] ) ) . '"></td>';
		echo '<td><label class="screen-reader-text" for="dw-f-help-' . (int) $n . '">' . esc_html__( 'Help', 'directoryweb' ) . '</label><input type="text" id="dw-f-help-' . (int) $n . '" name="' . esc_attr( $p ) . '[help]" value="' . esc_attr( $f['help'] ) . '"></td>';
		echo '<td><label class="screen-reader-text" for="dw-f-min-' . (int) $n . '">' . esc_html__( 'Min', 'directoryweb' ) . '</label><input type="text" class="small-text" id="dw-f-min-' . (int) $n . '" name="' . esc_attr( $p ) . '[min]" value="' . esc_attr( null === $f['min'] ? '' : (string) $f['min'] ) . '"></td>';
		echo '<td><label class="screen-reader-text" for="dw-f-max-' . (int) $n . '">' . esc_html__( 'Max', 'directoryweb' ) . '</label><input type="text" class="small-text" id="dw-f-max-' . (int) $n . '" name="' . esc_attr( $p ) . '[max]" value="' . esc_attr( null === $f['max'] ? '' : (string) $f['max'] ) . '"></td>';
		echo '<td><label class="screen-reader-text" for="dw-f-pat-' . (int) $n . '">' . esc_html__( 'Pattern', 'directoryweb' ) . '</label><input type="text" class="code" id="dw-f-pat-' . (int) $n . '" name="' . esc_attr( $p ) . '[pattern]" value="' . esc_attr( $f['pattern'] ) . '"></td>';
		echo '<td>' . ( $existing ? '<label class="screen-reader-text" for="dw-f-rm-' . (int) $n . '">' . esc_html__( 'Remove', 'directoryweb' ) . '</label><input type="checkbox" id="dw-f-rm-' . (int) $n . '" name="' . esc_attr( $p ) . '[remove]" value="1">' : '' ) . '</td>';
		echo '</tr>';
	}
	echo '</tbody></table>';
	if ( ! $w['total'] && '' !== $w['s'] ) {
		echo directoryweb_state( 'empty', __( 'No field matches that search', 'directoryweb' ), __( 'Clear the search to see every field.', 'directoryweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	echo '<p class="submit">' . directoryweb_submit_btn( __( 'Save fields', 'directoryweb' ), 'save', 'primary' ) . '</p></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	directoryweb_section_schema_presets();
}

/** The presets library: ready-made typed fields by group, each with its type, to add to the schema. */
function directoryweb_section_schema_presets(): void {
	$have = directoryweb_schema_fields();
	echo directoryweb_h( 2, __( 'Add from presets', 'directoryweb' ), 'sparkles' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<p>' . esc_html__( 'A preset is a ready-made field: it comes with its type and its checks (a web address, a number in a range, a date, an email, up to six images). Tick the ones you want and add them; each is added once.', 'directoryweb' ) . '</p>';
	directoryweb_native_form_open( 'schema', 'presets' );
	echo '<div class="directoryweb-groups">';
	foreach ( directoryweb_presets_grouped() as $g ) {
		echo '<fieldset class="directoryweb-group"><legend>' . esc_html( $g['label'] ) . '</legend><ul class="directoryweb-choices">';
		foreach ( $g['fields'] as $f ) {
			$added = isset( $have[ $f['key'] ] );
			echo '<li><label class="directoryweb-check">'
				. '<input type="checkbox" name="presets[]" value="' . esc_attr( $f['key'] ) . '"' . disabled( $added, true, false ) . '> ' . esc_html( $f['label'] ) . '</label> '
				. '<code>' . esc_html( $f['type'] ) . '</code>'
				. ( $added ? ' ' . directoryweb_pill( 'success', __( 'Added', 'directoryweb' ), 'check', 'sm' ) : '' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
				. '</li>';
		}
		echo '</ul></fieldset>';
	}
	echo '</div><p class="submit">' . directoryweb_submit_btn( __( 'Add selected presets', 'directoryweb' ), 'add' ) . '</p></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}

/** Adds the ticked presets to the saved fields, each once. @return array{0:string,1:string} tone, message */
function directoryweb_native_presets_add(): array {
	$keys = array_map( 'sanitize_key', (array) wp_unslash( $_POST['presets'] ?? array() ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the nonce was checked by the caller; each key is sanitised and must name a preset
	$have = directoryweb_schema_fields();
	$all  = directoryweb_presets_add( $have, directoryweb_field_presets(), $keys );
	$new  = count( $all ) - count( $have );
	if ( $new < 1 ) {
		return array( 'error', __( 'Tick at least one preset that is not added yet.', 'directoryweb' ) );
	}
	update_option( DIRECTORYWEB_FIELDS_OPTION, array_values( $all ), false );
	/* translators: %d: number of fields added. */
	return array( 'success', sprintf( _n( 'Added %d field from the presets.', 'Added %d fields from the presets.', $new, 'directoryweb' ), $new ) );
}

/** Saves the fields. @return array{0:string,1:string} tone, message */
function directoryweb_native_schema_save(): array {
	$raw = array();
	foreach ( directoryweb_native_post_rows( 'fields' ) as $row ) {
		if ( ! empty( $row['remove'] ) ) {
			continue;
		}
		$raw[] = array(
			'key'      => sanitize_text_field( (string) ( $row['key'] ?? '' ) ),
			'label'    => sanitize_text_field( (string) ( $row['label'] ?? '' ) ),
			'group'    => sanitize_key( (string) ( $row['group'] ?? '' ) ),
			'type'     => sanitize_key( (string) ( $row['type'] ?? 'text' ) ),
			'required' => ! empty( $row['required'] ),
			'help'     => sanitize_text_field( (string) ( $row['help'] ?? '' ) ),
			'options'  => directoryweb_native_list( $row['options'] ?? '' ),
			'min'      => trim( (string) ( $row['min'] ?? '' ) ),
			'max'      => trim( (string) ( $row['max'] ?? '' ) ),
			'pattern'  => trim( (string) ( $row['pattern'] ?? '' ) ),
		);
	}
	foreach ( $raw as $i => $r ) { // the whole-number rule has no box on this screen: keep it as the field has it
		$raw[ $i ]['integer'] = ! empty( directoryweb_schema_fields()[ strtolower( preg_replace( '/[^a-z0-9_]/i', '', (string) $r['key'] ) ) ]['integer'] );
	}
	$fields = directoryweb_fields_clean( $raw );
	if ( ! $fields ) {
		return array( 'error', __( 'A schema needs at least one valid field. Nothing was saved.', 'directoryweb' ) );
	}
	update_option( DIRECTORYWEB_FIELDS_OPTION, array_values( $fields ), false );
	/* translators: %d: number of fields. */
	return array( 'success', sprintf( _n( 'Saved %d field.', 'Saved %d fields.', count( $fields ), 'directoryweb' ), count( $fields ) ) );
}
