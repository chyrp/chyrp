<?php
    class Paging extends Modules {
        public function __init() {
            $this->addAlias("markup_post_text", "makesafe", 8);
            $this->addAlias("markup_post_text", "split");
        }
        public function makesafe($text, $post) {
            return str_replace("<!--page-->", "(((page)))", $text);
        }
        public function split($text, $post) {
            if (!strpos($text, "(((page)))"))
                return $text;

            $text = preg_replace("/(<p>)?(\(\(\(page\)\)\))(<\/p>|<br \/>)?/", "\\2", $text);
            $split_pages = explode("(((page)))", $text);

            if (Route::current()->action == 'view')
                $post->paginated = new Paginator($split_pages, 1);
            else {
                $number = (isset($_GET['post_page']) and is_scalar($_GET['post_page'])) ? (int) $_GET['post_page'] : 1 ;
                $post->paginated = new Paginator($split_pages, 1, 'post_page', null, max(1, min($number, count($split_pages))));
            }

            return $post->paginated->result[0];
        }
        static function filter_post($post) {
            $post->next_page = false;
            $post->prev_page = false;
        }
    }
