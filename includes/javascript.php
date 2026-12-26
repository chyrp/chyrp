<?php
    # File: javascript.php
    # Sends <includes/javascript.js> with the page's values first, for pages that still link this file.
    # Deprecated: pages link javascript.js and includes/hooks.js.php instead. Removed in Chyrp 2.24.
    define('JAVASCRIPT', true);
    require_once 'common.php';
    header('Content-Type: application/x-javascript');

    $action = (isset($_GET['action']) and is_string($_GET['action'])) ? $_GET['action'] : '' ;

    echo 'window.ChyrpData = '.Theme::script_json(Theme::current()->script_data($action)).";\n";
    echo "if (window.Chyrp)\n    Chyrp.data = window.ChyrpData\n\n";
    readfile(INCLUDES_DIR.'/javascript.js');

    $core = array('javascript', 'ajax_post_edit_form_javascript');
    Theme::print_hooked_scripts(array_intersect(Theme::hooked_scripts('site'), $core));
