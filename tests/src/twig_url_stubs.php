<?php

/*
 * Stand-in for Route, for the unit tests of {% url %}: url() returns the
 * path under the controller's base, so a test can see which controller the
 * template passed.
 */

if (!class_exists('Route', false)) {
    class Route {
        public static function & current() {
            static $instance = null;
            $instance = $instance ?: new self;
            return $instance;
        }

        public function url($url, $controller = null) {
            return (isset($controller) ? $controller->base.'/' : '').$url.'/';
        }
    }
}
