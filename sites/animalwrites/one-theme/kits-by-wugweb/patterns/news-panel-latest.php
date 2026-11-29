<?php
/**
 * Title: News panel: latest stories (Query Loop)
 * Slug: kits-by-wugweb/news-panel-latest
 * Categories: kits-components
 * Description: The News panel block filled from the site's newest News stories: each row reads the story's Source, Date, headline, summary and picture, and links to it.
 * Keywords: news, panel, feed, list, headline
 * Viewport Width: 720
 *
 * @package kits-by-wugweb
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!-- wp:kits/news-panel {"heading":"Latest news","align":"wide"} -->
<!-- wp:query {"queryId":77,"query":{"perPage":3,"pages":0,"offset":0,"postType":"aw_news","order":"desc","orderBy":"date","inherit":false}} -->
<div class="wp-block-query"><!-- wp:post-template -->
<!-- wp:kits/news-row /-->
<!-- /wp:post-template --></div>
<!-- /wp:query -->
<!-- /wp:kits/news-panel -->
