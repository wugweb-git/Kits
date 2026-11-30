<?php
/**
 * The Skills tab (PlanWeb → Skills): one plain list of everything PlanWeb does by itself or when asked, written for the
 * owner: what exactly happens, why, when it runs, what it reads, what it stores, and whether anything leaves the site.
 * It documents; it runs nothing and sends nothing. The entries are written by hand from the code (the "code" line names
 * the file), so they are the place to correct when behaviour changes. Add, change or remove entries with the filter
 * planweb_skills.
 *
 * "Add a skill" keeps the owner's own entries (skills-own.php); they are listed and downloaded with the rest.
 *
 * The same list downloads as a SKILL.md file ("Download as a skill"), so an AI assistant can be told what PlanWeb does
 * on this site. Jobs and features switched off on this site are marked in both.
 *
 * An entry:
 *   id     string  Unique slug.
 *   group  string  See planweb_skills_groups().
 *   name   string  What it is called.
 *   what   string  Exactly what happens, in plain words.
 *   why    string  What the owner gets from it.
 *   when   string  What starts it: a schedule, a button, or every page load.
 *   reads  string  Where the data comes from.
 *   writes string  What is stored, and where.
 *   sends  string  What leaves the site: "Nothing." or the service and what is sent.
 *   code   string  The file that does it.
 *
 * @package planweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The groups, in the order they are shown: slug => title. */
function planweb_skills_groups(): array {
	return array(
		'calendar' => __( 'The calendar and its entries', 'planweb' ),
		'jobs'     => __( 'Scheduled jobs (off until you switch them on)', 'planweb' ),
		'counts'   => __( 'Dashboard and counts', 'planweb' ),
		'share'    => __( 'Calendar feed and the site schedule', 'planweb' ),
		'access'   => __( 'Routes and command line', 'planweb' ),
		'upkeep'   => __( 'Import, updates and uninstall', 'planweb' ),
	);
}

require_once __DIR__ . '/skills-entries.php'; // planweb_skills_builtin()
require_once __DIR__ . '/skills-own.php'; // the owner's own entries: Add a skill, Remove

/** Every entry, cleaned. Filter planweb_skills adds, changes or removes entries. */
function planweb_skills(): array {
	$groups = planweb_skills_groups();
	$fields = array( 'id', 'group', 'name', 'what', 'why', 'when', 'reads', 'writes', 'sends', 'code' );
	$out    = array();
	$seen   = array();
	foreach ( (array) apply_filters( 'planweb_skills', array_merge( planweb_skills_builtin(), planweb_skills_own() ) ) as $e ) {
		if ( ! is_array( $e ) ) {
			continue;
		}
		$row = array();
		foreach ( $fields as $f ) {
			$row[ $f ] = isset( $e[ $f ] ) && is_scalar( $e[ $f ] ) ? trim( (string) $e[ $f ] ) : '';
		}
		$row['id'] = (string) preg_replace( '/[^a-z0-9_-]/i', '', $row['id'] );
		if ( '' === $row['id'] || '' === $row['name'] || isset( $seen[ $row['id'] ] ) ) {
			continue;
		}
		$row['group']       = isset( $groups[ $row['group'] ] ) ? $row['group'] : 'calendar';
		$seen[ $row['id'] ] = true;
		$out[]              = $row;
	}
	return $out;
}

/**
 * Whether the job or feature behind an entry is switched off on this site (by the entry's id).
 *
 * @param array $s The entry.
 */
function planweb_skill_off( array $s ): bool {
	$jobs = array(
		'job_overdue'   => 'overdue',
		'job_repeats'   => 'repeats',
		'job_reminders' => 'reminders',
		'job_digest'    => 'digest',
	);
	if ( isset( $jobs[ $s['id'] ] ) ) {
		return function_exists( 'planweb_jobs_settings' ) && empty( planweb_jobs_settings()[ $jobs[ $s['id'] ] ] );
	}
	if ( 'calendar_feed' === $s['id'] ) {
		return function_exists( 'planweb_feed_key' ) && '' === planweb_feed_key();
	}
	if ( 'site_schedule' === $s['id'] ) {
		return function_exists( 'planweb_site_on' ) && ! planweb_site_on();
	}
	if ( 'dates_import' === $s['id'] ) {
		return function_exists( 'planweb_import_source' ) && '' === planweb_import_source()['option'];
	}
	if ( 'registry_updates' === $s['id'] ) {
		return ! function_exists( 'planweb_reg_enabled' ) || ! planweb_reg_enabled();
	}
	return false;
}

/** The labels of an entry's facts, in order. */
function planweb_skill_labels(): array {
	return array(
		'what'   => __( 'What happens', 'planweb' ),
		'why'    => __( 'Why', 'planweb' ),
		'when'   => __( 'When', 'planweb' ),
		'reads'  => __( 'Reads', 'planweb' ),
		'writes' => __( 'Stores', 'planweb' ),
		'sends'  => __( 'Leaves the site', 'planweb' ),
	);
}

/** The list as a SKILL.md file. */
function planweb_skills_markdown(): string {
	$skills = planweb_skills();
	$md     = "---\nname: planweb\ndescription: What the PlanWeb calendar plugin does on this WordPress site: its calendar entries, the scheduled jobs (overdue sweep, repeats, reminder and digest emails), the dashboard counts, the calendar feed, the site schedule, its REST routes and command line, and what it sends out. Use when working on this site's content or team calendar.\n---\n\n";
	/* translators: %s: version. */
	$md .= '# ' . sprintf( __( 'PlanWeb %s on this site', 'planweb' ), defined( 'PLANWEB_VERSION' ) ? PLANWEB_VERSION : '' ) . "\n\n";
	$md .= __( 'Everything PlanWeb does by itself or when asked. Written from the plugin code; the Code line names the file. Jobs and features switched off on this site are marked.', 'planweb' ) . "\n";
	foreach ( planweb_skills_groups() as $slug => $title ) {
		$in = array_filter( $skills, fn( $s ) => $s['group'] === $slug );
		if ( ! $in ) {
			continue;
		}
		$md .= "\n## " . $title . "\n";
		foreach ( $in as $s ) {
			$md .= "\n### " . $s['name'] . ( planweb_skill_off( $s ) ? ' (' . __( 'switched off on this site', 'planweb' ) . ')' : '' ) . ( planweb_skill_is_own( $s ) ? ' (' . __( 'added on this site', 'planweb' ) . ')' : '' ) . "\n\n";
			foreach ( planweb_skill_labels() as $key => $label ) {
				if ( '' !== $s[ $key ] ) {
					$md .= '- **' . $label . ':** ' . $s[ $key ] . "\n";
				}
			}
			if ( '' !== $s['code'] ) {
				$md .= '- **' . __( 'Code', 'planweb' ) . ':** `' . $s['code'] . "`\n";
			}
		}
	}
	return $md;
}

add_action(
	'admin_post_planweb_skills_md',
	function () {
		if ( ! current_user_can( planweb_skills_cap() ) || ! check_admin_referer( 'planweb_skills_md' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'planweb' ), 403 );
		}
		nocache_headers();
		header( 'Content-Type: text/markdown; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="SKILL.md"' );
		echo planweb_skills_markdown(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a Markdown download, not HTML.
		exit;
	}
);

/** The tab's content. */
function planweb_skills_render(): void {
	$skills = planweb_skills();
	planweb_skills_notice();
	echo '<p class="planweb-help">' . esc_html__( 'Everything PlanWeb does by itself or when asked: what exactly happens, why, when it runs, what it reads, what it stores, and what leaves your site. This page only describes; it runs nothing.', 'planweb' ) . '</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'planweb_skills_md' );
	echo '<input type="hidden" name="action" value="planweb_skills_md">';
	echo '<p class="planweb-actions">' . planweb_btn( __( 'Download as a skill (SKILL.md)', 'planweb' ), 'download', array( 'type' => 'submit' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form>';
	planweb_skills_add_form();
	foreach ( planweb_skills_groups() as $slug => $title ) {
		$in = array_filter( $skills, fn( $s ) => $s['group'] === $slug );
		if ( ! $in ) {
			continue;
		}
		echo planweb_h( 2, $title ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		foreach ( $in as $s ) {
			echo '<section class="planweb-card planweb-skill" id="skill-' . esc_attr( $s['id'] ) . '"><h3>' . esc_html( $s['name'] );
			if ( planweb_skill_off( $s ) ) {
				echo ' ' . planweb_pill( 'info', __( 'Switched off', 'planweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
			}
			if ( planweb_skill_is_own( $s ) ) {
				echo ' ' . planweb_pill( 'neutral', __( 'Added by you', 'planweb' ), 'pencil' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
			}
			echo '</h3><dl class="planweb-skill__facts">';
			foreach ( planweb_skill_labels() as $key => $label ) {
				if ( '' !== $s[ $key ] ) {
					echo '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $s[ $key ] ) . '</dd>';
				}
			}
			if ( '' !== $s['code'] ) {
				echo '<dt>' . esc_html__( 'Code', 'planweb' ) . '</dt><dd><code>' . esc_html( $s['code'] ) . '</code></dd>';
			}
			echo '</dl>' . planweb_skill_own_tools( $s ) . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
	}
}
