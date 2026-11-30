<?php
/**
 * admin-post handlers on the Settings tab: run a job now, keep or delete data on uninstall, delete all data.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'admin_post_insightweb_run',
	function () {
		if ( ! current_user_can( insightweb_si_cap() ) || ! check_admin_referer( 'insightweb_run' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'insightweb' ), 403 );
		}
		$what = isset( $_POST['what'] ) ? sanitize_key( wp_unslash( $_POST['what'] ) ) : '';
		if ( 'rollup' === $what ) {
			insightweb_si_rollup_cron();
		} elseif ( 'ga4' === $what ) {
			insightweb_si_ga4_run();
		} elseif ( 'psi' === $what ) {
			insightweb_si_psi_start(); // The first calls now; the rest every five minutes.
		} elseif ( 'clarity' === $what ) {
			insightweb_si_clarity_run();
		} elseif ( 'bing' === $what ) {
			insightweb_si_bing_run();
		} elseif ( 'bing_kw' === $what && function_exists( 'insightweb_si_bing_kw_run' ) ) {
			insightweb_si_bing_kw_run(); // Monthly job; by hand before its first scheduled run (12 Nov 2026).
		} else {
			insightweb_si_daily( true );
		}
		wp_safe_redirect( add_query_arg( 'ran', 1, insightweb_si_return_url( 'settings' ) ) );
		exit;
	}
);

add_action(
	'admin_post_insightweb_keep_data',
	function () {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'insightweb_keep_data' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'insightweb' ), 403 );
		}
		insightweb_delete_data_save( ! empty( $_POST['delete_data'] ) );
		wp_safe_redirect( add_query_arg( 'saved', 'keep', insightweb_si_return_url( 'settings' ) ) );
		exit;
	}
);

add_action(
	'admin_post_insightweb_delete',
	function () {
		if ( ! current_user_can( insightweb_si_cap() ) || ! check_admin_referer( 'insightweb_delete' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'insightweb' ), 403 );
		}
		$confirm = isset( $_POST['confirm'] ) ? sanitize_text_field( wp_unslash( $_POST['confirm'] ) ) : '';
		if ( 'DELETE' !== $confirm ) {
			wp_die(
				esc_html__( 'Not deleted: type DELETE to confirm.', 'insightweb' ),
				'',
				array(
					'back_link' => true,
					'response'  => 400,
				)
			);
		}
		insightweb_si_drop_all();
		wp_safe_redirect( insightweb_si_return_url( 'settings' ) );
		exit;
	}
);
