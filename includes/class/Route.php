<?php
    /**
     * Class: Route
     * Holds information for URLs, redirecting, etc.
     */
    #[\AllowDynamicProperties]
    class Route {
        # Array: CORE_TRIGGERS
        # The triggers Chyrp calls itself that are named like those of pages: no address leads to them.
        # A name ending in "_" stands for every trigger that begins with it.
        const CORE_TRIGGERS = array('route_init',
                                    'route_done',
                                    'main_context',
                                    'main_context_',
                                    'admin_context',
                                    'admin_context_',
                                    'admin_determine_action',
                                    'admin_head',
                                    'admin_javascript',
                                    'admin_notices',
                                    'admin_subnav',
                                    'admin_write_nav');

        # String: $action
        # The current action.
        public $action = "";

        # Array: $try
        # An array of (string) actions to try until one doesn't return false.
        public $try = array();

        # Boolean: $ajax
        # Shortcut to the AJAX constant (useful for Twig).
        public $ajax = AJAX;

        # Boolean: $success
        # Did <Route.init> call a successful route?
        public $success = false;

        # Variable: $controller
        # The Route's Controller.
        public $controller;

        # String: $query
        # The request's query string, without the "?", as the visitor sent it: escape it before printing it.
        public $query = '';

        # Variable: $instance
        # The current Route, available as soon as it starts parsing the URL.
        private static $instance = null;

        /**
         * Function: __construct
         * Parse the URL and to determine what to do.
         *
         * Parameters:
         *     $controller - The controller to use.
         */
        private function __construct($controller) {
            self::$instance = $this;

            if (isset($_GET['action']) and (!is_string($_GET['action']) or preg_match('/[^(\w+)]/', $_GET['action'])))
                exit("Nope!");

            $this->action =& $_GET['action'];

            if (isset($_GET['feed']))
                $this->feed = true;

            $this->set_controller($controller);

            if (substr_count($this->arg[0], "?") > 0 and !preg_match("/\?\w+/", $this->arg[0]))
                exit("No-Go!");

            if (self::has_parent_folder($_SERVER['REQUEST_URI']))
                show_404();

            if (method_exists($controller, "parse"))
                $controller->parse($this);

            Trigger::current()->call("parse_url", $this);

            $this->try[] = isset($this->action) ?
                               oneof($this->action, "index") :
                               (!substr_count($this->arg[0], "?") ?
                                   oneof(@$this->arg[0], "index") :
                                   "index") ;

            # Guess the action initially.
            # This is only required because of the view_site permission;
            # it has to know if they're viewing /login, in which case
            # it should allow the page to display.
            fallback($this->action, end($this->try));
        }

        /**
         * Function: set_controller
         * Gives the request to a controller, and reads its path and arguments relative to the controller's base.
         *
         * Parameters:
         *     $controller - The controller.
         */
        public function set_controller($controller) {
            $this->controller = $controller;

            # Parse the current URL and extract information.
            $parse = parse_url(Config::current()->url);
            fallback($parse["path"], "/");

            if (isset($controller->base))
                $parse["path"] = trim($parse["path"], "/")."/".trim($controller->base, "/")."/";

            $this->safe_path = str_replace("/", "\\/", $parse["path"]);
            $this->request = $parse["path"] == "/" ?
                                 $_SERVER['REQUEST_URI'] :
                                 preg_replace("/{$this->safe_path}?/", "", $_SERVER['REQUEST_URI'], 1) ;

            $this->query = explode('?', $_SERVER['REQUEST_URI'], 2)[1] ?? '';

            $path = explode('?', $this->request, 2)[0];
            if (!in_array(trim($path, '/'), array('', 'index.php')) or $this->request === $path.'?')
                $this->request = $path;

            $this->arg = array_map("urldecode", explode("/", trim($this->request, "/")));
        }

        /**
         * Function: init
         * Attempt Controller actions until one of them doesn't return false.
         *
         * This will also call the @[controllername]_xxxxx@ and @route_xxxxx@ triggers.
         */
        public function init() {
            $trigger = Trigger::current();

            $trigger->call("route_init", $this);

            $try = $this->try;

            if (isset($this->action))
                array_unshift($try, $this->action);

            $count = 0;
            foreach ($try as $key => $val) {
                if (is_numeric($key))
                    list($method, $args) = array($val, array());
                else
                    list($method, $args) = array($key, $val);

                $this->action = $method;

                $name = strtolower(str_replace("Controller", "", get_class($this->controller)));
                $call = false;

                foreach (array($name.'_'.$method, 'route_'.$method) as $page)
                    if (!self::is_core_trigger($page) and $trigger->exists($page))
                        $call = $trigger->call($page, $this->controller);

                if ($call !== true and self::is_responder($this->controller, $method, $args))
                    $response = call_user_func_array(array($this->controller, $method), $args);
                else
                    $response = false;

                if ($response !== false or $call !== false) {
                    $this->success = true;
                    break;
                }

                if (++$count == count($try) and isset($this->controller->fallback) and is_callable(array($this->controller, 'display')))
                    call_user_func_array(array($this->controller, "display"), $this->controller->fallback);
            }

            $trigger->call("route_done", $this);

            return true;
        }

        /**
         * Function: is_core_trigger
         * Is this one of the triggers in <CORE_TRIGGERS>, in any letter case?
         *
         * Parameters:
         *     $name - The name of the trigger.
         */
        public static function is_core_trigger($name) {
            $name = strtolower($name);

            foreach (self::CORE_TRIGGERS as $trigger)
                if ($name == $trigger or (substr($trigger, -1) == '_' and strpos($name, $trigger) === 0))
                    return true;

            return false;
        }

        /**
         * Function: is_responder
         * Can an address lead to this method? It has to be public and need no more arguments than there are.
         *
         * Parameters:
         *     $controller - The controller.
         *     $method - The name of its method.
         *     $args - The arguments for it.
         */
        private static function is_responder($controller, $method, $args) {
            if (!is_callable(array($controller, $method)) or strtolower($method) == 'current')
                return false;

            return (!method_exists($controller, $method) or
                    (new ReflectionMethod($controller, $method))->getNumberOfRequiredParameters() <= count($args));
        }

        /**
         * Function: has_parent_folder
         * Is ".." one of the parts of the URL's path, plain or encoded? The query string isn't checked.
         *
         * Parameters:
         *     $url - The URL, without the protocol and the domain.
         */
        public static function has_parent_folder($url) {
            return in_array('..', preg_split('~[/\\\\]~', rawurldecode(explode('?', $url, 2)[0])), true);
        }

        /**
         * Function: url
         * Attempts to change the specified clean URL to a dirty URL if clean URLs is disabled.
         * Use this for linking to things. The applicable URL conversions are passed through the
         * parse_urls trigger.
         *
         * Parameters:
         *     $url - The clean URL. If it begins with "/", it's appended unchanged to @Config.url@, or to
         *            @Config.chyrp_url@ in the admin area.
         *     $controller - The controller the URL is for. Defaults to the current one.
         *
         * Returns:
         *     A clean or dirty URL, depending on @Config.clean_urls@.
         */
        public function url($url, $controller = null) {
            $config = Config::current();

            if ($url[0] == "/")
                return (ADMIN ?
                           $config->chyrp_url.$url :
                           $config->url.$url);
            else
                $url = substr($url, -1) == "/" ? $url : $url."/" ;

            fallback($controller, $this->controller);

            $base = !empty($controller->base) ? $config->url."/".$controller->base : $config->url ;

            # Logging in works on servers without URL rewriting too, so that clean URLs can be turned off again.
            if ($url == 'login/' and empty($controller->base))
                return $base.'/?action=login';

            if ($config->clean_urls) { # If their post URL doesn't have a trailing slash, remove it from these as well.
                if (substr($url, 0, 5) == "page/") # Different URL for viewing a page
                    $url = substr($url, 5);

                return (substr($config->post_url, -1) == "/" or $url == "search/") ?
                           $base."/".$url :
                           $base."/".rtrim($url, "/") ;
            }

            $urls = fallback($controller->urls, array());
            Trigger::current()->filter($urls, "parse_urls");

            foreach (array_diff_assoc($urls, $controller->urls) as $key => $value)
                $urls[substr($key, 0, -1).preg_quote("feed/", $key[0]).$key[0]] = "/".$value."&amp;feed";

            $urls["|/([^/]+)/$|"] = "/?action=$1";

            return $base.fix(preg_replace(array_keys($urls), array_values($urls), "/".$url, 1));
        }

        /**
         * Function: add
         * Adds a route to Chyrp. Only needed for actions that have more than one parameter.
         * For example, for /tags/ you won't need to do this, but you will for /tag/tag-name/.
         *
         * Parameters:
         *     $path - The path to add. Wrap variables with parentheses, e.g. "tag/(name)/".
         *     $action - The action the path points to.
         *
         * See Also:
         *     <remove>
         */
        public function add($path, $action) {
            $config = Config::current();

            $new_routes = $config->routes;
            $new_routes[$path] = $action;

            $config->set("routes", $new_routes);
        }

        /**
         * Function: remove
         * Removes a route added by <add>.
         *
         * Parameters:
         *     $path - The path to remove.
         *
         * See Also:
         *     <add>
         */
        public function remove($path) {
            $config = Config::current();

            unset($config->routes[$path]);

            $config->set("routes", $config->routes);
        }

        /**
         * Function: current
         * Returns a singleton reference to the current class.
         *
         * Parameters:
         *     $controller - The controller to use. Required for the first call, not used after it.
         */
        public static function & current($controller = null) {
            if (!isset($controller) and empty(self::$instance))
                error(__("Error"), __("Route was initiated without a Controller."), debug_backtrace());

            if (empty(self::$instance))
                new self($controller);

            return self::$instance;
        }
    }
