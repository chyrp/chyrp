<?php
    /**
     * Class: Listing
     * What the top of a list in Manage shows: its search, count and actions.
     */
    class Listing {
        /**
         * Function: param
         * Returns a string from the request, or an empty string.
         */
        public static function param($name) {
            $value = $_GET[$name] ?? '';
            return is_string($value) ? trim($value) : '' ;
        }

        /**
         * Function: url
         * Returns the current list's address with some values changed, on its first page.
         *
         * Parameters:
         *     $changes - name => value; an empty value removes it.
         */
        public static function url($changes = array()) {
            $params = array();
            foreach ($_GET as $name => $value)
                if (is_string($name) and is_string($value) and $value !== '' and $name != 'page' and $name != 'hash')
                    $params[$name] = $value;

            foreach ($changes as $name => $value)
                if ($value === '' or $value === null)
                    unset($params[$name]);
                else
                    $params[$name] = $value;

            return '?'.http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        }

        /**
         * Function: tokens
         * Splits a search into its words and name:value pairs, keeping quoted values together.
         */
        public static function tokens($query) {
            preg_match_all('/[a-z0-9_]+:"[^"]*"?|"[^"]*"?|\S+/', $query, $matches);
            return $matches[0];
        }

        /**
         * Function: filter
         * Filters a list that isn't read from the database by a search, the way <keywords> filters one that is.
         *
         * Parameters:
         *     $items - The items.
         *     $query - The search.
         *     $fields - name => a function that returns an item's value, or values, for name:value pairs.
         *     $text - A function that returns the text, or texts, of an item that words are found in.
         *
         * Returns:
         *     The items that match every pair and contain the words, in their order.
         *
         * Notes:
         *     Values are compared without regard to letter case. A name the list doesn't have matches nothing.
         */
        public static function filter($items, $query, $fields, $text) {
            $query = trim(mb_substr((string) $query, 0, 255));

            if ($query === '')
                return array_values($items);

            $pairs = array();
            $words = array();

            foreach (self::tokens($query) as $token)
                if (preg_match('/^([a-z0-9_]+):(.+)$/', $token, $match))
                    $pairs[] = array($match[1], mb_strtolower(trim($match[2], '"')));
                else
                    $words[] = trim($token, '"');

            $phrase = mb_strtolower(implode(' ', array_filter($words, fn($word) => $word !== '')));

            return array_values(array_filter($items, function($item) use ($pairs, $phrase, $fields, $text) {
                foreach ($pairs as $pair) {
                    list($name, $value) = $pair;

                    if (!isset($fields[$name]))
                        return false;

                    $values = array_map(fn($found) => mb_strtolower((string) $found), (array) $fields[$name]($item));

                    if (!in_array($value, $values, true))
                        return false;
                }

                if ($phrase === '')
                    return true;

                foreach ((array) $text($item) as $found)
                    if (str_contains(mb_strtolower((string) $found), $phrase))
                        return true;

                return false;
            }));
        }

        /**
         * Function: build
         * Returns what the template needs to show the top of a list.
         *
         * Parameters:
         *     $options - An array with these keys:
         *         action - The admin action of the list.
         *         paginator - The list's <Paginator>.
         *         sort - The list's <Sorting>, if any.
         *         title - What the list holds, e.g. "Posts".
         *         count - The number of items shown, as text: "12 posts".
         *         search - The name of the search field, or false.
         *         search_label - The search field's label.
         *         help - Does the search take name:value pairs? Shows the "?" with the syntax.
         *         dates - Does the search take year:, month: and day:? (default true)
         *         actions - Buttons: array("url" => ..., "title" => ..., "icon" => ..., "class" => ...).
         *         keywords - Suggestions for the search: array(array("token" => "status:draft", "label" => ...)).
         *         empty - array("none" => text when there's nothing, "filtered" => text when nothing matches,
         *                       "url" => ..., "link" => ...).
         */
        public static function build($options) {
            $paginator = $options['paginator'];
            $search = $options['search'] ?? 'query';
            $query = $search ? self::param($search) : '' ;
            $keywords = $options['keywords'] ?? array();

            Trigger::current()->filter($keywords, 'list_keywords', $options['action']);
            $first = preg_match('/^([a-z0-9_]+:)/', $keywords[0]['token'] ?? '', $match) ? $match[1] : '' ;

            $listing = array('action'       => $options['action'],
                             'title'        => $options['title'],
                             'count'        => $options['count'] ?? '',
                             'search'       => $search,
                             'search_label' => $options['search_label'] ?? __('Search'),
                             'placeholder'  => ($first === '') ? ($options['search_label'] ?? __('Search')) : _f('Search, or type %s …', array($first)),
                             'help'         => !empty($options['help']),
                             'dates'        => $options['dates'] ?? true,
                             'query'        => $query,
                             'actions'      => $options['actions'] ?? array(),
                             'keywords'     => $keywords,
                             'help_keywords' => array_slice($keywords, 0, 4),
                             'chips'        => array(),
                             'hidden'       => array(),
                             'filtered'     => false,
                             'clear_url'    => '?action='.$options['action'],
                             'range'        => '',
                             'pages'        => (int) $paginator->pages,
                             'prev_url'     => '',
                             'next_url'     => '',
                             'empty'        => '',
                             'empty_url'    => '',
                             'empty_link'   => '',
                             'sorted'       => (isset($options['sort']) and isset($options['sort']->key)));

            if ($query !== '') {
                $tokens = self::tokens($query);
                $words = array();

                foreach ($tokens as $index => $token) {
                    if (!preg_match('/^([a-z0-9_]+):(.+)$/', $token)) {
                        $words[] = $token;
                        continue;
                    }

                    $rest = $tokens;
                    unset($rest[$index]);
                    $listing['chips'][] = array('label' => $token,
                                                'url'   => self::url(array($search => implode(' ', $rest))));
                }

                if (!empty($words)) {
                    $rest = array_filter($tokens, fn($token) => preg_match('/^([a-z0-9_]+):(.+)$/', $token));
                    $listing['chips'][] = array('label' => _f('“%s”', array(implode(' ', $words))),
                                                'url'   => self::url(array($search => implode(' ', $rest))));
                }
            }

            $listing['filtered'] = !empty($listing['chips']);

            foreach (array('sort', 'dir') as $name)
                if (self::param($name) !== '' and !empty($listing['sorted']))
                    $listing['hidden'][$name] = self::param($name);

            if ($paginator->total > 0) {
                $first = ($paginator->page - 1) * $paginator->per_page + 1;
                $last = min($paginator->total, $paginator->page * $paginator->per_page);
                $listing['range'] = _f('%d–%d of %d', array($first, $last, $paginator->total));
            }

            if ($paginator->page > 1)
                $listing['prev_url'] = self::page_url($paginator, $paginator->page - 1);

            if ($paginator->page < $paginator->pages)
                $listing['next_url'] = self::page_url($paginator, $paginator->page + 1);

            $empty = $options['empty'] ?? array();
            $listing['empty'] = $listing['filtered'] ? ($empty['filtered'] ?? __('Nothing matches.')) : ($empty['none'] ?? __('There is nothing here yet.'));

            if (!$listing['filtered'] and isset($empty['url'])) {
                $listing['empty_url'] = $empty['url'];
                $listing['empty_link'] = $empty['link'];
            }

            return $listing;
        }

        /**
         * Function: page_url
         * Returns the address of a page of the list.
         */
        private static function page_url($paginator, $page) {
            $params = array();
            foreach ($_GET as $name => $value)
                if (is_string($name) and is_string($value) and $value !== '' and $name != $paginator->name and $name != 'hash')
                    $params[$name] = $value;

            $params[$paginator->name] = $page;
            return '?'.http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        }
    }
