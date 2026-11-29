<?php
/**
 * Title: FAQ: heading beside questions
 * Slug: kits-by-wugweb/faq-two-column
 * Categories: kits-components
 * Description: A two-column layout: the heading and a contact link on the left, the FAQ block on the right. Stacks on tablet and mobile.
 * Keywords: faq, questions, answers
 * Viewport Width: 1000
 *
 * @package kits-by-wugweb
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!-- wp:columns {"className":"kits-faq-cols"} -->
<div class="wp-block-columns kits-faq-cols"><!-- wp:column {"width":"33%"} -->
<div class="wp-block-column" style="flex-basis:33%"><!-- wp:heading {"level":2} -->
<h2 class="wp-block-heading">Questions?</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>Cannot find your answer? <a href="/contact/">Write to us</a>.</p>
<!-- /wp:paragraph --></div>
<!-- /wp:column -->

<!-- wp:column {"width":"67%"} -->
<div class="wp-block-column" style="flex-basis:67%"><!-- wp:kits/faq {"openFirst":true,"items":"What is Animal Writes? | Animal welfare news, laws and practical help across India.\nHow do I volunteer? | Use the Register as Volunteer page.\nHow do I list my organisation? | Use the Claim your listing page."} /--></div>
<!-- /wp:column --></div>
<!-- /wp:columns -->
