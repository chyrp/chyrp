<?php
    /**
     * Class: AdminExtend
     * Modules, feathers and themes, for <AdminController>.
     */
    class AdminExtend {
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
         * Function: sort_by_name
         * Sorts extensions by the name they're shown with. Folders that share a name are sorted by their own.
         *
         * Parameters:
         *     $list - The extensions: modules and feathers by their folder, or themes with their folder as "name".
         */
        private static function sort_by_name(&$list) {
            $names = array();
            foreach ($list as $key => $item) {
                $folder = isset($item['info']) ? $item['name'] : $key;
                $name = $item['info']['name'] ?? $item['name'];
                $names[$key] = array(is_scalar($name) ? mb_strtolower(__((string) $name, $folder)) : '', (string) $folder);
            }

            uksort($list, function ($a, $b) use ($names) {
                return strnatcasecmp($names[$a][0], $names[$b][0]) ?: strcmp($names[$a][1], $names[$b][1]);
            });
        }

        /**
         * Function: modules
         * Module enabling/disabling.
         */
        public function modules() {
            if (!Visitor::current()->group->can("toggle_extensions"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to enable/disable modules."));

            $config = Config::current();

            $this->admin->context['enabled_modules'] = $this->admin->context['disabled_modules'] = array();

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

                $info = extension_info(MODULES_DIR.'/'.$folder);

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
                $this->admin->context[$category][$folder] = array('name' => $info['name'],
                                                           "version" => $info["version"],
                                                           "url" => $info["url"],
                                                           "description" => $info["description"],
                                                           "author" => $info["author"],
                                                           "help" => $info["help"],
                                                           "classes" => $classes[$folder],
                                                           'confirm' => !empty($info['confirm']),
                                                           "dependencies_needed" => $dependencies_needed);
            }

            foreach ($this->admin->context['enabled_modules'] as $module => &$attrs)
                $attrs["classes"] = $classes[$module];

            foreach ($this->admin->context['disabled_modules'] as $module => &$attrs)
                $attrs["classes"] = $classes[$module];

            self::sort_by_name($this->admin->context['enabled_modules']);
            self::sort_by_name($this->admin->context['disabled_modules']);

            $this->admin->display('modules');
        }

        /**
         * Function: feathers
         * Feather enabling/disabling.
         */
        public function feathers() {
            if (!Visitor::current()->group->can("toggle_extensions"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to enable/disable feathers."));

            $config = Config::current();

            $this->admin->context['enabled_feathers'] = $this->admin->context['disabled_feathers'] = array();

            if (!$open = @opendir(FEATHERS_DIR))
                return Flash::warning(__("Could not read feathers directory."));

            while (($folder = readdir($open)) !== false) {
                if (!file_exists(FEATHERS_DIR."/".$folder."/".$folder.".php") or !file_exists(FEATHERS_DIR."/".$folder."/info.yaml"))
                    continue;

                if (file_exists(FEATHERS_DIR."/".$folder."/locale/".$config->locale.".mo"))
                    load_translator($folder, FEATHERS_DIR."/".$folder."/locale/".$config->locale.".mo");

                $info = extension_info(FEATHERS_DIR.'/'.$folder);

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
                $this->admin->context[$category][$folder] = array('name' => $info['name'],
                                                           "version" => $info["version"],
                                                           "url" => $info["url"],
                                                           "description" => $info["description"],
                                                           "author" => $info["author"],
                                                           'help' => $info['help'],
                                                           'confirm' => !empty($info['confirm']));
            }

            self::sort_by_name($this->admin->context['enabled_feathers']);
            self::sort_by_name($this->admin->context['disabled_feathers']);

            $this->admin->display('feathers');
        }

        /**
         * Function: themes
         * Theme switching/previewing.
         */
        public function themes() {
            if (!Visitor::current()->group->can("change_settings"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to change settings."));

            $config = Config::current();

            $this->admin->context['preview'] = !empty($_SESSION['theme']) ? $_SESSION['theme'] : '' ;

            $this->admin->context['themes'] = array();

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

                $this->admin->context['themes'][] = array('name' => $folder,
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

                $this->admin->context['admin_themes'][] = array('name' => $folder,
                                                         "screenshot" => (file_exists(ADMIN_THEMES_DIR."/".$folder."/screenshot.png") ?
                                                         $config->chyrp_url."/admin/themes/".$folder."/screenshot.png" :
                                                         ""),
                                                         "info" => $info);
            }

            closedir($open);

            self::sort_by_name($this->admin->context['themes']);
            self::sort_by_name($this->admin->context['admin_themes']);

            $this->admin->display('themes');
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

            if ($type == 'module' and $conflicts = module_conflicts($_GET[$type])) {
                if (file_exists($folder.'/'.$_GET[$type].'/locale/'.$config->locale.'.mo'))
                    load_translator($_GET[$type], $folder.'/'.$_GET[$type].'/locale/'.$config->locale.'.mo');

                $info = extension_info($folder.'/'.$_GET[$type]);
                Flash::warning(_f('%s wasn\'t enabled, because it conflicts with %s.', array(__($info['name'], $_GET[$type]), implode(', ', $conflicts))),
                               '/admin/?action=modules');
            }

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

            $info = extension_info($folder.'/'.$_GET[$type]);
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

            $info = extension_info($folder.'/'.$_GET[$type]);
            fallback($info['confirm'], '');

            if (!empty($info['confirm']) and isset($_GET['confirm']) and !isset($_POST['confirm']))
                return $this->admin->display('disable', array('type' => $type,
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
    }
