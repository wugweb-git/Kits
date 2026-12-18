<?php
/**
 * Rising tab: the rising terms as a core list table (views by status, a source filter, search, sorting, bulk and row
 * actions, screen options, pagination). Noted, Dismiss and Back to new are the only changes it makes, and only to
 * Search Insights' own rising table.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-insightweb-no-fold.php';
require_once __DIR__ . '/bulk-export.php';

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * The Rising tab list table.
 */
/**
 * The WHERE part and its argument for "this source": MySQL's FIND_IN_SET(%s, sources). The newer SQLite driver
 * (WP_MySQL_On_SQLite) has no FIND_IN_SET, so there the same match is CONCAT(',', sources, ',') LIKE '%,source,%'.
 *
 * @param string $source A key of insightweb_si_rising_sources().
 * @return array{0: string, 1: string} The condition with one %s, and the value for it.
 */
function insightweb_rising_source_filter( string $source ): array {
	global $wpdb;
	if ( insightweb_si_db_is_mysql_on_sqlite() ) {
		return array( "CONCAT(',', sources, ',') LIKE %s", '%,' . $wpdb->esc_like( $source ) . ',%' );
	}
	return array( 'FIND_IN_SET(%s, sources)', $source );
}

class InsightWeb_SI_Rising_Table extends WP_List_Table {

	use InsightWeb_SI_No_Fold;
	use InsightWeb_SI_Bulk_Export;

	/** Set up the list: one row per rising term. */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'term',
				'plural'   => 'rising',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Request value, sanitised as a key.
	 *
	 * @param string $name Request field.
	 */
	private function arg( string $name ): string {
		return isset( $_REQUEST[ $name ] ) ? sanitize_key( wp_unslash( $_REQUEST[ $name ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- read-only filters.
	}

	/** Columns. */
	public function get_columns() {
		return array(
			'cb'         => '<input type="checkbox">',
			'term'       => __( 'Term', 'insightweb' ),
			'keyword'    => __( 'Linked keyword', 'insightweb' ),
			'sources'    => __( 'Sources', 'insightweb' ),
			'growth'     => __( 'Growth', 'insightweb' ),
			'first_seen' => __( 'First seen', 'insightweb' ),
			'last_seen'  => __( 'Last seen', 'insightweb' ),
			'page'       => __( 'Matching page', 'insightweb' ),
			'action'     => __( 'Suggested action', 'insightweb' ),
			'status'     => __( 'Status', 'insightweb' ),
		);
	}

	/** Sortable columns and their first direction. */
	protected function get_sortable_columns() {
		return array(
			'term'       => array( 'term', false ),
			'growth'     => array( 'growth', true ),
			'first_seen' => array( 'first_seen', true ),
			'last_seen'  => array( 'last_seen', true ),
		);
	}

	/** The column that holds the row actions. */
	protected function get_primary_column_name() {
		return 'term';
	}

	/** The owner's decisions: the only change this list makes, to its own table. */
	protected function get_bulk_actions() {
		return $this->bulk_with_export( array(
			'noted'     => __( 'Mark as noted', 'insightweb' ),
			'dismissed' => __( 'Dismiss', 'insightweb' ),
			'new'       => __( 'Back to new', 'insightweb' ),
		) );
	}

	/** Labels of the statuses (the views). */
	private function statuses(): array {
		return array(
			'new'       => __( 'New', 'insightweb' ),
			'noted'     => __( 'Noted', 'insightweb' ),
			'dismissed' => __( 'Dismissed', 'insightweb' ),
		);
	}

	/** The current view: a status, or all; New when none is chosen. */
	private function view(): string {
		$v = $this->arg( 'view' );
		return isset( $this->statuses()[ $v ] ) || 'all' === $v ? $v : 'new';
	}

	/** Views by status, with counts. */
	protected function get_views() {
		global $wpdb;
		$t      = insightweb_si_table( 'rising' );
		$counts = insightweb_si_ready() ? array_column( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT ' . insightweb_rising_status_sql() . ' AS st, COUNT(*) n FROM %i GROUP BY st', $t ), ARRAY_A ), 'n', 'st' ) : array(); // phpcs:ignore WordPress.DB.DirectData, WordPress.DB.PreparedSQL.NotPrepared -- the status expression is ours, no input.baseQuery
		$out    = array();
		$cur    = $this->view();
		foreach ( array_merge( $this->statuses(), array( 'all' => __( 'All', 'insightweb' ) ) ) as $key => $label ) {
			$n           = 'all' === $key ? array_sum( array_map( 'intval', $counts ) ) : (int) ( $counts[ $key ] ?? 0 );
			$out[ $key ] = '<a href="' . esc_url( add_query_arg( 'view', $key, insightweb_si_url( 'rising' ) ) ) . '"' . ( $key === $cur ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $label ) . ' <span class="count">(' . esc_html( number_format_i18n( $n ) ) . ')</span></a>';
		}
		return $out;
	}

	/**
	 * The source filter above the list.
	 *
	 * @param string $which top or bottom.
	 */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}
		$cur = $this->arg( 'source' );
		insightweb_filters_open( array( 'source' ) );
		echo '<label class="screen-reader-text" for="insightweb-rising-source">' . esc_html__( 'Filter by source', 'insightweb' ) . '</label>';
		echo '<select name="source" id="insightweb-rising-source"><option value="">' . esc_html__( 'All sources', 'insightweb' ) . '</option>';
		foreach ( insightweb_si_rising_sources() as $key => $s ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $cur, $key, false ) . '>' . esc_html( $s['label'] ) . '</option>';
		}
		echo '</select>';
		insightweb_filters_close();
	}

	/** Load one page of rows. */
	public function prepare_items() {
		global $wpdb;
		$this->_column_headers = array( $this->get_columns(), insightweb_hidden_columns( $this->get_columns() ), $this->get_sortable_columns(), $this->get_primary_column_name() );
		if ( ! insightweb_si_ready() ) {
			$this->items = array();
			return;
		}
		$t     = insightweb_si_table( 'rising' );
		$where = array( '1=1' );
		$args  = array();
		$view  = $this->view();
		if ( 'all' !== $view ) {
			$where[] = insightweb_rising_status_sql() . ' = %s'; // a term whose keyword is decided reads dismissed
			$args[]  = $view;
		}
		$source = $this->arg( 'source' );
		if ( isset( insightweb_si_rising_sources()[ $source ] ) ) {
			list( $src_sql, $src_arg ) = insightweb_rising_source_filter( $source );
			$where[]                   = $src_sql;
			$args[]                    = $src_arg;
		}
		$s = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- read-only search.
		if ( '' !== $s ) {
			$where[] = '(term LIKE %s OR note LIKE %s)';
			$like    = '%' . $wpdb->esc_like( $s ) . '%';
			array_push( $args, $like, $like );
		}
		$orders  = array(
			'term'       => 'term',
			'growth'     => 'growth IS NULL, growth',
			'first_seen' => 'first_seen',
			'last_seen'  => 'last_seen',
		);
		$orderby = $orders[ $this->arg( 'orderby' ) ] ?? '';
		$desc    = 'asc' !== $this->arg( 'order' );
		$dir     = $desc ? 'DESC' : 'ASC';
		$by      = array(); // The sort column, passed to prepare() as an identifier.
		if ( '' === $orderby ) {
			$order = 'last_seen DESC, growth IS NULL, growth DESC, id DESC'; // Newest first, then the highest growth.
		} elseif ( 'growth' === $this->arg( 'orderby' ) ) {
			$order = "growth IS NULL, growth {$dir}, id DESC"; // Terms without a ratio always last.
		} else {
			$order = "%i {$dir}, id DESC";
			$by[]  = $orderby;
		}
		$sql      = implode( ' AND ', $where );
		$per_page = $this->get_items_per_page( 'insightweb_rising_per_page', 50 );
		$paged    = $this->get_pagenum();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter -- conditions and order built above from fixed parts; the table and sort column are %i, values are placeholders.
		$total       = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$sql}", array_merge( array( $t ), $args ) ) );
		$this->items = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE {$sql} ORDER BY {$order} LIMIT %d OFFSET %d", array_merge( array( $t ), $args, $by, array( $per_page, ( $paged - 1 ) * $per_page ) ) ) );
		// phpcs:enable
		$this->add_keyword_labels();
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
				'total_pages' => (int) ceil( $total / $per_page ),
			)
		);
	}

	/** The label of each row's linked keyword, read in one query for the page (none when the keyword is gone). */
	private function add_keyword_labels(): void {
		global $wpdb;
		$ids    = array_values( array_unique( array_filter( array_map( fn( $r ) => (int) $r->kw_id, $this->items ) ) ) );
		$labels = array();
		if ( $ids ) {
			$in = implode( ',', array_map( 'intval', $ids ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integers.
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, label FROM %i WHERE id IN ({$in})", insightweb_si_table( 'keywords' ) ) ) as $k ) {
				$labels[ (int) $k->id ] = (string) $k->label;
			}
		}
		foreach ( $this->items as $r ) {
			$r->kw_label = $labels[ (int) $r->kw_id ] ?? '';
			$r->kw_found = isset( $labels[ (int) $r->kw_id ] ) ? 1 : 0; // a keyword with an empty label still exists (nit 7)
		}
	}

	/** Message when the list is empty. */
	public function no_items() {
		echo insightweb_state( 'empty', __( 'No trending terms here yet', 'insightweb' ), __( 'They arrive daily (and weekly for autocomplete and Trends related searches).', 'insightweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}

	/**
	 * Checkbox.
	 *
	 * @param object $item Row.
	 */
	protected function column_cb( $item ) {
		return '<label class="screen-reader-text" for="cb-select-rising-' . esc_attr( (string) $item->id ) . '">' . esc_html( sprintf( /* translators: %s: the row's name. */ __( 'Select %s', 'insightweb' ), (string) $item->term ) ) . '</label><input type="checkbox" id="cb-select-rising-' . esc_attr( (string) $item->id ) . '" name="rising_id[]" value="' . esc_attr( (string) $item->id ) . '">';
	}

	/**
	 * Nonce'd link for a row action.
	 *
	 * @param string $action noted, dismissed or new.
	 * @param int    $id     Row.
	 */
	private function action_url( string $action, int $id ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'insightweb_rising' => $action,
					'rising_id[]'  => $id,
				),
				insightweb_si_url( 'rising' )
			),
			'bulk-rising'
		);
	}

	/**
	 * Term, why it is rising, and the row actions.
	 *
	 * @param object $item Row.
	 */
	protected function column_term( $item ) {
		$labels = array(
			'noted'     => __( 'Noted', 'insightweb' ),
			'dismissed' => __( 'Dismiss', 'insightweb' ),
			'new'       => __( 'Back to new', 'insightweb' ),
		);
		$acts   = array();
		foreach ( $labels as $status => $label ) {
			if ( $status !== $item->status ) {
				$acts[ $status ] = insightweb_btn( $label, array( 'noted' => 'check', 'dismissed' => 'x', 'new' => 'refresh' )[ $status ] ?? 'check', array( 'href' => $this->action_url( $status, (int) $item->id ), 'size' => 'sm' ) );
			}
		}
		$out = '<strong>' . esc_html( (string) $item->term ) . '</strong>';
		if ( '' !== (string) $item->note ) {
			// The provider in brackets (SerpApi) is a chip, not a word: the note's own text stays as it is.
			$note = str_replace( '(SerpApi)', insightweb_source_mark( 'serpapi', 'SerpApi' ), esc_html( (string) $item->note ) );
			$out .= '<br><span class="description">' . $note . '</span>';
		}
		// The text takes the room; the "…" menu sits at the end of the term's first line, never on a line of its own.
		return '<span class="insightweb-term__head"><span class="insightweb-term__text">' . $out . '</span>' . insightweb_row_menu( $acts ) . '</span>';
	}

	/**
	 * Every source that saw the term.
	 *
	 * @param object $item Row.
	 */
	protected function column_sources( $item ) {
		$all = insightweb_si_rising_sources();
		$out = array();
		foreach ( array_filter( explode( ',', (string) $item->sources ) ) as $s ) {
			$out[] = insightweb_source_mark( (string) $s, (string) ( $all[ $s ]['label'] ?? $s ) );
		}
		return implode( ' ', $out );
	}

	/**
	 * Times the usual level.
	 *
	 * @param object $item Row.
	 */
	protected function column_growth( $item ) {
		if ( null === $item->growth ) {
			return insightweb_missing( 'not_yet' );
		}
		if ( (float) $item->growth <= 0 ) {
			return insightweb_missing( 'no_rise' ); // owner's ruling: growth of zero or less is the one dash kept, said for screen readers
		}
		/* translators: %s: times the usual level, such as 2.6. */
		return esc_html( sprintf( __( '×%s', 'insightweb' ), number_format_i18n( (float) $item->growth, 1 ) ) );
	}

	/**
	 * A date column.
	 *
	 * @param object $item        Row.
	 * @param string $column_name first_seen or last_seen.
	 */
	protected function column_default( $item, $column_name ) {
		$v = (string) ( $item->$column_name ?? '' );
		return '' === $v ? insightweb_missing( 'not_yet' ) : esc_html( mysql2date( 'j M Y', $v ) );
	}

	/**
	 * The keyword the term is linked to, or a plain "none" (a term with no keyword shows no keyword figures).
	 *
	 * @param object $item Row.
	 */
	protected function column_keyword( $item ) {
		$v = insightweb_si_rising_keyword_view( (array) $item, (string) ( $item->kw_label ?? '' ) );
		return $v['linked'] ? esc_html( $v['keyword'] ) : '<span class="description">' . esc_html__( 'None', 'insightweb' ) . '</span>';
	}

	/**
	 * The page: a linked keyword's page (named after the keyword), or the title match of an unlinked term.
	 *
	 * @param object $item Row.
	 */
	protected function column_page( $item ) {
		$v   = insightweb_si_rising_keyword_view( (array) $item, (string) ( $item->kw_label ?? '' ) );
		$p   = (string) $v['page'];
		$out = '<span class="description">' . esc_html__( 'None', 'insightweb' ) . '</span>';
		if ( '' !== $p ) {
			// A break opportunity after each slash, so a long address wraps at its own separators (the cell is narrow).
			$shown = str_replace( '/', '/<wbr>', esc_html( $p ) );
			$out   = ( 0 === strpos( $p, '/' ) && false === strpos( $p, '{' ) )
				? '<a href="' . esc_url( home_url( $p ) ) . '" target="_blank" rel="noopener">' . $shown . '</a>'
				: $shown;
		}
		return insightweb_why( $out, (string) $v['page_note'] );
	}

	/**
	 * Suggested action: the linked keyword's, named after it, or the rule for a term with no keyword.
	 *
	 * @param object $item Row.
	 */
	protected function column_action( $item ) {
		$v     = insightweb_si_rising_keyword_view( (array) $item, (string) ( $item->kw_label ?? '' ) );
		$label = insightweb_si_actions()[ (string) $item->action ] ?? insightweb_missing( 'not_applicable' );
		return insightweb_why( esc_html( $label ), (string) $v['action_note'] );
	}

	/**
	 * The owner's status.
	 *
	 * @param object $item Row.
	 */
	protected function column_status( $item ) {
		$tone = array(
			'new'       => array( 'info', 'sparkles' ),
			'noted'     => array( 'success', 'check' ),
			'dismissed' => array( 'neutral', 'x' ),
		)[ (string) $item->status ] ?? array( 'neutral', '' );
		return insightweb_pill( $tone[0], $this->statuses()[ (string) $item->status ] ?? (string) $item->status, $tone[1], 'sm' );
	}
}
