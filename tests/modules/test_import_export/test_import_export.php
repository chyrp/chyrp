<?php
    class TestImportExport extends Modules {
        public function import_choose() {
            return '<h2>Test Source</h2>'.
                   '<form id="test_import_form" class="split" action="#" method="post" enctype="multipart/form-data">'.
                   '<fieldset><p><label for="test_import_file">Test File</label>'.
                   '<input type="file" name="test_import_file" id="test_import_file" /></p></fieldset>'.
                   '</form>';
        }

        public function import_wordpress_enhancement() {
            return '<p id="test_wordpress_note">A test note.</p>';
        }

        public function import_wordpress_post_quote($data, $item) {
            if (!str_contains((string) $item->title, '[module]'))
                return $data;

            return array('content' => array('name' => (string) $item->title, 'source' => 'https://example.org/module', 'description' => ''),
                         'feather' => 'link');
        }

        public function import_wordpress_post($item, $post) {
            if (str_contains((string) $item->title, '[module]'))
                SQL::current()->update('posts', array('id' => $post->id), array('pinned' => true));
        }

        public function export_choose() {
            return '<p><label for="test_export">Test Things</label>'.
                   '<input class="checkbox" type="checkbox" name="test_export" value="" id="test_export" /></p>';
        }

        public function export($exports) {
            if (isset($_POST['test_export']))
                $exports['test.txt'] = 'test';

            return $exports;
        }
    }
