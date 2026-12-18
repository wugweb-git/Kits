<?php
/**
 * A core list table for InsightWeb's plain admin tables (WP_List_Table, no hand-built tables), with the same set as
 * every InsightWeb list table: a checkbox column first (select-all in the head and foot, each box named for its row), a
 * bulk actions menu ("Export selected (CSV)"), sortable heads, a search box and pagination. Rows come ready as cells of
 * escaped HTML. Pages: the rows it holds (per_page, 20 unless asked), or one page the screen already fetched (per_page
 * and total). It prints its own GET form (nonce, hidden page and tab), so it must not sit inside another form.
 * The same pattern as the other Wugweb plugins' *_simple_table() helpers, each plugin with its own copy and prefix.
 * Loaded by insightweb_si_simple_table() (admin-table.php) only when a screen renders one.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-insightweb-no-fold.php';
require_once __DIR__ . '/bulk-export.php';

/** Plain rows in a core list table. */
class InsightWeb_SI_Simple_Table extends WP_List_Table {

	use InsightWeb_SI_No_Fold;
	use InsightWeb_SI_Bulk_Export;

	/** @var array column => label */
	private $cols;

	/** @var array rows: column => escaped HTML, plus _sort => column => raw value to sort by, _after => a whole row of escaped HTML printed under it */
	private $rows;

	/**
	 * @var array per_page (0: all on one page), total (rows are already that page), primary, fixed (bool), empty
	 * (text when there are no rows; null: core's "No items found."), foot (bool: the footer header row), sortable
	 * (column => true to sort descending first, false ascending first; the rows keep their own order until a heading
	 * is clicked), caption (a screen-reader caption), labelledby (the id of the heading that names the table).
	 */
	private $opts;

	/**
	 * @param string $plural Table name (CSS class, screen-reader texts, and the prefix of its sort and header ids).
	 * @param array  $cols   Column => label.
	 * @param array  $rows   Rows.
	 * @param array  $opts   Options (see $opts).
	 */
	public function __construct( $plural, array $cols, array $rows, array $opts = array() ) {
		parent::__construct( array( 'singular' => $plural, 'plural' => $plural, 'ajax' => false, 'screen' => get_current_screen() ? get_current_screen() : WP_Screen::get( 'toplevel_page_' . INSIGHTWEB_SI_SLUG ) ) ); // An Overview box is drawn by admin-ajax, which has no current screen.
		$this->cols = isset( $cols['cb'] ) ? $cols : array( 'cb' => '<input type="checkbox">' ) + $cols; // The checkbox column is always first.
		$this->rows = $rows;
		$this->opts = $opts + array( 'per_page' => 20, 'search' => true, 'total' => null, 'primary' => (string) array_key_first( $cols ), 'fixed' => false, 'empty' => null, 'foot' => true, 'sortable' => array(), 'caption' => '', 'labelledby' => '' );
	}

	/**
	 * Core's table, in a box of its own (so the shell's page parts read its pages, not a neighbour's), with header ids
	 * unique to it and no repeated tbody id; with opts foot false, without the footer row that repeats the headings.
	 */
	public function display() {
		$this->export_if_requested();
		echo '<form method="get" class="insightweb-bulk-form"><div>';
		$box = isset( $GLOBALS['insightweb_si_box'] ) ? (string) $GLOBALS['insightweb_si_box'] : '';
		if ( '' !== $box ) { // An Overview box (drawn by admin-ajax): its export is posted to the Overview, which draws the box again to answer it.
			echo '<input type="hidden" name="page" value="' . esc_attr( INSIGHTWEB_SI_SLUG ) . '"><input type="hidden" name="tab" value="overview"><input type="hidden" name="insightweb_box" value="' . esc_attr( $box ) . '"><input type="hidden" name="insightweb_table" value="' . esc_attr( (string) $this->_args['plural'] ) . '">';
		}
		foreach ( '' !== $box ? array() : array( 'page', 'tab', 'view', 'group' ) as $key ) {
			if ( isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only.
				echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( sanitize_text_field( wp_unslash( (string) $_GET[ $key ] ) ) ) . '">'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only.
			}
		}
		$this->display_tablenav( 'top' );
		$this->screen->render_screen_reader_content( 'heading_list' );
		echo '<table class="wp-list-table ' . esc_attr( implode( ' ', $this->get_table_classes() ) ) . '"' . ( '' !== (string) $this->opts['labelledby'] ? ' aria-labelledby="' . esc_attr( $this->opts['labelledby'] ) . '"' : '' ) . '>';
		$this->print_table_description();
		echo '<thead><tr>';
		$this->print_column_headers();
		echo '</tr></thead><tbody>';
		$this->display_rows_or_placeholder();
		echo '</tbody>';
		if ( $this->opts['foot'] ) {
			echo '<tfoot><tr>';
			$this->print_column_headers( false );
			echo '</tr></tfoot>';
		}
		echo '</table>';
		$this->display_tablenav( 'bottom' );
		echo '</div></form>';
	}

	/** The caption: the screen's own (opts caption), else core's sort description. */
	public function print_table_description() {
		if ( '' !== (string) $this->opts['caption'] ) {
			echo '<caption class="screen-reader-text">' . esc_html( $this->opts['caption'] ) . '</caption>';
			return;
		}
		parent::print_table_description();
	}

	/**
	 * Core's header row, with ids unique to this table: core prints each heading as id='column', so two tables on one
	 * screen repeat the same ids. Each id (and the select-all checkbox's) gets the table's name in front.
	 *
	 * @param bool $with_id Print the ids (core: the header row yes, the footer row no).
	 */
	public function print_column_headers( $with_id = true ) {
		ob_start();
		parent::print_column_headers( $with_id );
		$html   = (string) ob_get_clean();
		$prefix = $this->_args['plural'] . '-'; // Core keeps plural as sanitize_key().
		if ( $with_id ) {
			foreach ( array_keys( $this->get_columns() ) as $key ) {
				$html = str_replace( "id='" . $key . "'", "id='" . esc_attr( $prefix . $key ) . "'", $html );
			}
		}
		echo str_replace( 'cb-select-all-', esc_attr( $prefix ) . 'cb-select-all-', $html ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core's own header markup.
	}

	public function get_columns() {
		return $this->cols;
	}

	/** Sortable columns: orderby is the table's name, a hyphen and the column, so two tables on one screen sort apart. */
	protected function get_sortable_columns() {
		$out = array();
		foreach ( (array) $this->opts['sortable'] as $col => $desc_first ) {
			if ( isset( $this->cols[ $col ] ) ) {
				$out[ $col ] = array( $this->_args['plural'] . '-' . $col, (bool) $desc_first );
			}
		}
		return $out;
	}

	protected function get_primary_column_name() {
		return $this->opts['primary'];
	}

	protected function get_table_classes() {
		$c = parent::get_table_classes();
		return $this->opts['fixed'] ? $c : array_values( array_diff( $c, array( 'fixed' ) ) ); // content-wide columns unless asked
	}

	/** Bulk menu: only Export selected (CSV), which reads the rows and changes nothing. */
	protected function get_bulk_actions() {
		return $this->bulk_with_export( array() );
	}

	/** No column is hidden: these tables have no Screen Options of their own. */
	protected function export_hidden(): array {
		return array();
	}

	/** The bulk menu, its ids made unique to this table (core prints bulk-action-selector-top and doaction on every one). */
	protected function bulk_actions( $which = '' ) {
		ob_start();
		parent::bulk_actions( $which );
		$html   = (string) ob_get_clean();
		$prefix = esc_attr( $this->_args['plural'] ) . '-';
		echo str_replace( array( 'bulk-action-selector-', 'id="doaction' ), array( $prefix . 'bulk-action-selector-', 'id="' . $prefix . 'doaction' ), $html ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core's own markup.
	}

	/** The top bar: the bulk menu and its nonce, the search, then the pages; the bottom bar: the bulk menu and the pages. */
	protected function display_tablenav( $which ) {
		echo '<div class="tablenav ' . esc_attr( $which ) . '">';
		if ( 'top' === $which ) {
			echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( 'bulk-' . $this->_args['plural'] ) ) . '">'; // No id: wp_nonce_field() would print the same id on every table of the screen.
		}
		if ( 'top' === $which && $this->opts['search'] ) {
			$id = esc_attr( $this->_args['plural'] ) . '-search-input';
			// The same markup as insightweb_table_toolbar(), so the search looks and opens like the other tables' (an icon that opens when tapped).
			echo '<div class="insightweb-toolbar"><p class="search-box"><label class="screen-reader-text" for="' . $id . '">' . esc_html( $this->search_label() ) . '</label><input type="search" id="' . $id . '" name="' . esc_attr( $this->search_param() ) . '" value="' . esc_attr( $this->search_term() ) . '" placeholder=" " aria-label="' . esc_attr( $this->search_label() ) . '"><input type="submit" class="button" value="' . esc_attr__( 'Search', 'insightweb' ) . '"></p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		}
		echo '<div class="alignleft actions bulkactions">';
		$this->bulk_actions( $which );
		echo '</div>';
		if ( $this->opts['per_page'] ) {
			$this->pagination( $which );
		}
		echo '<br class="clear"></div>';
	}

	/** The search field's name: the table's name and _s, so two tables on one screen search apart. */
	private function search_param(): string {
		return $this->_args['plural'] . '_s';
	}

	/** The search label: the screen reader caption when there is one, else the table's name. */
	private function search_label(): string {
		/* translators: %s: the table's name. */
		return sprintf( __( 'Search %s', 'insightweb' ), '' !== (string) $this->opts['caption'] ? (string) $this->opts['caption'] : str_replace( '-', ' ', $this->_args['plural'] ) );
	}

	/** What was searched for. */
	private function search_term(): string {
		return isset( $_GET[ $this->search_param() ] ) ? trim( sanitize_text_field( wp_unslash( $_GET[ $this->search_param() ] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only search.
	}

	/** The rows whose text holds the search, without case. */
	private function searched( array $rows ): array {
		$term = $this->search_term();
		if ( '' === $term ) {
			return $rows;
		}
		return array_values(
			array_filter(
				$rows,
				function ( $r ) use ( $term ) {
					foreach ( $r as $key => $cell ) {
						if ( 0 !== strpos( (string) $key, '_' ) && is_string( $cell ) && false !== stripos( insightweb_si_export_text( $cell ), $term ) ) {
							return true;
						}
					}
					return false;
				}
			)
		);
	}

	public function prepare_items() {
		$rows = $this->with_ids( $this->rows );
		$per  = (int) $this->opts['per_page'];
		if ( null === $this->opts['total'] ) {
			$rows = $this->sorted( $this->opts['search'] ? $this->searched( $rows ) : $rows ); // a page the screen fetched itself keeps the screen's order
		}
		if ( $per ) {
			$total = null === $this->opts['total'] ? count( $rows ) : (int) $this->opts['total'];
			$this->set_pagination_args( array( 'total_items' => $total, 'per_page' => $per ) );
			if ( null === $this->opts['total'] ) {
				$rows = array_slice( $rows, ( $this->get_pagenum() - 1 ) * $per, $per );
			}
		}
		$this->items           = $rows;
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), $this->opts['primary'] );
	}

	/**
	 * The rows in the order asked for by orderby and order (read-only sort), else as given. Numbers compare as
	 * numbers, the rest naturally and without case; each row's _sort value for the column, else its cell's text.
	 *
	 * @param array $rows Rows.
	 */
	private function sorted( array $rows ): array {
		$by     = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only sort.
		$prefix = $this->_args['plural'] . '-';
		$col    = 0 === strpos( $by, $prefix ) ? substr( $by, strlen( $prefix ) ) : '';
		if ( '' === $col || ! isset( $this->get_sortable_columns()[ $col ] ) ) {
			return $rows;
		}
		$desc = isset( $_GET['order'] ) && 'desc' === strtolower( sanitize_key( wp_unslash( $_GET['order'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only sort.
		$val  = function ( $r ) use ( $col ) {
			if ( array_key_exists( $col, (array) ( $r['_sort'] ?? array() ) ) ) {
				return $r['_sort'][ $col ];
			}
			$text = insightweb_si_export_text( (string) ( $r[ $col ] ?? '' ) );
			return preg_match( '/^-?[\d,]*\.?\d+\s*%?$/', $text ) ? (float) str_replace( ',', '', $text ) : $text; // 1,234 and 12% sort as numbers.
		};
		usort(
			$rows,
			function ( $a, $b ) use ( $val, $desc ) {
				$x = $val( $a );
				$y = $val( $b );
				$c = is_numeric( $x ) && is_numeric( $y ) ? (float) $x <=> (float) $y : strnatcasecmp( (string) $x, (string) $y );
				return $desc ? -$c : $c;
			}
		);
		return $rows;
	}

	/**
	 * A row, then the row in its _after (ready HTML) under it, e.g. Kits' Design system visual row.
	 *
	 * @param array $item Row.
	 */
	public function single_row( $item ) {
		parent::single_row( $item );
		if ( ! empty( $item['_after'] ) ) {
			echo $item['_after']; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts
		}
	}

	/**
	 * Every row gets a stable id: its own _id, else a short hash of its text (a repeat of the same text gets a number).
	 *
	 * @param array $rows Rows.
	 */
	private function with_ids( array $rows ): array {
		$seen = array();
		foreach ( $rows as $i => $row ) {
			if ( isset( $row['_id'] ) ) {
				continue;
			}
			$text = '';
			foreach ( $this->cols as $col => $label ) {
				if ( 'cb' !== $col ) {
					$text .= '|' . insightweb_si_export_text( (string) ( $row[ $col ] ?? '' ) );
				}
			}
			$key               = substr( md5( $text ), 0, 12 );
			$seen[ $key ]      = ( $seen[ $key ] ?? 0 ) + 1;
			$rows[ $i ]['_id'] = $seen[ $key ] > 1 ? $key . '-' . $seen[ $key ] : $key;
		}
		return $rows;
	}

	/**
	 * The row's checkbox, named for the row's first cell.
	 *
	 * @param array $item Row.
	 */
	protected function column_cb( $item ) {
		$id    = (string) ( $item['_id'] ?? '' );
		$first = (string) array_key_first( array_diff_key( $this->cols, array( 'cb' => 1 ) ) );
		$dom   = esc_attr( $this->_args['plural'] . '-' . $id );
		return '<label class="screen-reader-text" for="cb-select-' . $dom . '">' . esc_html( sprintf( /* translators: %s: the row's name. */ __( 'Select %s', 'insightweb' ), insightweb_si_export_text( (string) ( $item[ $first ] ?? '' ) ) ) ) . '</label><input type="checkbox" id="cb-select-' . $dom . '" name="' . esc_attr( $this->_args['plural'] ) . '_row[]" value="' . esc_attr( $id ) . '">';
	}

	protected function column_default( $item, $col ) {
		return (string) ( $item[ $col ] ?? '' ); // cells arrive escaped
	}

	public function no_items() {
		if ( null === $this->opts['empty'] ) {
			parent::no_items();
			return;
		}
		echo insightweb_state( 'empty', __( 'Nothing here yet', 'insightweb' ), (string) $this->opts['empty'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
}
