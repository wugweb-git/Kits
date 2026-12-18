<?php
/**
 * The Workers tab (admin.php?page=sourceweb-sourcing&tab=workers, under Setup): every worker the site knows, with its last
 * report and status; its runs; Run now; add, change and delete a planned worker.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_post_sourceweb_scr_worker_run', 'sourceweb_scr_handle_worker_run' );

/** Run now for one worker: the same check and the same call as the route. */
function sourceweb_scr_handle_worker_run(): void {
	sourceweb_scr_guard( 'sourceweb_scr_worker_run', sourceweb_scr_cap() );
	$id = isset( $_POST['worker'] ) ? sanitize_key( wp_unslash( $_POST['worker'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by sourceweb_scr_guard().
	$w  = sourceweb_worker( $id );
	if ( ! $w || ! sourceweb_workers_can_run( $w ) ) {
		sourceweb_scr_back( 'workers', 'error', __( 'Run now is not available for this worker.', 'sourceweb' ) );
	}
	$res = sourceweb_workers_run_now( $w['file'] );
	if ( true !== $res ) {
		sourceweb_scr_back( 'workers', 'error', $w['name'] . ': ' . __( 'not started', 'sourceweb' ) . ' — ' . $res->get_error_message() );
	}
	sourceweb_scr_back( 'workers', 'success', $w['name'] . ': ' . __( 'started on GitHub. Its start report appears here within a minute or two.', 'sourceweb' ) );
}


/**
 * Workers: every worker the site knows, with its last report and status; its runs; add, change and delete a planned
 * worker. Run now is a button on each worker that can run (a GitHub token and the workers repository are set in wp-config.php).
 */
function sourceweb_page_workers(): void {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- which view to show; nothing is saved.
	$runs = isset( $_GET['sw_runs'] ) ? sanitize_key( wp_unslash( $_GET['sw_runs'] ) ) : '';
	$edit = isset( $_GET['sw_edit'] ) ? sanitize_key( wp_unslash( $_GET['sw_edit'] ) ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	if ( '' !== $runs ) {
		sourceweb_section_workers_runs( $runs );
		return;
	}
	if ( '' !== $edit ) {
		sourceweb_section_workers_form( $edit );
		return;
	}
	$q   = sourceweb_scr_query();
	$res = sourceweb_scr_data( 'sourceweb_rest_workers', $q );
	echo '<p>' . esc_html__( 'The scheduled and manual jobs that fetch, check and tidy items, each with its last report and whether it is late or failing. A worker runs outside WordPress (GitHub Actions) and reports to this site when it starts and ends.', 'sourceweb' ) . '</p>';
	if ( ! empty( $res['runOff'] ) ) {
		sourceweb_scr_limit( __( 'Run now is off: it needs a GitHub token and the workers repository. Add SOURCEWEB_GITHUB_TOKEN (a fine-grained token for that repository only, with Actions read and write) and SOURCEWEB_WORKERS_REPO (owner/name) to wp-config.php. Until then, start a worker from GitHub Actions.', 'sourceweb' ) );
	}
	echo sourceweb_actions( sourceweb_btn( __( 'Add a planned worker', 'sourceweb' ), 'add', array( 'href' => sourceweb_scr_url( 'workers', array( 'sw_edit' => 'new' ) ) ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	sourceweb_scr_list(
		'workers',
		$res,
		array(
			'title'    => array(
				__( 'Worker', 'sourceweb' ),
				true,
				static fn( $r ) => '<strong>' . esc_html( (string) $r['title'] ) . '</strong>' . ( '' !== (string) $r['what'] ? '<br><span class="sourceweb-meta">' . esc_html( (string) $r['what'] ) . '</span>' : '' ),
			),
			'group'    => array( __( 'Group', 'sourceweb' ), true, static fn( $r ) => esc_html( (string) $r['groupLabel'] ) ),
			'schedule' => array( __( 'Schedule', 'sourceweb' ), false, static fn( $r ) => esc_html( (string) $r['schedule'] ) . ( '' !== (string) $r['late'] ? '<br><span class="sourceweb-meta">' . esc_html( (string) $r['late'] ) . '</span>' : '' ) ),
			'last_run' => array(
				__( 'Last run', 'sourceweb' ),
				true,
				static function ( $r ) {
					$l = $r['last'];
					if ( ! is_array( $l ) ) {
						return '–';
					}
					return esc_html( (string) $l['label'] ) . '<br><span class="sourceweb-meta">' . esc_html( trim( (string) $l['when'] . ( '' !== (string) $l['took'] ? ' · ' . $l['took'] : '' ) ) ) . ( '' !== (string) $l['counts'] ? '<br>' . esc_html( (string) $l['counts'] ) : '' ) . '</span>';
				},
			),
			'status'   => array(
				__( 'Status', 'sourceweb' ),
				true,
				static fn( $r ) => sourceweb_pill( 'failing' === $r['status'] ? 'error' : ( 'late' === $r['status'] ? 'warning' : ( 'active' === $r['status'] ? 'success' : ( 'waiting' === $r['status'] ? 'info' : 'neutral' ) ) ), (string) $r['statusLabel'] ) . ( '' !== (string) $r['statusNote'] ? '<br><span class="sourceweb-meta">' . esc_html( (string) $r['statusNote'] ) . '</span>' : '' ) . ( '' !== (string) $r['problem'] ? '<br><span class="sourceweb-meta">' . esc_html( (string) $r['problem'] ) . '</span>' : '' ),
			),
			'keys'     => array( __( 'AI keys', 'sourceweb' ), false, static fn( $r ) => esc_html( (string) $r['keys'] ) ),
			'act'      => array(
				__( 'Actions', 'sourceweb' ),
				false,
				static function ( $r ) {
					$out = '<span class="sourceweb-btn-group">';
					if ( empty( $r['planned'] ) || (int) $r['lastAt'] > 0 ) {
						/* translators: %s: worker name. */
						$out .= sourceweb_btn( __( 'Runs', 'sourceweb' ), 'history', array( 'href' => sourceweb_scr_url( 'workers', array( 'sw_runs' => (string) $r['id'] ) ), 'size' => 'sm', 'aria_label' => sprintf( __( 'Runs of %s', 'sourceweb' ), (string) $r['title'] ) ) );
					}
					if ( ! empty( $r['canRun'] ) ) {
						/* translators: %s: worker name. */
						$out .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="sourceweb-inline"><input type="hidden" name="action" value="sourceweb_scr_worker_run"><input type="hidden" name="worker" value="' . esc_attr( (string) $r['id'] ) . '">' . wp_nonce_field( 'sourceweb_scr_worker_run', '_wpnonce', true, false ) . sourceweb_btn( __( 'Run now', 'sourceweb' ), 'play', array( 'type' => 'submit', 'size' => 'sm', 'aria_label' => sprintf( __( 'Run now: %s', 'sourceweb' ), (string) $r['title'] ) ) ) . '</form>';
					}
					/* translators: %s: worker name. */
					return $out . sourceweb_btn( __( 'Edit', 'sourceweb' ), 'edit', array( 'href' => sourceweb_scr_url( 'workers', array( 'sw_edit' => (string) $r['id'] ) ), 'size' => 'sm', 'aria_label' => sprintf( __( 'Edit %s', 'sourceweb' ), (string) $r['title'] ) ) ) . '</span>';
				},
			),
		),
		$q,
		__( 'Search workers', 'sourceweb' ),
		__( 'No workers.', 'sourceweb' )
	);

	echo '<h2>' . esc_html__( 'Run now log', 'sourceweb' ) . '</h2>';
	echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'When', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'Who', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'Worker', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'Result', 'sourceweb' ) . '</th></tr></thead><tbody>';
	if ( empty( $res['log'] ) ) {
		echo '<tr><td colspan="4">' . esc_html__( 'Nothing has been started from this site.', 'sourceweb' ) . '</td></tr>';
	}
	foreach ( (array) ( $res['log'] ?? array() ) as $l ) {
		echo '<tr>';
		foreach ( (array) $l as $cell ) {
			echo '<td>' . esc_html( (string) $cell ) . '</td>';
		}
		echo '</tr>';
	}
	echo '</tbody></table>';
}

/**
 * One worker's reported runs, newest first.
 *
 * @param string $id Worker id.
 */
function sourceweb_section_workers_runs( string $id ): void {
	$w = sourceweb_worker( $id );
	if ( ! $w ) {
		sourceweb_scr_limit( __( 'No such worker.', 'sourceweb' ) );
		echo sourceweb_actions( sourceweb_btn( __( 'Back to Workers', 'sourceweb' ), 'chevron-left', array( 'href' => sourceweb_scr_url( 'workers' ) ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		return;
	}
	$res = sourceweb_scr_data( 'sourceweb_rest_worker_runs', array( 'id' => $id ) );
	/* translators: %s: worker name. */
	echo '<h2>' . esc_html( sprintf( __( 'Runs of %s', 'sourceweb' ), (string) $w['name'] ) ) . '</h2>';
	echo sourceweb_actions( sourceweb_btn( __( 'Back to Workers', 'sourceweb' ), 'chevron-left', array( 'href' => sourceweb_scr_url( 'workers' ) ) ) . ( ! empty( $res['githubUrl'] ) ? sourceweb_btn( __( 'All runs on GitHub', 'sourceweb' ), 'external-link', array( 'href' => (string) $res['githubUrl'], 'target' => '_blank' ) ) : '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	/* translators: %d: number of runs kept. */
	echo '<p class="sourceweb-meta">' . esc_html( sprintf( __( 'The last %d runs the workflow reported are kept.', 'sourceweb' ), (int) ( $res['keep'] ?? 0 ) ) ) . '</p>';
	echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'When', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'Result', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'Took', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'Started', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'Counts', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'Commit', 'sourceweb' ) . '</th></tr></thead><tbody>';
	if ( empty( $res['rows'] ) ) {
		echo '<tr><td colspan="6">' . esc_html__( 'No run has been reported yet.', 'sourceweb' ) . '</td></tr>';
	}
	foreach ( (array) ( $res['rows'] ?? array() ) as $r ) {
		echo '<tr><td>' . ( '' !== (string) $r['link'] ? '<a href="' . esc_url( (string) $r['link'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( (string) $r['when'] ) . '</a>' : esc_html( (string) $r['when'] ) ) . '</td><td>' . esc_html( (string) $r['label'] ) . '</td><td>' . esc_html( (string) $r['took'] ) . '</td><td>' . esc_html( (string) $r['event'] ) . '</td><td>' . esc_html( (string) $r['counts'] ) . '</td><td>' . ( '' !== (string) $r['commitUrl'] ? '<a href="' . esc_url( (string) $r['commitUrl'] ) . '" target="_blank" rel="noopener noreferrer"><code>' . esc_html( (string) $r['commit'] ) . '</code></a>' : '' ) . '</td></tr>';
	}
	echo '</tbody></table>';
}

/**
 * A worker's form: its name, what it does, group and late limit; a planned worker also its id and schedule.
 *
 * @param string $id Worker id or 'new'.
 */
function sourceweb_section_workers_form( string $id ): void {
	$new = 'new' === $id;
	$w   = $new ? null : sourceweb_worker( $id );
	if ( ! $new && ! $w ) {
		sourceweb_scr_limit( __( 'No such worker.', 'sourceweb' ) );
		echo sourceweb_actions( sourceweb_btn( __( 'Back to Workers', 'sourceweb' ), 'chevron-left', array( 'href' => sourceweb_scr_url( 'workers' ) ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		return;
	}
	$planned = $new || $w['planned'];
	echo '<h2>' . esc_html( $new ? __( 'Add a planned worker', 'sourceweb' ) : (string) $w['name'] ) . '</h2>';
	echo sourceweb_actions( sourceweb_btn( __( 'Back to Workers', 'sourceweb' ), 'chevron-left', array( 'href' => sourceweb_scr_url( 'workers' ) ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	if ( $new ) {
		echo '<p>' . esc_html__( 'A planned worker is a note of one you mean to build. It shows "Not built yet" until a workflow with the same ID reports a run.', 'sourceweb' ) . '</p>';
	} elseif ( ! $planned ) {
		echo '<p class="sourceweb-meta">' . esc_html__( 'Its ID, workflow and schedule are read from the workflow and cannot be changed here.', 'sourceweb' ) . '</p>';
	}
	sourceweb_scr_form( 'sourceweb_scr_worker_save', array( 'edit' => $new ? 'new' : (string) $w['id'] ) );
	echo '<table class="form-table" role="presentation"><tbody>';
	if ( $new ) {
		echo '<tr><th scope="row"><label for="sw_w_id">' . esc_html__( 'ID', 'sourceweb' ) . '</label></th><td><input type="text" id="sw_w_id" name="id" class="regular-text" required pattern="[a-z0-9-]+"><p class="sourceweb-meta">' . esc_html__( 'Lowercase letters, digits and hyphens: the workflow file name without .yml. It never changes.', 'sourceweb' ) . '</p></td></tr>';
	}
	echo '<tr><th scope="row"><label for="sw_w_name">' . esc_html__( 'Name', 'sourceweb' ) . '</label></th><td><input type="text" id="sw_w_name" name="name" class="regular-text" maxlength="120" value="' . esc_attr( $w ? (string) $w['name'] : '' ) . '"' . ( $planned ? ' required' : '' ) . '></td></tr>';
	echo '<tr><th scope="row"><label for="sw_w_what">' . esc_html__( 'What it does', 'sourceweb' ) . '</label></th><td><textarea id="sw_w_what" name="what" rows="3" class="large-text" maxlength="500">' . esc_textarea( $w ? (string) $w['what'] : '' ) . '</textarea></td></tr>';
	echo '<tr><th scope="row"><label for="sw_w_group">' . esc_html__( 'Group', 'sourceweb' ) . '</label></th><td><select id="sw_w_group" name="group">';
	foreach ( sourceweb_worker_group_defs() as $slug => $g ) {
		echo '<option value="' . esc_attr( (string) $slug ) . '"' . selected( $w ? (string) $w['group'] : 'one-off', (string) $slug, false ) . '>' . esc_html( (string) $g[0] ) . '</option>';
	}
	echo '</select></td></tr>';
	$late = $w && null !== $w['late_after_h'] && '' !== $w['late_after_h'] ? (string) (int) $w['late_after_h'] : '';
	echo '<tr><th scope="row"><label for="sw_w_late">' . esc_html__( 'Late after (hours)', 'sourceweb' ) . '</label></th><td><input type="number" id="sw_w_late" name="late" min="1" class="small-text" value="' . esc_attr( $late ) . '"><p class="sourceweb-meta">' . esc_html__( 'Hours without a report before the worker is late. Empty: never late.', 'sourceweb' ) . '</p></td></tr>';
	if ( $planned ) {
		echo '<tr><th scope="row"><label for="sw_w_sched">' . esc_html__( 'Schedule wanted', 'sourceweb' ) . '</label></th><td><input type="text" id="sw_w_sched" name="schedule" class="regular-text" maxlength="200" value="' . esc_attr( $w ? (string) $w['schedule'] : '' ) . '"></td></tr>';
	}
	echo '</tbody></table>';
	sourceweb_scr_submit( $new ? __( 'Add worker', 'sourceweb' ) : __( 'Save worker', 'sourceweb' ), 'add' );
	echo '</form>';
	if ( ! $new && $planned ) {
		sourceweb_scr_form( 'sourceweb_scr_worker_delete', array( 'id' => (string) $w['id'] ) );
		echo sourceweb_actions( sourceweb_btn( __( 'Delete this planned worker', 'sourceweb' ), 'delete', array( 'type' => 'submit', 'variant' => 'danger', 'attrs' => ' data-sourceweb-confirm="' . esc_attr__( 'Delete this planned worker?', 'sourceweb' ) . '"' ) ) ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	echo '<p class="sourceweb-meta">' . esc_html__( 'Which AI keys a worker may use is set on AI models.', 'sourceweb' ) . '</p>';
}

add_action( 'admin_post_sourceweb_scr_worker_save', 'sourceweb_scr_handle_worker_save' );
add_action( 'admin_post_sourceweb_scr_worker_delete', 'sourceweb_scr_handle_worker_delete' );

/** Add a planned worker or change a worker's details. */
function sourceweb_scr_handle_worker_save(): void {
	sourceweb_scr_guard( 'sourceweb_scr_worker_save', sourceweb_scr_cap() );
	$edit = sanitize_key( sourceweb_scr_post_text( 'edit' ) );
	$res  = sourceweb_worker_save(
		array(
			'edit'     => $edit,
			'id'       => sourceweb_scr_post_text( 'id' ),
			'name'     => sourceweb_scr_post_text( 'name' ),
			'what'     => sourceweb_scr_post_lines( 'what' ),
			'schedule' => sourceweb_scr_post_text( 'schedule' ),
			'late'     => sourceweb_scr_post_text( 'late' ),
			'group'    => sourceweb_scr_post_text( 'group' ),
			'keys'     => null, // the keys are attached on AI models
		)
	);
	if ( is_wp_error( $res ) ) {
		sourceweb_scr_back( 'workers', 'error', $res->get_error_message(), array( 'sw_edit' => $edit ) );
	}
	$msg = array(
		/* translators: %s: worker name. */
		'added' => __( 'Planned worker "%s" added. It shows "Not built yet" until a workflow with its ID reports a run.', 'sourceweb' ),
		/* translators: %s: worker name. */
		'saved' => __( 'Worker "%s" saved.', 'sourceweb' ),
		/* translators: %s: worker name. */
		'same'  => __( 'Nothing changed for "%s".', 'sourceweb' ),
	);
	sourceweb_scr_back( 'workers', 'same' === $res['done'] ? 'info' : 'success', sprintf( $msg[ $res['done'] ] ?? '%s', (string) $res['name'] ) );
}

/** Delete a planned worker. */
function sourceweb_scr_handle_worker_delete(): void {
	sourceweb_scr_guard( 'sourceweb_scr_worker_delete', sourceweb_scr_cap() );
	$res = sourceweb_worker_delete( sanitize_key( sourceweb_scr_post_text( 'id' ) ) );
	if ( is_wp_error( $res ) ) {
		sourceweb_scr_back( 'workers', 'error', $res->get_error_message() );
	}
	/* translators: %s: worker name. */
	sourceweb_scr_back( 'workers', 'success', sprintf( __( 'Planned worker "%s" deleted.', 'sourceweb' ), (string) $res['name'] ) );
}
