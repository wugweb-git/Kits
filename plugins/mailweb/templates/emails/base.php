<?php
/**
 * The shell every email MailWeb lays out shares: the message in a card, then the sending mailbox's signature and the block a site
 * adds under it. Inline styles only (mail apps ignore a stylesheet); the values come from mailweb_email_style() so a site can change
 * them with the `mailweb_email_style` filter.
 *
 * Variables: $content (message HTML), $signature (HTML or ''), $after (HTML or ''), $head (extra <head> HTML), $style (array).
 *
 * @package mailweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$content   = $content ?? '';
$signature = $signature ?? '';
$after     = $after ?? '';
$head      = $head ?? '';
$style     = $style ?? array();
?>
<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><?php echo $head; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the site's own head markup, filtered. ?></head><body style="margin:0;padding:<?php echo esc_attr( $style['page_padding'] ); ?>;background:<?php echo esc_attr( $style['page_bg'] ); ?>"><div style="max-width:<?php echo esc_attr( $style['width'] ); ?>;margin:0 auto;background:<?php echo esc_attr( $style['card_bg'] ); ?>;padding:<?php echo esc_attr( $style['card_padding'] ); ?>;font:<?php echo esc_attr( $style['font'] ); ?>;color:<?php echo esc_attr( $style['text'] ); ?>"><?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the message HTML, built and filtered by the caller. ?><?php if ( '' !== $signature ) : ?><div class="signature" style="margin-top:<?php echo esc_attr( $style['signature_gap'] ); ?>"><?php echo wp_kses_post( $signature ); ?></div><?php endif; ?><?php echo $after; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the site's after-signature block, filtered. ?></div></body></html>
