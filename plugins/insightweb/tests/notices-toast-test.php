<?php
/**
 * InsightWeb messages: a notice is one line with compact spacing; the success toast sits at the bottom right at every
 * width, so it never covers the navigation bar (which is sticky at the top on phones); it leaves by itself after 4 s and
 * can be closed sooner; it does not take focus and is announced politely; warnings and errors stay as notices until they
 * are dismissed; the toast's motion is off under reduced motion.
 *
 * Usage: php plugins/insightweb/tests/notices-toast-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test that reads source files.
$root    = dirname( __DIR__, 3 );
$extras  = $root . '/tools/build/vanilla-css/extras/insightweb.admin.css';
$shipped = dirname( __DIR__ ) . '/assets/admin.css';
$ui      = dirname( __DIR__ ) . '/assets/js/insightweb-ui.js';
$comp    = dirname( __DIR__ ) . '/admin/components.php';

$fail = 0;
$ok   = 0;

function toast_check( bool $cond, string $label ): void {
	global $fail, $ok;
	if ( $cond ) {
		++$ok;
		echo "ok   $label\n";
	} else {
		++$fail;
		echo "FAIL $label\n";
	}
}

foreach ( array( 'extras' => $extras, 'shipped' => $shipped ) as $which => $path ) {
	$css = is_readable( $path ) ? (string) file_get_contents( $path ) : '';
	toast_check( '' !== $css, "$which: stylesheet is readable" );
	toast_check(
		(bool) preg_match( '/body\.pw-ui \.notice \{[^}]*padding: var\(--insightweb-gap-tight\) var\(--insightweb-gap\)/', $css ),
		"$which: a notice is one line with compact padding"
	);
	toast_check(
		(bool) preg_match( '/body\.pw-ui \.notice p \{ margin: 0; \}/', $css ),
		"$which: a notice paragraph has no margin"
	);
	toast_check(
		(bool) preg_match( '/body\.pw-ui \.insightweb-toasts \{[^}]*top: auto;[^}]*bottom: var\(--insightweb-space-4\);/', $css ),
		"$which: the toast stack sits at the bottom (top auto, bottom space-4) at every width"
	);
	toast_check(
		(bool) preg_match( '/@media \(prefers-reduced-motion: reduce\) \{[^}]*\.insightweb-toast \{ animation: none; \}/s', $css ),
		"$which: the toast motion is off under reduced motion"
	);
	toast_check(
		! preg_match( '/insightweb-toasts \{[^}]*top: calc\(var\(--insightweb-space-5\) \+ 46px\)/', $css ) || (bool) preg_match( '/body\.pw-ui \.insightweb-toasts \{[^}]*top: auto;/', $css ),
		"$which: no top placement for the toast stack wins over the bottom placement"
	);
}

$js = is_readable( $ui ) ? (string) file_get_contents( $ui ) : '';
toast_check( (bool) preg_match( '/timer = setTimeout\(kill, 4000\)/', $js ), 'js: a success or info toast leaves after 4 s' );
toast_check( (bool) preg_match( "/if \(t === 'success' \|\| t === 'info'\) \{ clearTimeout\(timer\);/", $js ), 'js: only success and info leave by themselves' );
toast_check( (bool) preg_match( "/x\.addEventListener\('click', kill\)/", $js ), 'js: the close button dismisses the toast at once' );
toast_check( (bool) preg_match( "/s\.setAttribute\('aria-live', 'polite'\)/", $js ), 'js: the toast stack is a polite live region' );
toast_check( ! preg_match( '/\.focus\(/', $js ), 'js: a toast never takes focus' );

$comp_src = is_readable( $comp ) ? (string) file_get_contents( $comp ) : '';
toast_check(
	(bool) preg_match( "/if \( 'success' === \\\$type \) \{\s*\\\$markup = \(string\) preg_replace\( '#\^<div#', '<div data-insightweb-toast=\"success\"'/", $comp_src ),
	'php: only a success message becomes a toast (warnings and errors stay as notices)'
);

toast_check(
	(bool) preg_match( "/elseif \( false === strpos\( \\\$markup, 'update-nag' \) \) \{/", $comp_src ),
	'php: a warning or error notice has a dismiss button, and WordPress\'s own update notice is left alone'
);

foreach ( array( 'extras' => $extras, 'shipped' => $shipped ) as $which => $path ) {
	$css = is_readable( $path ) ? (string) file_get_contents( $path ) : '';
	toast_check( (bool) preg_match( '/\.insightweb-notice__x \{[^}]*min-width: var\(--insightweb-h-control\)[^}]*min-height: var\(--insightweb-h-control\)/', $css ), "$which: the notice close button is at least a control high and wide" );
	toast_check( (bool) preg_match( '/\.insightweb-notice__x:focus-visible \{ outline: 2px solid var\(--insightweb-focus\)/', $css ), "$which: the notice close button shows a focus ring" );
	toast_check( ! preg_match( '/insightweb-notice__x[^}]*(transition|animation)/', $css ), "$which: the notice close button has no motion" );
	toast_check( (bool) preg_match( '/no-js[^{]*\.insightweb-notice__x \{ display: none; \}/', $css ), "$which: with scripts off the close button is not shown (the notice stays)" );
}
toast_check( (bool) preg_match( '/class="insightweb-notice__x" data-insightweb-dismiss aria-label="\' \. esc_attr__\( \'Dismiss this message\'/', $comp_src ), 'php: the close button has the accessible name "Dismiss this message" and the dismiss hook' );
toast_check( (bool) preg_match( "/hasAttribute\\(N \\+ 'dismiss'\\)[^}]*closest\\('\\.insightweb-notice,\\.notice'\\)/s", (string) file_get_contents( $ui ) ), 'js: the dismiss hook removes the closest notice' );

echo "\n$ok ok, $fail failed\n";
exit( $fail ? 1 : 0 );
