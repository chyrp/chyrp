<?php
    /**
     * Class: Markup
     * Runs the text markup libraries, once for each text from outside: comments, and posts by guests and from feeds.
     * What they return is kept in includes/caches/.
     */
    class Markup {
        # String: PROTECTION
        # The start of a file in includes/caches/, which keeps PHP from showing or running the rest.
        const PROTECTION = '<?php exit; __halt_compiler();';

        # Integer: STORED
        # The number of texts to keep.
        const STORED = 5000;

        # Integer: SECONDS
        # The time to spend on texts from outside in one request.
        const SECONDS = 5;

        # Integer: BYTES
        # The size of all marked up texts from outside in one request.
        const BYTES = 20000000;

        # Boolean: $outside
        # Are the texts being marked up from outside?
        private static $outside = false;

        # Float: $time
        # The seconds spent on texts from outside.
        private static $time = 0;

        # Integer: $size
        # The size of the texts from outside marked up so far.
        private static $size = 0;

        /**
         * Function: outside
         * Calls a function that marks up a text from outside.
         *
         * Parameters:
         *     $filter - The function.
         */
        static function outside($filter) {
            $before = self::$outside;
            self::$outside = true;

            try {
                $filter();
            } finally {
                self::$outside = $before;
            }
        }

        /**
         * Function: once
         * Marks up a text. If the text is from outside, it's done once and the result is used again. A text that
         * ended the request, threw an error or became far larger isn't tried again, and one over a megabyte isn't tried.
         *
         * Parameters:
         *     $name - A name for the markup, such as "markdown". With another name, texts are marked up again.
         *     $text - The text.
         *     $markup - The function that marks up the text. The result can depend on nothing but the text.
         *     $post - The <Post> or <Page> with the text, if it has one.
         *
         * Returns:
         *     The marked up text, or null if the text has to be shown without this markup.
         */
        static function once($name, $text, $markup, $post = null) {
            $text = (string) $text;
            $guest = ($post instanceof Post and (!$post->user_id or isset($post->aggregate)));

            if (!self::$outside and !$guest)
                return $markup($text);

            if (strlen($text) > 1000000)
                return null;

            $path = INCLUDES_DIR.'/caches/markup_'.
                    hash_hmac('sha256', CHYRP_VERSION.' '.$name.' '.$text, (string) Config::current()->secure_hashkey);
            $stored = $path.'.php';
            $tried = $path.'.tried';

            if (self::$size + (int) @filesize($stored) > self::BYTES)
                return self::postpone();

            $html = @file_get_contents($stored, false, null, strlen(self::PROTECTION));

            if ($html === false) {
                if (file_exists($tried))
                    return self::tried($tried);

                if (self::$time > self::SECONDS)
                    return self::postpone();

                self::tidy();

                if (!$mark = @fopen($tried, 'x'))
                    return file_exists($tried) ? self::postpone() : null ;

                fclose($mark);
                $start = microtime(true);

                try {
                    $html = (string) $markup($text);
                } catch (Throwable $error) {
                    return null;
                } finally {
                    self::$time+= microtime(true) - $start;
                }

                if (strlen($html) > 100000 + 10 * strlen($text))
                    return null;

                store_file($stored, function($file) use ($html) {
                    return file_put_contents($file, self::PROTECTION.$html);
                });

                @unlink($tried);
            } elseif (time() - (int) @filemtime($stored) > 86400)
                @touch($stored);

            self::$size+= strlen($html);

            return (self::$size > self::BYTES) ? self::postpone() : $html ;
        }

        /**
         * Function: tried
         * Leaves out a text that was tried before, or that another request is marking up now.
         *
         * Parameters:
         *     $file - The file that says so. It's kept for as long as the text is in use.
         */
        private static function tried($file) {
            $age = time() - (int) @filemtime($file);

            if ($age > 86400)
                @touch($file);

            return ($age > max(30, (int) ini_get('max_execution_time'))) ? null : self::postpone() ;
        }

        /**
         * Function: postpone
         * Leaves out a text in this request only, so Cacher shouldn't keep the page.
         */
        private static function postpone() {
            if (isset(Modules::$instances['cacher']))
                Modules::$instances['cacher']->cancelled = true;

            return null;
        }

        /**
         * Function: tidy
         * Removes files that weren't in use for 30 days, and the oldest if there are too many.
         */
        private static function tidy() {
            static $done = false;

            if ($done or !$folder = @opendir(INCLUDES_DIR.'/caches'))
                return;

            $done = true;
            $stored = array();

            while (($file = readdir($folder)) !== false) {
                if (strpos($file, 'markup_') !== 0)
                    continue;

                $path = INCLUDES_DIR.'/caches/'.$file;
                $time = (int) @filemtime($path);

                if ($time < time() - 30 * 86400)
                    @unlink($path);
                elseif (substr($file, -4) == '.php')
                    $stored[$path] = $time;
            }

            closedir($folder);
            asort($stored);

            foreach (array_slice(array_keys($stored), 0, max(count($stored) - self::STORED + 1, 0)) as $path)
                @unlink($path);
        }
    }
