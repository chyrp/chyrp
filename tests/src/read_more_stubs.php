<?php

/*
 * Stand-ins for the parts of Chyrp the Read More module calls, for the unit
 * tests: the enabled modules (Config) and the current action (Route). Loaded
 * only when the real classes aren't.
 */

if (!class_exists("Config", false)) {
    class Config
    {
        public $enabled_modules = array();
        public $allow_nested_comments = false;

        public static function & current()
        {
            static $instance = null;
            $instance = $instance ?: new self;
            return $instance;
        }
    }
}

if (!class_exists("Route", false)) {
    class Route
    {
        public $action = "index";
        public $controller = null;

        public static function & current()
        {
            static $instance = null;
            $instance = $instance ?: new self;
            return $instance;
        }
    }
}
