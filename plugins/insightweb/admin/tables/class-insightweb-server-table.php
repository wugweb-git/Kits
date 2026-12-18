<?php
/**
 * Server tab list table: one row per stored day (insightweb_si_srv_days() in server.php), newest first, paged. Read only.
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
 * The Server tab list table.
 */
class InsightWeb_SI_Server_Table extends WP_List_Table {

	use InsightWeb_SI_No_Fold;
	use InsightWeb_SI_Bulk_Export;

	/**
	 * Stored days, Ymd => day.
	 *
	 * @var array
	 */
	private $days;

	/**
	 * One row per day.
	 *
	 * @param array $days Ymd => day, newest first.
	 */
	public function __construct( array $days ) {
		$this->days = $days;
		parent::__construct(
			array(
				'singular' => 'server-day',
				'plural'   => 'server-days',
				'ajax'     => false,
			)
		);
	}

	/** Bulk actions: Export selected (CSV), the one action every InsightWeb list table has. */
	protected function get_bulk_actions() {
		return $this->bulk_with_export( array() );
	}

	/**
	 * Row checkbox, named for its row.
	 *
	 * @param array $item Row.
	 */
	protected function column_cb( $item ) {
		$id = (string) $item['ymd'] ?? '';
		return '<label class="screen-reader-text" for="cb-select-server-' . esc_attr( md5( $id ) ) . '">' . esc_html( sprintf( /* translators: %s: the row's name. */ __( 'Select %s', 'insightweb' ), (string) ( $item['ymd'] ?? '' ) ) ) . '</label><input type="checkbox" id="cb-select-server-' . esc_attr( md5( $id ) ) . '" name="sd[]" value="' . esc_attr( $id ) . '">';
	}

	/** Columns. */
	public function get_columns() {
		return array(
			'cb'   => '<input type="checkbox">',
			'day'  => __( 'Day', 'insightweb' ),
			'bots' => __( 'Crawler requests', 'insightweb' ),
			'c4'   => __( '4xx', 'insightweb' ),
			'u4'   => __( 'Top 4xx addresses', 'insightweb' ),
			'c5'   => __( '5xx', 'insightweb' ),
			'u5'   => __( 'Top 5xx addresses', 'insightweb' ),
			'php'  => __( 'PHP errors', 'insightweb' ),
		);
	}

	/** Sortable columns: the day, and the counts. */
	protected function get_sortable_columns() {
		return array(
			'day'  => array( 'day', true ),
			'bots' => array( 'bots', true ),
			'c4'   => array( 'c4', true ),
			'c5'   => array( 'c5', true ),
		);
	}

	/** The number a day is sorted by in a column. */
	private function sort_value( array $row, string $col ) {
		switch ( $col ) {
			case 'bots':
				return array_sum( (array) ( $row['bots'] ?? array() ) );
			case 'c4':
			case 'c5':
				return (int) ( $row['codes'][ 'c4' === $col ? '4xx' : '5xx' ] ?? 0 );
		}
		return (string) $row['ymd'];
	}

	/** Search, sort and page the days. */
	public function prepare_items() {
		$per = $this->get_items_per_page( 'insightweb_server_per_page', 30 );
		$all = array();
		foreach ( $this->days as $ymd => $d ) {
			$all[] = array( 'ymd' => (string) $ymd ) + (array) $d;
		}
		$search = isset( $_REQUEST['s'] ) ? trim( sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- read-only search.
		if ( '' !== $search ) {
			$all = array_values(
				array_filter(
					$all,
					function ( $r ) use ( $search ) {
						$t = strtotime( (string) $r['ymd'] );
						return false !== stripos( ( $t ? wp_date( 'j M Y', $t ) : '' ) . ' ' . $r['ymd'], $search );
					}
				)
			);
		}
		$orderby = isset( $_REQUEST['orderby'] ) ? sanitize_key( wp_unslash( $_REQUEST['orderby'] ) ) : 'day'; // phpcs:ignore WordPress.Security.NonceVerification -- read-only sort.
		$order   = isset( $_REQUEST['order'] ) && 'asc' === strtolower( sanitize_key( wp_unslash( $_REQUEST['order'] ) ) ) ? 1 : -1; // phpcs:ignore WordPress.Security.NonceVerification -- read-only sort.
		$col     = isset( $this->get_sortable_columns()[ $orderby ] ) ? $orderby : 'day';
		usort( $all, fn( $a, $b ) => $order * ( $this->sort_value( $a, $col ) <=> $this->sort_value( $b, $col ) ) );
		$page                  = $this->get_pagenum();
		$this->items           = array_slice( $all, ( $page - 1 ) * $per, $per );
		$this->_column_headers = array( $this->get_columns(), insightweb_hidden_columns( $this->get_columns() ), $this->get_sortable_columns(), 'day' );
		$this->set_pagination_args(
			array(
				'total_items' => count( $all ),
				'per_page'    => $per,
			)
		);
	}

	/** Shown when nothing is stored yet. */
	public function no_items() {
		echo insightweb_state( 'empty', __( 'Nothing counted yet', 'insightweb' ), __( 'Counting starts with the first crawler request or error after this update.', 'insightweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}

	/**
	 * Cells.
	 *
	 * @param array  $item   Row.
	 * @param string $column Column.
	 */
	public function column_default( $item, $column ) {
		switch ( $column ) {
			case 'day':
				$t = strtotime( (string) $item['ymd'] );
				return esc_html( $t ? wp_date( 'j M Y', $t ) : (string) $item['ymd'] );
			case 'bots':
				$bots = (array) ( $item['bots'] ?? array() );
				return $bots ? esc_html( number_format_i18n( array_sum( $bots ) ) . ': ' . insightweb_si_srv_list( $bots, 6 ) ) : '0';
			case 'c4':
			case 'c5':
				return esc_html( number_format_i18n( (int) ( $item['codes'][ 'c4' === $column ? '4xx' : '5xx' ] ?? 0 ) ) );
			case 'u4':
			case 'u5':
				return esc_html( insightweb_si_srv_list( (array) ( $item['urls'][ 'u4' === $column ? '4xx' : '5xx' ] ?? array() ), 5 ) );
			case 'php':
				$php = (array) ( $item['php'] ?? array() );
				if ( ! $php ) {
					return esc_html__( 'Read the next morning', 'insightweb' );
				}
				if ( 'ok' !== ( $php['status'] ?? '' ) ) {
					return esc_html__( 'Log not found', 'insightweb' );
				}
				$kinds = (array) ( $php['kinds'] ?? array() );
				$out   = esc_html( $kinds ? number_format_i18n( array_sum( $kinds ) ) . ': ' . insightweb_si_srv_list( $kinds, 6 ) : '0' );
				foreach ( array_slice( (array) ( $php['top'] ?? array() ), 0, 3, true ) as $msg => $n ) {
					$out .= '<br><span class="description">' . esc_html( number_format_i18n( (int) $n ) . ' × ' ) . insightweb_si_srv_msg_html( (string) $msg ) . '</span>'; // escaped inside.
				}
				foreach ( array_slice( (array) ( $php['callers'] ?? array() ), 0, 2, true ) as $by => $n ) {
					$out .= '<br><span class="description">' . esc_html( sprintf( /* translators: 1: number of database errors, 2: the calls that ran the query */ __( 'Database error ×%1$s from %2$s', 'insightweb' ), number_format_i18n( (int) $n ), (string) $by ) ) . '</span>';
				}
				return $out;
		}
		return '';
	}
}
