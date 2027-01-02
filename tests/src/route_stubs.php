<?php

/**
 * Stand-ins for running Route::init() in unit tests: a Trigger that answers
 * the names in $answers, and controllers with public, protected and private methods.
 */

if (!defined('AJAX'))
    define('AJAX', false);

class Config {
    public $url = 'http://localhost';
    public $clean_urls = true;
    public $post_url = '(url)/';

    public static function & current() {
        static $instance = null;
        $instance = (empty($instance)) ? new self() : $instance ;
        return $instance;
    }
}

class Trigger {
    public $answers = array();
    public $called = array();

    public static function & current() {
        static $instance = null;
        $instance = (empty($instance)) ? new self() : $instance ;
        return $instance;
    }

    public function exists($name) {
        return in_array($name, $this->answers);
    }

    public function call($name) {
        $this->called[] = $name;
        return $this->exists($name);
    }
}

/** Asked for by show_404(), which ends here instead of showing a page. */
class Theme {
    public static function current() {
        throw new RuntimeException('Not found.');
    }
}

class RouteTestController {
    public $called = array();
    public $urls = array();

    public function index() {
        $this->called[] = 'index';
    }

    public function nothing() {
        $this->called[] = 'nothing';
        return false;
    }

    public function needs($file, $context = array()) {
        $this->called[] = 'needs '.$file;
    }

    public static function & current() {
        throw new LogicException('An address led to current().');
    }

    protected function helper() {
        $this->called[] = 'helper';
    }

    private function secret() {
        $this->called[] = 'secret';
    }
}

class RouteTestBaseController extends RouteTestController {
    public $base = 'forum';
    public $fallback = array('missing');

    private function display($page) {
        $this->called[] = 'display';
    }
}

class RouteTestParsingController extends RouteTestController {
    public $routes = array();

    public function parse($route) {
        if (count($this->routes) < 5)
            $this->routes[] = Route::current($this);
    }
}

class RouteTestFallbackController extends RouteTestController {
    public $fallback = array('missing');

    public function display($page) {
        $this->called[] = 'display '.$page;
    }
}
