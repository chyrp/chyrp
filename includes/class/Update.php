<?php
    /**
     * Class: Update
     * Tells administrators when a new Chyrp release is out, using GitHub's
     * releases API. Upgrading itself is done by hand (see README → Upgrading):
     * Chyrp never downloads or replaces its own code.
     */
    class Update {
        const API = 'https://api.github.com/repos/chyrp/chyrp/releases/latest';
        const RELEASES = 'https://github.com/chyrp/chyrp/releases';
        const UPGRADING = 'https://github.com/chyrp/chyrp#upgrading';

        /**
         * Function: latest
         * Fetches the latest published release from GitHub.
         *
         * Returns:
         *     The decoded release (tag_name, html_url, body, assets, …), or null.
         *
         * The "update_latest" filter can give the release instead of GitHub,
         * or false for no answer.
         */
        public static function latest() {
            $release = null;
            Trigger::current()->filter($release, 'update_latest');

            if (isset($release))
                return (is_array($release) and !empty($release['tag_name'])) ? $release : null;

            $headers = array('Accept: application/vnd.github+json',
                             'User-Agent: Chyrp/'.CHYRP_VERSION.' (+'.Config::current()->chyrp_url.')');

            if (function_exists('curl_init')) {
                $curl = curl_init(self::API);
                curl_setopt_array($curl, array(CURLOPT_RETURNTRANSFER => true,
                                               CURLOPT_HTTPHEADER => $headers,
                                               CURLOPT_CONNECTTIMEOUT => 3,
                                               CURLOPT_TIMEOUT => 5));
                $body = curl_exec($curl);
                $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
                curl_close($curl);
            } else {
                $context = stream_context_create(array('http' => array('header' => implode("\r\n", $headers),
                                                                       'timeout' => 5,
                                                                       'ignore_errors' => true)));
                $body = @file_get_contents(self::API, false, $context);
                $status = ($body === false) ? 0 : 200;
            }

            if ($status != 200 or !is_string($body))
                return null;

            $release = json_decode($body, true);
            return (is_array($release) and !empty($release['tag_name'])) ? $release : null;
        }

        /**
         * Function: version
         * The version number of a release ("v2.6.1" → "2.6.1").
         *
         * Parameters:
         *     $release - The decoded release, as returned by <latest>.
         */
        public static function version($release) {
            return ltrim($release['tag_name'], 'vV');
        }

        /**
         * Function: check_update
         * Returns a notice for the admin when a newer release exists, or false.
         * Asks GitHub at most once a day and remembers the answer.
         */
        public static function check_update() {
            $config = Config::current();

            if (!$config->check_updates or !Visitor::current()->group->can('change_settings'))
                return false;

            if (time() - (int) $config->check_updates_last >= 86400) {
                $release = self::latest();
                $config->set('check_updates_last', time());
                if ($release)
                    $config->set('check_updates_version', self::version($release));
            }

            return self::notice(isset($config->check_updates_version) ? $config->check_updates_version : null);
        }

        /**
         * Function: notice
         * The admin notice for an available version, or false if it isn't newer.
         *
         * Parameters:
         *     $available - The latest released version, e.g. "2.6.1" (or null).
         *     $current - The installed version (default: CHYRP_VERSION).
         */
        public static function notice($available, $current = null) {
            $current = isset($current) ? $current : CHYRP_VERSION;

            if (empty($available) or version_compare($current, $available, '>='))
                return false;

            return _f("<p class='message'>Chyrp v%s is available, you have v%s. <a href='?action=update'>Learn More</a></p>",
                      array(fix($available), fix($current)));
        }

        /**
         * Function: get_changelog
         * The Update page: the latest release's notes and how to upgrade.
         */
        public static function get_changelog() {
            $release = self::latest();

            if (!$release)
                return '<h2>'.__("Couldn't reach GitHub").'</h2>'.
                       '<p>'._f('You can check for new versions on the <a href="%s">releases page</a>.', array(self::RELEASES)).'</p>';

            $config = Config::current();
            $config->set('check_updates_last', time());
            $config->set('check_updates_version', self::version($release));

            return self::release_html($release);
        }

        /**
         * Function: release_html
         * The Update page's content for a release from GitHub's API.
         *
         * Parameters:
         *     $release - The decoded release (tag_name, html_url, body, assets).
         *     $current - The installed version (default: CHYRP_VERSION).
         */
        public static function release_html($release, $current = null) {
            $current = isset($current) ? $current : CHYRP_VERSION;
            $version = self::version($release);

            if (version_compare($current, $version, '>='))
                return '<h2>'.__('Chyrp is up to date!').'</h2>'.
                       '<p>'._f('You have v%s, the latest release.', array(fix($current))).'</p>';

            $download = $release['html_url'];
            foreach ((array) @$release['assets'] as $asset)
                if (preg_match('/^chyrp-.*\.zip$/', $asset['name']))
                    $download = $asset['browser_download_url'];

            # Release notes are Markdown; show them without any HTML, and leave
            # out the folded list of commits.
            $notes = preg_replace('/<details>.*?<\/details>/s', '', (string) $release['body']);
            $parser = new \Michelf\MarkdownExtra();
            $parser->no_markup = true;
            $parser->no_entities = true;

            $return = '<h2>'._f('Chyrp v%s is available', array(fix($version))).'</h2>';
            $return.= '<p>'._f('You have v%s.', array(fix($current))).'</p>';
            $return.= $parser->transform($notes);
            $return.= '<p class="buttons">';
            $return.= '<a href="'.fix($download, true).'" class="button yay">'._f('Download v%s', array(fix($version))).'</a> ';
            $return.= '<a href="'.fix($release['html_url'], true).'" class="button">'.__('Release page').'</a>';
            $return.= '</p>';
            $return.= '<p>'._f("To upgrade, back up your site, replace Chyrp's files with the new ones (keep <code>includes/config.yaml.php</code> and <code>uploads/</code>), then open <code>upgrade.php</code>. <a href=\"%s\">Full instructions</a>.", array(self::UPGRADING)).'</p>';

            return $return;
        }
    }
