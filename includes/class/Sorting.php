<?php
    /**
     * Class: Sorting
     * Sorts a list in the admin by one of the columns it allows, chosen with @sort@ and @dir@ in the request.
     */
    class Sorting {
        # Variable: $current
        # The sorting of the page being shown.
        static $current = null;

        # Array: $columns
        # The columns that can be sorted by: key => array("sql" => an SQL expression, "value" => a function that
        # returns an item's value for lists that aren't read from the database, "first" => "asc" or "desc").
        public $columns = array();

        # String: $key
        # The column chosen in the request, or null.
        public $key = null;

        # String: $dir
        # "asc" or "desc".
        public $dir = 'asc';

        # String: $default
        # The column the list is sorted by when none is chosen.
        public $default = null;

        # String: $default_dir
        # The direction of the default column.
        public $default_dir = 'desc';

        /**
         * Function: __construct
         * Reads the sorting from the request.
         *
         * Parameters:
         *     $columns - The columns that can be sorted by.
         *     $default - The column the list is sorted by when none is chosen.
         *     $default_dir - Its direction.
         */
        public function __construct($columns, $default = null, $default_dir = 'desc') {
            $this->columns = $columns;
            $this->default = $default;
            $this->default_dir = ($default_dir == 'asc') ? 'asc' : 'desc' ;

            $key = $_GET['sort'] ?? null;

            if (is_string($key) and isset($columns[$key])) {
                $this->key = $key;
                $dir = $_GET['dir'] ?? null;
                $this->dir = ($dir === 'asc' or $dir === 'desc') ? $dir : self::first($columns[$key]);
            }

            self::$current = $this;
        }

        /**
         * Function: current
         * Returns the sorting of the page being shown, or null.
         */
        public static function current() {
            return self::$current;
        }

        /**
         * Function: has
         * Can the list be sorted by this column?
         */
        public function has($key) {
            return isset($this->columns[$key]);
        }

        /**
         * Function: shown
         * Returns the column and direction the list is shown in.
         */
        public function shown() {
            return isset($this->key) ? array($this->key, $this->dir) : array($this->default, $this->default_dir) ;
        }

        /**
         * Function: placeholders
         * Puts the rows of a model's placeholders in the chosen order, or in the default column's order.
         *
         * Parameters:
         *     $placeholders - array($rows, $model) from a @find@ with "placeholders".
         *     $table - The model's table.
         */
        public function placeholders($placeholders, $table) {
            list($key, $dir) = $this->shown();

            if (!isset($key) or empty($placeholders[0]) or !isset($this->columns[$key]['sql']))
                return $placeholders;

            $ids = array();
            foreach ($placeholders[0] as $row)
                $ids[] = (int) (is_array($row['id']) ? reset($row['id']) : $row['id']);

            $dir = strtoupper($dir);
            $result = SQL::current()->query('SELECT __'.$table.'.id AS id FROM __'.$table.
                                            ' WHERE __'.$table.'.id IN ('.implode(',', array_unique($ids)).')'.
                                            ' ORDER BY '.$this->columns[$key]['sql'].' '.$dir.', __'.$table.'.id '.$dir);

            $position = array();
            foreach ($result->fetchAll() as $index => $row)
                $position[(int) $row['id']] = $index;

            $rows = $placeholders[0];
            usort($rows, function($a, $b) use ($position) {
                $a = (int) (is_array($a['id']) ? reset($a['id']) : $a['id']);
                $b = (int) (is_array($b['id']) ? reset($b['id']) : $b['id']);
                return ($position[$a] ?? PHP_INT_MAX) <=> ($position[$b] ?? PHP_INT_MAX);
            });

            return array($rows, $placeholders[1]);
        }

        /**
         * Function: items
         * Puts a list that isn't read from the database in the chosen order.
         *
         * Parameters:
         *     $items - The items.
         */
        public function items($items) {
            if (!isset($this->key) or !isset($this->columns[$this->key]['value']))
                return $items;

            $value = $this->columns[$this->key]['value'];
            $sign = ($this->dir == 'desc') ? -1 : 1 ;
            $keyed = array();

            foreach (array_values($items) as $index => $item)
                $keyed[] = array($value($item), $index, $item);

            usort($keyed, function($a, $b) use ($sign) {
                $order = (is_numeric($a[0]) and is_numeric($b[0])) ?
                    ($a[0] <=> $b[0]) :
                    strnatcasecmp((string) $a[0], (string) $b[0]) ;

                return ($order * $sign) ?: ($a[1] <=> $b[1]);
            });

            return array_column($keyed, 2);
        }

        /**
         * Function: url
         * Returns the address that sorts the list by a column, keeping the search and filters.
         *
         * Parameters:
         *     $key - The column.
         *     $dir - The direction; by default the other one if the list is shown in this column.
         */
        public function url($key, $dir = null) {
            list($shown, $shown_dir) = $this->shown();

            if (!isset($dir))
                $dir = ($shown == $key) ? (($shown_dir == 'asc') ? 'desc' : 'asc') : self::first($this->columns[$key] ?? array()) ;

            $params = array();
            foreach ($_GET as $name => $value)
                if (is_string($name) and is_string($value) and $value !== '' and !in_array($name, array('sort', 'dir', 'page', 'hash'), true))
                    $params[$name] = $value;

            $params['sort'] = $key;
            $params['dir'] = $dir;

            return '?'.http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        }

        /**
         * Function: th
         * Returns a column header that sorts the list by the column.
         *
         * Parameters:
         *     $key - The column.
         *     $title - The header's text.
         *     $class - Classes for the header.
         */
        public function th($key, $title, $class = '') {
            $class = ($class === '') ? '' : ' class="'.fix($class, true).'"' ;

            if (!$this->has($key))
                return '<th'.$class.'>'.$title.'</th>';

            list($shown, $shown_dir) = $this->shown();
            $sort = ($shown == $key) ? ' aria-sort="'.(($shown_dir == 'asc') ? 'ascending' : 'descending').'"' : '' ;

            return '<th'.$class.$sort.'><a class="sort-link" href="'.fix($this->url($key), true, true).'">'.$title.
                   '<span class="sort-arrow" aria-hidden="true"></span></a></th>';
        }

        /**
         * Function: first
         * Returns the direction a column is sorted in first.
         */
        private static function first($column) {
            return (($column['first'] ?? 'asc') == 'desc') ? 'desc' : 'asc' ;
        }
    }
