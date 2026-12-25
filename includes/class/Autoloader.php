<?php
    /**
     * Class: Autoloader
     * Loads Chyrp's own classes that nothing needs before they're used, when they're first used.
     * Classes that are checked for with class_exists() before they may be loaded, or whose files
     * do more than declare a class, are required by common.php instead.
     */
    class Autoloader {
        # Array: $classes
        # Class name => its file, relative to includes/.
        static $classes = array('AdminExport'     => 'controller/admin/Export.php',
                                'AdminExtend'     => 'controller/admin/Extend.php',
                                'AdminGroups'     => 'controller/admin/Groups.php',
                                'AdminImport'     => 'controller/admin/Import.php',
                                'AdminPages'      => 'controller/admin/Pages.php',
                                'AdminPosts'      => 'controller/admin/Posts.php',
                                'AdminSettings'   => 'controller/admin/Settings.php',
                                'AdminUsers'      => 'controller/admin/Users.php',
                                'Captcha'         => 'class/Captcha.php',
                                'Feather'         => 'class/Feather.php',
                                'Listing'         => 'class/Listing.php',
                                'Markup'          => 'class/Markup.php',
                                'Paginator'       => 'class/Paginator.php',
                                'Sorting'         => 'class/Sorting.php',
                                'Update'          => 'class/Update.php',
                                'WordPressImport' => 'class/WordPressImport.php',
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
