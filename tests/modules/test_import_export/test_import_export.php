<?php
    class TestImportExport extends Modules {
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
    }
