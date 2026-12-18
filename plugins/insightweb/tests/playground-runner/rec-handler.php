<?php
// Runner (Playground only): load WordPress, then the handler test one folder up (tests/rec-handler-wp-test.php).
header( 'Content-Type: text/plain; charset=utf-8' );
require '/wordpress/wp-load.php';
require __DIR__ . '/../rec-handler-wp-test.php';
