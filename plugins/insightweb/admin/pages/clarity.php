<?php
/**
 * The Clarity page: the tab, its screen options, and the Clarity list.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Clarity tab: after Pages when Pages is there, else at the end.
add_filter(
	'insightweb_si_tabs',
	function ( $tabs ) {
		$tabs = (array) $tabs;
		$out  = array();
		foreach ( $tabs as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'pages' === $key ) {
				$out['clarity'] = __( 'Clarity', 'insightweb' );
			}
		}
		if ( ! isset( $out['clarity'] ) ) {
			$out['clarity'] = __( 'Clarity', 'insightweb' );
		}
		return $out;
	},
	20
);

add_filter(
	'set_screen_option_insightweb_clarity_per_page',
	function ( $keep, $option, $value ) {
		return max( 10, min( 500, (int) $value ) );
	},
	10,
	3
);

add_action(
	'insightweb_si_load_tab_clarity',
	function () {
		add_screen_option(
			'per_page',
			array(
				'label'   => __( 'Pages per page', 'insightweb' ),
				'default' => 50,
				'option'  => 'insightweb_clarity_per_page',
			)
		);
		require_once __DIR__ . '/../tables/class-insightweb-clarity-table.php';
	}
);

add_action(
	'insightweb_si_tab_clarity',
	function () {
		if ( ! current_user_can( insightweb_si_cap() ) || ! class_exists( 'InsightWeb_SI_Clarity_Table' ) ) {
			return;
		}
		$table = new InsightWeb_SI_Clarity_Table();
		$table->prepare_items();
		$table->views();
		echo '<form method="get"><input type="hidden" name="page" value="' . esc_attr( INSIGHTWEB_SI_SLUG ) . '"><input type="hidden" name="tab" value="clarity">';
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- navigation only.
		if ( $view ) {
			echo '<input type="hidden" name="view" value="' . esc_attr( $view ) . '">';
		}
		insightweb_table_toolbar( $table, __( 'Search pages', 'insightweb' ), 'insightweb-clarity' );
		echo '</form>';
	}
);
