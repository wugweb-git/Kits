<?php
/**
 * The To review tab (admin.php?page=sourceweb-review): the queue of items waiting for a person, and its Enrichment review
 * view (&view=enrichment: what the enrichment worker proposes for Directory listings). The helpers (addresses,
 * notices, the guard, lists) are in admin/page-helpers.php.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * To review's sub-navigation: the queue, and Enrichment review with its count, for someone who may open it.
 *
 * @param string $screen 'review' or 'enrichment'.
 */
function sourceweb_ui_review_nav( string $screen ): void {
	if ( ! current_user_can( SOURCEWEB_ENRICH_CAP ) || ! current_user_can( SOURCEWEB_REVIEW_CAP ) ) {
		return;
	}
	$n = function_exists( 'sourceweb_enrich_pending_count' ) ? sourceweb_enrich_pending_count() : 0;
	sourceweb_ui_pills(
		array(
			array(
				'url'     => sourceweb_ui_url( 'review' ),
				'label'   => __( 'To review', 'sourceweb' ),
				'current' => 'review' === $screen,
				'count'   => null,
			),
			array(
				'url'     => sourceweb_ui_url( 'enrichment' ),
				'label'   => __( 'Enrichment review', 'sourceweb' ),
				'current' => 'enrichment' === $screen,
				'count'   => $n > 0 ? $n : null,
			),
		),
		__( 'To review views', 'sourceweb' )
	);
}

/* ---------- To review ---------- */

/**
 * To review: everything that came in automatically and waits for a person. Publish puts an item live; Reject moves it to
 * Drafts with a note. One row at a time, ticked rows together, or every item of the view.
 */
function sourceweb_page_review(): void {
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
function sourceweb_section_review_enrichment(): void {
	echo '<p>' . esc_html__( 'Details the enrichment worker found for the content types that are filled in (their own fields, logo, photos and so on), for a person to approve. A claimed or verified listing is never changed.', 'sourceweb' ) . '</p>';
	if ( ! array_filter( sourceweb_enrich_types(), 'post_type_exists' ) ) {
		sourceweb_scr_limit( __( 'No content type is filled in yet, so the enrichment worker has nothing to propose. Switch on "Fill in details" for a content type place under Setup, Places.', 'sourceweb' ) );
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
