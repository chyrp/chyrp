<?php
    /**
     * Class: SQL
     * Contains the database settings and functions for interacting with the SQL database.
     */

    # File: Query
    # See Also:
    #     <Query>
    require_once INCLUDES_DIR."/class/Query.php";

    # File: QueryBuilder
    # See Also:
    #     <QueryBuilder>
    require_once INCLUDES_DIR."/class/QueryBuilder.php";
    
    class SQL {
        # Array: $debug
        # Holds debug information for SQL queries.
        public $debug = array();

        # Integer: $queries
        # Number of queries it takes to load the page.
        public $queries = 0;

        # Variable: $db
        # Holds the currently running database.
        public $db;

        # Variable: $error
        # Holds an error message from the last attempted query.
        public $error = "";

        # Boolean: $silence_errors
        # Ignore errors?
        public $silence_errors = false;

        # String: $adapter
        # The database engine: mysql, sqlite or pgsql.
        public $adapter;

        # String: $host
        # The database server.
        public $host;

        # Integer: $port
        # The database server's port.
        public $port;

        # String: $username
        # The database user.
        public $username;

        # String: $password
        # The database user's password.
        public $password;

        # String: $database
        # The database name, or the SQLite database file.
        public $database;

        # String: $prefix
        # The prefix of the table names.
        public $prefix;

        # String: $method
        # The connection method: mysqli or pdo.
        public $method;

        # Boolean: $connected
        # Is there a connection to the database?
        public $connected = false;

        # Boolean: $wal_switch
        # For SQLite, whether connecting switched the database to WAL mode, or null if it was in WAL mode already.
        public $wal_switch = null;

        /**
         * Function: __construct
         * The class constructor is private so there is only one connection.
         *
         * Parameters:
         *     $settings - Settings to load instead of the config.
         */
        private function __construct($settings = array()) {
            if (!UPGRADING and !INSTALLING and !isset(Config::current()->sql))
                error(__("Error"), __("Database configuration is not set. Please run the upgrader."));

            $database = (!UPGRADING) ? oneof(@Config::current()->sql, array()) : Config::get("sql") ;

            if (is_array($settings))
                fallback($database, $settings);
            elseif ($settings === true)
                $this->silence_errors = true;

            if (!empty($database))
                foreach ($database as $setting => $value)
                    $this->$setting = $value;

            $this->connected = false;

            # We really don't need PDO anymore, since we have the two we supported with it hardcoded (kinda).
            # Keeping this here for when/if we decide to add support for more database engines, like Postgres and MSSQL.
            # if (class_exists("PDO") and (in_array("mysql", PDO::getAvailableDrivers()) or in_array("sqlite", PDO::getAvailableDrivers())))
            #     return $this->method = "pdo";

            if (isset($this->adapter)) {
                if ($this->adapter == "mysql" and class_exists("MySQLi"))
                    $this->method = "mysqli";
                elseif (class_exists("PDO") and
                        ($this->adapter == "sqlite" and in_array("sqlite", PDO::getAvailableDrivers()) or
                         $this->adapter == "pgsql" and in_array("pgsql", PDO::getAvailableDrivers())))
                    $this->method = "pdo";
            } else
                if (class_exists("MySQLi"))
                    $this->method = "mysqli";
                elseif (class_exists("PDO") and in_array("mysql", PDO::getAvailableDrivers()))
                    $this->method = "pdo";
        }

        /**
         * Function: set
         * Sets a variable's value.
         *
         * Parameters:
         *     $setting - The setting name.
         *     $value - The new value. Can be boolean, numeric, an array, a string, etc.
         *     $overwrite - If the setting exists and is the same value, should it be overwritten?
         */
        public function set($setting, $value, $overwrite = true) {
            if (isset($this->$setting) and $this->$setting == $value and !$overwrite and !UPGRADING)
                return false;

            if (!UPGRADING)
                $config = Config::current();

            $database = (!UPGRADING) ? fallback($config->sql, array()) : Config::get("sql") ;

            # Add the setting
            $database[$setting] = $this->$setting = $value;

            return (!UPGRADING) ? $config->set("sql", $database) : Config::set("sql", $database) ;
        }

        /**
         * Function: connect
         * Connects to the SQL database.
         *
         * Parameters:
         *     $checking - Return a boolean of whether or not it could connect, instead of showing an error.
         */
        public function connect($checking = false) {
            if ($this->connected)
                return true;

            if (!isset($this->database))
                self::__construct();

            if (UPGRADING)
                $checking = true;

            switch($this->method) {
                case "pdo":
                    try {
                        if (empty($this->database))
                            throw new PDOException("No database specified.");

                        if ($this->adapter == "sqlite") {
                            $options = array(PDO::ATTR_PERSISTENT => true, PDO::ATTR_TIMEOUT => 60);
                            $this->db = method_exists('PDO', 'connect') ?
                                PDO::connect('sqlite:'.$this->database, null, null, $options) :
                                new PDO('sqlite:'.$this->database, null, null, $options);

                            $this->db->exec('PRAGMA synchronous = NORMAL');
                            $this->wal_switch = $this->wal();

                            $create = method_exists($this->db, 'createFunction') ? 'createFunction' : 'sqliteCreateFunction';
                            foreach (array('year', 'month', 'day', 'hour', 'minute', 'second') as $part)
                                $this->db->$create(strtoupper($part), array($this, $part.'_from_datetime'), 1);

                            $this->db->$create('chyrp_like', array($this, 'like'), 2);
                        } else
                            $this->db = new PDO($this->adapter.":host=".$this->host.";".((isset($this->port)) ? "port=".$this->port.";" : "")."dbname=".$this->database,
                                                $this->username,
                                                $this->password,
                                                array(PDO::ATTR_PERSISTENT => true));

                        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                    } catch (PDOException $error) {
                        $this->error = $error->getMessage();
                        return ($checking) ? false : database_error($this->error) ;
                    }
                    break;
                case "mysqli":
                    try {
                        $this->db = @new MySQLi($this->host, $this->username, $this->password, $this->database,
                                                 isset($this->port) ? (int) $this->port : null);
                    } catch (mysqli_sql_exception $error) {
                        $this->error = $error->getMessage();
                        return ($checking) ? false : database_error($this->error) ;
                    }

                    $this->error = mysqli_connect_error();

                    if (mysqli_connect_errno())
                        return ($checking) ? false : database_error($this->error) ;

                    break;
            }

            if ($this->adapter == "mysql")
                new Query($this, "SET NAMES 'utf8mb4'"); # Note: This doesn't increase the query debug/count.

            return $this->connected = true;
        }

        /**
         * Function: wal
         * Switches a SQLite database to WAL mode if it isn't in it. While other connections are reading, the switch
         * waits a quarter of a second at most and then leaves the database as it is, for a later connection to switch.
         *
         * Returns:
         *     True if the database was switched, false if it couldn't be, null if it was in WAL mode already.
         */
        public function wal() {
            if (strtolower((string) $this->db->query('PRAGMA journal_mode')->fetchColumn()) == 'wal')
                return null;

            $timeout = (int) $this->db->query('PRAGMA busy_timeout')->fetchColumn();
            $this->db->exec('PRAGMA busy_timeout = 250');

            try {
                $mode = $this->db->query('PRAGMA journal_mode = WAL')->fetchColumn();
            } catch (PDOException $error) {
                $mode = '';
            }

            $this->db->exec('PRAGMA busy_timeout = '.$timeout);
            return (strtolower((string) $mode) == 'wal');
        }

        /**
         * Function: query
         * Executes a query and increases <SQL.$queries>.
         * If the query results in an error, it will die and show the error.
         *
         * Parameters:
         *     $query - Query to execute.
         *     $params - An associative array of parameters used in the query.
         *     $throw_exceptions - Should an exception be thrown if the query fails?
         */
        public function query($query, $params = array(), $throw_exceptions = false) {
            if (!$this->connected)
                return false;

            # Ensure that every param in $params exists in the query.
            # If it doesn't, remove it from $params.
            foreach ($params as $name => $val)
                if (!strpos($query, $name))
                    unset($params[$name]);

            $query = $this->name_tables($query);

            if ($this->adapter == 'mysql')
                $query = preg_replace('/DEFAULT CHARSET=utf8(?!mb)/i', 'DEFAULT CHARSET=utf8mb4', $query);
            else
                $query = preg_replace('/\s*DEFAULT CHARSET=utf8(?:mb[34])?/i', '', $query);

            if ($this->adapter == "sqlite")
                $query = str_ireplace('AUTO_INCREMENT', 'AUTOINCREMENT', $query);

            if ($this->adapter == "pgsql")
                $query = str_ireplace(array('INTEGER PRIMARY KEY AUTO_INCREMENT',
                                            "TINYINT",
                                            "DATETIME",
                                            "DEFAULT '0000-00-00 00:00:00'",
                                            "LONGTEXT",
                                            "REPLACE INTO"),
                                      array('SERIAL PRIMARY KEY',
                                            "SMALLINT",
                                            "TIMESTAMP",
                                            "",
                                            "TEXT",
                                            "INSERT INTO"),
                                      $query);

            $query = new Query($this, $query, $params, $throw_exceptions);

            return (!$query->query and UPGRADING) ? false : $query ;
        }

        /**
         * Function: name_tables
         * Puts the table prefix in place of each "__" in a query and quotes the table names, so that a name the
         * database reserves works too, such as "groups" on MySQL 8. Text in single quotes gets the prefix only.
         *
         * Parameters:
         *     $query - The query.
         */
        private function name_tables($query) {
            $prefix = $this->prefix ?? '';
            $quote = ($this->adapter == 'mysql') ? '`' : '"' ;

            # Only MySQL reads a backslash in a text as an escape.
            $text = ($this->adapter == 'mysql') ? "'(?:[^'\\\\]++|\\\\.)*+'" : "'[^']*+'" ;

            return preg_replace_callback('/'.$text.'|(?<![\w:`"])__(\w+)|__/s', function($match) use ($prefix, $quote) {
                if (!isset($match[1]))
                    return str_replace('__', $prefix, $match[0]);

                $name = $prefix.$match[1];

                # PostgreSQL stores a name that was created without quotes in lower case.
                if ($this->adapter == 'pgsql')
                    $name = strtolower($name);

                # The prefix can name another database or schema: "blog.chyrp_".
                return $quote.str_replace('.', $quote.'.'.$quote, $name).$quote;
            }, $query);
        }

        /**
         * Function: count
         * Performs a counting query and returns the number of matching rows.
         *
         * Parameters:
         *     $tables - An array (or string) of tables to count results on.
         *     $conds - An array (or string) of conditions to match.
         *     $params - An associative array of parameters used in the query.
         *     $throw_exceptions - Should exceptions be thrown on error?
         */
        public function count($tables, $conds = null, $params = array(), $throw_exceptions = false) {
            $query = $this->query(QueryBuilder::build_count($tables, $conds, $params), $params, $throw_exceptions);
            return ($query->query) ? $query->fetchColumn() : false ;
        }

        /**
         * Function: select
         * Performs a SELECT with given criteria and returns the query result object.
         *
         * Parameters:
         *     $tables - An array (or string) of tables to grab results from.
         *     $fields - Fields to select.
         *     $conds - An array (or string) of conditions to match.
         *     $order - ORDER BY statement. Can be an array.
         *     $params - An associative array of parameters used in the query.
         *     $limit - Limit for results.
         *     $offset - Offset for the select statement.
         *     $group - GROUP BY statement. Can be an array.
         *     $left_join - An array of additional LEFT JOINs.
         *     $throw_exceptions - Should exceptions be thrown on error?
         */
        public function select($tables, $fields = "*", $conds = null, $order = null, $params = array(), $limit = null, $offset = null, $group = null, $left_join = array(), $throw_exceptions = false) {
            return $this->query(QueryBuilder::build_select($tables, $fields, $conds, $order, $limit, $offset, $group, $left_join, $params), $params, $throw_exceptions);
        }

        /**
         * Function: insert
         * Performs an INSERT with given data.
         *
         * Parameters:
         *     $table - Table to insert to.
         *     $data - An associative array of data to insert.
         *     $params - An associative array of parameters used in the query.
         *     $throw_exceptions - Should exceptions be thrown on error?
         */
        public function insert($table, $data, $params = array(), $throw_exceptions = false) {
            return $this->query(QueryBuilder::build_insert($table, $data, $params), $params, $throw_exceptions);
        }

        /**
         * Function: replace
         * Performs either an INSERT or an UPDATE depending on
         * whether a row exists with the specified keys matching
         * their values in the data.
         *
         * Parameters:
         *     $table - Table to update or insert into.
         *     $keys - Columns to match on.
         *     $data - Data for the insert and value matches for the keys.
         *     $params - An associative array of parameters to be used in the query.
         *     $throw_exceptions - Should exceptions be thrown on error?
         */
        public function replace($table, $keys, $data, $params = array(), $throw_exceptions = false) {
            $match = array();
            foreach ((array) $keys as $key)
                $match[$key] = $data[$key];

            if ($this->count($table, $match, $params))
                $this->update($table, $match, $data, $params, $throw_exceptions);
            else
                $this->insert($table, $data, $params, $throw_exceptions);
        }

        /**
         * Function: update
         * Performs an UDATE with given criteria and data.
         *
         * Parameters:
         *     $table - Table to update.
         *     $conds - Rows to update.
         *     $data - An associative array of data to update.
         *     $params - An associative array of parameters used in the query.
         *     $throw_exceptions - Should exceptions be thrown on error?
         */
        public function update($table, $conds, $data, $params = array(), $throw_exceptions = false) {
            return $this->query(QueryBuilder::build_update($table, $conds, $data, $params), $params, $throw_exceptions);
        }

        /**
         * Function: delete
         * Performs a DELETE with given criteria.
         *
         * Parameters:
         *     $table - Table to delete from.
         *     $conds - Rows to delete..
         *     $params - An associative array of parameters used in the query.
         *     $throw_exceptions - Should exceptions be thrown on error?
         */
        public function delete($table, $conds, $params = array(), $throw_exceptions = false) {
            return $this->query(QueryBuilder::build_delete($table, $conds, $params), $params, $throw_exceptions);
        }

        /**
         * Function: latest
         * Returns the last inserted sequential value.
         * Both function arguments are only relevant for PostgreSQL.
         *
         * Parameters:
         *     $table - Table to get the latest value from.
         *     $seq - Name of the sequence.
         */
        public function latest($table, $seq = "id_seq") {
            if (!isset($this->db))
                $this->connect();

            switch($this->method) {
                case "pdo":
                    return $this->db->lastInsertId($this->prefix.$table."_".$seq);
                    break;
                case "mysqli":
                    return $this->db->insert_id;
                    break;
            }
        }

        /**
         * Function: escape
         * Escapes a string, escaping things like $1 and C:\foo\bar so that they don't get borked by the preg_replace.
         *
         * This also handles calling the SQL connection method's "escape_string" functions.
         *
         * Only integers, finite floats and booleans (as 1 or 0) are left without quotes.
         * Strings are always quoted, even when they look like a number, so that MySQL
         * compares them with text columns as text.
         *
         * Parameters:
         *     $string - String to escape.
         *     $quotes - Auto-wrap the string in quotes (@'@)?
         */
        public function escape($string, $quotes = true) {
            if (!isset($this->db))
                $this->connect();

            if (is_bool($string))
                $string = (int) $string;

            if (is_null($string))
                $string = '';

            $number = (is_int($string) or (is_float($string) and is_finite($string)));

            switch($this->method) {
                case "pdo":
                    $string = ltrim(rtrim($this->db->quote($string), "'"), "'");
                    break;
                case "mysqli":
                    $string = $this->db->escape_string($string);
                    break;
            }

            # I don't think this ever worked how it intended.
            # I've tested PDO, MySQLi, and MySQL and they all
            # properly escape with this disabled, but get double
            # escaped with this uncommented:
            # $string = str_replace('\\', '\\\\', $string);
            $string = str_replace('$', '\$', $string);

            if ($quotes and !$number)
                $string = "'".$string."'";

            return $string;
        }

        /**
         * Function: year_from_datetime
         * Returns the year of a datetime.
         *
         * Parameters:
         *     $datetime - DATETIME value.
         */
        public function year_from_datetime($datetime) {
            return when("Y", $datetime);
        }

        /**
         * Function: month_from_datetime
         * Returns the month of a datetime.
         *
         * Parameters:
         *     $datetime - DATETIME value.
         */
        public function month_from_datetime($datetime) {
            return when("m", $datetime);
        }

        /**
         * Function: day_from_datetime
         * Returns the day of a datetime.
         *
         * Parameters:
         *     $datetime - DATETIME value.
         */
        public function day_from_datetime($datetime) {
            return when("d", $datetime);
        }

        /**
         * Function: hour_from_datetime
         * Returns the hour of a datetime.
         *
         * Parameters:
         *     $datetime - DATETIME value.
         */
        public function hour_from_datetime($datetime) {
            return when("g", $datetime);
        }

        /**
         * Function: minute_from_datetime
         * Returns the minute of a datetime.
         *
         * Parameters:
         *     $datetime - DATETIME value.
         */
        public function minute_from_datetime($datetime) {
            return when("i", $datetime);
        }

        /**
         * Function: second_from_datetime
         * Returns the second of a datetime.
         *
         * Parameters:
         *     $datetime - DATETIME value.
         */
        public function second_from_datetime($datetime) {
            return when("s", $datetime);
        }

        /**
         * Function: like
         * A LIKE comparison for SQLite that ignores letter case beyond ASCII, used by <keywords> as chyrp_like().
         *
         * Parameters:
         *     $pattern - The pattern, with % and _ as wildcards.
         *     $value - The text to compare.
         */
        public function like($pattern, $value) {
            if (!isset($pattern) or !isset($value))
                return null;

            $pattern = (string) $pattern;
            $value = (string) $value;
            $flags = 's';

            if (mb_check_encoding($pattern, 'UTF-8') and mb_check_encoding($value, 'UTF-8')) {
                $pattern = mb_convert_case($pattern, MB_CASE_FOLD_SIMPLE, 'UTF-8');
                $value = mb_convert_case($value, MB_CASE_FOLD_SIMPLE, 'UTF-8');
                $flags.= 'u';
            } else {
                $pattern = strtolower($pattern);
                $value = strtolower($value);
            }

            $regexes = array();
            foreach (explode('%', $pattern) as $segment)
                $regexes[] = implode('.', array_map(fn ($part) => preg_quote($part, '/'), explode('_', $segment)));

            $first = array_shift($regexes);
            $last = array_pop($regexes);

            if (!isset($last))
                return (int) preg_match('/\A'.$first.'\z/'.$flags, $value);

            if (!preg_match('/\A'.$first.'/'.$flags, $value, $match))
                return 0;

            $at = strlen($match[0]);

            if ($last === '')
                $end = strlen($value);
            elseif (preg_match('/'.$last.'\z/'.$flags, $value, $match, PREG_OFFSET_CAPTURE, $at))
                $end = $match[0][1];
            else
                return 0;

            foreach ($regexes as $regex) {
                if ($regex === '')
                    continue;

                if (!preg_match('/'.$regex.'/'.$flags, $value, $match, PREG_OFFSET_CAPTURE, $at) or
                    $match[0][1] + strlen($match[0][0]) > $end)
                    return 0;

                $at = $match[0][1] + strlen($match[0][0]);
            }

            return 1;
        }

        /**
         * Function: current
         * Returns a singleton reference to the current connection.
         *
         * Parameters:
         *     $settings - If specified, a new connection is returned instead: an array of settings to use if the
         *                 config has none, or @true@ to ignore errors.
         */
        public static function & current($settings = false) {
            if ($settings) {
                static $loaded_settings = null;
                $loaded_settings = new self($settings);
                return $loaded_settings;
            }

            static $instance = null;
            $instance = (empty($instance)) ? new self() : $instance ;
            return $instance;
        }
    }
