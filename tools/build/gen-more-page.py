#!/usr/bin/env python3
"""Generate each product's "More from Kits" tab (includes/more-from-kits.php; Kits Core: includes/more-products.php).

"More from Kits" is the LAST TAB of each plugin's own tab bar (owner, 28 Nov 2026), never a menu item. Every plugin works
on its own and ships its own copy, so the file is one template with a per-product function prefix, written into each plugin.
It lists the other Kits plugins (the six products, never Kits Core, minus this one) with one neutral line each and one link: to the plugin's admin screen when it is installed
and active, otherwise to its public product page. It makes no request, installs nothing and tracks nothing.

The screen is registered hidden (no parent, so no sidebar or submenu entry) at admin.php?page=<plugin>-more with the
install_plugins capability; the plugin's tab bars link to it. InsightWeb has no separate page: its tab list is a PHP list, so
"More from Kits" is its last Search Insights tab (insightweb-tabs.php) and the old page address redirects there.
`--check` fails when a committed copy differs from what the template makes (CI).

Usage: python3 tools/build/gen-more-page.py [--check]
"""
import argparse, pathlib, re, sys

ROOT = pathlib.Path(__file__).resolve().parents[2]

# slug -> function prefix, menu parent expression, output file, the plugin's own tab-list function ('' when it has none),
#         whether the tab bar only exists with Kits Core's shell, the tab's address relative to wp-admin, tab-only (no own page)
TARGETS = {
    'directoryweb': dict(p='directoryweb', parent='DIRECTORYWEB_PAGE', out='includes/more-from-kits.php', tabs='directoryweb_ui_tabs', shell=True),
    'rankweb': dict(p='rankweb', parent='RANKWEB_SEO_MENU', out='includes/more-from-kits.php', tabs='rankweb_ui_tabs', shell=True, strip=True),
    'insightweb': dict(p='insightweb', parent='INSIGHTWEB_SI_SLUG', out='includes/more-from-kits.php', tabs='', shell=False,
                       rel="admin.php?page=insightweb&tab=more", tab_only=True),
    'sourceweb': dict(p='sourceweb', parent='SOURCEWEB_SRC_MENU', out='includes/more-from-kits.php', tabs='sourceweb_ui_tabs', shell=True),
    'mailweb': dict(p='mailweb', parent="'mailweb'", out='includes/more-from-kits.php', tabs='mailweb_ui_tabs', shell=False),
    'planweb': dict(p='planweb', parent='PLANWEB_MENU', out='includes/more-from-kits.php', tabs='planweb_ui_tabs', shell=False),
    'kits-core': dict(p='kits', parent='KITS_MENU', out='includes/more-products.php', tabs='kits_frame_tabs', shell=False),
}

# The admin screen of each product (its menu slug), for the link when it is installed and active. Kits Core is never listed.
ADMIN = {'directoryweb': 'directoryweb', 'rankweb': 'rankweb', 'insightweb': 'insightweb',
         'sourceweb': 'sourceweb', 'mailweb': 'mailweb', 'planweb': 'planweb'}

TEMPLATE = r'''<?php
/**
 * More from Kits: the last tab of this plugin's tab bar. It lists the other Kits plugins, one neutral line each, with one
 * link: to the plugin's own screen when it is installed and active here, otherwise to its public product page.
 * It is not a menu item and nothing else promotes the plugins: no banner, no notice, no link on any other screen. It makes
 * no request, installs nothing and tracks nothing. Generated from tools/build/gen-more-page.py; change the template, not this copy.
 *
 * @package @SLUG@
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The other plugins (the six products, never Kits Core): folder => name, one line, public address, admin screen (menu slug).
 *
 * @return array<string, array{0:string,1:string,2:string,3:string}>
 */
function @P@_more_products(): array {
	$all = array(
@PRODUCTS@
	);
	unset( $all['@SLUG@'] ); // Not this one.
	return $all;
}

/**
 * Installed (with its plugin file), active or none, for one folder.
 *
 * @param string $folder Plugin folder.
 * @return array{0:string,1:string} State (active, installed, none) and the plugin file ('' when none).
 */
function @P@_more_state( string $folder ): array {
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	foreach ( array_keys( get_plugins() ) as $file ) {
		if ( dirname( (string) $file ) === $folder ) {
			return array( is_plugin_active( $file ) ? 'active' : 'installed', (string) $file );
		}
	}
	return array( 'none', '' );
}

/** Who sees the tab and the screen: the same capability the page has always had. */
function @P@_more_allowed(): bool {
	return current_user_can( 'install_plugins' );
}

/** The tab's address relative to wp-admin. */
function @P@_more_rel(): string {
	return '@REL@';
}

/**
 * Add the tab to a tab list, always last. Any earlier copy is removed first, so calling it twice leaves one tab.
 *
 * @param array $tabs    Tabs: list of { slug, label, url, current }.
 * @param bool  $current Whether this is the open tab (the others are then not).
 * @return array The tabs; unchanged (without the tab) when the user may not open it.
 */
function @P@_more_tab( array $tabs, bool $current = false ): array {
	$tabs = array_values( array_filter( $tabs, fn( $t ) => ! is_array( $t ) || 'more' !== ( $t['slug'] ?? '' ) ) );
	if ( ! @P@_more_allowed() ) {
		return $tabs;
	}
	if ( $current ) {
		foreach ( $tabs as $i => $t ) {
			$tabs[ $i ]['current'] = false;
		}
	}
	$tabs[] = array(
		'slug'    => 'more',
		'label'   => __( 'More from Kits', '@TD@' ),
		'url'     => admin_url( @P@_more_rel() ),
		'current' => $current,
	);
	return $tabs;
}

// The rows of tabs Kits Core prints above this plugin's plain screens: the tab goes last in those too.
add_filter(
	'kits_fold_row_tabs',
	function ( $tabs, $menu ) {
		if ( '@SLUG@' !== $menu || ! @P@_more_allowed() ) {
			return $tabs;
		}
		$tabs   = array_values( array_filter( (array) $tabs, fn( $t ) => ! is_array( $t ) || @P@_more_rel() !== ( $t[1] ?? '' ) ) );
		$tabs[] = array( __( 'More from Kits', '@TD@' ), @P@_more_rel(), false );
		return $tabs;
	},
	10,
	2
);

/** The cards: one for each of the other plugins. */
function @P@_more_body(): void {
	$words = array(
		'active'    => __( 'Active on this site', '@TD@' ),
		'installed' => __( 'Installed, not active', '@TD@' ),
		'none'      => __( 'Not installed', '@TD@' ),
	);
	wp_register_style( '@P@-more', false, array(), '1' );
	wp_enqueue_style( '@P@-more' );
	wp_add_inline_style( '@P@-more', '.@P@-more__grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:16px;margin-top:16px;max-width:1000px}.@P@-more__card{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:16px 20px}.@P@-more__card h2{margin:0 0 8px;font-size:18px}.@P@-more__state{font-weight:600}' );
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a result word only; nothing is changed by reading it.
	$done = isset( $_GET['@P@_more'] ) ? sanitize_key( wp_unslash( $_GET['@P@_more'] ) ) : '';
	if ( 'activated' === $done || 'failed' === $done ) {
		wp_admin_notice(
			esc_html( 'activated' === $done ? __( 'Activated.', '@TD@' ) : __( 'That did not work. Nothing was changed.', '@TD@' ) ),
			array(
				'type'        => 'activated' === $done ? 'success' : 'error',
				'dismissible' => true,
			)
		);
	}
	echo '<div class="@P@-more"><p class="description">' . esc_html__( 'The other Kits plugins. Each works on its own, and they work better together.', '@TD@' ) . '</p>';
	echo '<div class="@P@-more__grid">';
	foreach ( @P@_more_products() as $folder => $p ) {
		list( $state ) = @P@_more_state( $folder );
		echo '<div class="@P@-more__card"><h2>' . esc_html( $p[0] ) . '</h2><p>' . esc_html( $p[1] ) . '</p>';
		echo '<p class="@P@-more__state">' . esc_html( $words[ $state ] ) . '</p>';
		if ( 'active' === $state ) {
			/* translators: %s: plugin name. */
			echo '<a class="button" href="' . esc_url( admin_url( 'admin.php?page=' . $p[3] ) ) . '" aria-label="' . esc_attr( sprintf( __( 'Open %s', '@TD@' ), $p[0] ) ) . '">' . esc_html__( 'Open', '@TD@' ) . '</a>';
		} elseif ( 'installed' === $state ) {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="@P@_more_activate"><input type="hidden" name="folder" value="' . esc_attr( $folder ) . '">';
				wp_nonce_field( '@P@_more_activate_' . $folder );
				/* translators: %s: plugin name. */
				echo '<button type="submit" class="button button-primary" aria-label="' . esc_attr( sprintf( __( 'Activate %s', '@TD@' ), $p[0] ) ) . '">' . esc_html__( 'Activate', '@TD@' ) . '</button></form>';
			}
		} else {
			/* translators: %s: plugin name. */
			echo '<a class="button" href="' . esc_url( $p[2] ) . '" target="_blank" rel="noopener noreferrer" aria-label="' . esc_attr( sprintf( __( 'Get %s', '@TD@' ), $p[0] ) ) . '">' . esc_html__( 'Get it', '@TD@' ) . '</a>';
		}
		echo '</div>';
	}
	echo '</div></div>';
}

/** Activate a plugin that is installed: a form post with a nonce, for an administrator who may activate plugins; back to the tab. No request is made. */
function @P@_more_activate(): void {
	if ( 'POST' !== strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) ) {
		wp_die( esc_html__( 'This action needs a form post.', '@TD@' ), 405 );
	}
	if ( ! current_user_can( 'activate_plugins' ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', '@TD@' ), 403 );
	}
	$folder = isset( $_POST['folder'] ) ? sanitize_key( wp_unslash( $_POST['folder'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked on the next line.
	check_admin_referer( '@P@_more_activate_' . $folder );
	$result = 'failed';
	if ( isset( @P@_more_products()[ $folder ] ) ) {
		list( $state, $file ) = @P@_more_state( $folder );
		if ( 'installed' === $state && ! is_wp_error( activate_plugin( $file ) ) ) {
			$result = 'activated';
		}
	}
	wp_safe_redirect( add_query_arg( '@P@_more', $result, admin_url( @P@_more_rel() ) ) );
	exit;
}
add_action( 'admin_post_@P@_more_activate', '@P@_more_activate' );
/*PAGE*/
/*STRIP*/

/**
 * This plugin's own tab strip for a site without the Kits shell (no Kits Core): one tab for each screen in the plugin's
 * menu, in menu order and with the menu's capabilities, then More from Kits last. Printed above the screen; not printed when
 * the shell or Kits Core's own row of tabs already provides them.
 */
add_action(
	'in_admin_header',
	function () {
		global $submenu, $parent_file, $submenu_file, $plugin_page;
		if ( function_exists( 'kits_shell_app' ) || function_exists( 'kits_admin_fold_tabs' ) ) {
			return;
		}
		$is_more = '@SLUG@-more' === $plugin_page;
		if ( ! $is_more && @PARENT@ !== $parent_file ) {
			return; // Not one of this plugin's screens.
		}
		$cur  = (string) ( $submenu_file ? $submenu_file : $plugin_page );
		$tabs = array();
		foreach ( (array) ( $submenu[ @PARENT@ ] ?? array() ) as $item ) {
			if ( ! is_array( $item ) || ! isset( $item[0], $item[1], $item[2] ) || ! current_user_can( (string) $item[1] ) ) {
				continue;
			}
			$slug     = (string) $item[2];
			$label    = trim( html_entity_decode( explode( '<', (string) $item[0], 2 )[0], ENT_QUOTES, 'UTF-8' ) );
			$tabs[] = array(
				'slug'    => $slug,
				'label'   => '' !== $label ? $label : $slug,
				'url'     => admin_url( false !== strpos( $slug, '.php' ) ? $slug : 'admin.php?page=' . $slug ),
				'current' => ! $is_more && $cur === $slug,
			);
		}
		if ( ! $tabs ) {
			return;
		}
		$tabs = @P@_more_tab( $tabs, $is_more );
		echo '<style>.@P@-tabs .nav-tab-wrapper{display:flex;flex-wrap:nowrap;gap:24px;max-width:100%;overflow-x:auto;padding:12px 0 0;border-bottom:1px solid #dfdfdf}.@P@-tabs .nav-tab{flex:none;float:none;margin:0;padding:8px 0 12px;border:0;border-bottom:3px solid transparent;background:none;color:#4a4a4a;font-size:14px;font-weight:500;line-height:1.5;white-space:nowrap}.@P@-tabs .nav-tab:hover,.@P@-tabs .nav-tab:focus{background:none;color:#141414}.@P@-tabs .nav-tab-active,.@P@-tabs .nav-tab-active:hover,.@P@-tabs .nav-tab-active:focus{border-bottom-color:#ffc300;background:none;color:#141414;font-weight:600}</style>';
		echo '<div class="wrap @P@-tabs"><nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Screens', '@TD@' ) . '">';
		foreach ( $tabs as $t ) {
			echo '<a class="nav-tab' . ( ! empty( $t['current'] ) ? ' nav-tab-active' : '' ) . '" href="' . esc_url( (string) $t['url'] ) . '"' . ( ! empty( $t['current'] ) ? ' aria-current="page"' : '' ) . '>' . esc_html( (string) $t['label'] ) . '</a>';
		}
		echo '</nav></div>';
	}
);
/*END STRIP*/

/** The plugin's tab bar on this screen, with More from Kits open. Only where the plugin has a tab bar. */
function @P@_more_bar(): void {
	if ( ! ( @BAR@ ) || ! function_exists( '@TABS@' ) ) {
		return;
	}
	$tabs = @P@_more_tab( (array) @TABS@( 'more' ), true );
	if ( count( $tabs ) < 2 ) {
		return;
	}
	wp_add_inline_style( '@P@-more', '.@P@-more .nav-tab-wrapper{display:flex;flex-wrap:nowrap;gap:24px;max-width:100%;overflow-x:auto;padding:12px 0 0;border-bottom:1px solid #dfdfdf;margin-bottom:16px}.@P@-more .nav-tab{flex:none;float:none;margin:0;padding:8px 0 12px;border:0;border-bottom:3px solid transparent;background:none;color:#4a4a4a;font-size:14px;font-weight:500;line-height:1.5;white-space:nowrap}.@P@-more .nav-tab:hover,.@P@-more .nav-tab:focus{background:none;color:#141414}.@P@-more .nav-tab-active,.@P@-more .nav-tab-active:hover,.@P@-more .nav-tab-active:focus{border-bottom-color:#ffc300;background:none;color:#141414;font-weight:600}' );
	echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Screens', '@TD@' ) . '">';
	foreach ( $tabs as $t ) {
		echo '<a class="nav-tab' . ( ! empty( $t['current'] ) ? ' nav-tab-active' : '' ) . '" href="' . esc_url( (string) $t['url'] ) . '"' . ( ! empty( $t['current'] ) ? ' aria-current="page"' : '' ) . '>' . esc_html( (string) $t['label'] ) . '</a>';
	}
	echo '</nav>';
}

/** The screen at admin.php?page=@SLUG@-more. */
function @P@_more_page(): void {
	if ( ! @P@_more_allowed() ) {
		wp_die( esc_html__( 'You are not allowed to access this page.', '@TD@' ), 403 );
	}
	wp_register_style( '@P@-more', false, array(), '1' );
	wp_enqueue_style( '@P@-more' );
	echo '<div class="wrap @P@-more"><h1>' . esc_html__( 'More from Kits', '@TD@' ) . '</h1>';
	@P@_more_bar();
	@P@_more_body();
	echo '</div>';
}

// Registered with no parent: the screen opens at its address and has no entry in the sidebar or in any submenu.
add_action(
	'admin_menu',
	function () {
		if ( @P@_more_allowed() ) {
			add_submenu_page( '', __( 'More from Kits', '@TD@' ), '', 'install_plugins', '@SLUG@-more', '@P@_more_page' );
		}
	},
	101
);

// The screen has no menu entry, so WordPress has no title for it (it would pass null to strip_tags()): give it one.
add_action(
	'admin_init',
	function () {
		global $title;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen is open; nothing is saved here.
		if ( isset( $_GET['page'] ) && '@SLUG@-more' === sanitize_key( wp_unslash( $_GET['page'] ) ) && '' === trim( (string) $title ) ) {
			$title = __( 'More from Kits', '@TD@' );
		}
	}
);

// The sidebar keeps this plugin's item lit on the screen: Kits Core's one item under Plugins or Appearance when it folds the menu, otherwise the plugin's own menu.
add_filter(
	'parent_file',
	function ( $file ) {
		global $plugin_page;
		if ( '@SLUG@-more' !== $plugin_page ) {
			return $file;
		}
		$folds = function_exists( 'kits_folded_menus' ) ? kits_folded_menus() : array();
		return $folds['@SLUG@'] ?? @PARENT@;
	},
	100
);
add_filter(
	'submenu_file',
	function ( $file ) {
		global $plugin_page;
		if ( '@SLUG@-more' !== $plugin_page ) {
			return $file;
		}
		return function_exists( 'kits_folded_menus' ) && isset( kits_folded_menus()['@SLUG@'] ) ? 'admin.php?page=@SLUG@' : @PARENT@;
	},
	100
);
/*END PAGE*/
/*TABONLY*/

// The tab is part of Search Insights' own tab list, added through its filter after every other tab (a later priority keeps it last
// among the tabs the filter adds); an old link to a page of its own comes here.
add_filter(
	'@P@_si_tabs',
	function ( $tabs ) {
		$tabs = (array) $tabs;
		unset( $tabs['more'] );
		if ( @P@_more_allowed() ) {
			$tabs['more'] = __( 'More from Kits', '@TD@' );
		}
		return $tabs;
	},
	9999
);
/**
 * Move the tab to the end of a tab list, after Settings: a list of { slug, … } (the shell) or a key => label map (the plain screen).
 *
 * @param array $tabs The tabs.
 * @return array The same tabs with More from Kits last.
 */
function @P@_more_last( array $tabs ): array {
	if ( isset( $tabs['more'] ) ) {
		$one = array( 'more' => $tabs['more'] );
		unset( $tabs['more'] );
		return $tabs + $one;
	}
	foreach ( $tabs as $i => $t ) {
		if ( is_array( $t ) && 'more' === ( $t['slug'] ?? '' ) ) {
			unset( $tabs[ $i ] );
			$tabs   = array_values( $tabs );
			$tabs[] = $t;
			break;
		}
	}
	return $tabs;
}
add_action(
	'@P@_si_tab_more',
	function () {
		if ( @P@_more_allowed() ) {
			@P@_more_body();
		}
	}
);
add_action(
	'admin_menu',
	function () {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only page name.
		if ( isset( $_GET['page'] ) && '@SLUG@-more' === sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
			wp_safe_redirect( admin_url( @P@_more_rel() ) );
			exit;
		}
	},
	10000
);
/*END TABONLY*/
'''

def products() -> str:
    names = {
        'directoryweb': ('DirectoryWeb', 'A searchable directory of places and listings, with claims and review.'),
        'rankweb': ('RankWeb', 'SEO on top of Rank Math: sitemaps, redirects, FAQ, internal links and checks.'),
        'insightweb': ('InsightWeb', 'Search and visitor insights from Google, in one place.'),
        'sourceweb': ('SourceWeb', 'Finds, checks and queues news and sources for review before anything is published.'),
        'mailweb': ('MailWeb', 'Mailboxes, sending and a team inbox inside WordPress.'),
        'planweb': ('PlanWeb', 'A content and team calendar with reminders and a weekly digest.'),
    }
    rows = []
    for k, (n, line) in names.items():
        rows.append("\t\t'%s' => array( '%s', __( '%s', '@TD@' ), 'https://wugweb.com/plugins/%s/', '%s' )," % (k, n, line, k, ADMIN[k]))
    return '\n'.join(rows)

def render(slug: str) -> str:
    c = TARGETS[slug]
    t = TEMPLATE.replace('@PRODUCTS@', products())
    if c.get('tab_only'):
        t = re.sub(r'/\*PAGE\*/.*?/\*END PAGE\*/\n', '', t, flags=re.S)
        t = t.replace('/*TABONLY*/', '').replace('/*END TABONLY*/\n', '')
    else:
        t = re.sub(r'/\*TABONLY\*/.*?/\*END TABONLY\*/\n', '', t, flags=re.S)
        t = t.replace('/*PAGE*/\n', '').replace('/*END PAGE*/\n', '')
    if not c.get('strip'):
        t = re.sub(r'/\*STRIP\*/.*?/\*END STRIP\*/\n', '', t, flags=re.S)
    else:
        t = t.replace('/*STRIP*/\n', '').replace('/*END STRIP*/\n', '')
    rel = c.get('rel', 'admin.php?page=%s-more' % slug)
    bar = "function_exists( 'kits_shell_app' )" if c['shell'] else 'true'
    return (t.replace('@REL@', rel).replace('@BAR@', bar).replace('@TABS@', c['tabs'] or 'none').replace('@PARENT@', c['parent'])
             .replace('@SLUG@', slug).replace('@TD@', slug).replace('@P@', c['p']))

def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument('--check', action='store_true')
    a = ap.parse_args()
    bad = 0
    for slug, c in TARGETS.items():
        f = ROOT / 'plugins' / slug / c['out']
        want = render(slug)
        if a.check:
            if not f.exists() or f.read_text() != want:
                print(f'out of date: {f.relative_to(ROOT)} (run tools/build/gen-more-page.py)')
                bad += 1
        else:
            f.write_text(want)
            print('wrote', f.relative_to(ROOT))
    return 1 if bad else 0

if __name__ == '__main__':
    sys.exit(main())
