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
		$range = isset( $_GET['range'] ) ? (int) $_GET['range'] : 28; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display range filter.
		if ( ! in_array( $range, array( 7, 28, 90 ), true ) ) {
			$range = 28;
		}
		echo '<div class="insightweb-toolbar">' . insightweb_time_filter( $range, insightweb_si_url( 'clarity' ), array( 7, 28, 90 ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		$summary = function_exists( 'insightweb_si_clarity_summary' ) && function_exists( 'insightweb_si_clarity_on' ) && insightweb_si_clarity_on() ? (array) insightweb_si_clarity_summary( $range ) : array();
		if ( ! empty( $summary['days'] ) ) {
			$days = (int) $summary['days'];
			/* translators: %s: number of days. */
			$meta = sprintf( _n( '%s day of data', '%s days of data', $days, 'insightweb' ), number_format_i18n( $days ) );
			if ( ! empty( $summary['last'] ) ) {
				/* translators: %s: date. */
				$meta .= ' · ' . sprintf( __( 'last day %s', 'insightweb' ), mysql2date( 'j M Y', (string) $summary['last'] ) );
			}
			echo '<section class="insightweb-section insightweb-clarity-summary"><h2>' . esc_html__( 'Site totals', 'insightweb' ) . '</h2>';
			echo '<div class="iw-summary-card"><table class="widefat striped"><thead><tr>'
				. '<th scope="col">' . esc_html__( 'Sessions', 'insightweb' ) . '</th>'
				. '<th scope="col">' . esc_html__( 'Users', 'insightweb' ) . '</th>'
				. '<th scope="col">' . esc_html__( 'Bots', 'insightweb' ) . '</th>'
				. '<th scope="col">' . esc_html__( 'Pages per session', 'insightweb' ) . '</th>'
				. '<th scope="col">' . esc_html__( 'Scroll depth', 'insightweb' ) . '</th>'
				. '<th scope="col">' . esc_html__( 'Active time', 'insightweb' ) . '</th>'
				. '<th scope="col">' . esc_html__( 'Dead clicks', 'insightweb' ) . '</th>'
				. '<th scope="col">' . esc_html__( 'Rage clicks', 'insightweb' ) . '</th>'
				. '<th scope="col">' . esc_html__( 'Quick backs', 'insightweb' ) . '</th>'
				. '<th scope="col">' . esc_html__( 'Mobile / PC / Tablet', 'insightweb' ) . '</th>'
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
				. '</tr></tbody></table></div>';
			echo '<p class="description">' . esc_html( $meta ) . '</p></section>';
		}
		$hj_id   = function_exists( 'insightweb_key' ) && defined( 'INSIGHTWEB_HOTJAR_KEY' ) ? insightweb_key( INSIGHTWEB_HOTJAR_KEY ) : '';
		$hj_cid  = function_exists( 'insightweb_key' ) && defined( 'INSIGHTWEB_HOTJAR_CLIENT_ID' ) ? insightweb_key( INSIGHTWEB_HOTJAR_CLIENT_ID ) : '';
		$hj_csec = function_exists( 'insightweb_key' ) && defined( 'INSIGHTWEB_HOTJAR_CLIENT_SECRET' ) ? insightweb_key( INSIGHTWEB_HOTJAR_CLIENT_SECRET ) : '';
		$amp_key = function_exists( 'insightweb_key' ) && defined( 'INSIGHTWEB_AMPLITUDE_KEY' ) ? insightweb_key( INSIGHTWEB_AMPLITUDE_KEY ) : '';
		if ( '' !== $hj_id || '' !== $amp_key ) {
			echo '<section class="insightweb-section insightweb-behavior-tags"><h2>' . esc_html__( 'Behavior & event tags', 'insightweb' ) . '</h2>';
			echo '<div class="iw-summary-card"><table class="widefat striped"><thead><tr>'
				. '<th scope="col">' . esc_html__( 'Tool', 'insightweb' ) . '</th>'
				. '<th scope="col">' . esc_html__( 'Tag status', 'insightweb' ) . '</th>'
				. '<th scope="col">' . esc_html__( 'Events tracked (after consent)', 'insightweb' ) . '</th>'
				. '<th scope="col">' . esc_html__( 'API access', 'insightweb' ) . '</th>'
				. '</tr></thead><tbody>';
			if ( '' !== $hj_id ) {
				$hj_ico = function_exists( 'insightweb_brand_icon' ) ? insightweb_brand_icon( 'hotjar', 'source', '', 'Hotjar' ) . ' ' : '';
				echo '<tr>'
					. '<td><span class="iw-inline-form">' . $hj_ico . '<strong>' . esc_html__( 'Hotjar', 'insightweb' ) . '</strong></span></td>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- insightweb_brand_icon() uses wp_kses().
					. '<td>' . esc_html( sprintf( /* translators: %s: Hotjar Site ID. */ __( 'Active (Site ID %s)', 'insightweb' ), $hj_id ) ) . '</td>'
					. '<td>' . esc_html( 'phone_clicked, email_clicked, whatsapp_clicked, cta_clicked, outbound_link_clicked, form_submitted' ) . '</td>'
					. '<td>' . esc_html( ( '' !== $hj_cid && '' !== $hj_csec ) ? __( 'OAuth configured (api.hotjar.io/v1)', 'insightweb' ) : __( 'Tag & events only (add Client ID / Secret for API)', 'insightweb' ) ) . '</td>'
					. '</tr>';
			}
			if ( '' !== $amp_key ) {
				$amp_events = defined( 'INSIGHTWEB_AMPLITUDE_EVENTS' ) ? implode( ', ', (array) INSIGHTWEB_AMPLITUDE_EVENTS ) : '';
				$amp_sec    = function_exists( 'insightweb_key' ) && defined( 'INSIGHTWEB_AMPLITUDE_SECRET_KEY' ) ? insightweb_key( INSIGHTWEB_AMPLITUDE_SECRET_KEY ) : '';
				$amp_totals = '' !== $amp_sec && function_exists( 'insightweb_amplitude_event_totals' ) ? insightweb_amplitude_event_totals( 28 ) : array();
				$amp_api    = '' !== $amp_sec
					? ( $amp_totals ? sprintf( /* translators: %d: total event count. */ __( 'Read-back active (%d events, 28d)', 'insightweb' ), array_sum( $amp_totals ) ) : __( 'Secret Key saved (awaiting first daily read)', 'insightweb' ) )
					: __( 'Project API key only (add Secret Key for read-back)', 'insightweb' );
				$amp_ico = function_exists( 'insightweb_brand_icon' ) ? insightweb_brand_icon( 'amplitude', 'source', '', 'Amplitude' ) . ' ' : '';
				echo '<tr>'
					. '<td><span class="iw-inline-form">' . $amp_ico . '<strong>' . esc_html__( 'Amplitude', 'insightweb' ) . '</strong></span></td>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- insightweb_brand_icon() uses wp_kses().
					. '<td>' . esc_html__( 'Active (consent-gated)', 'insightweb' ) . '</td>'
					. '<td>' . esc_html( $amp_events ) . '</td>'
					. '<td>' . esc_html( $amp_api ) . '</td>'
					. '</tr>';
			}
			echo '</tbody></table></div></section>';
		}
		$proj_id = (string) get_option( 'clarity_project_id', '' );
		if ( '' === $proj_id && defined( 'INSIGHTWEB_CLARITY_PROJECT_ID' ) ) {
			$proj_id = (string) INSIGHTWEB_CLARITY_PROJECT_ID;
		}
		$proj_id = preg_replace( '/[^a-zA-Z0-9_-]/', '', $proj_id );
		if ( '' !== $proj_id ) {
			$base = 'https://clarity.microsoft.com/projects/view/' . rawurlencode( $proj_id );
			echo '<section class="insightweb-section insightweb-clarity-links"><h2>' . esc_html__( 'Clarity AI & Brand Agent views', 'insightweb' ) . '</h2>';
			echo '<p class="description">' . esc_html__( 'These views are currently dashboard-only in Microsoft Clarity (not yet exposed in the Data Export API).', 'insightweb' ) . '</p>';
			echo '<p class="insightweb-actions">'
				. insightweb_btn( __( 'Brand Agent', 'insightweb' ), 'external-link', array( 'href' => $base . '/agentdashboard', 'target' => '_blank', 'rel' => 'noopener', 'size' => 'sm' ) ) . ' ' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in insightweb_btn().
				. insightweb_btn( __( 'Topic Insights', 'insightweb' ), 'external-link', array( 'href' => $base . '/aivisibility?aiTab=topicInsights', 'target' => '_blank', 'rel' => 'noopener', 'size' => 'sm' ) ) . ' ' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in insightweb_btn().
				. insightweb_btn( __( 'Citations', 'insightweb' ), 'external-link', array( 'href' => $base . '/aivisibility?aiTab=citation', 'target' => '_blank', 'rel' => 'noopener', 'size' => 'sm' ) ) . ' ' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in insightweb_btn().
				. insightweb_btn( __( 'Crawling Activity', 'insightweb' ), 'external-link', array( 'href' => $base . '/aivisibility?aiTab=crawlingActivity', 'target' => '_blank', 'rel' => 'noopener', 'size' => 'sm' ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in insightweb_btn().
				. '</p></section>';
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
