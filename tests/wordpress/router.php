<?php
/** Pretty permalinks for PHP's built-in server. Test use only. */
$path = $_SERVER['DOCUMENT_ROOT'] . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$script = '/index.php';

if (is_dir($path) && rtrim($path, '/') !== rtrim($_SERVER['DOCUMENT_ROOT'], '/') && is_file(rtrim($path, '/') . '/index.php')) {
    if (! str_ends_with($path, '/')) {
        header('Location: ' . $_SERVER['REQUEST_URI'] . '/');
        exit;
    }
    $script = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) . 'index.php';
} elseif (is_file($path)) {
    return false;
}

$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = $script;
chdir(dirname($_SERVER['DOCUMENT_ROOT'] . $script));
require $_SERVER['DOCUMENT_ROOT'] . $script;
