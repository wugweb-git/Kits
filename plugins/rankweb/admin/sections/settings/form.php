<?php
/**
 * The Settings form: one group's fields (Settings tab) or the module switches (Modules tab), saved through
 * rankweb_seo_settings_save().
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Saves the Settings or Modules form before the screen is drawn (admin_init), so the nav bar and the module list show the
 * new state, then returns to the same screen with a notice. Only administrators (manage_options) can save; the screen
 * shows the form read-only to anyone else.
 */
function rankweb_settings_form_save(): void {
	$page = sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification -- the nonce is checked below.
	if ( ! in_array( $page, array( 'rankweb-modules', 'rankweb-settings' ), true ) || 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
		return;
	}
	$modules_only = 'rankweb-modules' === $page;
	$tabs         = rankweb_seo_setting_tabs();
	$tab          = $modules_only ? 'modules' : sanitize_key( wp_unslash( $_GET['tab'] ?? 'titles' ) ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! isset( $tabs[ $tab ] ) || ( ! $modules_only && 'modules' === $tab ) ) {
		$tab = $modules_only ? 'modules' : 'titles';
	}
	check_admin_referer( 'rankweb_native_' . $tab );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Only an administrator can change these settings.', 'rankweb' ), '', array( 'response' => 403, 'back_link' => true ) );
	}
	$posted = array();
	foreach ( (array) wp_unslash( $_POST['f'] ?? array() ) as $k => $v ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$posted[ sanitize_text_field( (string) $k ) ] = is_scalar( $v ) ? (string) $v : '';
	}
	$on = array();
	foreach ( (array) ( $_POST['on'] ?? array() ) as $k => $v ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$on[ sanitize_key( (string) $k ) ] = (bool) $v;
	}
	rankweb_seo_settings_save( $tab, $posted, ! empty( $_POST['reset'] ), $on );
	if ( 'indexing' === $tab && empty( $_POST['reset'] ) && isset( $_POST['keep_listings'] ) ) { // a hand-made list: Restore defaults leaves it
		$ids = preg_split( '/[\s,]+/', sanitize_textarea_field( wp_unslash( (string) $_POST['keep_listings'] ) ) );
		update_option( 'rankweb_seo_keep_listings', array_values( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) ), false );
	}
	if ( 'share' === $tab && empty( $_POST['reset'] ) && isset( $_POST['share_image'] ) ) {
		update_option( 'rankweb_default_share_image', absint( wp_unslash( $_POST['share_image'] ) ) );
	}
	if ( 'modules' === $tab ) {
		// "Delete this plugin's data when it is deleted": off unless ticked; Restore defaults puts it back to off.
		rankweb_seo_delete_data_save( empty( $_POST['reset'] ) && ! empty( $_POST['delete_data'] ) );
	}
	wp_safe_redirect( rankweb_admin_page_url( $page, array_merge( $modules_only ? array() : array( 'tab' => $tab ), array( 'saved' => '1' ) ) ) );
	exit;
}
add_action( 'admin_init', 'rankweb_settings_form_save' );

/**
 * An image setting: the attachment's number, a preview, and Choose image / Remove, which open the Media Library
 * (assets/admin/rankweb-media.js). The number stays editable, so the setting works without the script.
 *
 * @param string $id    The input's id.
 * @param string $name  The input's name.
 * @param int    $value Attachment ID, 0 for none.
 */
function rankweb_media_control( string $id, string $name, int $value ): string {
	$src  = $value > 0 && function_exists( 'wp_get_attachment_image_url' ) ? (string) wp_get_attachment_image_url( $value, 'thumbnail' ) : '';
	$prev = '<img class="rankweb-media__preview" data-rankweb-media-preview="' . esc_attr( $id ) . '" src="' . esc_url( $src ) . '" alt=""' . ( '' === $src ? ' hidden' : '' ) . '>';
	return '<span class="rankweb-media">' . $prev . '<input id="' . esc_attr( $id ) . '" type="number" min="0" step="1" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" class="rankweb-media__id"> '
		. rankweb_btn( __( 'Choose image', 'rankweb' ), 'image', array( 'size' => 'sm', 'attrs' => ' data-rankweb-media="' . esc_attr( $id ) . '" data-act="choose"' ) ) . ' '
		. rankweb_btn( __( 'Remove', 'rankweb' ), 'trash', array( 'size' => 'sm', 'attrs' => ' data-rankweb-media="' . esc_attr( $id ) . '" data-act="remove"' ) ) . '</span>';
}

/**
 * A module row's status column: what the module's own check last found, its next scheduled run and where it is set up.
 * Stored results only (rankweb_module_cards()); nothing is counted here. The switch itself is the row's checkbox.
 *
 * @param string $key   Module key.
 * @param bool   $is_on Saved state.
 */
function rankweb_module_row_status( string $key, bool $is_on ): string {
	if ( ! $is_on ) {
		return '<span class="rankweb-meta">' . esc_html__( 'Off', 'rankweb' ) . '</span>';
	}
	static $cards = null;
	if ( null === $cards ) {
		$cards = function_exists( 'rankweb_module_cards' ) ? rankweb_module_cards() : array(); // once per screen
	}
	$card = array();
	if ( $cards ) {
		foreach ( $cards as $c ) {
			if ( $c['key'] === $key ) {
				$card = $c;
				break;
			}
		}
	}
	$lines = array();
	if ( ! empty( $card['status']['text'] ) ) {
		$lines[] = ( ! empty( $card['status']['warn'] ) ? rankweb_pill( 'warning', __( 'Check', 'rankweb' ) ) . ' ' : '' ) . esc_html( $card['status']['text'] );
	}
	if ( ! empty( $card['next'] ) ) {
		/* translators: %s: date and time of the module's next scheduled run. */
		$lines[] = esc_html( sprintf( __( 'Next run %s', 'rankweb' ), wp_date( 'j M, H:i', (int) $card['next'] ) ) );
	}
	$where = array();
	if ( ! empty( $card['settingsUrl'] ) ) {
		$where[] = '<a href="' . esc_url( $card['settingsUrl'] ) . '">' . esc_html__( 'RankWeb settings', 'rankweb' ) . '</a>';
	}
	foreach ( (array) ( $card['where'] ?? array() ) as $part ) {
		if ( isset( $part['url'] ) ) {
			if ( false !== strpos( (string) $part['url'], 'page=rank-math' ) && ! defined( 'RANK_MATH_VERSION' ) ) {
				continue; // a Rank Math screen, without Rank Math
			}
			$where[] = '<a href="' . esc_url( $part['url'] ) . '">' . esc_html( $part['label'] ) . '</a>';
		} elseif ( isset( $part['text'] ) && ! ( ! empty( $card['settingsUrl'] ) && 0 === strpos( (string) $part['text'], 'RankWeb → Settings' ) ) ) { // the settings link already says it
			$where[] = esc_html( $part['text'] );
		}
	}
	if ( $where ) {
		/* translators: %s: links to where the module is set up. */
		$lines[] = sprintf( esc_html__( 'Set up in %s', 'rankweb' ), implode( ' · ', $where ) );
	}
	return $lines ? '<span class="rankweb-module-status">' . implode( '<br>', $lines ) . '</span>' : '<span class="rankweb-meta">' . esc_html__( 'On', 'rankweb' ) . '</span>';
}

/** The Settings form: one group at a time (Settings tab), or the module switches (Modules tab). */
function rankweb_section_settings_form( bool $modules_only ): void {
	$tabs = rankweb_seo_setting_tabs();
	$page = $modules_only ? 'rankweb-modules' : 'rankweb-settings';
	$tab  = $modules_only ? 'modules' : sanitize_key( wp_unslash( $_GET['tab'] ?? 'titles' ) ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! isset( $tabs[ $tab ] ) || ( ! $modules_only && 'modules' === $tab ) ) {
		$tab = $modules_only ? 'modules' : 'titles';
	}
	$can = current_user_can( 'manage_options' );
	if ( ! empty( $_GET['saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- only shows a notice after the save's own redirect.
		wp_admin_notice( esc_html__( 'Settings saved.', 'rankweb' ), array( 'type' => 'success' ) );
	}
	if ( ! $can ) {
		wp_admin_notice( esc_html__( 'Only an administrator can change these. You can see what is set.', 'rankweb' ), array( 'type' => 'info' ) );
	}
	if ( ! $modules_only && function_exists( 'rankweb_section_settings_rank_math' ) ) {
		echo rankweb_section_settings_rank_math(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built.
	}
	echo '<h2>' . esc_html( 'modules' === $tab ? __( 'Modules', 'rankweb' ) : (string) ( $tabs[ $tab ]['label'] ?? '' ) ) . '</h2>';
	echo '<form method="post" action="' . esc_url( rankweb_admin_page_url( $page, $modules_only ? array() : array( 'tab' => $tab ) ) ) . '">';
	wp_nonce_field( 'rankweb_native_' . $tab );
	echo $can ? '' : '<fieldset disabled>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup.
	if ( 'modules' === $tab ) {
		$rows = array();
		foreach ( rankweb_seo_modules() as $key => $m ) {
			if ( empty( $m['switch'] ) ) {
				continue;
			}
			$is_on  = rankweb_seo_module_on( $key );
			$label  = (string) ( $m['label'] ?? $key );
			$rows[] = rankweb_row(
				rankweb_icon( 'plug' ),
				$label,
				(string) ( $m['desc'] ?? '' ),
				rankweb_module_row_status( (string) $key, $is_on ),
				'<label class="rankweb-check"><input type="checkbox" name="on[' . esc_attr( $key ) . ']" value="1"' . checked( $is_on, true, false ) . '> ' . esc_html__( 'On', 'rankweb' ) . '<span class="screen-reader-text"> ' . esc_html( $label ) . '</span></label>'
			);
		}
		echo rankweb_rows( $rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		$delete = rankweb_seo_delete_data_on();
		echo rankweb_rows( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
			array(
				rankweb_row(
					rankweb_icon( 'trash' ),
					__( 'Delete this plugin\'s data when it is deleted', 'rankweb' ),
					__( 'Off: deleting RankWeb keeps its settings, redirects and link tables, so a reinstall finds them. On: deleting RankWeb removes them, after writing a backup to the uploads folder. Posts, focus keywords and scores always stay.', 'rankweb' ),
					$delete ? rankweb_pill( 'warning', __( 'On', 'rankweb' ) ) : rankweb_pill( 'neutral', __( 'Off', 'rankweb' ) ),
					'<label class="rankweb-check"><input type="checkbox" name="delete_data" value="1"' . checked( $delete, true, false ) . '><span class="screen-reader-text">' . esc_html__( 'Delete this plugin\'s data when it is deleted', 'rankweb' ) . '</span></label>'
				),
			)
		);
	} else {
		$fields = '';
		foreach ( rankweb_seo_tab_fields( $tab ) as $key => $list ) {
			foreach ( $list as $const => $f ) {
				$saved = rankweb_seo_saved();
				$value = array_key_exists( $const, (array) ( $saved[ $key ] ?? array() ) ) ? $saved[ $key ][ $const ] : $f['default']; // what is stored now, not the constant fixed at the start of this request
				$text  = rankweb_seo_field_text( (string) $f['type'], $value );
				$name  = 'f[' . esc_attr( $const ) . ']';
				if ( 'int' === $f['type'] && ! empty( $f['onoff'] ) ) {
					// An on/off setting (stored 1 or 0): a checkbox. The hidden 0 goes first, so an unchecked box still posts the field
					// and saves 0 (a field not posted goes back to its default); a checked box's 1 comes after it and wins.
					$control = '<input type="hidden" name="' . $name . '" value="0"><label class="rankweb-check"><input type="checkbox" id="' . esc_attr( $const ) . '" name="' . $name . '" value="1"' . checked( 0 !== (int) $value, true, false ) . '> ' . esc_html__( 'On', 'rankweb' ) . '</label>';
				} elseif ( 'int' === $f['type'] && ! empty( $f['media'] ) ) {
					$control = rankweb_media_control( (string) $const, $name, (int) $value );
				} elseif ( in_array( $f['type'], array( 'int', 'text' ), true ) ) {
					$control = '<input id="' . esc_attr( $const ) . '" type="' . ( 'int' === $f['type'] ? 'number" min="0" step="1' : 'text' ) . '" name="' . $name . '" value="' . esc_attr( $text ) . '">';
				} else {
					$control = '<textarea id="' . esc_attr( $const ) . '" rows="' . (int) min( 12, max( 3, substr_count( $text, "\n" ) + 2 ) ) . '" name="' . $name . '">' . esc_textarea( $text ) . '</textarea>';
				}
				$fields .= rankweb_field( (string) $const, (string) ( $f['label'] ?? $const ), $control, (string) ( $f['help'] ?? '' ) );
			}
		}
		if ( 'indexing' === $tab && function_exists( 'rankweb_types_with' ) && array() !== rankweb_types_with( array( 'listing' ), array() ) ) { // only on a site with listings
			$keep    = implode( "\n", array_map( 'intval', (array) get_option( 'rankweb_seo_keep_listings', array() ) ) );
			$fields .= rankweb_field( 'rankweb_seo_keep_listings', __( 'Listings kept indexed', 'rankweb' ), '<textarea id="rankweb_seo_keep_listings" rows="' . (int) min( 12, max( 3, substr_count( $keep, "\n" ) + 2 ) ) . '" name="keep_listings">' . esc_textarea( $keep ) . '</textarea>', __( 'Listing IDs, one per line, that stay indexed though they have no contact.', 'rankweb' ) );
		}
		if ( 'share' === $tab ) { // the site's default share image (an option of its own, not a setting constant)
			$fields = rankweb_field( 'rankweb_default_share_image', __( 'Default share image', 'rankweb' ), rankweb_media_control( 'rankweb_default_share_image', 'share_image', (int) get_option( 'rankweb_default_share_image', 0 ) ), __( 'Shown when a page with no image of its own is shared.', 'rankweb' ) ) . $fields;
		}
		if ( '' === $fields ) {
			echo rankweb_state( 'empty', __( 'Nothing to set here', 'rankweb' ), __( 'This group has no settings of its own.', 'rankweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		} else {
			echo '<div class="rankweb-card">' . $fields . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each field escapes its own parts.
		}
	}
	if ( ! $can ) {
		echo '</fieldset></form>';
		return;
	}
	echo '<p class="submit">' . rankweb_submit( __( 'Save changes', 'rankweb' ), 'save', 'primary', 'save' ) . ' ' . rankweb_btn( __( 'Restore defaults', 'rankweb' ), 'restore', array( 'type' => 'submit', 'name' => 'reset', 'value' => '1', 'attrs' => ' data-rankweb-confirm="' . esc_attr__( 'Restore the defaults on this tab?', 'rankweb' ) . '"' ) ) . '</p></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}
