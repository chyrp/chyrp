<?php
    class TestScripts extends Modules {
        static function script_data($data, $area) {
            $data['test_scripts'] = array('area' => $area, 'text' => '</script>"\'&');
            return $data;
        }

        static function javascript() {
            echo 'Post.test_scripts = "javascript";';
        }

        static function ajax_post_edit_form_javascript() {
            echo 'Post.test_scripts_form = id;';
        }

        static function likes_javascript() {
            echo 'likes.test_scripts = "likes_javascript";';
        }

        static function comments_javascript() {
            echo 'Comment.test_scripts = "comments_javascript";';
        }

        static function admin_javascript() {
            echo 'Admin.test_scripts = "admin_javascript";';
        }
    }
