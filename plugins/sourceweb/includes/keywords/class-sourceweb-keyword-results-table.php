<?php
/**
 * The keyword results report: a core list table, sortable and read-only (owner, 24 Oct 2026; rebuilt as a report on the
 * live keyword list, 17 Nov 2026).
 *
 * One row per keyword RECORD from SourceWeb's own keyword table (sourceweb_sourcing_kw_report): its real roles, whether its
 * Google News search is on, and the items each brought in over 30 days (News and Library apart: fetched, published).
 * Deduped by record, with no invented roles. Search Console figures are not part of it: SourceWeb has no search data of
 * its own. Loaded only when the report is shown.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The keyword results report: per keyword, its roles, search on/off, and items fetched and published. */
class SourceWeb_Sourcing_Keyword_Results_Table extends WP_List_Table {

	/** @var array From sourceweb_sourcing_kw_report(): {records: bool, rows: array[]}. */
	private $report;

	/** @var bool The rows carry real roles (phase 2 migrated); the roles column is shown. */
	private $has_roles = false;

	/**
	 * @param array $report sourceweb_sourcing_kw_report() result.
	 */
	public function __construct( array $report ) {
		parent::__construct( array( 'singular' => 'keyword', 'plural' => 'keywords', 'ajax' => false ) );
		$this->report    = $report;
		$this->has_roles = ! empty( $report['records'] );
	}

	/** Columns. */
	public function get_columns() {
		$cols = array( 'term' => 'Keyword' );
		if ( $this->has_roles ) {
			$cols['roles']  = 'Roles';
			$cols['search'] = 'Search';
		}
		return $cols + array(
			'news_f'  => 'Fetched: News',
			'legal_f' => 'Fetched: Library',
			'news_p'  => 'Published: News',
			'legal_p' => 'Published: Library',
		);
	}

	/** Numeric columns sort (not the roles/search labels); numbers start high. */
	protected function get_sortable_columns() {
		$out = array();
		foreach ( array_keys( $this->get_columns() ) as $c ) {
			if ( in_array( $c, array( 'roles', 'search' ), true ) ) {
				continue;
			}
			$out[ $c ] = array( $c, 'term' !== $c );
		}
		return $out;
	}

	/** The keyword column carries the notes. */
	protected function get_primary_column_name() {
		return 'term';
	}

	/** Rows with their figures, sorted. */
	public function prepare_items() {
		$items = array();
		foreach ( (array) ( $this->report['rows'] ?? array() ) as $r ) {
			$items[] = array(
				'term'      => (string) $r['label'],
				'roles'     => (int) ( $r['roles'] ?? 0 ),
				'is_search' => ! empty( $r['is_search'] ),
				'search_on' => ! empty( $r['search_on'] ),
				'dismissed' => ! empty( $r['dismissed'] ),
				'estimated' => ! empty( $r['estimated'] ),
				'news_f'    => (int) $r['news_f'],
				'legal_f'   => (int) $r['legal_f'],
				'news_p'    => (int) $r['news_p'],
				'legal_p'   => (int) $r['legal_p'],
			);
		}
		$by  = sanitize_key( wp_unslash( $_GET['orderby'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification -- sorting a read-only list
		$by  = isset( $this->get_sortable_columns()[ $by ] ) ? $by : 'news_f';
		$asc = 'asc' === sanitize_key( wp_unslash( $_GET['order'] ?? ( 'term' === $by ? 'asc' : 'desc' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification -- sorting a read-only list
		usort(
			$items,
			function ( $a, $b ) use ( $by, $asc ) {
				$c = 'term' === $by ? strcasecmp( $a['term'], $b['term'] ) : ( (int) $a[ $by ] <=> (int) $b[ $by ] );
				$c = $c ? $c : strcasecmp( $a['term'], $b['term'] );
				return $asc ? $c : -$c;
			}
		);
		$this->items           = $items;
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'term' );
	}

	/**
	 * The keyword and its notes.
	 *
	 * @param array $item Row.
	 */
	protected function column_term( $item ) {
		$notes = array();
		if ( $item['dismissed'] ) {
			$notes[] = 'Suggestion dismissed';
		}
		if ( $item['estimated'] ) {
			$notes[] = 'Estimated';
		}
		return '<strong>' . esc_html( $item['term'] ) . '</strong>' . ( $notes ? ' — <span class="post-state">' . esc_html( implode( ', ', $notes ) ) . '</span>' : '' );
	}

	/**
	 * The keyword's roles, as the Keywords screen names them.
	 *
	 * @param array $item Row.
	 */
	protected function column_roles( $item ) {
		if ( ! function_exists( 'sourceweb_sourcing_kw_roles' ) ) {
			return '—';
		}
		$names = array();
		foreach ( sourceweb_sourcing_kw_roles() as $bit => $label ) {
			if ( (int) $item['roles'] & $bit ) {
				$names[] = $label;
			}
		}
		return $names ? esc_html( implode( ', ', $names ) ) : '—';
	}

	/**
	 * Whether the keyword's Google News search runs (only Include and Search keywords are searches).
	 *
	 * @param array $item Row.
	 */
	protected function column_search( $item ) {
		if ( ! $item['is_search'] ) {
			return '—';
		}
		return $item['search_on']
			? '<span class="post-state" style="color:#007017">On</span>'
			: '<span class="post-state" style="color:#b32d2e">Off</span>';
	}

	/**
	 * Numbers.
	 *
	 * @param array  $item Row.
	 * @param string $col  Column.
	 */
	protected function column_default( $item, $col ) {
		return esc_html( number_format_i18n( (int) ( $item[ $col ] ?? 0 ) ) );
	}

	/** Empty list. */
	public function no_items() {
		echo 'No keywords yet.';
	}

	/**
	 * Read-only: no bulk actions or pagination.
	 *
	 * @param string $which Top or bottom.
	 */
	protected function display_tablenav( $which ) {}
}
