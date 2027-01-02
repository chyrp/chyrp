<?php
    class Aggregator extends Modules {
        const CALL = '/call:(?<function>[^\(]+)\((?<arguments>(?:[^()]++|\((?&arguments)\))*)\)/';
        const FEED_VALUE = 'feed(?<path>\[(?:[^\[\]]++|(?&path))*\])(?:\.attr\[(?<attribute>[^\]]+)\])?';

        public function __construct() {
            $this->setPriority("main_index", 5);
        }

        static function __install() {
            $config = Config::current();
            $defaults = array('last_aggregation' => 0,
                              'aggregate_every' => 30,
                              'disable_aggregation' => false,
                              'aggregates' => array());

            foreach ($defaults as $setting => $value)
                if (!isset($config->$setting))
                    $config->set($setting, $value);

            Group::add_permission("add_aggregate", "Add Aggregate");
            Group::add_permission("edit_aggregate", "Edit Aggregate");
            Group::add_permission("delete_aggregate", "Delete Aggregate");
        }

        static function __uninstall($confirm) {
            if (!$confirm)
                return;

            $config = Config::current();
            $config->remove("last_aggregation");
            $config->remove("aggregate_every");
            $config->remove("disable_aggregation");
            $config->remove("aggregates");

            Group::remove_permission("add_aggregate");
            Group::remove_permission("edit_aggregate");
            Group::remove_permission("delete_aggregate");
        }

        public function main_index($main) {
            if (!empty($_POST))
                return;

            $config = Config::current();
            if ($config->disable_aggregation or time() - $config->last_aggregation < ($config->aggregate_every * 60))
                return;

            $aggregates = (array) $config->aggregates;

            if (empty($aggregates))
                return;

            foreach ($aggregates as $name => $feed) {
                $updated = $this->import($name, $feed, get_public_remote($feed['url']));

                if ($updated === false)
                    $aggregates[$name]['failed'] = true;
                else {
                    $aggregates[$name]['last_updated'] = $updated;
                    unset($aggregates[$name]['failed']);
                }
            }

            $config->set("aggregates", $aggregates);
            $config->set("last_aggregation", time());
        }

        /**
         * Function: import
         * Adds a feed's new items as posts.
         *
         * Returns:
         *     The time of the newest item, or false if the feed couldn't be read.
         */
        private function import($name, $feed, $contents) {
            $xml = @simplexml_load_string(preg_replace(array('/<(\/?)dc:date>/', '/xmlns=/'), array('<\\1date>', 'a='), (string) $contents),
                                          'SimpleXMLElement', LIBXML_NOCDATA);
            if ($xml === false)
                return false;

            # Flatten namespaces recursively
            $this->flatten($xml);

            $items = array();
            foreach (isset($xml->entry) ? $xml->entry : (isset($xml->item) ? $xml->item : $xml->xpath('channel/item')) as $item)
                array_unshift($items, $item);

            $last_updated = $feed['last_updated'];
            foreach ($items as $item) {
                $updated = strtotime(oneof(@$item->pubDate, @$item->date, @$item->updated, 0));
                if ($updated <= $feed['last_updated'])
                    continue;

                # Get creation date ('created' in Atom)
                $created = @$item->created ? strtotime($item->created) : 0;
                if ($created <= 0)
                    $created = $updated;

                # Construct the post data from the user-defined XPath mapping:
                $data = array('aggregate' => $name);
                foreach ($feed['data'] as $attr => $field) {
                    $value = self::clean(!empty($field) ? $this->parse_field($field, $item) : '');
                    if (in_array($attr, array('source', 'url')) and $feed['feather'] != 'quote')
                        $value = is_string($value) ? web_address($value) : '';

                    $data[$attr] = (is_string($value) ? $value : YAML::dump($value));
                }

                Post::add($data, sanitize(html_entity_decode(oneof(@$data['title'], @$data['name'], ''), ENT_QUOTES, 'utf-8')), null, $feed['feather'], $feed['author'],
                          false, $feed['status'], datetime($created), datetime($updated));

                $last_updated = max($last_updated, $updated);
            }

            return $last_updated;
        }

        /**
         * Function: clean
         * Keeps only harmless HTML in a value for a post, also after Markdown or Textile.
         */
        static function clean($value) {
            if (is_array($value)) {
                $clean = array();
                foreach ($value as $key => $val)
                    $clean[self::clean($key)] = self::clean($val);

                return $clean;
            } elseif (!is_string($value))
                return $value;

            return harmless_html($value);
        }

        public function admin_manage_aggregates($admin) {
            if (!Visitor::current()->group->can('add_aggregate', 'edit_aggregate', 'delete_aggregate'))
                show_403(__('Access Denied'), __('You do not have sufficient privileges to manage aggregates.', 'aggregator'));

            $aggregates = array();
            $visitor = Visitor::current();

            foreach ((array) Config::current()->aggregates as $name => $aggregate) {
                $aggregates[] = array_merge(array('name' => $name), array('user' => new User($aggregate['author'])), $aggregate, array('link' => web_address($aggregate['url'] ?? '')));

                if (!empty($aggregate['failed']))
                    Flash::warning(_f('The feed of the aggregate "%s" couldn\'t be read. It has to be a valid feed at a public web address.',
                                      array(fix($name)), 'aggregator'));

                $refused = $this->refused_functions($aggregate['data'] ?? array());
                if ($refused)
                    Flash::warning(_f('The aggregate "%s" uses functions that can\'t be called: %s. Their values are left empty.',
                                      array(fix($name), fix(implode(', ', $refused))), 'aggregator'));
            }

            $keywords = array();
            foreach (array('feather' => fn($value) => _f('%s posts', array(camelize($value, true))),
                           'status'  => fn($value) => _f('Default status: %s', array(ucfirst($value)), 'aggregator')) as $name => $label)
                foreach (array_unique(array_filter(array_map(fn($aggregate) => (string) ($aggregate[$name] ?? ''), $aggregates))) as $value)
                    $keywords[] = array('token' => $name.':'.$value, 'label' => $label($value));

            $authors = array();
            foreach ($aggregates as $aggregate)
                if (!$aggregate['user']->no_results)
                    $authors[$aggregate['user']->login] = oneof($aggregate['user']->full_name, $aggregate['user']->login);

            foreach ($authors as $login => $name)
                $keywords[] = array('token' => 'author:'.(str_contains($login, ' ') ? '"'.$login.'"' : $login), 'label' => _f('Posted by %s', array($name), 'aggregator'));

            $aggregates = Listing::filter($aggregates,
                                          Listing::param('query'),
                                          array('name'    => fn($aggregate) => $aggregate['name'],
                                                'url'     => fn($aggregate) => $aggregate['url'] ?? '',
                                                'feather' => fn($aggregate) => $aggregate['feather'] ?? '',
                                                'status'  => fn($aggregate) => $aggregate['status'] ?? '',
                                                'author'  => fn($aggregate) => $aggregate['user']->no_results ? array() :
                                                                                   array($aggregate['user']->login, ($aggregate['user']->id == $visitor->id) ? 'me' : '')),
                                          fn($aggregate) => array($aggregate['name'], $aggregate['url'] ?? ''));

            $headers = trim((string) Trigger::current()->call('manage_aggregates_column_header'));

            $sort = new Sorting(array('name'    => array('value' => fn($aggregate) => $aggregate['name']),
                                      'feather' => array('value' => fn($aggregate) => $aggregate['feather'] ?? ''),
                                      'status'  => array('value' => fn($aggregate) => $aggregate['status'] ?? ''),
                                      'author'  => array('value' => fn($aggregate) => $aggregate['user']->no_results ? '' : ($aggregate['user']->full_name ?: $aggregate['user']->login)),
                                      'updated' => array('value' => fn($aggregate) => (int) ($aggregate['last_updated'] ?? 0), 'first' => 'desc')));

            $list = new Paginator($sort->items($aggregates), 25);

            $listing = Listing::build(array('action'       => 'manage_aggregates',
                                            'paginator'    => $list,
                                            'sort'         => $sort,
                                            'title'        => __('Aggregates', 'aggregator'),
                                            'count'        => sprintf(_p('%d aggregate', '%d aggregates', $list->total, 'aggregator'), $list->total),
                                            'search_label' => __('Search aggregates', 'aggregator'),
                                            'help'         => true,
                                            'dates'        => false,
                                            'keywords'     => $keywords,
                                            'actions'      => $visitor->group->can('add_aggregate') ?
                                                                  array(array('url' => '?action=new_aggregate', 'title' => __('Add Aggregate', 'aggregator'), 'icon' => 'add', 'class' => 'yay')) :
                                                                  array(),
                                            'empty'        => array('none' => __('There are no aggregates yet.', 'aggregator'),
                                                                    'filtered' => __('No aggregates match.', 'aggregator'))));

            $admin->display('manage_aggregates',
                            array('aggregates' => $list,
                                  'listing' => $listing,
                                  'sort' => $sort,
                                  'groups' => Group::find(array('order' => 'id ASC')),
                                  'column_headers' => $headers,
                                  'columns' => ($visitor->group->can('edit_aggregate', 'delete_aggregate') ? 7 : 5) + substr_count($headers, '<th')));
        }

        public function manage_nav($navs) {
            if (!Visitor::current()->group->can('add_aggregate', 'edit_aggregate', 'delete_aggregate'))
                return $navs;

            $navs["manage_aggregates"] = array("title" => __("Aggregates", "aggregator"),
                                               'group' => 'content',
                                               "selected" => array("edit_aggregate", "delete_aggregate", "new_aggregate"));

            return $navs;
        }

        public function manage_nav_pages($pages) {
            array_push($pages, "manage_aggregates", "edit_aggregate", "delete_aggregate", "new_aggregate");
            return $pages;
        }

        public function manage_nav_show($possibilities) {
            $possibilities[] = Visitor::current()->group->can('add_aggregate', 'edit_aggregate', 'delete_aggregate');
            return $possibilities;
        }

        public function settings_nav($navs) {
            if (Visitor::current()->group->can("change_settings"))
                $navs["aggregation_settings"] = array("title" => __("Aggregation", "aggregator"));

            return $navs;
        }

        private function flatten(&$start) {
            foreach ($start as $key => $val) {
                if (count($val) and !is_string($val)) {
                    foreach ($val->getNamespaces(true) as $namespace => $url) {
                        if (empty($namespace))
                            continue;

                        foreach ($val->children($url) as $attr => $child) {
                            $name = $namespace.":".$attr;
                            $val->$name = $child;
                            foreach ($child->attributes() as $attr => $value)
                                $val->$name->addAttribute($attr, $value);
                        }
                    }

                    $this->flatten($val);
                }
            }
        }

        static function image_from_content($html) {
            preg_match('/<img(?>\s+(?!src\s*=)[^\s=<>"\']+(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s<>"\']+))?)*+\s+src\s*=\s*(?:"([^"]+)"|\'([^\']+)\')/i', (string) $html, $image);
            return trim(html_entity_decode(end($image), ENT_QUOTES | ENT_HTML5, 'utf-8'));
        }

        static function upload_image_from_content($html) {
            $url = self::image_from_content($html);
            $extension = strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
            return in_array($extension, array('jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp')) ? upload_from_url($url) : false;
        }

        public function parse_field($value, $item, $basic = true) {
            if (is_array($value)) {
                $parsed = array();
                foreach ($value as $key => $val)
                    $parsed[$this->parse_field($key, $item, false)] = $this->parse_field($val, $item, false);
                
                return $parsed;
            } elseif (!is_string($value))
                return $value;
            
            if ($basic and preg_match('/^([a-z0-9:\/]+)$/', $value))
                return $this->feed_value($item, $value);

            return preg_replace_callback(substr(self::CALL, 0, -1).'|'.self::FEED_VALUE.'/',
                                         function($match) use ($item) {
                                             if (!empty($match['function']))
                                                 return $this->call_function($match['function'], $match['arguments'], $item);

                                             return $this->feed_value($item, substr($match['path'], 1, -1), $match['attribute'] ?? '');
                                         },
                                         $value);
        }

        /**
         * Function: functions
         * Lists the functions a mapping may call, with the number of arguments each one gets.
         */
        private function functions() {
            $functions = array('Aggregator::upload_image_from_content' => 1,
                               'Aggregator::image_from_content' => 1,
                               'upload_from_url' => 1,
                               'strip_tags' => 1,
                               'html_entity_decode' => 1,
                               'htmlspecialchars' => 1,
                               'nl2br' => 1,
                               'trim' => 1,
                               'strtolower' => 1,
                               'strtoupper' => 1,
                               'ucfirst' => 1,
                               'ucwords' => 1,
                               'truncate' => 2);

            return Trigger::current()->filter($functions, 'aggregator_functions');
        }

        private function refused_functions($mapping) {
            $refused = array();
            foreach ((array) $mapping as $key => $value) {
                if (is_array($value))
                    $refused = array_merge($refused, $this->refused_functions($value));

                foreach (array($key, $value) as $text)
                    if (is_string($text) and preg_match_all(self::CALL, $text, $calls))
                        $refused = array_merge($refused, array_diff($calls['function'], array_keys($this->functions())));
            }

            return array_unique($refused);
        }

        private function call_function($function, $arguments, $item) {
            $functions = $this->functions();
            if (!isset($functions[$function]))
                return '';

            $values = array();
            foreach (array_slice(explode(' || ', $arguments), 0, $functions[$function]) as $argument)
                $values[] = preg_replace_callback('/'.self::FEED_VALUE.'/',
                                                  function($match) use ($item) {
                                                      return $this->feed_value($item, substr($match['path'], 1, -1), $match['attribute'] ?? '');
                                                  },
                                                  $argument);

            return (string) call_user_func_array($function, $values);
        }

        private function feed_value($item, $path, $attribute = '') {
            $found = $item->xpath($path);
            if (empty($found))
                return '';

            $text = ($attribute === '') ? $found[0] : $found[0]->attributes()->$attribute;
            return html_entity_decode((string) $text, ENT_QUOTES, 'utf-8');
        }

        public function admin_aggregation_settings($admin) {
            if (!Visitor::current()->group->can("change_settings"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to change settings."));

            if (empty($_POST))
                return $admin->display("aggregation_settings");

            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            $config = Config::current();
            $set = array($config->set('aggregate_every', form_number($_POST['aggregate_every'])),
                         $config->set("disable_aggregation", !empty($_POST['disable_aggregation'])));

            if (!in_array(false, $set))
                Flash::notice(__("Settings updated."), "/admin/?action=aggregation_settings");
        }

        public function admin_new_aggregate($admin) {
            if (!Visitor::current()->group->can("add_aggregate"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to add aggregates.", "aggregator"));

            $fields = array('users' => User::find(),
                            'groups' => Group::find(array('order' => 'id ASC')),
                            'aggregate' => array('name' => '',
                                                 'url' => '',
                                                 'feather' => 'text',
                                                 'author' => Visitor::current()->id,
                                                 'status' => 'public',
                                                 'data' => ''));

            if (empty($_POST))
                return $admin->display('new_aggregate', $fields);

            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            $fields['aggregate'] = self::posted($fields['aggregate']);
            $refusal = $this->refusal($fields['aggregate']);

            if (isset($refusal)) {
                Flash::warning($refusal);
                return $admin->display('new_aggregate', $fields);
            }

            $config = Config::current();

            $aggregate = array('url' => $fields['aggregate']['url'],
                               "last_updated" => 0,
                               'feather' => $fields['aggregate']['feather'],
                               'author' => $fields['aggregate']['author'],
                               'status' => $fields['aggregate']['status'],
                               'data' => YAML::loadString($fields['aggregate']['data']));

            $config->aggregates[$fields['aggregate']['name']] = $aggregate;
            $config->set("aggregates", $config->aggregates);
            $config->set("last_aggregation", 0);    # to force a refresh

            $this->check_address($fields['aggregate']['url']);
            Flash::notice(__("Aggregate created.", "aggregator"), "/admin/?action=manage_aggregates");
        }

        /**
         * Function: posted
         * Returns the aggregate's fields as they were sent, for showing the form again.
         */
        private static function posted($fields) {
            foreach (array_keys($fields) as $name)
                if (isset($_POST[$name]) and is_string($_POST[$name]))
                    $fields[$name] = $_POST[$name];

            return $fields;
        }

        /**
         * Function: refusal
         * Returns why an aggregate can't be saved, or null.
         *
         * Parameters:
         *     $aggregate - The fields sent.
         *     $original - The name of the aggregate being edited.
         */
        private function refusal($aggregate, $original = null) {
            if (trim($aggregate['name']) === '')
                return __('Please enter a name for the aggregate.', 'aggregator');

            if (trim($aggregate['url']) === '')
                return __('Please enter the source URL of the aggregate.', 'aggregator');

            if (trim($aggregate['data']) === '')
                return __('Please enter the attributes for the Feather.', 'aggregator');

            if ($aggregate['name'] !== $original and isset(Config::current()->aggregates[$aggregate['name']]))
                return __('An aggregate with that name already exists.', 'aggregator');

            return null;
        }

        private function check_address($url) {
            if (public_address($url) === false)
                Flash::warning(__('The source URL isn\'t a public web address, so its feed can\'t be read.', 'aggregator'));
        }

        public function admin_edit_aggregate($admin) {
            if (empty($_GET['id']))
                error(__('No ID Specified'), __('An ID is required to edit an aggregate.', 'aggregator'), array(), 400);

            if (!Visitor::current()->group->can("edit_aggregate"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to edit this aggregate.", "aggregator"));

            $config = Config::current();

            if (!is_string($_GET['id']) or !isset($config->aggregates[$_GET['id']]))
                error(__('Error'), __('Aggregate not found.', 'aggregator'), array(), 404);

            $aggregate = $config->aggregates[$_GET['id']];

            $fields = array('users' => User::find(),
                            'groups' => Group::find(array('order' => 'id ASC')),
                            'id' => $_GET['id'],
                            'aggregate' => array('name' => $_GET['id'],
                                                 'url' => $aggregate['url'],
                                                 'feather' => $aggregate['feather'],
                                                 'author' => $aggregate['author'],
                                                 'status' => $aggregate['status'],
                                                 'data' => preg_replace("/---\n/", '', YAML::dump($aggregate['data']))));

            if (empty($_POST))
                return $admin->display('edit_aggregate', $fields);

            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            $fields['aggregate'] = self::posted($fields['aggregate']);
            $refusal = $this->refusal($fields['aggregate'], $_GET['id']);

            if (isset($refusal)) {
                Flash::warning($refusal);
                return $admin->display('edit_aggregate', $fields);
            }

            $aggregate = array('url' => $fields['aggregate']['url'],
                               "last_updated" => $aggregate["last_updated"],
                               'feather' => $fields['aggregate']['feather'],
                               'author' => $fields['aggregate']['author'],
                               'status' => $fields['aggregate']['status'],
                               'data' => YAML::loadString($fields['aggregate']['data']));

            unset($config->aggregates[$_GET['id']]);
            $config->aggregates[$fields['aggregate']['name']] = $aggregate;

            $config->set("aggregates", $config->aggregates);
            $config->set("last_aggregation", 0); # to force a refresh

            $this->check_address($fields['aggregate']['url']);
            Flash::notice(__("Aggregate updated.", "aggregator"), "/admin/?action=manage_aggregates");
        }

        public function admin_delete_aggregate($admin) {
            if (empty($_GET['id']))
                error(__('No ID Specified'), __('An ID is required to delete an aggregate.', 'aggregator'), array(), 400);

            if (!Visitor::current()->group->can("delete_aggregate"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to delete this aggregate.", "aggregator"));

            $config = Config::current();

            if (!is_string($_GET['id']) or !isset($config->aggregates[$_GET['id']]))
                error(__('Error'), __('Aggregate not found.', 'aggregator'), array(), 404);

            $aggregate = $config->aggregates[$_GET['id']];

            $admin->context["aggregate"] = array("name" => $_GET['id'],
                                                 "url" => $aggregate["url"]);
            $admin->display("delete_aggregate", array("aggregate" => array("name" => $_GET['id'],
                                                                           "url" => $aggregate["url"])));
        }

        public function admin_destroy_aggregate($admin) {
            $config = Config::current();

            if (empty($_POST['id']))
                error(__('No ID Specified'), __('An ID is required to delete an aggregate.', 'aggregator'), array(), 400);

            if (($_POST['destroy'] ?? '') == 'bollocks')
                redirect("/admin/?action=manage_aggregates");

            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            if (!Visitor::current()->group->can("delete_aggregate"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to delete this aggregate.", "aggregator"));

            $name = $_POST['id'];
            if (!empty($_POST['delete_posts'])) {
                $this->delete_posts($name);
                $notice = __("Aggregate and its posts deleted.", "aggregator");
            } else
                $notice = __("Aggregate deleted.", "aggregator");

            unset($config->aggregates[$name]);
            $config->set("aggregates", $config->aggregates);
            Flash::notice($notice, "/admin/?action=manage_aggregates");
        }
        
        function delete_posts($aggregate_name) {
            $sql = SQL::current();
            $attrs = $sql->select("post_attributes",
                                  "post_id",
                                  array("name" => "aggregate", "value" => $aggregate_name))->fetchAll();

            foreach ($attrs as $attr)
                Post::delete($attr["post_id"]);
        }

        public function help_aggregation_syntax() {
            $title = __("Post Values", "aggregator");

            $body = "<p>".__("Use <a href=\"http://yaml.org/\">YAML</a> to specify what post attribute holds what value of the feed entry.", "aggregator")."</p>";

            $body.= '<p>'.__('Only text, lists, quotes, code, tables, links and images are kept from the HTML in a value.', 'aggregator').'</p>';

            $body.= "<h2>".__("XPath", "aggregator")."</h2>";
            $body.= "<cite><strong>".__("Usage")."</strong>: <code>feed[xp/ath]</code></cite>\n";
            $body.= "<p>".__("You can use XPath to navigate the feed and find the correct attribute.", "aggregator")."</p>";

            $body.= "<h2>".__("Attributes", "aggregator")."</h2>";
            $body.= "<cite><strong>".__("Usage")."</strong>: <code>feed[xp/ath].attr[foo]</code></cite>\n";
            $body.= "<p>".__("To get the attribute of an element, use XPath to find it and the <code>.attr[]</code> syntax to grab an attribute.", "aggregator")."</p>";

            $body.= "<h2>".__("Functions", "aggregator")."</h2>";
            $body.= "<cite><strong>".__("Usage")."</strong>: <code>call:foo_function(feed[foo] || feed[arg2])</code></cite>\n";
            $body.= "<p>".__("To call a function and use its return value for the post's value, use <code>call:</code>. Separate arguments with <code> || </code>.", "aggregator")."</p>";
            $body.= '<p>'.__('These functions can be used:', 'aggregator').' <code>'.implode('</code>, <code>', array_keys($this->functions())).'</code></p>';
            $body.= "<p>".__("The Aggregator module provides a couple helper functions:", "aggregator")."</p>";
            $body.= "<cite><strong>".__("To upload an image from the content", "aggregator")."</strong>: <code>call:Aggregator::upload_image_from_content(feed[content])</code></cite>";
            $body.= "<cite><strong>".__("To get the URL of an image in the content", "aggregator")."</strong>: <code>call:Aggregator::image_from_content(feed[content])</code></cite>";

            $body.= "<h2>".__("Example", "aggregator")."</h2>";
            $body.= "<p>".__("From the Photo feather:", "aggregator")."</pre>";
            $body.= "<pre><code>filename: call:upload_from_url(feed[link].attr[href])\ncaption: feed[description] # or just \"description\"</code></pre>";

            return array($title, $body);
        }
    }
