<?php

/*
 * A module controller for the unit tests of {% url "..." in UrlTest %}.
 * Loading this file is the test's way of enabling the module.
 */

class UrlTestController {
    public $base = 'urltest';

    public static function & current() {
        static $instance = null;
        $instance = $instance ?: new self;
        return $instance;
    }
}
