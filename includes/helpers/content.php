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

        $backslash = (SQL::current()->adapter == 'sqlite') ? '\\' : '\\\\' ;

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
                $where['post_attributes.value like'] = '%'.str_replace('\\', $backslash, $equals).'%';
            }
        }

        if (!empty($search)) {
            $where[] = $plain;
            $params[':query'] = '%'.str_replace('\\', $backslash, join(' ', $search)).'%';
        }

        $keywords = array($where, $params);

        Trigger::current()->filter($keywords, "keyword_search", $query, $plain);

        return $keywords;
    }
