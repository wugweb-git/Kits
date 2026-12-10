<?php
/**
 * Title: Card slider: latest posts
 * Slug: kits-by-wugweb/card-slider-latest
 * Categories: kits-components
 * Description: Light slider filled from the newest posts: each slide is an Industry card with picture and title.
 * Keywords: slider, posts, latest, query
 * Viewport Width: 1200
 *
 * @package kits-by-wugweb
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!-- wp:kits/card-slider {"heading":"Latest stories","dark":false} -->
<!-- wp:query {"queryId":79,"query":{"perPage":6,"pages":0,"offset":0,"postType":"post","order":"desc","orderBy":"date","inherit":false}} -->
<div class="wp-block-query"><!-- wp:post-template -->
<!-- wp:kits/industry-card {"tone":"image"} /-->
<!-- /wp:post-template --></div>
<!-- /wp:query -->
<!-- /wp:kits/card-slider -->
