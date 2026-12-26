#!/usr/bin/env php
<?php
    # Runs upgrade.php in the current folder, as if its form had been sent with
    # the site's secure_hashkey, and prints the results, until upgrade.php can
    # be run from the command line (#929).

    /**
     * Function: docker_stop
     * Prints a message and ends with an error.
     */
    function docker_stop($message) {
        fwrite(STDERR, 'chyrp-upgrade: '.$message."\n");
        exit(1);
    }

    /**
     * Function: docker_setting
     * Returns a top-level text setting of the config file, or an empty string.
     */
    function docker_setting($config, $name) {
        if (!preg_match('/^'.preg_quote($name, '/').': *(.*)$/m', $config, $match))
            return '';

        $value = trim($match[1]);
        if (preg_match('/^(?:!!str +)?"(.*)"$/', $value, $quoted))
            return stripcslashes($quoted[1]);

        if (preg_match("/^'(.*)'$/", $value, $quoted))
            return str_replace("''", "'", $quoted[1]);

        return $value;
    }

    if (!file_exists('upgrade.php'))
        docker_stop('There is no upgrade.php in '.getcwd().'.');

    if (!is_readable('includes/config.yaml.php'))
        docker_stop('There is no includes/config.yaml.php: install Chyrp first.');

    $config = file_get_contents('includes/config.yaml.php');
    $url = parse_url(docker_setting($config, 'url'));

    $_POST = array('key' => docker_setting($config, 'secure_hashkey'), 'upgrade' => 'yes');
    $_SERVER = array('HTTP_HOST' => ($url['host'] ?? 'localhost').(isset($url['port']) ? ':'.$url['port'] : ''),
                     'REQUEST_METHOD' => 'POST',
                     'REQUEST_URI' => '/upgrade.php',
                     'SCRIPT_NAME' => '/upgrade.php',
                     'REMOTE_ADDR' => '127.0.0.1') + $_SERVER;

    register_shutdown_function(function() {
        $output = '';
        while (ob_get_level())
            $output = ob_get_clean().$output;

        $pane = preg_match('~<pre class="pane">(.*?)</pre>~s', $output, $match) ? $match[1] : $output ;
        $results = trim(preg_replace("/\n\s*\n+/", "\n", html_entity_decode(strip_tags($pane), ENT_QUOTES)));

        if (str_contains($output, 'class="boo"') or !str_contains($output, 'class="what_now"'))
            docker_stop("the upgrade didn't finish cleanly:\n".$results);

        echo $results."\n";
        @unlink('.chyrp-upgrade');
    });

    ob_start();
    require getcwd().'/upgrade.php';
