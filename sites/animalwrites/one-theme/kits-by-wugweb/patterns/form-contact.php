<?php
/**
 * Title: Form: contact
 * Slug: kits-by-wugweb/form-contact
 * Categories: kits-components
 * Description: A contact form made of Field blocks (label + input) and a Button. Set the form action in your forms plugin, or wrap it in the plugin's form block.
 * Keywords: form, contact, input, label, field
 * Viewport Width: 800
 *
 * @package kits-by-wugweb
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!-- wp:group {"className":"kits-form","layout":{"type":"constrained","contentSize":"640px"}} -->
<div class="wp-block-group kits-form"><!-- wp:heading {"level":2} -->
<h2 class="wp-block-heading">Write to us</h2>
<!-- /wp:heading -->

<!-- wp:kits/field {"label":"Your name","name":"name","required":true} /-->

<!-- wp:kits/field {"label":"Email","name":"email","type":"email","required":true} /-->

<!-- wp:kits/field {"label":"Phone","name":"phone","type":"tel"} /-->

<!-- wp:kits/field {"label":"Topic","name":"topic","type":"select","options":"General\nReport cruelty\nVolunteer\nDonate"} /-->

<!-- wp:kits/field {"label":"Message","name":"message","type":"textarea","required":true} /-->

<!-- wp:buttons -->
<div class="wp-block-buttons"><!-- wp:button -->
<div class="wp-block-button"><a class="wp-block-button__link wp-element-button">Send</a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
<!-- /wp:group -->
