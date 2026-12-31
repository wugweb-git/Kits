<?php
/**
 * The Rising page: the tab, its screen options, the list, and the add and paste forms (the data and the paste handler are in includes/functions/rising.php).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The Add term form on the Rising tab (12 Nov 2026): one term seen by a person, stored like any rising term. */
function insightweb_rising_add_form(): void {
	$today = ( new DateTimeImmutable( 'today', wp_timezone() ) )->format( 'Y-m-d' );
	echo '<h2>' . esc_html__( 'Add term', 'insightweb' ) . '</h2>';
	echo '<p>' . esc_html__( 'A term you saw rising on X, Instagram or elsewhere. It shows in the list above as New, under the source you pick.', 'insightweb' ) . '</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="insightweb_rising_add">';
	wp_nonce_field( 'insightweb_rising_add' );
	echo '<div class="insightweb-card">';
	echo insightweb_field( 'insightweb-add-term', __( 'Term', 'insightweb' ), '<input type="text" id="insightweb-add-term" name="term" maxlength="255" required>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	$where = '<select id="insightweb-add-where" name="where">';
	foreach ( insightweb_si_rising_add_where() as $k => $label ) {
		$where .= '<option value="' . esc_attr( $k ) . '">' . esc_html( ucfirst( $label ) ) . '</option>';
	}
	echo insightweb_field( 'insightweb-add-where', __( 'Seen on', 'insightweb' ), $where . '</select>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo insightweb_field( 'insightweb-add-label', __( 'Source label', 'insightweb' ), '<input type="text" id="insightweb-add-label" name="label" maxlength="60" placeholder="' . esc_attr__( 'X scan', 'insightweb' ) . '">', __( 'How it was found, such as X scan or Instagram scan.', 'insightweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo insightweb_field( 'insightweb-add-note', __( 'Note', 'insightweb' ), '<input type="text" id="insightweb-add-note" name="note" maxlength="160">', __( 'Why it matters, or the link it was seen at. Never personal data.', 'insightweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo insightweb_field( 'insightweb-add-day', __( 'Date seen', 'insightweb' ), '<input type="date" id="insightweb-add-day" name="day" value="' . esc_attr( $today ) . '" max="' . esc_attr( $today ) . '">' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</div>';
	echo '<p class="insightweb-actions">' . insightweb_submit( __( 'Add term', 'insightweb' ), 'add', '', 'submit' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form>';
}

/*
 * The Rising tab.
 */

add_filter( 'insightweb_si_tabs', fn( $tabs ) => array( 'rising' => __( 'Trending', 'insightweb' ) ) + (array) $tabs );

add_filter(
	'set_screen_option_insightweb_rising_per_page',
	function ( $keep, $option, $value ) {
		return max( 10, min( 500, (int) $value ) );
	},
	10,
	3
);

/** Before output: screen options, and the owner's Noted / Dismiss / New (then redirect). */
function insightweb_rising_load(): void {
	require_once __DIR__ . '/../tables/class-insightweb-rising-table.php'; // before Screen Options list the table's columns
	add_screen_option(
		'per_page',
		array(
			'label'   => __( 'Terms per page', 'insightweb' ),
			'default' => 50,
			'option'  => 'insightweb_rising_per_page',
		)
	);
	$action = '';
	foreach ( array( 'insightweb_rising', 'action', 'action2' ) as $field ) {
		$v = isset( $_REQUEST[ $field ] ) ? sanitize_key( wp_unslash( $_REQUEST[ $field ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- checked below before any change.
		if ( in_array( $v, array( 'noted', 'dismissed', 'new' ), true ) ) {
			$action = $v;
			break;
		}
	}
	if ( ! $action ) {
		return;
	}
	check_admin_referer( 'bulk-rising' );
	if ( ! current_user_can( insightweb_si_cap() ) ) {
		wp_die( esc_html__( 'Not allowed.', 'insightweb' ), 403 );
	}
	$ids = array_filter( array_map( 'intval', (array) wp_unslash( $_REQUEST['rising_id'] ?? array() ) ) );
	if ( $ids ) {
		global $wpdb;
		$t  = insightweb_si_table( 'rising' );
		$in = implode( ',', array_map( 'intval', $ids ) );
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET status = %s WHERE id IN ({$in})", $t, $action ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integers.
	}
	$back = remove_query_arg( array( 'insightweb_rising', 'rising_id', '_wpnonce', '_wp_http_referer', 'action', 'action2', 'marked', 'pasted' ), wp_get_referer() ? wp_get_referer() : insightweb_si_url( 'rising' ) );
	wp_safe_redirect( add_query_arg( 'marked', $ids ? count( $ids ) : 0, $back ) );
	exit;
}

add_action( 'insightweb_si_load_tab_rising', 'insightweb_rising_load' );

/** The Rising tab: what it shows, the list, then the paste form. */
function insightweb_page_rising(): void {
	require_once __DIR__ . '/../tables/class-insightweb-rising-table.php';
	// phpcs:disable WordPress.Security.NonceVerification -- messages only.
	if ( isset( $_GET['market_saved'] ) ) {
		wp_admin_notice( esc_html__( 'Trending market saved.', 'insightweb' ), array( 'type' => 'success', 'additional_classes' => array( 'inline' ) ) );
	}
	if ( isset( $_GET['marked'] ) ) {
		$n = absint( wp_unslash( $_GET['marked'] ) );
		wp_admin_notice( esc_html( $n ? __( 'Saved.', 'insightweb' ) : __( 'No term was selected, so nothing changed.', 'insightweb' ) ), array( 'type' => $n ? 'success' : 'warning', 'additional_classes' => array( 'inline' ) ) );
	}
	if ( isset( $_GET['pasted'] ) ) {
		/* translators: 1: lines stored, 2: lines skipped. */
		wp_admin_notice( esc_html( sprintf( __( 'Pasted: %1$d lines stored, %2$d skipped.', 'insightweb' ), absint( wp_unslash( $_GET['pasted'] ) ), absint( wp_unslash( $_GET['skipped'] ?? 0 ) ) ) ), array( 'type' => 'success', 'additional_classes' => array( 'inline' ) ) );
	}
	if ( isset( $_GET['added'] ) ) {
		$msg = 'updated' === sanitize_key( wp_unslash( $_GET['added'] ) ) ? __( 'Term added to the one already in the list (its source and dates updated).', 'insightweb' ) : __( 'Term added: it shows under New.', 'insightweb' );
		wp_admin_notice( esc_html( $msg ), array( 'type' => 'success', 'additional_classes' => array( 'inline' ) ) );
	}
	if ( isset( $_GET['not_added'] ) ) {
		$why = array(
			'day'         => __( 'the date seen must be today or within the last 400 days', 'insightweb' ),
			'where'       => __( 'pick where it was seen', 'insightweb' ),
			'empty'       => __( 'the term is empty or longer than 255 characters', 'insightweb' ),
		);
		$key = sanitize_key( wp_unslash( $_GET['not_added'] ) );
		/* translators: %s: the reason. */
		wp_admin_notice( esc_html( sprintf( __( 'Term not added: %s.', 'insightweb' ), $why[ $key ] ?? __( 'it could not be stored', 'insightweb' ) ) ), array( 'type' => 'warning', 'additional_classes' => array( 'inline' ) ) );
	}
	// phpcs:enable
	echo '<p>' . esc_html__( 'Trending terms from free sources: Trends trending now, Wikipedia pageviews and news counts (GDELT) daily; Google autocomplete and Trends rising related searches weekly.', 'insightweb' ) . '</p>';
	echo '<p>' . esc_html__( 'Growth is how many times the usual level (a dash when the source gives no ratio). Nothing here changes Rank Math: mark each term Noted or Dismissed.', 'insightweb' ) . '</p>';
	$table = new InsightWeb_SI_Rising_Table();
	$table->prepare_items();
	$table->views();
	echo '<form method="get"><input type="hidden" name="page" value="' . esc_attr( INSIGHTWEB_SI_SLUG ) . '"><input type="hidden" name="tab" value="rising">';
	$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- navigation only.
	if ( $view ) {
		echo '<input type="hidden" name="view" value="' . esc_attr( $view ) . '">';
	}
	insightweb_table_toolbar( $table, __( 'Search terms', 'insightweb' ), 'insightweb-rising', array( 'source' ) );
	echo '</form>';
	insightweb_si_rising_drops_section();
	insightweb_rising_market_form();
	insightweb_rising_add_form();
	insightweb_rising_paste_form();
}

/** Market selector form for Trending terms (Bug 27): country and language override for Google Trends, News & autocomplete. */
function insightweb_rising_market_form(): void {
	$m = insightweb_si_rising_market();
	echo '<h2>' . esc_html__( 'Market', 'insightweb' ) . '</h2>';
	/* translators: 1: country code, 2: language code, 3: Google Trends hl code. */
	echo '<p>' . esc_html( sprintf( __( 'Country and language used for Google Trends, Google News and autocomplete (active: %1$s / %2$s, %3$s). Leave blank to follow the site locale.', 'insightweb' ), $m['country'], $m['language'], $m['hl'] ) ) . '</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="insightweb_rising_market">';
	wp_nonce_field( 'insightweb_rising_market' );
	echo '<div class="insightweb-card">';
	echo insightweb_field( 'insightweb-market-country', __( 'Country code', 'insightweb' ), '<input type="text" id="insightweb-market-country" name="country" maxlength="6" value="' . esc_attr( $m['country'] ) . '" placeholder="US">', __( 'Two-letter ISO country code (for example US, GB, IN, or US-CA).', 'insightweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo insightweb_field( 'insightweb-market-language', __( 'Language code', 'insightweb' ), '<input type="text" id="insightweb-market-language" name="language" maxlength="3" value="' . esc_attr( $m['language'] ) . '" placeholder="en">', __( 'Two- or three-letter language code (for example en, es, de, fr, hi).', 'insightweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</div>';
	echo '<p class="insightweb-actions">' . insightweb_submit( __( 'Save market', 'insightweb' ), 'save', '', 'submit' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form>';
}

add_action( 'insightweb_si_tab_rising', 'insightweb_page_rising' );

/** The paste form: Trends figures when the worker was refused (plan §5.3 fallback), and topics read elsewhere. */
function insightweb_rising_paste_form(): void {
	echo '<h2>' . esc_html__( 'Paste Trends figures or topics read elsewhere', 'insightweb' ) . '</h2>';
	echo '<p>' . esc_html__( 'When Google Trends refuses the worker (the notice above says so), copy the figures from trends.google.com (for your site\'s country) and paste them here, one per line: the search, a comma, then the figure.', 'insightweb' ) . '</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="insightweb_rising_paste">';
	wp_nonce_field( 'insightweb_rising_paste' );
	echo '<div class="insightweb-card">';
	$kinds  = '<fieldset class="insightweb-choices insightweb-choices--aligned" aria-labelledby="insightweb-paste-kind-label"><label><input type="radio" name="kind" value="related" checked> ' . esc_html__( 'Rising related searches: the search, then its rise (+250% or Breakout)', 'insightweb' ) . '</label>';
	$kinds .= '<label><input type="radio" name="kind" value="interest"> ' . esc_html__( 'Interest over 12 months: the keyword, then its average with the anchor topic in the same comparison scaled to 100', 'insightweb' ) . '</label>';
	foreach ( insightweb_si_rising_paste_kinds() as $key => $label ) {
		/* translators: %s: where it was read, such as X or Google News. */
		$kinds .= '<label><input type="radio" name="kind" value="' . esc_attr( $key ) . '"> ' . esc_html( sprintf( __( 'Read on %s: the topic, then the link it was read at (never Trends figures)', 'insightweb' ), $label ) ) . '</label>';
	}
	echo insightweb_field( '', __( 'What it is', 'insightweb' ), $kinds . '</fieldset>', '', 'insightweb-paste-kind-label' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo insightweb_field( 'insightweb-paste-day', __( 'Day read', 'insightweb' ), '<input type="date" id="insightweb-paste-day" name="day" value="' . esc_attr( ( new DateTimeImmutable( 'today', wp_timezone() ) )->format( 'Y-m-d' ) ) . '">', __( 'For the X, Google News, Instagram, Facebook and other lines.', 'insightweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo insightweb_field( 'insightweb-paste', __( 'Lines', 'insightweb' ), '<textarea id="insightweb-paste" name="lines" rows="8" placeholder="' . str_replace( "\n", '&#10;', esc_attr( (string) apply_filters( 'insightweb_si_paste_placeholder', "first keyword, +140%\nfirst keyword, https://x.com/…" ) ) ) . '"></textarea>', __( 'Interest lines are stored only for searches that are keyword records already.', 'insightweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</div>';
	echo '<p class="insightweb-actions">' . insightweb_submit( __( 'Store the figures', 'insightweb' ), 'save', '', 'submit' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form>';
}
