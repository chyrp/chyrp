<?php
    class TestNotices extends Modules {
        static function admin_notices($notices) {
            header('X-Test-Notices: collected');

            if (Route::current()->action == 'manage_pages') {
                $notices[] = 'The first notice has <a href="?action=modules">a link</a>.';
                $notices[] = 'The second notice.';
            }

            return $notices;
        }
    }
