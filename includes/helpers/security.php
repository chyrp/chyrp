<?php
    /**
     * File: Helpers: Security
     * Sessions, security keys, random strings and captchas.
     */

    /**
     * Function: session
     * Begins Chyrp's custom session storage whatnots.
     * In strict mode, PHP replaces a session ID of another form than its own with a new one.
     */
    function session() {
        ini_set('session.use_strict_mode', '1');
        session_set_save_handler(new Session, true);
        session_start();
    }

    /**
     * Function: logged_in
     * Returns whether or not they are logged in by returning the <Visitor.$id> (which defaults to 0).
     */
    function logged_in() {
        return (class_exists('Visitor', false) and isset(Visitor::current()->id) and Visitor::current()->id != 0);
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
     * Function: valid_email
     * Checks whether an e-mail address is valid.
     *
     * Parameters:
     *     $email - The address to check.
     *
     * Returns:
     *     @true@ if the address is valid, @false@ otherwise.
     */
    function valid_email($email) {
        return (is_string($email) and strpos($email, '"') === false and
                strpos($email, '@[') === false and
                filter_var($email, FILTER_VALIDATE_EMAIL) !== false);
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
