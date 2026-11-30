<?php
/**
 * The Places tab (admin.php?page=sourceweb-sourcing&tab=places, under Setup): where an item goes, the routes tried top to
 * bottom, and what is done to an item for each place. What cannot exist without another plugin is said on the page.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Places: where an item goes. The routes are tried top to bottom and the first whose test matches wins; an item that
 * matches none goes to the place of its own type, as it always did.
 */
function sourceweb_page_places(): void {
	$d      = sourceweb_places_screen();
	$places = sourceweb_places();
	$kinds  = array(
		'content_type' => __( 'Content type', 'sourceweb' ),
		'plugin'       => __( 'Plugin', 'sourceweb' ),
		'workflow'     => __( 'Workflow', 'sourceweb' ),
		'other'        => __( 'Other', 'sourceweb' ),
	);
	$ops    = array(
		'always'   => __( 'Always', 'sourceweb' ),
		'eq'       => __( 'is exactly', 'sourceweb' ),
		'contains' => __( 'contains', 'sourceweb' ),
		'in'       => __( 'is one of', 'sourceweb' ),
		'has'      => __( 'is not empty', 'sourceweb' ),
	);
	echo '<p>' . esc_html__( 'Where an item goes when it arrives. The routes are tried from the top and the first whose test matches wins. An item that matches none goes to the content type of its own type, as it always did.', 'sourceweb' ) . '</p>';

	echo '<h2>' . esc_html__( 'Routes', 'sourceweb' ) . '</h2>';
	sourceweb_scr_form( 'sourceweb_scr_places_routes' );
	echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Order', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'When the item\'s', 'sourceweb' ) . '</th><th scope="col"></th><th scope="col">' . esc_html__( 'Value', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'Goes to', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'Remove', 'sourceweb' ) . '</th></tr></thead><tbody>';
	$rows = (array) $d['routes'];
	$n    = count( $rows );
	for ( $i = 0; $i < $n + 2; $i++ ) { // the saved routes, then two blank rows for new ones
		$r      = $rows[ $i ] ?? array( 'op' => 'always', 'field' => '', 'value' => '', 'place' => '', 'keep' => null, 'custom' => '' );
		$new    = $i >= $n;
		$custom = ! $new && null !== $r['keep'];
		echo '<tr>';
		echo '<td><input type="number" class="small-text" min="1" name="route[' . esc_attr( (string) $i ) . '][pos]" value="' . esc_attr( (string) ( $i + 1 ) ) . '" aria-label="' . esc_attr__( 'Order', 'sourceweb' ) . '"><input type="hidden" name="route[' . esc_attr( (string) $i ) . '][orig]" value="' . esc_attr( $new ? '' : (string) $i ) . '"></td>';
		if ( $custom ) {
			echo '<td colspan="3"><input type="hidden" name="route[' . esc_attr( (string) $i ) . '][op]" value="keep"><code>' . esc_html( (string) $r['custom'] ) . '</code> <span class="sourceweb-meta">' . esc_html__( 'A test made of several parts: kept as it is.', 'sourceweb' ) . '</span></td>';
		} else {
			echo '<td><select name="route[' . esc_attr( (string) $i ) . '][field]" aria-label="' . esc_attr__( 'Field', 'sourceweb' ) . '"><option value=""></option>';
			foreach ( SOURCEWEB_ROUTE_FIELDS as $f ) {
				echo '<option value="' . esc_attr( $f ) . '"' . selected( (string) $r['field'], $f, false ) . '>' . esc_html( $f ) . '</option>';
			}
			echo '</select></td><td><select name="route[' . esc_attr( (string) $i ) . '][op]" aria-label="' . esc_attr__( 'Test', 'sourceweb' ) . '">';
			foreach ( $ops as $k => $l ) {
				echo '<option value="' . esc_attr( $k ) . '"' . selected( (string) $r['op'], $k, false ) . '>' . esc_html( $l ) . '</option>';
			}
			echo '</select></td><td><input type="text" class="regular-text" name="route[' . esc_attr( (string) $i ) . '][value]" value="' . esc_attr( (string) $r['value'] ) . '" aria-label="' . esc_attr__( 'Value', 'sourceweb' ) . '"></td>';
		}
		echo '<td><select name="route[' . esc_attr( (string) $i ) . '][place]" aria-label="' . esc_attr__( 'Place', 'sourceweb' ) . '"><option value=""></option>';
		foreach ( $places as $p ) {
			echo '<option value="' . esc_attr( (string) $p['id'] ) . '"' . selected( (string) $r['place'], (string) $p['id'], false ) . '>' . esc_html( (string) $p['label'] . ' (' . ( $kinds[ $p['kind'] ] ?? $p['kind'] ) . ')' ) . '</option>';
		}
		echo '</select></td><td>' . ( $new ? '' : '<input type="checkbox" name="route[' . esc_attr( (string) $i ) . '][remove]" value="1" aria-label="' . esc_attr__( 'Remove this route', 'sourceweb' ) . '">' ) . '</td></tr>';
	}
	echo '</tbody></table>';
	echo '<p class="sourceweb-meta">' . esc_html__( 'A blank row is ignored. To move a route, change its order number. "is one of" takes values separated by commas.', 'sourceweb' ) . '</p>';
	sourceweb_scr_submit( __( 'Save routes', 'sourceweb' ), 'save' );
	echo '</form>';

	echo '<h2>' . esc_html__( 'Places', 'sourceweb' ) . '</h2>';
	echo '<p>' . esc_html__( 'Every place items can go to, and what is done to an item when it gets there.', 'sourceweb' ) . '</p>';
	$enh = (array) $d['enhancers'];
	sourceweb_scr_form( 'sourceweb_scr_places_enhance' );
	echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Place', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'Kind', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'Does this to each item', 'sourceweb' ) . '</th></tr></thead><tbody>';
	foreach ( $places as $p ) {
		echo '<tr><td><strong>' . esc_html( (string) $p['label'] ) . '</strong><br><code>' . esc_html( (string) $p['id'] ) . '</code></td><td>' . esc_html( (string) ( $kinds[ $p['kind'] ] ?? $p['kind'] ) ) . ( '' !== (string) $p['owner'] ? '<br><span class="sourceweb-meta">' . esc_html( (string) $p['owner'] ) . '</span>' : '' ) . '</td><td>';
		if ( ! $enh ) {
			echo '<span class="sourceweb-meta">' . esc_html__( 'No enhancements are available.', 'sourceweb' ) . '</span>';
		}
		foreach ( $enh as $e ) {
			echo sourceweb_check( 'enhance[' . (string) $p['id'] . '][]', (string) $e['label'], in_array( $e['id'], (array) $p['enhance'], true ), (string) $e['id'], '', 'sw_enh_' . sanitize_key( (string) $p['id'] . '_' . (string) $e['id'] ) ) . '<br>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		echo '</td></tr>';
	}
	echo '</tbody></table>';
	sourceweb_scr_submit( __( 'Save enhancements', 'sourceweb' ), 'save', '' );
	echo '</form>';

	echo '<h2>' . esc_html__( 'Add a place', 'sourceweb' ) . '</h2>';
	echo '<p>' . esc_html__( 'A place is where items can go: a content type, another plugin, a workflow or something else. Add one here and it can be chosen in a route above.', 'sourceweb' ) . '</p>';
	sourceweb_scr_form( 'sourceweb_scr_place_add' );
	echo '<table class="form-table" role="presentation"><tr><th scope="row"><label for="sw-place-label">' . esc_html__( 'Name', 'sourceweb' ) . '</label></th><td><input type="text" class="regular-text" id="sw-place-label" name="label" required></td></tr>';
	echo '<tr><th scope="row"><label for="sw-place-id">' . esc_html__( 'Id (optional)', 'sourceweb' ) . '</label></th><td><input type="text" class="regular-text" id="sw-place-id" name="id" pattern="[a-z0-9_-]*"><p class="sourceweb-meta">' . esc_html__( 'Lower-case letters, digits, dash and underscore. Left empty, it is made from the name. It cannot be changed later.', 'sourceweb' ) . '</p></td></tr>';
	echo '<tr><th scope="row"><label for="sw-place-kind">' . esc_html__( 'Kind', 'sourceweb' ) . '</label></th><td><select id="sw-place-kind" name="kind">';
	foreach ( $kinds as $k => $l ) {
		echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $l ) . '</option>';
	}
	echo '</select></td></tr>';
	echo '<tr><th scope="row"><label for="sw-place-type">' . esc_html__( 'Content type', 'sourceweb' ) . '</label></th><td><select id="sw-place-type" name="post_type"><option value=""></option>';
	foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $pt ) {
		echo '<option value="' . esc_attr( $pt->name ) . '">' . esc_html( $pt->label . ' (' . $pt->name . ')' ) . '</option>';
	}
	echo '</select><p class="sourceweb-meta">' . esc_html__( 'Only for the kind "Content type".', 'sourceweb' ) . '</p></td></tr></table>';
	sourceweb_scr_submit( __( 'Add place', 'sourceweb' ), 'add', '' );
	echo '</form>';
	$mine = (array) get_option( SOURCEWEB_CUSTOM_PLACES_OPTION, array() );
	if ( $mine ) {
		echo '<h3>' . esc_html__( 'Places made here', 'sourceweb' ) . '</h3><ul class="sourceweb-rows">';
		foreach ( $mine as $p ) {
			echo '<li class="sourceweb-row"><span class="sourceweb-row__mark"><span class="sourceweb-brand" aria-hidden="true">' . sourceweb_icon( 'map-pin' ) . '</span></span><div class="sourceweb-row__main"><h3 class="sourceweb-row__name">' . esc_html( (string) ( $p['label'] ?? '' ) ) . '</h3><p class="sourceweb-row__desc"><code>' . esc_html( (string) ( $p['id'] ?? '' ) ) . '</code></p></div><div class="sourceweb-row__status"></div><div class="sourceweb-row__actions">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- an icon and escaped text.
			sourceweb_scr_form( 'sourceweb_scr_place_remove', array( 'place' => (string) ( $p['id'] ?? '' ) ), 'sourceweb-inline' );
			/* translators: %s: place name. */
			echo sourceweb_btn( __( 'Remove', 'sourceweb' ), 'delete', array( 'type' => 'submit', 'size' => 'sm', 'variant' => 'danger', 'aria_label' => sprintf( __( 'Remove place: %s', 'sourceweb' ), (string) ( $p['label'] ?? '' ) ) ) ) . '</form></div></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		echo '</ul>';
	}

	echo '<h2>' . esc_html__( 'How each source did', 'sourceweb' ) . '</h2>';
	echo '<p>' . esc_html__( 'Items given to a place, and what the place did with them. A source whose items are mostly rejected is flagged.', 'sourceweb' ) . '</p>';
	echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Source', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'Delivered', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'Accepted', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'Rejected', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'Accepted share', 'sourceweb' ) . '</th></tr></thead><tbody>';
	if ( ! $d['outcomes'] ) {
		echo '<tr><td colspan="5">' . esc_html__( 'Nothing has been delivered to a place yet.', 'sourceweb' ) . '</td></tr>';
	}
	foreach ( (array) $d['outcomes'] as $o ) {
		echo '<tr><td>' . esc_html( (string) $o['source'] ) . ( ! empty( $o['flag'] ) ? ' <strong>(' . esc_html__( 'flagged', 'sourceweb' ) . ')</strong>' : '' ) . '</td><td>' . esc_html( (string) (int) $o['delivered'] ) . '</td><td>' . esc_html( (string) (int) $o['accepted'] ) . '</td><td>' . esc_html( (string) (int) $o['rejected'] ) . '</td><td>' . esc_html( null === $o['rate'] ? '–' : $o['rate'] . '%' ) . '</td></tr>';
	}
	echo '</tbody></table>';
}

add_action( 'admin_post_sourceweb_scr_places_routes', 'sourceweb_scr_handle_places_routes' );
add_action( 'admin_post_sourceweb_scr_places_enhance', 'sourceweb_scr_handle_places_enhance' );

add_action( 'admin_post_sourceweb_scr_place_add', 'sourceweb_scr_handle_place_add' );
add_action( 'admin_post_sourceweb_scr_place_remove', 'sourceweb_scr_handle_place_remove' );

/** Add a place. */
function sourceweb_scr_handle_place_add(): void {
	sourceweb_scr_guard( 'sourceweb_scr_place_add', sourceweb_scr_cap() );
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked by sourceweb_scr_guard().
	$raw = array(
		'label'     => isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '',
		'id'        => isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '',
		'kind'      => isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '',
		'post_type' => isset( $_POST['post_type'] ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : '',
	);
	// phpcs:enable WordPress.Security.NonceVerification.Missing
	$why = sourceweb_places_add_saved( $raw );
	if ( '' !== $why ) {
		sourceweb_scr_back( 'places', 'error', __( 'Not added. ', 'sourceweb' ) . $why );
	}
	sourceweb_scr_back( 'places', 'success', __( 'Place added.', 'sourceweb' ) );
}

/** Remove a place made here. */
function sourceweb_scr_handle_place_remove(): void {
	sourceweb_scr_guard( 'sourceweb_scr_place_remove', sourceweb_scr_cap() );
	$id                   = isset( $_POST['place'] ) ? sanitize_key( wp_unslash( $_POST['place'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by sourceweb_scr_guard().
	$custom               = array_values( (array) get_option( SOURCEWEB_CUSTOM_PLACES_OPTION, array() ) );
	list( $custom, $why ) = sourceweb_place_remove( $custom, $id, (array) get_option( SOURCEWEB_ROUTES_OPTION, array() ) );
	if ( '' !== $why ) {
		sourceweb_scr_back( 'places', 'error', __( 'Not removed. ', 'sourceweb' ) . $why );
	}
	update_option( SOURCEWEB_CUSTOM_PLACES_OPTION, $custom, false );
	sourceweb_src_log( 'places', 'place removed', $id, '' );
	sourceweb_scr_back( 'places', 'success', __( 'Place removed.', 'sourceweb' ) );
}


/**
 * The route rows a form posted, in the order asked for, ready for sourceweb_routes_from_rows(). A row with no place and
 * no test (a blank new row) or ticked for removal is left out. A route whose test the form cannot show (op "keep")
 * takes its test from the stored route it came from, never from the post.
 *
 * @param array $posted The posted route[] rows.
 * @param array $stored The stored routes (option sourceweb_routes).
 * @return array[] Rows (place, op, field, value, keep).
 */
function sourceweb_scr_routes_from_post( array $posted, array $stored ): array {
	$rows = array();
	$i    = 0;
	foreach ( $posted as $r ) {
		if ( ! is_array( $r ) || ! empty( $r['remove'] ) ) {
			continue;
		}
		$place = sanitize_text_field( (string) ( $r['place'] ?? '' ) );
		$op    = sanitize_key( (string) ( $r['op'] ?? 'always' ) );
		$orig  = isset( $r['orig'] ) && '' !== (string) $r['orig'] ? absint( $r['orig'] ) : -1;
		$row   = array(
			'place' => $place,
			'op'    => $op,
			'field' => sanitize_key( (string) ( $r['field'] ?? '' ) ),
			'value' => sanitize_text_field( (string) ( $r['value'] ?? '' ) ),
		);
		if ( 'keep' === $op ) {
			if ( $orig < 0 || ! isset( $stored[ $orig ]['when'] ) || ! is_array( $stored[ $orig ]['when'] ) ) {
				continue; // nothing stored to keep
			}
			$row['keep'] = $stored[ $orig ]['when'];
		} elseif ( '' === $place && 'always' === $op && '' === $row['field'] && '' === $row['value'] ) {
			continue; // a blank row
		}
		$rows[] = array( 'pos' => is_numeric( $r['pos'] ?? null ) ? (float) $r['pos'] : (float) ( $i + 1 ), 'i' => $i, 'row' => $row );
		++$i;
	}
	usort( $rows, static fn( $a, $b ) => ( $a['pos'] <=> $b['pos'] ) ?: ( $a['i'] <=> $b['i'] ) );
	return array_column( $rows, 'row' );
}

/** Save the routes. */
function sourceweb_scr_handle_places_routes(): void {
	sourceweb_scr_guard( 'sourceweb_scr_places_routes', sourceweb_scr_cap() );
	$posted = isset( $_POST['route'] ) ? (array) wp_unslash( $_POST['route'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked by sourceweb_scr_guard(); each value is sanitized in sourceweb_scr_routes_from_post().
	$stored = array_values( (array) get_option( SOURCEWEB_ROUTES_OPTION, array() ) );
	$rows   = sourceweb_scr_routes_from_post( $posted, $stored );
	list( $routes, $notes ) = sourceweb_routes_from_rows( $rows, sourceweb_places() );
	if ( $notes ) {
		sourceweb_scr_back( 'places', 'error', __( 'Not saved. ', 'sourceweb' ) . implode( ' ', $notes ) );
	}
	if ( $routes === $stored ) {
		sourceweb_scr_back( 'places', 'info', __( 'Nothing changed.', 'sourceweb' ) );
	}
	update_option( SOURCEWEB_ROUTES_OPTION, $routes, false );
	sourceweb_src_log( 'places', 'routes saved', count( $stored ) . ' routes', count( $routes ) . ' routes' );
	sourceweb_scr_back( 'places', 'success', __( 'Routes saved.', 'sourceweb' ) );
}

/** Save what is done to an item for each place. */
function sourceweb_scr_handle_places_enhance(): void {
	sourceweb_scr_guard( 'sourceweb_scr_places_enhance', sourceweb_scr_cap() );
	$known  = array_keys( sourceweb_enhancers() );
	$posted = isset( $_POST['enhance'] ) ? (array) wp_unslash( $_POST['enhance'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked by sourceweb_scr_guard(); each value is sanitized below.
	$save   = array();
	foreach ( array_keys( sourceweb_places() ) as $id ) {
		$list        = isset( $posted[ $id ] ) ? array_map( 'sanitize_key', array_map( 'strval', (array) $posted[ $id ] ) ) : array();
		$save[ $id ] = array_values( array_intersect( $list, $known ) );
	}
	update_option( SOURCEWEB_PLACE_ENHANCE_OPTION, $save, false );
	sourceweb_src_log( 'places', 'enhancements saved' );
	sourceweb_scr_back( 'places', 'success', __( 'Enhancements saved.', 'sourceweb' ) );
}

/* ============================== Workers ============================== */
