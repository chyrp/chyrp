<?php

/*
 * Stand-ins for the database and the visitor, for the Session unit tests. The
 * database records the calls it gets. Loaded only when the real classes aren't.
 */

if (!class_exists("SQL", false)) {
    class SQL
    {
        public static $stored = false;
        public static $calls = array();

        public static function current()
        {
            return new self();
        }

        public function select($table, $fields, $conds, $order)
        {
            self::$calls[] = array("select", $conds);
            return new class(self::$stored) {
                public function __construct(private $value) {}
                public function fetchColumn() { return $this->value; }
            };
        }

        public function count($table, $conds)
        {
            self::$calls[] = array("count", $conds);
            return self::$stored === false ? 0 : 1;
        }

        public function insert($table, $data)
        {
            self::$calls[] = array("insert", $data["id"]);
            return true;
        }

        public function update($table, $conds, $data)
        {
            self::$calls[] = array("update", $conds["id"]);
            return true;
        }

        public function delete($table, $conds)
        {
            self::$calls[] = array("delete", $conds["id"]);
            return true;
        }
    }
}

if (!class_exists("Visitor", false)) {
    class Visitor
    {
        public $id = 0;

        public static function current()
        {
            return new self();
        }
    }
}
