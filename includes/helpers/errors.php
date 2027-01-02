<?php
    /**
     * File: Helpers: Errors
     * Error pages and error handling.
     */

    /**
     * Function: unreadable_config
     * Says that the settings file can't be read, and stops. It needs no settings, theme or translation.
     * From the command line it says so on stderr and exits with status 1.
     */
    function unreadable_config() {
        if (defined('COMMAND_LINE') and COMMAND_LINE) {
            fwrite(STDERR, "Chyrp can't read its settings. The file includes/config.yaml.php is empty or damaged.\n");
            exit(1);
        }

        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        exit("Chyrp can't read its settings.\n\n".
             "The file includes/config.yaml.php is empty or damaged. Correct it, or put back a copy from your backup.\n");
    }

    /**
     * Function: error
     * Shows an error message. From the command line it prints the message as text on stderr and exits with status 1.
     *
     * Parameters:
     *     $title - The title for the error dialog.
     *     $body - The message for the error dialog.
     *     $backtrace - The trace of the error.
     *     $status - Optional. The HTTP status to send, unless output has started.
     *               Default: an error status already set, or 500.
     */
    function error($title, $body, $backtrace = array(), $status = null) {
        if (defined('COMMAND_LINE') and COMMAND_LINE) {
            fwrite(STDERR, trim(plain_text($title.': '.$body))."\n");
            exit(1);
        }

        $current = http_response_code();

        if (!isset($status))
            $status = ($current >= 400) ? $current : 500;

        if (!headers_sent())
            http_response_code($status);

        # Sanitize input
        $title = fix($title);
        $body = sanitize_html($body);

        if (defined('MAIN_DIR') and !empty($backtrace))
            foreach ($backtrace as $index => &$trace) {
                if (!isset($trace["file"]) or !isset($trace["line"])) {
                    unset($backtrace[$index]);
                } else {
                    $trace["line"] = fix($trace["line"]);
                    $trace["file"] = fix(str_replace(MAIN_DIR."/", "", $trace["file"]));
                }
                # $trace["file"] = isset($trace["file"]) ?
                #                       :
                #                      (isset($trace["function"]) ?
                #                          (isset($trace["class"]) ?
                #                              $trace["class"].$trace["type"] :
                #                              "").$trace["function"] :
                #                          "[internal]");
            }

        # Clear all output sent before this error.
        if (($buffer = ob_get_contents()) !== false) {
            clear_output();
        } elseif (!UPGRADING) {
            # If output buffering is not started, assume this
            # is sent from the Session class or somewhere deep.
            error_log($title.": ".$body);

            foreach ($backtrace as $index => $trace)
                error_log("    ".($index + 1).": "._f("%s on line %d", array($trace["file"], $trace["line"])));

            exit;
        }

        if (TESTER)
            exit("ERROR: ".$body);

        # Display the error.
        if (defined('THEME_DIR') and !ADMIN and class_exists('Theme', false) and class_exists('Route', false) and
            Theme::current()->file_exists('pages/error'))
            MainController::current()->display("pages/error",
                                               array("title" => $title,
                                                     "body" => $body,
                                                     "backtrace" => $backtrace));
        else
            require INCLUDES_DIR.'/pages/error.php';

        if ($buffer !== false)
            ob_end_flush();

        exit;
    }

    /**
     * Function: database_error
     * Logs a database error and shows an error page with its details only when debugging is on.
     * If the error page causes another database error, it's replaced by a line of text.
     *
     * Parameters:
     *     $message - The database's message.
     *     $details - Optional. More about the error, as HTML: the query, its values and the trace.
     */
    function database_error($message, $details = '') {
        static $shown = false;

        $text = __('The database couldn\'t answer this request. The details are in the server\'s error log.');
        error_log('Chyrp database error: '.preg_replace('/[\s[:cntrl:]]+/', ' ', $message.' ('.($_SERVER['REQUEST_URI'] ?? '').')'));

        if ($shown) {
            clear_output();
            exit($text);
        }

        $shown = true;
        error(__('Database Error'), (defined('DEBUG') and DEBUG) ? $message.$details : $text);
    }

    /**
     * Function: uncaught_exception
     * Logs an exception that nothing caught and shows an error page, with its details only when debugging is on.
     * If the error page causes another one, it's replaced by a line of text.
     *
     * Parameters:
     *     $exception - The exception.
     */
    function uncaught_exception($exception) {
        static $shown = false;

        $text = __('Chyrp couldn\'t answer this request. The details are in the server\'s error log.');
        $details = get_class($exception).': '.$exception->getMessage();
        error_log('Chyrp uncaught exception: '.
                  preg_replace('/[\s[:cntrl:]]+/', ' ', $details.' in '.$exception->getFile().' on line '.$exception->getLine().
                                                       ' ('.($_SERVER['REQUEST_URI'] ?? '').')'));

        if (!$shown)
            try {
                $shown = true;
                error(__('Error'),
                      (defined('DEBUG') and DEBUG) ? fix($details) : $text,
                      (defined('DEBUG') and DEBUG) ? array_merge(array(exception_origin($exception)), $exception->getTrace()) : array(),
                      500);
            } catch (Throwable $another) {
                return uncaught_exception($another);
            }

        clear_output();
        exit($text);
    }

    /**
     * Function: clear_output
     * Removes all output that hasn't been sent yet, and starts output buffering again.
     */
    function clear_output() {
        while (ob_get_level() and ob_end_clean());

        # Since the header might already be set to gzip, compress the new output too.
        if (extension_loaded('zlib') and !ini_get('zlib.output_compression') and
            isset($_SERVER['HTTP_ACCEPT_ENCODING']) and
            substr_count($_SERVER['HTTP_ACCEPT_ENCODING'], 'gzip') and
            USE_ZLIB) {
            ob_start('ob_gzhandler');
            header('Content-Encoding: gzip');
        } else
            ob_start();
    }

    /**
     * Function: error_panicker
     * Exits and states where the error occurred.
     *
     * Parameters:
     *     $errno - The level of the error.
     *     $message - The error message.
     *     $file - The file the error occurred in.
     *     $line - The line the error occurred on.
     */
    function error_panicker($errno, $message, $file, $line) {
        if (!(error_reporting() & $errno))
            return; # Suppressed or not reported.

        exit("ERROR: ".$errno." ".$message." (".$file." on line ".$line.")");
    }

    /**
     * Function: exception_origin
     * Returns the file and line an exception is about, as a step for <error>'s backtrace.
     * Template syntax errors give the template's; others, where they were thrown.
     *
     * Parameters:
     *     $exception - The exception.
     */
    function exception_origin($exception) {
        return array('file' => $exception->filename ?? $exception->getFile(),
                     'line' => $exception->lineno ?? $exception->getLine());
    }

    /**
     * Function: show_403
     * Shows an error message with a 403 HTTP header.
     *
     * Parameters:
     *     $title - The title for the error dialog.
     *     $body - The message for the error dialog.
     */
    function show_403($title, $body) {
        error($title, $body, array(), 403);
    }

    /**
     * Function: show_404
     * Shows a 404 error message and immediately exits. The page is the site's, also when another controller
     * than <MainController> had the request, so its links don't get that controller's base.
     */
     function show_404() {
        http_response_code(404);

        if (!defined('CHYRP_VERSION'))
            exit("404 Not Found");

        $theme = Theme::current();
        $main = MainController::current();
        $main->feed = false;

        Trigger::current()->call("not_found");

        if (!ADMIN and Route::current($main)->controller !== $main) {
            $route = Route::current();
            $route->set_controller($main);
            $route->action = explode('?', $route->arg[0], 2)[0];
        }

        if (ob_get_level())
            clear_output();

        if (!ADMIN and $theme->file_exists('pages/404'))
            $main->display("pages/404", array(), "404");
        else
            error(__('404 Not Found'), __('The requested page could not be located.'), array(), 404);

        exit;
    }

    /**
     * Function: deprecated
     * Returns a warning if a deprecated function has been used.
     *
     * Parameters:
     *     $trace - The backtrace of the call. Not used.
     *     $f - The function that was called.
     *     $v - Chyrp version that deprecated the function.
     *     $r - Optional. The function that should have been called.
     */
    function deprecated($trace, $f, $v, $r = null) {
        if (!logged_in())
            return;

        error_reporting(E_ALL);
        ini_set("display_errors", 1);

        if (DEBUG) {
    		if (!is_null($r))
    			trigger_error(_f("%s is <strong>deprecated</strong> since version %s! Use %s instead.", array($f, $v, $r)));
    		else
    			trigger_error(_f("%s is <strong>deprecated</strong> since version %s.", $f, $v));
        }

        error_reporting(E_ALL);
        ini_set("display_errors", 0);
    }
