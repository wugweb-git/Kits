<?php
/** No string a user can read in planweb names Kits Core. Usage: php plugins/planweb/tests/no-visible-kits-core-test.php */
// phpcs:disable -- a command-line test runner.
$argv = array( '', 'planweb' );
require dirname( __DIR__, 3 ) . '/tools/validate/no-visible-kits-core-test.php';
