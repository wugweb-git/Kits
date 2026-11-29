<?php
/**
 * RankWeb's admin screens: plain, server-rendered WordPress pages. rankweb_ui_page() calls rankweb_native_screen() here:
 * Dashboard (the counts, the tools, the real state of the site's search files), Insights (trends and gaps), Modules,
 * Settings (every tab, saved through rankweb_seo_settings_save()), FAQ, and the working tools (each in its own file).
 * Nothing here needs a script, Rank Math or any sibling plugin.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/rankweb-dash.php'; // the stat cards and bar chart

/** The address of a RankWeb screen. */
function rankweb_native_url( string $page, array $args = array() ): string {
	return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
}

/** The state of the site's search files, as rows: [label, ok (true, false or null for a note), detail]. */
function rankweb_native_diagnostics(): array {
	$rows   = array();
	$owner  = function_exists( 'rankweb_seo_owner' ) ? rankweb_seo_owner() : 'none';
	$other  = function_exists( 'rankweb_other_seo_plugin' ) ? rankweb_other_seo_plugin() : '';
	$labels = array(
		'none'      => __( 'RankWeb prints the page head (description, Open Graph, Twitter, robots, structured data).', 'rankweb' ),
		'rank_math' => __( 'Rank Math prints the page head; RankWeb adds its own tools to it.', 'rankweb' ),
		'other'     => sprintf( /* translators: %s: plugin name */ __( '%s prints the page head; RankWeb leaves it alone.', 'rankweb' ), '' !== $other ? $other : __( 'Another SEO plugin', 'rankweb' ) ),
	);
	$rows[] = array( __( 'Who prints the page head', 'rankweb' ), true, $labels[ $owner ] ?? $owner );
	$rows[] = array( __( 'Search engine visibility', 'rankweb' ), (bool) get_option( 'blog_public' ), get_option( 'blog_public' ) ? __( 'The site asks search engines to index it.', 'rankweb' ) : __( 'Settings → Reading asks search engines NOT to index this site. Nothing else here will matter until that is off.', 'rankweb' ) );
	$pretty = '' !== (string) get_option( 'permalink_structure' );
	$rows[] = array( __( 'Permalinks', 'rankweb' ), $pretty, $pretty ? __( 'Readable addresses are on.', 'rankweb' ) : __( 'Plain permalinks: the sitemap and canonical addresses are less useful. Use Settings → Permalinks.', 'rankweb' ) );
	$sitemaps = function_exists( 'wp_sitemaps_get_server' ) && wp_sitemaps_get_server()->sitemaps_enabled();
	if ( 'rank_math' === $owner ) {
		$rows[] = array( __( 'XML sitemap', 'rankweb' ), null, __( 'Rank Math builds the sitemap (sitemap_index.xml).', 'rankweb' ) );
	} elseif ( 'other' === $owner ) {
		$rows[] = array( __( 'XML sitemap', 'rankweb' ), null, __( 'The other SEO plugin or WordPress builds the sitemap.', 'rankweb' ) );
	} else {
		$rows[] = array( __( 'XML sitemap', 'rankweb' ), $sitemaps, $sitemaps ? home_url( '/wp-sitemap.xml' ) . ' ' . __( '(pages marked "Keep out of search results" are left out).', 'rankweb' ) : __( 'WordPress sitemaps are switched off by something on this site.', 'rankweb' ) );
	}
	$file = file_exists( ABSPATH . 'robots.txt' );
	$rows[] = array( __( 'robots.txt', 'rankweb' ), ! $file, $file ? __( 'A real robots.txt file exists in the site folder, so WordPress cannot add the sitemap line to it.', 'rankweb' ) : home_url( '/robots.txt' ) . ' ' . __( '(built by WordPress; lists the sitemap).', 'rankweb' ) );
	if ( 'none' === $owner ) {
		$noindex = (int) ( new WP_Query( array( 'post_type' => 'any', 'post_status' => 'publish', 'meta_key' => '_rankweb_noindex', 'meta_value' => '1', 'fields' => 'ids', 'posts_per_page' => 1, 'no_found_rows' => false ) ) )->found_posts; // phpcs:ignore WordPress.DB.SlowDBQuery
		$rows[]  = array( __( 'Pages kept out of search', 'rankweb' ), null, sprintf( /* translators: %d: count */ _n( '%d page', '%d pages', $noindex, 'rankweb' ), $noindex ) );
	}
	return $rows;
}

/**
 * One screen: the shared top (name, meta line, tab bar, tool row), then the body. Every screen goes through here.
 *
 * @param string $screen A screen from rankweb_ui_wanted().
 * @param string $title  The screen's name.
 */
function rankweb_native_screen( string $screen, string $title ): void {
	$extra       = array();
	$extra_label = '';
	if ( 'settings' === $screen ) {
		$extra       = rankweb_native_settings_nav();
		$extra_label = __( 'Settings groups', 'rankweb' );
	}
	rankweb_screen(
		$screen,
		$title,
		function () use ( $screen ) {
			switch ( $screen ) {
				case 'settings':
					rankweb_native_settings( false );
					break;
				case 'modules':
					rankweb_native_settings( true );
					break;
				case 'faq':
					if ( function_exists( 'rankweb_faq_admin_body' ) ) {
						rankweb_faq_admin_body();
					}
					break;
				case 'links':
				case 'images':
				case 'csv':
				case 'webp':
				case 'transport':
				case 'redirects':
					$body = array(
						'links'     => 'rankweb_link_audit_body',
						'images'    => 'rankweb_media_body',
						'csv'       => 'rankweb_bulk_csv_body',
						'redirects' => 'rankweb_redirect_tools_body',
						'transport' => 'rankweb_transport_body',
						'webp'      => 'rankweb_webp_body',
					)[ $screen ];
					if ( function_exists( $body ) ) {
						$body();
					}
					break;
				case 'insights':
					rankweb_native_insights();
					break;
				default:
					rankweb_native_overview();
			}
		},
		$extra,
		$extra_label
	);
}

/** The Dashboard's payload (the stored counts; nothing is counted while the page loads). */
function rankweb_native_payload(): array {
	return function_exists( 'rankweb_dashboard_payload' ) ? rankweb_dashboard_payload() : array();
}

/** Dashboard: the counts, the tools, what RankWeb is doing on this site, and where things are. */
function rankweb_native_overview(): void {
	$p = rankweb_native_payload();
	if ( ! empty( $p['counting'] ) ) {
		echo rankweb_state( 'loading', __( 'Counting in the background', 'rankweb' ), __( 'Reload in a minute.', 'rankweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	}
	if ( ! empty( $p['tiles'] ) ) {
		echo rankweb_h( 2, __( 'What needs attention', 'rankweb' ), 'checklist' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		echo '<div class="rankweb-cards">';
		$links = array();
		foreach ( $p['tiles'] as $t ) {
			$tone  = (string) ( $t['tone'] ?? '' );
			$delta = '';
			if ( in_array( $tone, array( 'warn', 'error' ), true ) ) {
				$delta = rankweb_pill( 'error' === $tone ? 'error' : 'warning', 'error' === $tone ? __( 'Not working', 'rankweb' ) : __( 'Needs attention', 'rankweb' ) );
			} elseif ( ! empty( $t['sub'] ) ) {
				$delta = '<span class="rankweb-meta">' . esc_html( (string) $t['sub'] ) . '</span>';
			}
			echo rankweb_kpi( (string) ( $t['label'] ?? '' ), rankweb_heading_icon( (string) ( $t['label'] ?? '' ) ), '' === (string) ( $t['value'] ?? '' ) ? '…' : (string) $t['value'], $delta ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
			if ( ! empty( $t['href'] ) ) {
				$links[] = rankweb_btn( (string) $t['label'], 'arrow-right', array( 'href' => (string) $t['href'], 'size' => 'sm' ) );
			}
		}
		echo '</div>';
		if ( $links ) {
			echo '<details class="rankweb-more"><summary>' . esc_html__( 'Open the list behind each number', 'rankweb' ) . '</summary><div class="rankweb-btn-group">' . implode( '', $links ) . '</div></details>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
		}
	}
	if ( function_exists( 'rankweb_ui_tool_screens' ) ) {
		$tools = rankweb_ui_tool_screens();
		if ( $tools ) {
			echo '<h2 id="rankweb-tools">' . rankweb_icon( 'zap' ) . ' ' . esc_html__( 'Tools', 'rankweb' ) . '</h2>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- icon markup.
			$rows = array();
			foreach ( $tools as $slug => $tool ) {
				$rows[] = rankweb_row( rankweb_icon( rankweb_tab_icon( $slug ) ), $tool['label'], $tool['desc'], '', rankweb_btn( __( 'Open', 'rankweb' ), 'arrow-right', array( 'href' => $tool['url'], 'size' => 'sm', 'aria_label' => sprintf( /* translators: %s: tool name. */ __( 'Open %s', 'rankweb' ), $tool['label'] ) ) ) );
			}
			echo rankweb_rows( $rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
	}
	echo rankweb_h( 2, __( 'Search files and page head', 'rankweb' ), 'shield-check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	$rows = array();
	foreach ( rankweb_native_diagnostics() as $row ) {
		$pill   = null === $row[1] ? rankweb_pill( 'info', __( 'Note', 'rankweb' ) ) : ( $row[1] ? rankweb_pill( 'success', __( 'OK', 'rankweb' ) ) : rankweb_pill( 'warning', __( 'Check', 'rankweb' ) ) );
		$rows[] = rankweb_row( rankweb_icon( null === $row[1] ? 'info' : ( $row[1] ? 'success' : 'warning' ) ), (string) $row[0], (string) $row[2], $pill );
	}
	echo rankweb_rows( $rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	$mods = rankweb_seo_modules();
	$on   = 0;
	$sw   = 0;
	foreach ( $mods as $key => $m ) {
		if ( empty( $m['switch'] ) ) {
			continue;
		}
		++$sw;
		$on += rankweb_seo_module_on( $key ) ? 1 : 0;
	}
	echo rankweb_h( 2, __( 'Modules', 'rankweb' ), 'plug' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	echo '<p>' . esc_html( sprintf( /* translators: 1: modules on, 2: modules */ __( '%1$d of %2$d switchable modules are on.', 'rankweb' ), $on, $sw ) ) . '</p><div class="rankweb-btn-group">' . rankweb_btn( __( 'Manage modules', 'rankweb' ), 'plug', array( 'href' => rankweb_native_url( 'rankweb-modules' ) ) ) . ( current_user_can( 'manage_options' ) ? rankweb_btn( __( 'Settings', 'rankweb' ), 'settings', array( 'href' => rankweb_native_url( 'rankweb-settings' ) ) ) : '' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	$where = (array) ( $p['where'] ?? array() );
	if ( $where ) {
		echo rankweb_h( 2, __( 'Where things are', 'rankweb' ), 'map-pin' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		$rows = array();
		foreach ( (array) ( $where['boxes'] ?? array() ) as $row ) {
			$rows[] = rankweb_row( rankweb_icon( 'file-text' ), (string) $row[0], (string) $row[1] );
		}
		foreach ( (array) ( $where['commands'] ?? array() ) as $row ) {
			$rows[] = rankweb_row( rankweb_icon( 'bot' ), (string) $row[0], (string) $row[1] );
		}
		foreach ( (array) ( $where['rankMath'] ?? array() ) as $row ) {
			$rows[] = rankweb_row( rankweb_icon( 'link' ), (string) $row['label'], (string) $row['what'], '', rankweb_btn( __( 'Open', 'rankweb' ), 'external-link', array( 'href' => (string) $row['url'], 'size' => 'sm', 'aria_label' => sprintf( /* translators: %s: screen name. */ __( 'Open %s', 'rankweb' ), (string) $row['label'] ) ) ) );
		}
		echo rankweb_rows( $rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
}

/** Insights: the trend of what is missing and where the gaps are by content type. */
function rankweb_native_insights(): void {
	$p     = rankweb_native_payload();
	$trend = function_exists( 'rankweb_widget_trend' ) ? rankweb_widget_trend( (array) get_option( RANKWEB_HEALTH_LOG, array() ) ) : array();
	echo rankweb_h( 2, __( 'Trend', 'rankweb' ), 'trending-up' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	if ( $trend ) {
		$points = array();
		foreach ( $trend as $day => $n ) {
			$points[] = array( 'label' => (string) $day, 'value' => (int) $n );
		}
		echo '<div class="rankweb-card">' . rankweb_chart( $points, __( 'Titles, descriptions and keywords missing, per day', 'rankweb' ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	} else {
		echo rankweb_state( 'empty', __( 'No trend yet', 'rankweb' ), __( 'The trend appears after two days of counts.', 'rankweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	}
	echo rankweb_h( 2, __( 'Gaps by content type', 'rankweb' ), 'bar-chart' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	$any = false;
	foreach ( (array) ( $p['tiles'] ?? array() ) as $t ) {
		if ( empty( $t['dist'] ) ) {
			continue;
		}
		$any = true;
		$max = 1;
		foreach ( $t['dist'] as $d ) {
			$max = max( $max, (int) $d['value'] );
		}
		echo rankweb_h( 3, (string) $t['label'], rankweb_heading_icon( (string) $t['label'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		echo '<table class="rankweb-table rankweb-table--two"><thead><tr><th scope="col">' . esc_html__( 'Content type', 'rankweb' ) . '</th><th scope="col">' . esc_html( (string) $t['label'] ) . '</th></tr></thead><tbody>';
		foreach ( $t['dist'] as $d ) {
			echo '<tr><th scope="row">' . esc_html( (string) $d['label'] ) . '</th><td><span class="rankweb-barcell"><span>' . esc_html( number_format_i18n( (int) $d['value'] ) ) . '</span>' . rankweb_progress( 100 * (int) $d['value'] / $max, sprintf( /* translators: 1: content type, 2: count. */ __( '%1$s: %2$s', 'rankweb' ), (string) $d['label'], number_format_i18n( (int) $d['value'] ) ) ) . '</span></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		}
		echo '</tbody></table>';
	}
	if ( ! $any ) {
		echo rankweb_state( 'empty', __( 'No gaps counted yet', 'rankweb' ), __( 'The counts run every hour. Come back after the first one.', 'rankweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	}
	if ( defined( 'INSIGHTWEB_DIR' ) ) {
		echo '<p>' . esc_html__( 'Search insights (impressions, clicks and keyword scores) are in InsightWeb.', 'rankweb' ) . '</p><div class="rankweb-btn-group">' . rankweb_btn( __( 'Open InsightWeb', 'rankweb' ), 'external-link', array( 'href' => admin_url( 'admin.php?page=insightweb' ) ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
}

/** The row of Settings groups (titles, indexing and so on), one button each; the open one is marked. */
function rankweb_native_settings_nav(): array {
	$tab  = sanitize_key( wp_unslash( $_GET['tab'] ?? 'titles' ) ); // phpcs:ignore WordPress.Security.NonceVerification -- which group; nothing is saved here.
	$tabs = rankweb_seo_setting_tabs();
	$tab  = isset( $tabs[ $tab ] ) && 'modules' !== $tab ? $tab : 'titles';
	$out  = array();
	foreach ( $tabs as $k => $t ) {
		if ( 'modules' === $k ) {
			continue;
		}
		$out[] = array(
			'url'     => rankweb_native_url( 'rankweb-settings', array( 'tab' => $k ) ),
			'label'   => (string) $t['label'],
			'icon'    => 'settings',
			'current' => $k === $tab,
		);
	}
	return $out;
}

/** Settings (one group at a time) or the Modules screen. */
function rankweb_native_settings( bool $modules_only ): void {
	$tabs = rankweb_seo_setting_tabs();
	$page = $modules_only ? 'rankweb-modules' : 'rankweb-settings';
	$tab  = $modules_only ? 'modules' : sanitize_key( wp_unslash( $_GET['tab'] ?? 'titles' ) ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! isset( $tabs[ $tab ] ) || ( ! $modules_only && 'modules' === $tab ) ) {
		$tab = $modules_only ? 'modules' : 'titles';
	}
	if ( 'POST' === ( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) && check_admin_referer( 'rankweb_native_' . $tab ) && current_user_can( 'manage_options' ) ) {
		$posted = array();
		foreach ( (array) wp_unslash( $_POST['f'] ?? array() ) as $k => $v ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$posted[ sanitize_text_field( (string) $k ) ] = is_scalar( $v ) ? (string) $v : '';
		}
		$on = array();
		foreach ( (array) ( $_POST['on'] ?? array() ) as $k => $v ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$on[ sanitize_key( (string) $k ) ] = (bool) $v;
		}
		rankweb_seo_settings_save( $tab, $posted, ! empty( $_POST['reset'] ), $on );
		wp_admin_notice( esc_html__( 'Settings saved.', 'rankweb' ), array( 'type' => 'success' ) );
	}
	if ( ! $modules_only && function_exists( 'rankweb_rm_card_html' ) ) {
		echo rankweb_rm_card_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built.
	}
	echo '<h2>' . esc_html( 'modules' === $tab ? __( 'Modules', 'rankweb' ) : (string) ( $tabs[ $tab ]['label'] ?? '' ) ) . '</h2>';
	echo '<form method="post" action="' . esc_url( rankweb_native_url( $page, $modules_only ? array() : array( 'tab' => $tab ) ) ) . '">';
	wp_nonce_field( 'rankweb_native_' . $tab );
	if ( 'modules' === $tab ) {
		$rows = array();
		foreach ( rankweb_seo_modules() as $key => $m ) {
			if ( empty( $m['switch'] ) ) {
				continue;
			}
			$is_on  = rankweb_seo_module_on( $key );
			$label  = (string) ( $m['label'] ?? $key );
			$rows[] = rankweb_row(
				rankweb_icon( 'plug' ),
				$label,
				(string) ( $m['desc'] ?? '' ),
				$is_on ? rankweb_pill( 'success', __( 'On', 'rankweb' ) ) : rankweb_pill( 'neutral', __( 'Off', 'rankweb' ), 'power' ),
				'<label class="rankweb-check"><input type="checkbox" name="on[' . esc_attr( $key ) . ']" value="1"' . checked( $is_on, true, false ) . '><span class="screen-reader-text">' . esc_html( sprintf( /* translators: %s: module name. */ __( 'Switch on %s', 'rankweb' ), $label ) ) . '</span></label>'
			);
		}
		echo rankweb_rows( $rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	} else {
		$fields = '';
		foreach ( rankweb_seo_tab_fields( $tab ) as $key => $list ) {
			foreach ( $list as $const => $f ) {
				$saved = rankweb_seo_saved();
				$value = array_key_exists( $const, (array) ( $saved[ $key ] ?? array() ) ) ? $saved[ $key ][ $const ] : $f['default']; // what is stored now, not the constant fixed at the start of this request
				$text  = rankweb_seo_field_text( (string) $f['type'], $value );
				$name  = 'f[' . esc_attr( $const ) . ']';
				if ( in_array( $f['type'], array( 'int', 'text' ), true ) ) {
					$control = '<input id="' . esc_attr( $const ) . '" type="' . ( 'int' === $f['type'] ? 'number' : 'text' ) . '" name="' . $name . '" value="' . esc_attr( $text ) . '">';
				} else {
					$control = '<textarea id="' . esc_attr( $const ) . '" rows="' . (int) min( 12, max( 3, substr_count( $text, "\n" ) + 2 ) ) . '" name="' . $name . '">' . esc_textarea( $text ) . '</textarea>';
				}
				$fields .= rankweb_field( (string) $const, (string) ( $f['label'] ?? $const ), $control, (string) ( $f['help'] ?? '' ) );
			}
		}
		if ( '' === $fields ) {
			echo rankweb_state( 'empty', __( 'Nothing to set here', 'rankweb' ), __( 'This group has no settings of its own.', 'rankweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		} else {
			echo '<div class="rankweb-card">' . $fields . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each field escapes its own parts.
		}
	}
	echo '<p class="submit">' . rankweb_submit( __( 'Save changes', 'rankweb' ), 'save', 'primary', 'save' ) . ' ' . rankweb_btn( __( 'Restore defaults', 'rankweb' ), 'restore', array( 'type' => 'submit', 'name' => 'reset', 'value' => '1', 'attrs' => ' data-rankweb-confirm="' . esc_attr__( 'Restore the defaults on this tab?', 'rankweb' ) . '"' ) ) . '</p></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}

/** RankWeb's own screens: the shared admin styles load on them alone. */
function rankweb_is_own_screen(): bool {
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen
	return '' !== $page && 0 === strpos( $page, 'rankweb' );
}
add_filter(
	'admin_body_class',
	function ( $classes ) {
		return rankweb_is_own_screen() ? $classes . ' pw-ui' : $classes;
	}
);
add_action(
	'admin_enqueue_scripts',
	function () {
		if ( rankweb_is_own_screen() ) {
			wp_enqueue_style( 'rankweb-admin-ui', plugins_url( 'assets/admin.css', RANKWEB_DIR . 'rankweb.php' ), array(), RANKWEB_VERSION . '-ui8' );
			wp_enqueue_script( 'rankweb-ui', plugins_url( 'assets/js/rankweb-ui.js', RANKWEB_DIR . 'rankweb.php' ), array(), RANKWEB_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		}
	}
);

/**
 * More from Kits, the last tab. The list and the activation come from more-from-kits.php; this prints them in the plugin's own
 * screen: the same top as every other screen, one compact row for each other plugin.
 */
function rankweb_more_screen(): void {
	if ( ! function_exists( 'rankweb_more_allowed' ) || ! rankweb_more_allowed() ) {
		wp_die( esc_html__( 'You are not allowed to access this page.', 'rankweb' ), 403 );
	}
	rankweb_screen(
		'more',
		__( 'More from Kits', 'rankweb' ),
		function () {
			$done = isset( $_GET['rankweb_more'] ) ? sanitize_key( wp_unslash( $_GET['rankweb_more'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a result word only; nothing is changed by reading it.
			if ( 'activated' === $done || 'failed' === $done ) {
				wp_admin_notice( esc_html( 'activated' === $done ? __( 'Activated.', 'rankweb' ) : __( 'That did not work. Nothing was changed.', 'rankweb' ) ), array( 'type' => 'activated' === $done ? 'success' : 'error' ) );
			}
			echo '<h2>' . esc_html__( 'Other Kits plugins', 'rankweb' ) . '</h2><p>' . esc_html__( 'Each works on its own, and they work better together.', 'rankweb' ) . '</p>';
			$rows = array();
			foreach ( rankweb_more_products() as $folder => $p ) {
				list( $state ) = rankweb_more_state( $folder );
				$name          = $p[0];
				if ( 'active' === $state ) {
					$pill = rankweb_pill( 'success', __( 'Active on this site', 'rankweb' ) );
					/* translators: %s: plugin name. */
					$act = rankweb_btn( __( 'Open', 'rankweb' ), 'arrow-right', array( 'href' => admin_url( 'admin.php?page=' . $p[3] ), 'size' => 'sm', 'aria_label' => sprintf( __( 'Open %s', 'rankweb' ), $name ) ) );
				} elseif ( 'installed' === $state ) {
					$pill = rankweb_pill( 'warning', __( 'Installed, not active', 'rankweb' ), 'pause' );
					$act  = '';
					if ( current_user_can( 'activate_plugins' ) ) {
						/* translators: %s: plugin name. */
						$act = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="rankweb_more_activate"><input type="hidden" name="folder" value="' . esc_attr( $folder ) . '">' . wp_nonce_field( 'rankweb_more_activate_' . $folder, '_wpnonce', true, false ) . rankweb_btn( __( 'Activate', 'rankweb' ), 'power', array( 'type' => 'submit', 'size' => 'sm', 'variant' => 'primary', 'aria_label' => sprintf( __( 'Activate %s', 'rankweb' ), $name ) ) ) . '</form>';
					}
				} else {
					$pill = rankweb_pill( 'neutral', __( 'Not installed', 'rankweb' ), 'minus' );
					/* translators: %s: plugin name. */
					$act = rankweb_btn( __( 'Get it', 'rankweb' ), 'external-link', array( 'href' => $p[2], 'size' => 'sm', 'attrs' => ' target="_blank" rel="noopener noreferrer"', 'aria_label' => sprintf( __( 'Get %s', 'rankweb' ), $name ) ) );
				}
				$rows[] = rankweb_row( rankweb_brand_chip( $folder, $name ), $name, $p[1], $pill, $act );
			}
			echo rankweb_rows( $rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
	);
}

// The More from Kits address (a hidden page, registered in more-from-kits.php) prints through the plugin's own screen.
add_action(
	'admin_menu',
	function () {
		if ( function_exists( 'rankweb_more_page' ) ) {
			remove_action( 'admin_page_rankweb-more', 'rankweb_more_page' );
			add_action( 'admin_page_rankweb-more', 'rankweb_more_screen' );
		}
	},
	102
);
