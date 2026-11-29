<?php
/**
 * More from Kits, drawn under MailWeb's shared page header (the last tab). The list of the other plugins, their state and the
 * activation form are in more-from-kits.php (mailweb_more_products(), mailweb_more_state(), mailweb_more_activate()); this file
 * only draws the screen with the shared components, in place of that file's own screen.
 *
 * @package mailweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The screen at admin.php?page=mailweb-more. */
function mailweb_more_screen(): void {
	if ( ! mailweb_more_allowed() ) {
		wp_die( esc_html__( 'You are not allowed to access this page.', 'mailweb' ), 403 );
	}
	mailweb_screen_open( 'more' );
	$done = isset( $_GET['mailweb_more'] ) ? sanitize_key( wp_unslash( $_GET['mailweb_more'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a result word only; nothing is changed by reading it.
	if ( 'activated' === $done ) {
		wp_admin_notice( esc_html__( 'Activated.', 'mailweb' ), array( 'type' => 'success' ) );
	} elseif ( 'failed' === $done ) {
		wp_admin_notice( esc_html__( 'That did not work. Nothing was changed.', 'mailweb' ), array( 'type' => 'error', 'attributes' => array( 'data-mailweb-toast' => 'error' ) ) );
	}
	echo '<p class="mailweb-meta">' . esc_html__( 'The other Kits plugins. Each works on its own, and they work better together.', 'mailweb' ) . '</p>';
	echo '<ul class="mailweb-rows">';
	foreach ( mailweb_more_products() as $folder => $p ) {
		list( $state ) = mailweb_more_state( (string) $folder );
		$pill          = array(
			'active'    => mailweb_pill( 'success', __( 'Active on this site', 'mailweb' ) ),
			'installed' => mailweb_pill( 'warning', __( 'Installed, not active', 'mailweb' ), 'pause' ),
			'none'      => mailweb_pill( 'neutral', __( 'Not installed', 'mailweb' ) ),
		)[ $state ];
		if ( 'active' === $state ) {
			/* translators: %s: plugin name. */
			$act = mailweb_btn( __( 'Open', 'mailweb' ), 'arrow-right', array( 'href' => admin_url( 'admin.php?page=' . $p[3] ), 'size' => 'sm', 'aria_label' => sprintf( __( 'Open %s', 'mailweb' ), $p[0] ) ) );
		} elseif ( 'installed' === $state ) {
			$act = '';
			if ( current_user_can( 'activate_plugins' ) ) {
				/* translators: %s: plugin name. */
				$act = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mailweb-inline-form"><input type="hidden" name="action" value="mailweb_more_activate"><input type="hidden" name="folder" value="' . esc_attr( (string) $folder ) . '">' . wp_nonce_field( 'mailweb_more_activate_' . $folder, '_wpnonce', true, false ) . mailweb_btn( __( 'Activate', 'mailweb' ), 'power', array( 'type' => 'submit', 'variant' => 'primary', 'size' => 'sm', 'aria_label' => sprintf( __( 'Activate %s', 'mailweb' ), $p[0] ) ) ) . '</form>';
			}
		} else {
			/* translators: %s: plugin name. */
			$act = mailweb_btn( __( 'Get it', 'mailweb' ), 'external-link', array( 'href' => $p[2], 'size' => 'sm', 'aria_label' => sprintf( __( 'Get %s', 'mailweb' ), $p[0] ), 'attrs' => ' target="_blank" rel="noopener noreferrer"' ) );
		}
		echo mailweb_row( mailweb_brand_chip( (string) $folder, $p[0] ), $p[0], $p[1], $pill, $act ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	echo '</ul>';
	mailweb_screen_close();
}

// Draw the screen with the shared header: the same address, the same menu slug, only the function that draws it changes.
add_action(
	'admin_menu',
	function () {
		if ( ! mailweb_more_allowed() ) {
			return;
		}
		$hook = get_plugin_page_hookname( 'mailweb-more', '' );
		remove_action( $hook, 'mailweb_more_page' );
		add_action( $hook, 'mailweb_more_screen' );
	},
	102
);
