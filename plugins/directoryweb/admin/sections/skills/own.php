<?php
/**
 * The owner's own entries on the Skills page (admin/pages/skills.php): "Add a skill" saves one, "Remove" deletes one. They are
 * kept in the option directoryweb_skills_own (not autoloaded), shown with the built-in entries and in the SKILL.md download,
 * marked "Added by you". They describe; nothing here runs them.
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The capability that may add, remove and download entries. */
function directoryweb_skills_cap(): string {
	return DIRECTORYWEB_CAP;
}

/** The owner's entries, as saved. */
function directoryweb_skills_own(): array {
	$own = get_option( 'directoryweb_skills_own', array() );
	return is_array( $own ) ? array_values( array_filter( $own, 'is_array' ) ) : array();
}

/** Whether an entry is one the owner added. */
function directoryweb_skill_is_own( array $s ): bool {
	return 0 === strpos( (string) ( $s['id'] ?? '' ), 'own-' );
}

/** The Skills tab's address, with an optional result for the notice. */
function directoryweb_skills_back( string $done = '' ): string {
	$url = directoryweb_ui_url( 'skills' );
	return '' !== $done ? add_query_arg( 'skill', $done, $url ) : $url;
}

/** The fields of the Add form: key => [ label, rows ] (rows 1 is a one-line field). */
function directoryweb_skill_form_fields(): array {
	return array(
		'name'   => array( __( 'Name', 'directoryweb' ), 1 ),
		'what'   => array( __( 'What happens', 'directoryweb' ), 3 ),
		'why'    => array( __( 'Why', 'directoryweb' ), 2 ),
		'when'   => array( __( 'When', 'directoryweb' ), 1 ),
		'reads'  => array( __( 'Reads', 'directoryweb' ), 1 ),
		'writes' => array( __( 'Stores', 'directoryweb' ), 1 ),
		'sends'  => array( __( 'Leaves the site', 'directoryweb' ), 1 ),
		'code'   => array( __( 'Code (file or place, optional)', 'directoryweb' ), 1 ),
	);
}

add_action(
	'admin_post_directoryweb_skill_add',
	function () {
		if ( ! current_user_can( directoryweb_skills_cap() ) || ! check_admin_referer( 'directoryweb_skill_add' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'directoryweb' ), 403 );
		}
		$e = array();
		foreach ( directoryweb_skill_form_fields() as $key => $f ) {
			$raw       = isset( $_POST[ 'skill_' . $key ] ) ? wp_unslash( $_POST[ 'skill_' . $key ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized on the next line.
			$e[ $key ] = 1 === $f[1] ? sanitize_text_field( (string) $raw ) : sanitize_textarea_field( (string) $raw );
		}
		$group      = sanitize_key( wp_unslash( $_POST['skill_group'] ?? '' ) );
		$e['group'] = isset( directoryweb_skills_groups()[ $group ] ) ? $group : array_key_first( directoryweb_skills_groups() );
		if ( '' === $e['name'] || '' === $e['what'] ) {
			wp_safe_redirect( directoryweb_skills_back( 'missing' ) );
			exit;
		}
		$e['id'] = 'own-' . substr( sanitize_title( $e['name'] ), 0, 40 ) . '-' . strtolower( wp_generate_password( 6, false ) );
		$own     = directoryweb_skills_own();
		$own[]   = $e;
		update_option( 'directoryweb_skills_own', array_slice( $own, -200 ), false );
		wp_safe_redirect( directoryweb_skills_back( 'added' ) . '#skill-' . $e['id'] );
		exit;
	}
);

add_action(
	'admin_post_directoryweb_skill_remove',
	function () {
		if ( ! current_user_can( directoryweb_skills_cap() ) || ! check_admin_referer( 'directoryweb_skill_remove' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'directoryweb' ), 403 );
		}
		$id  = sanitize_key( wp_unslash( $_POST['skill_id'] ?? '' ) );
		$own = array_values( array_filter( directoryweb_skills_own(), fn( $e ) => ( $e['id'] ?? '' ) !== $id ) );
		update_option( 'directoryweb_skills_own', $own, false );
		wp_safe_redirect( directoryweb_skills_back( 'removed' ) );
		exit;
	}
);

/** The line a save or a removal left, once. */
function directoryweb_skills_notice(): void {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which line to show; nothing is saved here.
	$done = sanitize_key( wp_unslash( $_GET['skill'] ?? '' ) );
	$text = array(
		'added'   => __( 'Skill added.', 'directoryweb' ),
		'removed' => __( 'Skill removed.', 'directoryweb' ),
		'missing' => __( 'Not added: a skill needs a name and what happens.', 'directoryweb' ),
	)[ $done ] ?? '';
	if ( '' !== $text ) {
		echo '<div class="notice ' . ( 'missing' === $done ? 'notice-error' : 'notice-success' ) . ' is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
	}
}

/** The Add a skill form, folded until opened. */
function directoryweb_section_skills_own(): void {
	if ( ! current_user_can( directoryweb_skills_cap() ) ) {
		return;
	}
	echo '<details class="directoryweb-card directoryweb-skill directoryweb-skill-add"><summary>' . esc_html__( 'Add a skill', 'directoryweb' ) . '</summary>';
	echo '<p class="description">' . esc_html__( 'Describe something this site does with the plugin that the list does not cover, for example a routine your team follows. It is shown here and in the SKILL.md download; it changes nothing on the site.', 'directoryweb' ) . '</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'directoryweb_skill_add' );
	echo '<input type="hidden" name="action" value="directoryweb_skill_add"><dl class="directoryweb-skill__facts">';
	echo '<dt><label for="directoryweb-skill-group">' . esc_html__( 'Group', 'directoryweb' ) . '</label></dt><dd><select id="directoryweb-skill-group" name="skill_group">';
	foreach ( directoryweb_skills_groups() as $slug => $title ) {
		echo '<option value="' . esc_attr( $slug ) . '">' . esc_html( $title ) . '</option>';
	}
	echo '</select></dd>';
	foreach ( directoryweb_skill_form_fields() as $key => $f ) {
		$id  = 'directoryweb-skill-' . $key;
		$req = in_array( $key, array( 'name', 'what' ), true ) ? ' required' : '';
		echo '<dt><label for="' . esc_attr( $id ) . '">' . esc_html( $f[0] ) . '</label></dt><dd>';
		if ( 1 === $f[1] ) {
			echo '<input type="text" class="large-text" id="' . esc_attr( $id ) . '" name="skill_' . esc_attr( $key ) . '"' . $req . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed attribute.
		} else {
			echo '<textarea class="large-text" rows="' . (int) $f[1] . '" id="' . esc_attr( $id ) . '" name="skill_' . esc_attr( $key ) . '"' . $req . '></textarea>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed attribute.
		}
		echo '</dd>';
	}
	echo '</dl>';
	echo directoryweb_btn( __( 'Add a skill', 'directoryweb' ), 'plus', array( 'type' => 'submit', 'variant' => 'primary' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form></details>';
}

/**
 * The "Added by you" mark and the Remove button of an entry the owner added ('' for a built-in one).
 *
 * @param array $s The entry.
 */
function directoryweb_skill_own_tools( array $s ): string {
	if ( ! directoryweb_skill_is_own( $s ) || ! current_user_can( directoryweb_skills_cap() ) ) {
		return '';
	}
	return '<form class="directoryweb-skill__remove" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
		. wp_nonce_field( 'directoryweb_skill_remove', '_wpnonce', true, false )
		. '<input type="hidden" name="action" value="directoryweb_skill_remove"><input type="hidden" name="skill_id" value="' . esc_attr( $s['id'] ) . '">'
		. directoryweb_btn( __( 'Remove', 'directoryweb' ), 'trash', array( 'type' => 'submit', 'size' => 'sm', 'variant' => 'danger', 'aria_label' => sprintf( /* translators: %s: skill name. */ __( 'Remove %s', 'directoryweb' ), $s['name'] ) ) )
		. '</form>';
}
