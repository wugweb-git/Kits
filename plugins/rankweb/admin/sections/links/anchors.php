<?php
/**
 * The "Anchor mix" view of the Internal links tab. Loaded by includes/modules/internal-links/link-anchors.php.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The "Anchor mix" view of RankWeb → Internal links. */
function rankweb_section_links_anchors(): void {
	$warn   = isset( $_GET['warn'] ); // phpcs:ignore WordPress.Security.NonceVerification -- a filter on a read-only list.
	$paged  = max( 1, absint( wp_unslash( $_GET['paged'] ?? 1 ) ) ); // phpcs:ignore WordPress.Security.NonceVerification -- a filter on a read-only list.
	$per    = 25;
	$labels = rankweb_anchor_labels();
	$limits = rankweb_anchor_limits();
	$base   = add_query_arg( 'view', 'anchors', admin_url( 'admin.php?page=rankweb-links' ) );
	$data   = rankweb_anchor_page( $warn, $paged, $per );
	/* translators: 1: limit for exact match in percent, 2: limit for any other type in percent, 3: fewest links. */
	echo '<p>' . esc_html( sprintf( __( 'The share of each anchor type among the links to an item. A warning shows when exact match is over %1$s%% or another type is over %2$s%% (only for items with %3$s links or more). Change the limits under RankWeb → Settings → Internal links.', 'rankweb' ), number_format_i18n( $limits['exact_max'] ), number_format_i18n( $limits['type_max'] ), number_format_i18n( $limits['min_links'] ) ) ) . '</p>';
	echo '<ul class="subsubsub"><li><a' . ( $warn ? '' : ' class="current" aria-current="page"' ) . ' href="' . esc_url( $base ) . '">' . esc_html__( 'All items', 'rankweb' ) . '</a></li><li><a' . ( $warn ? ' class="current" aria-current="page"' : '' ) . ' href="' . esc_url( add_query_arg( 'warn', '1', $base ) ) . '">' . esc_html__( 'With a warning', 'rankweb' ) . '</a></li></ul>'; // phpcs:ignore WordPress.Security.EscapeOutput -- each part is escaped above.
	$cols         = array(
		'item'  => __( 'Item', 'rankweb' ),
		'total' => __( 'Links in', 'rankweb' ),
	);
	$cols        += $labels;
	$cols['warn'] = __( 'Warning', 'rankweb' );
	$cells        = array();
	foreach ( $data['items'] as $it ) {
		$pct  = (array) $it['pct'];
		$cell = array(
			'item'  => '<a href="' . esc_url( (string) get_edit_post_link( $it['post_id'] ) ) . '">' . esc_html( '' !== $it['title'] ? $it['title'] : __( '(no title)', 'rankweb' ) ) . '</a> ' . rankweb_ibtn( 'view', sprintf( /* translators: %s: item title. */ __( 'View %s', 'rankweb' ), '' !== $it['title'] ? $it['title'] : __( '(no title)', 'rankweb' ) ), array( 'href' => $it['url'], 'size' => 'sm' ) ),
			'total' => esc_html( number_format_i18n( $it['total'] ) ),
		);
		foreach ( array_keys( $labels ) as $t ) {
			$cell[ $t ] = esc_html( number_format_i18n( (float) ( $pct[ $t ] ?? 0 ), 1 ) ) . '%';
		}
		$over = array();
		foreach ( $it['warn'] as $t ) {
			/* translators: 1: anchor type, 2: its limit in percent. */
			$over[] = esc_html( sprintf( __( '%1$s over %2$s%%', 'rankweb' ), $labels[ $t ] ?? $t, number_format_i18n( 'exact' === $t ? $limits['exact_max'] : $limits['type_max'] ) ) );
		}
		$cell['warn'] = implode( '<br>', $over );
		$cells[]      = $cell;
	}
	rankweb_seo_extras_simple_table(
		'rankweb-anchor-mix',
		$cols,
		$cells,
		array(
			'per_page' => $per,
			'total'    => $data['total'],
			'primary'  => 'item',
			'empty'    => __( 'No links to items are recorded yet. Run the audit first.', 'rankweb' ),
		)
	);
}
