<?php
/**
 * One bulk action for every InsightWeb list table: "Export selected (CSV)". It writes exactly the visible columns of
 * the selected rows (the same text the table shows, no new data), after the table's own bulk nonce and the plugin
 * capability have been checked, the same two checks the row actions use.
 *
 * How it runs: the screen asks for output buffering when the request is an export (insightweb_si_export_boot()), so
 * nothing has been sent when a table is drawn. The table that owns the nonce answers it (export_if_requested(), called
 * from its display()), throws the buffered page away and sends the file. A table that does not own it carries on.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_SI_EXPORT_ACTION = 'export_csv';

/**
 * Is the bulk action in the request the export? (The top menu is "action", the bottom one "action2".)
 *
 * @param array $request The request.
 */
function insightweb_si_export_action_in( array $request ): bool {
	foreach ( array( 'action', 'action2' ) as $key ) {
		if ( isset( $request[ $key ] ) && INSIGHTWEB_SI_EXPORT_ACTION === sanitize_key( wp_unslash( $request[ $key ] ) ) ) {
			return true;
		}
	}
	return false;
}

/**
 * What a request asks of one table. Pure, so it can be tested: the nonce and the capability are passed in.
 *
 * @param array    $request The request.
 * @param string   $plural  The table's plural name: its bulk nonce is "bulk-{plural}".
 * @param string   $field   The name of the row checkboxes.
 * @param callable $verify  fn( $nonce, $action ): bool, wp_verify_nonce().
 * @param callable $can     fn(): bool, may this user see the table.
 * @return array state (skip: not for this table; denied; empty: nothing selected; export) and ids.
 */
function insightweb_si_export_decide( array $request, string $plural, string $field, callable $verify, callable $can ): array {
	$none = array( 'state' => 'skip', 'ids' => array() );
	if ( ! insightweb_si_export_action_in( $request ) ) {
		return $none;
	}
	$nonce = isset( $request['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $request['_wpnonce'] ) ) : '';
	if ( '' === $nonce || ! $verify( $nonce, 'bulk-' . $plural ) ) {
		return $none; // Another table's request, or none worth answering.
	}
	if ( ! $can() ) {
		return array( 'state' => 'denied', 'ids' => array() );
	}
	$ids = array();
	if ( '' !== $field && isset( $request[ $field ] ) ) {
		foreach ( (array) wp_unslash( $request[ $field ] ) as $id ) {
			$id = sanitize_text_field( (string) $id );
			if ( '' !== $id ) {
				$ids[] = $id;
			}
		}
	}
	return array( 'state' => $ids ? 'export' : 'empty', 'ids' => $ids );
}

/**
 * Called by the screen before it prints anything: an export asks for output buffering (the page is discarded when a
 * table answers), and the table's own state (page, sort, search, view) is read back from the address the form was on,
 * so the rows that were ticked are the rows that are listed.
 */
function insightweb_si_export_boot(): void {
	if ( ! insightweb_si_export_action_in( $_REQUEST ) || empty( $_REQUEST['_wpnonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- only starts buffering; the table checks the nonce before it sends anything.
		return;
	}
	$ref = isset( $_REQUEST['_wp_http_referer'] ) ? wp_unslash( $_REQUEST['_wp_http_referer'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- read-only state, as above.
	if ( is_string( $ref ) && '' !== $ref ) {
		wp_parse_str( (string) wp_parse_url( $ref, PHP_URL_QUERY ), $args );
		foreach ( $args as $key => $value ) {
			if ( ! isset( $_REQUEST[ $key ] ) && ! in_array( $key, array( 'action', 'action2', '_wpnonce', '_wp_http_referer' ), true ) ) {
				$_GET[ $key ] = $_REQUEST[ $key ] = $value; // phpcs:ignore WordPress.Security.NonceVerification -- the same read-only state.
			}
		}
	}
	ob_start();
	// An export from an Overview box: the box is drawn here, in the buffer, so its table answers the request.
	$box = isset( $_REQUEST['insightweb_box'] ) ? sanitize_key( wp_unslash( $_REQUEST['insightweb_box'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- the table checks the nonce before it sends anything.
	if ( '' !== $box && function_exists( 'insightweb_overview_section_html' ) && current_user_can( insightweb_si_cap() ) ) {
		insightweb_overview_section_html( $box );
	}
}

/**
 * A CSV file's text. Every cell goes through insightweb_si_csv_cell() (includes/cron/snapshot.php), which makes a cell a
 * spreadsheet would run as a formula a text; fputcsv() does the quoting.
 *
 * @param string[] $heads The header line.
 * @param array    $rows  Rows of cell texts.
 */
function insightweb_si_csv( array $heads, array $rows ): string {
	$fh = fopen( 'php://temp', 'w+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- an in-memory buffer.
	foreach ( array_merge( array( $heads ), $rows ) as $row ) {
		fputcsv( $fh, array_map( fn( $c ) => insightweb_si_csv_cell( (string) $c ), $row ), ',', '"', '\\', "\r\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv
	}
	rewind( $fh );
	$out = (string) stream_get_contents( $fh );
	fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	return $out;
}

/**
 * The text of a cell of escaped HTML: tags stripped, a line break read as " / ", entities decoded, spaces collapsed.
 *
 * @param string $html The cell.
 */
function insightweb_si_export_text( string $html ): string {
	$html = (string) preg_replace( '#<details\b[^>]*insightweb-rowmenu.*?</details>#s', '', $html ); // The row actions menu is buttons, not data.
	$html = (string) preg_replace( '#<(div|span)\b[^>]*\brow-actions\b[^>]*>.*?</\1>#s', '', $html );
	$html = (string) preg_replace( '#<br\s*/?>#i', ' / ', $html );
	$html = (string) preg_replace( '#(</[a-z0-9]+>)\s*(<[a-z])#i', '$1 $2', $html ); // Two blocks side by side stay two words.
	$html = (string) preg_replace( '#<(span class="description"|div\b|p\b|li\b)#', ' <$1', $html ); // A note under a value is another word.
	$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
	return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
}

/**
 * Send the file and stop. The buffered page is thrown away first.
 *
 * @param string   $plural The table's name, for the file name.
 * @param string[] $heads  Header line.
 * @param array    $rows   Rows of cell texts.
 */
function insightweb_si_export_send( string $plural, array $heads, array $rows ): void {
	while ( ob_get_level() > 0 ) {
		ob_end_clean();
	}
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="insightweb-' . sanitize_title( $plural ) . '-' . gmdate( 'Y-m-d' ) . '.csv"' );
	echo "\xEF\xBB\xBF" . insightweb_si_csv( $heads, $rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a CSV file, not HTML.
	exit;
}

/** The shared part of every InsightWeb list table: the export action and what it needs from the table. */
trait InsightWeb_SI_Bulk_Export {

	/**
	 * The table's own bulk actions, then "Export selected (CSV)".
	 *
	 * @param array $actions Action => label.
	 */
	protected function bulk_with_export( array $actions ): array {
		$actions[ INSIGHTWEB_SI_EXPORT_ACTION ] = __( 'Export selected (CSV)', 'insightweb' );
		return $actions;
	}

	/** Columns the user has hidden in Screen Options. */
	protected function export_hidden(): array {
		return function_exists( 'insightweb_hidden_columns' ) ? insightweb_hidden_columns( $this->get_columns() ) : array();
	}

	/** Column => plain label of the columns that are showing, never the checkbox. */
	protected function export_columns(): array {
		$cols = $this->get_columns();
		unset( $cols['cb'] );
		$cols = array_diff_key( $cols, array_flip( $this->export_hidden() ) );
		return array_map( 'insightweb_si_export_text', $cols );
	}

	/** The header line of the file. */
	public function export_heads(): array {
		return array_values( $this->export_columns() );
	}

	/**
	 * The name of the row checkboxes, read from the first row's own checkbox.
	 */
	public function export_field(): string {
		foreach ( (array) $this->items as $item ) {
			if ( preg_match( '/\sname=["\']([^"\'\[\]]+)\[\]["\']/', (string) $this->column_cb( $item ), $m ) ) {
				return $m[1];
			}
		}
		return '';
	}

	/**
	 * A row's checkbox value.
	 *
	 * @param mixed $item Row.
	 */
	public function export_id( $item ): string {
		return preg_match( '/\svalue=["\']([^"\']*)["\']/', (string) $this->column_cb( $item ), $m ) ? html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ) : '';
	}

	/**
	 * The text of the selected rows, in the table's order, one cell per showing column.
	 *
	 * @param string[] $ids Checkbox values.
	 */
	public function export_rows( array $ids ): array {
		$rows = array();
		$cols = array_keys( $this->export_columns() );
		foreach ( (array) $this->items as $item ) {
			if ( ! in_array( $this->export_id( $item ), $ids, true ) ) {
				continue;
			}
			$row = array();
			foreach ( $cols as $col ) {
				$html  = method_exists( $this, 'column_' . $col ) ? $this->{'column_' . $col}( $item ) : $this->column_default( $item, $col );
				$row[] = insightweb_si_export_text( (string) $html );
			}
			$rows[] = $row;
		}
		return $rows;
	}

	/** Answer an export for this table, if the request is one with this table's nonce. */
	protected function export_if_requested(): void {
		$plural = (string) $this->_args['plural'];
		$d      = insightweb_si_export_decide( $_REQUEST, $plural, $this->export_field(), 'wp_verify_nonce', fn() => current_user_can( insightweb_si_cap() ) ); // phpcs:ignore WordPress.Security.NonceVerification -- decide() verifies the nonce.
		if ( 'skip' === $d['state'] ) {
			return;
		}
		if ( 'denied' === $d['state'] ) {
			wp_die( esc_html__( 'Not allowed.', 'insightweb' ), 403 );
		}
		$rows = 'export' === $d['state'] ? $this->export_rows( $d['ids'] ) : array();
		if ( ! $rows ) {
			$back = remove_query_arg( array( 'action', 'action2', '_wpnonce', '_wp_http_referer', $this->export_field() ), wp_get_referer() ? wp_get_referer() : '' );
			wp_safe_redirect( add_query_arg( 'insightweb_export', 'none', $back ? $back : admin_url( 'admin.php?page=' . INSIGHTWEB_SI_SLUG ) ) );
			exit;
		}
		insightweb_si_export_send( $plural, $this->export_heads(), $rows );
	}

	/** Core's table, after an export request has been answered. */
	public function display() {
		$this->export_if_requested();
		parent::display();
	}
}
