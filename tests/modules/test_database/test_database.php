<?php
    class TestDatabase extends Modules {
        static function main_test_database_error($main) {
            SQL::current()->query('SELECT chyrp_test_column FROM __chyrp_test_missing_table');
            return true;
        }
    }
