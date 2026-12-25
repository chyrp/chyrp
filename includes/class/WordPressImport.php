<?php
    /**
     * Class: WordPressImport
     * Turns WordPress posts in the link, quote, video and image formats into posts of the matching feather.
     */
    class WordPressImport {
        # Array: $feathers
        # WordPress's post formats and the feathers they become.
        static $feathers = array('link'  => 'link',
                                 'quote' => 'quote',
                                 'video' => 'video',
                                 'image' => 'photo');

        # Array: $photo_extensions
        # The kinds of images a Photo post can show.
        static $photo_extensions = array('jpg', 'jpeg', 'png', 'gif', 'bmp');

        /**
         * Function: post
         * Returns an imported post as its format's feather, if that feather is on and the post has what it needs.
         *
         * Parameters:
         *     $data - array("content" => array("title" => ..., "body" => ...), "feather" => "text").
         *     $format - The post's WordPress format, e.g. "link".
         *
         * Returns:
         *     The post as the feather, or $data unchanged.
         */
        public static function post($data, $format) {
            $feather = self::$feathers[$format] ?? null;

            if (!isset($feather) or ($data['feather'] ?? '') != 'text' or !feather_enabled($feather))
                return $data;

            $title = trim((string) ($data['content']['title'] ?? ''));
            $body = trim((string) ($data['content']['body'] ?? ''));
            $content = self::$format($title, $body);

            if ($content === false)
                return $data;

            if (isset($data['content']['imported_from']))
                $content['imported_from'] = $data['content']['imported_from'];

            return array('content' => $content, 'feather' => $feather);
        }

        /**
         * Function: link
         * A link post: the first link in the body, which must be a web address.
         */
        private static function link($title, $body) {
            $pattern = '~<a\s[^>]*href=(["\'])(.*?)\1[^>]*>(.*?)</a>~is';

            if (!preg_match($pattern, $body, $anchor))
                return false;

            $source = trim($anchor[2]);

            if ($source === '' or web_address($source) !== $source)
                return false;

            return array('name'        => ($title !== '') ? $title : trim(strip_tags($anchor[3])),
                         'source'      => $source,
                         'description' => self::rest(preg_replace($pattern, '', $body, 1)));
        }

        /**
         * Function: quote
         * A quote post: the first blockquote in the body, and the rest as its source.
         */
        private static function quote($title, $body) {
            $pattern = '~<blockquote\b[^>]*>(.*?)</blockquote>~is';

            if (!preg_match($pattern, $body, $blockquote) or trim($blockquote[1]) === '')
                return false;

            return array('quote'  => trim($blockquote[1]),
                         'source' => self::rest(preg_replace($pattern, '', $body, 1)));
        }

        /**
         * Function: video
         * A video post: the first address in the body that the Video feather has a player for.
         */
        private static function video($title, $body) {
            if (!isset(Feathers::$instances['video']) or
                !preg_match_all('~https?://[^\s"\'<>\[\]]+~i', $body, $addresses))
                return false;

            foreach ($addresses[0] as $address) {
                $embed = Feathers::$instances['video']->embed_tag($address);

                if ($embed === $address)
                    continue;

                $quoted = preg_quote($address, '~');
                foreach (array('~<a\s[^>]*href=(["\'])'.$quoted.'\1[^>]*>.*?</a>~is',
                               '~\[embed[^\]]*\]\s*'.$quoted.'\s*\[/embed\]~i',
                               '~'.$quoted.'~') as $pattern) {
                    $caption = preg_replace($pattern, '', $body, 1, $count);

                    if ($count)
                        break;
                }

                return array('title'   => $title,
                             'video'   => $address,
                             'embed'   => $embed,
                             'caption' => self::rest($caption));
            }

            return false;
        }

        /**
         * Function: image
         * A photo post: a copy of the largest of the first image and the image it links to, if the import copied
         * it into the uploads. The post gets a file of its own, because deleting a photo post deletes its file.
         */
        private static function image($title, $body) {
            $config = Config::current();
            $uploads = $config->url.$config->uploads_path;

            if (!preg_match('~(?:<a\s[^>]*href=(["\'])(.*?)\1[^>]*>\s*)?<img\s[^>]*src=(["\'])(.*?)\3[^>]*>(?:\s*</a>)?~is',
                            $body,
                            $image))
                return false;

            $largest = null;
            $area = 0;

            foreach (array($image[2], $image[4]) as $address) {
                if (!str_starts_with($address, $uploads))
                    continue;

                $name = rawurldecode(substr($address, strlen($uploads)));
                $path = MAIN_DIR.$config->uploads_path.$name;

                if (!is_upload_name($name) or
                    !in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::$photo_extensions, true) or
                    !is_readable($path) or
                    !($size = @getimagesize($path)))
                    continue;

                if ($size[0] * $size[1] > $area) {
                    $largest = $name;
                    $area = $size[0] * $size[1];
                }
            }

            if (!isset($largest))
                return false;

            $caption = str_replace($image[0], '', $body);
            $caption = preg_replace_callback('~\[caption[^\]]*\](.*?)\[/caption\]~is',
                                             fn($shortcode) => (trim($shortcode[1]) === '') ? '' : '<p>'.trim($shortcode[1]).'</p>',
                                             $caption);

            return array('title'    => $title,
                         'filename' => upload(array('name' => $largest, 'tmp_name' => MAIN_DIR.$config->uploads_path.$largest),
                                              self::$photo_extensions,
                                              '',
                                              true),
                         'caption'  => self::rest($caption));
        }

        /**
         * Function: rest
         * Tidies what is left of a body: no empty paragraphs and no surrounding space.
         */
        private static function rest($text) {
            return trim(preg_replace('~<p>\s*</p>~i', '', $text));
        }
    }
