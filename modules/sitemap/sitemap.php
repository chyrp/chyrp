<?php
    class Sitemap extends Modules {
        # Integer: LIMIT
        # The most entries the sitemap protocol allows in one file.
        const LIMIT = 50000;

        # Integer: CHUNK
        # How many posts are loaded at a time.
        const CHUNK = 500;

        public function parse_url($route) {
            if (!preg_match('/^sitemap(?:-([0-9]+))?\.xml(?:\?|$)/', $route->arg[0], $match))
                return;

            if (isset($match[1]))
                $_GET['part'] = $match[1];

            $route->action = 'sitemap';
        }

        public function main_sitemap() {
            $config = Config::current();
            $guests = new Group($config->guest_group);

            if (!$guests->can('view_site'))
                show_404();

            $part = null;
            if (isset($_GET['part']))
                $part = (is_string($_GET['part']) and ctype_digit($_GET['part'])) ? (int) $_GET['part'] : 0 ;

            $xml = self::response(self::entries(), $part, self::LIMIT, $config->url, $config->clean_urls);

            if ($xml === false)
                show_404();

            header('Content-Type: application/xml; charset=UTF-8');
            exit($xml);
        }

        /**
         * Function: entries
         * Returns the sitemap's entries: the site itself, its public posts and the public pages it lists,
         * whoever is asking. Modules add and remove entries with the @sitemap_urls@ filter.
         *
         * Returns:
         *     An array of entries, each an array with a "loc" (the address) and optionally a "lastmod" (a date).
         */
        static function entries() {
            $entries = array(array('loc' => Config::current()->url.'/'));

            $ids = array();
            foreach (SQL::current()->select('posts',
                                            'id',
                                            array('status' => 'public', Post::feathers()),
                                            'created_at DESC, id DESC')->fetchAll() as $row)
                $ids[] = $row['id'];

            foreach (array_chunk($ids, self::CHUNK) as $chunk) {
                foreach (Post::find(array('where' => array('id' => $chunk, 'status' => 'public'),
                                          'order' => 'created_at DESC, id DESC'),
                                    array('filter' => false)) as $post)
                    $entries[] = array('loc' => unfix($post->url()),
                                       'lastmod' => self::lastmod($post->updated_at, $post->created_at));

                unset(Model::$caches['post']);
            }

            foreach (Page::find(array('where' => array('public' => true, 'show_in_list' => true),
                                      'order' => 'list_order ASC, id ASC')) as $page)
                if (self::reachable($page))
                    $entries[] = array('loc' => unfix($page->url()),
                                       'lastmod' => self::lastmod($page->updated_at, $page->created_at));

            Trigger::current()->filter($entries, 'sitemap_urls');

            return $entries;
        }

        /**
         * Function: reachable
         * Are all the pages above this one public? Their addresses are part of its own.
         */
        static function reachable($page) {
            while (!empty($page->parent_id)) {
                $page = $page->parent;

                if ($page->no_results or !$page->public)
                    return false;
            }

            return true;
        }

        /**
         * Function: lastmod
         * Returns the first of the given dates that is one, as a W3C date, or null if none is.
         */
        static function lastmod($updated_at, $created_at = null) {
            foreach (array($updated_at, $created_at) as $date) {
                $time = (is_string($date) and $date !== '') ? strtotime($date) : false ;

                if ($time !== false and $time > 0)
                    return date('c', $time);
            }

            return null;
        }

        /**
         * Function: response
         * Returns the XML to answer a request with.
         *
         * Parameters:
         *     $entries - The sitemap's entries.
         *     $part - The numbered file asked for, or null for the sitemap itself.
         *     $limit - The most entries in one file.
         *     $url - The site's URL.
         *     $clean_urls - Are clean URLs enabled?
         *
         * Returns:
         *     The sitemap when the entries fit in one file. Otherwise an index of the
         *     numbered files, or the numbered file asked for. @false@ if there is no such file.
         */
        static function response($entries, $part, $limit, $url, $clean_urls) {
            $files = array_chunk(self::valid($entries), $limit);

            if (count($files) < 2)
                return ($part === null) ? self::urlset(empty($files) ? array() : $files[0]) : false ;

            if ($part !== null)
                return isset($files[$part - 1]) ? self::urlset($files[$part - 1]) : false ;

            $index = array();
            foreach (array_keys($files) as $number)
                $index[] = $clean_urls ?
                               $url.'/sitemap-'.($number + 1).'.xml' :
                               $url.'/?action=sitemap&part='.($number + 1) ;

            return self::sitemapindex($index);
        }

        /**
         * Function: valid
         * Returns the entries that have an address, without the others.
         */
        static function valid($entries) {
            $valid = array();

            foreach ((array) $entries as $entry)
                if (is_array($entry) and isset($entry['loc']) and is_string($entry['loc']) and $entry['loc'] !== '')
                    $valid[] = $entry;

            return $valid;
        }

        /**
         * Function: urlset
         * Returns a sitemap file listing the given entries.
         */
        static function urlset($entries) {
            $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".
                   '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

            foreach ($entries as $entry) {
                $xml.= '    <url>'."\n".
                       '        <loc>'.fix($entry['loc'], true, true).'</loc>'."\n";

                if (isset($entry['lastmod']) and is_string($entry['lastmod']) and $entry['lastmod'] !== '')
                    $xml.= '        <lastmod>'.fix($entry['lastmod'], true, true).'</lastmod>'."\n";

                $xml.= '    </url>'."\n";
            }

            return $xml.'</urlset>'."\n";
        }

        /**
         * Function: sitemapindex
         * Returns a sitemap index pointing to the given sitemap files.
         */
        static function sitemapindex($urls) {
            $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".
                   '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

            foreach ($urls as $url)
                $xml.= '    <sitemap>'."\n".
                       '        <loc>'.fix($url, true, true).'</loc>'."\n".
                       '    </sitemap>'."\n";

            return $xml.'</sitemapindex>'."\n";
        }
    }
