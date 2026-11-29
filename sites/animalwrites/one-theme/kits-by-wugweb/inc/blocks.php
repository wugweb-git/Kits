<?php
/**
 * Kits by Wugweb: pattern categories, block styles and the theme's block filters (menu badge, buttons, banner, pattern cache).
 *
 * @package kits-by-wugweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pattern categories (Editor → Patterns): Kits: Components and Kits: Lists.
 */
function kits_pattern_categories() {
	register_block_pattern_category( 'kits-components', array( 'label' => __( 'Kits: Components', 'kits-by-wugweb' ) ) );
	register_block_pattern_category( 'kits-lists', array( 'label' => __( 'Kits: Lists', 'kits-by-wugweb' ) ) );
	register_block_pattern_category( 'kits-pages', array( 'label' => __( 'Kits: Pages', 'kits-by-wugweb' ) ) );
}
add_action( 'init', 'kits_pattern_categories' );

/**
 * The "Sidebar" template-part area that theme.json's templateParts names (parts/sidebar.html). WordPress knows only
 * header, footer, uncategorized and navigation-overlay, so without this the part is filed as "uncategorized" and, with
 * WP_DEBUG, PHP logs a Notice. Kits Core registers the same area (plugins/kits-core/includes/landmarks.php, priority 10,
 * unconditionally); this runs after it (priority 20) and adds the area only when nobody has, so there is exactly one
 * Sidebar area with or without Kits Core and the theme needs no plugin.
 *
 * @param array $areas Template-part areas.
 * @return array
 */
function kits_sidebar_template_part_area( $areas ) {
	foreach ( (array) $areas as $area ) {
		if ( 'sidebar' === ( $area['area'] ?? '' ) ) {
			return $areas;
		}
	}
	$areas[] = array(
		'area'        => 'sidebar',
		'label'       => __( 'Sidebar', 'kits-by-wugweb' ),
		'description' => __( 'The column beside a page\'s text (below it on phones and tablets).', 'kits-by-wugweb' ),
		'icon'        => 'sidebar',
		'area_tag'    => 'aside',
	);
	return $areas;
}
add_filter( 'default_wp_template_part_areas', 'kits_sidebar_template_part_area', 20 );

/**
 * Register the theme's blocks: every folder in blocks/ with a block.json (hero, the cards, banner, newsletter, help,
 * meta row, breadcrumbs). They are server-rendered, so each shows in the inserter, under Styles > Blocks and in the
 * editor without a build step (supports.autoRegister), in the "Kits: Blocks" group.
 */
function kits_theme_blocks() {
	if ( ! function_exists( 'register_block_type_from_metadata' ) ) {
		return;
	}
	foreach ( (array) glob( get_template_directory() . '/blocks/*/block.json' ) as $file ) {
		$dir  = dirname( $file );
		$meta = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( is_array( $meta ) && ! empty( $meta['name'] ) && ! WP_Block_Type_Registry::get_instance()->is_registered( $meta['name'] ) ) {
			register_block_type_from_metadata( $dir );
		}
	}
}
add_action( 'init', 'kits_theme_blocks' );

/**
 * Two block styles that are whole components, edited as ordinary blocks: Data table (core/table: header band, ruled rows,
 * zebra, scrolls on a phone) and Campaign timeline (core/list: a vertical line with a dot per step, dates in bold; write
 * each step as "Date. What happens").
 */
function kits_component_block_styles() {
	register_block_style(
		'core/table',
		array(
			'name'         => 'kits-data',
			'label'        => __( 'Data table', 'kits-by-wugweb' ),
			'inline_style' => '.wp-block-table.is-style-kits-data { overflow-x: auto; } .is-style-kits-data table { width: 100%; border-collapse: collapse; font-size: var(--wp--preset--font-size--small, .9rem); } .is-style-kits-data thead th { background: var(--wp--preset--color--secondary, #141414); color: var(--wp--preset--color--background, #fff); text-align: left; font-weight: 600; } .is-style-kits-data th, .is-style-kits-data td { padding: .6rem .8rem; border: 0; border-bottom: 1px solid var(--wp--preset--color--border, #e4ddd0); } .is-style-kits-data tbody tr:nth-child(even) { background: var(--wp--preset--color--surface, #f6f1e7); } .is-style-kits-data tbody tr:hover { background: var(--wp--preset--color--canvas, #f4f4f4); }',
		)
	);
	register_block_style(
		'core/list',
		array(
			'name'         => 'kits-timeline',
			'label'        => __( 'Campaign timeline', 'kits-by-wugweb' ),
			'inline_style' => 'ul.is-style-kits-timeline, ol.is-style-kits-timeline { list-style: none; margin: 0; padding: 0 0 0 1.5rem; border-left: 2px solid var(--wp--preset--color--border, #e4ddd0); } .is-style-kits-timeline > li { position: relative; padding: 0 0 1.25rem 1rem; margin: 0; } .is-style-kits-timeline > li::before { content: ""; position: absolute; left: calc(-1.5rem - 7px); top: .35em; width: 12px; height: 12px; border-radius: 50%; background: var(--wp--preset--color--primary, #ffbe1a); border: 2px solid var(--wp--preset--color--background, #fff); box-shadow: 0 0 0 2px var(--wp--preset--color--border, #e4ddd0); } .is-style-kits-timeline > li:last-child { padding-bottom: 0; } .is-style-kits-timeline > li strong { display: block; }',
		)
	);
}
add_action( 'init', 'kits_component_block_styles' );

/** The inserter group the theme's blocks are filed in. */
function kits_block_category( $categories ) {
	$categories[] = array( 'slug' => 'kits-cards', 'title' => __( 'Kits: Blocks', 'kits-by-wugweb' ) );
	return $categories;
}
add_filter( 'block_categories_all', 'kits_block_category' );

/**
 * Block styles (Appearance > Editor > Styles > Blocks lists them under each block). Their colours, borders, padding and
 * sizes are in theme.json (styles.blocks.*.variations), so they are edited there; kit.css adds height and hover.
 */
function kits_block_styles() {
	$styles = array(
		// Default (core "fill", shown as Primary) + these three. Size and content are extra CSS classes (docs/design-system/buttons.md).
		// Retired names still render: kits-primary (= Brand), kits-small (= small Primary), core outline (= Secondary).
		'core/button'          => array(
			'kits-secondary' => __( 'Secondary', 'kits-by-wugweb' ),
			'kits-ghost'     => __( 'Ghost', 'kits-by-wugweb' ),
			'kits-brand'     => __( 'Brand', 'kits-by-wugweb' ),
		),
		// Section and Head band: their padding, background and gap are settings (theme.json styles.blocks.core/group.variations;
		// Appearance > Editor > Styles > Blocks > Group), not CSS. docs/plugins/kits-control-map.md.
		'core/group'           => array(
			'kits-card'      => __( 'Card', 'kits-by-wugweb' ),
			'kits-surface'   => __( 'Surface', 'kits-by-wugweb' ),
			'kits-section'   => __( 'Section', 'kits-by-wugweb' ),
			'kits-head-band' => __( 'Head band', 'kits-by-wugweb' ),
		),
		// Columns that stack in reverse order on small screens (image after text on a phone, before it on a desktop); kits.css.
		'core/columns'         => array(
			'kits-reverse' => __( 'Reverse on mobile', 'kits-by-wugweb' ),
		),
		'core/separator'       => array(
			'kits-hairline' => __( 'Hairline', 'kits-by-wugweb' ),
		),
		'core/paragraph'       => array(
			'kits-label' => __( 'Label', 'kits-by-wugweb' ),
			'kits-note'  => __( 'Note', 'kits-by-wugweb' ),
		),
		'core/list'            => array(
			'kits-sources' => __( 'Sources', 'kits-by-wugweb' ),
			'kits-plain'   => __( 'Plain (no bullets)', 'kits-by-wugweb' ), // link lists and menus; kits.css.
		),
		// Social icons with a transparent fill and a line in the text colour; kits.css.
		'core/social-links'    => array(
			'kits-outline' => __( 'Outline', 'kits-by-wugweb' ),
		),
		// A menu link with a "Beta" badge after its label (kits_nav_badge below; kit-primitives.css section 6).
		'core/navigation-link' => array(
			'kits-beta' => __( 'Beta', 'kits-by-wugweb' ),
		),
	);
	foreach ( $styles as $block => $list ) {
		foreach ( $list as $name => $label ) {
			register_block_style(
				$block,
				array(
					'name'  => $name,
					'label' => $label,
				)
			);
		}
	}
}
add_action( 'init', 'kits_block_styles' );

/**
 * Groups saved before the Section and Head band styles existed carry the old classes (kit-section, kit-section-band).
 * They get the matching style before they render (WordPress prints a style's CSS for the blocks that have it), so they
 * follow the Styles settings without a content change. Re-saving such a block with the style picked makes this a no-op.
 */
add_filter(
	'render_block_data',
	function ( $block ) {
		if ( 'core/group' !== ( $block['blockName'] ?? '' ) ) {
			return $block;
		}
		static $on = null;
		if ( null === $on ) {
			$on = 'off' !== ( function_exists( 'kits_option' ) ? kits_option( 'legacy_group_styles' ) : 'on' ); // Theme Options: Old section classes.
		}
		$class   = (string) ( $block['attrs']['className'] ?? '' );
		$classes = preg_split( '/\s+/', $class );
		if ( ! $on || false !== strpos( $class, 'is-style-' ) ) {
			return $block;
		}
		$style = in_array( 'kit-section-band', $classes, true ) ? 'is-style-kits-head-band' : ( in_array( 'kit-section', $classes, true ) ? 'is-style-kits-section' : '' );
		if ( '' !== $style ) {
			$block['attrs']['className'] = trim( $style . ' ' . $class );
		}
		return $block;
	},
	5 // before core's block style variation support (10), which prints the style's CSS.
);

/**
 * The same in the editor (assets/js/legacy-styles.js): older groups get the style when they open, so the editor
 * shows the Styles values on them and the next save keeps the style in the content.
 */
function kits_legacy_styles_editor() {
	if ( 'off' === ( function_exists( 'kits_option' ) ? kits_option( 'legacy_group_styles' ) : 'on' ) ) {
		return;
	}
	$f = get_template_directory() . '/assets/js/legacy-styles.js';
	wp_enqueue_script( 'kits-legacy-styles', get_template_directory_uri() . '/assets/js/legacy-styles.js', array( 'wp-hooks', 'wp-compose', 'wp-element', 'wp-data', 'wp-block-editor' ), (string) filemtime( $f ), true );
}
add_action( 'enqueue_block_editor_assets', 'kits_legacy_styles_editor' );

/**
 * Badge after a menu label: "Beta" (block style kits-beta). The badge sits inside the link, so the link's name reads
 * "{label}, Beta" (the comma is for screen readers only) and its target size is unchanged.
 *
 * @param string $text Badge text.
 * @return string
 */
function kits_nav_badge( $text ) {
	return '<span class="kit-badge kit-badge--beta"><span class="screen-reader-text">, </span>' . esc_html( $text ) . '</span>';
}

add_filter(
	'render_block_core/navigation-link',
	function ( $html, $block ) {
		if ( false === strpos( (string) ( $block['attrs']['className'] ?? '' ), 'is-style-kits-beta' ) ) {
			return $html;
		}
		return preg_replace( '#(<span class="wp-block-navigation-item__label">.*?</span>)#s', '$1' . kits_nav_badge( __( 'Beta', 'kits-by-wugweb' ) ), $html, 1 );
	},
	10,
	2
);

/**
 * Core Button keeps one built-in style, its default, named Primary; core Outline is replaced by Kits Secondary.
 */
add_filter(
	'block_type_metadata',
	function ( $meta ) {
		if ( 'core/button' === ( $meta['name'] ?? '' ) ) {
			$meta['styles'] = array(
				array(
					'name'      => 'fill',
					'label'     => __( 'Primary', 'kits-by-wugweb' ),
					'isDefault' => true,
				),
			);
		}
		return $meta;
	}
);

/**
 * Link buttons: an absolute link shows the "leaves the site" arrow (kit-primitives.css section 10) unless it points at
 * this site's own host, which is only known here.
 */
function kits_button_own_host_css() {
	$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	if ( '' === $host ) {
		return;
	}
	$host = preg_replace( '/^www\./', '', $host );
	$sel  = array();
	foreach ( array( $host, 'www.' . $host ) as $h ) {
		$sel[] = ':is(a.kit-btn, a.wp-block-button__link, a.wp-element-button)[href^="http"][href*="//' . esc_attr( $h ) . '/"]';
		$sel[] = ':is(a.kit-btn, a.wp-block-button__link, a.wp-element-button)[href^="http"][href$="//' . esc_attr( $h ) . '"]';
	}
	wp_register_style( 'kits-button-host', false, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
	wp_enqueue_style( 'kits-button-host' );
	wp_add_inline_style( 'kits-button-host', implode( ',', $sel ) . '{--kit-cta-arrow:var(--kit-ico-arrow-right);--_nudge:translateX(var(--kit-btn-nudge))}' );
}
add_action( 'enqueue_block_assets', 'kits_button_own_host_css' );

/**
 * Button block sidebar: Size, Content and Icon (assets/js/button-options.js), so size and content combine with any style.
 */
function kits_button_editor_options() {
	$f = get_template_directory() . '/assets/js/button-options.js';
	wp_enqueue_script( 'kits-button-options', get_template_directory_uri() . '/assets/js/button-options.js', array( 'wp-hooks', 'wp-compose', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ), (string) filemtime( $f ), true );
	wp_set_script_translations( 'kits-button-options', 'kits-by-wugweb', get_template_directory() . '/languages' ); // so the editor control's strings load from a locale's JSON.
}
add_action( 'enqueue_block_editor_assets', 'kits_button_editor_options' );

/**
 * Theme pattern files are cached by WordPress; refresh the cache when the pattern files of the active theme
 * (and its parent) change.
 */
add_action(
	'init',
	function () {
		$files = array_merge( (array) glob( get_template_directory() . '/patterns/*.php' ), (array) glob( get_stylesheet_directory() . '/patterns/*.php' ) );
		$sig   = md5( implode( ',', array_map( fn( $f ) => $f . ':' . filemtime( $f ), array_unique( $files ) ) ) );
		if ( kits_theme_store( 'kits_pattern_sig' ) !== $sig ) {
			wp_get_theme()->delete_pattern_cache();
			kits_theme_store_set( 'kits_pattern_sig', $sig );
		}
	},
	1
);

/**
 * Banner pattern (kit-banner): shows nothing until it has an image; the first banner on a page loads first.
 */
add_filter(
	'render_block_core/cover',
	function ( $html, $block ) {
		if ( false === strpos( (string) ( $block['attrs']['className'] ?? '' ), 'kit-banner' ) ) {
			return $html;
		}
		if ( empty( $block['attrs']['url'] ) || false === stripos( $html, '<img' ) ) {
			return '';
		}
		static $first = true;
		if ( $first ) {
			$first = false;
			$html  = preg_replace( '/<img(?![^>]*fetchpriority)/', '<img fetchpriority="high"', $html, 1 );
			$html  = str_replace( 'loading="lazy"', 'loading="eager"', $html );
		}
		return $html;
	},
	10,
	2
);

/**
 * Injects the accessible theme toggle into the primary header navigation container dynamically.
 * Survives Site Editor customization without requiring a raw HTML block in template parts.
 */
add_filter(
	'render_block_core/navigation',
	function ( $html, $block ) {
		// Only attach to main header navigation
		if ( 'Main' !== ( $block['attrs']['ariaLabel'] ?? '' ) ) {
			return $html;
		}
		// If already present or disabled via filter, do not inject
		if ( false !== strpos( $html, 'data-kit-theme-toggle' ) || ! apply_filters( 'kits_header_theme_toggle_enabled', false ) ) {
			return $html;
		}
		$toggle = sprintf(
			'<button type="button" class="kit-theme-toggle" data-kit-theme-toggle aria-label="%s" aria-pressed="false"><span class="kit-ico kit-ico--theme" aria-hidden="true">◐</span></button>',
			esc_attr__( 'Toggle dark/light theme', 'kits-by-wugweb' )
		);
		// Append toggle inside the navigation wrapper
		return preg_replace( '#(</nav>|</ul>\s*</div>\s*</nav>)#s', $toggle . '$1', $html, 1 ) ?: $html . $toggle;
	},
	10,
	2
);

// The six card states are pattern files (patterns/card-{state}.php, Kits: Lists), since 18 Nov 2026.

/**
 * Plugin blocks that belong with the theme's own blocks (cards, forms, FAQ, newsletter, breadcrumbs, directory)
 * are listed under the same "Kits: Blocks" group in the inserter.
 *
 * @param array  $args Block type arguments.
 * @param string $name Block name.
 * @return array
 */
function kits_group_plugin_blocks( $args, $name ) {
	$use = array(
		'directoryweb/',
		'mailweb/newsletter',
		'rankweb/breadcrumbs',
		'fluentfom/guten-block',
		'rank-math/faq-block',
		'rank-math/howto-block',
		'rank-math/toc-block',
		'animal-writes/',
	);
	foreach ( $use as $prefix ) {
		if ( 0 === strpos( $name, $prefix ) ) {
			$args['category'] = 'kits-cards';
			break;
		}
	}
	return $args;
}
add_filter( 'register_block_type_args', 'kits_group_plugin_blocks', 10, 2 );

/**
 * Render a plugin's block from a theme block. The theme block owns the editor UI; the plugin supplies the output.
 * Nothing is shown (a note in the editor) when the plugin is not active.
 *
 * @param string $name       Plugin block name, e.g. directoryweb/map.
 * @param array  $attributes Attributes to pass on.
 * @param string $class      Wrapper class.
 * @param array  $context    Block context (postId, postType) to pass on.
 * @return string
 */
function kits_render_plugin_block( $name, $attributes, $class, $context = array() ) {
	if ( ! WP_Block_Type_Registry::get_instance()->is_registered( $name ) ) {
		return ( is_admin() || defined( 'REST_REQUEST' ) ) ? '<p style="opacity:.6">' . esc_html( $name ) . ' (plugin not active)</p>' : '';
	}
	$parsed = array( 'blockName' => $name, 'attrs' => (array) $attributes, 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() );
	$out    = $context ? ( new WP_Block( $parsed, (array) $context ) )->render() : render_block( $parsed );
	return '' === trim( (string) $out ) ? '' : '<div class="' . esc_attr( $class ) . '">' . $out . '</div>';
}

/**
 * The plugin versions of blocks the theme provides itself are kept out of the inserter (existing content still renders),
 * so the theme's own block is the one that is offered.
 *
 * @param array  $args Block type arguments.
 * @param string $name Block name.
 * @return array
 */
function kits_hide_plugin_blocks( $args, $name ) {
	$hide = array( 'directoryweb/map', 'directoryweb/fields', 'directoryweb/status', 'directoryweb/people', 'directoryweb/featured-in', 'directoryweb/listing-finder', 'directoryweb/collection-filter', 'directoryweb/local-card', 'directoryweb/helplines', 'directoryweb/find-help', 'fluentfom/guten-block', 'mailweb/newsletter', 'rankweb/breadcrumbs', 'rank-math/faq-block' );
	// An Animal Writes site block stays out of the inserter only when the theme has its own copy (blocks/site-<name>); the others (page head band, item meta, related, term blocks...) are still the only way to add that part, so they show (owner, 29 Nov 2026).
	$site_dup = 0 === strpos( $name, 'animal-writes/' ) && is_dir( get_template_directory() . '/blocks/site-' . substr( $name, 14 ) );
	if ( in_array( $name, $hide, true ) || $site_dup ) {
		$args['supports']             = isset( $args['supports'] ) && is_array( $args['supports'] ) ? $args['supports'] : array();
		$args['supports']['inserter'] = false;
	}
	return $args;
}
add_filter( 'register_block_type_args', 'kits_hide_plugin_blocks', 20, 2 );

/**
 * FAQ structured data from a core Accordion: an Accordion with the class "kits-faq-schema" gets FAQPage data built from
 * its items (the heading is the question, the panel the answer), so the questions are plain blocks in the editor.
 *
 * @param string $html  Rendered accordion.
 * @param array  $block Parsed block.
 * @return string
 */
function kits_accordion_faq_schema( $html, $block ) {
	if ( false === strpos( (string) ( $block['attrs']['className'] ?? '' ), 'kits-faq-schema' ) ) {
		return $html;
	}
	$q = array();
	foreach ( (array) $block['innerBlocks'] as $item ) {
		$title  = '';
		$answer = '';
		foreach ( (array) $item['innerBlocks'] as $part ) {
			if ( 'core/accordion-heading' === $part['blockName'] ) {
				$title = trim( wp_strip_all_tags( (string) ( $part['attrs']['title'] ?? $part['innerHTML'] ) ) );
			} elseif ( 'core/accordion-panel' === $part['blockName'] ) {
				$answer = trim( wp_strip_all_tags( render_block( $part ) ) );
			}
		}
		if ( $title && $answer ) {
			$q[] = array( '@type' => 'Question', 'name' => $title, 'acceptedAnswer' => array( '@type' => 'Answer', 'text' => $answer ) );
		}
	}
	if ( ! $q ) {
		return $html;
	}
	return $html . '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $q ), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG ) . '</script>';
}
add_filter( 'render_block_core/accordion', 'kits_accordion_faq_schema', 10, 2 );

/** A "kits-faq" look for the core Accordion. */
function kits_accordion_styles() {
	register_block_style(
		'core/accordion',
		array(
			'name'         => 'kits-faq',
			'label'        => __( 'FAQ', 'kits-by-wugweb' ),
			'inline_style' => '.wp-block-accordion.is-style-kits-faq .wp-block-accordion-item{border-bottom:1px solid currentColor}.wp-block-accordion.is-style-kits-faq .wp-block-accordion-heading__toggle{padding:1rem 0;font-weight:600}',
		)
	);
}
add_action( 'init', 'kits_accordion_styles' );

/** The help bento's CSS loads with any Group block (front end and editor), so the bento looks the same wherever it is placed. */
function kits_bento_style() {
	wp_enqueue_block_style(
		'core/group',
		array(
			'handle' => 'kits-bento',
			'src'    => get_theme_file_uri( 'css/kits-bento.css' ),
			'path'   => get_theme_file_path( 'css/kits-bento.css' ),
			'ver'    => (string) filemtime( get_theme_file_path( 'css/kits-bento.css' ) ),
		)
	);
}
add_action( 'init', 'kits_bento_style' );

/**
 * The site's component stylesheets (css/aw-*.css, css/dw-*.css) load on every page. Each used to load only where Kits Core's
 * PHP printed its component (campaign band, story, festive card, countdown and so on); without Kits Core nothing flagged them,
 * so those blocks lost their design. Every rule is scoped to its own component classes, so loading them everywhere is safe.
 *
 * @param array $styles Component styles.
 * @return array
 */
function kits_site_styles_everywhere( $styles ) {
	foreach ( $styles as $handle => $args ) {
		if ( is_array( $args ) && ( 0 === strpos( (string) $handle, 'aw-' ) || 0 === strpos( (string) $handle, 'dw-' ) ) && empty( $args['when'] ) ) {
			$styles[ $handle ]['when'] = '__return_true';
		}
	}
	return $styles;
}
add_filter( 'kits_component_styles', 'kits_site_styles_everywhere', 20 );
