<?php
/**
 * Server → Crawler access section (the checks run in includes/integrations/crawl-check.php).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Overview box: the last inside and outside runs, problems first. */
function insightweb_section_server_crawler_access(): void {
	foreach ( array(
		__( 'From the server', 'insightweb' )         => INSIGHTWEB_SI_CRAWL_IN,
		__( 'From outside (workers)', 'insightweb' ) => INSIGHTWEB_SI_CRAWL_OUT,
	) as $label => $opt ) {
		$run = insightweb_si_crawl_last( $opt );
		if ( empty( $run['at'] ) ) {
			echo '<p><strong>' . esc_html( $label ) . ':</strong> ' . esc_html__( 'no result from the last 15 days (weekly, Monday morning).', 'insightweb' ) . '</p>';
			continue;
		}
		$problems = insightweb_si_crawl_problems( $run );
		$fakes    = insightweb_si_crawl_refused_fakes( $run );
		/* translators: 1: date, 2: checks. */
		$line = sprintf( __( '%1$s, %2$d checks', 'insightweb' ), wp_date( 'j M, H:i', (int) $run['at'] ), count( (array) $run['checks'] ) );
		echo '<p><strong>' . esc_html( $label ) . ':</strong> ' . esc_html( $line ) . ' — ' . ( $problems ? insightweb_icon( 'warning' ) . ' ' . esc_html( implode( '; ', array_slice( $problems, 0, 8 ) ) ) : insightweb_icon( 'success' ) . ' ' . esc_html__( 'every agent got every page.', 'insightweb' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		if ( $fakes ) {
			/* translators: %d: refused requests. */
			echo '<p class="description">' . esc_html( sprintf( _n( '%d request with a search or AI crawler\'s name was refused as a fake (expected: the CDN lets the real crawlers in by their own addresses).', '%d requests with a search or AI crawler\'s name were refused as fakes (expected: the CDN lets the real crawlers in by their own addresses).', count( $fakes ), 'insightweb' ), count( $fakes ) ) ) . '</p>';
		}
	}
	echo '<p class="description">' . esc_html__( 'The server check only shows user-agent rules: blocks that depend on the caller\'s address show only in the outside check.', 'insightweb' ) . '</p>';
}

// Crawler access is shown on the Server tab only (owner, 28 Nov 2026); the Overview only counts a block.
add_action(
	'insightweb_si_tab_server',
	function () {
		if ( ! current_user_can( insightweb_si_cap() ) ) {
			return;
		}
		echo '<h3>' . esc_html__( 'Crawler access (weekly)', 'insightweb' ) . '</h3>';
		insightweb_section_server_crawler_access();
	},
	20
);
