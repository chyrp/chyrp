<?php
    /**
     * Class: AdminImport
     * Importing content from other systems, for <AdminController>.
     */
    class AdminImport {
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
         * Function: import
         * Importing content from other systems.
         */
        public function import() {
            if (!Visitor::current()->group->can('change_settings'))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to import content."));

            $source = $_GET['source'] ?? '';
            $sources = array('chyrp', 'wordpress', 'ghost', 'tumblr', 'textpattern', 'movabletype');

            if (!is_string($source) or !in_array($source, $sources, true))
                $source = '';

            $formats = array();
            foreach (array('link' => __('Link'), 'quote' => __('Quote'), 'video' => __('Video'), 'photo' => __('Photo')) as $feather => $name)
                if (feather_enabled($feather))
                    $formats[] = $name;

            $this->admin->display('import',
                           array('import_from' => $source,
                                 'flash_inline' => ($source !== ''),
                                 'wordpress_formats' => empty($formats) ? '' :
                                                        _f('%s posts keep their type; other posts become Text posts.', array(list_notate($formats))),
                                 'import_extra' => trim((string) Trigger::current()->call('import_choose'))));
        }

        /**
         * Function: import_chyrp
         * Chyrp importing.
         */
        public function import_chyrp() {
            $config  = Config::current();
            $visitor = Visitor::current();
            $trigger = Trigger::current();

            self::check_import();

            $back = '/admin/?action=import&source=chyrp#import-chyrp';
            $parts = array('groups.yaml' => 'groups_file', 'users.yaml' => 'users_file', 'posts.atom' => 'posts_file', 'pages.atom' => 'pages_file');
            $limit = ini_parse_quantity((string) ini_get('upload_max_filesize'));
            $files = array();

            foreach (array_merge(array_values($parts), array('zip_file')) as $field)
                if (in_array($_FILES[$field]['error'] ?? null, array(UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE), true))
                    Flash::warning(_f('A file is larger than %s, the most this server accepts.', array(ini_get('upload_max_filesize'))), $back);

            foreach ($parts as $name => $field)
                if (isset($_FILES[$field]['error']) and $_FILES[$field]['error'] == 0)
                    $files[$name] = (string) file_get_contents($_FILES[$field]['tmp_name']);

            if (isset($_FILES['zip_file']['error']) and $_FILES['zip_file']['error'] == 0) {
                if (!empty($files))
                    Flash::warning(__('Choose the .zip file or the separate files, not both.'), $back);

                try {
                    $files = Zip::read(file_get_contents($_FILES['zip_file']['tmp_name']),
                                       array_keys($parts),
                                       ($limit > 0) ? $limit : 64 * 1048576);
                } catch (RuntimeException $e) {
                    Flash::warning($e->getMessage(), $back);
                }

                if (empty($files))
                    Flash::warning(__('The .zip file holds none of the files that Export makes.'), $back);
            }

            if (empty($files))
                Flash::warning(__('Choose at least one file to import.'), $back);

            if (isset($files['posts.atom']))
                if (!$posts = simplexml_load_string($files['posts.atom']) or $posts->generator != 'Chyrp')
                    Flash::warning(__('Chyrp Posts export file is invalid.'), $back);

            if (isset($files['pages.atom']))
                if (!$pages = simplexml_load_string($files['pages.atom']) or $pages->generator != 'Chyrp')
                    Flash::warning(__('Chyrp Pages export file is invalid.'), $back);

            if (isset($files['groups.yaml'])) {
                $groups = self::import_yaml($files['groups.yaml']);
                if (!is_array($groups) or !is_array($groups['groups'] ?? null))
                    Flash::warning(__('Chyrp Groups export file is invalid.'), $back);
            }

            if (isset($files['users.yaml']))
                if (!is_array($users = self::import_yaml($files['users.yaml'])))
                    Flash::warning(__('Chyrp Users export file is invalid.'), $back);

            raise_memory_limit('20M');

            $sql = SQL::current();

            function media_url_scan(&$value) {
                $config = Config::current();

                $regexp_url = preg_quote($_POST['media_url'], "/");
                if (preg_match_all("/{$regexp_url}([^\.\!,\?;\"\'<>\(\)\[\]\{\}\s\t ]+)\.([a-zA-Z0-9]+)/", $value, $media))
                    foreach ($media[0] as $matched_url) {
                        if ($filename = upload_from_url($matched_url))
                            $value = str_replace($matched_url, $config->url.$config->uploads_path.$filename, $value);
                    }
            }

            $imported = array('groups.yaml' => 0, 'users.yaml' => 0, 'posts.atom' => 0, 'pages.atom' => 0);

            if (isset($files['groups.yaml'])) {
                $is_permission = function($id) { return (bool) preg_match('/^[a-z0-9_]+$/iD', (string) $id); };

                foreach ($groups['groups'] as $name => $permissions)
                    if (!$sql->count('groups', array('name' => $name))) {
                        $trigger->call('import_chyrp_group', Group::add($name, array_filter((array) $permissions, $is_permission)));
                        $imported['groups.yaml']++;
                    }

                foreach ((array) ($groups['permissions'] ?? array()) as $id => $name)
                    if ($is_permission($id) and !$sql->count('permissions', array('id' => $id)))
                        $sql->insert('permissions', array('id' => $id, 'name' => strip_tags((string) $name)));
            }

            if (isset($files['users.yaml'])) {
                foreach ($users as $login => $user) {
                    $group_id = $sql->select("groups", "id", array("name" => $user["group"]), "id DESC")->fetchColumn();

                    $group = ($group_id) ? $group_id : $config->default_group ;
                    fallback($user['bio'], '');

                    if (!User::login_used($login)) {
                        $user = User::add($login,
                                          $user['password'],
                                          (User::email_used($user['email']) ? '' : $user['email']),
                                          $user['full_name'],
                                          $user['bio'],
                                          $user['website'],
                                          isset($user['avatar']) ? $user['avatar'] : null,
                                          isset($user['approved']) ? (bool) $user['approved'] : true,
                                          $group,
                                          $user['joined_at'],
                                          false);
                        $imported['users.yaml']++;
                    }

                    $trigger->call("import_chyrp_user", $user);
                }
            }

            if (isset($files['posts.atom']))
                foreach ($posts->entry as $entry) {
                    $chyrp = $entry->children("http://chyrp.net/export/1.0/");

                    $author = User::named($entry->author->children('http://chyrp.net/export/1.0/')->login);
                    $user_id = $author ? $author->id : false ;

                    $data = xml2arr($entry->content);
                    $data["imported_from"] = "chyrp";

                    if (!empty($_POST['media_url']))
                        array_walk_recursive($data, "media_url_scan");

                    $post = Post::add($data,
                                      $chyrp->clean,
                                      Post::check_url($chyrp->url),
                                      $chyrp->feather,
                                      ($user_id ? $user_id : $visitor->id),
                                      (bool) (int) $chyrp->pinned,
                                      $chyrp->status,
                                      datetime($entry->published),
                                      ((string) $entry->updated == (string) $entry->published) ?
                                          null :
                                          datetime($entry->updated),
                                      "",
                                      false);

                    $trigger->call("import_chyrp_post", $entry, $post);
                    $imported['posts.atom']++;
                }

            if (isset($files['pages.atom'])) {
                $waiting = array();
                foreach ($pages->entry as $entry) {
                    $attr = $entry->attributes('http://chyrp.net/export/1.0/');
                    $waiting[] = array($entry, max(0, (int) $attr->id), (int) $attr->parent_id);
                }

                $in_file = array_flip(array_filter(array_column($waiting, 1)));
                $added = array();

                while (!empty($waiting)) {
                    $ready = array_filter($waiting, fn($item) => !isset($in_file[$item[2]]) or isset($added[$item[2]]));

                    if (empty($ready))
                        $ready = array_slice($waiting, 0, 1, true);

                    foreach ($ready as $key => list($entry, $id, $parent_id)) {
                        $chyrp = $entry->children('http://chyrp.net/export/1.0/');

                        $author = User::named($entry->author->children('http://chyrp.net/export/1.0/')->login);
                        $user_id = $author ? $author->id : false ;

                        $page = Page::add($entry->title,
                                          $entry->content,
                                          ($user_id ? $user_id : $visitor->id),
                                          $added[$parent_id] ?? 0,
                                          (bool) (int) $chyrp->public,
                                          (bool) (int) $chyrp->show_in_list,
                                          $chyrp->list_order,
                                          $chyrp->clean,
                                          Page::check_url($chyrp->url),
                                          datetime($entry->published),
                                          ((string) $entry->updated == (string) $entry->published) ? null : datetime($entry->updated));

                        if ($id > 0)
                            $added[$id] = $page->id;

                        unset($waiting[$key]);

                        $trigger->call('import_chyrp_page', $entry, $page);
                        $imported['pages.atom']++;
                    }
                }
            }

            $counts = array();
            foreach (array('groups.yaml' => _p('%d group', '%d groups', $imported['groups.yaml']),
                           'users.yaml' => _p('%d user', '%d users', $imported['users.yaml']),
                           'posts.atom' => _p('%d post', '%d posts', $imported['posts.atom']),
                           'pages.atom' => _p('%d page', '%d pages', $imported['pages.atom'])) as $name => $count)
                if (isset($files[$name]))
                    $counts[] = sprintf($count, $imported[$name]);

            Flash::notice(_f('Imported %s from Chyrp.', array(list_notate($counts))), $back);
        }

        /**
         * Function: check_import
         * Stops an import that the visitor may not run, that sent no form, or whose form has no valid security key.
         */
        private static function check_import() {
            if (!Visitor::current()->group->can('change_settings'))
                show_403(__('Access Denied'), __('You do not have sufficient privileges to import content.'));

            if (empty($_POST))
                redirect('/admin/?action=import');

            if (!valid_key($_POST))
                show_403(__('Access Denied'), __('Invalid security key.'));
        }

        /**
         * Function: import_yaml
         * Reads an exported YAML file, or returns false if it isn't YAML.
         *
         * Parameters:
         *     $yaml - The file's content.
         */
        private static function import_yaml($yaml) {
            try {
                return (trim($yaml) === '') ? false : YAML::loadString($yaml);
            } catch (Throwable $e) {
                return false;
            }
        }

        /**
         * Function: imported_status
         * Returns the status for an imported post, which is a draft if the other site's status isn't known.
         *
         * Parameters:
         *     $statuses - The other site's statuses and Chyrp's.
         *     $status - The post's status on the other site.
         *     $password - The password that the other site asks readers for, if any.
         */
        private static function imported_status($statuses, $status, $password = '') {
            $status = $statuses[(string) $status] ?? 'draft';

            return ($status == 'public' and trim((string) $password) !== '') ? 'private' : $status ;
        }

        /**
         * Function: is_importer
         * Whether an imported author is the person doing the import. An empty field matches nothing.
         *
         * Parameters:
         *     $author - The author, with the fields of a row from MovableType's mt_author.
         *     $visitor - The person doing the import.
         */
        private static function is_importer($author, $visitor) {
            $pairs = array(array($author['author_name'],     $visitor->login),
                           array($author['author_nickname'], $visitor->login),
                           array($author['author_nickname'], $visitor->full_name),
                           array($author['author_url'],      $visitor->website),
                           array($author['author_email'],    $visitor->email));

            foreach ($pairs as list($theirs, $mine))
                if ((string) $theirs !== '' and $theirs == $mine)
                    return true;

            return false;
        }

        /**
         * Function: free_login
         * Returns a login that no user has: the given one or, if it's taken, the same with a number.
         *
         * Parameters:
         *     $login - The login of an imported author.
         */
        private static function free_login($login) {
            $free = $login;

            for ($number = 2; User::login_used($free); $number++)
                $free = $login.'-'.$number;

            return $free;
        }

        /**
         * Function: import_wordpress
         * WordPress importing.
         */
        public function import_wordpress() {
            self::check_import();

            $config = Config::current();

            if (!in_array("text", $config->enabled_feathers))
                error(__("Missing Feather"), __("Importing from WordPress requires the Text feather to be installed and enabled."));

            raise_memory_limit('20M');

            $trigger = Trigger::current();

            if (!isset($_FILES['xml_file']['error']) or $_FILES['xml_file']['error'] != 0)
                Flash::warning(__('Choose a WordPress export file.'), '/admin/?action=import&source=wordpress#import-wordpress');

            $stupid_xml = file_get_contents($_FILES['xml_file']['tmp_name']);
            $sane_xml = $stupid_xml;

            # Exports from old versions of WordPress have comments without CDATA.
            if (strpos($sane_xml, '<wp:comment_content><![CDATA[') === false)
                $sane_xml = str_replace(array('<wp:comment_content>', '</wp:comment_content>'),
                                        array('<wp:comment_content><![CDATA[', ']]></wp:comment_content>'),
                                        $sane_xml);

            $sane_xml = str_replace(array("xmlns:excerpt=\"http://wordpress.org/excerpt/1.0/\"",
                                          "xmlns:excerpt=\"http://wordpress.org/export/1.1/excerpt/\""),
                                    "xmlns:excerpt=\"http://wordpress.org/export/1.2/excerpt/\"",
                                    $sane_xml);
            $sane_xml = str_replace(array("xmlns:wp=\"http://wordpress.org/export/1.0/\"",
                                          "xmlns:wp=\"http://wordpress.org/export/1.1/\""),
                                    "xmlns:wp=\"http://wordpress.org/export/1.2/\"",
                                    $sane_xml);

            if (!substr_count($sane_xml, "xmlns:excerpt"))
                $sane_xml = preg_replace("/xmlns:content=\"([^\"]+)\"(\s+)/m",
                                         "xmlns:content=\"\\1\"\\2xmlns:excerpt=\"http://wordpress.org/export/1.2/excerpt/\"\\2",
                                         $sane_xml);

            $fix_amps_count = 1;
            while ($fix_amps_count)
                $sane_xml = preg_replace("/<wp:meta_value>(.+)&(?!amp;)(.+)<\/wp:meta_value>/m",
                                         "<wp:meta_value>\\1&amp;\\2</wp:meta_value>",
                                         $sane_xml, -1, $fix_amps_count);

            # Remove null (x00) characters
            $sane_xml = str_replace("", "", $sane_xml);

            $xml = simplexml_load_string($sane_xml, "SimpleXMLElement", LIBXML_NOCDATA);

            if (!$xml or !(substr_count($xml->channel->generator, "wordpress.org") || substr_count($xml->channel->generator, "wordpress.com")))
                Flash::warning(__("File does not seem to be a valid WordPress export file, or could not be parsed. Please check your PHP error log."),
                               '/admin/?action=import&source=wordpress#import-wordpress');

            foreach ($xml->channel->item as $item) {
                $wordpress = $item->children("http://wordpress.org/export/1.2/");
                $content   = $item->children("http://purl.org/rss/1.0/modules/content/");
                $contentencoded = $content->encoded;
                if ($wordpress->post_type == "attachment" ||
                    $wordpress->status == "attachment" ||
                    $item->title == "zz_placeholder"
                ) {
                    continue;
                }

                $media = array();
                $regexp_url = preg_quote($_POST['media_url'], "/");
                if (!empty($_POST['media_url']) &&
                    preg_match_all(
                        "/{$regexp_url}([^\.\!,\?;\"\'<>\(\)\[\]\{\}\s\t ]+)\.([a-zA-Z0-9]+)/",
                        $contentencoded,
                        $media
                    )
                ) {
                    $media_uris = array_unique($media[0]);
                    foreach ($media_uris as $matched_url) {
                        if ($filename = upload_from_url($matched_url))
                            $contentencoded = str_replace($matched_url, $config->url.$config->uploads_path.$filename, $contentencoded);
                    }
                }

                $clean = (isset($wordpress->post_name) && $wordpress->post_name != '') ? $wordpress->post_name : sanitize($item->title) ;

                $pinned = (isset($wordpress->is_sticky)) ? $wordpress->is_sticky : 0 ;

                $status = self::imported_status(array('publish' => 'public',
                                                      'private' => 'private',
                                                      'static'  => 'public',
                                                      'object'  => 'public',
                                                      'inherit' => 'public'),
                                                $wordpress->status,
                                                $wordpress->post_password);

                if (empty($wordpress->post_type) or $wordpress->post_type == "post") {
                    $data = array(
                                "content" => array(
                                                "title" => trim($item->title),
                                                "body" => trim($contentencoded),
                                                "imported_from" => "wordpress"
                                             ),
                                "feather" => "text"
                            );

                    $wp_post_format = null;
                    if (isset($item->category)) {
                        foreach ($item->category as $category) {
                            if (!empty($category) and
                                isset($category->attributes()->domain) and
                                (substr_count($category->attributes()->domain, "post_format") > 0) and
                                isset($category->attributes()->nicename)
                               ) {
                                $wp_post_format = (string) $category->attributes()->nicename;
                                break;
                            }
                        }
                    }

                    if ($wp_post_format) {
                        $format = str_replace('post-format-', '', $wp_post_format);
                        $trigger->filter($data, 'import_wordpress_post_'.$format, $item);
                        $data = WordPressImport::post($data, $format);
                    }

                    $post = Post::add($data["content"],
                                      $clean,
                                      Post::check_url($clean),
                                      $data["feather"],
                                      null,
                                      $pinned,
                                      $status,
                                      (string) ($wordpress->post_date == "0000-00-00 00:00:00" ? datetime() : $wordpress->post_date),
                                      null,
                                      "",
                                      false);

                    $trigger->call("import_wordpress_post", $item, $post);
                } elseif ($wordpress->post_type == "page") {
                    $page = Page::add(trim($item->title),
                                      trim($content->encoded),
                                      null,
                                      0,
                                      ($status == 'public'),
                                      false,
                                      0,
                                      $clean,
                                      Page::check_url($clean),
                                      (string) ($wordpress->post_date == "0000-00-00 00:00:00" ? datetime() : $wordpress->post_date));

                    $trigger->call("import_wordpress_page", $item, $page);
                }
            }

            Flash::notice(__('WordPress content successfully imported!'), '/admin/?action=import&source=wordpress#import-wordpress');
        }

        /**
         * Function: import_ghost
         * Ghost importing.
         */
        public function import_ghost() {
            self::check_import();

            $visitor = Visitor::current();
            $trigger = Trigger::current();
            $back = '/admin/?action=import&source=ghost#import-ghost';

            if (!feather_enabled('text'))
                error(__('Missing Feather'), __('Importing from Ghost requires the Text feather to be installed and enabled.'));

            if (in_array($_FILES['json_file']['error'] ?? null, array(UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE), true))
                Flash::warning(_f('A file is larger than %s, the most this server accepts.', array(ini_get('upload_max_filesize'))), $back);

            if (!isset($_FILES['json_file']['error']) or $_FILES['json_file']['error'] != 0)
                Flash::warning(__('Choose a Ghost export file.'), $back);

            raise_memory_limit('20M');
            set_time_limit(3600);

            $export = GhostImport::read(file_get_contents($_FILES['json_file']['tmp_name']));

            if ($export === false)
                Flash::warning(__('This file is not a Ghost export. In Ghost, export your content from Import/Export in the settings.'), $back);

            $address = is_string($_POST['ghost_url'] ?? null) ? trim($_POST['ghost_url']) : '' ;

            if ($address !== '' and web_address($address) === '')
                Flash::warning(__('The old address must be a web address, like https://example.com.'), $back);

            if ($address === '' and GhostImport::needs_address($export))
                Flash::warning(__('Ghost left its own address out of this export. Fill in the old address.'), $back);

            $address = ($address === '') ? '' : web_address($address);
            $authors = array();
            $imported = array('posts' => 0, 'pages' => 0);

            foreach (GhostImport::entries($export, $address) as $entry) {
                $user = self::ghost_author($entry['author'], $visitor, $authors);
                $created_at = datetime($entry['created_at']);
                $updated_at = isset($entry['updated_at']) ? datetime($entry['updated_at']) : null ;

                if ($entry['type'] == 'page') {
                    $page = Page::add($entry['title'],
                                      $entry['body'],
                                      $user,
                                      0,
                                      $entry['public'],
                                      false,
                                      0,
                                      $entry['clean'],
                                      Page::check_url($entry['clean']),
                                      $created_at,
                                      $updated_at);

                    $trigger->call('import_ghost_page', $entry['item'], $page, $export);
                    $imported['pages']++;
                } else {
                    $post = Post::add(array('title' => $entry['title'],
                                            'body' => $entry['body'],
                                            'imported_from' => 'ghost'),
                                      $entry['clean'],
                                      Post::check_url($entry['clean']),
                                      'text',
                                      $user,
                                      (int) $entry['pinned'],
                                      $entry['status'],
                                      $created_at,
                                      $updated_at,
                                      '',
                                      false);

                    $trigger->call('import_ghost_post', $entry['item'], $post, $export);
                    $imported['posts']++;
                }
            }

            Flash::notice(_f('Imported %s from Ghost.',
                             array(list_notate(array(sprintf(_p('%d post', '%d posts', $imported['posts']), $imported['posts']),
                                                     sprintf(_p('%d page', '%d pages', $imported['pages']), $imported['pages']))))),
                          $back);
        }

        /**
         * Function: ghost_author
         * Returns the user for a Ghost author: the person doing the import if it is them, the user with the same
         * e-mail address, or a new user in the default group.
         *
         * Parameters:
         *     $author - The author, from <GhostImport.entries>, or null.
         *     $visitor - The person doing the import.
         *     &$authors - The users found so far, by Ghost's IDs.
         */
        private static function ghost_author($author, $visitor, &$authors) {
            if (!isset($author))
                return $visitor;

            if (isset($authors[$author['id']]))
                return $authors[$author['id']];

            $row = array('author_name'     => $author['login'],
                         'author_nickname' => $author['full_name'],
                         'author_url'      => $author['website'],
                         'author_email'    => $author['email']);

            if (self::is_importer($row, $visitor))
                return $authors[$author['id']] = $visitor;

            if (User::email_used($author['email']))
                return $authors[$author['id']] = new User(null, array('where' => array('LOWER(email)' => strtolower($author['email']))));

            return $authors[$author['id']] = User::add(self::free_login(($author['login'] === '') ? 'ghost' : $author['login']),
                                                       User::hashPassword(random(32)),
                                                       $author['email'],
                                                       $author['full_name'],
                                                       $author['bio'],
                                                       $author['website'],
                                                       null,
                                                       true,
                                                       Config::current()->default_group,
                                                       isset($author['joined_at']) ? datetime($author['joined_at']) : null,
                                                       false);
        }

        /**
         * Function: import_tumblr
         * Tumblr importing.
         */
        public function import_tumblr() {
            self::check_import();

            $config = Config::current();
            if (!in_array("text", $config->enabled_feathers) or
                !in_array("video", $config->enabled_feathers) or
                !in_array("audio", $config->enabled_feathers) or
                !in_array("chat", $config->enabled_feathers) or
                !in_array("photo", $config->enabled_feathers) or
                !in_array("quote", $config->enabled_feathers) or
                !in_array("link", $config->enabled_feathers))
                error(__("Missing Feather"), __("Importing from Tumblr requires the Text, Video, Audio, Chat, Photo, Quote, and Link feathers to be installed and enabled."));

            raise_memory_limit('20M');

            if (!parse_url($_POST['tumblr_url'], PHP_URL_SCHEME))
                $_POST['tumblr_url'] = "http://".$_POST['tumblr_url'];

            set_time_limit(3600);
            $url = rtrim($_POST['tumblr_url'], "/")."/api/read?num=50";
            $api = preg_replace('/<(\/?)([a-z]+)\-([a-z]+)/', '<\\1\\2_\\3', get_public_remote($url));
            $api = preg_replace("/ ([a-z]+)\-([a-z]+)=/", " \\1_\\2=", $api);
            $xml = simplexml_load_string($api);

            if (!isset($xml->tumblelog))
                Flash::warning(__('Content could not be retrieved from the given URL.'),
                                  '/admin/?action=import&source=tumblr#import-tumblr');

            $already_in = $posts = array();
            foreach ($xml->posts->post as $post) {
                $posts[] = $post;
                $already_in[] = $post->attributes()->id;
            }

            while ($xml->posts->attributes()->total > count($posts)) {
                set_time_limit(3600);
                $api = preg_replace('/<(\/?)([a-z]+)\-([a-z]+)/', '<\\1\\2_\\3', get_public_remote($url.'&start='.count($posts)));
                $api = preg_replace("/ ([a-z]+)\-([a-z]+)=/", " \\1_\\2=", $api);
                $xml = simplexml_load_string($api, "SimpleXMLElement", LIBXML_NOCDATA);
                foreach ($xml->posts->post as $post)
                    if (!in_array($post->attributes()->id, $already_in)) {
                        $posts[] = $post;
                        $already_in[] = $post->attributes()->id;
                    }
            }

            function reverse($a, $b) {
                if (empty($a) or empty($b)) return 0;
                return (strtotime($a->attributes()->date) < strtotime($b->attributes()->date)) ? -1 : 1 ;
            }

            set_time_limit(3600);
            usort($posts, "reverse");

            foreach ($posts as $key => $post) {
                set_time_limit(3600);
                if ($post->attributes()->type == "audio")
                    break; # Can't import Audio posts since Tumblr has the files locked in to Amazon.

                $translate_types = array("regular" => "text", "conversation" => "chat");

                $clean = "";
                switch($post->attributes()->type) {
                    case "regular":
                        $title = fallback($post->regular_title);
                        $values = array("title" => $title,
                                        "body" => $post->regular_body);
                        $clean = sanitize($title);
                        break;
                    case "video":
                        $values = array("embed" => $post->video_player,
                                        "caption" => fallback($post->video_caption));
                        break;
                    case "conversation":
                        $title = fallback($post->conversation_title);

                        $lines = array();
                        foreach ($post->conversation_line as $line)
                            $lines[] = $line->attributes()->label." ".$line;

                        $values = array("title" => $title,
                                        "dialogue" => implode("\n", $lines));
                        $clean = sanitize($title);
                        break;
                    case "photo":
                        if ($filename = upload_from_url((string) $post->photo_url[0]))
                            $values = array('filename' => $filename,
                                            'caption' => fallback($post->photo_caption));
                        else {
                            $translate_types['photo'] = 'text';
                            $link = fix((string) $post->photo_url[0], true);
                            $values = array('title' => '',
                                            'body' => (preg_match('~^https?://~i', $link) ? '<p><a href="'.$link.'">'.$link.'</a></p>' : '').
                                                      fallback($post->photo_caption));
                        }
                        break;
                    case "quote":
                        $values = array("quote" => $post->quote_text,
                                        "source" => preg_replace("/^&mdash; /", "",
                                                                 fallback($post->quote_source)));
                        break;
                    case "link":
                        $name = fallback($post->link_text);
                        $values = array("name" => $name,
                                        "source" => $post->link_url,
                                        "description" => fallback($post->link_description));
                        $clean = sanitize($name);
                        break;
                }

                $values["imported_from"] = "tumblr";

                $new_post = Post::add($values,
                                      $clean,
                                      Post::check_url($clean),
                                      fallback($translate_types[(string) $post->attributes()->type], (string) $post->attributes()->type),
                                      null,
                                      null,
                                      "public",
                                      datetime((int) $post->attributes()->unix_timestamp),
                                      null,
                                      "",
                                      false);

                Trigger::current()->call("import_tumble", $post, $new_post);
            }

            Flash::notice(__('Tumblr content successfully imported!'), '/admin/?action=import&source=tumblr#import-tumblr');
        }

        /**
         * Function: import_textpattern
         * TextPattern importing.
         */
        public function import_textpattern() {
            $config  = Config::current();
            $trigger = Trigger::current();

            self::check_import();

            foreach (array('host', 'username', 'password', 'database', 'prefix') as $field)
                if (!is_string($_POST[$field] ?? null))
                    $_POST[$field] = '';

            try {
                $mysqli = @new mysqli($_POST['host'], $_POST['username'], $_POST['password'], $_POST['database']);
            } catch (mysqli_sql_exception $error) {
                $mysqli = null;
            }

            if (!isset($mysqli) or $mysqli->connect_errno)
                Flash::warning(__('Could not connect to the specified TextPattern database.'), '/admin/?action=import&source=textpattern#import-textpattern');

            $mysqli->query("SET NAMES 'utf8mb4'");

            $prefix = $mysqli->real_escape_string($_POST['prefix']);
            $result = $mysqli->query("SELECT * FROM {$prefix}textpattern ORDER BY ID ASC") or error(__("Database Error"), $mysqli->error);

            $posts = array();
            while ($post = $result->fetch_assoc())
                $posts[$post["ID"]] = $post;

            foreach ($posts as $post) {
                $regexp_url = preg_quote($_POST['media_url'], "/");
                if (!empty($_POST['media_url']) and
                    preg_match_all("/{$regexp_url}([^\.\!,\?;\"\'<>\(\)\[\]\{\}\s\t ]+)\.([a-zA-Z0-9]+)/",
                                   $post["Body"],
                                   $media))
                    foreach ($media[0] as $matched_url) {
                        if ($filename = upload_from_url($matched_url))
                            $post['Body'] = str_replace($matched_url, $config->url.$config->uploads_path.$filename, $post['Body']);
                    }

                $status_translate = array(1 => "draft",
                                          2 => "private",
                                          3 => "draft",
                                          4 => "public",
                                          5 => "public");

                $clean = fallback($post["url_title"], sanitize($post["Title"]));

                $new_post = Post::add(array("title" => $post["Title"],
                                            "body" => $post["Body"],
                                            "imported_from" => "textpattern"),
                                      $clean,
                                      Post::check_url($clean),
                                      "text",
                                      null,
                                      ($post["Status"] == "5"),
                                      self::imported_status($status_translate, $post['Status']),
                                      $post["Posted"],
                                      null,
                                      "",
                                      false);

                $trigger->call('import_textpattern_post', $post, $new_post, $mysqli);
            }

            $mysqli->close();

            Flash::notice(__('TextPattern content successfully imported!'), '/admin/?action=import&source=textpattern#import-textpattern');
        }

        /**
         * Function: import_movabletype
         * MovableType importing.
         */
        public function import_movabletype() {
            $config = Config::current();
            $visitor = Visitor::current();
            $trigger = Trigger::current();

            self::check_import();

            foreach (array('host', 'username', 'password', 'database', 'prefix') as $field)
                if (!is_string($_POST[$field] ?? null))
                    $_POST[$field] = '';

            try {
                $mysqli = @new mysqli($_POST['host'], $_POST['username'], $_POST['password'], $_POST['database']);
            } catch (mysqli_sql_exception $error) {
                $mysqli = null;
            }

            if (!isset($mysqli) or $mysqli->connect_errno)
                Flash::warning(__('Could not connect to the specified MovableType database.'), '/admin/?action=import&source=movabletype#import-movabletype');

            $mysqli->query("SET NAMES 'utf8mb4'");

            $authors = $renamed = array();
            $result = $mysqli->query("SELECT * FROM mt_author ORDER BY author_id ASC") or error(__("Database Error"), $mysqli->error);

            while ($author = $result->fetch_assoc()) {
                # Try to figure out if this author is the same as the person doing the import.
                if (self::is_importer($author, $visitor)) {
                    $users[$author["author_id"]] = $visitor;
                } elseif (User::email_used($author['author_email'])) {
                    $users[$author['author_id']] = new User(null, array('where' => array('LOWER(email)' => strtolower(trim($author['author_email'])))));
                } else {
                    $password = $author['author_password'];

                    if (empty($password) or $password == '(none)')
                        $password = User::hashPassword(random(32));

                    $login = self::free_login($author['author_name']);

                    if ($login !== $author['author_name'])
                        $renamed[] = _f('&#8220;%1$s&#8221; is now &#8220;%2$s&#8221;', array(fix($author['author_name']), fix($login)));

                    $users[$author["author_id"]] = User::add(
                        $login,
                        $password,
                        $author['author_email'],
                        ($author['author_nickname'] != $author['author_name'] ?
                                                       $author['author_nickname'] : ''),
                        '',
                        $author['author_url'],
                        null,
                        true,
                        $config->default_group,
                        $author['author_created_on'],
                        false
                    );
                }
            }

            $result = $mysqli->query("SELECT * FROM mt_entry ORDER BY entry_id ASC") or error(__("Database Error"), $mysqli->error);

            $posts = array();
            while ($post = $result->fetch_assoc())
                $posts[$post["entry_id"]] = $post;

            foreach ($posts as $post) {
                $body = $post["entry_text"];

                if (!empty($post["entry_text_more"]))
                    $body.= "\n\n<!--more-->\n\n".$post["entry_text_more"];

                $regexp_url = preg_quote($_POST['media_url'], "/");
                if (!empty($_POST['media_url']) and
                    preg_match_all("/{$regexp_url}([^\.\!,\?;\"\'<>\(\)\[\]\{\}\s\t ]+)\.([a-zA-Z0-9]+)/",
                                   $body,
                                   $media))
                    foreach ($media[0] as $matched_url) {
                        if ($filename = upload_from_url($matched_url))
                            $body = str_replace($matched_url, $config->url.$config->uploads_path.$filename, $body);
                    }

                $status_translate = array(1 => "draft",
                                          2 => "public",
                                          3 => "draft",
                                          4 => "draft");

                $status = self::imported_status($status_translate, $post['entry_status']);
                $clean = oneof($post["entry_basename"], sanitize($post["entry_title"]));

                if (empty($post["entry_class"]) or $post["entry_class"] == "entry") {
                    $new_post = Post::add(array("title" => $post["entry_title"],
                                                "body" => $body,
                                                "imported_from" => "movabletype"),
                                          $clean,
                                          Post::check_url($clean),
                                          "text",
                                          @$users[$post["entry_author_id"]],
                                          false,
                                          $status,
                                          oneof(@$post["entry_authored_on"], @$post["entry_created_on"], datetime()),
                                          $post["entry_modified_on"],
                                          "",
                                          false);
                    $trigger->call('import_movabletype_post', $post, $new_post, $mysqli);
                } elseif (@$post["entry_class"] == "page") {
                    $new_page = Page::add($post['entry_title'], $body, null, 0, ($status == 'public'), false, 0, $clean, Page::check_url($clean));
                    $trigger->call('import_movabletype_page', $post, $new_page, $mysqli);
                }
            }

            $mysqli->close();

            $notice = __('MovableType content successfully imported!');

            if (!empty($renamed))
                $notice.= ' '._f('Some authors have a new login, because another user has theirs: %s.', array(list_notate($renamed)));

            Flash::notice($notice, '/admin/?action=import&source=movabletype#import-movabletype');
        }
    }
