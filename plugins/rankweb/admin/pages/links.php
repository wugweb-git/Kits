<?php
/**
 * The Internal links tab (admin.php?page=rankweb-links): the views (Audit, Anchor mix, Silos), the audit line, the
 * findings and the list. Loaded by includes/modules/internal-links/link-audit.php, so it is there only when the module is on.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The tab's page: the tabs, the audit line, the findings and the list. */
function rankweb_page_links(): void {
	$flag   = sanitize_key( wp_unslash( $_GET['flag'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification -- a filter on a read-only list.
	$flag   = in_array( $flag, RankWeb_Link_Audit::FLAGS, true ) ? $flag : '';
	$paged  = max( 1, absint( wp_unslash( $_GET['paged'] ?? 1 ) ) ); // phpcs:ignore WordPress.Security.NonceVerification -- a filter on a read-only list.
	$per    = rankweb_per_page_arg( 25 );
	$search = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification -- a filter on a read-only list.
	$labels = rankweb_link_audit_labels();
	$sum    = rankweb_link_audit_summary();
	$prog   = $sum['progress'];
	$base   = admin_url( 'admin.php?page=rankweb-links' );

	$view = sanitize_key( wp_unslash( $_GET['view'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification -- a tab on a read-only screen.
	$view = 'anchors' === $view && function_exists( 'rankweb_section_links_anchors' ) ? 'anchors' : ( 'silos' === $view && function_exists( 'rankweb_section_links_silos' ) ? 'silos' : 'audit' );
	// The views of the screen: a row of buttons (the tool row is above, in the page top).
	$views = array(
		array(
			'url'     => $base,
			'label'   => __( 'Audit', 'rankweb' ),
			'icon'    => 'checklist',
			'current' => 'audit' === $view,
		),
	);
	if ( function_exists( 'rankweb_section_links_anchors' ) ) {
		$views[] = array(
			'url'     => add_query_arg( 'view', 'anchors', $base ),
			'label'   => __( 'Anchor mix', 'rankweb' ),
			'icon'    => 'bar-chart',
			'current' => 'anchors' === $view,
		);
	}
	if ( function_exists( 'rankweb_section_links_silos' ) ) {
		$views[] = array(
			'url'     => add_query_arg( 'view', 'silos', $base ),
			'label'   => __( 'Silos', 'rankweb' ),
			'icon'    => 'list',
			'current' => 'silos' === $view,
		);
	}
	echo rankweb_subnav( $views, __( 'Internal links views', 'rankweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	if ( 'anchors' === $view || 'silos' === $view ) {
		if ( 'anchors' === $view ) {
			rankweb_section_links_anchors();
		} else {
			rankweb_section_links_silos();
		}
		return;
	}
	if ( isset( $_GET['started'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- only a notice.
		wp_admin_notice( esc_html__( 'The audit starts in a few seconds and runs in the background.', 'rankweb' ), array( 'type' => 'info' ) );
	}
	if ( ! rankweb_link_types() ) {
		wp_admin_notice( esc_html__( 'No post type is linked yet, so there is nothing to audit. Add post types under RankWeb → Settings → Internal links.', 'rankweb' ), array( 'type' => 'warning' ) );
	}
	if ( $prog['running'] ) {
		/* translators: 1: step (collect, check or analyse), 2: items done, 3: items in all. */
		$line = sprintf( __( 'Audit running: %1$s (%2$s of %3$s items).', 'rankweb' ), 'collect' === $prog['phase'] ? __( 'reading the items', 'rankweb' ) : ( 'check' === $prog['phase'] ? __( 'checking addresses', 'rankweb' ) : __( 'working out the results', 'rankweb' ) ), number_format_i18n( $prog['done'] ), number_format_i18n( $prog['total'] ) );
	} elseif ( $sum['at'] ) {
		/* translators: 1: date and time, 2: items audited, 3: items with a finding. */
		$line = sprintf( __( 'Last audit %1$s: %2$s items, %3$s with a finding.', 'rankweb' ), wp_date( 'j M Y, g:i a', $sum['at'] ), number_format_i18n( $sum['items'] ), number_format_i18n( $sum['flagged'] ) );
	} else {
		$line = __( 'The audit has not run yet. It runs once a day.', 'rankweb' );
	}
	echo '<p>' . esc_html( $line ) . '</p>';
	if ( current_user_can( 'manage_options' ) ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="rankweb_link_audit_run">';
		wp_nonce_field( 'rankweb_link_audit_run' );
		echo rankweb_submit( __( 'Run the audit now', 'rankweb' ), 'play' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo '</form>';
	}

	// The findings as a filter: each with its count; the open one is marked.
	$by      = (array) $sum['by'];
	$views   = array();
	$views[] = ( '' === $flag ? '<a class="current" aria-current="page" href="' : '<a href="' ) . esc_url( $base ) . '">' . esc_html__( 'All findings', 'rankweb' ) . ' <span class="count">(' . esc_html( number_format_i18n( $sum['flagged'] ) ) . ')</span></a>';
	foreach ( $labels as $key => $label ) {
		$views[] = '<a' . ( $key === $flag ? ' class="current" aria-current="page"' : '' ) . ' href="' . esc_url( add_query_arg( 'flag', $key, $base ) ) . '">' . esc_html( $label ) . ' <span class="count">(' . esc_html( number_format_i18n( (int) ( $by[ $key ] ?? 0 ) ) ) . ')</span></a>';
	}
	echo '<ul class="subsubsub"><li>' . implode( '</li><li>', $views ) . '</li></ul>'; // phpcs:ignore WordPress.Security.EscapeOutput -- each part is escaped above.

	$data = rankweb_link_audit_page( $flag, $paged, $per, $search );
	rankweb_list_toolbar(
		array(
			'hidden'       => array_filter(
				array(
					'page' => 'rankweb-links',
					'flag' => $flag,
				)
			),
			'search'       => $search,
			'search_id'    => 'rankweb-audit-search',
			'search_label' => __( 'Search items', 'rankweb' ),
			'per'          => $per,
			'total'        => $data['total'],
			'paged'        => $paged,
			'active'       => '' !== $flag ? 1 : 0,
			'clear'        => $base,
		)
	);
	$cells = array();
	foreach ( $data['items'] as $it ) {
		$issues = array();
		$detail = (array) $it['detail'];
		foreach ( $it['flags'] as $f ) {
			$text     = $labels[ $f ] ?? $f;
			$det      = (array) ( $detail[ $f ] ?? array() );
			$issues[] = esc_html( $text ) . ( $det ? ': ' . esc_html( implode( ', ', array_map( 'esc_url_raw', $det ) ) ) : '' );
		}
		$cells[] = array(
			'item'   => '<a href="' . esc_url( (string) get_edit_post_link( $it['post_id'] ) ) . '">' . esc_html( '' !== $it['title'] ? $it['title'] : __( '(no title)', 'rankweb' ) ) . '</a> ' . rankweb_ibtn( 'view', sprintf( /* translators: %s: item title. */ __( 'View %s', 'rankweb' ), '' !== $it['title'] ? $it['title'] : __( '(no title)', 'rankweb' ) ), array( 'href' => $it['url'], 'size' => 'sm' ) ),
			'in'     => esc_html( number_format_i18n( $it['links_in'] ) ),
			'out'    => esc_html( number_format_i18n( $it['links_out'] ) ),
			'depth'  => $it['depth'] ? esc_html( number_format_i18n( $it['depth'] ) ) : esc_html__( 'Not reached', 'rankweb' ),
			'issues' => implode( '<br>', $issues ),
		);
	}
	rankweb_seo_extras_simple_table(
		'rankweb-link-audit',
		array(
			'item'   => __( 'Item', 'rankweb' ),
			'in'     => __( 'Links in', 'rankweb' ),
			'out'    => __( 'Links out', 'rankweb' ),
			'depth'  => __( 'Clicks from home', 'rankweb' ),
			'issues' => __( 'Findings', 'rankweb' ),
		),
		$cells,
		array(
			'per_page' => $per,
			'total'    => $data['total'],
			'primary'  => 'item',
			'empty'    => $sum['at'] ? __( 'Nothing to list here.', 'rankweb' ) : __( 'The audit has not run yet.', 'rankweb' ),
		)
	);
}
