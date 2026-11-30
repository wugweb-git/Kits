<?php
/**
 * The owner's own entries on the Skills tab (admin/pages/skills.php): "Add a skill" saves one, "Remove" deletes one. They are
 * kept in the option planweb_skills_own (not autoloaded), shown with the built-in entries and in the SKILL.md download,
 * marked "Added by you". They describe; nothing here runs them.
 *
 * @package planweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The capability that may see, add, remove and download entries: the one PlanWeb's screens use. */
function planweb_skills_cap(): string {
	return 'edit_planweb_entries';
}

/** The owner's entries, as saved. */
function planweb_skills_own(): array {
	$own = get_option( 'planweb_skills_own', array() );
	return is_array( $own ) ? array_values( array_filter( $own, 'is_array' ) ) : array();
}

/**
 * Whether an entry is one the owner added.
 *
 * @param array $s The entry.
 */
function planweb_skill_is_own( array $s ): bool {
	return 0 === strpos( (string) ( $s['id'] ?? '' ), 'own-' );
}

/**
 * The Skills tab's address, with an optional result for the notice.
 *
 * @param string $done added, removed or missing ('' for none).
 */
function planweb_skills_back( string $done = '' ): string {
	$url = planweb_ui_url( 'skills' );
	return '' !== $done ? add_query_arg( 'skill', $done, $url ) : $url;
}

/** The fields of the Add form: key => [ label, rows ] (rows 1 is a one-line field). */
function planweb_skill_form_fields(): array {
	return array(
		'name'   => array( __( 'Name', 'planweb' ), 1 ),
		'what'   => array( __( 'What happens', 'planweb' ), 3 ),
		'why'    => array( __( 'Why', 'planweb' ), 2 ),
		'when'   => array( __( 'When', 'planweb' ), 1 ),
		'reads'  => array( __( 'Reads', 'planweb' ), 1 ),
		'writes' => array( __( 'Stores', 'planweb' ), 1 ),
		'sends'  => array( __( 'Leaves the site', 'planweb' ), 1 ),
		'code'   => array( __( 'Code (file or place, optional)', 'planweb' ), 1 ),
	);
}

add_action(
	'admin_post_planweb_skill_add',
	function () {
		if ( ! current_user_can( planweb_skills_cap() ) || ! check_admin_referer( 'planweb_skill_add' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'planweb' ), 403 );
		}
		$e = array();
		foreach ( planweb_skill_form_fields() as $key => $f ) {
			$raw       = isset( $_POST[ 'skill_' . $key ] ) ? wp_unslash( $_POST[ 'skill_' . $key ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized on the next line.
			$e[ $key ] = 1 === $f[1] ? sanitize_text_field( (string) $raw ) : sanitize_textarea_field( (string) $raw );
		}
		$group      = sanitize_key( wp_unslash( $_POST['skill_group'] ?? '' ) );
		$e['group'] = isset( planweb_skills_groups()[ $group ] ) ? $group : array_key_first( planweb_skills_groups() );
		if ( '' === $e['name'] || '' === $e['what'] ) {
			wp_safe_redirect( planweb_skills_back( 'missing' ) );
			exit;
		}
		$e['id'] = 'own-' . substr( sanitize_title( $e['name'] ), 0, 40 ) . '-' . strtolower( wp_generate_password( 6, false ) );
		$own     = planweb_skills_own();
		$own[]   = $e;
		update_option( 'planweb_skills_own', array_slice( $own, -200 ), false );
		wp_safe_redirect( planweb_skills_back( 'added' ) . '#skill-' . $e['id'] );
		exit;
	}
);

add_action(
	'admin_post_planweb_skill_remove',
	function () {
		if ( ! current_user_can( planweb_skills_cap() ) || ! check_admin_referer( 'planweb_skill_remove' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'planweb' ), 403 );
		}
		$id  = sanitize_key( wp_unslash( $_POST['skill_id'] ?? '' ) );
		$own = array_values( array_filter( planweb_skills_own(), fn( $e ) => ( $e['id'] ?? '' ) !== $id ) );
		update_option( 'planweb_skills_own', $own, false );
		wp_safe_redirect( planweb_skills_back( 'removed' ) );
		exit;
	}
);

/** The line a save or a removal left, once. */
function planweb_skills_notice(): void {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which line to show; nothing is saved here.
	$done = sanitize_key( wp_unslash( $_GET['skill'] ?? '' ) );
	$text = array(
		'added'   => __( 'Skill added.', 'planweb' ),
		'removed' => __( 'Skill removed.', 'planweb' ),
		'missing' => __( 'Not added: a skill needs a name and what happens.', 'planweb' ),
	)[ $done ] ?? '';
	if ( '' !== $text ) {
		wp_admin_notice( esc_html( $text ), array( 'type' => 'missing' === $done ? 'error' : 'success', 'dismissible' => true ) );
	}
}

/** The Add a skill form, folded until opened. */
function planweb_section_skills_own(): void {
	if ( ! current_user_can( planweb_skills_cap() ) ) {
		return;
	}
	echo '<details class="planweb-card planweb-skill planweb-skill-add"><summary>' . esc_html__( 'Add a skill', 'planweb' ) . '</summary>';
	echo '<p class="planweb-help">' . esc_html__( 'Describe something this site does with the plugin that the list does not cover, for example a routine your team follows. It is shown here and in the SKILL.md download; it changes nothing on the site.', 'planweb' ) . '</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'planweb_skill_add' );
	echo '<input type="hidden" name="action" value="planweb_skill_add"><dl class="planweb-skill__facts">';
	echo '<dt><label for="planweb-skill-group">' . esc_html__( 'Group', 'planweb' ) . '</label></dt><dd><select id="planweb-skill-group" name="skill_group">';
	foreach ( planweb_skills_groups() as $slug => $title ) {
		echo '<option value="' . esc_attr( $slug ) . '">' . esc_html( $title ) . '</option>';
	}
	echo '</select></dd>';
	foreach ( planweb_skill_form_fields() as $key => $f ) {
		$id  = 'planweb-skill-' . $key;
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
	echo planweb_btn( __( 'Add a skill', 'planweb' ), 'plus', array( 'type' => 'submit', 'variant' => 'primary' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form></details>';
}

/**
 * The Remove button of an entry the owner added ('' for a built-in one).
 *
 * @param array $s The entry.
 */
function planweb_skill_own_tools( array $s ): string {
	if ( ! planweb_skill_is_own( $s ) || ! current_user_can( planweb_skills_cap() ) ) {
		return '';
	}
	return '<form class="planweb-skill__remove" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
		. wp_nonce_field( 'planweb_skill_remove', '_wpnonce', true, false )
		. '<input type="hidden" name="action" value="planweb_skill_remove"><input type="hidden" name="skill_id" value="' . esc_attr( $s['id'] ) . '">'
		. planweb_btn( __( 'Remove', 'planweb' ), 'trash', array( 'type' => 'submit', 'size' => 'sm', 'variant' => 'danger', 'aria_label' => sprintf( /* translators: %s: skill name. */ __( 'Remove %s', 'planweb' ), $s['name'] ) ) )
		. '</form>';
}
