<?php
/**
 * Title: News panel: latest stories (Query Loop)
 * Slug: kits-by-wugweb/news-panel-latest
 * Categories: kits-components
 * Description: The same panel filled from the site's newest News stories: each row reads the story's Source, Date, headline, summary and picture, and links to it.
 * Keywords: news, latest, query, feed
 * Viewport Width: 720
 *
 * @package kits-by-wugweb
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!-- wp:group {"className":"kits-news-panel","layout":{"type":"constrained","contentSize":"560px"}} -->
<div class="wp-block-group kits-news-panel"><!-- wp:group {"className":"kits-news-panel__head","layout":{"type":"flex","flexWrap":"nowrap","justifyContent":"space-between"}} -->
<div class="wp-block-group kits-news-panel__head"><!-- wp:heading {"className":"kits-news-panel__title"} -->
<h2 class="wp-block-heading kits-news-panel__title">Latest news</h2>
<!-- /wp:heading -->

<!-- wp:buttons {"className":"kits-news-panel__actions","layout":{"type":"flex","flexWrap":"nowrap"}} -->
<div class="wp-block-buttons kits-news-panel__actions"><!-- wp:button {"className":"kits-news-panel__btn kits-news-panel__btn--list"} -->
<div class="wp-block-button kits-news-panel__btn kits-news-panel__btn--list"><a class="wp-block-button__link wp-element-button" href="#" aria-label="Compact view">Compact view</a></div>
<!-- /wp:button -->

<!-- wp:button {"className":"kits-news-panel__btn kits-news-panel__btn--refresh"} -->
<div class="wp-block-button kits-news-panel__btn kits-news-panel__btn--refresh"><a class="wp-block-button__link wp-element-button" href="#" aria-label="Refresh">Refresh</a></div>
<!-- /wp:button -->

<!-- wp:button {"className":"kits-news-panel__btn kits-news-panel__btn--target"} -->
<div class="wp-block-button kits-news-panel__btn kits-news-panel__btn--target"><a class="wp-block-button__link wp-element-button" href="#" aria-label="Focus">Focus</a></div>
<!-- /wp:button -->

<!-- wp:button {"className":"kits-news-panel__btn kits-news-panel__btn--check"} -->
<div class="wp-block-button kits-news-panel__btn kits-news-panel__btn--check"><a class="wp-block-button__link wp-element-button" href="#" aria-label="Mark all as read">Mark all as read</a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
<!-- /wp:group -->

<!-- wp:group {"className":"kits-news-panel__list","layout":{"type":"default"}} -->
<div class="wp-block-group kits-news-panel__list"><!-- wp:query {"queryId":77,"query":{"perPage":3,"pages":0,"offset":0,"postType":"aw_news","order":"desc","orderBy":"date","inherit":false}} -->
<div class="wp-block-query"><!-- wp:post-template -->
<!-- wp:kits/news-row /-->
<!-- /wp:post-template --></div>
<!-- /wp:query --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
