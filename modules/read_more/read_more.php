<?php
    class ReadMore extends Modules {
        public function __init() {
            $this->addAlias("markup_post_text", "makesafe", 8);
        }

        # Replace the "read more" indicator before markup modules get to it.
        static function makesafe($text, $post = null) {
            # Catch posts created with the WYSIWYG editor
            if (is_string($text)) $text = str_replace("&lt;!--more--&gt;", "<!--more-->", $text);

            if (!is_string($text) or !preg_match("/<!--more(\((.+)\))?-->/", $text)) return $text;

            $controller = Route::current()->controller;
            if ($controller instanceof MainController and $controller->feed)
                return str_replace("<!--more-->", "", $text);

            $url = (isset($post) and !$post->no_results) ? $post->url() : "#" ;

            # For the curious: e51b2b9a58824dd068d8777ec6e97e4d is a md5 of "replace me!"
            return preg_replace("/<!--more(\((.+)\))?-->/", '<a class="read_more" href="'.$url.'">e51b2b9a58824dd068d8777ec6e97e4d</a>(((more\\1)))', $text);
        }

        # To be used in the Twig template as ${ post.body | read_more("Read more...") }
        static function read_more($text, $string = null) {
            if (!substr_count($text, "e51b2b9a58824dd068d8777ec6e97e4d"))
                return $text;

            if (Route::current()->action == "view")
                return preg_replace('/(<p>)?<a class="read_more" href="([^"]+)">e51b2b9a58824dd068d8777ec6e97e4d<\/a>\(\(\(more(\((.+)\))?\)\)\)(<\/p>(\n\n<\/p>(\n\n)?)?)?/', "", $text);

            list($start, $rest) = explode('e51b2b9a58824dd068d8777ec6e97e4d</a>', $text, 2) + array(1 => '');
            if (!preg_match('/^\(\(\(more(?:\(([^\n]+?)\))?\)\)\)(?!\))/', $rest, $more))
                return $text;

            if (isset($more[1]) and trim(strip_tags($more[1])) !== '')
                $string = strip_tags($more[1]);
            elseif (!isset($string) or $string instanceof Post) # If it's called from anywhere but Twig the post will be passed as a second argument.
                $string = __("Read More &raquo;", "theme");

            return $start.$string.'</a>'.self::closing_tags($start.'</a>');
        }

        /**
         * Function: closing_tags
         * Returns the closing tags for the elements left open in a piece of HTML.
         *
         * Parameters:
         *     $html - The HTML.
         */
        private static function closing_tags($html) {
            $open = array();

            preg_match_all('/<(\/?)([a-z][a-z0-9]*)\b(?:"[^"]*"|\'[^\']*\'|[^>"\'])*>/i', preg_replace('/<!--.*?-->/s', '', $html), $tags, PREG_SET_ORDER);
            foreach ($tags as $tag) {
                $name = strtolower($tag[2]);
                if (in_array($name, array('area', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr')) or
                    substr($tag[0], -2) === '/>')
                    continue;

                if ($tag[1] === '')
                    $open[] = $name;
                elseif (($index = array_search($name, array_reverse($open, true), true)) !== false)
                    $open = array_slice($open, 0, $index);
            }

            return $open ? '</'.implode('></', array_reverse($open)).'>' : '';
        }

        static function title_from_excerpt($text) {
            $split = preg_split("/(<p>)?<a class=\"read_more\" href=\"([^\"]+)\">e51b2b9a58824dd068d8777ec6e97e4d<\/a>(<\/p>(\n\n<\/p>(\n\n)?)?|<br \/>)?/", (string) $text);
            return $split[0];
        }

        public function preview($text) {
            return preg_replace("/<!--more(\(([^\)]+)\))?-->/", "<hr />", $text);
        }
    }
