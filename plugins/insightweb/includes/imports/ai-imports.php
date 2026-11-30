<?php
/**
 * AI visibility imports, for any source (1.6.0). Two kinds on the Import screen, matched by column names, with the same
 * preview and confirm as the other imports:
 *
 * - ai_citations: date, page (a URL on this site), query or prompt, engine, count. For exports such as Bing Webmaster
 *   Tools' AI Performance or Search Console's AI report, or any tool's list of cited pages. The column names below are
 *   aliases; a source with other names can be renamed in the file or added with the filter insightweb_si_ai_import_aliases.
 * - prompt_panel: date, prompt, engine, mentioned (yes / no), position in the answer's list, cited URLs. The owner's own
 *   panel of prompts, checked by hand or by any tool.
 *
 * Rows in obs, kw_id 0 (a prompt never becomes a keyword):
 * - ai_cite: metric = engine, period day, page = path, page_key = md5( path|query ), value = count, txt = query.
 * - ai_prompt: metric = engine, period check (never rolled up), page = the first cited page of this site or '', page_key = md5( prompt ),
 *   value = 1 mentioned / 0 not, pos = position in the list, txt = prompt.
 * No prompts, engines or names ship with the plugin.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Column names per role, lower case. Filter insightweb_si_ai_import_aliases.
 *
 * @return array<string, string[]>
 */
function insightweb_si_ai_import_aliases(): array {
	return (array) apply_filters(
		'insightweb_si_ai_import_aliases',
		array(
			'date'      => array( 'date', 'day', 'month', 'week', 'checked', 'checked on' ),
			'page'      => array( 'page', 'url', 'cited url', 'cited page', 'top pages', 'landing page', 'address' ),
			'query'     => array( 'query', 'prompt', 'grounding query', 'grounding queries', 'top queries', 'question', 'search term' ),
			'engine'    => array( 'engine', 'platform', 'assistant', 'surface', 'ai engine', 'model', 'source', 'product' ),
			'count'     => array( 'citations', 'cited', 'times cited', 'citation count', 'mentions', 'count', 'references' ),
			'mentioned' => array( 'mentioned', 'brand mentioned', 'mention', 'included', 'present' ),
			'position'  => array( 'position', 'rank', 'list position', 'order' ),
			'cited'     => array( 'cited urls', 'cited url', 'citations urls', 'sources', 'links' ),
		)
	);
}

/**
 * The column playing a role: an exact alias first, then one that contains it.
 *
 * @param string[] $head Header (lower case).
 * @param string   $role A key of insightweb_si_ai_import_aliases().
 * @param string[] $not  Columns already taken.
 */
function insightweb_si_ai_col( array $head, string $role, array $not = array() ): string {
	$names = insightweb_si_ai_import_aliases()[ $role ] ?? array();
	$free  = array_values( array_diff( $head, $not ) );
	foreach ( $names as $n ) {
		if ( in_array( $n, $free, true ) ) {
			return $n;
		}
	}
	foreach ( $names as $n ) {
		foreach ( $free as $h ) {
			if ( strlen( $n ) > 3 && false !== strpos( $h, $n ) ) {
				return $h;
			}
		}
	}
	return '';
}

/**
 * An engine name as a short metric key: "Microsoft Copilot" → microsoft-copilot, empty → other.
 *
 * @param string $v Cell text.
 */
function insightweb_si_ai_engine( string $v ): string {
	$k = trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( $v ) ), '-' );
	return '' === $k ? 'other' : substr( $k, 0, 24 );
}

/**
 * Yes / no in the usual spellings, or null.
 *
 * @param string $v Cell text.
 */
function insightweb_si_ai_bool( string $v ): ?int {
	$v = strtolower( trim( $v ) );
	if ( in_array( $v, array( '1', 'yes', 'y', 'true', 'mentioned', 'x', '✓', 'ja', 'si', 'sí', 'oui' ), true ) ) {
		return 1;
	}
	if ( in_array( $v, array( '0', 'no', 'n', 'false', 'not mentioned', '-', '–', '', 'nein', 'non' ), true ) ) {
		return 0;
	}
	return null;
}

/**
 * A date cell as Y-m-d (a month as its first day), '' when empty, null when not a date.
 *
 * @param string $v Cell text.
 */
function insightweb_si_ai_day( string $v ): ?string {
	$v = trim( $v );
	if ( '' === $v ) {
		return '';
	}
	if ( preg_match( '/^(\d{4})-(\d{2})$/', $v, $m ) ) {
		return $m[1] . '-' . $m[2] . '-01';
	}
	$ts = strtotime( $v );
	return $ts ? gmdate( 'Y-m-d', $ts ) : null;
}

/**
 * Read an AI import into the records the preview and the store use.
 *
 * @param string $kind ai_citations or prompt_panel.
 * @param string $raw  File or pasted text.
 * @return array{error: string, cols: array<string, string>, recs: array}
 */
function insightweb_si_ai_read( string $kind, string $raw ): array {
	$out                 = array(
		'error' => '',
		'cols'  => array(),
		'recs'  => array(),
	);
	list( $head, $rows ) = insightweb_si_parse_table( $raw );
	if ( ! $head ) {
		$out['error'] = __( 'No header row was found. The first line should name the columns.', 'insightweb' );
		return $out;
	}
	$today = wp_date( 'Y-m-d' );
	$taken = array();
	$cols  = array();
	$roles = 'ai_citations' === $kind ? array( 'date', 'page', 'count', 'engine', 'query' ) : array( 'date', 'cited', 'mentioned', 'position', 'engine', 'query' );
	foreach ( $roles as $role ) {
		$c = insightweb_si_ai_col( $head, $role, $taken );
		if ( '' !== $c ) {
			$cols[ $role ] = $c;
			$taken[]       = $c;
		}
	}
	$need = 'ai_citations' === $kind ? array( 'page' => __( 'No page or URL column was found.', 'insightweb' ) ) : array(
		'query'     => __( 'No prompt column was found.', 'insightweb' ),
		'mentioned' => __( 'No Mentioned column (yes / no) was found.', 'insightweb' ),
	);
	foreach ( $need as $role => $msg ) {
		if ( empty( $cols[ $role ] ) ) {
			$out['error'] = $msg;
			return $out;
		}
	}
	$names = array(
		'date'      => __( 'Day', 'insightweb' ),
		'page'      => __( 'Page', 'insightweb' ),
		'query'     => 'ai_citations' === $kind ? __( 'Query', 'insightweb' ) : __( 'Prompt', 'insightweb' ),
		'engine'    => __( 'Engine', 'insightweb' ),
		'count'     => __( 'Citations', 'insightweb' ),
		'mentioned' => __( 'Mentioned', 'insightweb' ),
		'position'  => __( 'Position', 'insightweb' ),
		'cited'     => __( 'Cited URLs', 'insightweb' ),
	);
	foreach ( $cols as $role => $c ) {
		$out['cols'][ $names[ $role ] ] = $c;
	}
	$cell = fn( array $r, string $role ) => isset( $cols[ $role ] ) ? trim( sanitize_text_field( (string) ( $r[ $cols[ $role ] ] ?? '' ) ) ) : '';
	foreach ( $rows as $i => $r ) {
		$day    = insightweb_si_ai_day( $cell( $r, 'date' ) );
		$engine = insightweb_si_ai_engine( $cell( $r, 'engine' ) );
		$query  = mb_substr( $cell( $r, 'query' ), 0, 255 );
		$why    = null === $day ? __( 'not a date', 'insightweb' ) : '';
		$day    = '' === (string) $day ? $today : (string) $day;
		if ( 'ai_citations' === $kind ) {
			$url   = $cell( $r, 'page' );
			$path  = '' !== $url ? insightweb_si_path( 0 === strpos( $url, '/' ) ? home_url( $url ) : $url ) : '';
			$count = '' !== $cell( $r, 'count' ) ? insightweb_si_import_number( $cell( $r, 'count' ) ) : 1.0;
			$why   = '' !== $why ? $why : ( '' === $path ? __( 'not a page on this site', 'insightweb' ) : ( null === $count ? __( 'the count is not a number', 'insightweb' ) : '' ) );
			$out['recs'][] = array(
				'n'     => $i + 2,
				'term'  => '' !== $path ? $path : $url,
				'value' => $count,
				'txt'   => $query,
				'd'     => $day,
				'extra' => array( 'engine' => $engine ),
				'why'   => $why,
				'other' => false,
			);
			continue;
		}
		$said  = insightweb_si_ai_bool( $cell( $r, 'mentioned' ) );
		$posv  = $cell( $r, 'position' );
		$first = '';
		foreach ( preg_split( '/[\s,;|]+/', $cell( $r, 'cited' ) ) as $u ) {
			$p = '' !== $u ? insightweb_si_path( $u ) : '';
			if ( '' !== $p && preg_match( '#^https?://#i', $u ) ) {
				$first = $p;
				break;
			}
		}
		$why           = '' !== $why ? $why : ( '' === $query ? __( 'no prompt', 'insightweb' ) : ( null === $said ? __( 'Mentioned is not yes or no', 'insightweb' ) : '' ) );
		$out['recs'][] = array(
			'n'     => $i + 2,
			'term'  => $query,
			'value' => null === $said ? null : (float) $said,
			'txt'   => $query,
			'd'     => $day,
			'extra' => array(
				'engine' => $engine,
				'pos'    => is_numeric( $posv ) ? (float) $posv : null,
				'page'   => $first,
			),
			'why'   => $why,
			'other' => false,
		);
	}
	return $out;
}

/**
 * Store an AI import (after the preview was confirmed).
 *
 * @param string $kind ai_citations or prompt_panel.
 * @param string $raw  File or pasted text.
 * @return array{rows: int, skipped: int, error: string}
 */
function insightweb_si_ai_import( string $kind, string $raw ): array {
	$read = insightweb_si_ai_read( $kind, $raw );
	$out  = array(
		'rows'    => 0,
		'skipped' => 0,
		'error'   => $read['error'],
	);
	if ( '' !== $read['error'] ) {
		return $out;
	}
	foreach ( $read['recs'] as $r ) {
		if ( '' !== $r['why'] ) {
			++$out['skipped'];
			continue;
		}
		$cite = 'ai_citations' === $kind;
		$page = $cite ? (string) $r['term'] : (string) $r['extra']['page'];
		$ok   = insightweb_si_obs_put(
			0,
			$page,
			$cite ? 'ai_cite' : 'ai_prompt',
			(string) $r['extra']['engine'],
			$cite ? 'day' : 'check', // a check keeps its own date: the monthly rollup takes only day rows
			(string) $r['d'],
			array(
				'value'    => $r['value'],
				'pos'      => $cite ? null : $r['extra']['pos'],
				'txt'      => (string) $r['txt'],
				'page_key' => md5( $cite ? $page . '|' . $r['txt'] : (string) $r['txt'] ),
			)
		);
		$ok ? ++$out['rows'] : ++$out['skipped'];
	}
	return $out;
}

add_filter(
	'insightweb_si_import_kinds',
	function ( $kinds ) {
		$kinds['ai_citations'] = __( 'AI citations (any source: date, page or URL, query or prompt, engine, count)', 'insightweb' );
		$kinds['prompt_panel'] = __( 'Prompt panel (date, prompt, engine, mentioned yes / no, position, cited URLs)', 'insightweb' );
		return $kinds;
	}
);
add_filter( 'insightweb_si_import_plain_kinds', fn( $k ) => array_merge( (array) $k, array( 'ai_citations', 'prompt_panel' ) ) );
add_filter(
	'insightweb_si_import_read_pre',
	function ( $pre, string $kind, string $raw ) {
		return in_array( $kind, array( 'ai_citations', 'prompt_panel' ), true ) ? insightweb_si_ai_read( $kind, $raw ) : $pre;
	},
	10,
	3
);
add_filter(
	'insightweb_si_import_run',
	function ( $out, string $kind, string $raw ) {
		return in_array( $kind, array( 'ai_citations', 'prompt_panel' ), true ) ? insightweb_si_ai_import( $kind, $raw ) : $out;
	},
	10,
	3
);
// Detect: a Mentioned column and a prompt column is a prompt panel; a citations column is an AI citations export.
add_filter(
	'insightweb_si_import_detect_pre',
	function ( $pre, array $head ) {
		if ( '' !== insightweb_si_ai_col( $head, 'mentioned' ) && '' !== insightweb_si_ai_col( $head, 'query' ) ) {
			return array(
				'kind' => 'prompt_panel',
				'note' => __( 'Prompt and Mentioned columns: read as a prompt panel.', 'insightweb' ),
			);
		}
		foreach ( $head as $h ) {
			if ( false !== strpos( $h, 'citation' ) || false !== strpos( $h, 'cited' ) ) {
				return array(
					'kind' => 'ai_citations',
					'note' => __( 'A citations column: read as AI citations.', 'insightweb' ),
				);
			}
		}
		return $pre;
	},
	10,
	2
);

/** Overview box: imported AI citations and the prompt panel's mention rate. */
function insightweb_si_box_ai_visibility(): void {
	global $wpdb;
	$o     = insightweb_si_table( 'obs' );
	$since = wp_date( 'Y-m-d', time() - 90 * DAY_IN_SECONDS );
	$pages = insightweb_si_ready() ? (array) $wpdb->get_results( $wpdb->prepare( "SELECT page, SUM(value) n, COUNT(DISTINCT metric) e FROM %i WHERE src = 'ai_cite' AND d >= %s GROUP BY page_key, page ORDER BY n DESC LIMIT 200", $o, $since ) ) : array(); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$by    = array();
	foreach ( $pages as $p ) { // page_key is page|query: add the queries of one page together.
		$by[ $p->page ] = ( $by[ $p->page ] ?? 0 ) + (float) $p->n;
	}
	arsort( $by );
	$rate = insightweb_si_ready() ? (array) $wpdb->get_results( $wpdb->prepare( "SELECT DATE_FORMAT(d, '%%Y-%%m') m, metric, AVG(value) r, COUNT(*) n FROM %i WHERE src = 'ai_prompt' AND d >= %s AND value IS NOT NULL GROUP BY m, metric ORDER BY m DESC, metric LIMIT 24", $o, wp_date( 'Y-m-01', time() - 180 * DAY_IN_SECONDS ) ) ) : array(); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( ! $by && ! $rate ) {
		echo '<p>' . esc_html__( 'Nothing imported yet. Settings → Import takes AI citation exports and your own prompt panel, from any source.', 'insightweb' ) . '</p>';
		return;
	}
	if ( $by ) {
		echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Most-cited pages (90 days)', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Citations', 'insightweb' ) . '</th></tr></thead><tbody>';
		foreach ( array_slice( $by, 0, 10, true ) as $page => $n ) {
			echo '<tr><td><a href="' . esc_url( home_url( (string) $page ) ) . '" target="_blank" rel="noopener">' . esc_html( (string) $page ) . '</a></td><td>' . esc_html( number_format_i18n( $n ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
	if ( $rate ) {
		echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Month', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Engine', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Mentioned in', 'insightweb' ) . '</th></tr></thead><tbody>';
		foreach ( $rate as $r ) {
			/* translators: 1: percent, 2: number of prompts checked. */
			echo '<tr><td>' . esc_html( (string) $r->m ) . '</td><td>' . esc_html( (string) $r->metric ) . '</td><td>' . esc_html( sprintf( __( '%1$s%% of %2$d prompts', 'insightweb' ), number_format_i18n( 100 * (float) $r->r, 0 ), (int) $r->n ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
}
