<?php
/**
 * The Skills tab (SourceWeb → Sourcing → Skills): one plain list of everything SourceWeb does by itself or when asked,
 * written for the owner: what exactly happens, why, when it runs, what it reads, what it stores, and whether anything
 * leaves the site. It documents; it runs nothing and sends nothing. The entries are written by hand from the code (the
 * "code" line names the file), so they are the place to correct when behaviour changes. Add, change or remove entries
 * with the filter sourceweb_skills.
 *
 * "Add a skill" keeps the owner's own entries (admin/sections/skills/own.php); they are listed and downloaded with the rest.
 *
 * The same list downloads as a SKILL.md file ("Download as a skill"), so an AI assistant can be told what SourceWeb
 * does on this site.
 *
 * An entry: id, group (see sourceweb_skills_groups()), name, what, why, when, reads, writes, sends, code.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The groups, in the order they are shown: slug => title. */
function sourceweb_skills_groups(): array {
	return array(
		'collect' => __( 'Bringing items in', 'sourceweb' ),
		'publish' => __( 'Checking and publishing', 'sourceweb' ),
		'create'  => __( 'Improving items', 'sourceweb' ),
		'ai'      => __( 'AI connections', 'sourceweb' ),
		'report'  => __( 'Watching and reporting', 'sourceweb' ),
		'import'  => __( 'Imports and updates', 'sourceweb' ),
		'privacy' => __( 'Access and clean-up', 'sourceweb' ),
	);
}

require_once dirname( __DIR__ ) . '/sections/skills/entries.php'; // sourceweb_skills_builtin()
require_once dirname( __DIR__ ) . '/sections/skills/own.php'; // the owner's own entries: Add a skill, Remove

/** Every entry, cleaned. Filter sourceweb_skills adds, changes or removes entries. */
function sourceweb_skills(): array {
	$groups = sourceweb_skills_groups();
	$fields = array( 'id', 'group', 'name', 'what', 'why', 'when', 'reads', 'writes', 'sends', 'code' );
	$out    = array();
	$seen   = array();
	foreach ( (array) apply_filters( 'sourceweb_skills', array_merge( sourceweb_skills_builtin(), sourceweb_skills_own() ) ) as $e ) {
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
		$row['group']       = isset( $groups[ $row['group'] ] ) ? $row['group'] : 'report';
		$seen[ $row['id'] ] = true;
		$out[]              = $row;
	}
	return $out;
}

/** The labels of an entry's facts, in order. */
function sourceweb_skill_labels(): array {
	return array(
		'what'   => __( 'What happens', 'sourceweb' ),
		'why'    => __( 'Why', 'sourceweb' ),
		'when'   => __( 'When', 'sourceweb' ),
		'reads'  => __( 'Reads', 'sourceweb' ),
		'writes' => __( 'Stores', 'sourceweb' ),
		'sends'  => __( 'Leaves the site', 'sourceweb' ),
	);
}

/** The list as a SKILL.md file. */
function sourceweb_skills_markdown(): string {
	$skills = sourceweb_skills();
	$md     = "---\nname: sourceweb\ndescription: What the SourceWeb plugin does on this WordPress site: how items come in from the workers, how they are checked, improved and published, its AI connections, logs and imports, and what it sends out. Use when working on this site's sourced content, its review queue, sources, keywords, rules or workers.\n---\n\n";
	/* translators: %s: version. */
	$md .= '# ' . sprintf( __( 'SourceWeb %s on this site', 'sourceweb' ), defined( 'SOURCEWEB_VERSION' ) ? SOURCEWEB_VERSION : '' ) . "\n\n";
	$md .= __( 'Everything SourceWeb does by itself or when asked. Written from the plugin code; the Code line names the file.', 'sourceweb' ) . "\n";
	foreach ( sourceweb_skills_groups() as $slug => $title ) {
		$in = array_filter( $skills, fn( $s ) => $s['group'] === $slug );
		if ( ! $in ) {
			continue;
		}
		$md .= "\n## " . $title . "\n";
		foreach ( $in as $s ) {
			$md .= "\n### " . $s['name'] . ( sourceweb_skill_is_own( $s ) ? ' (' . __( 'added on this site', 'sourceweb' ) . ')' : '' ) . "\n\n";
			foreach ( sourceweb_skill_labels() as $key => $label ) {
				if ( '' !== $s[ $key ] ) {
					$md .= '- **' . $label . ':** ' . $s[ $key ] . "\n";
				}
			}
			if ( '' !== $s['code'] ) {
				$md .= '- **' . __( 'Code', 'sourceweb' ) . ':** `' . $s['code'] . "`\n";
			}
		}
	}
	return $md;
}

add_action(
	'admin_post_sourceweb_skills_md',
	function () {
		if ( ! current_user_can( sourceweb_skills_cap() ) || ! check_admin_referer( 'sourceweb_skills_md' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'sourceweb' ), 403 );
		}
		nocache_headers();
		header( 'Content-Type: text/markdown; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="SKILL.md"' );
		echo sourceweb_skills_markdown(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a Markdown download, not HTML.
		exit;
	}
);

// Skills, a tab of the Sourcing page (its place in the menu is in menu-addresses.php).
add_filter(
	'sourceweb_sourcing_tabs',
	function ( $tabs ) {
		$tabs['skills'] = array( 'Skills' );
		return $tabs;
	}
);

/** The tab's content. */
function sourceweb_page_skills(): void {
	$skills = sourceweb_skills();
	sourceweb_skills_notice();
	echo '<p class="description">' . esc_html__( 'Everything SourceWeb does by itself or when asked: what exactly happens, why, when it runs, what it reads, what it stores, and what leaves your site. This page only describes; it runs nothing.', 'sourceweb' ) . '</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'sourceweb_skills_md' );
	echo '<input type="hidden" name="action" value="sourceweb_skills_md">';
	echo sourceweb_btn( __( 'Download as a skill (SKILL.md)', 'sourceweb' ), 'download', array( 'type' => 'submit' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form>';
	sourceweb_section_skills_own();
	foreach ( sourceweb_skills_groups() as $slug => $title ) {
		$in = array_filter( $skills, fn( $s ) => $s['group'] === $slug );
		if ( ! $in ) {
			continue;
		}
		echo sourceweb_h( 2, $title ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		foreach ( $in as $s ) {
			echo '<section class="sourceweb-card sourceweb-skill" id="skill-' . esc_attr( $s['id'] ) . '"><h3>' . esc_html( $s['name'] ) . ( sourceweb_skill_is_own( $s ) ? ' ' . sourceweb_pill( 'neutral', __( 'Added by you', 'sourceweb' ), 'pencil' ) : '' ) . '</h3><dl class="sourceweb-skill__facts">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
			foreach ( sourceweb_skill_labels() as $key => $label ) {
				if ( '' !== $s[ $key ] ) {
					echo '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $s[ $key ] ) . '</dd>';
				}
			}
			if ( '' !== $s['code'] ) {
				echo '<dt>' . esc_html__( 'Code', 'sourceweb' ) . '</dt><dd><code>' . esc_html( $s['code'] ) . '</code></dd>';
			}
			echo '</dl>' . sourceweb_skill_own_tools( $s ) . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
	}
}
