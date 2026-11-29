<?php
/**
 * Title: News panel: rows (Source, Date, headline, summary, picture)
 * Slug: kits-by-wugweb/news-panel
 * Categories: kits-components
 * Description: A white panel with a heading and four round icon buttons, holding News rows you type yourself. Each row is a Source, a Date, a two-line headline, a two-line summary and a rounded picture, with a soft hover; add the dot for an unread story.
 * Keywords: news, panel, feed, list, headline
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
<h2 class="wp-block-heading kits-news-panel__title">Finance</h2>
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
<div class="wp-block-group kits-news-panel__list"><!-- wp:kits/news-row {"source": "Source name", "date": "25 Nov 2026", "title": "Headline of the first story runs to two lines at most", "excerpt": "A short summary of the story, cut to two lines so every row has the same rhythm.", "imageUrl": "", "linkUrl": "#"} /-->

<!-- wp:kits/news-row {"source": "Source name", "date": "25 Nov 2026", "title": "Headline of the second story", "excerpt": "A short summary of the story, cut to two lines so every row has the same rhythm.", "imageUrl": "", "linkUrl": "#"} /-->

<!-- wp:kits/news-row {"source": "Source name", "date": "24 Nov 2026", "title": "Headline of the third story, with the unread dot", "excerpt": "A short summary of the story, cut to two lines so every row has the same rhythm.", "imageUrl": "", "linkUrl": "#", "unread": true} /--></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
