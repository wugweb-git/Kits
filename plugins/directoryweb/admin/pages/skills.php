<?php
/**
 * The Skills tab (DirectoryWeb → Skills): one plain list of everything DirectoryWeb does by itself or when asked, written
 * for the owner: what exactly happens, why, when it runs, what it reads, what it stores, and whether anything leaves the
 * site. It documents; it runs nothing and sends nothing. The entries are written by hand from the code (the "code" line
 * names the file), so they are the place to correct when behaviour changes. Add, change or remove entries with the
 * filter directoryweb_skills. The page itself is directoryweb_page_skills() (below), on manage_directoryweb.
 *
 * "Add a skill" keeps the owner's own entries (admin/sections/skills/own.php); they are listed and downloaded with the rest.
 *
 * The same list downloads as a SKILL.md file ("Download as a skill"), so an AI assistant can be told what DirectoryWeb
 * does on this site.
 *
 * An entry: id, group (see directoryweb_skills_groups()), name, what, why, when, reads, writes, sends, code.
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The groups, in the order they are shown: slug => title. */
function directoryweb_skills_groups(): array {
	return array(
		'listings'  => __( 'Listings and their data', 'directoryweb' ),
		'directory' => __( 'Directory pages, places and the map', 'directoryweb' ),
		'claims'    => __( 'Claims', 'directoryweb' ),
		'people'    => __( 'People and CRM', 'directoryweb' ),
		'collect'   => __( 'Scheduled jobs and counts', 'directoryweb' ),
		'tools'     => __( 'Admin screens and routes', 'directoryweb' ),
		'privacy'   => __( 'Access, updates and clean-up', 'directoryweb' ),
	);
}

require_once dirname( __DIR__ ) . '/sections/skills/entries.php'; // directoryweb_skills_builtin()
require_once dirname( __DIR__ ) . '/sections/skills/own.php'; // the owner's own entries: Add a skill, Remove

/** Every entry, cleaned. Filter directoryweb_skills adds, changes or removes entries. */
function directoryweb_skills(): array {
	$groups = directoryweb_skills_groups();
	$fields = array( 'id', 'group', 'name', 'what', 'why', 'when', 'reads', 'writes', 'sends', 'code' );
	$out    = array();
	$seen   = array();
	foreach ( (array) apply_filters( 'directoryweb_skills', array_merge( directoryweb_skills_builtin(), directoryweb_skills_own() ) ) as $e ) {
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
		$row['group']       = isset( $groups[ $row['group'] ] ) ? $row['group'] : 'tools';
		$seen[ $row['id'] ] = true;
		$out[]              = $row;
	}
	return $out;
}

/** The labels of an entry's facts, in order. */
function directoryweb_skill_labels(): array {
	return array(
		'what'   => __( 'What happens', 'directoryweb' ),
		'why'    => __( 'Why', 'directoryweb' ),
		'when'   => __( 'When', 'directoryweb' ),
		'reads'  => __( 'Reads', 'directoryweb' ),
		'writes' => __( 'Stores', 'directoryweb' ),
		'sends'  => __( 'Leaves the site', 'directoryweb' ),
	);
}

/** The list as a SKILL.md file. */
function directoryweb_skills_markdown(): string {
	$skills = directoryweb_skills();
	$md     = "---\nname: directoryweb\ndescription: What the DirectoryWeb plugin does on this WordPress site: its listings and their fields, the Directory pages, places and map, geocoding, claims and their review, people and CRM links, scheduled counts, routes, and what it sends out. Use when working on this site's directory, its listings, claims, places or map.\n---\n\n";
	/* translators: %s: version. */
	$md .= '# ' . sprintf( __( 'DirectoryWeb %s on this site', 'directoryweb' ), defined( 'DIRECTORYWEB_VERSION' ) ? DIRECTORYWEB_VERSION : '' ) . "\n\n";
	$md .= __( 'Everything DirectoryWeb does by itself or when asked. Written from the plugin code; the Code line names the file.', 'directoryweb' ) . "\n";
	foreach ( directoryweb_skills_groups() as $slug => $title ) {
		$in = array_filter( $skills, fn( $s ) => $s['group'] === $slug );
		if ( ! $in ) {
			continue;
		}
		$md .= "\n## " . $title . "\n";
		foreach ( $in as $s ) {
			$md .= "\n### " . $s['name'] . ( directoryweb_skill_is_own( $s ) ? ' (' . __( 'added on this site', 'directoryweb' ) . ')' : '' ) . "\n\n";
			foreach ( directoryweb_skill_labels() as $key => $label ) {
				if ( '' !== $s[ $key ] ) {
					$md .= '- **' . $label . ':** ' . $s[ $key ] . "\n";
				}
			}
			if ( '' !== $s['code'] ) {
				$md .= '- **' . __( 'Code', 'directoryweb' ) . ':** `' . $s['code'] . "`\n";
			}
		}
	}
	return $md;
}

add_action(
	'admin_post_directoryweb_skills_md',
	function () {
		if ( ! current_user_can( directoryweb_skills_cap() ) || ! check_admin_referer( 'directoryweb_skills_md' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'directoryweb' ), 403 );
		}
		nocache_headers();
		header( 'Content-Type: text/markdown; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="SKILL.md"' );
		echo directoryweb_skills_markdown(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a Markdown download, not HTML.
		exit;
	}
);

/** DirectoryWeb → Skills: what DirectoryWeb does (the built-in entries and the owner's own), and the same list as a SKILL.md file. */
function directoryweb_page_skills(): void {
	if ( ! current_user_can( DIRECTORYWEB_CAP ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- DirectoryWeb's own capability
		wp_die( esc_html__( 'You are not allowed to do this.', 'directoryweb' ), 403 );
	}
	directoryweb_screen_open();
	echo directoryweb_h( 2, __( 'Skills', 'directoryweb' ), directoryweb_tab_icon( 'skills' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	$skills = directoryweb_skills();
	directoryweb_skills_notice();
	echo '<p class="description">' . esc_html__( 'Everything DirectoryWeb does by itself or when asked: what exactly happens, why, when it runs, what it reads, what it stores, and what leaves your site. This page only describes; it runs nothing.', 'directoryweb' ) . '</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'directoryweb_skills_md' );
	echo '<input type="hidden" name="action" value="directoryweb_skills_md">';
	echo directoryweb_btn( __( 'Download as a skill (SKILL.md)', 'directoryweb' ), 'download', array( 'type' => 'submit' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form>';
	directoryweb_section_skills_own();
	foreach ( directoryweb_skills_groups() as $slug => $title ) {
		$in = array_filter( $skills, fn( $s ) => $s['group'] === $slug );
		if ( ! $in ) {
			continue;
		}
		echo directoryweb_h( 2, $title ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		foreach ( $in as $s ) {
			echo '<section class="directoryweb-card directoryweb-skill" id="skill-' . esc_attr( $s['id'] ) . '"><h3>' . esc_html( $s['name'] ) . ( directoryweb_skill_is_own( $s ) ? ' ' . directoryweb_pill( 'neutral', __( 'Added by you', 'directoryweb' ), 'pencil' ) : '' ) . '</h3><dl class="directoryweb-skill__facts">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
			foreach ( directoryweb_skill_labels() as $key => $label ) {
				if ( '' !== $s[ $key ] ) {
					echo '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $s[ $key ] ) . '</dd>';
				}
			}
			if ( '' !== $s['code'] ) {
				echo '<dt>' . esc_html__( 'Code', 'directoryweb' ) . '</dt><dd><code>' . esc_html( $s['code'] ) . '</code></dd>';
			}
			echo '</dl>' . directoryweb_skill_own_tools( $s ) . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
	}
	directoryweb_screen_close();
}
