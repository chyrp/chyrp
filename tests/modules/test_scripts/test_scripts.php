<?php
    class TestScripts extends Modules {
        static function script_data($data, $area) {
            $data['test_scripts'] = array('area' => $area, 'text' => '</script>"\'&');
            return $data;
        }

        static function likes_javascript() {
            echo 'likes.test_scripts = "likes_javascript";';
        }

        static function comments_javascript() {
            echo 'Comment.test_scripts = "comments_javascript";';
        }
    }
