<?php
/**
 * The attachments InsightWeb made itself: which ones an uninstall removes. A logo or favicon it fetched is removed; an
 * image an admin added to the Media Library is kept, even when it sits in an option. Plain test, no WordPress: the
 * WordPress calls are stand-ins over $GLOBALS.
 *
 * @package insightweb
 */

// phpcs:disable -- a plain test.

$root   = dirname( __DIR__ );
$failed = 0;
$check  = function ( bool $ok, string $what ) use ( &$failed ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$failed;
	}
};

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', $root . '/' );
}

// Stand-ins: posts (attachments and others) with their meta, and the options that list the ids.
$GLOBALS['iw_posts'] = array(
	// 11: a logo InsightWeb fetched and marked when it made it (in brand_logos).
	11 => array( 'post_type' => 'attachment', 'post_title' => 'Logo mistral', 'file' => '/up/logo-mistral.png', 'meta' => array( '_insightweb_created' => 'logo' ) ),
	// 12: a favicon InsightWeb made and marked (in ref_icons).
	12 => array( 'post_type' => 'attachment', 'post_title' => 'Favicon: example.com', 'file' => '/up/favicon-example.png', 'meta' => array( '_insightweb_created' => 'favicon', '_insightweb_favicon_host' => 'example.com' ) ),
	// 13: a logo made before the mark existed: no mark, its title is the one InsightWeb gives, and it is listed.
	13 => array( 'post_type' => 'attachment', 'post_title' => 'Logo openai', 'file' => '/up/logo-openai.png', 'meta' => array() ),
	// 14: a favicon made before the mark: the host meta the module already set.
	14 => array( 'post_type' => 'attachment', 'post_title' => 'Favicon: old.example', 'file' => '/up/favicon-old.png', 'meta' => array( '_insightweb_favicon_host' => 'old.example' ) ),
	// 15: a library image an admin picked, and it sits in brand_logos: never removed (no mark, not the title InsightWeb gives).
	15 => array( 'post_type' => 'attachment', 'post_title' => 'Holiday photo', 'file' => '/up/holiday.jpg', 'meta' => array() ),
	// 16: a library image in no option at all.
	16 => array( 'post_type' => 'attachment', 'post_title' => 'Team picture', 'file' => '/up/team.jpg', 'meta' => array() ),
	// 17: a post that is not an attachment, listed in ref_icons by mistake.
	17 => array( 'post_type' => 'post', 'post_title' => 'Logo fake', 'file' => '', 'meta' => array() ),
);
$GLOBALS['iw_opts'] = array(
	'insightweb_brand_logos' => array( 'mistral' => 11, 'openai' => 13, 'picked' => 15, 'post' => 17, 'none' => 0 ),
	'insightweb_ref_icons'   => array( 'example.com' => 12, 'old.example' => 14, 'gone.example' => 0 ),
);
$GLOBALS['iw_deleted'] = array();

function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['iw_opts'] ) ? $GLOBALS['iw_opts'][ $name ] : $default;
}
function get_post( $id ) {
	$p = $GLOBALS['iw_posts'][ (int) $id ] ?? null;
	return $p ? (object) array( 'ID' => (int) $id, 'post_type' => $p['post_type'], 'post_title' => $p['post_title'] ) : null;
}
function get_post_type( $id ) {
	$p = $GLOBALS['iw_posts'][ (int) $id ] ?? null;
	return $p ? $p['post_type'] : false;
}
function get_post_meta( $id, $key, $single = false ) {
	return $GLOBALS['iw_posts'][ (int) $id ]['meta'][ $key ] ?? '';
}
function update_post_meta( $id, $key, $value ) {
	$GLOBALS['iw_posts'][ (int) $id ]['meta'][ $key ] = $value;
	return true;
}
function get_attached_file( $id ) {
	return $GLOBALS['iw_posts'][ (int) $id ]['file'] ?? '';
}
function get_posts( $args = array() ) {
	$out = array();
	foreach ( $GLOBALS['iw_posts'] as $id => $p ) {
		if ( 'attachment' !== $p['post_type'] ) {
			continue;
		}
		if ( ! empty( $args['meta_key'] ) && ! array_key_exists( $args['meta_key'], $p['meta'] ) ) {
			continue;
		}
		$out[] = (int) $id;
	}
	return $out;
}
function wp_delete_attachment( $id, $force = false ) {
	$GLOBALS['iw_deleted'][] = (int) $id;
	unset( $GLOBALS['iw_posts'][ (int) $id ] );
	return (object) array( 'ID' => (int) $id );
}

require $root . '/includes/core/uninstall-attachments.php';

$ids = array_column( insightweb_attachment_list(), 'id' );
sort( $ids );

$check( in_array( 11, $ids, true ), 'a logo InsightWeb made and marked is listed' );
$check( in_array( 12, $ids, true ), 'a favicon InsightWeb made and marked is listed' );
$check( in_array( 13, $ids, true ), 'a logo made before the mark is listed (title InsightWeb gives, in brand_logos)' );
$check( in_array( 14, $ids, true ), 'a favicon made before the mark is listed (the host meta the module set)' );
$check( ! in_array( 15, $ids, true ), 'an admin-picked image in brand_logos is kept (no mark, title is not InsightWeb\'s)' );
$check( ! in_array( 16, $ids, true ), 'a Media Library image in no option is kept' );
$check( ! in_array( 17, $ids, true ), 'a post that is not an attachment is never listed' );
$check( ! in_array( 0, $ids, true ), 'an id of 0 (none found) is never listed' );

$files = array();
foreach ( insightweb_attachment_list() as $item ) {
	$files[ $item['id'] ] = $item['file'];
}
$check( 'logo-mistral.png' === ( $files[11] ?? '' ) && 'favicon-old.png' === ( $files[14] ?? '' ), 'each listed item carries its file name, not its path' );

$n = insightweb_attachments_delete( insightweb_attachment_list() );
sort( $GLOBALS['iw_deleted'] );
$check( array( 11, 12, 13, 14 ) === $GLOBALS['iw_deleted'] && 4 === $n, 'delete removes exactly the listed attachments and counts them' );
$check( isset( $GLOBALS['iw_posts'][15], $GLOBALS['iw_posts'][16], $GLOBALS['iw_posts'][17] ), 'the kept images and the post are still there after the delete' );

// Marking: a new logo or favicon is marked when it is made, so the next uninstall finds it by its mark alone.
insightweb_attachment_mark( 21, 'logo' );
$GLOBALS['iw_posts'][21] = array( 'post_type' => 'attachment', 'post_title' => 'Logo new', 'file' => '/up/logo-new.png', 'meta' => array( '_insightweb_created' => 'logo' ) );
$check( in_array( 21, array_column( insightweb_attachment_list(), 'id' ), true ), 'a logo made after this version is listed by its mark, without any option' );

echo $failed ? "$failed failed\n" : "all ok\n";
exit( $failed ? 1 : 0 );
