<?php
/**
 * DirectoryWeb → Setup → Listing Types (page=directoryweb-types): the listing types and the fields each one uses. Drawn
 * inside the Setup frame (admin/setup-forms.php), which also saves it.
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function directoryweb_page_types(): void {
	$types   = array_values( directoryweb_schema_types() );
	$hay     = array_map( static fn( $t ) => $t['id'] . ' ' . $t['label'] . ' ' . $t['post_type'], $types );
	$w       = directoryweb_list_window( $hay, 20 );
	$types[] = array(
		'id'        => '',
		'label'     => '',
		'fields'    => array(),
		'post_type' => '',
	);
	echo '<p>' . esc_html__( 'A listing type chooses which fields it uses. The id is letters, numbers, hyphens and underscores and cannot change once saved. Leave Post type empty to use the directory\'s own. Tick Remove to drop a type (at least one stays).', 'directoryweb' ) . '</p>';
	directoryweb_list_toolbar( $w, __( 'Search listing types', 'directoryweb' ), 'directoryweb-types-s', array( 'page' => 'directoryweb-types' ) );
	if ( ! $w['total'] && '' !== $w['s'] ) {
		echo directoryweb_state( 'empty', __( 'No listing type matches that search', 'directoryweb' ), __( 'Clear the search to see every type.', 'directoryweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	directoryweb_native_form_open( 'types' );
	foreach ( $types as $n => $t ) {
		$existing = '' !== $t['id'];
		$p        = 'types[' . $n . ']';
		// A type that is not on this page of the list stays in the form, hidden, so saving never drops it.
		echo '<div class="directoryweb-card directoryweb-type"' . ( $existing && empty( $w['show'][ $n ] ) ? ' hidden' : '' ) . '>';
		echo directoryweb_h( 3, $existing ? $t['label'] : __( 'Add a listing type', 'directoryweb' ), $existing ? 'tag' : 'add' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo directoryweb_field( 'dw-t-id-' . (int) $n, __( 'Id', 'directoryweb' ), '<input type="text" class="code" id="dw-t-id-' . (int) $n . '" name="' . esc_attr( $p ) . '[id]" value="' . esc_attr( $t['id'] ) . '"' . ( $existing ? ' readonly' : '' ) . '>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo directoryweb_field( 'dw-t-label-' . (int) $n, __( 'Label', 'directoryweb' ), '<input type="text" id="dw-t-label-' . (int) $n . '" name="' . esc_attr( $p ) . '[label]" value="' . esc_attr( $t['label'] ) . '">' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo directoryweb_field( 'dw-t-pt-' . (int) $n, __( 'Post type', 'directoryweb' ), '<input type="text" class="code" id="dw-t-pt-' . (int) $n . '" name="' . esc_attr( $p ) . '[post_type]" value="' . esc_attr( $t['post_type'] ) . '">' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		$groups = '<div class="directoryweb-groups">';
		foreach ( directoryweb_schema_fields_grouped() as $g ) {
			$groups .= '<fieldset class="directoryweb-group dw-group"><legend>' . esc_html( $g['label'] ) . '</legend>';
			$groups .= '<p class="directoryweb-btn-group">' . directoryweb_btn( __( 'Select all', 'directoryweb' ), 'check', array( 'size' => 'sm', 'class' => 'dw-group-all' ) ) . directoryweb_btn( __( 'Select none', 'directoryweb' ), 'x', array( 'size' => 'sm', 'class' => 'dw-group-none' ) ) . '</p>';
			$groups .= '<ul class="directoryweb-choices">';
			foreach ( $g['fields'] as $f ) {
				$groups .= '<li><label class="directoryweb-check"><input type="checkbox" name="' . esc_attr( $p ) . '[fields][]" value="' . esc_attr( $f['key'] ) . '"' . checked( in_array( $f['key'], (array) $t['fields'], true ), true, false ) . '> <span>' . esc_html( $f['label'] ) . '</span></label></li>';
			}
			$groups .= '</ul></fieldset>';
		}
		$groups .= '</div>';
		echo directoryweb_field( '', __( 'Fields', 'directoryweb' ), $groups, __( 'Presets are ready-made fields from Schema & Fields. Tick the ones this kind of listing uses; a field you add or change in Schema & Fields appears here in its group.', 'directoryweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		if ( $existing ) {
			echo directoryweb_field( '', __( 'Remove', 'directoryweb' ), '<label class="directoryweb-check"><input type="checkbox" name="' . esc_attr( $p ) . '[remove]" value="1"> ' . esc_html__( 'Remove this type', 'directoryweb' ) . '</label>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		echo '</div>';
	}
	echo '<p class="submit">' . directoryweb_submit_btn( __( 'Save listing types', 'directoryweb' ), 'save', 'primary' ) . '</p></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	wp_print_inline_script_tag( "document.querySelectorAll('.dw-group').forEach(function(g){var set=function(v){g.querySelectorAll('input[type=checkbox]').forEach(function(c){c.checked=v;});};g.querySelector('.dw-group-all').addEventListener('click',function(){set(true);});g.querySelector('.dw-group-none').addEventListener('click',function(){set(false);});});" );
}

/** Saves the listing types. @return array{0:string,1:string} */
function directoryweb_native_types_save(): array {
	$raw = array();
	foreach ( directoryweb_native_post_rows( 'types' ) as $row ) {
		if ( ! empty( $row['remove'] ) ) {
			continue;
		}
		$raw[] = array(
			'id'        => sanitize_text_field( (string) ( $row['id'] ?? '' ) ),
			'label'     => sanitize_text_field( (string) ( $row['label'] ?? '' ) ),
			'post_type' => sanitize_text_field( (string) ( $row['post_type'] ?? '' ) ),
			'fields'    => array_map( 'sanitize_text_field', array_map( 'strval', (array) ( $row['fields'] ?? array() ) ) ),
		);
	}
	$types = directoryweb_listing_types_clean( $raw, array_keys( directoryweb_schema_fields() ) );
	if ( ! $types ) {
		return array( 'error', __( 'Keep at least one listing type. Nothing was saved.', 'directoryweb' ) );
	}
	update_option( DIRECTORYWEB_TYPES_OPTION, array_values( $types ), false );
	/* translators: %d: number of listing types. */
	return array( 'success', sprintf( _n( 'Saved %d listing type.', 'Saved %d listing types.', count( $types ), 'directoryweb' ), count( $types ) ) );
}
