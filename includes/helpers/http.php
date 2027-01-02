<?php
    /**
     * File: Helpers: HTTP
     * URLs, redirects, outbound requests and e-mail.
     */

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
                                                                       'user_agent' => 'Chyrp/'.CHYRP_VERSION,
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
                curl_setopt($handle, CURLOPT_USERAGENT, 'Chyrp/'.CHYRP_VERSION);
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
        preg_match_all(Trigger::current()->filter($regexp, 'link_regexp'), $string, $matches);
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
        elseif (file_exists(INCLUDES_DIR.'/config.yaml.php') and class_exists('Route', false) and !substr_count($url, '://'))
            $url = url($url);

        header("Location: ".html_entity_decode($url));
        exit;
    }

    /**
     * Function: refuse_frames
     * Sends the headers that keep other sites from showing this page in a frame. The @frame_headers@ filter can change
     * them or take them out.
     */
    function refuse_frames() {
        $headers = array('X-Frame-Options'         => 'SAMEORIGIN',
                         'Content-Security-Policy' => "frame-ancestors 'self'");
        Trigger::current()->filter($headers, 'frame_headers');

        foreach ($headers as $name => $value)
            header($name.': '.$value, false);
    }

    /**
     * Function: url
     * Mask for Route->url().
     *
     * Parameters:
     *     $url - The clean URL.
     *     $controller - The controller the URL is for. Defaults to the current one.
     */
    function url($url, $controller = null) {
        return Route::current()->url($url, $controller);
    }

    /**
     * Function: is_https
     * Checks whether the current request came over HTTPS, as the web server reports it.
     */
    function is_https() {
        return ((!empty($_SERVER['HTTPS']) and $_SERVER['HTTPS'] !== 'off') or
                (isset($_SERVER['SERVER_PORT']) and $_SERVER['SERVER_PORT'] == 443));
    }

    /**
     * Function: self_url
     * Returns the current URL.
     */
    function self_url() {
        return (is_https() ? 'https://' : 'http://').$_SERVER['HTTP_HOST'].$_SERVER['REQUEST_URI'];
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
     * Function: asset_url
     * Adds the modification time of a stylesheet or script to its address, so that browsers load it again when it changed.
     * Addresses that aren't of a file in this Chyrp are returned as they are.
     *
     * Parameters:
     *     $url - The address, as it's written in HTML.
     */
    function asset_url($url) {
        $base = rtrim((string) Config::current()->chyrp_url, '/').'/';
        if (!is_string($url) or $base === '/' or strncmp($url, $base, strlen($base)) !== 0 or strpos($url, '#') !== false)
            return $url;

        list($path, $query) = array_pad(explode('?', substr($url, strlen($base)), 2), 2, null);
        parse_str(html_entity_decode((string) $query, ENT_QUOTES, 'UTF-8'), $args);
        if (isset($args['v']))
            return $url;

        $file = rawurldecode($path);
        if ($file === 'includes/lib/gz.php' and isset($args['file']) and is_string($args['file']))
            $file = (strpos($args['file'], '/') === 0) ? ltrim($args['file'], '/') : 'includes/lib/'.$args['file'];

        if (!preg_match('/\.(css|js|php)$/D', $file) or preg_match('/(^|[\/\\\\])\.\.([\/\\\\]|$)|[\x00-\x1f]/', $file) or
            !is_file(MAIN_DIR.'/'.$file))
            return $url;

        return $url.($query === null ? '?' : '&amp;').'v='.filemtime(MAIN_DIR.'/'.$file);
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
