<?php
    header("Content-type: text/html; charset=UTF-8");

    define('DEBUG',        true);
    define('JAVASCRIPT',   false);
    define('ADMIN',        false);
    define('AJAX',         false);
    define('XML_RPC',      false);
    define('TRACKBACK',    false);
    define('UPGRADING',    false);
    define('INSTALLING',   true);
    define('TESTER',       false);
    define('MAIN_DIR',     __DIR__);
    define('INCLUDES_DIR', MAIN_DIR."/includes");
    define('USE_ZLIB',     false);

    # Run from a terminal rather than for a web request. Web servers never use the cli SAPI.
    define('COMMAND_LINE', PHP_SAPI === 'cli' and !isset($_SERVER['REQUEST_METHOD']));

    # Report all errors except PHP 8 deprecations, which do not affect behaviour.
    error_reporting(E_ALL & ~E_DEPRECATED);
    ini_set('display_errors', COMMAND_LINE ? 'stderr' : true);

    if (!COMMAND_LINE)
        ob_start();

    if (version_compare(PHP_VERSION, '8.3.0', '<')) {
        if (COMMAND_LINE) {
            fwrite(STDERR, "Chyrp requires PHP 8.3 or newer. Installation cannot continue.\n");
            exit(4);
        }

        exit('Chyrp requires PHP 8.3 or newer. Installation cannot continue.');
    }

    require_once INCLUDES_DIR."/helpers.php";
    require_once INCLUDES_DIR.'/helpers/schema.php';

    require_once INCLUDES_DIR.'/class/Translation.php';
    require_once INCLUDES_DIR."/lib/YAML.php";
    require_once INCLUDES_DIR."/lib/PasswordHash.php";

    require_once INCLUDES_DIR."/class/Config.php";
    require_once INCLUDES_DIR."/class/SQL.php";
    require_once INCLUDES_DIR."/class/Model.php";

    require_once INCLUDES_DIR."/model/User.php";

    /**
     * Function: installed
     * Is Chyrp installed here already?
     *
     * Returns:
     *     @true@ or @false@, or @null@ if the settings name a database that Chyrp can't connect to.
     */
    function installed() {
        $config = Config::current();

        if (empty($config->url) or empty($config->sql['database']))
            return false;

        $sql = SQL::current(true);
        if (!$sql->connect(true))
            return null;

        try {
            return (bool) $sql->count('users', null, array(), true);
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Function: install_htaccess
     * Returns the .htaccess rules for a site at this address, and whether the .htaccess file has them already.
     *
     * Parameters:
     *     $url - The site's address.
     */
    function install_htaccess($url) {
        $index = (parse_url($url, PHP_URL_PATH)) ? '/'.trim(parse_url($url, PHP_URL_PATH), '/').'/' : '/' ;

        return array(htaccess_rules($index),
                     file_exists(MAIN_DIR.'/.htaccess') and htaccess_has_rules(file_get_contents(MAIN_DIR.'/.htaccess'), $index));
    }

    /**
     * Function: install_requirements
     * Returns what keeps Chyrp from being installed in this folder.
     *
     * Parameters:
     *     $htaccess - The .htaccess rules.
     *     $htaccess_has_chyrp - Does the .htaccess file have them already?
     */
    function install_requirements($htaccess, $htaccess_has_chyrp) {
        $errors = array();

        if ((!is_writable(MAIN_DIR) and !file_exists(MAIN_DIR.'/.htaccess')) or
            (file_exists(MAIN_DIR.'/.htaccess') and !is_writable(MAIN_DIR.'/.htaccess') and !$htaccess_has_chyrp))
            $errors[] = _f("STOP! Before you go any further, you must create a .htaccess file in Chyrp's install directory and put this in it:\n<pre>%s</pre>", array(fix($htaccess)));

        if (!is_writable(INCLUDES_DIR))
            $errors[] = __("Chyrp's includes directory is not writable by the server. In order for the installer to generate your configuration files, make it writable by the web server's user.").' '.writable_docs();

        return $errors;
    }

    /**
     * Function: install_port
     * Is this the number of a port?
     *
     * Parameters:
     *     $port - The text entered as the database's port.
     */
    function install_port($port) {
        return (preg_match('/^[1-9][0-9]{0,4}$/D', $port) and (int) $port <= 65535);
    }

    /**
     * Function: install_connect
     * Connects to the database in the answers and prepares it for Chyrp.
     *
     * Parameters:
     *     $answers - The answers: adapter, host, port (optional), username, password, database and prefix.
     *     $sql - Receives the connection.
     *
     * Returns:
     *     What went wrong.
     */
    function install_connect($answers, &$sql) {
        if ($answers['adapter'] == 'sqlite' and !@is_writable(dirname($answers['database'])))
            return array(__('SQLite database file could not be created. Please make sure your server has write permissions to the location for the database.'));

        $settings = array('host'     => $answers['host'],
                          'username' => $answers['username'],
                          'password' => $answers['password'],
                          'database' => $answers['database'],
                          'prefix'   => $answers['prefix'],
                          'adapter'  => $answers['adapter']);

        if (isset($answers['port']))
            $settings['port'] = $answers['port'];

        $sql = SQL::current($settings);

        if (!$sql->connect(true))
            return array(_f("Could not connect to the specified database:\n<pre>%s</pre>", array(fix($sql->error))));

        if ($answers['adapter'] == 'pgsql')
            foreach (array('year', 'month', 'day', 'hour', 'minute', 'second') as $part)
                new Query($sql, "CREATE OR REPLACE FUNCTION $part(timestamp) RETURNS double precision AS 'select extract($part from $1);' LANGUAGE SQL IMMUTABLE RETURNS NULL ON NULL INPUT");

        return array();
    }

    /**
     * Function: install_check
     * Returns what's missing or wrong in the answers about the site and its first user.
     *
     * Parameters:
     *     $answers - The answers: name, timezone, login, password_1, password_2 and email.
     */
    function install_check($answers) {
        $errors = array();

        if (empty($answers['name']))
            $errors[] = __("Please enter a name for your website.");

        if (!isset($answers['timezone']))
            $errors[] = __("Time zone cannot be blank.");

        if (empty($answers['login']))
            $errors[] = __("Please enter a username for your account.");

        if (empty($answers['password_1']))
            $errors[] = __("Password cannot be blank.");

        if ($answers['password_1'] != $answers['password_2'])
            $errors[] = __("Passwords do not match.");

        if (empty($answers['email']))
            $errors[] = __("E-Mail address cannot be blank.");

        return $errors;
    }

    /**
     * Function: install_site
     * Writes the .htaccess file, the settings and the database tables, and adds the first user.
     * The browser and the command line both install with it.
     *
     * Parameters:
     *     $sql - The connection from <install_connect>.
     *     $answers - The answers. The first user gets admin_email if it's given, otherwise email.
     *     $url - The site's address.
     *     $htaccess - The .htaccess rules.
     *     $htaccess_has_chyrp - Does the .htaccess file have them already?
     *
     * Returns:
     *     What went wrong without stopping the install.
     */
    function install_site($sql, $answers, $url, $htaccess, $htaccess_has_chyrp) {
        $config = Config::current();
        $errors = array();

        if (!$htaccess_has_chyrp)
            if (!file_exists(MAIN_DIR.'/.htaccess')) {
                if (!@file_put_contents(MAIN_DIR.'/.htaccess', $htaccess))
                    $errors[] = _f("Could not generate .htaccess file. Clean URLs will not be available unless you create it and put this in it:\n<pre>%s</pre>", array(fix($htaccess)));
            } elseif (!@file_put_contents(MAIN_DIR.'/.htaccess', "\n\n".$htaccess, FILE_APPEND)) {
                $errors[] = _f("Could not generate .htaccess file. Clean URLs will not be available unless you create it and put this in it:\n<pre>%s</pre>", array(fix($htaccess)));
            }

        $config->set('sql', array());
        $config->set('name', $answers['name']);
        $config->set('description', $answers['description']);
        $config->set('url', $url);
        $config->set('chyrp_url', $url);
        $config->set('email', $answers['email']);
        $config->set('timezone', $answers['timezone']);
        $config->set('locale', 'en_US');
        $config->set('cookies_notification', true);
        $config->set('check_updates', true);
        $config->set('check_updates_last', 0);
        $config->set('theme', 'stardust');
        $config->set('admin_theme', 'default');
        $config->set('admin_menu', 'row');
        $config->set('posts_per_page', 5);
        $config->set('feed_items', 20);
        $config->set('feed_url', '');
        $config->set('uploads_path', '/uploads/');
        $config->set('enable_trackbacking', true);
        $config->set('send_pingbacks', false);
        $config->set('enable_xmlrpc', false);
        $config->set('enable_ajax', true);
        $config->set('enable_wysiwyg', true);
        $config->set('enable_emoji', true);
        $config->set('default_post_status', 'public');
        $config->set('load_more', 'pages');
        $config->set('can_register', false);
        $config->set('email_activation', false);
        $config->set('enable_recaptcha', false);
        $config->set('enable_gravatar', true);
        $config->set('gravatar_default', 'mp');
        $config->set('default_group', 0);
        $config->set('guest_group', 0);
        $config->set('clean_urls', false);
        $config->set('post_url', '(year)/(month)/(day)/(url)/');
        $config->set('enabled_modules', array());
        $config->set('enabled_feathers', array('text'));
        $config->set('routes', array());
        $config->set('secure_hashkey', md5(random(32, true)));

        foreach (array('host', 'username', 'password', 'database', 'prefix', 'adapter') as $field)
            $sql->set($field, $answers[$field], true);

        if (isset($answers['port']))
            $sql->set('port', $answers['port'], true);

        if ($sql->adapter == 'mysql' and class_exists('MySQLi'))
            $sql->method = 'mysqli';
        elseif ($sql->adapter == 'sqlite' and in_array('sqlite', PDO::getAvailableDrivers()))
            $sql->method = 'pdo';

        $sql->connect();

        # Posts table
        $sql->query("CREATE TABLE IF NOT EXISTS __posts (
                         id INTEGER PRIMARY KEY AUTO_INCREMENT,
                         feather VARCHAR(32) DEFAULT '',
                         clean VARCHAR(128) DEFAULT '',
                         url VARCHAR(128) DEFAULT '',
                         pinned BOOLEAN DEFAULT FALSE,
                         status VARCHAR(32) DEFAULT 'public',
                         user_id INTEGER DEFAULT 0,
                         created_at DATETIME DEFAULT NULL,
                         updated_at DATETIME DEFAULT NULL
                     ) DEFAULT CHARSET=utf8");

        add_posts_status_index($sql);
        add_url_index('posts', $sql);

        # Post attributes table.
        $sql->query("CREATE TABLE IF NOT EXISTS __post_attributes (
                         post_id INTEGER NOT NULL ,
                         name VARCHAR(100) DEFAULT '',
                         value LONGTEXT,
                         PRIMARY KEY (post_id, name)
                     ) DEFAULT CHARSET=utf8");

        # Pages table
        $sql->query("CREATE TABLE IF NOT EXISTS __pages (
                         id INTEGER PRIMARY KEY AUTO_INCREMENT,
                         title VARCHAR(250) DEFAULT '',
                         body LONGTEXT,
                         public BOOLEAN DEFAULT '1',
                         show_in_list BOOLEAN DEFAULT '1',
                         list_order INTEGER DEFAULT 0,
                         clean VARCHAR(128) DEFAULT '',
                         url VARCHAR(128) DEFAULT '',
                         user_id INTEGER DEFAULT 0,
                         parent_id INTEGER DEFAULT 0,
                         created_at DATETIME DEFAULT NULL,
                         updated_at DATETIME DEFAULT NULL
                     ) DEFAULT CHARSET=utf8");

        add_url_index('pages', $sql);

        # Users table
        $sql->query("CREATE TABLE IF NOT EXISTS __users (
                         id INTEGER PRIMARY KEY AUTO_INCREMENT,
                         login VARCHAR(64) DEFAULT '',
                         password VARCHAR(60) DEFAULT '',
                         email VARCHAR(128) DEFAULT NULL,
                         full_name VARCHAR(250) DEFAULT '',
                         bio VARCHAR(250) DEFAULT '',
                         website VARCHAR(128) DEFAULT '',
                         avatar VARCHAR(250) DEFAULT '',
                         approved BOOLEAN DEFAULT '1',
                         token VARCHAR(40) DEFAULT NULL,
                         group_id INTEGER DEFAULT 0,
                         joined_at DATETIME DEFAULT NULL,
                         UNIQUE (login)
                     ) DEFAULT CHARSET=utf8");

        add_users_email_index($sql);
        add_users_lower_index('login', $sql);
        add_users_lower_index('email', $sql);

        # Groups table
        $sql->query("CREATE TABLE IF NOT EXISTS __groups (
                         id INTEGER PRIMARY KEY AUTO_INCREMENT,
                         name VARCHAR(100) DEFAULT '',
                         UNIQUE (name)
                     ) DEFAULT CHARSET=utf8");

        # Permissions table
        $sql->query("CREATE TABLE IF NOT EXISTS __permissions (
                         id VARCHAR(100) DEFAULT '',
                         name VARCHAR(100) DEFAULT '',
                         group_id INTEGER DEFAULT 0,
                         PRIMARY KEY (id, group_id)
                     ) DEFAULT CHARSET=utf8");

        # Sessions table
        $sql->query("CREATE TABLE IF NOT EXISTS __sessions (
                         id VARCHAR(40) DEFAULT '',
                         data LONGTEXT,
                         user_id INTEGER DEFAULT 0,
                         created_at DATETIME DEFAULT NULL,
                         updated_at DATETIME DEFAULT NULL,
                         PRIMARY KEY (id)
                     ) DEFAULT CHARSET=utf8");

        # This is to let the gettext scanner add these strings to the .pot file.
        # They are translated on display via Twig.
        # We don't want translated strings in the database.
        /* $translations = array(__("Change Settings"),
                                 __("Toggle Extensions"),
                                 __("View Site"),
                                 __("View Private Posts"),
                                 __("View Scheduled Posts"),
                                 __("View Drafts"),
                                 __("View Own Drafts"),
                                 __("Add Posts"),
                                 __("Add Drafts"),
                                 __("Edit Posts"),
                                 __("Edit Drafts"),
                                 __("Edit Own Posts"),
                                 __("Edit Own Drafts"),
                                 __("Delete Posts"),
                                 __("Delete Drafts"),
                                 __("Delete Own Posts"),
                                 __("Delete Own Drafts"),
                                 __("View Pages"),
                                 __("Add Pages"),
                                 __("Edit Pages"),
                                 __("Delete Pages"),
                                 __("Add Users"),
                                 __("Edit Users"),
                                 __("Delete Users"),
                                 __("Add Groups"),
                                 __("Edit Groups"),
                                 __("Delete Groups")); */

        $names = array('change_settings'   => 'Change Settings',
                       'toggle_extensions' => 'Toggle Extensions',
                       'view_site'         => 'View Site',
                       'view_private'      => 'View Private Posts',
                       'view_scheduled'    => 'View Scheduled Posts',
                       'view_draft'        => 'View Drafts',
                       'view_own_draft'    => 'View Own Drafts',
                       'add_post'          => 'Add Posts',
                       'add_draft'         => 'Add Drafts',
                       'edit_post'         => 'Edit Posts',
                       'edit_draft'        => 'Edit Drafts',
                       'edit_own_post'     => 'Edit Own Posts',
                       'edit_own_draft'    => 'Edit Own Drafts',
                       'delete_post'       => 'Delete Posts',
                       'delete_draft'      => 'Delete Drafts',
                       'delete_own_post'   => 'Delete Own Posts',
                       'delete_own_draft'  => 'Delete Own Drafts',
                       'view_page'         => 'View Pages',
                       'add_page'          => 'Add Pages',
                       'edit_page'         => 'Edit Pages',
                       'delete_page'       => 'Delete Pages',
                       'add_user'          => 'Add Users',
                       'edit_user'         => 'Edit Users',
                       'delete_user'       => 'Delete Users',
                       'add_group'         => 'Add Groups',
                       'edit_group'        => 'Edit Groups',
                       'delete_group'      => 'Delete Groups');

        foreach ($names as $id => $name)
            $sql->replace('permissions',
                          array('id', 'group_id'),
                          array('id' => $id,
                                'name' => $name,
                                'group_id' => 0));

        $groups = array('admin'  => array_keys($names),
                        'member' => array('view_site'),
                        'friend' => array('view_site', 'view_private', 'view_scheduled'),
                        'banned' => array(),
                        'guest'  => array('view_site'));

        # Insert the default groups (see above)
        $group_id = array();
        foreach ($groups as $name => $permissions) {
            $sql->replace('groups', 'name', array('name' => ucfirst($name)));

            $group_id[$name] = (int) $sql->select('groups', 'id', array('name' => ucfirst($name)))->fetchColumn();

            foreach ($permissions as $permission)
                $sql->replace("permissions",
                              array("id", "group_id"),
                              array('id' => $permission,
                                    'name' => $names[$permission],
                                    'group_id' => $group_id[$name]));
        }

        $config->set('default_group', $group_id['member']);
        $config->set('guest_group', $group_id['guest']);

        if (!$sql->select('users', 'id', array('login' => $answers['login']))->fetchColumn())
            $sql->insert('users',
                         array('login'     => $answers['login'],
                               'password'  => User::hashPassword($answers['password_1']),
                               'email'     => oneof(@$answers['admin_email'], $answers['email']),
                               'website'   => $config->url,
                               'group_id'  => $group_id['admin'],
                               'joined_at' => datetime()));

        return $errors;
    }

    /**
     * Function: install_stop
     * Says on stderr why the command line install stopped.
     *
     * Parameters:
     *     $status - The exit status.
     *     $errors - What went wrong, as HTML.
     *
     * Returns:
     *     The exit status.
     */
    function install_stop($status, $errors) {
        foreach ((array) $errors as $error)
            fwrite(STDERR, trim(plain_text($error))."\n");

        return $status;
    }

    /**
     * Function: install_value
     * Returns the value of a command line option, from the options or else the environment, or null if it isn't given.
     * Passwords can also come from a file.
     *
     * Parameters:
     *     $given - The options given on the command line.
     *     $option - The option's name.
     */
    function install_value($given, $option) {
        $variable = 'CHYRP_'.strtoupper(str_replace('-', '_', $option));
        $secret = in_array($option, array('db-password', 'admin-password'));

        if (isset($given[$option]))
            return $given[$option];

        if (isset($given[$option.'-file']))
            $file = $given[$option.'-file'];
        elseif (getenv($variable) !== false)
            return getenv($variable);
        elseif ($secret and getenv($variable.'_FILE') !== false)
            $file = getenv($variable.'_FILE');
        else
            return null;

        $value = is_file($file) ? @file_get_contents($file) : false ;
        if ($value === false)
            throw new RuntimeException(_f("Can't read %s.", array($file)));

        return rtrim($value, "\r\n");
    }

    /**
     * Function: install_help
     * Returns how to install Chyrp from the command line.
     *
     * Parameters:
     *     $timezone - The default time zone.
     */
    function install_help($timezone) {
        return <<<HELP
Installs Chyrp from the command line.

Usage: php install.php --option=value ...

Every option can also be an environment variable: CHYRP_ and the option's
name in capitals with underscores, e.g. CHYRP_DB_HOST for --db-host.
Options win over environment variables.

Database:
  --db-adapter=NAME            mysql, mariadb, pgsql or sqlite (required)
  --db-host=HOST               Default: localhost
  --db-port=PORT               Default: the database's usual port
  --db-name=NAME               The database, or for sqlite the path of its
                               file (required)
  --db-user=NAME
  --db-password=TEXT
  --db-password-file=PATH      Reads the password from a file
                               (or CHYRP_DB_PASSWORD_FILE)
  --db-prefix=TEXT             Put before each table's name

Site:
  --site-url=URL               Where the site is, e.g. https://example.com/blog
                               (required)
  --site-name=TEXT             Default: My Awesome Site
  --site-description=TEXT
  --site-email=ADDRESS         Default: the admin's e-mail address
  --timezone=ZONE              Default: $timezone

First user, an administrator:
  --admin-login=NAME           Default: admin
  --admin-email=ADDRESS        Default: the site's e-mail address
  --admin-password=TEXT        Or "generate" to make one, which is printed once
                               (required)
  --admin-password-file=PATH   Reads the password from a file
                               (or CHYRP_ADMIN_PASSWORD_FILE)

Give --site-email, --admin-email or both.

Exit status:
  0  Chyrp is installed
  1  The install stopped part way
  2  An option is missing or wrong
  3  Chyrp is installed here already
  4  PHP or this folder doesn't meet the requirements
  5  The database can't be reached

HELP;
    }

    /**
     * Function: install_command
     * Installs Chyrp from the command line, with the same steps as the browser.
     *
     * Parameters:
     *     $args - The command line arguments, without the script's name.
     *
     * Returns:
     *     The exit status. <install_help> lists them.
     */
    function install_command($args) {
        $options = array('db-adapter', 'db-host', 'db-port', 'db-name', 'db-user', 'db-password', 'db-password-file', 'db-prefix',
                         'site-url', 'site-name', 'site-description', 'site-email', 'timezone',
                         'admin-login', 'admin-email', 'admin-password', 'admin-password-file');
        $timezone = date_default_timezone_get();
        $given = array();
        $value = array();

        for ($index = 0; $index < count($args); $index++) {
            $arg = $args[$index];

            if ($arg == '--help' or $arg == '-h') {
                echo install_help($timezone);
                return 0;
            }

            if (!preg_match('/^--([a-z-]+)(=(.*))?$/s', $arg, $match) or !in_array($match[1], $options))
                return install_stop(2, _f("Unknown option: %s\nRun php install.php --help to see the options.", array($arg)));

            if (isset($match[3]))
                $given[$match[1]] = $match[3];
            elseif (isset($args[$index + 1]))
                $given[$match[1]] = $args[++$index];
            else
                return install_stop(2, _f('The option --%s needs a value.', array($match[1])));
        }

        try {
            foreach ($options as $option)
                if (!str_ends_with($option, '-file'))
                    $value[$option] = install_value($given, $option);
        } catch (RuntimeException $error) {
            return install_stop(2, $error->getMessage());
        }

        $missing = array();
        foreach (array('db-adapter', 'db-name', 'site-url', 'admin-password') as $option)
            if (!isset($value[$option]) or $value[$option] === '')
                $missing[] = '--'.$option;

        if (oneof($value['site-email'], $value['admin-email'], '') === '')
            $missing[] = '--site-email or --admin-email';

        if (!empty($missing))
            return install_stop(2, _f("Missing: %s\nRun php install.php --help to see the options.", array(implode(', ', $missing))));

        $adapter = str_replace('mariadb', 'mysql', strtolower($value['db-adapter']));
        if (!in_array($adapter, array('mysql', 'pgsql', 'sqlite')))
            return install_stop(2, _f('Unknown database adapter: %s. Use mysql, mariadb, pgsql or sqlite.', array($value['db-adapter'])));

        $url = rtrim($value['site-url'], '/');
        if (!preg_match('~^https?://[^/?#\s]+(/[^?#\s]*)?$~i', $url))
            return install_stop(2, _f("The site's address must begin with http:// or https://: %s", array($value['site-url'])));

        if (isset($value['db-port']) and !install_port($value['db-port']))
            return install_stop(2, _f('The database port must be a number: %s', array($value['db-port'])));

        $timezone = oneof($value['timezone'], $timezone);
        if (!in_array($timezone, timezone_identifiers_list()))
            return install_stop(2, _f('Unknown time zone: %s', array($timezone)));

        $password = $value['admin-password'];
        $generated = ($password === 'generate');
        if ($generated)
            $password = random(24);

        $database = $value['db-name'];
        if ($adapter == 'sqlite' and !str_starts_with($database, '/') and realpath(dirname($database)))
            $database = realpath(dirname($database)).'/'.basename($database);

        $remote = ($adapter != 'sqlite');
        $answers = array('adapter'     => $adapter,
                         'host'        => $remote ? oneof($value['db-host'], 'localhost') : '',
                         'username'    => $remote ? (string) $value['db-user'] : '',
                         'password'    => $remote ? (string) $value['db-password'] : '',
                         'database'    => $database,
                         'prefix'      => (string) $value['db-prefix'],
                         'name'        => oneof($value['site-name'], __('My Awesome Site')),
                         'description' => (string) $value['site-description'],
                         'timezone'    => $timezone,
                         'login'       => oneof($value['admin-login'], 'admin'),
                         'password_1'  => $password,
                         'password_2'  => $password,
                         'email'       => oneof($value['site-email'], $value['admin-email']),
                         'admin_email' => oneof($value['admin-email'], $value['site-email']));

        if ($remote and isset($value['db-port']))
            $answers['port'] = (int) $value['db-port'];

        if ($errors = install_check($answers))
            return install_stop(2, $errors);

        $installed = installed();
        if ($installed === null)
            return install_stop(3, __('Chyrp is already installed, but it can\'t connect to its database. Check the "sql" settings in includes/config.yaml.php. To install Chyrp again, delete that file first.'));

        if ($installed)
            return install_stop(3, __('Chyrp is already correctly installed and configured.'));

        list($htaccess, $htaccess_has_chyrp) = install_htaccess($url);
        $errors = install_requirements($htaccess, $htaccess_has_chyrp);

        if (($adapter == 'mysql' and !class_exists('MySQLi') and !(class_exists('PDO') and in_array('mysql', PDO::getAvailableDrivers()))) or
            ($adapter != 'mysql' and !(class_exists('PDO') and in_array($adapter, PDO::getAvailableDrivers()))))
            $errors[] = _f("PHP can't use this database. Install PHP's %s extension.", array(($adapter == 'mysql') ? 'mysqli' : 'pdo_'.$adapter));

        if ($errors)
            return install_stop(4, $errors);

        if ($errors = install_connect($answers, $sql))
            return install_stop(5, $errors);

        install_stop(0, install_site($sql, $answers, $url, $htaccess, $htaccess_has_chyrp));

        echo _f('Chyrp is installed at %s.', array($url))."\n";

        if ($generated)
            echo _f('Password for %s: %s', array($answers['login'], $password))."\n";

        return 0;
    }

    # Prepare the Config interface.
    $config = Config::current();

    # Atlantic/Reykjavik is 0 offset. Set it so the timezones() function is
    # always accurate, even if the server has its own timezone settings.
    $default_timezone = oneof(ini_get("date.timezone"), "Atlantic/Reykjavik");
    set_timezone($default_timezone);

    if (COMMAND_LINE)
        exit(install_command(array_slice($argv, 1)));

    $protocol = (!empty($_SERVER['HTTPS']) and $_SERVER['HTTPS'] !== "off" or $_SERVER['SERVER_PORT'] == 443) ? "https://" : "http://" ;
    $url = $protocol.$_SERVER['HTTP_HOST'].str_replace("/install.php", "", $_SERVER['REQUEST_URI']);
    list($htaccess, $htaccess_has_chyrp) = install_htaccess($url);

    $installed = installed();

    if ($installed === null)
        error(__('Already Installed'),
              __('Chyrp is already installed, but it can\'t connect to its database. Check the "sql" settings in includes/config.yaml.php. To install Chyrp again, delete that file first.'));

    if ($installed)
        error(__('Already Installed'), __('Chyrp is already correctly installed and configured.'), array(), 403);

    $errors = install_requirements($htaccess, $htaccess_has_chyrp);

    if (!empty($_POST)) {
        $answers = $_POST;
        $port = trim((string) @$_POST['port']);
        unset($answers['port']);

        if ($port !== '' and $answers['adapter'] != 'sqlite')
            $answers['port'] = (int) $port;

        if (isset($answers['port']) and !install_port($port))
            $errors[] = _f('The database port must be a number: %s', array(fix($port)));
        else
            $errors = array_merge($errors, install_connect($answers, $sql));

        $errors = array_merge($errors, install_check($answers));

        if (empty($errors)) {
            $errors = install_site($sql, $answers, $url, $htaccess, $htaccess_has_chyrp);
            $installed = true;
        }
    }

    function value_fallback($index, $fallback = "") {
        echo (isset($_POST[$index])) ? fix($_POST[$index], true) : $fallback ;
    }
?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Strict//EN"
    "http://www.w3.org/TR/xhtml1/DTD/xhtml1-strict.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
    <head>
        <meta http-equiv="Content-type" content="text/html; charset=utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />
        <title>Chyrp Installer</title>
        <style type="text/css" media="screen">
            html, body, ul, ol, li,
            h1, h2, h3, h4, h5, h6,
            form, fieldset, a, p {
                margin: 0;
                padding: 0;
                border: 0;
            }
            html {
                font-size: 62.5%;
                -webkit-text-size-adjust: 100%;
                text-size-adjust: 100%;
            }
            body {
                font: normal 1.5em/1.5 Verdana, Helvetica, Arial, sans-serif;
                color: #626262;
                background: #e8e8e8;
                padding: 0 0 5em;
            }
            h2 {
                font-size: 1.25em;
                font-weight: bold;
            }
            input[type="password"], input[type="text"], textarea, select {
                box-sizing: border-box;
                font-size: 1.1em;
                width: 100%;
                padding: .3em;
                border: .1em solid #ddd;
            }
            select {
                width: 100%;
            }
            form hr {
                border: 0;
                padding-bottom: 1em;
                margin-bottom: 4em;
                border-bottom: .1em dashed #ddd;
            }
            form p {
                padding-bottom: 1em;
            }
            .sub {
                font-size: .8em;
                color: #777;
                font-weight: normal;
            }
            .sub.inline {
                float: left;
                margin-top: -1.5em !important;
            }
            .error {
                padding: .6em .8em .5em 2.75em;
                border-bottom: .1em solid #FBC2C4;
                color: #D12F19;
                background: #FBE3E4 url('./admin/themes/default/images/icons/failure.png') no-repeat .7em center;
            }
            .error.last {
                margin: 0 0 1em 0;
            }
            .window {
                max-width: 30em;
                background: #fff;
                padding: 2em;
                margin: 5em auto 0;
                border-radius: 2em;
            }
            h1 {
                color: #ccc;
                font-size: 3em;
                margin: .25em 0 .5em;
                text-align: center;
                line-height: 1;
            }
            code {
                color: #06B;
                font-family: Monaco, monospace;
                overflow-wrap: anywhere;
            }
            label {
                display: block;
                font-weight: bold;
                border-bottom: .1em dotted #ddd;
                margin-bottom: .2em;
            }
            .footer {
                color: #777;
                margin-top: 1em;
                font-size: .9em;
                text-align: center;
            }
            .error {
                color: #F22;
            }
            a:link, a:visited {
                color: #6B0;
            }
            a.big,
            button {
                background: #eee;
                margin-top: 2em;
                display: block;
                text-align: left;
                padding: .75em 1em;
                color: #777;
                text-shadow: #fff .1em .1em 0;
                font: normal 1em "Lucida Grande", Verdana, Helvetica, Arial, sans-serif;
                text-decoration: none;
                border: 0;
                cursor: pointer;
                border-radius: .5em;
            }
            button {
                width: 100%;
            }
            a.big:hover,
            button:hover {
                background: #f5f5f5;
            }
            a.big:active,
            button:active {
                background: #e0e0e0;
            }
            strong {
                font-weight: normal;
                color: #f00;
            }
            ol {
                margin: 0 0 2em 2em;
            }
            p {
                margin-bottom: 1em;
            }
            .center {
                text-align: center;
            }
            @media (max-width: 34em) {
                .window {
                    margin: 1em;
                    padding: 1.25em;
                    border-radius: 1em;
                }
                h1 {
                    font-size: 2.25em;
                }
                ol {
                    margin-left: 1.5em;
                }
            }
        </style>
        <script src="includes/lib/jquery.js" type="text/javascript" charset="utf-8"></script>
        <script src="includes/lib/plugins.js" type="text/javascript" charset="utf-8"></script>
        <script type="text/javascript">
            $(function(){
                $("#adapter").change(function(){
                    if ($(this).val() == "sqlite") {
                        $(document.createElement("span"))
                            .addClass("sub")
                            .css("display", "none")
                            .text("<?php echo __("(full path)"); ?>")
                            .appendTo("#database_field label")
                            .animate({ opacity: "show" })

                        $("#host_field, #port_field, #username_field, #password_field, #prefix_field")
                            .children()
                                .val("")
                                    .closest("div")
                                        .animate({ height: "hide", opacity: "hide" })
                    } else {
                        $("#database_field label .sub")
                            .animate({ opacity: "hide" },
                                function(){ $(this).remove() })

                        $("#host_field, #port_field, #username_field, #password_field, #prefix_field")
                            .parent()
                                .animate({ height: "show", opacity: "show" })
                    }
                })
            })
        </script>
    </head>
    <body>
        <?php foreach ($errors as $index => $error): ?>
        <div class="error<?php if ($index + 1 === count($errors)) echo " last"; ?>"><?php echo $error; ?></div>
        <?php endforeach; ?>
        <div class="window">
        <?php if (!$installed): ?>
            <form action="install.php" method="post" accept-charset="utf-8">
                <h1><?php echo __("Database Setup"); ?></h1>
                <p id="adapter_field">
                    <label for="adapter"><?php echo __("Adapter"); ?></label>
                    <select name="adapter" id="adapter">
                        <?php if ((class_exists("PDO") and in_array("mysql", PDO::getAvailableDrivers())) or
                                  class_exists("MySQLi") or function_exists("mysql_query")): ?>
                        <option value="mysql"<?php selected("mysql", fallback($_POST['adapter'], "mysql")); ?>>MySQL</option>
                        <?php endif; ?>
                        <?php if (class_exists("PDO") and in_array("sqlite", PDO::getAvailableDrivers())): ?>
                        <option value="sqlite"<?php selected("sqlite", fallback($_POST['adapter'], "mysql")); ?>>SQLite 3</option>
                        <?php endif; ?>
                        <?php if (class_exists("PDO") and in_array("pgsql", PDO::getAvailableDrivers())): ?>
                        <option value="pgsql"<?php selected("pgsql", oneof(@$_POST['adapter'], "mysql")); ?>>PostgreSQL</option>
                        <?php endif; ?>
                    </select>
                </p>
                <div<?php echo (isset($_POST['adapter']) and $_POST['adapter'] == "sqlite") ? ' style="display: none"' : "" ; ?>>
                    <p id="host_field">
                        <label for="host"><?php echo __("Host"); ?> <span class="sub"><?php echo __("(usually ok as \"localhost\")"); ?></span></label>
                        <input type="text" name="host" value="<?php value_fallback("host", ((isset($_ENV['DATABASE_SERVER'])) ? $_ENV['DATABASE_SERVER'] : "localhost")); ?>" id="host" />
                    </p>
                </div>
                <div<?php echo (isset($_POST['adapter']) and $_POST['adapter'] == 'sqlite') ? ' style="display: none"' : '' ; ?>>
                    <p id="port_field">
                        <label for="port"><?php echo __('Port'); ?> <span class="sub"><?php echo __('(optional)'); ?></span></label>
                        <input type="text" name="port" value="<?php value_fallback('port'); ?>" id="port" inputmode="numeric" />
                    </p>
                </div>
                <div<?php echo (isset($_POST['adapter']) and $_POST['adapter'] == "sqlite") ? ' style="display: none"' : "" ; ?>>
                    <p id="username_field">
                        <label for="username"><?php echo __("Username"); ?></label>
                        <input type="text" name="username" value="<?php value_fallback("username"); ?>" id="username" />
                    </p>
                </div>
                <div<?php echo (isset($_POST['adapter']) and $_POST['adapter'] == "sqlite") ? ' style="display: none"' : "" ; ?>>
                    <p id="password_field">
                        <label for="password"><?php echo __("Password"); ?></label>
                        <input type="password" name="password" value="<?php value_fallback("password"); ?>" id="password" />
                    </p>
                </div>
                <p id="database_field">
                    <label for="database"><?php echo __("Database"); ?> <?php echo (isset($_POST['adapter']) and $_POST['adapter'] == "sqlite") ? '<span class="sub">'.__("(full path)").'</span>' : "" ; ?></label>
                    <input type="text" name="database" value="<?php value_fallback("database"); ?>" id="database" />
                </p>
                <div<?php echo (isset($_POST['adapter']) and $_POST['adapter'] == "sqlite") ? ' style="display: none"' : "" ; ?>>
                    <p id="prefix_field">
                        <label for="prefix"><?php echo __("Table Prefix"); ?> <span class="sub"><?php echo __("(optional)"); ?></span></label>
                        <input type="text" name="prefix" value="<?php value_fallback("prefix"); ?>" id="prefix" />
                    </p>
                </div>

                <hr />

                <h1><?php echo __("Website Setup"); ?></h1>
                <p id="name_field">
                    <label for="name"><?php echo __("Site Name"); ?></label>
                    <input type="text" name="name" value="<?php value_fallback("name", __("My Awesome Site")); ?>" id="name" />
                </p>
                <p id="description_field">
                    <label for="description"><?php echo __("Description"); ?></label>
                    <textarea name="description" rows="2" cols="40"><?php value_fallback("description"); ?></textarea>
                </p>
                <p id="timezone_field">
                    <label for="timezone"><?php echo __("What time is it?"); ?></label>
                    <select name="timezone" id="timezone">
                    <?php foreach (timezones() as $zone): ?>
                        <option value="<?php echo $zone["name"]; ?>"<?php selected($zone["name"], oneof(@$_POST['timezone'], $default_timezone)); ?>>
                            <?php echo strftime_format('%I:%M %p on %B %d, %Y', $zone['now']); ?> &mdash;
                            <?php echo str_replace(array("_", "St "), array(" ", "St. "), $zone["name"]); ?>
                        </option>
                    <?php endforeach; ?>
                    </select>
                </p>

                <hr />

                <h1><?php echo __("Admin Account"); ?></h1>
                <p id="login_field">
                    <label for="login"><?php echo __("Username"); ?></label>
                    <input type="text" name="login" value="<?php value_fallback("login", "admin"); ?>" id="login" />
                </p>
                <p id="password_1_field">
                    <label for="password_1"><?php echo __("Password"); ?></label>
                    <input type="password" name="password_1" value="<?php value_fallback("password_1"); ?>" id="password_1" />
                </p>
                <p id="password_2_field">
                    <label for="password_2"><?php echo __("Password"); ?> <span class="sub"><?php echo __("(again)"); ?></span></label>
                    <input type="password" name="password_2" value="<?php value_fallback("password_2"); ?>" id="password_2" />
                </p>
                <p id="email_field">
                    <label for="email"><?php echo __("E-Mail Address"); ?></label>
                    <input type="text" name="email" value="<?php value_fallback("email"); ?>" id="email" />
                </p>

                <button type="submit"><?php echo __("Install! &rarr;"); ?></button>
            </form>
        <?php else: ?>
            <h1><?php echo __("Done!"); ?></h1>
            <p>
                <?php echo __("Chyrp has been successfully installed."); ?>
            </p>
            <h2><?php echo __("So, what now?"); ?></h2>
            <ol>
                <li><?php echo __("<strong>Delete install.php</strong>, you won't need it anymore."); ?></li>
            <?php if (!is_writable(INCLUDES_DIR."/caches")): ?>
                <li><?php echo __("Make the folder <code>/includes/caches</code> writable by the web server's user.").' '.writable_docs(); ?></li>
            <?php endif; ?>
                <li><a href="https://chyrp.net/extend/type/translation"><?php echo __('Look for a translation for your language.'); ?></a></li>
                <li><a href="https://chyrp.net/extend/type/module"><?php echo __('Install some Modules.'); ?></a></li>
                <li><a href="https://chyrp.net/extend/type/feather"><?php echo __('Find some Feathers you want.'); ?></a></li>
                <li><a href="README.markdown"><?php echo __("Read &#8220;Getting Started&#8221;"); ?></a></li>
            </ol>
            <a class="big" href="<?php echo $config->chyrp_url; ?>"><?php echo __("Take me to my site! &rarr;"); ?></a>
        <?php endif; ?>
        </div>
    </body>
</html>
