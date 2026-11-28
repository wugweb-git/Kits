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
	return add_query_arg( $extra + $args, admin_url( 'admin.php' ) );
}

/**
 * The search, status filter and page from a request's fields.
 *
 * @param array $in $_GET, or the hidden fields of a posted form.
 * @return array{search: string, status: string, paged: int}
 */
function rankweb_redirect_list_state( array $in ): array {
	$status = sanitize_key( (string) ( $in['status'] ?? 'all' ) );
	return array(
		'search' => substr( sanitize_text_field( wp_unslash( (string) ( $in['s'] ?? '' ) ) ), 0, 100 ),
		'status' => in_array( $status, array( 'active', 'inactive' ), true ) ? $status : 'all',
		'paged'  => max( 1, (int) ( $in['paged'] ?? 1 ) ),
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

/** The few rules this list needs; scoped to .rankweb-rl, white, grey and black. */
function rankweb_redirect_list_style(): void {
	wp_register_style( 'rankweb-redirect-list', false, array(), defined( 'RANKWEB_VERSION' ) ? RANKWEB_VERSION : '1' );
	wp_enqueue_style( 'rankweb-redirect-list' );
	wp_add_inline_style(
		'rankweb-redirect-list',
		'.rankweb-rl{max-width:1100px;margin:0 0 2em}.rankweb-rl h2{margin:1.2em 0 .6em;font-size:16px;color:#141414}.rankweb-rl .rankweb-rl-box{background:#fff;border:1px solid #dcdcde;padding:12px 16px;margin:0 0 12px}.rankweb-rl .rankweb-rl-fields{display:flex;flex-wrap:wrap;gap:8px 12px;align-items:flex-end}.rankweb-rl .rankweb-rl-fields label{display:flex;flex-direction:column;gap:4px;font-size:12px;color:#50575e}.rankweb-rl .rankweb-rl-fields input[type=text],.rankweb-rl .rankweb-rl-fields select{min-width:160px;max-width:100%}.rankweb-rl .rankweb-rl-wide{flex:1 1 220px}.rankweb-rl .rankweb-rl-bar{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:0 0 8px}.rankweb-rl .rankweb-rl-scroll{overflow-x:auto}.rankweb-rl td,.rankweb-rl th{vertical-align:top}.rankweb-rl .rankweb-rl-url{word-break:break-all}.rankweb-rl .rankweb-rl-actions{min-width:92px}.rankweb-rl .rankweb-rl-actions .button{margin:0 4px 4px 0}.rankweb-rl .rankweb-rl-off{color:#6b6b6b}.rankweb-rl .tablenav-pages{margin:8px 0}'
	);
}

/** A hidden field. */
function rankweb_redirect_list_hidden( string $name, string $value ): string {
	return '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
}

/** The form's code and match type menus, with the current values chosen. */
function rankweb_redirect_list_menus( int $code, string $type ): string {
	$out = '<label>' . esc_html__( 'Type', 'rankweb' ) . '<select name="status_code">';
	foreach ( rankweb_redirect_list_codes() as $c => $label ) {
		$out .= '<option value="' . (int) $c . '"' . ( $c === $code ? ' selected="selected"' : '' ) . '>' . esc_html( $label ) . '</option>';
	}
	$out .= '</select></label><label>' . esc_html__( 'Match', 'rankweb' ) . '<select name="match_type">';
	foreach (
		array(
			'exact' => __( 'Exact path', 'rankweb' ),
			'regex' => __( 'Pattern (regex)', 'rankweb' ),
		) as $k => $label
	) {
		$out .= '<option value="' . esc_attr( $k ) . '"' . ( $k === $type ? ' selected="selected"' : '' ) . '>' . esc_html( $label ) . '</option>';
	}
	return $out . '</select></label>';
}

/**
 * The list: notice, add form (or edit form), search and filter, the table with its buttons, pages.
 * With Rank Math's list in use: a short note and a button to Rank Math.
 */
function rankweb_redirect_list_render(): void {
	if ( 'native' !== rankweb_redirect_store() ) {
		echo '<div class="rankweb-rl"><p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=rank-math-redirections' ) ) . '">' . esc_html__( 'Open Rank Math redirections', 'rankweb' ) . '</a></p></div>';
		return;
	}
	rankweb_redirect_maybe_install();
	rankweb_redirect_list_style();
	$post = admin_url( 'admin-post.php' );
	$get  = (array) $_GET; // phpcs:ignore WordPress.Security.NonceVerification -- the search, filter, page and the id of the row to edit: read only, each cleaned below
	$st   = rankweb_redirect_list_state( $get );
	$list = rankweb_redirect_native_list(
		array(
			'search'   => $st['search'],
			'status'   => $st['status'],
			'page'     => $st['paged'],
			'per_page' => RANKWEB_REDIRECT_LIST_PER_PAGE,
		)
	);

	echo '<div class="rankweb-rl">';
	$notice = get_transient( 'rankweb_redirect_list_notice_' . get_current_user_id() );
	if ( is_array( $notice ) ) {
		delete_transient( 'rankweb_redirect_list_notice_' . get_current_user_id() );
		wp_admin_notice(
			esc_html( (string) ( $notice['message'] ?? '' ) ),
			array(
				'type'        => 'error' === ( $notice['type'] ?? '' ) ? 'error' : 'success',
				'dismissible' => true,
			)
		);
	}

	$edit_id = (int) ( $get['edit'] ?? 0 );
	$editing = $edit_id > 0 ? rankweb_redirect_native_get( $edit_id ) : null;
	$state_h = rankweb_redirect_list_hidden( 's', $st['search'] ) . rankweb_redirect_list_hidden( 'status', $st['status'] ) . rankweb_redirect_list_hidden( 'paged', (string) $st['paged'] );

	echo '<h2>' . esc_html( $editing ? __( 'Edit redirect', 'rankweb' ) : __( 'Add a redirect', 'rankweb' ) ) . '</h2>';
	echo '<form class="rankweb-rl-box" method="post" action="' . esc_url( $post ) . '"><input type="hidden" name="action" value="rankweb_redirect_list">';
	wp_nonce_field( 'rankweb_redirect_list' );
	echo $state_h . rankweb_redirect_list_hidden( 'do', $editing ? 'save' : 'add' ) . ( $editing ? rankweb_redirect_list_hidden( 'id', (string) $editing['id'] ) : '' ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from esc_attr() above
	echo '<div class="rankweb-rl-fields">';
	echo '<label class="rankweb-rl-wide">' . esc_html__( 'Source (path, or a pattern)', 'rankweb' ) . '<input type="text" name="source" required maxlength="500" placeholder="/old-page/" value="' . esc_attr( $editing ? $editing['source'] : '' ) . '"></label>';
	echo '<label class="rankweb-rl-wide">' . esc_html__( 'Destination (empty for 410 and 451)', 'rankweb' ) . '<input type="text" name="destination" maxlength="2000" placeholder="/new-page/" value="' . esc_attr( $editing ? $editing['destination'] : '' ) . '"></label>';
	echo rankweb_redirect_list_menus( $editing ? $editing['status_code'] : 301, $editing ? $editing['match_type'] : 'exact' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside
	echo '<button type="submit" class="button button-primary">' . esc_html( $editing ? __( 'Save redirect', 'rankweb' ) : __( 'Add redirect', 'rankweb' ) ) . '</button>';
	if ( $editing ) {
		echo '<a class="button" href="' . esc_url( rankweb_redirect_list_url( $st ) ) . '">' . esc_html__( 'Cancel', 'rankweb' ) . '</a>';
	}
	echo '</div></form>';

	echo '<h2>' . esc_html__( 'Redirects', 'rankweb' ) . '</h2>';
	echo '<form class="rankweb-rl-bar" method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '"><input type="hidden" name="page" value="rankweb-redirects">';
	echo '<label class="screen-reader-text" for="rankweb-rl-s">' . esc_html__( 'Search redirects', 'rankweb' ) . '</label><input type="search" id="rankweb-rl-s" name="s" value="' . esc_attr( $st['search'] ) . '" placeholder="' . esc_attr__( 'Search source or destination', 'rankweb' ) . '">';
	echo '<label class="screen-reader-text" for="rankweb-rl-status">' . esc_html__( 'Status', 'rankweb' ) . '</label><select id="rankweb-rl-status" name="status">';
	foreach (
		array(
			'all'      => __( 'All', 'rankweb' ),
			'active'   => __( 'On', 'rankweb' ),
			'inactive' => __( 'Off', 'rankweb' ),
		) as $k => $label
	) {
		echo '<option value="' . esc_attr( $k ) . '"' . ( $k === $st['status'] ? ' selected="selected"' : '' ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select><button type="submit" class="button">' . esc_html__( 'Filter', 'rankweb' ) . '</button>';
	/* translators: %s: number of redirects. */
	echo '<span>' . esc_html( sprintf( _n( '%s redirect', '%s redirects', $list['total'], 'rankweb' ), number_format_i18n( $list['total'] ) ) ) . '</span></form>';

	echo '<form method="post" action="' . esc_url( $post ) . '"><input type="hidden" name="action" value="rankweb_redirect_list">';
	wp_nonce_field( 'rankweb_redirect_list' );
	echo $state_h; // phpcs:ignore WordPress.Security.EscapeOutput -- built from esc_attr() above
	echo '<div class="rankweb-rl-bar"><label class="screen-reader-text" for="rankweb-rl-bulk">' . esc_html__( 'Bulk action', 'rankweb' ) . '</label><select id="rankweb-rl-bulk" name="bulk"><option value="">' . esc_html__( 'Bulk actions', 'rankweb' ) . '</option><option value="enable">' . esc_html__( 'Switch on', 'rankweb' ) . '</option><option value="disable">' . esc_html__( 'Switch off', 'rankweb' ) . '</option><option value="delete">' . esc_html__( 'Delete', 'rankweb' ) . '</option></select><button type="submit" class="button" name="do" value="bulk">' . esc_html__( 'Apply', 'rankweb' ) . '</button></div>';
	echo '<div class="rankweb-rl-scroll"><table class="widefat striped"><thead><tr><td class="check-column"><span class="screen-reader-text">' . esc_html__( 'Select', 'rankweb' ) . '</span></td>';
	foreach ( array( __( 'Source', 'rankweb' ), __( 'Destination', 'rankweb' ), __( 'Type', 'rankweb' ), __( 'Match', 'rankweb' ), __( 'Hits', 'rankweb' ), __( 'Active', 'rankweb' ), __( 'Actions', 'rankweb' ) ) as $h ) {
		echo '<th scope="col">' . esc_html( $h ) . '</th>';
	}
	echo '</tr></thead><tbody>';
	if ( ! $list['items'] ) {
		echo '<tr><td colspan="8">' . esc_html__( 'No redirects found.', 'rankweb' ) . '</td></tr>';
	}
	foreach ( $list['items'] as $r ) {
		$id  = (int) $r['id'];
		$on  = (bool) $r['active'];
		$gone = in_array( (int) $r['status_code'], RankWeb_Redirects::GONE, true );
		echo '<tr' . ( $on ? '' : ' class="rankweb-rl-off"' ) . '><th scope="row" class="check-column"><input type="checkbox" name="ids[]" value="' . esc_attr( (string) $id ) . '" aria-label="' . esc_attr( $r['source'] ) . '"></th>';
		echo '<td class="rankweb-rl-url">' . esc_html( $r['source'] ) . '</td>';
		echo '<td class="rankweb-rl-url">' . ( $gone || '' === $r['destination'] ? '—' : esc_html( $r['destination'] ) ) . '</td>';
		echo '<td>' . esc_html( (string) (int) $r['status_code'] ) . '</td>';
		echo '<td>' . esc_html( 'regex' === $r['match_type'] ? __( 'Pattern', 'rankweb' ) : __( 'Exact', 'rankweb' ) ) . '</td>';
		echo '<td>' . esc_html( number_format_i18n( (int) $r['hits'] ) ) . '</td>';
		echo '<td>' . esc_html( $on ? __( 'On', 'rankweb' ) : __( 'Off', 'rankweb' ) ) . '</td>';
		echo '<td class="rankweb-rl-actions">';
		echo '<button type="submit" class="button" name="row_action" value="edit:' . esc_attr( (string) $id ) . '">' . esc_html__( 'Edit', 'rankweb' ) . '</button>';
		echo '<button type="submit" class="button" name="row_action" value="' . ( $on ? 'disable' : 'enable' ) . ':' . esc_attr( (string) $id ) . '">' . esc_html( $on ? __( 'Switch off', 'rankweb' ) : __( 'Switch on', 'rankweb' ) ) . '</button>';
		echo '<button type="submit" class="button" name="row_action" value="delete:' . esc_attr( (string) $id ) . '" onclick="return confirm(this.getAttribute(\'data-confirm\'))" data-confirm="' . esc_attr__( 'Delete this redirect?', 'rankweb' ) . '">' . esc_html__( 'Delete', 'rankweb' ) . '</button>';
		echo '</td></tr>';
	}
	echo '</tbody></table></div></form>';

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
