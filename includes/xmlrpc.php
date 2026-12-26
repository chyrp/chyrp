<?php
    /**
     * File: XML-RPC
     * Extensible XML-RPC interface for remotely controlling your Chyrp install.
     *
     * See Also:
     *     <XMLRPC>
     */

    define('XML_RPC', true);
    require_once 'common.php';
    $_POST = array();
    if (!defined('XML_RPC_FEATHER')) define('XML_RPC_FEATHER', 'text');

    # Use the Main controller for any Route calls.
    Route::current(MainController::current());

    $server = new XMLRPC();
