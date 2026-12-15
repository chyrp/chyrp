<?php
    /**
     * File: Helpers
     * Various functions used throughout Chyrp's code.
     */

    # Integer: $time_start
    # Times Chyrp.
    $time_start = 0;

    # Array: $l10n
    # Stores loaded gettext domains.
    $l10n = array();

    /**
     * Function: session
     * Begins Chyrp's custom session storage whatnots.
     */
    function session() {
        session_set_save_handler(new Session, true);
        session_start();
    }

    /**
     * Function: error
     * Shows an error message.
     *
     * Parameters:
     *     $title - The title for the error dialog.
     *     $body - The message for the error dialog.
     *     $backtrace - The trace of the error.
     */
    function error($title, $body, $backtrace = array()) {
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
            ob_end_clean();

            # Since the header might already be set to gzip, start output buffering again.
            if (extension_loaded("zlib") and !ini_get("zlib.output_compression") and
                isset($_SERVER['HTTP_ACCEPT_ENCODING']) and
                substr_count($_SERVER['HTTP_ACCEPT_ENCODING'], "gzip") and
                USE_ZLIB) {
                ob_start("ob_gzhandler");
                header("Content-Encoding: gzip");
            } else
                ob_start();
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
        if (defined('THEME_DIR') and class_exists("Theme") and Theme::current()->file_exists("pages/error"))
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
     * Function: error_panicker
     * Exits and states where the error occurred.
     */
    function error_panicker($errno, $message, $file, $line) {
        if (!(error_reporting() & $errno))
            return; # Suppressed or not reported.

        exit("ERROR: ".$errno." ".$message." (".$file." on line ".$line.")");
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
        http_response_code(403);
        error($title, $body);
    }

    /**
     * Function: show_404
     * Shows a 404 error message and immediately exits.
     *
     * Parameters:
     *     $scope - An array of values to extract into the scope.
     */
     function show_404() {
        header("HTTP/1.1 404 Not Found");

        if (!defined('CHYRP_VERSION'))
            exit("404 Not Found");

        $theme = Theme::current();
        $main = MainController::current();

        Trigger::current()->call("not_found");

        if ($theme->file_exists("pages/404"))
            $main->display("pages/404", array(), "404");
        else
            error(__("404 Not Found"), __("The requested page could not be located."));

        exit;
    }

    /**
     * Function: deprecated
     * Returns a warning if a deprecated function has been used.
     *
     * Parameters:
     *     $f The function that was called
     *     $v Chyrp version that deprecated the function
     *     $r Optional. The function that should have been called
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

    /**
     * Function: logged_in
     * Returns whether or not they are logged in by returning the <Visitor.$id> (which defaults to 0).
     */
    function logged_in() {
        return (class_exists("Visitor") and isset(Visitor::current()->id) and Visitor::current()->id != 0);
    }

    /**
     * Function: emote
     * Converts emoticon symbols to the correct Unicode counterpart.
     *
     * Parameters:
     *     $text - The body of the post/page to parse.
     */
    function emote($text) {
        if (strpos($_SERVER['HTTP_USER_AGENT'], 'Chrome') !== false)
            return $text; # User agent is Google Chrome

        $emoji = array(
            ':angry:' => '&#x1f620;',
            ':blush:' => '&#x1f633;',
            ':bored:' => '&#x1f629;',
            'B)'      => '&#x1f60e;',
            '8)'      => '&#x1f60e;',
            ':\'('    => '&#x1f622;',
            ':cry:'   => '&#x1f622;',
            ':3'      => '&#x1f638;',
            '^_^'     => '&#x1f601;',
            'x_x'     => '&#x1f635;',
            '>:-)'    => '&#x1f608;',
            'o:-)'    => '&#x1f607;',
            ':-*'     => '&#x1f618;',
            ':-|'     => '&#x1f611;',
            ':-\\'    => '&#x1f615;',
            ':-/'     => '&#x1f615;',
            ':-s'     => '&#x1f616;',
            ':-D'     => '&#x1f603;',
            ':D'      => '&#x1f603;',
            '=D'      => '&#x1f603;',
            '<3'      => '&#x1f60d;',
            ':love:'  => '&#x1f60d;',
            ':P'      => '&#x1f61b;',
            ':-P'     => '&#x1f61b;',
            ':p'      => '&#x1f61b;',
            ':-p'     => '&#x1f61b;',
            ':ooo:'   => '&#x1f62e;',
            ':-('     => '&#x1f61f;',
            ':('      => '&#x1f61f;',
            '=('      => '&#x1f61f;',
            ':('      => '&#x1f61f;',
            ':O'      => '&#x1f632;',
            ':-O'     => '&#x1f632;',
            ':)'      => '&#x1f600;',
            ':-)'     => '&#x1f600;',
            '=)'      => '&#x1f60a;',
            ':->'     => '&#x1f60f;',
            ':>'      => '&#x1f60f;',
            'O_O'     => '&#x1f632;',
            ':-x'     => '&#x1f636;',
            ';-)'     => '&#x1f609;',
            ';)'      => '&#x1f609;'
        );

        foreach($emoji as $key => $value) {
            $text =  str_ireplace($key, '<span class="emoji">'.$value.'</span>', $text);
        }

        return $text;
    }

    /**
     * Function: load_translator
     * Loads a .mo file for gettext translation.
     *
     * Parameters:
     *     $domain - The name for this translation domain.
     *     $mofile - The .mo file to read from.
     */
    function load_translator($domain, $mofile) {
        global $l10n;

        if (isset($l10n[$domain]))
            return;

        if (is_readable($mofile))
            $input = new CachedFileReader($mofile);
        else
            return;

        $l10n[$domain] = new gettext_reader($input);
    }

    /**
     * Function: set_locale
     * Set locale in a platform-independent way
     *
     * Parameters:
     *     $locale - the locale name (@en_US@, @uk_UA@, @fr_FR@ etc.)
     *
     * Returns:
     *     The encoding name used by locale-aware functions.
     */
    function set_locale($locale) { # originally via http://www.onphp5.com/article/22; heavily modified
        if ($locale == "en_US") return; # en_US is the default in Chyrp; their system may have
                                        # its own locale setting and no Chyrp translation available
                                        # for their locale, so let's just leave it alone.

        list($lang, $cty) = explode("_", $locale);
        $locales = array($locale.".UTF-8", $lang, "en_US.UTF-8", "en");
        $result = setlocale(LC_ALL, $locales);

        return (!strpos($result, 'UTF-8')) ? "CP".preg_replace('~\.(\d+)$~', "\\1", $result) : "UTF-8" ;
    }

    /**
     * Function: lang_code
     * Returns the passed language code (e.g. en_US) to the human-readable text (e.g. English (US))
     *
     * Parameters:
     *     $code - The language code to convert
     *
     * Author:
     *     TextPattern devs, modified to fit with Chyrp.
     */
    function lang_code($code) {
        $langs = array("ar_DZ" => "جزائري عربي",
                       "ca_ES" => "Català",
                       "cs_CZ" => "Čeština",
                       "da_DK" => "Dansk",
                       "de_DE" => "Deutsch",
                       "el_GR" => "Ελληνικά",
                       "en_GB" => "English (GB)",
                       "en_US" => "English (US)",
                       "es_ES" => "Español",
                       "et_EE" => "Eesti",
                       "fi_FI" => "Suomi",
                       "fr_FR" => "Français",
                       "gl_GZ" => "Galego (Galiza)",
                       "he_IL" => "עברית",
                       "hu_HU" => "Magyar",
                       "id_ID" => "Bahasa Indonesia",
                       "is_IS" => "Íslenska",
                       "it_IT" => "Italiano",
                       "ja_JP" => "日本語",
                       "lv_LV" => "Latviešu",
                       "nl_NL" => "Nederlands",
                       "no_NO" => "Norsk",
                       "pl_PL" => "Polski",
                       "pt_PT" => "Português",
                       "ro_RO" => "Română",
                       "ru_RU" => "Русский",
                       "sk_SK" => "Slovenčina",
                       "sq_AL" => "Shqip",
                       "sv_SE" => "Svenska",
                       "th_TH" => "ไทย",
                       "uk_UA" => "Українська",
                       "vi_VN" => "Tiếng Việt",
                       "zh_CN" => "中文(简体)",
                       "zh_TW" => "中文(繁體)",
                       "bg_BG" => "Български");
        return (isset($langs[$code])) ? str_replace(array_keys($langs), array_values($langs), $code) : $code ;
    }

    /**
     * Function: __
     * Returns a translated string.
     *
     * Parameters:
     *     $text - The string to translate.
     *     $domain - The translation domain to read from.
     */
    function __($text, $domain = "chyrp") {
        global $l10n;
        return (isset($l10n[$domain])) ? $l10n[$domain]->translate($text) : $text ;
    }

    /**
     * Function: _p
     * Returns a plural (or not) form of a translated string.
     *
     * Parameters:
     *     $single - Singular string.
     *     $plural - Pluralized string.
     *     $number - The number to judge by.
     *     $domain - The translation domain to read from.
     */
    function _p($single, $plural, $number, $domain = "chyrp") {
        global $l10n;
        return isset($l10n[$domain]) ?
                     $l10n[$domain]->ngettext($single, $plural, (int) $number) :
                   (($number != 1) ? $plural : $single) ;
    }

    /**
     * Function: _f
     * Returns a formatted translated string.
     *
     * Parameters:
     *     $string - String to translate and format.
     *     $args - One arg or an array of arguments to format with.
     *     $domain - The translation domain to read from.
     */
    function _f($string, $args = array(), $domain = "chyrp") {
        $args = (array) $args;
        array_unshift($args, __($string, $domain));
        return call_user_func_array("sprintf", $args);
    }

    /**
     * Function: pluralize
     * Returns a pluralized string. This is a port of Rails's pluralizer.
     *
     * Parameters:
     *     $string - The string to pluralize.
     *     $number - If passed, and this number is 1, it will not pluralize.
     */
    function pluralize($string, $number = null) {
        $uncountable = array("moose", "sheep", "fish", "series", "species",
                             "rice", "money", "information", "equipment", "piss");

        if (in_array($string, $uncountable) or $number == 1)
            return $string;

        $replacements = array("/person/i" => "people",
                              "/man/i" => "men",
                              "/child/i" => "children",
                              "/cow/i" => "kine",
                              "/goose/i" => "geese",
                              "/(penis)$/i" => "\\1es", # Take that, Rails!
                              "/(ax|test)is$/i" => "\\1es",
                              "/(octop|vir)us$/i" => "\\1ii",
                              "/(cact)us$/i" => "\\1i",
                              "/(alias|status)$/i" => "\\1es",
                              "/(bu)s$/i" => "\\1ses",
                              "/(buffal|tomat)o$/i" => "\\1oes",
                              "/([ti])um$/i" => "\\1a",
                              "/sis$/i" => "ses",
                              "/(hive)$/i" => "\\1s",
                              "/([^aeiouy]|qu)y$/i" => "\\1ies",
                              "/^(ox)$/i" => "\\1en",
                              "/(matr|vert|ind)(?:ix|ex)$/i" => "\\1ices",
                              "/(x|ch|ss|sh)$/i" => "\\1es",
                              "/([m|l])ouse$/i" => "\\1ice",
                              "/(quiz)$/i" => "\\1zes");

        $replaced = preg_replace(array_keys($replacements), array_values($replacements), $string, 1);

        if ($replaced == $string)
            return $string."s";
        else
            return $replaced;
    }

    /**
     * Function: depluralize
     * Returns a depluralized string. This is the inverse of <pluralize>.
     *
     * Parameters:
     *     $string - The string to depluralize.
     *     $number - If passed, and this number is not 1, it will not depluralize.
     */
    function depluralize($string, $number = null) {
        if (isset($number) and $number != 1)
            return $string;

        $replacements = array("/people/i" => "person",
                              "/^men/i" => "man",
                              "/children/i" => "child",
                              "/kine/i" => "cow",
                              "/geese/i" => "goose",
                              "/(penis)es$/i" => "\\1",
                              "/(ax|test)es$/i" => "\\1is",
                              "/(octopi|viri|cact)i$/i" => "\\1us",
                              "/(alias|status)es$/i" => "\\1",
                              "/(bu)ses$/i" => "\\1s",
                              "/(buffal|tomat)oes$/i" => "\\1o",
                              "/([ti])a$/i" => "\\1um",
                              "/ses$/i" => "sis",
                              "/(hive)s$/i" => "\\1",
                              "/([^aeiouy]|qu)ies$/i" => "\\1y",
                              "/^(ox)en$/i" => "\\1",
                              "/(vert|ind)ices$/i" => "\\1ex",
                              "/(matr)ices$/i" => "\\1ix",
                              "/(x|ch|ss|sh)es$/i" => "\\1",
                              "/([ml])ice$/i" => "\\1ouse",
                              "/(quiz)zes$/i" => "\\1");

        $replaced = preg_replace(array_keys($replacements), array_values($replacements), $string, 1);

        if ($replaced == $string and substr($string, -1) == "s")
            return substr($string, 0, -1);
        else
            return $replaced;
    }

    /**
     * Function: when
     * Returns date formatting for a string that isn't a regular time() value
     *
     * Parameters:
     *     $formatting - The formatting for date().
     *     $when - Time to base on. If it is not numeric it will be run through strtotime.
     *     $strftime - Use @strftime@ instead of @date@?
     */
    function when($formatting, $when, $strftime = false) {
        $time = (is_numeric($when)) ? $when : strtotime($when) ;

        if ($strftime)
            return strftime_format($formatting, $time);
        else
            return date($formatting, $time);
    }

    /**
     * Function: strftime_format
     * Formats a timestamp with the conversion codes of @strftime@, which PHP deprecates.
     * Names follow the LC_TIME locale when the intl extension is loaded, and are in English otherwise.
     * In English, %c, %x and %X give the C locale's forms; glibc flags such as %-d aren't supported.
     *
     * Parameters:
     *     $format - The format, with @strftime@ codes such as @%B %d, %Y@.
     *     $time - A Unix timestamp.
     *
     * Returns:
     *     The formatted date.
     */
    function strftime_format($format, $time) {
        $format = strtr($format, array('%D' => '%m/%d/%y', '%F' => '%Y-%m-%d', '%h' => '%b', '%r' => '%I:%M:%S %p',
                                       '%R' => '%H:%M', '%T' => '%H:%M:%S'));
        $locale = preg_replace('/[.@].*$/', '', (string) setlocale(LC_TIME, 0));
        if (in_array($locale, array('', 'C', 'POSIX')))
            $locale = 'en_US';

        $intl = (extension_loaded('intl') and strpos($locale, 'en') !== 0);
        if (!$intl)
            $format = strtr($format, array('%c' => '%a %b %e %H:%M:%S %Y', '%x' => '%m/%d/%y', '%X' => '%H:%M:%S'));

        $context = preg_match('/%[de]/', $format) ? 'M' : 'L';
        $named = function ($pattern, $english) use ($intl, $locale, $time) {
            if (!$intl)
                return date($english, $time);

            $formatter = new IntlDateFormatter($locale, IntlDateFormatter::NONE, IntlDateFormatter::NONE,
                                               date_default_timezone_get(), null, $pattern);
            return $formatter->format($time);
        };
        $styled = function ($date, $clock) use ($locale, $time) {
            return (new IntlDateFormatter($locale, $date, $clock, date_default_timezone_get()))->format($time);
        };

        return preg_replace_callback('/%([a-zA-Z%])/', function ($match) use ($time, $named, $styled, $context) {
            switch ($match[1]) {
                case 'a': return $named('EEE', 'D');
                case 'A': return $named('EEEE', 'l');
                case 'b': return $named($context == 'M' ? 'MMM' : 'LLL', 'M');
                case 'B': return $named($context == 'M' ? 'MMMM' : 'LLLL', 'F');
                case 'p': return $named('a', 'A');
                case 'P': return strtolower($named('a', 'A'));
                case 'c': return $styled(IntlDateFormatter::MEDIUM, IntlDateFormatter::MEDIUM);
                case 'x': return $styled(IntlDateFormatter::SHORT, IntlDateFormatter::NONE);
                case 'X': return $styled(IntlDateFormatter::NONE, IntlDateFormatter::MEDIUM);
                case 'C': return sprintf('%02d', intdiv((int) date('Y', $time), 100));
                case 'd': return date('d', $time);
                case 'e': return sprintf('%2d', date('j', $time));
                case 'g': return sprintf('%02d', date('o', $time) % 100);
                case 'G': return date('o', $time);
                case 'H': return date('H', $time);
                case 'I': return date('h', $time);
                case 'j': return sprintf('%03d', date('z', $time) + 1);
                case 'k': return sprintf('%2d', date('G', $time));
                case 'l': return sprintf('%2d', date('g', $time));
                case 'm': return date('m', $time);
                case 'M': return date('i', $time);
                case 'n': return "\n";
                case 's': return (string) $time;
                case 'S': return date('s', $time);
                case 't': return "\t";
                case 'u': return date('N', $time);
                case 'U': return sprintf('%02d', intdiv(date('z', $time) + 7 - date('w', $time), 7));
                case 'V': return date('W', $time);
                case 'w': return date('w', $time);
                case 'W': return sprintf('%02d', intdiv(date('z', $time) + 7 - ((date('w', $time) + 6) % 7), 7));
                case 'y': return date('y', $time);
                case 'Y': return date('Y', $time);
                case 'z': return date('O', $time);
                case 'Z': return date('T', $time);
                case '%': return '%';
            }

            return $match[0];
        }, $format);
    }

    /**
     * Function: datetime
     * Returns a standard datetime string based on either the passed timestamp or their time offset, usually for MySQL inserts.
     *
     * Parameters:
     *     $when - An optional timestamp.
     */
    function datetime($when = null) {
        fallback($when, time());

        $time = (is_numeric($when)) ? $when : strtotime($when) ;

        return date("Y-m-d H:i:s", $time);
    }

    /**
     * Function: fix
     * Returns a HTML-sanitized version of a string.
     *
     * Parameters:
     *     $string - String to fix.
     *     $quotes - Encode quotes?
     *     $double - Encode encoded?
     */
    function fix($string, $quotes = false, $double = false) {
        $quotes = ($quotes) ? ENT_QUOTES : ENT_NOQUOTES ;
        return htmlspecialchars((string) $string, $quotes, 'utf-8', $double);
    }

    /**
     * Function: unfix
     * Returns the reverse of fix().
     *
     * Parameters:
     *     $string - String to unfix.
     */
    function unfix($string) {
        return htmlspecialchars_decode($string, ENT_QUOTES);
    }

    /**
     * Function: sanitize_html
     * Sanitize html to disable scripts and obnoxious attributes.
     *
     * Parameters:
     *     $string - String to sanitize.
     */
    function sanitize_html($text) {
        $text = preg_replace("/<([a-z][a-z0-9]*)[^>]*?(\/?)>/i","<$1$2>", $text);
        $text = preg_replace("/<script[^>]*?>/i","&lt;script&gt;", $text);
        $text = preg_replace("/<\/script[^>]*?>/i","&lt;/script&gt;", $text);
        return $text;
    }

    /**
     * Function: valid_key
     * Checks request data for the visitor's security key.
     *
     * Parameters:
     *     $data - The request data holding the key as "hash", e.g. @$_POST@.
     *
     * Returns:
     *     @true@ if the key is there and is the current visitor's.
     */
    function valid_key($data) {
        return (isset($data['hash']) and is_string($data['hash']) and
                hash_equals(Config::current()->secure_hashkey, $data['hash']));
    }

    /**
     * Function: same_origin
     * Checks that a request comes from a page of this site (the requested host,
     * or the host of the url or chyrp_url setting, with or without "www."),
     * going by its Origin or, without one, its Referer.
     *
     * Returns:
     *     @false@ if the request names another host or an opaque origin, @true@
     *     otherwise, including when it names none (requests not made by a page).
     */
    function same_origin() {
        $hosts = array();
        if (isset($_SERVER['HTTP_HOST']))
            $hosts[] = strtolower($_SERVER['HTTP_HOST']);

        if (class_exists('Config', false))
            foreach (array('url', 'chyrp_url') as $setting) {
                $address = isset(Config::current()->$setting) ? Config::current()->$setting : null;
                if (is_string($address) and ($host = parse_url($address, PHP_URL_HOST)))
                    $hosts[] = strtolower($host.(($port = parse_url($address, PHP_URL_PORT)) ? ':'.$port : ''));
            }

        foreach ($hosts as $host)
            $hosts[] = (strpos($host, 'www.') === 0) ? substr($host, 4) : 'www.'.$host;

        foreach (array('HTTP_ORIGIN', 'HTTP_REFERER') as $header) {
            if (!isset($_SERVER[$header]) or $_SERVER[$header] === '')
                continue;

            $host = parse_url($_SERVER[$header], PHP_URL_HOST);
            $port = parse_url($_SERVER[$header], PHP_URL_PORT);
            if (!is_string($host) or $host === '')
                return false;

            return in_array(strtolower($host.($port ? ':'.$port : '')), $hosts, true);
        }

        return true;
    }

    /**
     * Function: add_posts_status_index
     * Adds the index that finds scheduled posts that are due, unless it's there already.
     *
     * Parameters:
     *     $sql - The <SQL> connection to use, if not the current one (the installer's).
     *
     * Returns:
     *     @true@ if the index was added, @false@ if adding it failed, @null@ if it was there already.
     */
    function add_posts_status_index($sql = null) {
        return add_index('posts', 'posts_status_created_at', 'status, created_at', false, $sql);
    }

    /**
     * Function: add_users_email_index
     * Adds the index that keeps users' e-mail addresses unique, unless it's there already.
     *
     * Parameters:
     *     $sql - The <SQL> connection to use, if not the current one (the installer's).
     *
     * Returns:
     *     @true@ if the index was added, @false@ if adding it failed, @null@ if it was there already.
     */
    function add_users_email_index($sql = null) {
        return add_index('users', 'users_email', 'email', true, $sql);
    }

    /**
     * Function: add_users_lower_index
     * Adds the index that keeps a column of users unique in any letter case, unless it's there already. MySQL needs
     * none: its collation already compares in any letter case.
     *
     * Parameters:
     *     $column - The column, "login" or "email".
     *     $sql - The <SQL> connection to use, if not the current one (the installer's).
     *
     * Returns:
     *     @true@ if the index was added, @false@ if adding it failed, @null@ if it was there already or isn't needed.
     */
    function add_users_lower_index($column, $sql = null) {
        $sql = $sql ?? SQL::current();

        if ($sql->adapter == 'mysql')
            return null;

        return add_index('users', 'users_'.$column.'_lower', 'LOWER('.$column.')', true, $sql);
    }

    /**
     * Function: add_url_index
     * Adds the index that keeps the URLs of posts or pages unique, unless it's there already.
     *
     * Parameters:
     *     $table - The table, "posts" or "pages".
     *     $sql - The <SQL> connection to use, if not the current one (the installer's).
     *
     * Returns:
     *     @true@ if the index was added, @false@ if adding it failed, @null@ if it was there already.
     */
    function add_url_index($table, $sql = null) {
        return add_index($table, $table.'_url', 'url', true, $sql);
    }

    /**
     * Function: shared_user_emails
     * Finds the e-mail addresses that more than one user has, in any letter case.
     *
     * Returns:
     *     An array of the lowercase addresses, each with the logins of its users.
     */
    function shared_user_emails() {
        $sql = SQL::current();
        $shared = array();

        $query = $sql->query('SELECT LOWER(email) AS address FROM __users WHERE email IS NOT NULL GROUP BY LOWER(email) HAVING COUNT(*) > 1');

        foreach ($query ? $query->grab('address') : array() as $address)
            $shared[$address] = $sql->select('users', 'login', array('LOWER(email)' => $address), 'id ASC')->grab('login');

        return $shared;
    }

    /**
     * Function: shared_user_logins
     * Finds the logins that more than one user has in different letter case.
     *
     * Returns:
     *     An array of the lowercase logins, each with the logins of its users.
     */
    function shared_user_logins() {
        $sql = SQL::current();
        $shared = array();

        $query = $sql->query('SELECT LOWER(login) AS name FROM __users GROUP BY LOWER(login) HAVING COUNT(*) > 1 ORDER BY LOWER(login)');

        foreach ($query ? $query->grab('name') : array() as $name)
            $shared[$name] = $sql->select('users', 'login', array('LOWER(login)' => $name), 'id ASC')->grab('login');

        return $shared;
    }

    /**
     * Function: unused_url
     * Returns a URL that no other row of a table has: the given one, or the first of it with -2, -3, ... appended.
     *
     * Parameters:
     *     $table - The table, "posts" or "pages".
     *     $url - The URL wanted.
     *     $id - The ID of the row to leave out.
     */
    function unused_url($table, $url, $id = 0) {
        if (empty($url))
            return $url;

        $sql = SQL::current();
        $unused = $url;

        for ($number = 2; $sql->count($table, array('url' => $unused, 'id not' => (int) $id)); $number++)
            $unused = $url.'-'.$number;

        return $unused;
    }

    /**
     * Function: shared_urls
     * Finds the URLs that more than one row of a table has.
     *
     * Parameters:
     *     $table - The table, "posts" or "pages".
     *
     * Returns:
     *     An array of the URLs, each with the IDs of its rows.
     */
    function shared_urls($table) {
        $sql = SQL::current();
        $shared = array();

        $query = $sql->query('SELECT url FROM __'.$table.' WHERE url IS NOT NULL GROUP BY url HAVING COUNT(*) > 1 ORDER BY url');

        foreach ($query ? $query->grab('url') : array() as $url)
            $shared[$url] = $sql->select($table, 'id', array('url' => $url), 'id ASC')->grab('id');

        return $shared;
    }

    /**
     * Function: add_index
     * Adds an index to one of Chyrp's tables, unless it's there already.
     *
     * Parameters:
     *     $table - The table, without the prefix.
     *     $name - The index's name, without the prefix.
     *     $columns - The indexed columns.
     *     $unique - Is it a unique index?
     *     $sql - The <SQL> connection to use, if not the current one.
     *
     * Returns:
     *     @true@ if the index was added, @false@ if adding it failed, @null@ if it was there already.
     */
    function add_index($table, $name, $columns, $unique = false, $sql = null) {
        $sql = $sql ?? SQL::current();
        $name = $sql->prefix.$name;

        if ($sql->adapter == 'mysql')
            $found = $sql->query('SHOW INDEX FROM __'.$table.' WHERE Key_name = :name', array(':name' => $name));
        elseif ($sql->adapter == 'sqlite')
            $found = $sql->query("SELECT name FROM sqlite_master WHERE type = 'index' AND name = :name", array(':name' => $name));
        else
            $found = $sql->query('SELECT indexname FROM pg_indexes WHERE schemaname = current_schema() AND indexname = :name',
                                 array(':name' => $name));

        if ($found and $found->fetch())
            return null;

        return (bool) $sql->query('CREATE '.($unique ? 'UNIQUE ' : '').'INDEX '.$name.' ON __'.$table.' ('.$columns.')');
    }

    /**
     * Function: pingback_source
     * Returns a pingback's source address with http:// added when it has no scheme, or @false@ unless it is an
     * http or https address with a host.
     *
     * Parameters:
     *     $url - The source address.
     */
    function pingback_source($url) {
        $url = trim((string) $url);
        if (!preg_match('~^[a-z][a-z0-9+.-]*://~i', $url))
            $url = 'http://'.ltrim($url, '/');

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if (!in_array($scheme, array('http', 'https')) or !parse_url($url, PHP_URL_HOST))
            return false;

        return $scheme.substr($url, strpos($url, ':'));
    }

    /**
     * Function: web_address
     * Returns a web address as an http or https URL, adding http:// when it has no scheme, or an empty string if it
     * isn't a plain http or https address.
     *
     * Parameters:
     *     $url - The address.
     */
    function web_address($url) {
        $url = trim((string) $url);
        if ($url === '' or preg_match('~^https?://$~i', $url))
            return '';

        if (!@parse_url($url, PHP_URL_SCHEME))
            $url = 'http://'.$url;

        return preg_match('~^https?://[^\s"\'<>]+$~i', $url) ? $url : '';
    }

    /**
     * Function: safe_html
     * Rebuilds the tags in HTML with only the attributes that text markup and
     * comment HTML need, and only web, mail and relative addresses.
     *
     * Parameters:
     *     $html - The HTML to clean, such as a comment after Markdown or Textile.
     *
     * Returns:
     *     The HTML without event handlers, styles or other attributes, without
     *     links or sources that use schemes such as javascript:, and with ids
     *     and classes only for footnotes.
     */
    function safe_html($html) {
        $allowed = array('href', 'src', 'cite', 'alt', 'title', 'id', 'class', 'role', 'lang', 'dir',
                         'colspan', 'rowspan', 'align', 'start', 'width', 'height');
        $addresses = array('href', 'src', 'cite');

        return preg_replace_callback('/<([a-z][a-z0-9]*)((?:"[^"]*"|\'[^\']*\'|[^"\'>])*)>|<(?=[a-z])/i', function ($tag) use ($allowed, $addresses) {
            if (!isset($tag[1]))
                return '&lt;';

            preg_match_all('/\G[\s\/]*([^\s=\/>"\']+)(?:\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>"\']*))?/', $tag[2], $attributes, PREG_SET_ORDER);

            $rebuilt = '<'.$tag[1];
            $seen = array();
            foreach ($attributes as $attribute) {
                $name = strtolower($attribute[1]);
                if (!in_array($name, $allowed, true) or isset($seen[$name]))
                    continue;

                $seen[$name] = true;
                $value = html_entity_decode(trim(isset($attribute[2]) ? $attribute[2] : '', '"\''), ENT_QUOTES | ENT_HTML5, 'UTF-8');

                if (in_array($name, $addresses, true) and
                    preg_match('/^([a-z][a-z0-9+.-]*):/i', preg_replace('/[\x00-\x20\x7f]+/', '', $value), $scheme) and
                    !in_array(strtolower($scheme[1]), array('http', 'https', 'mailto'), true))
                    continue;

                if (($name === 'id' and !preg_match('/^fn[\w:.-]*$/i', $value)) or
                    ($name === 'class' and !preg_match('/^footnote[\w-]*$/i', $value)))
                    continue;

                $rebuilt.= ' '.$name.'="'.fix($value, true, true).'"';
            }

            return $rebuilt.(preg_match('/\/\s*$/', $tag[2]) ? ' />' : '>');
        }, $html);
    }

    /**
     * Function: sanitize_input
     * Makes sure no inherently broken ideas such as magic_quotes break our application
     *
     * Parameters:
     *     $data - The array to be sanitized, usually one of @$_GET@, @$_POST@, @$_COOKIE@, or @$_REQUEST@
     */
    function sanitize_input(&$data) {
        foreach ($data as &$value)
            if (is_array($value))
                sanitize_input($value);
            else
                $value = stripslashes($value);
    }

    /**
     * Function: sanitize
     * Returns a sanitized string, typically for URLs.
     *
     * Parameters:
     *     $string - The string to sanitize.
     *     $force_lowercase - Force the string to lowercase?
     *     $anal - If set to *true*, will remove all non-alphanumeric characters.
     *     $trunc - Number of characters to truncate to (default 100, 0 to disable).
     */
    function sanitize($string, $force_lowercase = true, $anal = false, $trunc = 100) {
        $strip = array("~", "`", "!", "@", "#", "$", "%", "^", "&", "*", "(", ")", "_", "=", "+", "[", "{", "]",
                       "}", "\\", "|", ";", ":", "\"", "'", "&#8216;", "&#8217;", "&#8220;", "&#8221;", "&#8211;", "&#8212;",
                       "—", "–", ",", "<", ".", ">", "/", "?");
        $clean = trim(str_replace($strip, "", strip_tags($string)));
        $clean = preg_replace('/\s+/', "-", $clean);
        $clean = ($anal ? preg_replace("/[^a-zA-Z0-9]/", "", $clean) : $clean);
        $clean = ($trunc ? substr($clean, 0, $trunc) : $clean);
        return ($force_lowercase) ?
            (function_exists('mb_strtolower')) ?
                mb_strtolower($clean, 'UTF-8') :
                strtolower($clean) :
            $clean;
    }

    /**
     * Function: normalize
     * Attempts to normalize all newlines and whitespace into single spaces.
     *
     * Returns:
     *     The normalized string.
     */
    function normalize($string) {
        $trimmed = trim($string);
        $newlines = str_replace("\n\n", " ", $trimmed);
        $newlines = str_replace("\n", "", $newlines);
        $normalized = preg_replace("/[\s\n\r\t]+/", " ", $newlines);
        return $normalized;
    }

    /**
     * Function: truncate
     * Truncates a string to the given length, optionally taking into account HTML tags, and/or keeping words in tact.
     *
     * Parameters:
     *     $text - String to shorten.
     *     $length - Length to truncate to.
     *     $ending - What to place at the end, e.g. "...".
     *     $exact - Break words?
     *     $html - Auto-close cut-off HTML tags?
     *
     * Author:
     *     CakePHP team, code style modified.
     */
    function truncate($text, $length = 100, $ending = "...", $exact = false, $html = false) {
        if (is_array($ending))
            extract($ending);

        if ($html) {
            if (strlen(preg_replace("/<[^>]+>/", "", $text)) <= $length)
                return $text;

            $totalLength = strlen($ending);
            $openTags = array();
            $truncate = "";
            preg_match_all("/(<\/?([\w+]+)[^>]*>)?([^<>]*)/", $text, $tags, PREG_SET_ORDER);
            foreach ($tags as $tag) {
                if (!preg_match('/img|br|input|hr|area|base|basefont|col|frame|isindex|link|meta|param/s', $tag[2])
                    and preg_match('/<[\w]+[^>]*>/s', $tag[0]))
                    array_unshift($openTags, $tag[2]);
                elseif (preg_match('/<\/([\w]+)[^>]*>/s', $tag[0], $closeTag)) {
                    $pos = array_search($closeTag[1], $openTags);
                    if ($pos !== false)
                        array_splice($openTags, $pos, 1);
                }

                $truncate .= $tag[1];

                $contentLength = strlen(preg_replace("/&[0-9a-z]{2,8};|&#[0-9]{1,7};|&#x[0-9a-f]{1,6};/i", " ", $tag[3]));
                if ($contentLength + $totalLength > $length) {
                    $left = $length - $totalLength;
                    $entitiesLength = 0;
                    if (preg_match_all("/&[0-9a-z]{2,8};|&#[0-9]{1,7};|&#x[0-9a-f]{1,6};/i", $tag[3], $entities, PREG_OFFSET_CAPTURE))
                        foreach ($entities[0] as $entity)
                            if ($entity[1] + 1 - $entitiesLength <= $left) {
                                $left--;
                                $entitiesLength += strlen($entity[0]);
                            } else
                                break;

                    $truncate .= substr($tag[3], 0 , $left + $entitiesLength);

                    break;
                } else {
                    $truncate .= $tag[3];
                    $totalLength += $contentLength;
                }

                if ($totalLength >= $length)
                    break;
            }
        } else {
            if (strlen($text) <= $length)
                return $text;
            else
                $truncate = substr($text, 0, $length - strlen($ending));
        }

        if (!$exact) {
            $spacepos = strrpos($truncate, " ");

            # Without a space to break at, cut where the length ends.
            if ($spacepos !== false) {
                if ($html) {
                    $bits = substr($truncate, $spacepos);
                    preg_match_all('/<\/([a-z]+)>/', $bits, $droppedTags, PREG_SET_ORDER);
                    if (!empty($droppedTags))
                        foreach ($droppedTags as $closingTag)
                            if (!in_array($closingTag[1], $openTags))
                                array_unshift($openTags, $closingTag[1]);
                }

                $truncate = substr($truncate, 0, $spacepos);
            }
        }

        $truncate .= $ending;

        if ($html)
            foreach ($openTags as $tag)
                $truncate .= '</'.$tag.'>';

        return $truncate;
    }

    /**
     * Function: trackback_respond
     * Responds to a trackback request.
     *
     * Parameters:
     *     $error - Is this an error?
     *     $message - Message to return.
     */
    function trackback_respond($error = false, $message = "") {
        header("Content-Type: text/xml; charset=utf-8");

        if ($error) {
            echo '<?xml version="1.0" encoding="utf-8"?'.">\n";
            echo "<response>\n";
            echo "<error>1</error>\n";
            echo "<message>".$message."</message>\n";
            echo "</response>";
            exit;
        } else {
            echo '<?xml version="1.0" encoding="utf-8"?'.">\n";
            echo "<response>\n";
            echo "<error>0</error>\n";
            echo "</response>";
        }

        exit;
    }

    /**
     * Function: trackback_send
     * Sends a trackback request.
     *
     * Parameters:
     *     $post - The post we're sending from.
     *     $target - The URL we're sending to.
     */
    function trackback_send(Post $post, $target) {
        if (empty($target)) return false;

        $address = public_address($target);
        if ($address === false) return false;

        $target = parse_url($target);
        $title = $post->title();
        fallback($title, ucfirst($post->feather)." Post #".$post->id);
        $excerpt = strip_tags(truncate($post->excerpt(), 255));

        if (!empty($target["query"])) $target["query"] = "?".$target["query"];
        if (empty($target["port"])) $target["port"] = 80;

        $connect = @fsockopen((strpos($address, ':') !== false) ? '['.$address.']' : $address, $target['port'], $errno, $errstr, 3);
        if (!$connect) return false;

        stream_set_timeout($connect, 3);

        $config = Config::current();
        $query = "url=".rawurlencode($post->url())."&".
                 "title=".rawurlencode($title)."&".
                 "blog_name=".rawurlencode($config->name)."&".
                 "excerpt=".rawurlencode($excerpt);

        fwrite($connect, "POST ".$target["path"].$target["query"]." HTTP/1.1\n");
        fwrite($connect, "Host: ".$target["host"]."\n");
        fwrite($connect, "Content-type: application/x-www-form-urlencoded\n");
        fwrite($connect, "Content-length: ". strlen($query)."\n");
        fwrite($connect, "Connection: close\n\n");
        fwrite($connect, $query);

        fclose($connect);

        return true;
    }

    /**
     * Function: send_pingbacks
     * Sends pingback requests to the URLs in a string.
     *
     * Parameters:
     *     $string - The string to crawl for pingback URLs.
     *     $post - The post we're sending from.
     */
    function send_pingbacks($string, Post $post) {
        foreach (grab_urls($string) as $url)
            if (($ping_url = pingback_url($url)) and public_address($ping_url) !== false) {
                require_once INCLUDES_DIR."/lib/ixr.php";

                $client = new IXR_Client($ping_url);
                $client->timeout = 3;
                $client->useragent.= " -- Chyrp/".CHYRP_VERSION;
                $client->query("pingback.ping", $post->url(), $url);
            }
    }

    /**
     * Function: pingback_url
     * Checks if a URL is pingback-capable.
     *
     * Parameters:
     *     $url - The URL to check.
     *
     * Returns:
     *     The pingback target, if the URL is pingback-capable.
     */
    function pingback_url($url) {
        $address = public_address($url);
        if ($address === false) return false;

        extract(parse_url($url), EXTR_SKIP);

        $path = (!isset($path)) ? '/' : $path ;
        if (isset($query)) $path.= '?'.$query;
        $port = (isset($port)) ? $port : 80 ;

        # Connect
        $connect = @fsockopen((strpos($address, ':') !== false) ? '['.$address.']' : $address, $port, $errno, $errstr, 2);
        if (!$connect) return false;

        stream_set_timeout($connect, 3);

        # Send the GET headers
        fwrite($connect, "GET $path HTTP/1.1\r\n");
        fwrite($connect, "Host: $host\r\n");
        fwrite($connect, "User-Agent: Chyrp/".CHYRP_VERSION."\r\n\r\n");

        # Check for X-Pingback header
        $headers = "";
        while (!feof($connect)) {
            $line = fgets($connect, 512);
            if (trim($line) == "") break;
            $headers.= trim($line)."\n";

            if (preg_match("/X-Pingback: (.+)/i", $line, $matches))
                return trim($matches[1]);

            # Nothing's found so far, so grab the content-type
            # for the <link> search afterwards
            if (preg_match("/Content-Type: (.+)/i", $headers, $matches))
                $content_type = trim($matches[1]);
        }

        # No header found, check for <link>
        if (preg_match('/(image|audio|video|model)/i', $content_type)) return false;
        $size = 0;
        while (!feof($connect)) {
            $line = fgets($connect, 1024);
            if (preg_match("/<link rel=[\"|']pingback[\"|'] href=[\"|']([^\"]+)[\"|'] ?\/?>/i", $line, $link))
                return $link[1];
            $size += strlen($line);
            if ($size > 2048) return false;
        }

        fclose($connect);

        return false;
    }

    /**
     * Function: get_remote
     * Grabs the contents of a website/location.
     *
     * Parameters:
     *     $url - The URL of the location to grab.
     *
     * Returns:
     *     The response from the remote URL.
     */
    function get_remote($url) {
        extract(parse_url($url), EXTR_SKIP);

        if (ini_get("allow_url_fopen")) {
            list($content, $headers) = fetch_url($url, stream_context_create(array('http' => array('ignore_errors' => true))));
            $status = $headers[0] ?? '';
            if (!$content or !strpos($status, ' 200 OK'))
                $content = 'Server returned a message: '.$status;
        } elseif (function_exists("curl_init")) {
            $handle = curl_init();
            curl_setopt($handle, CURLOPT_URL, $url);
            curl_setopt($handle, CURLOPT_CONNECTTIMEOUT, 1);
            curl_setopt($handle, CURLOPT_RETURNTRANSFER, 1);
            curl_setopt($handle, CURLOPT_TIMEOUT, 60);
            $content = curl_exec($handle);
            $status = curl_getinfo($handle, CURLINFO_HTTP_CODE);
            curl_close($handle);
            if ($status != 200)
                $content = "Server returned a message: $status";
        } else {
            $path = (!isset($path)) ? '/' : $path ;
            if (isset($query)) $path.= '?'.$query;
            $port = (isset($port)) ? $port : 80 ;

            $connect = @fsockopen($host, $port, $errno, $errstr, 2);
            if (!$connect) return false;

            # Send the GET headers
            fwrite($connect, "GET ".$path." HTTP/1.1\r\n");
            fwrite($connect, "Host: ".$host."\r\n");
            fwrite($connect, "User-Agent: Chyrp/".CHYRP_VERSION."\r\n\r\n");

            $content = "";
            while (!feof($connect)) {
                $line = fgets($connect, 128);
                if (preg_match("/\r\n/", $line)) continue;

                $content.= $line;
            }

            fclose($connect);
        }

        return $content;
    }

    /**
     * Function: fetch_url
     * Reads a URL through PHP's stream wrappers.
     *
     * Parameters:
     *     $url - The URL to read.
     *     $context - A stream context, or @null@.
     *
     * Returns:
     *     An array of the body (@false@ if the URL couldn't be opened) and the response headers.
     */
    function fetch_url($url, $context = null) {
        $stream = @fopen($url, 'r', false, $context ?? stream_context_create());
        if (!$stream)
            return array(false, array());

        $meta = stream_get_meta_data($stream);
        $content = stream_get_contents($stream);
        fclose($stream);

        return array($content, (isset($meta['wrapper_data']) and is_array($meta['wrapper_data'])) ? $meta['wrapper_data'] : array());
    }

    /**
     * Function: get_public_remote
     * Grabs the contents of a public http or https URL, following up to five redirects.
     * Every address must pass <public_address>, and each request goes to the address that was checked.
     *
     * Parameters:
     *     $url - The URL of the location to grab.
     *
     * Returns:
     *     The response body, or false if an address isn't public or the response isn't 200 OK.
     */
    function get_public_remote($url) {
        for ($hops = 0; $hops <= 5; $hops++) {
            $address = public_address($url);
            if ($address === false)
                return false;

            $parts = parse_url($url);
            $scheme = strtolower($parts['scheme']);
            $host = trim($parts['host'], '[]');
            $port = isset($parts['port']) ? (int) $parts['port'] : ($scheme == 'https' ? 443 : 80);
            $authority = $parts['host'].(isset($parts['port']) ? ':'.$port : '');
            $path = isset($parts['path']) ? $parts['path'] : '/';
            $ip = (strpos($address, ':') !== false) ? '['.$address.']' : $address;
            $location = '';

            if (ini_get('allow_url_fopen')) {
                $context = stream_context_create(array('http' => array('follow_location' => 0,
                                                                       'ignore_errors' => true,
                                                                       'timeout' => 60,
                                                                       'header' => 'Host: '.$authority),
                                                       'ssl' => array('peer_name' => $host)));
                list($content, $headers) = fetch_url($scheme.'://'.$ip.':'.$port.$path.
                                                     (isset($parts['query']) ? '?'.$parts['query'] : ''), $context);
                $status = preg_match('~^HTTP/\S+\s+(\d+)~', (string) reset($headers), $match) ? (int) $match[1] : 0;
                foreach ($headers as $header)
                    if (preg_match('/^Location:\s*(\S+)/i', $header, $match))
                        $location = $match[1];
            } elseif (function_exists('curl_init')) {
                $handle = curl_init($url);
                if (!filter_var($host, FILTER_VALIDATE_IP))
                    curl_setopt($handle, CURLOPT_RESOLVE, array($host.':'.$port.':'.$ip));
                curl_setopt($handle, CURLOPT_PROXY, '');
                curl_setopt($handle, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($handle, CURLOPT_CONNECTTIMEOUT, 10);
                curl_setopt($handle, CURLOPT_TIMEOUT, 60);
                $content = curl_exec($handle);
                $status = curl_getinfo($handle, CURLINFO_HTTP_CODE);
                $location = (string) curl_getinfo($handle, CURLINFO_REDIRECT_URL);
                curl_close($handle);
            } else
                return false;

            if ($status == 200)
                return $content;

            if ($status < 300 or $status > 399 or $location === '')
                return false;

            if (substr($location, 0, 2) == '//')
                $url = $scheme.':'.$location;
            elseif (preg_match('~^[a-z][a-z0-9+.-]*:~i', $location))
                $url = $location;
            elseif ($location[0] == '/')
                $url = $scheme.'://'.$authority.$location;
            else
                $url = $scheme.'://'.$authority.preg_replace('~[^/]*$~', '', $path).$location;
        }

        return false;
    }

    /**
     * Function: grab_urls
     * Crawls a string for links.
     *
     * Parameters:
     *     $string - The string to crawl.
     *
     * Returns:
     *     An array of all URLs found in the string.
     */
    function grab_urls($string) {
        $regexp = "/<a[^>]+href=[\"|']([^\"]+)[\"|']>[^<]+<\/a>/";
        preg_match_all(Trigger::current()->filter($regexp, "link_regexp"), stripslashes($string), $matches);
        $matches = $matches[1];
        return $matches;
    }

    /**
     * Function: redirect
     * Redirects to the given URL and exits immediately.
     *
     * Parameters:
     *     $url - The URL to redirect to. If it begins with @/@ it will be relative to the @Config.chyrp_url@.
     *     $use_chyrp_url - Use the @Config.chyrp_url@ instead of @Config.url@ for $urls beginning with @/@?
     */
    function redirect($url, $use_chyrp_url = false) {
        # Handle URIs without domain
        if ($url[0] == "/")
            $url = (ADMIN or $use_chyrp_url) ?
                       Config::current()->chyrp_url.$url :
                       Config::current()->url.$url ;
        elseif (file_exists(INCLUDES_DIR."/config.yaml.php") and class_exists("Route") and !substr_count($url, "://"))
            $url = url($url);

        header("Location: ".html_entity_decode($url));
        exit;
    }

    /**
     * Function: url
     * Mask for Route->url().
     */
    function url($url, $controller = null) {
        return Route::current()->url($url, $controller);
    }

    /**
     * Function: self_url
     * Returns the current URL.
     */
    function self_url() {
        $protocol = (!empty($_SERVER['HTTPS']) and $_SERVER['HTTPS'] !== "off" or $_SERVER['SERVER_PORT'] == 443) ? "https://" : "http://" ;
        return $protocol.$_SERVER['HTTP_HOST'].$_SERVER['REQUEST_URI'];
    }

    /**
     * Function: url_is_under
     * Checks whether a URL is a given base URL or a page below it.
     *
     * Parameters:
     *     $url - The URL to check.
     *     $base - The base URL, such as the site's address.
     *
     * Returns:
     *     @true@ if $url equals $base or continues it with "/", "?" or "#".
     */
    function url_is_under($url, $base) {
        $base = rtrim((string) $base, '/');
        if (!is_string($url) or $base === '' or strncmp($url, $base, strlen($base)) !== 0)
            return false;

        $next = substr($url, strlen($base), 1);
        return $next === false or in_array($next, array('', '/', '?', '#'), true);
    }

    /**
     * Function: camelize
     * Converts a given string to camel-case.
     *
     * Parameters:
     *     $string - The string to camelize.
     *     $keep_spaces - Whether or not to convert underscores to spaces or remove them.
     *
     * Returns:
     *     A CamelCased string.
     *
     * See Also:
     *     <decamelize>
     */
    function camelize($string, $keep_spaces = false) {
        $lower = strtolower($string);
        $deunderscore = str_replace("_", " ", $lower);
        $dehyphen = str_replace("-", " ", $deunderscore);
        $final = ucwords($dehyphen);

        if (!$keep_spaces)
            $final = str_replace(" ", "", $final);

        return $final;
    }

    /**
     * Function: decamelize
     * Decamelizes a string.
     *
     * Parameters:
     *     $string - The string to decamelize.
     *
     * Returns:
     *     A de_camel_cased string.
     *
     * See Also:
     *     <camelize>
     */
    function decamelize($string) {
        return strtolower(preg_replace("/([a-z])([A-Z])/", "\\1_\\2", $string));
    }

    /**
     * Function: selected
     * If $val1 == $val2, outputs or returns @ selected="selected"@
     *
     * Parameters:
     *     $val1 - First value.
     *     $val2 - Second value.
     *     $return - Return @ selected="selected"@ instead of outputting it
     */
    function selected($val1, $val2, $return = false) {
        if ($val1 == $val2)
            if ($return)
                return ' selected="selected"';
            else
                echo ' selected="selected"';
    }

    /**
     * Function: checked
     * If $val == 1 (true), outputs ' checked="checked"'
     *
     * Parameters:
     *     $val - Value to check.
     */
    function checked($val) {
        if ($val == 1) echo ' checked="checked"';
    }

    /**
     * Function: module_enabled
     * Returns whether the given module is enabled or not.
     *
     * Parameters:
     *     $name - The folder name of the module.
     *
     * Returns:
     *     Whether or not the requested module is enabled.
     */
    function module_enabled($name) {
        $config = Config::current();
        return in_array($name, $config->enabled_modules);
    }

    /**
     * Function: feather_enabled
     * Returns whether the given feather is enabled or not.
     *
     * Parameters:
     *     $name - The folder name of the feather.
     *
     * Returns:
     *     Whether or not the requested feather is enabled.
     */
    function feather_enabled($name) {
        $config = Config::current();
        return in_array($name, $config->enabled_feathers);
    }

    /**
     * Function: cancel_module
     * Temporarily removes a module from $config->enabled_modules.
     *
     * Parameters:
     *     $target - Module name to disable.
     */
     function cancel_module($target) {
        $this_disabled = array();

        if (isset(Modules::$instances[$target]))
            Modules::$instances[$target]->cancelled = true;

        $config = Config::current();
        foreach ($config->enabled_modules as $module)
            if ($module != $target)
                $this_disabled[] = $module;

        return $config->enabled_modules = $this_disabled;
    }

    /**
     * Function: init_extensions
     * Initialize all Modules and Feathers.
     */
    function init_extensions() {
        $config = Config::current();

        # Instantiate all Modules.
        foreach ($config->enabled_modules as $index => $module) {
            if (!file_exists(MODULES_DIR."/".$module."/".$module.".php")) {
                unset($config->enabled_modules[$index]);
                continue;
            }

            if (file_exists(MODULES_DIR."/".$module."/locale/".$config->locale.".mo"))
                load_translator($module, MODULES_DIR."/".$module."/locale/".$config->locale.".mo");

            require MODULES_DIR."/".$module."/".$module.".php";

            $camelized = camelize($module);
            if (!class_exists($camelized))
                continue;

            Modules::$instances[$module] = new $camelized;
            Modules::$instances[$module]->safename = $module;

            foreach (YAML::load(MODULES_DIR."/".$module."/info.yaml") as $key => $val)
                Modules::$instances[$module]->$key = (is_string($val)) ? __($val, $module) : $val ;
        }

        # Instantiate all Feathers.
        foreach ($config->enabled_feathers as $index => $feather) {
            if (!file_exists(FEATHERS_DIR."/".$feather."/".$feather.".php")) {
                unset($config->enabled_feathers[$index]);
                continue;
            }

            if (file_exists(FEATHERS_DIR."/".$feather."/locale/".$config->locale.".mo"))
                load_translator($feather, FEATHERS_DIR."/".$feather."/locale/".$config->locale.".mo");

            require FEATHERS_DIR."/".$feather."/".$feather.".php";

            $camelized = camelize($feather);
            if (!class_exists($camelized))
                continue;

            Feathers::$instances[$feather] = new $camelized;
            Feathers::$instances[$feather]->safename = $feather;

            foreach (YAML::load(FEATHERS_DIR."/".$feather."/info.yaml") as $key => $val)
                Feathers::$instances[$feather]->$key = (is_string($val)) ? __($val, $feather) : $val ;
        }

        # Initialize all modules.
        foreach (Feathers::$instances as $feather)
            if (method_exists($feather, "__init"))
                $feather->__init();

        foreach (Modules::$instances as $module)
            if (method_exists($module, "__init"))
                $module->__init();
    }

    /**
     * Function: fallback
     * Sets a given variable if it is not set.
     *
     * The last of the arguments or the first non-empty value will be used.
     *
     * Parameters:
     *     &$variable - The variable to return or set.
     *
     * Returns:
     *     The value of whatever was chosen.
     */
    function fallback(&$variable) {
        if (is_bool($variable))
            return $variable;

        $set = (!isset($variable) or (is_string($variable) and trim($variable) === "") or $variable === array());

        $args = func_get_args();
        array_shift($args);
        if (count($args) > 1) {
            foreach ($args as $arg) {
                $fallback = $arg;

                if (isset($arg) and (!is_string($arg) or (is_string($arg) and trim($arg) !== "")) and $arg !== array())
                    break;
            }
        } else
            $fallback = isset($args[0]) ? $args[0] : null ;

        if ($set)
            $variable = $fallback;

        return $set ? $fallback : $variable ;
    }

    /**
     * Function: oneof
     * Returns the first argument that is set and non-empty.
     *
     * It will guess where to stop based on the types of the arguments, e.g. "" has priority over array() but not 1.
     */
    function oneof() {
        $last = null;
        $args = func_get_args();
        foreach ($args as $index => $arg) {
            if (!isset($arg) or (is_string($arg) and trim($arg) === "") or $arg === array() or (is_object($arg) and empty($arg)) or ($arg === "0000-00-00 00:00:00"))
                $last = $arg;
            else
                return $arg;

            if ($index + 1 == count($args))
                break;

            $next = $args[$index + 1];

            $incomparable = ((is_array($arg) and !is_array($next)) or        # This is a big check but it should cover most "incomparable" cases.
                             (!is_array($arg) and is_array($next)) or        # Using simple type comparison wouldn't work too well, for example
                             (is_object($arg) and !is_object($next)) or      # when "" would take priority over 1 in oneof("", 1) because they're
                             (!is_object($arg) and is_object($next)) or      # different types.
                             (is_resource($arg) and !is_resource($next)) or
                             (!is_resource($arg) and is_resource($next)));

            if (isset($arg) and isset($next) and $incomparable)
                return $arg;
        }

        return $last;
    }

    /**
     * Function: random
     * Returns a random string.
     *
     * Parameters:
     *     $length - How long the string should be.
     *     $specialchars - Use special characters in the resulting string?
     */
    function random($length, $specialchars = false) {
        $pattern = "1234567890abcdefghijklmnopqrstuvwxyz";

        if ($specialchars)
            $pattern.= "!@#$%^&*()?~";

        $len = strlen($pattern) - 1;

        $key = "";
        for($i = 0; $i < $length; $i++)
            $key.= $pattern[random_int(0, $len)];

        return $key;
    }

    /**
     * Function: unique_filename
     * Makes a given filename unique for the uploads directory.
     *
     * Parameters:
     *     $name - The name to check.
     *     $path - Path to check in.
     *     $num - Number suffix from which to start increasing if the filename exists.
     *
     * Returns:
     *     A unique version of the given $name.
     */
    function unique_filename($name, $path = "", $num = 2) {
        $path = rtrim($path, "/");
        if (!file_exists(MAIN_DIR.Config::current()->uploads_path.$path."/".$name))
            return $name;

        $name = explode(".", $name);

        # Handle common double extensions
        if (count($name) > 2)
            foreach (array('tar.gz', 'tar.bz', 'tar.bz2') as $extension) {
                list($first, $second) = explode('.', $extension);
                $file_first =& $name[count($name) - 2];
                if ($file_first == $first and end($name) == $second) {
                    $file_first = $first.'.'.$second;
                    array_pop($name);
                }
            }

        $ext = (count($name) > 1) ? '.'.array_pop($name) : '' ;

        $try = implode(".", $name)."-".$num.$ext;
        if (!file_exists(MAIN_DIR.Config::current()->uploads_path.$path."/".$try))
            return $try;

        return unique_filename(implode(".", $name).$ext, $path, $num + 1);
    }

    /**
     * Function: upload
     * Moves an uploaded file to the uploads directory.
     *
     * Parameters:
     *     $file - The $_FILES value.
     *     $extension - An array of valid extensions (case-insensitive).
     *     $path - A sub-folder in the uploads directory (optional).
     *     $put - Use copy() instead of move_uploaded_file()?
     *
     * Returns:
     *     The resulting filename from the upload.
     */
    function upload($file, $extension = null, $path = "", $put = false) {
        $file_split = explode(".", $file['name']);
        $path = rtrim($path, "/");
        $dir = MAIN_DIR.Config::current()->uploads_path.$path;

        if (!file_exists($dir))
            mkdir($dir, 0777, true);

        $has_ext = (count($file_split) > 1);
        $original_ext = $has_ext ? end($file_split) : '' ;

        # Handle common double extensions
        if (count($file_split) > 2)
            foreach (array('tar.gz', 'tar.bz', 'tar.bz2') as $ext) {
                list($first, $second) = explode('.', $ext);
                $file_first =& $file_split[count($file_split) - 2];
                if ($file_first == $first and end($file_split) == $second) {
                    $file_first = $first.'.'.$second;
                    array_pop($file_split);
                }
            }

        $file_ext = $has_ext ? end($file_split) : '' ;

        if (is_executable_extension($file_ext) or is_executable_extension($original_ext))
            error(__('Invalid Extension'), __("Files of this type can't be uploaded."));

        if (is_array($extension)) {
            if (!in_array(strtolower($file_ext), $extension) and !in_array(strtolower($original_ext), $extension)) {
                $list = "";
                for ($i = 0; $i < count($extension); $i++) {
                    $comma = "";
                    if (($i + 1) != count($extension)) $comma = ", ";
                    if (($i + 2) == count($extension)) $comma = ", and ";
                    $list.= "<code>*.".$extension[$i]."</code>".$comma;
                }
                error(__("Invalid Extension"), _f("Only %s files are accepted.", array($list)));
            }
        } elseif (isset($extension) and
                  strtolower($file_ext) != strtolower($extension) and
                  strtolower($original_ext) != strtolower($extension))
            error(__("Invalid Extension"), _f("Only %s files are supported.", array("*.".$extension)));

        if ($has_ext)
            array_pop($file_split);

        $file_clean = sanitize(implode('.', $file_split), false);
        $file_clean = oneof($file_clean, 'file').($file_ext === '' ? '' : '.'.$file_ext);
        $filename = unique_filename($file_clean, $path);

        $message = __("Couldn't upload file. CHMOD <code>".$dir."</code> to 777 and try again. If this problem persists, it's probably timing out; in which case, you must contact your system administrator to increase the maximum POST and upload sizes.");

        if ($put) {
            if (!@copy($file['tmp_name'], $dir."/".$filename))
                error(__("Error"), $message);
        } elseif (!@move_uploaded_file($file['tmp_name'], $dir."/".$filename))
            error(__("Error"), $message);

        return ($path ? $path."/".$filename : $filename);
    }

    /**
     * Function: upload_from_url
     * Copy a file from a specified URL to their upload directory.
     *
     * Parameters:
     *     $url - The URL to copy.
     *     $extension - An array of valid extensions (case-insensitive). Defaults to images, audio, video and PDF.
     *     $path - A sub-folder in the uploads directory (optional).
     *
     * Returns:
     *     The file's name in the uploads directory, or false if it couldn't be copied from a public web address.
     *
     * See Also:
     *     <upload>
     */
    function upload_from_url($url, $extension = null, $path = "") {
        if (!isset($extension)) {
            $extension = array('jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp',
                               'mp3', 'm4a', 'ogg', 'oga', 'mp4', 'm4v', 'webm', 'mov', 'pdf');
            if (!in_array(strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION)), $extension))
                return false;
        }

        $content = get_public_remote($url);
        if ($content === false)
            return false;

        $file = tempnam(getcwd()."/tmp", "chyrp");
        file_put_contents($file, $content);

        $fake_file = array("name" => basename(parse_url($url, PHP_URL_PATH)),
                           "tmp_name" => $file);

        return upload($fake_file, $extension, $path, true);
    }

    /**
     * Function: public_address
     * Resolves the host of an http or https URL, refusing hosts with any address that isn't public.
     *
     * Parameters:
     *     $url - The URL.
     *
     * Returns:
     *     An IP address to connect to, or false.
     */
    function public_address($url) {
        $parts = is_string($url) ? parse_url($url) : false;
        if (!is_array($parts) or !isset($parts['scheme'], $parts['host']) or isset($parts['user']) or
            !in_array(strtolower($parts['scheme']), array('http', 'https')) or strpos($url, '\\') !== false)
            return false;

        $host = trim($parts['host'], '[]');
        if (filter_var($host, FILTER_VALIDATE_IP))
            $addresses = array($host);
        else {
            $addresses = gethostbynamel($host) ?: array();
            foreach (@dns_get_record($host, DNS_AAAA) ?: array() as $record)
                if (isset($record['ipv6']))
                    $addresses[] = $record['ipv6'];
        }

        if (empty($addresses))
            return false;

        foreach ($addresses as $address)
            if (!is_public_ip($address))
                return false;

        return $addresses[0];
    }

    /**
     * Function: is_public_ip
     * Checks that an IP address is a public internet address.
     *
     * Parameters:
     *     $address - An IPv4 or IPv6 address.
     */
    function is_public_ip($address) {
        $packed = @inet_pton($address);
        if ($packed === false)
            return false;

        if (strlen($packed) == 16)
            return ip_in_range($packed, '2000::/3') and !ip_in_range($packed, '2001::/32') and
                   !ip_in_range($packed, '2001:db8::/32') and !ip_in_range($packed, '2002::/16');

        foreach (array('0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16',
                       '172.16.0.0/12', '192.0.0.0/24', '192.0.2.0/24', '192.168.0.0/16', '198.18.0.0/15',
                       '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/3') as $range)
            if (ip_in_range($packed, $range))
                return false;

        return true;
    }

    /**
     * Function: ip_in_range
     * Checks that a packed IP address is inside a CIDR range.
     *
     * Parameters:
     *     $packed - An address from inet_pton().
     *     $range - A range such as "10.0.0.0/8".
     */
    function ip_in_range($packed, $range) {
        list($network, $bits) = explode('/', $range);
        $network = inet_pton($network);
        if (strlen($network) != strlen($packed))
            return false;

        $bytes = (int) ($bits / 8);
        $mask = (0xFF << (8 - $bits % 8)) & 0xFF;
        return substr($packed, 0, $bytes) === substr($network, 0, $bytes) and
               ($bits % 8 == 0 or (ord($packed[$bytes]) & $mask) == (ord($network[$bytes]) & $mask));
    }

    /**
     * Function: is_executable_extension
     * Checks whether a file extension is one web servers run as code or read as configuration.
     *
     * Parameters:
     *     $extension - The extension, without the dot.
     */
    function is_executable_extension($extension) {
        return is_string($extension) and
               (bool) preg_match('/^(php\d*|pht|phtm|phtml|phar|phps|pgif|shtml|shtm|stm|cgi|fcgi|pl|py|rb|sh|asp|aspx|asa|cer|ashx|asmx|jsp|config|htaccess|htpasswd|ini)$/i', trim($extension));
    }

    /**
     * Function: is_upload_name
     * Checks that a file name names a file directly inside the uploads directory.
     *
     * Parameters:
     *     $name - The file name.
     *
     * Returns:
     *     @true@ for a plain file name, @false@ for anything with a directory part,
     *     an empty name, a name starting with a dot, or a value that isn't a string.
     */
    function is_upload_name($name) {
        return is_string($name) and $name !== '' and $name[0] !== '.' and
               strpbrk($name, "/\\\0") === false;
    }

    /**
     * Function: uploaded
     * Returns a URL to an uploaded file.
     *
     * Parameters:
     *     $file - Filename relative to the uploads directory.
     */
    function uploaded($file, $url = true) {
        if (empty($file))
            return "";

        $config = Config::current();
        return ($url ? $config->chyrp_url.$config->uploads_path.$file : MAIN_DIR.$config->uploads_path.$file);
    }

    /**
     * Function: timer_start
     * Starts the timer.
     */
    function timer_start() {
        global $time_start;
        $mtime = explode(" ", microtime());
        $mtime = $mtime[1] + $mtime[0];
        $time_start = $mtime;
    }

    /**
     * Function: timer_stop
     * Stops the timer and returns the total time.
     *
     * Parameters:
     *     $precision - Number of decimals places to round to.
     *
     * Returns:
     *     A formatted number with the given $precision.
     */
    function timer_stop($precision = 3) {
        global $time_start;
        $mtime = microtime();
        $mtime = explode(" ", $mtime);
        $mtime = $mtime[1] + $mtime[0];
        $time_end = $mtime;
        $time_total = $time_end - $time_start;
        return number_format($time_total, $precision);
    }

    /**
     * Function: match
     * Try to match a string against an array of regular expressions.
     *
     * Parameters:
     *     $try - An array of regular expressions, or a single regular expression.
     *     $haystack - The string to test.
     *
     * Returns:
     *     Whether or not the match succeeded.
     */
    function match_it($try, $haystack) {
        if (is_string($try))
            return (bool) preg_match($try, $haystack);

        foreach ($try as $needle)
            if (preg_match($needle, $haystack))
                return true;

        return false;
    }

    /**
     * Function: time_in_timezone
     * Returns the appropriate time() for representing a timezone.
     */
    function time_in_timezone($timezone) {
        $orig = get_timezone();
        set_timezone($timezone);
        $time = date("F jS, Y, g:i A");
        set_timezone($orig);
        return strtotime($time);
    }

    /**
     * Function: timezones
     * Returns an array of timezones that have unique offsets. Doesn't count deprecated timezones.
     */
    function timezones() {
        $zones = array();

        $deprecated = array("Brazil/Acre", "Brazil/DeNoronha", "Brazil/East", "Brazil/West", "Canada/Atlantic", "Canada/Central", "Canada/East-Saskatchewan", "Canada/Eastern", "Canada/Mountain", "Canada/Newfoundland", "Canada/Pacific", "Canada/Saskatchewan", "Canada/Yukon", "CET", "Chile/Continental", "Chile/EasterIsland", "CST6CDT", "Cuba", "EET", "Egypt", "Eire", "EST", "EST5EDT", "Etc/GMT", "Etc/GMT+0", "Etc/GMT+1", "Etc/GMT+10", "Etc/GMT+11", "Etc/GMT+12", "Etc/GMT+2", "Etc/GMT+3", "Etc/GMT+4", "Etc/GMT+5", "Etc/GMT+6", "Etc/GMT+7", "Etc/GMT+8", "Etc/GMT+9", "Etc/GMT-0", "Etc/GMT-1", "Etc/GMT-10", "Etc/GMT-11", "Etc/GMT-12", "Etc/GMT-13", "Etc/GMT-14", "Etc/GMT-2", "Etc/GMT-3", "Etc/GMT-4", "Etc/GMT-5", "Etc/GMT-6", "Etc/GMT-7", "Etc/GMT-8", "Etc/GMT-9", "Etc/GMT0", "Etc/Greenwich", "Etc/UCT", "Etc/Universal", "Etc/UTC", "Etc/Zulu", "Factory", "GB", "GB-Eire", "GMT", "GMT+0", "GMT-0", "GMT0", "Greenwich", "Hongkong", "HST", "Iceland", "Iran", "Israel", "Jamaica", "Japan", "Kwajalein", "Libya", "MET", "Mexico/BajaNorte", "Mexico/BajaSur", "Mexico/General", "MST", "MST7MDT", "Navajo", "NZ", "NZ-CHAT", "Poland", "Portugal", "PRC", "PST8PDT", "ROC", "ROK", "Singapore", "Turkey", "UCT", "Universal", "US/Alaska", "US/Aleutian", "US/Arizona", "US/Central", "US/East-Indiana", "US/Eastern", "US/Hawaii", "US/Indiana-Starke", "US/Michigan", "US/Mountain", "US/Pacific", "US/Pacific-New", "US/Samoa", "UTC", "W-SU", "WET", "Zulu");

        foreach (timezone_identifiers_list() as $zone)
            if (!in_array($zone, $deprecated))
                $zones[] = array("name" => $zone,
                                 "now" => time_in_timezone($zone));

        function by_time($a, $b) {
            return (int) ($a["now"] > $b["now"]);
        }

        usort($zones, "by_time");

        return $zones;
    }

    /**
     * Function: set_timezone
     * Sets the timezone.
     *
     * Parameters:
     *     $timezone - The timezone to set.
     */
    function set_timezone($timezone) {
        if (function_exists("date_default_timezone_set"))
            date_default_timezone_set($timezone);
        else
            ini_set("date.timezone", $timezone);
    }

    /**
     * Function: get_timezone()
     * Returns the current timezone.
     */
    function get_timezone() {
        if (function_exists("date_default_timezone_set"))
            return date_default_timezone_get();
        else
            return ini_get("date.timezone");
    }

    /**
     * Function: keywords
     * Handle keyword-searching.
     *
     * Parameters:
     *     $query - The query to parse.
     *     $plain - WHERE syntax to search for non-keyword queries.
     *     $table - If specified, the keywords will be checked against this table's columns for validity.
     *
     * Returns:
     *     An array containing the "WHERE" queries and the corresponding parameters.
     */
    function keywords($query, $plain, $table = null) {
        if (!trim($query))
            return array(array(), array());

        $search  = array();
        $matches = array();
        $where   = array();
        $params  = array();

        $columns = null;
        if ($table) {
            $row = SQL::current()->select($table, '*', null, null, array(), 1)->fetch();
            $columns = is_array($row) ? array_keys($row) : array();
        }

        $queries = explode(" ", $query);
        foreach ($queries as $query)
            if (!preg_match('/^([a-z0-9_]+):(.+)$/', $query))
                $search[] = $query;
            else
                $matches[] = $query;

        $times = array("year", "month", "day", "hour", "minute", "second");

        foreach ($matches as $match) {
            list($test, $equals,) = explode(":", $match);

            if ($equals[0] == '"') {
                if (substr($equals, -1) != '"')
                    foreach ($search as $index => $part) {
                        $equals.= " ".$part;

                        unset($search[$index]);

                        if (substr($part, -1) == '"')
                            break;
                    }

                $equals = ltrim(trim($equals, '"'), '"');
            }

            if (in_array($test, $times)) {
                if ($equals == "today")
                    $where["created_at like"] = date("%Y-m-d %");
                elseif ($equals == "yesterday")
                    $where["created_at like"] = date("%Y-m-d %", now("-1 day"));
                elseif ($equals == "tomorrow")
                    error(__("Error"), "Unfortunately our flux capacitor is currently having issues. Try again yesterday.");
                else
                    $where[strtoupper($test)."(created_at)"] = $equals;
            } elseif ($test == "author") {
                $user = User::named($equals);
                if (!$user and $equals == 'me') {
                  !($table == "users") ? $where["user_id"] = Visitor::current()->id : $where["id"] = Visitor::current()->id;
                } else {
                    $id = $user ? $user->id : 0;
                    !($table == 'users') ? $where['user_id'] = $id : $where['id'] = $id;
                }
            } elseif ($test == "group") {
                $group = new Group(array("name" => $equals));
                $where["group_id"] = $equals = ($group->no_results) ? 0 : $group->id;
            } elseif (!isset($columns) or in_array($test, $columns, true))
                $where[$test] = $equals;
            elseif ($table == 'posts') {
                $where['post_attributes.name'] = $test;
                $where['post_attributes.value like'] = '%'.$equals.'%';
            }
        }

        if (!empty($search)) {
            $where[] = $plain;
            $params[":query"] = "%".join(" ", $search)."%";
        }

        $keywords = array($where, $params);

        Trigger::current()->filter($keywords, "keyword_search", $query, $plain);

        return $keywords;
    }

    /**
     * Function: xml2arr
     * Recursively converts a SimpleXML object (and children) to an array.
     *
     * Parameters:
     *     $parse - The SimpleXML object to convert into an array.
     */
    function xml2arr($parse) {
        if (empty($parse))
            return "";

        $parse = (array) $parse;

        foreach ($parse as &$val)
            if ($val instanceof SimpleXMLElement)
                $val = xml2arr($val);

        return $parse;
    }

    /**
     * Function: arr2xml
     * Recursively adds an array (or object I guess) to a SimpleXML object.
     *
     * Parameters:
     *     &$object - The SimpleXML object to modify.
     *     $data - The data to add to the SimpleXML object.
     */
    function arr2xml(&$object, $data) {
        foreach ($data as $key => $val) {
            if (is_int($key) and (empty($val) or (is_string($val) and trim($val) == ""))) {
                unset($data[$key]);
                continue;
            }

            if (is_array($val)) {
                if (in_array(0, array_keys($val))) { # Numeric-indexed things need to be added as duplicates
                    foreach ($val as $dup) {
                        $xml = $object->addChild($key);
                        arr2xml($xml, $dup);
                    }
                } else {
                    $xml = $object->addChild($key);
                    arr2xml($xml, $val);
                }
            } else
                $object->addChild($key, fix($val, false, false));
        }
    }

    /**
     * Function: relative_time
     * Returns the difference between the given timestamps or now.
     *
     * Parameters:
     *     $time - Timestamp to compare to.
     *     $from - Timestamp to compare from. If not specified, defaults to now.
     *
     * Returns:
     *     A string formatted like "3 days ago" or "3 days from now".
     */
    function relative_time($when, $from = null) {
        fallback($from, time());

        $time = (is_numeric($when)) ? $when : strtotime($when) ;

        $difference = $from - $time;

        if ($difference < 0) {
            $word = "from now";
            $difference = -$difference;
        } elseif ($difference > 0)
            $word = "ago";
        else
            return "just now";

        $units = array("second"     => 1,
                       "minute"     => 60,
                       "hour"       => 60 * 60,
                       "day"        => 60 * 60 * 24,
                       "week"       => 60 * 60 * 24 * 7,
                       "month"      => 60 * 60 * 24 * 30,
                       "year"       => 60 * 60 * 24 * 365,
                       "decade"     => 60 * 60 * 24 * 365 * 10,
                       "century"    => 60 * 60 * 24 * 365 * 100,
                       "millennium" => 60 * 60 * 24 * 365 * 1000);

        $possible_units = array();
        foreach ($units as $name => $val)
            if (($name == "week" and $difference >= ($val * 2)) or # Only say "weeks" after two have passed.
                ($name != "week" and $difference >= $val))
                $unit = $possible_units[] = $name;

        $precision = (int) in_array("year", $possible_units);
        $amount = round($difference / $units[$unit], $precision);

        return $amount." ".pluralize($unit, $amount)." ".$word;
    }

    /**
     * Function: list_notate
     * Notates an array as a list of things.
     *
     * Parameters:
     *     $array - An array of things to notate.
     *     $quotes - Wrap quotes around strings?
     *
     * Returns:
     *     A string like "foo, bar, and baz".
     */
    function list_notate($array, $quotes = false) {
        $count = 0;
        $items = array();
        foreach ($array as $item) {
            $string = (is_string($item) and $quotes) ? "&#8220;".$item."&#8221;" : $item ;
            if (count($array) == ++$count and $count !== 1)
                $items[] = __("and ").$string;
            else
                $items[] = $string;
        }

        return (count($array) == 2) ? implode(" ", $items) : implode(", ", $items) ;
    }

    /**
     * Function: email
     * Send an email. Function arguments are exactly the same as the PHP mail() function.
     *
     * This is intended so that modules can provide an email method if the server cannot use mail().
     */
    function email() {
        $function = "mail";
        Trigger::current()->filter($function, "send_mail");
        $args = func_get_args(); # Looks redundant, but it must be so in order to meet PHP's retardation requirements.
        return call_user_func_array($function, $args);
    }

    /**
     * Function: now
     * Alias to strtotime, for prettiness like now("+1 day").
     */
    function now($when) {
        return strtotime($when);
    }

    /**
     * Function: comma_sep
     * Convert a comma-seperated string into an array of the listed values.
     */
    function comma_sep($string) {
        $commas = explode(",", $string);
        $trimmed = array_map("trim", $commas);
        $cleaned = array_diff(array_unique($trimmed), array(""));
        return $cleaned;
    }

    /**
     * Function: delete_dir
     * Deletes a folder and everything in it. Links are removed, not followed.
     *
     * Parameters:
     *     $dir - The folder to delete.
     *
     * Returns:
     *     Whether the folder was deleted.
     */
    function delete_dir($dir): bool {
        if (is_link($dir) or !is_dir($dir))
            return false;

        $names = scandir($dir);

        if ($names === false)
            return false;

        foreach (array_diff($names, array('.', '..')) as $name) {
            $path = rtrim($dir, '/\\').DIRECTORY_SEPARATOR.$name;

            if (is_dir($path) and !is_link($path))
                $deleted = delete_dir($path);
            else
                $deleted = unlink($path);

            if (!$deleted)
                return false;
        }

        return rmdir($dir);
    }

    /**
     * Function: generate_captcha
     * Generates a captcha form element.
     *
     * Returns:
     *     A string containing an form input type
     */
    function generate_captcha() {
        global $captchaHooks;
        if (!$captchaHooks)
           return 0;
        return call_user_func($captchaHooks[0] . "::getCaptcha");
    }

    /**
     * Function: check_captcha
     * Checks if the answer to a captcha is right.
     *
     * Returns:
     *     A string containing an form input type
     */
    function check_captcha() {
        global $captchaHooks;
        if (!$captchaHooks)
           return true;
        return call_user_func($captchaHooks[0] . "::verifyCaptcha");
    }

    /**
     * Function: get_gravatar
     * Get either a Gravatar URL or complete image tag for a specified email address.
     *
     * Parameters:
     *     $email - The email address
     *     $s - Size in pixels, defaults to 80px [ 1 - 512 ]
     *     $d - Default imageset to use [ 404 | mp | identicon | monsterid | wavatar | retro | robohash | blank ], or empty for Gravatar's own
     *     $r - Maximum rating (inclusive) [ g | pg | r | x ]
     *     $img - True to return a complete IMG tag False for just the URL
     *     $atts - Optional, additional key/value attributes to include in the IMG tag
     *
     * Returns:
     *     String containing either just a URL or a complete image tag
     *
     * Source:
     *     http://gravatar.com/site/implement/images/php/
     */
    function get_gravatar($email, $s = 80, $d = 'mp', $r = 'g', $img = false, $atts = array()) {
        $url = 'https://www.gravatar.com/avatar/'.md5(strtolower(trim($email))).'?s='.(int) $s.
               ($d === '' ? '' : '&amp;d='.urlencode($d)).'&amp;r='.urlencode($r);

        if (!$img)
            return $url;

        $tag = '<img src="'.$url.'"';
        foreach ($atts as $key => $val)
            $tag.= ' '.$key.'="'.fix($val, true).'"';

        return $tag.' />';
    }
