<?php
/**
 * Shared scan for the per-plugin "no tenant data" tests (plugins/<plugin>/tests/no-tenant-shipped-data-test.php).
 *
 * A distributable plugin ships generic defaults only: no sample, seed, wording or list that belongs to one site (Animal
 * Writes: animal welfare, India, Indian bodies and registers). What a site needs lives in its layer under
 * sites/<site>/<plugin>/ and reaches the plugin through a filter.
 *
 * What is scanned, per plugin folder:
 *  - PHP: string literals and inline HTML (comments excluded);
 *  - JSON, CSV, XML, YAML, TXT data files: every line (package-lock.json, composer.lock and screenshots excluded);
 *  - JS and CSS in src/ and assets/ (comments stripped), minified and vendored files excluded;
 *  - readme.txt: the text before the changelog (history may name the site).
 * Skipped: tests/, languages/, build/, node_modules/, vendor/, CHANGELOG*, PENDING*, *.md (docs keep history).
 *
 * Stored names (aw_* keys, post type, table and option names) are not tokens here: they are a later step. The tokens are
 * the words a visitor or an administrator would read.
 *
 * @package kits
 */

/** The tokens, as one case-insensitive pattern. */
function kits_tenant_tokens_regex() {
	return '/animal[ -]?welfare|animal ?writes|animalwrites|\bIndia\b|\bIndian\b|\bAWBI\b|Darpan|Supreme Court of India|Apex Court|Green Tribunal|\bFCRA\b|\b80G\b|\b12A\b|gaushala|goshala|\bNGOs?\b|\bgov\.in\b|\bnic\.in\b|\bco\.in\b|ngodarpan|stray (?:dog|animal|cattle|cow)|street dog|community dog|\brabies\b|veterinar|\bUPI (?:ID|handle)\b|\bPIN code\b|₹/iu';
}

/**
 * The hits in one plugin folder.
 *
 * @param string   $root   Plugin folder.
 * @param string[] $exempt Paths (relative to $root) a hit is allowed in, with why in the calling test.
 * @return string[] "file:line token :: text".
 */
function kits_tenant_scan( $root, array $exempt = array() ) {
	$re   = kits_tenant_tokens_regex();
	$hits = array();
	$it   = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
	foreach ( $it as $f ) {
		$p   = str_replace( '\\', '/', (string) $f );
		$rel = substr( $p, strlen( rtrim( str_replace( '\\', '/', $root ), '/' ) ) + 1 );
		if ( in_array( $rel, $exempt, true ) || preg_match( '#(^|/)(tests|languages|build|node_modules|vendor)/#', $rel ) || preg_match( '#(^|/)(CHANGELOG|PENDING)[^/]*$#i', $rel ) || preg_match( '#(package-lock\.json|composer\.lock|screenshots\.json|\.min\.(js|css)|\.md)$#', $rel ) ) {
			continue;
		}
		$src = (string) file_get_contents( $p );
		if ( preg_match( '/\.php$/', $p ) ) {
			foreach ( token_get_all( $src ) as $t ) {
				if ( is_array( $t ) && in_array( $t[0], array( T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML ), true ) && preg_match( $re, $t[1], $m ) ) {
					$hits[] = $rel . ':' . $t[2] . ' ' . $m[0] . ' :: ' . substr( trim( preg_replace( '/\s+/', ' ', $t[1] ) ), 0, 90 );
				}
			}
		} elseif ( preg_match( '/\.(js|css)$/', $p ) && preg_match( '#^(src|assets)/#', $rel ) ) {
			$code = preg_replace( '#/\*.*?\*/|(?<![:"\'\\\\])//[^\n]*#s', '', $src );
			foreach ( explode( "\n", $code ) as $i => $l ) {
				if ( strlen( $l ) < 2000 && preg_match( $re, $l, $m ) ) { // a long line is a bundled library
					$hits[] = $rel . ':' . ( $i + 1 ) . ' ' . $m[0] . ' :: ' . substr( trim( $l ), 0, 90 );
				}
			}
		} elseif ( 'readme.txt' === $rel ) {
			$cut = stripos( $src, '== Changelog ==' );
			foreach ( explode( "\n", false === $cut ? $src : substr( $src, 0, $cut ) ) as $i => $l ) {
				if ( preg_match( $re, $l, $m ) ) {
					$hits[] = $rel . ':' . ( $i + 1 ) . ' ' . $m[0] . ' :: ' . substr( trim( $l ), 0, 90 );
				}
			}
		} elseif ( preg_match( '/\.(json|csv|xml|ya?ml|txt)$/', $p ) ) {
			foreach ( explode( "\n", $src ) as $i => $l ) {
				if ( preg_match( $re, $l, $m ) ) {
					$hits[] = $rel . ':' . ( $i + 1 ) . ' ' . $m[0] . ' :: ' . substr( trim( $l ), 0, 90 );
				}
			}
		}
	}
	return $hits;
}

/**
 * Run the scan for one plugin and print the result; exit code 1 on a hit.
 *
 * @param string   $plugin Plugin slug (folder under plugins/).
 * @param string[] $exempt Allowed paths.
 */
function kits_tenant_scan_run( $plugin, array $exempt = array() ) {
	$hits = kits_tenant_scan( dirname( __DIR__, 2 ) . '/plugins/' . $plugin, $exempt );
	foreach ( $hits as $h ) {
		echo "FAIL $h\n";
	}
	echo $hits ? count( $hits ) . " tenant token(s) in the shipped files of $plugin\n" : "ok: no tenant token in the shipped data and strings of $plugin\n";
	exit( $hits ? 1 : 0 );
}
