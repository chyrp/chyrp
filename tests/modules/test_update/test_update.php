<?php
    class TestUpdate extends Modules {
        const ANSWERS = array('newer', 'current', 'unreachable');

        static function update_latest($release) {
            switch (@file_get_contents(self::file())) {
                case 'newer':
                    return array('tag_name' => 'v99.0.0',
                                 'html_url' => 'https://github.com/chyrp/chyrp/releases/tag/v99.0.0',
                                 'body'     => 'The notes of a newer release.',
                                 'assets'   => array());
                case 'current':
                    return array('tag_name' => 'v'.CHYRP_VERSION,
                                 'html_url' => 'https://github.com/chyrp/chyrp/releases/tag/v'.CHYRP_VERSION,
                                 'body'     => 'The notes of this release.',
                                 'assets'   => array());
                default:
                    return false;
            }
        }

        static function main_test_update($main) {
            if (!Visitor::current()->group->can('change_settings'))
                show_403(__('Access Denied'), __('You do not have sufficient privileges to change settings.'));

            if (!valid_key($_GET))
                show_403(__('Access Denied'), __('Invalid security key.'));

            $answer = $_GET['answer'] ?? '';

            if (!in_array($answer, self::ANSWERS, true))
                error(__('Error'), __('Invalid answer.'));

            file_put_contents(self::file(), $answer, LOCK_EX);

            if (empty($_GET['keep']))
                self::forget(0);

            header('Content-Type: text/plain; charset=UTF-8');
            echo $answer;
            return true;
        }

        static function __uninstall($confirm) {
            @unlink(self::file());
            self::forget(time());
        }

        private static function forget($last) {
            $config = Config::current();
            $config->set('check_updates_last', $last);
            $config->remove('check_updates_version');
        }

        private static function file() {
            return INCLUDES_DIR.'/caches/test_update.txt';
        }
    }
