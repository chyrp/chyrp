<?php
    class ThemeEditor extends Modules {
        # Array: $extensions
        # The types of files that can be edited.
        private static $extensions = array('css', 'js', 'php', 'pot', 'twig', 'yaml');

        public function extend_nav($navs) {
            if (Visitor::current()->group->can("toggle_extensions"))
                $navs["theme_editor"] = array("title" => __("Theme Editor", "theme_editor"));

            return $navs;
        }

        public function admin_head() {
            $config = Config::current();
            if (Route::current()->action != "theme_editor")
                return;
?>
        <link rel="stylesheet" href="<?php echo asset_url($config->chyrp_url.'/modules/theme_editor/lib/style.css'); ?>" type="text/css" media="screen" />
        <script src="<?php echo asset_url($config->chyrp_url.'/modules/theme_editor/lib/codemirror/editor.min.js'); ?>" type="text/javascript" charset="utf-8"></script>
<?php
        }

        public function admin_theme_editor($admin) {
            if (!Visitor::current()->group->can("change_settings"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to change settings."));
            if (empty($_POST))
                return $admin->display("theme_editor", array("editor" => self::admin_context($admin->context)), __("Theme Editor", "theme_editor"));

            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            if (isset($_POST['folder']) and $_POST['folder'] !== basename(THEME_DIR))
                error(__('Error'), __('Another theme has been enabled since you opened this file, so it wasn\'t saved.', 'theme_editor'));

            $path = self::path($_POST['cur_file'] ?? null);
            $current = $path ? file_get_contents($path) : '' ;
            $content = filter_input(INPUT_POST, 'newcontent');
            if (!$path or !self::is_utf8($current) or !is_string($content))
                error(__('Error'), __("This file can't be edited here.", 'theme_editor'));

            $content = str_replace("\r\n", "\n", $content);
            if (strpos($current, "\r\n") !== false)
                $content = str_replace("\n", "\r\n", $content);

            if (file_put_contents($path, $content) === false)
                error(__('Error'), __("The file couldn't be saved.", 'theme_editor'));

            Flash::notice(__('File Updated'), '/admin/?action=theme_editor&file='.urlencode($_POST['cur_file']));
        }

        /**
         * Function: path
         * Returns the full path of a file in the theme's folder, or false if it's elsewhere or of another type.
         *
         * Parameters:
         *     $file - The path of the file from the theme's folder.
         */
        private static function path($file) {
            if (!is_string($file) or strpos($file, "\0") !== false)
                return false;

            $theme = realpath(THEME_DIR);
            $path = @realpath(THEME_DIR.'/'.$file);

            if (!$theme or !$path or strpos($path, $theme.DIRECTORY_SEPARATOR) !== 0 or !is_file($path))
                return false;

            return in_array(pathinfo($path, PATHINFO_EXTENSION), self::$extensions) ? $path : false ;
        }

        /**
         * Function: files
         * Returns an HTML list of the files in one of the theme's folders that can be edited. Its folders come first.
         *
         * Parameters:
         *     $current - The path of the file that's being edited, from the theme's folder, with a slash before it.
         *     $folder - The path of the folder to list, in the same form. Empty for the theme's folder itself.
         *     $parents - The full paths of the folders around it.
         */
        private static function files($current, $folder = '', $parents = array()) {
            $theme = realpath(THEME_DIR);
            $real = @realpath(THEME_DIR.$folder);

            if (!$theme or !$real or in_array($real, $parents, true) or
                strpos($real.DIRECTORY_SEPARATOR, $theme.DIRECTORY_SEPARATOR) !== 0)
                return '';

            $names = @scandir($real) ?: array();
            natcasesort($names);
            $parents[] = $real;
            $folders = $files = '';

            foreach (array_diff($names, array('.', '..')) as $name) {
                $path = $folder.'/'.$name;
                $text = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'utf-8');

                if (@is_dir(THEME_DIR.$path)) {
                    $list = self::files($current, $path, $parents);
                    $open = (strpos($current, $path.'/') === 0) ? ' open' : '' ;

                    if ($list !== '')
                        $folders.= '<li><details'.$open.'><summary>'.$text.'</summary>'.$list.'</details></li>';
                } elseif (self::path($path)) {
                    $link = '?action=theme_editor&amp;file='.str_replace('%2F', '/', rawurlencode($path));
                    $active = ($path === $current) ? ' class="active" aria-current="page"' : '' ;
                    $files.= '<li><a href="'.$link.'"'.$active.'>'.$text.'</a></li>';
                }
            }

            return ($folders.$files !== '') ? '<ul>'.$folders.$files.'</ul>' : '' ;
        }

        private static function is_utf8($text) {
            return (bool) preg_match('//u', $text);
        }

        static function admin_context($context) {
            $file = $_GET['file'] ?? 'info.yaml';
            $path = self::path($file);

            $context['editor']['folder'] = basename(THEME_DIR);
            $context['editor']['list_all'] = self::files($path ? '/'.ltrim($file, '/') : '');

            if ($path) {
                $context['editor']['file_name'] = ltrim($file, '/');
                $content = file_get_contents($path);

                if (self::is_utf8($content)) {
                    $context['editor']['editable'] = true;
                    $context['editor']['file_content'] = $content;
                } else
                    $context['editor']['not_utf8'] = true;
            }

            return $context;
        }
    }

