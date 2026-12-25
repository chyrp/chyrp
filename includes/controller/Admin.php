<?php
    /**
     * Class: Admin Controller
     * The logic behind the Admin area.
     */
    #[\AllowDynamicProperties]
    class AdminController {
        # Boolean: $displayed
        # Has anything been displayed?
        public $displayed = false;

        # Array: $context
        # Contains the context for various admin pages, to be passed to the Twig templates.
        public $context = array();

        # String: $selected_bookmarklet
        # Holds the name of the Feather to be selected when they open the bookmarklet.
        public $selected_bookmarklet;

        # String: $base
        # The base path for this controller.
        public $base = "admin";

        # Boolean: $feed
        # Is the current page a feed?
        public $feed = false;

        # Array: $parts
        # The parts of the admin that are loaded, by name.
        private $parts = array();

        /**
         * Function: __construct
         * Prepares Twig.
         */
        private function __construct() {
            $this->admin_theme = fallback(Config::current()->admin_theme, "default");

            $this->theme = new Twig_Loader(MAIN_DIR."/admin/themes/".$this->admin_theme,
                                            (is_writable(INCLUDES_DIR."/caches") and !DEBUG) ?
                                                INCLUDES_DIR."/caches" :
                                                null);

            $this->default = new Twig_Loader(MAIN_DIR."/admin/themes/default",
                                            (is_writable(INCLUDES_DIR."/caches") and !DEBUG) ?
                                                INCLUDES_DIR."/caches" :
                                                null);
        }

        /**
         * Function: parse
         * Determines the action.
         *
         * Parameters:
         *     $route - The <Route> to set the action of.
         */
        public function parse($route) {
            $visitor = Visitor::current();

            # Protect non-responder functions.
            if (in_array(strtolower((string) $route->action), array('__construct', 'parse', 'part', 'subnav_context', 'admin_menu', 'display', 'current', 'notices')))
                show_404();

            $tabs = array('write', 'manage', 'settings', 'extend');

            if (empty($route->action) or in_array($route->action, $tabs)) {
                foreach (empty($route->action) ? $tabs : array($route->action) as $tab)
                    if ($action = $this->first_page($tab))
                        return $route->action = $action;

                show_403(__('Access Denied'), __('You do not have sufficient privileges to view this area.'));
            }

            Trigger::current()->filter($route->action, "admin_determine_action");

            if (!isset($route->action))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to view this area."));
        }

        /**
         * Function: first_page
         * Returns the action of the first page of a tab that the visitor may use, or null if there's none. Core's
         * pages come first, then those of modules.
         *
         * Parameters:
         *     $tab - "write", "manage", "settings" or "extend".
         */
        private function first_page($tab) {
            $group = Visitor::current()->group;

            if ($tab == 'write') {
                if ($group->can('add_post', 'add_draft') and !empty(Config::current()->enabled_feathers))
                    return 'write_post';
                if ($group->can('add_page'))
                    return 'write_page';
            } elseif ($tab == 'manage') {
                if (Post::any_editable() or Post::any_deletable())
                    return 'manage_posts';
                if ($group->can('edit_page', 'delete_page'))
                    return 'manage_pages';
                if ($group->can('add_user', 'edit_user', 'delete_user'))
                    return 'manage_users';
                if ($group->can('add_group', 'edit_group', 'delete_group'))
                    return 'manage_groups';
            } elseif ($tab == 'settings' and $group->can('change_settings'))
                return 'general_settings';
            elseif ($tab == 'extend' and $group->can('toggle_extensions'))
                return 'modules';

            $trigger = Trigger::current();
            $action = $tab;
            $trigger->filter($action, 'admin_determine_action');
            if (!empty($action) and $action != $tab)
                return $action;

            $navs = array();
            $trigger->filter($navs, ($tab == 'write') ? array('admin_write_nav', 'write_nav') : $tab.'_nav');
            foreach ($navs as $action => $nav)
                if ((!isset($nav['show']) or $nav['show']) and preg_match('/^\w+$/', (string) $action))
                    return $action;

            if ($tab == 'manage' and $group->can('change_settings'))
                return 'import';

            return null;
        }

        /**
         * Function: bookmarklet
         * See <AdminPosts.bookmarklet>.
         */
        public function bookmarklet() {
            return $this->part('Posts')->bookmarklet();
        }

        /**
         * Function: write_post
         * See <AdminPosts.write_post>.
         */
        public function write_post() {
            return $this->part('Posts')->write_post();
        }

        /**
         * Function: add_post
         * See <AdminPosts.add_post>.
         */
        public function add_post() {
            return $this->part('Posts')->add_post();
        }

        /**
         * Function: edit_post
         * See <AdminPosts.edit_post>.
         */
        public function edit_post() {
            return $this->part('Posts')->edit_post();
        }

        /**
         * Function: update_post
         * See <AdminPosts.update_post>.
         */
        public function update_post() {
            return $this->part('Posts')->update_post();
        }

        /**
         * Function: delete_post
         * See <AdminPosts.delete_post>.
         */
        public function delete_post() {
            return $this->part('Posts')->delete_post();
        }

        /**
         * Function: destroy_post
         * See <AdminPosts.destroy_post>.
         */
        public function destroy_post() {
            return $this->part('Posts')->destroy_post();
        }

        /**
         * Function: manage_posts
         * See <AdminPosts.manage_posts>.
         */
        public function manage_posts() {
            return $this->part('Posts')->manage_posts();
        }

        /**
         * Function: write_page
         * See <AdminPages.write_page>.
         */
        public function write_page() {
            return $this->part('Pages')->write_page();
        }

        /**
         * Function: add_page
         * See <AdminPages.add_page>.
         */
        public function add_page() {
            return $this->part('Pages')->add_page();
        }

        /**
         * Function: edit_page
         * See <AdminPages.edit_page>.
         */
        public function edit_page() {
            return $this->part('Pages')->edit_page();
        }

        /**
         * Function: update_page
         * See <AdminPages.update_page>.
         */
        public function update_page() {
            return $this->part('Pages')->update_page();
        }

        /**
         * Function: reorder_pages
         * See <AdminPages.reorder_pages>.
         */
        public function reorder_pages() {
            return $this->part('Pages')->reorder_pages();
        }

        /**
         * Function: delete_page
         * See <AdminPages.delete_page>.
         */
        public function delete_page() {
            return $this->part('Pages')->delete_page();
        }

        /**
         * Function: destroy_page
         * See <AdminPages.destroy_page>.
         */
        public function destroy_page() {
            return $this->part('Pages')->destroy_page();
        }

        /**
         * Function: manage_pages
         * See <AdminPages.manage_pages>.
         */
        public function manage_pages() {
            return $this->part('Pages')->manage_pages();
        }

        /**
         * Function: new_user
         * See <AdminUsers.new_user>.
         */
        public function new_user() {
            return $this->part('Users')->new_user();
        }

        /**
         * Function: add_user
         * See <AdminUsers.add_user>.
         */
        public function add_user() {
            return $this->part('Users')->add_user();
        }

        /**
         * Function: edit_user
         * See <AdminUsers.edit_user>.
         */
        public function edit_user() {
            return $this->part('Users')->edit_user();
        }

        /**
         * Function: update_user
         * See <AdminUsers.update_user>.
         */
        public function update_user() {
            return $this->part('Users')->update_user();
        }

        /**
         * Function: delete_user
         * See <AdminUsers.delete_user>.
         */
        public function delete_user() {
            return $this->part('Users')->delete_user();
        }

        /**
         * Function: destroy_user
         * See <AdminUsers.destroy_user>.
         */
        public function destroy_user() {
            return $this->part('Users')->destroy_user();
        }

        /**
         * Function: manage_users
         * See <AdminUsers.manage_users>.
         */
        public function manage_users() {
            return $this->part('Users')->manage_users();
        }

        /**
         * Function: new_group
         * See <AdminGroups.new_group>.
         */
        public function new_group() {
            return $this->part('Groups')->new_group();
        }

        /**
         * Function: add_group
         * See <AdminGroups.add_group>.
         */
        public function add_group() {
            return $this->part('Groups')->add_group();
        }

        /**
         * Function: edit_group
         * See <AdminGroups.edit_group>.
         */
        public function edit_group() {
            return $this->part('Groups')->edit_group();
        }

        /**
         * Function: update_group
         * See <AdminGroups.update_group>.
         */
        public function update_group() {
            return $this->part('Groups')->update_group();
        }

        /**
         * Function: delete_group
         * See <AdminGroups.delete_group>.
         */
        public function delete_group() {
            return $this->part('Groups')->delete_group();
        }

        /**
         * Function: destroy_group
         * See <AdminGroups.destroy_group>.
         */
        public function destroy_group() {
            return $this->part('Groups')->destroy_group();
        }

        /**
         * Function: manage_groups
         * See <AdminGroups.manage_groups>.
         */
        public function manage_groups() {
            return $this->part('Groups')->manage_groups();
        }

        /**
         * Function: export
         * See <AdminExport.export>.
         */
        public function export() {
            return $this->part('Export')->export();
        }

        /**
         * Function: import
         * See <AdminImport.import>.
         */
        public function import() {
            return $this->part('Import')->import();
        }

        /**
         * Function: import_chyrp
         * See <AdminImport.import_chyrp>.
         */
        public function import_chyrp() {
            return $this->part('Import')->import_chyrp();
        }

        /**
         * Function: import_wordpress
         * See <AdminImport.import_wordpress>.
         */
        public function import_wordpress() {
            return $this->part('Import')->import_wordpress();
        }

        /**
         * Function: import_tumblr
         * See <AdminImport.import_tumblr>.
         */
        public function import_tumblr() {
            return $this->part('Import')->import_tumblr();
        }

        /**
         * Function: import_textpattern
         * See <AdminImport.import_textpattern>.
         */
        public function import_textpattern() {
            return $this->part('Import')->import_textpattern();
        }

        /**
         * Function: import_movabletype
         * See <AdminImport.import_movabletype>.
         */
        public function import_movabletype() {
            return $this->part('Import')->import_movabletype();
        }

        /**
         * Function: modules
         * Module enabling/disabling.
         */
        public function modules() {
            if (!Visitor::current()->group->can("toggle_extensions"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to enable/disable modules."));

            $config = Config::current();

            $this->context["enabled_modules"] = $this->context["disabled_modules"] = array();

            if (!$open = @opendir(MODULES_DIR))
                return Flash::warning(__("Could not read modules directory."));

            $classes = array();

            while (($folder = readdir($open)) !== false) {
                if (!file_exists(MODULES_DIR."/".$folder."/".$folder.".php") or !file_exists(MODULES_DIR."/".$folder."/info.yaml")) continue;

                if (file_exists(MODULES_DIR."/".$folder."/locale/".$config->locale.".mo"))
                    load_translator($folder, MODULES_DIR."/".$folder."/locale/".$config->locale.".mo");

                if (!isset($classes[$folder]))
                    $classes[$folder] = array($folder);
                else
                    array_unshift($classes[$folder], $folder);

                $info = YAML::load(MODULES_DIR."/".$folder."/info.yaml");

                $info["conflicts_true"] = array();
                $info["depends_true"] = array();

                if (!empty($info["conflicts"])) {
                    $classes[$folder][] = "conflict";

                    foreach ((array) $info["conflicts"] as $conflict)
                        if (file_exists(MODULES_DIR."/".$conflict."/".$conflict.".php"))
                            $classes[$folder][] = "conflict_".$conflict;
                }

                $dependencies_needed = array();
                if (!empty($info["depends"])) {
                    $classes[$folder][] = "depends";

                    foreach ((array) $info["depends"] as $dependency) {
                        if (!module_enabled($dependency)) {
                            if (!in_array("missing_dependency", $classes[$folder]))
                                $classes[$folder][] = "missing_dependency";

                            $classes[$folder][] = "needs_".$dependency;

                            $dependencies_needed[] = $dependency;
                        }

                        $classes[$folder][] = "depends_".$dependency;

                        fallback($classes[$dependency], array());
                        $classes[$dependency][] = "depended_by_".$folder;
                    }
                }

                fallback($info["name"], $folder);
                fallback($info["version"], "0");
                fallback($info["url"]);
                fallback($info["description"]);
                fallback($info["author"], array("name" => "", "url" => ""));
                fallback($info["help"]);

                $info["description"] = __($info["description"], $folder);

                $info["description"] = preg_replace_callback("/<code>(.+)<\/code>/s",
                                                             function ($matches) {
                                                                 return "<code>".fix($matches[1])."</code>";
                                                             },
                                                             (string) $info['description']);
                $info["description"] = preg_replace_callback("/<pre>(.+)<\/pre>/s",
                                                             function ($matches) {
                                                                 return "<pre>".fix($matches[1])."</pre>";
                                                             },
                                                             $info["description"]);

                $info["author"]["link"] = !empty($info["author"]["url"]) ?
                                              '<a href="'.fix($info["author"]["url"]).'">'.fix($info["author"]["name"]).'</a>' :
                                              $info["author"]["name"] ;

                $category = (module_enabled($folder)) ? "enabled_modules" : "disabled_modules" ;
                $this->context[$category][$folder] = array("name" => $info["name"],
                                                           "version" => $info["version"],
                                                           "url" => $info["url"],
                                                           "description" => $info["description"],
                                                           "author" => $info["author"],
                                                           "help" => $info["help"],
                                                           "classes" => $classes[$folder],
                                                           'confirm' => !empty($info['confirm']),
                                                           "dependencies_needed" => $dependencies_needed);
            }

            foreach ($this->context["enabled_modules"] as $module => &$attrs)
                $attrs["classes"] = $classes[$module];

            foreach ($this->context["disabled_modules"] as $module => &$attrs)
                $attrs["classes"] = $classes[$module];

            $this->display("modules");
        }

        /**
         * Function: feathers
         * Feather enabling/disabling.
         */
        public function feathers() {
            if (!Visitor::current()->group->can("toggle_extensions"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to enable/disable feathers."));

            $config = Config::current();

            $this->context["enabled_feathers"] = $this->context["disabled_feathers"] = array();

            if (!$open = @opendir(FEATHERS_DIR))
                return Flash::warning(__("Could not read feathers directory."));

            while (($folder = readdir($open)) !== false) {
                if (!file_exists(FEATHERS_DIR."/".$folder."/".$folder.".php") or !file_exists(FEATHERS_DIR."/".$folder."/info.yaml"))
                    continue;

                if (file_exists(FEATHERS_DIR."/".$folder."/locale/".$config->locale.".mo"))
                    load_translator($folder, FEATHERS_DIR."/".$folder."/locale/".$config->locale.".mo");

                $info = YAML::load(FEATHERS_DIR."/".$folder."/info.yaml");

                fallback($info["name"], $folder);
                fallback($info["version"], "0");
                fallback($info["url"]);
                fallback($info["description"]);
                fallback($info["author"], array("name" => "", "url" => ""));
                fallback($info["help"]);

                $info["description"] = __($info["description"], $folder);

                $info["description"] = preg_replace_callback("/<code>(.+)<\/code>/s",
                                                             function ($matches) {
                                                                 return "<code>".fix($matches[1])."</code>";
                                                             },
                                                             (string) $info['description']);
                $info["description"] = preg_replace_callback("/<pre>(.+)<\/pre>/s",
                                                             function ($matches) {
                                                                 return "<pre>".fix($matches[1])."</pre>";
                                                             },
                                                             $info["description"]);

                $info["author"]["link"] = !empty($info["author"]["url"]) ?
                                              '<a href="'.fix($info["author"]["url"]).'">'.fix($info["author"]["name"]).'</a>' :
                                              $info["author"]["name"] ;

                $category = (feather_enabled($folder)) ? "enabled_feathers" : "disabled_feathers" ;
                $this->context[$category][$folder] = array("name" => $info["name"],
                                                           "version" => $info["version"],
                                                           "url" => $info["url"],
                                                           "description" => $info["description"],
                                                           "author" => $info["author"],
                                                           'help' => $info['help'],
                                                           'confirm' => !empty($info['confirm']));
            }

            $this->display("feathers");
        }

        /**
         * Function: themes
         * Theme switching/previewing.
         */
        public function themes() {
            if (!Visitor::current()->group->can("change_settings"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to change settings."));

            $config = Config::current();

            $this->context["preview"] = !empty($_SESSION['theme']) ? $_SESSION['theme'] : "" ;

            $this->context["themes"] = array();

            if (!$open = @opendir(THEMES_DIR))
                return Flash::warning(__("Could not read themes directory."));

            while (($folder = readdir($open)) !== false) {
                if (!file_exists(THEMES_DIR."/".$folder."/info.yaml"))
                    continue;

                if (file_exists(THEMES_DIR."/".$folder."/locale/".$config->locale.".mo"))
                    load_translator($folder, THEMES_DIR."/".$folder."/locale/".$config->locale.".mo");

                $info = YAML::load(THEMES_DIR."/".$folder."/info.yaml");

                fallback($info["name"], $folder);
                fallback($info["version"], "0");
                fallback($info["url"]);
                fallback($info["description"]);
                fallback($info["author"], array("name" => "", "url" => ""));

                $info["author"]["link"] = !empty($info["author"]["url"]) ?
                    '<a href="'.$info["author"]["url"].'">'.$info["author"]["name"].'</a>' :
                    $info["author"]["name"] ;

                $info["description"] = preg_replace_callback("/<code>(.+)<\/code>/s",
                                                             function ($matches) {
                                                                 return "<code>".fix($matches[1])."</code>";
                                                             },
                                                             (string) $info['description']);
                $info["description"] = preg_replace_callback("/<pre>(.+)<\/pre>/s",
                                                             function ($matches) {
                                                                 return "<pre>".fix($matches[1])."</pre>";
                                                             },
                                                             $info["description"]);

                $this->context["themes"][] = array("name" => $folder,
                                                   "screenshot" => (file_exists(THEMES_DIR."/".$folder."/screenshot.png") ?
                                                                        $config->chyrp_url."/themes/".$folder."/screenshot.png" :
                                                                        ""),
                                                   "info" => $info);
            }

            if (!$open = @opendir(ADMIN_THEMES_DIR))
                return Flash::warning(__("Could not read themes directory."));

            while (($folder = readdir($open)) !== false) {
                if (!file_exists(ADMIN_THEMES_DIR."/".$folder."/info.yaml"))
                    continue;

                if (file_exists(ADMIN_THEMES_DIR."/".$folder."/locale/".$config->locale.".mo"))
                    load_translator($folder, ADMIN_THEMES_DIR."/".$folder."/locale/".$config->locale.".mo");

                $info = YAML::load(ADMIN_THEMES_DIR."/".$folder."/info.yaml");

                fallback($info["name"], $folder);
                fallback($info["version"], "0");
                fallback($info["url"]);
                fallback($info["description"]);
                fallback($info["author"], array("name" => "", "url" => ""));

                $info["author"]["link"] = !empty($info["author"]["url"]) ?
                    '<a href="'.$info["author"]["url"].'">'.$info["author"]["name"].'</a>' :
                    $info["author"]["name"] ;
                $info["description"] = preg_replace_callback("/<code>(.+)<\/code>/s",
                                                    function ($matches) {
                                                        return "'<code>'.fix('\\1').'</code>'";
                                                    },
                                                    $info["description"]);
                $info["description"] = preg_replace_callback("/<pre>(.+)<\/pre>/s",
                                                    function ($matches) {
                                                        return "'<pre>'.fix('\\1').'</pre>'";
                                                    },
                                                    $info["description"]);

                $this->context["admin_themes"][] = array("name" => $folder,
                                                         "screenshot" => (file_exists(ADMIN_THEMES_DIR."/".$folder."/screenshot.png") ?
                                                         $config->chyrp_url."/admin/themes/".$folder."/screenshot.png" :
                                                         ""),
                                                         "info" => $info);
            }

            closedir($open);

            $this->display("themes");
        }

        /**
         * Function: enable
         * Enables a module or feather.
         */
        public function enable() {
            $config  = Config::current();
            $visitor = Visitor::current();

            $type = (isset($_GET['module'])) ? "module" : "feather" ;

            if (!$visitor->group->can("toggle_extensions"))
                if ($type == "module")
                    show_403(__("Access Denied"), __("You do not have sufficient privileges to enable/disable modules."));
                else
                    show_403(__("Access Denied"), __("You do not have sufficient privileges to enable/disable feathers."));

            if (!valid_key($_GET))
                show_403(__('Access Denied'), __('Invalid security key.'));

            if (!isset($_GET[$type]) or !is_string($_GET[$type]) or !preg_match('/^[a-z0-9_-]+$/i', $_GET[$type]) or !is_dir((($type == 'module') ? MODULES_DIR : FEATHERS_DIR).'/'.$_GET[$type]))
                error(__('Error'), __('No such extension.'), array(), 404);

            if ($type == "module" and module_enabled($_GET[$type]))
                Flash::warning(__("Module already enabled."), "/admin/?action=modules");

            if ($type == "feather" and feather_enabled($_GET[$type]))
                Flash::warning(__("Feather already enabled."), "/admin/?action=feathers");

            $enabled_array = ($type == "module") ? "enabled_modules" : "enabled_feathers" ;
            $folder        = ($type == "module") ? MODULES_DIR : FEATHERS_DIR ;

            require $folder."/".$_GET[$type]."/".$_GET[$type].".php";

            $class_name = camelize($_GET[$type]);

            if ($type == "module" and !is_subclass_of($class_name, "Modules"))
                Flash::warning(__("Item is not a module."), "/admin/?action=modules");

            if ($type == "feather" and !is_subclass_of($class_name, "Feathers"))
                Flash::warning(__("Item is not a feather."), "/admin/?action=feathers");

            if (method_exists($class_name, "__install"))
                call_user_func(array($class_name, "__install"));

            $new = $config->$enabled_array;
            array_push($new, $_GET[$type]);
            $config->set($enabled_array, $new);

            if (file_exists($folder."/".$_GET[$type]."/locale/".$config->locale.".mo"))
                load_translator($_GET[$type], $folder."/".$_GET[$type]."/locale/".$config->locale.".mo");

            $info = YAML::load($folder."/".$_GET[$type]."/info.yaml");
            fallback($info["uploader"], false);
            fallback($info["notifications"], array());

            foreach ($info["notifications"] as &$notification)
                $notification = __($notification, $_GET[$type]);

            if ($info["uploader"])
                if (!file_exists(MAIN_DIR.$config->uploads_path))
                    $info["notifications"][] = _f("Please create the <code>%s</code> directory at your Chyrp install's root and CHMOD it to 777.", array($config->uploads_path));
                elseif (!is_writable(MAIN_DIR.$config->uploads_path))
                    $info["notifications"][] = _f("Please CHMOD <code>%s</code> to 777.", array($config->uploads_path));

            foreach ($info["notifications"] as $message)
                Flash::message($message);

            if ($type == "module")
                Flash::notice(_f("&#8220;%s&#8221; module enabled.",
                                 array($info["name"])),
                              "/admin/?action=".pluralize($type));
            elseif ($type == "feather")
                Flash::notice(_f("&#8220;%s&#8221; feather enabled.",
                                 array($info["name"])),
                              "/admin/?action=".pluralize($type));
        }

        /**
         * Function: disable
         * Disables a module or feather. With "confirm" in the address, it first asks the question that the extension has
         * for this, if any. The answer is posted: "1" deletes its data, anything else keeps it.
         */
        public function disable() {
            $config  = Config::current();
            $visitor = Visitor::current();

            $type = (isset($_GET['module'])) ? "module" : "feather" ;

            if (!$visitor->group->can("toggle_extensions"))
                if ($type == "module")
                    show_403(__("Access Denied"), __("You do not have sufficient privileges to enable/disable modules."));
                else
                    show_403(__("Access Denied"), __("You do not have sufficient privileges to enable/disable feathers."));

            if (!isset($_GET[$type]) or !is_string($_GET[$type]) or !preg_match('/^[a-z0-9_-]+$/i', $_GET[$type]) or !is_dir((($type == 'module') ? MODULES_DIR : FEATHERS_DIR).'/'.$_GET[$type]))
                error(__('Error'), __('No such extension.'), array(), 404);

            if ($type == "module" and !module_enabled($_GET[$type]))
                Flash::warning(__("Module already disabled."), "/admin/?action=modules");

            if ($type == "feather" and !feather_enabled($_GET[$type]))
                Flash::warning(__("Feather already disabled."), "/admin/?action=feathers");

            $enabled_array = ($type == "module") ? "enabled_modules" : "enabled_feathers" ;
            $folder        = ($type == "module") ? MODULES_DIR : FEATHERS_DIR ;

            $info = YAML::load($folder."/".$_GET[$type]."/info.yaml");
            fallback($info['confirm'], '');

            if (!empty($info['confirm']) and isset($_GET['confirm']) and !isset($_POST['confirm']))
                return $this->display('disable', array('type' => $type,
                                                       'safename' => $_GET[$type],
                                                       'extension' => $info),
                                      __('Disable'));

            if (!valid_key(isset($_POST['confirm']) ? $_POST : $_GET))
                show_403(__('Access Denied'), __('Invalid security key.'));

            $class_name = camelize($_GET[$type]);
            if (method_exists($class_name, "__uninstall"))
                call_user_func(array($class_name, '__uninstall'), (!empty($info['confirm']) and @$_POST['confirm'] === '1'));

            $config->set(($type == "module" ? "enabled_modules" : "enabled_feathers"),
                         array_values(array_diff($config->$enabled_array, array($_GET[$type]))));

            if ($type == "module")
                Flash::notice(_f("&#8220;%s&#8221; module disabled.",
                                 array($info["name"])),
                              "/admin/?action=".pluralize($type));
            elseif ($type == "feather")
                Flash::notice(_f("&#8220;%s&#8221; feather disabled.",
                                 array($info["name"])),
                              "/admin/?action=".pluralize($type));
        }

        /**
         * Function: change_theme
         * Changes the theme.
         */
        public function change_theme() {
            if (!Visitor::current()->group->can("change_settings"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to change settings."));

            if (!valid_key($_GET))
                show_403(__('Access Denied'), __('Invalid security key.'));

            if (empty($_GET['theme']))
                error(__('No Theme Specified'), __('You did not specify a theme to switch to.'), array(), 400);

            if (!is_string($_GET['theme']) or !preg_match('/^[a-z0-9_-]+$/i', $_GET['theme']) or !is_dir(THEMES_DIR.'/'.$_GET['theme']))
                error(__('Error'), __('No such theme.'), array(), 404);

            $config = Config::current();
            $config->set("theme", $_GET['theme']);

            if (file_exists(THEMES_DIR."/".$_GET['theme']."/locale/".$config->locale.".mo"))
                load_translator($_GET['theme'], THEMES_DIR."/".$_GET['theme']."/locale/".$config->locale.".mo");

            $info = YAML::load(THEMES_DIR."/".$_GET['theme']."/info.yaml");
            fallback($info["notifications"], array());

            foreach ($info["notifications"] as &$notification)
                $notification = __($notification, $_GET['theme']);

            foreach ($info["notifications"] as $message)
                Flash::message($message);

            # Clear the caches made by the previous theme.
            foreach ((array) glob(INCLUDES_DIR."/caches/*.cache") as $cache)
                @unlink($cache);

            Flash::notice(_f("Theme changed to &#8220;%s&#8221;.", array($info["name"])), "/admin/?action=themes");
        }

        /**
         * Function: change_admin_theme
         * Changes the admin theme.
         */
        public function change_admin_theme() {
            if (!Visitor::current()->group->can("change_settings"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to change settings."));

            if (!valid_key($_GET))
                show_403(__('Access Denied'), __('Invalid security key.'));

            if (empty($_GET['theme']))
                error(__('No Theme Specified'), __('You did not specify a theme to switch to.'), array(), 400);

            if (!is_string($_GET['theme']) or !preg_match('/^[a-z0-9_-]+$/i', $_GET['theme']) or !is_dir(ADMIN_THEMES_DIR.'/'.$_GET['theme']))
                error(__('Error'), __('No such theme.'), array(), 404);

            $config = Config::current();
            $config->set("admin_theme", $_GET['theme']);

            if (file_exists(ADMIN_THEMES_DIR."/".$_GET['theme']."/locale/".$config->locale.".mo"))
                load_translator($_GET['theme'], ADMIN_THEMES_DIR."/".$_GET['theme']."/locale/".$config->locale.".mo");

            $info = YAML::load(ADMIN_THEMES_DIR."/".$_GET['theme']."/info.yaml");
            fallback($info["notifications"], array());

            foreach ($info["notifications"] as &$notification)
                $notification = __($notification, $_GET['theme']);

            foreach ($info["notifications"] as $message)
                Flash::message($message);

            # Clear the caches made by the previous theme.
            foreach (glob(INCLUDES_DIR."/caches/*.cache") as $cache)
                @unlink($cache);

            Flash::notice(_f("Admin theme changed to &#8220;%s&#8221;.", array($info["name"])), "/admin/?action=themes");
        }

        /**
         * Function: preview_theme
         * Previews the theme.
         */
        public function preview_theme() {
            if (!Visitor::current()->group->can("change_settings"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to preview themes."));

            if (!valid_key($_GET))
                show_403(__('Access Denied'), __('Invalid security key.'));

            if (empty($_GET['theme']))
                error(__('No Theme Specified'), __('You did not specify a theme to preview.'), array(), 400);

            if (!is_string($_GET['theme']) or !preg_match('/^[a-z0-9_-]+$/i', $_GET['theme']) or !is_dir(THEMES_DIR.'/'.$_GET['theme']))
                error(__('Error'), __('No such theme.'), array(), 404);

            $info = YAML::load(THEMES_DIR."/".$_GET['theme']."/info.yaml");

            # Clear the caches made by the previous theme.
            foreach (glob(INCLUDES_DIR."/caches/*.cache") as $cache)
                @unlink($cache);

            if (!empty($_SESSION['theme'])) {
                unset($_SESSION['theme']);
                Flash::notice(_f("Stopped previewing &#8220;%s&#8221;.", array($info["name"])), "/admin/?action=themes");
            } else {
                $_SESSION['theme'] = $_GET['theme'];
                Flash::notice(_f("Previewing theme &#8220;%s&#8221;. Press the theme's &#8220;Preview&#8221; button again to stop previewing.", array($info["name"])), "/");
            }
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
                return $this->display("general_settings", array("locales" => $locales,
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
                return $this->display('content_settings', array('groups' => Group::find(array('order' => 'id ASC'))));

            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            $config = Config::current();
            $set = array($config->set("posts_per_page", $_POST['posts_per_page']),
                         $config->set("feed_items", $_POST['feed_items']),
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
                return $this->display("user_settings", array("groups" => Group::find(array("order" => "id DESC"))));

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
                         $config->set("default_group", $_POST['default_group']),
                         $config->set("guest_group", $_POST['guest_group']));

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
                return $this->display("route_settings");

            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            $config = Config::current();
            $set = array($config->set("clean_urls", !empty($_POST['clean_urls'])),
                         $config->set("post_url", $_POST['post_url']));

            if (!in_array(false, $set))
                Flash::notice(__("Settings updated."), "/admin/?action=route_settings");
        }

        /**
         * Function: update
         * Chyrp Update.
         */
        public function update() {
            if (!Visitor::current()->group->can("change_settings"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to perform the update."));

            return $this->display('update', array('changelog' => Update::get_changelog()));
        }

        /**
         * Function: help
         * Sets the $title and $body for various help IDs.
         */
        public function help() {
            $help = Trigger::current()->call('help_'.$_GET['id']);
            list($title, $body) = is_array($help) ? $help : array(null, null);

            switch($_GET['id']) {
                case "filtering_results":
                    $title = __("Filtering Results");
                    $body = '<p>'.__('Search with words to find items that contain them, or narrow the list with <code>name:value</code> pairs. Pairs combine with each other and with words.')."</p>\n";
                    $body.= "<ul>\n\t<li>".__('<code>status:draft</code>, <code>feather:photo</code>: any column of the list works as a name.')."</li>\n";
                    $body.= "\t<li>".__('<code>author:me</code> or <code>author:</code> and a username.')."</li>\n";
                    $body.= "\t<li>".__('<code>year:2026 month:12</code>, <code>day:today</code> or <code>day:yesterday</code>: when it was added.')."</li>\n";
                    $body.= "\t<li>".__('<code>name:&quot;two words&quot;</code>: quote a value that has spaces.')."</li>\n</ul>";
                    break;
                case "slugs":
                    $title = __("Post Slugs");
                    $body = __("Post slugs are strings to use for the URL of a post. They are directly responsible for the <code>(url)</code> attribute in a post's clean URL, or the <code>/?action=view&amp;url=<strong>foo</strong></code> in a post's dirty URL. A post slug should not contain any special characters other than hyphens.");
                    break;
                case "trackbacks":
                    $title = __("Trackbacks");
                    $body = __("Trackbacks are special urls to posts from other blogs that your post is related to or references. The other blog will be notified of your post, and in some cases a comment will automatically be added to the post in question linking back to your post. It's basically a way to network between blogs via posts.");
                    break;
                case "alternate_urls":
                    $title = __("Alternate URL");
                    $body = "<p>".__("An alternate URL will allow you to keep Chyrp in its own directory, while having your site URLs point to someplace else. For example, you could have Chyrp in a <code>/chyrp</code> directory, and have your site at <code>/</code>. There are two requirements for this to work.")."</p>\n\n";
                    $body.= "<ol>\n\t<li>".__("Create an <code>index.php</code> file in your destination directory with the following in it:")."\n\n";
                    $body.= "<pre><code>&lt;?php
    require \"path/to/chyrp/index.php\";
?&gt;</code></pre>";
                    $body.= "</li>\n\t<li>".__("Move the .htaccess file from the original Chyrp directory, and change the <code>RewriteBase</code> line to reflect the new website location.")."</li>\n</ol>";
            }

            require "help.php";
        }

        /**
         * Function: subnav_context
         * Generates the context variables for the subnav.
         *
         * Parameters:
         *     $action - The current admin action.
         */
        public function subnav_context($action) {
            $trigger = Trigger::current();
            $visitor = Visitor::current();

            $this->context["subnav"] = array();
            $subnav =& $this->context["subnav"];

            $subnav["write"] = array();
            $pages = array("manage" => array());
            $sections = array();

            foreach (Config::current()->enabled_feathers as $index => $feather) {
                $info = YAML::load(FEATHERS_DIR."/".$feather."/info.yaml");
                $subnav["write"]["write_post&feather=".$feather] = array("title" => __($info["name"], $feather),
                                                                         'group' => 'posts',
                                                                         "show" => $visitor->group->can("add_draft", "add_post"),
                                                                         "attributes" => ' id="list_feathers['.$feather.']"',
                                                                         "selected" => (isset($_GET['feather']) and $_GET['feather'] == $feather) or
                                                                                       (!isset($_GET['feather']) and $action == "write_post" and !$index));
            }

            # Write navs
            $subnav["write"]["write_page"] = array("title" => __("Page"),
                                                   'group' => 'pages',
                                                   "show" => $visitor->group->can("add_page"));
            $trigger->filter($subnav["write"], array("admin_write_nav", "write_nav"));
            $pages["write"] = array_merge(array("write_post"), array_keys($subnav["write"]));;

            # Manage navs
            $subnav["manage"] = array("manage_posts"  => array("title" => __("Posts"),
                                                               'group' => 'content',
                                                               "show" => (Post::any_editable() or Post::any_deletable()),
                                                               "selected" => array("edit_post", "delete_post")),
                                      "manage_pages"  => array("title" => __("Pages"),
                                                               'group' => 'content',
                                                               "show" => ($visitor->group->can("edit_page", "delete_page")),
                                                               "selected" => array("edit_page", "delete_page")),
                                      "manage_users"  => array("title" => __("Users"),
                                                               'group' => 'people',
                                                               "show" => ($visitor->group->can("add_user",
                                                                                               "edit_user",
                                                                                               "delete_user")),
                                                               "selected" => array("edit_user", "delete_user", "new_user")),
                                      "manage_groups" => array("title" => __("Groups"),
                                                               'group' => 'people',
                                                               'tab_of' => 'manage_users',
                                                               "show" => ($visitor->group->can("add_group",
                                                                                               "edit_group",
                                                                                               "delete_group")),
                                                               "selected" => array("edit_group", "delete_group", "new_group")));
            $trigger->filter($subnav["manage"], "manage_nav");

            $data_navs = array('import' => array('title' => __('Import'),
                                                 'group' => 'data',
                                                 'show' => $visitor->group->can('change_settings')),
                               'export' => array('title' => __('Export'),
                                                 'group' => 'data',
                                                 'show' => $visitor->group->can('change_settings')));

            $subnav['manage'] = array_merge($subnav['manage'], $data_navs);

            $pages["manage"][] = "new_user";
            $pages["manage"][] = "new_group";
            foreach (array_keys($subnav["manage"]) as $manage)
                $pages["manage"] = array_merge($pages["manage"], array($manage,
                                                                       preg_replace_callback("/manage_(.+)/",
                                                                            function($m) {
                                                                                return "edit_".depluralize($m[1]);
                                                                            }, $manage),
                                                                       preg_replace_callback("/manage_(.+)/",
                                                                            function($m) {
                                                                                return "delete_".depluralize($m[1]);
                                                                            }, $manage)));

            # Settings navs
            $subnav["settings"] = array("general_settings" => array("title" => __("General"),
                                                                    'group' => 'site',
                                                                    "show" => $visitor->group->can("change_settings")),
                                        "content_settings" => array("title" => __("Content"),
                                                                    'group' => 'site',
                                                                    "show" => $visitor->group->can("change_settings")),
                                        "user_settings"    => array("title" => __("Users"),
                                                                    'group' => 'site',
                                                                    "show" => $visitor->group->can("change_settings")),
                                        "route_settings"   => array("title" => __("Routes"),
                                                                    'group' => 'site',
                                                                    "show" => $visitor->group->can("change_settings")));
            $trigger->filter($subnav["settings"], "settings_nav");

            $pages["settings"] = array_keys($subnav["settings"]);

            # Extend navs
            $subnav["extend"] = array("modules"  => array("title" => __("Modules"),
                                                          'group' => 'extensions',
                                                          'show' => $visitor->group->can('toggle_extensions'),
                                                          'selected' => isset($_GET['module']) ? array('disable') : array()),
                                      "feathers" => array("title" => __("Feathers"),
                                                          'group' => 'extensions',
                                                          'show' => $visitor->group->can('toggle_extensions'),
                                                          'selected' => isset($_GET['module']) ? array() : array('disable')),
                                      "themes"   => array("title" => __("Themes"),
                                                          'group' => 'extensions',
                                                          "show" => $visitor->group->can("toggle_extensions")));
            $trigger->filter($subnav["extend"], "extend_nav");
            $pages['extend'] = array_merge(array('disable'), array_keys($subnav['extend']));

            foreach (array_keys($subnav) as $main_nav)
                foreach ($trigger->filter($pages[$main_nav], $main_nav.'_nav_pages') as $extend) {
                    $subnav[$extend] =& $subnav[$main_nav];
                    $sections[$extend] = $main_nav;
                }

            foreach ($subnav as $main_nav => &$sub_nav)
                foreach ($sub_nav as &$nav)
                    $nav["show"] = (!isset($nav["show"]) or $nav["show"]);

            $trigger->filter($subnav, "admin_subnav");

            $this->menu_context($action, $sections[$action] ?? null);
        }

        /**
         * Function: admin_menu
         * Returns how the admin menu is shown: "row" (Manage as a row of tabs)
         * or "side" (every section grouped in a side column).
         */
        public static function admin_menu() {
            return (Config::current()->admin_menu == 'side') ? 'side' : 'row' ;
        }

        /**
         * Function: menu_context
         * Sorts the current section's menu into groups. With the tab row, items with a "tab_of" become tabs of
         * their page; the side column lists them as items of their own.
         *
         * Parameters:
         *     $action - The current admin action.
         *     $section - The main nav the action belongs to.
         */
        private function menu_context($action, $section) {
            $this->context['admin_menu'] = self::admin_menu();
            $this->context['menu_groups'] = array();
            $this->context['menu_tabs'] = array();
            $this->context['menu_current'] = '';
            $this->context['menu_section'] = '';
            $this->context['menu_label'] = '';

            if ($section != 'manage' and
                !(in_array($section, array('write', 'settings', 'extend')) and self::admin_menu() == 'side'))
                return;

            $navs = $this->context['subnav'][$section];

            foreach ($navs as $name => &$nav) {
                $selected = $nav['selected'] ?? array();
                $nav['current'] = ($name == $action or
                                   (is_bool($selected) ? $selected : in_array($action, (array) $selected)));
                $nav['waiting'] = max(0, (int) ($nav['waiting'] ?? 0));
                $nav['tabs'] = array();
            }

            unset($nav);

            foreach ($navs as $name => $nav) {
                $parent = $nav['tab_of'] ?? null;

                if (self::admin_menu() == 'side' or !$nav['show'] or !is_string($parent) or $parent == $name or
                    !isset($navs[$parent]) or !$navs[$parent]['show'] or isset($navs[$parent]['tab_of']))
                    continue;

                $navs[$parent]['tabs'][$name] = $nav;
                $navs[$name]['in_tabs'] = true;
            }

            foreach ($navs as $name => &$nav) {
                if (empty($nav['tabs']))
                    continue;

                $tabs = array($name => array('title' => $nav['title'], 'current' => $nav['current']));

                foreach ($nav['tabs'] as $tab_name => $tab) {
                    $tabs[$tab_name] = array('title' => $tab['title'], 'current' => $tab['current']);
                    $nav['waiting'] += $tab['waiting'];

                    if ($tab['current'])
                        $nav['current'] = true;
                }

                if ($nav['current'])
                    $this->context['menu_tabs'] = $tabs;
            }

            unset($nav);

            if ($section == 'write')
                $groups = array('posts'   => __('Posts'),
                                'pages'   => __('Pages'),
                                'modules' => __('Modules'));
            elseif ($section == 'settings')
                $groups = array('site'    => __('Site'),
                                'modules' => __('Modules'));
            elseif ($section == 'extend')
                $groups = array('extensions' => __('Extensions'),
                                'modules'    => __('Modules'));
            else
                $groups = array('content' => __('Content'),
                                'people'  => __('People'),
                                'modules' => __('Modules'),
                                'data'    => __('Data'));

            Trigger::current()->filter($groups, $section.'_nav_groups');

            if (!isset($groups['modules']))
                $groups['modules'] = __('Modules');

            $sorted = array();

            foreach ($groups as $group => $title)
                $sorted[$group] = array('name' => $group, 'title' => $title, 'items' => array());

            foreach ($navs as $name => $nav) {
                if (!$nav['show'] or !empty($nav['in_tabs']))
                    continue;

                $group = (isset($nav['group']) and is_string($nav['group']) and isset($sorted[$nav['group']])) ?
                    $nav['group'] :
                    'modules' ;

                $sorted[$group]['items'][$name] = $nav;

                if ($nav['current'])
                    $this->context['menu_current'] = $sorted[$group]['title'].' › '.$nav['title'];
            }

            $groups = array_values(array_filter($sorted, function($group) {
                return !empty($group['items']);
            }));

            $count = 0;

            foreach ($groups as $group)
                $count += count($group['items']);

            if ($section != 'manage' and $count < 2) {
                $this->context['menu_current'] = '';
                return;
            }

            $this->context['menu_groups'] = $groups;
            $this->context['menu_section'] = $section;
            $this->context['menu_label'] = $this->context['navigation'][$section]['title'] ?? '';
        }

        /**
         * Function: display
         * Renders the page.
         *
         * Parameters:
         *     $action - The template file to display, in (theme dir)/pages.
         *     $context - Context for the template.
         *     $title - The title for the page. Defaults to a camlelization of the action, e.g. foo_bar -> Foo Bar.
         */
        public function display($action, $context = array(), $title = "") {
            $this->displayed = true;

            fallback($title, camelize($action, true));

            $this->context = array_merge($context, $this->context);

            $trigger = Trigger::current();

            $trigger->filter($this->context, array("admin_context", "admin_context_".str_replace("/", "_", $action)));

            # Are there any extension-added pages?
            foreach (array("write" => array(),
                           'manage' => array('import', 'export'),
                           'settings' => array(),
                           'extend' => array('modules', 'feathers', 'themes', 'disable')) as $main_nav => $val) {
                $$main_nav = $val;
                $trigger->filter($$main_nav, $main_nav."_pages");
            }

            $visitor = Visitor::current();
            $route   = Route::current();

            $this->context["theme"]      = Theme::current();
            $this->context["flash"]      = Flash::current();
            $this->context["trigger"]    = $trigger;
            $this->context["title"]      = $title;
            $this->context["site"]       = Config::current();
            $this->context["visitor"]    = $visitor;
            $this->context["logged_in"]  = logged_in();
            $this->context["new_update"] = Update::check_update();
            $this->context["route"]      = $route;
            $this->context['hide_admin'] = isset($_COOKIE['hide_admin']);
            $this->context["now"]        = time();
            $this->context["version"]    = CHYRP_VERSION;
            $this->context["debug"]      = DEBUG;
            $this->context["feathers"]   = Feathers::$instances;
            $this->context["modules"]    = Modules::$instances;
            $this->context["admin_theme"] = $this->admin_theme;
            $this->context["theme_url"]  = Config::current()->chyrp_url."/admin/themes/".$this->admin_theme;
            $this->context["POST"]       = $_POST;
            $this->context["GET"]        = $_GET;

            $this->context["navigation"] = array();

            $show = array("write" => array($visitor->group->can("add_draft", "add_post", "add_page")),
                          "manage" => array($visitor->group->can("view_own_draft",
                                                                 "view_draft",
                                                                 "edit_own_draft",
                                                                 "edit_own_post",
                                                                 "edit_post",
                                                                 "delete_own_draft",
                                                                 "delete_own_post",
                                                                 "delete_post",
                                                                 "add_page",
                                                                 "edit_page",
                                                                 "delete_page",
                                                                 "add_user",
                                                                 "edit_user",
                                                                 "delete_user",
                                                                 "add_group",
                                                                 "edit_group",
                                                                 "delete_group")),
                          "settings" => array($visitor->group->can("change_settings")),
                          "extend" => array($visitor->group->can("toggle_extensions")));

            foreach ($show as $name => &$arr) {
                $arr[] = ($this->first_page($name) !== null);
                $trigger->filter($arr, $name."_nav_show");
            }

            $this->context["navigation"]["write"] = array("title" => __("Write"),
                                                          "show" => in_array(true, $show["write"]),
                                                          "selected" => (in_array($action, $write) or
                                                                        match_it("/^write_/", $action)));

            $this->context["navigation"]["manage"] = array("title" => __("Manage"),
                                                           "show" => in_array(true, $show["manage"]),
                                                           "selected" => (in_array($action, $manage) or
                                                                         match_it(array("/^manage_/",
                                                                                     "/^edit_/",
                                                                                     "/^delete_/",
                                                                                     "/^new_/"), $action)));

            $this->context["navigation"]["settings"] = array("title" => __("Settings"),
                                                             "show" => in_array(true, $show["settings"]),
                                                             "selected" => (in_array($action, $settings) or
                                                                           match_it("/_settings$/", $action)));

            $this->context["navigation"]["extend"] = array("title" => __("Extend"),
                                                           "show" => in_array(true, $show["extend"]),
                                                           "selected" => (in_array($action, $extend) or
                                                                         match_it(array("/_extend$/",
                                                                                     "/_editor$/"), $action)));

            $this->subnav_context($route->action);

            $trigger->filter($this->context["selected"], "nav_selected");

            $this->context["sql_debug"]  = SQL::current()->debug;

            $file = MAIN_DIR."/admin/themes/%s/pages/".$action.".twig";
            $template = file_exists(sprintf($file, $this->admin_theme)) ?
                sprintf($file, $this->admin_theme) :
                sprintf($file, "default");

            $config = Config::current();
            if (!file_exists($template)) {
                foreach (array(MODULES_DIR => $config->enabled_modules,
                               FEATHERS_DIR => $config->enabled_feathers) as $path => $try)
                    foreach ($try as $extension)
                        if (file_exists($path."/".$extension."/pages/admin/".$action.".twig"))
                            $template = $path."/".$extension."/pages/admin/".$action.".twig";

                if (!file_exists($template))
                    show_404();
            }

            # Try the theme first
            try {
                $this->theme->getTemplate($template)->display($this->context);
            } catch (Exception $t) {
                # Fallback to the default
                try {
                    $this->default->getTemplate($template)->display($this->context);
                } catch (Exception $e) {
                    $prettify = preg_replace("/([^:]+): (.+)/", "\\1: <code>\\2</code>", $e->getMessage());
                    $trace = debug_backtrace();
                    array_unshift($trace, exception_origin($e));
                    error(__("Error"), $prettify, $trace);
                }
            }
        }

        /**
         * Function: part
         * Returns a part of the admin, e.g. <AdminImport> for "Import", made once for the request.
         *
         * Parameters:
         *     $name - The part's name.
         */
        private function part($name) {
            $class = 'Admin'.$name;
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
