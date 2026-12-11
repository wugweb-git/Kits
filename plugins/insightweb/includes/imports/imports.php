<?php
/**
 * Imports for the one Import screen on the Settings tab (plan §5.4): Keyword Planner volumes, Trends averages when the
 * worker can't reach Trends, data.gov.in / IDSP figures for guides, the keyword tools (tool-imports.php), OpenSEO
 * positions, Search Console Links exports and plain keyword lists. No Ahrefs CSV import (owner, 25 Oct 2026: no CSV exports,
 * ever). Ahrefs' domain rating is read through its API on the Ahrefs row (ahrefs-read.php), not here. The screen itself (detect, preview, confirm, PDF text) is admin/sections/settings/import.php. Files go through
 * core upload handling and are deleted once read; pastes work the same way. Only the owner's files are read; nothing is
 * fetched from those services.
 *
 * Rows in obs, period month, d = first of the import month:
 * - kp: volume (value = lower bound of the range, txt = the range as shown), per keyword;
 * - trends (period 12m, d = import day): index per keyword, the same rows the worker writes, so priority uses it;
 * - gov: one figure per state and measure (txt = "state | measure | source | as of"), page_key = md5 of state|measure.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The import kinds and their labels. */
function insightweb_si_import_kinds(): array {
	$kinds = array(
		'kp'       => __( 'Keyword Planner (CSV export: Keyword, Avg. monthly searches)', 'insightweb' ),
		'trends'   => __( 'Google Trends averages (keyword, value; the anchor topic = 100)', 'insightweb' ),
		'gov'      => __( 'Official figures (state, measure, value, as of, source URL)', 'insightweb' ),
		'keywords' => __( 'Keyword list (one per line; added to the Check list)', 'insightweb' ),
		'links'    => __( 'Backlinks (Search Console Links export, or a list with Linking page or Site)', 'insightweb' ),
	);
	return (array) apply_filters( 'insightweb_si_import_kinds', $kinds ); // tool-imports.php adds Ubersuggest, vidIQ, Semrush, OpenSEO.
}

/**
 * The columns that mean the same thing in different exports, lower case.
 *
 * @return array<string, string[]>
 */
function insightweb_si_import_aliases(): array {
	return array(
		'keyword'  => array( 'keyword', 'keywords', 'query', 'queries', 'top queries', 'term', 'search term', 'search query', 'phrase', 'keyword phrase' ),
		'volume'   => array( 'avg. monthly searches', 'avg monthly searches', 'monthly searches', 'search volume', 'monthly search volume', 'volume', 'searches', 'vol', 'vol.', 'sv', 'est. searches', 'estimated searches' ),
		'position' => array( 'position', 'rank', 'ranking', 'current position', 'pos', 'pos.' ),
		'month'    => array( 'month', 'date', 'day' ),
	);
}

/**
 * The column of a header that plays a role: an exact alias first, then a column that contains the role's main word.
 *
 * @param string[] $head Header (lower case).
 * @param string   $role keyword, volume, position or month.
 */
function insightweb_si_import_find( array $head, string $role ): string {
	$names = insightweb_si_import_aliases()[ $role ] ?? array();
	foreach ( $names as $n ) {
		if ( in_array( $n, $head, true ) ) {
			return $n;
		}
	}
	$contains = array(
		'keyword'  => array( 'keyword', 'query', 'search term' ),
		'volume'   => array( 'monthly searches', 'volume' ),
		'position' => array( 'position' ),
		'month'    => array(),
	)[ $role ] ?? array();
	$not      = array( 'difficulty', 'intent', 'previous', 'change', 'trend', 'position', 'rank', 'volume', 'searches' );
	foreach ( $contains as $w ) {
		foreach ( $head as $h ) {
			if ( false === strpos( $h, $w ) ) {
				continue;
			}
			$bad = 'keyword' === $role || 'position' === $role ? array_diff( $not, array( $role ) ) : array( 'difficulty', 'trend', 'change' );
			foreach ( $bad as $b ) {
				if ( false !== strpos( $h, $b ) ) {
					continue 2;
				}
			}
			return $h;
		}
	}
	return '';
}

/**
 * Text as UTF-8 without a byte order mark: UTF-16 exports (Keyword Planner) and Windows-1252 files (Excel in many
 * countries) are converted, so accents and the euro sign survive.
 *
 * @param string $raw File or pasted text.
 */
function insightweb_si_import_decode( string $raw ): string {
	if ( 0 === strpos( $raw, "\xFF\xFE" ) || 0 === strpos( $raw, "\xFE\xFF" ) || 20 < substr_count( substr( $raw, 0, 200 ), "\0" ) ) {
		$from = str_starts_with( $raw, "\xFE\xFF" ) || ( '' !== $raw && "\0" === $raw[0] ) ? 'UTF-16BE' : 'UTF-16LE';
		$raw  = (string) mb_convert_encoding( $raw, 'UTF-8', $from );
	} elseif ( ! mb_check_encoding( $raw, 'UTF-8' ) ) {
		$raw = (string) mb_convert_encoding( $raw, 'UTF-8', 'Windows-1252' );
	}
	$raw = (string) preg_replace( '/^(\xEF\xBB\xBF)+/', '', $raw );
	return str_replace( "\0", '', $raw );
}

/**
 * Read one uploaded text file: the checks the Import and Links uploads share. The file is only read as text and
 * deleted at once; content sniffing is skipped because Keyword Planner's UTF-16 and Excel's Windows-1252 exports are
 * often detected as binary and refused, so the extension is the check.
 *
 * @param string   $field Form field name in $_FILES.
 * @param string[] $exts  Extensions accepted (lower case).
 * @param int      $max   Largest size in bytes.
 * @return array{text: string, name: string}|WP_Error Empty text and name when no file was sent. Error codes: size_server,
 *                                                    missing, ext (data: the extension), size, upload.
 */
function insightweb_si_upload_read( string $field, array $exts, int $max ) {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- each caller checks its nonce first.
	if ( empty( $_FILES[ $field ]['name'] ) ) {
		return array(
			'text' => '',
			'name' => '',
		);
	}
	$err = isset( $_FILES[ $field ]['error'] ) ? (int) $_FILES[ $field ]['error'] : 0;
	if ( UPLOAD_ERR_INI_SIZE === $err || UPLOAD_ERR_FORM_SIZE === $err ) {
		/* translators: 1: upload limit, 2: post limit. */
		return new WP_Error( 'size_server', sprintf( __( 'The file is larger than the server allows. The server accepts files up to %1$s (upload_max_filesize) in requests up to %2$s (post_max_size). Paste the rows instead, or send a smaller file.', 'insightweb' ), (string) ini_get( 'upload_max_filesize' ), (string) ini_get( 'post_max_size' ) ) );
	}
	if ( UPLOAD_ERR_OK !== $err ) {
		return new WP_Error( 'missing', __( 'The file did not arrive (the upload stopped or the server has no space for it). Try again, or paste the rows.', 'insightweb' ) );
	}
	$name = sanitize_file_name( wp_unslash( $_FILES[ $field ]['name'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised here.
	$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
	if ( ! in_array( $ext, $exts, true ) ) {
		/* translators: %s: the file types accepted, such as .csv, .tsv. */
		return new WP_Error( 'ext', sprintf( __( 'Choose a %s file, or paste the rows.', 'insightweb' ), '.' . implode( ', .', $exts ) ), $ext );
	}
	if ( isset( $_FILES[ $field ]['size'] ) && absint( $_FILES[ $field ]['size'] ) > $max ) {
		/* translators: %s: size limit, such as 2 MB. */
		return new WP_Error( 'size', sprintf( __( 'The file is larger than %s. Split it, or send the columns you need.', 'insightweb' ), size_format( $max ) ) );
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	$up = wp_handle_upload(
		$_FILES[ $field ], // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- core upload handling checks it.
		array(
			'test_form' => false,
			'test_type' => false,
		)
	);
	// phpcs:enable WordPress.Security.NonceVerification.Missing
	if ( ! empty( $up['error'] ) ) {
		return new WP_Error( 'upload', (string) $up['error'] );
	}
	$text = (string) file_get_contents( $up['file'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the uploaded file, read once.
	wp_delete_file( $up['file'] );
	return array(
		'text' => $text,
		'name' => $name,
	);
}

/**
 * Rows of cells from delimited text. Quoted cells may hold the delimiter, doubled quotes and line breaks.
 *
 * @param string $text  UTF-8 text.
 * @param string $delim One character.
 * @return array<int, string[]> Rows of trimmed cells; rows with no text are left out.
 */
function insightweb_si_csv_rows( string $text, string $delim ): array {
	$rows = array();
	$row  = array();
	$cell = '';
	$in_q = false;
	$len  = strlen( $text );
	for ( $i = 0; $i < $len; $i++ ) {
		$c = $text[ $i ];
		if ( $in_q ) {
			if ( '"' === $c ) {
				if ( $i + 1 < $len && '"' === $text[ $i + 1 ] ) {
					$cell .= '"';
					++$i;
				} else {
					$in_q = false;
				}
			} else {
				$cell .= $c;
			}
			continue;
		}
		if ( '"' === $c && '' === trim( $cell ) ) {
			$in_q = true;
			$cell = '';
			continue;
		}
		if ( $c === $delim ) {
			$row[] = trim( $cell );
			$cell  = '';
			continue;
		}
		if ( "\r" === $c || "\n" === $c ) {
			if ( "\r" === $c && $i + 1 < $len && "\n" === $text[ $i + 1 ] ) {
				++$i;
			}
			$row[] = trim( $cell );
			$cell  = '';
			$rows[] = $row;
			$row    = array();
			continue;
		}
		$cell .= $c;
	}
	if ( '' !== trim( $cell ) || $row ) {
		$row[]  = trim( $cell );
		$rows[] = $row;
	}
	return array_values( array_filter( $rows, fn( $r ) => '' !== implode( '', $r ) ) );
}

/**
 * The delimiter of a table: tab, semicolon, comma or bar, whichever splits the first lines into the same number of
 * columns most often (title lines with one column do not count).
 *
 * @param string $text UTF-8 text.
 */
function insightweb_si_csv_delim( string $text ): string {
	$sample = substr( $text, 0, 8192 );
	$best   = ',';
	$score  = 0;
	foreach ( array( "\t", ';', ',', '|' ) as $d ) {
		$hist = array();
		foreach ( array_slice( insightweb_si_csv_rows( $sample, $d ), 0, 30 ) as $r ) {
			if ( count( $r ) >= 2 ) {
				$hist[ count( $r ) ] = ( $hist[ count( $r ) ] ?? 0 ) + 1;
			}
		}
		if ( ! $hist ) {
			continue;
		}
		arsort( $hist );
		$cols = (int) array_key_first( $hist );
		$s    = $hist[ $cols ] * 1000 + $cols;
		if ( $s > $score ) {
			$score = $s;
			$best  = $d;
		}
	}
	return $best;
}

/**
 * JSON rows as CSV text, so a JSON export is read like any other table: a list of objects (or an object holding one),
 * or a list of plain terms.
 *
 * @param string $text UTF-8 text starting with [ or {.
 * @return string CSV text, or the text itself when it is not a list.
 */
function insightweb_si_import_json_as_csv( string $text ): string {
	// array_is_list() needs PHP 8.1; the plugin runs on 8.0, so the check is written out here.
	$is_list = static function ( array $a ): bool {
		return array() === $a || array_keys( $a ) === range( 0, count( $a ) - 1 );
	};
	$data = json_decode( $text, true );
	if ( ! is_array( $data ) ) {
		return $text;
	}
	if ( ! $is_list( $data ) && 1 === count( $data ) && is_array( reset( $data ) ) ) {
		$data = reset( $data );
	}
	if ( ! $is_list( $data ) || ! $data ) {
		return $text;
	}
	$head = array();
	foreach ( $data as $r ) {
		foreach ( is_array( $r ) ? $r : array() as $k => $v ) {
			if ( is_scalar( $v ) || null === $v ) {
				$head[ (string) $k ] = true;
			}
		}
	}
	$h   = $head ? array_keys( $head ) : array( 'keyword' );
	$fh  = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- an in-memory buffer.
	fputcsv( $fh, $h, ',', '"', '\\' );
	foreach ( $data as $r ) {
		$line = array();
		foreach ( $h as $k ) {
			$line[] = is_array( $r ) ? (string) ( is_scalar( $r[ $k ] ?? null ) ? $r[ $k ] : '' ) : (string) $r;
		}
		fputcsv( $fh, $line, ',', '"', '\\' );
	}
	rewind( $fh );
	$csv = (string) stream_get_contents( $fh );
	fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- the same buffer.
	return $csv;
}

/**
 * Every row of a file or paste as cells: decoded, JSON turned into a table, delimiter found.
 *
 * @param string $raw File or pasted text.
 * @return array<int, string[]>
 */
function insightweb_si_import_grid( string $raw ): array {
	$text = trim( insightweb_si_import_decode( $raw ), "\r\n" );
	if ( '' !== $text && in_array( $text[0], array( '[', '{' ), true ) ) {
		$text = insightweb_si_import_json_as_csv( $text );
	}
	return '' === $text ? array() : insightweb_si_csv_rows( $text, insightweb_si_csv_delim( $text ) );
}

/** Whether a cell is a plain number ("12", "1,300", "4.5%"). */
function insightweb_si_import_is_numeric( string $v ): bool {
	$v = str_replace( array( ',', '%', ' ' ), '', $v );
	return '' !== $v && is_numeric( $v );
}

/**
 * Rows of a CSV, TSV, semicolon or pasted table: header (lower case) and rows as header => value. Reads UTF-16 and
 * Windows-1252 exports, skips title lines before the header, and finds the delimiter. The header is the first row with
 * two cells or more and no number in it.
 *
 * @param string $raw       File or pasted text.
 * @param string $must_have A word the header row should contain, tried first (optional).
 * @return array{0: string[], 1: array<int, array<string, string>>}
 */
function insightweb_si_parse_table( string $raw, string $must_have = '' ): array {
	$grid  = insightweb_si_import_grid( $raw );
	$found = -1;
	$cands = array();
	foreach ( array_slice( $grid, 0, 20, true ) as $i => $cells ) {
		$text = array_filter( $cells, 'strlen' );
		if ( count( $text ) >= 2 && ! array_filter( $text, 'insightweb_si_import_is_numeric' ) ) {
			$cands[] = $i;
		}
	}
	if ( '' !== $must_have ) {
		foreach ( $cands as $i ) {
			if ( preg_grep( '/' . preg_quote( $must_have, '/' ) . '/i', $grid[ $i ] ) ) {
				$found = $i;
				break;
			}
		}
	}
	$found = $found >= 0 ? $found : ( $cands ? $cands[0] : -1 );
	if ( $found < 0 ) {
		return array( array(), array() );
	}
	$head = array();
	foreach ( $grid[ $found ] as $n => $h ) {
		$h = strtolower( $h );
		$h = '' === $h ? 'column ' . ( $n + 1 ) : $h;
		while ( isset( $head[ $h ] ) ) {
			$h .= ' (2)';
		}
		$head[ $h ] = $n;
	}
	$rows = array();
	foreach ( array_slice( $grid, $found + 1 ) as $cells ) {
		$row = array();
		foreach ( $head as $h => $n ) {
			$row[ $h ] = (string) ( $cells[ $n ] ?? '' );
		}
		$rows[] = $row;
	}
	return array( array_keys( $head ), $rows );
}

/**
 * The first column whose name contains one of the words.
 *
 * @param string[] $head  Header.
 * @param string[] $words Words to look for, in order.
 */
function insightweb_si_import_col( array $head, array $words ): string {
	foreach ( $words as $w ) {
		foreach ( $head as $h ) {
			if ( false !== strpos( $h, $w ) ) {
				return $h;
			}
		}
	}
	return '';
}

/**
 * A search volume as a number: "1,300" → 1300, "1.300" → 1300, "1K – 10K" → 1000 (the lower bound), "2.4K" → 2400.
 *
 * @param string $v Cell text.
 */
function insightweb_si_import_number( string $v ): ?float {
	if ( preg_match( '/^\s*\d{1,3}(\.\d{3})+\s*$/', $v ) ) { // 1.900 in a European file is one thousand nine hundred.
		return (float) str_replace( '.', '', trim( $v ) );
	}
	if ( ! preg_match( '/([0-9][0-9,.]*)\s*([kKmM]?)/', $v, $m ) ) {
		return null;
	}
	$n = (float) str_replace( ',', '', $m[1] );
	return $n * ( 'k' === strtolower( $m[2] ) ? 1000 : ( 'm' === strtolower( $m[2] ) ? 1000000 : 1 ) );
}

/**
 * Read an import into one list of records, whatever the kind, so the preview and the store see the same rows.
 *
 * Each record: n (row number in the file), term, value (float or null), txt (text kept with the figure), d (day or month
 * as Y-m-d, '' = now), extra (more figures), why ('' when the row is usable, else the reason it is skipped), other
 * (a row that belongs to another source in the same file, left out without being an error).
 *
 * @param string $kind kp, trends, gov, keywords, openseo_serp or a keyword tool (ubersuggest, vidiq, semrush, openseo).
 * @param string $raw  File or pasted text.
 * @return array{error: string, cols: array<string, string>, recs: array<int, array>}
 */
function insightweb_si_import_read( string $kind, string $raw ): array {
	$out = array(
		'error' => '',
		'cols'  => array(),
		'recs'  => array(),
	);
	$pre = apply_filters( 'insightweb_si_import_read_pre', null, $kind, $raw ); // a kind read by another file (ai-imports.php)
	if ( is_array( $pre ) ) {
		return $pre + $out;
	}
	$rec = fn( int $n, string $term, ?float $value, string $why, array $more = array() ) => $more + array(
		'n'     => $n,
		'term'  => $term,
		'value' => $value,
		'txt'   => '',
		'd'     => '',
		'extra' => array(),
		'why'   => $why,
		'other' => false,
	);
	if ( 'keywords' === $kind ) { // One search per line: a comma may be part of it, so no table reader.
		$lines = preg_split( '/\r\n|\r|\n/', insightweb_si_import_decode( $raw ) );
		$start = in_array( strtolower( trim( (string) ( $lines[0] ?? '' ), " \t\"" ) ), insightweb_si_import_aliases()['keyword'], true ) ? 1 : 0;
		foreach ( array_slice( (array) $lines, $start, null, true ) as $i => $line ) {
			$t = sanitize_text_field( trim( $line, " \t\"" ) );
			if ( '' === trim( $line ) ) {
				continue;
			}
			$out['recs'][] = $rec( (int) $i + 1, $t, null, '' === $t ? __( 'empty', 'insightweb' ) : ( mb_strlen( $t ) > 150 ? __( 'longer than 150 characters', 'insightweb' ) : '' ) );
		}
		$out['cols'] = array( __( 'Keyword', 'insightweb' ) => __( 'each line', 'insightweb' ) );
		return $out;
	}
	if ( 'trends' === $kind || 'gov' === $kind ) { // Headerless pastes: the position of a cell is its meaning.
		$grid = insightweb_si_import_grid( $raw );
		$vi   = 'trends' === $kind ? 1 : 2;
		$skip = isset( $grid[0][ $vi ] ) && ( 'trends' === $kind ? ! is_numeric( $grid[0][ $vi ] ) : null === insightweb_si_import_number( $grid[0][ $vi ] ) ) ? 1 : 0;
		foreach ( array_slice( $grid, $skip, null, true ) as $i => $c ) {
			if ( 'trends' === $kind ) {
				$term = sanitize_text_field( $c[0] ?? '' );
				$v    = isset( $c[1] ) && is_numeric( $c[1] ) ? (float) $c[1] : null;
				$why  = '' === $term ? __( 'no keyword', 'insightweb' ) : ( null === $v ? sprintf( /* translators: %s: cell text. */ __( 'value is not a number: "%s"', 'insightweb' ), mb_substr( (string) ( $c[1] ?? '' ), 0, 30 ) ) : '' );
				$out['recs'][] = $rec( $i + 1, $term, $v, $why );
				continue;
			}
			$v   = isset( $c[2] ) ? insightweb_si_import_number( $c[2] ) : null;
			$why = count( $c ) < 3 ? __( 'needs state, measure and value', 'insightweb' ) : ( '' === $c[0] || '' === $c[1] ? __( 'state or measure is empty', 'insightweb' ) : ( null === $v ? __( 'value is not a number', 'insightweb' ) : '' ) );
			$out['recs'][] = $rec(
				$i + 1,
				sanitize_text_field( ( $c[0] ?? '' ) . ' | ' . ( $c[1] ?? '' ) ),
				$v,
				$why,
				array(
					'extra' => array(
						'state'   => sanitize_text_field( $c[0] ?? '' ),
						'measure' => sanitize_text_field( $c[1] ?? '' ),
						'asof'    => sanitize_text_field( $c[3] ?? '' ),
						'url'     => esc_url_raw( $c[4] ?? '' ),
					),
				)
			);
		}
		return $out;
	}
	list( $head, $rows ) = insightweb_si_parse_table( $raw );
	if ( ! $head ) {
		$out['error'] = __( 'No header row was found. The first line of the file should name the columns (for example Keyword and Volume).', 'insightweb' );
		return $out;
	}
	$kcol = insightweb_si_import_find( $head, 'keyword' );
	if ( '' === $kcol ) {
		$out['error'] = __( 'No keyword column was found. Name it Keyword, Query, Term, Phrase or Search term.', 'insightweb' );
		return $out;
	}
	$out['cols'][ __( 'Keyword', 'insightweb' ) ] = $kcol;
	if ( 'openseo_serp' === $kind ) { // INSIGHTWEB_SI_OPENSEO_POS (openseo-positions.php).
		$pcol = insightweb_si_import_find( $head, 'position' );
		if ( '' === $pcol ) {
			$out['error'] = __( 'No position column was found. Name it Position or Rank.', 'insightweb' );
			return $out;
		}
		$col  = fn( array $names ) => (string) current( array_intersect( $head, $names ) );
		$dcol = $col( array( 'date', 'day' ) );
		$scol = $col( array( 'source' ) );
		$out['cols'][ __( 'Position', 'insightweb' ) ] = $pcol;
		if ( '' !== $dcol ) {
			$out['cols'][ __( 'Day', 'insightweb' ) ] = $dcol;
		}
		$extra = array(
			'url'  => $col( array( 'url' ) ),
			'top3' => $col( array( 'top3', 'top 3' ) ),
			'paa'  => $col( array( 'paa', 'people also ask' ) ),
		);
		$today = wp_date( 'Y-m-d' );
		foreach ( $rows as $i => $r ) {
			$term = sanitize_text_field( (string) $r[ $kcol ] );
			$pos  = trim( sanitize_text_field( (string) $r[ $pcol ] ) );
			$day  = $today;
			$why  = '';
			if ( '' !== $scol && false === stripos( (string) $r[ $scol ], 'openseo' ) ) {
				$out['recs'][] = $rec( $i + 2, $term, null, '', array( 'other' => true ) ); // A browser check or another source in the same file.
				continue;
			}
			if ( '' !== $dcol && '' !== trim( (string) $r[ $dcol ] ) ) {
				$ts  = strtotime( trim( (string) $r[ $dcol ] ) );
				$day = $ts ? gmdate( 'Y-m-d', $ts ) : '';
				$why = $ts ? '' : sprintf( /* translators: %s: cell text. */ __( 'not a date: "%s"', 'insightweb' ), mb_substr( (string) $r[ $dcol ], 0, 30 ) );
			}
			$why = '' !== $why ? $why : ( '' === $term ? __( 'no keyword', 'insightweb' ) : ( '' === $pos ? __( 'no position', 'insightweb' ) : '' ) );
			$more = array();
			foreach ( $extra as $metric => $c ) {
				$v = '' !== $c ? trim( sanitize_text_field( (string) $r[ $c ] ) ) : '';
				if ( '' !== $v ) {
					$more[ $metric ] = $v;
				}
			}
			$out['recs'][] = $rec(
				$i + 2,
				$term,
				is_numeric( $pos ) ? (float) $pos : null,
				$why,
				array(
					'txt'   => mb_substr( $pos, 0, 16 ),
					'd'     => $day,
					'extra' => $more,
				)
			);
		}
		return $out;
	}
	// Volume figures: Keyword Planner and the keyword tools.
	$vcol = insightweb_si_import_find( $head, 'volume' );
	if ( '' === $vcol ) {
		$out['error'] = __( 'No volume column was found. Name it Volume, Search volume or Avg. monthly searches.', 'insightweb' );
		return $out;
	}
	$out['cols'][ __( 'Volume', 'insightweb' ) ] = $vcol;
	$tools = function_exists( 'insightweb_si_tools' ) ? insightweb_si_tools() : array();
	$mcol  = isset( $tools[ $kind ] ) ? (string) current( array_intersect( $head, array( 'month', 'date' ) ) ) : ''; // exact: "monthly searches" is the volume
	if ( '' !== $mcol ) {
		$out['cols'][ __( 'Month', 'insightweb' ) ] = $mcol;
	}
	$sd    = insightweb_si_import_col( $head, array( 'seo difficulty' ) );
	$extra = isset( $tools[ $kind ] ) ? array_filter(
		array(
			'SD'          => '' !== $sd ? $sd : (string) current( array_intersect( $head, array( 'sd', 'kd', 'kd %', 'keyword difficulty' ) ) ), // "sd" exactly: "cpc (usd)" contains it
			'CPC'         => insightweb_si_import_col( $head, array( 'cpc' ) ),
			'competition' => insightweb_si_import_col( $head, array( 'competition', 'competitive density' ) ),
			'score'       => insightweb_si_import_col( $head, array( 'overall', 'score' ) ),
		)
	) : array();
	foreach ( $rows as $i => $r ) {
		$term = sanitize_text_field( (string) $r[ $kcol ] );
		$cell = (string) $r[ $vcol ];
		$vol  = insightweb_si_import_number( $cell );
		$why  = '' === $term ? __( 'no keyword', 'insightweb' ) : ( null === $vol ? sprintf( /* translators: %s: cell text. */ __( 'volume is not a number: "%s"', 'insightweb' ), mb_substr( $cell, 0, 30 ) ) : '' );
		$d    = '';
		if ( '' === $why && '' !== $mcol && '' !== trim( (string) $r[ $mcol ] ) ) {
			$m  = trim( (string) $r[ $mcol ] );
			$ts = strtotime( $m . ( preg_match( '/^\d{4}-\d{2}$/', $m ) ? '-01' : '' ) );
			if ( ! $ts ) {
				$why = sprintf( /* translators: %s: cell text. */ __( 'not a month: "%s"', 'insightweb' ), mb_substr( $m, 0, 30 ) );
			} else {
				$d = gmdate( 'Y-m-01', $ts );
			}
		}
		$txt = array();
		foreach ( $extra as $label => $c ) {
			if ( '' !== trim( (string) ( $r[ $c ] ?? '' ) ) ) {
				$txt[] = $label . ' ' . sanitize_text_field( (string) $r[ $c ] );
			}
		}
		$out['recs'][] = $rec(
			$i + 2,
			$term,
			$vol,
			$why,
			array(
				'txt' => isset( $tools[ $kind ] ) ? implode( ' · ', $txt ) : mb_substr( $cell, 0, 40 ),
				'd'   => $d,
			)
		);
	}
	return $out;
}

/**
 * Store one import.
 *
 * @param string $kind kp, trends, gov, keywords, links or a kind another file adds.
 * @param string $raw  File or pasted text.
 * @return array{rows: int, skipped: int, error: string}
 */
function insightweb_si_import( string $kind, string $raw ): array {
	global $wpdb;
	$o     = insightweb_si_table( 'obs' );
	$other = apply_filters( 'insightweb_si_import_run', null, $kind, $raw ); // An import kind added by another file.
	if ( is_array( $other ) ) {
		return $other;
	}
	$month = wp_date( 'Y-m-01' );
	$out   = array(
		'rows'    => 0,
		'skipped' => 0,
		'error'   => '',
	);
	if ( 'links' === $kind ) {
		return insightweb_si_import_links( $raw );
	}
	$read = insightweb_si_import_read( $kind, $raw );
	if ( '' !== $read['error'] ) {
		$out['error'] = $read['error'];
		return $out;
	}
	$recs = array_filter( $read['recs'], fn( $r ) => ! $r['other'] );
	$put  = function ( bool $ok ) use ( &$out ) {
		$ok ? ++$out['rows'] : ++$out['skipped'];
	};
	if ( 'keywords' === $kind ) {
		$labels = array();
		foreach ( $recs as $r ) {
			'' === $r['why'] ? $labels[] = $r['term'] : ++$out['skipped'];
		}
		$list = insightweb_si_checklist_merge( insightweb_si_checklist(), $labels );
		update_option( 'insightweb_checklist', array_slice( $list, 0, 500 ), false );
		$out['rows'] = count( $labels );
		return $out;
	}
	if ( 'trends' === $kind ) {
		foreach ( $recs as $r ) {
			if ( '' !== $r['why'] ) {
				++$out['skipped'];
				continue;
			}
			$id = (int) current( insightweb_si_kw_ids( array( $r['term'] ), 0 ) );
			if ( $id ) { // A new paste replaces the keyword's earlier pasted figure (the workers' rows stay).
				$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE src = 'trends' AND metric = 'index' AND period = '12m' AND kw_id = %d AND txt = 'import'", $o, $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
			$put(
				$id && insightweb_si_obs_put(
					$id,
					'',
					'trends',
					'index',
					'12m',
					wp_date( 'Y-m-d' ),
					array(
						'value' => $r['value'],
						'txt'   => 'import', // Marks pasted rows apart from the workers job's.
					)
				)
			);
		}
		return $out;
	}
	if ( 'gov' === $kind ) {
		foreach ( $recs as $r ) {
			if ( '' !== $r['why'] ) {
				++$out['skipped'];
				continue;
			}
			$x   = $r['extra'];
			$key = $x['state'] . '|' . $x['measure'];
			$txt = implode( ' | ', array( $x['state'], $x['measure'], $x['url'], $x['asof'] ) );
			$put(
				insightweb_si_obs_put(
					0,
					$key,
					'gov',
					'figure',
					'month',
					$month,
					array(
						'value' => $r['value'],
						'txt'   => $txt,
					)
				)
			);
		}
		return $out;
	}
	$labels = array();
	foreach ( $recs as $r ) {
		if ( '' === $r['why'] ) {
			$labels[] = $r['term'];
		}
	}
	$ids = insightweb_si_kw_ids( $labels, 0 );
	foreach ( $recs as $r ) {
		$id = (int) ( $ids[ insightweb_si_norm( $r['term'] ) ] ?? 0 );
		if ( '' !== $r['why'] || ! $id ) {
			++$out['skipped'];
			continue;
		}
		$put(
			insightweb_si_obs_put(
				$id,
				'',
				$kind,
				'volume',
				'month',
				$month,
				array(
					'value' => $r['value'],
					'txt'   => $r['txt'],
				)
			)
		);
	}
	return $out;
}

/**
 * Store a Search Console Links export, or a list of linking pages or sites, from the Import screen.
 *
 * @param string $raw File or pasted text.
 * @return array{rows: int, skipped: int, error: string}
 */
function insightweb_si_import_links( string $raw ): array {
	$today   = wp_date( 'Y-m-d' );
	$sources = insightweb_si_links_import_sources();
	$parsed  = insightweb_si_links_import_parse( $raw, home_url( '/' ), '', $today, $today );
	$src     = 'list' === $parsed['kind'] ? 'other' : 'gsc';
	/* translators: 1: source, 2: date read. */
	$source          = sprintf( __( '%1$s, read %2$s', 'insightweb' ), $sources[ $src ], wp_date( 'j M Y' ) );
	$parsed          = insightweb_si_links_import_parse( $raw, home_url( '/' ), $source, $today, $today );
	$res             = insightweb_si_links_import_store( $parsed, $sources[ $src ], $today );
	return array(
		'rows'    => $res['added'] + $res['updated'] + $res['pages'],
		'skipped' => $res['skipped'] + $res['failed'],
		'error'   => $res['error'],
	);
}

require_once __DIR__ . '/../../admin/sections/settings/import.php'; // the one Import screen: detect, preview, confirm, PDF text

add_filter(
	'insightweb_si_sources',
	function ( $s ) {
		$s['live'] = array(
			'label' => __( 'Live Google check (bookmarklet)', 'insightweb' ),
			'every' => MONTH_IN_SECONDS,
		);
		return $s;
	}
);

/**
 * The 21 Oct rankings seed stored live results (src live, 22 Oct 2026) without a run in the log, so the Live Google check
 * read "not run yet" beside its own figures. Once, the newest stored live result counts as the source's last run, marked
 * as the seed; the bookmarklet's own runs replace it (1 Nov 2026, flag insightweb_live_seed_run).
 */
add_action(
	'admin_init',
	function () {
		if ( get_option( 'insightweb_live_seed_run' ) || ! insightweb_si_ready() || ! empty( insightweb_si_runs()['live']['ok'] ) ) {
			return;
		}
		global $wpdb;
		$o   = insightweb_si_table( 'obs' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT MAX(d) d, COUNT(*) n FROM %i WHERE src = 'live' AND metric = 'position'", $o ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $row && $row->d && (int) $row->n > 0 ) {
			insightweb_si_runs_update(
				function ( array $r ) use ( $row ): array {
					$r['live'] = array(
						'ok'      => (int) strtotime( $row->d . ' 12:00:00' ),
						'error'   => null,
						'info'    => array(
							'rows'   => (int) $row->n,
							'up_to'  => (string) $row->d,
							'seed'   => true,
							'status' => 'ok',
						),
						'started' => 0,
					);
					return $r;
				}
			);
		}
		update_option( 'insightweb_live_seed_run', time(), false );
	}
);
