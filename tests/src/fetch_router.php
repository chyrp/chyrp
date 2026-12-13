<?php

/*
 * Router for the PHP built-in server that FetchUrlTest starts: /missing
 * answers 404, everything else 200, each with an X-Chyrp-Test header.
 */

if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) == '/missing') {
    http_response_code(404);
    header('X-Chyrp-Test: missing');
    echo 'gone';
    return true;
}

header('X-Chyrp-Test: found');
echo 'hello';
return true;
