<?php
/**
 * Title: Story cards: latest posts (Query Loop)
 * Slug: kits-by-wugweb/story-card-latest
 * Categories: kits-components
 * Description: Three Story cards filled from the newest posts: category, headline, author and avatar come from each post.
 * Keywords: story, posts, cards, query
 * Viewport Width: 1100
 *
 * @package kits-by-wugweb
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!-- wp:query {"queryId":78,"query":{"perPage":3,"pages":0,"offset":0,"postType":"post","order":"desc","orderBy":"date","inherit":false}} -->
<div class="wp-block-query"><!-- wp:post-template {"layout":{"type":"grid","columnCount":3}} -->
<!-- wp:kits/story-card /-->
<!-- /wp:post-template --></div>
<!-- /wp:query -->
