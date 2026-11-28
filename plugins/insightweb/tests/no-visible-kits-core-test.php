<?php
/** No string a user can read in insightweb names Kits Core. Usage: php plugins/insightweb/tests/no-visible-kits-core-test.php */
// phpcs:disable -- a command-line test runner.
$argv = array( '', 'insightweb' );
require dirname( __DIR__, 3 ) . '/tools/validate/no-visible-kits-core-test.php';
