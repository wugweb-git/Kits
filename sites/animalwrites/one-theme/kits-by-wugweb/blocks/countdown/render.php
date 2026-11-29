<?php
/**
 * Countdown. @package kits-by-wugweb
 * @var array $attributes
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$t = strtotime( (string) ( $attributes['date'] ?? '' ) . ' 23:59:59' );
if ( ! $t ) {
	return ( is_admin() || defined( 'REST_REQUEST' ) ) ? '<p style="opacity:.6">Countdown: set a date in the block settings.</p>' : '';
}
$days = (int) floor( ( $t - current_time( 'timestamp' ) ) / DAY_IN_SECONDS ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp
$line = $days >= 0 ? sprintf( '<strong class="kits-countdown__n">%s</strong> <span>%s</span>', esc_html( number_format_i18n( $days + 1 ) ), esc_html( (string) $attributes['label'] ) ) : '<span>' . esc_html( (string) $attributes['pastLabel'] ) . '</span>';
printf( '<p %s><time datetime="%s">%s</time></p>', get_block_wrapper_attributes( array( 'class' => 'kits-countdown' ) ), esc_attr( gmdate( 'Y-m-d', $t ) ), $line ); // phpcs:ignore WordPress.Security.EscapeOutput
