<?php
/**
 * Hotjar tag: Hotjar's standard tracking code, printed in the front end's head once an administrator saves a Hotjar Site ID
 * (Settings → Connections → Other keys; the wp-config.php constant INSIGHTWEB_HOTJAR_SITE_ID also works). It is a tag, not a
 * read: nothing is fetched from Hotjar into the site, and nothing runs without consent.
 *
 * The output contract is the one the Wugweb Kits theme's consent block already activates, the same as the Amplitude tag's: one
 * script tag with type="text/plain" and data-wugweb-consent="analytics". It stays inert until a consent tool allows analytics.
 * InsightWeb has no consent path of its own. The tag is Hotjar's own inline code, which adds Hotjar's script to the head
 * itself, so there is no separate loader tag and no ordering to keep.
 *
 * The code is Hotjar's, from its documentation "What is the Hotjar Tracking Code?"
 * (https://help.hotjar.com/hc/en-us/articles/36820044421393-What-is-the-Hotjar-Tracking-Code): the queue, the Site ID (hjid),
 * the snippet version (hjsv, 6) and the loader https://static.hotjar.com/c/hotjar-<id>.js?sv=<version>. The tag only: no events,
 * no identify calls, no other settings. Nothing is printed without a valid Site ID (digits only), and never in the admin.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_HOTJAR_KEY             = 'INSIGHTWEB_HOTJAR_SITE_ID';
const INSIGHTWEB_HOTJAR_SNIPPET_VERSION = 6;

/* ---------- Pure parts (no WordPress calls) ---------- */

/**
 * Whether a value has the shape of a Hotjar Site ID: digits only (ASCII), one to twelve of them, no leading zero. Anything else
 * is never put on a page.
 *
 * @param string $id The Site ID.
 */
function insightweb_hotjar_id_valid( string $id ): bool {
	return 1 === preg_match( '/^[1-9][0-9]{0,11}\z/', $id );
}

/**
 * Hotjar's standard tracking code for a Site ID, as the inline script's content. The ID has been checked to digits only, so it
 * is written as a bare number.
 *
 * @param string $id A valid Site ID.
 */
function insightweb_hotjar_snippet( string $id ): string {
	return '(function(h,o,t,j,a,r){' . "\n"
		. "    h.hj=h.hj||function(){(h.hj.q=h.hj.q||[]).push(arguments)};\n"
		. '    h._hjSettings={hjid:' . $id . ',hjsv:' . INSIGHTWEB_HOTJAR_SNIPPET_VERSION . '};' . "\n"
		. "    a=o.getElementsByTagName('head')[0];\n"
		. "    r=o.createElement('script');r.async=1;\n"
		. "    r.src=t+h._hjSettings.hjid+j+h._hjSettings.hjsv;\n"
		. "    a.appendChild(r);\n"
		. "})(window,document,'https://static.hotjar.com/c/hotjar-','.js?sv=');";
}

/**
 * The tag, or '' when nothing is to be printed: no Site ID, or one that is not digits only.
 *
 * @param string $id The Hotjar Site ID.
 */
function insightweb_hotjar_tag( string $id ): string {
	if ( ! insightweb_hotjar_id_valid( $id ) ) {
		return '';
	}
	return '<script type="text/plain" data-wugweb-consent="analytics" data-insightweb-hotjar="tag">' . "\n" . insightweb_hotjar_snippet( $id ) . "\n" . '</script>' . "\n";
}

/* ---------- WordPress ---------- */

/**
 * Print the tag in the front end's head, early (priority 3), so a consent block that scans the page finds it. Never in the admin.
 */
function insightweb_hotjar_print(): void {
	if ( is_admin() ) {
		return;
	}
	echo insightweb_hotjar_tag( insightweb_key( INSIGHTWEB_HOTJAR_KEY ) ); // phpcs:ignore WordPress.Security.EscapeOutput
}
add_action( 'wp_head', 'insightweb_hotjar_print', 3 );

/**
 * The Check button: the shape of the Site ID. Nothing is sent to Hotjar, and the message says so.
 *
 * @param string $value The Site ID.
 * @return array{ok: bool, message: string}|WP_Error
 */
function insightweb_hotjar_key_test( string $value ) {
	if ( ! insightweb_hotjar_id_valid( $value ) ) {
		return new WP_Error( 'insightweb_hotjar_shape', __( 'This does not look like a Hotjar Site ID: it should be digits only.', 'insightweb' ) );
	}
	return array(
		'ok'      => true,
		'message' => __( 'The Site ID has the right shape. Nothing was sent to Hotjar.', 'insightweb' ),
	);
}

/** The Site ID's row in Settings → Connections → Other keys. */
add_filter(
	'insightweb_keys',
	function ( $list ) {
		$list   = is_array( $list ) ? $list : array();
		$list[] = array(
			'id'      => INSIGHTWEB_HOTJAR_KEY,
			'label'   => __( 'Hotjar Site ID (website analytics)', 'insightweb' ),
			'help'    => __( 'Hotjar → your Sites page: the Site ID is the number to the left of your site\'s address. It runs only after a consent tool allows analytics. A check looks at the shape of the ID only.', 'insightweb' ),
			'test'    => 'insightweb_hotjar_key_test',
			'used_by' => 'hotjar',
		);
		return $list;
	}
);
