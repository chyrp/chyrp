<?php
    class TestMenu extends Modules {
        public function manage_nav($navs) {
            $navs['manage_test_menu'] = array('title' => 'Test Menu');
            $navs['manage_test_menu_queue'] = array('title' => 'Test Menu Queue',
                                                    'tab_of' => 'manage_test_menu',
                                                    'waiting' => 4);
            $navs['manage_test_menu_self'] = array('title' => 'Test Menu Self',
                                                   'tab_of' => 'manage_test_menu_self');

            return $navs;
        }

        public function manage_nav_pages($pages) {
            array_push($pages, 'manage_test_menu', 'manage_test_menu_queue', 'manage_test_menu_self');
            return $pages;
        }

        public function settings_nav($navs) {
            $navs['test_menu_settings'] = array('title' => 'Test Menu Settings');
            return $navs;
        }
    }
