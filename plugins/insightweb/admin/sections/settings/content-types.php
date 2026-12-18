<?php
/**
 * Settings → Content types: which post type plays each role, and the campaign taxonomy. The owner picks each one; the
 * options are the post types and taxonomies WordPress has registered, with this site's default marked and offered first
 * (insightweb_role_synced()). Until a role is saved, that default is used.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The choices for one role: slug => label, synced ones first and marked with where they come from.
 *
 * @param string $kind   post_type or taxonomy.
 * @param array  $synced [ [ slug, source ], ... ].
 * @return array<string,string>
 */
function insightweb_role_choices( string $kind, array $synced ): array {
	$all = 'taxonomy' === $kind ? get_taxonomies( array( 'show_ui' => true ), 'objects' ) : get_post_types( array( 'show_ui' => true ), 'objects' );
	$out = array();
	foreach ( $synced as $c ) {
		$obj = $all[ $c[0] ] ?? null;
		/* translators: 1: content type name, 2: its slug, 3: plugin or "this site". */
		$out[ $c[0] ] = sprintf( __( '%1$s (%2$s), from %3$s', 'insightweb' ), $obj ? (string) $obj->labels->singular_name : $c[0], $c[0], $c[1] );
	}
	foreach ( $all as $slug => $obj ) {
		if ( ! isset( $out[ $slug ] ) && 'attachment' !== $slug && 0 !== strpos( (string) $slug, 'wp_' ) ) {
			$out[ $slug ] = (string) $obj->labels->singular_name . ' (' . $slug . ')';
		}
	}
	return $out;
}

add_action(
	'admin_post_insightweb_roles',
	function () {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'insightweb_roles' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'insightweb' ), 403 );
		}
		if ( ! empty( $_POST['reset'] ) ) {
			delete_option( INSIGHTWEB_ROLES_OPTION );
		} else {
			$in  = isset( $_POST['roles'] ) && is_array( $_POST['roles'] ) ? wp_unslash( $_POST['roles'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is sanitized below.
			$out = array();
			foreach ( insightweb_role_defs() as $role => $def ) {
				$slug = sanitize_key( (string) ( $in[ $role ] ?? '' ) );
				$ok   = '' === $slug || ( 'taxonomy' === $def[1] ? taxonomy_exists( $slug ) : post_type_exists( $slug ) );
				$out[ $role ] = $ok ? $slug : '';
			}
			update_option( INSIGHTWEB_ROLES_OPTION, $out, false );
		}
		wp_safe_redirect( add_query_arg( 'saved', 'roles', insightweb_si_url( 'settings' ) ) . '#iw-roles' );
		exit;
	}
);

add_action(
	'insightweb_si_settings_rows',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$saved  = insightweb_role_saved();
		$synced = insightweb_role_synced();
		$map    = insightweb_role_map();
		echo '<tr id="iw-roles"><th scope="row">' . esc_html__( 'Content types', 'insightweb' ) . '</th><td>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'insightweb_roles' );
		echo '<input type="hidden" name="action" value="insightweb_roles">';
		echo '<p class="description">' . esc_html__( 'Which content plays each role, from the post types and taxonomies WordPress has registered. The one marked "from" is this site\'s default and is used until you save.', 'insightweb' ) . '</p>';
		echo '<table class="insightweb-table"><thead><tr><th scope="col">' . esc_html__( 'Role', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Content type', 'insightweb' ) . '</th></tr></thead><tbody>';
		foreach ( insightweb_role_defs() as $role => $def ) {
			$cur = (string) ( $map[ $role ] ?? '' );
			$id  = 'iw-role-' . $role;
			echo '<tr><td><label for="' . esc_attr( $id ) . '">' . esc_html( $def[0] ) . '</label>' . ( array_key_exists( $role, $saved ) ? '' : ' <span class="insightweb-hint">' . esc_html__( 'default', 'insightweb' ) . '</span>' ) . '</td><td>';
			echo '<select id="' . esc_attr( $id ) . '" name="roles[' . esc_attr( $role ) . ']"><option value="">' . esc_html__( 'None', 'insightweb' ) . '</option>';
			foreach ( insightweb_role_choices( $def[1], (array) ( $synced[ $role ] ?? array() ) ) as $slug => $label ) {
				echo '<option value="' . esc_attr( $slug ) . '"' . selected( $cur, $slug, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select></td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="insightweb-actions">' . insightweb_btn( __( 'Save', 'insightweb' ), 'save', array( 'type' => 'submit', 'variant' => 'primary', 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		if ( $saved ) {
			echo ' ' . insightweb_btn( __( 'Use the defaults', 'insightweb' ), 'refresh', array( 'type' => 'submit', 'name' => 'reset', 'value' => '1', 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		echo '</p></form></td></tr>';
	},
	8
);
