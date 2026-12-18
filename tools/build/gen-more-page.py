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
    'directoryweb': dict(p='directoryweb', parent='DIRECTORYWEB_PAGE', out='includes/more-from-kits.php', tabs='directoryweb_ui_tabs',
                         page="directoryweb_screen_open();\n\t@BODY@\n\tdirectoryweb_screen_close();"),
    'rankweb': dict(p='rankweb', parent='RANKWEB_SEO_MENU', out='includes/more-from-kits.php', tabs='rankweb_ui_tabs',
                    page="rankweb_screen( 'more', __( 'More from Kits', 'rankweb' ), '@P@_more_body' );"),
    'insightweb': dict(p='insightweb', parent='INSIGHTWEB_SI_SLUG', out='includes/more-from-kits.php', tabs='',
                       rel="admin.php?page=insightweb&tab=more", tab_only=True),
    'sourceweb': dict(p='sourceweb', parent='SOURCEWEB_SRC_MENU', out='includes/more-from-kits.php', tabs='sourceweb_ui_tabs',
                      page="sourceweb_ui_page( 'more' ); // draws the header and tabs, then @P@_more_body()"),
    'mailweb': dict(p='mailweb', parent="'mailweb'", out='includes/more-from-kits.php', tabs='mailweb_ui_tabs',
                    page="mailweb_screen_open( 'more' );\n\t@BODY@\n\tmailweb_screen_close();"),
    'planweb': dict(p='planweb', parent='PLANWEB_MENU', out='includes/more-from-kits.php', tabs='planweb_ui_tabs',
                    page="planweb_page_open( 'more', __( 'More from Kits', 'planweb' ) );\n\t@BODY@\n\tplanweb_page_close();"),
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
 * The other plugins (the six products): folder => name, one line, public address, admin screen (menu slug).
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

/**
 * The list: one row for each of the other plugins, built from the plugin's own shared components (chip, pill, button), so it looks
 * like every other screen. The page header (name, meta line, one row of tabs) is drawn by the caller.
 */
function @P@_more_body(): void {
	$words = array(
		'active'    => array( 'success', __( 'Active on this site', '@TD@' ), '' ),
		'installed' => array( 'warning', __( 'Installed, not active', '@TD@' ), 'pause' ),
		'none'      => array( 'neutral', __( 'Not installed', '@TD@' ), '' ),
	);
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a result word only; nothing is changed by reading it.
	$done = isset( $_GET['@P@_more'] ) ? sanitize_key( wp_unslash( $_GET['@P@_more'] ) ) : '';
	if ( 'activated' === $done || 'failed' === $done ) {
		wp_admin_notice(
			esc_html( 'activated' === $done ? __( 'Activated.', '@TD@' ) : __( 'That did not work. Nothing was changed.', '@TD@' ) ),
			array( 'type' => 'activated' === $done ? 'success' : 'error' )
		);
	}
	echo @P@_h( 2, __( 'Other Kits plugins', '@TD@' ), 'sparkles' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<p class="@P@-help">' . esc_html__( 'Each works on its own, and they work better together.', '@TD@' ) . '</p>';
	echo '<ul class="@P@-rows">';
	foreach ( @P@_more_products() as $folder => $p ) {
		list( $state ) = @P@_more_state( (string) $folder );
		$w             = $words[ $state ];
		echo '<li class="@P@-row"><span class="@P@-row__mark">' . @P@_brand_chip( (string) $folder, $p[0] ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo '<div class="@P@-row__main"><h3 class="@P@-row__name">' . esc_html( $p[0] ) . '</h3><p class="@P@-row__desc">' . esc_html( $p[1] ) . '</p></div>';
		echo '<div class="@P@-row__status">' . @P@_pill( $w[0], $w[1], $w[2] ) . '</div><div class="@P@-row__actions">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		if ( 'active' === $state ) {
			/* translators: %s: plugin name. */
			echo @P@_btn( __( 'Open', '@TD@' ), 'arrow-right', array( 'href' => admin_url( 'admin.php?page=' . $p[3] ), 'size' => 'sm', 'aria_label' => sprintf( __( 'Open %s', '@TD@' ), $p[0] ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		} elseif ( 'installed' === $state ) {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="@P@_more_activate"><input type="hidden" name="folder" value="' . esc_attr( (string) $folder ) . '">';
				wp_nonce_field( '@P@_more_activate_' . $folder );
				/* translators: %s: plugin name. */
				echo @P@_btn( __( 'Activate', '@TD@' ), 'power', array( 'type' => 'submit', 'variant' => 'primary', 'size' => 'sm', 'aria_label' => sprintf( __( 'Activate %s', '@TD@' ), $p[0] ) ) ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
			}
		} else {
			/* translators: %s: plugin name. */
			echo @P@_btn( __( 'Get it', '@TD@' ), 'external-link', array( 'href' => $p[2], 'size' => 'sm', 'attrs' => ' target="_blank" rel="noopener noreferrer"', 'aria_label' => sprintf( __( 'Get %s', '@TD@' ), $p[0] ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		echo '</div></li>';
	}
	echo '</ul>';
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

/** The screen at admin.php?page=@SLUG@-more: the plugin's own page frame (shared header, tabs), then the list. */
function @P@_more_page(): void {
	if ( ! @P@_more_allowed() ) {
		wp_die( esc_html__( 'You are not allowed to access this page.', '@TD@' ), 403 );
	}
	@PAGE@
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

// The sidebar keeps this plugin's item lit on the More from Kits screen.
add_filter(
	'parent_file',
	function ( $file ) {
		global $plugin_page;
		if ( '@SLUG@-more' !== $plugin_page ) {
			return $file;
		}
		return @PARENT@;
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
		return @PARENT@;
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
    rel = c.get('rel', 'admin.php?page=%s-more' % slug)
    page = c.get('page', '').replace('@BODY@', c['p'] + '_more_body();')
    return (t.replace('@REL@', rel).replace('@PAGE@', page).replace('@PARENT@', c['parent'])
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
