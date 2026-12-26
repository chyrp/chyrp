#!/usr/bin/env php
<?php
    # Installs Chyrp in the current folder from the CHYRP_ environment variables:
    # it runs install.php as if its form had been sent from CHYRP_URL, until
    # install.php can be run from the command line (#929).

    /**
     * Function: docker_stop
     * Prints a message and ends with an error.
     */
    function docker_stop($message) {
        fwrite(STDERR, 'chyrp-install: '.$message."\n");
        exit(1);
    }

    /**
     * Function: docker_env
     * Returns an environment variable, or $default when it is empty or not set.
     */
    function docker_env($name, $default = '') {
        $value = getenv($name);
        return ($value === false or $value === '') ? $default : $value ;
    }

    /**
     * Function: docker_plain
     * Returns the text of an HTML message.
     */
    function docker_plain($html) {
        $html = preg_replace('~<(head|style|script)\b.*?</\1>~si', '', $html);
        return trim(preg_replace("/\n\s*\n+/", "\n", html_entity_decode(strip_tags($html), ENT_QUOTES)));
    }

    /**
     * Function: docker_connects
     * Whether the database server takes the connection yet.
     */
    function docker_connects($form) {
        try {
            if ($form['adapter'] == 'mysql') {
                mysqli_report(MYSQLI_REPORT_OFF);
                $mysqli = @new mysqli($form['host'], $form['username'], $form['password'], $form['database']);
                return !$mysqli->connect_errno;
            }

            new PDO('pgsql:host='.$form['host'].';dbname='.$form['database'], $form['username'], $form['password']);
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Function: docker_form
     * Returns what install.php's form would send, from the environment.
     */
    function docker_form() {
        $adapters = array('mysql' => 'mysql',
                          'mariadb' => 'mysql',
                          'pgsql' => 'pgsql',
                          'postgres' => 'pgsql',
                          'postgresql' => 'pgsql',
                          'sqlite' => 'sqlite');

        $type = strtolower(docker_env('CHYRP_DB_TYPE'));
        if (!isset($adapters[$type]))
            docker_stop('CHYRP_DB_TYPE must be mysql, mariadb, pgsql or sqlite.');

        $adapter = $adapters[$type];
        $sqlite = ($adapter == 'sqlite');

        if (!$sqlite and docker_env('CHYRP_DB_HOST') === '')
            docker_stop('Set CHYRP_DB_HOST to the database server.');

        foreach (array('CHYRP_URL', 'CHYRP_ADMIN_USER', 'CHYRP_ADMIN_EMAIL', 'CHYRP_ADMIN_PASSWORD') as $name)
            if (docker_env($name) === '')
                docker_stop("Set $name to install Chyrp on start.");

        $timezone = docker_env('CHYRP_TIMEZONE', docker_env('TZ', 'UTC'));
        if (!in_array($timezone, timezone_identifiers_list()))
            docker_stop("$timezone isn't a time zone PHP knows, such as Europe/Berlin or UTC.");

        return array('adapter' => $adapter,
                     'host' => $sqlite ? '' : docker_env('CHYRP_DB_HOST'),
                     'username' => $sqlite ? '' : docker_env('CHYRP_DB_USER', 'chyrp'),
                     'password' => $sqlite ? '' : docker_env('CHYRP_DB_PASSWORD'),
                     'database' => docker_env('CHYRP_DB_NAME', $sqlite ? '/var/www/db/chyrp.db' : 'chyrp'),
                     'prefix' => docker_env('CHYRP_DB_PREFIX'),
                     'name' => docker_env('CHYRP_SITE_NAME', 'Chyrp'),
                     'description' => docker_env('CHYRP_SITE_DESCRIPTION'),
                     'timezone' => $timezone,
                     'login' => docker_env('CHYRP_ADMIN_USER'),
                     'password_1' => docker_env('CHYRP_ADMIN_PASSWORD'),
                     'password_2' => docker_env('CHYRP_ADMIN_PASSWORD'),
                     'email' => docker_env('CHYRP_ADMIN_EMAIL'));
    }

    /**
     * Function: docker_request
     * Returns the server variables of a POST to install.php at CHYRP_URL.
     */
    function docker_request() {
        $url = parse_url(rtrim(docker_env('CHYRP_URL'), '/'));
        if (!$url or !in_array($url['scheme'] ?? '', array('http', 'https')) or empty($url['host']))
            docker_stop('Set CHYRP_URL to the address of the site, such as https://blog.example.com.');

        if (trim($url['path'] ?? '', '/') !== '')
            docker_stop('CHYRP_URL must be the address of a host without a path: the image serves Chyrp at /.');

        $https = ($url['scheme'] == 'https');
        $port = $url['port'] ?? ($https ? 443 : 80);

        return array('HTTP_HOST' => $url['host'].(isset($url['port']) ? ':'.$url['port'] : ''),
                     'HTTPS' => $https ? 'on' : 'off',
                     'SERVER_PORT' => $port,
                     'REQUEST_METHOD' => 'POST',
                     'REQUEST_URI' => '/install.php',
                     'SCRIPT_NAME' => '/install.php',
                     'REMOTE_ADDR' => '127.0.0.1');
    }

    if (!file_exists('install.php'))
        docker_stop('There is no install.php in '.getcwd().'.');

    $_POST = docker_form();
    $_SERVER = docker_request() + $_SERVER;

    # The installer runs in a process of its own because its error pages send
    # their output and exit; the last line it prints says how it ended.
    if (($argv[1] ?? '') == '--run') {
        register_shutdown_function(function() {
            while (ob_get_level())
                ob_end_flush();

            echo "\n".json_encode(array('installed' => !empty($GLOBALS['installed']),
                                        'errors' => $GLOBALS['errors'] ?? array()));
        });

        require getcwd().'/install.php';
        exit;
    }

    if ($_POST['adapter'] != 'sqlite') {
        $wait = (int) docker_env('CHYRP_DB_WAIT', '60');
        for ($second = 0; !docker_connects($_POST); $second++) {
            if ($second >= $wait)
                docker_stop("The database server at {$_POST['host']} didn't take the connection in $wait seconds.");

            if ($second == 0)
                fwrite(STDERR, "chyrp-install: waiting for the database server at {$_POST['host']}...\n");

            sleep(1);
        }
    }

    $process = proc_open(array(PHP_BINARY, __FILE__, '--run'), array(1 => array('pipe', 'w')), $pipes);
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    proc_close($process);

    $last = strrpos($output, "\n");
    $result = json_decode(($last === false) ? $output : substr($output, $last + 1), true);
    $errors = array_map('docker_plain', $result['errors'] ?? array());

    if (empty($result['installed'])) {
        @unlink('includes/config.yaml.php');
        docker_stop("the installer stopped:\n".($errors ? implode("\n", $errors) : docker_plain(substr($output, 0, (int) $last))));
    }

    foreach ($errors as $error)
        fwrite(STDERR, 'chyrp-install: '.$error."\n");

    echo 'Chyrp is installed at '.docker_env('CHYRP_URL').'. Log in as '.docker_env('CHYRP_ADMIN_USER').".\n";
