<?php
/**
 * Title: Theme Toggle
 * Slug: kits-by-wugweb/theme-toggle
 * Categories: kits-components
 * Block Types: core/group
 * Description: Accessible Day/Night theme toggle button component for header or navigation.
 * Keywords: theme, dark mode, toggle, light, dark
 *
 * @package kits-by-wugweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!-- wp:group {"className":"kit-theme-toggle-wrap","layout":{"type":"flex","flexWrap":"nowrap"}} -->
<div class="wp-block-group kit-theme-toggle-wrap">
<!-- wp:buttons -->
<div class="wp-block-buttons"><!-- wp:button {"className":"kit-theme-toggle is-style-fill"} -->
<div class="wp-block-button kit-theme-toggle"><a class="wp-block-button__link wp-element-button" href="#theme" role="button" aria-pressed="false" aria-label="Toggle dark or light theme">◐</a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons -->
</div>
<!-- /wp:group -->
