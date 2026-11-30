<?php
/**
 * DirectoryWeb → Setup → Form Integrations (page=directoryweb-forms): which form provider's fields map into which listing
 * type. Drawn inside the Setup frame (admin/setup-forms.php), which also saves it.
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function directoryweb_page_forms(): void {
	$types    = directoryweb_schema_types();
	$maps     = directoryweb_form_mappings();
	$adapters = directoryweb_form_adapters();
	echo '<p>' . esc_html__( 'Map a form from another plugin to a listing type. A submission to a mapped and enabled form arrives as a pending (or draft) listing. One line per field: the form field name, an equals sign, then the field key from Schema & Fields.', 'directoryweb' ) . '</p>';
	echo directoryweb_h( 3, __( 'Form providers', 'directoryweb' ), 'plug' ) . '<table class="wp-list-table widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Provider', 'directoryweb' ) . '</th><th scope="col">' . esc_html__( 'Status', 'directoryweb' ) . '</th><th scope="col">' . esc_html__( 'Forms', 'directoryweb' ) . '</th></tr></thead><tbody>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	$choices = array();
	foreach ( $adapters as $a ) {
		$on    = (bool) call_user_func( $a['active'] );
		$forms = array();
		if ( $on ) {
			foreach ( (array) call_user_func( $a['forms'] ) as $f ) {
				$forms[]   = array( (string) $f[0], (string) $f[1] );
				$choices[] = array( $a['id'], (string) $f[0], $a['label'] . ': #' . $f[0] . ' ' . $f[1] );
			}
		}
		$names = array_map( static fn( $f ) => '#' . $f[0] . ' ' . $f[1], $forms );
		echo '<tr><td><span class="directoryweb-name">' . directoryweb_brand_chip( (string) $a['id'], (string) $a['label'], 'sm' ) . esc_html( $a['label'] ) . '</span></td><td>' . ( $on ? directoryweb_pill( 'success', __( 'Active', 'directoryweb' ), 'success' ) : directoryweb_pill( 'neutral', __( 'Not active', 'directoryweb' ), 'minus' ) ) . '</td><td>' . esc_html( $names ? implode( ', ', $names ) : '—' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	echo '</tbody></table>';

	$rows   = $maps;
	$rows[] = array(
		'provider' => '',
		'form'     => '',
		'type'     => (string) array_key_first( $types ),
		'fields'   => array(),
		'status'   => 'pending',
		'enabled'  => false,
	);
	$hay = array_map( static fn( $m ) => $m['provider'] . ' ' . $m['form'] . ' ' . $m['type'], $maps );
	$w   = directoryweb_list_window( $hay, 20 );
	echo directoryweb_h( 2, __( 'Mappings', 'directoryweb' ), 'plug' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	directoryweb_list_toolbar( $w, __( 'Search mappings', 'directoryweb' ), 'directoryweb-forms-s', array( 'page' => 'directoryweb-forms' ) );
	if ( ! $maps ) {
		echo directoryweb_state( 'empty', __( 'No form is mapped yet', 'directoryweb' ), __( 'Add a mapping below to turn the submissions of a form into listings.', 'directoryweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	directoryweb_native_form_open( 'forms' );
	foreach ( $rows as $n => $m ) {
		$existing = '' !== $m['provider'];
		$p        = 'maps[' . $n . ']';
		$lines    = array();
		foreach ( $m['fields'] as $from => $to ) {
			$lines[] = $from . '=' . $to;
		}
		echo '<div class="directoryweb-card directoryweb-type"' . ( $existing && empty( $w['show'][ $n ] ) ? ' hidden' : '' ) . '>' . directoryweb_h( 3, $existing ? $m['provider'] . ' #' . $m['form'] : __( 'Add a mapping', 'directoryweb' ), $existing ? 'plug' : 'add' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		if ( $existing ) {
			echo '<input type="hidden" name="' . esc_attr( $p ) . '[provider]" value="' . esc_attr( $m['provider'] ) . '"><input type="hidden" name="' . esc_attr( $p ) . '[form]" value="' . esc_attr( $m['form'] ) . '">';
		} else {
			$pick = '<select id="dw-m-form-' . (int) $n . '" name="' . esc_attr( $p ) . '[pick]"><option value="">' . esc_html__( 'Choose a form', 'directoryweb' ) . '</option>';
			foreach ( $choices as $c ) {
				$pick .= '<option value="' . esc_attr( $c[0] . '|' . $c[1] ) . '">' . esc_html( $c[2] ) . '</option>';
			}
			echo directoryweb_field( 'dw-m-form-' . (int) $n, __( 'Form', 'directoryweb' ), $pick . '</select>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		$sel = '<select id="dw-m-type-' . (int) $n . '" name="' . esc_attr( $p ) . '[type]">';
		foreach ( $types as $id => $t ) {
			$sel .= '<option value="' . esc_attr( $id ) . '"' . selected( $m['type'], $id, false ) . '>' . esc_html( $t['label'] ) . '</option>';
		}
		echo directoryweb_field( 'dw-m-type-' . (int) $n, __( 'Listing type', 'directoryweb' ), $sel . '</select>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo directoryweb_field( 'dw-m-status-' . (int) $n, __( 'New listings are', 'directoryweb' ), '<select id="dw-m-status-' . (int) $n . '" name="' . esc_attr( $p ) . '[status]"><option value="pending"' . selected( $m['status'], 'pending', false ) . '>' . esc_html__( 'Pending review', 'directoryweb' ) . '</option><option value="draft"' . selected( $m['status'], 'draft', false ) . '>' . esc_html__( 'Draft', 'directoryweb' ) . '</option></select>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo directoryweb_field( '', __( 'Enabled', 'directoryweb' ), '<label class="directoryweb-check"><input type="checkbox" name="' . esc_attr( $p ) . '[enabled]" value="1"' . checked( ! empty( $m['enabled'] ), true, false ) . '> ' . esc_html__( 'Make a listing from each submission', 'directoryweb' ) . '</label>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo directoryweb_field( 'dw-m-fields-' . (int) $n, __( 'Field map', 'directoryweb' ), '<textarea class="code" rows="6" id="dw-m-fields-' . (int) $n . '" name="' . esc_attr( $p ) . '[fields]">' . esc_textarea( implode( "\n", $lines ) ) . '</textarea>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		if ( $existing ) {
			echo directoryweb_field( '', __( 'Remove', 'directoryweb' ), '<label class="directoryweb-check"><input type="checkbox" name="' . esc_attr( $p ) . '[remove]" value="1"> ' . esc_html__( 'Remove this mapping', 'directoryweb' ) . '</label>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		echo '</div>';
	}
	echo '<p class="submit">' . directoryweb_submit_btn( __( 'Save mappings', 'directoryweb' ), 'save', 'primary' ) . '</p></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}

/** Saves the mappings. @return array{0:string,1:string} */
function directoryweb_native_forms_save(): array {
	$types = directoryweb_schema_types();
	$save  = array();
	foreach ( directoryweb_native_post_rows( 'maps' ) as $row ) {
		if ( ! empty( $row['remove'] ) ) {
			continue;
		}
		$provider = sanitize_text_field( (string) ( $row['provider'] ?? '' ) );
		$form     = sanitize_text_field( (string) ( $row['form'] ?? '' ) );
		if ( '' === $provider && ! empty( $row['pick'] ) ) {
			list( $provider, $form ) = array_pad( explode( '|', sanitize_text_field( (string) $row['pick'] ), 2 ), 2, '' );
		}
		$map = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) ( $row['fields'] ?? '' ) ) as $line ) {
			$bits = explode( '=', $line, 2 );
			if ( 2 === count( $bits ) ) {
				$from = sanitize_text_field( $bits[0] );
				$to   = sanitize_text_field( $bits[1] );
				if ( '' !== $from && '' !== $to ) {
					$map[ $from ] = $to;
				}
			}
		}
		$c = directoryweb_mapping_clean(
			array(
				'provider' => $provider,
				'form'     => $form,
				'type'     => sanitize_text_field( (string) ( $row['type'] ?? '' ) ),
				'fields'   => $map,
				'status'   => 'draft' === ( $row['status'] ?? '' ) ? 'draft' : 'pending',
				'enabled'  => ! empty( $row['enabled'] ),
			),
			$types
		);
		if ( $c ) {
			$save[] = $c;
		}
	}
	update_option( DIRECTORYWEB_MAPPINGS_OPTION, $save, false );
	/* translators: %d: number of mappings. */
	return array( 'success', sprintf( _n( 'Saved %d mapping.', 'Saved %d mappings.', count( $save ), 'directoryweb' ), count( $save ) ) );
}
