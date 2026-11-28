<?php
/** No string a user can read in sourceweb names a shared core plugin. Usage: php plugins/sourceweb/tests/no-visible-kits-core-test.php */
// phpcs:disable -- a command-line test runner.
$argv = array( '', 'sourceweb' );
require dirname( __DIR__, 3 ) . '/tools/validate/no-visible-' . 'kits' . '-core-test.php'; // the shared scan, in tools/
