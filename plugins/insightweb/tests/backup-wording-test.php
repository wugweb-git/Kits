<?php
/**
 * The words of Settings → Data for uninstall backups: one short sentence in the "?" tip, singular and plural forms,
 * and words (not "0 backup file(s)") when there is none. Reads the source; no WordPress needed.
 *
 * Run: php tests/backup-wording-test.php
 *
 * @package insightweb
 */

$insightweb_fail = 0;
$insightweb_ok   = static function ( bool $cond, string $what ) use ( &$insightweb_fail ): void {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $cond ) {
		++$insightweb_fail;
	}
};
$insightweb_data = (string) file_get_contents( dirname( __DIR__ ) . '/admin/sections/settings/schedule-and-data.php' );
$insightweb_scr  = (string) file_get_contents( dirname( __DIR__ ) . '/admin/screen.php' );

$insightweb_ok( false === strpos( $insightweb_data . $insightweb_scr, 'file(s)' ), 'no "file(s)": singular and plural are separate forms' );
$insightweb_ok( 1 === preg_match( "/_n\( '%1\\\$d backup file, %2\\\$s in total\.', '%1\\\$d backup files, %2\\\$s in total\.'/", $insightweb_data ), 'the count line has a singular and a plural form' );
$insightweb_ok( false !== strpos( $insightweb_data, "'No backup files.'" ), 'none: "No backup files." in words' );
$insightweb_ok( 1 === preg_match( "/insightweb_help_tip\( __\( '([^']+)'/", $insightweb_data, $insightweb_m ) && 1 === substr_count( rtrim( $insightweb_m[1], '.' ), '.' ) + 1 && false === strpos( $insightweb_m[1], ';' ) && strlen( $insightweb_m[1] ) <= 90, 'the tip is one short sentence' );
$insightweb_ok( false !== strpos( $insightweb_data, 'stays here until you remove it.' ), 'the fact that the uninstall backup stays is on the page, not in the tip' );
$insightweb_ok( 1 === preg_match( "/_n\( 'Deleted %d backup file\.', 'Deleted %d backup files\.'/", $insightweb_scr ), 'the deleted notice has a singular and a plural form' );
$insightweb_ok( 1 === preg_match( "/_n\( 'Delete %d InsightWeb backup file now\?/", $insightweb_data ), 'the confirm question has a singular and a plural form' );

echo 0 === $insightweb_fail ? "backup-wording: all ok\n" : "backup-wording: FAIL={$insightweb_fail}\n";
exit( 0 === $insightweb_fail ? 0 : 1 );
