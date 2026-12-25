<?php
    # File: hooks.js.php
    # Prints what modules print for the deprecated triggers in <Theme::SCRIPT_TRIGGERS>.
    # Pages link it after core's scripts, only when a module responds to one of them.
    define('JAVASCRIPT', true);
    require_once 'common.php';
    header('Content-Type: application/x-javascript');

    $area = (isset($_GET['area']) and $_GET['area'] === 'admin') ? 'admin' : 'site' ;

    foreach (Theme::hooked_scripts($area) as $name) {
        echo "\n";
        Trigger::current()->call($name);
    }
