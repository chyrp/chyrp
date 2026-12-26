<?php
    /**
     * Class: Theme
     * Various helper functions for the theming engine.
     */
    #[\AllowDynamicProperties]
    class Theme {
        # Array: SCRIPT_TRIGGERS
        # Deprecated triggers that print JavaScript, by area, each with the module whose script it extends.
        # <includes/hooks.js.php> prints what they print.
        const SCRIPT_TRIGGERS = array('site'  => array('javascript'                     => null,
                                                       'ajax_post_edit_form_javascript' => null,
                                                       'likes_javascript'               => 'likes',
                                                       'comments_javascript'            => 'comments'),
                                      'admin' => array('admin_javascript' => null));

        # String: $title
        # The title for the current page.
        public $title = "";

        # Boolean: $has_feed
        # Does the current page have a feed of its own?
        public $has_feed = true;

        /**
         * Function: __construct
         * Loads the Twig parser into <Theme>, and sets up the theme l10n domain.
         */
        private function __construct() {
            $config = Config::current();

            # Load the theme translator
            if (file_exists(THEME_DIR."/locale/".$config->locale.".mo"))
                load_translator("theme", THEME_DIR."/locale/".$config->locale.".mo");

            # Load the theme's info into the Theme class.
            foreach (YAML::load(THEME_DIR."/info.yaml") as $key => $val)
                $this->$key = $val;

            $this->url = THEME_URL;
        }

        /**
         * Function: pages_list
         * Returns a simple array of list items to be used by the theme to generate a recursive array of pages.
         *
         * Parameters:
         *     $start - Page ID or slug to start at.
         *     $exclude - Page ID to exclude from the list. Used in the admin area.
         */
        public function pages_list($start = 0, $exclude = null) {
            if (isset($this->pages_list[$start]))
                return $this->pages_list[$start];

            $this->linear_children = array();
            $this->pages_flat = array();
            $this->children = array();
            $this->end_tags_for = array();

            if ($start and !is_numeric($start))
                $begin_page = new Page(array("url" => $start));

            $start = ($start and !is_numeric($start)) ? $begin_page->id : $start ;

            $group = Visitor::current()->group;
            $all = (ADMIN and $group->can('add_page', 'edit_page', 'delete_page'));
            $where = $all ? array('id not' => $exclude) : array('show_in_list' => true) ;
            if (!$all and !$group->can('view_page'))
                $where['public'] = true;
            $pages = Page::find(array("where" => $where, "order" => "list_order ASC"));

            if (empty($pages))
                return $this->pages_list[$start] = array();

            foreach ($pages as $page)
                $this->end_tags_for[$page->id] = $this->children[$page->id] = array();

            foreach ($pages as $page)
                if ($page->parent_id != 0)
                    $this->children[$page->parent_id][] = $page;

            foreach ($pages as $page)
                if ((!$start and $page->parent_id == 0) or ($start and $page->id == $start))
                    $this->recurse_pages($page);

            $array = array();
            foreach ($this->pages_flat as $page) {
                $array[$page->id]["has_children"] = !empty($this->children[$page->id]);

                if ($array[$page->id]["has_children"])
                    $this->end_tags_for[$this->get_last_linear_child($page->id)][] = array("</ul>", "</li>");

                $array[$page->id]["end_tags"] =& $this->end_tags_for[$page->id];
                $array[$page->id]["page"] = $page;
            }

            if (!isset($exclude))
                return $this->pages_list[$start] = $array;
            else
                return $array;
        }

        /**
         * Function: get_last_linear_child
         * Gets the last linear child of a page.
         *
         * Parameters:
         *     $page - Page to get the last linear child of.
         *     $origin - Where to start.
         */
        public function get_last_linear_child($page, $origin = null) {
            fallback($origin, $page);

            $this->linear_children[$origin] = $page;
            foreach ($this->children[$page] as $child)
                $this->get_last_linear_child($child->id, $origin);

            return $this->linear_children[$origin];
        }

        /**
         * Function: recurse_pages
         * Prepares the pages into the theme's @pages_flat@ array.
         *
         * Parameters:
         *     $page - Page to start recursion at.
         */
        public function recurse_pages($page) {
            $page->depth = oneof(@$page->depth, 1);

            $this->pages_flat[] = $page;

            foreach ($this->children[$page->id] as $child) {
                $child->depth = $page->depth + 1;
                $this->recurse_pages($child);
            }
        }

        /**
         * Function: archives_list
         * Generates an array of all of the archives, by month.
         *
         * Parameters:
         *     $limit - Amount of months to list
         *     $order_by - What to sort it by
         *     $order - "asc" or "desc"
         *
         * Returns:
         *     The array. Each entry as "month", "year", and "url" values, stored as an array.
         */
        public function archives_list($limit = 0, $order_by = "created_at", $order = "desc") {
            if (isset($this->archives_list["$limit,$order_by,$order"]))
                return $this->archives_list["$limit,$order_by,$order"];

            $sql = SQL::current();
            $dates = $sql->select("posts",
                                  array("DISTINCT YEAR(created_at) AS year",
                                        "MONTH(created_at) AS month",
                                        "created_at AS created_at",
                                        "COUNT(id) AS posts"),
                                  array("status" => "public", Post::feathers()),
                                  $order_by." ".strtoupper($order),
                                  array(),
                                  ($limit == 0) ? null : $limit,
                                  null,
                                  array("created_at"));

            $archives = array();
            $grouped = array();
            while ($date = $dates->fetchObject())
                if (isset($grouped[$date->month." ".$date->year]))
                    $archives[$grouped[$date->month." ".$date->year]]["count"]++;
                else {
                    $grouped[$date->month." ".$date->year] = count($archives);
                    $archives[] = array("month" => $date->month,
                                        "year"  => $date->year,
                                        "when"  => $date->created_at,
                                        "url"   => url("archive/".when("Y/m/", $date->created_at)),
                                        "count" => $date->posts);
                }

            return $this->archives_list["$limit,$order_by,$order"] = $archives;
        }

        /**
         * Function: recent_posts
         * Generates an array of recent posts.
         *
         * Parameters:
         *     $limit - Number of posts to list
         */
        public function recent_posts($limit = 5) {
            if (isset($this->recent_posts["$limit"]))
                return $this->recent_posts["$limit"];

            $results = Post::find(array("placeholders" => true));
            $posts = array();

            for ($i = 0; $i < $limit; $i++)
                if (isset($results[0][$i]))
                    $posts[] = new Post(null, array("read_from" => $results[0][$i]));

            return $this->recent_posts["$limit"] = $posts;
        }

        /**
         * Function: file_exists
         * Returns whether the specified Twig file exists or not.
         *
         * Parameters:
         *     $file - The file's name
         */
        public function file_exists($file) {
            return file_exists(THEME_DIR."/".$file.".twig");
        }

        /**
         * Function: stylesheets
         * Outputs the default stylesheet links.
         */
        public function stylesheets() {
            $config = Config::current();

            $stylesheets = array();
            Trigger::current()->filter($stylesheets, "stylesheets");
            $stylesheets = array_map('asset_url', (array) $stylesheets);

            if (!empty($stylesheets))
                $stylesheets = '<link rel="stylesheet" href="'.
                               implode('" type="text/css" media="screen" charset="utf-8" />'."\n\t".'<link rel="stylesheet" href="', $stylesheets).
                               '" type="text/css" media="screen" charset="utf-8" />';
            else
                $stylesheets = "";

            if (file_exists(THEME_DIR."/style.css"))
                $stylesheets.= ($stylesheets ? "\n\t" : '').'<link rel="stylesheet" href="'.asset_url(THEME_URL.'/style.css').'" type="text/css" media="screen" charset="utf-8" />'."\n\t";

            if (!file_exists(THEME_DIR."/stylesheets/") and !file_exists(THEME_DIR."/css/"))
                return $stylesheets;

            $long  = (array) glob(THEME_DIR."/stylesheets/*");
            $short = (array) glob(THEME_DIR."/css/*");

            $total = array_merge($long, $short);
            foreach($total as $file) {
                $path = preg_replace("/(.+)\/themes\/(.+)/", "/themes/\\2", $file);
                $file = basename($file);

                if (substr_count($file, ".inc.css") or (substr($file, -4) != ".css" and substr($file, -4) != ".php"))
                    continue;

                # Internet Explorer is not supported; skip IE-only stylesheets
                # (ie.css, ie8.css, ltie9.css, gteie8.css, ...).
                if (preg_match('/^((lt|gt)e?)?ie([0-9\.]+)?\.css$/', $file))
                    continue;

                $stylesheets.= '<link rel="stylesheet" href="'.asset_url($config->chyrp_url.$path).'" type="text/css" media="'.($file == 'print.css' ? 'print' : 'screen').'" charset="utf-8" />';

                $stylesheets.= "\n\t";
            }

            return $stylesheets;
        }

        /**
         * Function: javascripts
         * Outputs the default JavaScript script references.
         * A theme's X.js.php is left out when X.js is beside it.
         */
        public function javascripts() {
            $config = Config::current();
            $route = Route::current();

            $javascripts = array($config->chyrp_url."/includes/lib/gz.php?file=jquery.js",
                                 $config->chyrp_url."/includes/lib/gz.php?file=plugins.js",
                                 $config->chyrp_url.'/includes/javascript.js');
            Trigger::current()->filter($javascripts, "scripts");
            $javascripts = (array) $javascripts;

            if (self::hooked_scripts('site'))
                $javascripts[] = $config->chyrp_url.'/includes/hooks.js.php?area=site';

            $javascripts = array_map('asset_url', $javascripts);

            $javascripts = '<script src="'.
                           implode('" type="text/javascript" charset="utf-8"></script>'."\n\t".'<script src="', $javascripts).
                           '" type="text/javascript" charset="utf-8"></script>';

            $javascripts = $this->script_data_block()."\n\t".$javascripts;

            if (logged_in())
                $javascripts = '<meta name="chyrp-hash" content="'.fix($config->secure_hashkey, true).'" />'."\n\t".$javascripts;

            if (file_exists(THEME_DIR."/javascripts/") or file_exists(THEME_DIR."/js/")) {
                $long  = (array) glob(THEME_DIR."/javascripts/*.js");
                $short = (array) glob(THEME_DIR."/js/*.js");

                foreach(array_merge($long, $short) as $file)
                    if ($file and !substr_count($file, ".inc.js"))
                        $javascripts.= "\n\t".'<script src="'.asset_url($config->chyrp_url.'/includes/lib/gz.php?file='.preg_replace('/(.+)\/themes\/(.+)/', '/themes/\\2', $file)).'" type="text/javascript" charset="utf-8"></script>';

                $long  = (array) glob(THEME_DIR."/javascripts/*.php");
                $short = (array) glob(THEME_DIR."/js/*.php");
                foreach(array_merge($long, $short) as $file)
                    if ($file and !(str_ends_with($file, '.js.php') and file_exists(substr($file, 0, -4))))
                        $javascripts.= "\n\t".'<script src="'.asset_url($config->chyrp_url.preg_replace('/(.+)\/themes\/(.+)/', '/themes/\\2', $file)).'" type="text/javascript" charset="utf-8"></script>';
            }

            return $javascripts;
        }

        /**
         * Function: hooked_scripts
         * Returns the triggers of <Theme::SCRIPT_TRIGGERS> for an area that a module responds to,
         * leaving out those whose own module is off.
         *
         * Parameters:
         *     $area - "site" or "admin".
         */
        public static function hooked_scripts($area) {
            $hooked = array();

            foreach (self::SCRIPT_TRIGGERS[$area] ?? array() as $name => $module)
                if ((!isset($module) or module_enabled($module)) and Trigger::current()->exists($name))
                    $hooked[] = $name;

            return $hooked;
        }

        /**
         * Function: print_hooked_scripts
         * Prints what modules print for the given triggers of <Theme::SCRIPT_TRIGGERS>.
         * What they print for ajax_post_edit_form_javascript runs on the chyrp:post_edit_form event, with the post's id.
         *
         * Parameters:
         *     $names - The triggers, as <Theme::hooked_scripts> returns them.
         */
        public static function print_hooked_scripts($names) {
            foreach ($names as $name) {
                echo "\n";

                if ($name == 'javascript') {
                    Trigger::current()->call('javascript');
                } elseif ($name == 'admin_javascript') {
                    Trigger::current()->call('admin_javascript');
                } elseif ($name == 'ajax_post_edit_form_javascript') {
                    echo '$(document).on("chyrp:post_edit_form", function(event, id) {'."\n";
                    Trigger::current()->call('ajax_post_edit_form_javascript');
                    echo "\n})\n";
                } else {
                    Trigger::current()->call($name);
                }
            }
        }

        /**
         * Function: script_data
         * Returns the values that scripts read as Chyrp.data. Modules add theirs with the script_data filter,
         * which gets "site" or "admin" as its second argument. Only values that are the same for every visitor
         * belong here, because a cached page is sent to every guest.
         *
         * Parameters:
         *     $action - The page's action, if not the current route's.
         *     $area - "site" or "admin", if not the current page's.
         */
        public function script_data($action = null, $area = null) {
            $config = Config::current();

            if (!isset($area))
                $area = ADMIN ? 'admin' : 'site' ;

            if (!isset($action)) {
                $route = Route::current();
                $action = isset($route) ? (string) $route->action : '' ;
            }

            $data = array('chyrp_url' => (string) $config->chyrp_url,
                          'url'       => (string) $config->url,
                          'action'    => (string) $action);

            if ($area == 'admin') {
                $data['wysiwyg'] = (bool) $config->enable_wysiwyg;
                $data['strings'] = array('confirm_delete_group'      => __('You are a member of this group. Are you sure you want to delete it?'),
                                         'toggle_all'                => __('Toggle All'),
                                         'bookmarklet'               => __('Chyrp!'),
                                         'preview'                   => __('Preview &rarr;'),
                                         'fewer_options'             => __('&uarr; Fewer Options'),
                                         'more_options'              => __('More Options &darr;'),
                                         'confirm_group_permissions' => __('You are a member of this group. Are you sure the permissions are as you want them?'));
            } else {
                $more = (in_array($config->load_more, array('click', 'scroll'), true) and
                         in_array($action, array('index', 'archive', 'search', 'tag', 'category', 'alphabetical'), true));
                $delete = __('Are you sure you want to delete this post?\\n\\nIt cannot be restored if you do this. If you wish to hide it, save it as a draft.');

                $data['ajax'] = (!isset($config->enable_ajax) or $config->enable_ajax);
                $data['load_more'] = $more ? $config->load_more : null ;
                $data['strings'] = array('fewer_options'       => __('&uarr; Fewer Options'),
                                         'more_options'        => __('More Options &darr;'),
                                         'saved_as_draft'      => __('Post has been saved as a draft.'),
                                         'published'           => __('Post has been published.'),
                                         'confirm_delete_post' => str_replace('\n', "\n", $delete));
            }

            Trigger::current()->filter($data, 'script_data', $area);
            return $data;
        }

        /**
         * Function: script_json
         * Returns $data as a JSON object that can't end the <script> element it's printed in.
         *
         * Parameters:
         *     $data - An array of values.
         */
        public static function script_json($data) {
            $json = json_encode((object) $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT |
                                                JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

            return ($json === false) ? '{}' : $json ;
        }

        /**
         * Function: script_data_block
         * Returns the <script type="application/json" id="chyrp-data"> element with <Theme.script_data>.
         */
        public function script_data_block() {
            return '<script type="application/json" id="chyrp-data">'.self::script_json($this->script_data()).'</script>';
        }

        /**
         * Function: feed_request
         * Returns the current request as a path from the site's URL, escaped for HTML.
         *
         * Parameters:
         *     $request - The request, as <Route> holds it (relative to the controller's base).
         *     $base - The controller's base path, if it has one.
         *     $clean_urls - Are clean URLs enabled?
         */
        public static function feed_request($request, $base, $clean_urls) {
            if (isset($base))
                $request = '/'.trim($base, '/').'/'.$request;

            return fix($clean_urls ? rtrim($request, '/') : $request, true);
        }

        /**
         * Function: page_feed
         * Returns the URL of the current page's feed. All pages of a list have the same feed.
         * A request with a query string gets its feed as a parameter, also with clean URLs.
         *
         * Parameters:
         *     $url - The site's URL.
         *     $request - The request, as <Route> holds it (relative to the controller's base).
         *     $base - The controller's base path, if it has one.
         *     $title - The page's title.
         *     $clean_urls - Are clean URLs enabled?
         */
        public static function page_feed($url, $request, $base, $title, $clean_urls) {
            $parts = explode('?', $request, 2);
            $query = isset($parts[1]) ? ltrim(preg_replace('/(^|&)([^_&=]+_)?page=[0-9]+(?=&|$)/', '', $parts[1]), '&') : '' ;
            $request = preg_replace('/(^|\/)([^_\/]+_)?page\/[0-9]+(?=\/|$)/', '', $parts[0]);

            if ($query !== '') {
                $clean_urls = false;
                $request.= '?'.$query;
            }

            if ($clean_urls)
                $append = '/feed/'.urlencode($title);
            else
                $append = (($query === '') ? '?feed' : '&amp;feed').'&amp;title='.urlencode($title);

            return $url.self::feed_request($request, $base, $clean_urls).$append;
        }

        /**
         * Function: feeds
         * Outputs the Feed references.
         */
        public function feeds() {
            # Compute the URL of the per-page feed (if any):
            $config = Config::current();
            $route = Route::current();
            $base = isset($route->controller->base) ? $route->controller->base : null ;
            $request = self::feed_request($route->request, $base, $config->clean_urls);

            # Create basic list of links (site and page Atom feeds):
            $feedurl = oneof(@$config->feed_url, url("feed"));
            $pagefeedurl = self::page_feed($config->url, $route->request, $base, $this->title, $config->clean_urls);
            $links = array(array("href" => $feedurl, "type" => "application/atom+xml", "title" => $config->name));

            if ($request !== '/' and $this->has_feed)
                if ($pagefeedurl != $feedurl)
                    $links[] = array("href" => $pagefeedurl, "type" => "application/atom+xml", "title" => "$this->title");

            # Ask modules to pitch in by adding their own <link> tag items to $links.
            # Each item must be an array with "href" and "rel" properties (and optionally "title" and "type"):
            Trigger::current()->filter($links, "links");

            # Generate <link> tags:
            $tags = array();
            foreach ($links as $link) {
                $rel = fix(oneof(@$link['rel'], 'alternate'), true);
                $href = fix((string) @$link['href'], true);
                $type = fix((string) @$link['type'], true);
                $title = fix((string) @$link['title'], true);
                $tag = '<link rel="'.$rel.'" href="'.$href.'"';

                if ($type)
                    $tag.= ' type="'.$type.'"';

                if ($title)
                    $tag.= ' title="'.$title.'"';

                $tags[] = $tag.' />';
            }

            return implode("\n\t", $tags);
        }

        /**
         * Function: admin_notices
         * Returns the notices that modules have for the admin page being drawn. The admin's layout asks for them, so a
         * page without it, or an answer to an AJAX request, collects none.
         *
         * A module adds its notices with the "admin_notices" filter. Each one is HTML, shown as a message on this page
         * only: the module adds it again for as long as it applies. The filter runs for everybody who can open an admin
         * page, so the module checks the visitor's permissions if a notice isn't for all of them.
         *
         * Returns:
         *     An array of HTML strings.
         */
        public function admin_notices() {
            $notices = array();

            if (ADMIN and !AJAX)
                Trigger::current()->filter($notices, 'admin_notices');

            return (array) $notices;
        }

        public function load_time() {
            return timer_stop();
        }

        /**
         * Function: current
         * Returns a singleton reference to the current class.
         */
        public static function & current() {
            static $instance = null;
            $instance = (empty($instance)) ? new self() : $instance ;
            return $instance;
        }
    }
