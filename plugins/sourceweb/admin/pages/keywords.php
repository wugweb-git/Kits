<?php
/**
 * The Keywords tab (admin.php?page=sourceweb-sourcing&tab=keywords): the keyword check's switches, the words (the lists,
 * or SourceWeb's own keyword table once the lists were moved into it), the Press settings and the coverage watches.
 *
 * What it edits goes through the same functions as the REST routes. The helpers (addresses, notices, the guard,
 * lists) are in admin/page-helpers.php.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ============================== Keywords ============================== */

/** The keyword lists: key => label. */
function sourceweb_scr_kw_list_defs(): array {
	return array(
		'strong'  => __( 'Include', 'sourceweb' ),
		'context' => __( 'Context', 'sourceweb' ),
		'exclude' => __( 'Exclude', 'sourceweb' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- needed here and bounded; see the surrounding code.
	);
}

/** Whether SourceWeb's own keyword table is the live store. */
function sourceweb_scr_kw_table(): bool {
	return function_exists( 'sourceweb_sourcing_kw_on' ) && sourceweb_sourcing_kw_on();
}

/**
 * Keywords: the keyword check's switches, the words (the lists, or the keyword table once the lists were moved into it),
 * the Press settings and a headline test.
 */
function sourceweb_page_keywords(): void {
	$table = sourceweb_scr_kw_table();
	$rel   = sourceweb_relevance();
	$cfg   = (array) sourceweb_sources_config();

	echo '<p>' . esc_html__( 'The words the workers and this site use to decide whether an item is about your subject. An item is kept when it has an Include word (and a Context word, when that list has words) and no Exclude word. Exclude words always apply.', 'sourceweb' ) . '</p>';

	echo '<h2>' . esc_html__( 'The check', 'sourceweb' ) . '</h2>';
	sourceweb_scr_form( 'sourceweb_scr_kw_switches' );
	echo '<table class="form-table" role="presentation"><tbody>';
	echo '<tr><th scope="row">' . esc_html__( 'Keyword check', 'sourceweb' ) . '</th><td><label><input type="checkbox" name="enabled" value="1"' . checked( ! empty( $rel['enabled'] ), true, false ) . '> ' . esc_html__( 'Refuse items that fail the check (off: every item arrives, except those with an Exclude word)', 'sourceweb' ) . '</label></td></tr>';
	echo '<tr><th scope="row">' . esc_html__( 'Aggregators', 'sourceweb' ) . '</th><td><label><input type="checkbox" name="gnews_allow_only" value="1"' . checked( ! empty( $rel['gnews_allow_only'] ), true, false ) . '> ' . esc_html__( 'From aggregator feeds (Google News and the like) accept only publishers marked Allowed (Rules → Domain trust)', 'sourceweb' ) . '</label></td></tr>';
	echo '</tbody></table>';
	sourceweb_scr_submit( __( 'Save the check', 'sourceweb' ), 'save', '' );
	echo '</form>';

	echo '<h2>' . esc_html__( 'Keywords', 'sourceweb' ) . '</h2>';
	if ( $table ) {
		sourceweb_section_keywords_table();
	} else {
		sourceweb_section_keywords_lists( $rel );
	}

	sourceweb_section_keywords_coverage( $table );

	echo '<h2>' . esc_html__( 'Test a headline', 'sourceweb' ) . '</h2>';
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a read-only test: nothing is saved.
	$text = isset( $_GET['sw_test'] ) ? sanitize_text_field( wp_unslash( $_GET['sw_test'] ) ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '">';
	foreach ( sourceweb_scr_args( 'keywords' ) as $k => $v ) {
		echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
	}
	echo '<p><label for="sw_test" class="screen-reader-text">' . esc_html__( 'A headline', 'sourceweb' ) . '</label><input type="text" id="sw_test" name="sw_test" class="large-text" value="' . esc_attr( $text ) . '" placeholder="' . esc_attr__( 'Paste a headline', 'sourceweb' ) . '"></p>';
	sourceweb_scr_submit( __( 'Test', 'sourceweb' ), 'test', '' );
	echo '</form>';
	if ( '' !== $text ) {
		$v = sourceweb_relevance_verdict( $text );
		echo '<p><strong>' . esc_html( $v[0] ? __( 'Kept', 'sourceweb' ) : __( 'Refused', 'sourceweb' ) ) . '</strong>: ' . esc_html( (string) $v[1] ) . '</p>';
	}

	echo '<h2>' . esc_html__( 'Search suggestions', 'sourceweb' ) . '</h2>';
	sourceweb_scr_limit( __( 'Suggested keywords come from other plugins that send them to SourceWeb. They are not shown here: this screen has no search data of its own.', 'sourceweb' ) );
}

/**
 * The lists as text areas (the keyword table is not there).
 *
 * @param array $rel The relevance option.
 */
function sourceweb_section_keywords_lists( array $rel ): void {
	if ( function_exists( 'sourceweb_sourcing_phase' ) && sourceweb_sourcing_phase() >= 2 ) {
		sourceweb_scr_limit( __( 'These lists were moved to the keyword table, which is not ready on this site, so the saved lists below are what is used.', 'sourceweb' ) );
	}
	sourceweb_scr_form( 'sourceweb_scr_kw_lists' );
	echo '<table class="form-table" role="presentation"><tbody>';
	$help = array(
		'strong'  => __( 'Keeps an item (with a Context word, when that list has words). Each English one is also searched on Google News every run.', 'sourceweb' ),
		'context' => __( 'When this list has words, an item needs one of them as well as an Include word.', 'sourceweb' ),
		'exclude' => __( 'Drops an item, whatever else it has.', 'sourceweb' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- needed here and bounded; see the surrounding code.
	);
	foreach ( sourceweb_scr_kw_list_defs() as $k => $label ) {
		echo '<tr><th scope="row"><label for="sw_kw_' . esc_attr( $k ) . '">' . esc_html( $label ) . '</label></th><td><textarea id="sw_kw_' . esc_attr( $k ) . '" name="' . esc_attr( $k ) . '" rows="5" class="large-text code">' . esc_textarea( implode( "\n", array_map( 'strval', (array) ( $rel[ $k ] ?? array() ) ) ) ) . '</textarea><p class="sourceweb-meta">' . esc_html( $help[ $k ] ) . ' ' . esc_html__( 'One word or phrase per line; a trailing * matches a prefix.', 'sourceweb' ) . '</p></td></tr>';
	}
	echo '</tbody></table>';
	sourceweb_scr_submit( __( 'Save keywords', 'sourceweb' ), 'save' );
	echo '</form>';
}

/** The keyword table's list (SourceWeb's own table). */
function sourceweb_section_keywords_table(): void {
	$q          = sourceweb_scr_query();
	$res        = sourceweb_scr_data( 'sourceweb_rest_keywords', $q );
	$res['rows'] = (array) ( $res['rows'] ?? array() );
	sourceweb_scr_list(
		'keywords',
		$res,
		array(
			'title' => array( __( 'Keyword', 'sourceweb' ), true, static fn( $r ) => esc_html( (string) $r['title'] ) ),
			'roles' => array( __( 'Roles', 'sourceweb' ), false, static fn( $r ) => esc_html( (string) $r['rolesText'] ) ),
			'cats'  => array( __( 'Categories', 'sourceweb' ), false, static fn( $r ) => esc_html( implode( ', ', array_map( static fn( $c ) => (string) $c['name'], (array) $r['categories'] ) ) ) ),
			'spell' => array( __( 'Other spellings', 'sourceweb' ), false, static fn( $r ) => esc_html( (string) $r['spellings'] ) ),
			'items' => array( __( 'Last 30 days', 'sourceweb' ), true, static fn( $r ) => esc_html( (string) $r['items'] ) ),
			'del'   => array(
				__( 'Actions', 'sourceweb' ),
				false,
				static function ( $r ) {
					ob_start();
					sourceweb_scr_form( 'sourceweb_scr_kw_remove', array( 'id' => (int) $r['id'] ), 'sourceweb-inline' );
					echo sourceweb_btn( __( 'Remove', 'sourceweb' ), 'delete', array( 'type' => 'submit', 'size' => 'sm', 'variant' => 'danger', 'attrs' => ' data-sourceweb-confirm="' . esc_attr__( 'Remove this keyword from sourcing? The record stays in the table.', 'sourceweb' ) . '"' ) ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
					return (string) ob_get_clean();
				},
			),
		),
		$q,
		__( 'Search keywords', 'sourceweb' ),
		__( 'No keywords yet. Add one below.', 'sourceweb' )
	);
	echo '<h3>' . esc_html__( 'Add a keyword', 'sourceweb' ) . '</h3>';
	sourceweb_scr_form( 'sourceweb_scr_kw_add' );
	echo '<table class="form-table" role="presentation"><tbody>';
	echo '<tr><th scope="row"><label for="sw_kw_label">' . esc_html__( 'Keyword', 'sourceweb' ) . '</label></th><td><input type="text" id="sw_kw_label" name="label" class="regular-text" required></td></tr>';
	echo '<tr><th scope="row">' . esc_html__( 'Roles', 'sourceweb' ) . '</th><td>';
	foreach ( sourceweb_sourcing_kw_roles() as $bit => $label ) {
		echo sourceweb_check( 'roles[]', $label, false, (string) $bit, (string) ( sourceweb_sourcing_kw_role_help()[ $bit ] ?? '' ), 'sw_role_' . (int) $bit ) . '<br>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	echo '</td></tr>';
	echo '</tbody></table>';
	sourceweb_scr_submit( __( 'Add keyword', 'sourceweb' ), 'add' );
	echo '</form>';
}

add_action( 'admin_post_sourceweb_scr_kw_switches', 'sourceweb_scr_handle_kw_switches' );
add_action( 'admin_post_sourceweb_scr_kw_lists', 'sourceweb_scr_handle_kw_lists' );
add_action( 'admin_post_sourceweb_scr_kw_press', 'sourceweb_scr_handle_kw_press' );
add_action( 'admin_post_sourceweb_scr_kw_add', 'sourceweb_scr_handle_kw_add' );
add_action( 'admin_post_sourceweb_scr_kw_remove', 'sourceweb_scr_handle_kw_remove' );

/**
 * Save the two switches.
 *
 * @param bool $enabled          Keyword check on.
 * @param bool $gnews_allow_only Aggregators: allowed publishers only.
 * @return bool Whether anything changed.
 */
function sourceweb_scr_kw_switches_save( bool $enabled, bool $gnews_allow_only ): bool {
	$rel  = sourceweb_relevance();
	$what = array();
	if ( ! empty( $rel['enabled'] ) !== $enabled ) {
		$what[] = 'keyword check ' . ( $enabled ? 'on' : 'off' );
	}
	if ( ! empty( $rel['gnews_allow_only'] ) !== $gnews_allow_only ) {
		$what[] = 'aggregators allowed-only ' . ( $gnews_allow_only ? 'on' : 'off' );
	}
	if ( ! $what ) {
		return false;
	}
	$rel['enabled']          = $enabled;
	$rel['gnews_allow_only'] = $gnews_allow_only;
	update_option( SOURCEWEB_REL_OPTION, $rel );
	sourceweb_src_log( 'keywords', implode( ' · ', $what ) );
	return true;
}

/** The two switches. */
function sourceweb_scr_handle_kw_switches(): void {
	sourceweb_scr_guard( 'sourceweb_scr_kw_switches', sourceweb_scr_cap() );
	$changed = sourceweb_scr_kw_switches_save( '' !== sourceweb_scr_post_text( 'enabled' ), '' !== sourceweb_scr_post_text( 'gnews_allow_only' ) );
	sourceweb_scr_back( 'keywords', $changed ? 'success' : 'info', $changed ? __( 'Saved. The workers use this from their next run.', 'sourceweb' ) : __( 'Nothing changed.', 'sourceweb' ) );
}

/**
 * Save the lists. A list whose words did not change is left as it is.
 *
 * @param array $in key (strong, context, exclude) => text, one word per line.
 * @return string[] The labels of the lists that changed.
 */
function sourceweb_scr_kw_lists_save( array $in ): array {
	$rel     = sourceweb_relevance();
	$changed = array();
	$log     = array();
	foreach ( sourceweb_scr_kw_list_defs() as $k => $label ) {
		if ( ! array_key_exists( $k, $in ) ) {
			continue;
		}
		$new = sourceweb_sourcing_lines( $in[ $k ] );
		$old = array_values( array_map( 'strval', (array) ( $rel[ $k ] ?? array() ) ) );
		if ( $new === $old ) {
			continue;
		}
		$rel[ $k ] = $new;
		$changed[] = $label;
		$diff      = sourceweb_src_diff( $label, $old, $new );
		$log[]     = array( 'keywords', '' !== $diff ? $diff : $label . ': reordered', $old, $new );
	}
	if ( $changed ) {
		update_option( SOURCEWEB_REL_OPTION, $rel );
		sourceweb_src_log_many( $log );
	}
	return $changed;
}

/** The lists. */
function sourceweb_scr_handle_kw_lists(): void {
	sourceweb_scr_guard( 'sourceweb_scr_kw_lists', sourceweb_scr_cap() );
	if ( sourceweb_scr_kw_table() ) {
		sourceweb_scr_back( 'keywords', 'error', __( 'The keyword table is in use: change keywords there, not in the lists.', 'sourceweb' ) );
	}
	$in = array();
	foreach ( array_keys( sourceweb_scr_kw_list_defs() ) as $k ) {
		$in[ $k ] = sourceweb_scr_post_lines( $k );
	}
	$changed = sourceweb_scr_kw_lists_save( $in );
	/* translators: %s: the lists that changed. */
	sourceweb_scr_back( 'keywords', $changed ? 'success' : 'info', $changed ? sprintf( __( 'Saved: %s. The workers use them from their next run.', 'sourceweb' ), implode( ', ', $changed ) ) : __( 'Nothing changed.', 'sourceweb' ) );
}

/**
 * Save the Press settings.
 *
 * @param array $in      enabled (bool), every_days (int, 1 to 60), queries (text, one per line; only without the keyword table).
 * @param bool  $table   The keyword table is the live store (queries are keywords there).
 * @return bool Whether anything changed.
 */
function sourceweb_scr_kw_press_save( array $in, bool $table ): bool {
	$c   = (array) sourceweb_sources_config();
	$old = (array) ( $c['press'] ?? array() );
	$new = $old;
	$new['enabled'] = ! empty( $in['enabled'] );
	$days           = absint( $in['every_days'] ?? 0 );
	if ( $days >= 1 && $days <= 60 ) {
		$new['every_days'] = $days;
	}
	if ( ! $table && array_key_exists( 'queries', $in ) ) {
		$new['queries'] = sourceweb_sourcing_lines( $in['queries'] );
	}
	foreach ( array( 'name', 'type' ) as $k ) {
		if ( array_key_exists( $k, $in ) ) {
			$v = 'type' === $k ? sanitize_key( (string) $in[ $k ] ) : sanitize_text_field( (string) $in[ $k ] );
			if ( '' !== $v ) {
				$new[ $k ] = $v;
			} else {
				unset( $new[ $k ] );
			}
		}
	}
	$log = array();
	foreach ( array( 'enabled' => 'press discovery', 'every_days' => 'press every (days)', 'queries' => 'press queries', 'name' => 'press name', 'type' => 'press type' ) as $k => $l ) {
		if ( ( $old[ $k ] ?? null ) !== ( $new[ $k ] ?? null ) ) {
			$log[] = array( 'keywords', $l, $old[ $k ] ?? '', $new[ $k ] ?? '' );
		}
	}
	if ( ! $log ) {
		return false;
	}
	$c['press'] = $new;
	update_option( 'sourceweb_sources', $c, false );
	sourceweb_src_log_many( $log );
	return true;
}

/** The Press settings. */
function sourceweb_scr_handle_kw_press(): void {
	sourceweb_scr_guard( 'sourceweb_scr_kw_press', sourceweb_scr_cap() );
	$changed = sourceweb_scr_kw_press_save(
		array(
			'enabled'    => '' !== sourceweb_scr_post_text( 'enabled' ),
			'every_days' => sourceweb_scr_post_text( 'every_days' ),
			'queries'    => sourceweb_scr_post_lines( 'queries' ),
			'name'       => sourceweb_scr_post_text( 'name' ),
			'type'       => sourceweb_scr_post_text( 'type' ),
		),
		sourceweb_scr_kw_table()
	);
	sourceweb_scr_back( 'keywords', $changed ? 'success' : 'info', $changed ? __( 'Saved. The workers use this from their next run.', 'sourceweb' ) : __( 'Nothing changed.', 'sourceweb' ) );
}

/** Add a keyword to the keyword table. */
function sourceweb_scr_handle_kw_add(): void {
	sourceweb_scr_guard( 'sourceweb_scr_kw_add', sourceweb_scr_cap() );
	if ( ! sourceweb_scr_kw_table() ) {
		sourceweb_scr_back( 'keywords', 'error', __( 'There is no keyword table on this site; use the lists.', 'sourceweb' ) );
	}
	$roles = isset( $_POST['roles'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['roles'] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked by sourceweb_scr_guard(); each value is made a whole number.
	$bits  = sourceweb_sourcing_kw_bits( $roles );
	if ( ! $bits ) {
		sourceweb_scr_back( 'keywords', 'error', __( 'Choose at least one role.', 'sourceweb' ) );
	}
	$r    = sourceweb_sourcing_kw_add( sourceweb_scr_post_text( 'label' ), array( 'roles' => $bits ) );
	if ( is_wp_error( $r ) ) {
		sourceweb_scr_back( 'keywords', 'error', $r->get_error_message() );
	}
	sourceweb_scr_back( 'keywords', 'success', __( 'Keyword saved. The workers use it from their next run.', 'sourceweb' ) );
}

/** Remove a keyword from sourcing (its Sourcing and Press roles go; the record stays). */
function sourceweb_scr_handle_kw_remove(): void {
	sourceweb_scr_guard( 'sourceweb_scr_kw_remove', sourceweb_scr_cap() );
	$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by sourceweb_scr_guard().
	if ( $id && sourceweb_scr_kw_table() ) {
		list( $n ) = sourceweb_sourcing_kw_bulk( 'delete', array( $id ) );
		sourceweb_scr_back( 'keywords', $n ? 'success' : 'info', $n ? __( 'Keyword removed from sourcing (the record stays in the table).', 'sourceweb' ) : __( 'Nothing changed.', 'sourceweb' ) );
	}
	sourceweb_scr_back( 'keywords', 'info', __( 'Nothing changed.', 'sourceweb' ) );
}

/* ============================== Rules ============================== */

/* ============================== Coverage ============================== */

/**
 * The coverage watches: what the workers look for in the news and on the web. The first is the press watch (kept
 * under `press`, which the press worker reads); the site adds any others (kept under `coverage`).
 *
 * @return array<string, array> id => watch (sourceweb_coverage_clean()).
 */
function sourceweb_coverage_watches(): array {
	$cfg   = (array) sourceweb_sources_config();
	$press = (array) ( $cfg['press'] ?? array() );
	$out   = array( 'press' => sourceweb_coverage_clean( array( 'id' => 'press', 'name' => $press['name'] ?? __( 'Press coverage', 'sourceweb' ) ) + $press ) );
	foreach ( (array) ( $cfg['coverage'] ?? array() ) as $w ) {
		$c = is_array( $w ) ? sourceweb_coverage_clean( $w ) : null;
		if ( $c && 'press' !== $c['id'] ) {
			$out[ $c['id'] ] = $c;
		}
	}
	return $out;
}

/**
 * Add, change or remove a coverage watch other than the press one. Returns whether anything changed.
 *
 * @param string $op add, save or remove.
 * @param array  $in id, name, enabled, every_days, queries, type.
 */
function sourceweb_scr_coverage_save( string $op, array $in ): bool {
	$c    = (array) sourceweb_sources_config();
	$list = array_values( array_filter( array_map( static fn( $w ) => is_array( $w ) ? sourceweb_coverage_clean( $w ) : null, (array) ( $c['coverage'] ?? array() ) ) ) );
	$id   = sanitize_key( (string) ( $in['id'] ?? '' ) );
	$old  = $list;
	if ( 'remove' === $op ) {
		$list = array_values( array_filter( $list, static fn( $w ) => $w['id'] !== $id ) );
	} else {
		$w = sourceweb_coverage_clean( array( 'id' => 'add' === $op ? '' : $id ) + $in );
		if ( ! $w || 'press' === $w['id'] ) {
			return false;
		}
		$at = array_search( $w['id'], array_column( $list, 'id' ), true );
		if ( 'add' === $op && false !== $at ) {
			$w['id'] .= '-' . substr( md5( (string) wp_rand() ), 0, 4 );
			$at       = false;
		}
		if ( false === $at ) {
			$list[] = $w;
		} else {
			$list[ $at ] = $w;
		}
	}
	if ( $old === $list ) {
		return false;
	}
	$c['coverage'] = $list;
	update_option( 'sourceweb_sources', $c, false );
	sourceweb_src_log( 'keywords', $op . ' coverage ' . ( '' !== $id ? $id : (string) ( $in['name'] ?? '' ) ) );
	return true;
}

/**
 * One watch's fields.
 *
 * @param array $w     The watch ('' id for a new one).
 * @param bool  $table The press queries are keywords (the keyword table is the live store).
 */
function sourceweb_scr_coverage_fields( array $w, bool $table ): void {
	$p     = 'sw_cov_' . ( '' !== $w['id'] ? $w['id'] : 'new' ) . '_';
	$kinds = '<option value="">' . esc_html__( 'Review only', 'sourceweb' ) . '</option>' . sourceweb_item_kind_options( (string) $w['type'] );
	echo '<table class="form-table" role="presentation"><tbody>';
	echo '<tr><th scope="row"><label for="' . esc_attr( $p ) . 'name">' . esc_html__( 'Name', 'sourceweb' ) . '</label></th><td><input type="text" id="' . esc_attr( $p ) . 'name" name="name" class="regular-text" value="' . esc_attr( $w['name'] ) . '" required><p class="sourceweb-meta">' . esc_html__( 'What you are looking for: press, mentions of a product, a campaign, anything.', 'sourceweb' ) . '</p></td></tr>';
	echo '<tr><th scope="row">' . esc_html__( 'Look for it', 'sourceweb' ) . '</th><td><label><input type="checkbox" name="enabled" value="1"' . checked( $w['enabled'], true, false ) . '> ' . esc_html__( 'On', 'sourceweb' ) . '</label></td></tr>';
	echo '<tr><th scope="row"><label for="' . esc_attr( $p ) . 'days">' . esc_html__( 'Look every (days)', 'sourceweb' ) . '</label></th><td><input type="number" id="' . esc_attr( $p ) . 'days" name="every_days" min="1" max="60" value="' . esc_attr( (string) $w['every_days'] ) . '" class="small-text"></td></tr>';
	if ( 'press' === $w['id'] && $table ) {
		echo '<tr><th scope="row">' . esc_html__( 'Queries', 'sourceweb' ) . '</th><td>' . esc_html__( 'These queries are the keywords with the Press role (in the list above).', 'sourceweb' ) . '</td></tr>';
	} else {
		echo '<tr><th scope="row"><label for="' . esc_attr( $p ) . 'q">' . esc_html__( 'Queries', 'sourceweb' ) . '</label></th><td><textarea id="' . esc_attr( $p ) . 'q" name="queries" rows="4" class="large-text code">' . esc_textarea( implode( "\n", $w['queries'] ) ) . '</textarea><p class="sourceweb-meta">' . esc_html__( 'One per line. The workers search Google News and Google Search for them.', 'sourceweb' ) . '</p></td></tr>';
	}
	echo '<tr><th scope="row"><label for="' . esc_attr( $p ) . 'type">' . esc_html__( 'Finds become', 'sourceweb' ) . '</label></th><td><select id="' . esc_attr( $p ) . 'type" name="type">' . $kinds . '</select></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</tbody></table>';
}

/**
 * Coverage: every watch, each with its own form, then one to add another.
 *
 * @param bool $table The keyword table is the live store.
 */
function sourceweb_section_keywords_coverage( bool $table ): void {
	echo '<h2 id="sw-coverage">' . esc_html__( 'Coverage', 'sourceweb' ) . '</h2>';
	echo '<p>' . esc_html__( 'What the workers look for in the news and on the web, and how often. Name each one as you like.', 'sourceweb' ) . '</p>';
	foreach ( sourceweb_coverage_watches() as $id => $w ) {
		echo '<h3>' . esc_html( $w['name'] ) . '</h3>';
		sourceweb_scr_form( 'press' === $id ? 'sourceweb_scr_kw_press' : 'sourceweb_scr_coverage_save', 'press' === $id ? array() : array( 'id' => $id ) );
		sourceweb_scr_coverage_fields( $w, $table );
		sourceweb_scr_submit( __( 'Save', 'sourceweb' ) );
		echo '</form>';
		if ( 'press' !== $id ) {
			sourceweb_scr_form( 'sourceweb_scr_coverage_remove', array( 'id' => $id ) );
			/* translators: %s: coverage name. */
			echo sourceweb_btn( __( 'Remove', 'sourceweb' ), 'delete', array( 'type' => 'submit', 'size' => 'sm', 'variant' => 'danger', 'aria_label' => sprintf( __( 'Remove coverage: %s', 'sourceweb' ), $w['name'] ), 'attrs' => ' data-sourceweb-confirm="' . esc_attr__( 'Remove this coverage?', 'sourceweb' ) . '"' ) ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
	}
	echo '<h3>' . esc_html__( 'Add coverage', 'sourceweb' ) . '</h3>';
	sourceweb_scr_form( 'sourceweb_scr_coverage_add' );
	sourceweb_scr_coverage_fields( array( 'id' => '', 'name' => '', 'enabled' => true, 'every_days' => 7, 'queries' => array(), 'type' => '' ), $table );
	sourceweb_scr_submit( __( 'Add coverage', 'sourceweb' ), 'add', '' );
	echo '</form>';
}

foreach ( array( 'add', 'save', 'remove' ) as $sourceweb_cov_op ) {
	add_action(
		'admin_post_sourceweb_scr_coverage_' . $sourceweb_cov_op,
		function () use ( $sourceweb_cov_op ) {
			sourceweb_scr_guard( 'sourceweb_scr_coverage_' . $sourceweb_cov_op, sourceweb_scr_cap() );
			$changed = sourceweb_scr_coverage_save(
				$sourceweb_cov_op,
				array(
					'id'         => sourceweb_scr_post_text( 'id' ),
					'name'       => sourceweb_scr_post_text( 'name' ),
					'enabled'    => '' !== sourceweb_scr_post_text( 'enabled' ),
					'every_days' => sourceweb_scr_post_text( 'every_days' ),
					'queries'    => sourceweb_scr_post_lines( 'queries' ),
					'type'       => sourceweb_scr_post_text( 'type' ),
				)
			);
			sourceweb_scr_back( 'keywords', $changed ? 'success' : 'info', $changed ? __( 'Saved. The workers use this from their next run.', 'sourceweb' ) : __( 'Nothing changed.', 'sourceweb' ) );
		}
	);
}
