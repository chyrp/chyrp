<?php

/** Stand-ins for running MainController::parse() in unit tests. */

if (!defined('AJAX'))
    define('AJAX', false);

class Config {
    public $url = 'http://localhost';
    public $clean_urls = true;
    public $post_url = '(year)/(month)/(day)/(url)/';
    public $feed_items = 20;
    public $routes = array();

    public static function & current() {
        static $instance = null;
        $instance = (empty($instance)) ? new self() : $instance ;
        return $instance;
    }
}

class Trigger {
    public static function & current() {
        static $instance = null;
        $instance = (empty($instance)) ? new self() : $instance ;
        return $instance;
    }

    public function call($name) {
        return false;
    }

    public function filter(&$target, $name) {
        return $target;
    }
}

class Post {
    static $url_attrs = array('(year)'  => '([0-9]{4})',
                              '(month)' => '([0-9]{1,2})',
                              '(day)'   => '([0-9]{1,2})',
                              '(url)'   => '([^\/]+)');
}
