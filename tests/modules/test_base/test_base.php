<?php
    class TestBase extends Modules {
        static function parse_url($route) {
            if ($route->arg[0] != 'test_base')
                return;

            $route->controller = new TestBaseController();
            $route->action = oneof($route->arg[1] ?? '', $route->action, 'index');
        }
    }

    class TestBaseController {
        public $base = 'test_base';

        public function index() {
            show_404();
        }

        public function tag() {
            show_404();
        }
    }
