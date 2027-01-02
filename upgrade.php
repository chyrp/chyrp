<?php
    /**
     * File: Upgrader
     * A task-based general-purpose Chyrp upgrader.
     *
     * Performs upgrade functions based on individual tasks, and checks whether or not they need to be done.
     *
     * Version-agnostic. Completely safe to be run at all times, by whoever has the site's secure_hashkey,
     * or from the command line with `php upgrade.php`.
     */

    header("Content-type: text/html; charset=UTF-8");

    # Run from a terminal rather than for a web request. Web servers never use the cli SAPI.
    define('COMMAND_LINE', PHP_SAPI === 'cli' and !isset($_SERVER['REQUEST_METHOD']));

    if (version_compare(PHP_VERSION, '8.3.0', '<')) {
        if (COMMAND_LINE) {
            fwrite(STDERR, "Chyrp requires PHP 8.3 or newer. The upgrade cannot continue.\n");
            exit(1);
        }

        exit('Chyrp requires PHP 8.3 or newer. The upgrade cannot continue.');
    }

    if (COMMAND_LINE and count($argv) > 1) {
        if (in_array($argv[1], array('--help', '-h'))) {
            echo "Upgrades Chyrp from the command line: the same tasks as upgrade.php in the browser,\n".
                 "the enabled modules' and feathers' upgrades included, without asking for the key.\n".
                 "Run it as the user the web server runs as. Each task's result is printed.\n\n".
                 "Usage: php upgrade.php\n\n".
                 "Exit status:\n".
                 "  0  Every task succeeded, or there was nothing to do\n".
                 "  1  A task failed, or Chyrp isn't installed here\n".
                 "  2  Unknown option\n";
            exit(0);
        }

        fwrite(STDERR, "Unknown option: {$argv[1]}\nRun php upgrade.php --help to see how to use it.\n");
        exit(2);
    }

    define('DEBUG',        true);
    define('CHYRP_VERSION', "2.1.2");
    define('CACHE_TWIG',   false);
    define('JAVASCRIPT',   false);
    define('ADMIN',        false);
    define('AJAX',         false);
    define('XML_RPC',      false);
    define('TRACKBACK',    false);
    define('UPGRADING',    true);
    define('INSTALLING',   false);
    define('TESTER',       true);
    define('INDEX',        false);
    define('MAIN_DIR',     __DIR__);
    define('INCLUDES_DIR', __DIR__ ."/includes");
    define('MODULES_DIR',  MAIN_DIR."/modules");
    define('FEATHERS_DIR', MAIN_DIR."/feathers");
    define('THEMES_DIR',   MAIN_DIR."/themes");
    define('USE_ZLIB',     true);

    if (COMMAND_LINE)
        ini_set('display_errors', 'stderr');
    elseif (!AJAX and
            extension_loaded('zlib') and
            !ini_get('zlib.output_compression') and
            isset($_SERVER['HTTP_ACCEPT_ENCODING']) and
            substr_count($_SERVER['HTTP_ACCEPT_ENCODING'], 'gzip') and
            USE_ZLIB) {
        ob_start("ob_gzhandler");
        header("Content-Encoding: gzip");
    } else
        ob_start();

    /**
     * Function: config_file
     * Returns what config file their install is set up for.
     */
    function config_file() {
        if (file_exists(INCLUDES_DIR."/config.yaml.php"))
            return INCLUDES_DIR."/config.yaml.php";

        if (file_exists(INCLUDES_DIR."/config.yml.php"))
            return INCLUDES_DIR."/config.yml.php";

        if (file_exists(INCLUDES_DIR."/config.php"))
            return INCLUDES_DIR."/config.php";

        if (COMMAND_LINE) {
            fwrite(STDERR, "Chyrp isn't installed here: includes/config.yaml.php is missing.\n");
            exit(1);
        }

        exit("Config file not found.");
    }

    /**
     * Function: database_file
     * Returns what database config file their install is set up for.
     */
    function database_file() {
        if (file_exists(INCLUDES_DIR."/database.yaml.php"))
            return INCLUDES_DIR."/database.yaml.php";

        if (file_exists(INCLUDES_DIR."/database.yml.php"))
            return INCLUDES_DIR."/database.yml.php";

        if (file_exists(INCLUDES_DIR."/database.php"))
            return INCLUDES_DIR."/database.php";

        return false;
    }

    /**
     * Function: using_yaml
     * Are they using YAML config storage?
     */
    function using_yaml() {
        return (basename(config_file()) != "config.php" and basename(database_file()) != "database.php") or !database_file();
    }

    # Evaluate the code in their config files, but with the classes renamed, so we can safely retrieve the values.
    if (!using_yaml()) {
        eval(str_replace(array("<?php", "?>", "Config"),
                         array("", "", "OldConfig"),
                         file_get_contents(config_file())));

        if (database_file())
            eval(str_replace(array("<?php", "?>", "SQL"),
                             array("", "", "OldSQL"),
                             file_get_contents(database_file())));
    }

    # File: Helpers
    # Various functions used throughout Chyrp's code.
    require_once INCLUDES_DIR."/helpers.php";

    # The tasks print HTML for the browser. The command line gets it as text, each line as soon as it's printed.
    if (COMMAND_LINE)
        ob_start('plain_text', 1);

    # File: Helpers: Schema
    # Database indexes that the upgrader adds.
    require_once INCLUDES_DIR.'/helpers/schema.php';

    # File: Translation
    # See Also:
    #     <Translation>
    require_once INCLUDES_DIR.'/class/Translation.php';

    # File: YAML
    # Horde YAML parsing library.
    require_once INCLUDES_DIR."/lib/YAML.php";

    # File: SQL
    # See Also:
    #     <SQL>
    require INCLUDES_DIR."/class/SQL.php";

    /**
     * Class: Config
     * Handles writing to whichever config file they're using.
     */
    class Config {
        # Array: $yaml
        # Stores all of the YAML data.
        static $yaml = array("config" => array(),
                             "database" => array());

        /**
         * Function: get
         * Returns a config setting.
         *
         * Parameters:
         *     $setting - The setting to return.
         */
        static function get($setting) {
            return (isset(Config::$yaml["config"][$setting])) ? Config::$yaml["config"][$setting] : false ;
        }

        /**
         * Function: set
         * Sets a config setting.
         *
         * Parameters:
         *     $setting - The config setting to set.
         *     $value - The value for the setting.
         *     $message - The message to display with test().
         */
        static function set($setting, $value, $message = null) {
            if (array_key_exists($setting, Config::$yaml['config']) and Config::$yaml['config'][$setting] == $value) return;

            if (!isset($message))
                $message = _f('Setting %s...', array($setting));

            Config::$yaml["config"][$setting] = $value;

            $protection = "<?php header(\"Status: 403\"); exit(\"Access denied.\"); ?>\n";

            $dump = $protection.YAML::dump(Config::$yaml['config'], array('types' => true));

            echo $message.test(@file_put_contents(INCLUDES_DIR."/config.yaml.php", $dump));
        }

        /**
         * Function: check
         * Does a config exist?
         *
         * Parameters:
         *     $setting - Name of the config to check.
         */
        static function check($setting) {
            return (isset(Config::$yaml["config"][$setting]));
        }

        /**
         * Function: fallback
         * Sets a config setting to $value if it does not exist.
         *
         * Parameters:
         *     $setting - The config setting to set.
         *     $value - The value for the setting.
         *     $message - The message to display with test().
         */
        static function fallback($setting, $value, $message = null) {
            if (!isset($message))
                $message = _f("Adding %s setting...", array($setting));

            if (!self::check($setting))
                echo self::set($setting, $value, $message);
        }

        /**
         * Function: remove
         * Removes a setting if it exists.
         *
         * Parameters:
         *     $setting - The setting to remove.
         */
        static function remove($setting) {
            if (!array_key_exists($setting, Config::$yaml['config'])) return;

            unset(Config::$yaml["config"][$setting]);

            $protection = "<?php header(\"Status: 403\"); exit(\"Access denied.\"); ?>\n";

            $dump = $protection.YAML::dump(Config::$yaml['config'], array('types' => true));

            echo _f("Removing %s setting...", array($setting)).
                 test(@file_put_contents(INCLUDES_DIR."/config.yaml.php", $dump));
        }
    }

    if (using_yaml()) {
        try {
            Config::$yaml['config'] = YAML::loadString(preg_replace('/<\?php.+?\?>\n?/s', '', file_get_contents(config_file()), 1));
        } catch (Throwable $e) {
            unreadable_config();
        }

        if (empty(Config::$yaml['config']))
            unreadable_config();

        if (database_file())
            Config::$yaml['database'] = YAML::loadString(preg_replace('/<\?php.+?\?>\n?/s', '', file_get_contents(database_file()), 1));
        else
            Config::$yaml["database"] = oneof(@Config::$yaml["config"]["sql"], array());
    } else {
        # $config and $sql here are loaded from the eval()'s above.

        foreach ($config as $name => $val)
            Config::$yaml["config"][$name] = $val;

        foreach ($sql as $name => $val)
            Config::$yaml["database"][$name] = $val;
    }

    load_translator("chyrp", INCLUDES_DIR."/locale/".Config::get("locale").".mo");

    /**
     * Function: test
     * Attempts to perform a task, and displays a "success" or "failed" message determined by the outcome.
     *
     * Parameters:
     *     $try - The task to attempt. Should return something that evaluates to true or false.
     *     $message - Message to display for the test.
     */
    function test($try, $message = "") {
        $sql = SQL::current();

        if (!empty($sql->error)) {
            $message.= "\n".fix(($sql->error instanceof Throwable) ? $sql->error->getMessage() : $sql->error)."\n\n";
            $sql->error = "";
        }

        $info = $message;

        if ($try)
            return " <span class=\"yay\">".__("success!")."</span>\n";

        failed_tasks(true);
        return ' <span class="boo">'.__('failed!')."</span>\n".$info;
    }

    /**
     * Function: failed_tasks
     * Counts the tasks that failed.
     *
     * Parameters:
     *     $failed - Count one more?
     *
     * Returns:
     *     How many tasks failed so far.
     */
    function failed_tasks($failed = false) {
        static $count = 0;

        if ($failed)
            $count++;

        return $count;
    }

    /**
     * Function: save_backup
     * Saves the rows of a table that could not be put back in a PHP file that only shows "Access denied." when it's opened
     * in a browser, and says where it is.
     *
     * Parameters:
     *     $table - The table's name.
     *     $rows - The table's rows.
     */
    function save_backup($table, $rows) {
        $name = 'backup-'.$table.'-'.random(16).'.php';
        $contents = "<?php header(\"Status: 403\"); exit(\"Access denied.\"); __halt_compiler();\n".var_export($rows, true)."\n";

        echo ' - '._f('Saving the rows of the `%s` table...', array($table));

        foreach (array('includes/'.$name, $name) as $file)
            if (@file_put_contents(MAIN_DIR.'/'.$file, $contents) !== false) {
                echo test(true).'   '._f('They are in %s, after its first line. Delete that file once they are back in the database.', array($file))."\n";
                return true;
            }

        echo test(false);
        return false;
    }

    #---------------------------------------------
    # Upgrading Actions
    #---------------------------------------------

    /**
     * Function: warn_old_backups
     * Points out the table backups that older upgraders left in the site's folder, where anyone can open them.
     */
    function warn_old_backups() {
        foreach (array('_users.bak.txt', '_posts.bak.txt') as $file)
            if (file_exists(MAIN_DIR.'/'.$file))
                echo '<span class="boo">'._f('%s, left by an earlier upgrade, can be opened by anyone. Keep a copy outside the site if you still need it, then delete it from the server.', array($file))."</span>\n";
    }

    /**
     * Function: fix_htaccess
     * Repairs their .htaccess file.
     */
    function fix_htaccess() {
        $url = COMMAND_LINE ?
            (string) oneof(Config::get('chyrp_url'), Config::get('url')) :
            'http://'.$_SERVER['HTTP_HOST'].str_replace('/upgrade.php', '', $_SERVER['REQUEST_URI']) ;
        $index = (parse_url($url, PHP_URL_PATH)) ? "/".trim(parse_url($url, PHP_URL_PATH), "/")."/" : "/" ;

        if (file_exists(MAIN_DIR.'/.htaccess') and htaccess_has_rules(file_get_contents(MAIN_DIR.'/.htaccess'), $index))
            return;

        $htaccess = htaccess_rules($index);

        if (!file_exists(MAIN_DIR."/.htaccess"))
            echo __("Generating .htaccess file...").
                 test(@file_put_contents(MAIN_DIR.'/.htaccess', $htaccess), __("Make Chyrp's folder and the <code>.htaccess</code> file in it writable by the web server's user, then run the upgrader again.")."\n".writable_docs()."\n");
        else
            echo __("Appending to .htaccess file...").
                 test(@file_put_contents(MAIN_DIR.'/.htaccess', "\n\n".$htaccess, FILE_APPEND), __("Make Chyrp's folder and the <code>.htaccess</code> file in it writable by the web server's user, then run the upgrader again.")."\n".writable_docs()."\n");
    }

    /**
     * Function: tweets_to_posts
     * Enacts the "tweet" to "post" rename.
     *
     * Versions: 1.0.2 => 1.0.3
     */
    function tweets_to_posts() {
        if (SQL::current()->query("SELECT * FROM __tweets"))
            echo __("Renaming tweets table to posts...").
                 test(SQL::current()->query("RENAME TABLE __tweets TO __posts"));

        if (SQL::current()->query("SELECT add_tweet FROM __groups"))
            echo __("Renaming add_tweet permission to add_post...").
                 test(SQL::current()->query("ALTER TABLE __groups CHANGE add_tweet add_post TINYINT(1) NOT NULL DEFAULT '0'"));

        if (SQL::current()->query("SELECT edit_tweet FROM __groups"))
            echo __("Renaming edit_tweet permission to edit_post...").
                 test(SQL::current()->query("ALTER TABLE __groups CHANGE edit_tweet edit_post TINYINT(1) NOT NULL DEFAULT '0'"));

        if (SQL::current()->query("SELECT delete_tweet FROM __groups"))
            echo __("Renaming delete_tweet permission to delete_post...").
                 test(SQL::current()->query("ALTER TABLE __groups CHANGE delete_tweet delete_post TINYINT(1) NOT NULL DEFAULT '0'"));

        if (Config::check("tweets_per_page")) {
            Config::fallback("posts_per_page", Config::get("tweets_per_page"));
            Config::remove("tweets_per_page");
        }

        if (Config::check("tweet_url")) {
            Config::fallback("post_url", Config::get("tweet_url"));
            Config::remove("tweet_url");
        }

        if (Config::check("rss_tweets")) {
            Config::fallback("rss_posts", Config::get("rss_posts"));
            Config::remove("rss_tweets");
        }
    }

    /**
     * Function: pages_parent_id_column
     * Adds the @parent_id@ column to the "pages" table.
     *
     * Versions: 1.0.3 => 1.0.4
     */
    function pages_parent_id_column() {
        if (SQL::current()->query("SELECT parent_id FROM __pages"))
            return;

        echo __("Adding parent_id column to pages table...").
             test(SQL::current()->query("ALTER TABLE __pages ADD parent_id INTEGER NOT NULL DEFAULT '0'"));
    }

    /**
     * Function: pages_list_order_column
     * Adds the @list_order@ column to the "pages" table.
     *
     * Versions: 1.0.4 => 1.1.0
     */
    function pages_list_order_column() {
        if (SQL::current()->query("SELECT list_order FROM __pages"))
            return;

        echo __("Adding list_order column to pages table...").
             test(SQL::current()->query("ALTER TABLE __pages ADD list_order INTEGER NOT NULL DEFAULT '0'"));
    }

    /**
     * Function: remove_beginning_slash_from_post_url
     * Removes the slash at the beginning of the post URL setting.
     */
    function remove_beginning_slash_from_post_url() {
        if (substr(Config::get("post_url"), 0, 1) == "/")
            Config::set("post_url", ltrim(Config::get("post_url"), "/"));
    }

    /**
     * Function: move_yml_yaml
     * Renames config.yml.php to config.yaml.php.
     *
     * Versions: 1.1.2 => 1.1.3
     */
    function move_yml_yaml() {
        if (file_exists(INCLUDES_DIR."/config.yml.php"))
            echo __("Moving /includes/config.yml.php to /includes/config.yaml.php...").
                 test(@rename(INCLUDES_DIR.'/config.yml.php', INCLUDES_DIR.'/config.yaml.php'), __("Make the <code>includes</code> folder and the settings file in it writable by the web server's user, then run the upgrader again.")."\n".writable_docs()."\n");
    }

    /**
     * Function: update_protection
     * Updates the PHP protection code in the config file.
     */
    function update_protection() {
        if (!file_exists(INCLUDES_DIR."/config.yaml.php") or
            substr_count(file_get_contents(INCLUDES_DIR."/config.yaml.php"),
                         "<?php header(\"Status: 403\"); exit(\"Access denied.\"); ?>"))
            return;

        $contents = file_get_contents(INCLUDES_DIR."/config.yaml.php");
        $new_error = preg_replace("/<\?php (.+) \?>/",
                                  "<?php header(\"Status: 403\"); exit(\"Access denied.\"); ?>",
                                  $contents);

        echo __("Updating protection code in config.yaml.php...").
             test(@file_put_contents(INCLUDES_DIR.'/config.yaml.php', $new_error), __("Make the <code>includes</code> folder and the settings file in it writable by the web server's user, then run the upgrader again.")."\n".writable_docs()."\n");
    }

    /**
     * Function: theme_default_to_stardust
     * Changes their theme from "default" to "stardust", or leaves it alone if they're not using "default".
     *
     * Versions: 1.1.3.2 => 2.0
     */
    function theme_default_to_stardust() {
        if (Config::get("theme") != "default") return;
        Config::set("theme", "stardust");
    }

    /**
     * Function: theme_firecrest_to_stardust
     * Changes the theme from "firecrest" to "stardust" if Firecrest isn't there any more.
     *
     * Versions: 2.5 => 2.6
     */
    function theme_firecrest_to_stardust() {
        if (Config::get('theme') == 'firecrest' and !file_exists(THEMES_DIR.'/firecrest/info.yaml'))
            Config::set('theme', 'stardust', __('Changing the theme from Firecrest to Stardust...'));
    }

    /**
     * Function: default_db_adapter_to_mysql
     * Adds an "adapter" SQL setting if it doesn't exist, and sets it to "mysql".
     *
     * Versions: 1.1.3.2 => 2.0
     */
    function default_db_adapter_to_mysql() {
        $sql = SQL::current();
        if (isset($sql->adapter)) return;
        $sql->set("adapter", "mysql");
    }

    /**
     * Function: move_upload
     * Renames the "upload" directory to "uploads".
     */
    function move_upload() {
        if (file_exists(MAIN_DIR."/upload") and !file_exists(MAIN_DIR."/uploads"))
            echo __('Renaming /upload directory to /uploads...').test(@rename(MAIN_DIR.'/upload', MAIN_DIR.'/uploads'), __("Make Chyrp's folder writable by the web server's user, then run the upgrader again.")."\n".writable_docs()."\n");
    }

    /**
     * Function: make_posts_xml
     * Updates all of the post XML data to well-formed non-CDATAized XML.
     *
     * Versions: 1.1.3.2 => 2.0
     */
    function make_posts_safe() {
        if (!$posts = SQL::current()->query("SELECT * FROM __posts"))
            return;

        if (!SQL::current()->query("SELECT xml FROM __posts"))
            return;

        function clean_xml(&$input) {
            $input = trim($input);
        }

        while ($post = $posts->fetchObject()) {
            if (!substr_count($post->xml, "<![CDATA["))
                continue;

            $post->xml = str_replace("<![CDATA[]]>", "", $post->xml);

            $xml = simplexml_load_string($post->xml, "SimpleXMLElement", LIBXML_NOCDATA);

            $parse = xml2arr($xml);

            array_walk_recursive($parse, "clean_xml");

            $new_xml = new SimpleXMLElement("<post></post>");
            arr2xml($new_xml, $parse);

            echo _f("Sanitizing XML data of post #%d...", array($post->id)).
                 test(SQL::current()->update("posts",
                                             array("id" => $post->id),
                                             array("xml" => $new_xml->asXML())));
        }
    }

    /**
     * Function: rss_posts_to_feed_items
     * Rename the feed items setting.
     *
     * Versions: 1.1.3.2 => 2.0
     */
    function rss_posts_to_feed_items() {
        if (!Config::check("rss_posts"))
            return;

        Config::fallback("feed_items", Config::get("rss_posts"));
        Config::remove("rss_posts");
    }

    /**
     * Function: update_groups_to_yaml
     * Updates the groups to use YAML-based permissions instead of table columns.
     *
     * Versions: 1.1.3.2 => 2.0
     */
    function update_groups_to_yaml() {
        if (!SQL::current()->query("SELECT view_site FROM __groups")) return;

        $get_groups = SQL::current()->query("SELECT * FROM __groups");
        echo __("Backing up current groups table...").test($get_groups);
        if (!$get_groups) return;

        $groups = array();
        # Generate an array of groups, name => permissions.
        while ($group = $get_groups->fetchObject()) {
            $groups[$group->name] = array("permissions" => array());
            foreach ($group as $key => $val)
                if ($key != "name" and $key != "id" and $val)
                    $groups[$group->name]["permissions"][] = $key;
                elseif ($key == "id")
                    $groups[$group->name]["id"] = $val;
        }

        # Convert permissions array to a YAML dump.
        foreach ($groups as $key => &$val)
            $val["permissions"] = YAML::dump($val["permissions"]);

        $drop_groups = SQL::current()->query("DROP TABLE __groups");
        echo __("Dropping old groups table...").test($drop_groups);
        if (!$drop_groups) return;

        $groups_table = SQL::current()->query("CREATE TABLE __groups (
                                                   id INTEGER PRIMARY KEY AUTO_INCREMENT,
                                                   name VARCHAR(100) DEFAULT '',
                                                   permissions LONGTEXT,
                                                   UNIQUE (name)
                                               ) DEFAULT CHARSET=utf8");
        echo __("Creating new groups table...").test($groups_table);
        if (!$groups_table) return;

        foreach($groups as $name => $values)
            echo _f("Restoring group \"%s\"...", array($name)).
                 test(SQL::current()->insert("groups",
                                             array("id" => $values["id"],
                                                   "name" => $name,
                                                   "permissions" => $values["permissions"])));
    }

    /**
     * Function: add_permissions_table
     * Creates the "permissions" table and fills it in with the default set.
     *
     * Versions: 1.1.3.2 => 2.0
     */
    function add_permissions_table() {
        if (SQL::current()->query("SELECT * FROM __permissions")) return;

        $permissions_table = SQL::current()->query("CREATE TABLE __permissions (
                                                        id VARCHAR(100) DEFAULT '' PRIMARY KEY,
                                                        name VARCHAR(100) DEFAULT ''
                                                    ) DEFAULT CHARSET=utf8");
        echo __("Creating new permissions table...").test($permissions_table);
        if (!$permissions_table) return;

        $permissions = array("change_settings" => "Change Settings",
                             "toggle_extensions" => "Toggle Extensions",
                             "view_site" => "View Site",
                             "view_private" => "View Private Posts",
                             "view_draft" => "View Drafts",
                             "view_own_draft" => "View Own Drafts",
                             "add_post" => "Add Posts",
                             "add_draft" => "Add Drafts",
                             "edit_post" => "Edit Posts",
                             "edit_draft" => "Edit Drafts",
                             "edit_own_post" => "Edit Own Posts",
                             "edit_own_draft" => "Edit Own Drafts",
                             "delete_post" => "Delete Posts",
                             "delete_draft" => "Delete Drafts",
                             "delete_own_post" => "Delete Own Posts",
                             "delete_own_draft" => "Delete Own Drafts",
                             "add_page" => "Add Pages",
                             "edit_page" => "Edit Pages",
                             "delete_page" => "Delete Pages",
                             "add_user" => "Add Users",
                             "edit_user" => "Edit Users",
                             "delete_user" => "Delete Users",
                             "add_group" => "Add Groups",
                             "edit_group" => "Edit Groups",
                             "delete_group" => "Delete Groups");

        foreach ($permissions as $id => $name)
            echo _f("Inserting permission \"%s\"...", array($name)).
                 test(SQL::current()->insert("permissions",
                                             array("id" => $id,
                                                   "name" => $name)));
    }

    /**
     * Function: add_sessions_table
     * Creates the "sessions" table.
     *
     * Versions: 1.1.3.2 => 2.0
     */
    function add_sessions_table() {
        if (SQL::current()->query("SELECT * FROM __sessions")) return;

        echo __("Creating `sessions` table...").
             test(SQL::current()->query("CREATE TABLE __sessions (
                                             id VARCHAR(40) DEFAULT '',
                                             data LONGTEXT,
                                             user_id INTEGER DEFAULT '0',
                                             created_at DATETIME DEFAULT NULL,
                                             updated_at DATETIME DEFAULT NULL,
                                             PRIMARY KEY (id)
                                         ) DEFAULT CHARSET=utf8") or die(mysql_error()));
    }

    /**
     * Function: update_permissions_table
     * Updates the "permissions" table from ## (id) => foo_bar (name) to foo_bar (id) => Foo Bar (name).
     *
     * Versions: 2.0b => 2.0
     */
    function update_permissions_table() {
        # If there are any non-numeric IDs in the permissions database, assume this is already done.
        $check = SQL::current()->query("SELECT * FROM __permissions");
        while ($row = $check->fetchObject())
            if (!is_numeric($row->id))
                return;

        $permissions_backup = array();
        $get_permissions = SQL::current()->query("SELECT * FROM __permissions");
        echo __("Backing up current permissions table...").test($get_permissions);
        if (!$get_permissions) return;

        while ($permission = $get_permissions->fetchObject())
            $permissions_backup[] = $permission->name;

        $drop_permissions = SQL::current()->query("DROP TABLE __permissions");
        echo __("Dropping old permissions table...").test($drop_permissions);
        if (!$drop_permissions) return;

        echo __("Creating new permissions table...").
             test(SQL::current()->query("CREATE TABLE IF NOT EXISTS __permissions (
                                             id VARCHAR(100) DEFAULT '' PRIMARY KEY,
                                             name VARCHAR(100) DEFAULT ''
                                         ) DEFAULT CHARSET=utf8"));

        $permissions = array("change_settings" => "Change Settings",
                             "toggle_extensions" => "Toggle Extensions",
                             "view_site" => "View Site",
                             "view_private" => "View Private Posts",
                             "view_draft" => "View Drafts",
                             "view_own_draft" => "View Own Drafts",
                             "add_post" => "Add Posts",
                             "add_draft" => "Add Drafts",
                             "edit_post" => "Edit Posts",
                             "edit_draft" => "Edit Drafts",
                             "edit_own_post" => "Edit Own Posts",
                             "edit_own_draft" => "Edit Own Drafts",
                             "delete_post" => "Delete Posts",
                             "delete_draft" => "Delete Drafts",
                             "delete_own_post" => "Delete Own Posts",
                             "delete_own_draft" => "Delete Own Drafts",
                             "add_page" => "Add Pages",
                             "edit_page" => "Edit Pages",
                             "delete_page" => "Delete Pages",
                             "add_user" => "Add Users",
                             "edit_user" => "Edit Users",
                             "delete_user" => "Delete Users",
                             "add_group" => "Add Groups",
                             "edit_group" => "Edit Groups",
                             "delete_group" => "Delete Groups");

        foreach ($permissions_backup as $id) {
            $name = isset($permissions[$id]) ? $permissions[$id] : camelize($id, true);
            echo _f("Restoring permission \"%s\"...", array($name)).
                 test(SQL::current()->insert("permissions",
                                             array("id" => $id,
                                                   "name" => $name)));
        }

    }

    /**
     * Function: update_custom_routes
     * Updates the custom routes to be path => action instead of # => path.
     *
     * Versions: 2.0rc1 => 2.0rc2
     */
    function update_custom_routes() {
        $custom_routes = Config::get("routes");
        if (empty($custom_routes)) return;

        $new_routes = array();
        foreach ($custom_routes as $key => $route) {
            if (!is_int($key))
                return;

            $split = array_filter(explode("/", $route));

            if (!isset($split[0]))
                return;

            echo _f("Updating custom route %s to new format...", array($route)).
                 test(isset($split[0]) and $new_routes[$route] = $split[0]);
        }

        Config::set("routes", $new_routes, "Setting new custom routes configuration...");
    }

    /**
     * Function: remove_database_config_file
     * Removes the database.yaml.php file, which is merged into config.yaml.php.
     *
     * Versions: 2.0rc1 => 2.0rc2
     */
    function remove_database_config_file() {
        if (file_exists(INCLUDES_DIR."/database.yaml.php"))
            echo __("Removing database.yaml.php file...").
                 test(@unlink(INCLUDES_DIR."/database.yaml.php"), __("Try deleting it manually."));
    }

    /**
     * Function: rename_database_setting_to_sql
     * Renames the "database" config setting to "sql".
     */
    function rename_database_setting_to_sql() {
        if (Config::check("sql")) return;
        Config::set("sql", Config::get("database"));
        Config::remove("database");
    }

    /**
     * Function: update_post_status_column
     * Updates the @status@ column on the "posts" table to be a generic varchar field instead of enum.
     *
     * Versions: 2.0rc1 => 2.0rc2
     */
    function update_post_status_column() {
        $sql = SQL::current();
        if (!$column = $sql->query("SHOW COLUMNS FROM __posts WHERE Field = 'status'"))
             return;

        if ($column->fetchObject()->Type == "varchar(32)")
            return;

        echo __("Updating `status` column on `posts` table...")."\n";

        echo " - ".__("Backing up `posts` table...").
             test($backup = $sql->select("posts"));

        if (!$backup)
            return;

        $backups = $backup->fetchAll();

        echo " - ".__("Dropping `posts` table...").
             test($drop = $sql->query("DROP TABLE __posts"));

        if (!$drop)
            return;

        echo " - ".__("Creating `posts` table...").
             test($create = $sql->query("CREATE TABLE IF NOT EXISTS __posts (
                                             id INTEGER PRIMARY KEY AUTO_INCREMENT,
                                             xml LONGTEXT,
                                             feather VARCHAR(32) DEFAULT '',
                                             clean VARCHAR(128) DEFAULT '',
                                             url VARCHAR(128) DEFAULT '',
                                             pinned TINYINT(1) DEFAULT 0,
                                             status VARCHAR(32) DEFAULT 'public',
                                             user_id INTEGER DEFAULT 0,
                                             created_at DATETIME DEFAULT NULL,
                                             updated_at DATETIME DEFAULT NULL
                                         ) DEFAULT CHARSET=utf8"));

        if (!$create)
            return save_backup('posts', $backups);

        foreach ($backups as $backup) {
            echo " - "._f("Restoring post #%d...", array($backup["id"])).
                 test($insert = $sql->insert('posts', $backup));

            if (!$insert)
                return save_backup('posts', $backups);
        }

        echo " -".test(true);
    }

    /**
     * Function: add_post_attributes_table
     * Adds the "post_attributes" table.
     *
     * Versions: 2.0rc1 => 2.0rc2
     */
    function add_post_attributes_table() {
        $sql = SQL::current();
        if ($sql->select("post_attributes"))
            return;

        echo __("Creating `post_attributes` table...").
             test($sql->query("CREATE TABLE __post_attributes (
                                   post_id INTEGER NOT NULL ,
                                   name VARCHAR(100) DEFAULT '',
                                   value LONGTEXT,
                                   PRIMARY KEY (post_id, name)
                               ) DEFAULT CHARSET=utf8"));
    }

    /**
     * Function: post_xml_to_db
     * Migrates the XML post attributes to the "post_attributes" table.
     *
     * Versions: 2.0rc1 => 2.0rc2
     */
    function post_xml_to_db() {
        $sql = SQL::current();
        if (!$rows = $sql->query("SELECT id, xml FROM __posts"))
            return;

        function insert_attributes($sql, $row, $xml, &$inserts) {
            foreach ($xml as $name => $value) {
                if (is_array($value))
                    $value = YAML::dump($value);

                if (!$sql->insert("post_attributes",
                                  array("post_id" => $row["id"],
                                        "name" => $name,
                                        "value" => $value))) {
                    $error = $sql->error;

                    # Clear successful attribute insertions so the
                    # user can try again without primary key conflicts.
                    foreach ($inserts as $insertion)
                        $sql->delete("post_attributes",
                                     array("post_id" => $insertion["id"],
                                           "name" => $insertion["name"]));

                    $sql->error = $error;
                    return false;
                } else
                    $inserts[] = array("id" => $row["id"],
                                       "name" => $name);
            }

            return true;
        }

        $results = array();
        foreach ($rows->fetchAll() as $row) {
            if (empty($row["xml"]))
                continue;

            $xml = xml2arr(new SimpleXMLElement($row["xml"]));
            $inserts = array();
            echo _f("Migrating attributes of post #%d...", array($row["id"])).
                 test($results[] = insert_attributes($sql, $row, $xml, $inserts));
        }

        if (!in_array(false, $results)) {
            echo __("Removing `xml` column from `posts` table...")."\n";

            echo " - ".__("Backing up `posts` table...").
                 test($backup = $sql->select("posts"));

            if (!$backup)
                return;

            $backups = $backup->fetchAll();

            echo " - ".__("Dropping `posts` table...").
                 test($drop = $sql->query("DROP TABLE __posts"));

            if (!$drop)
                return;

            echo " - ".__("Creating `posts` table...").
                 test($create = $sql->query("CREATE TABLE IF NOT EXISTS __posts (
                                                 id INTEGER PRIMARY KEY AUTO_INCREMENT,
                                                 feather VARCHAR(32) DEFAULT '',
                                                 clean VARCHAR(128) DEFAULT '',
                                                 url VARCHAR(128) DEFAULT '',
                                                 pinned TINYINT(1) DEFAULT 0,
                                                 status VARCHAR(32) DEFAULT 'public',
                                                 user_id INTEGER DEFAULT 0,
                                                 created_at DATETIME DEFAULT NULL,
                                                 updated_at DATETIME DEFAULT NULL
                                             ) DEFAULT CHARSET=utf8"));

            if (!$create)
                return save_backup('posts', $backups);

            foreach ($backups as $backup) {
                unset($backup["xml"]);
                echo " - "._f("Restoring post #%d...", array($backup["id"])).
                     test($insert = $sql->insert("posts", $backup));

                if (!$insert)
                    return save_backup('posts', $backups);
            }

            echo " -".test(true);
        }
    }

    /**
     * Function: add_group_id_to_permissions
     * Adds the @group_id@ column to the "permissions" table.
     *
     * Versions: 2.0rc1 => 2.0rc2
     */
    function add_group_id_to_permissions() {
        $sql = SQL::current();
        if ($sql->select("permissions", "group_id"))
            return;

        echo __("Backing up permissions...").
             test($permissions = $sql->select("permissions"));

        if (!$permissions)
            return;

        $backup = $permissions->fetchAll();

        echo __("Dropping `permissions` table...").
             test($sql->query("DROP TABLE __permissions"));

        echo __("Creating `permissions` table...").
             test($sql->query("CREATE TABLE __permissions (
                                   id VARCHAR(100) DEFAULT '',
                                   name VARCHAR(100) DEFAULT '',
                                   group_id INTEGER DEFAULT 0,
                                   PRIMARY KEY (id, group_id)
                               ) DEFAULT CHARSET=utf8"));

        foreach ($backup as $permission)
            echo _f("Restoring permission `%s`...", array($permission["name"])).
                 test($sql->insert("permissions",
                                   array("id" => $permission["id"],
                                         "name" => $permission["name"],
                                         "group_id" => 0)));
    }

    /**
     * Function: group_permissions_to_db
     * Migrates the group permissions from a YAML column to the "permissions" table.
     *
     * Versions: 2.0rc1 => 2.0rc2
     */
    function group_permissions_to_db() {
        $sql = SQL::current();
        if (!$sql->select("groups", "permissions"))
            return;

        echo __("Backing up groups...").
             test($groups = $sql->select("groups"));

        if (!$groups)
            return;

        $backup = $groups->fetchAll();

        $names = array();
        foreach($backup as $group) {
            $names[$group["id"]] = $group["name"];
            $permissions[$group['id']] = empty($group['permissions']) ? array() : YAML::loadString($group['permissions']) ;
        }

        echo __("Dropping `groups` table...").
             test($sql->query("DROP TABLE __groups"));

        echo __("Creating `groups` table...").
             test($sql->query("CREATE TABLE __groups (
                                   id INTEGER PRIMARY KEY AUTO_INCREMENT,
                                   name VARCHAR(100) DEFAULT '',
                                   UNIQUE (name)
                               ) DEFAULT CHARSET=utf8"));

        foreach ($names as $id => $name)
            echo _f("Restoring group `%s`...", array($name)).
                 test($sql->insert("groups",
                                   array("id" => $id,
                                        "name" => $name)));

        foreach ($permissions as $id => $permissions)
            foreach ($permissions as $permission)
                echo _f("Restoring permission `%s` on group `%s`...", array($permission, $names[$id])).
                     test($sql->insert("permissions",
                                       array("id" => $permission,
                                             "name" => $sql->select("permissions", "name", array("id" => $permission))->fetchColumn(),
                                             "group_id" => $id)));
    }

    /**
     * Function: remove_old_files
     * Removes old/unused files from previous installs.
     */
    function remove_old_files() {
        if (file_exists(INCLUDES_DIR."/config.php"))
            echo __("Removing `includes/config.php` file...").
                 test(@unlink(INCLUDES_DIR."/config.php"));

        if (file_exists(INCLUDES_DIR."/database.php"))
            echo __("Removing `includes/database.php` file...").
                 test(@unlink(INCLUDES_DIR."/database.php"));

        if (file_exists(INCLUDES_DIR."/rss.php"))
            echo __("Removing `includes/rss.php` file...").
                 test(@unlink(INCLUDES_DIR."/rss.php"));

        if (file_exists(INCLUDES_DIR."/bookmarklet.php"))
            echo __("Removing `includes/bookmarklet.php` file...").
                 test(@unlink(INCLUDES_DIR."/bookmarklet.php"));
    }

    /**
     * Function: remove_old_scripts
     * Deletes the scripts that PHP wrote before they became plain .js files,
     * if they are as Chyrp shipped them. A changed one stays, with a note.
     *
     * Parameters:
     *     $shipped - Paths from the site's folder, each with the SHA-256 of every copy Chyrp shipped.
     */
    function remove_old_scripts($shipped = null) {
        if (!isset($shipped))
            $shipped = array('admin/themes/default/javascript.php' => array('834eb487332ed1f40922f0e60ea6a6d139c84d6418f58bbcb84f93d832aa31c2',
                                                                            '9776629b6cab3a3b5eed22a3328c14c8a3afb0eac7f0118b922f877eceb7ca2b',
                                                                            'b8e26630a98257ed08bf8ff82382c5afeb31d34fa1e3d242efde7a72f7fe4c93',
                                                                            'd9ccc4556b8f5a60ccf0e55d911f19ba6e3a079f55d4bda41cfbf850800d16f3',
                                                                            'db4930aa2aa3daa51950a4d66a253015c0d90c36f77355b354bbcfe7bca4be51'),
                             'modules/comments/javascript.php' => array('253613db396e1bbd289b3a21029c6ffc4aa814ede01c37cf560bd0cebe91f162',
                                                                        '4d0cb96790bda10b7e8c19359f37b0714b01c1ff83cec273ee228920ae32b62f',
                                                                        '531cb26cde03ae27bb468d96a77416e74c1aef0ef10c91714e2670cd9982bf93',
                                                                        '58e758f3b1c0a7cdb09f0ae4597ab107d09073b8ca710d0d7945836b82ff0783',
                                                                        '6baaddea88ab57ad83cec9317c62f0a720c310a070335e2280e32d14ffabb408',
                                                                        '8e6c093260fadcc2806169a7966ff635d59ecd58cd0b50d439a7fb39f43d11ab',
                                                                        '93b72ddb12e5a0a772b613e03f94de2e83145a169ca95c6a1b0887d531a09392',
                                                                        'bc6002e008550ac3dbbbee47b8c7e87e9ecb5a53f74935a6cb366d7157731dee',
                                                                        'cb33d889e750fa9e5987f2ed3cd3097f08a42057909a8cf86de2a36e9161c5cf',
                                                                        'db0f18dc5a2d63890f49349456e755b5e173e2d0c1e0940303f94558943a037d'),
                             'modules/likes/javascript.php' => array('123f112f2e11420feb5513c49b76ebd07a73522a77e2736af5ba6a28da36451d',
                                                                     '46aac5b2b5e1e1ba83ffa417e129b4c5eb63f9f3cca277e0dab3200f9e158fa9',
                                                                     'f625aa839144af84faf88b47511f71b62a5d00c66cd49572e68b861f94a1723e'),
                             'themes/stardust/javascripts/theme.js.php' => array('155028e533964d7eab9e1082d8a0bbce590dcb51952d48d5e970801e6142acb4',
                                                                                 '59184872a948c2da8582c5036e89c5f6147f1aafe1065fcfcc427fa94fba7a72',
                                                                                 'b80a88829436b67caabc1353dd6f68aa6e83adcbae88eafbad4ae39bb7f3899e',
                                                                                 'be7f1c2dde9573eb143db5f940c23a9cd752f262f22fb5b90e504d63e654d06e'));

        foreach ($shipped as $file => $sums) {
            if (!is_file(MAIN_DIR.'/'.$file))
                continue;

            if (in_array(hash_file('sha256', MAIN_DIR.'/'.$file), $sums, true))
                echo _f('Deleting <code>%s</code>, which Chyrp no longer uses...', array($file)).
                     test(@unlink(MAIN_DIR.'/'.$file));
            elseif (str_ends_with($file, '.js.php'))
                echo '<span class="boo">'._f('<code>%s</code> has been changed, so it stays, but its changes no longer run: move them into <code>%s</code>, then delete it.', array($file, substr($file, 0, -4)))."</span>\n";
            else
                echo '<span class="boo">'._f('<code>%s</code> has been changed, so it stays. Chyrp no longer uses it: keep what you need from it, then delete it.', array($file))."</span>\n";
        }
    }

    /**
     * Function: update_user_password_column
     * Updates the @password@ column on the "users" table to have a length of 60.
     *
     * Versions: 2.0rc3 => 2.0
     */
    function update_user_password_column() {
        $sql = SQL::current();
        if (!$column = $sql->query("SHOW COLUMNS FROM __users WHERE Field = 'password'"))
             return;

        if ($column->fetchObject()->Type == "varchar(60)")
            return;

        echo __("Updating `password` column on `users` table...")."\n";

        echo " - ".__("Backing up `users` table...").
             test($backup = $sql->select("users"));

        if (!$backup)
            return;

        $backups = $backup->fetchAll();

        echo " - ".__("Dropping `users` table...").
             test($drop = $sql->query("DROP TABLE __users"));

        if (!$drop)
            return;

        echo " - ".__("Creating `users` table...").
             test($create = $sql->query("CREATE TABLE IF NOT EXISTS `__users` (
                                            `id` int(11) NOT NULL AUTO_INCREMENT,
                                            `login` varchar(64) DEFAULT '',
                                            `password` varchar(60) DEFAULT NULL,
                                            `full_name` varchar(250) DEFAULT '',
                                            `bio` varchar(250) DEFAULT '',
                                            `email` varchar(128) DEFAULT '',
                                            `website` varchar(128) DEFAULT '',
                                            `approved` BOOLEAN DEFAULT '1',
                                            `group_id` int(11) DEFAULT '0',
                                            `joined_at` datetime DEFAULT NULL,
                                            PRIMARY KEY (`id`),
                                            UNIQUE KEY `login` (`login`)
                                        ) DEFAULT CHARSET=utf8"));

        if (!$create)
            return save_backup('users', $backups);

        foreach ($backups as $backup) {
            echo " - "._f("Restoring user #%d...", array($backup["id"])).
                 test($insert = $sql->insert('users', $backup));

            if (!$insert)
                return save_backup('users', $backups);
        }

        echo " -".test(true);
    }

    /**
     * Function: add_user_approved_column
     * Adds the @is_approved@ column on the "users" table, and approves all current users.
     *
     * Versions: 2.1 => 2.5
     */
    function add_user_approved_column() {
        if (SQL::current()->query("SELECT approved FROM __users"))
            return;

        echo __("Adding approved column to users table...").
             test(SQL::current()->query("ALTER TABLE __users ADD approved BOOLEAN DEFAULT '1' BEFORE group_id"));
    }

    /**
     * Function: update_user_approved_column
     * Updates the @is_approved@ column on the "users" table.
     *
     * Versions: 2.5b3 => 2.5rc1
     */
    function update_user_approved_column() {
        $sql = SQL::current();
        if (!$column = $sql->query("SHOW COLUMNS FROM __users WHERE Field = 'is_approved'"))
             return;

        if ($column->fetchObject()->Type == "boolean")
            return;

        echo __("Updating `approved` column on `users` table...")."\n";

        echo " - ".__("Backing up `users` table...").
             test($backup = $sql->select("users"));

        if (!$backup) return;

        $backups = $backup->fetchAll();

        echo " - ".__("Dropping `users` table...").
             test($drop = $sql->query("DROP TABLE __users"));

        if (!$drop) return;

        echo " - ".__("Creating `users` table...").
             test($create = $sql->query("CREATE TABLE IF NOT EXISTS `__users` (
                                            `id` int(11) NOT NULL AUTO_INCREMENT,
                                            `login` varchar(64) DEFAULT '',
                                            `password` varchar(60) DEFAULT NULL,
                                            `full_name` varchar(250) DEFAULT '',
                                            `bio` varchar(250) DEFAULT '',
                                            `email` varchar(128) DEFAULT '',
                                            `website` varchar(128) DEFAULT '',
                                            `approved` tinyint(1) DEFAULT '1',
                                            `group_id` int(11) DEFAULT '0',
                                            `joined_at` datetime DEFAULT NULL,
                                            PRIMARY KEY (`id`),
                                            UNIQUE KEY `login` (`login`)
                                        ) DEFAULT CHARSET=utf8"));

        if (!$create)
            return save_backup('users', $backups);

        foreach ($backups as $backup) {
            echo " - "._f("Restoring user #%d...", array($backup["id"])).
                 test($insert = $sql->insert('users', $backup));

            if (!$insert)
                return save_backup('users', $backups);
        }

        echo " -".test(true);
    }

    /**
     * Function: pages_public_column
     * Adds the @public@ column to the "pages" table.
     *
     * Versions: 2.5 => Chyrp 2.6
     */
    function pages_public_column() {
        if (SQL::current()->query("SELECT public FROM __pages"))
            return;

        echo __("Adding public column to pages table...").
             test(SQL::current()->query("ALTER TABLE __pages ADD public BOOLEAN DEFAULT '1'"));
    }

    /**
     * Function: add_user_bio_column
     * Adds the @bio@ column on the "users" table.
     *
     * Versions: 2.5 => 2.6
     */
    function add_user_bio_column() {
        if (SQL::current()->query("SELECT bio FROM __users"))
            return;

        echo __("Adding bio column to users table...").
             test(SQL::current()->query("ALTER TABLE __users ADD bio varchar(250) DEFAULT ''"));
    }

    /**
     * Function: add_user_avatar_column
     * Adds the @avatar@ column on the "users" table.
     *
     * Versions: 2.5 => 2.6
     */
    function add_user_avatar_column() {
        if (SQL::current()->query("SELECT avatar FROM __users"))
            return;

        echo __("Adding avatar column to users table...").
             test(SQL::current()->query("ALTER TABLE __users ADD avatar VARCHAR(250) DEFAULT NULL"));
    }

    /**
     * Function: add_user_token_column
     * Adds the token column to the users table, for email confirmation links.
     */
    function add_user_token_column() {
        if (SQL::current()->query('SELECT token FROM __users'))
            return;

        echo __('Adding token column to users table...').
             test(SQL::current()->query('ALTER TABLE __users ADD token VARCHAR(40) DEFAULT NULL'));
    }

    /**
     * Function: remove_extension_manager
     * Disables and deletes the Extension Manager module, which Chyrp no longer
     * ships: it could install code from any address.
     */
    function remove_extension_manager() {
        $modules = (array) Config::get('enabled_modules');
        if (in_array('extension_manager', $modules, true))
            Config::set('enabled_modules', array_values(array_diff($modules, array('extension_manager'))),
                        __('Disabling the Extension Manager module...'));

        if (is_dir(MAIN_DIR.'/modules/extension_manager'))
            echo __('Deleting the <code>modules/extension_manager</code> folder...').
                 test(delete_dir(MAIN_DIR.'/modules/extension_manager'));
    }

    /**
     * Function: remove_dropbox
     * Disables and deletes the Dropbox module, whose API was shut down.
     */
    function remove_dropbox() {
        $modules = (array) Config::get('enabled_modules');
        if (in_array('dropbox', $modules, true))
            Config::set('enabled_modules', array_values(array_diff($modules, array('dropbox'))),
                        __('Disabling the Dropbox module...'));

        Config::remove('module_dropbox');

        if (is_dir(MAIN_DIR.'/modules/dropbox'))
            echo __('Deleting the <code>modules/dropbox</code> folder...').
                 test(delete_dir(MAIN_DIR.'/modules/dropbox'));
    }

    /**
     * Function: remove_wordpresstypeimport
     * Disables and deletes the Wordpress Post Types Importer module, whose work the WordPress importer does now.
     */
    function remove_wordpresstypeimport() {
        $modules = (array) Config::get('enabled_modules');
        if (in_array('wordpresstypeimport', $modules, true))
            Config::set('enabled_modules', array_values(array_diff($modules, array('wordpresstypeimport'))),
                        __('Disabling the Wordpress Post Types Importer module...'));

        if (is_dir(MAIN_DIR.'/modules/wordpresstypeimport'))
            echo __('Deleting the <code>modules/wordpresstypeimport</code> folder...').
                 test(delete_dir(MAIN_DIR.'/modules/wordpresstypeimport'));
    }

    /**
     * Function: move_cascade_to_core
     * Keeps the Cascade module's behaviour as the load_more setting, then
     * disables and deletes the module.
     */
    function move_cascade_to_core() {
        $modules = (array) Config::get('enabled_modules');
        if (in_array('cascade', $modules, true)) {
            Config::set('load_more', Config::get('ajax_scroll_auto') ? 'scroll' : 'click',
                        __('Moving the Cascade module&#8217;s setting to Content Settings...'));
            Config::set('enabled_modules', array_values(array_diff($modules, array('cascade'))),
                        __('Disabling the Cascade module...'));
        }

        Config::remove('ajax_scroll_auto');

        if (is_dir(MAIN_DIR.'/modules/cascade'))
            echo __('Deleting the <code>modules/cascade</code> folder...').
                 test(delete_dir(MAIN_DIR.'/modules/cascade'));
    }

    /**
     * Function: remove_orphaned_permissions
     * Removes the permissions of groups that no longer exist.
     */
    function remove_orphaned_permissions() {
        $sql = SQL::current();
        if (!$orphans = $sql->query('SELECT COUNT(*) FROM __permissions
                                     WHERE group_id <> 0 AND group_id NOT IN (SELECT id FROM __groups)'))
            return;

        if ($orphans->fetchColumn())
            echo __('Removing the permissions of deleted groups...').
                 test($sql->query('DELETE FROM __permissions
                                   WHERE group_id <> 0 AND group_id NOT IN (SELECT id FROM __groups)'));
    }

    /**
     * Function: add_view_permissions
     * Adds the "View Scheduled Posts" and "View Pages" permissions and gives them to the administrators' groups:
     * the ones that can enable extensions, edit groups and view private posts. "View Pages" is also given to
     * them if it's there already but no group has it, because older versions added it like that.
     *
     * Versions: 2.4 => 2.5 and 2.5 => 2.6
     */
    function add_view_permissions() {
        $sql = SQL::current();

        foreach (array('view_scheduled' => 'View Scheduled Posts', 'view_page' => 'View Pages') as $id => $name) {
            $exists = $sql->count('permissions', array('id' => $id, 'group_id' => 0));
            if (!$exists)
                echo _f('Inserting permission "%s"...', array($name)).
                     test($sql->insert('permissions', array('id' => $id, 'name' => $name, 'group_id' => 0)));

            if (($exists and $id != 'view_page') or $sql->count('permissions', array('id' => $id, 'group_id not' => 0)))
                continue;

            $groups = array();
            foreach (array('toggle_extensions', 'edit_group', 'view_private') as $permission)
                $groups[] = array_column($sql->select('permissions', 'group_id', array('id' => $permission, 'group_id not' => 0))->fetchAll(), 'group_id');

            foreach (array_intersect(...$groups) as $group_id)
                echo _f('Giving the permission "%s" to group %d...', array($name, $group_id)).
                     test($sql->insert('permissions', array('id' => $id, 'name' => $name, 'group_id' => $group_id)));
        }
    }

    /**
     * Function: clean_user_websites
     * Empties users' websites that aren't http or https addresses, and adds http:// to those without a scheme.
     */
    function clean_user_websites() {
        if (!$users = SQL::current()->query("SELECT id, website FROM __users WHERE website != ''"))
            return;

        while ($user = $users->fetchObject())
            if (($website = web_address($user->website)) !== $user->website)
                echo _f('Cleaning the website of user %d...', array($user->id)).
                     test(SQL::current()->update('users', array('id' => $user->id), array('website' => $website)));
    }

    /**
     * Function: add_posts_index
     * Adds the index that finds due scheduled posts, which are now looked for on every front-end request.
     */
    function add_posts_index() {
        if (!SQL::current()->query('SELECT status, created_at FROM __posts LIMIT 1'))
            return;

        $added = add_posts_status_index();
        if ($added !== null)
            echo __('Adding an index on the status and date of posts...').test($added);
    }

    /**
     * Function: unique_user_emails
     * Stores an empty e-mail address as none, then adds the index that keeps e-mail addresses unique, unless some
     * users share one; those are listed for the admin to change.
     */
    function unique_user_emails() {
        $sql = SQL::current();

        if (!$sql->query('SELECT email FROM __users LIMIT 1'))
            return;

        if ($sql->count('users', array('email' => '')))
            echo __('Removing empty e-mail addresses...').test($sql->query("UPDATE __users SET email = NULL WHERE email = ''"));

        $shared = shared_user_emails();

        if (empty($shared)) {
            $added = add_users_email_index();
            if ($added !== null)
                echo __('Adding an index that keeps e-mail addresses unique...').test($added);

            $added = add_users_lower_index('email');
            if ($added !== null)
                echo __('Adding an index that keeps e-mail addresses unique in any letter case...').test($added);

            return;
        }

        $list = '';
        foreach ($shared as $address => $logins)
            $list.= '    '.fix($address).': '.fix(implode(', ', $logins))."\n";

        echo __('Adding an index that keeps e-mail addresses unique...').
             test(false, __('These e-mail addresses belong to more than one user. Change or delete those users under Manage &rarr; Users, then run upgrade.php again.')."\n".$list);
    }

    /**
     * Function: unique_user_logins
     * Adds the index that keeps logins unique in any letter case, unless some users have the same login in different
     * letter case; those are listed for the admin to change.
     */
    function unique_user_logins() {
        $sql = SQL::current();

        if ($sql->adapter == 'mysql' or !$sql->query('SELECT login FROM __users LIMIT 1'))
            return;

        $shared = shared_user_logins();

        if (empty($shared)) {
            $added = add_users_lower_index('login');
            if ($added !== null)
                echo __('Adding an index that keeps logins unique in any letter case...').test($added);

            return;
        }

        $list = '';
        foreach ($shared as $name => $logins)
            $list.= '    '.fix(implode(', ', $logins))."\n";

        echo __('Adding an index that keeps logins unique in any letter case...').
             test(false, __('These logins differ only in letter case. Change all but one of them under Manage &rarr; Users, then run upgrade.php again.')."\n".$list);
    }

    /**
     * Function: unique_urls
     * Adds the indexes that keep the URLs of posts and pages unique, unless some share one; those are listed for the
     * admin to change.
     */
    function unique_urls() {
        $tables = array('posts' => array(__('Adding an index that keeps the URLs of posts unique...'),
                                         __('These URLs belong to more than one post (by ID). Change the slugs of all but one under Manage &rarr; Posts, then run upgrade.php again.')),
                        'pages' => array(__('Adding an index that keeps the URLs of pages unique...'),
                                         __('These URLs belong to more than one page (by ID). Change the slugs of all but one under Manage &rarr; Pages, then run upgrade.php again.')));

        foreach ($tables as $table => $messages) {
            if (!SQL::current()->query('SELECT url FROM __'.$table.' LIMIT 1'))
                continue;

            if (SQL::current()->count($table, array('url' => '')))
                echo __('Removing empty URLs...').test(SQL::current()->query('UPDATE __'.$table." SET url = NULL WHERE url = ''"));

            $shared = shared_urls($table);

            if (empty($shared)) {
                $added = add_url_index($table);
                if ($added !== null)
                    echo $messages[0].test($added);

                continue;
            }

            $list = '';
            foreach ($shared as $url => $ids)
                $list.= '    '.fix($url).': '.fix(implode(', ', $ids))."\n";

            echo $messages[0].test(false, $messages[1]."\n".$list);
        }
    }

    /**
     * Function: convert_tables_to_utf8mb4
     * Converts Chyrp's MySQL tables to utf8mb4, so that they can store every character.
     */
    function convert_tables_to_utf8mb4() {
        $sql = SQL::current();

        if ($sql->adapter != 'mysql')
            return;

        foreach (array('attachments', 'categorize', 'comments', 'groups', 'likes', 'pages', 'permissions',
                       'post_attributes', 'posts', 'sessions', 'tags', 'users') as $table) {
            $found = $sql->query('SELECT TABLE_COLLATION FROM information_schema.TABLES
                                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table',
                                 array(':table' => ($sql->prefix ?? '').$table));
            $collation = $found ? $found->fetchColumn() : false;

            if (!is_string($collation) or strpos($collation, 'utf8mb4') === 0)
                continue;

            echo _f('Converting the %s table to utf8mb4...', array($table)).
                 test($sql->query('ALTER TABLE __'.$table.' CONVERT TO CHARACTER SET utf8mb4'));
        }
    }

    /**
     * Function: sqlite_wal_mode
     * Says whether the SQLite database is in WAL mode, and tries once more to switch it if connecting couldn't.
     */
    function sqlite_wal_mode() {
        $sql = SQL::current();

        if ($sql->adapter != 'sqlite')
            return;

        $switched = ($sql->wal_switch === false) ? $sql->wal() : $sql->wal_switch;

        echo __('Checking that the SQLite database is in WAL mode...').
             test($switched !== false,
                  __('Other requests were reading the database. Run the upgrader again when the site is quiet. Until then, Chyrp tries again each time it connects.'));
    }

    /**
     * Function: fix_session_owners
     * Stores the owner of logged-in sessions that were saved without one.
     */
    function fix_session_owners() {
        if (!$sessions = SQL::current()->query("SELECT id, data FROM __sessions WHERE user_id = 0 AND data LIKE '%user_id|%'"))
            return;

        while ($session = $sessions->fetchObject())
            if (preg_match('/(?:^|[;}])user_id\|(?:i:(\d+);|s:\d+:"(\d+)";)/', $session->data, $match))
                echo __('Storing the owner of a session...').
                     test(SQL::current()->update('sessions',
                                                 array('id'      => $session->id),
                                                 array('user_id' => (int) ($match[1] !== '' ? $match[1] : $match[2]))));
    }

    /**
     * Function: remove_old_thumbnails
     * Removes cached thumbnails that aren't images, or have a name from before 2.14.
     */
    function remove_old_thumbnails() {
        $old = preg_grep('/^thumb_[0-9a-f]{32}_[0-9a-f]{32}\.(gif|jpg|png|bmp|webp)$/',
                         array_map('basename', (array) glob(INCLUDES_DIR.'/caches/thumb_*')), PREG_GREP_INVERT);
        if (!$old)
            return;

        $removed = true;

        foreach ($old as $file)
            if (!@unlink(INCLUDES_DIR.'/caches/'.$file))
                $removed = false;

        echo __('Removing old thumbnails...').test($removed);
    }

    /**
     * Function: clear_page_caches
     * Removes the pages Cacher kept, so that none of them still links a script this version deleted.
     *
     * Parameters:
     *     $caches - The folder Cacher keeps its pages in.
     *     $memcached - Does Cacher keep its pages in Memcached?
     */
    function clear_page_caches($caches = null, $memcached = null) {
        if (!isset($caches))
            $caches = INCLUDES_DIR.'/caches';

        if (!isset($memcached))
            $memcached = (in_array('cacher', (array) Config::get('enabled_modules')) and
                          !empty(array_filter((array) Config::get('cache_memcached_hosts'),
                                              fn($host) => is_string($host) and trim($host) !== '')));

        if ($memcached)
            echo '<span class="boo">'.__('Cacher keeps its pages in Memcached: clear them with Clear Cache on its settings page.')."</span>\n";

        if (!$pages = glob($caches.'/*/*.html'))
            return;

        $removed = true;

        foreach ($pages as $page)
            if (!@unlink($page))
                $removed = false;

        echo __('Clearing the page cache...').test($removed);
    }

    /**
     * Function: clear_template_caches
     * Removes compiled templates, so that they're compiled again by this version.
     */
    function clear_template_caches() {
        if (!$caches = glob(INCLUDES_DIR.'/caches/*.cache'))
            return;

        $removed = true;

        foreach ($caches as $cache)
            if (!@unlink($cache))
                $removed = false;

        echo __('Clearing the template cache...').test($removed);
    }

    /**
     * Function: upgrade_chyrp
     * Runs every upgrade task, then the upgrades of the enabled modules and feathers, and prints each result.
     * Tasks that are done already do nothing, so it can run any number of times.
     */
    function upgrade_chyrp() {
        warn_old_backups();

        # Begin with file/config upgrade tasks.
        fix_htaccess();

        remove_beginning_slash_from_post_url();

        move_yml_yaml();

        update_protection();

        theme_default_to_stardust();
        theme_firecrest_to_stardust();

        move_cascade_to_core();

        Config::fallback("routes", array());
        Config::fallback("secure_hashkey", md5(random(32, true)));
        Config::fallback("enable_xmlrpc", true);
        Config::fallback("enable_ajax", true);
        Config::fallback('load_more', 'pages');
        Config::fallback("uploads_path", "/uploads/");
        Config::fallback("chyrp_url", Config::get("url"));
        Config::fallback("sql", Config::$yaml["database"]);
        Config::fallback("timezone", "America/New_York");

        // Added in 2.5
        Config::fallback("admin_theme", "default");
        Config::fallback('email_activation', false);
        Config::fallback('enable_recaptcha', false);
        Config::fallback("enable_wysiwyg", true);
        Config::fallback("check_updates", true);
        Config::fallback("enable_emoji", true);
        Config::fallback('cookies_notification', true);

        # Added in 2.6
        Config::fallback('default_post_status', 'public');

        # Added in 2.7
        Config::fallback('enable_gravatar', true);
        Config::fallback('gravatar_default', 'mp');

        # Added in 2.21
        Config::fallback('admin_menu', 'row');

        Config::remove("rss_posts");
        Config::remove("time_offset");

        // Added in 2.6
        Config::fallback("check_updates_last", 0);

        move_upload();

        remove_database_config_file();

        rename_database_setting_to_sql();

        update_custom_routes();

        default_db_adapter_to_mysql();

        # Perform database upgrade tasks after all the files/config upgrade tasks are done.

        # Prepare the SQL interface.
        $sql = SQL::current();

        # Set the SQL info.
        foreach (Config::$yaml["config"]["sql"] as $name => $value)
            $sql->$name = $value;

        # Initialize connection to SQL server.
        if ($sql->connect()) {
            tweets_to_posts();

            pages_parent_id_column();

            pages_list_order_column();

            make_posts_safe();

            rss_posts_to_feed_items();

            update_groups_to_yaml();

            add_permissions_table();

            add_sessions_table();

            update_permissions_table();

            update_post_status_column();

            add_post_attributes_table();

            post_xml_to_db();

            add_group_id_to_permissions();

            group_permissions_to_db();

            remove_old_files();

            remove_old_scripts();

            update_user_password_column();

            add_user_approved_column();

            pages_public_column();

            add_user_bio_column();

            add_user_avatar_column();

            add_user_token_column();

            remove_old_thumbnails();

            remove_extension_manager();

            remove_dropbox();

            remove_wordpresstypeimport();

            remove_orphaned_permissions();

            add_view_permissions();

            fix_session_owners();

            clean_user_websites();

            add_posts_index();

            unique_user_emails();

            unique_user_logins();

            unique_urls();

            convert_tables_to_utf8mb4();

            sqlite_wal_mode();

            clear_template_caches();

            clear_page_caches();

            Config::fallback('locale', 'en_US');
            Config::fallback('theme', 'stardust');
            Config::fallback('posts_per_page', 5);
            Config::fallback('feed_items', 20);
            Config::fallback('feed_url', '');
            Config::fallback('enable_trackbacking', true);
            Config::fallback('send_pingbacks', false);
            Config::fallback('can_register', false);
            Config::fallback('clean_urls', false);
            Config::fallback('post_url', '(year)/(month)/(day)/(url)/');
            Config::fallback('enabled_modules', array());
            Config::fallback('enabled_feathers', array('text'));

            # Perform Module/Feather upgrades.

            foreach ((array) Config::get('enabled_modules') as $module)
                if (file_exists(MAIN_DIR.'/modules/'.$module.'/upgrades.php')) {
                    ob_start();
                    echo $begin = _f("Calling <span class=\"yay\">%s</span> Module's upgrader...", array($module))."\n";
                    require MAIN_DIR.'/modules/'.$module.'/upgrades.php';
                    $buf = ob_get_contents();
                    if (ob_get_contents() == $begin)
                        ob_end_clean();
                    else
                        ob_end_flush();
                }

            foreach ((array) Config::get('enabled_feathers') as $feather)
                if (file_exists(MAIN_DIR.'/feathers/'.$feather.'/upgrades.php')) {
                    ob_start();
                    echo $begin = _f("Calling <span class=\"yay\">%s</span> Feather's upgrader...", array($feather))."\n";
                    require MAIN_DIR.'/feathers/'.$feather.'/upgrades.php';
                    $buf = ob_get_contents();
                    if (ob_get_contents() == $begin)
                        ob_end_clean();
                    else
                        ob_end_flush();
                }
        } else
            echo __('Connecting to the database...').test(false);
    }

    if (COMMAND_LINE) {
        upgrade_chyrp();
        echo "\n".__('Done!')."\n";
        ob_end_flush();

        if (failed_tasks()) {
            fwrite(STDERR, _f('%d tasks failed. Look through the results above, correct what stopped them and run the upgrade again.', array(failed_tasks()))."\n");
            exit(1);
        }

        exit(0);
    }

?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Strict//EN"
    "http://www.w3.org/TR/xhtml1/DTD/xhtml1-strict.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
    <head>
        <meta http-equiv="Content-type" content="text/html; charset=utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />
        <title><?php echo __("Chyrp Upgrader"); ?></title>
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
                margin: 1em 0 .5em;
                text-align: center;
                line-height: 1;
            }
            h1.first {
                margin-top: .25em;
            }
            h1.what_now {
                margin-top: .5em;
            }
            code {
                color: #06B;
                font-family: Monaco, monospace;
                overflow-wrap: anywhere;
            }
            a:link, a:visited {
                color: #6B0;
            }
            pre.pane {
                font: .85em/1.5 Monaco, monospace;
                height: 18em;
                overflow: auto;
                white-space: pre-wrap;
                margin: -2.35em -2.35em 3em;   /* the .window padding, in this font size */
                padding: 2.35em;
                background: #333;
                color: #fff;
                border-radius: 2.35em 2.35em 0 0;
            }
            span.yay { color: #0f0; }
            span.boo { color: #f00; }
            a.big,
            button {
                background: #eee;
                display: block;
                text-align: center;
                margin-top: 2em;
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
            input {
                box-sizing: border-box;
                width: 100%;
                padding: .5em;
                font: 1em monospace;
            }
            p.boo {
                color: #c00;
            }
            a.big:hover,
            button:hover {
                background: #f5f5f5;
            }
            a.big:active,
            button:active {
                background: #e0e0e0;
            }
            ul, ol {
                margin: 0 0 1em 2em;
            }
            li {
                margin-bottom: .5em;
            }
            ul {
                margin-bottom: 1.5em;
            }
            p {
                margin-bottom: 1em;
            }
            @media (max-width: 34em) {
                .window {
                    margin: 1em;
                    padding: 1.25em;
                    border-radius: 1em;
                }
                pre.pane {
                    margin: -1.47em -1.47em 2em;
                    padding: 1.47em;
                    border-radius: 1.17em 1.17em 0 0;
                }
                h1 {
                    font-size: 2.25em;
                }
                ul, ol {
                    margin-left: 1.5em;
                }
            }
        </style>
    </head>
    <body>
        <div class="window">
<?php
    $hashkey = Config::get('secure_hashkey');
    $has_key = (is_string($hashkey) and trim($hashkey) !== '');
    $key_given = (isset($_POST['upgrade'], $_POST['key']) and is_string($_POST['key']));
    $authorized = ($has_key and $key_given and hash_equals($hashkey, trim($_POST['key'])));
    $config_name = 'includes/'.basename(config_file());
?>
<?php if (isset($_POST['upgrade']) and $_POST['upgrade'] === 'yes' and $authorized) : ?>
            <pre class="pane"><?php
        upgrade_chyrp();
?>

<?php echo __("Done!"); ?>

</pre>
            <h1 class="what_now"><?php echo __("What now?"); ?></h1>
            <ol>
                <li><?php echo __("Look through the results up there for any failed tasks. If you see any and you can't figure out why, you can ask for help at the <a href=\"https://chyrp.net/discuss/\">Chyrp Community</a>."); ?></li>
                <li><?php echo __("If any of your Modules or Feathers have new versions available for this release, check if an <code>upgrades.php</code> file exists in their main directory. If that file exists, run this upgrader again after enabling the Module or Feather and it will run the upgrade tasks."); ?></li>
                <li><?php echo __('When you are done, you can delete this file. Each new version of Chyrp comes with its own.'); ?></li>
            </ol>
            <h1 class="tips"><?php echo __("Tips"); ?></h1>
            <ul>
                <li><?php echo __("If the admin area looks weird, try clearing your cache."); ?></li>
                <li><?php echo __("As of v2.0, Chyrp uses time zones to determine timestamps. Please set your installation to the correct timezone at <a href=\"admin/index.php?action=general_settings\">General Settings</a>."); ?></li>
                <li><?php echo __("Check the group permissions &ndash; they might have changed, and certain Admin functionality would be disabled until you enabled the permissions for the particular groups. <a href=\"admin/index.php?action=manage_groups\">Manage Groups &rarr;</a>"); ?></li>
            </ul>
            <a class="big" href="<?php echo (Config::check("url") ? Config::get("url") : Config::get("chyrp_url")); ?>"><?php echo __("All done!"); ?></a>
<?php elseif (!$has_key) : ?>
            <h1 class="first"><?php echo __('Add a key first'); ?></h1>
            <p><?php echo __('The upgrader asks for a key that only you know, so that nobody else can run it. This site doesn&rsquo;t have one yet.'); ?></p>
            <ol>
                <li><?php echo _f('Open <code>%s</code> on the server.', array($config_name)); ?></li>
<?php if (basename(config_file()) == 'config.php') : ?>
                <li><?php echo __('Add this line inside <code>class Config</code>, next to the other <code>var</code> lines, with a long random text of letters and digits instead of <code>your-key</code>:'); ?>
                    <pre><code>var $secure_hashkey = "your-key";</code></pre></li>
<?php else : ?>
                <li><?php echo __('Add this line, with a long random text of letters and digits instead of <code>your-key</code>. If there is a <code>secure_hashkey:</code> line already, put the text after it:'); ?>
                    <pre><code>secure_hashkey: your-key</code></pre></li>
<?php endif; ?>
                <li><?php echo __('Save the file, reload this page and enter the same text.'); ?></li>
            </ol>
            <a class="big" href="upgrade.php"><?php echo __('Reload'); ?></a>
<?php else: ?>
            <h1 class="first"><?php echo __("Halt!"); ?></h1>
            <p><?php echo __("That button may look ready for a-clickin&rsquo;, but please take these preemptive measures before indulging:"); ?></p>
            <ol>
                <li><?php echo __("<strong>Make a backup of your installation.</strong> You never know."); ?></li>
                <li><?php echo __("Disable any third-party Modules and Feathers."); ?></li>
                <li><?php echo __("Ensure that the Chyrp installation directory is writable by the server."); ?></li>
            </ol>
            <p><?php echo __('If any of the upgrade processes fail, you can safely keep refreshing &ndash; it will only attempt to do tasks that are not already successfully completed. If you cannot figure something out, please make a topic (with details!) at the <a href="https://chyrp.net/discuss/">Chyrp Community</a>.'); ?></p>
            <form action="upgrade.php" method="post">
                <p><label for="key"><?php echo _f('To show that you look after this site, enter the <code>secure_hashkey</code> value from <code>%s</code>:', array($config_name)); ?></label></p>
<?php if ($key_given) : ?>
                <p class="boo"><?php echo __('That is not this site&rsquo;s security key.'); ?></p>
<?php endif; ?>
                <input type="text" name="key" id="key" autocomplete="off" spellcheck="false" required />
                <button type="submit" name="upgrade" value="yes"><?php echo __("Upgrade me!"); ?></button>
            </form>
<?php endif; ?>
        </div>
    </body>
</html>
