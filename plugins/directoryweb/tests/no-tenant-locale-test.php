<?php
/**
 * Regression: DirectoryWeb carries no wording, number rule or data of one country or one site, and a fresh install behaves
 * neutrally. Two parts:
 *
 * 1. Defaults on a fresh site (no site layer): no calling code, a number saved as typed, the Near me words and postal rule,
 *    district display names, labels.
 * 2. A scan of every runtime string (PHP strings by token, JS and JSON by value, readme.txt outside its changelog; comments
 *    are ignored because they may name a legacy data name) for the names of a country, its tax, registry and phone words, its
 *    currency and time zone, and the Animal Writes subject matter. Stored names (aw_* keys, aw_listing, field keys in
 *    acf-json) are not wording and are not matched.
 *
 * Run: php plugins/directoryweb/tests/no-tenant-locale-test.php
 */
define( 'ABSPATH', __DIR__ . '/' );
// phpcs:disable -- a command-line test with stand-ins for WordPress.
$filters = array();
function add_filter( $h, $cb, ...$r ) { global $filters; $filters[ $h ][] = $cb; }
function add_action( ...$a ) {}
function apply_filters( $h, $v, ...$rest ) { global $filters; foreach ( $filters[ $h ] ?? array() as $cb ) { $v = $cb( $v, ...$rest ); } return $v; }
function __( $t ) { return $t; }
function get_the_ID() { return 5; }
function get_post_meta( $id, $k, $single = false ) { return $GLOBALS['dw_meta'][ $id ][ $k ] ?? ''; }
$checks = 0;
$failed = array();
function chk( $ok, $what ) { global $checks, $failed; ++$checks; if ( ! $ok ) { $failed[] = $what; echo "FAIL $what\n"; } }

$root = dirname( __DIR__ );

// 1. A fresh site.
require $root . '/includes/labels.php';
require $root . '/includes/standalone-fallback.php';
function take( $file, $fn ) {
	preg_match( '/^function ' . preg_quote( $fn, '/' ) . '\(.*?^\}\n/ms', (string) file_get_contents( $file ), $m );
	chk( (bool) $m, "$fn is in " . basename( $file ) );
	if ( $m ) {
		eval( $m[0] );
	}
}
take( $root . '/includes/directory-map.php', 'directoryweb_map_text' );
take( $root . '/includes/directory-map.php', 'directoryweb_map_postal' );
take( $root . '/includes/places.php', 'directoryweb_district_common_names' );
take( $root . '/includes/listing-template.php', 'directoryweb_claim_card_render' );

$p = directoryweb_phone_settings();
chk( '' === $p['code'] && 0 === $p['group'] && '/^\d{6,15}$/' === $p['pattern'], 'fresh: no calling code, no grouping, 6 to 15 digits' );
chk( '+91 98765 43210' === directoryweb_ff_phone_store( '+91 98765 43210' ) && '9876543210' === directoryweb_ff_phone_store( '9876543210' ), 'fresh: a number is saved as typed (no +91 added)' );
chk( '' === directoryweb_ff_phone10( '12345' ) && '9198765432' === directoryweb_ff_phone10( '9198765432' ), 'fresh: no country rule (a leading 91 is not stripped)' );
add_filter( 'directoryweb_phone_settings', fn( $s ) => array_merge( $s, array( 'code' => '+81', 'pattern' => '/^\d{10}$/', 'group' => 3 ) ) );
chk( '+81 312 3456789' === directoryweb_ff_phone_store( '03 1234 56789' ) || '+81 312 345678' === directoryweb_ff_phone_store( '0312345678' ), 'a filter gives the calling code, rule and grouping' );
$filters = array();
$t = directoryweb_map_text();
chk( ! preg_match( '/PIN|district/i', implode( ' ', $t ) ) && 6 === count( $t ), 'fresh: Near me words name no PIN code or district' );
chk( array( 'digits' => false, 'pattern' => '' ) === directoryweb_map_postal(), 'fresh: Near me accepts any postal code (no six-digit rule)' );
add_filter( 'directoryweb_map_text', fn( $x ) => array_merge( $x, array( 'failed' => 'Sorry.', 'unknown' => 'x' ) ) );
chk( 'Sorry.' === directoryweb_map_text()['failed'] && ! isset( directoryweb_map_text()['unknown'] ), 'a filter changes a Near me word and cannot add keys' );
$filters = array();
chk( array() === directoryweb_district_common_names(), 'fresh: no district display names' );
add_filter( 'directoryweb_district_common_names', fn() => array( '12' => 'Alpha', 13 => '', 14 => 5 ) );
chk( array( 12 => 'Alpha' ) === directoryweb_district_common_names(), 'a filter gives display names; empty or non-text ones are dropped' );
$filters = array();
$l = directoryweb_labels();
chk( ! preg_match( '/animal|ngobase|UPI|helpline/i', implode( ' ', $l ) ), 'fresh: labels are neutral (' . implode( ' | ', $l ) . ')' );
$GLOBALS['dw_meta'] = array( 5 => array( 'aw_verified' => '1' ) );
chk( '' === directoryweb_claim_card_render( '<p>x</p>' ) && '<p>x</p>' === ( function () { $GLOBALS['dw_meta'] = array(); return directoryweb_claim_card_render( '<p>x</p>' ); } )(), 'the claim card helper hides the card on a verified listing only' );
chk( ! preg_grep( '/animal-writes/', array_keys( $filters ) ), 'fresh: no hook on a site block name' );

// 2. The scan.
$re   = '/animal ?writes|animalwrites|\banimal(?:s)? (?:welfare|helped|shelter|NGO)|\bwelfare\b|AWBI|Darpan|\bFCRA\b|\b12A\b|\b80G\b|ngobase\.org|(?-i:\bUPI\b)|Gaushala|Kerala|Pune\b|Mumbai|Delhi|Odisha|Jharkhand|Andhra|Madhya|\bIndia|Indian\b|\+91|Kolkata|(?-i:\bIST\b)|en-IN|\x{20B9}|\bINR\b|\bRs\.|(?-i:\bPIN\b)|Local Government Directory|lgdirectory/iu';
$skip = array( 'tests', 'languages', 'build', 'node_modules', 'vendor', 'assets/vendor' );
$exempt = array( 'includes/animal-writes-compat.php', 'includes/legacy-aliases.php' );

function scan_json_values( $v, array &$out ) {
	if ( is_array( $v ) ) {
		foreach ( $v as $x ) {
			scan_json_values( $x, $out );
		}
	} elseif ( is_string( $v ) ) {
		$out[] = $v;
	}
}
$bad = array();
$it  = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $f ) {
	$path = str_replace( '\\', '/', $f->getPathname() );
	$rel  = substr( $path, strlen( $root ) + 1 );
	$skipped = false;
	foreach ( $skip as $s ) {
		$skipped = $skipped || 0 === strpos( $rel, $s . '/' );
	}
	if ( $skipped || in_array( $rel, $exempt, true ) || ! preg_match( '/\.(php|js|json|css|txt)$/', $rel ) || 'package-lock.json' === basename( $rel ) ) {
		continue;
	}
	$src = (string) file_get_contents( $path );
	++$checks;
	if ( str_ends_with( $rel, '.php' ) ) {
		foreach ( token_get_all( $src ) as $tok ) {
			if ( is_array( $tok ) && in_array( $tok[0], array( T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML ), true ) && preg_match( $re, $tok[1], $mm ) ) {
				$bad[] = $rel . ':' . $tok[2] . ' ' . $mm[0];
			}
		}
	} elseif ( str_ends_with( $rel, '.js' ) || str_ends_with( $rel, '.css' ) ) {
		$js = preg_replace( '#/\*.*?\*/#s', '', $src );
		foreach ( explode( "\n", $js ) as $i => $line ) {
			$line = preg_replace( '#(?<![:"\'\w])//.*$#', '', $line );
			if ( preg_match( $re, $line, $mm ) ) {
				$bad[] = $rel . ':' . ( $i + 1 ) . ' ' . $mm[0];
			}
		}
	} elseif ( str_ends_with( $rel, '.json' ) ) {
		$vals = array();
		scan_json_values( json_decode( $src, true ), $vals );
		foreach ( $vals as $s ) {
			if ( preg_match( $re, $s, $mm ) ) {
				$bad[] = $rel . ' ' . $mm[0];
			}
		}
	} elseif ( 'readme.txt' === $rel ) {
		$body = explode( '== Changelog ==', $src )[0]; // history may keep names.
		foreach ( explode( "\n", $body ) as $i => $line ) {
			if ( preg_match( $re, $line, $mm ) ) {
				$bad[] = $rel . ':' . ( $i + 1 ) . ' ' . $mm[0];
			}
		}
	}
}
chk( ! $bad, 'no country or site wording in the runtime strings' . ( $bad ? ': ' . implode( '; ', array_slice( $bad, 0, 12 ) ) : '' ) );
$built = (string) file_get_contents( $root . '/build/index.js' );
chk( ! preg_match( '/\+91|Kolkata|animalwrites|Animal Writes|AWBI|Darpan/i', $built ), 'the React build carries none of them' );

echo $checks . ' checks, ' . count( $failed ) . " failed\n";
exit( $failed ? 1 : 0 );
