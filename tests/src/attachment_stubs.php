<?php

/*
 * Stand-ins for the Attachments module's unit tests, which run in their own
 * processes with the real SQL class on an in-memory SQLite database. Config
 * keeps settings in memory (with upgrade.php's static get()), Trigger records
 * the calls it gets, AttachmentOwner is an entity whose editable() answer the
 * test sets, and the visitor's Group has the permissions the test lists.
 */

foreach (['DEBUG', 'UPGRADING', 'INSTALLING', 'XML_RPC', 'ADMIN', 'AJAX'] as $constant)
    if (!defined($constant))
        define($constant, false);

if (!class_exists('Config', false)) {
    #[\AllowDynamicProperties]
    class Config {
        public $sql = ['adapter' => 'sqlite', 'database' => ':memory:', 'prefix' => ''];
        public $url = 'https://example.test/blog';
        public $chyrp_url = 'https://example.test/chyrp';
        public $uploads_path = '/uploads/';
        public $secure_hashkey = 'key';

        public static function & current() {
            static $instance = null;
            $instance = $instance ?: new self;
            return $instance;
        }

        public function set($setting, $value) {
            $this->$setting = $value;
            return true;
        }

        public static function get($setting) {
            return self::current()->$setting ?? null;
        }

        public function remove($setting) {
            unset($this->$setting);
        }
    }
}

if (!class_exists('Trigger', false)) {
    class Trigger {
        public $calls = [];
        public $priorities = [];

        public static function & current() {
            static $instance = null;
            $instance = $instance ?: new self;
            return $instance;
        }

        public function call($name, ...$args) {
            $this->calls[] = [$name, $args];
            return false;
        }

        public function exists($name) {
            return false;
        }

        public function filter(&$target, $name) {
            return $target;
        }
    }
}

if (!class_exists('Modules', false)) {
    class Modules {
        public static $instances = [];
    }
}

if (!class_exists('AttachmentOwner', false)) {
    class AttachmentOwner extends Model {
        public static $ids = [];
        public static $editable = true;
        public $id;
        public $no_results = true;

        public function __construct($id, $options = []) {
            $this->no_results = !in_array($options['where']['id'] ?? $id, self::$ids);
        }

        public function editable($user = null) {
            return !$this->no_results and self::$editable;
        }
    }
}

if (!class_exists('Group', false)) {
    class Group {
        public static $permissions = [];
        public $no_results = false;

        public function can(...$permissions) {
            return (bool) array_intersect($permissions, self::$permissions);
        }

        static function add_permission($id, $name = null) {
            SQL::current()->insert('permissions', ['id' => $id, 'name' => $name, 'group_id' => 0]);
        }

        static function remove_permission($id) {
            SQL::current()->delete('permissions', ['id' => $id]);
        }
    }
}

if (!class_exists('Visitor', false)) {
    class Visitor {
        public $group;

        public static function & current() {
            static $visitor = null;
            if ($visitor === null) {
                $visitor = new self;
                $visitor->group = new Group;
            }
            return $visitor;
        }
    }
}
