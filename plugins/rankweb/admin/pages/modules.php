<?php
/**
 * The Modules tab (admin.php?page=rankweb-modules): one switch per module, saved through the Settings form
 * (sections/settings/form.php).
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The Modules tab: the module switches. */
function rankweb_page_modules(): void {
	rankweb_section_settings_form( true );
}
