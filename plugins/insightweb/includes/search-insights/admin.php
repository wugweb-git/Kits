<?php
/**
 * Plugins → InsightWeb, opening Search Insights. The screen is plain WordPress admin markup: the Overview, Keywords, the
 * tabs added by other files (Pages, Check list, Rising and more) and Settings. This file holds the menu, the tab
 * addresses, the source notices, each tab's output, the Overview boxes and the admin-post handlers.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_SI_SLUG = 'insightweb';

/** InsightWeb's own capability, manage_insightweb (insightweb-caps.php); whoever had manage_options (or SOURCEWEB_SRC_CAP) still has it. */
function insightweb_si_cap(): string {
	return INSIGHTWEB_CAP;
}

/**
 * Address of a Search Insights tab.
 *
 * @param string $tab overview, keywords or settings.
 */
function insightweb_si_url( string $tab = 'overview' ): string {
	return add_query_arg(
		array(
			'page' => INSIGHTWEB_SI_SLUG,
			'tab'  => $tab,
		),
		admin_url( 'admin.php' )
	);
}

/**
 * Where a form action (admin-post.php) goes back to: the tab's screen.
 *
 * @param string $tab The tab.
 */
function insightweb_si_return_url( string $tab = 'overview' ): string {
	return insightweb_si_url( $tab );
}

/**
 * Nonce'd link for a priority row action.
 *
 * @param string $action override_p1 … override_clear.
 * @param int    $id     Keyword record.
 */
function insightweb_si_kw_action_url( string $action, int $id ): string {
	return wp_nonce_url(
		add_query_arg(
			array(
				'insightweb_kw' => $action,
				'kw[]'     => $id,
			),
			insightweb_si_url( 'keywords' )
		),
		'bulk-keywords'
	);
}

/**
 * Tabs other plugins add with the insightweb_si_tabs filter (key => label), e.g. SourceWeb's per-keyword view. Each renders
 * on the action insightweb_si_tab_{key}; the action insightweb_si_load_tab_{key} runs before output (screen options, redirects).
 */
function insightweb_si_extra_tabs(): array {
	$out = array();
	foreach ( (array) apply_filters( 'insightweb_si_tabs', array() ) as $key => $label ) {
		$key = sanitize_key( (string) $key );
		if ( '' !== $key && ! in_array( $key, array( 'overview', 'keywords', 'settings' ), true ) ) {
			$out[ $key ] = (string) $label;
		}
	}
	return function_exists( 'insightweb_tab_order' ) ? insightweb_tab_order( $out ) : $out;
}

/**
 * The submenu entries, key => label, in the order of the tab bar: Overview, Keywords, the other tabs, Settings. "More from
 * Kits" stays the last tab only (no entry here). Pure apart from the tab filter.
 *
 * @return array<string, string>
 */
function insightweb_si_submenu_items(): array {
	$items = array(
		'overview' => __( 'Overview', 'insightweb' ),
		'keywords' => __( 'Keywords', 'insightweb' ),
	);
	foreach ( insightweb_si_extra_tabs() as $key => $label ) {
		if ( ! in_array( $key, array( 'more', 'sourcing' ), true ) ) {
			$items[ $key ] = $label;
		}
	}
	$items['settings'] = __( 'Settings', 'insightweb' );
	return $items;
}

/** The submenu slug of a tab: the tab's own address, so WordPress links straight to it. */
function insightweb_si_submenu_slug( string $key ): string {
	return 'overview' === $key ? INSIGHTWEB_SI_SLUG : 'admin.php?page=' . INSIGHTWEB_SI_SLUG . '&tab=' . $key;
}

// The entry of the tab being shown is the highlighted one.
add_filter(
	'submenu_file',
	function ( $file ) {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- highlighting only.
		if ( INSIGHTWEB_SI_SLUG !== $page ) {
			return $file;
		}
		$tab = insightweb_si_tab();
		return isset( insightweb_si_submenu_items()[ $tab ] ) ? insightweb_si_submenu_slug( $tab ) : INSIGHTWEB_SI_SLUG;
	}
);

/** The current tab. */
function insightweb_si_tab(): string {
	$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification -- navigation only.
	if ( 'sourcing' === $tab ) {
		$tab = 'keywords'; // the old Sourcing keywords tab moved to SourceWeb's own Keywords screen; its old address lands on Keywords
	}
	return in_array( $tab, array_merge( array( 'overview', 'keywords', 'settings' ), array_keys( insightweb_si_extra_tabs() ) ), true ) ? $tab : 'overview';
}

add_action(
	'admin_menu',
	function () {
		// InsightWeb's own item, opening Search Insights (owner, 11 Nov 2026: Search Insights is InsightWeb's, not RankWeb's;
		// our plugins sit under Plugins). Same address as before (admin.php?page=insightweb) and the same hook name.
		// It is a menu of its own.
		// The Wugweb block (owner, 12 Nov 2026): Kits, DirectoryWeb, SourceWeb, RankWeb, InsightWeb, MailWeb, PlanWeb at 58.1-58.7,
		// after one separator (58.05), before WordPress's second separator (59).
		// The icon is the plugin's one-colour SVG as a data URI, which WordPress paints in the admin colour scheme.
		$icon = dirname( __DIR__, 2 ) . '/assets/menu-icon.svg';
		$icon = is_readable( $icon ) ? 'data:image/svg+xml;base64,' . base64_encode( (string) file_get_contents( $icon ) ) : 'dashicons-chart-area'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the plugin's own small SVG file.
		add_menu_page( __( 'Search Insights', 'insightweb' ), 'InsightWeb', insightweb_si_cap(), INSIGHTWEB_SI_SLUG, 'insightweb_si_screen', $icon, '58.5' );
		$GLOBALS['admin_page_hooks'][ INSIGHTWEB_SI_SLUG ] = 'insightweb'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the screens' hook prefix (insightweb_page_…), whatever the title.
		if ( ! isset( $GLOBALS['menu']['58.05'] ) ) {
			$GLOBALS['menu']['58.05'] = array( '', 'read', 'separator-wugweb', '', 'wp-menu-separator', 'separator-wugweb' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- one separator above the block, as core adds its own.
		}
		// One submenu entry per tab, in the order of the tab bar (owner, 28 Nov 2026), same capability as the tab. The first is the
		// screen itself (Overview) and carries the load hook; the others are links to its tabs.
		$hook = null;
		foreach ( insightweb_si_submenu_items() as $key => $label ) {
			$slug = 'overview' === $key ? INSIGHTWEB_SI_SLUG : insightweb_si_submenu_slug( $key );
			if ( 'overview' === $key ) {
				$hook = add_submenu_page( INSIGHTWEB_SI_SLUG, __( 'Search Insights', 'insightweb' ), $label, insightweb_si_cap(), $slug, 'insightweb_si_screen' );
			} else {
				add_submenu_page( INSIGHTWEB_SI_SLUG, __( 'Search Insights', 'insightweb' ), $label, insightweb_si_cap(), $slug );
			}
		}
		if ( $hook ) {
			add_action( 'load-' . $hook, 'insightweb_si_load' );
		}
	},
	100
);

add_filter(
	'set_screen_option_insightweb_keywords_per_page',
	function ( $keep, $option, $value ) {
		return max( 10, min( 500, (int) $value ) );
	},
	10,
	3
);

/** Before output: screen options, the tab's load hook and priority overrides (then redirect). */
function insightweb_si_load(): void {
	insightweb_si_install();
	$tab = insightweb_si_tab();
	if ( isset( insightweb_si_extra_tabs()[ $tab ] ) ) {
		do_action( 'insightweb_si_load_tab_' . $tab );
	}
	if ( 'keywords' === $tab ) {
		add_screen_option(
			'per_page',
			array(
				'label'   => __( 'Keywords per page', 'insightweb' ),
				'default' => 50,
				'option'  => 'insightweb_keywords_per_page',
			)
		);
		insightweb_si_handle_overrides();
	}
}

/**
 * The Overview boxes in order: key => [ title, callback ]. The Dashboard reads each through GET
 * insightweb/v1/dashboard/box (insightweb-boxes.php); it draws the sources itself.
 *
 * @return array[]
 */
function insightweb_si_overview_boxes(): array {
	$camp  = insightweb_si_campaign_events();
	// Owner, 28 Nov 2026: the Overview keeps what answers a decision. Priorities, Quick wins, Movers, Brand, Content gaps and the
	// setup step are gone from it; Crawler access and Bing crawl live on the Server tab.
	$boxes = array(
		'rising-week' => array( __( 'Rising this week', 'insightweb' ), 'insightweb_si_box_rising_week' ),
		'ai'          => array( __( 'AI referrals (GA4, 28 days)', 'insightweb' ), 'insightweb_si_box_ai' ),
		'referrers'   => array( __( 'Top referrers (GA4)', 'insightweb' ), 'insightweb_si_box_referrers' ),
		'campaigns'   => array( (string) ( $camp['title'] ?? '' ), 'insightweb_si_box_campaigns' ),
		'nf'          => array( __( 'Not found (404s, GA4, 28 days)', 'insightweb' ), 'insightweb_si_box_nf' ),
		'index'       => array( __( 'Index status (Search Console totals, and the pages we inspected)', 'insightweb' ), 'insightweb_si_box_index' ),
		'request'     => array( __( 'Request indexing (10 a day)', 'insightweb' ), 'insightweb_si_box_request' ),
		'gsc-types'   => array( __( 'Discover and Google News (Search Console, 28 days)', 'insightweb' ), 'insightweb_si_box_gsc_types' ),
		'clarity'     => array( __( 'Clarity (28 days)', 'insightweb' ), 'insightweb_si_box_clarity' ),
		'site-search' => array( __( 'Searches on our site (28 days, minimum)', 'insightweb' ), 'insightweb_si_box_site_search' ),
	);
	if ( ! $camp ) {
		unset( $boxes['campaigns'] ); // No campaign events declared: no campaign table.
	}
	return $boxes;
}

/** Bulk and row priority overrides. The only write this screen makes, and only to Search Insights' own table. */
function insightweb_si_handle_overrides(): void {
	$action = '';
	foreach ( array( 'insightweb_kw', 'action', 'action2' ) as $field ) {
		$v = isset( $_REQUEST[ $field ] ) ? sanitize_key( wp_unslash( $_REQUEST[ $field ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- checked below before any change.
		if ( 0 === strpos( $v, 'override_' ) ) {
			$action = $v;
			break;
		}
	}
	if ( ! $action ) {
		return;
	}
	check_admin_referer( 'bulk-keywords' );
	if ( ! current_user_can( insightweb_si_cap() ) ) {
		wp_die( esc_html__( 'Not allowed.', 'insightweb' ), 403 );
	}
	$ids = array_filter( array_map( 'intval', (array) wp_unslash( $_REQUEST['kw'] ?? array() ) ) );
	if ( ! $ids ) {
		wp_safe_redirect( add_query_arg( 'none', 1, insightweb_si_return_url( 'keywords' ) ) );
		exit;
	}
	$set = array(
		'override_p1'    => 'P1',
		'override_p2'    => 'P2',
		'override_p3'    => 'P3',
		'override_clear' => '',
	);
	if ( $ids && isset( $set[ $action ] ) ) {
		global $wpdb;
		$t  = insightweb_si_table( 'keywords' );
		$in = implode( ',', array_map( 'intval', $ids ) );
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET priority_override = %s WHERE id IN ({$in})", $t, $set[ $action ] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integers.
	}
	$back = remove_query_arg( array( 'insightweb_kw', 'kw', '_wpnonce', '_wp_http_referer', 'action', 'action2' ), wp_get_referer() ? wp_get_referer() : insightweb_si_url( 'keywords' ) );
	wp_safe_redirect( add_query_arg( 'updated', count( $ids ), $back ) );
	exit;
}

/** Notices per source: an info line with every source's last update, then a warning or error per problem. */
function insightweb_si_source_notices(): void {
	$off = (int) get_option( 'insightweb_off' );
	if ( $off ) {
		/* translators: %s: date and time. */
		wp_admin_notice( esc_html( sprintf( __( 'Search Insights is off: its data was deleted on %s and nothing runs on schedule. Settings → Run the daily update starts it again.', 'insightweb' ), wp_date( 'j M Y, H:i', $off ) ) ), array( 'type' => 'warning', 'additional_classes' => array( 'inline' ) ) );
		return;
	}
	$runs  = insightweb_si_runs();
	$parts = array();
	foreach ( insightweb_si_sources() as $src => $s ) {
		$r   = $runs[ $src ] ?? array();
		$ok  = (int) ( $r['ok'] ?? 0 );
		$err = insightweb_si_run_problem( $src );
		/* translators: 1: source, 2: date and time. */
		$parts[] = $ok ? sprintf( __( '%1$s: %2$s', 'insightweb' ), $s['label'], wp_date( 'j M, H:i', $ok ) ) : sprintf( __( '%s: not run yet', 'insightweb' ), $s['label'] );
		if ( $err && insightweb_si_rising_blocked( $src ) ) {
			$paste = in_array( $src, array( 'rising_trends_interest', 'rising_trends_related' ), true ) ? ' ' . __( 'Paste the figures on the Rising tab.', 'insightweb' ) : '';
			$msg   = $ok
				/* translators: 1: source, 2: date and time. */
				? sprintf( __( '%1$s: the service refuses automated requests from our servers (HTTP 429), so it is not fetched; figures from %2$s.', 'insightweb' ), $s['label'], wp_date( 'j M, H:i', $ok ) )
				/* translators: %s: source. */
				: sprintf( __( '%s: the service refuses automated requests from our servers (HTTP 429), so it is not fetched; no figures yet.', 'insightweb' ), $s['label'] );
			wp_admin_notice( esc_html( $msg . $paste ), array( 'type' => 'info', 'additional_classes' => array( 'inline' ) ) );
		} elseif ( $err ) {
			/* translators: 1: source, 2: the problem, 3: date of the data still shown. */
			$msg = sprintf( __( '%1$s: %2$s The figures shown are from %3$s.', 'insightweb' ), $s['label'], $err, $ok ? wp_date( 'j M, H:i', $ok ) : __( 'no earlier run', 'insightweb' ) );
			wp_admin_notice( insightweb_icon( 'warning' ) . ' ' . esc_html( $msg ), array( 'type' => 'error', 'additional_classes' => array( 'inline' ) ) );
		} elseif ( $ok && in_array( $r['info']['status'] ?? '', array( 'baseline', 'no rows' ), true ) ) {
			$msg = 'baseline' === $r['info']['status']
				/* translators: 1: source, 2: date and time. */
				? __( '%1$s ran on %2$s and recorded the usual level of each term (a baseline): rising terms show from its next run.', 'insightweb' )
				/* translators: 1: source, 2: date and time. */
				: __( '%1$s ran on %2$s and kept nothing: the source answered, and no term passed the filters (the Rising tab shows what was dropped and why).', 'insightweb' );
			wp_admin_notice( esc_html( sprintf( $msg, $s['label'], wp_date( 'j M, H:i', $ok ) ) ), array( 'type' => 'info', 'additional_classes' => array( 'inline' ) ) );
		} elseif ( $ok && insightweb_si_stale( $src ) ) {
			/* translators: %s: source. */
			wp_admin_notice( insightweb_icon( 'clock' ) . ' ' . esc_html( sprintf( __( '%s has not updated on schedule.', 'insightweb' ), $s['label'] ) ), array( 'type' => 'warning', 'additional_classes' => array( 'inline' ) ) );
		}
		if ( ! empty( $r['info']['truncated'] ) ) {
			$days = implode( ', ', array_keys( (array) $r['info']['truncated'] ) );
			$msg  = 'gsc' === $src
				/* translators: %s: dates. */
				? __( 'Search Console hit the 5,000-row maximum on %s even after fetching the busiest pages one by one, so the rarest searches of those days may be missing.', 'insightweb' )
				/* translators: %s: dates. */
				: __( 'GA4 returned its row maximum on %s, so the smallest pages or terms of those days may be missing.', 'insightweb' );
			wp_admin_notice( esc_html( sprintf( $msg, $days ) ), array( 'type' => 'warning', 'additional_classes' => array( 'inline' ) ) );
		}
		// The 28-day 404 and campaign-event reports are one window each, not days: they have their own flag.
		$cut = array_filter(
			array(
				__( '404s', 'insightweb' )            => ! empty( $r['info']['nf']['truncated'] ),
				__( 'campaign events', 'insightweb' ) => ! empty( $r['info']['camp']['truncated'] ), // Only set when events are declared.
			)
		);
		if ( 'ga4' === $src && $cut ) {
			/* translators: %s: 404s and/or campaign events. */
			wp_admin_notice( esc_html( sprintf( __( 'GA4 returned its row maximum for the 28-day %s report, so the rarest rows of that window may be missing.', 'insightweb' ), implode( ', ', array_keys( $cut ) ) ) ), array( 'type' => 'warning', 'additional_classes' => array( 'inline' ) ) );
		}
	}
	if ( function_exists( 'insightweb_si_gdelt_on' ) && ! insightweb_si_gdelt_on() ) {
		wp_admin_notice( esc_html__( 'News (GDELT) is switched off (Settings): GDELT refuses our requests (HTTP 429), so Rising uses the other sources.', 'insightweb' ), array( 'type' => 'info', 'additional_classes' => array( 'inline' ) ) );
	}
	wp_admin_notice( esc_html__( 'Last updated', 'insightweb' ) . ' — ' . esc_html( implode( ' · ', $parts ) ), array( 'type' => 'info', 'additional_classes' => array( 'inline' ) ) );
}

/** The Search Insights screen. */
function insightweb_si_screen(): void {
	if ( ! current_user_can( insightweb_si_cap() ) ) {
		return;
	}
	insightweb_si_screen_native();
}

/**
 * The screen. Core WordPress markup only: the tab bar, each tab's own output, the Overview
 * boxes and the Settings forms, each with its nonce and capability check. Nothing here asks the site to install another plugin.
 */
function insightweb_si_screen_native(): void {
	$tab    = insightweb_si_tab();
	$labels = array( 'overview' => __( 'Overview', 'insightweb' ) ) + insightweb_si_tab_labels_native() + array( 'settings' => __( 'Settings', 'insightweb' ) );
	$labels = function_exists( 'insightweb_more_last' ) ? insightweb_more_last( $labels ) : $labels; // More from Kits is the last tab, after Settings.
	ob_start();
	echo '<div class="wrap">';
	echo '<header class="insightweb-head"><h1 class="insightweb-head__title">' . esc_html__( 'InsightWeb', 'insightweb' ) . '</h1><p class="insightweb-head__meta">' . insightweb_head_meta( (string) ( $labels[ $tab ] ?? '' ) ) . '</p></header>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
	echo '<nav class="nav-tab-wrapper insightweb-tabs" aria-label="' . esc_attr__( 'InsightWeb tabs', 'insightweb' ) . '">';
	foreach ( $labels as $key => $label ) {
		echo '<a href="' . esc_url( insightweb_si_url( $key ) ) . '" class="nav-tab' . ( $key === $tab ? ' nav-tab-active' : '' ) . '"' . ( $key === $tab ? ' aria-current="page"' : '' ) . '>' . insightweb_label( insightweb_tab_icon( (string) $key ), (string) $label ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- icon markup and an escaped label.
	}
	echo '</nav><hr class="wp-header-end">';

	if ( 'overview' === $tab ) {
		insightweb_si_action_notices(); // the per-source "last updated" notices are the Schedule on Settings now; the Overview shows only what needs a decision
		insightweb_si_overview_native();
	} elseif ( 'keywords' === $tab ) {
		insightweb_si_action_notices();
		insightweb_si_keywords_tab();
	} elseif ( 'settings' === $tab ) {
		insightweb_si_action_notices();
		do_action( 'insightweb_si_settings_notices' );
		insightweb_si_numbers_form_native();
		if ( function_exists( 'insightweb_si_settings_tab' ) ) {
			insightweb_si_settings_tab();
		}
	} else {
		insightweb_si_action_notices();
		ob_start();
		do_action( 'insightweb_si_tab_' . $tab );
		$html = (string) ob_get_clean();
		if ( '' === trim( $html ) ) {
			wp_admin_notice( esc_html__( 'This tab has nothing to show yet.', 'insightweb' ), array( 'type' => 'info', 'additional_classes' => array( 'inline' ) ) );
		} else {
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each tab escapes its own output
		}
	}

	echo '</div>';
	echo insightweb_wrap_tables( (string) ob_get_clean() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part escapes its own output.
}

/** The tabs between Overview and Settings: Keywords, then the ones other files add (key => label). */
function insightweb_si_tab_labels_native(): array {
	return array( 'keywords' => __( 'Keywords', 'insightweb' ) ) + insightweb_si_extra_tabs();
}

/** The Overview boxes as plain WordPress boxes, each from its own function (the same ones the Dashboard reads through REST). */
function insightweb_si_overview_native(): void {
	if ( get_option( 'insightweb_off' ) ) {
		return; // the notice above says it is off.
	}
	$shape = insightweb_overview_shape( insightweb_overview_facts() );
	if ( $shape['setup'] ) { // no figures yet: the same layout, empty
		insightweb_overview_native_empty();
		return;
	}
	if ( function_exists( 'insightweb_overview_native_top' ) ) {
		insightweb_overview_native_top( insightweb_dashboard_payload() );
	}
	foreach ( $shape['counters'] as $c ) {
		echo '<div class="postbox"><div class="inside iw-counter"><strong class="iw-counter__value">' . esc_html( $c['value'] ) . '</strong><span class="iw-counter__body"><span class="iw-counter__label">' . insightweb_icon( 'warning' ) . ' ' . esc_html( $c['label'] ) . '</span><span class="iw-counter__purpose">' . esc_html( $c['purpose'] ) . '</span></span>' . insightweb_btn( (string) $c['button']['label'], 'arrow-right', array( 'href' => $c['button']['href'] ) ) . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	foreach ( insightweb_si_overview_boxes() as $box ) {
		if ( ! is_callable( $box[1] ) ) {
			continue;
		}
		ob_start();
		call_user_func( $box[1] );
		$html = (string) ob_get_clean();
		$text = trim( wp_strip_all_tags( $html ) );
		if ( '' === $text || preg_match( '/^(nothing yet|no [^.]* yet|not run yet|not recorded|no rising terms)/i', $text ) ) {
			continue; // a card shows only when it has something to say
		}
		echo '<div class="postbox"><div class="postbox-header"><h2 class="hndle">' . esc_html( $box[0] ) . '</h2></div><div class="inside">' . $html . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each box escapes its own output.
	}
}

/** Settings: the numbers as a plain form (admin-post insightweb_settings, in settings.php, checks the nonce and manage_options). */
function insightweb_si_numbers_form_native(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$saved = isset( $_GET['saved'] ) ? sanitize_key( wp_unslash( $_GET['saved'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- message only.
	if ( 'saved' === $saved || 'reset' === $saved ) {
		wp_admin_notice( esc_html( 'reset' === $saved ? __( 'Numbers set back to their defaults.', 'insightweb' ) : __( 'Numbers saved.', 'insightweb' ) ), array( 'type' => 'success', 'additional_classes' => array( 'inline' ) ) );
	}
	$have = insightweb_si_settings_saved();
	echo insightweb_h( 2, __( 'Numbers', 'insightweb' ), 'settings' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="insightweb_settings">';
	wp_nonce_field( 'insightweb_settings' );
	echo '<div class="insightweb-card">';
	foreach ( insightweb_si_setting_fields() as $const => $f ) {
		$id = 'insightweb-' . strtolower( $const );
		echo insightweb_field( $id, (string) $f['label'], '<input type="number" min="0" step="1" id="' . esc_attr( $id ) . '" name="f[' . esc_attr( $const ) . ']" value="' . esc_attr( (string) ( $have[ $const ] ?? $f['default'] ) ) . '">', (string) $f['help'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	echo '</div>';
	echo '<p class="insightweb-actions">' . insightweb_submit( __( 'Save numbers', 'insightweb' ), 'save', 'primary' ) . insightweb_submit( __( 'Restore defaults', 'insightweb' ), 'restore', '', 'reset' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form>';
}

/** The notices above every tab: each source's state, then the result of the last action. */
function insightweb_si_screen_notices(): void {
	insightweb_si_source_notices();
	insightweb_si_action_notices();
}

/** The result of the last action (a priority saved, a run finished). */
function insightweb_si_action_notices(): void {
	if ( isset( $_GET['updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- message only.
		wp_admin_notice( esc_html__( 'Priority saved.', 'insightweb' ), array( 'type' => 'success', 'additional_classes' => array( 'inline' ) ) );
	}
	if ( isset( $_GET['none'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- message only.
		wp_admin_notice( esc_html__( 'No keyword was selected, so nothing changed.', 'insightweb' ), array( 'type' => 'warning', 'additional_classes' => array( 'inline' ) ) );
	}
	if ( isset( $_GET['ran'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- message only.
		wp_admin_notice( esc_html__( 'Run finished. See the notices above for each source.', 'insightweb' ), array( 'type' => 'success', 'additional_classes' => array( 'inline' ) ) );
	}
}

/** The Keywords tab: views, search and the list (bulk and row priority overrides). */
function insightweb_si_keywords_tab(): void {
	$table = new InsightWeb_SI_Keywords_Table();
	$table->prepare_items();
	$table->views();
	echo '<form method="get"><input type="hidden" name="page" value="' . esc_attr( INSIGHTWEB_SI_SLUG ) . '"><input type="hidden" name="tab" value="keywords">';
	$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- navigation only.
	if ( $view ) {
		echo '<input type="hidden" name="view" value="' . esc_attr( $view ) . '">';
	}
	insightweb_table_toolbar( $table, __( 'Search keywords', 'insightweb' ), 'insightweb-kw', array( 'role', 'topic', 'page_type', 'focus_health', 'owner_flag' ) );
	echo '</form>';
}

/**
 * Keyword rows for an Overview box.
 *
 * @param string $where Fixed condition from this file.
 * @param string $order Fixed order from this file.
 * @param int    $limit Rows.
 */
function insightweb_si_rows( string $where, string $order, int $limit = 10 ): array {
	global $wpdb;
	$t = insightweb_si_table( 'keywords' );
	if ( ! insightweb_si_ready() ) {
		return array();
	}
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE {$where} ORDER BY {$order} LIMIT %d", $t, $limit ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- fixed conditions and order from this file.
}

/**
 * A small table of keyword rows: keyword, then the given columns.
 *
 * @param array $rows Keyword records.
 * @param array $cols column => label.
 */
function insightweb_si_mini_table( array $rows, array $cols ): void {
	if ( ! $rows ) {
		echo '<p>' . esc_html__( 'Nothing yet.', 'insightweb' ) . '</p>';
		return;
	}
	echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Keyword', 'insightweb' ) . '</th>';
	foreach ( $cols as $label ) {
		echo '<th scope="col">' . esc_html( $label ) . '</th>';
	}
	echo '</tr></thead><tbody>';
	foreach ( $rows as $r ) {
		echo '<tr><td>' . esc_html( $r->label ) . '</td>';
		foreach ( array_keys( $cols ) as $c ) {
			$v = $r->$c ?? '';
			if ( 'page' === $c && '' !== $v && 0 === strpos( $v, '/' ) && false === strpos( $v, '{' ) ) {
				echo '<td><a href="' . esc_url( home_url( $v ) ) . '" target="_blank" rel="noopener">' . esc_html( $v ) . '</a></td>';
			} elseif ( 'action' === $c ) {
				echo '<td>' . esc_html( insightweb_si_actions()[ $v ] ?? '' ) . '</td>';
			} elseif ( is_numeric( $v ) ) {
				echo '<td>' . esc_html( number_format_i18n( (float) $v, floor( (float) $v ) === (float) $v ? 0 : 1 ) ) . '</td>';
			} else {
				echo '<td>' . esc_html( null === $v || '' === $v ? '–' : (string) $v ) . '</td>';
			}
		}
		echo '</tr>';
	}
	echo '</tbody></table>';
}

/** Overview box: what is not set up yet (the Google Alerts feeds), and where to set it. */
function insightweb_si_box_setup(): void {
	/* translators: %s: the site's name. */
	echo '<p>' . esc_html( sprintf( __( 'Google Alerts feeds are not set, so mentions of %s on the web are not read. Create an alert at google.com/alerts, choose Deliver to: RSS feed, and paste the feed address under Settings → Keys. This box goes once a feed is set.', 'insightweb' ), get_bloginfo( 'name' ) ) ) . '</p>';
	if ( current_user_can( 'manage_options' ) ) {
		echo '<p class="insightweb-actions">' . insightweb_btn( __( 'Settings → Keys', 'insightweb' ), 'key', array( 'href' => insightweb_si_url( 'settings' ) . '#iw-keys' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
}

/**
 * What a source's last run recorded, as short phrases for the Dashboard's sources (insightweb_run_state()): the date of the figures and the rows, plus
 * each source's own counts (keyword roles, the rollup, crawler checks, PageSpeed pages not measured, GA4 warnings).
 *
 * @param string $src  Source key.
 * @param array  $info The run's info.
 * @return string[]
 */
function insightweb_si_run_detail( string $src, array $info ): array {
	$n   = fn( $k ) => number_format_i18n( (int) ( $info[ $k ] ?? 0 ) );
	$det = array();
	if ( ! empty( $info['up_to'] ) ) {
		/* translators: %s: date. */
		$det[] = sprintf( __( 'figures up to %s', 'insightweb' ), mysql2date( 'j M Y', $info['up_to'] ) );
	}
	if ( isset( $info['rows'] ) ) {
		/* translators: %s: number of rows. */
		$det[] = sprintf( __( '%s rows', 'insightweb' ), $n( 'rows' ) );
	}
	if ( ! empty( $info['via'] ) ) {
		$det[] = (string) $info['via']; // The source used instead, e.g. Rank Math Analytics when Site Kit failed.
	}
	if ( 'roles' === $src && isset( $info['focus_kw'] ) ) {
		/* translators: 1: focus keyphrases, 2: posts, 3: terms, 4: listing names, 5: Sourcing keywords, 6: brand searches. */
		$det[] = sprintf( __( '%1$s focus keyphrases on %2$s posts and %3$s terms; %4$s listing names; %5$s included keywords; %6$s brand searches', 'insightweb' ), $n( 'focus_kw' ), $n( 'focus_posts' ), $n( 'focus_terms' ), $n( 'entities' ), $n( 'sourcing' ), $n( 'brand' ) );
		if ( ! empty( $info['prio'] ) ) {
			/* translators: 1–4: keywords at P1, P2, P3, P4. */
			$det[] = sprintf( __( 'priorities worked out over every record: P1 %1$s, P2 %2$s, P3 %3$s, P4 %4$s', 'insightweb' ), number_format_i18n( (int) ( $info['prio']['P1'] ?? 0 ) ), number_format_i18n( (int) ( $info['prio']['P2'] ?? 0 ) ), number_format_i18n( (int) ( $info['prio']['P3'] ?? 0 ) ), number_format_i18n( (int) ( $info['prio']['P4'] ?? 0 ) ) );
			// The Keywords tab and the Priorities box fold listing names (12 Nov 2026: P1 224 here, 203 there).
			$movers = insightweb_si_entity_movers();
			/* translators: 1–3: keywords at P1, P2, P3 with listing names folded, 4: listing names counted one by one. */
			$det[] = sprintf( __( 'with listing names folded as on the Keywords tab: P1 %1$s, P2 %2$s, P3 %3$s (only the %4$s listing names that moved most count one by one)', 'insightweb' ), number_format_i18n( insightweb_si_view_count( 'p1', $movers ) ), number_format_i18n( insightweb_si_view_count( 'p2', $movers ) ), number_format_i18n( insightweb_si_view_count( 'p3', $movers ) ), number_format_i18n( count( $movers ) ) );
		}
	}
	if ( 'rollup' === $src && isset( $info['daily'] ) ) {
		/* translators: 1: daily rows, 2: days, 3: monthly rows. */
		$det[] = sprintf( __( '%1$s daily rows older than %2$d days rolled into %3$s monthly rows', 'insightweb' ), $n( 'daily' ), insightweb_si_keep_days(), $n( 'monthly' ) );
		if ( ! empty( $info['cutoff'] ) ) {
			/* translators: %s: date. */
			$det[] = sprintf( __( 'daily rows kept from %s', 'insightweb' ), mysql2date( 'j M Y', (string) $info['cutoff'] ) );
		}
	}
	if ( isset( $info['checks'] ) && is_numeric( $info['checks'] ) ) {
		/* translators: 1: checks, 2: problems. */
		$det[] = sprintf( __( '%1$s checks, %2$s problems (Crawler access box)', 'insightweb' ), $n( 'checks' ), $n( 'problems' ) );
	}
	if ( 'bing' === $src && isset( $info['queries'] ) ) {
		/* translators: 1: searches, 2: pages. */
		$det[] = sprintf( __( '%1$s searches, %2$s pages', 'insightweb' ), $n( 'queries' ), $n( 'pages' ) );
	}
	if ( 'clarity' === $src && isset( $info['pages'] ) ) {
		/* translators: 1: pages, 2: pages flagged that day. */
		$det[] = sprintf( __( '%1$s pages, %2$s flagged that day', 'insightweb' ), $n( 'pages' ), $n( 'flagged' ) );
	}
	if ( 'ga4' === $src ) {
		if ( isset( $info['nf']['paths'] ) ) {
			/* translators: %s: number of paths. */
			$det[] = sprintf( __( '%s 404 paths', 'insightweb' ), number_format_i18n( (int) $info['nf']['paths'] ) );
		}
		if ( isset( $info['camp']['rows'] ) ) {
			/* translators: %s: number of rows. */
			$det[] = sprintf( __( '%s campaign rows', 'insightweb' ), number_format_i18n( (int) $info['camp']['rows'] ) );
		}
	}
	if ( isset( $info['rising'] ) && 0 === strpos( $src, 'rising_' ) ) {
		/* translators: %s: number of rising terms. */
		$det[] = sprintf( __( '%s rising', 'insightweb' ), $n( 'rising' ) );
	}
	if ( 'inspect' === $src && isset( $info['indexed'] ) ) {
		/* translators: %s: pages indexed. */
		$det[] = sprintf( __( '%s indexed', 'insightweb' ), $n( 'indexed' ) );
		$eta   = function_exists( 'insightweb_si_inspect_info_eta' ) ? insightweb_si_inspect_info_eta( $info ) : '';
		if ( '' !== $eta ) {
			$det[] = $eta; // why pages were not reached is the first warning (insightweb_si_inspect_info())
		}
	}
	if ( ! empty( $info['pasted'] ) ) {
		$det[] = __( 'pasted on the Rising tab', 'insightweb' );
	}
	if ( 'live' === $src ) {
		$det[] = __( 'monthly, by hand (Check list tab)', 'insightweb' );
	}
	foreach ( array( 'errors', 'warnings' ) as $key ) {
		$list = array_filter( array_map( 'strval', (array) ( $info[ $key ] ?? array() ) ) );
		if ( $list ) {
			/* translators: 1: number of problems, 2: the first one. */
			$det[] = sprintf( _n( '%1$s problem: %2$s', '%1$s problems, the first: %2$s', count( $list ), 'insightweb' ), number_format_i18n( count( $list ) ), wp_html_excerpt( (string) reset( $list ), 180, '…' ) );
		}
	}
	return $det;
}

/** Overview box: counts per priority and view, linked to the Keywords tab. */
function insightweb_si_box_priorities(): void {
	if ( ! insightweb_si_ready() ) {
		echo '<p>' . esc_html__( 'Nothing yet.', 'insightweb' ) . '</p>';
		return;
	}
	$labels = array(
		'p1'        => 'P1',
		'p2'        => __( 'P2 (gaps)', 'insightweb' ),
		'conflict'  => __( 'Conflicts', 'insightweb' ),
		'quick'     => __( 'Quick wins', 'insightweb' ),
		'notranked' => __( 'Tracked, not ranking', 'insightweb' ),
		'all'       => __( 'All keywords', 'insightweb' ),
	);
	$movers = insightweb_si_entity_movers(); // Listing names count as in the Keywords views: the ones that moved most, not all.
	echo '<ul class="insightweb-prio-list">';
	foreach ( $labels as $view => $label ) {
		echo '<li><a href="' . esc_url( add_query_arg( 'view', $view, insightweb_si_url( 'keywords' ) ) ) . '">' . esc_html( $label ) . '</a>: ' . esc_html( number_format_i18n( insightweb_si_view_count( $view, $movers ) ) ) . '</li>';
	}
	echo '</ul>';
	$all = insightweb_si_prio_all_line();
	if ( '' !== $all ) {
		echo '<p class="description">' . esc_html( $all ) . '</p>';
	}
}

/**
 * Why the Sources row's priority counts are higher than the Priorities box and the Keywords tab (12 Nov 2026: P1 224
 * against 203): the daily calculation counts every keyword record, the views fold listing names into one row and
 * count only the INSIGHTWEB_SI_MOVERS that moved most. Empty when no calculation is logged.
 */
function insightweb_si_prio_all_line(): string {
	$prio = (array) ( insightweb_si_runs()['roles']['info']['prio'] ?? array() );
	if ( ! $prio ) {
		return '';
	}
	/* translators: 1: listing names counted one by one, 2–4: P1, P2, P3 over every record. */
	return sprintf( __( 'Listing names are folded here, as on the Keywords tab (only the %1$s that moved most count one by one). The daily calculation in the Sources box counts every record, listing names too: P1 %2$s, P2 %3$s, P3 %4$s.', 'insightweb' ), number_format_i18n( (int) INSIGHTWEB_SI_MOVERS ), number_format_i18n( (int) ( $prio['P1'] ?? 0 ) ), number_format_i18n( (int) ( $prio['P2'] ?? 0 ) ), number_format_i18n( (int) ( $prio['P3'] ?? 0 ) ) );
}

/** Overview box: quick wins. */
function insightweb_si_box_quick(): void {
	insightweb_si_mini_table(
		insightweb_si_rows( insightweb_si_view_sql( 'quick' ) . ' AND ' . insightweb_si_entity_sql(), 'impr28 DESC' ), // The same rows as the Quick wins view.
		array(
			'pos28'  => __( 'Position', 'insightweb' ),
			'impr28' => __( 'Impressions', 'insightweb' ),
			'page'   => __( 'Page', 'insightweb' ),
			'action' => __( 'Suggested action', 'insightweb' ),
		)
	);
}

/** Overview box: biggest position changes. */
function insightweb_si_box_movers(): void {
	insightweb_si_mini_table(
		insightweb_si_rows( 'pos28 IS NOT NULL AND pos_prev IS NOT NULL AND impr28 >= 20', 'ABS(pos_prev - pos28) DESC' ),
		array(
			'pos_prev' => __( 'Before', 'insightweb' ),
			'pos28'    => __( 'Now', 'insightweb' ),
			'impr28'   => __( 'Impressions', 'insightweb' ),
			'page'     => __( 'Page', 'insightweb' ),
		)
	);
}

/** Overview box: brand searches. */
function insightweb_si_box_brand(): void {
	insightweb_si_mini_table(
		insightweb_si_rows( 'roles & ' . (int) INSIGHTWEB_SI_ROLE_BRAND, 'impr28 DESC' ),
		array(
			'pos28'    => __( 'Position', 'insightweb' ),
			'impr28'   => __( 'Impressions', 'insightweb' ),
			'clicks28' => __( 'Clicks', 'insightweb' ),
			'live_txt' => __( 'Live check', 'insightweb' ),
		)
	);
	// Sitelinks: brand searches where the live check found two or more of our links in the top 20.
	global $wpdb;
	$o     = insightweb_si_table( 'obs' );
	$k     = insightweb_si_table( 'keywords' );
	$links = insightweb_si_ready() ? (array) $wpdb->get_results( $wpdb->prepare( "SELECT k.label, o.value, o.d FROM %i o JOIN %i k ON k.id = o.kw_id WHERE o.src = 'live' AND o.metric = 'ours' AND o.value >= 2 AND k.roles & %d AND o.d = (SELECT MAX(d) FROM %i WHERE src = 'live' AND metric = 'ours' AND kw_id = o.kw_id) ORDER BY o.value DESC LIMIT 10", $o, $k, INSIGHTWEB_SI_ROLE_BRAND, $o ) ) : array(); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( $links ) {
		$parts = array();
		foreach ( $links as $l ) {
			/* translators: 1: brand search, 2: number of our links. */
			$parts[] = sprintf( __( '%1$s (%2$d links)', 'insightweb' ), $l->label, (int) $l->value );
		}
		/* translators: %s: brand searches with their link counts. */
		echo '<p>' . esc_html( sprintf( __( 'Sitelinks in the last live check: %s.', 'insightweb' ), implode( ', ', $parts ) ) ) . '</p>';
	}
	echo '<p class="description">' . esc_html__( 'AI referrals have their own box. Sitelinks come from the monthly live check (Check list tab); unlinked mentions come in a later phase.', 'insightweb' ) . '</p>';
}

/** Overview box: sessions from AI assistants, by source and by landing page. */
function insightweb_si_box_ai(): void {
	global $wpdb;
	if ( ! insightweb_si_ready() ) {
		echo '<p>' . esc_html__( 'Nothing yet.', 'insightweb' ) . '</p>';
		return;
	}
	$o     = insightweb_si_table( 'obs' );
	$since = ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( '-28 days' )->format( 'Y-m-d' );
	$skip  = insightweb_si_ga4_skip_sql(); // The GA4 test day is left out here too, as in the other GA4 boxes.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- fixed dates only ($skip: insightweb_si_ga4_skip_sql(), esc_sql'd constant dates).
	$by_src  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT txt, SUM(value) n FROM %i WHERE src = 'ga4' AND metric = 'ai' AND period = 'day' AND d >= %s{$skip} GROUP BY txt ORDER BY n DESC", $o, $since ) );
	$by_page = (array) $wpdb->get_results( $wpdb->prepare( "SELECT page, SUM(value) n FROM %i WHERE src = 'ga4' AND metric = 'ai' AND period = 'day' AND d >= %s{$skip} GROUP BY page ORDER BY n DESC LIMIT 10", $o, $since ) );
	// phpcs:enable
	if ( ! $by_src ) {
		echo '<p>' . esc_html__( 'No AI referrals recorded yet (GA4 runs daily at 07:20, site time).', 'insightweb' ) . '</p>';
		return;
	}
	$by_src = insightweb_si_ref_merge( $by_src, array( 'n' ) ); // One row per site: "ig" and l.instagram.com are both Instagram.
	usort( $by_src, fn( $a, $b ) => (float) $b->n <=> (float) $a->n );
	$parts = array();
	foreach ( $by_src as $r ) {
		$parts[] = insightweb_si_ref_html( (string) $r->txt ) . ': ' . esc_html( number_format_i18n( (int) $r->n ) );
	}
	echo '<p>' . implode( ' · ', $parts ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Landing page', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Sessions', 'insightweb' ) . '</th></tr></thead><tbody>';
	foreach ( $by_page as $r ) {
		echo '<tr><td><a href="' . esc_url( home_url( $r->page ) ) . '" target="_blank" rel="noopener">' . esc_html( $r->page ) . '</a></td><td>' . esc_html( number_format_i18n( (int) $r->n ) ) . '</td></tr>';
	}
	echo '</tbody></table>';
	echo '<p class="insightweb-actions">' . insightweb_btn( __( 'View all', 'insightweb' ), 'arrow-right', array( 'href' => insightweb_si_url( 'pages' ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}

/** Overview box: every referring site and social source, 28 days and 3 months (owner, 31 Oct 2026). */
function insightweb_si_box_referrers(): void {
	global $wpdb;
	if ( ! insightweb_si_ready() ) {
		echo '<p>' . esc_html__( 'Nothing yet.', 'insightweb' ) . '</p>';
		return;
	}
	$o     = insightweb_si_table( 'obs' );
	$today = new DateTimeImmutable( 'today', wp_timezone() );
	$d28   = $today->modify( '-28 days' )->format( 'Y-m-d' );
	$keep  = insightweb_si_keep_days();
	$d90   = $today->modify( "-{$keep} days" )->format( 'Y-m-d' ); // Daily rows are kept this long.
	$skip  = insightweb_si_ga4_skip_sql();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- fixed dates only ($skip: insightweb_si_ga4_skip_sql(), esc_sql'd constant dates).
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT txt, SUM(IF(metric = 'ref' AND d >= %s, value, 0)) s28, SUM(IF(metric = 'ref_eng' AND d >= %s, value, 0)) e28, SUM(IF(metric = 'ref_key' AND d >= %s, value, 0)) k28, SUM(IF(metric = 'ref', value, 0)) s90, MIN(d) since FROM %i WHERE src = 'ga4' AND metric IN ('ref', 'ref_eng', 'ref_key') AND period = 'day' AND d >= %s{$skip} GROUP BY txt", $d28, $d28, $d28, $o, $d90 ) );
	// One row per site ("ig" and l.instagram.com are both Instagram), then the top 20.
	$rows = insightweb_si_ref_merge( $rows, array( 's28', 'e28', 'k28', 's90' ) );
	usort( $rows, fn( $a, $b ) => array( (float) $b->s28, (float) $b->s90 ) <=> array( (float) $a->s28, (float) $a->s90 ) );
	$rows = array_slice( $rows, 0, 10 ); // ten rows (owner, 28 Nov 2026)
	// Declared campaign events per site, from the 28-day campaign rows (every campaign), merged the same way.
	$cfg  = insightweb_si_campaign_events();
	$cr   = (array) ( $cfg['roles'] ?? array() );
	$objs = array();
	if ( $cfg ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$obj = (array) $wpdb->get_results( $wpdb->prepare( "SELECT txt, SUM(IF(metric = 'camp_sent', value, 0)) sent, SUM(IF(metric = 'camp_conf', value, 0)) conf FROM %i WHERE src = 'ga4' AND period = '28d' AND metric IN ('camp_sent', 'camp_conf') GROUP BY txt", $o ) );
		foreach ( insightweb_si_ref_merge( $obj, array( 'sent', 'conf' ) ) as $m ) {
			$objs[ strtolower( (string) $m->label ) ] = $m;
		}
	}
	if ( ! $rows ) {
		echo '<p>' . esc_html__( 'No referrals recorded yet (GA4 runs daily at 07:20, site time).', 'insightweb' ) . '</p>';
	} else {
		$since = min( wp_list_pluck( $rows, 'since' ) );
		echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Source', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Sessions (28 days)', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Engaged', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'All key events', 'insightweb' ) . '</th>' . insightweb_si_camp_th( $cr, array( 'sent', 'confirmed' ) ) . '<th scope="col">' . esc_html( sprintf( /* translators: %d: days. */ __( 'Sessions (%d days)', 'insightweb' ), $keep ) ) . '</th></tr></thead><tbody>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each part is escaped where it is built.
		foreach ( $rows as $r ) {
			$m = $objs[ strtolower( insightweb_si_referrer_label( (string) $r->txt ) ) ] ?? null;
			echo '<tr><td>' . insightweb_si_ref_html( (string) $r->txt ) . '</td><td>' . esc_html( number_format_i18n( (int) $r->s28 ) ) . '</td><td>' . esc_html( number_format_i18n( (int) $r->e28 ) ) . '</td><td>' . esc_html( number_format_i18n( (int) $r->k28 ) ) . '</td>' . ( isset( $cr['sent'] ) ? '<td>' . esc_html( $m ? number_format_i18n( (int) $m->sent ) : '–' ) . '</td>' : '' ) . ( isset( $cr['confirmed'] ) ? '<td>' . esc_html( $m ? number_format_i18n( (int) $m->conf ) : '–' ) . '</td>' : '' ) . '<td>' . esc_html( number_format_i18n( (int) $r->s90 ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- insightweb_si_ref_html() escapes.
		}
		echo '</tbody></table>';
		echo '<p class="insightweb-actions">' . insightweb_btn( __( 'View all', 'insightweb' ), 'arrow-right', array( 'href' => insightweb_si_url( 'pages' ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		/* translators: %s: first date with referral figures. */
		echo '<p class="description">' . esc_html( sprintf( __( 'Figures from %s.', 'insightweb' ), wp_date( get_option( 'date_format' ), strtotime( $since ) ) ) ) . '</p>';
	}
	echo '<p class="description">' . esc_html__( 'Referral and social sessions by source (GA4 channels Referral, Organic Social and Paid Social, plus common social sources).', 'insightweb' ) . '</p>';
	$skipped = insightweb_si_ga4_skip_days();
	if ( $skipped ) {
		/* translators: %s: list of dates left out of the figures. */
		echo '<p class="description">' . esc_html( sprintf( __( 'Left out of these figures: %s.', 'insightweb' ), implode( ', ', array_map( fn( $d ) => wp_date( get_option( 'date_format' ), strtotime( $d ) ), $skipped ) ) ) ) . '</p>';
	}
	foreach ( insightweb_si_ga4_notes() as $note ) {
		echo '<p class="description">' . esc_html( $note ) . '</p>';
	}
	if ( ! empty( $cfg['notes']['referrers'] ) ) {
		echo '<p class="description">' . esc_html( $cfg['notes']['referrers'] ) . '</p>';
	}
}

/**
 * Column headings (th) for the declared campaign roles, in the order given.
 *
 * @param array    $roles Declared roles, as insightweb_si_campaign_events()['roles'].
 * @param string[] $want  Role keys.
 */
function insightweb_si_camp_th( array $roles, array $want ): string {
	$out = '';
	foreach ( $want as $k ) {
		if ( isset( $roles[ $k ] ) ) {
			$out .= '<th scope="col">' . esc_html( $roles[ $k ]['label'] ) . '</th>';
		}
	}
	return $out;
}

/**
 * Slug of the published campaign a site path leads to (the campaign page, an address under it, or a short link or old
 * address that redirects there), or ''.
 *
 * @param string $path  Site path.
 * @param array  $slugs Published campaign slug => title.
 */
function insightweb_si_campaign_of( string $path, array $slugs ): string {
	static $seen = array();
	$prefix      = (string) ( insightweb_si_campaign_events()['path_prefix'] ?? '' );
	if ( '' === $prefix ) {
		return '';
	}
	if ( ! isset( $seen[ $prefix . $path ] ) ) {
		$seen[ $prefix . $path ] = '';
		foreach ( array( $path, insightweb_si_final_path( $path ) ) as $p ) {
			if ( 0 === strpos( $p, $prefix ) && preg_match( '#^' . preg_quote( $prefix, '#' ) . '([^/]+)#', $p, $m ) && isset( $slugs[ $m[1] ] ) ) {
				$seen[ $prefix . $path ] = $m[1];
				break;
			}
		}
	}
	return $seen[ $prefix . $path ];
}

/**
 * Rate (confirmed ÷ sent) per source and per day, for each campaign with declared "sent" events in the window; the
 * labels and events are the site's own (insightweb_campaign_events). Sources: the 10 with the most sent.
 *
 * @param array    $camp  The 28-day campaign rows (page, txt = source, metric, value).
 * @param array    $slugs Campaign slug => title.
 * @param callable $rate  fn( sent, conf ): string.
 */
function insightweb_si_box_campaigns_rates( array $camp, array $slugs, callable $rate ): void {
	$cfg = insightweb_si_campaign_events();
	$cr  = (array) ( $cfg['roles'] ?? array() );
	if ( ! isset( $cr['sent'], $cr['confirmed'] ) ) {
		return; // The rate needs both events.
	}
	$by = array();
	foreach ( $camp as $r ) {
		$slug = insightweb_si_campaign_of( (string) $r->page, $slugs );
		if ( '' !== $slug && in_array( $r->metric, array( 'camp_sent', 'camp_conf' ), true ) ) {
			$by[ $slug ][ (string) $r->txt ][ $r->metric ] = ( $by[ $slug ][ (string) $r->txt ][ $r->metric ] ?? 0 ) + (float) $r->value;
		}
	}
	$days = (array) ( insightweb_si_runs()['ga4']['info']['camp']['days'] ?? array() );
	$num  = fn( $v ) => number_format_i18n( (int) round( (float) $v ) );
	foreach ( $by as $slug => $srcs ) {
		uasort( $srcs, fn( $a, $b ) => ( $b['camp_sent'] ?? 0 ) <=> ( $a['camp_sent'] ?? 0 ) );
		$srcs = array_filter( $srcs, fn( $v ) => ( $v['camp_sent'] ?? 0 ) > 0 );
		if ( ! $srcs ) {
			continue;
		}
		/* translators: 1: rate heading, 2: campaign title. */
		echo '<h3>' . esc_html( sprintf( __( '%1$s by source: %2$s', 'insightweb' ), $cfg['rate_label'], $slugs[ $slug ] ) ) . '</h3>';
		echo '<table class="widefat fixed striped"><thead><tr><th scope="col">' . esc_html__( 'Source', 'insightweb' ) . '</th>' . insightweb_si_camp_th( $cr, array( 'sent', 'confirmed' ) ) . '<th scope="col">' . esc_html( $cfg['rate_label'] ) . '</th></tr></thead><tbody>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each part is escaped where it is built.
		foreach ( array_slice( $srcs, 0, 10, true ) as $src => $v ) {
			echo '<tr><td>' . esc_html( $src ) . '</td><td>' . esc_html( $num( $v['camp_sent'] ?? 0 ) ) . '</td><td>' . esc_html( $num( $v['camp_conf'] ?? 0 ) ) . '</td><td>' . esc_html( $rate( (float) ( $v['camp_sent'] ?? 0 ), (float) ( $v['camp_conf'] ?? 0 ) ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		$daily = array();
		foreach ( $days as $path => $rows ) {
			if ( insightweb_si_campaign_of( (string) $path, $slugs ) !== $slug ) {
				continue;
			}
			foreach ( (array) $rows as $d => $m ) {
				$daily[ $d ]['s'] = ( $daily[ $d ]['s'] ?? 0 ) + (int) ( $m['camp_sent'] ?? 0 );
				$daily[ $d ]['c'] = ( $daily[ $d ]['c'] ?? 0 ) + (int) ( $m['camp_conf'] ?? 0 );
			}
		}
		$daily = array_filter( $daily, fn( $v ) => $v['s'] > 0 );
		if ( ! $daily ) {
			continue; // Daily figures arrive with the next GA4 run.
		}
		krsort( $daily );
		/* translators: 1: rate heading, 2: campaign title. */
		echo '<h3>' . esc_html( sprintf( __( '%1$s by day: %2$s', 'insightweb' ), $cfg['rate_label'], $slugs[ $slug ] ) ) . '</h3>';
		echo '<table class="widefat fixed striped"><thead><tr><th scope="col">' . esc_html__( 'Day', 'insightweb' ) . '</th>' . insightweb_si_camp_th( $cr, array( 'sent', 'confirmed' ) ) . '<th scope="col">' . esc_html( $cfg['rate_label'] ) . '</th></tr></thead><tbody>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each part is escaped where it is built.
		foreach ( $daily as $d => $v ) {
			$ts = strtotime( (string) $d );
			echo '<tr><td>' . esc_html( $ts ? wp_date( get_option( 'date_format' ), $ts ) : (string) $d ) . '</td><td>' . esc_html( $num( $v['s'] ) ) . '</td><td>' . esc_html( $num( $v['c'] ) ) . '</td><td>' . esc_html( $rate( (float) $v['s'], (float) $v['c'] ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
	if ( $by && ! empty( $cfg['notes']['detail'] ) ) {
		echo '<p class="description">' . esc_html( $cfg['notes']['detail'] ) . '</p>';
	}
}

/**
 * Overview box: what X, all social sources and all sources bring to each campaign (owner, 2 Nov 2026). Landed sessions
 * and key events come from the daily referral rows (ref, ref_key); viewed sessions and the declared events from
 * the 28-day campaign rows (camp_view, camp_sent, camp_conf).
 */
function insightweb_si_box_campaigns(): void {
	global $wpdb;
	if ( ! insightweb_si_ready() ) {
		echo '<p>' . esc_html__( 'Nothing yet.', 'insightweb' ) . '</p>';
		return;
	}
	$cfg = insightweb_si_campaign_events();
	if ( ! $cfg ) {
		return; // No campaign events declared: nothing to show.
	}
	$cr = (array) $cfg['roles'];
	if ( '' === insightweb_type( 'campaign' ) ) { // this site has no campaign content type
		echo '<p>' . esc_html__( 'No published campaigns.', 'insightweb' ) . '</p>';
		return;
	}
	$slugs = array();
	foreach ( get_posts(
		array(
			'post_type'      => insightweb_type( 'campaign' ),
			'post_status'    => 'publish',
			'posts_per_page' => 100,
			'orderby'        => 'date',
			'order'          => 'DESC',
		)
	) as $post ) {
		$slugs[ $post->post_name ] = get_the_title( $post );
	}
	if ( ! $slugs ) {
		echo '<p>' . esc_html__( 'No published campaigns.', 'insightweb' ) . '</p>';
		return;
	}
	$o    = insightweb_si_table( 'obs' );
	$skip = insightweb_si_ga4_skip_sql();
	// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- fixed conditions only ($skip: insightweb_si_ga4_skip_sql(), esc_sql'd constant dates).
	$camp = (array) $wpdb->get_results( $wpdb->prepare( "SELECT page, txt, metric, value, d FROM %i WHERE src = 'ga4' AND period = '28d' AND metric IN ('camp_view', 'camp_sent', 'camp_conf')", $o ) );
	// The same 28 days as the campaign rows (to yesterday until they arrive).
	$end   = $camp ? (string) $camp[0]->d : ( new DateTimeImmutable( 'yesterday', wp_timezone() ) )->format( 'Y-m-d' );
	$start = ( new DateTimeImmutable( $end, wp_timezone() ) )->modify( '-27 days' )->format( 'Y-m-d' );
	$ref   = (array) $wpdb->get_results( $wpdb->prepare( "SELECT page, txt, metric, SUM(value) value, MIN(d) since FROM %i WHERE src = 'ga4' AND period = 'day' AND metric IN ('ref', 'ref_key') AND d >= %s AND d <= %s{$skip} GROUP BY page, txt, metric", $o, $start, $end ) );
	// phpcs:enable
	$x      = array_map( 'strtolower', insightweb_si_x_sources() );
	$social = array_map( 'strtolower', insightweb_si_social_sources() );
	$cols   = array(
		'ref'       => 'landed',
		'ref_key'   => 'key',
		'camp_view' => 'viewed',
		'camp_sent' => 'sent',
		'camp_conf' => 'conf',
	);
	$t      = array();
	$since  = '';
	foreach ( array_merge( $ref, $camp ) as $r ) {
		$slug = insightweb_si_campaign_of( (string) $r->page, $slugs );
		if ( '' === $slug ) {
			continue;
		}
		$col     = $cols[ $r->metric ];
		$buckets = array( 'all' );
		if ( in_array( $r->txt, $social, true ) ) {
			$buckets[] = 'social';
		}
		if ( in_array( $r->txt, $x, true ) ) {
			$buckets[] = 'x';
		}
		foreach ( $buckets as $b ) {
			$t[ $slug ][ $b ][ $col ] = ( $t[ $slug ][ $b ][ $col ] ?? 0 ) + (float) $r->value;
		}
		if ( isset( $r->since ) && ( '' === $since || $r->since < $since ) ) {
			$since = (string) $r->since;
		}
	}
	if ( ! $t ) {
		echo '<p>' . esc_html__( 'No visits to these pages recorded yet (GA4 runs daily at 07:20, site time).', 'insightweb' ) . '</p>';
		return;
	}
	uasort( $t, fn( $a, $b ) => ( ( $b['all']['viewed'] ?? 0 ) <=> ( $a['all']['viewed'] ?? 0 ) ) ?: ( ( $b['all']['landed'] ?? 0 ) <=> ( $a['all']['landed'] ?? 0 ) ) );
	$rows = array(
		'x'      => __( 'X', 'insightweb' ),
		'social' => __( 'All social', 'insightweb' ),
		'all'    => __( 'All sources', 'insightweb' ),
	);
	$num  = fn( $v ) => null === $v ? '–' : number_format_i18n( (int) round( (float) $v ) );
	$rates = isset( $cr['sent'], $cr['confirmed'] );
	echo '<table class="widefat fixed striped"><thead><tr><th scope="col">' . esc_html__( 'Campaign', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'From', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Sessions (landed)', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Key events', 'insightweb' ) . '</th>' . insightweb_si_camp_th( $cr, array( 'view', 'sent', 'confirmed' ) ) . ( $rates ? '<th scope="col">' . esc_html( $cfg['rate_label'] ) . '</th>' : '' ) . '</tr></thead><tbody>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each part is escaped where it is built.
	$rate = fn( $sent, $conf ) => $sent > 0 ? number_format_i18n( 100 * $conf / $sent, 0 ) . '%' : '–';
	foreach ( $t as $slug => $b ) {
		$first = true;
		foreach ( $rows as $key => $label ) {
			$v    = $b[ $key ] ?? array();
			$cell = $first ? '<a href="' . esc_url( home_url( $cfg['path_prefix'] . $slug . '/' ) ) . '" target="_blank" rel="noopener">' . esc_html( $slugs[ $slug ] ) . '</a>' : '';
			$all  = 'all' === $key; // Landed sessions and key events are stored for referral and social sources only.
			echo '<tr><td>' . $cell . '</td><td>' . esc_html( $label ) . '</td><td>' . esc_html( $all ? '–' : $num( $v['landed'] ?? 0 ) ) . '</td><td>' . esc_html( $all ? '–' : $num( $v['key'] ?? 0 ) ) . '</td>' . ( isset( $cr['view'] ) ? '<td>' . esc_html( $camp ? $num( $v['viewed'] ?? 0 ) : '–' ) . '</td>' : '' ) . ( isset( $cr['sent'] ) ? '<td>' . esc_html( $camp ? $num( $v['sent'] ?? 0 ) : '–' ) . '</td>' : '' ) . ( isset( $cr['confirmed'] ) ? '<td>' . esc_html( $camp ? $num( $v['conf'] ?? 0 ) : '–' ) . '</td>' : '' ) . ( $rates ? '<td>' . esc_html( $camp ? $rate( (float) ( $v['sent'] ?? 0 ), (float) ( $v['conf'] ?? 0 ) ) : '–' ) . '</td>' : '' ) . '</tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $cell is escaped above.
			$first = false;
		}
	}
	echo '</tbody></table>';
	insightweb_si_box_campaigns_rates( $camp, $slugs, $rate );
	$from = $since && $since > $start ? $since : $start;
	/* translators: 1: first day, 2: last day. */
	echo '<p class="description">' . esc_html( sprintf( __( '%1$s to %2$s. X: t.co, x.com and twitter.com. All social includes X.', 'insightweb' ), wp_date( get_option( 'date_format' ), strtotime( $from ) ), wp_date( get_option( 'date_format' ), strtotime( $end ) ) ) ) . '</p>';
	echo '<p class="description">' . esc_html__( 'Sessions (landed) and key events: sessions that started on the campaign page or a short link to it, from referral and social sources (direct, search and email visits are not in these rows). Key events count every GA4 key event in those sessions.', 'insightweb' ) . '</p>';
	if ( ! $camp ) {
		echo '<p class="description">' . esc_html__( 'The declared campaign events arrive with the next GA4 run (daily at 07:20, site time).', 'insightweb' ) . '</p>';
	}
	if ( ! empty( $cfg['notes']['campaigns'] ) ) {
		echo '<p class="description">' . esc_html( $cfg['notes']['campaigns'] ) . '</p>';
	}
}

/**
 * Whether a site path opens a published post, page or listing now (no request is made: WordPress's own URL lookup).
 *
 * @param string $path Site path.
 */
function insightweb_si_path_loads( string $path ): bool {
	if ( '' === $path || '/' !== $path[0] || preg_match( '/[^\x21-\x7e]|%[0-9a-f]{2}/i', $path ) ) {
		return false; // Spaces, invisible characters and encoded fragments (%23) never match a page.
	}
	$id = url_to_postid( home_url( $path ) );
	return $id > 0 && 'publish' === get_post_status( $id );
}

/** Overview box: the 20 paths with the most 404_view events in the stored 28-day window, and where each goes now. */
function insightweb_si_box_nf(): void {
	global $wpdb;
	if ( ! insightweb_si_ready() ) {
		echo '<p>' . esc_html__( 'Nothing yet.', 'insightweb' ) . '</p>';
		return;
	}
	$o = insightweb_si_table( 'obs' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT txt, value, d FROM %i WHERE src = 'ga4' AND metric = 'nf' AND period = '28d' ORDER BY value DESC, txt LIMIT 22", $o ) );
	$rows = array_slice( array_values( array_filter( $rows, fn( $r ) => ! insightweb_si_nf_is_test( (string) $r->txt ) ) ), 0, 20 ); // test addresses stored before 12 Nov
	if ( ! $rows ) {
		echo '<p>' . esc_html__( 'No 404s recorded yet (GA4 runs daily at 07:20, site time).', 'insightweb' ) . '</p>';
		return;
	}
	echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Path', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Views', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Status', 'insightweb' ) . '</th></tr></thead><tbody>';
	foreach ( $rows as $r ) {
		$to = insightweb_si_final_path( (string) $r->txt );
		if ( untrailingslashit( $to ) !== untrailingslashit( (string) $r->txt ) ) {
			/* translators: %s: path the redirect ends at. */
			$status = sprintf( esc_html__( 'Redirects to %s', 'insightweb' ), '<a href="' . esc_url( home_url( $to ) ) . '" target="_blank" rel="noopener">' . esc_html( $to ) . '</a>' );
		} elseif ( insightweb_si_path_loads( (string) $r->txt ) ) {
			$status = esc_html__( 'Loads now (the 404s were earlier)', 'insightweb' );
		} else {
			$status = esc_html__( 'Still 404', 'insightweb' );
		}
		echo '<tr><td>' . esc_html( $r->txt ) . '</td><td>' . esc_html( number_format_i18n( (int) $r->value ) ) . '</td><td>' . $status . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}
	echo '</tbody></table>';
	$info = insightweb_si_runs()['ga4']['info']['nf'] ?? array();
	$dim  = 'pagePath' === ( $info['dim'] ?? '' ) ? __( 'page path (some events in the window were sent before the "path" dimension was registered; on a 404 page it is the same address)', 'insightweb' ) : __( 'the event\'s path parameter', 'insightweb' );
	/* translators: 1: last day of the window, 2: what the path comes from. */
	echo '<p class="description">' . esc_html( sprintf( __( '404_view events in the 28 days to %1$s, by %2$s. Skipped days and test addresses (/no-such-page/ and /no-such-page-xyz/) are left out. Status follows Rank Math redirects (exact and regex) and old slugs; "Loads now" means the address opens a published page today (the 404s came before it existed or during an update); "Still 404" means neither, not that the address was checked again.', 'insightweb' ), wp_date( get_option( 'date_format' ), strtotime( (string) $rows[0]->d ) ), $dim ) ) . '</p>';
}

/** Overview box: content gaps (the keyword map's demand gaps and every P2 keyword), with the suggested page type. */
function insightweb_si_box_gaps(): void {
	$gaps = insightweb_si_searches_gaps();
	if ( ! $gaps ) {
		echo '<p>' . esc_html__( 'Nothing yet.', 'insightweb' ) . '</p>';
		return;
	}
	echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Gap', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Searches', 'insightweb' ) . '</th></tr></thead><tbody>';
	foreach ( $gaps as $g ) {
		echo '<tr><td>' . esc_html( $g[0] ) . '</td><td>' . esc_html( $g[1] ) . '</td></tr>';
	}
	echo '</tbody></table>';
}

/** Overview box: what people search on the site (WordPress search, Directory, GA4 site search), counts only. */
function insightweb_si_box_site_search(): void {
	$rows = insightweb_si_site_searches( 28, 15 );
	if ( ! $rows ) {
		echo '<p>' . esc_html__( 'Nothing yet: searches are counted from today.', 'insightweb' ) . '</p>';
		return;
	}
	$where = array(
		'wp'       => __( 'Site search (WordPress or GA4, the higher count)', 'insightweb' ),
		'dir-q'    => __( 'Directory search', 'insightweb' ),
		'dir-pin'  => __( 'Directory postal code', 'insightweb' ),
		'dir-near' => __( 'Near me (district found)', 'insightweb' ),
	);
	$where = (array) apply_filters( 'insightweb_si_search_places', $where ); // a site names the postal code its own way
	echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Term', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Where', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Searches', 'insightweb' ) . '</th></tr></thead><tbody>';
	foreach ( $rows as $r ) {
		echo '<tr><td>' . esc_html( $r->txt ) . '</td><td>' . esc_html( $where[ $r->metric ] ?? $r->metric ) . '</td><td>' . esc_html( number_format_i18n( (int) $r->n ) ) . '</td></tr>';
	}
	echo '</tbody></table>';
	echo '<p class="description">' . esc_html__( 'Minimum counts: a search answered from the page cache never reaches WordPress, so it is not counted (mostly Directory searches; WordPress search results are normally not cached). Daily counts per term only: no IP address, user or session is stored, and terms that look like emails or phone numbers are dropped.', 'insightweb' ) . '</p>';
}

/**
 * A Clarity share as "12.5%", or a dash when missing.
 *
 * @param mixed $v Per cent.
 */
function insightweb_si_clarity_pct( $v ): string {
	return is_numeric( $v ) ? number_format_i18n( (float) $v, 1 ) . '%' : '–';
}

/**
 * A Clarity time as "34 s", or a dash when missing.
 *
 * @param mixed $v Seconds.
 */
function insightweb_si_clarity_secs( $v ): string {
	/* translators: %s: seconds. */
	return is_numeric( $v ) ? sprintf( __( '%s s', 'insightweb' ), number_format_i18n( round( (float) $v ) ) ) : '–';
}

/**
 * Pages per session with one decimal, or a dash when missing.
 *
 * @param mixed $v Pages per session.
 */
function insightweb_si_clarity_num( $v ): string {
	return is_numeric( $v ) ? number_format_i18n( (float) $v, 1 ) : '–';
}

/**
 * Sessions by device as "Mobile / PC / Tablet" figures, e.g. "120 / 80 / 3".
 *
 * @param mixed $devices device => sessions.
 */
function insightweb_si_clarity_devices_txt( $devices ): string {
	$by = array_change_key_case( (array) $devices, CASE_LOWER );
	$n  = array();
	foreach ( array( 'mobile', 'pc', 'tablet' ) as $d ) {
		$n[] = number_format_i18n( (int) ( $by[ $d ] ?? 0 ) );
	}
	return implode( ' / ', $n );
}

/** The line shown when Clarity has nothing to show: no token, or no data yet. */
function insightweb_si_clarity_empty_line(): string {
	if ( ! function_exists( 'insightweb_si_clarity_on' ) || ! insightweb_si_clarity_on() ) {
		return __( 'No Clarity token: add it under Settings → Keys.', 'insightweb' );
	}
	return __( 'No Clarity data yet; it imports daily at 06:30.', 'insightweb' );
}

/** Overview box: Clarity totals for 28 days (clarity.php), linked to the Clarity tab. */
function insightweb_si_box_clarity(): void {
	$s = function_exists( 'insightweb_si_clarity_summary' ) && function_exists( 'insightweb_si_clarity_on' ) && insightweb_si_clarity_on() ? (array) insightweb_si_clarity_summary( 28 ) : array();
	if ( empty( $s['days'] ) ) {
		return; // Owner, 28 Nov 2026: no card without a value; the Clarity tab and Settings say what is missing.
	}
	$flagged = '<a href="' . esc_url( add_query_arg( 'view', 'flagged', insightweb_si_url( 'clarity' ) ) ) . '">' . esc_html( number_format_i18n( (int) ( $s['flagged'] ?? 0 ) ) ) . '</a>';
	$rows    = array(
		__( 'Sessions', 'insightweb' )                      => esc_html( number_format_i18n( (int) ( $s['sessions'] ?? 0 ) ) ),
		__( 'Pages per session', 'insightweb' )             => esc_html( insightweb_si_clarity_num( $s['pps'] ?? null ) ),
		__( 'Scroll depth', 'insightweb' )                  => esc_html( insightweb_si_clarity_pct( $s['scroll'] ?? null ) ),
		__( 'Active time', 'insightweb' )                   => esc_html( insightweb_si_clarity_secs( $s['active'] ?? null ) ),
		__( 'Dead clicks', 'insightweb' )                   => esc_html( insightweb_si_clarity_pct( $s['dead'] ?? null ) ),
		__( 'Rage clicks', 'insightweb' )                   => esc_html( insightweb_si_clarity_pct( $s['rage'] ?? null ) ),
		__( 'Quick backs', 'insightweb' )                   => esc_html( insightweb_si_clarity_pct( $s['quickback'] ?? null ) ),
		__( 'Excessive scrolling', 'insightweb' )           => esc_html( insightweb_si_clarity_pct( $s['xscroll'] ?? null ) ),
		__( 'Script errors', 'insightweb' )                 => esc_html( insightweb_si_clarity_pct( $s['jserror'] ?? null ) ),
		__( 'Pages flagged (3+ days)', 'insightweb' )       => $flagged,
		__( 'Mobile / PC / Tablet sessions', 'insightweb' ) => esc_html( insightweb_si_clarity_devices_txt( $s['devices'] ?? array() ) ),
	);
	echo '<table class="widefat striped"><tbody>';
	foreach ( $rows as $label => $value ) {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . $value . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}
	echo '</tbody></table>';
	$days = (int) $s['days'];
	/* translators: %s: number of days. */
	$line = sprintf( _n( '%s day of data', '%s days of data', $days, 'insightweb' ), number_format_i18n( $days ) );
	if ( ! empty( $s['last'] ) ) {
		/* translators: %s: date. */
		$line .= ' · ' . sprintf( __( 'last day %s', 'insightweb' ), mysql2date( 'j M Y', (string) $s['last'] ) );
	}
	echo '<p class="description">' . esc_html( $line ) . '</p>';
	echo '<p class="insightweb-actions">' . insightweb_btn( __( 'Clarity', 'insightweb' ), 'arrow-right', array( 'href' => insightweb_si_url( 'clarity' ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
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
		require_once __DIR__ . '/class-insightweb-clarity-table.php';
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

/**
 * Settings tab rows: schedule, seed, run now, imports, delete data (the keys have their own section, insightweb-keys.php). The Settings screen saves the numbers
 * itself.
 */
function insightweb_si_settings_tab(): void {
	$seeded = (int) get_option( 'insightweb_seeded' );
	do_action( 'insightweb_si_settings_notices' );
	ob_start();
	echo '<table class="form-table" role="presentation"><tbody>';
	// The Schedule is a table built from the job registry and the real cron events (insightweb-jobs.php).
	echo '<tr><th scope="row">' . esc_html__( 'Schedule', 'insightweb' ) . '</th><td>' . insightweb_jobs_html() . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built.
	echo '<tr><th scope="row">' . esc_html__( 'Keyword map seed', 'insightweb' ) . '</th><td><p>';
	echo $seeded
		/* translators: %s: date. */
		? esc_html( sprintf( __( 'Seeded once on %s from the keyword map seed. The table here is the source of truth now.', 'insightweb' ), wp_date( 'j M Y, H:i', $seeded ) ) )
		: esc_html( function_exists( 'insightweb_si_seed_data' ) && insightweb_si_seed_data() ? __( 'Not seeded yet: the first run seeds it.', 'insightweb' ) : __( 'No keyword map seed is bundled. Keywords are added from Search Console, Rank Math and the Keywords tab.', 'insightweb' ) );
	echo '</p></td></tr>';
	echo '<tr><th scope="row">' . esc_html__( 'Action list', 'insightweb' ) . '</th><td>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="insightweb_run">';
	wp_nonce_field( 'insightweb_run' );
	$action_rows = array(
		array(
			'title'  => __( 'Daily Update', 'insightweb' ),
			'desc'   => __( 'Fetches Search Console (4–15 days), keyword roles from Rank Math, Discover and Google News.', 'insightweb' ),
			'status' => __( 'Daily at 07:10 (site time)', 'insightweb' ),
			'icon'   => '⟳',
			'button' => insightweb_btn( __( 'Run daily update', 'insightweb' ), 'play', array( 'type' => 'submit', 'name' => 'what', 'value' => 'daily', 'variant' => 'primary', 'size' => 'sm' ) ),
			'brand'  => 'search-console',
		),
		array(
			'title'  => sprintf( /* translators: %d: days. */ __( '%d-Day Rollup', 'insightweb' ), insightweb_si_keep_days() ),
			'desc'   => __( 'Rolls up older daily figures into monthly totals.', 'insightweb' ),
			'status' => __( 'Daily at 23:30 (site time)', 'insightweb' ),
			'icon'   => '📊',
			'button' => insightweb_btn( __( 'Run rollup', 'insightweb' ), 'play', array( 'type' => 'submit', 'name' => 'what', 'value' => 'rollup', 'size' => 'sm' ) ),
			'util'   => 'database',
		),
		array(
			'title'  => __( 'Google Analytics 4', 'insightweb' ),
			'desc'   => __( 'Fetches site search, AI referrals, referral & social sources, and any campaign events the site declares.', 'insightweb' ),
			'status' => __( 'Daily at 07:20 (site time)', 'insightweb' ),
			'icon'   => '📈',
			'button' => insightweb_btn( __( 'Run GA4', 'insightweb' ), 'play', array( 'type' => 'submit', 'name' => 'what', 'value' => 'ga4', 'size' => 'sm' ) ),
			'brand'  => 'ga4',
		),
		array(
			'title'  => __( 'PageSpeed Insights', 'insightweb' ),
			'desc'   => __( 'Lab scores and Chrome users Core Web Vitals for key pages.', 'insightweb' ),
			'status' => __( 'Sundays at 06:00 (site time)', 'insightweb' ),
			'icon'   => '⚡',
			'button' => insightweb_btn( __( 'Start PageSpeed', 'insightweb' ), 'play', array( 'type' => 'submit', 'name' => 'what', 'value' => 'psi', 'size' => 'sm' ) ),
			'brand'  => 'psi',
		),
	);
	if ( insightweb_si_bing_on() ) {
		$action_rows[] = array(
			'title'  => __( 'Bing Webmaster Tools', 'insightweb' ),
			'desc'   => __( 'Crawl figures, backlink discovery and search metrics from Bing.', 'insightweb' ),
			'status' => __( 'Mondays at 06:45 (site time)', 'insightweb' ),
			'icon'   => '🔍',
			'button' => insightweb_btn( __( 'Run Bing', 'insightweb' ), 'play', array( 'type' => 'submit', 'name' => 'what', 'value' => 'bing', 'size' => 'sm' ) ),
			'brand'  => 'bing',
		);
		if ( function_exists( 'insightweb_si_bing_kw_run' ) ) {
			$action_rows[] = array(
				'title'  => __( 'Bing Search Volumes', 'insightweb' ),
				'desc'   => __( 'Monthly keyword volume estimates for top tracked search terms.', 'insightweb' ),
				'status' => __( 'Monthly (2nd at 07:40, site time)', 'insightweb' ),
				'icon'   => '🏷️',
				'button' => insightweb_btn( __( 'Fetch volumes', 'insightweb' ), 'download', array( 'type' => 'submit', 'name' => 'what', 'value' => 'bing_kw', 'size' => 'sm' ) ),
				'brand'  => 'bing',
			);
		}
	}
	if ( insightweb_si_clarity_on() ) {
		$action_rows[] = array(
			'title'  => __( 'Microsoft Clarity', 'insightweb' ),
			'desc'   => __( 'Session replays and click engagement telemetry (uses 2 of 10 daily API calls).', 'insightweb' ),
			'status' => __( 'Daily at 06:30 (site time)', 'insightweb' ),
			'icon'   => '👁',
			'button' => insightweb_btn( __( 'Run Clarity', 'insightweb' ), 'play', array( 'type' => 'submit', 'name' => 'what', 'value' => 'clarity', 'size' => 'sm' ) ),
			'brand'  => 'clarity',
		);
	}
	echo '<ul class="insightweb-rows">';
	foreach ( $action_rows as $row ) {
		$mark = isset( $row['brand'] ) ? insightweb_brand_chip( $row['brand'], $row['title'] ) : '<span class="insightweb-brand" aria-hidden="true">' . insightweb_icon( $row['util'] ?? 'play' ) . '</span>';
		echo '<li class="insightweb-row"><span class="insightweb-row__mark">' . $mark . '</span><div class="insightweb-row__main"><h3 class="insightweb-row__name">' . esc_html( $row['title'] ) . '</h3><p class="insightweb-row__desc" title="' . esc_attr( $row['desc'] ) . '">' . esc_html( $row['desc'] ) . '</p></div><div class="insightweb-row__status"><span class="insightweb-meta">' . insightweb_icon( 'clock' ) . ' ' . esc_html( $row['status'] ) . '</span></div><div class="insightweb-row__actions">' . $row['button'] . '</div></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	echo '</ul>';
	echo '</form>';
	echo '<p class="description">' . esc_html__( 'The daily update can take a minute on the first run (it fetches up to 19 days of Search Console).', 'insightweb' ) . '</p></td></tr>';
	do_action( 'insightweb_si_settings_rows' ); // More rows: imports and paste forms (imports.php).
	echo '<tr><th scope="row"><label for="insightweb-confirm">' . esc_html__( 'Delete Search Insights data', 'insightweb' ) . '</label></th><td>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="insightweb_delete">';
	wp_nonce_field( 'insightweb_delete' );
	echo '<p>' . esc_html__( 'Drops the Search Insights tables and settings. Deactivating or deleting the plugin never does this. Type DELETE to confirm.', 'insightweb' ) . '</p>';
	echo '<input type="text" id="insightweb-confirm" name="confirm" class="regular-text" autocomplete="off"> ';
	echo insightweb_btn( __( 'Delete data', 'insightweb' ), 'delete', array( 'type' => 'submit', 'name' => 'submit', 'value' => '1', 'variant' => 'danger' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form></td></tr>';
	echo '</tbody></table>';
	echo insightweb_settings_sections( (string) ob_get_clean() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every row escapes its own output.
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

/** The lazy-loaded list table class. */
add_action(
	'admin_init',
	function () {
		require_once __DIR__ . '/class-insightweb-keywords-table.php';
	}
);
