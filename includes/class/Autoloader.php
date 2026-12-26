<?php
    /**
     * Class: Autoloader
     * Loads Chyrp's own classes when they're first used. Code that asks whether a class has been
     * used yet passes false to class_exists(), so that asking doesn't load it.
     */
    class Autoloader {
        # Array: $classes
        # Class name => its file, relative to includes/.
        static $classes = array('AdminController' => 'controller/Admin.php',
                                'AdminExport'     => 'controller/admin/Export.php',
                                'AdminExtend'     => 'controller/admin/Extend.php',
                                'AdminGroups'     => 'controller/admin/Groups.php',
                                'AdminImport'     => 'controller/admin/Import.php',
                                'AdminPages'      => 'controller/admin/Pages.php',
                                'AdminPosts'      => 'controller/admin/Posts.php',
                                'AdminSettings'   => 'controller/admin/Settings.php',
                                'AdminUsers'      => 'controller/admin/Users.php',
                                'Captcha'         => 'class/Captcha.php',
                                'Config'          => 'class/Config.php',
                                'Feather'         => 'class/Feather.php',
                                'Feathers'        => 'class/Feathers.php',
                                'Flash'           => 'class/Flash.php',
                                'GhostImport'     => 'class/GhostImport.php',
                                'Group'           => 'model/Group.php',
                                'Listing'         => 'class/Listing.php',
                                'MainAccount'     => 'controller/main/Account.php',
                                'MainBrowse'      => 'controller/main/Browse.php',
                                'MainController'  => 'controller/Main.php',
                                'Markup'          => 'class/Markup.php',
                                'Model'           => 'class/Model.php',
                                'Modules'         => 'class/Modules.php',
                                'Page'            => 'model/Page.php',
                                'Paginator'       => 'class/Paginator.php',
                                'PasswordHash'    => 'lib/PasswordHash.php',
                                'Post'            => 'model/Post.php',
                                'Route'           => 'class/Route.php',
                                'Session'         => 'class/Session.php',
                                'Sorting'         => 'class/Sorting.php',
                                'SQL'             => 'class/SQL.php',
                                'Theme'           => 'class/Theme.php',
                                'Translation'     => 'class/Translation.php',
                                'Trigger'         => 'class/Trigger.php',
                                'TumblrImport'    => 'class/TumblrImport.php',
                                'Update'          => 'class/Update.php',
                                'User'            => 'model/User.php',
                                'Visitor'         => 'model/Visitor.php',
                                'WordPressImport' => 'class/WordPressImport.php',
                                'XMLRPC'          => 'class/XMLRPC.php',
                                'YAML'            => 'lib/YAML.php',
                                'Zip'             => 'class/Zip.php');

        /**
         * Function: load
         * Requires the file of a class in <$classes>. Other classes are left to the next autoloader.
         *
         * Parameters:
         *     $class - The name of the class.
         */
        public static function load($class) {
            static $files = null;
            $files ??= array_change_key_case(self::$classes);
            $class = strtolower((string) $class);

            if (isset($files[$class]))
                require_once INCLUDES_DIR.'/'.$files[$class];
        }
    }
