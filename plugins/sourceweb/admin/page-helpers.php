<?php
/**
 * What every SourceWeb page uses: which function draws which tab (sourceweb_scr_screens()), the addresses, the one-line
 * notice a form leaves, the guard of every change, a form's opening, a list with its toolbar and pages, and the posted
 * values. The pages are in admin/pages/, the frame around them in admin/screen.php.
 *
 * Every page reads what the plugin already stores through the functions and route callbacks the REST routes use
 * (sourceweb_rest_rejected() and the like are called in-process with a request object, so the filtering, sorting and
 * paging are the same code). Reading is by GET (search, view, sort and page only); every change is a POST to
 * admin-post.php with a nonce and a capability check, and comes back to the page with a one-line notice kept in a
 * short-lived per-user transient (never in the address).
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The screens drawn here: screen => [ callback, capability ]. Sources, AI models and Settings are drawn by
 * admin/pages/sources.php, admin/pages/ai.php and admin/pages/settings.php.
 *
 * @return array<string, array{0: callable, 1: string}>
 */
function sourceweb_scr_screens(): array {
	$src = defined( 'SOURCEWEB_SRC_CAP' ) ? SOURCEWEB_SRC_CAP : 'manage_options';
	return array(
		'review'     => array( 'sourceweb_page_review', defined( 'SOURCEWEB_REVIEW_CAP' ) ? SOURCEWEB_REVIEW_CAP : 'manage_options' ),
		'enrichment' => array( 'sourceweb_section_review_enrichment', defined( 'SOURCEWEB_ENRICH_CAP' ) ? SOURCEWEB_ENRICH_CAP : 'manage_options' ),
		'keywords'   => array( 'sourceweb_page_keywords', $src ),
		'rules'      => array( 'sourceweb_page_rules', $src ),
		'places'     => array( 'sourceweb_page_places', $src ),
		'workers'    => array( 'sourceweb_page_workers', $src ),
		'logs'       => array( 'sourceweb_page_logs', $src ),
		'skills'     => array( 'sourceweb_page_skills', $src ),
	);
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

/**
 * Where a standalone form goes back to, with a notice code.
 *
 * @param string $tab    Tab to return to.
 * @param string $notice Notice code.
 */
function sourceweb_scr_basic_back( string $tab, string $notice ): void {
	wp_safe_redirect( add_query_arg( 'sw_notice', rawurlencode( $notice ), admin_url( sourceweb_src_tab_path( $tab ) ) ) );
	exit;
}

/** The notice a form left, as one line. */
function sourceweb_scr_basic_notice(): void {
	$code  = isset( $_GET['sw_notice'] ) ? sanitize_key( wp_unslash( $_GET['sw_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a message code only; nothing is saved.
	$texts = array(
		'source_added'   => array( 'success', __( 'Source added. The workers read it from their next run.', 'sourceweb' ) ),
		'source_bad'     => array( 'error', __( 'A source needs a name and a web address (http or https).', 'sourceweb' ) ),
		'type_added'     => array( 'success', __( 'Type saved.', 'sourceweb' ) ),
		'type_removed'   => array( 'success', __( 'Type removed. Sources of that type keep it.', 'sourceweb' ) ),
		'type_bad'       => array( 'error', __( 'A type needs a name and a content type this site has.', 'sourceweb' ) ),
		'source_dupe'    => array( 'warning', __( 'That web address is already in the list.', 'sourceweb' ) ),
		'source_removed' => array( 'success', __( 'Source removed.', 'sourceweb' ) ),
		'source_toggled' => array( 'success', __( 'Source updated.', 'sourceweb' ) ),
		'key_added'      => array( 'success', __( 'Key saved. It is checked in the background.', 'sourceweb' ) ),
		'key_none'       => array( 'warning', __( 'No new key was saved (empty, or already in the list).', 'sourceweb' ) ),
		'key_removed'    => array( 'success', __( 'Key removed.', 'sourceweb' ) ),
	);
	if ( isset( $texts[ $code ] ) ) {
		wp_admin_notice( esc_html( $texts[ $code ][1] ), array( 'type' => $texts[ $code ][0] ) );
	}
}

/* ---------- Posted values and the row of buttons under a form ---------- */

/**
 * The row of buttons under a form: one submit button with an icon.
 *
 * @param string $label   Button text.
 * @param string $icon    Icon name.
 * @param string $variant '' (secondary) or primary.
 */
function sourceweb_scr_submit( string $label, string $icon = 'save', string $variant = 'primary' ): void {
	echo sourceweb_actions( sourceweb_btn( $label, $icon, array( 'type' => 'submit', 'variant' => $variant ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}

/** The capability of the settings screens. */
function sourceweb_scr_cap(): string {
	return defined( 'SOURCEWEB_SRC_CAP' ) ? SOURCEWEB_SRC_CAP : 'manage_options';
}

/**
 * A posted value, unslashed and sanitized as text.
 *
 * @param string $key Key in $_POST.
 */
function sourceweb_scr_post_text( string $key ): string {
	return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- every handler calls sourceweb_scr_guard() first.
}

/**
 * A posted multi-line value, unslashed and sanitized (new lines kept).
 *
 * @param string $key Key in $_POST.
 */
function sourceweb_scr_post_lines( string $key ): string {
	return isset( $_POST[ $key ] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- every handler calls sourceweb_scr_guard() first.
}
