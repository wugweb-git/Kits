<?php
/**
 * The AI models tab (admin.php?page=sourceweb-sourcing&tab=ai, under Setup): one compact row per saved key (the key only as
 * its last four characters), add, remove. Each form posts to admin-post.php with a nonce and a capability check.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The words of an AI key's status, with the pill's state. */
function sourceweb_scr_basic_ai_status( string $status ): array {
	$words = array(
		'works'     => __( 'Works', 'sourceweb' ),
		'tool'      => __( 'Tool', 'sourceweb' ),
		'paid'      => __( 'Paid', 'sourceweb' ),
		'limited'   => __( 'Rate-limited', 'sourceweb' ),
		'unchecked' => __( 'Not checked yet', 'sourceweb' ),
		'card'      => __( 'Needs a card', 'sourceweb' ),
		'invalid'   => __( 'Key refused', 'sourceweb' ),
		'no-credit' => __( 'No credit', 'sourceweb' ),
		'no-model'  => __( 'Model not found', 'sourceweb' ),
		'incomplete' => __( 'Incomplete', 'sourceweb' ),
		'failed'    => __( 'Failed', 'sourceweb' ),
	);
	$tone  = function_exists( 'sourceweb_ai_key_tone' ) ? sourceweb_ai_key_tone( $status ) : 'wait';
	return array(
		'ok' === $tone ? 'success' : ( 'wait' === $tone ? 'warning' : 'error' ),
		$words[ $status ] ?? ucfirst( str_replace( '-', ' ', $status ) ),
	);
}

/** AI models: one compact row per saved key (the key only as its last four characters), add, remove. */
function sourceweb_page_ai(): void {
	$rows = function_exists( 'sourceweb_ai_key_records' ) ? sourceweb_ai_key_records() : array();
	echo '<p class="sourceweb-help">' . esc_html__( 'Connections for the AI services your workers use to check relevance and write summaries: a label, the OpenAI-compatible address, a model name and a key, all entered by you. A key is sent to the address you gave and to your workers when they ask for it; it is shown here only as its last four characters. Stored in the WordPress database as saved (not encrypted).', 'sourceweb' ) . '</p>';
	$any = false;
	$out = '';
	foreach ( $rows as $r ) {
		if ( ! empty( $r['secret'] ) ) {
			continue; // a key only the workers hold (GitHub secrets): not editable here
		}
		$any    = true;
		$label  = '' !== (string) $r['name'] ? (string) $r['name'] : __( 'No label', 'sourceweb' );
		$host   = function_exists( 'sourceweb_ai_host' ) ? sourceweb_ai_host( (string) $r['url'] ) : '';
		$slug   = '' !== $host ? $host : (string) $r['id'];
		$icon   = '' !== $host && function_exists( 'sourceweb_favicon_url' ) ? (string) sourceweb_favicon_url( $host ) : '';
		$status = sourceweb_scr_basic_ai_status( (string) $r['status'] );
		$bits   = array_filter( array( '' !== (string) $r['model'] ? (string) $r['model'] : __( 'Tool', 'sourceweb' ), $host, /* translators: %s: last four characters of a key. */ sprintf( __( 'key …%s', 'sourceweb' ), (string) $r['last4'] ) ) );
		$out   .= '<li class="sourceweb-row"><span class="sourceweb-row__mark">' . sourceweb_brand_chip_img( $slug, $label, $icon, 'ai' ) . '</span>';
		$out   .= '<div class="sourceweb-row__main"><h3 class="sourceweb-row__name">' . esc_html( $label ) . '</h3><p class="sourceweb-row__desc" title="' . esc_attr( implode( ' · ', $bits ) ) . '">' . esc_html( implode( ' · ', $bits ) ) . '</p></div>';
		$out   .= '<div class="sourceweb-row__status">' . sourceweb_pill( $status[0], $status[1] ) . '</div><div class="sourceweb-row__actions">';
		$out   .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="sourceweb_scr_key_remove"><input type="hidden" name="id" value="' . esc_attr( (string) $r['id'] ) . '">' . wp_nonce_field( 'sourceweb_scr_key_remove', '_wpnonce', true, false );
		/* translators: %s: key label. */
		$out .= sourceweb_btn( __( 'Remove', 'sourceweb' ), 'delete', array( 'type' => 'submit', 'size' => 'sm', 'variant' => 'danger', 'aria_label' => sprintf( __( 'Remove key: %s', 'sourceweb' ), $label ), 'attrs' => ' data-sourceweb-confirm="' . esc_attr__( 'Remove this key?', 'sourceweb' ) . '"' ) ) . '</form>';
		$out .= sourceweb_logo_controls( $slug, $label ) . '</div></li>';
	}
	if ( $any ) {
		echo '<ul class="sourceweb-rows">' . $out . '</ul>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	} else {
		echo sourceweb_state( 'empty', __( 'No keys saved yet', 'sourceweb' ), __( 'Add a key below. It is checked in the background.', 'sourceweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}

	echo '<h2>' . esc_html__( 'Add a key', 'sourceweb' ) . '</h2>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	echo '<input type="hidden" name="action" value="sourceweb_scr_key_add">';
	wp_nonce_field( 'sourceweb_scr_key_add' );
	echo '<div class="sourceweb-card">';
	echo sourceweb_field( 'sw_ai_label', __( 'Label', 'sourceweb' ), '<input type="text" id="sw_ai_label" name="label" maxlength="80">' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo sourceweb_field( 'sw_ai_url', __( 'Address', 'sourceweb' ), '<input type="url" id="sw_ai_url" name="url" required>', __( 'OpenAI-compatible, https.', 'sourceweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo sourceweb_field( 'sw_ai_model', __( 'Model name', 'sourceweb' ), '<input type="text" id="sw_ai_model" name="model">', __( 'Leave empty for a tool.', 'sourceweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo sourceweb_field( 'sw_ai_keys', __( 'Keys', 'sourceweb' ), '<textarea id="sw_ai_keys" name="keys" rows="3" autocomplete="off" spellcheck="false"></textarea>', __( 'Paste one key, or several separated by spaces or new lines.', 'sourceweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</div>';
	echo sourceweb_actions( sourceweb_btn( __( 'Save keys', 'sourceweb' ), 'save', array( 'type' => 'submit', 'variant' => 'primary' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form>';
}

// Add keys.
add_action(
	'admin_post_sourceweb_scr_key_add',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'sourceweb' ), 403 );
		}
		check_admin_referer( 'sourceweb_scr_key_add' );
		$pasted = isset( $_POST['keys'] ) ? sanitize_textarea_field( wp_unslash( $_POST['keys'] ) ) : '';
		$label  = isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '';
		$conn   = array(
			'url'   => isset( $_POST['url'] ) ? sanitize_text_field( wp_unslash( $_POST['url'] ) ) : '',
			'model' => isset( $_POST['model'] ) ? sanitize_text_field( wp_unslash( $_POST['model'] ) ) : '',
		);
		$conn['kind'] = '' === $conn['model'] ? 'tool' : 'ai';
		$res    = function_exists( 'sourceweb_ai_keys_add' ) && '' !== sourceweb_ai_clean_url( $conn['url'] ) ? sourceweb_ai_keys_add( $pasted, $label, array(), null, false, $conn ) : array( 'added' => array() );
		sourceweb_scr_basic_back( 'ai', ! empty( $res['added'] ) ? 'key_added' : 'key_none' );
	}
);

// Remove a key.
add_action(
	'admin_post_sourceweb_scr_key_remove',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'sourceweb' ), 403 );
		}
		check_admin_referer( 'sourceweb_scr_key_remove' );
		$id = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		if ( '' !== $id && function_exists( 'sourceweb_ai_keys_list_op' ) ) {
			sourceweb_ai_keys_list_op( 'remove', array( $id ) );
		}
		sourceweb_scr_basic_back( 'ai', 'key_removed' );
	}
);
