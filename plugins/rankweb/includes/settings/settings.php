<?php
/**
 * RankWeb → Settings (owner, 25 Oct 2026: settings per module, like Rank Math's). Loaded first.
 *
 * rankweb_seo_modules() lists every module: label, whether it can be switched off, the files it loads, and its settings.
 * Each setting is one of the plugin's former constants; its default is the value the code had, so nothing changes
 * until a setting is saved. The constants are defined here from option rankweb_seo_settings ({module: {CONST: value, on}}).
 * Foundation modules (General, Titles, Canonicals, Robots, Filtered lists, Schema) are always on: the others call them.
 * A module switched off is not loaded (rankweb.php). The Settings screen is on the Kits shell (tabs.php);
 * it reads and saves through the rankweb/v1 settings routes (routes.php), which call rankweb_seo_settings_save().
 * Every option that screen saves is registered with register_setting() (rankweb_seo_registered_settings()), so each
 * update_option() runs its sanitize callback, whoever writes it, and /wp/v2/settings shows it to administrators.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/modules/titles-meta/class-rankweb-text-files.php'; // the "files" field type

const RANKWEB_SEO_SETTINGS = 'rankweb_seo_settings';

/**
 * Every module and its settings. A field with 'onoff' => true is an on/off setting: it stays 'int' (stored 1 or 0) and
 * the Settings form shows it as a checkbox (sections/settings/form.php).
 */
function rankweb_seo_modules(): array {
	static $m = null;
	if ( null !== $m ) {
		return $m;
	}
	$m = array(
		'general' => array(
			'label'  => 'General',
			'switch' => false,
			'files'  => array( 'helpers' ),
			'desc'   => 'Shared rules: description length, the section hubs\' titles and descriptions, share images.',
			'fields' => array(
				'RANKWEB_SEO_DESC_MAX' => array( 'type' => 'int', 'label' => 'Longest description (characters)', 'help' => 'Search descriptions are cut at a word before this.', 'default' => 155 ),
				'RANKWEB_SEO_SCORE_COHORT_B' => array( 'type' => 'int', 'onoff' => true, 'label' => 'SEO Score weights: use Cohort B', 'help' => 'Off (default): the approved Cohort A weights. On: Cohort B, kept for the weight check only. Scores are worked out again when an item is next saved.', 'default' => 0 ),
				'RANKWEB_SEO_SCORE_SUMMARY_META' => array( 'type' => 'list', 'label' => 'SEO Score: AI summary fields', 'help' => 'One post meta key per line, read in order; the first that is filled is the item\'s AI summary (SEO-C5). Empty (default): the AI summary check has no data.', 'default' => array() ),
				'RANKWEB_SEO_SCORE_TAKEAWAYS_META' => array( 'type' => 'list', 'label' => 'SEO Score: key takeaways fields', 'help' => 'One post meta key per line, read in order; a list, or one takeaway per line (SEO-C5). Empty (default): the key takeaways check has no data.', 'default' => array() ),
				'RANKWEB_HUB_TITLES' => array( 'type' => 'map', 'label' => 'Section hub titles', 'help' => 'One per line: post type | title.', 'default' => array() ),
				'RANKWEB_HUB_DESCRIPTIONS' => array( 'type' => 'map', 'label' => 'Section hub descriptions', 'help' => 'One per line: post type | description. %s is the number of listings (Directory).', 'default' => array() ),
				'RANKWEB_ARCHIVE_DESCRIPTIONS' => array( 'type' => 'map', 'label' => 'Archive descriptions', 'help' => 'One per line: post type | description.', 'default' => array() ),
				'RANKWEB_SEO_LISTING_SHARE_IMAGE' => array( 'tab' => 'share', 'type' => 'int', 'label' => 'Listing share image (attachment ID)', 'help' => 'Used when a listing has no logo of its own.', 'default' => 0 ),
				'RANKWEB_SEO_SOURCE_IMAGE_TYPES' => array( 'tab' => 'share', 'type' => 'list', 'label' => 'Types that share the publisher\'s image', 'help' => 'One post type per line.', 'default' => array() ),
			),
		),
		'titles' => array(
			'label'  => 'Titles and descriptions',
			'switch' => false,
			'files'  => array( 'titles' ),
			'desc'   => 'Search titles and descriptions of items and of list pages (hubs, Directory places, categories, tags), built from their own counts and places.',
			'fields' => array(
				'RANKWEB_SEO_ITEM_TYPES' => array( 'type' => 'list', 'label' => 'Item types', 'help' => 'Post types whose items get titles, descriptions and focus keywords. One per line.', 'default' => array( 'post', 'page' ) ),
				'RANKWEB_SEO_BREAKDOWN' => array( 'type' => 'list', 'label' => 'Directory place breakdown', 'help' => 'Listing types counted in a place\'s description, in this order. One tag slug per line.', 'default' => array() ),
				'RANKWEB_TITLE_SEPARATOR' => array( 'type' => 'text', 'label' => 'Title separator', 'help' => 'One of - – — | · • » « / ~ :. Empty keeps WordPress\'s own. Used when RankWeb prints the page head.', 'default' => '' ),
				'RANKWEB_TITLE_PREFIX' => array( 'type' => 'text', 'label' => 'Text before every title', 'help' => 'Up to 40 characters, for example a brand mark. Empty for none.', 'default' => '' ),
				'RANKWEB_SEO_TERM_TITLES' => array( 'type' => 'map', 'label' => 'Category and tag titles', 'help' => 'One per line: taxonomy:slug | title. Others get the rule-based title.', 'default' => array() ),
			),
		),
		'canonical' => array(
			'label'  => 'Canonicals',
			'switch' => false,
			'files'  => array( 'canonical' ),
			'desc'   => 'Canonical addresses Rank Math cannot work out: hub pages, Directory places, filtered lists.',
			'fields' => array(
				'RANKWEB_FILTER_PARAMS' => array( 'type' => 'list', 'label' => 'Filter parameters', 'help' => 'Query parameters that make a filtered list. One per line.', 'default' => array( 'tag', 'q', 'category_name', 'sort' ) ),
			),
		),
		'robots' => array(
			'label'  => 'Robots rules',
			'switch' => false,
			'files'  => array( 'robots' ),
			'desc'   => 'Noindex rules that depend on an item\'s state or a list\'s size.',
			'fields' => array(
				'RANKWEB_NOINDEX_AUTHOR'     => array( 'type' => 'int', 'onoff' => true, 'label' => 'Keep author archives out of search', 'help' => 'Without Rank Math, RankWeb adds noindex to author archive pages.', 'default' => 0 ),
				'RANKWEB_NOINDEX_DATE'       => array( 'type' => 'int', 'onoff' => true, 'label' => 'Keep date archives out of search', 'help' => 'Year, month and day archives.', 'default' => 0 ),
				'RANKWEB_NOINDEX_PAGED'      => array( 'type' => 'int', 'onoff' => true, 'label' => 'Keep page 2 and later of lists out of search', 'help' => 'The first page stays indexed.', 'default' => 0 ),
				'RANKWEB_NOINDEX_ATTACHMENT' => array( 'type' => 'int', 'onoff' => true, 'label' => 'Keep attachment pages out of search', 'help' => 'The page WordPress makes for each uploaded file.', 'default' => 0 ),
				'RANKWEB_NOINDEX_WOO'        => array( 'type' => 'int', 'onoff' => true, 'label' => 'Keep WooCommerce cart, checkout and account pages out of search', 'help' => 'Only does anything when WooCommerce is active. These pages are private to the shopper and have nothing to rank.', 'default' => 1 ),
				'RANKWEB_NOINDEX_EMPTY'      => array( 'type' => 'int', 'onoff' => true, 'label' => 'Keep empty category and tag archives out of search', 'help' => 'Archives with no items.', 'default' => 0 ),
				'RANKWEB_SEO_NOINDEX_PROTECTED' => array( 'type' => 'int', 'onoff' => true, 'label' => 'Keep password-protected items out of search', 'help' => 'A password-protected item hides its content, so it is set to noindex.', 'default' => 1 ),
				'RANKWEB_THIN_DISTRICT_TYPE' => array( 'type' => 'int', 'label' => 'Fewest listings for an indexed Directory page', 'help' => 'A district × type page with fewer listings than this is noindex and left out of the Directory sitemap, unless it is on the "Thin pages kept indexed" list. At 1, the default, only a page with no listings is noindex.', 'default' => 1 ),
				'RANKWEB_ITEM_ROBOTS' => array( 'type' => 'int', 'onoff' => true, 'label' => 'Per-item robots options in the editor', 'help' => 'Nofollow, noarchive, nosnippet and max-snippet next to "Keep out of search results". Off: items print only the page-kind rules.', 'default' => 1 ),
				'RANKWEB_DIRECTORY_KEEP_INDEXED' => array( 'type' => 'list', 'label' => 'Thin pages kept indexed', 'help' => 'Paths under /directory/ that stay indexed anyway. One per line.', 'default' => array() ),
			),
		),
		'filtered' => array(
			'label'  => 'Filtered lists',
			'switch' => false,
			'files'  => array( 'filtered-views' ),
			'desc'   => 'A hub filtered by one category or tag is a page of its own (title, description, canonical, sitemap) from a minimum number of items.',
			'fields' => array(
				'RANKWEB_FILTERED_MIN_ITEMS' => array( 'type' => 'int', 'label' => 'Fewest items for an indexed filtered list', 'help' => 'Below this a filtered list is noindex.', 'default' => 3 ),
				'RANKWEB_FILTERED_CATEGORY_HUBS' => array( 'type' => 'list', 'label' => 'Hubs with filtered pages', 'help' => 'One post type per line.', 'default' => array() ),
				'RANKWEB_FILTERED_TITLE_WORDS' => array( 'type' => 'maplist', 'label' => 'Filtered list titles', 'help' => 'One per line: post type | title | shorter title …, %s is the category or tag.', 'default' => array() ),
				'RANKWEB_FILTERED_STATE_NOINDEX' => array( 'type' => 'list', 'label' => 'Hubs whose state views are noindex', 'help' => 'One post type per line.', 'default' => array() ),
			),
		),
		'video' => array(
			'label'  => 'Video',
			'switch' => true,
			'files'  => array( 'video' ),
			'desc'   => 'Finds YouTube and Vimeo videos in content, adds a VideoObject to the schema, and lists them in a video sitemap. No paid API: a YouTube video gets its title and thumbnail, not its duration or date.',
			'fields' => array(
				'RANKWEB_VIDEO_TYPES' => array( 'type' => 'list', 'label' => 'Post types scanned for videos', 'help' => 'Items of these types are scanned for YouTube and Vimeo videos. One per line. Empty: nothing runs.', 'default' => array( 'post' ) ),
			),
		),
		'redirect-tools' => array(
			'label'  => 'Redirect tools',
			'switch' => true,
			'files'  => array( 'redirect-tools' ),
			'desc'   => 'Export and import redirects as CSV, a 404 log, and an Apache .htaccess block. With Rank Math\'s Redirections on, the list stays in Rank Math; without Rank Math, RankWeb keeps and serves its own list.',
			'fields' => array(
				'RANKWEB_REDIRECT_HTACCESS' => array( 'type' => 'int', 'onoff' => true, 'label' => 'Allow writing redirects to .htaccess', 'help' => 'Off by default. Apache or LiteSpeed only; a backup is written first. The download works whether this is on or off.', 'default' => 0 ),
				'RANKWEB_404_LOG' => array( 'type' => 'int', 'onoff' => true, 'label' => 'Keep a 404 log of missing addresses', 'help' => 'Off by default. Only used without Rank Math (Rank Math has its own monitor). Stores the path and a count, no visitor address, browser or referrer; 1000 paths at most, the oldest dropped.', 'default' => 0 ),
				'RANKWEB_REDIRECT_HOSTS' => array( 'type' => 'list', 'label' => 'Other sites a redirect may lead to', 'help' => 'Hosts, one per line (for example shop.example.com). A redirect to any host not listed here and not this site is refused. The rankweb_redirect_allowed_hosts filter adds more.', 'default' => array() ),
			),
		),
		'speed' => array(
			'label'  => 'Page speed',
			'switch' => true,
			'files'  => array( 'speed', 'speed-pipeline', 'webp-convert' ),
			'desc'   => 'Core Web Vitals helpers: defer chosen scripts, trackers that wait for the page to answer, Google Fonts shown at once, WebP for new uploads. Nothing calls an outside service.',
			'fields' => array(
				'RANKWEB_DEFER_SCRIPTS' => array( 'type' => 'list', 'label' => 'Scripts to defer', 'help' => 'Script handles, one per line (a handle is in the script tag\'s id, without -js). A script that other scripts wait for may break: test the page after adding one.', 'default' => array() ),
				'RANKWEB_FONT_SWAP'     => array( 'type' => 'int', 'onoff' => true, 'label' => 'Google Fonts: show text at once', 'help' => 'Adds display=swap to Google Fonts addresses that have none, so text shows in a fallback font while the font loads.', 'default' => 1 ),
				'RANKWEB_YIELD_TRACKERS' => array( 'type' => 'int', 'onoff' => true, 'label' => 'Let trackers wait until the page has responded', 'help' => 'When a visitor clicks, taps or types, tags sent to Google Tag Manager, Google Analytics, Microsoft Advertising, Meta and TikTok run just after the page has shown its answer, not before. Clicks feel faster (Interaction to Next Paint). The page view runs at once, and nothing is left waiting when the visitor leaves. Off by default. Signed-out visitors only.', 'default' => 0 ),
				'RANKWEB_DELAY_SCRIPTS' => array( 'type' => 'list', 'label' => 'Scripts to delay until the visitor interacts', 'help' => 'Script handles, one per line, for example analytics or chat scripts. They load on the first scroll, click, key press or touch, or after 8 seconds. Signed-out visitors only.', 'default' => array() ),
				'RANKWEB_MINIFY_CSS'    => array( 'type' => 'int', 'onoff' => true, 'label' => 'Shrink the site\'s own CSS and inline it', 'help' => 'Takes comments and spaces out of the stylesheet files of this site and prints them in the page. Files over 400 KB and files with relative addresses inside are left alone. Signed-out visitors only.', 'default' => 0 ),
				'RANKWEB_PRUNE_CSS'     => array( 'type' => 'int', 'onoff' => true, 'label' => 'Drop CSS rules the page does not use', 'help' => 'Needs the option above. Rules that name a class or id found nowhere in the page are dropped, except names scripts commonly add (is-, has-, open, active and so on) and the list below. Test your pages after turning it on.', 'default' => 0 ),
				'RANKWEB_PRUNE_SAFELIST' => array( 'type' => 'list', 'label' => 'Class and id name starts never to drop', 'help' => 'One per line, for example promo-. For a class a script adds after the page loads.', 'default' => array() ),
				'RANKWEB_LOCAL_FONTS'   => array( 'type' => 'int', 'onoff' => true, 'label' => 'Serve Google Fonts from this site', 'help' => 'Downloads each font file once from fonts.googleapis.com and fonts.gstatic.com (an outside call, made by this server and only for fonts your pages already ask for), then serves them from your uploads folder. If a download fails the page keeps Google\'s own link.', 'default' => 0 ),
				'RANKWEB_WEBP_SERVE'    => array( 'type' => 'int', 'onoff' => true, 'label' => 'Serve WebP copies of images', 'help' => 'Where a .webp copy exists next to an image (make them with RankWeb → Convert to WebP), the page points at it. Signed-out visitors only.', 'default' => 0 ),
				'RANKWEB_PAGE_CACHE'    => array( 'type' => 'int', 'onoff' => true, 'label' => 'Page cache for signed-out visitors', 'help' => 'Stores finished pages in wp-content/cache/rankweb and serves them before WordPress builds the page. Cleared when you save a post, a term, a menu, a widget, the theme or these settings. Pages with a query, logged-in, comment or shop cookies are never cached. Do not use with another page cache.', 'default' => 0 ),
				'RANKWEB_CACHE_HOURS'   => array( 'type' => 'int', 'label' => 'Hours a cached page is kept', 'help' => 'After this a page is built again.', 'default' => 12 ),
				'RANKWEB_WEBP_UPLOADS'  => array( 'type' => 'int', 'onoff' => true, 'label' => 'Save new JPEG and PNG uploads as WebP', 'help' => 'Only when the server can write WebP. Images already uploaded are not changed.', 'default' => 0 ),
			),
		),
		'social' => array(
			'label'  => 'Social and feeds',
			'switch' => true,
			'files'  => array( 'social' ),
			'desc'   => 'The twitter:site tag, and a link back to your site in each feed item.',
			'fields' => array(
				'RANKWEB_TWITTER_SITE' => array( 'type' => 'text', 'label' => 'X (Twitter) handle of the site', 'help' => 'For example @yoursite, or the profile address. Printed as twitter:site when RankWeb prints the page head.', 'default' => '' ),
				'RANKWEB_FEED_SOURCE'  => array( 'type' => 'int', 'onoff' => true, 'label' => 'Add "appeared first on" to feed items', 'help' => 'A line with links to the post and the site, so a site that copies your feed links back.', 'default' => 0 ),
			),
		),
		'transport' => array(
			'label'  => 'Transport',
			'switch' => true,
			'files'  => array( 'transport' ),
			'desc'   => 'Copy titles, descriptions, focus keywords and robots settings from Yoast SEO, Rank Math or All in One SEO (RankWeb → Transport). A dry run first; a filled field is never overwritten.',
			'fields' => array(
			),
		),
		'schema' => array(
			'label'  => 'Schema',
			'switch' => false,
			'files'  => array( 'schema' ),
			'desc'   => 'The site\'s own JSON-LD nodes in Rank Math\'s graph (organisations, Library documents, campaigns, opportunities, lists).',
			'fields' => array(
				'RANKWEB_SITE_ALT_NAMES' => array( 'type' => 'list', 'label' => 'Other names of the site', 'help' => 'The WebSite node\'s alternateName. One per line.', 'default' => array() ),
				'RANKWEB_SAME_AS'        => array( 'type' => 'list', 'label' => 'Profiles of the organisation (sameAs)', 'help' => 'Full addresses of the organisation\'s own profiles (LinkedIn, Clutch, Google Business Profile, Wikidata). One per line. Added to the profiles set in Rank Math.', 'default' => array() ),
			),
		),
		'schema-plus' => array(
			'label'  => 'Custom schema',
			'switch' => true,
			'files'  => array( 'schema-custom' ),
			'desc'   => 'A per-item JSON-LD box (several nodes), Speakable, about and mentions, import schema from a URL, and a Rich Results Test link.',
			'fields' => array(
				'RANKWEB_SCHEMA_TYPES' => array( 'type' => 'list', 'label' => 'Post types with the custom-schema box', 'help' => 'Items of these types get the Custom schema box. One per line. Empty: none.', 'default' => array( 'post', 'page' ) ),
			),
		),
		'faq' => array(
			'label'  => 'FAQ',
			'switch' => true,
			'files'  => array( 'faq' ),
			'desc'   => 'The FAQ box on the edit screen of every public post type and taxonomy (which ones: Plugins → RankWeb → FAQ), and the questions and answers with FAQPage schema on the page. Automatic questions from a page\'s own fields fill the box where the site provides them.',
			'fields' => array(
				'RANKWEB_FAQ_MIN' => array( 'type' => 'int', 'label' => 'Fewest questions (pages and every other type)', 'help' => 'Fewer than this: no FAQ and no schema.', 'default' => 3 ),
				'RANKWEB_FAQ_MIN_GUIDE' => array( 'type' => 'int', 'label' => 'Fewest questions on a post (Resources guides)', 'help' => '', 'default' => 2 ),
				'RANKWEB_FAQ_MAX' => array( 'type' => 'int', 'label' => 'Most questions shown', 'help' => '', 'default' => 6 ),
				'RANKWEB_FAQ_WORDS' => array( 'type' => 'int', 'label' => 'Longest answer (words)', 'help' => 'Longer answers are flagged by the checks.', 'default' => 50 ),
				'RANKWEB_FAQ_HUBS' => array( 'type' => 'map', 'label' => 'Pages with a subject in the FAQ heading', 'help' => 'One per line: page slug | subject (the heading: "Questions about <subject>"). Their FAQ sits under the list, wide. Other pages: the page title.', 'default' => array() ),
			),
		),
		'rank-math-schema' => array(
			'label'  => 'Rank Math schema entries',
			'switch' => true,
			'files'  => array( 'rank-math-schema' ),
			'desc'   => 'Rank Math\'s own schema entries naming each item\'s real schema type, so its screens show it.',
			'fields' => array(
				'RANKWEB_RM_SCHEMA_TYPES' => array( 'type' => 'list', 'label' => 'Post types', 'help' => 'One per line.', 'default' => array( 'post', 'page' ) ),
			),
		),
		'opengraph' => array(
			'label'  => 'Share images and Open Graph',
			'switch' => true,
			'files'  => array( 'opengraph' ),
			'desc'   => 'Share images and texts Rank Math\'s settings cannot express; a choice made in Rank Math wins.',
			'fields' => array(
				'RANKWEB_SEO_ARTICLE_TYPES' => array( 'type' => 'list', 'label' => 'Types shared as articles', 'help' => 'One post type per line.', 'default' => array( 'post' ) ),
			),
		),
		'sitemap' => array(
			'label'  => 'Directory sitemap',
			'switch' => true,
			'files'  => array( 'sitemap' ),
			'desc'   => 'The Directory\'s place pages and the filtered lists in Rank Math\'s sitemap.',
			'fields' => array(
			),
		),
		'redirects' => array(
			'label'  => 'Redirects',
			'switch' => true,
			'files'  => array( 'redirects' ),
			'desc'   => 'Clean-up redirects and author archives; forms, merges and imports add to Rank Math\'s Redirections.',
			'fields' => array(
			),
		),
		'breadcrumbs' => array(
			'label'  => 'Breadcrumbs',
			'switch' => true,
			'files'  => array( 'breadcrumbs' ),
			'desc'   => 'The breadcrumb trail for places and hubs.',
			'fields' => array(
			),
		),
		'focus-keywords' => array(
			'label'  => 'Focus keywords',
			'switch' => true,
			'files'  => array( 'focus-keywords' ),
			'desc'   => 'Listings get their name as focus keyword; the workers\' job fills the rest through the site\'s API.',
			'fields' => array(
				'RANKWEB_SEO_GENERIC_WORDS' => array( 'type' => 'list', 'label' => 'Words that alone make no keyword', 'help' => 'One per line.', 'default' => array() ),
			),
		),
		'health' => array(
			'label'  => 'Sitemap and llms.txt check',
			'switch' => true,
			'files'  => array( 'health' ),
			'desc'   => 'Hourly: both must answer; flush once, then email the admin and show a notice.',
			'fields' => array(
			),
		),
		'llms' => array(
			'label'  => 'llms.txt',
			'switch' => true,
			'files'  => array( 'llms' ),
			'desc'   => 'llms.txt order, descriptions and the Directory section (Rank Math writes the file).',
			'fields' => array(
				'RANKWEB_LLMS_PAGE_ORDER' => array( 'type' => 'list', 'label' => 'Page order', 'help' => 'Page slugs in order, one per line; "/" is the home page.', 'default' => array( '', 'about', 'contact', 'privacy-policy', 'terms' ) ),
				'RANKWEB_LLMS_GUIDE_TYPES' => array( 'type' => 'list', 'label' => 'Guide tags', 'help' => 'Tags whose Resources items are listed as guides. One per line.', 'default' => array( 'guide', 'faq' ) ),
			),
		),
		'site-tags' => array(
			'label'  => 'Search engines and crawlers',
			'switch' => true,
			'files'  => array( 'site-tags' ),
			'desc'   => 'Verification tags for Google, Bing, Yandex and Pinterest, crawlers kept out in robots.txt, and your own text files at the site root (such as security.txt). All are empty until you set them.',
			'fields' => array(
				'RANKWEB_VERIFY_GOOGLE'    => array( 'type' => 'text', 'label' => 'Google Search Console code', 'help' => 'The code, or the whole meta tag Google gives you.', 'default' => '' ),
				'RANKWEB_VERIFY_BING'      => array( 'type' => 'text', 'label' => 'Bing Webmaster code', 'help' => 'The code, or the whole meta tag.', 'default' => '' ),
				'RANKWEB_VERIFY_YANDEX'    => array( 'type' => 'text', 'label' => 'Yandex code', 'help' => '', 'default' => '' ),
				'RANKWEB_VERIFY_PINTEREST' => array( 'type' => 'text', 'label' => 'Pinterest code', 'help' => '', 'default' => '' ),
				'RANKWEB_BLOCK_CRAWLERS'   => array( 'type' => 'list', 'label' => 'Crawlers kept out of the whole site', 'help' => 'One name per line, e.g. GPTBot, ClaudeBot, CCBot, Google-Extended, PerplexityBot, Bytespider. A crawler that ignores robots.txt is not stopped.', 'default' => array() ),
				'RANKWEB_TEXT_FILES'       => array( 'type' => 'files', 'label' => 'Text files at the site root', 'help' => 'Start each file with a line "=== name.txt", then its text, for example "=== .well-known/security.txt" then Contact: and Expires: lines. Each is served at that address as plain text. Names: letters, digits, dots, dashes and underscores, ending in .txt, at the root or in .well-known/. robots.txt and llms.txt are built by their own modules. A real file with the same name on the server wins. Up to 20 files of 64 KB. Empty: none.', 'default' => array() ),
			),
		),
		'site-checks' => array(
			'label'  => 'Address, crawler and IndexNow checks',
			'switch' => true,
			'files'  => array( 'site-checks' ),
			'desc'   => 'Weekly: whether the http, www and trailing-slash forms of the site\'s addresses reach the right one in one 301, and whether robots.txt lets the search and AI crawlers in. Shown on the Dashboard. IndexNow pings are off until switched on.',
			'fields' => array(
				'RANKWEB_INDEXNOW' => array( 'type' => 'int', 'onoff' => true, 'label' => 'Tell IndexNow about new and updated items', 'help' => 'Sends the address of each public item published or updated to api.indexnow.org (Bing, Yandex and others share it). A key file is served at the site root. Off by default.', 'default' => 0 ),
			),
		),
		'markdown' => array(
			'label'  => 'Markdown for agents',
			'switch' => true,
			'files'  => array( 'markdown' ),
			'desc'   => 'Home and single pages as Markdown when a request asks for text/markdown; browsers get the HTML.',
			'fields' => array(
				'RANKWEB_MD_VARY_HTML' => array( 'type' => 'int', 'onoff' => true, 'label' => 'Vary: Accept on the HTML', 'help' => 'Switch it off if the CDN stops storing Home and single pages (x-hcdn-cache-status never HIT).', 'default' => 1 ),
			),
		),
		'bulk' => array(
			'label'  => 'Bulk edit',
			'switch' => true,
			'files'  => array( 'bulk-edit', 'bulk-csv' ),
			'desc'   => 'SEO columns, filters, Quick Edit and Bulk Edit on the post-list screens, and a CSV export and import of the SEO fields (RankWeb → SEO CSV).',
			'fields' => array(
				'RANKWEB_BULK_TYPES' => array( 'type' => 'list', 'label' => 'Post types with the list-screen SEO tools', 'help' => 'One per line. Empty: none.', 'default' => array( 'post', 'page' ) ),
			),
		),
		'media' => array(
			'label'  => 'Images',
			'switch' => true,
			'files'  => array( 'media-seo' ),
			'desc'   => 'Find and replace across image alt text, title and caption, and fill missing captions (RankWeb → Images).',
			'fields' => array(
				'RANKWEB_MEDIA_CAPTION' => array( 'type' => 'text', 'label' => 'Caption pattern for missing captions', 'help' => 'Placeholders: {title}, {filename}, {sitename}.', 'default' => '{title}' ),
			),
		),
		'agent' => array(
			'label'  => 'Agent tools',
			'switch' => true,
			'files'  => array( 'agent-tools' ),
			'desc'   => 'RankWeb\'s work as WordPress abilities (the Abilities API, 6.9+), exposed to AI agents by the MCP adapter. Reads only, unless writes are allowed below.',
			'fields' => array(
				'RANKWEB_AGENT_WRITES' => array( 'type' => 'int', 'onoff' => true, 'label' => 'Allow write abilities', 'help' => 'Off by default. The reads are always registered; the writes (set SEO, add redirect, set schema) are registered only when this is on, and each still checks the capability.', 'default' => 0 ),
			),
		),
		'analysis' => array(
			'label'  => 'Content analysis',
			'switch' => true,
			'files'  => array( 'analysis', 'content-advice' ),
			'desc'   => 'Rank Math\'s analyzer reads the published page for Pages built from blocks; the RankWeb content panel in the editor.',
			'fields' => array(
				'RANKWEB_SEO_RENDERED_TYPES' => array( 'type' => 'list', 'label' => 'Types analysed as rendered', 'help' => 'One post type per line.', 'default' => array( 'post', 'page' ) ),
				'RANKWEB_SEO_SUMMARY_SKIP_TESTS' => array( 'type' => 'list', 'label' => 'Rank Math tests skipped on summaries', 'help' => 'One test ID per line.', 'default' => array( 'lengthContent', 'keywordDensity', 'keywordInSubheadings', 'contentHasTOC' ) ),
				'RANKWEB_SEO_COVERED_TESTS' => array( 'type' => 'list', 'label' => 'Rank Math tests RankWeb covers', 'help' => 'Skipped on every item: RankWeb does this work instead. One test ID per line.', 'default' => array( 'hasContentAI' ) ),
			),
		),
		'internal-links' => array(
			'label'  => 'Internal links',
			'switch' => true,
			'files'  => array( 'internal-links', 'link-audit', 'link-anchors', 'silos' ),
			'desc'   => 'Links items to each other from their link keywords, and records every link in each item. Adds no link until a post type is listed.',
			'fields' => array(
				'RANKWEB_LINK_TYPES' => array( 'type' => 'list', 'label' => 'Post types linked', 'help' => 'Items of these types get links and can be linked to. One post type per line. Empty: no links are added.', 'default' => array() ),
				'RANKWEB_LINK_MAX' => array( 'type' => 'int', 'label' => 'Most links added to one item', 'help' => '', 'default' => 5 ),
				'RANKWEB_LINK_MAX_PER_TARGET' => array( 'type' => 'int', 'label' => 'Most links to the same page in one item', 'help' => '', 'default' => 1 ),
				'RANKWEB_LINK_FIRST_ONLY' => array( 'type' => 'int', 'onoff' => true, 'label' => 'Link only the first time a keyword appears', 'help' => '', 'default' => 1 ),
				'RANKWEB_LINK_NO_SELF' => array( 'type' => 'int', 'onoff' => true, 'label' => 'Never link an item to itself', 'help' => '', 'default' => 1 ),
				'RANKWEB_LINK_SKIP_LINKED' => array( 'type' => 'int', 'onoff' => true, 'label' => 'Skip a page the item already links to by hand', 'help' => '', 'default' => 1 ),
				'RANKWEB_LINK_EXCLUDE' => array( 'type' => 'list', 'label' => 'Items left out', 'help' => 'Never linked from or to. One item ID per line.', 'default' => array() ),
				'RANKWEB_LINK_AUDIT_DEPTH' => array( 'type' => 'int', 'label' => 'Audit: most clicks from the home page', 'help' => 'An item further away than this is listed as too deep.', 'default' => 3 ),
				'RANKWEB_LINK_AUDIT_MAX' => array( 'type' => 'int', 'label' => 'Audit: most links in one item', 'help' => 'An item with more links than this is listed as having too many.', 'default' => 100 ),
				'RANKWEB_LINK_ANCHOR_EXACT_MAX' => array( 'type' => 'int', 'label' => 'Anchors: most exact match, in percent', 'help' => 'An item whose links in have more exact-match anchors than this share is warned about, and the auto-linker uses another keyword.', 'default' => 20 ),
				'RANKWEB_LINK_ANCHOR_TYPE_MAX' => array( 'type' => 'int', 'label' => 'Anchors: most of any other type, in percent', 'help' => 'The same for every other anchor type.', 'default' => 60 ),
				'RANKWEB_LINK_ANCHOR_MIN' => array( 'type' => 'int', 'label' => 'Anchors: fewest links before a warning', 'help' => 'An item with fewer links in gets no warning.', 'default' => 5 ),
				'RANKWEB_LINK_BRAND' => array( 'type' => 'list', 'label' => 'Anchors: brand names', 'help' => 'An anchor with one of these words is branded. One per line.', 'default' => array( rankweb_site_name() ) ),
				'RANKWEB_LINK_GENERIC' => array( 'type' => 'list', 'label' => 'Anchors: generic anchors', 'help' => 'These anchors are generic. One per line.', 'default' => array( 'click here', 'here', 'read more', 'learn more', 'more', 'this page', 'this article', 'this link', 'link' ) ),
				'RANKWEB_LINK_LONG_WORDS' => array( 'type' => 'int', 'label' => 'Anchors: words in a long-tail anchor', 'help' => 'An anchor with more words than this is long-tail.', 'default' => 6 ),
				'RANKWEB_SILO_MAX' => array( 'type' => 'int', 'label' => 'Silos: most links an item shows', 'help' => 'The silo links at the end of an item. In virtual mode the others are listed from the next one round, so every item gets links.', 'default' => 10 ),
				'RANKWEB_SILO_MIN' => array( 'type' => 'int', 'label' => 'Silos: fewest items', 'help' => 'A silo with fewer items (the hub counts) is flagged.', 'default' => 5 ),
				'RANKWEB_SILO_DEPTH' => array( 'type' => 'int', 'label' => 'Silos: most folders deep', 'help' => 'An item whose address is deeper (/library/guides/page/ is 3) is flagged.', 'default' => 3 ),
				'RANKWEB_LINK_AUDIT_AVOID' => array( 'type' => 'list', 'label' => 'Audit: addresses not to link to', 'help' => 'A link whose address contains one of these words is listed (thank-you and download pages). One per line.', 'default' => array( 'thank-you', 'thanks', 'download' ) ),
			),
		),
	);
	/**
	 * The modules and their settings, before they are read: a site changes a default or adds a field here.
	 *
	 * @param array $m Modules.
	 */
	$m = (array) apply_filters( 'rankweb_modules', $m );
	return $m;
}

/** Saved settings (all modules). */
function rankweb_seo_saved(): array {
	return (array) get_option( RANKWEB_SEO_SETTINGS, array() );
}

/** Whether a module is on (foundation modules always are). */
function rankweb_seo_module_on( string $key ): bool {
	$mods = rankweb_seo_modules();
	if ( empty( $mods[ $key ]['switch'] ) ) {
		return true;
	}
	$saved = rankweb_seo_saved();
	return ! isset( $saved[ $key ]['on'] ) || ! empty( $saved[ $key ]['on'] );
}

/** Files a switched-off module would load: rankweb.php skips them. */
function rankweb_seo_files_off(): array {
	$off = array();
	foreach ( rankweb_seo_modules() as $key => $mod ) {
		if ( ! rankweb_seo_module_on( $key ) ) {
			$off = array_merge( $off, $mod['files'] );
		}
	}
	return $off;
}

// The constants, from the saved settings or the defaults (in a function, so no loop variable is left in the global scope).
function rankweb_seo_define_constants(): void {
	foreach ( rankweb_seo_modules() as $key => $mod ) {
		$saved = rankweb_seo_saved()[ $key ] ?? array();
		foreach ( $mod['fields'] as $name => $field ) {
			if ( ! defined( $name ) ) {
				define( $name, array_key_exists( $name, $saved ) ? $saved[ $name ] : $field['default'] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.VariableConstantNameFound -- the names come from the fixed field lists in rankweb_seo_modules() (the RANKWEB_ settings constants other code reads).
			}
		}
	}
}
rankweb_seo_define_constants();

/* ---------- Text in the form and back ---------- */

/** A value as the text in its field. */
function rankweb_seo_field_text( string $type, $value ): string {
	switch ( $type ) {
		case 'int':
			return (string) (int) $value;
		case 'text':
			return (string) $value;
		case 'list':
			return implode( "\n", array_map( fn( $v ) => '' === (string) $v ? '/' : (string) $v, (array) $value ) );
		case 'map':
			return implode( "\n", array_map( fn( $k, $v ) => $k . ' | ' . $v, array_keys( (array) $value ), (array) $value ) );
		case 'maplist':
			return implode( "\n", array_map( fn( $k, $v ) => $k . ' | ' . implode( ' | ', (array) $v ), array_keys( (array) $value ), (array) $value ) );
		case 'files':
			return RankWeb_Text_Files::to_text( (array) $value );
	}
	return '';
}

/** The text of a field as its value. */
function rankweb_seo_field_value( string $type, string $text ) {
	if ( 'files' === $type ) {
		return RankWeb_Text_Files::parse( $text );
	}
	$lines = array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $text ) ), 'strlen' ) );
	switch ( $type ) {
		case 'int':
			return max( 0, (int) $text );
		case 'text':
			return sanitize_text_field( $text );
		case 'list':
			return array_map( fn( $l ) => '/' === $l ? '' : sanitize_text_field( $l ), $lines );
		case 'map':
		case 'maplist':
			$out = array();
			foreach ( $lines as $l ) {
				$parts = array_map( 'trim', explode( '|', $l ) );
				$k     = sanitize_text_field( (string) array_shift( $parts ) );
				if ( '' === $k || ! $parts ) {
					continue;
				}
				$parts     = array_map( 'sanitize_text_field', $parts );
				$out[ $k ] = 'map' === $type ? implode( ' | ', $parts ) : $parts;
			}
			return $out;
	}
	return null;
}

/* ---------- RankWeb → Settings ---------- */

/**
 * The Settings tabs and the modules whose settings each shows. The settings stay stored per module; a field with its
 * own 'tab' shows on that tab. Modules holds every on/off switch. Search Insights moved to InsightWeb on 11 Nov 2026;
 * its numbers stay in this option under 'search-insights', and InsightWeb's Settings tab writes them.
 */
function rankweb_seo_setting_tabs(): array {
	return array(
		'modules'         => array(
			'label'   => 'Modules',
			'modules' => array(),
		),
		'titles'          => array(
			'label'   => 'Titles and descriptions',
			'modules' => array( 'general', 'titles', 'breadcrumbs', 'bulk', 'transport' ),
		),
		'indexing'        => array(
			'label'   => 'Indexing',
			'modules' => array( 'canonical', 'robots', 'site-tags', 'filtered', 'sitemap', 'redirects', 'redirect-tools', 'speed', 'social', 'health', 'site-checks', 'video' ),
		),
		'schema'          => array(
			'label'   => 'Schema and FAQ',
			'modules' => array( 'schema', 'schema-plus', 'faq', 'rank-math-schema' ),
		),
		'share'           => array(
			'label'   => 'Share images and Open Graph',
			'modules' => array( 'opengraph', 'media' ),
		),
		'analysis'        => array(
			'label'   => 'Focus keywords and content analysis',
			'modules' => array( 'focus-keywords', 'analysis' ),
		),
		'ai'              => array(
			'label'   => 'AI agents',
			'modules' => array( 'llms', 'markdown', 'agent' ),
		),
		'links'           => array(
			'label'   => 'Internal links',
			'modules' => array( 'internal-links' ),
		),
	);
}

/** The tab a module's settings are on. */
function rankweb_seo_module_tab( string $module ): string {
	foreach ( rankweb_seo_setting_tabs() as $tab => $t ) {
		if ( in_array( $module, $t['modules'], true ) ) {
			return $tab;
		}
	}
	return 'modules';
}

/**
 * The fields a tab shows, by module: {module: {CONST: field}}.
 *
 * @param string $tab Tab key.
 */
function rankweb_seo_tab_fields( string $tab ): array {
	$out = array();
	foreach ( rankweb_seo_modules() as $key => $mod ) {
		foreach ( $mod['fields'] as $const => $f ) {
			if ( ( $f['tab'] ?? rankweb_seo_module_tab( $key ) ) === $tab ) {
				$out[ $key ][ $const ] = $f;
			}
		}
	}
	return $out;
}

add_action(
	'admin_init',
	function () {
		// The settings are read on every request: autoload them (a save sets it too; this covers the option as it is).
		if ( function_exists( 'wp_set_option_autoload' ) && false !== get_option( RANKWEB_SEO_SETTINGS, false ) && ! array_key_exists( RANKWEB_SEO_SETTINGS, wp_load_alloptions() ) ) { // false passed: the registered default (array()) would hide a missing option
			wp_set_option_autoload( RANKWEB_SEO_SETTINGS, true );
		}
		// An old link to Search Insights' module tab: its numbers are on Search Insights → Settings (InsightWeb).
		if ( 'rankweb-settings' === sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ) && 'search-insights' === sanitize_key( wp_unslash( $_GET['tab'] ?? '' ) ) && function_exists( 'insightweb_si_url' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only
			wp_safe_redirect( insightweb_si_url( 'settings' ) );
			exit;
		}
	}
);

add_action(
	'admin_menu',
	function () {
		add_submenu_page( RANKWEB_SEO_MENU, 'RankWeb settings', 'Settings', 'manage_options', 'rankweb-settings', 'rankweb_screen_settings' );
	},
	200 // last under RankWeb
);

/**
 * Settings address at a group (#tab), or at the group a module's settings are in.
 *
 * @param string $key Tab or module key.
 */
function rankweb_seo_settings_url( string $key = 'modules' ): string {
	$tabs = rankweb_seo_setting_tabs();
	if ( ! isset( $tabs[ $key ] ) && isset( rankweb_seo_modules()[ $key ] ) ) {
		$key = rankweb_seo_module_tab( $key );
	}
	return add_query_arg( 'page', 'rankweb-settings', admin_url( 'admin.php' ) ) . '#' . ( isset( $tabs[ $key ] ) ? $key : 'modules' );
}

/** RankWeb → Settings on the Kits shell (tabs.php). */
function rankweb_screen_settings() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Not allowed.', 403 );
	}
	rankweb_ui_page( 'settings' );
}

/**
 * Save one Settings tab (the RankWeb settings route, routes.php, calls this). Only values that differ from the
 * default are stored, the rest of the option (other tabs, and InsightWeb's 'search-insights' numbers) is kept as it
 * is, and nothing is written when nothing changed (a Save with no change leaves the option byte for byte as it was,
 * or absent when it was absent).
 *
 * @param string $tab    Tab key.
 * @param array  $posted Field texts by constant (a field not posted goes back to its default).
 * @param bool   $reset  Restore the tab's defaults.
 * @param array  $on     Modules tab: switchable module keys that are on (key => truthy).
 * @return array The stored settings after the save.
 */
function rankweb_seo_settings_save( string $tab, array $posted, bool $reset = false, array $on = array() ): array {
	$before = rankweb_seo_saved();
	$all    = $before;
	if ( 'modules' === $tab ) {
		foreach ( rankweb_seo_modules() as $key => $mod ) {
			if ( empty( $mod['switch'] ) ) {
				continue;
			}
			// No 'on' key means on (rankweb_seo_module_on()), so only "off" is stored; an 'on' => true from an older save stays.
			if ( empty( $on[ $key ] ) ) {
				$all[ $key ]['on'] = false;
			} elseif ( isset( $all[ $key ]['on'] ) && ! $all[ $key ]['on'] ) {
				unset( $all[ $key ]['on'] );
			}
		}
	} else {
		foreach ( rankweb_seo_tab_fields( $tab ) as $key => $list ) {
			foreach ( $list as $const => $f ) {
				unset( $all[ $key ][ $const ] );
				if ( $reset || ! isset( $posted[ $const ] ) ) {
					continue;
				}
				$value = rankweb_seo_field_value( $f['type'], (string) $posted[ $const ] );
				if ( $value !== $f['default'] ) { // store only what differs, so a later default change reaches unchanged fields
					$all[ $key ][ $const ] = $value;
				}
			}
		}
	}
	$all = array_filter( $all );
	if ( rankweb_seo_settings_sorted( $all ) === rankweb_seo_settings_sorted( $before ) ) {
		return $before; // the same settings (perhaps in another key order): nothing to write
	}
	update_option( RANKWEB_SEO_SETTINGS, $all, true ); // read on every request (the constants), so autoloaded
	return $all;
}

/**
 * A settings array with its keys sorted at every level, to compare two saves without the key order.
 *
 * @param mixed $value Settings or a part of them.
 * @return mixed
 */
function rankweb_seo_settings_sorted( $value ) {
	if ( ! is_array( $value ) ) {
		return $value;
	}
	ksort( $value );
	return array_map( 'rankweb_seo_settings_sorted', $value );
}

/* ---------- The options, registered with the Settings API ---------- */

const RANKWEB_SEO_DELETE_DATA = 'rankweb_seo_delete_data'; // 1: uninstall.php deletes RankWeb's own data. Default 0: it keeps everything.

/**
 * One stored setting value, cleaned by its field type. Values the screen stored come back unchanged (the same clean-up
 * as rankweb_seo_field_value()), so a save that changes nothing still writes nothing.
 *
 * @param string $type int, text, list, map, maplist, files, or '' (a key no field knows: kept, its texts cleaned).
 * @param mixed  $v    Value.
 * @return mixed
 */
function rankweb_seo_setting_clean( string $type, $v ) {
	switch ( $type ) {
		case 'files':
			return RankWeb_Text_Files::clean( $v );
		case 'int':
			return max( 0, (int) $v );
		case 'text':
			return sanitize_text_field( (string) $v );
		case 'list':
			return array_values( array_map( fn( $x ) => sanitize_text_field( (string) $x ), (array) $v ) );
		case 'map':
		case 'maplist':
			$out = array();
			foreach ( (array) $v as $k => $x ) {
				$k = sanitize_text_field( (string) $k );
				if ( '' === $k ) {
					continue;
				}
				$out[ $k ] = 'map' === $type ? sanitize_text_field( (string) ( is_array( $x ) ? implode( ' | ', $x ) : $x ) ) : array_values( array_map( fn( $y ) => sanitize_text_field( (string) $y ), (array) $x ) );
			}
			return $out;
	}
	if ( is_array( $v ) ) {
		return array_map( fn( $x ) => rankweb_seo_setting_clean( '', $x ), $v );
	}
	return is_string( $v ) ? sanitize_text_field( $v ) : ( is_scalar( $v ) || null === $v ? $v : '' );
}

/**
 * Sanitize callback of rankweb_seo_settings ({module: {CONST: value, on: bool}}). Runs on every write of the option: this
 * plugin's Settings route, InsightWeb's numbers (key 'search-insights', *_SI_* whole numbers), Kits → Tools import
 * and /wp/v2/settings. Every module key is kept, a known field is cleaned by its type, 'on' is a boolean.
 *
 * @param mixed $value Value to store.
 */
function rankweb_seo_settings_sanitize( $value ): array {
	$mods = rankweb_seo_modules();
	$out  = array();
	foreach ( (array) $value as $key => $part ) {
		if ( ! is_array( $part ) ) {
			continue;
		}
		$key = sanitize_key( (string) $key );
		foreach ( $part as $name => $v ) {
			$name = (string) $name;
			if ( 'on' === $name ) {
				$out[ $key ]['on'] = in_array( $v, array( true, false, 0, 1 ), true ) ? $v : (bool) $v; // stored as it was (an older save left 1)
				continue;
			}
			$type               = $mods[ $key ]['fields'][ $name ]['type'] ?? ( 1 === preg_match( '/^[A-Z]+_SI_/', $name ) ? 'int' : '' );
			$out[ $key ][ $name ] = rankweb_seo_setting_clean( $type, $v );
		}
	}
	return $out;
}

/**
 * Every option the RankWeb Settings screen saves, as register_setting() arguments. The names and stored shapes are the
 * ones used before (no migration); the default is what the code reads when the option is missing.
 */
function rankweb_seo_registered_settings(): array {
	return array(
		RANKWEB_SEO_SETTINGS          => array(
			'type'              => 'object',
			'description'       => 'RankWeb settings by module: the values that differ from the defaults, and the module switches.',
			'default'           => array(),
			'sanitize_callback' => 'rankweb_seo_settings_sanitize',
			'show_in_rest'      => array(
				'schema' => array(
					'type'                 => 'object',
					'additionalProperties' => array(
						'type'                 => 'object',
						'additionalProperties' => true,
					),
				),
			),
		),
		'rankweb_faq_off_types'       => array(
			'type'              => 'array',
			'description'       => 'Post types and taxonomies without the FAQ box.',
			'default'           => array(),
			'sanitize_callback' => fn( $v ) => array_values( array_unique( array_filter( array_map( 'sanitize_key', (array) $v ) ) ) ),
			'show_in_rest'      => array(
				'schema' => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
			),
		),
		'rankweb_seo_keep_listings'   => array(
			'type'              => 'array',
			'description'       => 'Directory listings kept indexed though they have no contact.',
			'default'           => array(),
			'sanitize_callback' => fn( $v ) => array_values( array_unique( array_filter( array_map( 'absint', (array) $v ) ) ) ),
			'show_in_rest'      => array(
				'schema' => array(
					'type'  => 'array',
					'items' => array( 'type' => 'integer' ),
				),
			),
		),
		'rankweb_default_share_image' => array(
			'type'              => 'integer',
			'description'       => 'The site\'s default share image (attachment ID, 0 for none).',
			'default'           => 0,
			'sanitize_callback' => 'absint',
			'show_in_rest'      => array( 'schema' => array( 'type' => 'integer' ) ),
		),
		RANKWEB_SEO_DELETE_DATA       => array(
			'type'              => 'boolean',
			'description'       => 'Delete RankWeb\'s own data when the plugin is deleted.',
			'default'           => false,
			'sanitize_callback' => fn( $v ) => rest_sanitize_boolean( $v ) ? 1 : 0,
			'show_in_rest'      => array( 'schema' => array( 'type' => 'boolean' ) ),
		),
	);
}

add_action(
	'init',
	function () {
		foreach ( rankweb_seo_registered_settings() as $name => $args ) {
			register_setting( 'rankweb', $name, $args );
		}
	}
);

/** Whether RankWeb's data goes when the plugin is deleted (Modules group). */
function rankweb_seo_delete_data_on(): bool {
	return (bool) get_option( RANKWEB_SEO_DELETE_DATA, 0 );
}

/**
 * Save "Delete this plugin's data when it is deleted". Nothing is written when it is already so.
 *
 * @param bool $on On.
 */
function rankweb_seo_delete_data_save( bool $on ): bool {
	if ( rankweb_seo_delete_data_on() === $on ) {
		return false;
	}
	update_option( RANKWEB_SEO_DELETE_DATA, $on ? 1 : 0, false );
	return true;
}

/**
 * "Reset this section": every registered setting the group shows goes back to its registered default. The listings
 * kept indexed are a hand-made list of listing IDs, not a setting with a default, so they stay.
 *
 * @param string $tab Tab key.
 */
function rankweb_seo_settings_reset( string $tab ): void {
	$defaults = rankweb_seo_registered_settings();
	if ( 'modules' === $tab ) {
		rankweb_seo_settings_save( 'modules', array(), false, array_fill_keys( array_keys( rankweb_seo_modules() ), true ) ); // every module on
		rankweb_seo_delete_data_save( (bool) $defaults[ RANKWEB_SEO_DELETE_DATA ]['default'] );
		return;
	}
	rankweb_seo_settings_save( $tab, array(), true );
	if ( 'schema' === $tab && function_exists( 'rankweb_faq_type_choices' ) && array() !== rankweb_faq_off_types() ) {
		update_option( 'rankweb_faq_off_types', $defaults['rankweb_faq_off_types']['default'], false ); // stored (not deleted), so the one-time move from the old list does not run again
		delete_transient( 'rankweb_faq_index' );
	}
	if ( 'share' === $tab && (int) get_option( 'rankweb_default_share_image', 0 ) !== $defaults['rankweb_default_share_image']['default'] ) {
		update_option( 'rankweb_default_share_image', $defaults['rankweb_default_share_image']['default'] );
	}
}
