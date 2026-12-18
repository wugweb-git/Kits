<?php
/** No string a user can read in directoryweb names Kits Core. Usage: php plugins/directoryweb/tests/no-visible-kits-core-test.php */
// phpcs:disable -- a command-line test runner.
$argv = array( '', 'directoryweb' );
require dirname( __DIR__, 3 ) . '/tools/validate/no-visible-kits-core-test.php';
