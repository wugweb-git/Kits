<?php
/**
 * The keyword results report: a core list table, sortable and read-only (owner, 24 Oct 2026; rebuilt as a report on the
 * live keyword list, 17 Nov 2026).
 *
 * One row per keyword RECORD from SourceWeb's own keyword table (sourceweb_sourcing_kw_report): its real roles, whether its
 * Google News search is on, and the items each brought in over 30 days (News and Library apart: fetched, published).
 * Deduped by record, with no invented roles. With a search data provider (search-data.php) it also shows the keyword's
 * impressions (28 days) and its published pages' impressions and clicks (28 days and 3 months); without one those
 * columns do not exist. Loaded only when the report is shown.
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

	/** @var bool A search data provider answers: the search columns exist. */
	private $search = false;

	/** @var array<string, array> Keyword (normal form) => figures over 28 days. */
	private $kw = array();

	/** @var array<string, array> Page path => figures over 28 days. */
	private $pages = array();

	/** @var array<string, array> Page path => figures over 3 months. */
	private $pages3 = array();

	/** @var bool The rows carry real roles (phase 2 migrated); the roles column is shown. */
	private $has_roles = false;

	/**
	 * @param array $report sourceweb_sourcing_kw_report() result.
	 */
	public function __construct( array $report ) {
		parent::__construct( array( 'singular' => 'keyword', 'plural' => 'keywords', 'ajax' => false ) );
		$this->report    = $report;
		$this->has_roles = ! empty( $report['records'] );
		$this->search    = function_exists( 'sourceweb_search_active' ) && sourceweb_search_active();
	}

	/** Whether the search columns are shown. */
	public function has_search() {
		return $this->search;
	}

	/** Columns. */
	public function get_columns() {
		$cols = array( 'term' => 'Keyword' );
		if ( $this->has_roles ) {
			$cols['roles']  = 'Roles';
			$cols['search'] = 'Search';
		}
		$cols += array(
			'news_f'  => 'Fetched: News',
			'legal_f' => 'Fetched: Library',
			'news_p'  => 'Published: News',
			'legal_p' => 'Published: Library',
		);
		if ( $this->search ) {
			$cols += array(
				'kw_impr' => 'Keyword impressions (28 days)',
				'impr'    => 'Page impressions (28 days)',
				'clicks'  => 'Page clicks (28 days)',
				'impr3'   => 'Page impressions (3 months)',
				'clicks3' => 'Page clicks (3 months)',
			);
		}
		return $cols;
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
		$rows  = (array) ( $this->report['rows'] ?? array() );
		$paths = array();
		if ( $this->search ) {
			$ids = array();
			foreach ( $rows as $r ) {
				$ids = array_merge( $ids, (array) ( $r['pub_ids'] ?? array() ) ); // only published items have a page
			}
			$paths        = sourceweb_search_post_paths( $ids );
			$list         = array_values( array_filter( array_unique( $paths ) ) );
			$this->pages  = sourceweb_search_page_metrics( $list, '28d' );
			$this->pages3 = sourceweb_search_page_metrics( $list, '3m' );
			$this->kw     = sourceweb_search_keyword_metrics( array_map( fn( $r ) => sourceweb_kw_norm( (string) $r['label'] ), $rows ), '28d' );
		}
		$items = array();
		foreach ( $rows as $r ) {
			$extra = array();
			if ( $this->search ) {
				$sum = array( 'impr' => null, 'clicks' => null, 'impr3' => null, 'clicks3' => null ); // null: no figure for any of its pages
				foreach ( (array) ( $r['pub_ids'] ?? array() ) as $id ) {
					$key = $paths[ (int) $id ] ?? '';
					foreach ( array( array( $this->pages, 'impr', 'clicks' ), array( $this->pages3, 'impr3', 'clicks3' ) ) as $w ) {
						if ( isset( $w[0][ $key ] ) ) {
							$sum[ $w[1] ] = (int) $sum[ $w[1] ] + (int) $w[0][ $key ]['impressions'];
							$sum[ $w[2] ] = (int) $sum[ $w[2] ] + (int) $w[0][ $key ]['clicks'];
						}
					}
				}
				$k     = $this->kw[ sourceweb_kw_norm( (string) $r['label'] ) ] ?? null;
				$extra = array( 'kw_impr' => $k ? (int) $k['impressions'] : null ) + $sum;
			}
			$items[] = $extra + array(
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
				$c = 'term' === $by ? strcasecmp( $a['term'], $b['term'] ) : ( (int) ( $a[ $by ] ?? 0 ) <=> (int) ( $b[ $by ] ?? 0 ) );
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
		return $item['search_on'] ? sourceweb_pill( 'success', __( 'On', 'sourceweb' ), 'play', 'sm' ) : sourceweb_pill( 'neutral', __( 'Off', 'sourceweb' ), 'pause', 'sm' );
	}

	/**
	 * Numbers; a dash where the provider has no figure.
	 *
	 * @param array  $item Row.
	 * @param string $col  Column.
	 */
	protected function column_default( $item, $col ) {
		return null === ( $item[ $col ] ?? 0 ) ? '—' : esc_html( number_format_i18n( (int) ( $item[ $col ] ?? 0 ) ) );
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
