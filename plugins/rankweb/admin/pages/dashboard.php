<?php
/**
 * The Dashboard tab (admin.php?page=rankweb): what needs attention, the tools, the state of the site's search files
 * and page head, the modules, and where things are.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The state of the site's search files, as rows: [label, ok (true, false or null for a note), detail]. */
function rankweb_dashboard_diagnostics(): array {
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
	if ( function_exists( 'rankweb_site_check_rows' ) ) {
		$rows = array_merge( $rows, rankweb_site_check_rows() ); // site-checks.php: canonical address, crawlers, IndexNow
	}
	return $rows;
}

/** Dashboard: the counts, the tools, what RankWeb is doing on this site, and where things are. */
function rankweb_page_dashboard(): void {
	$p = rankweb_stored_counts();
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
			echo '<div class="rankweb-more">' . rankweb_btn( __( 'Open the list behind each number', 'rankweb' ), 'list', array( 'attrs' => ' data-rankweb-toggle="rankweb-lists" aria-expanded="false" aria-controls="rankweb-lists"' ) ) . '<div id="rankweb-lists" class="rankweb-btn-group" hidden>' . implode( '', $links ) . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
	}
	if ( function_exists( 'rankweb_seo_score_site' ) ) {
		$site  = rankweb_seo_score_site();
		$score = isset( $site['score'] ) && null !== $site['score'] ? (int) $site['score'] : null;
		$count = (int) ( $site['count'] ?? 0 );
		echo rankweb_h( 2, __( 'SEO Score', 'rankweb' ), 'gauge' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		/* translators: 1: the site score, 2: pages averaged. */
		$label = null === $score ? __( 'No page scored yet. Scores appear as pages are saved.', 'rankweb' ) : sprintf( _n( 'The site scores %1$d out of 100, the average of %2$d page.', 'The site scores %1$d out of 100, the average of %2$d pages.', $count, 'rankweb' ), $score, $count );
		$ring  = null === $score ? rankweb_icon( 'gauge' ) : rankweb_ring( (float) $score, $label, rankweb_ring_band( $score ) );
		/* translators: %d: the site score, 0 to 100. */
		$name = null === $score ? __( 'No score yet', 'rankweb' ) : sprintf( __( 'Site score %d / 100', 'rankweb' ), $score );
		echo rankweb_rows( array( rankweb_row( $ring, $name, $label . ' ' . __( 'RankWeb\'s own score from six parts; the SEO Score screen shows each part, its checks and every page.', 'rankweb' ), '', rankweb_btn( __( 'Open SEO Score', 'rankweb' ), 'arrow-right', array( 'href' => rankweb_ui_url( 'score' ), 'size' => 'sm' ) ) ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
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
	foreach ( rankweb_dashboard_diagnostics() as $row ) {
		$pill   = null === $row[1] ? rankweb_pill( 'info', __( 'Note', 'rankweb' ) ) : ( $row[1] ? rankweb_pill( 'success', __( 'OK', 'rankweb' ) ) : rankweb_pill( 'warning', __( 'Check', 'rankweb' ) ) );
		$rows[] = rankweb_row( rankweb_icon( null === $row[1] ? 'info' : ( $row[1] ? 'success' : 'warning' ) ), (string) $row[0], (string) $row[2], $pill );
	}
	echo rankweb_rows( $rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	if ( function_exists( 'rankweb_site_check_button' ) ) {
		echo rankweb_site_check_button(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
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
	echo '<p>' . esc_html( sprintf( /* translators: 1: modules on, 2: modules */ __( '%1$d of %2$d switchable modules are on.', 'rankweb' ), $on, $sw ) ) . '</p><div class="rankweb-btn-group">' . rankweb_btn( __( 'Manage modules', 'rankweb' ), 'plug', array( 'href' => rankweb_admin_page_url( 'rankweb-modules' ) ) ) . ( current_user_can( 'manage_options' ) ? rankweb_btn( __( 'Settings', 'rankweb' ), 'settings', array( 'href' => rankweb_admin_page_url( 'rankweb-settings' ) ) ) : '' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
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
