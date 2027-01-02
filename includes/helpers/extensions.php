<?php
    /**
     * File: Helpers: Extensions
     * Modules, feathers and avatars.
     */

    /**
     * Function: module_enabled
     * Returns whether the given module is enabled or not.
     *
     * Parameters:
     *     $name - The folder name of the module.
     *
     * Returns:
     *     Whether or not the requested module is enabled.
     */
    function module_enabled($name) {
        $config = Config::current();
        return in_array($name, $config->enabled_modules);
    }

    /**
     * Function: feather_enabled
     * Returns whether the given feather is enabled or not.
     *
     * Parameters:
     *     $name - The folder name of the feather.
     *
     * Returns:
     *     Whether or not the requested feather is enabled.
     */
    function feather_enabled($name) {
        $config = Config::current();
        return in_array($name, $config->enabled_feathers);
    }

    /**
     * Function: cancel_module
     * Temporarily removes a module from $config->enabled_modules.
     *
     * Parameters:
     *     $target - Module name to disable.
     */
     function cancel_module($target) {
        $this_disabled = array();

        if (isset(Modules::$instances[$target]))
            Modules::$instances[$target]->cancelled = true;

        $config = Config::current();
        foreach ($config->enabled_modules as $module)
            if ($module != $target)
                $this_disabled[] = $module;

        return $config->enabled_modules = $this_disabled;
    }

    /**
     * Function: extension_info
     * Reads the info.yaml of a module or feather. YAML takes "description: Two parts: one, two" as a list, so
     * a field that has to be text is left out if it isn't, and an extension without a name gets its folder's.
     *
     * Parameters:
     *     $path - The path of the extension's folder.
     *
     * Returns:
     *     The values in the file, by their key.
     */
    function extension_info($path) {
        $info = (array) YAML::load($path.'/info.yaml');

        foreach (array('name', 'version', 'url', 'description', 'help') as $field)
            if (isset($info[$field]) and !is_scalar($info[$field]))
                unset($info[$field]);

        fallback($info['name'], basename($path));

        return $info;
    }

    /**
     * Function: module_conflicts
     * Finds the enabled modules that conflict with another one. It's enough if one of the two lists the other.
     *
     * Parameters:
     *     $name - The folder name of the module.
     *
     * Returns:
     *     The names of the enabled modules it conflicts with, by their folder.
     */
    function module_conflicts($name) {
        $info = extension_info(MODULES_DIR.'/'.$name);
        $listed = (array) ($info['conflicts'] ?? array());

        $conflicts = array();
        foreach (Config::current()->enabled_modules as $module) {
            $info = extension_info(MODULES_DIR.'/'.$module);
            if (in_array($module, $listed, true) or in_array($name, (array) ($info['conflicts'] ?? array()), true))
                $conflicts[$module] = __($info['name'], $module);
        }

        return $conflicts;
    }

    /**
     * Function: init_extensions
     * Initialize all Modules and Feathers.
     */
    function init_extensions() {
        $config = Config::current();

        # Instantiate all Modules.
        foreach ($config->enabled_modules as $index => $module) {
            if (!file_exists(MODULES_DIR."/".$module."/".$module.".php")) {
                unset($config->enabled_modules[$index]);
                continue;
            }

            if (file_exists(MODULES_DIR."/".$module."/locale/".$config->locale.".mo"))
                load_translator($module, MODULES_DIR."/".$module."/locale/".$config->locale.".mo");

            require MODULES_DIR."/".$module."/".$module.".php";

            $camelized = camelize($module);
            if (!class_exists($camelized))
                continue;

            Modules::$instances[$module] = new $camelized;
            Modules::$instances[$module]->safename = $module;

            foreach (YAML::load(MODULES_DIR."/".$module."/info.yaml") as $key => $val)
                Modules::$instances[$module]->$key = (is_string($val)) ? __($val, $module) : $val ;
        }

        # Instantiate all Feathers.
        foreach ($config->enabled_feathers as $index => $feather) {
            if (!file_exists(FEATHERS_DIR."/".$feather."/".$feather.".php")) {
                unset($config->enabled_feathers[$index]);
                continue;
            }

            if (file_exists(FEATHERS_DIR."/".$feather."/locale/".$config->locale.".mo"))
                load_translator($feather, FEATHERS_DIR."/".$feather."/locale/".$config->locale.".mo");

            require FEATHERS_DIR."/".$feather."/".$feather.".php";

            $camelized = camelize($feather);
            if (!class_exists($camelized))
                continue;

            Feathers::$instances[$feather] = new $camelized;
            Feathers::$instances[$feather]->safename = $feather;

            foreach (YAML::load(FEATHERS_DIR."/".$feather."/info.yaml") as $key => $val)
                Feathers::$instances[$feather]->$key = (is_string($val)) ? __($val, $feather) : $val ;
        }

        # Initialize all modules.
        foreach (Feathers::$instances as $feather)
            if (method_exists($feather, "__init"))
                $feather->__init();

        foreach (Modules::$instances as $module)
            if (method_exists($module, "__init"))
                $module->__init();
    }

    /**
     * Function: get_gravatar
     * Get either a Gravatar URL or complete image tag for a specified email address.
     *
     * Parameters:
     *     $email - The email address
     *     $s - Size in pixels, defaults to 80px [ 1 - 512 ]
     *     $d - Default imageset to use [ 404 | mp | identicon | monsterid | wavatar | retro | robohash | blank ], or empty for Gravatar's own
     *     $r - Maximum rating (inclusive) [ g | pg | r | x ]
     *     $img - True to return a complete IMG tag False for just the URL
     *     $atts - Optional, additional key/value attributes to include in the IMG tag
     *
     * Returns:
     *     String containing either just a URL or a complete image tag
     *
     * Source:
     *     http://gravatar.com/site/implement/images/php/
     */
    function get_gravatar($email, $s = 80, $d = 'mp', $r = 'g', $img = false, $atts = array()) {
        $url = 'https://www.gravatar.com/avatar/'.md5(strtolower(trim($email))).'?s='.(int) $s.
               ($d === '' ? '' : '&amp;d='.urlencode($d)).'&amp;r='.urlencode($r);

        if (!$img)
            return $url;

        $tag = '<img src="'.$url.'"';
        foreach ($atts as $key => $val)
            $tag.= ' '.$key.'="'.fix($val, true).'"';

        return $tag.' />';
    }
