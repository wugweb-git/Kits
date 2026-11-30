<?php
/**
 * RankWeb PRO, phase F: redirect tools (docs/org/rankweb-org-plan.md (Appendix B), F). One redirect list at a time, as
 * the owner's rule of 10 Oct 2026 asks: with Rank Math's Redirections module on, the list is Rank Math's (this screen
 * reads and adds to it); without Rank Math, RankWeb keeps its own list and serves it (redirect-store.php).
 *
 * Screen: RankWeb → Redirect tools (manage_options). Tools:
 * - Export the redirects as CSV (source, target, code, comparison).
 * - Import a CSV into the list in use, with a dry run (the default) that writes nothing and reports each row. The code
 *   may be 301, 302, 307, 308, 410 or 451 (410/451 need no target). Adds through rankweb_redirect_store_add(); an exact
 *   source already in the list is left alone.
 * - The 404 log as CSV and on screen: Rank Math's (reused, not a second monitor), or RankWeb's own when Rank Math is off.
 * - The .htaccess block: download the Apache directives for the exact redirects, or (only when the setting is on and
 *   the server is Apache or LiteSpeed) write them into the site's .htaccess between RankWeb's markers, a backup first.
 * - Without Rank Math: the editable list (add, edit, delete, switch on or off, search, pages) through the routes below,
 *   and as a plain server-rendered table on the classic screen (redirects-page.php, posts to admin-post.php).
 *
 * Module "redirect-tools" (RankWeb → Settings → Modules). No scheduled job. Categories (a label per source, kept in the
 * option rankweb_redirect_categories) are a tag on the CSV and the screen in either mode; nothing reads them at request time.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/../../rankweb-icons.php';
require_once __DIR__ . '/../../../admin/views/components.php';

require_once __DIR__ . '/class-rankweb-redirects.php';
require_once __DIR__ . '/redirect-store.php'; // the list in use (Rank Math's or RankWeb's own), the matcher, the 404 log
require_once __DIR__ . '/../../../admin/pages/redirects-page.php'; // the plain list on the Redirect tools screen (RankWeb's own list)

const RANKWEB_HTACCESS_MARKER = 'RankWeb Redirects';

/** The active redirects of the list in use (Rank Math's, or RankWeb's own) as rows (source, target, code, comparison). */
function rankweb_redirect_rows(): array {
	global $wpdb;
	if ( 'native' === rankweb_redirect_store() ) {
		return rankweb_redirect_native_rows();
	}
	$table = $wpdb->prefix . 'rank_math_redirections';
	$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT sources, url_to, header_code FROM %i WHERE status = 'active' ORDER BY id", $table ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Rank Math's table, an export the admin asked for
	$out   = array();
	foreach ( $rows as $r ) {
		foreach ( (array) maybe_unserialize( (string) $r['sources'] ) as $src ) {
			$out[] = array(
				'source'     => (string) ( $src['pattern'] ?? '' ),
				'target'     => (string) $r['url_to'],
				'code'       => (string) (int) $r['header_code'],
				'comparison' => (string) ( $src['comparison'] ?? 'exact' ),
				'category'   => rankweb_redirect_category_of( (string) ( $src['pattern'] ?? '' ), (string) ( $src['comparison'] ?? 'exact' ) ),
			);
		}
	}
	return $out;
}

/*
 * Categories. Rank Math's list has no category field and every redirect stays in that one list, so RankWeb keeps only a
 * label per source here (option rankweb_redirect_categories, keyed by comparison and source). It is a tag on the CSV and
 * on this screen: deleting the redirect in Rank Math leaves a harmless label behind, and nothing reads it at request time.
 */

/** The key of a redirect's label: its comparison and its source without slashes at the ends. */
function rankweb_redirect_category_key( string $source, string $comparison ): string {
	return md5( ( 'regex' === $comparison ? 'regex' : 'exact' ) . '|' . ( 'regex' === $comparison ? $source : trim( $source, '/' ) ) );
}

/** A redirect's category, or ''. */
function rankweb_redirect_category_of( string $source, string $comparison ): string {
	$map = (array) get_option( 'rankweb_redirect_categories', array() );
	return (string) ( $map[ rankweb_redirect_category_key( $source, $comparison ) ] ?? '' );
}

/** Set (or, with '', clear) a redirect's category. */
function rankweb_redirect_category_set( string $source, string $comparison, string $category ): void {
	$map = (array) get_option( 'rankweb_redirect_categories', array() );
	$key = rankweb_redirect_category_key( $source, $comparison );
	if ( '' === $category ) {
		unset( $map[ $key ] );
	} else {
		$map[ $key ] = $category;
	}
	update_option( 'rankweb_redirect_categories', $map, false );
}

/** The labels in use with how many redirects carry each, for the screen. */
function rankweb_redirect_category_counts(): array {
	$counts = array_count_values( array_filter( array_map( 'strval', array_values( (array) get_option( 'rankweb_redirect_categories', array() ) ) ) ) );
	ksort( $counts );
	return $counts;
}

add_action(
	'admin_menu',
	function () {
		add_submenu_page( RANKWEB_SEO_MENU, __( 'Redirect tools', 'rankweb' ), __( 'Redirect tools', 'rankweb' ), 'manage_options', 'rankweb-redirects', 'rankweb_redirect_tools_screen' );
	}
);

/* ---------- Export redirects ---------- */

add_action(
	'admin_post_rankweb_redirect_export',
	function () {
		check_admin_referer( 'rankweb_redirect_export' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'rankweb' ), '', array( 'response' => 403 ) );
		}
		$csv = RankWeb_Redirects::to_csv( rankweb_redirect_rows() );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="rankweb-redirects-' . gmdate( 'Ymd-His' ) . '.csv"' );
		header( 'Content-Length: ' . strlen( $csv ) );
		echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a CSV download built by RankWeb_Redirects::to_csv()
		exit;
	}
);

/* ---------- Import redirects ---------- */

/**
 * Import an uploaded CSV into the list in use (Rank Math's, or RankWeb's own when Rank Math is off): checks the upload, reads it, then adds the rows (or, on a dry run, only
 * reports them). The classic handler and POST rankweb/v1/redirects/import both call this.
 *
 * @param array|null    $file      One $_FILES entry ( tmp_name, size, error ), or null when none was sent.
 * @param bool          $apply     Add the redirects (false: a dry run).
 * @param callable|null $is_upload Whether a path is an uploaded file (is_uploaded_file; a test passes its own).
 * @return array { kind, dry, added, lines[] (the first 100), skipped[], error }.
 */
function rankweb_redirect_import_file( ?array $file, bool $apply, ?callable $is_upload = null ): array {
	$is_upload = $is_upload ?? 'is_uploaded_file';
	$dry       = ! $apply;
	$report    = array(
		'kind'    => 'import',
		'dry'     => $dry,
		'added'   => 0,
		'lines'   => array(),
		'skipped' => array(),
		'error'   => '',
	);
	$tmp       = is_array( $file ) ? (string) ( $file['tmp_name'] ?? '' ) : '';
	if ( '' === $tmp || ( isset( $file['error'] ) && UPLOAD_ERR_OK !== (int) $file['error'] ) || ! $is_upload( $tmp ) ) {
		$report['error'] = __( 'Choose a CSV file.', 'rankweb' );
		return $report;
	}
	if ( (int) ( $file['size'] ?? 0 ) > 5 * MB_IN_BYTES ) {
		$report['error'] = __( 'The file is larger than 5 MB.', 'rankweb' );
		return $report;
	}
	$text   = (string) file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- an uploaded CSV in the PHP temp dir
	$parsed = RankWeb_Redirects::from_csv( $text );
	if ( '' !== $parsed['error'] ) {
		$report['error'] = $parsed['error'];
		return $report;
	}
	$n = 0;
	foreach ( $parsed['rows'] as $row ) {
		++$n;
		$v = RankWeb_Redirects::validate( $row );
		if ( '' !== $v['error'] ) {
			/* translators: 1: row number, 2: the reason. */
			$report['skipped'][] = sprintf( __( 'Row %1$d: %2$s', 'rankweb' ), $n, $v['error'] );
			continue;
		}
		$target = in_array( $v['code'], RankWeb_Redirects::GONE, true ) ? '' : rankweb_redirect_abs( $v['target'] );
		if ( 'native' === rankweb_redirect_store() ) { // RankWeb's own list also checks the host, the pattern and loops
			$nv = RankWeb_Redirect_Engine::validate(
				array(
					'source'      => $v['source'],
					'match_type'  => $v['comparison'],
					'destination' => $target,
					'status_code' => $v['code'],
				),
				rankweb_redirect_home_host(),
				rankweb_redirect_allowed_hosts()
			);
			if ( $nv['errors'] ) {
				/* translators: 1: row number, 2: the reason. */
				$report['skipped'][] = sprintf( __( 'Row %1$d: %2$s', 'rankweb' ), $n, implode( ' ', $nv['errors'] ) );
				continue;
			}
		}
		if ( $dry ) {
			++$report['added'];
		} else {
			$pattern = 'regex' === $v['comparison'] || 'native' === rankweb_redirect_store() ? $v['source'] : trim( $v['source'], '/' );
			$id      = rankweb_redirect_store_add( $pattern, $target, $v['comparison'], $v['code'] );
			if ( $id ) {
				if ( '' !== $v['category'] ) {
					rankweb_redirect_category_set( $pattern, $v['comparison'], $v['category'] );
				}
				++$report['added'];
			} else {
				/* translators: %d: row number. */
				$report['skipped'][] = sprintf( __( 'Row %d: already in the list, not allowed (see Settings → Redirect tools for other hosts) or could not be saved.', 'rankweb' ), $n );
				continue;
			}
		}
		if ( count( $report['lines'] ) < 100 ) {
			$report['lines'][] = $v['source'] . ' → ' . ( '' !== $target ? $target : (string) $v['code'] );
		}
	}
	return $report;
}

add_action(
	'admin_post_rankweb_redirect_import',
	function () {
		check_admin_referer( 'rankweb_redirect_import' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'rankweb' ), '', array( 'response' => 403 ) );
		}
		$file   = isset( $_FILES['rankweb_csv'] ) && is_array( $_FILES['rankweb_csv'] ) ? array_map( 'wp_unslash', $_FILES['rankweb_csv'] ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- an upload; tmp_name and size are only read by rankweb_redirect_import_file(), which checks is_uploaded_file()
		$report = rankweb_redirect_import_file( $file, isset( $_POST['rankweb_apply'] ) );
		set_transient( 'rankweb_seo_redirect_report_' . get_current_user_id(), $report, 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=rankweb-redirects' ) );
		exit;
	}
);

/** A target made absolute: a path on this site becomes a full URL; a full URL is kept. */
function rankweb_redirect_abs( string $target ): string {
	$target = trim( $target );
	if ( '' === $target ) {
		return '';
	}
	return preg_match( '~^https?://~i', $target ) ? $target : home_url( '/' . ltrim( $target, '/' ) );
}

/* ---------- 404 log ---------- */

/**
 * The 404 log in use, most recent first: Rank Math's (reused, not a second monitor), or RankWeb's own when Rank Math is off.
 *
 * @param int $limit Rows (the CSV takes 5000, the screen 100).
 * @return array { exists: the log is there, store, enabled (RankWeb's own log is on), rows[ { uri, hits, last_seen, referer, user_agent } ] }.
 */
function rankweb_redirect_404_rows( int $limit ): array {
	global $wpdb;
	if ( 'native' === rankweb_redirect_store() ) {
		$rows = array();
		foreach ( rankweb_404_native_rows( $limit ) as $r ) {
			$rows[] = array(
				'uri'        => $r['path'],
				'hits'       => $r['hits'],
				'last_seen'  => $r['last_seen'],
				'referer'    => '',
				'user_agent' => '',
			);
		}
		return array(
			'exists'  => true,
			'store'   => 'native',
			'enabled' => rankweb_404_enabled(),
			'rows'    => $rows,
		);
	}
	$table  = $wpdb->prefix . 'rank_math_404_logs';
	$exists = (string) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a one-off check for Rank Math's 404 table
	if ( $exists !== $table ) {
		return array(
			'exists'  => false,
			'store'   => 'rankmath',
			'enabled' => true,
			'rows'    => array(),
		);
	}
	$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT uri, times_accessed, accessed, referer, user_agent FROM %i ORDER BY accessed DESC LIMIT %d', $table, max( 1, $limit ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Rank Math's 404 table, shown or exported because the admin asked
	$out  = array();
	foreach ( $rows as $r ) {
		$out[] = array(
			'uri'        => (string) $r['uri'],
			'hits'       => (int) $r['times_accessed'],
			'last_seen'  => (string) $r['accessed'],
			'referer'    => (string) $r['referer'],
			'user_agent' => (string) $r['user_agent'],
		);
	}
	return array(
		'exists'  => true,
		'store'   => 'rankmath',
		'enabled' => true,
		'rows'    => $out,
	);
}

/** The 404 log as CSV text (up to 5000 rows); the referer and user agent are attacker-set, so each cell is made safe for a spreadsheet. */
function rankweb_redirect_404_csv(): string {
	$fh = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- an in-memory stream
	fputcsv( $fh, array( 'uri', 'hits', 'last_seen', 'referer', 'user_agent' ), ',', '"', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- in-memory
	foreach ( rankweb_redirect_404_rows( 5000 )['rows'] as $r ) {
		fputcsv( $fh, array( rankweb_redirect_csv_safe( $r['uri'] ), (string) $r['hits'], $r['last_seen'], rankweb_redirect_csv_safe( $r['referer'] ), rankweb_redirect_csv_safe( $r['user_agent'] ) ), ',', '"', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- in-memory
	}
	rewind( $fh );
	$csv = (string) stream_get_contents( $fh );
	fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- in-memory
	return $csv;
}

add_action(
	'admin_post_rankweb_redirect_404export',
	function () {
		check_admin_referer( 'rankweb_redirect_404export' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'rankweb' ), '', array( 'response' => 403 ) );
		}
		$csv = rankweb_redirect_404_csv();
		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="rankweb-404-log-' . gmdate( 'Ymd-His' ) . '.csv"' );
		header( 'Content-Length: ' . strlen( $csv ) );
		echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a CSV download escaped per field above
		exit;
	}
);

/* ---------- .htaccess ---------- */

/** The .htaccess directive lines for the exact redirects in the list. */
function rankweb_redirect_htaccess_lines(): array {
	$valid = array();
	foreach ( rankweb_redirect_rows() as $row ) {
		$v = RankWeb_Redirects::validate( $row );
		if ( '' === $v['error'] ) {
			$valid[] = $v;
		}
	}
	return RankWeb_Redirects::htaccess_lines( $valid );
}

/** Whether the server is one whose .htaccess is read (Apache or LiteSpeed). */
function rankweb_redirect_apache(): bool {
	$server = isset( $_SERVER['SERVER_SOFTWARE'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) ) : '';
	return false !== strpos( $server, 'apache' ) || false !== strpos( $server, 'litespeed' );
}

/** The block of Apache directives the .htaccess download and the write both use. */
function rankweb_redirect_htaccess_block(): string {
	return '# BEGIN ' . RANKWEB_HTACCESS_MARKER . "\n" . implode( "\n", rankweb_redirect_htaccess_lines() ) . "\n# END " . RANKWEB_HTACCESS_MARKER . "\n";
}

add_action(
	'admin_post_rankweb_redirect_htaccess_download',
	function () {
		check_admin_referer( 'rankweb_redirect_htaccess' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'rankweb' ), '', array( 'response' => 403 ) );
		}
		$block = rankweb_redirect_htaccess_block();
		nocache_headers();
		header( 'Content-Type: text/plain; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="rankweb-htaccess-redirects.txt"' );
		echo $block; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a plain-text download; each line was built by RankWeb_Redirects
		exit;
	}
);

/**
 * Write (or remove) RankWeb's .htaccess block, only when the caller confirmed it: the server asks for the flag whatever
 * the screen did. The classic handler (its tick box) and POST rankweb/v1/redirects/htaccess both call this.
 *
 * @param bool $confirm The editing of .htaccess was confirmed.
 * @param bool $remove  Remove the block instead of writing it.
 * @return array{kind: string, error: string, ok: string}
 */
function rankweb_redirect_htaccess_write( bool $confirm, bool $remove ): array {
	if ( ! $confirm ) {
		return array(
			'kind'  => 'htaccess',
			'error' => __( 'Nothing was changed: confirm that .htaccess may be edited.', 'rankweb' ),
			'ok'    => '',
		);
	}
	return array( 'kind' => 'htaccess' ) + rankweb_redirect_htaccess_apply( $remove );
}

add_action(
	'admin_post_rankweb_redirect_htaccess_write',
	function () {
		check_admin_referer( 'rankweb_redirect_htaccess' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'rankweb' ), '', array( 'response' => 403 ) );
		}
		set_transient( 'rankweb_seo_redirect_report_' . get_current_user_id(), rankweb_redirect_htaccess_write( isset( $_POST['rankweb_confirm'] ), isset( $_POST['rankweb_remove'] ) ), 5 * MINUTE_IN_SECONDS ); // the tick box is the confirmation, checked here
		wp_safe_redirect( admin_url( 'admin.php?page=rankweb-redirects' ) );
		exit;
	}
);

/**
 * Write (or remove) RankWeb's block in the site's .htaccess, a backup first.
 *
 * @param bool $remove Remove the block instead of writing it.
 * @return array{error: string, ok: string}
 */
function rankweb_redirect_htaccess_apply( bool $remove ): array {
	if ( ! RANKWEB_REDIRECT_HTACCESS ) {
		return array(
			'error' => __( 'The .htaccess option is off (RankWeb → Settings → Redirect tools).', 'rankweb' ),
			'ok'    => '',
		);
	}
	if ( ! rankweb_redirect_apache() ) {
		return array(
			'error' => __( 'This server does not read .htaccess (not Apache or LiteSpeed).', 'rankweb' ),
			'ok'    => '',
		);
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/misc.php';
	$path = get_home_path() . '.htaccess';
	global $wp_filesystem;
	if ( ! WP_Filesystem() || ! $wp_filesystem ) {
		return array(
			'error' => __( 'The .htaccess file could not be opened.', 'rankweb' ),
			'ok'    => '',
		);
	}
	if ( $wp_filesystem->exists( $path ) ) {
		if ( ! $wp_filesystem->is_writable( $path ) ) {
			return array(
				'error' => __( 'The .htaccess file is not writable.', 'rankweb' ),
				'ok'    => '',
			);
		}
		$current = $wp_filesystem->get_contents( $path );
		if ( false === $current || ! $wp_filesystem->put_contents( $path . '.rankweb-bak', (string) $current, FS_CHMOD_FILE ) ) {
			return array( 'error' => __( 'A backup of .htaccess could not be written, so nothing was changed.', 'rankweb' ), 'ok' => '' );
		}
	} elseif ( $remove ) {
		return array(
			'error' => '',
			'ok'    => __( 'There was nothing to remove.', 'rankweb' ),
		);
	}
	$lines = $remove ? array() : rankweb_redirect_htaccess_lines();
	if ( ! insert_with_markers( $path, RANKWEB_HTACCESS_MARKER, $lines ) ) {
		return array(
			'error' => __( 'The .htaccess file could not be written.', 'rankweb' ),
			'ok'    => '',
		);
	}
	return array(
		'error' => '',
		/* translators: %d: number of redirects. */
		'ok'    => $remove ? __( 'RankWeb\'s .htaccess block was removed (a backup is at .htaccess.rankweb-bak).', 'rankweb' ) : sprintf( __( '%d redirects written to .htaccess (a backup is at .htaccess.rankweb-bak).', 'rankweb' ), count( $lines ) ),
	);
}

/**
 * Neutralise a spreadsheet formula in a CSV cell (the 404 log's referer and user agent are attacker-set headers): a
 * value that begins with =, +, -, @ or a control character is prefixed with a single quote so a spreadsheet treats it
 * as text, not a formula.
 *
 * @param string $value A cell value.
 */
function rankweb_redirect_csv_safe( string $value ): string {
	return '' !== $value && 1 === preg_match( '/^[=+\-@\t\r]/', $value ) ? "'" . $value : $value;
}

/* ---------- REST ---------- */

add_action( 'rest_api_init', 'rankweb_redirect_register_routes' );

/** A text argument: a string, trimmed, no longer than $max. */
function rankweb_redirect_rest_text( $v ): string {
	return trim( (string) $v );
}

/** Whether a route argument is a string that is not too long (the rule's own checks are the engine's). */
function rankweb_redirect_rest_is_text( $v ): bool {
	return is_string( $v ) && strlen( $v ) <= RankWeb_Redirect_Engine::MAX_DEST;
}

/** The arguments of a rule route; $required says whether source is needed (a new rule). */
function rankweb_redirect_rest_rule_args( bool $required ): array {
	return array(
		'source'      => array(
			'type'              => 'string',
			'required'          => $required,
			'maxLength'         => RankWeb_Redirect_Engine::MAX_SOURCE,
			'sanitize_callback' => 'rankweb_redirect_rest_text',
			'validate_callback' => 'rankweb_redirect_rest_is_text',
		),
		'match_type'  => array(
			'type'    => 'string',
			'enum'    => RankWeb_Redirect_Engine::TYPES,
			'default' => 'exact',
		),
		'destination' => array(
			'type'              => 'string',
			'maxLength'         => RankWeb_Redirect_Engine::MAX_DEST,
			'sanitize_callback' => 'rankweb_redirect_rest_text',
			'validate_callback' => 'rankweb_redirect_rest_is_text',
		),
		'status_code' => array(
			'type'    => 'integer',
			'enum'    => RankWeb_Redirect_Engine::CODES,
			'default' => 301,
		),
		'active'      => array(
			'type'    => 'boolean',
			'default' => true,
		),
	);
}

/**
 * Redirect tools on the shell, under rankweb/v1 (manage_options, the menu entry's capability). Every route is checked by
 * rankweb_rest_can() and validates its own arguments; the rule's fields are checked again by RankWeb_Redirect_Engine
 * before anything is stored. With Rank Math's list in use the list routes answer 409: that list is edited in Rank Math.
 * The exports are downloads: the screen links to the nonce'd admin-post addresses rankweb_redirect_payload() gives.
 *
 *   GET    redirects                    which list is in use, counts, the .htaccess state, the export links
 *   GET    redirects/items              RankWeb's list: search, status, orderby, order, page, per_page
 *   POST   redirects/items              add a redirect: source, match_type, destination, status_code, active
 *   POST   redirects/items/<id>         change a redirect (only the fields sent)
 *   DELETE redirects/items/<id>         delete a redirect
 *   POST   redirects/items/<id>/active  { active } switch a redirect on or off
 *   GET    redirects/404                the 404 log in use, the 100 most recent
 *   POST   redirects/404/purge          empty RankWeb's 404 log
 *   POST   redirects/404/redirect       { path, destination, status_code } a redirect from a logged path (the row leaves the log)
 *   POST   redirects/import             multipart: rankweb_csv (the file) and apply (false: a dry run); the report
 *   POST   redirects/htaccess           { confirm, remove } write (or remove) RankWeb's .htaccess block; refused unless confirm is true
 */
function rankweb_redirect_register_routes(): void {
	$can = rankweb_rest_can( 'manage_options' );
	$id  = array(
		'id' => array(
			'type'     => 'integer',
			'required' => true,
			'minimum'  => 1,
		),
	);
	register_rest_route(
		RANKWEB_REST,
		'/redirects',
		array(
			'methods'             => 'GET',
			'permission_callback' => $can,
			'callback'            => fn() => rest_ensure_response( rankweb_redirect_payload() ),
		)
	);
	register_rest_route(
		RANKWEB_REST,
		'/redirects/items',
		array(
			array(
				'methods'             => 'GET',
				'permission_callback' => $can,
				'args'                => array(
					'search'   => array(
						'type'      => 'string',
						'default'   => '',
						'maxLength' => 100,
					),
					'status'   => array(
						'type'    => 'string',
						'enum'    => array( 'all', 'active', 'inactive' ),
						'default' => 'all',
					),
					'orderby'  => array(
						'type'    => 'string',
						'enum'    => array( 'id', 'source', 'hits', 'last_hit', 'created' ),
						'default' => 'id',
					),
					'order'    => array(
						'type'    => 'string',
						'enum'    => array( 'asc', 'desc' ),
						'default' => 'desc',
					),
					'page'     => array(
						'type'    => 'integer',
						'minimum' => 1,
						'default' => 1,
					),
					'per_page' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 100,
						'default' => 20,
					),
				),
				'callback'            => 'rankweb_redirect_rest_list',
			),
			array(
				'methods'             => 'POST',
				'permission_callback' => $can,
				'args'                => rankweb_redirect_rest_rule_args( true ),
				'callback'            => 'rankweb_redirect_rest_save',
			),
		)
	);
	register_rest_route(
		RANKWEB_REST,
		'/redirects/items/(?P<id>\d+)',
		array(
			array(
				'methods'             => 'POST',
				'permission_callback' => $can,
				'args'                => $id + array_map( fn( $a ) => array_diff_key( $a, array( 'default' => 1 ) ), rankweb_redirect_rest_rule_args( false ) ),
				'callback'            => 'rankweb_redirect_rest_save',
			),
			array(
				'methods'             => 'DELETE',
				'permission_callback' => $can,
				'args'                => $id,
				'callback'            => 'rankweb_redirect_rest_delete',
			),
		)
	);
	register_rest_route(
		RANKWEB_REST,
		'/redirects/items/(?P<id>\d+)/active',
		array(
			'methods'             => 'POST',
			'permission_callback' => $can,
			'args'                => $id + array(
				'active' => array(
					'type'     => 'boolean',
					'required' => true,
				),
			),
			'callback'            => 'rankweb_redirect_rest_active',
		)
	);
	register_rest_route(
		RANKWEB_REST,
		'/redirects/404',
		array(
			'methods'             => 'GET',
			'permission_callback' => $can,
			'callback'            => fn() => rest_ensure_response( rankweb_redirect_404_rows( 100 ) ),
		)
	);
	register_rest_route(
		RANKWEB_REST,
		'/redirects/404/purge',
		array(
			'methods'             => 'POST',
			'permission_callback' => $can,
			'callback'            => 'rankweb_redirect_rest_purge',
		)
	);
	register_rest_route(
		RANKWEB_REST,
		'/redirects/404/redirect',
		array(
			'methods'             => 'POST',
			'permission_callback' => $can,
			'args'                => array(
				'path'        => array(
					'type'              => 'string',
					'required'          => true,
					'maxLength'         => 191,
					'sanitize_callback' => 'rankweb_redirect_rest_text',
					'validate_callback' => 'rankweb_redirect_rest_is_text',
				),
				'destination' => array(
					'type'              => 'string',
					'required'          => true,
					'maxLength'         => RankWeb_Redirect_Engine::MAX_DEST,
					'sanitize_callback' => 'rankweb_redirect_rest_text',
					'validate_callback' => 'rankweb_redirect_rest_is_text',
				),
				'status_code' => array(
					'type'    => 'integer',
					'enum'    => RankWeb_Redirect_Engine::CODES,
					'default' => 301,
				),
			),
			'callback'            => 'rankweb_redirect_rest_from_404',
		)
	);
	register_rest_route(
		RANKWEB_REST,
		'/redirects/import',
		array(
			'methods'             => 'POST',
			'permission_callback' => $can,
			'args'                => array(
				'apply' => array(
					'type'    => 'boolean',
					'default' => false,
				),
			),
			'callback'            => function ( WP_REST_Request $req ) {
				$files = $req->get_file_params();
				return rest_ensure_response( rankweb_redirect_import_file( isset( $files['rankweb_csv'] ) && is_array( $files['rankweb_csv'] ) ? $files['rankweb_csv'] : null, (bool) $req['apply'] ) );
			},
		)
	);
	register_rest_route(
		RANKWEB_REST,
		'/redirects/htaccess',
		array(
			'methods'             => 'POST',
			'permission_callback' => $can,
			'args'                => array(
				'confirm' => array(
					'type'    => 'boolean',
					'default' => false,
				),
				'remove'  => array(
					'type'    => 'boolean',
					'default' => false,
				),
			),
			'callback'            => fn( WP_REST_Request $req ) => rest_ensure_response( rankweb_redirect_htaccess_write( (bool) $req['confirm'], (bool) $req['remove'] ) ),
		)
	);
}

/** What the Redirect tools screen shows before anything is run. */
function rankweb_redirect_payload(): array {
	$post = admin_url( 'admin-post.php' );
	$link = fn( string $action, string $nonce ) => add_query_arg(
		array(
			'action'   => $action,
			'_wpnonce' => wp_create_nonce( $nonce ),
		),
		$post
	);
	$cats = array();
	foreach ( rankweb_redirect_category_counts() as $name => $n ) {
		$cats[] = array(
			'name'  => (string) $name,
			'count' => (int) $n,
		);
	}
	$apache = rankweb_redirect_apache();
	$store  = rankweb_redirect_store();
	return array(
		'store'      => $store,
		'categories' => $cats,
		'log404'     => array(
			'store'   => $store,
			'enabled' => 'native' === $store ? rankweb_404_enabled() : true,
		),
		'hosts'      => rankweb_redirect_allowed_hosts(),
		'htaccess'   => array(
			'count'  => count( rankweb_redirect_htaccess_lines() ),
			'on'     => (bool) RANKWEB_REDIRECT_HTACCESS,
			'apache' => $apache,
			'can'    => (bool) RANKWEB_REDIRECT_HTACCESS && $apache,
		),
		'export'     => array(
			'redirects' => $link( 'rankweb_redirect_export', 'rankweb_redirect_export' ),
			'log404'    => $link( 'rankweb_redirect_404export', 'rankweb_redirect_404export' ),
			'htaccess'  => $link( 'rankweb_redirect_htaccess_download', 'rankweb_redirect_htaccess' ),
		),
	);
}

/* ---------- The screen ---------- */

/** RankWeb → Redirect tools. */
function rankweb_redirect_tools_screen(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to see this.', 'rankweb' ), '', array( 'response' => 403 ) );
	}
	rankweb_ui_page( 'redirects' );
}

/** The screen's body. */
function rankweb_redirect_tools_body(): void {
	$post = admin_url( 'admin-post.php' );
	if ( 'rankmath' === rankweb_redirect_store() ) {
		echo '<p>' . esc_html__( 'Using Rank Math\'s list: redirects live in Rank Math → Redirections. These tools read and write that one list.', 'rankweb' ) . '</p>';
		rankweb_redirect_list_render(); // the button to Rank Math
	} else {
		rankweb_redirect_list_render();
		/* translators: %d: number of redirects. */
		echo '<p>' . esc_html( sprintf( __( 'Rank Math is not active, so RankWeb keeps this site\'s redirect list (%d active). The list is above; below you can import a CSV, export, and write .htaccess.', 'rankweb' ), (int) get_option( 'rankweb_redirect_active', 0 ) ) ) . '</p>';
	}
	$report = get_transient( 'rankweb_seo_redirect_report_' . get_current_user_id() );
	if ( is_array( $report ) ) {
		delete_transient( 'rankweb_seo_redirect_report_' . get_current_user_id() );
		rankweb_redirect_report( $report );
	}

	$cats = rankweb_redirect_category_counts();
	if ( $cats ) {
		$line = array();
		foreach ( $cats as $name => $n ) {
			$line[] = $name . ' (' . number_format_i18n( $n ) . ')';
		}
		echo '<p>' . esc_html__( 'Categories in the CSV:', 'rankweb' ) . ' ' . esc_html( implode( ', ', $line ) ) . '</p>';
	}
	echo rankweb_h( 2, __( 'Export and import', 'rankweb' ), 'download' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	echo '<div class="rankweb-actions"><form method="post" action="' . esc_url( $post ) . '"><input type="hidden" name="action" value="rankweb_redirect_export">';
	wp_nonce_field( 'rankweb_redirect_export' );
	echo rankweb_submit( __( 'Export redirects CSV', 'rankweb' ), 'download' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form>';
	echo '<form method="post" action="' . esc_url( $post ) . '"><input type="hidden" name="action" value="rankweb_redirect_404export">';
	wp_nonce_field( 'rankweb_redirect_404export' );
	echo rankweb_submit( __( 'Export 404 log CSV', 'rankweb' ), 'download' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form></div>';
	echo '<p>' . esc_html__( 'Import a CSV with a "source" column, and target, code (301, 302, 307, 308, 410, 451), comparison (exact or regex) and category (a label of your own; it stays in RankWeb; the Rank Math list is not changed). The dry run reports what would be added and writes nothing.', 'rankweb' ) . '</p>';
	echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( $post ) . '"><input type="hidden" name="action" value="rankweb_redirect_import">';
	wp_nonce_field( 'rankweb_redirect_import' );
	echo '<div class="rankweb-card">';
	echo rankweb_field( 'rankweb-redirect-csv', __( 'CSV file', 'rankweb' ), '<input type="file" id="rankweb-redirect-csv" name="rankweb_csv" accept=".csv,text/csv" required>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo rankweb_field( 'rankweb-redirect-apply', __( 'Mode', 'rankweb' ), '<label class="rankweb-check"><input type="checkbox" id="rankweb-redirect-apply" name="rankweb_apply" value="1"> ' . esc_html__( 'Add the redirects (otherwise it is a dry run)', 'rankweb' ) . '</label>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</div><p class="submit">' . rankweb_submit( __( 'Import redirects', 'rankweb' ), 'upload', 'primary' ) . '</p></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.

	echo rankweb_h( 2, __( 'Apache .htaccess', 'rankweb' ), 'file-text' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	$count = count( rankweb_redirect_htaccess_lines() );
	/* translators: %d: number of redirects. */
	echo '<p>' . esc_html( sprintf( __( '%d exact redirects can go in .htaccess (regex rules stay in Rank Math).', 'rankweb' ), $count ) ) . '</p>';
	echo '<div class="rankweb-actions"><form method="post" action="' . esc_url( $post ) . '"><input type="hidden" name="action" value="rankweb_redirect_htaccess_download">';
	wp_nonce_field( 'rankweb_redirect_htaccess' );
	echo rankweb_submit( __( 'Download the .htaccess block', 'rankweb' ), 'download' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form></div>';
	if ( RANKWEB_REDIRECT_HTACCESS && rankweb_redirect_apache() ) {
		echo '<form method="post" action="' . esc_url( $post ) . '"><input type="hidden" name="action" value="rankweb_redirect_htaccess_write">';
		wp_nonce_field( 'rankweb_redirect_htaccess' );
		echo '<div class="rankweb-card">';
		echo rankweb_field( 'rankweb-ht-confirm', __( 'Write', 'rankweb' ), '<label class="rankweb-check"><input type="checkbox" id="rankweb-ht-confirm" name="rankweb_confirm" value="1"> ' . esc_html__( 'Yes, edit .htaccess (a backup is made first)', 'rankweb' ) . '</label>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo rankweb_field( 'rankweb-ht-remove', __( 'Remove', 'rankweb' ), '<label class="rankweb-check"><input type="checkbox" id="rankweb-ht-remove" name="rankweb_remove" value="1"> ' . esc_html__( 'Remove the block instead of writing it', 'rankweb' ) . '</label>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo '</div><p class="submit">' . rankweb_submit( __( 'Write to .htaccess now', 'rankweb' ), 'save', 'danger' ) . '</p></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	} else {
		echo rankweb_state( 'partial', __( 'Writing to .htaccess is not available', 'rankweb' ), __( 'It is off, or this server is not Apache or LiteSpeed. Turn it on in RankWeb → Settings → Redirect tools. The downloaded block can be pasted by hand.', 'rankweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	}
}

/**
 * Show a redirect-tool report.
 *
 * @param array $report The report.
 */
function rankweb_redirect_report( array $report ): void {
	if ( '' !== (string) $report['error'] ) {
		wp_admin_notice( esc_html( (string) $report['error'] ), array( 'type' => 'error' ) );
		return;
	}
	if ( 'htaccess' === ( $report['kind'] ?? '' ) ) {
		wp_admin_notice( esc_html( (string) ( $report['ok'] ?? '' ) ), array( 'type' => 'success' ) );
		return;
	}
	$head = $report['dry']
		/* translators: %d: number of redirects. */
		? sprintf( __( 'Dry run: %d redirects would be added. Nothing was written.', 'rankweb' ), (int) $report['added'] )
		/* translators: %d: number of redirects. */
		: sprintf( __( '%d redirects added.', 'rankweb' ), (int) $report['added'] );
	wp_admin_notice( esc_html( $head ), array( 'type' => $report['dry'] ? 'info' : 'success' ) );
	foreach ( array(
		'lines'   => __( 'Redirects', 'rankweb' ),
		'skipped' => __( 'Skipped', 'rankweb' ),
	) as $key => $label ) {
		if ( ! empty( $report[ $key ] ) ) {
			echo '<details class="rankweb-more" open><summary>' . esc_html( $label ) . ' (' . esc_html( number_format_i18n( count( $report[ $key ] ) ) ) . ')</summary><ul>';
			foreach ( (array) $report[ $key ] as $line ) {
				echo '<li>' . esc_html( (string) $line ) . '</li>';
			}
			echo '</ul></details>';
		}
	}
}
