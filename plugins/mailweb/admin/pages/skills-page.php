<?php
/**
 * The Skills tab (MailWeb → Skills): one plain list of everything MailWeb does by itself or when asked, written for the
 * owner: what exactly happens, why, when it runs, what it reads, what it stores, and whether anything leaves the site.
 * It documents; it runs nothing and sends nothing. The entries are written by hand from the code (the "code" line names
 * the file), so they are the place to correct when behaviour changes. Add, change or remove entries with the filter
 * mailweb_skills.
 *
 * "Add a skill" keeps the owner's own entries (skills-own.php); they are listed and downloaded with the rest.
 *
 * The same list downloads as a SKILL.md file ("Download as a skill"), so an AI assistant can be told what MailWeb does
 * on this site. Switches that are off on this site are marked in both.
 *
 * An entry:
 *   id     string  Unique slug.
 *   group  string  See mailweb_skills_groups().
 *   name   string  What it is called.
 *   what   string  Exactly what happens, in plain words.
 *   why    string  What the owner gets from it.
 *   when   string  What starts it: a schedule, a button, or every email.
 *   reads  string  Where the data comes from.
 *   writes string  What is stored, and where.
 *   sends  string  What leaves the site: "Nothing." or the service and what is sent.
 *   code   string  The file that does it (relative to the plugin folder).
 *
 * @package mailweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The groups, in the order they are shown: slug => title. */
function mailweb_skills_groups(): array {
	return array(
		'inbox'   => __( 'Reading and answering mail', 'mailweb' ),
		'sending' => __( 'How the site\'s email is sent', 'mailweb' ),
		'queue'   => __( 'Daily limit, queue and pause', 'mailweb' ),
		'log'     => __( 'Logs, alerts and checks', 'mailweb' ),
		'crm'     => __( 'FluentCRM', 'mailweb' ),
		'report'  => __( 'Dashboard and counts', 'mailweb' ),
		'admin'   => __( 'Access, updates and removal', 'mailweb' ),
	);
}

require_once __DIR__ . '/skills-entries.php'; // mailweb_skills_builtin()
require_once __DIR__ . '/skills-own.php'; // the owner's own entries: Add a skill, Remove

/** Every entry, cleaned. Filter mailweb_skills adds, changes or removes entries. */
function mailweb_skills(): array {
	$groups = mailweb_skills_groups();
	$fields = array( 'id', 'group', 'name', 'what', 'why', 'when', 'reads', 'writes', 'sends', 'code' );
	$out    = array();
	$seen   = array();
	foreach ( (array) apply_filters( 'mailweb_skills', array_merge( mailweb_skills_builtin(), mailweb_skills_own() ) ) as $e ) {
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

/**
 * Whether the switch behind an entry is off on this site. Only the entries that have a switch are listed; any other
 * entry is never marked.
 *
 * @param array $s The entry.
 */
function mailweb_skill_off( array $s ): bool {
	$on = array(
		'smtp'           => fn() => function_exists( 'mailweb_smtp_settings' ) && function_exists( 'mailweb_defer_to_external_smtp' ) && ! mailweb_defer_to_external_smtp() && '' !== (string) mailweb_smtp_settings()['pass'],
		'force_from'     => fn() => function_exists( 'mailweb_sending_on' ) && mailweb_sending_on( 'force_from' ),
		'fallback_smtp'  => fn() => function_exists( 'mailweb_fallback_active' ) && mailweb_fallback_active(),
		'mail_cap'       => fn() => function_exists( 'mailweb_cap_active' ) && mailweb_cap_active(),
		'pause'          => fn() => function_exists( 'mailweb_cap_active' ) && mailweb_cap_active(),
		'fluentcrm_pace' => fn() => function_exists( 'mailweb_cap_active' ) && mailweb_cap_active(),
		'delivery_log'   => fn() => function_exists( 'mailweb_delivery_on' ) && mailweb_delivery_on( 'log_mail' ),
		'failure_alerts' => fn() => function_exists( 'mailweb_delivery_on' ) && mailweb_delivery_on( 'alerts' ),
		'crm_feed'       => fn() => function_exists( 'mailweb_crm_on' ) && mailweb_crm_on(),
	);
	return isset( $on[ $s['id'] ] ) && ! $on[ $s['id'] ]();
}

/** The labels of an entry's facts, in order. */
function mailweb_skill_labels(): array {
	return array(
		'what'   => __( 'What happens', 'mailweb' ),
		'why'    => __( 'Why', 'mailweb' ),
		'when'   => __( 'When', 'mailweb' ),
		'reads'  => __( 'Reads', 'mailweb' ),
		'writes' => __( 'Stores', 'mailweb' ),
		'sends'  => __( 'Leaves the site', 'mailweb' ),
	);
}

/** The list as a SKILL.md file. */
function mailweb_skills_markdown(): string {
	$skills = mailweb_skills();
	$md     = "---\nname: mailweb\ndescription: What the MailWeb plugin does on this WordPress site: reading and answering the mailboxes, how the site's email is sent (SMTP, fallback, daily limit and queue), the delivery log and alerts, the FluentCRM feed, scheduled jobs, and what it sends out. Use when working on this site's email, mailboxes, sending or FluentCRM feed.\n---\n\n";
	/* translators: %s: version. */
	$md .= '# ' . sprintf( __( 'MailWeb %s on this site', 'mailweb' ), defined( 'MAILWEB_VERSION' ) ? MAILWEB_VERSION : '' ) . "\n\n";
	$md .= __( 'Everything MailWeb does by itself or when asked. Written from the plugin code; the Code line names the file. Switches that are off on this site are marked.', 'mailweb' ) . "\n";
	foreach ( mailweb_skills_groups() as $slug => $title ) {
		$in = array_filter( $skills, fn( $s ) => $s['group'] === $slug );
		if ( ! $in ) {
			continue;
		}
		$md .= "\n## " . $title . "\n";
		foreach ( $in as $s ) {
			$md .= "\n### " . $s['name'] . ( mailweb_skill_off( $s ) ? ' (' . __( 'switched off on this site', 'mailweb' ) . ')' : '' ) . ( mailweb_skill_is_own( $s ) ? ' (' . __( 'added on this site', 'mailweb' ) . ')' : '' ) . "\n\n";
			foreach ( mailweb_skill_labels() as $key => $label ) {
				if ( '' !== $s[ $key ] ) {
					$md .= '- **' . $label . ':** ' . $s[ $key ] . "\n";
				}
			}
			if ( '' !== $s['code'] ) {
				$md .= '- **' . __( 'Code', 'mailweb' ) . ':** `' . $s['code'] . "`\n";
			}
		}
	}
	return $md;
}

add_action(
	'admin_post_mailweb_skills_md',
	function () {
		if ( ! current_user_can( mailweb_skills_cap() ) || ! check_admin_referer( 'mailweb_skills_md' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'mailweb' ), 403 );
		}
		nocache_headers();
		header( 'Content-Type: text/markdown; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="SKILL.md"' );
		echo mailweb_skills_markdown(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a Markdown download, not HTML.
		exit;
	}
);

/** MailWeb → Skills: what MailWeb does, and the same list as a SKILL.md file. */
function mailweb_skills_page(): void {
	if ( ! current_user_can( mailweb_skills_cap() ) ) {
		wp_die( esc_html__( 'Not allowed.', 'mailweb' ), 403 );
	}
	mailweb_screen_open( 'skills' );
	mailweb_skills_render();
	mailweb_screen_close();
}

/** The tab's content. */
function mailweb_skills_render(): void {
	$skills = mailweb_skills();
	mailweb_skills_notice();
	echo '<p class="description">' . esc_html__( 'Everything MailWeb does by itself or when asked: what exactly happens, why, when it runs, what it reads, what it stores, and what leaves your site. This page only describes; it runs nothing.', 'mailweb' ) . '</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'mailweb_skills_md' );
	echo '<input type="hidden" name="action" value="mailweb_skills_md">';
	echo mailweb_btn( __( 'Download as a skill (SKILL.md)', 'mailweb' ), 'download', array( 'type' => 'submit' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form>';
	mailweb_skills_add_form();
	foreach ( mailweb_skills_groups() as $slug => $title ) {
		$in = array_filter( $skills, fn( $s ) => $s['group'] === $slug );
		if ( ! $in ) {
			continue;
		}
		echo mailweb_h( 2, $title ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		foreach ( $in as $s ) {
			echo '<section class="mailweb-card mailweb-skill" id="skill-' . esc_attr( $s['id'] ) . '"><h3>' . esc_html( $s['name'] );
			if ( mailweb_skill_off( $s ) ) {
				echo ' ' . mailweb_pill( 'info', __( 'Switched off', 'mailweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
			}
			if ( mailweb_skill_is_own( $s ) ) {
				echo ' ' . mailweb_pill( 'neutral', __( 'Added by you', 'mailweb' ), 'pencil' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
			}
			echo '</h3><dl class="mailweb-skill__facts">';
			foreach ( mailweb_skill_labels() as $key => $label ) {
				if ( '' !== $s[ $key ] ) {
					echo '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $s[ $key ] ) . '</dd>';
				}
			}
			if ( '' !== $s['code'] ) {
				echo '<dt>' . esc_html__( 'Code', 'mailweb' ) . '</dt><dd><code>' . esc_html( $s['code'] ) . '</code></dd>';
			}
			echo '</dl>' . mailweb_skill_own_tools( $s ) . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
	}
}
