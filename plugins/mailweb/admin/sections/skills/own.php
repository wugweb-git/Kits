<?php
/**
 * The owner's own entries on the Skills tab (admin/pages/skills.php): "Add a skill" saves one, "Remove" deletes one. They are
 * kept in the option mailweb_skills_own (not autoloaded), shown with the built-in entries and in the SKILL.md download,
 * marked "Added by you". They describe; nothing here runs them.
 *
 * @package mailweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The capability that may see, add, remove and download entries. */
function mailweb_skills_cap(): string {
	return MAILWEB_CAP;
}

/** The owner's entries, as saved. */
function mailweb_skills_own(): array {
	$own = get_option( 'mailweb_skills_own', array() );
	return is_array( $own ) ? array_values( array_filter( $own, 'is_array' ) ) : array();
}

/** Whether an entry is one the owner added. */
function mailweb_skill_is_own( array $s ): bool {
	return 0 === strpos( (string) ( $s['id'] ?? '' ), 'own-' );
}

/** The Skills tab's address, with an optional result for the notice. */
function mailweb_skills_back( string $done = '' ): string {
	$url = mailweb_ui_url( 'skills' );
	return '' !== $done ? add_query_arg( 'skill', $done, $url ) : $url;
}

/** The fields of the Add form: key => [ label, rows ] (rows 1 is a one-line field). */
function mailweb_skill_form_fields(): array {
	return array(
		'name'   => array( __( 'Name', 'mailweb' ), 1 ),
		'what'   => array( __( 'What happens', 'mailweb' ), 3 ),
		'why'    => array( __( 'Why', 'mailweb' ), 2 ),
		'when'   => array( __( 'When', 'mailweb' ), 1 ),
		'reads'  => array( __( 'Reads', 'mailweb' ), 1 ),
		'writes' => array( __( 'Stores', 'mailweb' ), 1 ),
		'sends'  => array( __( 'Leaves the site', 'mailweb' ), 1 ),
		'code'   => array( __( 'Code (file or place, optional)', 'mailweb' ), 1 ),
	);
}

add_action(
	'admin_post_mailweb_skill_add',
	function () {
		if ( ! mailweb_skills_enabled() || ! current_user_can( mailweb_skills_cap() ) || ! check_admin_referer( 'mailweb_skill_add' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'mailweb' ), 403 );
		}
		$e = array();
		foreach ( mailweb_skill_form_fields() as $key => $f ) {
			$raw       = isset( $_POST[ 'skill_' . $key ] ) ? wp_unslash( $_POST[ 'skill_' . $key ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized on the next line.
			$e[ $key ] = 1 === $f[1] ? sanitize_text_field( (string) $raw ) : sanitize_textarea_field( (string) $raw );
		}
		$group      = sanitize_key( wp_unslash( $_POST['skill_group'] ?? '' ) );
		$e['group'] = isset( mailweb_skills_groups()[ $group ] ) ? $group : array_key_first( mailweb_skills_groups() );
		if ( '' === $e['name'] || '' === $e['what'] ) {
			wp_safe_redirect( mailweb_skills_back( 'missing' ) );
			exit;
		}
		$e['id'] = 'own-' . substr( sanitize_title( $e['name'] ), 0, 40 ) . '-' . strtolower( wp_generate_password( 6, false ) );
		$own     = mailweb_skills_own();
		$own[]   = $e;
		update_option( 'mailweb_skills_own', array_slice( $own, -200 ), false );
		wp_safe_redirect( mailweb_skills_back( 'added' ) . '#skill-' . $e['id'] );
		exit;
	}
);

add_action(
	'admin_post_mailweb_skill_remove',
	function () {
		if ( ! mailweb_skills_enabled() || ! current_user_can( mailweb_skills_cap() ) || ! check_admin_referer( 'mailweb_skill_remove' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'mailweb' ), 403 );
		}
		$id  = sanitize_key( wp_unslash( $_POST['skill_id'] ?? '' ) );
		$own = array_values( array_filter( mailweb_skills_own(), fn( $e ) => ( $e['id'] ?? '' ) !== $id ) );
		update_option( 'mailweb_skills_own', $own, false );
		wp_safe_redirect( mailweb_skills_back( 'removed' ) );
		exit;
	}
);

/** The line a save or a removal left, once. */
function mailweb_skills_notice(): void {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which line to show; nothing is saved here.
	$done = sanitize_key( wp_unslash( $_GET['skill'] ?? '' ) );
	$text = array(
		'added'   => __( 'Skill added.', 'mailweb' ),
		'removed' => __( 'Skill removed.', 'mailweb' ),
		'missing' => __( 'Not added: a skill needs a name and what happens.', 'mailweb' ),
	)[ $done ] ?? '';
	if ( '' !== $text ) {
		echo '<div class="notice ' . ( 'missing' === $done ? 'notice-error' : 'notice-success' ) . ' is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
	}
}

/** The Add a skill form, folded until opened. */
function mailweb_section_skills_own(): void {
	if ( ! current_user_can( mailweb_skills_cap() ) ) {
		return;
	}
	echo '<details class="mailweb-card mailweb-skill mailweb-skill-add"><summary>' . esc_html__( 'Add a skill', 'mailweb' ) . '</summary>';
	echo '<p class="description">' . esc_html__( 'Describe something this site does with the plugin that the list does not cover, for example a routine your team follows. It is shown here and in the SKILL.md download; it changes nothing on the site.', 'mailweb' ) . '</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'mailweb_skill_add' );
	echo '<input type="hidden" name="action" value="mailweb_skill_add"><dl class="mailweb-skill__facts">';
	echo '<dt><label for="mailweb-skill-group">' . esc_html__( 'Group', 'mailweb' ) . '</label></dt><dd><select id="mailweb-skill-group" name="skill_group">';
	foreach ( mailweb_skills_groups() as $slug => $title ) {
		echo '<option value="' . esc_attr( $slug ) . '">' . esc_html( $title ) . '</option>';
	}
	echo '</select></dd>';
	foreach ( mailweb_skill_form_fields() as $key => $f ) {
		$id  = 'mailweb-skill-' . $key;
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
	echo mailweb_btn( __( 'Add a skill', 'mailweb' ), 'plus', array( 'type' => 'submit', 'variant' => 'primary' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form></details>';
}

/**
 * The Remove button of an entry the owner added ('' for a built-in one).
 *
 * @param array $s The entry.
 */
function mailweb_skill_own_tools( array $s ): string {
	if ( ! mailweb_skill_is_own( $s ) || ! current_user_can( mailweb_skills_cap() ) ) {
		return '';
	}
	return '<form class="mailweb-skill__remove" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
		. wp_nonce_field( 'mailweb_skill_remove', '_wpnonce', true, false )
		. '<input type="hidden" name="action" value="mailweb_skill_remove"><input type="hidden" name="skill_id" value="' . esc_attr( $s['id'] ) . '">'
		. mailweb_btn( __( 'Remove', 'mailweb' ), 'trash', array( 'type' => 'submit', 'size' => 'sm', 'variant' => 'danger', 'aria_label' => sprintf( /* translators: %s: skill name. */ __( 'Remove %s', 'mailweb' ), $s['name'] ) ) )
		. '</form>';
}
