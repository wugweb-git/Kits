<?php
/**
 * The Sourcing keywords list table (Keywords → Sourcing keywords): one row per keyword SourceWeb's report returns with a sourcing role (never InsightWeb's own role bits), with its roles, the
 * items SourceWeb fetched and published, the keyword's own Search Console impressions and its published pages' impressions and
 * clicks. Read only. Rows and sums come from includes/functions/sourcing-keywords.php.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-insightweb-no-fold.php';

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/** The Sourcing keywords list table. */
class InsightWeb_SI_Sourcing_Table extends WP_List_Table {

	use InsightWeb_SI_No_Fold;

	/** @var array SourceWeb's report state: insightweb_si_sk_report(). */
	private $state = array( 'state' => 'absent', 'records' => false, 'rows' => array() );

	/** @var bool Search Console ran within the last 28 days, so the page figures are real. */
	private $fresh = false;

	/** @var bool Search Console has run before, but not within 28 days. */
	private $stale = false;

	/** @var string[] Columns hidden in Screen Options. */
	private $hidden = array();

	/** @var array[] Every row, sorted, before the search and the page. */
	private $all = array();

	/** @var bool The list is searched. */
	private $searching = false;

	/** @var string The window, 28d or 3m. */
	private $period = '28d';

	/** One row per keyword. */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'sourcing-keyword',
				'plural'   => 'sourcing-keywords',
				'ajax'     => false,
			)
		);
		$this->period = insightweb_si_sk_period( isset( $_GET['period'] ) ? sanitize_key( wp_unslash( $_GET['period'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification -- read-only window choice.
	}

	/** The window in use. */
	public function period(): string {
		return $this->period;
	}

	/** SourceWeb's report state. */
	public function state(): array {
		return $this->state;
	}

	/** Search Console ran once but not within 28 days. */
	public function page_data_stale(): bool {
		return $this->stale;
	}

	/** The columns: the select checkbox, then the data columns. */
	public function get_columns() {
		return array( 'cb' => '<input type="checkbox">' ) + insightweb_si_sk_columns( insightweb_si_sk_has_records( $this->state ) );
	}

	/**
	 * Every column this table can show, for Screen Options → Columns (the page asks before the rows are read). The table's heads keep
	 * one word; here each column carries its group, so the two Impressions can be told apart.
	 */
	public function option_columns(): array {
		$cols = insightweb_si_sk_columns( true );
		foreach ( insightweb_si_sk_groups( true ) as $g ) {
			foreach ( $g[1] as $k ) {
				if ( in_array( $k, array( 'kw_impr', 'impr', 'clicks' ), true ) ) {
					$cols[ $k ] = $g[0] . ': ' . $cols[ $k ];
				}
			}
		}
		return array( 'cb' => '<input type="checkbox">' ) + $cols;
	}

	/** The columns that sort. */
	protected function get_sortable_columns() {
		$out = array();
		foreach ( insightweb_si_sk_sortable( insightweb_si_sk_has_records( $this->state ) ) as $c ) {
			$out[ $c ] = array( $c, 'term' !== $c );
		}
		return $out;
	}

	/** The one bulk action: the selected rows as a CSV file. */
	protected function get_bulk_actions() {
		return array( 'export_csv' => __( 'Export selected (CSV)', 'insightweb' ) );
	}

	/** The main column. */
	protected function get_primary_column_name() {
		return 'term';
	}

	/** Rows: searched, sorted and cut to the page. */
	public function prepare_items() {
		global $wpdb;
		$this->state = insightweb_si_sk_report( 30 );
		$runs        = function_exists( 'insightweb_si_runs' ) ? (int) ( insightweb_si_runs()['gsc']['ok'] ?? 0 ) : 0;
		$this->fresh = function_exists( 'insightweb_hs_fresh' ) && insightweb_hs_fresh();
		$this->stale = $runs > 0 && ! $this->fresh;
		// The rows are SourceWeb's report; InsightWeb's keyword table only gives the 28-day impressions to join to them (never a row of its own).
		$own = array();
		if ( 'ok' === $this->state['state'] && $this->state['rows'] ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the keyword table, read once per screen.
			$own = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT label, impr28 FROM %i ORDER BY label LIMIT 20000', insightweb_si_table( 'keywords' ) ), ARRAY_A );
		}
		$pages = null;
		if ( $this->fresh && function_exists( 'insightweb_si_page_metrics_for' ) ) {
			$ids = array();
			foreach ( (array) $this->state['rows'] as $r ) {
				$ids = array_merge( $ids, array_map( 'intval', (array) $r['pub_ids'] ) );
			}
			$ids   = array_values( array_unique( $ids ) );
			$paths = array();
			if ( $ids ) {
				_prime_post_caches( $ids, false, false );
				foreach ( $ids as $id ) {
					$url           = (string) get_permalink( $id );
					$paths[ $id ] = function_exists( 'insightweb_si_path' ) ? insightweb_si_path( $url ) : (string) wp_parse_url( $url, PHP_URL_PATH );
				}
			}
			$m     = $paths ? insightweb_si_page_metrics_for( array_values( array_unique( array_filter( $paths ) ) ), insightweb_si_sk_days( $this->period ) ) : array();
			$pages = array();
			foreach ( $paths as $id => $path ) {
				$pages[ $id ] = array(
					'impr'   => (int) ( $m[ $path ]['impr'] ?? 0 ),
					'clicks' => (int) ( $m[ $path ]['clicks'] ?? 0 ),
				);
			}
		}
		$rows = insightweb_si_sk_rows( $own, $this->state, $pages );
		$by   = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- read-only sort.
		$ok   = insightweb_si_sk_sortable( insightweb_si_sk_has_records( $this->state ) );
		$by   = in_array( $by, $ok, true ) ? $by : insightweb_si_sk_default_sort();
		$def  = 'term' === $by ? 'asc' : 'desc';
		$asc  = 'asc' === ( isset( $_GET['order'] ) ? sanitize_key( wp_unslash( $_GET['order'] ) ) : $def ); // phpcs:ignore WordPress.Security.NonceVerification -- read-only sort.
		$search = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- read-only search.
		$this->all = insightweb_si_sk_sort( $rows, $by, $asc );
		$rows      = insightweb_si_sk_filter( $this->all, $search );
		$per    = $this->get_items_per_page( 'insightweb_sourcing_keywords_per_page', 50 );
		$this->searching       = '' !== trim( $search );
		$this->items           = insightweb_si_sk_slice( $rows, $this->get_pagenum(), $per );
		$this->hidden          = insightweb_hidden_columns( $this->get_columns() ); // Screen Options → Columns.
		$this->_column_headers = array( $this->get_columns(), $this->hidden, $this->get_sortable_columns(), 'term' );
		$this->set_pagination_args(
			array(
				'total_items' => count( $rows ),
				'per_page'    => $per,
			)
		);
	}

	/**
	 * The rows the user selected, in the order shown, whatever the search or the page.
	 *
	 * @param string[] $terms The selected keywords.
	 */
	public function selected_rows( array $terms ): array {
		$out = array();
		foreach ( $this->all as $r ) {
			if ( in_array( insightweb_si_sk_row_id( $r ), $terms, true ) ) {
				$out[] = $r;
			}
		}
		return $out;
	}

	/** The shown columns (key => title), without the select column: what the CSV holds. */
	public function export_columns(): array {
		$cols = $this->get_columns();
		unset( $cols['cb'] );
		return array_diff_key( $cols, array_flip( $this->hidden ) );
	}

	/**
	 * A cell as plain text, for the CSV.
	 *
	 * @param array  $item Row.
	 * @param string $col  Column.
	 */
	public function plain_cell( $item, $col ): string {
		if ( 'term' === $col ) {
			return (string) $item['term'];
		}
		if ( 'roles' === $col ) {
			return wp_strip_all_tags( html_entity_decode( $this->column_roles( $item ) ) );
		}
		if ( 'search' === $col ) {
			return wp_strip_all_tags( $this->column_search( $item ) );
		}
		return insightweb_si_sk_cell( $item, $col );
	}

	/**
	 * The head has two levels: the group row (Keyword, Pages), then the column titles.
	 *
	 * @param bool $with_id False for the footer copy, which has the titles only.
	 */
	public function print_column_headers( $with_id = true ) {
		if ( $with_id ) {
			$has   = insightweb_si_sk_has_records( $this->state );
			$first = true;
			foreach ( insightweb_si_sk_groups( $has ) as $g ) {
				$span  = count( array_diff( $g[1], $this->hidden ) ) + ( $first ? 1 : 0 ); // The select column belongs to the first group.
				$first = false;
				if ( $span > 0 ) {
					echo '<th scope="colgroup" colspan="' . esc_attr( (string) $span ) . '" class="insightweb-grouphead">' . esc_html( $g[0] ) . '</th>';
				}
			}
			echo '</tr><tr>';
		}
		parent::print_column_headers( $with_id );
	}

	/**
	 * The select checkbox.
	 *
	 * @param array $item Row.
	 */
	protected function column_cb( $item ) {
		$id = insightweb_si_sk_row_id( $item );
		return '<label class="screen-reader-text" for="cb-select-sk-' . esc_attr( md5( $id ) ) . '">' . esc_html( sprintf( /* translators: %s: the keyword. */ __( 'Select %s', 'insightweb' ), $id ) ) . '</label><input type="checkbox" name="sk[]" id="cb-select-sk-' . esc_attr( md5( $id ) ) . '" value="' . esc_attr( $id ) . '">';
	}

	/**
	 * The keyword and its notes.
	 *
	 * @param array $item Row.
	 */
	protected function column_term( $item ) {
		$notes = insightweb_si_sk_notes( $item );
		return '<strong>' . esc_html( $item['term'] ) . '</strong>' . ( $notes ? ' <span class="post-state">' . esc_html( implode( ', ', $notes ) ) . '</span>' : '' );
	}

	/**
	 * The keyword's roles, as the Keywords screen names them.
	 *
	 * @param array $item Row.
	 */
	protected function column_roles( $item ) {
		$names = array();
		foreach ( insightweb_si_roles() as $bit => $label ) {
			if ( (int) $item['roles'] & (int) $bit ) {
				$names[] = $label;
			}
		}
		return $names ? esc_html( implode( ', ', $names ) ) : '—';
	}

	/**
	 * Whether the keyword's Google News search runs (SourceWeb's own On / Off).
	 *
	 * @param array $item Row.
	 */
	protected function column_search( $item ) {
		if ( empty( $item['is_search'] ) ) {
			return '—';
		}
		return ! empty( $item['search_on'] ) ? esc_html__( 'On', 'insightweb' ) : esc_html__( 'Off', 'insightweb' );
	}

	/**
	 * Fetched and Published: the total, with News and Library kept as the tooltip.
	 *
	 * @param array  $item Row.
	 * @param string $col  Column.
	 */
	protected function counts( $item, string $col ): string {
		$text  = esc_html( insightweb_si_sk_cell( $item, $col ) );
		$split = $item[ $col . '_split' ] ?? null;
		if ( ! is_array( $split ) ) {
			return $text;
		}
		/* translators: 1: News count, 2: Library count. */
		$tip = sprintf( __( 'News %1$s, Library %2$s', 'insightweb' ), number_format_i18n( (int) $split['news'] ), number_format_i18n( (int) $split['library'] ) );
		return '<span title="' . esc_attr( $tip ) . '">' . $text . '</span>';
	}

	/**
	 * Numbers; a dash when there is no figure; the SourceWeb counts say what is missing.
	 *
	 * @param array  $item Row.
	 * @param string $col  Column.
	 */
	protected function column_default( $item, $col ) {
		if ( 'fetched' === $col || 'published' === $col ) {
			return $this->counts( $item, $col );
		}
		return esc_html( insightweb_si_sk_cell( $item, $col ) );
	}

	/** Empty list. */
	public function no_items() {
		if ( $this->searching ) {
			echo insightweb_state( 'empty', __( 'No keywords match', 'insightweb' ), __( 'No sourcing keyword fits this search.', 'insightweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
			return;
		}
		echo insightweb_state( 'empty', __( 'No sourcing keywords yet', 'insightweb' ), __( 'SourceWeb has no keyword with a sourcing role (Include, Context, Exclude, Search, Category word) yet.', 'insightweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- built escaped.
	}
}
