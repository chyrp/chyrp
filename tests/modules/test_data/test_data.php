<?php
    class TestData extends Modules {
        static function __install() {
            if (!isset(Config::current()->test_data))
                Config::current()->set('test_data', bin2hex(random_bytes(8)));
        }

        static function __uninstall($confirm) {
            if ($confirm)
                Config::current()->remove('test_data');
        }

        static function admin_head() {
            echo '<meta name="test-data" content="'.Config::current()->test_data.'" />';
        }
    }
