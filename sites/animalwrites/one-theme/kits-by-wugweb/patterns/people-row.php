<?php
/**
 * Title: People and the law row
 * Slug: animal-writes/people-row
 * Categories: animal-writes
 * Description: Home row, fourth block from the top (owner, 27 Nov 2026; one designed block 28 Nov 2026): the newest profile as a photo tile on the left, the four law tiles (Acts and Rules, Court orders and judgments, Circulars and notices, Letters and templates) as a 2 by 2 on the right with no heading of their own. One column on phones (profile first), side by side from 1200. Prints nothing until a profile is published; until then the four tiles stay under The law, in plain words (patterns/animal-law.php).
 * Inserter: no
 *
 * @package kits-by-wugweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'tag' => 'profile', 'posts_per_page' => 1, 'fields' => 'ids', 'no_found_rows' => true ) ) ) {
	return; // no published profile yet: the row is not shown
}
?>
<!-- wp:group {"tagName":"section","metadata":{"name":"People and the law"},"align":"full","className":"is-style-kits-section kit-section kit-ed-people","layout":{"type":"constrained","contentSize":"1200px"}} -->
<section class="wp-block-group alignfull is-style-kits-section kit-section kit-ed-people"><!-- wp:columns {"className":"kit-people-bento"} -->
<div class="wp-block-columns kit-people-bento"><!-- wp:column {"width":"50%"} -->
<div class="wp-block-column" style="flex-basis:50%"><!-- wp:query {"queryId":41,"query":{"perPage":1,"pages":0,"offset":0,"postType":"post","order":"desc","orderBy":"date","inherit":false,"taxQuery":{"post_tag":[<?php $t = get_term_by( 'slug', 'profile', 'post_tag' ); echo (int) ( $t ? $t->term_id : 0 ); ?>]}}} -->
<div class="wp-block-query"><!-- wp:post-template -->
<!-- wp:group {"className":"kit-pb kit-pb--photo","layout":{"type":"default"}} -->
<div class="wp-block-group kit-pb kit-pb--photo"><!-- wp:post-featured-image {"aspectRatio":"auto","className":"kit-pb-bg"} /-->

<!-- wp:paragraph {"className":"kit-pb-label"} -->
<p class="kit-pb-label">People who make a difference</p>
<!-- /wp:paragraph -->

<!-- wp:post-title {"level":3,"isLink":true,"className":"kit-pb-name"} /-->

<!-- wp:post-excerpt {"excerptLength":18,"className":"kit-pb-role"} /-->

<!-- wp:read-more {"content":"Read the story","className":"kit-pb-cta"} /--></div>
<!-- /wp:group -->
<!-- /wp:post-template --></div>
<!-- /wp:query --></div>
<!-- /wp:column -->

<!-- wp:column {"width":"50%"} -->
<div class="wp-block-column" style="flex-basis:50%"><!-- wp:group {"className":"kit-pb-tiles","layout":{"type":"grid","columnCount":2}} -->
<div class="wp-block-group kit-pb-tiles"><!-- wp:group {"className":"kit-pb kit-pb--ink kit-pb--legal","layout":{"type":"default"}} -->
<div class="wp-block-group kit-pb kit-pb--ink kit-pb--legal"><!-- wp:heading {"level":3} -->
<h3 class="wp-block-heading"><a href="/library/?tag=act,rule">Acts and Rules</a></h3>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>The law in full, from the official text.</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:group {"className":"kit-pb kit-pb--white kit-pb--research","layout":{"type":"default"}} -->
<div class="wp-block-group kit-pb kit-pb--white kit-pb--research"><!-- wp:heading {"level":3} -->
<h3 class="wp-block-heading"><a href="/library/?tag=judgment">Court orders and judgments</a></h3>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>What the courts have ordered, summarised.</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:group {"className":"kit-pb kit-pb--white kit-pb--file","layout":{"type":"default"}} -->
<div class="wp-block-group kit-pb kit-pb--white kit-pb--file"><!-- wp:heading {"level":3} -->
<h3 class="wp-block-heading"><a href="/library/?tag=circular">Circulars and notices</a></h3>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>From the Animal Welfare Board and government departments.</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:group {"className":"kit-pb kit-pb--grey kit-pb--mail","layout":{"type":"default"}} -->
<div class="wp-block-group kit-pb kit-pb--grey kit-pb--mail"><!-- wp:heading {"level":3} -->
<h3 class="wp-block-heading"><a href="/library/?tag=template">Letters and templates</a></h3>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>Letters you can send today.</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group --></div>
<!-- /wp:group --></div>
<!-- /wp:column --></div>
<!-- /wp:columns --></section>
<!-- /wp:group -->
