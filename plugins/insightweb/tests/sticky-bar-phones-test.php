<?php
/**
 * The InsightWeb navigation bar stays at the top of the screen while the page scrolls, at 600 px and below only.
 *
 * Checks the stylesheet source (tools/build/vanilla-css/extras/insightweb.admin.css) and its generated copy
 * (assets/admin.css): the bar is sticky at top 0 inside the 600 px media block and nowhere else; the open Menu is
 * scrollable on a short screen; the focus and anchor scroll offsets clear the bar; the admin bar offset is unchanged.
 *
 * Usage: php plugins/insightweb/tests/sticky-bar-phones-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test that reads two files.
$root    = dirname( __DIR__, 3 );
$extras  = $root . '/tools/build/vanilla-css/extras/insightweb.admin.css';
$shipped = dirname( __DIR__ ) . '/assets/admin.css';

$fail = 0;
$ok   = 0;

function sticky_check( bool $cond, string $label ): void {
	global $fail, $ok;
	if ( $cond ) {
		++$ok;
		echo "ok   $label\n";
	} else {
		++$fail;
		echo "FAIL $label\n";
	}
}

/**
 * The bodies of every @media block whose query is exactly $query, brace-matched.
 *
 * @param string $css   The stylesheet.
 * @param string $query The media query, e.g. "(max-width: 600px)".
 * @return string[]
 */
function sticky_media_blocks( string $css, string $query ): array {
	$out = array();
	$head = '@media ' . $query . ' {';
	$pos  = 0;
	while ( false !== ( $at = strpos( $css, $head, $pos ) ) ) {
		$start = $at + strlen( $head );
		$depth = 1;
		$i     = $start;
		$len   = strlen( $css );
		while ( $i < $len && $depth > 0 ) {
			$c = $css[ $i ];
			if ( '{' === $c ) {
				++$depth;
			} elseif ( '}' === $c ) {
				--$depth;
			}
			++$i;
		}
		$out[] = substr( $css, $start, $i - $start - 1 );
		$pos   = $i;
	}
	return $out;
}

/**
 * The text outside every media block, so a rule there can be told apart from one inside.
 *
 * @param string $css The stylesheet.
 */
function sticky_outside_media( string $css ): string {
	$out = $css;
	foreach ( array( '(max-width: 600px)' ) as $q ) {
		foreach ( sticky_media_blocks( $css, $q ) as $block ) {
			$out = str_replace( $block, '', $out );
		}
	}
	return $out;
}

foreach ( array( 'extras' => $extras, 'shipped' => $shipped ) as $which => $path ) {
	if ( ! is_readable( $path ) ) {
		sticky_check( false, "$which file is readable: $path" );
		continue;
	}
	$css   = (string) file_get_contents( $path );
	$phone = implode( "\n", sticky_media_blocks( $css, '(max-width: 600px)' ) );

	sticky_check( '' !== $phone, "$which: there is a 600 px media block" );

	sticky_check(
		(bool) preg_match( '/body\.pw-ui \.insightweb-topnav \{[^}]*position: sticky;[^}]*top: 0;/', $phone ),
		"$which: the bar is sticky at top 0 at 600 px and below"
	);
	sticky_check(
		! preg_match( '/insightweb-topnav[^{}]*\{[^}]*position: sticky/', sticky_outside_media( $css ) ),
		"$which: no sticky rule outside the 600 px block (nothing changes above 600 px)"
	);
	sticky_check(
		(bool) preg_match( '/is-open \.insightweb-topnav__list \{[^}]*flex-wrap: nowrap;[^}]*max-height: calc\(100vh - 6\.5rem\);[^}]*overflow-y: auto;/', $phone ),
		"$which: the open Menu scrolls inside the screen on a short screen, one column (no wrap)"
	);
	sticky_check(
		(bool) preg_match( '/scroll-padding-top: 3\.6rem/', $phone ),
		"$which: focus and anchor scrolling clear the bar (scroll-padding-top)"
	);
	sticky_check(
		(bool) preg_match( '/scroll-margin-top: 3\.6rem/', $phone ),
		"$which: in-page anchor targets clear the bar (scroll-margin-top)"
	);
	sticky_check(
		(bool) preg_match( '/body\.pw-ui \.insightweb-topnav \{ margin-top: 46px; \}/', $phone ),
		"$which: the 46 px admin bar offset is kept"
	);
}

echo "\n$ok ok, $fail failed\n";
exit( $fail ? 1 : 0 );
