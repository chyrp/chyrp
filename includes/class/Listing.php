<?php
    /**
     * Class: Listing
     * What the top of a list in Manage shows: its search, statuses, filters, count and actions.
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
         *         help - Does the search take name:value pairs (help page filtering_results)?
         *         status - array("param" => name, "label" => ..., "all" => array(title, count),
         *                        "items" => value => array(title, count)); offered when the search is empty.
         *         filters - name => array("label" => ..., "all" => ..., "options" => value => label).
         *         actions - Buttons: array("url" => ..., "title" => ..., "icon" => ..., "class" => ...).
         *         keywords - Suggestions for the search: array(array("token" => "status:draft", "label" => ...)).
         *         empty - array("none" => text when there's nothing, "filtered" => text when nothing matches,
         *                       "url" => ..., "link" => ...).
         */
        public static function build($options) {
            $paginator = $options['paginator'];
            $search = $options['search'] ?? 'query';
            $query = $search ? self::param($search) : '' ;

            $listing = array('action'       => $options['action'],
                             'title'        => $options['title'],
                             'count'        => $options['count'] ?? '',
                             'search'       => $search,
                             'search_label' => $options['search_label'] ?? __('Search'),
                             'help'         => !empty($options['help']),
                             'query'        => $query,
                             'status'       => array(),
                             'statuses'     => array(),
                             'filters'      => array(),
                             'actions'      => $options['actions'] ?? array(),
                             'keywords'     => $options['keywords'] ?? array(),
                             'help_keywords' => array_slice($options['keywords'] ?? array(), 0, 6),
                             'chips'        => array(),
                             'hidden'       => array(),
                             'more_open'    => false,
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

            if (!empty($options['status'])) {
                $param = $options['status']['param'];
                $current = self::param($param);
                if (!isset($options['status']['items'][$current]))
                    $current = '';

                $listing['status'] = array('name'    => $param,
                                           'label'   => $options['status']['label'],
                                           'all'     => _f('%s (%d)', array($options['status']['all'][0], $options['status']['all'][1])),
                                           'options' => array(),
                                           'current' => $current);

                if ($current !== '')
                    $listing['statuses'][] = array('title'   => $options['status']['all'][0],
                                                   'count'   => $options['status']['all'][1],
                                                   'url'     => self::url(array($param => '')),
                                                   'current' => false);

                foreach ($options['status']['items'] as $value => $item) {
                    $value = (string) $value;
                    if ($item[1] < 1 and $current !== $value)
                        continue;

                    $listing['status']['options'][$value] = _f('%s (%d)', array($item[0], $item[1]));
                    $listing['statuses'][] = array('title'   => $item[0],
                                                   'count'   => $item[1],
                                                   'url'     => self::url(array($param => $value)),
                                                   'current' => ($current === $value));

                    if ($current === $value)
                        $listing['chips'][] = array('label' => $options['status']['label'].': '.$item[0],
                                                    'url'   => self::url(array($param => '')));
                }
            }

            foreach ($options['filters'] ?? array() as $name => $filter) {
                $current = self::param($name);
                if (!isset($filter['options'][$current]))
                    $current = '';

                $listing['filters'][] = array('name'    => $name,
                                              'label'   => $filter['label'],
                                              'all'     => $filter['all'],
                                              'options' => $filter['options'],
                                              'current' => $current);

                if ($current !== '') {
                    $listing['more_open'] = true;
                    $listing['chips'][] = array('label' => $filter['label'].': '.$filter['options'][$current],
                                                'url'   => self::url(array($name => '')));
                }
            }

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
