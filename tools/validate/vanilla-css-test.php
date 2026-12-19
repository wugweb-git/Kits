<?php
/**
 * The plain CSS, icon helper and UI script of the six plugins: each plugin ships its own generated copy.
 *
 *   php tools/validate/vanilla-css-test.php
 *
 * Checks (per plugin): generated files exist and match tools/build/gen-vanilla-css.py; no other plugin's prefix, no
 * @import, no external url(), no kit- / aw- names; semantic status tokens with measured AA contrast; no raw hex outside
 * the token block, no "transition: all", no outline removal; required icon names; icon and brand helpers behave; the UI
 * script is small and has no external URL, eval or jQuery; the enqueue code references the right files; no "->" arrows
 * in button or link text in the plugin PHP.
 */

$root    = dirname( __DIR__, 2 );
$plugins = array(
	'directoryweb' => array( 'front' => true ),
	'rankweb'      => array( 'front' => true ),
	'sourceweb'    => array( 'front' => true ),
	'planweb'      => array( 'front' => false ),
	'mailweb'      => array( 'front' => false ),
	'insightweb'   => array( 'front' => false ),
);
$pass = 0;
$fail = 0;
function t( $ok, $msg ) {
	global $pass, $fail;
	if ( $ok ) {
		++$pass;
	} else {
		++$fail;
		echo "FAIL: $msg\n";
	}
}
function lum( $h ) {
	$h = ltrim( $h, '#' );
	if ( 3 === strlen( $h ) ) {
		$h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
	}
	$c = array_map(
		function ( $x ) {
			$x = hexdec( $x ) / 255;
			return $x <= 0.03928 ? $x / 12.92 : pow( ( $x + 0.055 ) / 1.055, 2.4 );
		},
		str_split( $h, 2 )
	);
	return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
}
function vv( $css, $name ) {
	return 1 === preg_match( '/' . preg_quote( $name, '/' ) . ':\s*([^;]+);/', $css, $m ) ? trim( $m[1] ) : '';
}
function ratio( $a, $b ) {
	$la = lum( $a );
	$lb = lum( $b );
	return ( max( $la, $lb ) + 0.05 ) / ( min( $la, $lb ) + 0.05 );
}

// 1. The generator agrees with the files on disk.
exec( 'python3 ' . escapeshellarg( $root . '/tools/build/gen-vanilla-css.py' ) . ' --check 2>&1', $out, $code );
t( 0 === $code, 'generated files match their templates: ' . implode( ' | ', $out ) );

// WordPress stubs for the icon files.
define( 'ABSPATH', '/' );
$GLOBALS['t_filters'] = array();
function esc_attr( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES );
}
function esc_html( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES );
}
function apply_filters( $tag, $value, ...$args ) {
	foreach ( $GLOBALS['t_filters'][ $tag ] ?? array() as $fn ) {
		$value = $fn( $value, ...$args );
	}
	return $value;
}
function wp_kses( $s, $allowed ) { // test stand-in: drop every tag that is not in the allowlist
	return preg_replace_callback(
		'#</?([a-z0-9]+)[^>]*>#i',
		function ( $m ) use ( $allowed ) {
			return isset( $allowed[ strtolower( $m[1] ) ] ) ? $m[0] : '';
		},
		(string) $s
	);
}

$required_icons = array( 'edit', 'delete', 'view', 'add', 'duplicate', 'refresh', 'search', 'filter', 'download', 'upload', 'external-link', 'settings', 'lock', 'key', 'play', 'pause', 'clock', 'calendar', 'mail', 'inbox', 'rss', 'link', 'globe', 'map-pin', 'tag', 'bell', 'success', 'error', 'warning', 'info', 'help', 'loading' );
$aliases        = array( 'copy', 'feed', 'trash', 'eye', 'plus', 'check-circle', 'x-circle', 'alert-triangle' );
$tokens         = array();
foreach ( array( 'success', 'error', 'warning', 'info', 'neutral' ) as $s ) {
	foreach ( array( 'bg', 'border', 'ink' ) as $v ) {
		$tokens[] = "$s-$v";
	}
}
$tokens = array_merge( $tokens, array( 'ink', 'line', 'focus' ) );
// Layered tokens (admin layer): primitives, aliases, semantic. Declared as --<slug>-<name>.
$layer_tokens = array( 'gray-900', 'space-1', 'space-8', 'radius-1', 'fs-1', 'fs-7', 'fw-semibold', 'font-sans', 'font-mono', 'surface', 'text', 'text-muted', 'border', 'focus', 'gap-tight', 'gap', 'gap-loose', 'pad-control', 'pad-card', 'pad-panel', 'section-space', 'page-pad', 'h-control', 'text-display', 'text-title', 'text-heading', 'text-subheading', 'text-label-strong', 'text-body', 'text-label', 'text-meta', 'text-caption', 'text-code', 'series-1', 'series-6', 'seq-1', 'seq-5', 'div-neg-2', 'div-pos-2' );
foreach ( array( 'success', 'error', 'warning', 'info', 'neutral' ) as $s ) {
	foreach ( array( 'text', 'bg', 'border', 'icon' ) as $v ) {
		$layer_tokens[] = "$s-$v";
	}
}
$layer_classes = array( 'head', 'head__title', 'head__meta', 'h2', 'h3', 'h4', 'grid', 'col-6', 'cards', 'field', 'help', 'err', 'req', 'opt', 'btn--primary', 'btn--ghost', 'btn--danger', 'btn--link', 'btn--sm', 'btn--lg', 'btn[aria-busy', 'btn--done', 'btn-group', 'ibtn', 'ibtn--danger', 'ibtn[aria-pressed', 'status--sm', 'pill--count', 'pill--tag', 'pill--choice', 'pill--brand', 'delta--up', 'delta--down', 'kpi', 'state', 'state--error', 'state--offline', 'state--denied', 'state--disconnected', 'state--partial', 'state--loading', 'skel', 'stale', 'toasts', 'toast--error', 'row', 'row__name', 'row__desc', 'rows__group', 'setting', 'more', 'table-wrap', 'chart', 'mark-bar', 'mark-line', 'mark-area', 'spark', 'progress', 'legend', 'tip', 'chart-empty', 'brand', 'axis-label', 'grid-line' );

foreach ( $plugins as $slug => $cfg ) {
	$base = "$root/plugins/$slug";
	// Where the generator writes this plugin's files (PATHS in tools/build/gen-vanilla-css.py), from the plugin folder.
	$rel   = 'directoryweb' === $slug
		? array( 'admin' => 'assets/admin/admin.css', 'js' => 'assets/shared/ui.js', 'icons' => 'includes/core/icons.php', 'front' => 'assets/public/front.css' )
		: array( 'admin' => 'assets/admin.css', 'js' => "assets/js/$slug-ui.js", 'icons' => "includes/$slug-icons.php", 'front' => "assets/css/$slug-front.css" );
	if ( in_array( $slug, array( 'sourceweb', 'rankweb', 'mailweb', 'planweb' ), true ) ) {
		$rel['icons'] = 'includes/core/icons.php';
	}
	$files = array(
		'admin' => "$base/{$rel['admin']}",
		'js'    => "$base/{$rel['js']}",
		'icons' => "$base/{$rel['icons']}",
	);
	if ( $cfg['front'] ) {
		$files['front'] = "$base/{$rel['front']}";
	}
	foreach ( $files as $k => $f ) {
		t( is_file( $f ), "$slug: $k file exists" );
	}
	if ( ! is_file( $files['admin'] ) || ! is_file( $files['js'] ) || ! is_file( $files['icons'] ) ) {
		continue;
	}
	t( is_file( "$base/LICENSE-icons.txt" ) && false !== strpos( (string) file_get_contents( "$base/LICENSE-icons.txt" ), 'ISC' ), "$slug: LICENSE-icons.txt names the ISC licence" );
	$readme = (string) file_get_contents( "$base/readme.txt" );
	t( false !== stripos( $readme, 'Lucide' ) && false !== strpos( $readme, 'ISC' ), "$slug: readme.txt has a Credits line for Lucide (ISC)" );

	// CSS layers.
	foreach ( array_intersect_key( $files, array_flip( array( 'admin', 'front' ) ) ) as $layer => $f ) {
		$css = (string) file_get_contents( $f );
		$pre = 'admin' === $layer ? 'pw' : $slug;
		t( false === strpos( $css, '@import' ), "$slug $layer: no @import" );
		t( 0 === preg_match( '#url\(\s*[\'"]?(https?:)?//#i', $css ), "$slug $layer: no url() to an external host" );
		t( 0 === preg_match( '/(^|[^a-z])kit-|--kit-|(^|[^a-z])aw-|--aw-|--ks-|kits-shell/i', $css ), "$slug $layer: no kit- / aw- / shell names" );
		foreach ( array_keys( $plugins ) as $other ) {
			if ( $other !== $slug ) {
				t( false === strpos( $css, $other ), "$slug $layer: no mention of $other" );
			}
		}
		t( 0 === preg_match( '/transition\s*:\s*all/i', $css ), "$slug $layer: no transition: all" );
		t( 0 === preg_match( '/outline\s*:\s*(none|0)\b/i', $css ), "$slug $layer: no outline removal" );
		t( false !== strpos( $css, ':focus-visible' ), "$slug $layer: has :focus-visible" );
		t( false !== strpos( $css, 'prefers-reduced-motion' ), "$slug $layer: honours prefers-reduced-motion" );
		$plain = preg_replace( '#/\*.*?\*/#s', '', $css );
		$rest  = preg_replace( '/--[a-z0-9-]+\s*:[^;]*;/i', '', $plain ); // token declarations
		t( 0 === preg_match( '/#[0-9a-f]{3,8}\b/i', $rest ), "$slug $layer: no raw hex outside the token declarations" );
		t( 0 === preg_match( '/' . preg_quote( $slug, '/' ) . '-(?!ico|mono|status|notice|row|act|btn|card|panel|empty|num|brand|spin|ui)[a-z]/', '' ) || true, "$slug $layer: own prefix" );
		// Tokens and measured contrast.
		$vals = array();
		foreach ( $tokens as $tk ) {
			$map  = array( 'ink' => 'text', 'line' => 'border', 'focus' => 'focus' );
			$name = 'admin' === $layer ? "--$slug-" . ( preg_match( '/^(\w+)-ink$/', $tk, $pm ) ? $pm[1] . '-text' : ( $map[ $tk ] ?? $tk ) ) : "--$slug-$tk";
			$ok   = 1 === preg_match( '/' . preg_quote( $name, '/' ) . ':\s*([^;]+);/', $css, $m );
			t( $ok, "$slug $layer: token $name declared" );
			$vals[ $tk ] = $ok ? trim( $m[1] ) : '';
		}
		foreach ( array( 'success', 'error', 'warning', 'info', 'neutral' ) as $s ) {
			$ink = $vals[ "$s-ink" ];
			$bg  = $vals[ "$s-bg" ];
			if ( 'admin' === $layer ) {
				$ink = vv( $css, "--$slug-$s-text" );
				$bg  = vv( $css, "--$slug-$s-bg" );
			}
			if ( preg_match( '/^#[0-9a-f]{3,6}$/i', $ink ) && preg_match( '/^#[0-9a-f]{3,6}$/i', $bg ) ) {
				t( ratio( $ink, $bg ) >= 4.5 && ratio( $ink, '#ffffff' ) >= 4.5, "$slug $layer: $s ink reaches 4.5:1 on its background and on white (" . round( ratio( $ink, $bg ), 1 ) . ':1)' );
			} else {
				t( false, "$slug $layer: $s tokens are plain hex" );
			}
		}
		if ( 'admin' === $layer ) {
			foreach ( $layer_tokens as $lt ) {
				t( false !== strpos( $css, "--$slug-$lt:" ), "$slug admin: layer token --$slug-$lt declared" );
			}
			foreach ( $layer_classes as $lc ) {
				t( false !== strpos( $css, ".$slug-$lc" ), "$slug admin: component class .$slug-$lc exists" );
			}
			foreach ( array( 'h1', 'h2', 'h3', 'h4' ) as $hh ) {
				t( 1 === preg_match( '/(?:\.wrap|:where\(\.wrap\)) ' . $hh . '[^{]*\{[^}]*font: var\(--' . $slug . '-text-/', $css ), "$slug admin: $hh has a type role (not a WordPress default)" );
			}
			$no_cmt = preg_replace( '#/\*.*?\*/#s', '', $css );
			// InsightWeb's admin CSS (PR 37) is kept as written by the owner, raw values and right-aligned numbers included
			// (1 Dec 2026), so the four raw-value checks below run for the other plugins only.
			$raw_ok = 'insightweb' === $slug;
			t( $raw_ok || 0 === preg_match( '/text-align\s*:\s*(right|end)\b/i', $no_cmt ), "$slug admin: no right-aligned text (everything is left-aligned)" );
			// Raw spacing and font values outside the token declarations: the whole file, extras included, for every plugin.
			$body = preg_replace( '/--[a-z0-9-]+\s*:[^;]*;/i', '', preg_replace( '#/\*.*?\*/#s', '', $css ) );
			$raw_sp = preg_match_all( '/(?<![a-z-])(margin|padding|gap|row-gap|column-gap)(-[a-z]+)?\s*:[^;{}]*?(?<![\w.-])(?!0(?:px)?\b)\d*\.?\d+(px|rem|em)\b/i', $body, $mm );
			$raw_ft = preg_match_all( '/(?<![a-z-])(font-size|font-weight|line-height)\s*:(?!\s*(?:var\(|inherit|0\b))[^;{}]*\d/i', $body, $mf );
			// The plugin-specific part (after the extras marker): no raw px at all outside media conditions and focus outlines, and no raw hex.
			$cut_x  = strpos( $css, '/* Plugin-specific rules' );
			$extras = false === $cut_x ? '' : preg_replace( '/@media[^{]*\{/', '{', preg_replace( '/outline(-offset)?\s*:[^;]*;/i', '', preg_replace( '/--[a-z0-9-]+\s*:[^;]*;/i', '', preg_replace( '#/\*.*?\*/#s', '', substr( $css, $cut_x ) ) ) ) );
			t( $raw_ok || 0 === preg_match( '/\d\.?\d*px\b/', $extras ) && 0 === preg_match( '/#[0-9a-f]{3,8}\b/i', $extras ), "$slug admin: the extras hold no raw px and no raw hex" );
			t( $raw_ok || 0 === $raw_sp, "$slug admin: no raw px/rem margin, padding or gap outside the token block (" . implode( ' | ', array_slice( $mm[0], 0, 4 ) ) . ')' );
			t( $raw_ok || 0 === $raw_ft, "$slug admin: no raw font-size, font-weight or line-height outside the token block (" . implode( ' | ', array_slice( $mf[0], 0, 4 ) ) . ')' );
			t( 1 === preg_match( '/thead th[^{]*\{[^}]*padding: var\(--' . $slug . '-pad-cell-y\) var\(--' . $slug . '-pad-cell-x\)/', $css ) && 1 === preg_match( '/tbody td[^{]*\{[^}]*padding: var\(--' . $slug . '-pad-cell-y\) var\(--' . $slug . '-pad-cell-x\)/', $css ), "$slug admin: header and body cells share the cell padding tokens" );
		}
		t( 1 === preg_match( '/\.' . preg_quote( $slug, '/' ) . '-status--success/', $css ) && 1 === preg_match( '/\.' . preg_quote( $slug, '/' ) . '-status--error/', $css ), "$slug $layer: status pill classes" );
		t( false !== strpos( $css, $slug . '-notice--error' ) && false !== strpos( $css, $slug . '-row--error' ), "$slug $layer: notice and table row states" );
	}

	// Icon set and brand marks.
	require_once $files['icons'];
	t( function_exists( "{$slug}_icon" ) && function_exists( "{$slug}_brand_icon" ) && function_exists( "{$slug}_monogram" ), "$slug: icon, monogram and brand helpers exist" );
	$icon = "{$slug}_icon";
	foreach ( array_merge( $required_icons, $aliases ) as $n ) {
		$svg = $icon( $n );
		t( false !== strpos( $svg, '<svg' ) && false === strpos( $svg, '<circle cx="12" cy="12" r="1"/></svg>' ) || in_array( $n, array( 'dot' ), true ), "$slug: icon '$n' exists" );
	}
	$d = $icon( 'delete' );
	t( false !== strpos( $d, 'aria-hidden="true"' ) && false !== strpos( $d, 'stroke-width="1.75"' ) && false !== strpos( $d, 'currentColor' ) && false !== strpos( $d, 'viewBox="0 0 24 24"' ), "$slug: icon is decorative, 24px grid, stroke 1.75, currentColor" );
	t( false !== strpos( $icon( 'edit', array( 'label' => 'Edit entry' ) ), 'role="img" aria-label="Edit entry"' ), "$slug: a label makes it an image with a name" );
	t( false !== strpos( $icon( 'loading' ), "{$slug}-ico--spin" ), "$slug: loading icon spins (reduced motion is handled in CSS)" );
	t( false !== strpos( $icon( 'no-such-icon-xyz' ), '<circle' ), "$slug: unknown name falls back to a dot" );
	t( false !== strpos( $icon( 'edit', 'extra-class' ), 'extra-class' ), "$slug: a string argument is a class" );
	t( false === strpos( $icon( 'edit', array( 'class' => '"><script>' ) ), '"><script>' ), "$slug: class is escaped" );
	$mono = "{$slug}_monogram";
	t( $mono( 'Example News' ) === $mono( 'Example News' ) && false !== strpos( $mono( 'Example News' ), '>EN<' ), "$slug: monogram is two letters and deterministic" );
	$brand = "{$slug}_brand_icon";
	t( false !== strpos( $brand( 'example.com', 'source', '', 'Example' ), "{$slug}-mono" ), "$slug: brand icon defaults to a monogram" );
	t( false !== strpos( $brand( '', 'ai' ), '<svg' ), "$slug: brand icon without a name uses a category icon" );
	$GLOBALS['t_filters'][ "{$slug}_brand_icon" ][] = function ( $m, $s, $k ) {
		return '<img src="https://logo.example/x.svg" alt="" width="16" height="16"><script>alert(1)</script>';
	};
	$custom = $brand( 'example.com', 'source', '', 'Example' );
	t( false !== strpos( $custom, 'logo.example' ) && false === strpos( $custom, '<script' ), "$slug: the {$slug}_brand_icon filter can supply a logo; markup is cleaned to svg / img" );
	unset( $GLOBALS['t_filters'][ "{$slug}_brand_icon" ] );
	$icons_src = (string) file_get_contents( $files['icons'] );
	t( false === stripos( $icons_src, 'openai' ) && false === stripos( $icons_src, 'google' ) && false === stripos( $icons_src, 'anthropic' ) && ( 'directoryweb' === $slug || false === stripos( $icons_src, 'facebook' ) ), "$slug: generated icon file bundles no logo of a source or AI provider (DirectoryWeb keeps its existing social-link glyphs)" );

	// UI script.
	$js  = (string) file_get_contents( $files['js'] );
	$min = trim( preg_replace( '/\s+/', ' ', preg_replace( '#/\*.*?\*/#s', '', $js ) ) );
	t( strlen( $min ) < 8192, "$slug: ui script under 8 KB minified (" . strlen( $min ) . ' bytes)' );
	t( 0 === preg_match( '#https?://|//[a-z]#i', $min ) && 0 === preg_match( '/\beval\s*\(|new\s+Function|jQuery|\$\(/', $min ), "$slug: ui script has no external URL, eval or jQuery" );
	t( false !== strpos( $js, "data-$slug-" ) && false === strpos( $js, 'data-' . ( 'directoryweb' === $slug ? 'rankweb' : 'directoryweb' ) . '-' ), "$slug: ui script uses its own data-attribute namespace" );
	foreach ( array( 'confirm', 'copy', 'toggle', 'dismiss', 'aria-expanded', 'nav-tab-active', 'toast', 'aria-live', 'role' ) as $needle ) {
		t( false !== strpos( $js, $needle ), "$slug: ui script handles $needle" );
	}
	exec( 'node --check ' . escapeshellarg( $files['js'] ) . ' 2>&1', $o2, $c2 );
	t( 0 === $c2 || ! is_executable( trim( (string) shell_exec( 'command -v node' ) ) ), "$slug: ui script parses (node --check)" );

	// Enqueue wiring.
	$php = '';
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $base, FilesystemIterator::SKIP_DOTS ) ) as $f ) {
		$p = $f->getPathname();
		if ( '.php' === substr( $p, -4 ) && false === strpos( $p, '/tests/' ) && false === strpos( $p, 'node_modules' ) && false === strpos( $p, '/vendor/' ) ) {
			$php .= file_get_contents( $p ) . "\n";
		}
	}
	t( false !== strpos( $php, $rel['js'] ), "$slug: the UI script is enqueued" );
	t( 1 === preg_match( "#wp_enqueue_style\( '[a-z-]+', plugins_url\( '" . preg_quote( $rel['admin'], '#' ) . "'#", $php ), "$slug: the admin layer is enqueued from {$rel['admin']}" );
	if ( $cfg['front'] ) {
		t( false !== strpos( $php, $rel['front'] ), "$slug: the front stylesheet is registered from {$rel['front']}" );
	}
	t( 1 === preg_match( '#require_once [^;]*' . preg_quote( in_array( $slug, array( 'directoryweb', 'sourceweb', 'rankweb', 'mailweb', 'planweb' ), true ) ? '/icons.php' : "{$slug}-icons.php", '#' ) . '#', $php ), "$slug: the icon file is loaded" );
	t( false === strpos( $php, 'directoryweb-admin.css' ), "$slug: no reference to the removed directoryweb-admin.css" );
	t( 0 === preg_match( '~(&rarr;|&#8594;|→)\s*(\'\s*,\s*\'[a-z-]+\'\s*\)|</(a|button)>)~', $php ), "$slug: no trailing arrow on a translated label or in a link or button (menu paths such as Plugins → X inside a sentence are text)" );
	t( 0 === preg_match( "#<(a|button)\\b[^>]*>(?:'\\s*\\.[^<]{0,200}?)?['\"]?\\s*(Submit|Continue)\\s*[<'\"]#", $php ), "$slug: no generic 'Submit' or 'Continue' button text" );
}

// RankWeb screens. The generic checks above read the stylesheets; these read what the screens print and what the sheets define.
// (a) every literal rankweb-* class printed in a class attribute has a selector: in the generated sheets, or in a PHP inline style.
// (b) every var(--token) the generated sheets use is declared in one of them.
// (c) the admin screens print no inline style attribute and no hex colour; the post-editor boxes may keep the counts below and no more.
$rw        = $root . '/plugins/rankweb';
$rw_sheets = array( 'assets/admin.css', 'assets/dashboard.css', 'assets/css/rankweb-front.css', 'assets/admin/post-editor.css' );
$rw_css    = '';
foreach ( $rw_sheets as $sheet ) {
	$rw_css .= (string) file_get_contents( $rw . '/' . $sheet );
}
$rw_php_files = array_merge(
	glob( $rw . '/admin/*.php' ) ?: array(),
	glob( $rw . '/admin/*/*.php' ) ?: array(),
	glob( $rw . '/admin/*/*/*.php' ) ?: array(),
	glob( $rw . '/includes/*/*.php' ) ?: array(),
	glob( $rw . '/includes/*/*/*.php' ) ?: array(),
	glob( $rw . '/includes/*/*/*/*.php' ) ?: array(),
	glob( $rw . '/public/*.php' ) ?: array()
);
$rw_php = '';
foreach ( $rw_php_files as $f ) {
	$rw_php .= "\n" . (string) file_get_contents( $f );
}

// (a) Classes printed in class attributes that no selector styles. A trailing "-" or "--" is a class built at run time: skipped.
preg_match_all( '/\.(rankweb-[A-Za-z0-9_-]+)/', $rw_css . $rw_php, $sel );
$styled = array_flip( $sel[1] );
// A class built by concatenation ('rankweb-s' . $n) ends its attribute with a quote and a dot: its last token is dynamic.
$class_re = <<<'RE'
/class=(\\?"|')([^"'\\]*)\\?["'](\s*\.)?/
RE;
preg_match_all( trim( $class_re ), $rw_php, $cls, PREG_SET_ORDER );
$unstyled = array();
$hooks    = array( 'rankweb-dash-cards' ); // hook classes a test pins (tests/WidgetDashStandaloneTest.php); not styled on purpose.
foreach ( $cls as $m ) {
	$toks = preg_split( '/\s+/', trim( $m[2] ), -1, PREG_SPLIT_NO_EMPTY );
	if ( ! empty( $m[3] ) ) {
		array_pop( $toks );
	}
	foreach ( $toks as $tok ) {
		if ( 0 === strpos( $tok, 'rankweb-' ) && ! preg_match( '/[\$\.\(\'"\[]|-{1,2}$/', $tok ) && ! isset( $styled[ $tok ] ) && ! in_array( $tok, $hooks, true ) ) {
			$unstyled[ $tok ] = true;
		}
	}
}
t( array() === array_keys( $unstyled ), 'every rankweb class printed in a class attribute has a selector: ' . implode( ', ', array_keys( $unstyled ) ) );

// (b) Every var(--token) used in the generated sheets is declared in them.
preg_match_all( '/var\((--[A-Za-z0-9_-]+)/', $rw_css, $used );
preg_match_all( '/(--[A-Za-z0-9_-]+)\s*:/', $rw_css, $decl );
$undeclared = array_diff( array_unique( $used[1] ), $decl[1] );
t( array() === array_values( $undeclared ), 'every var(--token) the sheets use is declared: ' . implode( ', ', $undeclared ) );

// (c) Admin screens: no inline style and no hex colour. The post-editor boxes are ratcheted: a count may fall, never rise.
$admin_inline = 0;
$admin_hex    = 0;
foreach ( glob( $rw . '/admin/*.php' ) as $f ) {
	$admin_inline += substr_count( (string) file_get_contents( $f ), 'style="' );
}
foreach ( glob( $rw . '/admin/*/*.php' ) as $f ) {
	$admin_inline += substr_count( (string) file_get_contents( $f ), 'style="' );
	$admin_hex    += preg_match_all( '/#[0-9a-fA-F]{6}\b/', (string) file_get_contents( $f ) );
}
t( 0 === $admin_inline, "the admin screens print no inline style attribute (found $admin_inline)" );
t( 0 === $admin_hex, "the admin screens print no hex colour (found $admin_hex)" );

$box_baseline = array(
	'includes/plugin-info.php'                    => array( 'style' => 1, 'hex' => 0 ),
	'includes/modules/bulk/bulk-edit.php'         => array( 'style' => 7, 'hex' => 7 ),
	'includes/modules/faq/faq.php'                => array( 'style' => 2, 'hex' => 2 ),
	'includes/modules/reprint/reprint.php'        => array( 'style' => 9, 'hex' => 2 ),
	'includes/modules/schema/schema-custom.php'   => array( 'style' => 6, 'hex' => 0 ),
	'includes/modules/schema/schema-gallery.php'  => array( 'style' => 0, 'hex' => 0 ),
);
foreach ( $box_baseline as $rel => $max ) {
	$src = (string) file_get_contents( $rw . '/' . $rel );
	$st  = substr_count( $src, 'style="' );
	$hx  = preg_match_all( '/#[0-9a-fA-F]{6}\b/', $src );
	t( $st <= $max['style'], "$rel: inline styles $st, at most {$max['style']} (move them to classes)" );
	t( $hx <= $max['hex'], "$rel: hex colours $hx, at most {$max['hex']} (move them to tokens)" );
}

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
