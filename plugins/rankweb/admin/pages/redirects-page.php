<?php
/**
 * RankWeb → Redirect tools: the plain list of RankWeb's own redirects (no script, no React). Shown at the top of the
 * screen when RankWeb keeps the list (Rank Math off); with Rank Math's Redirections module on, the screen points to
 * Rank Math instead, as before.
 *
 * Table: source, destination, code, match type, hits, on or off; 20 a page, a search box and a status filter. Add form,
 * a per-row Edit, Delete and Switch on or off, and the same three as bulk actions. Every change is a POST to
 * admin-post.php (action rankweb_redirect_list) with a nonce, and needs manage_options. Each change goes through the
 * store's own rankweb_redirect_native_save(), so the checks there apply: a source that is already in the list, a loop or a
 * chain over four rules, a host that is not on the allowlist (RANKWEB_REDIRECT_HOSTS) and every length limit.
 * Nothing here writes to the table directly, and nothing is dropped or rewritten except by the rule the admin chose.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/../../includes/rankweb-icons.php';
require_once __DIR__ . '/../views/components.php';

/** Rules on a page of the list. */
const RANKWEB_REDIRECT_LIST_PER_PAGE = 20;

/** The status codes with a short name for the screen (the store accepts these and no others). */
function rankweb_redirect_list_codes(): array {
	return array(
		301 => __( '301 Moved permanently', 'rankweb' ),
		302 => __( '302 Found (temporary)', 'rankweb' ),
		307 => __( '307 Temporary', 'rankweb' ),
		308 => __( '308 Permanent', 'rankweb' ),
		410 => __( '410 Gone', 'rankweb' ),
		451 => __( '451 Unavailable for legal reasons', 'rankweb' ),
	);
}

/** The address of the screen, with the search, filter and page that are open. */
function rankweb_redirect_list_url( array $state = array(), array $extra = array() ): string {
	$args = array( 'page' => 'rankweb-redirects' );
	if ( '' !== (string) ( $state['search'] ?? '' ) ) {
		$args['s'] = (string) $state['search'];
	}
	if ( in_array( $state['status'] ?? '', array( 'active', 'inactive' ), true ) ) {
		$args['status'] = (string) $state['status'];
	}
	if ( (int) ( $state['paged'] ?? 1 ) > 1 ) {
		$args['paged'] = (int) $state['paged'];
	}
	if ( in_array( (int) ( $state['per'] ?? 0 ), array( 50, 100 ), true ) ) {
		$args['per_page'] = (int) $state['per'];
	}
	return add_query_arg( $extra + $args, admin_url( 'admin.php' ) );
}

/**
 * The search, status filter and page from a request's fields.
 *
 * @param array $in $_GET, or the hidden fields of a posted form.
 * @return array{search: string, status: string, paged: int, per: int}
 */
function rankweb_redirect_list_state( array $in ): array {
	$status = sanitize_key( (string) ( $in['status'] ?? 'all' ) );
	$per    = (int) ( $in['per_page'] ?? RANKWEB_REDIRECT_LIST_PER_PAGE );
	return array(
		'search' => substr( sanitize_text_field( wp_unslash( (string) ( $in['s'] ?? '' ) ) ), 0, 100 ),
		'status' => in_array( $status, array( 'active', 'inactive' ), true ) ? $status : 'all',
		'paged'  => max( 1, (int) ( $in['paged'] ?? 1 ) ),
		'per'    => in_array( $per, array( 20, 50, 100 ), true ) ? $per : RANKWEB_REDIRECT_LIST_PER_PAGE,
	);
}

/**
 * Does one change and says what happened. The only place the list's screen reaches the store.
 *
 * @param string $op     add | edit | delete | enable | disable.
 * @param int[]  $ids    The rules it is for (edit: one; add: none).
 * @param array  $fields source, destination, status_code, match_type (add and edit).
 * @return array{type: string, message: string} type is success or error.
 */
function rankweb_redirect_list_apply( string $op, array $ids, array $fields = array() ): array {
	if ( 'native' !== rankweb_redirect_store() ) {
		return array(
			'type'    => 'error',
			'message' => __( 'Rank Math\'s list is in use. Add, edit and delete redirects in Rank Math → Redirections.', 'rankweb' ),
		);
	}
	rankweb_redirect_maybe_install();
	$ids = array_values( array_filter( array_unique( array_map( 'intval', $ids ) ), fn( $i ) => $i > 0 ) );

	if ( 'add' === $op || 'edit' === $op ) {
		$id  = 'edit' === $op ? ( $ids[0] ?? 0 ) : 0;
		$old = array();
		if ( 'edit' === $op ) {
			$old = $id ? rankweb_redirect_native_get( $id ) : null;
			if ( ! $old ) {
				return array(
					'type'    => 'error',
					'message' => __( 'That redirect does not exist.', 'rankweb' ),
				);
			}
		}
		$in = array(
			'source'      => (string) ( $fields['source'] ?? '' ),
			'destination' => (string) ( $fields['destination'] ?? '' ),
			'status_code' => (int) ( $fields['status_code'] ?? 301 ),
			'match_type'  => (string) ( $fields['match_type'] ?? 'exact' ),
		);
		// The store gets what the form sent; "active" stays as the rule had it, and a new one starts on.
		$in['active'] = $old ? (int) $old['active'] : 1;
		$r            = rankweb_redirect_native_save( $id, $in );
		if ( ! $r['ok'] ) {
			return array(
				'type'    => 'error',
				'message' => implode( ' ', array_map( 'strval', $r['errors'] ) ),
			);
		}
		return array(
			'type'    => 'success',
			'message' => 'add' === $op ? __( 'Redirect added.', 'rankweb' ) : __( 'Redirect saved.', 'rankweb' ),
		);
	}

	if ( ! in_array( $op, array( 'delete', 'enable', 'disable' ), true ) ) {
		return array(
			'type'    => 'error',
			'message' => __( 'Choose an action.', 'rankweb' ),
		);
	}
	if ( ! $ids ) {
		return array(
			'type'    => 'error',
			'message' => __( 'Select at least one redirect.', 'rankweb' ),
		);
	}
	$done   = 0;
	$errors = array();
	foreach ( $ids as $id ) {
		$old = rankweb_redirect_native_get( $id );
		if ( ! $old ) {
			continue;
		}
		if ( 'delete' === $op ) {
			$done += rankweb_redirect_native_delete( $id ) ? 1 : 0;
			continue;
		}
		$r = rankweb_redirect_native_save( $id, array_merge( $old, array( 'active' => 'enable' === $op ? 1 : 0 ) ) );
		if ( $r['ok'] ) {
			++$done;
		} else {
			$errors[] = $old['source'] . ': ' . implode( ' ', array_map( 'strval', $r['errors'] ) );
		}
	}
	$word = array(
		'delete'  => __( 'deleted', 'rankweb' ),
		'enable'  => __( 'switched on', 'rankweb' ),
		'disable' => __( 'switched off', 'rankweb' ),
	)[ $op ];
	/* translators: 1: number of redirects, 2: deleted, switched on or switched off. */
	$message = sprintf( _n( '%1$d redirect %2$s.', '%1$d redirects %2$s.', $done, 'rankweb' ), $done, $word );
	if ( $errors ) {
		return array(
			'type'    => 'error',
			'message' => trim( $message . ' ' . implode( ' ', $errors ) ),
		);
	}
	return array(
		'type'    => 'success',
		'message' => $message,
	);
}

/**
 * Reads a posted form into an operation. A row's own button (row_action "delete:12") wins over the bulk menu.
 *
 * @param array $post The posted fields (already unslashed).
 * @return array{op: string, ids: int[]}
 */
function rankweb_redirect_list_op( array $post ): array {
	$row = (string) ( $post['row_action'] ?? '' );
	if ( 1 === preg_match( '/^(delete|enable|disable|edit):(\d+)$/', $row, $m ) ) {
		return array(
			'op'  => $m[1],
			'ids' => array( (int) $m[2] ),
		);
	}
	$op = sanitize_key( (string) ( $post['do'] ?? '' ) );
	if ( 'add' === $op || 'save' === $op ) {
		return array(
			'op'  => 'add' === $op ? 'add' : 'edit',
			'ids' => 'save' === $op ? array( (int) ( $post['id'] ?? 0 ) ) : array(),
		);
	}
	$bulk = sanitize_key( (string) ( $post['bulk'] ?? '' ) );
	return array(
		'op'  => $bulk,
		'ids' => array_map( 'intval', (array) ( $post['ids'] ?? array() ) ),
	);
}

add_action(
	'admin_post_rankweb_redirect_list',
	function () {
		check_admin_referer( 'rankweb_redirect_list' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'rankweb' ), '', array( 'response' => 403 ) );
		}
		$post  = (array) wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification -- checked above; source and destination are trimmed and then checked by the store; the rest are (int) casts or fixed choices
		$state = rankweb_redirect_list_state( array(
			's'      => $post['s'] ?? '',
			'status' => $post['status'] ?? '',
			'paged'  => $post['paged'] ?? 1,
			'per_page' => $post['per_page'] ?? 0,
		) );
		$op    = rankweb_redirect_list_op( $post );
		$extra = array();
		if ( 'edit' === $op['op'] && ! isset( $post['do'] ) ) { // the Edit button only opens the form
			$extra['edit'] = $op['ids'][0] ?? 0;
		} else {
			$fields = array(
				'source'      => rankweb_redirect_rest_text( $post['source'] ?? '' ),
				'destination' => rankweb_redirect_rest_text( $post['destination'] ?? '' ),
				'status_code' => (int) ( $post['status_code'] ?? 301 ),
				'match_type'  => 'regex' === ( $post['match_type'] ?? '' ) ? 'regex' : 'exact',
			);
			$res   = rankweb_redirect_list_apply( $op['op'], $op['ids'], $fields );
			set_transient( 'rankweb_redirect_list_notice_' . get_current_user_id(), $res, 5 * MINUTE_IN_SECONDS );
			if ( 'error' === $res['type'] && 'edit' === $op['op'] ) {
				$extra['edit'] = $op['ids'][0] ?? 0; // stay on the form so the error is next to what was typed
			}
		}
		wp_safe_redirect( rankweb_redirect_list_url( $state, $extra ) );
		exit;
	}
);

/** A hidden field. */
function rankweb_redirect_list_hidden( string $name, string $value ): string {
	return '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
}

/** The form's code and match type menus (as fields), with the current values chosen. */
function rankweb_redirect_list_menus( int $code, string $type ): string {
	$codes = '<select id="rankweb-rl-code" name="status_code">';
	foreach ( rankweb_redirect_list_codes() as $c => $label ) {
		$codes .= '<option value="' . (int) $c . '"' . ( $c === $code ? ' selected="selected"' : '' ) . '>' . esc_html( $label ) . '</option>';
	}
	$codes .= '</select>';
	$match  = '<select id="rankweb-rl-match" name="match_type">';
	foreach (
		array(
			'exact' => __( 'Exact path', 'rankweb' ),
			'regex' => __( 'Pattern (regex)', 'rankweb' ),
		) as $k => $label
	) {
		$match .= '<option value="' . esc_attr( $k ) . '"' . ( $k === $type ? ' selected="selected"' : '' ) . '>' . esc_html( $label ) . '</option>';
	}
	$match .= '</select>';
	return rankweb_field( 'rankweb-rl-code', __( 'Type', 'rankweb' ), $codes ) . rankweb_field( 'rankweb-rl-match', __( 'Match', 'rankweb' ), $match );
}

/**
 * The list: notice, add form (or edit form), search and filter, the table with its buttons, pages.
 * With Rank Math's list in use: a short note and a button to Rank Math.
 */
function rankweb_redirect_list_render(): void {
	if ( 'native' !== rankweb_redirect_store() ) {
		echo '<div class="rankweb-rl">' . rankweb_state( 'partial', __( 'Rank Math keeps the redirects', 'rankweb' ), __( 'Rank Math\'s list is in use, so redirects are added, edited and deleted there.', 'rankweb' ), rankweb_btn( __( 'Open Rank Math redirections', 'rankweb' ), 'external-link', array( 'href' => admin_url( 'admin.php?page=rank-math-redirections' ), 'variant' => 'primary' ) ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		return;
	}
	rankweb_redirect_maybe_install();
	$post = admin_url( 'admin-post.php' );
	$get  = (array) $_GET; // phpcs:ignore WordPress.Security.NonceVerification -- the search, filter, page and the id of the row to edit: read only, each cleaned below
	$st   = rankweb_redirect_list_state( $get );
	$list = rankweb_redirect_native_list(
		array(
			'search'   => $st['search'],
			'status'   => $st['status'],
			'page'     => $st['paged'],
			'per_page' => $st['per'],
		)
	);

	echo '<div class="rankweb-rl">';
	$notice = get_transient( 'rankweb_redirect_list_notice_' . get_current_user_id() );
	if ( is_array( $notice ) ) {
		delete_transient( 'rankweb_redirect_list_notice_' . get_current_user_id() );
		wp_admin_notice(
			esc_html( (string) ( $notice['message'] ?? '' ) ),
			array(
				'type' => 'error' === ( $notice['type'] ?? '' ) ? 'error' : 'success',
			)
		);
	}

	$edit_id = (int) ( $get['edit'] ?? 0 );
	$editing = $edit_id > 0 ? rankweb_redirect_native_get( $edit_id ) : null;
	$state_h = rankweb_redirect_list_hidden( 's', $st['search'] ) . rankweb_redirect_list_hidden( 'status', $st['status'] ) . rankweb_redirect_list_hidden( 'paged', (string) $st['paged'] ) . rankweb_redirect_list_hidden( 'per_page', (string) $st['per'] );

	echo rankweb_h( 2, $editing ? __( 'Edit redirect', 'rankweb' ) : __( 'Add a redirect', 'rankweb' ), $editing ? 'edit' : 'add' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	echo '<form method="post" action="' . esc_url( $post ) . '"><input type="hidden" name="action" value="rankweb_redirect_list">';
	wp_nonce_field( 'rankweb_redirect_list' );
	echo $state_h . rankweb_redirect_list_hidden( 'do', $editing ? 'save' : 'add' ) . ( $editing ? rankweb_redirect_list_hidden( 'id', (string) $editing['id'] ) : '' ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from esc_attr() above
	echo '<div class="rankweb-card">';
	echo rankweb_field( 'rankweb-rl-source', __( 'Source', 'rankweb' ), '<input type="text" id="rankweb-rl-source" name="source" required maxlength="500" placeholder="/old-page/" value="' . esc_attr( $editing ? $editing['source'] : '' ) . '">', __( 'A path, or a pattern.', 'rankweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped where built.
	echo rankweb_field( 'rankweb-rl-dest', __( 'Destination', 'rankweb' ), '<input type="text" id="rankweb-rl-dest" name="destination" maxlength="2000" placeholder="/new-page/" value="' . esc_attr( $editing ? $editing['destination'] : '' ) . '">', __( 'Leave empty for 410 and 451.', 'rankweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped where built.
	echo rankweb_redirect_list_menus( $editing ? $editing['status_code'] : 301, $editing ? $editing['match_type'] : 'exact' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside
	echo '</div><p class="submit">' . rankweb_submit( $editing ? __( 'Save redirect', 'rankweb' ) : __( 'Add redirect', 'rankweb' ), $editing ? 'save' : 'add', 'primary', 'save' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped where built.
	if ( $editing ) {
		echo ' ' . rankweb_btn( __( 'Cancel', 'rankweb' ), 'x', array( 'href' => rankweb_redirect_list_url( $st ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped where built.
	}
	echo '</p></form>';

	echo rankweb_h( 2, __( 'Redirects', 'rankweb' ), 'arrow-right' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	// The toolbar: search, status, rows per page, the number of filters in use with Clear, and the result count.
	$active = ( '' !== $st['search'] ? 1 : 0 ) + ( 'all' !== $st['status'] ? 1 : 0 );
	echo '<form class="rankweb-toolbar" method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '"><input type="hidden" name="page" value="rankweb-redirects">';
	echo '<label class="screen-reader-text" for="rankweb-rl-s">' . esc_html__( 'Search redirects', 'rankweb' ) . '</label><input type="search" id="rankweb-rl-s" name="s" value="' . esc_attr( $st['search'] ) . '" placeholder="' . esc_attr__( 'Search source or destination', 'rankweb' ) . '">';
	echo '<label class="rankweb-toolbar__per" for="rankweb-rl-status">' . esc_html__( 'Status', 'rankweb' ) . ' <select id="rankweb-rl-status" name="status">';
	foreach (
		array(
			'all'      => __( 'All', 'rankweb' ),
			'active'   => __( 'On', 'rankweb' ),
			'inactive' => __( 'Off', 'rankweb' ),
		) as $k => $label
	) {
		echo '<option value="' . esc_attr( $k ) . '"' . ( $k === $st['status'] ? ' selected="selected"' : '' ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select></label><label class="rankweb-toolbar__per" for="rankweb-rl-per">' . esc_html__( 'Rows', 'rankweb' ) . ' <select id="rankweb-rl-per" name="per_page">';
	foreach ( rankweb_per_page_choices() as $n ) {
		echo '<option value="' . (int) $n . '"' . ( (int) $n === (int) $st['per'] ? ' selected="selected"' : '' ) . '>' . (int) $n . '</option>';
	}
	echo '</select></label> ' . rankweb_btn( __( 'Apply', 'rankweb' ), 'filter', array( 'type' => 'submit', 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped where built.
	if ( $active > 0 ) {
		/* translators: %d: number of filters in use. */
		echo ' ' . rankweb_pill( 'info', sprintf( _n( '%d filter active', '%d filters active', $active, 'rankweb' ), $active ), 'filter' ) . ' ' . rankweb_btn( __( 'Clear filters', 'rankweb' ), 'x', array( 'href' => rankweb_redirect_list_url( array() ), 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped where built.
	}
	if ( $list['total'] > 0 ) {
		$from = ( $list['page'] - 1 ) * $st['per'] + 1;
		/* translators: 1: first row, 2: last row, 3: total rows. */
		echo '<span class="rankweb-toolbar__count" role="status">' . esc_html( sprintf( __( 'Rows %1$s to %2$s of %3$s', 'rankweb' ), number_format_i18n( $from ), number_format_i18n( min( $list['total'], $from + $st['per'] - 1 ) ), number_format_i18n( $list['total'] ) ) ) . '</span>';
	}
	echo '</form>';

	echo '<form method="post" action="' . esc_url( $post ) . '"><input type="hidden" name="action" value="rankweb_redirect_list">';
	wp_nonce_field( 'rankweb_redirect_list' );
	echo $state_h; // phpcs:ignore WordPress.Security.EscapeOutput -- built from esc_attr() above
	echo '<div class="rankweb-toolbar"><label class="screen-reader-text" for="rankweb-rl-bulk">' . esc_html__( 'Bulk action', 'rankweb' ) . '</label><select id="rankweb-rl-bulk" name="bulk"><option value="">' . esc_html__( 'Bulk actions', 'rankweb' ) . '</option><option value="enable">' . esc_html__( 'Switch on', 'rankweb' ) . '</option><option value="disable">' . esc_html__( 'Switch off', 'rankweb' ) . '</option><option value="delete">' . esc_html__( 'Delete', 'rankweb' ) . '</option></select> ' . rankweb_btn( __( 'Apply', 'rankweb' ), 'check', array( 'type' => 'submit', 'size' => 'sm' ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped where built.
	echo '<table class="widefat rankweb-table"><thead><tr><td class="check-column"><span class="screen-reader-text">' . esc_html__( 'Select', 'rankweb' ) . '</span></td>';
	foreach ( array( __( 'Source', 'rankweb' ), __( 'Destination', 'rankweb' ), __( 'Type', 'rankweb' ), __( 'Match', 'rankweb' ), __( 'Hits', 'rankweb' ), __( 'Status', 'rankweb' ), __( 'Actions', 'rankweb' ) ) as $h ) {
		echo '<th scope="col">' . esc_html( $h ) . '</th>';
	}
	echo '</tr></thead><tbody>';
	if ( ! $list['items'] ) {
		echo '<tr class="no-items"><td colspan="8">' . rankweb_state( $active ? 'partial' : 'empty', $active ? __( 'No redirect matches', 'rankweb' ) : __( 'No redirects yet', 'rankweb' ), $active ? __( 'Clear the filters to see every redirect.', 'rankweb' ) : __( 'Add one above.', 'rankweb' ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped where built.
	}
	foreach ( $list['items'] as $r ) {
		$id   = (int) $r['id'];
		$on   = (bool) $r['active'];
		$gone = in_array( (int) $r['status_code'], RankWeb_Redirects::GONE, true );
		echo '<tr><th scope="row" class="check-column"><input type="checkbox" name="ids[]" value="' . esc_attr( (string) $id ) . '" aria-label="' . esc_attr( $r['source'] ) . '"></th>';
		echo '<td class="rankweb-rl-url" title="' . esc_attr( $r['source'] ) . '">' . esc_html( $r['source'] ) . '</td>';
		echo '<td class="rankweb-rl-url" title="' . esc_attr( $gone ? '' : $r['destination'] ) . '">' . ( $gone || '' === $r['destination'] ? '—' : esc_html( $r['destination'] ) ) . '</td>';
		echo '<td>' . esc_html( (string) (int) $r['status_code'] ) . '</td>';
		echo '<td>' . esc_html( 'regex' === $r['match_type'] ? __( 'Pattern', 'rankweb' ) : __( 'Exact', 'rankweb' ) ) . '</td>';
		echo '<td>' . esc_html( number_format_i18n( (int) $r['hits'] ) ) . '</td>';
		echo '<td>' . ( $on ? rankweb_pill( 'success', __( 'On', 'rankweb' ), '', 'sm' ) : rankweb_pill( 'neutral', __( 'Off', 'rankweb' ), 'power', 'sm' ) ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped where built.
		echo '<td><span class="rankweb-rl-actions">';
		/* translators: %s: the redirect's source path. */
		$of = static fn( string $t ): string => sprintf( $t, $r['source'] );
		/* translators: %s: the redirect's source path (the placeholder is filled in by $of above). */
		echo rankweb_ibtn( 'edit', $of( __( 'Edit %s', 'rankweb' ) ), array( 'type' => 'submit', 'name' => 'row_action', 'value' => 'edit:' . $id, 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped where built.
		/* translators: %s: the redirect's source path (the placeholder is filled in by $of above). */
		echo rankweb_ibtn( $on ? 'pause' : 'play', $of( $on ? __( 'Switch off %s', 'rankweb' ) : __( 'Switch on %s', 'rankweb' ) ), array( 'type' => 'submit', 'name' => 'row_action', 'value' => ( $on ? 'disable:' : 'enable:' ) . $id, 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped where built.
		/* translators: %s: the redirect's source path (the placeholder is filled in by $of above). */
		echo rankweb_ibtn( 'delete', $of( __( 'Delete %s', 'rankweb' ) ), array( 'type' => 'submit', 'name' => 'row_action', 'value' => 'delete:' . $id, 'size' => 'sm', 'variant' => 'danger', 'attrs' => ' data-rankweb-confirm="' . esc_attr__( 'Delete this redirect?', 'rankweb' ) . '"' ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped where built.
		echo '</span></td></tr>';
	}
	echo '</tbody></table></form>';

	if ( $list['pages'] > 1 ) {
		$links = paginate_links(
			array(
				'base'      => add_query_arg( 'paged', '%#%', rankweb_redirect_list_url( array_merge( $st, array( 'paged' => 1 ) ) ) ),
				'format'    => '',
				'current'   => $list['page'],
				'total'     => $list['pages'],
				'prev_text' => '‹',
				'next_text' => '›',
			)
		);
		echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( (string) $links ) . '</div></div>';
	}
	echo '</div>';
}
