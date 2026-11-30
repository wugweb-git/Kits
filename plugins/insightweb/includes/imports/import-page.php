<?php
/**
 * The one Import screen (Settings → Import, anchor #iw-import): paste or choose a file, whatever the tool, and see what
 * will be stored before anything is.
 *
 * - The kind is found from the columns (insightweb_si_import_detect); the person can change it. ?kind=<slug> in the
 *   address preselects one (an integration's "Import a file instead" button uses it).
 * - Preview first: what was recognised, how many rows will be stored, which are new terms and what happens to them, and
 *   every skipped row with the reason. Nothing is stored until Confirm.
 * - A PDF is read in the browser (assets/admin/insightweb-import.js with a bundled PDF.js): its text lands in the paste box
 *   and goes through the same preview. The server never receives the PDF and nothing is fetched from anywhere.
 * - The Check list's add box and the Links tab form keep working and take the same decoding.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_SI_IMPORT_MAX_BYTES = 2097152; // 2 MB per file or paste.

/**
 * What a table is, from its columns. Returns the kind slug, or '' when it is none of the kinds (with a note saying why).
 *
 * @param string $raw File or pasted text.
 * @return array{kind: string, note: string}
 */
function insightweb_si_import_detect( string $raw ): array {
	$grid = insightweb_si_import_grid( $raw );
	if ( ! $grid ) {
		return array(
			'kind' => '',
			'note' => __( 'Nothing to read: the file or paste is empty.', 'insightweb' ),
		);
	}
	list( $head, $rows ) = insightweb_si_parse_table( $raw );
	$pre                 = $head ? apply_filters( 'insightweb_si_import_detect_pre', null, $head ) : null; // a kind another file recognises first (ai-imports.php)
	if ( is_array( $pre ) ) {
		return $pre;
	}
	$has                 = function ( array $names ) use ( $head ): bool {
		foreach ( $names as $n ) {
			foreach ( $head as $h ) {
				if ( $h === $n || ( strlen( $n ) > 3 && false !== strpos( $h, $n ) ) ) {
					return true;
				}
			}
		}
		return false;
	};
	if ( ! $head ) { // No header row: the shape of the rows decides.
		$cols = max( array_map( 'count', $grid ) );
		if ( 1 === $cols ) {
			return array(
				'kind' => 'keywords',
				'note' => __( 'One column with no header: read as a keyword list.', 'insightweb' ),
			);
		}
		$num = array_filter( array_column( $grid, 1 ), 'insightweb_si_import_is_numeric' );
		if ( $cols >= 3 && array_filter( array_column( $grid, 2 ), 'insightweb_si_import_is_numeric' ) ) {
			return array(
				'kind' => 'gov',
				'note' => __( 'Three columns or more with a number in the third: read as official figures (state, measure, value).', 'insightweb' ),
			);
		}
		if ( $num ) {
			$max = max( array_map( fn( $v ) => (float) str_replace( array( ',', '%', ' ' ), '', $v ), $num ) );
			return array(
				'kind' => $max <= 100 ? 'trends' : 'kp',
				'note' => $max <= 100 ? __( 'Keyword and a value up to 100 with no header: read as Trends averages.', 'insightweb' ) : __( 'Keyword and a number with no header: read as keyword volumes.', 'insightweb' ),
			);
		}
		return array(
			'kind' => '',
			'note' => __( 'No header row and no recognisable columns. Add a first line naming the columns, for example Keyword and Volume.', 'insightweb' ),
		);
	}
	$kw = insightweb_si_import_find( $head, 'keyword' );
	if ( '' === $kw ) {
		if ( $has( array( 'linking page', 'linking pages', 'linking site', 'referring domain', 'source url', 'incoming links', 'target page' ) ) || in_array( 'site', $head, true ) ) {
			return array(
				'kind' => 'links',
				'note' => __( 'Linking pages or sites: read as backlinks.', 'insightweb' ),
			);
		}
		if ( $has( array( 'state', 'region' ) ) && $has( array( 'measure', 'indicator', 'metric' ) ) ) {
			return array(
				'kind' => 'gov',
				'note' => __( 'State and measure columns: read as official figures.', 'insightweb' ),
			);
		}
		return array(
			'kind' => '',
			'note' => __( 'No keyword column was found (Keyword, Query, Term, Phrase or Search term).', 'insightweb' ),
		);
	}
	if ( $has( array( 'clicks' ) ) && $has( array( 'impressions' ) ) ) {
		return array(
			'kind' => '',
			'note' => __( 'This looks like a Search Console performance export. Those figures come from the Search Console connection, not from a file: connect Search Console in Settings. Nothing here reads that export.', 'insightweb' ),
		);
	}
	$vol = insightweb_si_import_find( $head, 'volume' );
	$pos = insightweb_si_import_find( $head, 'position' );
	if ( '' !== $pos && '' === $vol ) {
		return array(
			'kind' => 'openseo_serp',
			'note' => __( 'Keyword and position columns: read as search positions (kept apart from the browser checks).', 'insightweb' ),
		);
	}
	if ( '' !== $vol ) {
		$tool = array(
			'kp'          => array( 'avg. monthly searches', 'avg monthly searches', 'currency', 'three month change', 'yoy change' ),
			'ubersuggest' => array( 'seo difficulty', 'paid difficulty', 'sd' ),
			'semrush'     => array( 'keyword difficulty', 'kd', 'kd %', 'competitive density', 'number of results', 'previous position', 'serp features' ),
			'vidiq'       => array( 'overall' ),
			'openseo'     => array(),
		);
		foreach ( $tool as $kind => $names ) {
			if ( $names && $has( $names ) && isset( insightweb_si_import_kinds()[ $kind ] ) ) {
				return array(
					'kind' => $kind,
					/* translators: %s: tool name. */
					'note' => sprintf( __( 'The columns match a %s export.', 'insightweb' ), explode( ' (', (string) insightweb_si_import_kinds()[ $kind ] )[0] ),
				);
			}
		}
		if ( in_array( 'month', $head, true ) && isset( insightweb_si_import_kinds()['openseo'] ) ) {
			return array(
				'kind' => 'openseo',
				'note' => __( 'Keyword, month and volume: read as a monthly trend (OpenSEO layout).', 'insightweb' ),
			);
		}
		return array(
			'kind' => 'kp',
			'note' => __( 'Keyword and volume: stored as Keyword Planner volumes. If it came from another tool, choose that tool above.', 'insightweb' ),
		);
	}
	if ( count( $head ) <= 2 && ! array_filter( array_column( $rows, $head[1] ?? '' ), 'insightweb_si_import_is_numeric' ) ) {
		return array(
			'kind' => 'keywords',
			'note' => __( 'A keyword column and no figures: read as a keyword list.', 'insightweb' ),
		);
	}
	return array(
		'kind' => '',
		'note' => __( 'A keyword column was found, but no volume or position column. Name the figure column Volume or Position.', 'insightweb' ),
	);
}

/**
 * What an import would do, without storing anything.
 *
 * @param string          $kind One of insightweb_si_import_kinds().
 * @param string          $raw  File or pasted text.
 * @param array|null      $map  Our keywords (normalised text => id); read from the table when null.
 * @return array{kind: string, error: string, cols: array<string, string>, total: int, known: int, fresh: int, fresh_to: string, skipped: int, other: int, reasons: array<string, int>, sample: array<int, array{0: string, 1: string, 2: string}>, bad: array<int, array{0: int, 1: string, 2: string}>, links: array}
 */
function insightweb_si_import_preview( string $kind, string $raw, ?array $map = null ): array {
	$out = array(
		'kind'     => $kind,
		'error'    => '',
		'cols'     => array(),
		'total'    => 0,
		'known'    => 0,
		'fresh'    => 0,
		'fresh_to' => '',
		'skipped'  => 0,
		'other'    => 0,
		'reasons'  => array(),
		'sample'   => array(),
		'bad'      => array(),
		'links'    => array(),
	);
	if ( 'links' === $kind ) {
		$today  = wp_date( 'Y-m-d' );
		$p      = insightweb_si_links_import_parse( $raw, home_url( '/' ), '', $today, $today );
		$out['error']   = (string) $p['error'];
		$out['total']   = count( $p['rows'] ) + count( $p['pages'] ) + (int) $p['skipped'];
		$out['known']   = count( $p['rows'] ) + count( $p['pages'] );
		$out['skipped'] = (int) $p['skipped'];
		$out['links']   = array(
			'kind'  => (string) $p['kind'],
			'rows'  => count( $p['rows'] ),
			'pages' => count( $p['pages'] ),
			'dr'    => count( $p['dr'] ),
		);
		if ( $out['skipped'] ) {
			$out['reasons'][ __( 'not a link to our site, a bad name, or our own site', 'insightweb' ) ] = $out['skipped'];
		}
		foreach ( array_slice( $p['rows'], 0, 8 ) as $r ) {
			$out['sample'][] = array( (string) $r['domain'], (string) $r['links'] . ' ' . __( 'links', 'insightweb' ), '' !== (string) $r['from_url'] ? (string) $r['from_url'] : (string) $r['linked_url'] );
		}
		return $out;
	}
	$read = insightweb_si_import_read( $kind, $raw );
	$out['error'] = $read['error'];
	$out['cols']  = $read['cols'];
	if ( '' !== $read['error'] ) {
		return $out;
	}
	$plain = in_array( $kind, (array) apply_filters( 'insightweb_si_import_plain_kinds', array( 'gov' ) ), true ); // figures, not keywords
	$map   = null === $map ? ( $plain ? array() : insightweb_si_kw_map() ) : $map;
	$tools = function_exists( 'insightweb_si_tools' ) ? insightweb_si_tools() : array();
	if ( isset( $tools[ $kind ] ) ) {
		$out['fresh_to'] = __( 'go to Rising (they are not keywords yet)', 'insightweb' );
	} elseif ( 'openseo_serp' === $kind ) {
		$out['fresh_to'] = __( 'are skipped (only your own keywords are stored)', 'insightweb' );
	} elseif ( $plain ) {
		$out['fresh_to'] = '';
	} else {
		$out['fresh_to'] = __( 'are added as keywords', 'insightweb' );
	}
	$seen = array();
	foreach ( $read['recs'] as $r ) {
		if ( $r['other'] ) {
			++$out['other'];
			continue;
		}
		++$out['total'];
		if ( '' !== $r['why'] ) {
			++$out['skipped'];
			$out['reasons'][ $r['why'] ] = ( $out['reasons'][ $r['why'] ] ?? 0 ) + 1;
			if ( count( $out['bad'] ) < 20 ) {
				$out['bad'][] = array( (int) $r['n'], (string) $r['term'], (string) $r['why'] );
			}
			continue;
		}
		$norm  = insightweb_si_norm( $r['term'] );
		$known = isset( $map[ $norm ] );
		if ( $plain ) {
			$status = 'gov' === $kind ? __( 'figure', 'insightweb' ) : (string) ( $r['extra']['engine'] ?? __( 'row', 'insightweb' ) );
			++$out['known'];
		} elseif ( $known ) {
			$status = 'keywords' === $kind ? __( 'already a keyword', 'insightweb' ) : __( 'your keyword', 'insightweb' );
			isset( $seen[ $norm ] ) || ++$out['known'];
		} elseif ( 'openseo_serp' === $kind ) {
			$why                         = __( 'not one of your keywords', 'insightweb' );
			$out['reasons'][ $why ]      = ( $out['reasons'][ $why ] ?? 0 ) + 1;
			++$out['skipped'];
			if ( count( $out['bad'] ) < 20 ) {
				$out['bad'][] = array( (int) $r['n'], (string) $r['term'], $why );
			}
			continue;
		} else {
			$status = isset( $tools[ $kind ] ) ? __( 'new term: to Rising', 'insightweb' ) : __( 'new keyword', 'insightweb' );
			isset( $seen[ $norm ] ) || ++$out['fresh'];
		}
		$seen[ $norm ] = true;
		if ( count( $out['sample'] ) < 8 ) {
			$figure          = null !== $r['value'] ? ( 'openseo_serp' === $kind ? (string) $r['txt'] : number_format_i18n( (float) $r['value'], fmod( (float) $r['value'], 1 ) ? 1 : 0 ) ) : '';
			$out['sample'][] = array( (string) $r['term'], $figure, $status );
		}
	}
	return $out;
}

/** The kinds as options for the Import form, with Detect first. */
function insightweb_si_import_kind_options( string $selected ): string {
	$html = '<option value="auto"' . selected( $selected, 'auto', false ) . '>' . esc_html__( 'Detect from the columns', 'insightweb' ) . '</option>';
	foreach ( insightweb_si_import_kinds() as $k => $label ) {
		$html .= '<option value="' . esc_attr( $k ) . '"' . selected( $selected, $k, false ) . '>' . esc_html( $label ) . '</option>';
	}
	return $html;
}

/** The address of the Import section, with an optional message flag. */
function insightweb_si_import_url( array $args = array() ): string {
	return add_query_arg( array_merge( array( 'section' => 'import' ), $args ), insightweb_si_return_url( 'settings' ) ) . '#iw-import';
}

/**
 * Settings → Import: the form, a pending preview, and the last imports.
 */
function insightweb_si_import_rows(): void {
	wp_enqueue_script( 'insightweb-import', plugins_url( 'assets/admin/insightweb-import.js', INSIGHTWEB_DIR . 'insightweb.php' ), array(), INSIGHTWEB_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
	$pending = get_transient( 'insightweb_import_pending_' . get_current_user_id() );
	$pending = is_array( $pending ) ? $pending : array();
	$want    = isset( $_GET['kind'] ) ? sanitize_key( wp_unslash( $_GET['kind'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- which kind is preselected; nothing is saved.
	$kinds   = insightweb_si_import_kinds();
	$sel     = isset( $kinds[ $want ] ) ? $want : ( isset( $pending['kind'] ) && isset( $kinds[ (string) $pending['kind'] ] ) ? (string) $pending['kind'] : 'auto' );
	echo '<tr id="iw-import"><th scope="row">' . esc_html__( 'Import', 'insightweb' ) . '</th><td>';
	if ( $pending && isset( $_GET['import_review'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- shows a preview; nothing is saved.
		insightweb_si_import_review( $pending );
	}
	echo '<p class="description">' . esc_html__( 'Add figures from any tool: a CSV, TSV or semicolon file, a JSON list, a PDF, or text pasted from a table. You see what will be stored before anything is.', 'insightweb' ) . '</p>';
	echo '<form id="insightweb-import-form" method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-insightweb-lib="' . esc_url( plugins_url( 'assets/admin/pdfjs/pdf.min.js', INSIGHTWEB_DIR . 'insightweb.php' ) ) . '" data-insightweb-worker="' . esc_url( plugins_url( 'assets/admin/pdfjs/pdf.worker.min.js', INSIGHTWEB_DIR . 'insightweb.php' ) ) . '" data-max="' . esc_attr( (string) INSIGHTWEB_SI_IMPORT_MAX_BYTES ) . '" data-text="' . esc_attr(
		(string) wp_json_encode(
			array(
				'reading' => __( 'Reading the PDF in your browser…', 'insightweb' ),
				'done'    => __( 'Read %p pages and %l lines of text. Press Preview to check how it reads.', 'insightweb' ),
				'empty'   => __( 'No text was found in this PDF (it may be a scan). Export a CSV from the tool, or paste the rows.', 'insightweb' ),
				'fail'    => __( 'This PDF could not be read here. Export a CSV from the tool, or paste the rows.', 'insightweb' ),
				'big'     => __( 'This file is larger than 2 MB. Split it, or send the columns you need.', 'insightweb' ),
				'long'    => __( 'The PDF has more than %n pages: only the first %n were read.', 'insightweb' ),
			)
		)
	) . '">';
	echo '<input type="hidden" name="action" value="insightweb_import">';
	wp_nonce_field( 'insightweb_import' );
	echo '<p><label for="insightweb-import-kind">' . esc_html__( 'What it is', 'insightweb' ) . '</label><br><select id="insightweb-import-kind" name="kind">' . insightweb_si_import_kind_options( $sel ) . '</select></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<p><label for="insightweb-import-file">' . esc_html__( 'File', 'insightweb' ) . '</label> <input type="file" id="insightweb-import-file" name="file" accept=".csv,.tsv,.txt,.json,.pdf,text/csv,text/plain,application/json,application/pdf"></p>';
	echo '<p id="insightweb-import-status" class="description" role="status" aria-live="polite"></p>';
	echo '<p><label for="insightweb-import-paste">' . esc_html__( 'Or paste', 'insightweb' ) . '</label><br><textarea id="insightweb-import-paste" name="paste" rows="6" class="large-text" placeholder="' . esc_attr__( "Keyword,Volume\nexample search,1200", 'insightweb' ) . '"></textarea></p>';
	echo insightweb_submit( __( 'Preview', 'insightweb' ), 'upload', '', 'submit' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	$max = min( (int) wp_max_upload_size(), INSIGHTWEB_SI_IMPORT_MAX_BYTES );
	/* translators: %s: size such as 2 MB. */
	echo '<p class="description">' . esc_html( sprintf( __( 'Up to %s. Files are read once and deleted.', 'insightweb' ), size_format( $max ) ) ) . ' ' . esc_html__( 'Where a tool offers a CSV export (Semrush, Ubersuggest, Keyword Planner), use that: it is exact. A PDF is read in your browser and checked in the preview; if its table does not come out right, export a CSV instead.', 'insightweb' ) . '</p>';
	echo '</form>';
	global $wpdb;
	if ( insightweb_si_ready() ) {
		$o    = insightweb_si_table( 'obs' );
		$last = (array) $wpdb->get_results( $wpdb->prepare( "SELECT src, MAX(fetched) f, COUNT(*) n FROM %i WHERE src IN ('kp', 'gov', 'openseo_serp', 'ubersuggest', 'vidiq', 'semrush', 'openseo') OR (src = 'trends' AND txt = 'import') GROUP BY src", $o ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $last ) {
			echo '<ul>';
			foreach ( $last as $l ) {
				$name = explode( ' (', (string) ( insightweb_si_import_kinds()[ (string) $l->src ] ?? $l->src ) )[0]; // the tool's name, never its code
				/* translators: 1: tool, 2: number of rows, 3: date and time. */
				echo '<li>' . esc_html( sprintf( _n( '%1$s: %2$s row, last import %3$s', '%1$s: %2$s rows, last import %3$s', (int) $l->n, 'insightweb' ), $name, number_format_i18n( (int) $l->n ), mysql2date( 'j M Y, H:i', $l->f ) ) ) . '</li>';
			}
			echo '</ul>';
		}
	}
	echo '</td></tr>';
}
add_action( 'insightweb_si_settings_rows', 'insightweb_si_import_rows' );

/**
 * The preview of a pending import: what was recognised, the counts, the skipped rows and the Confirm and Cancel buttons.
 *
 * @param array $pending Pending import (raw, kind, detected, note, name).
 */
function insightweb_si_import_review( array $pending ): void {
	$kind  = (string) ( $pending['kind'] ?? '' );
	$kinds = insightweb_si_import_kinds();
	$pv    = isset( $kinds[ $kind ] ) ? insightweb_si_import_preview( $kind, (string) $pending['raw'] ) : array();
	echo '<div class="insightweb-card" id="iw-import-review">';
	echo '<h3>' . esc_html__( 'Check before importing', 'insightweb' ) . '</h3>';
	if ( ! empty( $pending['name'] ) ) {
		/* translators: %s: file name. */
		echo '<p>' . esc_html( sprintf( __( 'From %s.', 'insightweb' ), (string) $pending['name'] ) ) . '</p>';
	}
	if ( ! $pv ) {
		wp_admin_notice( esc_html( (string) ( $pending['note'] ?? __( 'This could not be recognised.', 'insightweb' ) ) ), array( 'type' => 'warning', 'additional_classes' => array( 'inline' ) ) );
	} else {
		/* translators: %s: kind of import. */
		echo '<p><strong>' . esc_html( sprintf( __( 'Read as: %s', 'insightweb' ), (string) $kinds[ $kind ] ) ) . '</strong></p>';
		if ( ! empty( $pending['note'] ) ) {
			echo '<p class="description">' . esc_html( (string) $pending['note'] ) . '</p>';
		}
		if ( '' !== $pv['error'] ) {
			wp_admin_notice( esc_html( $pv['error'] ), array( 'type' => 'error', 'additional_classes' => array( 'inline' ) ) );
		} else {
			if ( $pv['cols'] ) {
				$c = array();
				foreach ( $pv['cols'] as $role => $col ) {
					$c[] = $role . ' ← "' . $col . '"';
				}
				echo '<p>' . esc_html__( 'Columns used:', 'insightweb' ) . ' ' . esc_html( implode( ', ', $c ) ) . '</p>';
			}
			$will = (int) $pv['known'] + (int) $pv['fresh'];
			/* translators: 1: rows that will be stored, 2: rows in the file. */
			echo '<p>' . esc_html( sprintf( __( '%1$s of %2$s rows will be stored.', 'insightweb' ), number_format_i18n( $will ), number_format_i18n( (int) $pv['total'] ) ) );
			if ( $pv['known'] && 'gov' !== $kind && 'links' !== $kind ) {
				/* translators: %s: number of rows. */
				echo ' ' . esc_html( sprintf( _n( '%s is one of your keywords.', '%s are your keywords.', (int) $pv['known'], 'insightweb' ), number_format_i18n( (int) $pv['known'] ) ) );
			}
			if ( $pv['fresh'] ) {
				/* translators: 1: number of terms, 2: what happens to them. */
				echo ' ' . esc_html( sprintf( __( '%1$s new terms %2$s.', 'insightweb' ), number_format_i18n( (int) $pv['fresh'] ), (string) $pv['fresh_to'] ) );
			}
			if ( $pv['links'] ) {
				/* translators: 1: link rows, 2: linked pages, 3: DR values. */
				echo ' ' . esc_html( sprintf( __( '%1$s links, %2$s linked pages, %3$s DR values.', 'insightweb' ), number_format_i18n( (int) $pv['links']['rows'] ), number_format_i18n( (int) $pv['links']['pages'] ), number_format_i18n( (int) $pv['links']['dr'] ) ) );
			}
			if ( $pv['other'] ) {
				/* translators: %s: number of rows. */
				echo ' ' . esc_html( sprintf( __( '%s rows from another source are left out.', 'insightweb' ), number_format_i18n( (int) $pv['other'] ) ) );
			}
			echo '</p>';
			if ( $pv['skipped'] ) {
				/* translators: %s: number of rows. */
				echo '<p><strong>' . esc_html( sprintf( _n( '%s row will be skipped:', '%s rows will be skipped:', (int) $pv['skipped'], 'insightweb' ), number_format_i18n( (int) $pv['skipped'] ) ) ) . '</strong> ';
				$parts = array();
				foreach ( $pv['reasons'] as $why => $n ) {
					$parts[] = number_format_i18n( (int) $n ) . ' × ' . $why;
				}
				echo esc_html( implode( '; ', $parts ) ) . '</p>';
			}
			if ( $pv['sample'] ) {
				echo '<table class="widefat striped" style="max-width:640px"><thead><tr><th>' . esc_html__( 'First rows', 'insightweb' ) . '</th><th>' . esc_html__( 'Figure', 'insightweb' ) . '</th><th>' . esc_html__( 'What happens', 'insightweb' ) . '</th></tr></thead><tbody>';
				foreach ( $pv['sample'] as $s ) {
					echo '<tr><td>' . esc_html( $s[0] ) . '</td><td>' . esc_html( $s[1] ) . '</td><td>' . esc_html( $s[2] ) . '</td></tr>';
				}
				echo '</tbody></table>';
			}
			if ( $pv['bad'] ) {
				echo '<div><p class="insightweb-subhead">' . esc_html__( 'Skipped rows', 'insightweb' ) . '</p><ul>';
				foreach ( $pv['bad'] as $b ) {
					/* translators: 1: row number, 2: text of the row, 3: reason. */
					echo '<li>' . esc_html( sprintf( __( 'Row %1$s "%2$s": %3$s', 'insightweb' ), (string) $b[0], mb_substr( $b[1], 0, 60 ), $b[2] ) ) . '</li>';
				}
				echo '</ul></div>';
			}
		}
	}
	$post = esc_url( admin_url( 'admin-post.php' ) );
	echo '<div class="insightweb-actions">'; // one row that wraps as a whole: the buttons keep together
	if ( $pv && '' === $pv['error'] && ( (int) $pv['known'] + (int) $pv['fresh'] ) > 0 ) {
		echo '<form method="post" action="' . $post . '"><input type="hidden" name="action" value="insightweb_import_confirm">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		wp_nonce_field( 'insightweb_import_confirm' );
		echo '<input type="hidden" name="kind" value="' . esc_attr( $kind ) . '">';
		echo insightweb_submit( __( 'Import these rows', 'insightweb' ), 'check', '', 'submit' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo '</form>';
	}
	echo '<form method="post" action="' . $post . '" class="insightweb-actions__group"><input type="hidden" name="action" value="insightweb_import">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	wp_nonce_field( 'insightweb_import' );
	echo '<label class="screen-reader-text" for="insightweb-import-kind2">' . esc_html__( 'Read it as', 'insightweb' ) . '</label><select id="insightweb-import-kind2" name="kind">' . insightweb_si_import_kind_options( $kind ) . '</select> '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo insightweb_submit( __( 'Read it as this instead', 'insightweb' ), 'upload', 'outline', 'submit' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form>';
	echo '<form method="post" action="' . $post . '"><input type="hidden" name="action" value="insightweb_import_cancel">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	wp_nonce_field( 'insightweb_import_cancel' );
	echo insightweb_submit( __( 'Cancel', 'insightweb' ), 'x', 'outline', 'submit' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form></div></div>';
}

/**
 * Who may send an import: the Search Insights managers, or a separate sender account that has only the capability
 * insightweb_si_import (the owner creates that user; it can import and nothing else in Search Insights).
 */
function insightweb_si_can_import(): bool {
	return current_user_can( insightweb_si_cap() ) || current_user_can( 'insightweb_import' );
}

/**
 * Leave the screen with a message: a failed upload or an unreadable file shows as an error on the Import section.
 *
 * @param string $msg Plain-words reason.
 */
function insightweb_si_import_fail( string $msg ): void {
	set_transient(
		'insightweb_import_result_' . get_current_user_id(),
		array(
			'rows'    => 0,
			'skipped' => 0,
			'error'   => $msg,
			'kind'    => '',
		),
		5 * MINUTE_IN_SECONDS
	);
	wp_safe_redirect( str_replace( '#iw-import', '#iw-import-result', insightweb_si_import_url( array( 'imported' => 1 ) ) ) );
	exit;
}

/** The size as the server limits it, in words. */
function insightweb_si_import_limit_text(): string {
	/* translators: 1: upload limit, 2: post limit. */
	return sprintf( __( 'The server accepts files up to %1$s (upload_max_filesize) in requests up to %2$s (post_max_size). Paste the rows instead, or send a smaller file.', 'insightweb' ), (string) ini_get( 'upload_max_filesize' ), (string) ini_get( 'post_max_size' ) );
}

// Step 1: read the file or paste, find the kind, keep the text for the preview. Nothing is stored yet.
add_action(
	'admin_post_insightweb_import',
	function () {
		// A file bigger than post_max_size empties $_POST and $_FILES: the nonce check would fail with a bare "link expired".
		if ( empty( $_POST ) && empty( $_FILES ) && isset( $_SERVER['CONTENT_LENGTH'] ) && (int) $_SERVER['CONTENT_LENGTH'] > 0 ) {
			if ( insightweb_si_can_import() ) {
				insightweb_si_import_fail( __( 'The file is larger than the server lets a form send.', 'insightweb' ) . ' ' . insightweb_si_import_limit_text() );
			}
			wp_die( esc_html__( 'Not allowed.', 'insightweb' ), 403 );
		}
		if ( ! insightweb_si_can_import() || ! check_admin_referer( 'insightweb_import' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'insightweb' ), 403 );
		}
		$kinds = insightweb_si_import_kinds();
		$kind  = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : 'auto';
		if ( 'auto' !== $kind && ! isset( $kinds[ $kind ] ) ) {
			wp_die( esc_html__( 'Unknown import.', 'insightweb' ), 400 );
		}
		$pending = get_transient( 'insightweb_import_pending_' . get_current_user_id() );
		$raw     = isset( $_POST['paste'] ) ? (string) wp_unslash( $_POST['paste'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- parsed as a table; each value is sanitised where it is read.
		$name    = '';
		if ( ! empty( $_FILES['file']['name'] ) ) {
			$err = isset( $_FILES['file']['error'] ) ? (int) $_FILES['file']['error'] : 0;
			if ( UPLOAD_ERR_INI_SIZE === $err || UPLOAD_ERR_FORM_SIZE === $err ) {
				insightweb_si_import_fail( __( 'The file is larger than the server allows.', 'insightweb' ) . ' ' . insightweb_si_import_limit_text() );
			}
			if ( UPLOAD_ERR_OK !== $err ) {
				insightweb_si_import_fail( __( 'The file did not arrive (the upload stopped or the server has no space for it). Try again, or paste the rows.', 'insightweb' ) );
			}
			$name = sanitize_file_name( wp_unslash( $_FILES['file']['name'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised here.
			$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
			if ( 'pdf' === $ext ) {
				insightweb_si_import_fail( __( 'A PDF is read in your browser, not on the server, and the browser could not read this one (JavaScript is off, or the PDF is a scan with no text). Export a CSV from the tool, or paste the rows.', 'insightweb' ) );
			}
			if ( ! in_array( $ext, array( 'csv', 'tsv', 'txt', 'json', 'text' ), true ) ) {
				insightweb_si_import_fail( __( 'Choose a .csv, .tsv, .txt, .json or .pdf file, or paste the rows.', 'insightweb' ) );
			}
			if ( isset( $_FILES['file']['size'] ) && absint( $_FILES['file']['size'] ) > INSIGHTWEB_SI_IMPORT_MAX_BYTES ) {
				insightweb_si_import_fail( __( 'The file is larger than 2 MB. Split it, or send the columns you need.', 'insightweb' ) );
			}
			require_once ABSPATH . 'wp-admin/includes/file.php';
			// The extension is checked above; content sniffing is skipped because Keyword Planner's UTF-16 and Excel's
			// Windows-1252 exports are often detected as binary and refused. The file is only read as text and deleted at once.
			$up = wp_handle_upload(
				$_FILES['file'], // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- core upload handling checks it.
				array(
					'test_form' => false,
					'test_type' => false,
				)
			);
			if ( ! empty( $up['error'] ) ) {
				insightweb_si_import_fail( (string) $up['error'] );
			}
			$raw = (string) file_get_contents( $up['file'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the uploaded file.
			wp_delete_file( $up['file'] );
		}
		$raw = insightweb_si_import_decode( $raw ); // UTF-8 from here on: UTF-16 or Windows-1252 bytes cannot be stored as text for the preview.
		if ( '' === trim( $raw ) && is_array( $pending ) && ! empty( $pending['raw'] ) ) { // "Read it as this instead": the same text again.
			$raw  = (string) $pending['raw'];
			$name = (string) ( $pending['name'] ?? '' );
		}
		if ( '' === trim( $raw ) ) {
			insightweb_si_import_fail( __( 'Nothing to import: choose a file or paste the rows.', 'insightweb' ) );
		}
		if ( strlen( $raw ) > INSIGHTWEB_SI_IMPORT_MAX_BYTES ) {
			insightweb_si_import_fail( __( 'The text is larger than 2 MB. Split it, or send the columns you need.', 'insightweb' ) );
		}
		$note = '';
		if ( 'auto' === $kind ) {
			$d    = insightweb_si_import_detect( $raw );
			$kind = $d['kind'];
			$note = $d['note'];
		} else {
			$d    = insightweb_si_import_detect( $raw );
			$note = $d['kind'] === $kind ? $d['note'] : '';
		}
		set_transient(
			'insightweb_import_pending_' . get_current_user_id(),
			array(
				'raw'  => $raw,
				'kind' => $kind,
				'note' => $note,
				'name' => $name,
			),
			15 * MINUTE_IN_SECONDS
		);
		wp_safe_redirect( insightweb_si_import_url( array( 'import_review' => 1 ) ) );
		exit;
	}
);

// Step 2: the person confirmed the preview: store it.
add_action(
	'admin_post_insightweb_import_confirm',
	function () {
		if ( ! insightweb_si_can_import() || ! check_admin_referer( 'insightweb_import_confirm' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'insightweb' ), 403 );
		}
		$pending = get_transient( 'insightweb_import_pending_' . get_current_user_id() );
		$kind    = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '';
		if ( ! is_array( $pending ) || empty( $pending['raw'] ) || ! isset( insightweb_si_import_kinds()[ $kind ] ) ) {
			insightweb_si_import_fail( __( 'The preview has expired (it is kept for 15 minutes). Choose the file again.', 'insightweb' ) );
		}
		delete_transient( 'insightweb_import_pending_' . get_current_user_id() );
		$res = insightweb_si_import( $kind, (string) $pending['raw'] );
		set_transient( 'insightweb_import_result_' . get_current_user_id(), $res + array( 'kind' => $kind ), 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( ! empty( $res['error'] ) ? str_replace( '#iw-import', '#iw-import-result', insightweb_si_import_url( array( 'imported' => 1 ) ) ) : insightweb_si_import_url( array( 'imported' => 1 ) ) );
		exit;
	}
);

add_action(
	'admin_post_insightweb_import_cancel',
	function () {
		if ( ! insightweb_si_can_import() || ! check_admin_referer( 'insightweb_import_cancel' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'insightweb' ), 403 );
		}
		delete_transient( 'insightweb_import_pending_' . get_current_user_id() );
		wp_safe_redirect( insightweb_si_import_url() );
		exit;
	}
);

// The result notice. Settings fires this hook twice (the page and its table); the message shows once.
add_action(
	'insightweb_si_settings_notices',
	function () {
		static $shown = false;
		if ( $shown || ! isset( $_GET['imported'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- message only.
			return;
		}
		$r = get_transient( 'insightweb_import_result_' . get_current_user_id() );
		if ( ! is_array( $r ) ) {
			return;
		}
		$shown = true;
		delete_transient( 'insightweb_import_result_' . get_current_user_id() );
		if ( '' !== (string) $r['error'] ) {
			// The page opens at this notice (#iw-import-result), not below it at the form (30 Nov 2026: it was scrolled out of view).
			wp_admin_notice(
				esc_html( (string) $r['error'] ),
				array(
					'type'               => 'error',
					'id'                 => 'iw-import-result',
					'additional_classes' => array( 'inline' ),
				)
			);
			return;
		}
		/* translators: 1: import kind, 2: rows stored, 3: rows skipped. */
		$msg = sprintf( _n( '%1$s: %2$s row stored, %3$s skipped.', '%1$s: %2$s rows stored, %3$s skipped.', (int) $r['rows'], 'insightweb' ), explode( ' (', (string) ( insightweb_si_import_kinds()[ $r['kind'] ] ?? $r['kind'] ) )[0], number_format_i18n( (int) $r['rows'] ), number_format_i18n( (int) $r['skipped'] ) );
		if ( ! empty( $r['other'] ) ) {
			/* translators: %s: rows. */
			$msg .= ' ' . sprintf( __( '%s rows from another source (such as the browser checks) were left out.', 'insightweb' ), number_format_i18n( (int) $r['other'] ) );
		}
		if ( ! empty( $r['rising'] ) ) {
			/* translators: %s: terms. */
			$msg .= ' ' . sprintf( __( '%s terms that are not keywords yet went to Rising.', 'insightweb' ), number_format_i18n( (int) $r['rising'] ) );
		}
		wp_admin_notice( esc_html( $msg ), array( 'type' => 'success', 'additional_classes' => array( 'inline' ) ) );
	}
);
