<?php
    # Constant: USE_ZLIB
    # Use zlib to provide GZIP compression
    define('USE_ZLIB', false);

    $valid_files = "jquery.js plugins.js tiptap/editor.min.js flexnav/jquery.flexnav.min.js";
    if (!isset($_GET['file']) or !is_string($_GET['file']) or
        (!in_array($_GET['file'], explode(" ", $valid_files)) and !preg_match('/^\/themes\/.+\.js$/D', $_GET['file'])))
        exit("Access Denied.");

    if (substr_count($_GET['file'], '..') > 0 or strpos($_GET['file'], "\0") !== false)
        exit("GTFO.");

    # Constant: MAIN_DIR
    # Absolute path to the Chyrp root
    define('MAIN_DIR', dirname(__DIR__, 2));

    $file = (strpos($_GET['file'], '/themes/') === 0) ? MAIN_DIR.$_GET['file'] : $_GET['file'];
    $modified = (is_file($file) and pathinfo((string) realpath($file), PATHINFO_EXTENSION) == 'js') ? filemtime($file) : false;

    if ($modified) {
        header('Last-Modified: '.gmdate('D, d M Y H:i:s', $modified).' GMT');

        if (isset($_SERVER['HTTP_IF_MODIFIED_SINCE']) and strtotime($_SERVER['HTTP_IF_MODIFIED_SINCE']) === $modified) {
            http_response_code(304);
            exit;
        }
    }

    if (extension_loaded('zlib') and USE_ZLIB and !ini_get("zlib.output_compression")) {
        ob_start("ob_gzhandler");
        header("Content-Encoding: gzip");
    } else
        ob_start();

    header("Content-Type: application/x-javascript");

    if ($modified)
        readfile($file);
    else
        echo "alert('File not found: ".addslashes($_GET['file'])."')";

    ob_end_flush();
