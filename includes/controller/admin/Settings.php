<?php
    /**
     * Class: AdminSettings
     * The site's settings, for <AdminController>.
     */
    class AdminSettings {
        # Variable: $admin
        # The <AdminController> that shows the pages.
        private $admin;

        /**
         * Function: __construct
         * Keeps the controller.
         *
         * Parameters:
         *     $admin - The <AdminController>.
         */
        public function __construct($admin) {
            $this->admin = $admin;
        }

        /**
         * Function: general_settings
         * General Settings page.
         */
        public function general_settings() {
            if (!Visitor::current()->group->can("change_settings"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to change settings."));

            $locales = array();

            if ($open = opendir(INCLUDES_DIR."/locale/")) {
                 while (($folder = readdir($open)) !== false) {
                    $split = explode(".", $folder);
                    if (end($split) == "mo")
                        $locales[] = array("code" => $split[0], "name" => lang_code($split[0]));
                }
                closedir($open);
            }

            if (empty($_POST))
                return $this->admin->display('general_settings', array('locales' => $locales,
                                                                'timezones' => timezones(Config::current()->timezone)));

            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            $config = Config::current();
            $codes = array_merge(array('en_US'), array_column($locales, 'code'));
            $locale = $_POST['locale'] ?? null;

            $set = array($config->set("name", $_POST['name']),
                         $config->set("description", $_POST['description']),
                         $config->set("chyrp_url", rtrim($_POST['chyrp_url'], "/")),
                         $config->set("url", rtrim(oneof($_POST['url'], $_POST['chyrp_url']), "/")),
                         $config->set("email", $_POST['email']),
                         $config->set("timezone", $_POST['timezone']),
                         $config->set('locale', in_array($locale, $codes, true) ? $locale : $config->locale),
                         $config->set("cookies_notification", !empty($_POST['cookies_notification'])),
                         $config->set('check_updates', !empty($_POST['check_updates'])),
                         $config->set('admin_menu', (($_POST['admin_menu'] ?? '') == 'side') ? 'side' : 'row'));

            if (!in_array(false, $set))
                Flash::notice(__("Settings updated."), "/admin/?action=general_settings");
        }

        /**
         * Function: content_settings
         * Content Settings page.
         */
        public function content_settings() {
            if (!Visitor::current()->group->can("change_settings"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to change settings."));

            if (empty($_POST))
                return $this->admin->display('content_settings', array('groups' => Group::find(array('order' => 'id ASC'))));

            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            $config = Config::current();
            $set = array($config->set('posts_per_page', form_number($_POST['posts_per_page'])),
                         $config->set('feed_items', form_number($_POST['feed_items'])),
                         $config->set("feed_url", $_POST['feed_url']),
                         $config->set("uploads_path", $_POST['uploads_path']),
                         $config->set("enable_trackbacking", !empty($_POST['enable_trackbacking'])),
                         $config->set("send_pingbacks", !empty($_POST['send_pingbacks'])),
                         $config->set("enable_xmlrpc", !empty($_POST['enable_xmlrpc'])),
                         $config->set("enable_ajax", !empty($_POST['enable_ajax'])),
                         $config->set("enable_wysiwyg", !empty($_POST['enable_wysiwyg'])),
                         $config->set('enable_emoji', !empty($_POST['enable_emoji'])),
                         $config->set('default_post_status', $_POST['default_post_status']),
                         $config->set('load_more', in_array($_POST['load_more'] ?? '', array('click', 'scroll'), true) ?
                                                   $_POST['load_more'] : 'pages'));

            if (!in_array(false, $set))
                Flash::notice(__("Settings updated."), "/admin/?action=content_settings");
        }

        /**
         * Function: user_settings
         * User Settings page.
         */
        public function user_settings() {
            if (!Visitor::current()->group->can("change_settings"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to change settings."));

            if (empty($_POST))
                return $this->admin->display('user_settings', array('groups' => Group::find(array('order' => 'id DESC'))));

            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            $gravatar_default = isset($_POST['gravatar_default']) ? $_POST['gravatar_default'] : '' ;

            if (!in_array($gravatar_default, array('', 'mp', 'identicon', 'monsterid', 'wavatar', 'retro', 'robohash', 'blank'), true))
                $gravatar_default = '';

            $config = Config::current();
            $set = array($config->set("can_register", !empty($_POST['can_register'])),
                         $config->set("email_activation", !empty($_POST['email_activation'])),
                         $config->set("enable_recaptcha", !empty($_POST['enable_recaptcha'])),
                         $config->set('enable_gravatar', !empty($_POST['enable_gravatar'])),
                         $config->set('gravatar_default', $gravatar_default),
                         $config->set('default_group', form_number($_POST['default_group'])),
                         $config->set('guest_group', form_number($_POST['guest_group'])));

            if (!in_array(false, $set))
                Flash::notice(__("Settings updated."), "/admin/?action=user_settings");
        }

        /**
         * Function: route_settings
         * Route Settings page.
         */
        public function route_settings() {
            if (!Visitor::current()->group->can("change_settings"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to change settings."));

            if (empty($_POST))
                return $this->admin->display('route_settings');

            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            $config = Config::current();

            if ($_POST['post_url'] != $config->post_url and $clash = $this->post_url_clash($_POST['post_url']))
                Flash::warning($clash, '/admin/?action=route_settings');

            $set = array($config->set("clean_urls", !empty($_POST['clean_urls'])),
                         $config->set("post_url", $_POST['post_url']));

            if (!in_array(false, $set))
                Flash::notice(__("Settings updated."), "/admin/?action=route_settings");
        }

        /**
         * Function: post_url_clash
         * Returns why posts can't have addresses of this form next to Chyrp's own folders, for which the web server
         * answers itself, or null if they can.
         *
         * Parameters:
         *     $post_url - The Post View URL.
         */
        private function post_url_clash($post_url) {
            $config = Config::current();
            $parts = explode('/', trim($post_url, '/'));

            if ($config->url !== $config->chyrp_url or $parts[0] === '')
                return null;

            if (strpos($parts[0], '(') === false)
                return is_dir(MAIN_DIR.'/'.$parts[0]) ?
                           _f('Post View URL can\'t begin with <code>%s</code>, because Chyrp has a folder with that name.', array(fix($parts[0]))) :
                           null ;

            if (count($parts) > 1)
                return null;

            if ($parts[0] == '(clean)')
                return __('Post View URL needs more than <code>(clean)</code>, because a post could get the address of one of Chyrp\'s folders. Use <code>(url)</code> instead.');

            if ($parts[0] == '(url)') {
                $folders = array_map('basename', glob(MAIN_DIR.'/*', GLOB_ONLYDIR));
                $taken = SQL::current()->select('posts', 'url', array('url' => $folders), 'url ASC')->fetchColumn();

                if ($taken)
                    return _f('With this Post View URL, the post with the slug <code>%s</code> would have the address of Chyrp\'s folder with that name. Change its slug first.', array(fix($taken)));
            }

            return null;
        }
    }
