<?php
/**
 * Title: Footer: Animal Writes (blocks)
 * Slug: kits-by-wugweb/footer-blocks
 * Categories: footer
 * Description: The site footer made only of core blocks (columns, lists, social icons, separator) and the Help block: brand and helplines, Explore, Animal Writes, Legal and Trust, and the copyright line.
 * Keywords: footer, links, social, helpline
 * Block Types: core/template-part/footer
 *
 * @package kits-by-wugweb
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!-- wp:group {"align":"full","className":"kit-dark kit-site-footer kit-footer","backgroundColor":"secondary","textColor":"background","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull kit-dark kit-site-footer kit-footer has-background-color has-secondary-background-color has-text-color has-background"><!-- wp:group {"className":"kit-footer-grid","layout":{"type":"default"}} -->
<div class="wp-block-group kit-footer-grid"><!-- wp:group {"className":"kit-footer-brand","layout":{"type":"default"}} -->
<div class="wp-block-group kit-footer-brand"><!-- wp:image {"width":"150px","height":"48px","sizeSlug":"full","linkDestination":"custom","className":"kit-wordmark"} -->
<figure class="wp-block-image size-full is-resized kit-wordmark"><a href="/"><img src="<?php echo esc_url( get_theme_file_uri( 'wordmark-light.svg' ) ); ?>" alt="Animal Writes" style="width:150px;height:48px"/></a></figure>
<!-- /wp:image -->

<!-- wp:paragraph -->
<p>Animal welfare news, laws and practical help across India</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"className":"kit-footer-mail"} -->
<p class="kit-footer-mail"><a href="mailto:contact@animalwrites.in">contact@animalwrites.in</a></p>
<!-- /wp:paragraph -->

<!-- wp:social-links {"openInNewTab":true,"className":"is-style-logos-only kit-socials"} -->
<ul class="wp-block-social-links is-style-logos-only kit-socials"><!-- wp:social-link {"url":"https://www.instagram.com/animal_writes_/","service":"instagram"} /-->

<!-- wp:social-link {"url":"https://www.facebook.com/profile.php?id=61596537146561","service":"facebook"} /-->

<!-- wp:social-link {"url":"https://x.com/animal_writes_","service":"x"} /-->

<!-- wp:social-link {"url":"https://www.threads.com/@animal_writes_","service":"threads"} /-->

<!-- wp:social-link {"url":"https://www.linkedin.com/company/animalwrites/","service":"linkedin"} /--></ul>
<!-- /wp:social-links -->

<!-- wp:group {"tagName":"nav","className":"kit-footer-helprow","layout":{"type":"default"}} -->
<nav class="wp-block-group kit-footer-helprow" id="helplines"><!-- wp:paragraph {"className":"kit-footer-head"} -->
<p class="kit-footer-head">Helplines</p>
<!-- /wp:paragraph -->

<!-- wp:list {"className":"kit-footer-helplines is-style-no-bullets"} -->
<ul class="wp-block-list kit-footer-helplines is-style-no-bullets"><!-- wp:list-item -->
<li><a href="tel:112"><strong class="kit-footer-help-num">112</strong></a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="tel:1962"><strong class="kit-footer-help-num">1962</strong></a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="tel:01292555700"><strong class="kit-footer-help-num">0129-2555700</strong></a></li>
<!-- /wp:list-item --></ul>
<!-- /wp:list -->

<!-- wp:paragraph {"className":"kit-footer-help-more"} -->
<p class="kit-footer-help-more"><a href="/directory/#near-me">Find helplines near you</a></p>
<!-- /wp:paragraph --></nav>
<!-- /wp:group --></div>
<!-- /wp:group -->

<!-- wp:group {"tagName":"nav","className":"kit-footer-col","layout":{"type":"default"}} -->
<nav class="wp-block-group kit-footer-col"><!-- wp:paragraph {"className":"kit-footer-head"} -->
<p class="kit-footer-head">Explore</p>
<!-- /wp:paragraph -->

<!-- wp:details {"showContent":true,"className":"kit-footer-fold"} -->
<details class="wp-block-details kit-footer-fold" open><summary>Explore</summary><!-- wp:group {"layout":{"type":"default"}} -->
<div class="wp-block-group"><!-- wp:list {"className":"kit-footer-list is-style-no-bullets"} -->
<ul class="wp-block-list kit-footer-list is-style-no-bullets"><!-- wp:list-item -->
<li><a href="/directory/">Directory</a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="/news/">News</a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="/resources/">Resources</a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="/library/">Library</a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="/resources/animal-welfare-faqs/">FAQ</a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="/claim/">Claim your listing</a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="/opportunities/">Opportunities<span class="kit-badge kit-badge--beta"><span class="screen-reader-text">, </span>Beta</span></a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="/adoption/">Adoption<span class="kit-badge kit-badge--beta"><span class="screen-reader-text">, </span>Beta</span></a></li>
<!-- /wp:list-item --></ul>
<!-- /wp:list --></div>
<!-- /wp:group --></details>
<!-- /wp:details --></nav>
<!-- /wp:group -->

<!-- wp:group {"tagName":"nav","className":"kit-footer-col","layout":{"type":"default"}} -->
<nav class="wp-block-group kit-footer-col"><!-- wp:paragraph {"className":"kit-footer-head"} -->
<p class="kit-footer-head">Animal Writes</p>
<!-- /wp:paragraph -->

<!-- wp:details {"showContent":true,"className":"kit-footer-fold"} -->
<details class="wp-block-details kit-footer-fold" open><summary>Animal Writes</summary><!-- wp:group {"layout":{"type":"default"}} -->
<div class="wp-block-group"><!-- wp:list {"className":"kit-footer-list is-style-no-bullets"} -->
<ul class="wp-block-list kit-footer-list is-style-no-bullets"><!-- wp:list-item -->
<li><a href="/campaigns/">Campaigns</a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="/about/">About</a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="/press-coverage/">Media &amp; PR</a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="/contact/">Contact</a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="/volunteer/">Register as Volunteer</a></li>
<!-- /wp:list-item --></ul>
<!-- /wp:list --></div>
<!-- /wp:group --></details>
<!-- /wp:details --></nav>
<!-- /wp:group -->

<!-- wp:group {"tagName":"nav","className":"kit-footer-col","layout":{"type":"default"}} -->
<nav class="wp-block-group kit-footer-col"><!-- wp:paragraph {"className":"kit-footer-head"} -->
<p class="kit-footer-head">Legal &amp; Trust</p>
<!-- /wp:paragraph -->

<!-- wp:details {"showContent":true,"className":"kit-footer-fold"} -->
<details class="wp-block-details kit-footer-fold" open><summary>Legal &amp; Trust</summary><!-- wp:group {"layout":{"type":"default"}} -->
<div class="wp-block-group"><!-- wp:list {"className":"kit-footer-list is-style-no-bullets"} -->
<ul class="wp-block-list kit-footer-list is-style-no-bullets"><!-- wp:list-item -->
<li><a href="/editorial-policy/">Editorial Policy</a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="/corrections/">Corrections</a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="/privacy-policy/">Privacy</a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="/terms/">Terms</a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="/disclaimer/">Disclaimer</a></li>
<!-- /wp:list-item --></ul>
<!-- /wp:list --></div>
<!-- /wp:group --></details>
<!-- /wp:details --></nav>
<!-- /wp:group --></div>
<!-- /wp:group -->

<!-- wp:group {"className":"kit-footer-bar","layout":{"type":"default"}} -->
<div class="wp-block-group kit-footer-bar"><!-- wp:paragraph {"className":"kit-footer-copy"} -->
<p class="kit-footer-copy">© 2026 Animal Writes. All rights reserved. Made with <span>♥</span> for India’s animals.</p>
<!-- /wp:paragraph -->

<!-- wp:list {"className":"kit-legal-links is-style-no-bullets"} -->
<ul class="wp-block-list kit-legal-links is-style-no-bullets"><!-- wp:list-item -->
<li><a href="/privacy-policy/">Privacy</a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="/terms/">Terms</a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="/disclaimer/">Disclaimer</a></li>
<!-- /wp:list-item --></ul>
<!-- /wp:list -->

<!-- wp:paragraph {"className":"kit-powered"} -->
<p class="kit-powered">Powered by <a href="https://wugweb.com" rel="noopener"><strong>Wugweb</strong></a></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
