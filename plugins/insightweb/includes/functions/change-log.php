<?php
/**
 * The change log: InsightWeb notes what changed on the site by itself, so the figures can be read against it. A page
 * published, changed or taken down; plugins, themes or WordPress updated; a plugin switched on or off; the theme
 * switched; a recommendation marked done.
 *
 * Rows in obs, beside the notes typed by hand (site-notes.php): src note, metric auto, period note (never rolled up),
 * d = the site day, kw_id 0, page = the page path ('' for the whole site), page_key = md5 of kind and path,
 * txt = "kind: label", value = a count for the counted kinds. One row per page, kind and day: a later change that day
 * adds its label to the row (or its count to the value).
 *
 * Stored: the kind, the page path and short fixed labels. Never a user, a name or any content text. SEO titles and
 * descriptions of Rank Math and Yoast are noticed by their meta keys only; their code is never called.
 * Nothing runs on page views: the hooks fire on writes (admin, REST, WP-CLI, cron, the updater).
 *
 * Switch: Settings, Reports and counting, Record site changes (option insightweb_change_log; absent means on).
 * Filter insightweb_change_log_kinds: the kinds written.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_CHANGE_LOG_OPTION = 'insightweb_change_log'; // 1 on, 0 off; absent means on.
const INSIGHTWEB_CHANGE_RECENT     = 2; // Days: a post dated further back than this, when published, is an import, not news.
const INSIGHTWEB_CHANGE_KEEP_DAYS  = 90; // Days an automatic note is kept; the retention step removes older ones (owner, 11 Dec 2026). Owner notes are never removed here.

/** Every kind the change log writes. */
function insightweb_change_kinds(): array {
	return array( 'post-published', 'post-updated', 'post-unpublished', 'plugin-updated', 'plugin-switched', 'theme-updated', 'theme-switched', 'core-updated', 'rec-done' );
}

/** Whether the change log is on (absent option: on). */
function insightweb_change_log_on(): bool {
	return '0' !== (string) get_option( INSIGHTWEB_CHANGE_LOG_OPTION, '1' );
}

/** Whether a kind is written: the switch is on and the filter keeps the kind. */
function insightweb_change_wanted( string $kind ): bool {
	return insightweb_change_log_on() && in_array( $kind, (array) apply_filters( 'insightweb_change_log_kinds', insightweb_change_kinds() ), true );
}

/** The site day of a time (Y-m-d, in the site time zone). */
function insightweb_change_day( int $time ): string {
	return (string) wp_date( 'Y-m-d', $time );
}

/** Whether a post dated $date (Unix time, GMT) is recent enough at $now for a "published" note. */
function insightweb_change_recent( int $date, int $now ): bool {
	return $date >= $now - INSIGHTWEB_CHANGE_RECENT * DAY_IN_SECONDS;
}

/* ---------- What changed (pure) ---------- */

/**
 * What a change to a post is worth noting as. Each side has title, slug, status, seo_title, seo_desc and len (content
 * length in characters).
 *
 * @return string post-published, post-unpublished, post-updated, or '' when nothing is worth noting.
 */
function insightweb_change_kind( array $before, array $after ): string {
	$was = 'publish' === (string) ( $before['status'] ?? '' );
	$is  = 'publish' === (string) ( $after['status'] ?? '' );
	if ( ! $was && $is ) {
		return 'post-published';
	}
	if ( $was && ! $is ) {
		return 'post-unpublished';
	}
	if ( ! $is ) {
		return '';
	}
	return array() !== insightweb_change_post_labels( $before, $after ) ? 'post-updated' : '';
}

/**
 * The labels of a post change: what changed, in a fixed order. Content counts when its length moved by 10% or more.
 *
 * @return string[]
 */
function insightweb_change_post_labels( array $before, array $after ): array {
	$out = array();
	foreach ( array(
		'title'     => __( 'Title changed', 'insightweb' ),
		'slug'      => __( 'Address changed', 'insightweb' ),
		'seo_title' => __( 'SEO title changed', 'insightweb' ),
		'seo_desc'  => __( 'SEO description changed', 'insightweb' ),
	) as $field => $label ) {
		if ( (string) ( $before[ $field ] ?? '' ) !== (string) ( $after[ $field ] ?? '' ) ) {
			$out[] = $label;
		}
	}
	$from = (int) ( $before['len'] ?? 0 );
	$to   = (int) ( $after['len'] ?? 0 );
	if ( $from !== $to && ( 0 === $from || abs( $to - $from ) * 10 >= $from ) ) {
		$out[] = __( 'Content changed', 'insightweb' );
	}
	return $out;
}

/** The label of a post change of a kind (insightweb_change_kind()). */
function insightweb_change_label( string $kind, array $before, array $after ): string {
	if ( 'post-published' === $kind ) {
		return __( 'Page published', 'insightweb' );
	}
	if ( 'post-unpublished' === $kind ) {
		return __( 'Page taken down', 'insightweb' );
	}
	return implode( ', ', insightweb_change_post_labels( $before, $after ) );
}

/** The label of a counted kind for a count. */
function insightweb_change_count_label( string $kind, int $n ): string {
	switch ( $kind ) {
		case 'plugin-updated':
			/* translators: %d: number of plugins. */
			return sprintf( _n( '%d plugin updated', '%d plugins updated', $n, 'insightweb' ), $n );
		case 'theme-updated':
			/* translators: %d: number of themes. */
			return sprintf( _n( '%d theme updated', '%d themes updated', $n, 'insightweb' ), $n );
		case 'plugin-switched':
			/* translators: %d: number of plugins. */
			return sprintf( _n( '%d plugin switched on or off', '%d plugins switched on or off', $n, 'insightweb' ), $n );
		case 'core-updated':
			return __( 'WordPress updated', 'insightweb' );
	}
	return '';
}

/**
 * What an upgrader_process_complete payload is worth noting as. Installs and translation updates are not noted (a new
 * plugin is noted when it is switched on).
 *
 * @param array $extra The hook's second argument: type, action, plugin or plugins, theme or themes.
 * @return array{0: string, 1: string, 2: int}|array{} [kind, label, count], or empty.
 */
function insightweb_change_upgrade( array $extra ): array {
	if ( 'update' !== (string) ( $extra['action'] ?? '' ) ) {
		return array();
	}
	$type = (string) ( $extra['type'] ?? '' );
	if ( 'core' === $type ) {
		return array( 'core-updated', insightweb_change_count_label( 'core-updated', 1 ), 1 );
	}
	if ( ! in_array( $type, array( 'plugin', 'theme' ), true ) ) {
		return array();
	}
	$many = (array) ( $extra[ $type . 's' ] ?? array() );
	$n    = $many ? count( $many ) : ( empty( $extra[ $type ] ) ? 0 : 1 );
	if ( $n < 1 ) {
		return array();
	}
	$kind = $type . '-updated';
	return array( $kind, insightweb_change_count_label( $kind, $n ), $n );
}

/* ---------- Display (pure) ---------- */

/** What an automatic note reads as: its label, then the page in brackets. Text with no known kind is left as it is. */
function insightweb_change_note_text( string $txt, string $page ): string {
	if ( 1 !== preg_match( '/^([a-z]+-[a-z]+): (.+)$/s', $txt, $m ) || ! in_array( $m[1], insightweb_change_kinds(), true ) ) {
		return $txt;
	}
	return '' !== $page ? $m[2] . ' (' . $page . ')' : $m[2];
}

/** A day's notes for the chart, shortened: the first $max, then how many more. */
function insightweb_change_by_day_short( array $texts, int $max = 3 ): string {
	$more = count( $texts ) - $max;
	$head = implode( ' · ', array_slice( $texts, 0, $max ) );
	/* translators: %d: number of further notes that day. */
	return $more > 0 ? $head . ' · ' . sprintf( _n( 'and %d more change', 'and %d more changes', $more, 'insightweb' ), $more ) : $head;
}

/* ---------- Writing the notes ---------- */

/**
 * What this request already knows of each note: day|key => [labels, value, written]. Pass true to forget (tests).
 *
 * @return array<string, array{labels: string[], value: int}>
 */
function &insightweb_change_seen( bool $reset = false ): array {
	static $seen = array();
	if ( $reset ) {
		$seen = array();
	}
	return $seen;
}

if ( ! function_exists( 'insightweb_change_note_stored' ) ) {
	/** The automatic note already stored for a day and key: txt and value, or null. */
	function insightweb_change_note_stored( string $day, string $page_key ): ?array {
		global $wpdb;
		if ( ! function_exists( 'insightweb_si_ready' ) || ! insightweb_si_ready() ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT txt, value FROM %i WHERE src = 'note' AND metric = 'auto' AND period = 'note' AND d = %s AND kw_id = 0 AND page_key = %s", insightweb_si_table( 'obs' ), $day, $page_key ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $row ? $row : null;
	}
}

/** Load a note into what this request knows (from the stored row the first time). Returns its slot id. */
function insightweb_change_slot( string $kind, string $day, string $key ): string {
	$seen = &insightweb_change_seen();
	$id   = $day . '|' . $key;
	if ( ! isset( $seen[ $id ] ) ) {
		$old         = insightweb_change_note_stored( $day, $key );
		$txt         = (string) ( $old['txt'] ?? '' );
		$prefix      = $kind . ': ';
		$seen[ $id ] = array(
			'labels' => ( '' !== $txt && 0 === strpos( $txt, $prefix ) ) ? explode( ', ', substr( $txt, strlen( $prefix ) ) ) : array(),
			'value'  => (int) ( $old['value'] ?? 0 ),
		);
	}
	return $id;
}

/** Store one automatic note row. */
function insightweb_change_write( string $kind, string $path, string $day, string $key, string $label_text, ?int $value ): void {
	if ( ! function_exists( 'insightweb_si_obs_put' ) ) {
		return;
	}
	insightweb_si_obs_put(
		0,
		$path,
		'note',
		'auto',
		'note',
		$day,
		array(
			'txt'      => $kind . ': ' . $label_text,
			'page_key' => $key,
			'value'    => $value,
		)
	);
}

/**
 * Note a change: one row per page, kind and day. A label already in today's note is not written again; a new one is
 * added to it.
 *
 * @param string $kind  One of insightweb_change_kinds().
 * @param string $path  Page path, or '' for the whole site.
 * @param string $label Short fixed label.
 * @param int    $time  When (Unix time); 0 for now.
 */
function insightweb_change_note( string $kind, string $path, string $label, int $time = 0 ): void {
	if ( '' === $label || ! insightweb_change_wanted( $kind ) ) {
		return;
	}
	$day  = insightweb_change_day( $time ? $time : time() );
	$key  = md5( $kind . '|' . $path );
	$id   = insightweb_change_slot( $kind, $day, $key );
	$seen = &insightweb_change_seen();
	$new  = array_values( array_diff( explode( ', ', $label ), $seen[ $id ]['labels'] ) );
	if ( array() === $new ) {
		return;
	}
	$seen[ $id ]['labels'] = array_merge( $seen[ $id ]['labels'], $new );
	insightweb_change_write( $kind, $path, $day, $key, implode( ', ', $seen[ $id ]['labels'] ), null );
}

/** Note a counted, site-wide change (updates, plugins switched): the day's count goes up by $n. */
function insightweb_change_count( string $kind, int $n, int $time = 0 ): void {
	if ( $n < 1 || ! insightweb_change_wanted( $kind ) ) {
		return;
	}
	$day                  = insightweb_change_day( $time ? $time : time() );
	$key                  = md5( $kind . '|' );
	$id                   = insightweb_change_slot( $kind, $day, $key );
	$seen                 = &insightweb_change_seen();
	$seen[ $id ]['value'] = $seen[ $id ]['value'] + $n;
	insightweb_change_write( $kind, '', $day, $key, insightweb_change_count_label( $kind, $seen[ $id ]['value'] ), $seen[ $id ]['value'] );
}

/**
 * Note a recommendation marked done. Its page when the target is a path; a search term or group is not stored.
 *
 * @param array $issue The issue row (type, target).
 * @param int   $time  When; 0 for now.
 */
function insightweb_change_rec_done( array $issue, int $time = 0 ): void {
	$type   = (string) ( $issue['type'] ?? '' );
	$target = (string) ( $issue['target'] ?? '' );
	$labels = insightweb_rec_type_labels(); // always loaded (includes/functions/rec-labels.php), so cron and WP-CLI read the label too
	/* translators: %s: the kind of recommendation. */
	$label = sprintf( __( 'Recommendation done: %s', 'insightweb' ), (string) ( $labels[ $type ] ?? $type ) );
	insightweb_change_note( 'rec-done', 0 === strpos( $target, '/' ) ? $target : '', $label, $time );
}

/* ---------- Retention ---------- */

/** How many days an automatic note is kept (filter insightweb_change_keep_days; 1 to 3650). */
function insightweb_change_keep_days(): int {
	return max( 1, min( 3650, (int) apply_filters( 'insightweb_change_keep_days', INSIGHTWEB_CHANGE_KEEP_DAYS ) ) );
}

/** The day before which automatic notes are removed, for a site day (Y-m-d). Pure. */
function insightweb_change_prune_before( string $today ): string {
	return ( new DateTimeImmutable( $today ) )->modify( '-' . insightweb_change_keep_days() . ' days' )->format( 'Y-m-d' );
}

/**
 * Removes automatic notes older than the keep days. Owner notes (metric site) are never removed here. Called by the
 * retention step (insightweb_si_rollup), so it runs on the daily job; returns the rows removed.
 */
function insightweb_change_prune(): int {
	global $wpdb;
	if ( ! function_exists( 'insightweb_si_ready' ) || ! insightweb_si_ready() ) {
		return 0;
	}
	$today = wp_date( 'Y-m-d' );
	return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE src = 'note' AND metric = 'auto' AND period = 'note' AND d < %s", insightweb_si_table( 'obs' ), insightweb_change_prune_before( $today ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/* ---------- The hooks ---------- */

/** The SEO meta keys noticed: key => field. */
function insightweb_change_seo_keys(): array {
	return array(
		'rank_math_title'       => 'seo_title',
		'_yoast_wpseo_title'    => 'seo_title',
		'rank_math_description' => 'seo_desc',
		'_yoast_wpseo_metadesc' => 'seo_desc',
	);
}

/** Whether a post is one whose changes are noted: a public post type, not a revision or autosave. */
function insightweb_change_post_counts( $post ): bool {
	return $post instanceof WP_Post && 'revision' !== $post->post_type && is_post_type_viewable( $post->post_type );
}

/** The fields compared, read from a post (the content only as a length). */
function insightweb_change_post_fields( WP_Post $p ): array {
	return array(
		'title'  => (string) $p->post_title,
		'slug'   => (string) $p->post_name,
		'status' => (string) $p->post_status,
		'len'    => strlen( (string) $p->post_content ),
	);
}

/** The path a post has when published (also for one just taken down or put in the bin). */
function insightweb_change_post_path( WP_Post $p ): string {
	$c              = clone $p;
	$c->post_status = 'publish';
	$c->post_name   = (string) preg_replace( '/__trashed$/', '', (string) $c->post_name );
	$url            = get_permalink( $c );
	return is_string( $url ) && function_exists( 'insightweb_si_path' ) ? insightweb_si_page_key( $url ) : '';
}

/** Posts created in this request (their first meta is not a change). Pass true to forget (tests). */
function &insightweb_change_new_posts( bool $reset = false ): array {
	static $ids = array();
	if ( $reset ) {
		$ids = array();
	}
	return $ids;
}

// A published page edited: title, address or content length.
add_action(
	'post_updated',
	function ( $id, $after, $before ) {
		if ( ! insightweb_change_post_counts( $after ) || 'publish' !== $after->post_status || ! $before instanceof WP_Post || 'publish' !== $before->post_status ) {
			return;
		}
		$b    = insightweb_change_post_fields( $before );
		$a    = insightweb_change_post_fields( $after );
		$kind = insightweb_change_kind( $b, $a );
		if ( '' !== $kind ) {
			insightweb_change_note( $kind, insightweb_change_post_path( $after ), insightweb_change_label( $kind, $b, $a ) );
		}
	},
	10,
	3
);

// A page published or taken down. Published posts dated more than two days back (imports) are not noted.
add_action(
	'transition_post_status',
	function ( $to, $from, $post ) {
		if ( $to === $from || ! insightweb_change_post_counts( $post ) ) {
			return;
		}
		if ( in_array( $from, array( 'new', 'auto-draft' ), true ) ) {
			$new                    = &insightweb_change_new_posts();
			$new[ (int) $post->ID ] = true;
		}
		$kind = insightweb_change_kind( array( 'status' => (string) $from ), array( 'status' => (string) $to ) );
		if ( 'post-published' === $kind && ! insightweb_change_recent( (int) strtotime( (string) $post->post_date_gmt . ' UTC' ), time() ) ) {
			return;
		}
		if ( '' !== $kind ) {
			insightweb_change_note( $kind, insightweb_change_post_path( $post ), insightweb_change_label( $kind, array(), array() ) );
		}
	},
	10,
	3
);

/** A published page's SEO title or description set or changed (Rank Math or Yoast, by meta key). */
function insightweb_change_seo_meta( $meta_id, $object_id, $meta_key ): void {
	$keys = insightweb_change_seo_keys();
	if ( ! isset( $keys[ $meta_key ] ) || isset( insightweb_change_new_posts()[ (int) $object_id ] ) ) {
		return;
	}
	$post = get_post( (int) $object_id );
	if ( ! insightweb_change_post_counts( $post ) || 'publish' !== $post->post_status ) {
		return;
	}
	$label = 'seo_title' === $keys[ $meta_key ] ? __( 'SEO title changed', 'insightweb' ) : __( 'SEO description changed', 'insightweb' );
	insightweb_change_note( 'post-updated', insightweb_change_post_path( $post ), $label );
}
add_action( 'updated_post_meta', 'insightweb_change_seo_meta', 10, 3 );
add_action( 'added_post_meta', 'insightweb_change_seo_meta', 10, 3 );

// Plugins, themes or WordPress updated (also by the automatic updater at night: the day is the site day).
add_action(
	'upgrader_process_complete',
	function ( $upgrader, $extra = array() ) {
		$u = insightweb_change_upgrade( (array) $extra );
		if ( $u ) {
			insightweb_change_count( $u[0], $u[2] );
		}
	},
	10,
	2
);
add_action( 'activated_plugin', fn() => insightweb_change_count( 'plugin-switched', 1 ) );
add_action( 'deactivated_plugin', fn() => insightweb_change_count( 'plugin-switched', 1 ) );
add_action( 'switch_theme', fn() => insightweb_change_note( 'theme-switched', '', __( 'Theme switched', 'insightweb' ) ) );

/* ---------- Settings: the switch ---------- */

/** Settings row: Record site changes, on or off, with what it stores. */
function insightweb_change_settings_row(): void {
	$on = insightweb_change_log_on();
	echo '<tr><th scope="row">' . esc_html__( 'Record site changes', 'insightweb' ) . '</th><td>';
	echo '<div class="insightweb-setting"><div class="insightweb-setting__head"><span class="insightweb-setting__title">' . insightweb_pill( $on ? 'success' : 'neutral', $on ? __( 'On', 'insightweb' ) : __( 'Off', 'insightweb' ), $on ? 'success' : 'power' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<form class="insightweb-setting__actions" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="insightweb_change_log">';
	wp_nonce_field( 'insightweb_change_log' );
	echo $on // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		? insightweb_btn( __( 'Turn off', 'insightweb' ), 'power', array( 'type' => 'submit', 'name' => 'change_log', 'value' => 'off', 'variant' => 'secondary' ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		: insightweb_btn( __( 'Turn on', 'insightweb' ), 'power', array( 'type' => 'submit', 'name' => 'change_log', 'value' => 'on', 'variant' => 'primary' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form></div>';
	echo '<p class="insightweb-setting__sum">' . esc_html( $on ? __( 'Changes to the site are noted on the Overview chart by themselves.', 'insightweb' ) : __( 'Changes are not noted. Notes already made are kept.', 'insightweb' ) ) . '</p>';
	echo '<div class="insightweb-more"><p class="insightweb-subhead">' . esc_html__( 'What is stored', 'insightweb' ) . '</p><ul>';
	foreach ( array(
		__( 'A dated note when a page is published, taken down, or its title, address, SEO title, SEO description or length of text changes; when plugins, themes or WordPress are updated; when a plugin is switched on or off or the theme is switched; and when a recommendation is marked done.', 'insightweb' ),
		__( 'Only the kind of change, the page address and a short fixed label. No user, name or text of the page is stored, and nothing leaves the site.', 'insightweb' ),
		__( 'One note per page, kind and day. Automatic notes are kept 90 days; notes you add stay until you remove them on the Overview. Turning this off stops new notes.', 'insightweb' ),
	) as $line ) {
		echo '<li>' . esc_html( $line ) . '</li>';
	}
	echo '</ul></div></div></td></tr>';
}
add_action( 'insightweb_si_settings_rows', 'insightweb_change_settings_row', 7 );

add_action(
	'admin_post_insightweb_change_log',
	function () {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'insightweb_change_log' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'insightweb' ), 403 );
		}
		$on = isset( $_POST['change_log'] ) && 'on' === sanitize_key( wp_unslash( $_POST['change_log'] ) );
		update_option( INSIGHTWEB_CHANGE_LOG_OPTION, $on ? 1 : 0, false );
		wp_safe_redirect( add_query_arg( array( 'changelog' => $on ? 'on' : 'off', 'section' => 'reports' ), insightweb_si_return_url( 'settings' ) ) );
		exit;
	}
);

add_action(
	'insightweb_si_settings_notices',
	function () {
		$v = isset( $_GET['changelog'] ) ? sanitize_key( wp_unslash( $_GET['changelog'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- message only.
		if ( 'on' === $v ) {
			wp_admin_notice( esc_html__( 'Site changes are recorded.', 'insightweb' ), array( 'type' => 'success', 'additional_classes' => array( 'inline' ) ) );
		} elseif ( 'off' === $v ) {
			wp_admin_notice( esc_html__( 'Site changes are no longer recorded. Notes already made are kept.', 'insightweb' ), array( 'type' => 'success', 'additional_classes' => array( 'inline' ) ) );
		}
	}
);
