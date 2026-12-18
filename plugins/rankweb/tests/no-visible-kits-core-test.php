<?php
/** No string a user can read in rankweb names Kits Core. Usage: php plugins/rankweb/tests/no-visible-kits-core-test.php */
// phpcs:disable -- a command-line test runner.
$argv = array( '', 'rankweb' );
require dirname( __DIR__, 3 ) . '/tools/validate/no-visible-kits-core-test.php';
