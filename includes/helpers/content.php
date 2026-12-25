<?php
    /**
     * File: Helpers: Content
     * Unique post and page URLs, and search keywords.
     */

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
     * Function: typed_keyword
     * Returns the value of a keyword search in a form the column's type accepts, or @null@ if it doesn't fit.
     * Booleans become 1 or 0.
     *
     * Parameters:
     *     $value - The value searched for.
     *     $type - The column's type as PostgreSQL names it, or an empty string to accept any value.
     */
    function typed_keyword($value, $type) {
        if (str_starts_with($type, 'int')) {
            $limits = array('int2' => '32767', 'int4' => '2147483647');
            $limit = $limits[$type] ?? (string) PHP_INT_MAX;
            $digits = ltrim(ltrim($value, '+-'), '0');

            if (!preg_match('/^[+-]?[0-9]+$/', $value) or strlen($digits) > strlen($limit) or
                (strlen($digits) == strlen($limit) and strcmp($digits, $limit) > 0))
                return null;

            return $value;
        }

        if ($type == 'bool') {
            $bool = (trim($value) === '') ? null : filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ;
            return isset($bool) ? (string) (int) $bool : null ;
        }

        if (str_starts_with($type, 'timestamp') or $type == 'date') {
            $time = preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}/', $value) ? strtotime($value) : false ;

            if ($time === false or date('Y', $time) < 1 or date('Y', $time) > 9999)
                return null;

            return date('Y-m-d H:i:s', $time);
        }

        return $value;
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

        $query = mb_substr($query, 0, 255);

        $search  = array();
        $matches = array();
        $where   = array();
        $params  = array();

        $columns = null;
        $types = array();
        if ($table) {
            $result = SQL::current()->select($table, '*', null, null, array(), 1);
            $row = $result->fetch();
            $columns = is_array($row) ? array_keys($row) : array();

            if (SQL::current()->adapter == 'pgsql' and $result->query instanceof PDOStatement)
                for ($index = 0; $index < $result->query->columnCount(); $index++) {
                    $meta = $result->query->getColumnMeta($index);
                    $types[$meta['name']] = $meta['native_type'] ?? '';
                }

            if ($result->query instanceof mysqli_result) {
                $names = array(MYSQLI_TYPE_TINY => 'bool',
                               MYSQLI_TYPE_SHORT => 'int2',
                               MYSQLI_TYPE_INT24 => 'int4',
                               MYSQLI_TYPE_LONG => 'int4',
                               MYSQLI_TYPE_LONGLONG => 'int8',
                               MYSQLI_TYPE_DATETIME => 'timestamp',
                               MYSQLI_TYPE_TIMESTAMP => 'timestamp',
                               MYSQLI_TYPE_DATE => 'date');

                foreach ($result->query->fetch_fields() as $field)
                    $types[$field->name] = $names[$field->type] ?? '';
            }
        }

        $queries = explode(" ", $query);
        foreach ($queries as $query)
            if (!preg_match('/^([a-z0-9_]+):(.+)$/', $query))
                $search[] = $query;
            else
                $matches[] = $query;

        $backslash = (SQL::current()->adapter == 'sqlite') ? '\\' : '\\\\' ;
        $adapter = SQL::current()->adapter;
        $like = function ($column, $param) use ($adapter) {
            if ($adapter == 'pgsql')
                return $column.' ILIKE '.$param;

            if ($adapter == 'sqlite')
                return 'chyrp_like('.$param.', '.$column.')';

            return $column.' LIKE '.$param;
        };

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
                if ($equals == 'today' or $equals == 'yesterday') {
                    # Not LIKE, which PostgreSQL doesn't have for timestamps.
                    $where[] = 'created_at >= :day AND created_at < :next_day';
                    $params[':day'] = datetime($equals);
                    $params[':next_day'] = datetime($equals.' +1 day');
                } elseif ($equals == 'tomorrow')
                    error(__("Error"), "Unfortunately our flux capacitor is currently having issues. Try again yesterday.");
                elseif (!ctype_digit($equals) or strlen($equals) > 9)
                    $where[] = '0 = 1';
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
            } elseif (!isset($columns) or in_array($test, $columns, true)) {
                $equals = typed_keyword($equals, $types[$test] ?? '');

                if (isset($equals))
                    $where[$test] = $equals;
                else
                    $where[] = '0 = 1';
            } elseif ($table == 'posts') {
                $where['post_attributes.name'] = $test;
                $where[] = $like('post_attributes.value', ':attribute');
                $params[':attribute'] = '%'.str_replace('\\', $backslash, $equals).'%';
            }
        }

        if (!empty($search)) {
            $where[] = preg_replace_callback('/\b(?!NOT\b)([\w.]+) LIKE (:\w+)/i', fn ($match) => $like($match[1], $match[2]), $plain);
            $params[':query'] = '%'.str_replace('\\', $backslash, join(' ', $search)).'%';
        }

        $keywords = array($where, $params);

        Trigger::current()->filter($keywords, "keyword_search", $query, $plain);

        return $keywords;
    }
