<?php
/** Runs PHP from standard input inside the test site and prints its return value as JSON. */
$_SERVER['HTTP_HOST'] = 'localhost';
require rtrim($argv[1], '/') . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';
wp_set_current_user(1);
$ids = get_option('afa_test_ids');
echo "\n" . wp_json_encode(eval(stream_get_contents(STDIN)));
