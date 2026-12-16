<?php

/** Stand-ins for upgrade.php: settings in memory with its static methods, and the functions that print each step. */
define('UPGRADING', true);

#[\AllowDynamicProperties]
class Config {
    public $sql = ['adapter' => 'sqlite', 'database' => ':memory:', 'prefix' => 'my_'];

    public static function & current() {
        static $instance = null;
        $instance = $instance ?: new self;
        return $instance;
    }

    public static function get($setting) {
        return self::current()->$setting ?? null;
    }

    public static function set($setting, $value, $message = null) {
        self::current()->$setting = $value;
        echo $message.test(true);
    }

    public static function fallback($setting, $value) {
        if (!isset(self::current()->$setting))
            self::current()->$setting = $value;
    }

    public static function remove($setting) {
        unset(self::current()->$setting);
    }
}

function test($result) {
    return $result ? " done\n" : " failed\n";
}
