<?php
/**
 * The uninstall removes the attachments InsightWeb made itself, on a site whose "delete data" switch is on, and keeps them
 * when it is off. Real WordPress: a logo InsightWeb marked, a logo from before the mark (listed by its option and title), a
 * referring site's icon, and an image an admin added to the Media Library (in brand_logos, never removed). The backup stand-in
 * captures the header's list: ids and file names, not files. Runs in a multisite install with InsightWeb network-active, under a
 * runner that loads WordPress; it works on a throwaway site.
 *
 * @package insightweb
 */

// phpcs:disable -- a runner-driven test with WordPress loaded.

require_once WP_PLUGIN_DIR . '/insightweb/includes/core/site-cleanup.php';

$fail = 0;
$ok   = function ( $cond, $name ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};

// A throwaway site, so the uninstall's own deletes stay in it (the same way uninstall-site-delete-wp-test makes one).
$slug = 'attach' . wp_rand( 1000, 9999 );
$blog = (int) wp_insert_site(
	array(
		'domain'     => get_network()->domain,
		'path'       => '/' . $slug . '/',
		'network_id' => get_network()->id,
		'user_id'    => 1,
		'title'      => 'IW ' . $slug,
	)
);
switch_to_blog( $blog );

// A 1x1 PNG, the bytes the logo fetch would have stored.
$png = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==' );

$make = function ( string $name, string $title ) use ( $png ) {
	$up = wp_upload_bits( $name, null, $png );
	return (int) wp_insert_attachment(
		array(
			'post_mime_type' => 'image/png',
			'post_title'     => $title,
			'post_status'    => 'inherit',
		),
		$up['file']
	);
};

$build = function () use ( $make ) {
	$made = array(
		'marked_logo'   => $make( 'logo-mistral.png', 'Logo mistral' ),
		'marked_fav'    => $make( 'favicon-example.png', 'Favicon: example.com' ),
		'legacy_logo'   => $make( 'logo-openai.png', 'Logo openai' ),
		'library_image' => $make( 'holiday.png', 'Holiday photo' ),
	);
	insightweb_attachment_mark( $made['marked_logo'], 'logo' );
	insightweb_attachment_mark( $made['marked_fav'], 'favicon' );
	update_option( 'insightweb_brand_logos', array( 'mistral' => $made['marked_logo'], 'openai' => $made['legacy_logo'], 'picked' => $made['library_image'] ), false );
	update_option( 'insightweb_ref_icons', array( 'example.com' => $made['marked_fav'] ), false );
	return $made;
};

// Each file's name as the attachment has it, read before any delete.
$file_of = function ( int $id ) {
	return basename( (string) get_attached_file( $id ) );
};

// 1. Switch on: the plugin's three go (post and file), the library image stays, and the backup is told their ids and names.
update_option( 'insightweb_delete_data', 1, false );
$made  = $build();
$names = array();
$paths = array();
foreach ( $made as $key => $id ) {
	$names[ $key ] = $file_of( $id );
	$paths[ $key ] = (string) get_attached_file( $id );
}
$captured = null;
$backup   = function ( $plugin, $main, $names_opts, $prefixes, $tables, $attachments = array() ) use ( &$captured ) {
	$captured = $attachments;
	return true;
};
insightweb_uninstall_site( $backup );

$ok( null === get_post( $made['marked_logo'] ) && null === get_post( $made['marked_fav'] ) && null === get_post( $made['legacy_logo'] ), 'switch on: the logo, the icon and the logo from before the mark are deleted' );
$ok( null !== get_post( $made['library_image'] ) && '' !== (string) get_attached_file( $made['library_image'] ), 'switch on: the Media Library image the admin picked is kept, file included' );
$ok( ! file_exists( $paths['marked_logo'] ) && ! file_exists( $paths['marked_fav'] ) && ! file_exists( $paths['legacy_logo'] ), 'switch on: their files are gone from the uploads folder' );
$ok( file_exists( $paths['library_image'] ), 'switch on: the library image file is still in the uploads folder' );

$ids_in_backup = is_array( $captured ) ? array_column( $captured, 'id' ) : array();
sort( $ids_in_backup );
$want = array( $made['marked_logo'], $made['marked_fav'], $made['legacy_logo'] );
sort( $want );
$ok( $ids_in_backup === $want, 'the backup header lists the three attachments by id' );
$by_id = array();
foreach ( (array) $captured as $item ) {
	$by_id[ $item['id'] ] = $item['file'];
}
$ok( ( $by_id[ $made['marked_logo'] ] ?? '' ) === $names['marked_logo'] && ( $by_id[ $made['legacy_logo'] ] ?? '' ) === $names['legacy_logo'], 'the backup header gives each file name, not its path' );
$ok( ! in_array( $made['library_image'], $ids_in_backup, true ), 'the backup header does not list the library image' );

// 2. Switch off: nothing is listed, deleted or backed up; the same attachments are kept.
update_option( 'insightweb_delete_data', 0, false );
$made2   = $build();
$called  = false;
$backup2 = function () use ( &$called ) {
	$called = true;
	return true;
};
insightweb_uninstall_site( $backup2 );
$ok( ! $called && null !== get_post( $made2['marked_logo'] ) && null !== get_post( $made2['marked_fav'] ) && null !== get_post( $made2['legacy_logo'] ), 'switch off: the logo, the icon and the old logo are kept, and no backup is written' );

restore_current_blog();
echo $fail ? "$fail failed\n" : "all ok\n";
exit( $fail ? 1 : 0 );
