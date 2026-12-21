<?php
    class TestMail extends Modules {
        static function send_mail($function) {
            return 'TestMail::keep';
        }

        static function keep($to, $subject, $message, $headers = '') {
            $sent = self::sent();
            $sent[] = array('to' => $to, 'subject' => $subject, 'message' => $message, 'headers' => $headers);
            return file_put_contents(self::file(), json_encode($sent), LOCK_EX) !== false;
        }

        static function main_test_mail($main) {
            if (!Visitor::current()->group->can('change_settings'))
                show_403(__('Access Denied'), __('You do not have sufficient privileges to change settings.'));

            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(self::sent());
            return true;
        }

        static function __uninstall($confirm) {
            @unlink(self::file());
        }

        private static function file() {
            return INCLUDES_DIR.'/caches/test_mail.json';
        }

        private static function sent() {
            return is_file(self::file()) ? json_decode(file_get_contents(self::file()), true) : array();
        }
    }
