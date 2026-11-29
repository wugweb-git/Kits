<?php
/**
 * Title: News panel: rows (Source, Date, headline, summary, picture)
 * Slug: kits-by-wugweb/news-panel
 * Categories: kits-components
 * Description: The News panel block holding three News rows you type yourself, each with Source, Date, a two-line headline, a two-line summary and a picture (placeholder pictures; replace them). The third row shows the unread dot.
 * Keywords: news, panel, feed, list, headline
 * Viewport Width: 720
 *
 * @package kits-by-wugweb
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!-- wp:kits/news-panel {"heading":"Finance","align":"wide"} -->
<!-- wp:kits/news-row {"source": "Source", "date": "25 Nov 2026", "title": "Headline of the first story runs to two lines at most", "excerpt": "A short summary of the story, cut to two lines so every row has the same rhythm.", "imageUrl": "<?php echo esc_url( get_theme_file_uri( 'blocks/news-row/img/ph-1.svg' ) ); ?>", "linkUrl": "#"} /-->

<!-- wp:kits/news-row {"source": "Source", "date": "25 Nov 2026", "title": "Headline of the second story, a little shorter", "excerpt": "A short summary of the story, cut to two lines so every row has the same rhythm.", "imageUrl": "<?php echo esc_url( get_theme_file_uri( 'blocks/news-row/img/ph-2.svg' ) ); ?>", "linkUrl": "#"} /-->

<!-- wp:kits/news-row {"source": "Source", "date": "24 Nov 2026", "title": "Headline of the third story, with the unread dot", "excerpt": "A short summary of the story, cut to two lines so every row has the same rhythm.", "imageUrl": "<?php echo esc_url( get_theme_file_uri( 'blocks/news-row/img/ph-3.svg' ) ); ?>", "linkUrl": "#", "unread": true} /-->
<!-- /wp:kits/news-panel -->
