<?php
/**
 * To review, Enrichment review and Logs (Rejected, Relay log, Change log) as
 * plain WordPress admin screens drawn on the server. Keywords, Rules, Places and Workers are in
 * sourceweb-screens-config.php. Part one (Sources and AI models) is sourceweb-screens-basic.php.
 *
 * Every screen reads what the plugin already stores through the functions and route callbacks the REST routes
 * use (sourceweb_rest_rejected() and the like are called in-process with a request object, so the filtering, sorting
 * and paging are the same code). Reading is by GET (search, view, sort and page only); every change is a POST to
 * admin-post.php with a nonce and a capability check, and comes back to the screen with a one-line notice kept in a
 * short-lived per-user transient (never in the address). *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The screens drawn here: screen => [ callback, capability ]. Sources, AI models and Settings are drawn by
 * sourceweb-screens-basic.php and sourceweb-ui.php.
 *
 * @return array<string, array{0: callable, 1: string}>
 */
function sourceweb_scr_screens(): array {
	$src = defined( 'SOURCEWEB_SRC_CAP' ) ? SOURCEWEB_SRC_CAP : 'manage_options';
	return array(
		'review'     => array( 'sourceweb_scr_screen_review', defined( 'SOURCEWEB_REVIEW_CAP' ) ? SOURCEWEB_REVIEW_CAP : 'manage_options' ),
		'enrichment' => array( 'sourceweb_scr_screen_enrichment', defined( 'SOURCEWEB_ENRICH_CAP' ) ? SOURCEWEB_ENRICH_CAP : 'manage_options' ),
		'keywords'   => array( 'sourceweb_scr_screen_keywords', $src ),
		'rules'      => array( 'sourceweb_scr_screen_rules', $src ),
		'places'     => array( 'sourceweb_scr_screen_places', $src ),
		'workers'    => array( 'sourceweb_scr_screen_workers', $src ),
		'logs'       => array( 'sourceweb_scr_screen_logs', $src ),
	);
}

/**
 * The views of the Logs screen: view => [ label, callback, capability ], in the order of the sub-navigation. The first is
 * the one shown when the address names none.
 *
 * @return array<string, array{0: string, 1: callable, 2: string}>
 */
function sourceweb_scr_log_views(): array {
	$src = defined( 'SOURCEWEB_SRC_CAP' ) ? SOURCEWEB_SRC_CAP : 'manage_options';
	return array(
		'rejected'  => array( __( 'Rejected', 'sourceweb' ), 'sourceweb_scr_screen_rejected', $src ),
		'relay-log' => array( __( 'Relay log', 'sourceweb' ), 'sourceweb_scr_screen_relay', $src ),
		'log'       => array( __( 'Change log', 'sourceweb' ), 'sourceweb_scr_screen_changes', $src ),
	);
}

/**
 * The view the address asks for (&view=…): one the person may open, else the first of those they may.
 *
 * @param array $views sourceweb_scr_log_views().
 * @return string The view, or '' when they may open none.
 */
function sourceweb_scr_log_view( array $views ): string {
	$ask = sanitize_key( wp_unslash( $_GET['view'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which view to show; nothing is saved here
	if ( isset( $views[ $ask ] ) && current_user_can( $views[ $ask ][2] ) ) {
		return $ask;
	}
	foreach ( $views as $k => $v ) {
		if ( current_user_can( $v[2] ) ) {
			return $k;
		}
	}
	return '';
}

/** Logs: a small sub-navigation (links) over the Rejected, Relay log and Change log views; each view keeps its own capability. */
function sourceweb_scr_screen_logs(): void {
	$views = sourceweb_scr_log_views();
	$now   = sourceweb_scr_log_view( $views );
	if ( '' === $now ) {
		return;
	}
	$items = array();
	foreach ( $views as $k => $v ) {
		if ( current_user_can( $v[2] ) ) {
			$items[] = array(
				'url'     => sourceweb_ui_url( $k ),
				'label'   => $v[0],
				'current' => $k === $now,
				'count'   => null,
			);
		}
	}
	sourceweb_ui_pills( $items, __( 'Logs', 'sourceweb' ) );
	call_user_func( $views[ $now ][1] );
}

/**
 * Draw a screen from the list above. False when the screen is not one of them or the person may not open it (the
 * caller then shows what it showed before).
 *
 * @param string $screen Screen key.
 */
function sourceweb_scr_render( string $screen ): bool {
	$all = sourceweb_scr_screens();
	if ( ! isset( $all[ $screen ] ) || ! current_user_can( $all[ $screen ][1] ) ) {
		return false;
	}
	call_user_func( $all[ $screen ][0] );
	return true;
}

/* ---------- Addresses, notices, guards ---------- */

/**
 * The query arguments that open a screen (page and tab).
 *
 * @param string $screen Screen key.
 */
function sourceweb_scr_args( string $screen ): array {
	$args = array();
	parse_str( (string) wp_parse_url( sourceweb_ui_url( $screen ), PHP_URL_QUERY ), $args );
	return array_map( 'strval', $args );
}

/**
 * A screen's address, with more query arguments.
 *
 * @param string $screen Screen key.
 * @param array  $args   More arguments.
 */
function sourceweb_scr_url( string $screen, array $args = array() ): string {
	return add_query_arg( array_map( 'rawurlencode', array_filter( $args, static fn( $v ) => '' !== (string) $v ) ), sourceweb_ui_url( $screen ) );
}

/**
 * One line to show on the next load of a screen (kept 60 seconds for this person only; nothing goes in the address).
 *
 * @param string $type success, error, warning or info.
 * @param string $text The line.
 */
function sourceweb_scr_flash( string $type, string $text ): void {
	set_transient( 'sourceweb_scr_flash_' . get_current_user_id(), array( $type, $text ), 60 );
}

/** Show the line a form left, once. */
function sourceweb_scr_notice(): void {
	$key  = 'sourceweb_scr_flash_' . get_current_user_id();
	$flash = get_transient( $key );
	if ( is_array( $flash ) && isset( $flash[1] ) ) {
		delete_transient( $key );
		$type = in_array( $flash[0], array( 'success', 'error', 'warning', 'info' ), true ) ? $flash[0] : 'info';
		wp_admin_notice( esc_html( (string) $flash[1] ), array( 'type' => $type ) );
	}
	if ( function_exists( 'sourceweb_scr_basic_notice' ) ) {
		sourceweb_scr_basic_notice(); // the notices of Sources and AI models (a code in the address)
	}
}

/**
 * Back to a screen with a line. Ends the request.
 *
 * @param string $screen Screen key.
 * @param string $type   success, error, warning or info.
 * @param string $text   The line.
 * @param array  $args   More arguments for the address.
 */
function sourceweb_scr_back( string $screen, string $type, string $text, array $args = array() ): void {
	sourceweb_scr_flash( $type, $text );
	wp_safe_redirect( sourceweb_scr_url( $screen, $args ) );
	exit;
}

/**
 * The guard of every change: POST only, the capability, then the nonce (in that order, as the screens of part one).
 *
 * @param string $nonce_action The nonce's action.
 * @param string $cap          Capability.
 */
function sourceweb_scr_guard( string $nonce_action, string $cap ): void {
	if ( 'POST' !== strtoupper( (string) ( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) ) ) {
		wp_die( esc_html__( 'This action needs a form post.', 'sourceweb' ), 405 );
	}
	if ( ! current_user_can( $cap ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'sourceweb' ), 403 );
	}
	check_admin_referer( $nonce_action );
}

/**
 * Open a form that posts to admin-post.php with its action, nonce and hidden fields.
 *
 * @param string $action Action (the admin_post_ hook, also the nonce action).
 * @param array  $hidden Name => value.
 * @param string $class  Form class.
 */
function sourceweb_scr_form( string $action, array $hidden = array(), string $class = '' ): void {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( '' !== $class ? ' class="' . esc_attr( $class ) . '"' : '' ) . '>';
	echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
	foreach ( $hidden as $k => $v ) {
		echo '<input type="hidden" name="' . esc_attr( (string) $k ) . '" value="' . esc_attr( (string) $v ) . '">';
	}
	wp_nonce_field( $action );
}

/**
 * Wrap a screen: the title and the "needs" line for something that cannot exist without another plugin.
 *
 * @param string $text Plain words, already translated.
 */
function sourceweb_scr_limit( string $text ): void {
	wp_admin_notice( esc_html( $text ), array( 'type' => 'info', 'additional_classes' => array( 'inline' ) ) );
}

/* ---------- A list: views, search, sortable columns, pages ---------- */

/** The list controls from the address (read only). */
function sourceweb_scr_query(): array {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- list controls only (view, search, sort, page); nothing is saved.
	$order = sanitize_key( wp_unslash( $_GET['sw_order'] ?? '' ) );
	$q     = array(
		'view'    => sanitize_key( wp_unslash( $_GET['sw_view'] ?? '' ) ),
		'search'  => sanitize_text_field( wp_unslash( $_GET['sw_s'] ?? '' ) ),
		'orderby' => sanitize_key( wp_unslash( $_GET['sw_orderby'] ?? '' ) ),
		'order'   => 'desc' === $order ? 'desc' : 'asc',
		'page'    => max( 1, absint( $_GET['sw_page'] ?? 1 ) ),
		'per'     => sourceweb_per_page_arg( 0 ), // 0: the list's own number
	);
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	return $q;
}

/**
 * A route callback's data, called in-process (the same filtering, sorting and paging as the routes).
 *
 * @param callable $cb     A callback taking a WP_REST_Request (sourceweb_rest_rejected and the like).
 * @param array    $params Its parameters.
 */
function sourceweb_scr_data( callable $cb, array $params ): array {
	$req = new WP_REST_Request( 'GET', '/' );
	$req->set_query_params( $params );
	$res = $cb( $req );
	if ( $res instanceof WP_REST_Response ) {
		return (array) $res->get_data();
	}
	if ( is_wp_error( $res ) ) {
		return array( 'error' => $res->get_error_message() );
	}
	return (array) $res;
}

/**
 * Draw a list the way the sourceweb_list() answer has it: the views as pills, the table toolbar (search, rows, filters in use,
 * result count), then the table.
 *
 * @param string $screen Screen key (where the links go).
 * @param array  $res    { rows, total, page, pages, per, view, views: [ { value, label, count } ] }.
 * @param array  $cols   key => [ label, sortable (bool), cell: callable( row ): string of HTML already escaped ].
 * @param array  $q      sourceweb_scr_query().
 * @param string $label  The search box's label.
 * @param string $empty  What an empty list says.
 * @param array  $keep   More address arguments to keep (view, search and sort are kept by this function).
 */
function sourceweb_scr_list( string $screen, array $res, array $cols, array $q, string $label, string $empty, array $keep = array() ): void {
	$base  = sourceweb_scr_url( $screen, $keep );
	$view  = (string) ( $res['view'] ?? '' );
	$per   = (int) ( $res['per'] ?? 0 );
	$keepq = array(
		'sw_view'    => $view,
		'sw_s'       => $q['search'],
		'sw_orderby' => $q['orderby'],
		'sw_order'   => '' !== $q['orderby'] ? $q['order'] : '',
		'sw_per'     => (string) ( $q['per'] ?: '' ),
	);
	if ( ! empty( $res['views'] ) && count( $res['views'] ) > 1 ) {
		$items = array();
		foreach ( $res['views'] as $v ) {
			$items[] = array(
				'url'     => add_query_arg( array_map( 'rawurlencode', array_filter( array( 'sw_view' => (string) $v['value'], 'sw_s' => $q['search'], 'sw_per' => $keepq['sw_per'] ), 'strlen' ) ), $base ),
				'label'   => (string) $v['label'],
				'current' => (string) $v['value'] === $view,
				'count'   => (int) $v['count'],
			);
		}
		sourceweb_ui_pills( $items, $label );
	}
	sourceweb_toolbar(
		array(
			'id'           => 'sw-' . $screen,
			'hidden'       => sourceweb_scr_args( $screen ) + $keep + array( 'sw_view' => $view, 'sw_orderby' => $q['orderby'], 'sw_order' => '' !== $q['orderby'] ? $q['order'] : '' ),
			'search_label' => $label,
			'search'       => $q['search'],
			'per'          => $per,
			'total'        => (int) ( $res['total'] ?? 0 ),
			'page'         => (int) ( $res['page'] ?? 1 ),
			'clear'        => sourceweb_scr_url( $screen, $keep ),
		)
	);

	if ( empty( $res['rows'] ) ) {
		echo sourceweb_state( 'empty', $empty, '' !== $q['search'] ? __( 'Nothing matches the search. Change the words or clear the filters.', 'sourceweb' ) : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		return;
	}
	echo '<table class="widefat striped"><thead><tr>';
	foreach ( $cols as $key => $c ) {
		if ( ! empty( $c[1] ) ) {
			$dir  = $q['orderby'] === $key && 'asc' === $q['order'] ? 'desc' : 'asc';
			$href = add_query_arg( array_map( 'rawurlencode', array_filter( array( 'sw_view' => $view, 'sw_s' => $q['search'], 'sw_per' => $keepq['sw_per'], 'sw_orderby' => $key, 'sw_order' => $dir ), 'strlen' ) ), $base );
			echo '<th scope="col"' . ( $q['orderby'] === $key ? ' aria-sort="' . ( 'asc' === $q['order'] ? 'ascending' : 'descending' ) . '"' : '' ) . '><a href="' . esc_url( $href ) . '">' . esc_html( (string) $c[0] ) . ( $q['orderby'] === $key ? ' ' . sourceweb_icon( 'asc' === $q['order'] ? 'arrow-up' : 'arrow-down' ) : '' ) . '</a></th>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- an icon.
		} else {
			echo '<th scope="col">' . esc_html( (string) $c[0] ) . '</th>';
		}
	}
	echo '</tr></thead><tbody>';
	foreach ( (array) ( $res['rows'] ?? array() ) as $r ) {
		echo '<tr>';
		foreach ( $cols as $c ) {
			echo '<td>' . call_user_func( $c[2], $r ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput -- every cell callback returns escaped HTML.
		}
		echo '</tr>';
	}
	echo '</tbody></table>';
	sourceweb_scr_pages( $base, $keepq, (int) ( $res['page'] ?? 1 ), (int) ( $res['pages'] ?? 1 ), (int) ( $res['total'] ?? 0 ) );
}

/**
 * Page links under a list.
 *
 * @param string $base  The screen's address.
 * @param array  $keepq Controls to keep.
 * @param int    $page  Page now.
 * @param int    $pages Pages.
 * @param int    $total Rows in all.
 */
function sourceweb_scr_pages( string $base, array $keepq, int $page, int $pages, int $total ): void {
	if ( $pages < 2 ) {
		return;
	}
	$links = paginate_links(
		array(
			'base'      => add_query_arg( array_map( 'rawurlencode', array_filter( $keepq, 'strlen' ) ), $base ) . '&sw_page=%#%',
			'format'    => '',
			'current'   => $page,
			'total'     => $pages,
			'type'      => 'plain',
			'prev_text' => '&laquo;',
			'next_text' => '&raquo;',
		)
	);
	/* translators: %s: number of rows. */
	echo '<div class="tablenav"><div class="tablenav-pages"><span class="displaying-num">' . esc_html( sprintf( _n( '%s row', '%s rows', $total, 'sourceweb' ), number_format_i18n( $total ) ) ) . '</span> ' . wp_kses_post( (string) $links ) . '</div></div>';
}

/* ---------- Rejected, Relay log, Change log (read only) ---------- */

/** Rejected: the items the relevance check refused, and the manual re-check of published items. */
function sourceweb_scr_screen_rejected(): void {
	$q   = sourceweb_scr_query();
	$res = sourceweb_scr_data( 'sourceweb_rest_rejected', $q );
	echo '<p>' . esc_html__( 'Items the relevance check refused, with the reason. They were never created. An item from an allowed publisher is rarely refused: worth a look.', 'sourceweb' ) . '</p>';
	sourceweb_scr_list(
		'rejected',
		$res,
		array(
			'title'  => array(
				__( 'Item', 'sourceweb' ),
				false,
				static function ( $r ) {
					$link = '' !== (string) $r['url'] ? '<a href="' . esc_url( (string) $r['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( (string) $r['title'] ) . '</a>' : esc_html( (string) $r['title'] );
					return $link . ' <span class="description">— ' . esc_html( (string) $r['host'] ) . '</span>' . ( '' !== (string) $r['problem'] ? '<br><strong>' . esc_html( (string) $r['problem'] ) . '</strong>' : '' );
				},
			),
			'type'   => array( __( 'Type', 'sourceweb' ), true, static fn( $r ) => esc_html( (string) $r['type'] ) ),
			'found'  => array( __( 'Found by', 'sourceweb' ), true, static fn( $r ) => esc_html( (string) $r['found'] ) ),
			'reason' => array( __( 'Reason', 'sourceweb' ), false, static fn( $r ) => esc_html( (string) $r['reason'] ) ),
			'at'     => array( __( 'Date', 'sourceweb' ), true, static fn( $r ) => esc_html( (string) $r['at'] ) ),
		),
		$q,
		__( 'Search rejected items', 'sourceweb' ),
		__( 'Nothing rejected.', 'sourceweb' )
	);

	echo '<h2>' . esc_html__( 'Check published items against the rules', 'sourceweb' ) . '</h2>';
	echo '<p>' . esc_html__( 'Looks at the newest 300 published news items and lists those the current rules would refuse (archive or tag pages, job vacancies). Nothing is changed.', 'sourceweb' ) . '</p>';
	$found = get_transient( 'sourceweb_scr_recheck_' . get_current_user_id() );
	if ( is_array( $found ) ) {
		if ( ! $found['flagged'] ) {
			/* translators: %d: items looked at. */
			echo sourceweb_state( 'empty', sprintf( __( 'Checked %d items: none would be refused.', 'sourceweb' ), (int) $found['checked'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		} else {
			echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Item', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'Reason', 'sourceweb' ) . '</th></tr></thead><tbody>';
			foreach ( $found['flagged'] as $f ) {
				echo '<tr><td><a href="' . esc_url( (string) $f['edit'] ) . '">' . esc_html( (string) $f['title'] ) . '</a></td><td>' . esc_html( (string) $f['reason'] ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
	}
	sourceweb_scr_form( 'sourceweb_scr_recheck' );
	echo sourceweb_actions( sourceweb_btn( __( 'Check now', 'sourceweb' ), 'checklist', array( 'type' => 'submit' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form>';
}

// Re-check: runs the read-only check and keeps its answer for this person for ten minutes.
add_action( 'admin_post_sourceweb_scr_recheck', 'sourceweb_scr_handle_recheck' );

/** The re-check button. */
function sourceweb_scr_handle_recheck(): void {
	sourceweb_scr_guard( 'sourceweb_scr_recheck', defined( 'SOURCEWEB_SRC_CAP' ) ? SOURCEWEB_SRC_CAP : 'manage_options' );
	$out = function_exists( 'sourceweb_recheck_published' ) ? sourceweb_recheck_published() : array( 'checked' => 0, 'flagged' => array() );
	set_transient( 'sourceweb_scr_recheck_' . get_current_user_id(), $out, 10 * MINUTE_IN_SECONDS );
	sourceweb_scr_back( 'rejected', 'success', __( 'Checked. The list is below. Nothing was changed.', 'sourceweb' ) );
}

/** Relay log: every request the workers made through this site. */
function sourceweb_scr_screen_relay(): void {
	$q   = sourceweb_scr_query();
	$res = sourceweb_scr_data( 'sourceweb_rest_relay_log', $q );
	echo '<p>' . esc_html__( 'Every request the workers made through this site for a publisher that refuses GitHub (the last 200). Each source has its relay switch on Sources.', 'sourceweb' ) . '</p>';
	sourceweb_scr_list(
		'relay-log',
		$res,
		array(
			'at'     => array( __( 'Time', 'sourceweb' ), true, static fn( $r ) => esc_html( (string) $r['when'] ) ),
			'host'   => array( __( 'Host', 'sourceweb' ), true, static fn( $r ) => esc_html( (string) $r['host'] ) ),
			'path'   => array( __( 'Path', 'sourceweb' ), false, static fn( $r ) => esc_html( (string) $r['path'] ) ),
			'status' => array( __( 'Result', 'sourceweb' ), true, static fn( $r ) => ( $r['ok'] ? '' : '<strong>' ) . esc_html( (string) $r['status'] ) . ( $r['ok'] ? '' : '</strong>' ) ),
			'bytes'  => array( __( 'Size', 'sourceweb' ), true, static fn( $r ) => esc_html( (string) $r['size'] ) ),
			'ms'     => array( __( 'Time taken', 'sourceweb' ), true, static fn( $r ) => esc_html( (int) $r['ms'] . ' ms' ) ),
			'note'   => array( __( 'Note', 'sourceweb' ), false, static fn( $r ) => esc_html( (string) $r['note'] ) ),
		),
		$q,
		__( 'Search requests', 'sourceweb' ),
		__( 'None yet.', 'sourceweb' )
	);
}

/** Change log: who changed what, when. */
function sourceweb_scr_screen_changes(): void {
	$q   = sourceweb_scr_query();
	$res = sourceweb_scr_data( 'sourceweb_rest_changes', $q );
	echo '<p>' . esc_html__( 'Who changed what on these screens and when, with the value before and after (newest first, the last 1,000).', 'sourceweb' ) . '</p>';
	sourceweb_scr_list(
		'log',
		$res,
		array(
			'at'     => array( __( 'When', 'sourceweb' ), true, static fn( $r ) => esc_html( (string) $r['at'] ) ),
			'user'   => array( __( 'Who', 'sourceweb' ), true, static fn( $r ) => esc_html( (string) $r['user'] ) ),
			'tab'    => array( __( 'Tab', 'sourceweb' ), true, static fn( $r ) => esc_html( (string) $r['tab'] ) ),
			'what'   => array( __( 'What changed', 'sourceweb' ), false, static fn( $r ) => esc_html( (string) $r['what'] ) ),
			'change' => array( __( 'Old → new', 'sourceweb' ), false, static fn( $r ) => '' !== (string) $r['change'] ? esc_html( (string) $r['change'] ) : '—' ),
		),
		$q,
		__( 'Search changes', 'sourceweb' ),
		__( 'No changes yet.', 'sourceweb' )
	);
}

/* ---------- To review ---------- */

/**
 * To review: everything that came in automatically and waits for a person. Publish puts an item live; Reject moves it to
 * Drafts with a note. One row at a time, ticked rows together, or every item of the view.
 */
function sourceweb_scr_screen_review(): void {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- list filters only; nothing is saved.
	$q = sourceweb_scr_query();
	$q = array(
		'type'    => $q['view'],
		'search'  => $q['search'],
		'orderby' => $q['orderby'],
		'order'   => $q['order'],
		'page'    => $q['page'],
		'per'     => $q['per'],
		'source'  => sanitize_text_field( wp_unslash( $_GET['sw_source'] ?? '' ) ),
		'why'     => sanitize_text_field( wp_unslash( $_GET['sw_why'] ?? '' ) ),
	);
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	$items = array_map( 'sourceweb_review_row', sourceweb_review_items() );
	$res   = sourceweb_review_list( $items, $q, sourceweb_review_types() );
	$type  = (string) $res['type'];
	$view  = array_map(
		static fn( $v ) => array(
			'value' => $v['value'],
			'label' => $v['label'],
			'count' => $v['count'],
		),
		$res['views']
	);
	echo '<p>' . esc_html__( 'Everything that came in automatically and is waiting for a person: news, Library items, opportunities, press and research, with why each was held. Publish puts an item live. Reject moves it to Drafts with a note (nothing is deleted).', 'sourceweb' ) . '</p>';
	if ( ! $items ) {
		echo sourceweb_state( 'empty', __( 'Review queue is clear', 'sourceweb' ), __( 'There are currently no pending or held items waiting for editorial review.', 'sourceweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		return;
	}
	$per  = (int) ( $res['per'] ?? SOURCEWEB_REVIEW_PER_PAGE );
	$keep = array_filter( array( 'sw_source' => $q['source'], 'sw_why' => $q['why'] ), 'strlen' );
	$base = sourceweb_scr_url( 'review' );

	// The type views (pills), then the toolbar: search, source and reason filters, rows per page, filters in use, result count.
	$pills = array();
	foreach ( $view as $v ) {
		$pills[] = array(
			'url'     => add_query_arg( array_map( 'rawurlencode', array_filter( array( 'sw_view' => (string) $v['value'], 'sw_per' => (string) ( $q['per'] ?? '' ) ) , 'strlen' ) ), $base ),
			'label'   => (string) $v['label'],
			'current' => (string) $v['value'] === $type,
			'count'   => (int) $v['count'],
		);
	}
	sourceweb_ui_pills( $pills, __( 'Type of item', 'sourceweb' ) );
	$filters = array();
	foreach ( array( 'source' => array( 'sw_source', __( 'Source', 'sourceweb' ) ), 'why' => array( 'sw_why', __( 'Reason', 'sourceweb' ) ) ) as $fk => $f ) {
		$opts = array();
		foreach ( (array) ( $res['filters'][ $fk ] ?? array() ) as $o ) {
			$opts[ (string) $o['value'] ] = (string) $o['label'];
		}
		$filters[] = array(
			'name'    => $f[0],
			'label'   => $f[1],
			'value'   => (string) $q[ $fk ],
			'options' => $opts,
		);
	}
	sourceweb_toolbar(
		array(
			'id'           => 'sw-review',
			'hidden'       => sourceweb_scr_args( 'review' ) + array( 'sw_view' => $type, 'sw_orderby' => $q['orderby'], 'sw_order' => '' !== $q['orderby'] ? $q['order'] : '' ),
			'search_label' => __( 'Search waiting items', 'sourceweb' ),
			'search'       => $q['search'],
			'filters'      => $filters,
			'per'          => $per,
			'total'        => (int) $res['total'],
			'page'         => (int) $res['page'],
			'clear'        => add_query_arg( array_map( 'rawurlencode', array_filter( array( 'sw_view' => $type ), 'strlen' ) ), $base ),
		)
	);

	sourceweb_scr_form( 'sourceweb_scr_review', array( 'sw_type' => $type ) );
	echo '<p class="sourceweb-actions"><label for="sw-review-bulk" class="screen-reader-text">' . esc_html__( 'Action for ticked items', 'sourceweb' ) . '</label><select id="sw-review-bulk" name="sw_bulk"><option value="publish">' . esc_html__( 'Publish ticked', 'sourceweb' ) . '</option><option value="reject">' . esc_html__( 'Reject ticked', 'sourceweb' ) . '</option></select> ' . sourceweb_btn( __( 'Apply', 'sourceweb' ), 'check', array( 'type' => 'submit', 'size' => 'sm', 'name' => 'sw_go', 'value' => 'bulk' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	if ( ! $res['rows'] ) {
		echo sourceweb_state( 'empty', __( 'Nothing matches this filter', 'sourceweb' ), __( 'Change the search or clear the filters.', 'sourceweb' ), sourceweb_btn( __( 'Clear filters', 'sourceweb' ), 'x', array( 'href' => add_query_arg( array_map( 'rawurlencode', array_filter( array( 'sw_view' => $type ), 'strlen' ) ), $base ) ) ) ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		return;
	}
	echo '<table class="widefat striped"><thead><tr><td class="check-column"></td>';
	$cols = array(
		'title' => array( __( 'Title', 'sourceweb' ), true ),
		'type'  => array( __( 'Type', 'sourceweb' ), true ),
		'host'  => array( __( 'Source', 'sourceweb' ), false ),
		'date'  => array( __( 'Date', 'sourceweb' ), true ),
		'why'   => array( __( 'Why it waits', 'sourceweb' ), false ),
		'act'   => array( __( 'Actions', 'sourceweb' ), false ),
	);
	foreach ( $cols as $k => $c ) {
		if ( $c[1] ) {
			$dir  = $q['orderby'] === $k && 'asc' === $q['order'] ? 'desc' : 'asc';
			$href = add_query_arg( array_map( 'rawurlencode', array_filter( array( 'sw_view' => $type, 'sw_s' => $q['search'], 'sw_per' => (string) ( $q['per'] ?? '' ), 'sw_orderby' => $k, 'sw_order' => $dir ) + $keep, 'strlen' ) ), $base );
			echo '<th scope="col"' . ( $q['orderby'] === $k ? ' aria-sort="' . ( 'asc' === $q['order'] ? 'ascending' : 'descending' ) . '"' : '' ) . '><a href="' . esc_url( $href ) . '">' . esc_html( $c[0] ) . ( $q['orderby'] === $k ? ' ' . sourceweb_icon( 'asc' === $q['order'] ? 'arrow-up' : 'arrow-down' ) : '' ) . '</a></th>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- an icon.
		} else {
			echo '<th scope="col">' . esc_html( $c[0] ) . '</th>';
		}
	}
	echo '</tr></thead><tbody>';
	foreach ( $res['rows'] as $r ) {
		$id = (int) $r['id'];
		echo '<tr><th scope="row" class="check-column"><input type="checkbox" name="ids[]" value="' . esc_attr( (string) $id ) . '" aria-label="' . esc_attr( (string) $r['title'] ) . '"></th>';
		echo '<td><strong><a href="' . esc_url( (string) $r['editUrl'] ) . '">' . esc_html( (string) $r['title'] ) . '</a></strong>' . ( '' !== (string) $r['excerpt'] ? '<br><span class="sourceweb-meta">' . esc_html( (string) $r['excerpt'] ) . '</span>' : '' ) . '</td>';
		echo '<td>' . esc_html( (string) $r['typeLabel'] ) . '</td>';
		echo '<td>' . ( '' !== (string) $r['url'] ? '<a href="' . esc_url( (string) $r['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( (string) $r['host'] ) . '</a>' : '–' ) . '</td>';
		echo '<td>' . esc_html( (string) $r['dateText'] ) . '</td>';
		echo '<td>' . sourceweb_pill( 'warning', (string) $r['why'] ) . '</td><td><span class="sourceweb-btn-group">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the pill escapes its text.
		if ( empty( $r['noPublish'] ) ) {
			/* translators: %s: item title. */
			echo sourceweb_btn( __( 'Publish', 'sourceweb' ), 'check', array( 'type' => 'submit', 'size' => 'sm', 'variant' => 'primary', 'name' => 'sw_go', 'value' => 'publish-' . $id, 'aria_label' => sprintf( __( 'Publish: %s', 'sourceweb' ), (string) $r['title'] ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		} else {
			echo sourceweb_pill( 'neutral', __( 'Needs its staff summary first', 'sourceweb' ), 'info' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		/* translators: %s: item title. */
		echo sourceweb_btn( __( 'Reject', 'sourceweb' ), 'x', array( 'type' => 'submit', 'size' => 'sm', 'name' => 'sw_go', 'value' => 'reject-' . $id, 'aria_label' => sprintf( __( 'Reject: %s', 'sourceweb' ), (string) $r['title'] ) ) ) . '</span></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	echo '</tbody></table></form>';
	sourceweb_scr_pages( $base, array( 'sw_view' => $type, 'sw_s' => $q['search'], 'sw_per' => (string) ( $q['per'] ?? '' ), 'sw_orderby' => $q['orderby'], 'sw_order' => '' !== $q['orderby'] ? $q['order'] : '' ) + $keep, (int) $res['page'], (int) $res['pages'], (int) $res['total'] );

	if ( $res['count'] > 0 ) {
		sourceweb_scr_form( 'sourceweb_scr_review_all', array( 'sw_type' => $type, 'sw_count' => (int) $res['count'] ) );
		/* translators: %d: number of items. */
		echo sourceweb_actions( sourceweb_btn( sprintf( __( 'Publish all %d in this view', 'sourceweb' ), (int) $res['count'] ), 'check', array( 'type' => 'submit', 'attrs' => ' data-sourceweb-confirm="' . esc_attr( sprintf( __( 'Publish all %d items in this view?', 'sourceweb' ), (int) $res['count'] ) ) . '"' ) ) ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	if ( has_action( 'sourceweb_review_intake' ) ) {
		do_action( 'sourceweb_review_intake' ); // other plugins' intake forms (add an item by its link)
	}
}

add_action( 'admin_post_sourceweb_scr_review', 'sourceweb_scr_handle_review' );
add_action( 'admin_post_sourceweb_scr_review_all', 'sourceweb_scr_handle_review_all' );

/**
 * The items a review post names: the one row whose button was pressed, or the ticked ones with the bulk action.
 *
 * @param array $post The posted values (already unslashed).
 * @return array{0: string, 1: int[]} Action (publish or reject, '' when none) and item ids.
 */
function sourceweb_scr_review_choice( array $post ): array {
	$go = isset( $post['sw_go'] ) ? sanitize_text_field( (string) $post['sw_go'] ) : '';
	if ( preg_match( '/^(publish|reject)-(\d+)$/', $go, $m ) ) {
		return array( $m[1], array( (int) $m[2] ) );
	}
	if ( 'bulk' === $go ) {
		$act = isset( $post['sw_bulk'] ) ? sanitize_key( (string) $post['sw_bulk'] ) : '';
		$ids = array_values( array_unique( array_filter( array_map( 'absint', (array) ( $post['ids'] ?? array() ) ) ) ) );
		return in_array( $act, array( 'publish', 'reject' ), true ) ? array( $act, $ids ) : array( '', array() );
	}
	return array( '', array() );
}

/** Publish or Reject one, several or ticked items. */
function sourceweb_scr_handle_review(): void {
	sourceweb_scr_guard( 'sourceweb_scr_review', SOURCEWEB_REVIEW_CAP );
	list( $act, $ids ) = sourceweb_scr_review_choice( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the nonce was checked by sourceweb_scr_guard(); each value is sanitized in the function.
	$type = isset( $_POST['sw_type'] ) ? sanitize_key( wp_unslash( $_POST['sw_type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
	$args = isset( sourceweb_review_types()[ $type ] ) ? array( 'sw_view' => $type ) : array();
	if ( '' === $act || ! $ids ) {
		sourceweb_scr_back( 'review', 'warning', __( 'Nothing was chosen. Tick items first, or use a row\'s button.', 'sourceweb' ), $args );
	}
	$n = sourceweb_review_apply( $ids, $act );
	if ( 'publish' === $act ) {
		/* translators: %d: number of items. */
		$text = sprintf( _n( '%d item published.', '%d items published.', $n, 'sourceweb' ), $n );
	} else {
		/* translators: %d: number of items. */
		$text = sprintf( _n( '%d item moved to Drafts.', '%d items moved to Drafts.', $n, 'sourceweb' ), $n );
	}
	sourceweb_scr_back( 'review', $n ? 'success' : 'warning', $n ? $text : __( 'Nothing changed: the items may have been handled already, or you may not edit them.', 'sourceweb' ), $args );
}

/** Publish every item of the view, when the count the person saw is still the count. */
function sourceweb_scr_handle_review_all(): void {
	sourceweb_scr_guard( 'sourceweb_scr_review_all', SOURCEWEB_REVIEW_CAP );
	$type  = isset( $_POST['sw_type'] ) ? sanitize_key( wp_unslash( $_POST['sw_type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by sourceweb_scr_guard().
	$count = isset( $_POST['sw_count'] ) ? absint( wp_unslash( $_POST['sw_count'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by sourceweb_scr_guard().
	$type  = isset( sourceweb_review_types()[ $type ] ) ? $type : '';
	$args  = '' !== $type ? array( 'sw_view' => $type ) : array();
	$items = sourceweb_review_items( $type );
	if ( count( $items ) !== $count ) {
		/* translators: %d: number of items. */
		sourceweb_scr_back( 'review', 'error', sprintf( __( 'The list changed: %d items wait now. Nothing was published; check the list and try again.', 'sourceweb' ), count( $items ) ), $args );
	}
	$n = sourceweb_review_apply( wp_list_pluck( $items, 'ID' ), 'publish' );
	/* translators: %d: number of items. */
	sourceweb_scr_back( 'review', 'success', sprintf( _n( '%d item published.', '%d items published.', $n, 'sourceweb' ), $n ), $args );
}

/* ---------- Enrichment review ---------- */

/**
 * Enrichment review: what the enrichment worker proposes for Directory listings, one block per listing. Approve puts a
 * value on the listing, Reject drops it, Undo puts the old value back.
 */
function sourceweb_scr_screen_enrichment(): void {
	echo '<p>' . esc_html__( 'Details the enrichment worker found for Directory listings (phones, hours, website, logo and so on), for a person to approve. A claimed or verified listing is never changed.', 'sourceweb' ) . '</p>';
	if ( '' === sourceweb_type( 'listing' ) || ! post_type_exists( sourceweb_type( 'listing' ) ) ) {
		sourceweb_scr_limit( __( 'This site has no Directory listings (the listing content type comes with DirectoryWeb), so the enrichment worker has nothing to propose and nothing can be applied here. Install and activate DirectoryWeb to use this screen.', 'sourceweb' ) );
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- list filters only; nothing is saved.
	$q      = sourceweb_scr_query();
	$status = isset( SOURCEWEB_ENRICH_VIEWS[ $q['view'] ] ) ? $q['view'] : 'pending';
	$params = array(
		'status' => $status,
		'search' => $q['search'],
		'page'   => $q['page'],
		'per'    => $q['per'],
	);
	foreach ( array( 'source', 'confidence', 'field', 'flag' ) as $k ) {
		$params[ $k ] = sanitize_key( wp_unslash( $_GET[ 'sw_' . $k ] ?? '' ) );
	}
	$params['listing'] = absint( $_GET['sw_listing'] ?? 0 );
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	$res = sourceweb_scr_data( 'sourceweb_rest_enrichment', $params );
	if ( empty( $res['views'] ) && empty( $res['rows'] ) ) {
		$p = (array) ( $res['progress'] ?? array() );
		echo sourceweb_state( 'empty', __( 'No proposals have been stored yet', 'sourceweb' ), __( 'They appear after the Directory enrichment worker has run on this site.', 'sourceweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		if ( $p ) {
			/* translators: 1: listings checked, 2: listings in all. */
			echo '<p class="sourceweb-meta">' . esc_html( sprintf( __( '%1$d of %2$d listings checked so far.', 'sourceweb' ), (int) ( $p['checked'] ?? 0 ), (int) ( $p['total'] ?? 0 ) ) ) . '</p>';
		}
		return;
	}
	$base   = sourceweb_scr_url( 'enrichment' );
	$pills  = array();
	foreach ( (array) $res['views'] as $v ) {
		$pills[] = array(
			'url'     => add_query_arg( array( 'sw_view' => rawurlencode( (string) $v['value'] ) ), $base ),
			'label'   => (string) $v['label'],
			'current' => (string) $v['value'] === $status,
			'count'   => (int) $v['count'],
		);
	}
	sourceweb_ui_pills( $pills, __( 'Enrichment views', 'sourceweb' ) );

	$filters = array();
	foreach ( (array) ( $res['filters'] ?? array() ) as $f ) {
		$opts = array();
		foreach ( (array) $f['options'] as $o ) {
			$opts[ (string) $o['value'] ] = (string) $o['label'];
		}
		$filters[] = array(
			'name'    => 'sw_' . (string) $f['key'],
			'label'   => (string) $f['label'],
			'value'   => (string) $f['value'],
			'options' => $opts,
		);
	}
	sourceweb_toolbar(
		array(
			'id'           => 'sw-enrich',
			'hidden'       => sourceweb_scr_args( 'enrichment' ) + array( 'sw_view' => $status ),
			'search_label' => __( 'Search listings', 'sourceweb' ),
			'search'       => $q['search'],
			'filters'      => $filters,
			'per'          => (int) ( $res['per'] ?? 0 ),
			'total'        => (int) ( $res['total'] ?? 0 ),
			'page'         => (int) ( $res['page'] ?? 1 ),
			'clear'        => add_query_arg( array( 'sw_view' => rawurlencode( $status ) ), $base ),
		)
	);

	if ( empty( $res['rows'] ) ) {
		echo sourceweb_state( 'empty', __( 'Nothing in this view', 'sourceweb' ), __( 'Change the search or clear the filters.', 'sourceweb' ), sourceweb_btn( __( 'Clear filters', 'sourceweb' ), 'x', array( 'href' => add_query_arg( array( 'sw_view' => rawurlencode( $status ) ), $base ) ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		return;
	}
	sourceweb_scr_form( 'sourceweb_scr_enrich', array( 'sw_view' => $status ) );
	foreach ( (array) $res['rows'] as $g ) {
		echo '<h2><a href="' . esc_url( (string) $g['editUrl'] ) . '">' . esc_html( (string) $g['title'] ) . '</a>';
		foreach ( (array) $g['flags'] as $fl ) {
			echo ' ' . sourceweb_pill( 'neutral', (string) $fl, 'info', 'sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the pill escapes its text.
		}
		echo '</h2>';
		echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Field', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'Now', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'Proposed', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'Confidence', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'Source', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'Status', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'Actions', 'sourceweb' ) . '</th></tr></thead><tbody>';
		foreach ( array_merge( (array) $g['fields'], (array) $g['others'] ) as $f ) {
			$id = (int) $f['key'];
			echo '<tr><td>' . esc_html( (string) $f['label'] ) . '</td><td>' . esc_html( (string) $f['current'] ) . '</td><td>' . esc_html( (string) $f['proposed'] ) . '</td><td>' . esc_html( (string) $f['confidence'] ) . '</td><td>' . esc_html( (string) $f['source'] ) . ( '' !== (string) $f['note'] ? '<br><span class="sourceweb-meta">' . esc_html( (string) $f['note'] ) . '</span>' : '' ) . '</td><td>' . esc_html( (string) $f['status'] ) . '</td><td>';
			if ( ! empty( $f['waiting'] ) ) {
				/* translators: %s: field name. */
				echo '<span class="sourceweb-btn-group">' . sourceweb_btn( __( 'Approve', 'sourceweb' ), 'check', array( 'type' => 'submit', 'size' => 'sm', 'variant' => 'primary', 'name' => 'sw_go', 'value' => 'approve-' . $id, 'aria_label' => sprintf( __( 'Approve: %s', 'sourceweb' ), (string) $f['label'] ) ) ) . sourceweb_btn( __( 'Reject', 'sourceweb' ), 'x', array( 'type' => 'submit', 'size' => 'sm', 'name' => 'sw_go', 'value' => 'reject-' . $id, 'aria_label' => sprintf( __( 'Reject: %s', 'sourceweb' ), (string) $f['label'] ) ) ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
			} elseif ( ! empty( $f['applied'] ) ) {
				/* translators: %s: field name. */
				echo sourceweb_btn( __( 'Undo', 'sourceweb' ), 'restore', array( 'type' => 'submit', 'size' => 'sm', 'name' => 'sw_go', 'value' => 'undo-' . $id, 'aria_label' => sprintf( __( 'Undo: %s', 'sourceweb' ), (string) $f['label'] ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
			} else {
				echo '–';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}
	echo '</form>';
	sourceweb_scr_pages( $base, array( 'sw_view' => $status, 'sw_s' => $q['search'] ), (int) $res['page'], (int) $res['pages'], (int) $res['total'] );
}

add_action( 'admin_post_sourceweb_scr_enrich', 'sourceweb_scr_handle_enrich' );

/** Approve, reject or undo one proposed value. */
function sourceweb_scr_handle_enrich(): void {
	sourceweb_scr_guard( 'sourceweb_scr_enrich', SOURCEWEB_ENRICH_CAP );
	$go   = isset( $_POST['sw_go'] ) ? sanitize_text_field( wp_unslash( $_POST['sw_go'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by sourceweb_scr_guard().
	$view = isset( $_POST['sw_view'] ) ? sanitize_key( wp_unslash( $_POST['sw_view'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by sourceweb_scr_guard().
	$args = isset( SOURCEWEB_ENRICH_VIEWS[ $view ] ) ? array( 'sw_view' => $view ) : array();
	if ( ! preg_match( '/^(approve|reject|undo)-(\d+)$/', $go, $m ) || ! get_option( 'sourceweb_enrich_db' ) ) {
		sourceweb_scr_back( 'enrichment', 'warning', __( 'Nothing was chosen.', 'sourceweb' ), $args );
	}
	$fn   = array(
		'approve' => 'sourceweb_enrich_approve',
		'reject'  => 'sourceweb_enrich_reject',
		'undo'    => 'sourceweb_enrich_undo',
	)[ $m[1] ];
	$done = (bool) $fn( (int) $m[2] );
	sourceweb_scr_back( 'enrichment', $done ? 'success' : 'warning', $done ? __( 'Done.', 'sourceweb' ) : __( 'Not changed: the value may have been handled already, or could not be applied (see its note).', 'sourceweb' ), $args );
}
