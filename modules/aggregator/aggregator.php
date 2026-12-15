<?php
    class Aggregator extends Modules {
        const CALL = '/call:(?<function>[^\(]+)\((?<arguments>(?:[^()]++|\((?&arguments)\))*)\)/';
        const FEED_VALUE = 'feed(?<path>\[(?:[^\[\]]++|(?&path))*\])(?:\.attr\[(?<attribute>[^\]]+)\])?';

        public function __construct() {
            $this->setPriority("main_index", 5);
        }

        static function __install() {
            $config = Config::current();
            $config->set("last_aggregation", 0);
            $config->set("aggregate_every", 30);
            $config->set("disable_aggregation", false);
            $config->set("aggregates", array());

            Group::add_permission("add_aggregate", "Add Aggregate");
            Group::add_permission("edit_aggregate", "Edit Aggregate");
            Group::add_permission("delete_aggregate", "Delete Aggregate");
        }

        static function __uninstall() {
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
            $config = Config::current();
            if ($config->disable_aggregation or time() - $config->last_aggregation < ($config->aggregate_every * 60))
                return;

            $aggregates = (array) $config->aggregates;

            if (empty($aggregates))
                return;

            foreach ($aggregates as $name => $feed) {
                $xml_contents = preg_replace(array("/<(\/?)dc:date>/", "/xmlns=/"),
                                             array("<\\1date>", "a="),
                                             $this->get_xml_remote($feed["url"]));
                $xml = simplexml_load_string($xml_contents, "SimpleXMLElement", LIBXML_NOCDATA);

                if ($xml === false)
                    continue;

                # Flatten namespaces recursively
                $this->flatten($xml);

                $items = array();

                if (isset($xml->entry))
                    foreach ($xml->entry as $entry)
                        array_unshift($items, $entry);
                elseif (isset($xml->item))
                    foreach ($xml->item as $item)
                        array_unshift($items, $item);
                else
                    foreach ($xml->channel->item as $item)
                        array_unshift($items, $item);

                foreach ($items as $item) {
                    $date = oneof(@$item->pubDate, @$item->date, @$item->updated, 0);
                    $updated = strtotime($date);

                    if ($updated > $feed["last_updated"]) {
                        # Get creation date ('created' in Atom)
                        $created = @$item->created ? strtotime($item->created) : 0;
                        if ($created <= 0)
                            $created = $updated;

                        # Construct the post data from the user-defined XPath mapping:
                        $data = array("aggregate" => $name);
                        foreach ($feed["data"] as $attr => $field) {
                            $field = (!empty($field) ? $this->parse_field($field, $item) : "");
                            $data[$attr] = (is_string($field) ? $field : YAML::dump($field));
                        }

                        $clean = sanitize(oneof(@$data["title"], @$data["name"], ""));

                        Post::add($data, $clean, null, $feed["feather"], $feed["author"],
                                  false,
                                  $feed["status"],
                                  datetime($created),
                                  datetime($updated));

                        $aggregates[$name]["last_updated"] = $updated;
                    }
                }
            }

            $config->set("aggregates", $aggregates);
            $config->set("last_aggregation", time());
        }

        public function admin_manage_aggregates($admin) {
            if (!Visitor::current()->group->can('add_aggregate', 'edit_aggregate', 'delete_aggregate'))
                show_403(__('Access Denied'), __('You do not have sufficient privileges to manage aggregates.', 'aggregator'));

            $aggregates = array();

            foreach ((array) Config::current()->aggregates as $name => $aggregate) {
                $aggregates[] = array_merge(array("name" => $name), array("user" => new User($aggregate["author"])), $aggregate);

                $refused = $this->refused_functions($aggregate['data'] ?? array());
                if ($refused)
                    Flash::warning(_f('The aggregate "%s" uses functions that can\'t be called: %s. Their values are left empty.',
                                      array(fix($name), fix(implode(', ', $refused))), 'aggregator'));
            }

            $admin->display("manage_aggregates", array("aggregates" => new Paginator($aggregates, 25),
                                                       "groups" => Group::find(array("order" => "id ASC"))));
        }

        public function manage_nav($navs) {
            if (!Visitor::current()->group->can("edit_aggregate", "delete_aggregate"))
                return $navs;

            $navs["manage_aggregates"] = array("title" => __("Aggregates", "aggregator"),
                                               "selected" => array("edit_aggregate", "delete_aggregate", "new_aggregate"));

            return $navs;
        }

        public function manage_nav_pages($pages) {
            array_push($pages, "manage_aggregates", "edit_aggregate", "delete_aggregate", "new_aggregate");
            return $pages;
        }

        public function manage_nav_show($possibilities) {
            $possibilities[] = Visitor::current()->group->can("edit_aggregate", "delete_aggregate");
            return $possibilities;
        }

        public function determine_action($action) {
            if ($action != "manage") return;

            if (Visitor::current()->group->can("edit_aggregate", "delete_aggregate"))
                return "manage_aggregates";
        }

        public function settings_nav($navs) {
            if (Visitor::current()->group->can("change_settings"))
                $navs["aggregation_settings"] = array("title" => __("Aggregation", "aggregator"));

            return $navs;
        }

        private function get_xml_remote($url) {
            extract(parse_url($url), EXTR_SKIP);

            if (ini_get("allow_url_fopen")) {
                $context = stream_context_create(array('http' => array('user_agent' => 'Chyrp/'.CHYRP_VERSION, 'ignore_errors' => true)));
                list($content, $headers) = fetch_url($url, $context);
                $status = $headers[0] ?? '';
                if (!preg_match('/ (200|301|302|303|307) /', $status))
                    $content = 'Server returned a message: '.$status;
            } elseif (function_exists("curl_init")) {
                $handle = curl_init();
                curl_setopt($handle, CURLOPT_URL, $url);
                curl_setopt($handle, CURLOPT_CONNECTTIMEOUT, 1);
                curl_setopt($handle, CURLOPT_FOLLOWLOCATION, True);
                curl_setopt($handle, CURLOPT_RETURNTRANSFER, 1);
                curl_setopt($handle, CURLOPT_TIMEOUT, 60);
                curl_setopt($handle, CURLOPT_USERAGENT, 'Chyrp/'.CHYRP_VERSION);
                $content = curl_exec($handle);
                $status = curl_getinfo($handle, CURLINFO_HTTP_CODE);
                curl_close($handle);
                if (!(($status == 200) || ($status == 301) || ($status == 302) || ($status == 303) || ($status == 307)))
                    $content = "Server returned a message: $status";
            } else {
                $path = (!isset($path)) ? '/' : $path ;
                if (isset($query)) $path.= '?'.$query;
                $port = (isset($port)) ? $port : 80 ;

                $connect = @fsockopen($host, $port, $errno, $errstr, 2);
                if (!$connect) return false;

                # Send the GET headers
                fwrite($connect, "GET ".$path." HTTP/1.1\r\n");
                fwrite($connect, "Host: ".$host."\r\n");
                fwrite($connect, "User-Agent: Chyrp/".CHYRP_VERSION."\r\n\r\n");

                $content = "";
                while (!feof($connect)) {
                    $line = fgets($connect, 128);
                    if (preg_match("/\r\n/", $line)) continue;

                    $content.= $line;
                }

                fclose($connect);
            }

            return $content;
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
            preg_match("/img src=('|\")([^ \\1]+)\\1/", $html, $image);
            return $image[2] ?? '';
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
            $set = array($config->set("aggregate_every", $_POST['aggregate_every']),
                         $config->set("disable_aggregation", !empty($_POST['disable_aggregation'])));

            if (!in_array(false, $set))
                Flash::notice(__("Settings updated."), "/admin/?action=aggregation_settings");
        }

        public function admin_new_aggregate($admin) {
            $admin->context["users"] = User::find();

            if (!Visitor::current()->group->can("add_aggregate"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to add aggregates.", "aggregator"));

            if (empty($_POST))
                return $admin->display("new_aggregate");

            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            if (empty($_POST['data']))
                return Flash::warning(__("Please enter the attributes for the Feather."));

            if (empty($_POST['name']))
                return Flash::warning(__("Please enter a name for the aggregate."));

            if (empty($_POST['url']))
                return Flash::warning(__("What are you, crazy?! I can't create an aggregate without a source!"));

            $config = Config::current();

            $aggregate = array("url" => $_POST['url'],
                               "last_updated" => 0,
                               "feather" => $_POST['feather'],
                               "author" => $_POST['author'],
                               "status" => $_POST['status'],
                               'data' => YAML::loadString($_POST['data']));

            $config->aggregates[$_POST['name']] = $aggregate;
            $config->set("aggregates", $config->aggregates);
            $config->set("last_aggregation", 0);    # to force a refresh

            Flash::notice(__("Aggregate created.", "aggregator"), "/admin/?action=manage_aggregates");
        }

        public function admin_edit_aggregate($admin) {
            if (empty($_GET['id']))
                error(__("No ID Specified"), __("An ID is required to edit an aggregate.", "aggregator"));

            if (!Visitor::current()->group->can("edit_aggregate"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to edit this aggregate.", "aggregator"));

            $admin->context["users"] = User::find();

            $config = Config::current();

            $aggregate = $config->aggregates[$_GET['id']];

            if (empty($_POST))
                return $admin->display("edit_aggregate",
                                       array("users" => User::find(),
                                             "groups" => Group::find(array("order" => "id ASC")),
                                             "aggregate" => array("name" => $_GET['id'],
                                                                  "url" => $aggregate["url"],
                                                                  "feather" => $aggregate["feather"],
                                                                  "author" => $aggregate["author"],
                                                                  "status" => $aggregate["status"],
                                                                  "data" => preg_replace("/---\n/",
                                                                                         "",
                                                                                         YAML::dump($aggregate["data"])))));

            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            $aggregate = array("url" => $_POST['url'],
                               "last_updated" => $aggregate["last_updated"],
                               "feather" => $_POST['feather'],
                               "author" => $_POST['author'],
                               "status" => $_POST['status'],
                               'data' => YAML::loadString($_POST['data']));

            unset($config->aggregates[$_GET['id']]);
            $config->aggregates[$_POST['name']] = $aggregate;

            $config->set("aggregates", $config->aggregates);
            $config->set("last_aggregation", 0); # to force a refresh

            Flash::notice(__("Aggregate updated.", "aggregator"), "/admin/?action=manage_aggregates");
        }

        public function admin_delete_aggregate($admin) {
            if (empty($_GET['id']))
                error(__("No ID Specified"), __("An ID is required to delete an aggregate.", "aggregator"));

            if (!Visitor::current()->group->can("delete_aggregate"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to delete this aggregate.", "aggregator"));

            $aggregate = Config::current()->aggregates[$_GET['id']];

            $admin->context["aggregate"] = array("name" => $_GET['id'],
                                                 "url" => $aggregate["url"]);
            $admin->display("delete_aggregate", array("aggregate" => array("name" => $_GET['id'],
                                                                           "url" => $aggregate["url"])));
        }

        public function admin_destroy_aggregate($admin) {
            $config = Config::current();

            if (empty($_POST['id']))
                error(__("No ID Specified"), __("An ID is required to delete an aggregate.", "aggregator"));

            if ($_POST['destroy'] == "bollocks")
                redirect("/admin/?action=manage_aggregates");

            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            if (!Visitor::current()->group->can("delete_aggregate"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to delete this aggregate.", "aggregator"));

            $name = $_POST['id'];
            if ($_POST["delete_posts"]) {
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
