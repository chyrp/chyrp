<?php
    /**
     * Class: TumblrImport
     * Reads what Tumblr's /api/read sends and turns its posts into what Chyrp stores.
     */
    class TumblrImport {
        # Array: $feathers
        # Tumblr's post types and the feathers they become.
        static $feathers = array('regular'      => 'text',
                                 'video'        => 'video',
                                 'conversation' => 'chat',
                                 'photo'        => 'photo',
                                 'quote'        => 'quote',
                                 'link'         => 'link');

        /**
         * Function: read
         * Returns a response of the API as XML, or false if it isn't one.
         *
         * Parameters:
         *     $api - The response.
         */
        public static function read($api) {
            $api = preg_replace('/<(\/?)([a-z]+)\-([a-z]+)/', '<\\1\\2_\\3', (string) $api);
            $api = preg_replace('/ ([a-z]+)\-([a-z]+)=/', ' \\1_\\2=', $api);
            $xml = @simplexml_load_string($api, 'SimpleXMLElement', LIBXML_NOCDATA);

            if ($xml === false or !isset($xml->tumblelog) or !isset($xml->posts))
                return false;

            return $xml;
        }

        /**
         * Function: posts
         * Returns a blog's posts, fetched a page at a time until there are as many as Tumblr says, or until a page
         * brings none that hadn't arrived yet.
         *
         * Parameters:
         *     $fetch - A function that takes the number of posts that have arrived and returns the API's response
         *              for the posts from there.
         *
         * Returns:
         *     The posts, or false if the first response isn't one of the API's.
         */
        public static function posts($fetch) {
            $posts = array();

            do {
                $xml = self::read($fetch(count($posts)));

                if ($xml === false)
                    return empty($posts) ? false : array_values($posts);

                $added = 0;

                foreach ($xml->posts->post as $post) {
                    $id = (string) $post->attributes()->id;

                    if (isset($posts[$id]))
                        continue;

                    $posts[$id] = $post;
                    $added++;
                }
            } while ($added > 0 and count($posts) < (int) $xml->posts->attributes()->total);

            return array_values($posts);
        }

        /**
         * Function: entries
         * Returns the posts as Chyrp would store them, oldest first. Audio posts, whose files Tumblr keeps, and
         * posts of types Chyrp has no feather for are left out.
         *
         * Parameters:
         *     $posts - The posts, from <posts>.
         *
         * Returns:
         *     An array of entries. Each has "feather", "values", "clean", "created_at" (a Unix time) and "post",
         *     Tumblr's post. A photo post also has "photo", the address of its image.
         */
        public static function entries($posts) {
            $entries = array();

            foreach ($posts as $post) {
                $type = strtolower((string) $post->attributes()->type);

                if (!isset(self::$feathers[$type]))
                    continue;

                $entry = self::$type($post) + array('feather'    => self::$feathers[$type],
                                                    'clean'      => '',
                                                    'created_at' => (int) $post->attributes()->unix_timestamp,
                                                    'post'       => $post);

                $entry['values']['imported_from'] = 'tumblr';
                $entries[] = $entry;
            }

            usort($entries, fn($a, $b) => $a['created_at'] <=> $b['created_at']);

            return $entries;
        }

        /**
         * Function: uploaded
         * Returns a photo entry with the file its image was uploaded to, or as a text post that links to the image
         * if it couldn't be uploaded.
         *
         * Parameters:
         *     $entry - The entry, from <entries>.
         *     $filename - The uploaded file's name, or false.
         */
        public static function uploaded($entry, $filename) {
            $caption = $entry['values']['caption'];
            $imported_from = $entry['values']['imported_from'];

            if ($filename) {
                $entry['values'] = array('filename'      => $filename,
                                         'caption'       => $caption,
                                         'imported_from' => $imported_from);

                return $entry;
            }

            $link = fix($entry['photo'], true);
            $entry['feather'] = 'text';
            $entry['values'] = array('title'         => '',
                                     'body'          => (preg_match('~^https?://~i', $link) ? '<p><a href="'.$link.'">'.$link.'</a></p>' : '').
                                                        $caption,
                                     'imported_from' => $imported_from);

            return $entry;
        }

        private static function regular($post) {
            $title = (string) $post->regular_title;

            return array('values' => array('title' => $title,
                                           'body'  => (string) $post->regular_body),
                         'clean'  => sanitize($title));
        }

        private static function video($post) {
            $player = (string) $post->video_player;

            return array('values' => array('video'   => $player,
                                           'embed'   => $player,
                                           'caption' => (string) $post->video_caption));
        }

        private static function conversation($post) {
            $title = (string) $post->conversation_title;
            $lines = array();

            foreach ($post->xpath('conversation/line|conversation_line') as $line)
                $lines[] = $line->attributes()->label.' '.$line;

            return array('values' => array('title'    => $title,
                                           'dialogue' => implode("\n", $lines)),
                         'clean'  => sanitize($title));
        }

        private static function photo($post) {
            return array('values' => array('caption' => (string) $post->photo_caption),
                         'photo'  => (string) $post->photo_url[0]);
        }

        private static function quote($post) {
            return array('values' => array('quote'  => (string) $post->quote_text,
                                           'source' => preg_replace('/^&mdash; /', '', (string) $post->quote_source)));
        }

        private static function link($post) {
            $name = (string) $post->link_text;

            return array('values' => array('name'        => $name,
                                           'source'      => (string) $post->link_url,
                                           'description' => (string) $post->link_description),
                         'clean'  => sanitize($name));
        }
    }
