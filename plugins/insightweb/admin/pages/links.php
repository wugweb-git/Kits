<?php
/**
 * The Backlinks page (tab links): the tab, its screen options, the row actions and the list (the link rows are written in includes/db/links.php).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * The Links tab.
 */

add_filter( 'insightweb_si_tabs', fn( $tabs ) => (array) $tabs + array( 'links' => __( 'Backlinks', 'insightweb' ) ) );

add_filter(
	'set_screen_option_insightweb_links_per_page',
	function ( $keep, $option, $value ) {
		return max( 10, min( 500, (int) $value ) );
	},
	10,
	3
);

/** Before output: screen options, and Hide / Unhide / Set type (then redirect). */
function insightweb_links_load(): void {
	if ( insightweb_si_ready() ) {
		do_action( 'insightweb_si_links_seed' ); // a site's own starter rows, if it has any; the plugin ships none.
	}
	add_screen_option(
		'per_page',
		array(
			'label'   => __( 'Links per page', 'insightweb' ),
			'default' => 50,
			'option'  => 'insightweb_links_per_page',
		)
	);
	$action = '';
	foreach ( array( 'insightweb_link', 'action', 'action2' ) as $field ) {
		$v = isset( $_REQUEST[ $field ] ) ? sanitize_key( wp_unslash( $_REQUEST[ $field ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- checked below before any change.
		if ( isset( insightweb_si_link_actions()[ $v ] ) ) {
			$action = $v;
			break;
		}
	}
	if ( ! $action ) {
		return;
	}
	check_admin_referer( 'bulk-links' );
	if ( ! current_user_can( insightweb_si_cap() ) ) {
		wp_die( esc_html__( 'Not allowed.', 'insightweb' ), 403 );
	}
	$ids = array_filter( array_map( 'intval', (array) wp_unslash( $_REQUEST['link_id'] ?? array() ) ) );
	if ( $ids ) {
		global $wpdb;
		$t  = insightweb_si_table( 'links' );
		$in = implode( ',', $ids );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name and integers.
		if ( 'link_hide' === $action || 'link_unhide' === $action ) {
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET hidden = %d WHERE id IN ({$in})", $t, 'link_hide' === $action ? 1 : 0 ) );
		} else {
			$type = substr( $action, strlen( 'link_type_' ) );
			$type = 'unsorted' === $type ? '' : $type;
			// Spam is hidden; a row moved out of spam shows again.
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET hidden = IF(%s = 'spam', 1, IF(type = 'spam', 0, hidden)), type = %s WHERE id IN ({$in})", $t, $type, $type ) );
		}
		// phpcs:enable
	}
	$back = remove_query_arg( array( 'insightweb_link', 'link_id', '_wpnonce', '_wp_http_referer', 'action', 'action2', 'linked' ), wp_get_referer() ? wp_get_referer() : insightweb_si_url( 'links' ) );
	wp_safe_redirect( add_query_arg( 'linked', $ids ? count( $ids ) : 0, $back ) );
	exit;
}

add_action( 'insightweb_si_load_tab_links', 'insightweb_links_load' );

/** The Links tab: the Bing key notice, what it shows, then the list. */
function insightweb_page_links(): void {
	require_once __DIR__ . '/../tables/class-insightweb-links-table.php';
	if ( ! function_exists( 'insightweb_si_bing_on' ) || ! insightweb_si_bing_on() ) {
		wp_admin_notice( esc_html__( 'No Bing Webmaster API key yet: add it under Settings → Connections.', 'insightweb' ), array( 'type' => 'info', 'additional_classes' => array( 'inline' ) ) );
	}
	if ( isset( $_GET['linked'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- message only.
		$n = absint( wp_unslash( $_GET['linked'] ) ); // phpcs:ignore WordPress.Security.NonceVerification -- message only.
		wp_admin_notice( esc_html( $n ? __( 'Saved.', 'insightweb' ) : __( 'No link was selected, so nothing changed.', 'insightweb' ) ), array( 'type' => $n ? 'success' : 'warning', 'additional_classes' => array( 'inline' ) ) );
	}
	insightweb_si_links_import_notice();
	echo '<p>' . esc_html__( 'Sites that link to this site: from Bing Webmaster (monthly), the Search Console Links exports you import below, and Google Alerts. Spam is hidden and shows only in the Spam view; nothing here is deleted. Set a type with the bulk actions.', 'insightweb' ) . '</p>';
	insightweb_si_links_reads_section();
	$table = new InsightWeb_SI_Links_Table();
	$table->prepare_items();
	$table->views();
	echo '<form method="get"><input type="hidden" name="page" value="' . esc_attr( INSIGHTWEB_SI_SLUG ) . '"><input type="hidden" name="tab" value="links">';
	$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- navigation only.
	if ( $view ) {
		echo '<input type="hidden" name="view" value="' . esc_attr( $view ) . '">';
	}
	insightweb_table_toolbar( $table, __( 'Search links', 'insightweb' ), 'insightweb-links' );
	echo '</form>';
	insightweb_si_links_import_form();
}

add_action( 'insightweb_si_tab_links', 'insightweb_page_links' );
