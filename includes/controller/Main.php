<?php
    /**
     * Class: Main Controller
     * The logic behind the Chyrp install.
     */
    #[\AllowDynamicProperties]
    class MainController {
        # Array: $urls
        # An array of clean URL => dirty URL translations.
        public $urls = array(
            '|/id/([0-9]+)/|'                              => '/?action=view&id=$1',
            '|/page/(([^/]+)/)+|'                          => '/?action=page&url=$2',
            '|/author/(([^/]+)/)+|'                        => '/?action=author&login=$2',
            '|/search/|'                                   => '/?action=search',
            '|/search/([^/]+)/|'                           => '/?action=search&query=$1',
            '|/archive/([0-9]{4})/([0-9]{2})/([0-9]{2})/|' => '/?action=archive&year=$1&month=$2&day=$3',
            '|/archive/([0-9]{4})/([0-9]{2})/|'            => '/?action=archive&year=$1&month=$2',
            '|/archive/([0-9]{4})/|'                       => '/?action=archive&year=$1',
            '|/([^/]+)/feed/([^/]+)/|'                     => '/?action=$1&feed&title=$2',
            '|/([^/]+)/feed/|'                             => '/?action=$1&feed');

        # Boolean: $displayed
        # Has anything been displayed?
        public $displayed = false;

        # Array: $context
        # Context for displaying pages.
        public $context = array();

        # Boolean: $feed
        # Is the visitor requesting a feed?
        public $feed = false;

        # Array: $parts
        # The parts of the main controller that are loaded, by name.
        private $parts = array();

        /**
         * Function: __construct
         * Loads the Twig parser into <Theme>, and sets up the theme l10n domain.
         */
        private function __construct() {
            $this->feed = (isset($_GET['feed']) or (isset($_GET['action']) and $_GET['action'] == "feed"));
            $this->post_limit = $this->feed ? Config::current()->feed_items : Config::current()->posts_per_page ;

            $cache = (is_writable(INCLUDES_DIR."/caches") and
                      !(defined('PREVIEWING') and PREVIEWING) and
                      CACHE_TWIG);

            if (defined('THEME_DIR'))
                $this->twig = new Twig_Loader(THEME_DIR,
                                              $cache ?
                                                  INCLUDES_DIR."/caches" :
                                                  null) ;
        }

        /**
         * Function: parse
         * Determines the action.
         *
         * Parameters:
         *     $route - The <Route> to set the action of.
         */
        public function parse($route) {
            $config = Config::current();

            if (empty($route->arg[0]) and !isset($config->routes["/"])) # If they're just at /, don't bother with all this.
                return $route->action = "index";

            # Protect non-responder functions.
            if (in_array($route->arg[0], array('__construct', 'parse', 'part', 'post_from_url', 'display', 'current')))
                show_404();

            if ($route->arg[0] == 'feed' and !preg_match('/^\/feed(\/[^\/]+)?\/?$/', $route->request))
                show_404();

            # Feed
            if (preg_match("/\/feed\/?$/", $route->request)) {
                $this->feed = true;
                $this->post_limit = $config->feed_items;

                if ($route->arg[0] == "feed") # Don't set $route->action to "feed" (bottom of this function).
                    return $route->action = "index";
            }

            # Feed with a title parameter
            if (preg_match("/\/feed\/([^\/]+)\/?$/", $route->request, $title)) {
                $this->feed = true;
                $this->post_limit = $config->feed_items;
                $_GET['title'] = $title[1];

                if ($route->arg[0] == "feed") # Don't set $route->action to "feed" (bottom of this function).
                    return $route->action = "index";
            }

            # Paginator
            $numbers = Paginator::numbers($route->request);
            $on_index = ($route->arg[0] === key($numbers));

            if (!$on_index or ctype_digit(current($numbers)))
                $_GET = $numbers + $_GET;

            if ($on_index and ctype_digit(current($numbers))) # Don't fool ourselves into thinking we're viewing a page.
                return $route->action = (isset($config->routes['/'])) ? $config->routes['/'] : 'index' ;

            # Viewing a post by its ID
            if ($route->arg[0] == "id") {
                $_GET['id'] = $route->arg[1];
                return $route->action = "id";
            }

            # Archive
            if ($route->arg[0] == "archive") {
                # Make sure they're numeric; there might be a /page/ in there.
                if (isset($route->arg[1]) and is_numeric($route->arg[1]))
                    $_GET['year'] = $route->arg[1];
                if (isset($route->arg[2]) and is_numeric($route->arg[2]))
                    $_GET['month'] = $route->arg[2];
                if (isset($route->arg[3]) and is_numeric($route->arg[3]))
                    $_GET['day'] = $route->arg[3];

                return $route->action = "archive";
            }

            # Searching
            if ($route->arg[0] == "search") {
                if (isset($route->arg[1]) and !isset($_GET['query']))
                    $_GET['query'] = $route->arg[1];

                return $route->action = "search";
            }

            # Author
            if ($route->arg[0] == "author") {
                if (isset($route->arg[1]))
                    $_GET['login'] = $route->arg[1];

                return $route->action = "author";
            }

            # Home address
            $at_home = (in_array(trim(explode('?', $route->request, 2)[0], '/'), array('', 'index.php')) and
                        empty($route->action) and
                        !$this->feed);

            # Custom pages added by Modules, Feathers, Themes, etc.
            foreach ($config->routes as $path => $action) {
                if (is_numeric($action))
                    $action = $route->arg[0];

                preg_match_all("/\(([^\)]+)\)/", $path, $matches);

                if ($path != "/")
                    $path = trim($path, "/");

                $escape = preg_quote($path, "/");
                $to_regexp = preg_replace("/\\\\\(([^\)]+)\\\\\)/", "([^\/]+)", $escape);

                $url_matches = array();

                if ($path == '/' ? $at_home : preg_match("/^\/{$to_regexp}/", $route->request, $url_matches)) {
                    array_shift($url_matches);

                    if (isset($matches[1]))
                        foreach ($matches[1] as $index => $parameter)
                            $_GET[$parameter] = urldecode($url_matches[$index]);

                    $params = explode(";", $action);
                    $action = $params[0];

                    array_shift($params);
                    foreach ($params as $param) {
                        $split = explode("=", $param);
                        $_GET[$split[0]] = oneof(@$split[1], "");
                    }

                    $route->action = $action;
                }
            }

            # Are we viewing a post?
            $this->post_from_url($route, $route->request);

            # Try viewing a page.
            $route->try["page"] = array($route->arg);
        }

        /**
         * Function: post_from_url
         * Check to see if we're viewing a post, and if it is, handle it.
         *
         * This can also be used for grabbing a Post from a given URL.
         *
         * Parameters:
         *     $route - The route to respond to. Not used if $return_post is @true@.
         *     $request - The URL to check, relative to the site's URL.
         *     $return_post - Return the <Post> found by the URL, instead of adding it to the route?
         */
        public function post_from_url($route, $request, $return_post = false) {
            $config = Config::current();
            $post_url_parts = preg_split('!(\([^)]+\))!', $config->post_url, -1, PREG_SPLIT_DELIM_CAPTURE|PREG_SPLIT_NO_EMPTY);
            $url_regex = "";
            $url_parameters = array();
            Trigger::current()->filter(Post::$url_attrs, "url_code");

            foreach ($post_url_parts as $part)
                if (isset(Post::$url_attrs[$part])) {
                    $url_regex .= Post::$url_attrs[$part];
                    $url_parameters[] = trim($part, "()");
                } else
                    $url_regex .= preg_quote($part, "/");

            $request = ltrim($request, '/');
            $add_slash = (!$return_post and substr($config->post_url, -1) == '/' and substr($request, -1) != '/' and
                          !preg_match("/^$url_regex/", $request));

            if ($add_slash)
                $request.= '/';

            if (preg_match("/^$url_regex/", $request, $matches)) {
                $post_url_attrs = array();
                for ($i = 0, $max = count($url_parameters); $i < $max; $i++)
                    $post_url_attrs[$url_parameters[$i]] = urldecode($matches[$i + 1]);

                if ($return_post)
                    return Post::from_url($post_url_attrs);
                else
                    $route->try['view'] = array($post_url_attrs, substr($request, strlen($matches[0])), $add_slash);
            }
        }

        /**
         * Function: key_regexp
         * Converts the values in $config->post_url to regular expressions.
         *
         * Parameters:
         *     $key - Input URL with the keys from <Post.$url_attrs>.
         *
         * Returns:
         *     $key values replaced with their regular expressions from <Post.$url_attrs>.
         */
        private function key_regexp($key) {
            Trigger::current()->filter(Post::$url_attrs, "url_code");
            return str_replace(array_keys(Post::$url_attrs), array_values(Post::$url_attrs), str_replace("/", "\\/", $key));
        }

        /**
         * Function: index
         * See <MainBrowse.index>.
         */
        public function index() {
            return $this->part('Browse')->index();
        }

        /**
         * Function: archive
         * See <MainBrowse.archive>.
         */
        public function archive() {
            return $this->part('Browse')->archive();
        }

        /**
         * Function: search
         * See <MainBrowse.search>.
         */
        public function search() {
            return $this->part('Browse')->search();
        }

        /**
         * Function: drafts
         * See <MainBrowse.drafts>.
         */
        public function drafts() {
            return $this->part('Browse')->drafts();
        }

        /**
         * Function: view
         * See <MainBrowse.view>.
         */
        public function view($attrs = null, $rest = '', $add_slash = false) {
            return $this->part('Browse')->view($attrs, $rest, $add_slash);
        }

        /**
         * Function: page
         * See <MainBrowse.page>.
         */
        public function page($urls = null) {
            return $this->part('Browse')->page($urls);
        }

        /**
         * Function: author
         * See <MainBrowse.author>.
         */
        public function author() {
            return $this->part('Browse')->author();
        }

        /**
         * Function: rss
         * Redirects to /feed (backwards compatibility).
         */
        public function rss() {
            http_response_code(301);
            redirect(oneof(@Config::current()->feed_url, url("feed")));
        }

        /**
         * Function: id
         * See <MainBrowse.id>.
         */
        public function id() {
            return $this->part('Browse')->id();
        }

        /**
         * Function: toggle_admin
         * Toggles the Admin control panel (if available).
         */
        public function toggle_admin() {
            if (isset($_COOKIE['hide_admin']))
                setcookie('hide_admin', '', time() - 3600, '/');
            else
                setcookie('hide_admin', 'true', time() + 60 * 60 * 24 * 30, '/');

            redirect("/");
        }

        /**
         * Function: cookies_notification
         * Deliver a notification to comply with EU Directive 2002/58 on Privacy and Electronic Communications.
         */
        private function cookies_notification() {
            if (empty($_COOKIE['ChyrpCookiesNotified']) and Config::current()->cookies_notification) {
                Flash::notice(__("By browsing this website you are agreeing to our use of cookies."));
                setcookie('ChyrpCookiesNotified', '1', time() + 60 * 60 * 24 * 365, '/');
            }
        }

        /**
         * Function: register
         * See <MainAccount.register>.
         */
        public function register() {
            return $this->part('Account')->register();
        }

        /**
         * Function: validate
         * See <MainAccount.validate>.
         */
        public function validate() {
            return $this->part('Account')->validate();
        }

        /**
         * Function: login
         * See <MainAccount.login>.
         */
        public function login() {
            return $this->part('Account')->login();
        }

        /**
         * Function: logout
         * See <MainAccount.logout>.
         */
        public function logout() {
            return $this->part('Account')->logout();
        }

        /**
         * Function: controls
         * See <MainAccount.controls>.
         */
        public function controls() {
            return $this->part('Account')->controls();
        }

        /**
         * Function: lost_password
         * See <MainAccount.lost_password>.
         */
        public function lost_password() {
            return $this->part('Account')->lost_password();
        }

        /**
         * Function: reset_password
         * See <MainAccount.reset_password>.
         */
        public function reset_password() {
            return $this->part('Account')->reset_password();
        }

        /**
         * Function: random
         * See <MainBrowse.random>.
         */
        public function random() {
            return $this->part('Browse')->random();
        }

        /**
         * Function: feed
         * Grabs posts for the feed.
         *
         * Parameters:
         *     $posts - An array of posts, or a <Paginator> of them. Defaults to the latest public posts.
         */
        public function feed($posts = null) {
            $result = SQL::current()->select("posts",
                                             "posts.id",
                                             array("posts.status" => "public"),
                                             array("posts.id DESC"),
                                             array(),
                                             Config::current()->feed_items);
            $ids = array();
            foreach ($result->fetchAll() as $index => $row)
                $ids[] = $row["id"];

            if (!empty($ids))
                fallback($posts, Post::find(array("where" => array("id" => $ids))));

            header("Content-Type: application/atom+xml; charset=UTF-8");

            if (!isset($posts))
                $posts = array(); # No public posts yet.
            elseif (!is_array($posts))
                $posts = $posts->paginated;

            $latest_timestamp = 0;
            foreach ($posts as $post)
                if ($latest_timestamp < strtotime($post->created_at))
                    $latest_timestamp = strtotime($post->created_at);

            require INCLUDES_DIR.'/pages/feed.php';
        }

        /**
         * Function: display
         * Display the page.
         *
         * If "posts" is in the context and the visitor requested a feed, they will be served.
         *
         * Parameters:
         *     $file - The theme file to display.
         *     $context - The context for the file.
         *     $title - The title for the page.
         */
        public function display($file, $context = array(), $title = "") {
            if (is_array($file))
                for ($i = 0, $max = count($file); $i < $max; $i++) {
                    $check = ($file[$i][0] == "/" or preg_match("/[a-zA-Z]:\\\/", $file[$i])) ?
                                 $file[$i] :
                                 THEME_DIR."/".$file[$i] ;

                    if (file_exists($check.".twig") or ($i + 1) == count($file))
                        return $this->display($file[$i], $context, $title);
                }

            $this->displayed = true;

            $route = Route::current();
            $trigger = Trigger::current();

            # Serve feeds.
            if ($this->feed) {
                if ($trigger->exists($route->action."_feed"))
                    return $trigger->call($route->action."_feed", $context);

                if (isset($context["posts"]))
                    return $this->feed($context["posts"]);
            }

            $this->cookies_notification();

            $this->context = array_merge($context, $this->context);

            $visitor = Visitor::current();
            $config = Config::current();
            $theme = Theme::current();

            $theme->title = $title;
            $theme->has_feed = (http_response_code() != 404 and
                                (isset($context['posts']) or $trigger->exists($route->action.'_feed')));

            $this->context["theme"]        = $theme;
            $this->context["flash"]        = Flash::current();
            $this->context["trigger"]      = $trigger;
            $this->context["modules"]      = Modules::$instances;
            $this->context["feathers"]     = Feathers::$instances;
            $this->context["title"]        = $title;
            $this->context["site"]         = $config;
            $this->context["visitor"]      = $visitor;
            $this->context["route"]        = Route::current();
            $this->context["hide_admin"]   = isset($_COOKIE["hide_admin"]);
            $this->context["version"]      = CHYRP_VERSION;
            $this->context["now"]          = time();
            $this->context["debug"]        = DEBUG;
            $this->context["POST"]         = $_POST;
            $this->context["GET"]          = $_GET;
            $this->context["sql_queries"] =& SQL::current()->queries;
            $this->context["captcha"]      = generate_captcha();
            $this->context["site_author"]  = new User(1);

            $this->context["visitor"]->logged_in = logged_in();

            $this->context["enabled_modules"] = array();
            foreach ($config->enabled_modules as $module)
                $this->context["enabled_modules"][$module] = true;

            $this->context["enabled_feathers"] = array();
            foreach ($config->enabled_feathers as $feather)
                $this->context["enabled_feathers"][$feather] = true;

            $this->context["sql_debug"] =& SQL::current()->debug;

            $trigger->filter($this->context, array("main_context", "main_context_".str_replace("/", "_", $file)));

            $file = ($file[0] == "/" or preg_match("/[a-zA-Z]:\\\/", $file)) ? $file : THEME_DIR."/".$file ;
            if (!file_exists($file.".twig"))
                error(__('Template Missing'), _f("Couldn't load template: <code>%s</code>", array(str_replace(MAIN_DIR.'/', '', $file.'.twig'))));

            try {
                return $this->twig->getTemplate($file.".twig")->display($this->context);
            } catch (Exception $e) {
                $prettify = preg_replace("/([^:]+): (.+)/", "\\1: <code>\\2</code>", $e->getMessage());
                $trace = debug_backtrace();
                array_unshift($trace, exception_origin($e));
                error(__("Error"), $prettify, $trace);
            }
        }

        /**
         * Function: resort
         * Queue a failpage in the event that none of the routes are successful.
         *
         * Parameters:
         *     $file - The template file to display, or an array of files to try.
         *     $context - The context to be supplied to Twig.
         *     $title - The title for the page.
         */
        public function resort($file, $context, $title = null) {
            $this->fallback = array($file, $context, $title);
            return false;
        }

        /**
         * Function: part
         * Returns a part of the main controller, e.g. <MainAccount> for "Account", made once for the request.
         *
         * Parameters:
         *     $name - The part's name.
         */
        private function part($name) {
            $class = 'Main'.$name;
            return $this->parts[$name] ??= new $class($this);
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
