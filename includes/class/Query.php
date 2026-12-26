<?php
    /**
     * Class: Query
     * Handles a query based on the <SQL.$method>.
     */
    #[\AllowDynamicProperties]
    class Query {
        # Variable: $query
        # Holds the current query.
        public $query;

        # Variable: $sql
        # The <SQL> instance that runs the query.
        public $sql;

        # Variable: $db
        # The database connection of <SQL>.
        public $db;

        # Array: $params
        # The parameters of the query.
        public $params = array();

        # Boolean: $throw_exceptions
        # Throw exceptions on error?
        public $throw_exceptions = false;

        /**
         * Function: __construct
         * Creates a query based on the <SQL.$method>.
         *
         * Parameters:
         *     $sql - <SQL> instance.
         *     $query - Query to execute.
         *     $params - An associative array of parameters used in the query.
         *     $throw_exceptions - Throw exceptions on error?
         */
        public function __construct($sql, $query, $params = array(), $throw_exceptions = false) {
            if (DEBUG)
                global $time_start;

            $this->sql = $sql;
            $this->sql->error = '';

            # Don't count config setting queries.
            $count = !preg_match("/^SET /", strtoupper($query));

            if ($count)
                ++$this->sql->queries;

            $this->db =& $this->sql->db;

            foreach ($params as $name => $value)
                if (is_bool($value))
                    $params[$name] = (int) $value;

            $this->params = $params;
            $this->throw_exceptions = $throw_exceptions;
            $this->queryString = $query;

            if ($count and defined('DEBUG') and DEBUG) {
                $trace = debug_backtrace();
                $target = $trace[$index = 0];

                # Getting a traceback from these files doesn't help much.
                while (match_it(array("/SQL\.php/", "/Model\.php/", "/\/model\//"), $target["file"]))
                    if (isset($trace[$index + 1]["file"]))
                        $target = $trace[$index++];
                    else
                        break;

                $logQuery = $query;
                foreach ($params as $name => $val)
                    $logQuery = preg_replace("/{$name}([^a-zA-Z0-9_]|$)/", str_replace("\\", "\\\\", $this->sql->escape($val))."\\1", $logQuery);

                $this->sql->debug[] = array("number" => $this->sql->queries,
                                            "file" => str_replace(MAIN_DIR."/", "", $target["file"]),
                                            "line" => $target["line"],
                                            "query" => $logQuery,
                                            "time" => timer_stop());
            }

            switch($this->sql->method) {
                case "pdo":
                    try {
                        $this->query = $this->db->prepare($query);
                        $result = $this->query->execute($params);
                        $this->query->setFetchMode(PDO::FETCH_ASSOC);

                        $this->queryString = $query;
                        foreach ($params as $name => $val)
                            $this->queryString = preg_replace("/{$name}([^a-zA-Z0-9_]|$)/",
                                                              str_replace(array("\\", "\$"),
                                                                          array("\\\\", "\\\$"),
                                                                          $this->sql->escape($val))."\\1",
                                                              $this->queryString);

                        if (!$result)
                            throw new PDOException;
                    } catch (PDOException $error) {
                        if (!empty($error->errorInfo[1]) and $error->errorInfo[1] == 17)
                            new self($sql, $query, $params, $throw_exceptions);
                        else {
                            $this->query = false;
                            $this->handle($error);
                        }
                    }
                    break;
                case "mysqli":
                    if (!empty($params)) {
                        $names = array_keys($params);
                        usort($names, function ($a, $b) { return strlen($b) - strlen($a); });

                        $sql = $this->sql;
                        $query = preg_replace_callback('/(?:'.implode('|', array_map(function ($name) { return preg_quote($name, '/'); }, $names)).
                                                       ')(?![a-zA-Z0-9_])/',
                                                       function ($match) use ($params, $sql) {
                                                           return isset($params[$match[0]]) ? $sql->escape($params[$match[0]]) : 'NULL';
                                                       },
                                                       $query);
                    }

                    $this->queryString = $query;

                    try {
                        if (!$this->query = $this->db->query($query))
                            throw new Exception($this->db->error);
                    } catch (Exception $error) {
                        $this->handle($error);
                    }
                    break;
            }
        }

        /**
         * Function: fetchColumn
         * Fetches a column of the current row.
         *
         * Parameters:
         *     $column - The offset of the column to grab. Default 0.
         */
        public function fetchColumn($column = 0) {
            switch($this->sql->method) {
                case "pdo":
                    return $this->query->fetchColumn($column);
                case "mysqli":
                    $result = $this->query->fetch_array();
                    return $result[$column] ?? [];
            }
        }

        /**
         * Function: fetch
         * Returns the current row as an array.
         */
        public function fetch() {
            switch($this->sql->method) {
                case "pdo":
                    return $this->query->fetch();
                case "mysqli":
                    return $this->query->fetch_array();
            }
        }

        /**
         * Function: fetchObject
         * Returns the current row as an object.
         */
        public function fetchObject() {
            switch($this->sql->method) {
                case "pdo":
                    return $this->query->fetchObject();
                case "mysqli":
                    return $this->query->fetch_object();
            }
        }

        /**
         * Function: affected
         * Returns the number of rows the query changed.
         */
        public function affected() {
            if ($this->sql->method == 'mysqli')
                return $this->db->affected_rows;

            return ($this->query instanceof PDOStatement) ? $this->query->rowCount() : 0 ;
        }

        /**
         * Function: fetchAll
         * Returns an array of every result.
         *
         * Parameters:
         *     $style - The PDO fetch mode. Not used with MySQLi.
         */
        public function fetchAll($style = null) {
            switch($this->sql->method) {
                case "pdo":
                    return ($style === null) ? $this->query->fetchAll() : $this->query->fetchAll($style);
                case "mysqli":
                    $results = array();

                    while ($row = $this->query->fetch_assoc())
                        $results[] = $row;

                    return $results;
            }
        }

        /**
         * Function: grab
         * Grabs all the given column out of the full result of a query.
         *
         * Parameters:
         *     $column - Name of the column to grab.
         *
         * Returns:
         *     An array of all the values of that column in the result.
         */
         public function grab($column) {
            $all = $this->fetchAll();

            $result = array();
            foreach ($all as $row)
                $result[] = $row[$column];

            return $result;
         }

        /**
         * Function: handle
         * Handles exceptions thrown by failed queries.
         *
         * Parameters:
         *     $error - The exception that was thrown.
         */
        public function handle($error) {
            $this->sql->error = $error;

            if (UPGRADING or $this->sql->silence_errors) return false;

            $message = $error->getMessage();

            $details = "\n\n<pre>".print_r($this->queryString, true)."\n\n<pre>".print_r($this->params, true)."</pre>\n\n<pre>".$error->getTraceAsString().'</pre>';

            if ($this->throw_exceptions or (XML_RPC and class_exists('XMLRPC', false)))
                throw new Exception($message.$details);

            database_error($message, $details);
        }
    }
