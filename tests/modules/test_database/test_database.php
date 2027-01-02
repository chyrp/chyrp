<?php
    class TestDatabase extends Modules {
        static function main_test_database_error($main) {
            SQL::current()->query('SELECT chyrp_test_column FROM __chyrp_test_missing_table');
            return true;
        }

        static function main_test_database_exception($main) {
            throw new PDOException('SQLSTATE[HY000]: chyrp_test_secret in SELECT 1');
        }

        static function admin_test_database_exception($admin) {
            throw new TypeError('chyrp_test_secret');
        }

        static function xmlrpc_methods($methods) {
            throw new PDOException('chyrp_test_secret');
        }

        static function main_test_database_offset($main) {
            $sql = SQL::current();
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(array('all' => $sql->select('groups', 'id', null, 'id ASC')->grab('id'),
                                   'part' => $sql->select('groups', 'id', null, 'id ASC', array(), 2, 1)->grab('id')));
            return true;
        }
    }
