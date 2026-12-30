<?php
/**
 * The Recommendations tab. It reads the stored issues (includes/db/rec-store.php) and draws them in three places: fix
 * first, ranked by priority, and investigate. Each item opens to its evidence, sources, the rules' decision and the
 * owner's decision, and the actions. The other views are the lifecycle states: deferred, rejected, done, checked and
 * no longer applies.
 *
 * Opening this tab reads only: no issue, attempt, observation or check is written. The daily job
 * (includes/cron/rec-daily.php) and `wp insightweb rec-run` are what write a run. Every write on this screen is a form
 * posted to admin-post.php (action insightweb_rec_act), with a nonce and the capability check.
 *
 * What is shown is worked out in includes/functions/rec-view.php (pure, tested without WordPress).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'insightweb_si_tabs', fn( $tabs ) => array( 'recommendations' => __( 'Recommendations', 'insightweb' ) ) + (array) $tabs );

/**
 * The history of one issue, newest first. Reads only; asked for on demand (the "History" link of an item).
 *
 * @return array[] Rows of the history table.
 */
function insightweb_rec_history( string $id, int $limit = 50 ): array {
	global $wpdb;
	if ( ! insightweb_rec_ready() || 1 !== preg_match( '/^[a-f0-9]{12}$/', $id ) ) {
		return array();
	}
	return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT kind, at, from_value, to_value, round_no, result, what_changed, reason, note FROM %i WHERE issue_id = %s ORDER BY id DESC LIMIT %d', insightweb_rec_table( 'history' ), $id, max( 1, $limit ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/**
 * Everything the tab and the Overview box read, in one place: the stored rows, the last accepted run, and the links.
 * Reads only. Before the records exist (or before the first run) "run" is empty and "rows" may be too.
 *
 * @return array{ready:bool,run:array,rows:array[],depends:array[],bundles:array[],states:array<string,string>,titles:array<string,string>}
 */
function insightweb_rec_screen_data(): array {
	$ready = function_exists( 'insightweb_rec_ready' ) && insightweb_rec_ready();
	$out   = array(
		'ready'   => $ready,
		'run'     => $ready ? insightweb_rec_last_run() : array(),
		'rows'    => $ready ? insightweb_rec_list() : array(),
		'depends' => $ready ? insightweb_rec_edges( 'depends' ) : array(),
		'bundles' => $ready ? insightweb_rec_edges( 'bundle' ) : array(),
		'states'  => array(),
		'titles'  => array(),
	);
	foreach ( $out['rows'] as $r ) {
		$out['states'][ (string) $r['id'] ] = (string) $r['state'];
		$out['titles'][ (string) $r['id'] ] = (string) $r['title'];
	}
	return $out;
}

/**
 * A hidden-field form opening for an action on one issue. Escaped here.
 *
 * @param string $id    The issue.
 * @param string $do    The action.
 * @param string $view  The view the form returns to.
 * @param string $class Optional class for the form.
 * @param string $keep  Hidden fields that keep the list (see insightweb_rec_keep_inputs()).
 */
function insightweb_rec_act_open( string $id, string $do, string $view, string $class = '', string $keep = '' ): string {
	$out  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="insightweb-rec__form' . ( '' !== $class ? ' ' . esc_attr( $class ) : '' ) . '">';
	$out .= '<input type="hidden" name="action" value="insightweb_rec_act"><input type="hidden" name="rec" value="' . esc_attr( $id ) . '"><input type="hidden" name="do" value="' . esc_attr( $do ) . '"><input type="hidden" name="view" value="' . esc_attr( $view ) . '">';
	return $out . $keep . wp_nonce_field( 'insightweb_rec_act', '_wpnonce', true, false );
}

/**
 * The list the item was opened from (its kind and page) as hidden fields, so the decision comes back to the same list.
 * Only what the address carries; empty when the list is the first page of all kinds.
 *
 * @param array $ctx The screen's context (group, page).
 */
function insightweb_rec_keep_inputs( array $ctx ): string {
	$out = '';
	if ( ! empty( $ctx['group'] ) ) {
		$out .= '<input type="hidden" name="rec_group" value="' . esc_attr( (string) $ctx['group'] ) . '">';
	}
	if ( (int) ( $ctx['page'] ?? 1 ) > 1 ) {
		$out .= '<input type="hidden" name="rec_page" value="' . esc_attr( (string) (int) $ctx['page'] ) . '">';
	}
	return $out;
}

/** A list of sentences as a labelled block. Empty when there is nothing to list. */
function insightweb_rec_block( string $label, array $lines, string $none = '' ): string {
	if ( ! $lines && '' === $none ) {
		return '';
	}
	$out = '<div class="insightweb-rec__block"><h4>' . esc_html( $label ) . '</h4>';
	if ( ! $lines ) {
		return $out . '<p>' . esc_html( $none ) . '</p></div>';
	}
	$out .= '<ul>';
	foreach ( $lines as $l ) {
		$out .= '<li>' . esc_html( (string) $l ) . '</li>';
	}
	return $out . '</ul></div>';
}

/**
 * What a row says for a state other than open, from the stored row and its history (pure: the caller formats the date).
 *
 * @param array $v     View from insightweb_rec_view_item().
 * @param array $entry The row's last decision record (insightweb_rec_log()), or empty.
 */
function insightweb_rec_row_state_text( array $v, array $entry ): string {
	$date = static fn( int $t ): string => $t > 0 ? wp_date( 'j M Y', $t ) : '';
	switch ( (string) $v['state'] ) {
		case 'done':
			/* translators: %s: date marked done. */
			return sprintf( __( 'Done %s', 'insightweb' ), $date( (int) ( $entry['at'] ?? 0 ) ) );
		case 'checked':
			$words = array(
				'helped'  => __( 'Helped', 'insightweb' ),
				'same'    => __( 'No change', 'insightweb' ),
				'worse'   => __( 'Worse', 'insightweb' ),
				'unclear' => __( 'Too little data', 'insightweb' ),
			);
			return isset( $entry['result'] ) ? ( $words[ (string) $entry['result'] ] ?? (string) $entry['result'] ) : '';
		case 'rejected':
			/* translators: %s: date rejected. */
			return sprintf( __( 'Rejected %s', 'insightweb' ), $date( (int) $v['state_at'] ) );
		case 'deferred':
			/* translators: %s: review date. */
			return '' !== $v['review_date'] ? sprintf( __( 'Held until %s', 'insightweb' ), $v['review_date'] ) : __( 'Held', 'insightweb' );
		case 'no-longer-applies':
			/* translators: %s: date. */
			return sprintf( __( 'Not found since %s', 'insightweb' ), $date( (int) $v['state_at'] ) );
	}
	return '';
}

/**
 * The one chip a row may carry, and only for an exception: it waits on another item, it was not evaluated in the last
 * run, an investigate item is missing an input, or its last run is over 28 days old. Nothing else gets a chip.
 *
 * @param array $v   View from insightweb_rec_view_item().
 * @param array $ctx See insightweb_rec_render_item(); the data is used to name what it waits on.
 */
function insightweb_rec_row_exception( array $v, array $ctx ): string {
	$state = (string) $v['state'];
	$data  = (array) ( $ctx['data'] ?? array() );
	$wait  = empty( $ctx['preview'] ) ? insightweb_rec_view_waiting( (string) $v['id'], (array) ( $data['depends'] ?? array() ), (array) ( $data['states'] ?? array() ), (array) ( $data['titles'] ?? array() ) ) : array();
	if ( $wait && 'open' === $state ) {
		/* translators: %s: title of the recommendation it waits on. */
		return ' ' . insightweb_pill( 'warning', sprintf( __( 'Waiting on: %s', 'insightweb' ), implode( '; ', $wait ) ), 'warning', 'sm' );
	}
	if ( $v['not_evaluated'] ) {
		return ' ' . insightweb_pill( 'warning', __( 'Not checked in the latest run', 'insightweb' ), 'warning', 'sm' );
	}
	if ( 'investigate' === $v['place'] && 'open' === $state && $v['missing'] ) {
		/* translators: %s: the input that is missing. */
		return ' ' . insightweb_pill( 'warning', sprintf( __( 'Missing: %s', 'insightweb' ), (string) $v['missing'][0] ), 'warning', 'sm' );
	}
	if ( $v['stale'] && in_array( $state, array( 'open', 'deferred' ), true ) ) {
		return ' ' . insightweb_pill( 'neutral', __( 'Out of date: the last check is more than four weeks old. Run the checks again.', 'insightweb' ), 'minus', 'sm' );
	}
	return '';
}

/**
 * One row of a list: the kind icon, the page or term, the figure (or the state), the rule's sentence, and the one chip
 * for an exception. The whole row is a link to the item's own address, so it works with scripts off.
 *
 * @param array $v   View from insightweb_rec_view_item().
 * @param array $ctx view (the screen's view), group and page (the address to keep), focus, log, data, preview.
 */
function insightweb_rec_row( array $v, array $ctx ): string {
	$id    = (string) $v['id'];
	$state = (string) $v['state'];
	$args  = array(
		'view' => (string) ( $ctx['view'] ?? 'open' ),
		'rec'  => $id,
	);
	if ( ! empty( $ctx['group'] ) ) {
		$args['rec_group'] = (string) $ctx['group'];
	}
	if ( (int) ( $ctx['page'] ?? 1 ) > 1 ) {
		$args['rec_page'] = (int) $ctx['page'];
	}
	$href = add_query_arg( $args, insightweb_si_url( 'recommendations' ) ) . '#insightweb-insp';
	$lead = '' !== $v['target'] ? $v['target'] : $v['title'];
	$why  = '' !== $v['target'] && $v['title'] !== $v['target'] ? $v['title'] : '';
	$fig  = 'open' === $state ? $v['impact_text'] : insightweb_rec_row_state_text( $v, (array) ( ( $ctx['log'] ?? array() )[ $id ] ?? array() ) );
	$cur  = '' !== $id && ( $id === ( $ctx['focus'] ?? '' ) );
	$si   = insightweb_rec_state_icon( $state );

	$out  = '<li class="insightweb-rec-row" id="insightweb-rec-' . esc_attr( $id ) . '"><a class="insightweb-rec-row__link" href="' . esc_url( $href ) . '"' . ( $cur ? ' aria-current="true"' : '' ) . '>';
	$out .= '<span class="insightweb-rec-row__ic">' . insightweb_icon( insightweb_rec_kind_icon( (string) $v['type'] ) ) . '</span>';
	if ( '' !== $si ) {
		$out .= '<span class="insightweb-rec-row__state">' . insightweb_icon( $si ) . '</span>';
	}
	$out .= '<span class="insightweb-rec-row__t">' . esc_html( $lead ) . '</span>';
	if ( '' !== $fig ) {
		$out .= '<span class="insightweb-rec-row__fig">' . esc_html( $fig ) . '</span>';
	}
	if ( '' !== $why ) {
		$out .= '<span class="insightweb-rec-row__why">' . esc_html( $why ) . '</span>';
	}
	$out .= '<span class="insightweb-rec-row__chip">' . insightweb_rec_row_exception( $v, $ctx ) . '</span>';
	return $out . '</a></li>';
}

/**
 * The inspector: one item's full reading, at its own address. No folds: every block is shown, and a long context says how
 * many there are and links to all of it. The header names the item and its figure; the body is the issue, the check, the
 * group, the evidence, the context, the sources and period, the rules' decision, the owner's decision, the dependencies,
 * where the fix starts, the history on demand, the other items about the same page, and the actions.
 *
 * @param array $v   View from insightweb_rec_view_item().
 * @param array $ctx view, data (insightweb_rec_screen_data()), log (insightweb_rec_log()), can (may act), focus, history,
 *                   preview (no actions), context_all (show every context line), group and page (the address to keep),
 *                   period (the window in words), nested.
 */
function insightweb_rec_inspector( array $v, array $ctx ): string {
	$id      = (string) $v['id'];
	$view    = (string) ( $ctx['view'] ?? 'open' );
	$data    = (array) ( $ctx['data'] ?? array() );
	$preview = ! empty( $ctx['preview'] );
	$can     = ! empty( $ctx['can'] ) && ! $preview;
	$state   = (string) $v['state'];
	$date    = static fn( int $t ): string => $t > 0 ? wp_date( 'j M Y', $t ) : '';
	$entry   = (array) ( $ctx['log'][ $id ] ?? array() );

	// Flags: what is true of the item now, each in words.
	$flags = '';
	if ( 'none' !== $v['decision'] && in_array( $state, array( 'open', 'deferred' ), true ) ) {
		/* translators: %s: the owner's decision. */
		$flags .= ' ' . insightweb_pill( 'info', sprintf( __( 'Your decision: %s', 'insightweb' ), insightweb_rec_decision_label( $v['decision'] ) ), 'check', 'sm' );
	}
	$waiting = ! $preview ? insightweb_rec_view_waiting( $id, (array) ( $data['depends'] ?? array() ), (array) ( $data['states'] ?? array() ), (array) ( $data['titles'] ?? array() ) ) : array();
	if ( $waiting ) {
		/* translators: %s: title of the recommendation it waits on. */
		$flags .= ' ' . insightweb_pill( 'warning', sprintf( __( 'Waiting on: %s', 'insightweb' ), implode( '; ', $waiting ) ), 'warning', 'sm' );
	}
	if ( $v['not_evaluated'] ) {
		$flags .= ' ' . insightweb_pill( 'warning', __( 'Not checked in the latest run', 'insightweb' ), 'warning', 'sm' );
	}
	if ( $v['stale'] && in_array( $state, array( 'open', 'deferred' ), true ) ) {
		$flags .= ' ' . insightweb_pill( 'neutral', __( 'Out of date: the last check is more than four weeks old. Run the checks again.', 'insightweb' ), 'minus', 'sm' );
	}
	if ( 'done' === $state && $entry ) {
		/* translators: 1: date marked done, 2: date of the check. */
		$flags .= ' ' . insightweb_pill( 'warning', sprintf( __( 'Done %1$s, checked on %2$s', 'insightweb' ), $date( (int) ( $entry['at'] ?? 0 ) ), $date( (int) ( $entry['at'] ?? 0 ) + insightweb_rec_check_wait_days() * DAY_IN_SECONDS ) ), 'info', 'sm' );
	} elseif ( 'checked' === $state && isset( $entry['result'] ) ) {
		$words  = array(
			'helped'  => __( 'Helped', 'insightweb' ),
			'same'    => __( 'No change', 'insightweb' ),
			'worse'   => __( 'Worse', 'insightweb' ),
			'unclear' => __( 'Too little data', 'insightweb' ),
		);
		$flags .= ' ' . insightweb_pill( insightweb_rec_view_check_tone( (string) $entry['result'] ), $words[ (string) $entry['result'] ] ?? (string) $entry['result'], '', 'sm' );
	} elseif ( 'rejected' === $state ) {
		/* translators: 1: date, 2: reason. */
		$flags .= ' ' . insightweb_pill( 'neutral', sprintf( __( 'Rejected %1$s: %2$s', 'insightweb' ), $date( (int) $v['state_at'] ), insightweb_rec_reasons()[ $v['reason'] ] ?? __( 'no reason given', 'insightweb' ) ), 'minus', 'sm' );
	} elseif ( 'deferred' === $state ) {
		/* translators: %s: review date. */
		$flags .= ' ' . insightweb_pill( 'neutral', '' !== $v['review_date'] ? sprintf( __( 'Held until %s', 'insightweb' ), $v['review_date'] ) : __( 'Held', 'insightweb' ), 'minus', 'sm' );
	} elseif ( 'no-longer-applies' === $state ) {
		/* translators: %s: date. */
		$flags .= ' ' . insightweb_pill( 'neutral', sprintf( __( 'Not found since %s', 'insightweb' ), $date( (int) $v['state_at'] ) ), 'minus', 'sm' );
	}

	// Header: the page or term, its figure, its confidence and its flags.
	$out = '<div class="insightweb-rec-insp__head"><h3 id="insightweb-insp-h" tabindex="-1">' . esc_html( '' !== $v['target'] ? $v['target'] : $v['title'] ) . '</h3>';
	if ( '' !== $v['target'] && $v['title'] !== $v['target'] ) {
		$out .= '<p class="insightweb-rec-insp__title">' . esc_html( $v['title'] ) . '</p>';
	}
	if ( '' !== $v['impact_text'] ) {
		$out .= '<p class="insightweb-rec-insp__fig">' . esc_html( $v['impact_text'] ) . '</p>';
	} elseif ( 'investigate' === $v['place'] && 'open' === $state ) {
		$out .= '<p class="insightweb-rec-insp__fig">' . esc_html( $v['missing'] ? sprintf( /* translators: %s: the input that is missing. */ __( 'Not ranked. Missing: %s', 'insightweb' ), (string) $v['missing'][0] ) : __( 'Not ranked: the impact cannot be worked out', 'insightweb' ) ) . '</p>';
	}
	if ( '' !== $v['confidence_text'] && 'ranked' === $v['place'] ) {
		$out .= '<p class="description">' . esc_html( $v['confidence_text'] ) . '</p>';
	}
	if ( '' !== $flags ) {
		$out .= '<p class="insightweb-rec-insp__flags">' . $flags . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each pill is escaped where built.
	}
	$out .= '</div><div class="insightweb-rec-insp__body">';

	// The issue.
	$out .= '<div class="insightweb-rec__block"><h4>' . esc_html__( 'The issue', 'insightweb' ) . '</h4><p>' . esc_html( $v['detail'] ) . '</p>';
	if ( '' !== $v['interpretation'] ) {
		$out .= '<p>' . esc_html( $v['interpretation'] ) . '</p>';
	}
	if ( '' !== $v['baseline_text'] ) {
		$out .= '<p class="description">' . esc_html( $v['baseline_text'] . '.' ) . '</p>';
	}
	if ( '' !== $v['target'] && function_exists( 'insightweb_si_rankmath_scores' ) ) {
		$rm_all   = (array) insightweb_si_rankmath_scores();
		$rm_has   = array_key_exists( $v['target'], $rm_all ) && is_numeric( $rm_all[ $v['target'] ] );
		$rm_score = $rm_has ? (int) $rm_all[ $v['target'] ] : null;
		$rm_flag  = function_exists( 'insightweb_rec_rankmath_score_flag' ) ? insightweb_rec_rankmath_score_flag( $rm_score ) : ( null === $rm_score ? 'missing' : 'unconfigured' );
		$rm_text  = null === $rm_score
			? __( 'Rank Math SEO Score: missing (not recorded).', 'insightweb' )
			/* translators: 1: score, 2: status flag. */
			: sprintf( __( 'Rank Math SEO Score: %1$d / 100 (%2$s).', 'insightweb' ), $rm_score, $rm_flag );
		$out     .= '<p class="description">' . esc_html( $rm_text ) . '</p>';
	}
	$out .= '</div>';

	// A done or checked item: what was compared.
	if ( in_array( $state, array( 'done', 'checked' ), true ) && $entry ) {
		$line = isset( $entry['result'] )
			? insightweb_rec_view_check( (string) $entry['result'], (array) ( $entry['before'] ?? array() ), (array) ( $entry['after'] ?? array() ), insightweb_rec_check_wait_days(), (string) ( $entry['note'] ?? '' ) )
			/* translators: 1: figures when marked done, 2: days until the check, 3: days in each window, 4: days from done to the after-window. */
			: sprintf( __( 'When marked done: %1$s. Checked about %2$d days later: the %3$d days before against the %3$d days after, from %4$d days after the change, beside the rest of the site. Impact is counted per 28 days.', 'insightweb' ), insightweb_rec_view_figures( (array) ( $entry['before'] ?? array() ) ), insightweb_rec_check_wait_days(), insightweb_rec_check_days(), insightweb_rec_check_lag() );
		$out .= insightweb_rec_block( __( 'The check', 'insightweb' ), array( $line ) );
	}

	// The group this item is in, for a not-indexed group.
	if ( ! empty( $v['group'] ) ) {
		$g      = $v['group'];
		/* translators: %s: a number of pages. */
		$glines = array( sprintf( _n( '%s page', '%s pages', (int) $g['count'], 'insightweb' ), number_format_i18n( (int) $g['count'] ) ) );
		if ( $g['reasons'] ) {
			/* translators: %s: the reasons Search Console gives. */
			$glines[] = sprintf( __( 'Reason given: %s', 'insightweb' ), implode( '; ', $g['reasons'] ) );
		}
		if ( function_exists( 'insightweb_index_section_coverage' ) && function_exists( 'insightweb_si_index_states' ) ) { // Phase 1: how many of the section's checked pages are indexed (no interval: see insightweb_index_coverage_line()).
			// The stored states of pages no longer published are left out: only the checked paths are looked up, in batches.
			static $live = null;
			if ( null === $live ) {
				global $wpdb;
				$states = insightweb_si_index_states();
				$live   = array();
				$types  = array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
				if ( isset( $states['/'] ) ) {
					$live['/'] = true; // The home page is always checked (the queue leads with it).
				}
				if ( $types && $states ) {
					$in = implode( ',', array_fill( 0, count( $types ), '%s' ) );
					for ( $after = 0; ; ) {
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- one placeholder per type.
						$ids = (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM %i WHERE post_status = 'publish' AND post_type IN ({$in}) AND ID > %d ORDER BY ID ASC LIMIT 500", array_merge( array( $wpdb->posts ), $types, array( $after ) ) ) );
						foreach ( $ids as $pid ) {
							$after = (int) $pid;
							$path  = insightweb_si_object_path( 'post', (int) $pid );
							if ( '' !== $path && isset( $states[ $path ] ) ) {
								$live[ $path ] = true;
							}
						}
						if ( count( $ids ) < 500 ) {
							break;
						}
					}
				}
			}
			$sc = insightweb_index_section_coverage( insightweb_si_index_states(), (string) ( $g['section'] ?? '' ), $live );
			/* translators: 1: checked pages in the section that are indexed, 2: pages checked in the section. */
			$sl = insightweb_index_section_line( $sc, __( '%1$s of %2$s checked pages in this section are indexed', 'insightweb' ) );
			if ( '' !== $sl ) {
				$glines[] = $sl;
			}
		}
		if ( $g['examples'] ) {
			/* translators: %s: up to five page addresses. */
			$glines[] = sprintf( __( 'For example: %s', 'insightweb' ), implode( ', ', $g['examples'] ) );
		}
		$out .= insightweb_rec_block( __( 'Pages in this group', 'insightweb' ), $glines );
	}
	$out .= insightweb_rec_block( __( 'Evidence for', 'insightweb' ), $v['for'] );
	$out .= insightweb_rec_block( __( 'Evidence against', 'insightweb' ), $v['against'], '' !== $v['evidence_state'] ? __( 'Nothing found that challenges it.', 'insightweb' ) : '' );

	// Context: the first three, with its count and a link to all of it. Not folded: the link is the way to the rest.
	$cx = insightweb_rec_view_context_split( (array) $v['context'], ! empty( $ctx['context_all'] ) );
	if ( $cx['total'] ) {
		/* translators: %s: number of context lines. */
		$out .= '<div class="insightweb-rec__block"><h4>' . esc_html( sprintf( __( 'Context (%s)', 'insightweb' ), number_format_i18n( $cx['total'] ) ) ) . '</h4><ul>';
		foreach ( $cx['shown'] as $line ) {
			$out .= '<li>' . esc_html( (string) $line ) . '</li>';
		}
		$out .= '</ul>';
		if ( $cx['more'] ) {
			$more = ! empty( $ctx['context_all'] )
				? '<a href="' . esc_url( insightweb_rec_address( $ctx, array( 'rec' => $id ) ) . '#insightweb-insp' ) . '">' . esc_html( sprintf( /* translators: %s: number of lines shown by default. */ __( 'Show the first %s', 'insightweb' ), number_format_i18n( 3 ) ) ) . '</a>'
				: '<a href="' . esc_url( insightweb_rec_address( $ctx, array( 'rec' => $id, 'rec_context' => 'all' ) ) . '#insightweb-insp' ) . '">' . esc_html( sprintf( /* translators: %s: number of context lines. */ __( 'See all %s context items', 'insightweb' ), number_format_i18n( $cx['total'] ) ) ) . '</a>';
			$out .= '<p>' . $more . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		$out .= '</div>';
	}
	if ( '' !== insightweb_rec_view_evidence( $v['evidence_state'] ) ) {
		$out .= insightweb_rec_block( __( 'How the evidence stands', 'insightweb' ), array( insightweb_rec_view_evidence( $v['evidence_state'] ) ) );
	}
	$out .= insightweb_rec_block( __( 'Missing inputs', 'insightweb' ), $v['missing'] );

	// Sources and period: once for the whole block, not on each line.
	if ( $v['sources'] || '' !== (string) ( $ctx['period'] ?? '' ) ) {
		$out .= '<div class="insightweb-rec__block"><h4>' . esc_html__( 'Sources and period', 'insightweb' ) . '</h4>';
		if ( $v['sources'] ) {
			$out .= '<p class="insightweb-rec__sources">';
			foreach ( $v['sources'] as $src ) {
				/* translators: %s: source name. */
				$out .= insightweb_pill( $src['fresh'] ? 'success' : 'warning', sprintf( $src['fresh'] ? __( '%s: fresh', 'insightweb' ) : __( '%s: late', 'insightweb' ), $src['label'] ), '', 'sm' ) . ' ';
			}
			$out .= '</p>';
		}
		if ( '' !== (string) ( $ctx['period'] ?? '' ) ) {
			$out .= '<p class="description">' . esc_html( (string) $ctx['period'] ) . '</p>';
		}
		$out .= '</div>';
	}

	// The rules' decision, apart from the owner's.
	$rule = array();
	if ( '' !== $v['rule_decision'] ) {
		/* translators: %s: act, investigate, monitor or hold. */
		$rule[] = sprintf( __( 'The rules say: %s.', 'insightweb' ), insightweb_rec_decision_label( $v['rule_decision'] ) );
	}
	if ( '' !== $v['action'] ) {
		/* translators: %s: the recommended action. */
		$rule[] = sprintf( __( 'Recommended action: %s', 'insightweb' ), $v['action'] );
	}
	if ( '' !== $v['rule_hold'] ) {
		/* translators: %s: why the rules would wait. */
		$rule[] = sprintf( __( 'Why wait: %s', 'insightweb' ), $v['rule_hold'] );
	}
	if ( '' !== $v['verification'] ) {
		/* translators: %s: how the result will be checked. */
		$rule[] = sprintf( __( 'How it will be checked: %s', 'insightweb' ), $v['verification'] );
	}
	$out .= insightweb_rec_block( __( 'The rules\' decision', 'insightweb' ), $rule );

	if ( ! $preview ) {
		$own = array( insightweb_rec_decision_label( $v['decision'] ) . '.' );
		if ( '' !== $v['hold_reason'] ) {
			/* translators: %s: the owner's reason for holding. */
			$own[] = sprintf( __( 'Reason for the hold: %s', 'insightweb' ), $v['hold_reason'] );
		}
		if ( '' !== $v['review_date'] ) {
			/* translators: %s: date. */
			$own[] = sprintf( __( 'Review date: %s', 'insightweb' ), $v['review_date'] );
		}
		$out .= insightweb_rec_block( __( 'Your decision', 'insightweb' ), $own );
	}

	// Dependencies and bundles.
	if ( ! $preview ) {
		$links = '';
		foreach ( $waiting as $pid => $title ) {
			$links .= '<li>' . esc_html( sprintf( /* translators: %s: title. */ __( 'Waits on: %s', 'insightweb' ), $title ) );
			if ( $can ) {
				$links .= ' ' . insightweb_rec_act_open( $id, 'unlink', $view, 'insightweb-rec__form--inline', insightweb_rec_keep_inputs( $ctx ) ) . '<input type="hidden" name="other" value="' . esc_attr( (string) $pid ) . '">' . insightweb_btn( __( 'Remove', 'insightweb' ), 'x', array( 'type' => 'submit', 'size' => 'sm', 'variant' => 'ghost' ) ) . '</form>';
			}
			$links .= '</li>';
		}
		foreach ( insightweb_rec_view_bundles( $id, (array) ( $data['bundles'] ?? array() ), (array) ( $data['states'] ?? array() ), (array) ( $data['titles'] ?? array() ) ) as $bid => $b ) {
			/* translators: %s: titles of the other recommendations in the bundle. */
			$links .= '<li>' . esc_html( sprintf( __( 'Bundled with: %s', 'insightweb' ), implode( '; ', $b['others'] ) ) . ' ' . ( $b['done'] ? __( '(the bundle is done)', 'insightweb' ) : __( '(the bundle is not done yet)', 'insightweb' ) ) );
			if ( $can ) {
				$links .= ' ' . insightweb_rec_act_open( $id, 'unbundle', $view, 'insightweb-rec__form--inline', insightweb_rec_keep_inputs( $ctx ) ) . '<input type="hidden" name="other" value="' . esc_attr( (string) $bid ) . '">' . insightweb_btn( __( 'Leave bundle', 'insightweb' ), 'x', array( 'type' => 'submit', 'size' => 'sm', 'variant' => 'ghost' ) ) . '</form>';
			}
			$links .= '</li>';
		}
		if ( '' !== $links ) {
			$out .= '<div class="insightweb-rec__block"><h4>' . esc_html__( 'Dependencies and bundles', 'insightweb' ) . '</h4><ul>' . $links . '</ul></div>';
		}
	}

	// Where the fix starts, and the history on demand.
	$out .= '<p class="insightweb-actions">' . insightweb_btn( $v['link']['label'], 'arrow-right', array( 'href' => add_query_arg( $v['link']['args'], insightweb_si_url( $v['link']['tab'] ) ), 'size' => 'sm' ) );
	if ( ! $preview && '' !== $id ) {
		$out .= ' ' . insightweb_btn(
			__( 'History', 'insightweb' ),
			'info',
			array(
				'href'    => insightweb_rec_address( $ctx, array( 'rec' => $id, 'history' => $id ) ) . '#insightweb-insp',
				'size'    => 'sm',
				'variant' => 'ghost',
			)
		);
	}
	$out .= '</p>';
	if ( ! $preview && $id === ( $ctx['history'] ?? '' ) ) {
		$lines = array();
		foreach ( insightweb_rec_history( $id ) as $h ) {
			$lines[] = wp_date( 'j M Y', insightweb_rec_unix( (string) ( $h['at'] ?? '' ) ) ) . ': ' . insightweb_rec_view_history_line( $h, (array) ( $data['titles'] ?? array() ) );
		}
		$out .= insightweb_rec_block( __( 'History, newest first', 'insightweb' ), $lines, __( 'Nothing recorded yet.', 'insightweb' ) );
	}

	// The actions: the same forms, fields and handler as before.
	if ( $can && '' !== $id ) {
		$out .= '<div class="insightweb-rec__acts">';
		if ( in_array( $state, array( 'open', 'deferred' ), true ) ) {
			$out .= insightweb_rec_act_open( $id, 'decide', $view, '', insightweb_rec_keep_inputs( $ctx ) );
			// Enter in a field submits the current decision, as the select did. Hidden, so it is the form's default button.
			$out .= '<button type="submit" name="decision" value="' . esc_attr( $v['decision'] ) . '" hidden></button>';
			$out .= '<label><span>' . esc_html__( 'Review date (monitor or hold; empty is 28 days from today)', 'insightweb' ) . '</span><input type="date" name="review" value="' . esc_attr( $v['review_date'] ) . '"></label>';
			$out .= '<label><span>' . esc_html__( 'Reason (needed for a hold)', 'insightweb' ) . '</span><input type="text" name="hold_reason" maxlength="255" value="' . esc_attr( $v['hold_reason'] ) . '"></label>';
			// The four decisions post the same field, decision, with the same handler and nonce as the select they replace.
			$out .= '<div class="insightweb-rec__seg" role="group" aria-label="' . esc_attr__( 'Your decision', 'insightweb' ) . '">';
			foreach ( array( 'act', 'investigate', 'monitor', 'hold' ) as $d ) {
				$on   = $v['decision'] === $d;
				// The pressed decision also carries a check icon, so the state does not rely on colour or weight alone.
				$out .= '<button type="submit" name="decision" value="' . esc_attr( $d ) . '" aria-pressed="' . ( $on ? 'true' : 'false' ) . '" class="insightweb-rec__seg-btn">' . ( $on ? insightweb_icon( 'check' ) . ' ' : '' ) . esc_html( insightweb_rec_decision_label( $d ) ) . '</button>';
			}
			if ( 'none' !== $v['decision'] ) {
				$out .= '<button type="submit" name="decision" value="none" class="insightweb-rec__seg-btn insightweb-rec__seg-clear">' . esc_html__( 'Clear decision', 'insightweb' ) . '</button>';
			}
			$out .= '</div></form>';
		}
		if ( 'open' === $state ) {
			$out .= insightweb_rec_act_open( $id, 'done', $view, '', insightweb_rec_keep_inputs( $ctx ) );
			$out .= '<label><span>' . esc_html__( 'What was changed (one line)', 'insightweb' ) . '</span><input type="text" name="what" maxlength="255"></label>';
			$out .= insightweb_btn( __( 'Mark done', 'insightweb' ), 'check', array( 'type' => 'submit', 'size' => 'sm', 'variant' => 'primary' ) ) . '</form>';
		}
		if ( in_array( $state, array( 'open', 'deferred' ), true ) ) {
			$out .= insightweb_rec_act_open( $id, 'reject', $view, '', insightweb_rec_keep_inputs( $ctx ) );
			$out .= '<label><span>' . esc_html__( 'Reason', 'insightweb' ) . '</span><select name="reason">';
			foreach ( insightweb_rec_reasons() as $k => $label ) {
				$out .= '<option value="' . esc_attr( $k ) . '">' . esc_html( $label ) . '</option>';
			}
			$out .= '</select></label>' . insightweb_btn( __( 'Reject', 'insightweb' ), 'x', array( 'type' => 'submit', 'size' => 'sm', 'variant' => 'ghost' ) ) . '</form>';
			$out .= insightweb_rec_act_open( $id, 'link', $view, '', insightweb_rec_keep_inputs( $ctx ) );
			$out .= '<label><span>' . esc_html__( 'Another recommendation (start typing its title)', 'insightweb' ) . '</span><input type="text" name="other" list="insightweb-rec-ids" autocomplete="off"></label>';
			$out .= insightweb_btn( __( 'This waits on it', 'insightweb' ), 'add', array( 'type' => 'submit', 'size' => 'sm', 'variant' => 'ghost', 'name' => 'kind', 'value' => 'depends' ) );
			$out .= insightweb_btn( __( 'Bundle with it', 'insightweb' ), 'add', array( 'type' => 'submit', 'size' => 'sm', 'variant' => 'ghost', 'name' => 'kind', 'value' => 'bundle' ) ) . '</form>';
		}
		if ( 'open' !== $state && insightweb_rec_can_move( $state, 'open' ) ) {
			$out .= insightweb_rec_act_open( $id, 'putback', $view, '', insightweb_rec_keep_inputs( $ctx ) ) . insightweb_btn( __( 'Put back', 'insightweb' ), 'refresh', array( 'type' => 'submit', 'size' => 'sm' ) ) . '</form>';
		}
		$out .= '</div>';
	}

	// The other items about the same page: each keeps its own record, and its own address.
	if ( $v['linked'] ) {
		$out .= '<div class="insightweb-rec__block"><h4>' . esc_html__( 'Also about this page', 'insightweb' ) . '</h4><ul class="insightweb-recs">';
		foreach ( $v['linked'] as $l ) {
			$out .= insightweb_rec_row( $l, $ctx );
		}
		$out .= '</ul></div>';
	}
	return $out . '</div></div>';
}

/**
 * The address of this screen with the current kind and page kept, and these arguments added.
 *
 * @param array $ctx   The screen's context (view, group, page).
 * @param array $extra Arguments to add (for example the item).
 */
function insightweb_rec_address( array $ctx, array $extra = array() ): string {
	$args = array( 'view' => (string) ( $ctx['view'] ?? 'open' ) );
	if ( ! empty( $ctx['group'] ) ) {
		$args['rec_group'] = (string) $ctx['group'];
	}
	if ( (int) ( $ctx['page'] ?? 1 ) > 1 ) {
		$args['rec_page'] = (int) $ctx['page'];
	}
	return add_query_arg( $extra + $args, insightweb_si_url( 'recommendations' ) );
}

/**
 * The screen around a list: the list and, when an item is asked for, its inspector beside it (CSS puts it in its place
 * below 1024 px). With no item asked for, the list stands alone.
 *
 * @param string  $list   The list, as drawn.
 * @param array   $ctx    The screen's context; focus is the item asked for.
 * @param array[] $pool   Views the item may be among (with their other items).
 * @param array[] $groups The kinds of the open view, for the item's place in its kind; empty for the other views.
 */
function insightweb_rec_screen( string $list, array $ctx, array $pool, array $groups ): string {
	$item = '' !== (string) ( $ctx['focus'] ?? '' ) ? insightweb_rec_find_view( $pool, (string) $ctx['focus'] ) : null;
	if ( null === $item ) {
		return '<div class="insightweb-rec-screen">' . $list . '</div>';
	}
	$pos  = insightweb_rec_view_position( $groups, (string) $item['id'] );
	$head = '<p class="insightweb-rec-insp__back"><a href="' . esc_url( insightweb_rec_address( $ctx ) ) . '">' . esc_html__( 'Back to the list', 'insightweb' ) . '</a>';
	if ( $pos ) {
		/* translators: 1: this item's place in its kind, 2: items in its kind. */
		$head .= ' <span class="insightweb-rec-insp__n">' . esc_html( sprintf( __( '%1$s of %2$s', 'insightweb' ), number_format_i18n( $pos['n'] ), number_format_i18n( $pos['of'] ) ) ) . '</span>';
	}
	$head .= '</p>';
	return '<div class="insightweb-rec-screen has-insp"><div class="insightweb-rec-screen__list">' . $list . '</div><aside class="insightweb-rec-insp" id="insightweb-insp" aria-labelledby="insightweb-insp-h">' . $head . insightweb_rec_inspector( $item, $ctx ) . '</aside></div>';
}

/**
 * One list of items, at most INSIGHTWEB_REC_VIEW_MAX, with a line when there are more.
 *
 * @param array[] $views Views.
 * @param array   $ctx   See insightweb_rec_render_item().
 */
function insightweb_rec_render_list( array $views, array $ctx ): string {
	$out = '<ul class="insightweb-recs">';
	foreach ( array_slice( $views, 0, INSIGHTWEB_REC_VIEW_MAX ) as $v ) {
		$out .= insightweb_rec_row( $v, $ctx );
	}
	$out .= '</ul>';
	if ( count( $views ) > INSIGHTWEB_REC_VIEW_MAX ) {
		/* translators: 1: shown, 2: all. */
		$out .= '<p class="description">' . esc_html( sprintf( __( 'Showing the first %1$d of %2$d.', 'insightweb' ), INSIGHTWEB_REC_VIEW_MAX, count( $views ) ) ) . '</p>';
	}
	return $out;
}

/** The address of this screen with these arguments added. The view is open unless the arguments say otherwise. */
function insightweb_rec_url( array $args = array() ): string {
	return add_query_arg( $args + array( 'view' => 'open' ), insightweb_si_url( 'recommendations' ) );
}

/**
 * One place of the open view: its heading and intro, a group selector (links, so it works with scripts off), the
 * selected group's page of at most INSIGHTWEB_REC_VIEW_MAX items, and Previous and Next when there is more than one page.
 * The group and page come from the address (rec_group, rec_page). A group that is not in this place is not selected here.
 *
 * @param array[] $groups Groups of this place (insightweb_rec_view_place_groups()).
 * @param string  $key    The group the address asks for, or ''.
 * @param int     $page   The page the address asks for, for the selected group only.
 * @param string  $empty  What the place says when it has nothing.
 * @param array   $ctx    See insightweb_rec_render_item().
 */
function insightweb_rec_render_place( string $id, string $title, string $intro, array $groups, string $key, int $page, string $empty, array $ctx ): string {
	$out = '<section class="insightweb-rec-place" id="' . esc_attr( $id ) . '" aria-labelledby="' . esc_attr( $id ) . '-h"><h2 id="' . esc_attr( $id ) . '-h">' . esc_html( $title ) . '</h2>';
	$out .= '<p class="description">' . esc_html( $intro ) . '</p>';
	if ( ! $groups ) {
		return $out . '<p>' . esc_html( $empty ) . '</p></section>';
	}
	$sel    = insightweb_rec_view_select_group( $groups, $key );
	$chosen = $groups[0];
	$out   .= '<nav class="insightweb-rec__groups" aria-label="' . esc_attr( sprintf( /* translators: %s: name of a place. */ __( 'Kinds in %s', 'insightweb' ), $title ) ) . '"><ul>';
	foreach ( $groups as $g ) {
		$is = (string) $g['key'] === $sel;
		if ( $is ) {
			$chosen = $g;
		}
		$out .= '<li><a href="' . esc_url( insightweb_rec_url( array( 'rec_group' => (string) $g['key'] ) ) ) . '"' . ( $is ? ' aria-current="true"' : '' ) . '>' . esc_html( (string) $g['label'] ) . ' <span class="insightweb-rec__count">' . esc_html( number_format_i18n( count( $g['views'] ) ) ) . '</span></a></li>';
	}
	$out .= '</ul></nav>';
	// Title search, shown only once the kind has more than one page of rows: the query narrows the kind before it is paged.
	$search = count( (array) $chosen['views'] ) > INSIGHTWEB_REC_VIEW_MAX;
	$q      = $search ? trim( (string) ( $ctx['q'] ?? '' ) ) : '';
	if ( $search ) {
		$out .= '<form class="insightweb-rec__search" role="search" method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '">'
			. '<input type="hidden" name="page" value="' . esc_attr( defined( 'INSIGHTWEB_SI_SLUG' ) ? INSIGHTWEB_SI_SLUG : 'insightweb' ) . '"><input type="hidden" name="tab" value="recommendations">'
			. '<input type="hidden" name="view" value="' . esc_attr( (string) ( $ctx['view'] ?? 'open' ) ) . '"><input type="hidden" name="rec_group" value="' . esc_attr( (string) $chosen['key'] ) . '">'
			. '<label><span class="screen-reader-text">' . esc_html__( 'Search titles', 'insightweb' ) . '</span><input type="search" name="rec_q" value="' . esc_attr( $q ) . '" placeholder="' . esc_attr__( 'Search titles', 'insightweb' ) . '"></label> '
			. '<button type="submit" class="button">' . esc_html__( 'Search', 'insightweb' ) . '</button></form>';
	}
	$views = '' !== $q ? insightweb_rec_view_title_match( (array) $chosen['views'], $q ) : (array) $chosen['views'];
	$pg    = insightweb_rec_view_page( $views, $sel === $key ? $page : 1 );
	$out .= insightweb_rec_render_list( $pg['rows'], $ctx + array( 'group' => (string) $chosen['key'], 'page' => $pg['page'] ) );
	$out .= '<div class="insightweb-rec__pager"><p class="description">' . esc_html( sprintf( /* translators: 1: first item shown, 2: last item shown, 3: items in the kind, 4: the kind. */ __( 'Showing %1$s to %2$s of %3$s in %4$s.', 'insightweb' ), number_format_i18n( $pg['from'] ), number_format_i18n( $pg['to'] ), number_format_i18n( $pg['total'] ), (string) $chosen['label'] ) ) . '</p>';
	if ( $pg['pages'] > 1 ) {
		$base = array( 'rec_group' => (string) $chosen['key'] ) + ( '' !== $q ? array( 'rec_q' => $q ) : array() );
		$prev = $pg['page'] > 1 ? '<a href="' . esc_url( insightweb_rec_url( $base + array( 'rec_page' => $pg['page'] - 1 ) ) ) . '">' . esc_html__( 'Previous', 'insightweb' ) . '</a>' : '<span aria-disabled="true">' . esc_html__( 'Previous', 'insightweb' ) . '</span>';
		$next = $pg['page'] < $pg['pages'] ? '<a href="' . esc_url( insightweb_rec_url( $base + array( 'rec_page' => $pg['page'] + 1 ) ) ) . '">' . esc_html__( 'Next', 'insightweb' ) . '</a>' : '<span aria-disabled="true">' . esc_html__( 'Next', 'insightweb' ) . '</span>';
		$out .= '<p class="insightweb-rec__pagelinks">' . $prev . ' ' . $next . '</p>';
	}
	return $out . '</div></section>';
}

/**
 * The empty state before the first run, and under it today's list worked out on the fly, marked as a preview.
 *
 * @param int   $limit How many items to work out.
 * @param array $ctx   The page's context, so a preview row opens its item in the inspector.
 */
function insightweb_rec_render_no_run( int $limit, array $ctx = array() ): string {
	$out  = insightweb_state( 'empty', __( 'No run is stored yet', 'insightweb' ), __( 'The first run happens with the next daily job. To start one by hand, run: wp insightweb rec-run', 'insightweb' ) );
	$list = function_exists( 'insightweb_recommendations' ) ? insightweb_recommendations( $limit ) : array();
	if ( ! $list ) {
		return $out;
	}
	$out .= '<h3>' . esc_html__( 'Preview', 'insightweb' ) . '</h3><p class="description">' . esc_html__( 'Worked out now from the stored rows, and not saved. Nothing can be decided or marked here until a run is stored; the order and the figures may differ then.', 'insightweb' ) . '</p>';
	// A preview row opens its item in the same inspector as the stored list, with no actions (preview): the address carries rec.
	$views          = insightweb_rec_view_groups( $list );
	$ctx['preview'] = true;
	return $out . insightweb_rec_screen( insightweb_rec_render_list( $views, $ctx ), $ctx, $views, array() );
}

/** The tab. */
/**
 * The Indexing view: the open not-indexed groups in queue order (insightweb_index_queue()), groups left out on purpose
 * listed apart. Reads the stored rows only; the order does not change the rules' output.
 *
 * @param array[] $rows Rows from insightweb_rec_list().
 */
function insightweb_rec_render_indexing( array $rows ): void {
	$items = array();
	foreach ( $rows as $r ) {
		if ( 'not-indexed' !== ( $r['type'] ?? '' ) || 'open' !== ( $r['state'] ?? '' ) ) {
			continue;
		}
		$p       = is_array( $r['payload'] ?? null ) ? $r['payload'] : array();
		$class   = is_scalar( $p['index_class'] ?? null ) ? (string) $p['index_class'] : 'other';
		$items[] = array(
			'id'      => (string) ( $r['id'] ?? '' ),
			'class'   => $class,
			'impr'    => (int) ( $p['impr'] ?? 0 ),
			'role'    => 'other', // Page roles are not classed yet: every group takes the other weight.
			'pages'   => (int) ( $p['member_count'] ?? $p['group_size'] ?? 0 ),
			'title'   => (string) ( $r['title'] ?? '' ),
			'section' => (string) ( $p['section'] ?? '' ),
		);
	}
	$q = insightweb_index_queue( $items, insightweb_index_role_weights() );
	echo '<p class="description">' . esc_html__( 'Not-indexed groups in value order: the 28-day impressions of their pages, plus a role weight times the page count (at most 50). Impressions not known count as 0. Groups left out on purpose are listed apart.', 'insightweb' ) . '</p>';
	if ( ! $q['queue'] && ! $q['intended'] ) {
		echo insightweb_state( 'empty', __( 'Nothing to queue', 'insightweb' ), __( 'No open not-indexed group in the last run.', 'insightweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		return;
	}
	$table = static function ( array $list, string $head ): string {
		$out = '<h3>' . esc_html( $head ) . '</h3><table class="insightweb-table"><thead><tr><th scope="col">' . esc_html__( 'Group', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Impressions', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Pages', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Value', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Action', 'insightweb' ) . '</th></tr></thead><tbody>';
		foreach ( $list as $e ) {
			$out .= '<tr><td>' . esc_html( $e['title'] ) . '</td><td class="insightweb-num">' . esc_html( number_format_i18n( (int) $e['impr'] ) ) . '</td><td class="insightweb-num">' . esc_html( number_format_i18n( (int) $e['pages'] ) ) . '</td><td class="insightweb-num">' . esc_html( number_format_i18n( (int) round( (float) $e['value'] ) ) ) . '</td><td>' . esc_html( insightweb_index_action( (string) $e['class'] ) ) . '</td></tr>';
		}
		return $out . '</tbody></table>';
	};
	// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- each table is escaped where built.
	if ( $q['queue'] ) {
		echo $table( $q['queue'], __( 'Queue', 'insightweb' ) );
	}
	if ( $q['intended'] ) {
		echo $table( $q['intended'], __( 'Left out on purpose', 'insightweb' ) );
	}
	// phpcs:enable
}

function insightweb_page_recommendations(): void {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- view, message and which item to open only.
	$view    = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'open';
	$msg     = isset( $_GET['rec_msg'] ) ? sanitize_key( wp_unslash( $_GET['rec_msg'] ) ) : '';
	$focus   = isset( $_GET['rec'] ) ? preg_replace( '/[^a-f0-9]/', '', sanitize_text_field( wp_unslash( $_GET['rec'] ) ) ) : '';
	$history = isset( $_GET['history'] ) ? preg_replace( '/[^a-f0-9]/', '', sanitize_text_field( wp_unslash( $_GET['history'] ) ) ) : '';
	$group   = isset( $_GET['rec_group'] ) ? sanitize_key( wp_unslash( $_GET['rec_group'] ) ) : '';
	$rec_q   = isset( $_GET['rec_q'] ) ? sanitize_text_field( wp_unslash( $_GET['rec_q'] ) ) : '';
	$rec_ctx = isset( $_GET['rec_context'] ) ? sanitize_key( wp_unslash( $_GET['rec_context'] ) ) : '';
	$page    = isset( $_GET['rec_page'] ) ? absint( wp_unslash( $_GET['rec_page'] ) ) : 1;
	// phpcs:enable
	$views = insightweb_rec_view_states();
	$view  = ( isset( $views[ $view ] ) || 'indexing' === $view ) ? $view : 'open';
	list( $tone, $text ) = insightweb_rec_view_message( $msg );
	if ( '' !== $text ) {
		wp_admin_notice( esc_html( $text ), array( 'type' => $tone, 'additional_classes' => array( 'inline' ) ) );
	}
	echo '<p>' . esc_html( sprintf( /* translators: %d: days. */ __( 'What the stored figures suggest. Fix first comes before the ranked list; Investigate holds what cannot be ranked yet. Open an item for its evidence. Mark one done when you have acted on it: it is checked about %d days later against the rest of the site, and impact is counted per 28 days.', 'insightweb' ), insightweb_rec_check_wait_days() ) ) . '</p>';

	$data = insightweb_rec_screen_data();
	$log  = insightweb_rec_log();
	// The window the figures cover, in words: the day of the stored run, the same window the rules use.
	$period = '';
	if ( $data['run'] && preg_match( '/(\d{4}-\d{2}-\d{2})/', (string) ( $data['run']['run_id'] ?? '' ), $day ) && defined( 'INSIGHTWEB_REC_WINDOW_DAYS' ) ) {
		$win    = insightweb_rec_window( $day[1] );
		$period = insightweb_rec_view_period_line( INSIGHTWEB_REC_WINDOW_DAYS, ( new DateTimeImmutable( $win['to'] ) )->format( 'j M Y' ) );
	}
	$ctx  = array(
		'view'        => $view,
		'data'        => $data,
		'log'         => $log,
		'can'         => current_user_can( insightweb_si_cap() ),
		'focus'       => $focus,
		'history'     => $history,
		'group'       => $group,
		'page'        => $page,
		'context_all' => 'all' === $rec_ctx,
		'q'           => $rec_q,
		'period'      => $period,
	);

	// A latest run that failed and judged nothing: say why, with the date of the list still shown (G3).
	$latest = function_exists( 'insightweb_rec_latest_attempt' ) ? insightweb_rec_latest_attempt() : array();
	if ( $data['run'] && $latest && 'failed' === (string) $latest['status'] && 0 === (int) $latest['accepted'] ) {
		$why = insightweb_rec_attempt_rules( (string) $latest['attempt_id'] )['why'];
		echo '<p class="description">' . esc_html( insightweb_rec_view_failed_line( $why, wp_date( 'j M Y', insightweb_rec_unix( (string) $latest['ran_at'] ) ), wp_date( 'j M Y', insightweb_rec_unix( (string) $data['run']['ran_at'] ) ) ) ) . '</p>';
	}

	// The last run, the track record, and the sources the run could not judge.
	if ( $data['run'] ) {
		$line = insightweb_rec_view_last_run_line( wp_date( 'j M Y, H:i', insightweb_rec_unix( (string) $data['run']['ran_at'] ) ), (int) $data['run']['items'] );
		$rec  = insightweb_rec_view_record( $log );
		if ( array_sum( $rec ) ) {
			/* translators: 1: checked count, 2: helped, 3: no change, 4: worse. */
			$line .= ' ' . sprintf( __( 'Track record: of %1$d checked, %2$d helped, %3$d no change, %4$d worse, each compared with the figures when it was marked done.', 'insightweb' ), array_sum( $rec ), $rec['helped'], $rec['same'], $rec['worse'] );
		}
		echo '<p class="description">' . esc_html( $line ) . '</p>';
		$rules = insightweb_rec_view_run_rules( insightweb_rec_attempt_rules( (string) ( $data['run']['attempt_id'] ?? '' ) ), insightweb_rec_registry(), insightweb_rec_type_labels() );
		$unjudged = insightweb_rec_view_unjudged_line( (array) $rules['sources'] );
		if ( '' !== $unjudged ) {
			echo '<p class="insightweb-rec__status">' . esc_html( $unjudged ) . ' <a href="' . esc_url( add_query_arg( 'section', 'connections', insightweb_si_url( 'settings' ) ) ) . '">' . esc_html__( 'Test connection', 'insightweb' ) . '</a></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		// A partial run, or a run the per-rule quota cut: say which rules were not judged and what is not shown.
		if ( $rules['not_judged'] || $rules['cut'] ) {
			echo '<ul class="description">';
			foreach ( array_merge( $rules['not_judged'], $rules['cut'] ) as $rule_line ) {
				echo '<li>' . esc_html( $rule_line ) . '</li>';
			}
			echo '</ul>';
		}
		// The rule set is for support, not for the owner's decision: it is kept here, out of the status line.
		echo '<details class="insightweb-rec__run"><summary>' . esc_html__( 'Run details', 'insightweb' ) . '</summary><p>' . esc_html( sprintf( /* translators: %d: rule set version. */ __( 'Rule set %d.', 'insightweb' ), (int) $data['run']['rule_version'] ) ) . '</p><p>' . esc_html__( 'Score: each item has a score from 0 to 100. It is kept with the item and is not drawn on the rows.', 'insightweb' ) . '</p></details>';
	}

	// The views, as pills: links with counts, the current one marked.
	$counts = insightweb_rec_view_counts( $data['rows'] );
	$links  = array();
	foreach ( $views as $k => $state ) {
		$links[] = '<li><a class="insightweb-rec__pill" href="' . esc_url( add_query_arg( 'view', $k, insightweb_si_url( 'recommendations' ) ) ) . '"' . ( $k === $view ? ' aria-current="page"' : '' ) . '>' . esc_html( insightweb_rec_view_state_label( $k ) ) . ' <span class="insightweb-rec__count">' . esc_html( number_format_i18n( (int) $counts[ $k ] ) ) . '</span></a></li>';
	}
	$links[] = '<li><a class="insightweb-rec__pill insightweb-rec__pill--apart" href="' . esc_url( add_query_arg( 'view', 'indexing', insightweb_si_url( 'recommendations' ) ) ) . '"' . ( 'indexing' === $view ? ' aria-current="page"' : '' ) . '>' . esc_html__( 'Indexing', 'insightweb' ) . '</a></li>';
	echo '<nav class="insightweb-rec__pills" aria-label="' . esc_attr__( 'Recommendation views', 'insightweb' ) . '"><ul>' . implode( '', $links ) . '</ul></nav>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.

	// The ids offered when a dependency or a bundle is added: the open and deferred issues, once for the whole page.
	echo '<datalist id="insightweb-rec-ids">';
	foreach ( $data['rows'] as $r ) {
		if ( in_array( $r['state'], array( 'open', 'deferred' ), true ) ) {
			echo '<option value="' . esc_attr( (string) $r['id'] ) . '">' . esc_html( (string) $r['title'] ) . '</option>';
		}
	}
	echo '</datalist>';

	if ( 'indexing' === $view ) {
		insightweb_rec_render_indexing( $data['rows'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		return;
	}
	if ( 'open' === $view ) {
		if ( ! $data['run'] ) {
			echo insightweb_rec_render_no_run( INSIGHTWEB_REC_VIEW_MAX, $ctx ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
			return;
		}
		$track      = insightweb_rec_track_map( insightweb_rec_track_counts() );
		$open_views = insightweb_rec_view_groups( insightweb_rec_view_open_rows( $data['rows'], $track ) );
		$pg         = insightweb_rec_view_place_groups( $open_views );
		if ( ! array_filter( $pg ) ) {
			echo insightweb_state( 'empty', __( 'Nothing to recommend', 'insightweb' ), __( 'The last run found nothing that is still open.', 'insightweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
			return;
		}
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- every list is escaped where it is built.
		$kinds      = array_merge( $pg['fix_first'], $pg['ranked'], $pg['investigate'] );
		ob_start();
		echo insightweb_rec_render_place( 'insightweb-rec-place-fix', __( 'Fix first', 'insightweb' ), __( 'Problems that stop a page from being found or read. They are not ranked against the list below: fix them before it.', 'insightweb' ), $pg['fix_first'], $group, $page, __( 'Nothing to fix first.', 'insightweb' ), $ctx );
		echo insightweb_rec_render_place( 'insightweb-rec-place-ranked', __( 'Ranked by priority', 'insightweb' ), __( 'Best first: the extra clicks expected in 28 days, weighed by how sure the figures are.', 'insightweb' ), $pg['ranked'], $group, $page, __( 'Nothing ranked.', 'insightweb' ), $ctx );
		echo insightweb_rec_render_place( 'insightweb-rec-place-investigate', __( 'Investigate', 'insightweb' ), __( 'Not ranked: an input needed to work out the impact is missing, or a signal challenges the trigger. Each names what is missing.', 'insightweb' ), $pg['investigate'], $group, $page, __( 'Nothing to investigate.', 'insightweb' ), $ctx );
		// phpcs:enable
		$list_html = (string) ob_get_clean();
		echo insightweb_rec_screen( $list_html, $ctx, $open_views, $kinds ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		return;
	}

	$rows = array_values( array_filter( $data['rows'], static fn( $r ) => $views[ $view ] === $r['state'] ) );
	usort( $rows, static fn( $a, $b ) => (int) $b['state_at'] <=> (int) $a['state_at'] ); // newest change first
	if ( ! $rows ) {
		$empty = array(
			'deferred' => array( __( 'Nothing held', 'insightweb' ), __( 'A recommendation you hold waits here until its review date.', 'insightweb' ) ),
			'rejected' => array( __( 'Nothing rejected', 'insightweb' ), __( 'Recommendations you reject are kept here with their reason.', 'insightweb' ) ),
			'done'     => array( __( 'Nothing waiting for its check', 'insightweb' ), __( 'Mark an open recommendation done after you act on it.', 'insightweb' ) ),
			'checked'  => array( __( 'Nothing checked yet', 'insightweb' ), sprintf( /* translators: %d: days. */ __( 'A done recommendation is checked about %d days after you mark it.', 'insightweb' ), insightweb_rec_check_wait_days() ) ),
			'gone'     => array( __( 'Nothing here', 'insightweb' ), __( 'An open recommendation that a complete run no longer finds moves here, with its history.', 'insightweb' ) ),
		);
		echo insightweb_state( 'empty', $empty[ $view ][0], $empty[ $view ][1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		return;
	}
	$views_list = array_map( 'insightweb_rec_view_item', $rows );
	echo insightweb_rec_screen( insightweb_rec_render_list( $views_list, $ctx ), $ctx, $views_list, array() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}

add_action( 'insightweb_si_tab_recommendations', 'insightweb_page_recommendations' );

/**
 * One action from the tab, carried out. Returns the message code for the screen (insightweb_rec_view_message()).
 *
 * @param string $do   decide, done, reject, putback, link, unlink or unbundle.
 * @param string $id   Issue id.
 * @param array  $in   decision, review, hold_reason, what, reason, other, kind (already unslashed and sanitised).
 */
function insightweb_rec_act( string $do, string $id, array $in ): string {
	if ( 1 !== preg_match( '/^[a-f0-9]{12}$/', $id ) || ! insightweb_rec_ensure() || ! insightweb_rec_issue( $id ) ) {
		return 'none';
	}
	switch ( $do ) {
		case 'decide':
			$decision = (string) ( $in['decision'] ?? '' );
			if ( 'hold' === $decision && '' === trim( (string) ( $in['hold_reason'] ?? '' ) ) ) {
				return 'nohold';
			}
			$ok = insightweb_rec_set_decision(
				$id,
				$decision,
				array(
					'hold_reason' => (string) ( $in['hold_reason'] ?? '' ),
					'review'      => (string) ( $in['review'] ?? '' ),
				)
			);
			return $ok ? ( 'hold' === $decision ? 'held' : 'decided' ) : 'none';
		case 'done':
			return insightweb_rec_set_state( $id, 'done', array( 'what' => mb_substr( trim( (string) ( $in['what'] ?? '' ) ), 0, 255 ) ) ) ? 'done' : 'none';
		case 'reject':
			return insightweb_rec_set_state( $id, 'rejected', array( 'reason' => (string) ( $in['reason'] ?? '' ) ) ) ? 'rejected' : 'none';
		case 'putback':
			return insightweb_rec_put_back( $id ) ? 'open' : 'none';
		case 'unlink':
			return insightweb_rec_link_remove( 'depends', $id, (string) ( $in['other'] ?? '' ) ) ? 'unlinked' : 'none';
		case 'unbundle':
			return insightweb_rec_link_remove( 'bundle', $id, (string) ( $in['other'] ?? '' ) ) ? 'unbundle' : 'none';
		case 'link':
			$other = insightweb_rec_view_pick_id( (string) ( $in['other'] ?? '' ) );
			if ( '' === $other || ! insightweb_rec_issue( $other ) ) {
				return 'missing';
			}
			if ( $other === $id ) {
				return 'self';
			}
			if ( 'bundle' === ( $in['kind'] ?? '' ) ) {
				// Join the other one's bundle when it has one; otherwise the two make a new bundle.
				foreach ( insightweb_rec_edges( 'bundle' ) as $e ) {
					if ( $e[0] === $other ) {
						$r = insightweb_rec_link_add( 'bundle', $id, $e[1] );
						return 'ok' === $r ? 'bundled' : $r;
					}
				}
				return '' !== insightweb_rec_bundle_add( array( $id, $other ) ) ? 'bundled' : 'none';
			}
			$r = insightweb_rec_link_add( 'depends', $id, $other );
			return 'ok' === $r ? 'linked' : $r;
	}
	return 'none';
}

add_action(
	'admin_post_insightweb_rec_act',
	function () {
		check_admin_referer( 'insightweb_rec_act' );
		if ( ! current_user_can( function_exists( 'insightweb_si_cap' ) ? insightweb_si_cap() : 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'insightweb' ), '', array( 'response' => 403 ) );
		}
		$id   = isset( $_POST['rec'] ) ? preg_replace( '/[^a-f0-9]/', '', sanitize_text_field( wp_unslash( $_POST['rec'] ) ) ) : '';
		$do   = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$view = isset( $_POST['view'] ) ? sanitize_key( wp_unslash( $_POST['view'] ) ) : '';
		$in   = array();
		foreach ( array( 'decision', 'reason', 'kind' ) as $k ) {
			$in[ $k ] = isset( $_POST[ $k ] ) ? sanitize_key( wp_unslash( $_POST[ $k ] ) ) : '';
		}
		foreach ( array( 'review', 'hold_reason', 'what', 'other' ) as $k ) {
			$in[ $k ] = isset( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) : '';
		}
		$args = array(
			'rec_msg' => insightweb_rec_act( $do, (string) $id, $in ),
			'rec'     => (string) $id,
		);
		if ( '' !== $view ) {
			$args['view'] = $view;
		}
		// The list the decision was made on comes back with it, so the swap draws the same kind and page.
		$group = isset( $_POST['rec_group'] ) ? sanitize_key( wp_unslash( $_POST['rec_group'] ) ) : '';
		$page  = isset( $_POST['rec_page'] ) ? absint( wp_unslash( $_POST['rec_page'] ) ) : 0;
		if ( '' !== $group ) {
			$args['rec_group'] = $group;
		}
		if ( $page > 1 ) {
			$args['rec_page'] = $page;
		}
		wp_safe_redirect( add_query_arg( $args, insightweb_si_url( 'recommendations' ) ) . '#insightweb-rec-' . $id );
		exit;
	}
);
