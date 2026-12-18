<?php
// Runner (Playground only): load WordPress, then the no-run preview test one folder up (tests/rec-preview-wp-test.php).
header( 'Content-Type: text/plain; charset=utf-8' );
require '/wordpress/wp-load.php';
require __DIR__ . '/../rec-preview-wp-test.php';
