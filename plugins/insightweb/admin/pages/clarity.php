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
		$summary = function_exists( 'insightweb_si_clarity_summary' ) && function_exists( 'insightweb_si_clarity_on' ) && insightweb_si_clarity_on() ? (array) insightweb_si_clarity_summary( 28 ) : array();
		if ( ! empty( $summary['days'] ) ) {
			$days = (int) $summary['days'];
			/* translators: %s: number of days. */
			$meta = sprintf( _n( '%s day of data', '%s days of data', $days, 'insightweb' ), number_format_i18n( $days ) );
			if ( ! empty( $summary['last'] ) ) {
				/* translators: %s: date. */
				$meta .= ' · ' . sprintf( __( 'last day %s', 'insightweb' ), mysql2date( 'j M Y', (string) $summary['last'] ) );
			}
			echo '<section class="insightweb-section insightweb-clarity-summary"><h2>' . esc_html__( 'Site totals (28 days)', 'insightweb' ) . '</h2>';
			echo '<table class="widefat striped"><thead><tr>'
				. '<th>' . esc_html__( 'Sessions', 'insightweb' ) . '</th>'
				. '<th>' . esc_html__( 'Users', 'insightweb' ) . '</th>'
				. '<th>' . esc_html__( 'Bots', 'insightweb' ) . '</th>'
				. '<th>' . esc_html__( 'Pages per session', 'insightweb' ) . '</th>'
				. '<th>' . esc_html__( 'Scroll depth', 'insightweb' ) . '</th>'
				. '<th>' . esc_html__( 'Active time', 'insightweb' ) . '</th>'
				. '<th>' . esc_html__( 'Dead clicks', 'insightweb' ) . '</th>'
				. '<th>' . esc_html__( 'Rage clicks', 'insightweb' ) . '</th>'
				. '<th>' . esc_html__( 'Quick backs', 'insightweb' ) . '</th>'
				. '<th>' . esc_html__( 'Mobile / PC / Tablet', 'insightweb' ) . '</th>'
				. '</tr></thead><tbody><tr>'
				. '<td>' . esc_html( number_format_i18n( (int) ( $summary['sessions'] ?? 0 ) ) ) . '</td>'
				. '<td>' . esc_html( number_format_i18n( (int) ( $summary['users'] ?? 0 ) ) ) . '</td>'
				. '<td>' . esc_html( number_format_i18n( (int) ( $summary['bots'] ?? 0 ) ) ) . '</td>'
				. '<td>' . esc_html( insightweb_overview_clarity_num( $summary['pps'] ?? null ) ) . '</td>'
				. '<td>' . esc_html( insightweb_overview_clarity_pct( $summary['scroll'] ?? null ) ) . '</td>'
				. '<td>' . esc_html( insightweb_overview_clarity_secs( $summary['active'] ?? null ) ) . '</td>'
				. '<td>' . esc_html( insightweb_overview_clarity_pct( $summary['dead'] ?? null ) ) . '</td>'
				. '<td>' . esc_html( insightweb_overview_clarity_pct( $summary['rage'] ?? null ) ) . '</td>'
				. '<td>' . esc_html( insightweb_overview_clarity_pct( $summary['quickback'] ?? null ) ) . '</td>'
				. '<td>' . esc_html( insightweb_overview_clarity_devices_txt( $summary['devices'] ?? array() ) ) . '</td>'
				. '</tr></tbody></table>';
			echo '<p class="description">' . esc_html( $meta ) . '</p></section>';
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
