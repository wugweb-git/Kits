<?php
/**
 * The Skills tab (RankWeb → Skills): one plain list of everything RankWeb does by itself or when asked, written for the
 * owner: what exactly happens, why, when it runs, what it reads, what it stores, and whether anything leaves the site.
 * It documents; it runs nothing and sends nothing. The entries are written by hand from the code (the "code" line names
 * the file), so they are the place to correct when behaviour changes. Add, change or remove entries with the filter
 * rankweb_skills.
 *
 * "Add a skill" keeps the owner's own entries (sections/skills/own.php); they are listed and downloaded with the rest.
 *
 * The same list downloads as a SKILL.md file ("Download as a skill"), so an AI assistant can be told what RankWeb does
 * on this site. Modules switched off on this site are marked in both.
 *
 * An entry:
 *   id     string  Unique slug.
 *   group  string  See rankweb_skills_groups().
 *   name   string  What it is called.
 *   what   string  Exactly what happens, in plain words.
 *   why    string  What the owner gets from it.
 *   when   string  What starts it: a schedule, a button, or every page load.
 *   reads  string  Where the data comes from.
 *   writes string  What is stored, and where.
 *   sends  string  What leaves the site: "Nothing." or the service and what is sent.
 *   code   string  The file that does it.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The groups, in the order they are shown: slug => title. */
function rankweb_skills_groups(): array {
	return array(
		'seo'     => __( 'What it prints and serves', 'rankweb' ),
		'schema'  => __( 'Structured data and FAQ', 'rankweb' ),
		'links'   => __( 'Internal links', 'rankweb' ),
		'collect' => __( 'Scheduled checks and counts', 'rankweb' ),
		'tools'   => __( 'Tools used by hand', 'rankweb' ),
		'report'  => __( 'Dashboard, reports and agents', 'rankweb' ),
		'privacy' => __( 'Off until you switch them on', 'rankweb' ),
	);
}

require_once __DIR__ . '/../sections/skills/entries.php'; // rankweb_skills_builtin()
require_once __DIR__ . '/../sections/skills/own.php'; // the owner's own entries: Add a skill, Remove

/** Every entry, cleaned. Filter rankweb_skills adds, changes or removes entries. */
function rankweb_skills(): array {
	$groups = rankweb_skills_groups();
	$fields = array( 'id', 'group', 'name', 'what', 'why', 'when', 'reads', 'writes', 'sends', 'code' );
	$out    = array();
	$seen   = array();
	foreach ( (array) apply_filters( 'rankweb_skills', array_merge( rankweb_skills_builtin(), rankweb_skills_own() ) ) as $e ) {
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

/** Whether the module behind an entry is switched off on this site (by the file the entry names). */
function rankweb_skill_off( array $s ): bool {
	if ( '' === $s['code'] || ! function_exists( 'rankweb_seo_modules' ) || ! function_exists( 'rankweb_seo_module_on' ) ) {
		return false;
	}
	static $by_file = null;
	if ( null === $by_file ) {
		$by_file = array();
		$paths   = function_exists( 'rankweb_module_paths' ) ? rankweb_module_paths() : array();
		foreach ( rankweb_seo_modules() as $key => $mod ) {
			foreach ( (array) $mod['files'] as $slug ) {
				if ( isset( $paths[ $slug ] ) ) {
					$by_file[ $paths[ $slug ] ] = $key;
				}
			}
		}
	}
	return isset( $by_file[ $s['code'] ] ) && ! rankweb_seo_module_on( $by_file[ $s['code'] ] );
}

/** The labels of an entry's facts, in order. */
function rankweb_skill_labels(): array {
	return array(
		'what'   => __( 'What happens', 'rankweb' ),
		'why'    => __( 'Why', 'rankweb' ),
		'when'   => __( 'When', 'rankweb' ),
		'reads'  => __( 'Reads', 'rankweb' ),
		'writes' => __( 'Stores', 'rankweb' ),
		'sends'  => __( 'Leaves the site', 'rankweb' ),
	);
}

/** The list as a SKILL.md file. */
function rankweb_skills_markdown(): string {
	$skills = rankweb_skills();
	$md     = "---\nname: rankweb\ndescription: What the RankWeb SEO plugin does on this WordPress site: what it prints in the page head, its schema, internal-link audit, scheduled checks, tools, and what it sends out. Use when working on this site's SEO, page head, robots.txt, sitemap, structured data or internal links.\n---\n\n";
	/* translators: %s: version. */
	$md .= '# ' . sprintf( __( 'RankWeb %s on this site', 'rankweb' ), defined( 'RANKWEB_VERSION' ) ? RANKWEB_VERSION : '' ) . "\n\n";
	$md .= __( 'Everything RankWeb does by itself or when asked. Written from the plugin code; the Code line names the file. Modules switched off on this site are marked.', 'rankweb' ) . "\n";
	foreach ( rankweb_skills_groups() as $slug => $title ) {
		$in = array_filter( $skills, fn( $s ) => $s['group'] === $slug );
		if ( ! $in ) {
			continue;
		}
		$md .= "\n## " . $title . "\n";
		foreach ( $in as $s ) {
			$md .= "\n### " . $s['name'] . ( rankweb_skill_off( $s ) ? ' (' . __( 'switched off on this site', 'rankweb' ) . ')' : '' ) . ( rankweb_skill_is_own( $s ) ? ' (' . __( 'added on this site', 'rankweb' ) . ')' : '' ) . "\n\n";
			foreach ( rankweb_skill_labels() as $key => $label ) {
				if ( '' !== $s[ $key ] ) {
					$md .= '- **' . $label . ':** ' . $s[ $key ] . "\n";
				}
			}
			if ( '' !== $s['code'] ) {
				$md .= '- **' . __( 'Code', 'rankweb' ) . ':** `' . $s['code'] . "`\n";
			}
		}
	}
	return $md;
}

add_action(
	'admin_post_rankweb_skills_md',
	function () {
		if ( ! current_user_can( rankweb_skills_cap() ) || ! check_admin_referer( 'rankweb_skills_md' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'rankweb' ), 403 );
		}
		nocache_headers();
		header( 'Content-Type: text/markdown; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="SKILL.md"' );
		echo rankweb_skills_markdown(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a Markdown download, not HTML.
		exit;
	}
);

/** The tab's content. */
function rankweb_page_skills(): void {
	$skills = rankweb_skills();
	rankweb_skills_notice();
	echo '<p class="description">' . esc_html__( 'Everything RankWeb does by itself or when asked: what exactly happens, why, when it runs, what it reads, what it stores, and what leaves your site. This page only describes; it runs nothing.', 'rankweb' ) . '</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'rankweb_skills_md' );
	echo '<input type="hidden" name="action" value="rankweb_skills_md">';
	echo rankweb_btn( __( 'Download as a skill (SKILL.md)', 'rankweb' ), 'download', array( 'type' => 'submit' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form>';
	rankweb_section_skills_own();
	foreach ( rankweb_skills_groups() as $slug => $title ) {
		$in = array_filter( $skills, fn( $s ) => $s['group'] === $slug );
		if ( ! $in ) {
			continue;
		}
		echo rankweb_h( 2, $title ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		foreach ( $in as $s ) {
			echo '<section class="rankweb-card rankweb-skill" id="skill-' . esc_attr( $s['id'] ) . '"><h3>' . esc_html( $s['name'] );
			if ( rankweb_skill_off( $s ) ) {
				echo ' ' . rankweb_pill( 'info', __( 'Switched off', 'rankweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
			}
			if ( rankweb_skill_is_own( $s ) ) {
				echo ' ' . rankweb_pill( 'neutral', __( 'Added by you', 'rankweb' ), 'pencil' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
			}
			echo '</h3><dl class="rankweb-skill__facts">';
			foreach ( rankweb_skill_labels() as $key => $label ) {
				if ( '' !== $s[ $key ] ) {
					echo '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $s[ $key ] ) . '</dd>';
				}
			}
			if ( '' !== $s['code'] ) {
				echo '<dt>' . esc_html__( 'Code', 'rankweb' ) . '</dt><dd><code>' . esc_html( $s['code'] ) . '</code></dd>';
			}
			echo '</dl>' . rankweb_skill_own_tools( $s ) . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
	}
}
