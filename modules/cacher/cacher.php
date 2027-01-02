<?php
    require_once "filecacher.php";
    require_once "memcacher.php";
    class Cacher extends Modules {
        public function __init() {
            # Prepare actions that should result in new cache files.
            $this->prepare_cache_updaters();

            $config = Config::current();

            if(count((array)$config->cache_memcached_hosts) > 0){
              $this->cacher = new MemCacher(self_url(), $config);
            }else{
              $this->cacher = new FileCacher(self_url(), $config);
            }
        
            # Prepare actions that should result in new cache files.
            $this->prepare_cache_updaters();
        }

        static function __install() {
            $config = Config::current();
            $defaults = array('cache_expire' => 1800,
                              'cache_exclude' => array(),
                              'cache_memcached_hosts' => array());

            foreach ($defaults as $setting => $value)
                if (!isset($config->$setting))
                    $config->set($setting, $value);
        }

        static function __uninstall($confirm) {
            if (!$confirm)
                return;

            $config = Config::current();
            $config->remove("cache_expire");
            $config->remove("cache_exclude");
            $config->remove("cache_memcached_hosts");
        }

        /**
         * Function: excluded
         * Returns whether an address is in the list of URLs to leave out of the cache.
         *
         * Parameters:
         *     $address - The address to look for.
         */
        static function excluded($address) {
            $config = Config::current();

            foreach ((array) $config->cache_exclude as $exclude) {
                $exclude = trim($exclude);
                while (preg_match('/^'.preg_quote($config->url, '/').'\/+https?:\/\//i', $exclude))
                    $exclude = ltrim(substr($exclude, strlen($config->url)), '/');

                if ($exclude === '')
                    continue;

                if (!preg_match('/^https?:\/\//i', $exclude))
                    $exclude = $config->url.'/'.ltrim($exclude, '/');

                if (preg_replace('/^https?:/i', '', $exclude) === preg_replace('/^https?:/i', '', $address))
                    return true;
            }

            return false;
        }

        /**
         * Function: personal
         * Returns whether pages can show something only this visitor may see: a user's pages, or a guest's own comments.
         */
        static function personal() {
            return (logged_in() or !empty($_SESSION['comments']));
        }

        /**
         * Function: headers
         * Returns the headers to send with cached contents.
         *
         * Parameters:
         *     $contents - The cached page or feed.
         */
        static function headers($contents) {
            return preg_match('/^\s*(<\?xml[^>]*>\s*)?<feed\b/', $contents) ?
                       array('Content-Type: application/atom+xml; charset=UTF-8') :
                       array() ;
        }

        public function route_init($route) {
            if (!empty($_POST) or
                self::personal() or
                !($route->controller instanceof MainController) or
                self::excluded(self_url()) or
                $this->cancelled or
                !$this->cacher->url_available() or
                Flash::exists())
                return;
        
            $cache = $this->cacher->get($route);
        
            foreach($cache['headers'] as $header)
              header($header);
        
            exit($cache['contents']);
        }

        public function end($route) {
            if (!($route->controller instanceof MainController) or
                self::personal() or
                self::excluded(self_url()) or
                $this->cancelled or
                $this->cacher->url_available() or
                Flash::exists())
                return;

              $this->cacher->set(ob_get_contents());
        }

        public function prepare_cache_updaters() {
            $regenerate = array("add_post",    "add_page",
                                "update_post", "update_page",
                                "delete_post", "delete_page",
                                'update_group', 'change_setting');

            Trigger::current()->filter($regenerate, "cacher_regenerate_triggers");
            foreach ($regenerate as $action)
                $this->addAlias($action, "regenerate");

            $post_triggers = array();
            foreach (Trigger::current()->filter($post_triggers, "cacher_regenerate_posts_triggers") as $action)
                $this->addAlias($action, "remove_post_cache");
        }

        public function regenerate() {
            $this->cacher->regenerate();
        }

        public function regenerate_local($user = null) {
            $this->cacher->regenerate_local($user);
        }

        public function remove_caches_for($url) {
            $this->cacher->remove_caches_for($url);
        }

        public function remove_post_cache($thing) {
            $this->remove_caches_for(htmlspecialchars_decode($thing->post()->url()));
        }

        public function update_user($user) {
            $this->regenerate_local(sanitize($user->login));
        }

        public function settings_nav($navs) {
            if (Visitor::current()->group->can("change_settings"))
                $navs["cache_settings"] = array("title" => __("Cache", "cacher"));

            return $navs;
        }

        public function admin_cache_settings($admin) {
            if (!Visitor::current()->group->can("change_settings"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to change settings."));

            if (empty($_POST))
                return $admin->display("cache_settings");

            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            $exclude = (empty($_POST['cache_exclude']) ? array() : explode(", ", $_POST['cache_exclude']));
        
            $memcached_hosts = empty($_POST['cache_memcached_hosts']) ? array() : explode(", ", $_POST['cache_memcached_hosts']);

            $config = Config::current();
            if ($config->set('cache_expire', form_number($_POST['cache_expire'])) and $config->set('cache_exclude', $exclude) and $config->set('cache_memcached_hosts', $memcached_hosts))
                Flash::notice(__("Settings updated."), "/admin/?action=cache_settings");
        }

        public function admin_clear_cache() {
            if (!Visitor::current()->group->can("change_settings"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to change settings."));

            if (!valid_key($_GET))
                show_403(__('Access Denied'), __('Invalid security key.'));

            $this->regenerate();

            Flash::notice(__("Cache cleared.", "cacher"), "/admin/?action=cache_settings");
        }
    }

