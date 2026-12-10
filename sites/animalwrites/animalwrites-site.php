<?php
/**
 * Plugin Name: Animal Writes site layer
 * Description: Everything that belongs only to Animal Writes and not to the Kits plugins (wording, India data, the site's settings), loaded through the plugins' own filters.
 *
 * One must-use loader for the seven site layers. Deploy: copy this file to wp-content/mu-plugins/animalwrites-site.php
 * and each layer folder (sites/animalwrites/<name>/, without tests/) to wp-content/mu-plugins/animalwrites-site/<name>/.
 * The order is the one the seven separate loaders had (WordPress loads mu-plugins by file name).
 *
 * @package animalwrites-site
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

foreach (
	array(
		'directoryweb/site.php',
		'insightweb/site.php',
		'kits-core/kits-core-site.php',
		'mailweb/site.php',
		'planweb/site.php',
		'rankweb/site.php',
		'sourceweb/site.php',
	) as $animalwrites_site_layer
) {
	require __DIR__ . '/animalwrites-site/' . $animalwrites_site_layer; // a missing layer fails loudly, as before
}
unset( $animalwrites_site_layer );
