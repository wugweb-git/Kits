<?php
/**
 * The Sourcing menu and its Overview (owner, 25 Oct 2026: SourceWeb meets the admin standard of the other plugins:
 * one menu, an Overview of every feature and where it lives, links from the Plugins screen; core WordPress only).
 *
 * Plugins → SourceWeb (one item since 11 Nov 2026) opens the Overview (this file). Its screens, at the same addresses
 * as before and shown as tabs on each: Overview, To review (review-queue.php), Enrichment review (enrichment-admin.php),
 * then one per screen of the Sourcing page (admin.php?page=sourceweb-sourcing&tab=…, sourcing-policy.php sourceweb_sourcing_page): the
 * settings screens (Sources, Keywords, Rules, AI models), the reports and jobs (Workers, Logs: Rejected, Relay log and
 * Change log as its views), and Settings. Every screen is a plain WordPress admin page (main-page.php). The order and the addresses are in
 * menu-model.php. Until 25 Oct 2026 the screens were Settings → Sourcing (tabs), Inbox → To review and
 * Directory → Enrichment review.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Sourcing page's tabs in menu order: slug => [label]. Sources, Keywords and Logs are here; every other
 * tab comes from the sourceweb_sourcing_tabs filter.
 *
 * @return array
 */
function sourceweb_sourcing_tabs() {
	static $memo = null; // the same answer all request: the menu, the current item, the title and the page ask for it
	if ( null !== $memo ) {
		return $memo;
	}
	$all = array(
		'sources'  => array( 'Sources' ),
		'keywords' => array( 'Keywords' ),
	) + (array) apply_filters( 'sourceweb_sourcing_tabs', array() ) + array( SOURCEWEB_SRC_LOGS_TAB => array( 'Logs' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- a hook of WordPress core or another plugin
	$out = array();
	foreach ( array_keys( sourceweb_src_menu_order( array_map( fn( $t ) => (string) $t[0], $all ) ) ) as $k ) {
		$out[ $k ] = $all[ $k ];
	}
	$memo = $out;
	return $out;
}

/** The tab shown on the Sourcing page (Sources when none or an unknown one is asked for). */
function sourceweb_sourcing_current_tab() {
	$tab = sanitize_key( $_GET['tab'] ?? 'sources' ); // phpcs:ignore WordPress.Security.NonceVerification -- which screen to show
	return isset( sourceweb_sourcing_tabs()[ $tab ] ) ? $tab : 'sources';
}

/** A Sourcing screen's address (tab '' or sources: the Sources screen). */
function sourceweb_sourcing_url( $tab = '', array $args = array() ) {
	return admin_url( sourceweb_src_tab_path( (string) $tab, $args ) );
}

// Sourcing → Settings: the plugin's own switch.
add_filter(
	'sourceweb_sourcing_tabs',
	function ( $tabs ) {
		$tabs[ SOURCEWEB_SRC_SETTINGS_TAB ] = array( 'Settings' );
		return $tabs;
	}
);

// Backfill floor (owner, 9 Oct 2026): the oldest source date a backfill item may have (ingest.php); its field is on
// SourceWeb → Settings (sourceweb_ui_settings_screen()), every save of it is checked.
add_action(
	'admin_init',
	function () {
		register_setting(
			'sourceweb_src_backfill',
			'sourceweb_backfill_floor',
			array(
				'type'              => 'string',
				'default'           => '2025-11-01',
				'sanitize_callback' => 'sourceweb_src_backfill_floor_clean',
				'show_in_rest'      => false,
			)
		);
		add_settings_section( 'sourceweb_src_backfill', 'Backfill', '__return_null', 'sourceweb-src-backfill' );
		add_settings_field( 'sourceweb_backfill_floor', 'Oldest date', 'sourceweb_src_backfill_floor_field', 'sourceweb-src-backfill', 'sourceweb_src_backfill', array( 'label_for' => 'sourceweb_backfill_floor' ) );
	}
);

/** The backfill date field. */
function sourceweb_src_backfill_floor_field(): void {
	printf(
		'<input type="date" id="sourceweb_backfill_floor" name="sourceweb_backfill_floor" value="%1$s"> <p class="description">%2$s</p>',
		esc_attr( (string) get_option( 'sourceweb_backfill_floor', '2025-11-01' ) ),
		esc_html( 'Backfill items dated before this day are dropped. Backfill items are for review only: never published or merged on arrival.' )
	);
}

/**
 * A date as Y-m-d, or the saved one (with a message) when the posted value is not a date.
 *
 * @param mixed $value Posted value.
 */
function sourceweb_src_backfill_floor_clean( $value ): string {
	$value = trim( (string) $value );
	$d     = DateTime::createFromFormat( '!Y-m-d', $value );
	if ( $d && $d->format( 'Y-m-d' ) === $value ) {
		return $value;
	}
	add_settings_error( 'sourceweb_backfill_floor', 'sourceweb_backfill_floor', 'Oldest date: not a date (YYYY-MM-DD); the saved date is kept.' );
	return (string) get_option( 'sourceweb_backfill_floor', '2025-11-01' );
}

/* ---------- Sourcing → Overview ---------- */

/** A link to a Sourcing screen, or the screen's name alone for someone who cannot open it. */
function sourceweb_sourcing_overview_link( $label, $url, $cap = SOURCEWEB_SRC_CAP ) {
	return current_user_can( $cap ) ? '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>' : esc_html( $label . ' (administrators)' );
}

/**
 * The AI keys' status counts, for the Dashboard tile: keys that work, wait, are refused, tool keys, and
 * the providers that work. Read only, from the saved rows as they are; no part of any key.
 *
 * @return array { saved: bool, old: bool, works, wait, bad, tool, providers: string[] }.
 */
function sourceweb_sourcing_ai_counts() {
	$rows = get_option( 'sourceweb_ai_models', null );
	$n    = array(
		'saved'     => is_array( $rows ),
		'old'       => ! is_array( $rows ) && (bool) get_option( 'sourceweb_ai_keys' ),
		'works'     => 0,
		'wait'      => 0,
		'bad'       => 0,
		'tool'      => 0,
		'providers' => array(),
	);
	if ( ! is_array( $rows ) ) {
		return $n;
	}
	$provs = array();
	foreach ( $rows as $r ) {
		if ( ! is_array( $r ) || empty( $r['key'] ) ) {
			continue;
		}
		$st = (string) ( $r['status'] ?? 'unchecked' );
		$p  = (string) ( $r['provider'] ?? '' );
		if ( 'tool' === $st ) {
			++$n['tool'];
		} elseif ( 'works' === $st ) {
			++$n['works'];
			$provs[ $p ] = function_exists( 'sourceweb_ai_row_name' ) ? sourceweb_ai_row_name( $r ) : $p;
		} elseif ( in_array( $st, array( 'limited', 'unchecked', 'card' ), true ) ) {
			++$n['wait'];
		} else {
			++$n['bad'];
		}
	}
	$provs = array_values( array_filter( $provs ) );
	sort( $provs );
	$n['providers'] = $provs;
	return $n;
}

/** Sourcing → Overview: the Dashboard (main-page.php). */
function sourceweb_sourcing_overview_page() {
	if ( ! current_user_can( SOURCEWEB_REVIEW_CAP ) ) {
		return;
	}
	sourceweb_ui_page( 'dashboard' );
}
