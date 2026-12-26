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

        # Integer: STORED_BYTES
        # The size of all texts to keep.
        const STORED_BYTES = 200000000;

        # Integer: SECONDS
        # The time to spend on texts from outside in one request.
        const SECONDS = 5;

        # Integer: AGAIN
        # The seconds until a text that failed is tried once more.
        const AGAIN = 14400;

        # Integer: BYTES
        # The size of all marked up texts from outside in one request.
        const BYTES = 20000000;

        # Integer: MEMORY
        # The memory that marking up one text may use on top of what the request uses already.
        const MEMORY = 16777216;

        # Integer: MEMORY_PER_BYTE
        # The memory it may use on top of <MEMORY> for each byte of the text.
        const MEMORY_PER_BYTE = 32;

        # Boolean: $outside
        # Are the texts being marked up from outside?
        private static $outside = false;

        # Float: $time
        # The seconds spent on texts from outside.
        private static $time = 0;

        # Integer: $size
        # The size of the texts from outside marked up so far.
        private static $size = 0;

        # Array: $lengths
        # The length of the text that each marked up text came from in the first step, by the result's hash.
        private static $lengths = array();

        # String: $limit
        # The memory limit that <lower> lowered, until <restore> gives it back.
        private static $limit = null;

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
         * ended the request, threw an error or became far larger than the text before the first step is tried once more after a few hours, when the page
         * is sent. One over a megabyte isn't tried. Marking up one text may use at most <MEMORY> and <MEMORY_PER_BYTE>
         * more memory than the request uses already.
         *
         * Parameters:
         *     $name - A name for the markup, such as "markdown". With another name, texts are marked up again.
         *     $text - The text.
         *     $markup - The function that marks up the text. The result can depend on nothing but the text.
         *     $post - The <Post> with the text, if it has one.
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

            $length = self::$lengths[md5($text)] ?? strlen($text);

            $path = INCLUDES_DIR.'/caches/markup_'.
                    hash_hmac('sha256', CHYRP_VERSION.' '.$name.' '.$text, MARKUP_KEY);
            $stored = $path.'.php';
            $tried = $path.'.tried';
            $again = $path.'.again';

            if (self::$size + (int) @filesize($stored) > self::BYTES)
                return self::postpone();

            $html = @file_get_contents($stored, false, null, strlen(self::PROTECTION));

            if ($html === false) {
                if (file_exists($again))
                    return self::tried($again);

                if (file_exists($tried)) {
                    if (time() - (int) @filemtime($tried) < self::AGAIN)
                        return self::tried($tried);

                    self::afterwards(function() use ($path, $again, $text, $markup, $length) {
                        self::attempt($path, $again, $text, $markup, $length);
                    });

                    return self::postpone();
                }

                $html = self::attempt($path, $tried, $text, $markup, $length);

                if ($html === null)
                    return null;
            } elseif (time() - (int) @filemtime($stored) > 86400)
                @touch($stored);

            self::$size+= strlen($html);
            self::$lengths[md5($html)] = $length;

            return (self::$size > self::BYTES) ? self::postpone() : $html ;
        }

        /**
         * Function: plain
         * Returns a text as HTML without markup, with <plain_html>, in place of a step of <once> that left it out.
         * The next steps are measured against the text before it, as they would be after the step.
         *
         * Parameters:
         *     $text - The text.
         */
        static function plain($text) {
            $text = (string) $text;
            $html = plain_html($text);
            self::$lengths[md5($html)] = self::$lengths[md5($text)] ?? strlen($text);

            return $html;
        }

        /**
         * Function: attempt
         * Marks up a text and stores the result. A file says so from the start, and is only removed if it worked.
         *
         * Parameters:
         *     $path - The path of the text's files, without extension.
         *     $file - The file that says so.
         *     $text - The text.
         *     $markup - The function that marks up the text.
         *     $length - The length of the text before the first step.
         *
         * Returns:
         *     The marked up text, or null.
         */
        private static function attempt($path, $file, $text, $markup, $length) {
            if (self::$time > self::SECONDS)
                return self::postpone();

            self::tidy();

            if (!$mark = @fopen($file, 'x'))
                return file_exists($file) ? self::postpone() : null ;

            fclose($mark);
            $start = microtime(true);
            $lowered = self::lower($text);

            try {
                $html = (string) $markup($text);
            } catch (Throwable $error) {
                return null;
            } finally {
                if ($lowered)
                    self::restore();

                self::$time+= microtime(true) - $start;
            }

            if (strlen($html) > 100000 + 10 * $length)
                return null;

            store_file($path.'.php', function($new) use ($html) {
                return file_put_contents($new, self::PROTECTION.$html);
            });

            @unlink($path.'.tried');
            @unlink($path.'.again');

            return $html;
        }

        /**
         * Function: afterwards
         * Calls a function after this request's answer is sent. If it ends the request, nobody sees it.
         *
         * Parameters:
         *     $function - The function.
         */
        static function afterwards($function) {
            register_shutdown_function(function() use ($function) {
                session_write_close();

                while (ob_get_level() and @ob_end_flush());
                flush();

                if (function_exists('fastcgi_finish_request'))
                    fastcgi_finish_request();

                self::restore();
                ini_set('display_errors', 0);
                $function();
            });
        }

        /**
         * Function: lower
         * Lets the request use at most <MEMORY> and <MEMORY_PER_BYTE> more than it uses now, until <restore>. A lower
         * limit is kept. If the request ends before <restore>, its shutdown functions give the limit back.
         *
         * Parameters:
         *     $text - The text that is marked up.
         *
         * Returns:
         *     Whether the limit was lowered.
         */
        private static function lower($text) {
            static $registered = false;

            $limit = (string) ini_get('memory_limit');
            $most = memory_get_usage(true) + self::MEMORY + self::MEMORY_PER_BYTE * strlen($text);

            if (isset(self::$limit) or (ini_parse_quantity($limit) > 0 and ini_parse_quantity($limit) <= $most))
                return false;

            if (!$registered)
                register_shutdown_function(function() {
                    self::restore();
                });

            $registered = true;

            if (@ini_set('memory_limit', (string) $most) === false)
                return false;

            self::$limit = $limit;
            return true;
        }

        /**
         * Function: restore
         * Gives back the memory limit that <lower> lowered.
         */
        private static function restore() {
            if (isset(self::$limit))
                @ini_set('memory_limit', self::$limit);

            self::$limit = null;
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
         * Removes files that weren't in use for 30 days, and the oldest if there are too many or they are too large.
         */
        private static function tidy() {
            static $done = false;

            if ($done or !$folder = @opendir(INCLUDES_DIR.'/caches'))
                return;

            $done = true;
            $stored = array();
            $sizes = array();

            while (($file = readdir($folder)) !== false) {
                if (strpos($file, 'markup_') !== 0)
                    continue;

                $path = INCLUDES_DIR.'/caches/'.$file;
                $time = (int) @filemtime($path);

                if ($time < time() - 30 * 86400)
                    @unlink($path);
                elseif (substr($file, -4) == '.php') {
                    $stored[$path] = $time;
                    $sizes[$path] = (int) @filesize($path);
                }
            }

            closedir($folder);
            asort($stored);
            $size = array_sum($sizes);

            foreach (array_keys($stored) as $index => $path) {
                if (count($stored) - $index < self::STORED and $size < self::STORED_BYTES)
                    break;

                @unlink($path);
                $size-= $sizes[$path];
            }
        }
    }
