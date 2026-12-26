<?php
    # File: admin.js.php
    # Sends <includes/admin.js> with the page's values first, for admin themes that still link this file.
    # Deprecated: admin pages link admin.js and includes/hooks.js.php instead. Removed in Chyrp 2.24.
    define('JAVASCRIPT', true);
    require_once 'common.php';
    header('Content-Type: application/x-javascript');

    $action = (isset($_GET['action']) and is_string($_GET['action'])) ? $_GET['action'] : '' ;

    echo 'window.ChyrpData = '.Theme::script_json(Theme::current()->script_data($action, 'admin')).";\n";
    echo "if (window.Chyrp)\n    Chyrp.data = window.ChyrpData\n\n";
    readfile(INCLUDES_DIR.'/admin.js');

    Theme::print_hooked_scripts(Theme::hooked_scripts('admin'));
