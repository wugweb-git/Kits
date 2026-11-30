<?php
/**
 * Internal links, phase 2: the link audit (docs/org/rankweb-org-plan.md (Appendix A)).
 *
 * The scheduled job rankweb_link_audit (daily, or at once from the screen) works in slices of about 20 seconds and carries on
 * in a one-off event until it is done, so no browser tab has to stay open:
 *   1. collect  each published item of the linked post types is rendered, linked as a visitor would see it (the index
 *               and the settings of the auto-linker) and its links are recorded in {prefix}rankweb_links (auto and manual);
 *   2. check    addresses on this site that no item owns are asked for once (HEAD, no redirect followed, at most 20
 *               seconds per slice; an answer is kept six days): 404 and 410 are broken, 3xx is a redirect;
 *   3. analyse  RankWeb_Link_Audit (class-rankweb-link-audit.php) works out links in and out, clicks from the home page, orphans and
 *               the findings of each item, and the result is stored in {prefix}rankweb_link_audit (one row per item).
 * The home page and the menus (menus, block navigation and template parts saved in the database) are the first click.
 * Rank Math's link counter is Rank Math's: not read or written here.
 *
 * Screen: RankWeb → Internal links (a core list table). REST under rankweb/v1:
 *   GET  links          manage_rankweb  the audit's rows: flag, page, per_page
 *   GET  links/summary  manage_rankweb  the counts and the state of the audit
 *   POST links/audit    manage_options  start an audit now
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/../../rankweb-icons.php';
require_once __DIR__ . '/../../../admin/views/components.php';

require_once __DIR__ . '/class-rankweb-link-audit.php';
require_once __DIR__ . '/../site-checks/class-rankweb-site-checks.php'; // the address-form check, also when the site-checks module is off
require_once __DIR__ . '/../../../admin/tables/admin-table.php';

const RANKWEB_LINK_AUDIT_JOB     = 'rankweb_link_audit';
const RANKWEB_LINK_AUDIT_DB      = 'rankweb_link_audit_db';
const RANKWEB_LINK_AUDIT_DB_VER  = '1';
const RANKWEB_LINK_AUDIT_STATE   = 'rankweb_link_audit_state';
const RANKWEB_LINK_AUDIT_SUMMARY = 'rankweb_link_audit_summary';
const RANKWEB_LINK_AUDIT_CHECKS  = 'rankweb_link_audit_checks';
const RANKWEB_LINK_AUDIT_SLICE   = 20; // seconds of work in one run of the job
const RANKWEB_LINK_AUDIT_KEEP    = 6 * DAY_IN_SECONDS; // an address answer is kept this long

/* ---------- The table ---------- */

/** Create the audit table (its own version option, so the auto-linker's tables are never gated by it). */
function rankweb_link_audit_install(): void {
	if ( get_option( RANKWEB_LINK_AUDIT_DB ) === RANKWEB_LINK_AUDIT_DB_VER ) {
		return;
	}
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$t = rankweb_link_table( 'audit' );
	$c = $wpdb->get_charset_collate();
	dbDelta(
		"CREATE TABLE {$t} (
		post_id bigint(20) unsigned NOT NULL DEFAULT 0,
		links_in int(10) unsigned NOT NULL DEFAULT 0,
		links_out int(10) unsigned NOT NULL DEFAULT 0,
		depth smallint(5) unsigned NOT NULL DEFAULT 0,
		flags varchar(191) NOT NULL DEFAULT '',
		detail text NOT NULL,
		checked datetime NOT NULL,
		PRIMARY KEY  (post_id)
		) {$c};"
	);
	update_option( RANKWEB_LINK_AUDIT_DB, RANKWEB_LINK_AUDIT_DB_VER, true );
}
add_action( 'admin_init', 'rankweb_link_audit_install' );

/** The findings and their texts. */
function rankweb_link_audit_labels(): array {
	return array(
		'orphan'    => __( 'Orphan: no link in', 'rankweb' ),
		'deep'      => __( 'Too many clicks from the home page', 'rankweb' ),
		'too_many'  => __( 'Too many links in the item', 'rankweb' ),
		'broken'    => __( 'Broken link', 'rankweb' ),
		'redirect'  => __( 'Link through a redirect', 'rankweb' ),
		'nofollow'  => __( 'Internal link set to nofollow', 'rankweb' ),
		'canonical' => __( 'Link to an item whose canonical is elsewhere', 'rankweb' ),
		'host'      => __( 'Link to another form of the address (http, www or the trailing slash)', 'rankweb' ),
		'avoided'   => __( 'Link to a page on the do-not-link list', 'rankweb' ),
		'silo'      => __( 'Link into another silo\'s supporting item', 'rankweb' ),
	);
}

/* ---------- The job ---------- */

/** IDs of the items to audit: published, no password, a linked type, not left out. */
function rankweb_link_audit_ids(): array {
	global $wpdb;
	$types = rankweb_link_types();
	if ( ! $types ) {
		return array();
	}
	$in  = implode( ',', array_fill( 0, count( $types ), '%s' ) );
	$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one list per audit, kept in the audit's state.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- $in is a list of %s.
		$wpdb->prepare( "SELECT ID FROM %i WHERE post_status = 'publish' AND post_password = '' AND post_type IN ( {$in} ) ORDER BY ID", array_merge( array( $wpdb->posts ), $types ) )
	);
	$skip = array_flip( rankweb_link_excluded() );
	return array_values( array_filter( array_map( 'intval', (array) $ids ), fn( $id ) => ! isset( $skip[ $id ] ) ) );
}

/**
 * The job: one slice of the audit. Starts a new audit when none is running; carries on in a one-off event until done.
 *
 * @param string $why '' (daily), 'now' (asked for on the screen) or 'more' (the next slice).
 */
function rankweb_link_audit_job( $why = '' ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- the event's argument ('now' or 'more') is for the schedule, not for the work
	if ( get_transient( 'rankweb_link_audit_lock' ) ) {
		return; // another slice is running
	}
	set_transient( 'rankweb_link_audit_lock', 1, 2 * MINUTE_IN_SECONDS );
	rankweb_link_install();
	rankweb_link_audit_install();
	if ( function_exists( 'rankweb_silo_install' ) ) {
		rankweb_silo_install();
	}
	$state = get_option( RANKWEB_LINK_AUDIT_STATE );
	if ( ! is_array( $state ) || empty( $state['phase'] ) ) {
		$state = array(
			'phase'   => 'collect',
			'ids'     => rankweb_link_audit_ids(),
			'pos'     => 0,
			'started' => time(),
		);
	}
	$end = microtime( true ) + RANKWEB_LINK_AUDIT_SLICE;
	if ( 'collect' === $state['phase'] ) {
		$state = rankweb_link_audit_collect( $state, $end );
	}
	if ( 'check' === $state['phase'] ) {
		$state = rankweb_link_audit_check( $state, $end );
	}
	if ( 'analyse' === $state['phase'] ) {
		rankweb_link_audit_analyse( (array) $state['ids'], (int) $state['started'] );
		delete_option( RANKWEB_LINK_AUDIT_STATE );
	} else {
		update_option( RANKWEB_LINK_AUDIT_STATE, $state, false );
		if ( ! wp_next_scheduled( RANKWEB_LINK_AUDIT_JOB, array( 'more' ) ) ) {
			wp_schedule_single_event( time() + 30, RANKWEB_LINK_AUDIT_JOB, array( 'more' ) );
		}
	}
	delete_transient( 'rankweb_link_audit_lock' );
}
add_action( RANKWEB_LINK_AUDIT_JOB, 'rankweb_link_audit_job' );

add_action(
	'init',
	function () {
		if ( ( is_admin() || wp_doing_cron() ) && ! wp_next_scheduled( RANKWEB_LINK_AUDIT_JOB ) ) {
			wp_schedule_event( time() + 20 * MINUTE_IN_SECONDS, 'daily', RANKWEB_LINK_AUDIT_JOB );
		}
	}
);

/**
 * Step 1: render each item as a visitor sees it, link it, record its links.
 *
 * @param array $state The audit's state.
 * @param float $end   When the slice ends (microtime).
 */
function rankweb_link_audit_collect( array $state, float $end ): array {
	$ids   = (array) $state['ids'];
	$total = count( $ids );
	while ( (int) $state['pos'] < $total && microtime( true ) < $end ) {
		$id   = (int) $ids[ (int) $state['pos'] ];
		$post = get_post( $id );
		++$state['pos'];
		if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status ) {
			continue;
		}
		$html = rankweb_link_audit_render( $post );
		rankweb_link_store( $id, rankweb_link_run( $html, $id ) );
	}
	if ( (int) $state['pos'] >= $total ) {
		$state['phase'] = 'check';
	}
	return $state;
}

/**
 * An item's content as the page shows it.
 *
 * @param WP_Post $post Item.
 */
function rankweb_link_audit_render( WP_Post $post ): string {
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the content filters read the global post, as on a page view; restored below.
	$GLOBALS['post'] = $post;
	setup_postdata( $post );
	$html = (string) apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- a hook of WordPress core, another plugin, or the shared Kits set
	wp_reset_postdata();
	return $html;
}

/** The addresses on this site that no item owns, from the links table (without their #fragment). */
function rankweb_link_audit_unowned(): array {
	global $wpdb;
	$rows = (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT url FROM %i WHERE target_id = 0 AND origin = 'manual'", rankweb_link_table( 'links' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- RankWeb's own table, once per audit.
	$out  = array();
	foreach ( $rows as $url ) {
		$url = (string) strtok( (string) $url, '#' );
		if ( '' !== $url ) {
			$out[ $url ] = true;
		}
	}
	return array_keys( $out );
}

/**
 * Step 2: ask for each unowned address once. An answer: ok, redirect, broken or unknown (an error or a refusal is
 * never counted as broken).
 *
 * @param array $state The audit's state.
 * @param float $end   When the slice ends (microtime).
 */
function rankweb_link_audit_check( array $state, float $end ): array {
	$checks = (array) get_option( RANKWEB_LINK_AUDIT_CHECKS, array() );
	$now    = time();
	$urls   = rankweb_link_audit_unowned();
	$checks = array_intersect_key( $checks, array_flip( $urls ) ); // addresses no longer linked are forgotten
	foreach ( $urls as $url ) {
		if ( microtime( true ) >= $end ) {
			update_option( RANKWEB_LINK_AUDIT_CHECKS, $checks, false );
			return $state; // the next slice carries on
		}
		if ( isset( $checks[ $url ] ) && $now - (int) $checks[ $url ]['at'] < RANKWEB_LINK_AUDIT_KEEP ) {
			continue;
		}
		$res = wp_safe_remote_head(
			$url,
			array(
				'timeout'     => 5,
				'redirection' => 0,
			)
		);
		if ( ! is_wp_error( $res ) && 405 === (int) wp_remote_retrieve_response_code( $res ) ) {
			$res = wp_safe_remote_get(
				$url,
				array(
					'timeout'     => 5,
					'redirection' => 0,
				)
			);
		}
		$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		if ( $code >= 200 && $code < 300 ) {
			$status = 'ok';
		} elseif ( $code >= 300 && $code < 400 ) {
			$status = 'redirect';
		} elseif ( 404 === $code || 410 === $code ) {
			$status = 'broken';
		} else {
			$status = 'unknown';
		}
		$checks[ $url ] = array(
			's'  => $status,
			'at' => $now,
		);
	}
	update_option( RANKWEB_LINK_AUDIT_CHECKS, $checks, false );
	$state['phase'] = 'analyse';
	return $state;
}

/**
 * The first click: items the home page and the menus link to.
 *
 * @return int[] Item IDs.
 */
function rankweb_link_audit_roots(): array {
	$urls   = array();
	$take   = function ( $html ) use ( &$urls ) {
		if ( ! is_string( $html ) || '' === $html || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
			return;
		}
		$p = new WP_HTML_Tag_Processor( $html );
		while ( $p->next_tag( 'a' ) ) {
			$href = $p->get_attribute( 'href' );
			if ( is_string( $href ) && '' !== $href ) {
				$urls[] = $href;
			}
		}
	};
	$blocks = function ( array $nodes ) use ( &$blocks, &$urls, $take ) {
		foreach ( $nodes as $b ) {
			if ( ! empty( $b['attrs']['url'] ) && is_string( $b['attrs']['url'] ) ) {
				$urls[] = $b['attrs']['url'];
			}
			$take( (string) ( $b['innerHTML'] ?? '' ) );
			if ( ! empty( $b['innerBlocks'] ) ) {
				$blocks( (array) $b['innerBlocks'] );
			}
		}
	};
	// The front page, when it is a page.
	$front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
	if ( $front ) {
		$post = get_post( $front );
		if ( $post instanceof WP_Post ) {
			$take( rankweb_link_audit_render( $post ) );
		}
	}
	// Menus, block navigation and template parts saved in the database.
	foreach ( (array) wp_get_nav_menus() as $menu ) {
		foreach ( (array) wp_get_nav_menu_items( $menu ) as $mi ) {
			if ( ! empty( $mi->url ) ) {
				$urls[] = (string) $mi->url;
			}
		}
	}
	global $wpdb;
	$parts = (array) $wpdb->get_col( $wpdb->prepare( "SELECT post_content FROM %i WHERE post_status = 'publish' AND post_type IN ( 'wp_navigation', 'wp_template_part' )", $wpdb->posts ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a few rows, once per audit.
	foreach ( $parts as $content ) {
		$blocks( parse_blocks( (string) $content ) );
	}
	$ids  = array();
	$home = home_url();
	foreach ( array_unique( $urls ) as $url ) {
		$abs = 0 === strpos( $url, '/' ) && 0 !== strpos( $url, '//' ) ? home_url( $url ) : $url;
		if ( '' === RankWeb_Linker::url_key( $abs, $home ) || 0 !== strpos( RankWeb_Linker::url_key( $abs, $home ) . '/', RankWeb_Linker::url_key( $home ) . '/' ) ) {
			continue; // another site
		}
		$id = (int) url_to_postid( $abs );
		if ( $id > 0 ) {
			$ids[ $id ] = true;
		}
	}
	return array_keys( $ids );
}

/**
 * Step 3: work out the findings and store them.
 *
 * @param array $ids     Item IDs audited.
 * @param int   $started When the audit started.
 */
function rankweb_link_audit_analyse( array $ids, int $started ): void {
	global $wpdb;
	$items = array();
	$link  = array();
	foreach ( $ids as $id ) {
		$post = get_post( (int) $id );
		if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status ) {
			continue;
		}
		$perma              = (string) get_permalink( $post );
		$canon              = (string) get_post_meta( (int) $id, 'rank_math_canonical_url', true );
		$same               = '' === $canon || RankWeb_Linker::url_key( $canon, home_url() ) === RankWeb_Linker::url_key( $perma, home_url() );
		$link[ (int) $id ]  = $perma;
		$items[ (int) $id ] = array(
			'url'       => $perma,
			'canonical' => $same ? '' : $canon,
		);
	}
	$checks = (array) get_option( RANKWEB_LINK_AUDIT_CHECKS, array() );
	$slash  = RankWeb_Site_Checks::slash_mode( (string) get_option( 'permalink_structure' ) );
	$edges  = array();
	$rows   = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT source_id, target_id, url, rel FROM %i', rankweb_link_table( 'links' ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- RankWeb's own table, once per audit.
	foreach ( $rows as $r ) {
		$src = (int) $r['source_id'];
		$tgt = (int) $r['target_id'];
		if ( ! isset( $items[ $src ] ) ) {
			continue;
		}
		$url    = (string) $r['url'];
		$status = '';
		if ( 0 === $tgt ) {
			$c      = $checks[ (string) strtok( $url, '#' ) ]['s'] ?? '';
			$status = in_array( $c, array( 'broken', 'redirect' ), true ) ? $c : '';
		} elseif ( isset( $link[ $tgt ] ) && RankWeb_Linker::url_key( $url, home_url() ) !== RankWeb_Linker::url_key( $link[ $tgt ], home_url() ) ) {
			$status = 'redirect'; // written with an old address: the visitor is sent on
		}
		$edges[] = array(
			'source' => $src,
			'target' => $tgt,
			'url'    => $url,
			'rel'    => (string) $r['rel'],
			'status' => $status,
			'host'   => RankWeb_Site_Checks::off_form( $url, home_url( '/' ), $slash ),
		);
	}
	// Silo links are shown on the page, not saved in the content: they count as links here.
	$silos = function_exists( 'rankweb_silo_data' ) ? rankweb_silo_data() : array(
		'silos' => array(),
		'map'   => array(),
	);
	foreach ( $silos['silos'] as $s ) {
		foreach ( array_merge( array( $s['hub'] ), $s['items'] ) as $member ) {
			if ( ! isset( $items[ $member ] ) ) {
				continue;
			}
			foreach ( RankWeb_Silo::links( $s['mode'], $s['hub'], $s['items'], (int) $member, max( 1, (int) RANKWEB_SILO_MAX ) ) as $tid ) {
				$edges[] = array(
					'source' => (int) $member,
					'target' => (int) $tid,
					'url'    => (string) get_permalink( $tid ),
					'rel'    => '',
					'status' => '',
				);
			}
		}
	}
	$result = RankWeb_Link_Audit::analyze(
		$items,
		$edges,
		rankweb_link_audit_roots(),
		array(
			'max_depth' => max( 1, (int) RANKWEB_LINK_AUDIT_DEPTH ),
			'max_links' => max( 1, (int) RANKWEB_LINK_AUDIT_MAX ),
			'avoid'     => (array) RANKWEB_LINK_AUDIT_AVOID,
			'silo'      => $silos['map'],
		)
	);
	$table  = rankweb_link_table( 'audit' );
	$now    = current_time( 'mysql', true );
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- RankWeb's own table, replaced whole.
	foreach ( array_chunk( $result, 200, true ) as $chunk ) {
		$holders = array();
		$args    = array( $table );
		foreach ( $chunk as $id => $r ) {
			$holders[] = '(%d,%d,%d,%d,%s,%s,%s)';
			array_push( $args, $id, $r['in'], $r['out'], (int) $r['depth'], $r['flags'] ? ',' . implode( ',', $r['flags'] ) . ',' : '', (string) wp_json_encode( (object) $r['detail'] ), $now );
		}
		// Every value is a placeholder: only the repeated "(%d,...)" groups are joined, then the whole statement is prepared.
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- RankWeb's own table, rewritten whole by the nightly audit; the placeholders are built above.
		$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (post_id, links_in, links_out, depth, flags, detail, checked) VALUES ' . implode( ',', $holders ), $args ) );
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}
	$sum    = RankWeb_Link_Audit::summary( $result );
	$anchor = function_exists( 'rankweb_anchor_rebuild' ) ? rankweb_anchor_rebuild() : array(
		'targets' => 0,
		'warn'    => 0,
	);
	update_option(
		RANKWEB_LINK_AUDIT_SUMMARY,
		array(
			'at'          => time(),
			'anchor_warn' => $anchor['warn'],
			'took'        => max( 0, time() - $started ),
			'items'       => $sum['items'],
			'flagged'     => $sum['flagged'],
			'by'          => $sum['by'],
		),
		false
	);
}

/** Start an audit now: drop what a running one had, and run the job in a few seconds. */
function rankweb_link_audit_start(): void {
	delete_option( RANKWEB_LINK_AUDIT_STATE );
	delete_transient( 'rankweb_link_audit_lock' );
	if ( ! wp_next_scheduled( RANKWEB_LINK_AUDIT_JOB, array( 'now' ) ) ) {
		wp_schedule_single_event( time() + 5, RANKWEB_LINK_AUDIT_JOB, array( 'now' ) );
	}
}

/** What the audit is doing now: array( running (bool), phase, done, total ), from its state. */
function rankweb_link_audit_progress(): array {
	$state = get_option( RANKWEB_LINK_AUDIT_STATE );
	if ( ! is_array( $state ) || empty( $state['phase'] ) ) {
		return array(
			'running' => false,
			'phase'   => '',
			'done'    => 0,
			'total'   => 0,
		);
	}
	return array(
		'running' => true,
		'phase'   => (string) $state['phase'],
		'done'    => (int) ( $state['pos'] ?? 0 ),
		'total'   => count( (array) ( $state['ids'] ?? array() ) ),
	);
}

/* ---------- REST ---------- */

add_action( 'rest_api_init', 'rankweb_link_audit_register_routes' );

/**
 * The audit's routes under rankweb/v1 (the native Internal links screen reads and starts it here):
 *
 *   GET  links          manage_rankweb  one page of findings (flag, page, per_page), the labels and the summary
 *   GET  links/summary  manage_rankweb  the last audit's counts and what a running one is doing
 *   POST links/audit    manage_options  start an audit now
 */
function rankweb_link_audit_register_routes(): void {
	register_rest_route(
		'rankweb/v1',
		'/links',
		array(
			'methods'             => 'GET',
			'permission_callback' => rankweb_rest_can( RANKWEB_CAP ),
			'args'                => array(
				'flag'     => array(
					'type'    => 'string',
					'default' => '',
					'enum'    => array_merge( array( '' ), RankWeb_Link_Audit::FLAGS ),
				),
				'page'     => array(
					'type'    => 'integer',
					'default' => 1,
					'minimum' => 1,
				),
				'per_page' => array(
					'type'    => 'integer',
					'default' => 25,
					'minimum' => 1,
					'maximum' => 100,
				),
			),
			'callback'            => function ( WP_REST_Request $req ) {
				$per  = (int) $req['per_page'];
				$page = rankweb_link_audit_page( (string) $req['flag'], (int) $req['page'], $per );
				return rest_ensure_response(
					$page + array(
						'page'      => (int) $req['page'],
						'per_page'  => $per,
						'pages'     => max( 1, (int) ceil( $page['total'] / $per ) ),
						'labels'    => rankweb_link_audit_labels(),
						'has_types' => ! function_exists( 'rankweb_link_types' ) || (bool) rankweb_link_types(),
						'summary'   => rankweb_link_audit_summary(),
					)
				);
			},
		)
	);
	register_rest_route(
		'rankweb/v1',
		'/links/summary',
		array(
			'methods'             => 'GET',
			'permission_callback' => rankweb_rest_can( RANKWEB_CAP ),
			'callback'            => fn() => rest_ensure_response( rankweb_link_audit_summary() ),
		)
	);
	register_rest_route(
		'rankweb/v1',
		'/links/audit',
		array(
			'methods'             => 'POST',
			'permission_callback' => rankweb_rest_can( 'manage_options' ),
			'callback'            => function () {
				rankweb_link_audit_start();
				return rest_ensure_response( rankweb_link_audit_summary() );
			},
		)
	);
}

/** The last audit's counts and what a running one is doing. */
function rankweb_link_audit_summary(): array {
	$s = (array) get_option( RANKWEB_LINK_AUDIT_SUMMARY, array() );
	return array(
		'at'          => (int) ( $s['at'] ?? 0 ),
		'took'        => (int) ( $s['took'] ?? 0 ),
		'items'       => (int) ( $s['items'] ?? 0 ),
		'flagged'     => (int) ( $s['flagged'] ?? 0 ),
		'anchor_warn' => (int) ( $s['anchor_warn'] ?? 0 ),
		'by'          => (object) ( $s['by'] ?? array() ),
		'progress'    => rankweb_link_audit_progress(),
	);
}

/**
 * One page of the audit's rows.
 *
 * @param string $flag     A finding, or '' for every item with one.
 * @param int    $page     Page, from 1.
 * @param int    $per_page Rows per page.
 * @param string $search   Words in the title ('' for all).
 * @return array items (post_id, title, url, edit, links_in, links_out, depth, flags, detail), total.
 */
function rankweb_link_audit_page( string $flag, int $page, int $per_page, string $search = '' ): array {
	global $wpdb;
	$table = rankweb_link_table( 'audit' );
	if ( get_option( RANKWEB_LINK_AUDIT_DB ) !== RANKWEB_LINK_AUDIT_DB_VER ) {
		return array(
			'items' => array(),
			'total' => 0,
		);
	}
	$like  = '' === $flag ? '%,%' : '%,' . $wpdb->esc_like( $flag ) . ',%';
	$words = '' === trim( $search ) ? '%' : '%' . $wpdb->esc_like( substr( trim( $search ), 0, 100 ) ) . '%';
	$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i a JOIN %i p ON p.ID = a.post_id WHERE a.flags LIKE %s AND p.post_title LIKE %s', $table, $wpdb->posts, $like, $words ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- RankWeb's own table.
	$rows  = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT a.post_id, a.links_in, a.links_out, a.depth, a.flags, a.detail, p.post_title FROM %i a JOIN %i p ON p.ID = a.post_id WHERE a.flags LIKE %s AND p.post_title LIKE %s ORDER BY a.links_in, a.depth DESC, a.post_id LIMIT %d OFFSET %d', $table, $wpdb->posts, $like, $words, $per_page, ( max( 1, $page ) - 1 ) * $per_page ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- RankWeb's own table.
	$items = array();
	foreach ( $rows as $r ) {
		$items[] = array(
			'post_id'   => (int) $r['post_id'],
			'title'     => (string) $r['post_title'],
			'url'       => (string) get_permalink( (int) $r['post_id'] ),
			'edit'      => (string) get_edit_post_link( (int) $r['post_id'], 'raw' ),
			'links_in'  => (int) $r['links_in'],
			'links_out' => (int) $r['links_out'],
			'depth'     => (int) $r['depth'],
			'flags'     => array_values( array_filter( explode( ',', (string) $r['flags'] ) ) ),
			'detail'    => (object) json_decode( (string) $r['detail'], true ),
		);
	}
	return array(
		'items' => $items,
		'total' => $total,
	);
}

/* ---------- The screen: RankWeb → Internal links ---------- */

add_action(
	'admin_menu',
	function () {
		add_submenu_page( RANKWEB_SEO_MENU, __( 'Internal links', 'rankweb' ), __( 'Internal links', 'rankweb' ), RANKWEB_CAP, 'rankweb-links', 'rankweb_link_audit_page_html' );
	}
);

// "Run the audit now": a form post, administrators only.
add_action(
	'admin_post_rankweb_link_audit_run',
	function () {
		check_admin_referer( 'rankweb_link_audit_run' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'rankweb' ), '', array( 'response' => 403 ) );
		}
		rankweb_link_audit_start();
		wp_safe_redirect( add_query_arg( 'started', '1', admin_url( 'admin.php?page=rankweb-links' ) ) );
		exit;
	}
);

/** The screen: on the Kits shell (main-page.php), else a plain WordPress page. */
function rankweb_link_audit_page_html(): void {
	if ( ! current_user_can( RANKWEB_CAP ) ) {
		wp_die( esc_html__( 'You are not allowed to see this.', 'rankweb' ), '', array( 'response' => 403 ) );
	}
	rankweb_ui_page( 'links' );
}

/** The screen's body: the tabs, the audit line, the findings and the list. */
function rankweb_link_audit_body(): void {
	$flag   = sanitize_key( wp_unslash( $_GET['flag'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification -- a filter on a read-only list.
	$flag   = in_array( $flag, RankWeb_Link_Audit::FLAGS, true ) ? $flag : '';
	$paged  = max( 1, absint( wp_unslash( $_GET['paged'] ?? 1 ) ) ); // phpcs:ignore WordPress.Security.NonceVerification -- a filter on a read-only list.
	$per    = rankweb_per_page_arg( 25 );
	$search = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification -- a filter on a read-only list.
	$labels = rankweb_link_audit_labels();
	$sum    = rankweb_link_audit_summary();
	$prog   = $sum['progress'];
	$base   = admin_url( 'admin.php?page=rankweb-links' );

	$view = sanitize_key( wp_unslash( $_GET['view'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification -- a tab on a read-only screen.
	$view = 'anchors' === $view && function_exists( 'rankweb_anchor_screen' ) ? 'anchors' : ( 'silos' === $view && function_exists( 'rankweb_silo_screen' ) ? 'silos' : 'audit' );
	// The views of the screen: a row of buttons (the tool row is above, in the page top).
	$views = array(
		array(
			'url'     => $base,
			'label'   => __( 'Audit', 'rankweb' ),
			'icon'    => 'checklist',
			'current' => 'audit' === $view,
		),
	);
	if ( function_exists( 'rankweb_anchor_screen' ) ) {
		$views[] = array(
			'url'     => add_query_arg( 'view', 'anchors', $base ),
			'label'   => __( 'Anchor mix', 'rankweb' ),
			'icon'    => 'bar-chart',
			'current' => 'anchors' === $view,
		);
	}
	if ( function_exists( 'rankweb_silo_screen' ) ) {
		$views[] = array(
			'url'     => add_query_arg( 'view', 'silos', $base ),
			'label'   => __( 'Silos', 'rankweb' ),
			'icon'    => 'list',
			'current' => 'silos' === $view,
		);
	}
	echo rankweb_subnav( $views, __( 'Internal links views', 'rankweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	if ( 'anchors' === $view || 'silos' === $view ) {
		if ( 'anchors' === $view ) {
			rankweb_anchor_screen();
		} else {
			rankweb_silo_screen();
		}
		return;
	}
	if ( isset( $_GET['started'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- only a notice.
		wp_admin_notice( esc_html__( 'The audit starts in a few seconds and runs in the background.', 'rankweb' ), array( 'type' => 'info' ) );
	}
	if ( ! rankweb_link_types() ) {
		wp_admin_notice( esc_html__( 'No post type is linked yet, so there is nothing to audit. Add post types under RankWeb → Settings → Internal links.', 'rankweb' ), array( 'type' => 'warning' ) );
	}
	if ( $prog['running'] ) {
		/* translators: 1: step (collect, check or analyse), 2: items done, 3: items in all. */
		$line = sprintf( __( 'Audit running: %1$s (%2$s of %3$s items).', 'rankweb' ), 'collect' === $prog['phase'] ? __( 'reading the items', 'rankweb' ) : ( 'check' === $prog['phase'] ? __( 'checking addresses', 'rankweb' ) : __( 'working out the results', 'rankweb' ) ), number_format_i18n( $prog['done'] ), number_format_i18n( $prog['total'] ) );
	} elseif ( $sum['at'] ) {
		/* translators: 1: date and time, 2: items audited, 3: items with a finding. */
		$line = sprintf( __( 'Last audit %1$s: %2$s items, %3$s with a finding.', 'rankweb' ), wp_date( 'j M Y, g:i a', $sum['at'] ), number_format_i18n( $sum['items'] ), number_format_i18n( $sum['flagged'] ) );
	} else {
		$line = __( 'The audit has not run yet. It runs once a day.', 'rankweb' );
	}
	echo '<p>' . esc_html( $line ) . '</p>';
	if ( current_user_can( 'manage_options' ) ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="rankweb_link_audit_run">';
		wp_nonce_field( 'rankweb_link_audit_run' );
		echo rankweb_submit( __( 'Run the audit now', 'rankweb' ), 'play' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo '</form>';
	}

	// The findings as a filter: each with its count; the open one is marked.
	$by      = (array) $sum['by'];
	$views   = array();
	$views[] = ( '' === $flag ? '<a class="current" aria-current="page" href="' : '<a href="' ) . esc_url( $base ) . '">' . esc_html__( 'All findings', 'rankweb' ) . ' <span class="count">(' . esc_html( number_format_i18n( $sum['flagged'] ) ) . ')</span></a>';
	foreach ( $labels as $key => $label ) {
		$views[] = '<a' . ( $key === $flag ? ' class="current" aria-current="page"' : '' ) . ' href="' . esc_url( add_query_arg( 'flag', $key, $base ) ) . '">' . esc_html( $label ) . ' <span class="count">(' . esc_html( number_format_i18n( (int) ( $by[ $key ] ?? 0 ) ) ) . ')</span></a>';
	}
	echo '<ul class="subsubsub"><li>' . implode( '</li><li>', $views ) . '</li></ul>'; // phpcs:ignore WordPress.Security.EscapeOutput -- each part is escaped above.

	$data = rankweb_link_audit_page( $flag, $paged, $per, $search );
	rankweb_list_toolbar(
		array(
			'hidden'       => array_filter(
				array(
					'page' => 'rankweb-links',
					'flag' => $flag,
				)
			),
			'search'       => $search,
			'search_id'    => 'rankweb-audit-search',
			'search_label' => __( 'Search items', 'rankweb' ),
			'per'          => $per,
			'total'        => $data['total'],
			'paged'        => $paged,
			'active'       => '' !== $flag ? 1 : 0,
			'clear'        => $base,
		)
	);
	$cells = array();
	foreach ( $data['items'] as $it ) {
		$issues = array();
		$detail = (array) $it['detail'];
		foreach ( $it['flags'] as $f ) {
			$text     = $labels[ $f ] ?? $f;
			$det      = (array) ( $detail[ $f ] ?? array() );
			$issues[] = esc_html( $text ) . ( $det ? ': ' . esc_html( implode( ', ', array_map( 'esc_url_raw', $det ) ) ) : '' );
		}
		$cells[] = array(
			'item'   => '<a href="' . esc_url( (string) get_edit_post_link( $it['post_id'] ) ) . '">' . esc_html( '' !== $it['title'] ? $it['title'] : __( '(no title)', 'rankweb' ) ) . '</a> ' . rankweb_ibtn( 'view', sprintf( /* translators: %s: item title. */ __( 'View %s', 'rankweb' ), '' !== $it['title'] ? $it['title'] : __( '(no title)', 'rankweb' ) ), array( 'href' => $it['url'], 'size' => 'sm' ) ),
			'in'     => esc_html( number_format_i18n( $it['links_in'] ) ),
			'out'    => esc_html( number_format_i18n( $it['links_out'] ) ),
			'depth'  => $it['depth'] ? esc_html( number_format_i18n( $it['depth'] ) ) : esc_html__( 'Not reached', 'rankweb' ),
			'issues' => implode( '<br>', $issues ),
		);
	}
	rankweb_seo_extras_simple_table(
		'rankweb-link-audit',
		array(
			'item'   => __( 'Item', 'rankweb' ),
			'in'     => __( 'Links in', 'rankweb' ),
			'out'    => __( 'Links out', 'rankweb' ),
			'depth'  => __( 'Clicks from home', 'rankweb' ),
			'issues' => __( 'Findings', 'rankweb' ),
		),
		$cells,
		array(
			'per_page' => $per,
			'total'    => $data['total'],
			'primary'  => 'item',
			'empty'    => $sum['at'] ? __( 'Nothing to list here.', 'rankweb' ) : __( 'The audit has not run yet.', 'rankweb' ),
		)
	);
}
