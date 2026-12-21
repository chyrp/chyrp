<?php
    class TestKind extends Feathers implements Feather {
        static function __install() {
            if (!isset(Config::current()->test_kind))
                Config::current()->set('test_kind', bin2hex(random_bytes(8)));
        }

        static function __uninstall($confirm) {
            if ($confirm)
                Config::current()->remove('test_kind');
        }

        public function __init() {
            $this->respondTo('admin_head');
        }

        public function admin_head() {
            echo '<meta name="test-data" content="'.Config::current()->test_kind.'" />';
        }

        public function submit() {
        }

        public function update($post) {
        }

        public function title($post) {
            return '';
        }

        public function excerpt($post) {
            return '';
        }

        public function feed_content($post) {
            return '';
        }
    }
