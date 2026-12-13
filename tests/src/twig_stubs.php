<?php

/*
 * Stand-ins for the parts of Chyrp that Twig calls at run time, for the unit
 * tests (the real Trigger reads the site's configuration). Loaded only when
 * the real classes aren't.
 *
 * Unknown filters go to Trigger, which is how modules add filters such as
 * markup_text. This one knows a single module filter, "shout".
 */

if (!class_exists('Modules', false)) {
    class Modules
    {
        public static $instances = array();
    }
}

if (!class_exists('Trigger', false)) {
    class Trigger
    {
        public static function & current()
        {
            static $instance = null;
            $instance = $instance ?: new self;
            return $instance;
        }

        public function exists($name)
        {
            return $name === 'shout';
        }

        public function filter(&$target, $name)
        {
            return $name === 'shout' ? strtoupper($target).'!' : $target;
        }
    }
}
