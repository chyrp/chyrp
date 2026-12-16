<?php
    if (!defined("INCLUDES_DIR")) define("INCLUDES_DIR", __DIR__);

    /**
     * Class: Config
     * Holds all the configuration variables for the entire site, as well as Module settings.
     */
    #[\AllowDynamicProperties]
    class Config {
        # Variable: $yaml
        # Holds all of the YAML settings as a $key => $val array.
        private $yaml = array();

        # Constant: PROTECTION
        # The first line of the settings file, which keeps visitors from reading it.
        const PROTECTION = "<?php header(\"Status: 403\"); exit(\"Access denied.\"); ?>\n";

        /**
         * Function: __construct
         * Loads the configuration YAML file.
         */
        private function __construct() {
            if (!file_exists(INCLUDES_DIR."/config.yaml.php"))
                return;

            $yaml = self::parse(file_get_contents(INCLUDES_DIR.'/config.yaml.php'));
            if (!$yaml)
                unreadable_config();

            $this->yaml = $yaml;

            $arrays = array("enabled_modules", "enabled_feathers", "routes");
            foreach ($this->yaml as $setting => $value)
                if (in_array($setting, $arrays) and empty($value))
                    $this->$setting = array();
                elseif (!is_int($setting))
                    $this->$setting = $value;

            fallback($this->url, $this->chyrp_url);
        }

        /**
         * Function: set
         * Adds or replaces a configuration setting with the given value.
         *
         * Parameters:
         *     $setting - The setting name.
         *     $value - The value.
         *     $overwrite - If the setting exists and is the same value, should it be overwritten?
         */
        public function set($setting, $value, $overwrite = true) {
            if (isset($this->$setting) and $this->$setting == $value and !$overwrite)
                return false;

            # Add the setting
            $this->yaml[$setting] = $this->$setting = $value;

            if (class_exists("Trigger"))
                Trigger::current()->call("change_setting", $setting, $value, $overwrite);

            if (!$this->save($setting, $value)) {
                Flash::warning(_f("Could not set \"<code>%s</code>\" configuration setting because <code>%s</code> is not writable.",
                                  array($setting, "/includes/config.yaml.php")));
                return false;
            } else
                return true;
        }

        /**
         * Function: remove
         * Removes a configuration setting.
         *
         * Parameters:
         *     $setting - The name of the setting to remove.
         */
        public function remove($setting) {
            $this->save($setting);
        }

        /**
         * Function: parse
         * Returns the settings in the contents of the settings file, or false if they can't be read.
         *
         * Parameters:
         *     $contents - The contents of the file.
         */
        private static function parse($contents) {
            try {
                $yaml = YAML::loadString(str_replace(self::PROTECTION, '', (string) $contents));
            } catch (Throwable $e) {
                return false;
            }

            if (!is_array($yaml) or (empty($yaml['url']) and empty($yaml['chyrp_url'])))
                return false;

            # Backwards-compatibility:
            # Chyrp 2.12 and earlier removed backslashes from settings when reading them.
            if (empty($yaml['exact_settings']))
                foreach ($yaml as $setting => $value)
                    if (is_string($value))
                        $yaml[$setting] = stripslashes($value);

            $yaml['exact_settings'] = true;
            return $yaml;
        }

        /**
         * Function: save
         * Writes one setting to the settings file, and keeps what other requests have saved since this one began.
         *
         * Parameters:
         *     $setting - The name of the setting.
         *     $value - The value. If it's left out, the setting is removed.
         *
         * Returns:
         *     @true@ or @false@
         */
        private function save($setting, $value = null) {
            $path = INCLUDES_DIR.'/config.yaml.php';
            $file = self::lock($path);

            if ($file and $yaml = self::parse(stream_get_contents($file)))
                $this->yaml = $yaml;

            if (func_num_args() > 1)
                $this->yaml[$setting] = $value;
            else
                unset($this->yaml[$setting]);

            $this->yaml['exact_settings'] = true;

            $contents = self::PROTECTION.YAML::dump($this->yaml);

            if (!$file)
                return (bool) @file_put_contents($path, $contents);

            if (!$saved = self::replace($path, $contents)) {
                rewind($file);
                $saved = (fwrite($file, $contents) === strlen($contents) and ftruncate($file, strlen($contents)) and fflush($file));
            }

            fclose($file);
            return $saved;
        }

        /**
         * Function: lock
         * Opens the settings file and waits until no other request is saving it. Where files can't be locked, it's only opened.
         *
         * Parameters:
         *     $path - The path of the file.
         *
         * Returns:
         *     The open file, or @false@ if it doesn't exist or can't be written to.
         */
        private static function lock($path) {
            for ($try = 0; $try < 100; $try++) {
                if (!$file = @fopen($path, 'r+b'))
                    return false;

                if (!@flock($file, LOCK_EX))
                    return $file;

                # Another request may have replaced the file in the meantime.
                clearstatcache();
                $opened = fstat($file);
                $current = @stat($path);
                if ($current and $opened['ino'] === $current['ino'] and $opened['dev'] === $current['dev'])
                    return $file;

                fclose($file);
            }

            return false;
        }

        /**
         * Function: replace
         * Replaces the settings file in one step, so that nobody reads half of it. The file keeps its place, owner and permissions.
         *
         * Parameters:
         *     $path - The path of the file.
         *     $contents - The new contents.
         *
         * Returns:
         *     @false@ if that isn't possible here. The file is unchanged then.
         */
        private static function replace($path, $contents) {
            $path = realpath($path);
            $old = $path ? stat($path) : false;
            if (!$old or $old['nlink'] > 1 or DIRECTORY_SEPARATOR != '/' or !is_writable(dirname($path)))
                return false;

            $temporary = dirname($path).'/config.'.bin2hex(random_bytes(8)).'.yaml.php';
            $umask = umask(0077);
            $file = @fopen($temporary, 'xb');
            umask($umask);
            if (!$file)
                return false;

            $written = (fwrite($file, $contents) === strlen($contents) and fflush($file));
            fclose($file);

            clearstatcache();
            $new = stat($temporary);
            if ($new['uid'] !== $old['uid'])
                @chown($temporary, $old['uid']);
            if ($new['gid'] !== $old['gid'])
                @chgrp($temporary, $old['gid']);
            @chmod($temporary, $old['mode'] & 07777);

            clearstatcache();
            $new = stat($temporary);
            if ($written and $new['uid'] === $old['uid'] and $new['gid'] === $old['gid'] and
                $new['mode'] === $old['mode'] and @rename($temporary, $path))
                return true;

            @unlink($temporary);
            return false;
        }

        /**
         * Function: current
         * Returns a singleton reference to the current configuration.
         */
        public static function & current() {
            static $instance = null;
            $instance = (empty($instance)) ? new self() : $instance ;
            return $instance;
        }
    }
