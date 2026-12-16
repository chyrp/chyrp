<?php

/**
 * Stand-ins for Aggregator's import tests, which run in their own processes:
 * a Config the test fills and a Post that records what would be added.
 */

#[AllowDynamicProperties]
class Config {
    public static function & current() {
        static $instance = null;
        $instance = $instance ?: new self;
        return $instance;
    }

    public function set($name, $value) {
        $this->$name = $value;
        return true;
    }
}

class Post {
    public static $added = array();

    public static function add(...$arguments) {
        self::$added[] = $arguments;
    }

    public static function check_url($url) {
        return $url;
    }
}

class Trigger {
    public static function & current() {
        static $instance = null;
        $instance = $instance ?: new self;
        return $instance;
    }

    public function filter(&$target, $name) {
        return $target;
    }
}
