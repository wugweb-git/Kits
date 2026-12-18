<?php
/**
 * Site-wide tags (RankWeb → Settings → Search engines and crawlers): verification meta tags for Google, Bing, Yandex and
 * Pinterest, and crawlers kept out in robots.txt. Both are empty until set. The verification tags print only when RankWeb
 * prints the head (Rank Math has its own box for them). Module "site-tags".
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-rankweb-site-tags.php';
require_once __DIR__ . '/class-rankweb-text-files.php';

// Text files at the site root (Settings → Search engines and crawlers → Text files): /security.txt, /.well-known/security.txt
// and the like. A real file with the same name on the server is answered by the server before WordPress runs.
add_action(
	'init',
	function () {
		if ( ! defined( 'RANKWEB_TEXT_FILES' ) || ! RANKWEB_TEXT_FILES || ! isset( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$path = (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH );
		if ( '.txt' !== substr( $path, -4 ) ) {
			return;
		}
		$body = RankWeb_Text_Files::match( $path, (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), RankWeb_Text_Files::clean( RANKWEB_TEXT_FILES ) );
		if ( null === $body ) {
			return;
		}
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		if ( 'HEAD' !== strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) ) ) {
			echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sent as text/plain with nosniff; cleaned by RankWeb_Text_Files::body().
		}
		exit;
	},
	1
);

add_action(
	'wp_head',
	function () {
		if ( function_exists( 'rankweb_prints_head' ) && ! rankweb_prints_head() ) {
			return;
		}
		$codes = array(
			'google'    => defined( 'RANKWEB_VERIFY_GOOGLE' ) ? RANKWEB_VERIFY_GOOGLE : '',
			'bing'      => defined( 'RANKWEB_VERIFY_BING' ) ? RANKWEB_VERIFY_BING : '',
			'yandex'    => defined( 'RANKWEB_VERIFY_YANDEX' ) ? RANKWEB_VERIFY_YANDEX : '',
			'pinterest' => defined( 'RANKWEB_VERIFY_PINTEREST' ) ? RANKWEB_VERIFY_PINTEREST : '',
		);
		foreach ( RankWeb_Site_Tags::verify_tags( $codes, 'esc_attr' ) as $tag ) {
			echo $tag . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the name is a fixed string and the code was cleaned and escaped
		}
	},
	2
);

add_filter(
	'robots_txt',
	function ( $txt ) {
		$bots = defined( 'RANKWEB_BLOCK_CRAWLERS' ) ? (array) RANKWEB_BLOCK_CRAWLERS : array();
		return $bots ? RankWeb_Site_Tags::robots( (string) $txt, $bots ) : $txt;
	},
	60
);
