<?php
/**
 * Export selected (CSV) for every InsightWeb list table, as an adapter to the shared helper (admin/components.php:
 * insightweb_table_export_gate() decides who may ask and for what, insightweb_table_export_csv() sends the file; the CSV text
 * and its formula guard are in includes/functions/table-export.php). This file holds none of that. It only does what the shared
 * helper cannot know: which rows a table has selected, which columns are showing, and the text of a cell.
 *
 * How it runs: the screen asks for output buffering when the request is an export (insightweb_si_export_boot()), so nothing has
 * been sent when a table is drawn. The table that owns the nonce answers it (export_if_requested(), called from its display()),
 * throws the buffered page away and sends the file. A table that does not own it carries on.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Called by the screen before it prints anything: an export asks for output buffering (the page is discarded when a table
 * answers), and the table's own state (page, sort, search, view) is read back from the address the form was on, so the rows
 * that were ticked are the rows that are listed. Nothing is sent and no row is read here, except an Overview box, which is drawn
 * to be answered: that only happens for a user who may view the screen and with the nonce of the table that asked, checked first.
 * The shared gate checks the nonce and the capability again when the table answers.
 */
function insightweb_si_export_boot(): void {
	// phpcs:disable WordPress.Security.NonceVerification -- the capability and the table's nonce are checked below before the state is read back or a box is drawn.
	$asked = false;
	foreach ( array( 'action', 'action2' ) as $key ) {
		if ( isset( $_REQUEST[ $key ] ) && 'export_csv' === sanitize_key( wp_unslash( $_REQUEST[ $key ] ) ) ) {
			$asked = true;
		}
	}
	$nonce = isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';
	if ( ! $asked || '' === $nonce ) {
		return;
	}
	ob_start();
	if ( ! current_user_can( insightweb_si_cap() ) ) {
		return; // The table's gate answers with Not allowed.
	}
	// An export from an Overview box names its table, so the nonce can be checked before the box is drawn.
	$plural = isset( $_REQUEST['insightweb_table'] ) ? sanitize_key( wp_unslash( $_REQUEST['insightweb_table'] ) ) : '';
	$box    = isset( $_REQUEST['insightweb_box'] ) ? sanitize_key( wp_unslash( $_REQUEST['insightweb_box'] ) ) : '';
	$ref    = isset( $_REQUEST['_wp_http_referer'] ) ? wp_unslash( $_REQUEST['_wp_http_referer'] ) : '';
	// phpcs:enable
	if ( '' === $plural || ! wp_verify_nonce( $nonce, 'bulk-' . $plural ) ) {
		$plural = ''; // No named table, or its nonce does not match: the box is not drawn.
	}
	if ( is_string( $ref ) && '' !== $ref ) {
		wp_parse_str( (string) wp_parse_url( $ref, PHP_URL_QUERY ), $args );
		foreach ( insightweb_table_export_state_args( (array) $args ) as $key => $value ) {
			if ( ! isset( $_REQUEST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- state read back, not acted on.
				$_GET[ $key ] = $_REQUEST[ $key ] = $value;
			}
		}
	}
	if ( '' !== $box && '' !== $plural && function_exists( 'insightweb_overview_section_html' ) ) {
		insightweb_overview_section_html( $box );
	}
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

/** What a list table gives the shared export: its bulk action, the selected rows, the showing columns, a cell's text. */
trait InsightWeb_SI_Bulk_Export {

	/**
	 * The table's own bulk actions, then "Export selected (CSV)".
	 *
	 * @param array $actions Action => label.
	 */
	protected function bulk_with_export( array $actions ): array {
		$actions['export_csv'] = __( 'Export selected (CSV)', 'insightweb' );
		return $actions;
	}

	/** Columns the user has hidden in Screen Options. */
	protected function export_hidden(): array {
		return function_exists( 'insightweb_hidden_columns' ) ? insightweb_hidden_columns( $this->get_columns() ) : array();
	}

	/** Column key => plain label of the columns that are showing, never the checkbox. */
	public function export_columns(): array {
		$cols = $this->get_columns();
		unset( $cols['cb'] );
		$cols = array_diff_key( $cols, array_flip( $this->export_hidden() ) );
		return array_map( 'insightweb_si_export_text', $cols );
	}

	/** The name of the row checkboxes, read from the first row's own checkbox. */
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
	 * The rows of this page that were selected, in the table's order.
	 *
	 * @param string[] $keys Checkbox values.
	 */
	public function export_items( array $keys ): array {
		$out = array();
		foreach ( (array) $this->items as $item ) {
			if ( in_array( $this->export_id( $item ), $keys, true ) ) {
				$out[] = $item;
			}
		}
		return $out;
	}

	/**
	 * The text of one cell, as the table shows it.
	 *
	 * @param mixed  $item Row.
	 * @param string $col  Column key.
	 */
	public function export_cell( $item, string $col ): string {
		$html = method_exists( $this, 'column_' . $col ) ? $this->{'column_' . $col}( $item ) : $this->column_default( $item, $col );
		return insightweb_si_export_text( (string) $html );
	}

	/** Answer an export for this table, if the request is one with this table's nonce. */
	protected function export_if_requested(): void {
		$plural = sanitize_title( (string) $this->_args['plural'] );
		$gate   = insightweb_table_export_gate( (string) $this->_args['plural'], $this->export_field() );
		if ( null === $gate || ( is_wp_error( $gate ) && 'bad_nonce' === $gate->get_error_code() ) ) {
			return; // Not an export, or another table's.
		}
		if ( is_wp_error( $gate ) && 'forbidden' === $gate->get_error_code() ) {
			wp_die( esc_html( $gate->get_error_message() ), 403 );
		}
		$items = is_wp_error( $gate ) ? array() : $this->export_items( $gate );
		if ( ! $items ) { // Nothing selected, or the rows are no longer on this page.
			$back = remove_query_arg( array( 'action', 'action2', '_wpnonce', '_wp_http_referer', $this->export_field() ), wp_get_referer() ? wp_get_referer() : '' );
			wp_safe_redirect( add_query_arg( 'insightweb_export', 'none', $back ? $back : admin_url( 'admin.php?page=' . INSIGHTWEB_SI_SLUG ) ) );
			exit;
		}
		while ( ob_get_level() > 0 ) {
			ob_end_clean(); // The page buffered at screen load is thrown away.
		}
		insightweb_table_export_csv( $plural, $this->export_columns(), $items, array( $this, 'export_cell' ) );
	}

	/** Core's table, after an export request has been answered. */
	public function display() {
		$this->export_if_requested();
		parent::display();
	}
}
