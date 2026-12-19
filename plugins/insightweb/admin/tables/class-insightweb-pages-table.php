<?php
/**
 * Pages tab list table: views, search, sorting, pagination and a "Clarity note" row action. Read only, except the
 * note form it opens.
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
 * The Pages tab list table.
 */
class InsightWeb_SI_Pages_Table extends WP_List_Table {

	use InsightWeb_SI_No_Fold;
	use InsightWeb_SI_Bulk_Export;

	/**
	 * All rows (path => figures), read once.
	 *
	 * @var array|null
	 */
	private $all = null;

	/** One row per page. */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'page',
				'plural'   => 'pages',
				'ajax'     => false,
			)
		);
	}

	/** Every row, cached for the screen. */
	private function all(): array {
		if ( null === $this->all ) {
			$this->all = insightweb_si_pages_data();
		}
		return $this->all;
	}

	/**
	 * Request value, sanitised as a key.
	 *
	 * @param string $name Request field.
	 */
	private function arg( string $name ): string {
		$value = isset( $_REQUEST[ $name ] ) ? sanitize_key( wp_unslash( $_REQUEST[ $name ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- read-only filters.
		return 'view' === $name && function_exists( 'insightweb_si_pages_view_alias' ) ? insightweb_si_pages_view_alias( $value ) : $value; // Owner observation 6.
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
		$id = (string) $item['path'] ?? '';
		return '<label class="screen-reader-text" for="cb-select-pages-' . esc_attr( md5( $id ) ) . '">' . esc_html( sprintf( /* translators: %s: the row's name. */ __( 'Select %s', 'insightweb' ), (string) ( $item['path'] ?? '' ) ) ) . '</label><input type="checkbox" id="cb-select-pages-' . esc_attr( md5( $id ) ) . '" name="pg[]" value="' . esc_attr( $id ) . '">';
	}

	/**
	 * The plain labels of the columns, in table order: the one place they are kept. The header adds each brand's icon to the
	 * labels in BRANDED; the export reads these directly.
	 */
	protected function column_labels(): array {
		$labels = array(
			'path'     => __( 'Page', 'insightweb' ),
			'impr'     => __( 'Impressions (28 days)', 'insightweb' ),
			'clicks'   => __( 'Clicks', 'insightweb' ),
			'pos'      => __( 'Position', 'insightweb' ),
			'keywords' => __( 'Keywords owned', 'insightweb' ),
			'organic'  => __( 'Organic sessions (GA4)', 'insightweb' ),
			'ai'       => __( 'AI referrals', 'insightweb' ),
			'ref'      => __( 'Referrals (GA4)', 'insightweb' ),
			'clarity'  => __( 'Clarity (28 days)', 'insightweb' ),
			'psi'      => __( 'PageSpeed (mobile / desktop)', 'insightweb' ),
			'bing'     => __( 'Bing (90 days)', 'insightweb' ),
			'index'    => __( 'Google index', 'insightweb' ),
			'rm_score' => __( 'SEO score (Rank Math)', 'insightweb' ),
			'note'     => __( 'Clarity note', 'insightweb' ),
		);
		if ( insightweb_si_rankweb_active() ) { // RankWeb's column only while RankWeb is active: absent, not empty, otherwise.
			$at     = array_search( 'rm_score', array_keys( $labels ), true ) + 1;
			$labels = array_slice( $labels, 0, $at, true ) + array( 'rw_score' => __( 'SEO score (RankWeb)', 'insightweb' ) ) + array_slice( $labels, $at, null, true );
		}
		return $labels;
	}

	/** The columns that carry a brand icon in their header, by column key: [ brand slug, name ]. */
	protected const BRANDED = array(
		'rm_score' => array( 'rankmath', 'Rank Math' ),
		'rw_score' => array( 'rankweb', 'RankWeb' ),
	);

	/**
	 * Columns for the header: the checkbox, then each label; a branded column starts with its icon and a no-break space, so the icon
	 * stays on the first line with the first word of its label.
	 */
	public function get_columns() {
		$cols = array( 'cb' => '<input type="checkbox">' );
		foreach ( $this->column_labels() as $key => $label ) {
			$head = esc_html( $label );
			if ( isset( self::BRANDED[ $key ] ) ) {
				$head = insightweb_brand_chip( self::BRANDED[ $key ][0], self::BRANDED[ $key ][1], 'sm' ) . '&nbsp;' . $head; // the icon is decoration; the name is the text
			}
			$cols[ $key ] = $head;
		}
		return $cols;
	}

	/** Column key => plain label for the export (the labels, with the hidden columns left out): no markup in them. */
	public function export_columns(): array {
		return array_diff_key( $this->column_labels(), array_flip( $this->export_hidden() ) );
	}

	/** Sortable columns and their first direction. */
	protected function get_sortable_columns() {
		$sort = array(
			'path'     => array( 'path', false ),
			'impr'     => array( 'impr', true ),
			'clicks'   => array( 'clicks', true ),
			'pos'      => array( 'pos', false ),
			'keywords' => array( 'keywords', true ),
			'organic'  => array( 'organic', true ),
			'ai'       => array( 'ai', true ),
			'ref'      => array( 'ref', true ),
			'clarity'  => array( 'c_sessions', true ),
			'psi'      => array( 'psi_score-mobile', false ),
			'bing'     => array( 'bing_impr', true ),
			'index'    => array( 'index', false ),
			'rm_score' => array( 'rm_score', false ),
		);
		if ( insightweb_si_rankweb_active() ) {
			$sort['rw_score'] = array( 'rw_score', false ); // sortable where Rank Math's is
		}
		return $sort;
	}

	/** The column with the row actions. */
	protected function get_primary_column_name() {
		return 'path';
	}

	/** Row filters of each view. */
	private function view_tests(): array {
		return array(
			'all'       => '__return_true',
			'flagged'   => fn( $r ) => ! empty( $r['flagged'] ),
			'ai'        => fn( $r ) => ! empty( $r['ai'] ),
			'ref'       => fn( $r ) => ! empty( $r['ref'] ),
			'conflicts' => fn( $r ) => ! empty( $r['conflicts'] ),
			'noted'     => fn( $r ) => ! empty( $r['note'] ),
			'lowseo'    => fn( $r ) => isset( $r['rm_score'] ) && $r['rm_score'] < INSIGHTWEB_SI_RM_LOW,
			'unindexed' => fn( $r ) => isset( $r['index'] ) && 0 === $r['index'],
		);
	}

	/** Views with their counts. */
	protected function get_views() {
		$labels  = array(
			'all'       => __( 'All', 'insightweb' ),
			'flagged'   => __( 'Page quality flagged', 'insightweb' ),
			'ai'        => __( 'AI referrals', 'insightweb' ),
			'ref'       => __( 'With referrals', 'insightweb' ),
			'conflicts' => __( 'With conflicts', 'insightweb' ),
			'noted'     => __( 'With Clarity notes', 'insightweb' ),
			/* translators: %d: score limit, e.g. 50. */
			'lowseo'    => sprintf( __( 'Rank Math score under %d', 'insightweb' ), INSIGHTWEB_SI_RM_LOW ),
			'unindexed' => __( 'Not indexed (URL Inspection)', 'insightweb' ),
		);
		$current = $this->arg( 'view' ) ? $this->arg( 'view' ) : 'all';
		$out     = array();
		foreach ( $this->view_tests() as $key => $test ) {
			$n           = count( array_filter( $this->all(), $test ) );
			$out[ $key ] = '<a href="' . esc_url( add_query_arg( 'view', $key, insightweb_si_url( 'pages' ) ) ) . '"' . ( $key === $current ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $labels[ $key ] ) . ' <span class="count">(' . esc_html( number_format_i18n( $n ) ) . ')</span></a>';
		}
		return $out;
	}

	/** Filter, search, sort and page the rows. */
	public function prepare_items() {
		$rows   = $this->all();
		$tests  = $this->view_tests();
		$rows   = array_filter( $rows, $tests[ $this->arg( 'view' ) ] ?? $tests['all'] );
		$search = isset( $_REQUEST['s'] ) ? trim( sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- read-only search.
		if ( '' !== $search ) {
			$rows = array_filter( $rows, fn( $r ) => false !== stripos( $r['path'], $search ) );
		}
		$orderby = isset( $_REQUEST['orderby'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['orderby'] ) ) : 'impr'; // phpcs:ignore WordPress.Security.NonceVerification -- read-only sort.
		$allowed = array_column( $this->get_sortable_columns(), 0 );
		$orderby = in_array( $orderby, $allowed, true ) ? $orderby : 'impr';
		$asc     = 'asc' === $this->arg( 'order' );
		usort(
			$rows,
			function ( $a, $b ) use ( $orderby, $asc ) {
				$x = $a[ $orderby ] ?? null;
				$y = $b[ $orderby ] ?? null;
				if ( null === $x || null === $y ) {
					return ( null === $x ) <=> ( null === $y ); // Empty values last, either way.
				}
				$c = is_string( $x ) ? strcmp( $x, $y ) : $x <=> $y;
				return $asc ? $c : -$c;
			}
		);
		$per                   = $this->get_items_per_page( 'insightweb_pages_per_page', 50 );
		$paged                 = max( 1, $this->get_pagenum() );
		$this->items           = array_slice( $rows, ( $paged - 1 ) * $per, $per );
		$this->_column_headers = array( $this->get_columns(), insightweb_hidden_columns( $this->get_columns() ), $this->get_sortable_columns(), 'path' );
		$this->set_pagination_args(
			array(
				'total_items' => count( $rows ),
				'per_page'    => $per,
			)
		);
	}

	/** Message for an empty list. */
	public function no_items() {
		echo insightweb_state( 'empty', __( 'No pages yet', 'insightweb' ), __( 'They appear after the daily runs of Search Console, GA4, Clarity and PageSpeed.', 'insightweb' ), insightweb_btn( __( 'Open Connections', 'insightweb' ), 'plug', array( 'href' => insightweb_si_url( 'settings' ) . '#iw-conn', 'variant' => 'primary', 'size' => 'sm' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}

	/**
	 * Page link, flag and the note row action.
	 *
	 * @param array $item Row.
	 */
	protected function column_path( $item ) {
		$out = '<a href="' . esc_url( home_url( $item['path'] ) ) . '" target="_blank" rel="noopener"><strong>' . esc_html( $item['path'] ) . '</strong></a>';
		if ( ! empty( $item['flagged'] ) ) {
			$why = array();
			if ( ! empty( $item['c_flag'] ) ) {
				$why[] = __( 'Clarity', 'insightweb' );
			}
			if ( ! empty( $item['psi_flag'] ) ) {
				$why[] = __( 'PageSpeed', 'insightweb' );
			}
			/* translators: %s: Clarity and/or PageSpeed. */
			$out .= ' — <span class="post-state"><span class="dashicons dashicons-flag" aria-hidden="true"></span> ' . esc_html( sprintf( __( 'Page quality (%s)', 'insightweb' ), implode( ', ', $why ) ) ) . '</span>';
		}
		$actions = array(
			'note' => insightweb_btn( __( 'Add Clarity note', 'insightweb' ), 'add', array( 'href' => add_query_arg( 'note', rawurlencode( $item['path'] ), insightweb_si_url( 'pages' ) ), 'size' => 'sm' ) ),
		);
		return $out . insightweb_row_menu( $actions );
	}

	/**
	 * Keywords owned, and conflicts.
	 *
	 * @param array $item Row.
	 */
	protected function column_keywords( $item ) {
		if ( empty( $item['keywords'] ) ) {
			return insightweb_missing( 'not_yet' );
		}
		$out = esc_html( number_format_i18n( (int) $item['keywords'] ) );
		if ( ! empty( $item['conflicts'] ) ) {
			/* translators: %s: number of conflicts. */
			$out .= '<br><span class="description">' . esc_html( sprintf( _n( '%s conflict', '%s conflicts', (int) $item['conflicts'], 'insightweb' ), number_format_i18n( (int) $item['conflicts'] ) ) ) . '</span>';
		}
		return $out;
	}

	/** Organic sessions; on a redirected page, the final page's, and the cell says where they come from. */
	protected function column_organic( $item ) {
		$html = $this->column_default( $item, 'organic' );
		if ( empty( $item['redirected_to'] ) ) {
			return $html;
		}
		return $html . '<br><span class="description">' . sprintf(
			/* translators: 1: the page's final address, where its visitors land after a redirect. 2: how the redirect was found: rank-math (a Rank Math redirection), old-slug (the post's earlier slug), permalink (WordPress's current address) or other (a rule added by a filter). */
			esc_html__( 'Analytics from %1$s (redirected: %2$s)', 'insightweb' ),
			esc_html( (string) $item['redirected_to'] ),
			esc_html( (string) ( $item['resolved_by'] ?? '' ) )
		) . '</span>';
	}

	/**
	 * AI referrals and the source that sent most.
	 *
	 * @param array $item Row.
	 */
	protected function column_ai( $item ) {
		if ( empty( $item['ai'] ) ) {
			return insightweb_missing( 'not_yet' );
		}
		return esc_html( number_format_i18n( (int) $item['ai'] ) ) . '<br><span class="description">' . insightweb_si_ref_top( (array) ( $item['ai_by'] ?? array() ) ) . '</span>';
	}

	/**
	 * Referral and social sessions and the two sources that sent most.
	 *
	 * @param array $item Row.
	 */
	protected function column_ref( $item ) {
		if ( empty( $item['ref'] ) ) {
			return insightweb_missing( 'not_yet' );
		}
		return esc_html( number_format_i18n( (int) $item['ref'] ) ) . '<br><span class="description">' . insightweb_si_ref_top( (array) ( $item['ref_by'] ?? array() ) ) . '</span>';
	}

	/**
	 * Clarity: sessions and the shares of sessions with rage clicks, dead clicks and quick-backs.
	 *
	 * @param array $item Row.
	 */
	protected function column_clarity( $item ) {
		if ( ! isset( $item['c_sessions'] ) ) {
			return insightweb_missing( 'not_yet' );
		}
		/* translators: %s: sessions. */
		$parts = array( sprintf( __( '%s sessions', 'insightweb' ), number_format_i18n( (int) $item['c_sessions'] ) ) );
		foreach ( array(
			'c_rage'      => __( 'rage', 'insightweb' ),
			'c_dead'      => __( 'dead', 'insightweb' ),
			'c_quickback' => __( 'quick-back', 'insightweb' ),
			'c_scroll'    => __( 'scroll', 'insightweb' ),
		) as $k => $label ) {
			if ( isset( $item[ $k ] ) ) {
				/* translators: 1: rage, dead, quick-back or scroll; 2: share of sessions in per cent. */
				$parts[] = sprintf( __( '%1$s %2$s%%', 'insightweb' ), $label, number_format_i18n( (float) $item[ $k ], 1 ) );
			}
		}
		return esc_html( array_shift( $parts ) ) . ( $parts ? '<br><span class="description">' . esc_html( implode( ' · ', $parts ) ) . '</span>' : '' );
	}

	/**
	 * Latest PageSpeed scores and their date.
	 *
	 * @param array $item Row.
	 */
	protected function column_psi( $item ) {
		if ( ! isset( $item['psi_score-mobile'] ) && ! isset( $item['psi_score-desktop'] ) ) {
			return insightweb_missing( 'not_yet' );
		}
		$m = isset( $item['psi_score-mobile'] ) ? number_format_i18n( (float) $item['psi_score-mobile'] ) : insightweb_missing( 'not_yet' );
		$d = isset( $item['psi_score-desktop'] ) ? number_format_i18n( (float) $item['psi_score-desktop'] ) : insightweb_missing( 'not_yet' );
		$lab = array();
		if ( isset( $item['psi_lcp-mobile'] ) ) {
			/* translators: %s: seconds. */
			$lab[] = sprintf( __( 'LCP %s s', 'insightweb' ), number_format_i18n( (float) $item['psi_lcp-mobile'] / 1000, 1 ) );
		}
		if ( isset( $item['psi_cls-mobile'] ) ) {
			/* translators: %s: layout shift score. */
			$lab[] = sprintf( __( 'CLS %s', 'insightweb' ), number_format_i18n( (float) $item['psi_cls-mobile'], 2 ) );
		}
		$field = array();
		if ( isset( $item['psi_field-lcp-mobile'] ) ) {
			/* translators: %s: seconds. */
			$field[] = sprintf( __( 'LCP %s s', 'insightweb' ), number_format_i18n( (float) $item['psi_field-lcp-mobile'] / 1000, 1 ) );
		}
		if ( isset( $item['psi_field-inp-mobile'] ) ) {
			/* translators: %s: milliseconds. */
			$field[] = sprintf( __( 'INP %s ms', 'insightweb' ), number_format_i18n( (float) $item['psi_field-inp-mobile'] ) );
		}
		if ( isset( $item['psi_field-cls-mobile'] ) ) {
			/* translators: %s: layout shift score. */
			$field[] = sprintf( __( 'CLS %s', 'insightweb' ), number_format_i18n( (float) $item['psi_field-cls-mobile'], 2 ) );
		}
		$out = esc_html( $m . ' / ' . $d );
		if ( $lab ) {
			/* translators: %s: lab figures. */
			$out .= '<br><span class="description">' . esc_html( sprintf( __( 'Mobile test: %s', 'insightweb' ), implode( ', ', $lab ) ) ) . '</span>';
		}
		if ( $field ) {
			/* translators: %s: real-user figures. */
			$out .= '<br><span class="description">' . esc_html( sprintf( __( 'Chrome users, mobile: %s', 'insightweb' ), implode( ', ', $field ) ) ) . '</span>';
		}
		return $out . ( ! empty( $item['psi_d'] ) ? '<br><span class="description">' . esc_html( mysql2date( 'j M', $item['psi_d'] ) ) . '</span>' : '' );
	}

	/**
	 * Bing impressions and clicks, 90 days.
	 *
	 * @param array $item Row.
	 */
	protected function column_bing( $item ) {
		if ( ! isset( $item['bing_impr'] ) ) {
			return insightweb_missing( 'not_yet' );
		}
		/* translators: 1: impressions, 2: clicks. */
		return esc_html( sprintf( __( '%1$s impressions, %2$s clicks', 'insightweb' ), number_format_i18n( (int) $item['bing_impr'] ), number_format_i18n( (int) ( $item['bing_clicks'] ?? 0 ) ) ) );
	}

	/**
	 * Google's index state (URL Inspection) and when it was checked.
	 *
	 * @param array $item Row.
	 */
	protected function column_index( $item ) {
		if ( ! isset( $item['index'] ) ) {
			return esc_html__( 'Not checked yet', 'insightweb' );
		}
		$word = $item['index'] ? __( 'Indexed', 'insightweb' ) : __( 'Not indexed', 'insightweb' );
		$out  = insightweb_icon( $item['index'] ? 'success' : 'warning' ) . ' ' . esc_html( $word );
		if ( ! $item['index'] && '' !== (string) ( $item['index_t'] ?? '' ) ) {
			$out .= '<br><span class="description">' . esc_html( (string) $item['index_t'] ) . '</span>';
		}
		if ( ! empty( $item['index_d'] ) ) {
			$out .= '<br><span class="description">' . esc_html( mysql2date( 'j M', (string) $item['index_d'] ) ) . '</span>';
		}
		return $out;
	}

	/**
	 * Latest Clarity note and its date.
	 *
	 * @param array $item Row.
	 */
	protected function column_note( $item ) {
		if ( empty( $item['note'] ) ) {
			return insightweb_missing( 'none' );
		}
		return esc_html( $item['note'] ) . '<br><span class="description">' . esc_html( mysql2date( 'j M Y', $item['note_d'] ) ) . '</span>';
	}

	/**
	 * Numeric columns.
	 *
	 * @param array  $item Row.
	 * @param string $col  Column key.
	 */
	protected function column_default( $item, $col ) {
		if ( ! isset( $item[ $col ] ) || null === $item[ $col ] ) {
			return insightweb_missing( 'not_yet' );
		}
		return esc_html( 'pos' === $col ? number_format_i18n( (float) $item[ $col ], 1 ) : number_format_i18n( (int) $item[ $col ] ) );
	}
}
