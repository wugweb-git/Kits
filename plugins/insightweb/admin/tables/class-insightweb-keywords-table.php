<?php
/**
 * Keywords tab: the keyword records as a core list table (views, filters, search, sorting, bulk and row actions,
 * screen options, pagination). Priority overrides are the only change it makes, and only to Search Insights' own table.
 * Listing names (entity records) stay out of every view but Entities: the All view shows them as one combined row,
 * and the 20 that moved most one by one (plan §8).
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
 * The Keywords tab list table.
 */
class InsightWeb_SI_Keywords_Table extends WP_List_Table {

	use InsightWeb_SI_No_Fold;
	use InsightWeb_SI_Bulk_Export;

	/**
	 * IDs of the listing names that moved most, read once per screen.
	 *
	 * @var int[]|null
	 */
	private $movers = null;

	/** The listing names that moved most (insightweb_si_entity_movers()), cached. */
	private function movers(): array {
		if ( null === $this->movers ) {
			$this->movers = insightweb_si_entity_movers();
		}
		return $this->movers;
	}

	/** Set up the list: one row per keyword record. */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'keyword',
				'plural'   => 'keywords',
				'ajax'     => false,
			)
		);
	}

	/**
	 * SQL for a page's first path section, wrapped in slashes ("/guide/"). MySQL keeps its statement; an SQLite connection
	 * (no SUBSTRING_INDEX or CONCAT) gets the same result from INSTR and SUBSTR; the newer driver that parses MySQL gets it from LOCATE and SUBSTRING.
	 */
	private function section_sql(): string {
		if ( ! insightweb_si_db_is_sqlite() ) {
			return "CONCAT('/', SUBSTRING_INDEX(TRIM(BOTH '/' FROM page), '/', 1), '/')";
		}
		if ( insightweb_si_db_is_mysql_on_sqlite() ) {
			// The driver parses MySQL but has no SUBSTRING_INDEX and no TRIM(BOTH ...): up to two leading slashes are cut with CASE, then the text before the next slash.
			$cut = static function ( string $e ): string {
				return "CASE WHEN SUBSTRING({$e}, 1, 1) = '/' THEN SUBSTRING({$e}, 2) ELSE {$e} END";
			};
			$p   = $cut( $cut( 'page' ) );
			return "CONCAT('/', CASE WHEN LOCATE('/', {$p}) > 0 THEN SUBSTRING({$p}, 1, LOCATE('/', {$p}) - 1) ELSE {$p} END, '/')";
		}
		return "('/' || CASE WHEN INSTR(TRIM(page, '/'), '/') > 0 THEN SUBSTR(TRIM(page, '/'), 1, INSTR(TRIM(page, '/'), '/') - 1) ELSE TRIM(page, '/') END || '/')";
	}

	/**
	 * Request value, sanitised as a key.
	 *
	 * @param string $name Request field.
	 */
	private function arg( string $name ): string {
		$value = isset( $_REQUEST[ $name ] ) ? sanitize_key( wp_unslash( $_REQUEST[ $name ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- read-only filters.
		return 'view' === $name && function_exists( 'insightweb_si_view_alias' ) ? insightweb_si_view_alias( $value ) : $value; // Owner observation 6.
	}

	/**
	 * Request value, sanitised as text (topic names keep their spaces and capitals).
	 *
	 * @param string $name Request field.
	 */
	private function text_arg( string $name ): string {
		return isset( $_REQUEST[ $name ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ $name ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- read-only filters.
	}

	/** Columns. */
	public function get_columns() {
		return array(
			'cb'          => '<input type="checkbox">',
			'label'       => __( 'Keyword', 'insightweb' ),
			'score'       => __( 'Score', 'insightweb' ),
			'cohort'      => __( 'Cohort', 'insightweb' ),
			'coverage'    => __( 'Coverage', 'insightweb' ),
			'recommended' => __( 'Action', 'insightweb' ),
			'priority'    => __( 'Priority', 'insightweb' ),
			'status'      => __( 'Status', 'insightweb' ),
			'topic'       => __( 'Topic', 'insightweb' ),
			'page'        => __( 'Page', 'insightweb' ),
			'impr28'      => __( 'Impressions', 'insightweb' ),
			'clicks28'    => __( 'Clicks', 'insightweb' ),
			'pos28'       => __( 'Position', 'insightweb' ),
			'change'      => __( 'Change', 'insightweb' ),
			'bing'        => __( 'Bing impr.', 'insightweb' ),
			'live'        => __( 'Live check', 'insightweb' ),
			'trends'      => __( 'Trends', 'insightweb' ),
			'volume'      => __( 'Volume (imports)', 'insightweb' ),
			'ubersuggest' => __( 'Ubersuggest', 'insightweb' ),
			'vidiq'       => __( 'vidIQ (YouTube)', 'insightweb' ),
			'openseo'     => __( 'OpenSEO', 'insightweb' ),
			'openseo_pos' => __( 'OpenSEO position', 'insightweb' ),
			'action'      => __( 'Suggested action', 'insightweb' ),
		);
	}

	/**
	 * Optional evidence columns hidden by default on Keywords (Section 14.5.7.3).
	 * Keeps collection, storage, scoring, export, and API payloads untouched; users can toggle via Screen Options or Radix picker.
	 *
	 * @return string[]
	 */
	public static function default_hidden_columns(): array {
		return array( 'coverage', 'topic', 'bing', 'live', 'trends', 'volume', 'ubersuggest', 'vidiq', 'openseo', 'openseo_pos' );
	}

	/** Sortable columns and their first direction. */
	protected function get_sortable_columns() {
		return array(
			'label'    => array( 'label', false ),
			'score'    => array( 'score', true ),
			'cohort'   => array( 'cohort', false ),
			'coverage' => array( 'coverage', true ),
			'priority' => array( 'priority', false ),
			'topic'    => array( 'topic', false ),
			'impr28'   => array( 'impr28', true ),
			'clicks28' => array( 'clicks28', true ),
			'pos28'    => array( 'pos28', false ),
			'change'   => array( 'change', true ),
			'trends'   => array( 'trends', true ),
		);
	}

	/** The column that holds the row actions. */
	protected function get_primary_column_name() {
		return 'label';
	}

	/** Priority overrides, tracking and reopened suggestions grouped cleanly (Section 14.5.7.4). */
	protected function get_bulk_actions() {
		return $this->bulk_with_export( array(
			'override_p1'    => __( 'Priority: Set P1', 'insightweb' ),
			'override_p2'    => __( 'Priority: Set P2', 'insightweb' ),
			'override_p3'    => __( 'Priority: Set P3', 'insightweb' ),
			'override_clear' => __( 'Priority: Reset to calculated', 'insightweb' ),
			'track'          => __( 'Tracking: Track keyword', 'insightweb' ),
			'untrack'        => __( 'Tracking: Stop tracking', 'insightweb' ),
			'reopen'         => __( 'Recommendation: Reopen suggestion', 'insightweb' ),
		) );
	}

	/** SQL condition of each view. */
	private function view_sql(): array {
		return insightweb_si_view_sql(); // One rule for every view (compute.php).
	}

	/** Labels of the views. */
	private function view_labels(): array {
		return array(
			'all'       => __( 'All', 'insightweb' ),
			'p1'        => 'P1',
			'p2'        => 'P2',
			'p3'        => 'P3',
			'gap'       => __( 'Gaps', 'insightweb' ),
			'conflict'  => __( 'Conflicts', 'insightweb' ),
			'quick'     => __( 'Quick wins', 'insightweb' ),
			'decided'   => __( 'Decided', 'insightweb' ),
			'notranked' => __( 'Tracked, not ranking', 'insightweb' ),
			'entity'    => __( 'Entities', 'insightweb' ),
		);
	}

	/**
	 * Condition that keeps listing names out of a view, except the ones that moved most.
	 *
	 * @param string $view View key.
	 */
	private function entity_sql( string $view ): string {
		if ( 'entity' === $view ) {
			return '1=1';
		}
		return insightweb_si_entity_sql( $this->movers() );
	}

	/** Whether the list is the plain All view: no filter, no search. The combined listing-names row shows only there. */
	private function plain_all(): bool {
		foreach ( array( 'role', 'page_type', 'topic', 'path_section' ) as $f ) {
			if ( '' !== $this->arg( $f ) ) {
				return false;
			}
		}
		return in_array( $this->arg( 'view' ), array( '', 'all' ), true ) && empty( $_REQUEST['s'] ); // phpcs:ignore WordPress.Security.NonceVerification -- read-only.
	}

	/** The combined row for every listing name: count and summed Search Console figures, linking to the Entities view. */
	private function entity_row(): ?object {
		global $wpdb;
		$t = insightweb_si_table( 'keywords' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$a = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) n, SUM(impr28) i, SUM(clicks28) c, SUM(pos28 * impr28) / NULLIF(SUM(IF(pos28 IS NULL, 0, impr28)), 0) p, SUM(IF(pos_prev IS NULL OR pos28 IS NULL, 0, (pos_prev - pos28) * impr28)) / NULLIF(SUM(IF(pos_prev IS NULL OR pos28 IS NULL, 0, impr28)), 0) d FROM %i WHERE entity = 1', $t ) );
		if ( ! $a || ! (int) $a->n ) {
			return null;
		}
		return (object) array(
			'aggregate'         => (int) $a->n,
			'id'                => 0,
			'label'             => '',
			'roles'             => 0,
			'entity'            => 1,
			'note'              => '',
			'topic'             => '',
			'priority'          => '',
			'priority_override' => '',
			'status'            => '',
			'page'              => '',
			'impr28'            => (int) $a->i,
			'clicks28'          => (int) $a->c,
			'pos28'             => null === $a->p ? null : round( (float) $a->p, 1 ),
			// Change: each listing name's own change, weighted by its impressions now (last period's are not kept).
			'pos_prev'          => null === $a->p || null === $a->d ? null : round( (float) $a->p + (float) $a->d, 1 ),
			'live_pos'          => null,
			'live_txt'          => '',
			'live_date'         => null,
			'trends'            => null,
			'action'            => '',
		);
	}

	/** Views with their counts. */
	protected function get_views() {
		global $wpdb;
		$t       = insightweb_si_table( 'keywords' );
		$current = $this->arg( 'view' ) ? $this->arg( 'view' ) : 'all';
		$out     = array();
		foreach ( $this->view_sql() as $key => $sql ) {
			$sql        .= ' AND ' . $this->entity_sql( $key );
			$n           = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$sql}", $t ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- fixed conditions (no %).
			$url         = add_query_arg( array( 'view' => $key ), insightweb_si_url( 'keywords' ) );
			$out[ $key ] = '<a href="' . esc_url( $url ) . '"' . ( $key === $current ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $this->view_labels()[ $key ] ) . ' <span class="count">(' . esc_html( number_format_i18n( $n ) ) . ')</span></a>';
		}
		return $out;
	}

	/**
	 * Role, topic, page type and language filters above the list.
	 *
	 * @param string $which top or bottom.
	 */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}
		insightweb_filters_open( array( 'role', 'topic', 'page_type', 'path_section', 'focus_health', 'owner_flag' ) );
		$this->dropdown( 'role', __( 'All roles', 'insightweb' ), array_map( 'strval', insightweb_si_roles() ) );
		global $wpdb;
		$topics = (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT topic FROM %i WHERE topic <> '' ORDER BY topic", insightweb_si_table( 'keywords' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->dropdown( 'topic', __( 'All topics', 'insightweb' ), array_combine( $topics, $topics ), true );
		/**
		 * The page types a site offers in the Keywords filter (slug => label). By default the types the stored keywords carry.
		 *
		 * @param array<string,string> $types Page types.
		 */
		// The page types the stored keywords carry (hub, guide ... from the keyword map), each with a readable label; a site can
		// relabel or add to them with the filter.
		$stored = (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT page_type FROM %i WHERE page_type <> '' ORDER BY page_type", insightweb_si_table( 'keywords' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$found  = array();
		foreach ( $stored as $slug ) {
			$found[ (string) $slug ] = 'new-row' === $slug ? __( 'Added since the first map', 'insightweb' ) : ucfirst( str_replace( '-', ' ', (string) $slug ) );
		}
		$page_types = (array) apply_filters(
			'insightweb_keyword_page_types',
			$found + array( 'new-row' => __( 'Added since the first map', 'insightweb' ) )
		);
		$this->dropdown( 'page_type', __( 'All page types', 'insightweb' ), $page_types );
		// The first path section of each page ("/guide/"), so a section's quick wins can be read together (item 8).
		$sections = (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT {$this->section_sql()} s FROM %i WHERE page <> '' ORDER BY s LIMIT 200", insightweb_si_table( 'keywords' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$sections = array_values( array_filter( $sections, fn( $s ) => '//' !== $s ) );
		$this->dropdown( 'path_section', __( 'All path sections', 'insightweb' ), array_combine( $sections, $sections ), true );
		if ( insightweb_si_ready() ) {
			$this->dropdown(
				'focus_health',
				__( 'All focus health', 'insightweb' ),
				array(
					'poor-rank' => __( 'Focus keyphrase, poor rank', 'insightweb' ),
					'should-be' => __( 'Should be a focus keyphrase', 'insightweb' ),
				)
			);
			$this->dropdown(
				'owner_flag',
				__( 'All ownership', 'insightweb' ),
				array(
					'news-should-be-evergreen' => __( 'Owned by a news page, should be an evergreen page', 'insightweb' ),
					'no-owner'                 => __( 'No canonical owner', 'insightweb' ),
				)
			);
		}
		insightweb_filters_close();
	}

	/**
	 * One filter dropdown.
	 *
	 * @param string $name    Request field.
	 * @param string $all     Label of the empty choice.
	 * @param array  $options value => label.
	 * @param bool   $text    Values are text (topic names), not keys.
	 */
	private function dropdown( string $name, string $all, array $options, bool $text = false ): void {
		$cur = $text ? $this->text_arg( $name ) : $this->arg( $name );
		echo '<label class="screen-reader-text" for="insightweb-' . esc_attr( $name ) . '">' . esc_html( $all ) . '</label>';
		echo '<select name="' . esc_attr( $name ) . '" id="insightweb-' . esc_attr( $name ) . '"><option value="">' . esc_html( $all ) . '</option>';
		foreach ( $options as $value => $label ) {
			echo '<option value="' . esc_attr( (string) $value ) . '"' . selected( $cur, (string) $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}

	/** Query one page of keyword records for the current view, filters, search and sort. */
	public function prepare_items() {
		global $wpdb;
		$t       = insightweb_si_table( 'keywords' );
		$where   = array();
		$args    = array();
		$view    = $this->arg( 'view' );
		$views   = $this->view_sql();
		$where[] = $views[ $view ] ?? '1=1';
		$where[] = $this->entity_sql( $view );
		$role    = (int) $this->arg( 'role' );
		if ( $role && isset( insightweb_si_roles()[ $role ] ) ) {
			$where[] = 'roles & %d';
			$args[]  = $role;
		}
		if ( '' !== $this->text_arg( 'path_section' ) ) {
			$where[] = $this->section_sql() . ' = %s';
			$args[]  = $this->text_arg( 'path_section' );
		}
		foreach ( array( 'page_type' ) as $col ) {
			if ( '' !== $this->arg( $col ) ) {
				$where[] = "{$col} = %s";
				$args[]  = $this->arg( $col );
			}
		}
		if ( '' !== $this->text_arg( 'topic' ) ) {
			$where[] = 'topic = %s';
			$args[]  = $this->text_arg( 'topic' );
		}
		$search = isset( $_REQUEST['s'] ) ? trim( sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- read-only search.
		if ( '' !== $search ) {
			$where[] = 'label LIKE %s';
			$args[]  = '%' . $wpdb->esc_like( $search ) . '%';
		}
		// The score store (InsightWeb's own table, schema version 3): join it for the Score column, sorting and the
		// focus-keyphrase-health filter. Every score column is spelled with the s. alias; the keyword columns are
		// unique to the keyword table, so the WHERE and ORDER built below stay unqualified.
		$sc    = insightweb_si_table( 'scores' );
		$store = insightweb_si_ready();
		if ( $store ) {
			$fh = $this->arg( 'focus_health' );
			if ( in_array( $fh, array( 'poor-rank', 'should-be' ), true ) ) {
				$where[] = 's.focus_health = %s';
				$args[]  = $fh;
			}
			$of = $this->arg( 'owner_flag' );
			if ( in_array( $of, array( 'news-should-be-evergreen', 'no-owner' ), true ) ) {
				$where[] = 's.owner_flag = %s';
				$args[]  = $of;
			}
		}
		$orderby = $this->arg( 'orderby' );
		$cols    = array(
			'label'    => 'label',
			'priority' => insightweb_si_eff_sql(),
			'topic'    => "topic = '', topic",
			'impr28'   => 'impr28',
			'clicks28' => 'clicks28',
			'pos28'    => 'pos28 IS NULL, pos28',
			'change'   => '(pos_prev - pos28)',
			'trends'   => 'trends',
		);
		if ( $store ) {
			$cols['score']    = 's.score';
			$cols['cohort']   = 's.kr_cohort';
			$cols['coverage'] = 's.kr_coverage';
		}
		$order = 'asc' === $this->arg( 'order' ) ? 'ASC' : 'DESC';
		if ( ! isset( $cols[ $orderby ] ) ) {
			// The default: cohort, then score, where the score store is there (Keyword Rank G9); impressions otherwise, as before.
			$orderby = $store ? 'cohort' : 'impr28';
		}
		$by = $cols[ $orderby ];
		if ( 'pos28' === $orderby ) {
			$by = 'pos28 IS NULL, pos28 ' . $order;
		} elseif ( 'score' === $orderby ) {
			// An explicit Score sort: every cohort together by score; unscored and "not enough data" last.
			$by = "s.score IS NULL OR s.kr_status = 'not_enough_data', s.score " . $order;
		} elseif ( 'cohort' === $orderby ) {
			$by = insightweb_si_kr_score_order_sql( $order ); // Cohort first (KR-C1 at the top), then score inside each cohort; unscored and "not enough data" last.
		} else {
			$by .= ' ' . $order;
		}
		$per    = $this->get_items_per_page( 'insightweb_keywords_per_page', 50 );
		$paged  = max( 1, $this->get_pagenum() );
		$sql    = implode( ' AND ', $where );
		$agg    = $this->plain_all() ? $this->entity_row() : null; // Counts as the first row of page 1.
		$shift  = $agg ? 1 : 0;
		$from   = $store ? '%i k LEFT JOIN %i s ON s.kw_id = k.id' : '%i';
		$select = $store ? 'k.*, s.score iw_score, s.kr_status iw_kr_status, s.kr_num iw_kr_num, s.kr_den iw_kr_den, s.kr_coverage iw_kr_coverage, s.kr_cohort iw_kr_cohort, s.recommended iw_recommended, s.focus_health iw_focus_health, s.owner_path iw_owner_path, s.owner_type iw_owner_type, s.owner_flag iw_owner_flag' : '*';
		$lbl    = $store ? 'k.label' : 'label';
		$pre    = $store ? array( $t, $sc ) : array( $t );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter -- conditions and order built from fixed parts with placeholders; table names via %i.
		$total       = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$from} WHERE {$sql}", array_merge( $pre, $args ) ) );
		$query       = "SELECT {$select} FROM {$from} WHERE {$sql} ORDER BY {$by}, {$lbl} ASC LIMIT %d OFFSET %d";
		$this->items = $wpdb->get_results( $wpdb->prepare( $query, array_merge( $pre, $args, array( 1 === $paged ? $per - $shift : $per, max( 0, ( $paged - 1 ) * $per - $shift ) ) ) ) );
		// phpcs:enable
		// Monthly search volume from the latest Keyword Planner import, for the keywords on this page.
		$page_ids = array_filter( array_map( 'intval', wp_list_pluck( (array) $this->items, 'id' ) ) );
		if ( $page_ids ) {
			$o  = insightweb_si_table( 'obs' );
			$in = implode( ',', array_map( 'intval', $page_ids ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integers.
			$vols = (array) $wpdb->get_results( $wpdb->prepare( "SELECT kw_id, src, value, txt FROM %i WHERE src IN ('kp', 'glimpse') AND metric = 'volume' AND kw_id IN ({$in}) ORDER BY d", $o ) );
			$by   = array();
			foreach ( $vols as $v ) {
				$by[ (int) $v->kw_id ][ $v->src ] = $v; // Ordered by date: the latest of each source wins.
			}
			// Bing: our impressions by search (bing.php, Bing's weeks and older months) and Bing's own weekly search
			// volume for the top keywords (bing-crawl.php, the last 12 weeks), kept apart from Search Console's figures.
			$since = ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( '-90 days' )->format( 'Y-m-d' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integers.
			$bing  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT kw_id, SUM(IF(metric = 'q', impr, 0)) i, AVG(IF(metric = 'kw-volume', value, NULL)) v FROM %i WHERE src = 'bing' AND metric IN ('q', 'kw-volume') AND kw_id IN ({$in}) AND d >= %s GROUP BY kw_id", $o, $since ), OBJECT_K );
			$tools = function_exists( 'insightweb_si_tool_figures' ) ? insightweb_si_tool_figures( $page_ids ) : array();
			$oseo  = function_exists( 'insightweb_si_openseo_positions' ) ? insightweb_si_openseo_positions( $page_ids ) : array(); // Kept apart from the Live check.
			// "Decided, no action" reasons (observations, item 4): the latest decision per keyword, ordered by date.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integers.
			$decided = array();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT kw_id, txt, d FROM %i WHERE src = 'owner' AND metric = 'decision' AND kw_id IN ({$in}) ORDER BY d ASC, id ASC", $o ) ) as $dec ) {
				$decided[ (int) $dec->kw_id ] = $dec; // The later row replaces the earlier one.
			}
			foreach ( $this->items as $item ) {
				$item->tools    = $tools[ (int) $item->id ] ?? array();
				$item->oseo_pos = $oseo[ (int) $item->id ] ?? null;
				$item->decision = $decided[ (int) $item->id ] ?? null;
				$item->volume   = $by[ (int) $item->id ] ?? null;
				$item->bing     = isset( $bing[ $item->id ] ) ? (int) $bing[ $item->id ]->i : null;
				$item->bing_vol = isset( $bing[ $item->id ]->v ) ? (float) $bing[ $item->id ]->v : null;
			}
		}
		if ( $agg && 1 === $paged ) {
			array_unshift( $this->items, $agg );
		}
		$total                += $shift;
		$this->_column_headers = array( $this->get_columns(), insightweb_hidden_columns( $this->get_columns() ), $this->get_sortable_columns(), 'label' ); // Screen Options → Columns.
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per,
			)
		);
	}

	/** Message for an empty list. */
	public function no_items() {
		if ( ! get_option( 'insightweb_seeded' ) ) {
			echo insightweb_state( 'empty', __( 'Nothing here yet', 'insightweb' ), __( 'The first daily run (07:10, site time) seeds the keyword map and reads Search Console. Settings, Action list, Run daily update starts it at once.', 'insightweb' ), insightweb_btn( __( 'Open Settings', 'insightweb' ), 'settings', array( 'href' => insightweb_si_url( 'settings' ), 'variant' => 'primary', 'size' => 'sm' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
			return;
		}
		echo insightweb_state( 'empty', __( 'No keywords match', 'insightweb' ), __( 'No keyword fits these filters.', 'insightweb' ), insightweb_btn( __( 'Clear filters', 'insightweb' ), 'x', array( 'href' => insightweb_si_url( 'keywords' ), 'size' => 'sm' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}

	/**
	 * Bulk checkbox.
	 *
	 * @param object $item Keyword record.
	 */
	protected function column_cb( $item ) {
		if ( ! empty( $item->aggregate ) ) {
			return '';
		}
		return '<label class="screen-reader-text" for="cb-select-kw-' . (int) $item->id . '">' . esc_html( sprintf( /* translators: %s: the row's name. */ __( 'Select %s', 'insightweb' ), (string) $item->label ) ) . '</label><input type="checkbox" id="cb-select-kw-' . (int) $item->id . '" name="kw[]" value="' . (int) $item->id . '">';
	}

	/**
	 * Keyword, its roles and note, and the priority row actions.
	 *
	 * @param object $item Keyword record.
	 */
	protected function column_label( $item ) {
		if ( ! empty( $item->aggregate ) ) {
			/* translators: %s: number of listing names. */
			$out = '<strong><a href="' . esc_url( add_query_arg( 'view', 'entity', insightweb_si_url( 'keywords' ) ) ) . '">' . esc_html( sprintf( __( 'Listing names (%s)', 'insightweb' ), number_format_i18n( (int) $item->aggregate ) ) ) . '</a></strong>';
			/* translators: %d: number of listing names listed one by one. */
			$out .= '<br><span class="description">' . esc_html( sprintf( __( 'All Directory listing names in one row. The %d that moved most are listed one by one; the Entities view lists them all.', 'insightweb' ), INSIGHTWEB_SI_MOVERS ) ) . '</span>';
			return $out;
		}
		$out   = '<strong>' . esc_html( $item->label ) . '</strong>';
		$roles = array();
		foreach ( insightweb_si_roles() as $bit => $name ) {
			if ( (int) $item->roles & $bit ) {
				$roles[] = $name;
			}
		}
		if ( (int) $item->entity ) {
			$roles[] = in_array( (int) $item->id, $this->movers(), true ) && 'entity' !== $this->arg( 'view' ) ? __( 'Entity, top mover', 'insightweb' ) : __( 'Entity', 'insightweb' );
		}
		if ( $roles ) {
			$out .= ' — <span class="post-state">' . esc_html( implode( ', ', $roles ) ) . '</span>';
		}
		if ( '' !== $item->note ) {
			$out .= '<br><span class="description">' . esc_html( $item->note ) . '</span>';
		}
		$actions = array();
		foreach ( array( 'P1', 'P2', 'P3' ) as $p ) {
			if ( $p !== $item->priority_override ) {
				/* translators: %s: priority such as P1. */
				$actions[ 'set_' . strtolower( $p ) ] = insightweb_btn( sprintf( __( 'Set %s', 'insightweb' ), $p ), 'tag', array( 'href' => insightweb_si_kw_action_url( 'override_' . strtolower( $p ), (int) $item->id ), 'size' => 'sm' ) );
			}
		}
		if ( '' !== $item->priority_override ) {
			$actions['clear'] = insightweb_btn( __( 'Use calculated', 'insightweb' ), 'restore', array( 'href' => insightweb_si_kw_action_url( 'override_clear', (int) $item->id ), 'size' => 'sm' ) );
		}
		// Tracking: stop or resume (one flag, reversible). Decisions: record "decided, no action" with a reason, or reopen.
		if ( (int) $item->roles & INSIGHTWEB_SI_ROLE_TRACKED ) {
			$actions['untrack'] = insightweb_btn( __( 'Stop tracking', 'insightweb' ), 'x', array( 'href' => insightweb_si_kw_action_url( 'untrack', (int) $item->id ), 'size' => 'sm' ) );
		} else {
			$actions['track'] = insightweb_btn( __( 'Track again', 'insightweb' ), 'add', array( 'href' => insightweb_si_kw_action_url( 'track', (int) $item->id ), 'size' => 'sm' ) );
		}
		$detail_link = '';
		if ( (int) $item->dismissed ) {
			$actions['reopen'] = insightweb_btn( __( 'Reopen suggestion', 'insightweb' ), 'refresh', array( 'href' => insightweb_si_kw_action_url( 'reopen', (int) $item->id ), 'size' => 'sm' ) );
		} elseif ( '' !== (string) $item->action ) {
			$detail_url        = add_query_arg( array( 'kw_detail' => (int) $item->id ), insightweb_si_url( 'keywords' ) );
			$actions['detail'] = insightweb_btn( __( 'Evidence', 'insightweb' ), 'info', array( 'href' => $detail_url, 'size' => 'sm' ) );
			$actions['decide'] = insightweb_btn( __( 'Decide, with reason', 'insightweb' ), 'check', array( 'href' => add_query_arg( array( 'decide_kw' => (int) $item->id ), insightweb_si_url( 'keywords' ) ), 'size' => 'sm' ) );
			$detail_link       = ' ' . insightweb_btn( __( 'Evidence', 'insightweb' ), 'info', array( 'href' => $detail_url, 'size' => 'sm' ) );
		}
		// The text takes the room; explicit Evidence action + "…" menu sit cleanly at the end of the first line.
		return '<span class="insightweb-term__head"><span class="insightweb-term__text">' . $out . '</span>' . $detail_link . insightweb_row_menu( $actions ) . '</span>';
	}

	/**
	 * Priority: the owner's override, or the calculated one.
	 *
	 * @param object $item Keyword record.
	 */
	protected function column_priority( $item ) {
		$tag = function ( string $p ): string {
			$tone = array(
				'P1' => 'p1', // a rank on the sequential scale: amber means a warning only
				'P2' => 'p2',
				'P3' => 'p3',
			)[ $p ] ?? '';
			return '' === $tone ? insightweb_missing( 'not_applicable' ) : insightweb_pill( $tone, $p, 'tag', 'sm' );
		};
		if ( '' !== $item->priority_override ) {
			/* translators: %s: calculated priority. */
			return $tag( (string) $item->priority_override ) . '<br><span class="description">' . esc_html( sprintf( __( 'Set by you; calculated %s', 'insightweb' ), $item->priority ? $item->priority : insightweb_missing( 'not_applicable' ) ) ) . '</span>';
		}
		return $tag( (string) $item->priority );
	}

	/**
	 * Status, and "not ranking" for a tracked keyword with no impressions. A Directory pattern such as
	 * "{type} in {district}" is never searched as typed, so it says so instead of "not ranking".
	 *
	 * @param object $item Keyword record.
	 */
	protected function column_status( $item ) {
		$labels = array(
			'has-page' => __( 'Has page', 'insightweb' ),
			'gap'      => __( 'Gap', 'insightweb' ),
			'conflict' => __( 'Conflict', 'insightweb' ),
			'owners-unranked' => __( 'Two owner pages, none ranks yet', 'insightweb' ),
		);
		$tones  = array(
			'has-page' => 'success',
			'gap'      => 'warning',
			'conflict' => 'error',
			'owners-unranked' => 'neutral',
		);
		$out    = isset( $labels[ $item->status ] ) ? insightweb_pill( $tones[ $item->status ], $labels[ $item->status ], '', 'sm' ) : insightweb_missing( 'not_applicable' );
		$note   = '';
		if ( false !== strpos( $item->label, '{' ) ) {
			$note = __( 'Directory pattern, not searched', 'insightweb' );
		} elseif ( ( (int) $item->roles & INSIGHTWEB_SI_ROLE_TRACKED ) && 0 === (int) $item->impr28 ) {
			$note = __( 'not ranking', 'insightweb' );
		}
		return $out . ( '' !== $note ? '<br><span class="description">' . esc_html( $note ) . '</span>' : '' );
	}

	/**
	 * Owning page, or the page Google shows most.
	 *
	 * @param object $item Keyword record.
	 */
	protected function column_page( $item ) {
		if ( '' === $item->page ) {
			return insightweb_missing( 'not_yet' );
		}
		if ( 0 === strpos( $item->page, '/' ) && false === strpos( $item->page, '{' ) ) {
			return '<a href="' . esc_url( home_url( $item->page ) ) . '" target="_blank" rel="noopener">' . esc_html( $item->page ) . '</a>';
		}
		return esc_html( $item->page );
	}

	/**
	 * Position change: the 28 days before against the last 28 days.
	 *
	 * @param object $item Keyword record.
	 */
	protected function column_change( $item ) {
		if ( null === $item->pos28 || null === $item->pos_prev ) {
			return insightweb_missing( 'not_yet' );
		}
		$d = round( (float) $item->pos_prev - (float) $item->pos28, 1 );
		if ( abs( $d ) < 0.1 ) {
			return '0';
		}
		/* translators: %s: positions gained or lost. */
		$text = $d > 0 ? sprintf( __( 'up %s', 'insightweb' ), number_format_i18n( $d, 1 ) ) : sprintf( __( 'down %s', 'insightweb' ), number_format_i18n( -$d, 1 ) );
		return '<span class="dashicons dashicons-arrow-' . ( $d > 0 ? 'up' : 'down' ) . '-alt" aria-hidden="true"></span> ' . esc_html( $text );
	}

	/**
	 * Latest live Google check.
	 *
	 * @param object $item Keyword record.
	 */
	protected function column_live( $item ) {
		if ( '' === $item->live_txt && null === $item->live_pos ) {
			return insightweb_missing( 'not_yet' );
		}
		$pos = null !== $item->live_pos ? insightweb_rank_pill( (float) $item->live_pos, '#', 0 ) : esc_html( $item->live_txt );
		return $pos . ( $item->live_date ? '<br><span class="description">' . esc_html( mysql2date( 'j M Y', $item->live_date ) ) . '</span>' : '' );
	}

	/**
	 * Suggested action.
	 *
	 * @param object $item Keyword record.
	 */
	protected function column_action( $item ) {
		$label = insightweb_si_actions()[ $item->action ] ?? '';
		if ( ! empty( $item->dismissed ) ) { // Decided: the suggestion no longer shows as open; the decision and its reason stay visible.
			$d    = $item->decision ?? null;
			$why  = insightweb_kw_disposition_reasons()[ (string) ( $item->disposition_reason ?? '' ) ] ?? '';
			$note = (string) ( $item->disposition_note ?? '' );
			$out  = insightweb_pill( 'neutral', __( 'Decided, no action', 'insightweb' ), 'check', 'sm' );
			if ( '' !== $why ) {
				$out .= '<br><span class="description">' . esc_html( '' === $note ? $why : $why . ': ' . $note ) . '</span>';
				if ( ! empty( $item->disposition_at ) ) {
					$out .= '<br><span class="description">' . esc_html( mysql2date( 'j M Y', (string) $item->disposition_at ) ) . '</span>';
				}
			} elseif ( $d ) {
				$out .= '<br><span class="description">' . esc_html( (string) $d->txt ) . '</span><br><span class="description">' . esc_html( mysql2date( 'j M Y', (string) $d->d ) ) . '</span>';
			} else {
				$out .= '<br><span class="description">' . esc_html__( 'Decided before reasons were kept', 'insightweb' ) . '</span>';
			}
			if ( '' !== $label ) {
				/* translators: %s: the suggestion that was decided. */
				$out .= '<br><span class="description">' . esc_html( sprintf( __( 'Was: %s', 'insightweb' ), $label ) ) . '</span>';
			}
			return $out;
		}
		return esc_html( $label );
	}

	/**
	 * The keyword score (0–100) from the score store, or an en dash when it has not been scored yet.
	 *
	 * @param object $item Keyword record (joined with the score store).
	 */
	protected function column_score( $item ) {
		if ( ! empty( $item->aggregate ) || ! isset( $item->iw_score ) || null === $item->iw_score ) {
			return insightweb_missing( 'not_yet' );
		}
		if ( 'not_enough_data' === (string) ( $item->iw_kr_status ?? '' ) ) { // No score yet, not a score of 0: not enough data to rank it.
			return '<span class="insightweb-score insightweb-score--none" title="' . esc_attr__( 'Not enough data to score this keyword yet.', 'insightweb' ) . '">' . esc_html__( 'Not enough data', 'insightweb' ) . '</span>';
		}
		$score = max( 0, min( 100, (int) $item->iw_score ) );
		$floor = insightweb_si_score_floor();
		$band  = $score >= $floor ? 'hi' : ( $score >= (int) round( $floor / 2 ) ? 'mid' : 'lo' );
		if ( '' !== (string) ( $item->iw_kr_status ?? '' ) && function_exists( 'insightweb_si_kr_eligible' ) ) {
			// Keyword Rank F3: "worth acting on" is the one eligibility rule (unrounded score at or above the floor), never the rounded score.
			$kr = insightweb_si_kr_from_columns(
				array(
					'score'       => $item->iw_score,
					'kr_status'   => $item->iw_kr_status,
					'kr_num'      => $item->iw_kr_num ?? null,
					'kr_den'      => $item->iw_kr_den ?? null,
					'kr_coverage' => $item->iw_kr_coverage ?? null,
				),
				$floor
			);
			if ( 'hi' === $band && ! insightweb_si_kr_eligible( $kr ) ) {
				$band = 'mid'; // 54.6 is shown as 55 but is below the floor: some potential, not worth acting on.
			}
		}
		$names = array(
			'hi'  => __( 'Worth acting on', 'insightweb' ),
			'mid' => __( 'Some potential', 'insightweb' ),
			'lo'  => __( 'Low', 'insightweb' ),
		);
		/* translators: 1: score 0-100, 2: what that band means, 3: the score at which a keyword is worth acting on. */
		$title = sprintf( __( 'Score %1$d of 100: %2$s (worth acting on from %3$d).', 'insightweb' ), $score, $names[ $band ], $floor );
		if ( '' === (string) ( $item->iw_kr_status ?? '' ) ) { // Not re-scored by the Keyword Rank model yet (the first daily update after the upgrade rewrites them one by one).
			$title .= ' ' . __( 'Scored by the earlier method; the next daily update re-scores it.', 'insightweb' );
		}
		return '<span class="insightweb-score insightweb-score--' . esc_attr( $band ) . '" title="' . esc_attr( $title ) . '">' . insightweb_ring( $score, $title, 'insightweb-ring--' . $band, esc_html( number_format_i18n( $score ) ) ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}

	/**
	 * The cohort, by its spec name (Top 3, Page 1, Striking distance, Far, Gap). The code (KR-C1 to KR-C5) is only in a data
	 * attribute, never in the text a site owner reads. A row the model has not given a cohort reads "Not yet" (DECISIONS 3b).
	 *
	 * @param object $item Keyword record (joined with the score store).
	 */
	protected function column_cohort( $item ) {
		if ( ! empty( $item->aggregate ) ) {
			return insightweb_missing( 'not_applicable' );
		}
		$cohort = (string) ( $item->iw_kr_cohort ?? '' );
		if ( '' === $cohort ) {
			return insightweb_missing( 'not_yet' );
		}
		return '<span data-cohort="' . esc_attr( $cohort ) . '">' . esc_html( insightweb_si_kr_cohort_name( $cohort ) ) . '</span>';
	}

	/**
	 * The coverage: the share of the weight of the signals that apply to the cohort that has data, as text. "Not yet" when not
	 * known (DECISIONS 3b). The hint says what the figure is of; the number is not changed by it.
	 *
	 * @param object $item Keyword record (joined with the score store).
	 */
	protected function column_coverage( $item ) {
		if ( ! empty( $item->aggregate ) ) {
			return insightweb_missing( 'not_applicable' );
		}
		if ( ! isset( $item->iw_kr_coverage ) || null === $item->iw_kr_coverage ) {
			return insightweb_missing( 'not_yet' );
		}
		$hint = __( 'Share of the weight of the signals that apply to this cohort that has data. A Gap keyword is scored on demand and momentum only, so 100% means both have data.', 'insightweb' );
		return '<span title="' . esc_attr( $hint ) . '">' . esc_html( insightweb_si_kr_coverage_text( (float) $item->iw_kr_coverage ) ) . '</span>';
	}

	/**
	 * The recommended-use labels (one or more), and the focus-keyphrase-health flag when there is one.
	 *
	 * @param object $item Keyword record (joined with the score store).
	 */
	protected function column_recommended( $item ) {
		if ( ! empty( $item->aggregate ) ) {
			return '';
		}
		$labels = insightweb_si_use_labels();
		$out    = array();
		foreach ( array_filter( explode( ',', (string) ( $item->iw_recommended ?? '' ) ) ) as $key ) {
			$out[] = esc_html( $labels[ $key ] ?? $key );
		}
		$html  = $out ? implode( '<br>', $out ) : insightweb_missing( 'none' );
		$flags = insightweb_si_flag_labels();
		$fh    = (string) ( $item->iw_focus_health ?? '' );
		if ( '' !== $fh ) {
			$html .= '<br><span class="post-state">' . esc_html( $flags[ $fh ] ?? $fh ) . '</span>';
		}
		$of = (string) ( $item->iw_owner_flag ?? '' );
		if ( '' !== $of ) {
			$html .= '<br><span class="post-state">' . esc_html( $flags[ $of ] ?? $of ) . '</span>';
			$owner = (string) ( $item->iw_owner_path ?? '' );
			if ( '' !== $owner ) {
				/* translators: %s: the page path that should own the keyword. */
				$html .= '<br><span class="description">' . esc_html( sprintf( __( 'Owner: %s', 'insightweb' ), $owner ) ) . '</span>';
			}
		}
		return $html;
	}

	/**
	 * Numeric columns.
	 *
	 * @param object $item Keyword record.
	 * @param string $col  Column key.
	 */
	protected function column_default( $item, $col ) {
		switch ( $col ) {
			case 'impr28':
			case 'clicks28':
				return esc_html( number_format_i18n( (int) $item->$col ) );
			case 'pos28':
				if ( null === $item->pos28 ) {
					return insightweb_missing( 'not_yet' );
				}
				$thin = function_exists( 'insightweb_si_thin' ) && insightweb_si_thin( (int) ( $item->impr28 ?? 0 ) );
				return insightweb_rank_pill( (float) $item->pos28 ) . ( $thin ? ' <span class="insightweb-help" title="' . esc_attr__( 'Fewer impressions than the quick-win minimum: this position says little.', 'insightweb' ) . '">' . esc_html__( 'too few impressions', 'insightweb' ) . '</span>' : '' );
			case 'trends':
				// A dash per row; the one run-level notice above the list says when Trends refused (observations, item 7b).
				return null === $item->trends ? insightweb_missing( 'not_yet' ) : esc_html( number_format_i18n( (int) $item->trends ) );
			case 'ubersuggest':
			case 'vidiq':
			case 'openseo':
				$f = $item->tools[ $col ] ?? null;
				if ( ! $f ) {
					return insightweb_missing( 'not_yet' );
				}
				/* translators: %s: searches a month. */
				$line = esc_html( sprintf( __( '%s a month', 'insightweb' ), number_format_i18n( (float) $f->value ) ) );
				return $line . ( '' !== (string) $f->txt ? '<br><span class="description">' . esc_html( (string) $f->txt ) . '</span>' : '' );
			case 'openseo_pos':
				$f = $item->oseo_pos ?? null;
				if ( ! $f ) {
					return insightweb_missing( 'not_yet' );
				}
				$pos = null !== $f->value ? '#' . number_format_i18n( (float) $f->value ) : (string) $f->txt;
				return esc_html( $pos ) . '<br><span class="description">' . esc_html( mysql2date( 'j M Y', $f->d ) ) . '</span>';
			case 'bing':
				if ( isset( $item->bing ) ) {
					return esc_html( number_format_i18n( (int) $item->bing ) );
				}
				// No figure: say why, not a bare dash (observations, item 7c). The reason is in the tooltip.
				$problem = function_exists( 'insightweb_si_run_problem' ) ? insightweb_si_run_problem( 'bing_kw' ) : '';
				$refused = (bool) preg_match( '/\b(429|403)\b/', $problem ); // The run's message carries the HTTP status when Bing refuses.
				$why     = insightweb_si_bing_blank( function_exists( 'insightweb_si_bing_on' ) && insightweb_si_bing_on(), $refused, $problem );
				$labels  = array(
					'off'     => array( __( 'Bing off', 'insightweb' ), __( 'Bing Webmaster is not connected: connect it under Settings → Connections.', 'insightweb' ) ),
					'refused' => array( __( 'Bing refused', 'insightweb' ), __( 'Bing refused the last request (HTTP 429 or 403), so there is no figure.', 'insightweb' ) ),
					'failed'  => array( __( 'Bing run failed', 'insightweb' ), $problem ),
					'none'    => array( __( 'No Bing data', 'insightweb' ), __( 'Bing has no figure for this keyword in the last 90 days.', 'insightweb' ) ),
				);
				return '<span class="description" title="' . esc_attr( $labels[ $why ][1] ) . '">' . esc_html( $labels[ $why ][0] ) . '</span>';
			case 'volume':
				$v     = $item->volume ?? null;
				$lines = array();
				foreach ( array( 'kp' => 'KP', 'glimpse' => 'Glimpse' ) as $src => $name ) {
					if ( isset( $v[ $src ] ) ) {
						$lines[] = esc_html( ( '' !== $v[ $src ]->txt ? $v[ $src ]->txt : number_format_i18n( (float) $v[ $src ]->value ) ) . ' (' . $name . ')' );
					}
				}
				if ( isset( $item->bing_vol ) ) {
					/* translators: %s: searches a week. */
					$lines[] = esc_html( sprintf( __( '%s a week (Bing)', 'insightweb' ), number_format_i18n( (int) round( $item->bing_vol ) ) ) );
				}
				// Said in words, so a missing figure is not read as a zero (observations, item 8).
				return $lines ? implode( '<br>', $lines ) : '<span class="description">' . esc_html__( 'No volume figure', 'insightweb' ) . '</span>';
			case 'topic':
				return '' === $item->topic ? insightweb_missing( 'none' ) : esc_html( $item->topic );
		}
		return '';
	}
}

