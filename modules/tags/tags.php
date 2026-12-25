<?php
    class Tags extends Modules {
        public function __init() {
            $this->addAlias("metaWeblog_newPost_preQuery", "metaWeblog_editPost_preQuery");
            $this->addAlias("javascript", "tagsJS");
        }

        static function __install() {
            Route::current()->add("tag/(name)/", "tag");
        }

        static function __uninstall($confirm) {
            Route::current()->remove("tag/(name)/");

            if ($confirm) {
                $sql = SQL::current();

                foreach($sql->select("post_attributes",
                                     "*",
                                     array("name" => "tags"))->fetchAll() as $post)  {
                    $sql->delete("post_attributes", array("name" => "tags", "post_id" => $post["post_id"]));
                }
            }
        }

        public function admin_head() {
            $config = Config::current();
?>
        <link rel="stylesheet" href="<?php echo asset_url($config->chyrp_url.'/modules/tags/admin.css'); ?>" type="text/css" media="screen" />
        <script type="text/javascript">
        <?php $this->tagsJS(); ?>
        </script>
<?php
        }

        public function post_options($fields, $post = null) {
            $tags = self::list_tags(false);
            usort($tags, array($this, "sort_tags_name_desc"));

            $selector = '<span class="tags_select">'."\n";

            foreach (array_reverse($tags) as $tag) {
                $selected = ($post and isset($post->tags[$tag["name"]])) ?
                                ' class="tag_added"' :
                                "" ;
                $selector.= "\t\t\t\t\t\t\t\t".'<a href="javascript:add_tag('.rawurlencode(json_encode($tag['name'])).')"'.$selected.'>'.fix($tag['name']).'</a>'."\n";
            }

            $selector.= "\t\t\t\t\t\t\t</span><br /><br />";

            if (isset($post->tags))
                $tags = array_keys($post->tags);
            else
                $tags = array();

            $fields[] = array("attr" => "tags",
                              "label" => __("Tags", "tags"),
                              "note" => __("(comma separated)", "tags"),
                              "type" => "text",
                              'value' => fix(implode(', ', $tags), true, true),
                              "extra" => $selector);

            return $fields;
        }

        public function bookmarklet_submit_values(&$values) {
            $tags = array();
            foreach ($values as $key =>&$value) {
                $paragraphs = preg_split("/([\r\n]{2,4})/", $value);
                $rejoin = ((strlen($value) - strlen(implode("", $paragraphs)) / count($paragraphs)) == 4) ? "\r\n\r\n" : "\n\n" ;

                foreach ($paragraphs as $index => &$paragraph)
                    # Look for #spaced tags# that get removed only in the last paragraph.
                    if ($index + 1 == count($paragraphs) and trim(preg_replace("/(\s|^)#([^#]+)(?!\\\\)#/", "\\1", $paragraph)) == "") {
                        if (preg_match_all("/(\s|^)#([^#]+)(?!\\\\)#/", $paragraph, $double)) { # Look for normal tags.
                            $tags = array_merge($double[2], $tags);
                            $paragraph = preg_replace("/(\s|^)#([^#]+)(?!\\\\)#/", "\\1", $paragraph);
                        }

                        break;
                    } elseif (preg_match_all("/(\s|^)#([^ .,]+)(?!#)/", $paragraph, $single)) {
                        $tags = array_merge($single[2], $tags);
                        $paragraph = preg_replace("/(\s|^)#([^ .,]+)(?!#)/", "\\1\\2", $paragraph);
                    }

                $value = str_replace("\\#", "#", implode($rejoin, $paragraphs));
            }

            $_POST['tags'] = implode(", ", $tags);
        }

        public function add_post($post) {
            if (empty($_POST['tags'])) return;

            $tags = explode(",", $_POST['tags']); # Split at the comma
            $tags = array_map(array($this, 'clean_name'), $tags); # Remove HTML and whitespace
            $tags = array_unique($tags); # Remove duplicates
            $tags = array_diff($tags, array("")); # Remove empties
            $tags_cleaned = array_map("sanitize", $tags);

            $tags = array_combine($tags, $tags_cleaned);

            SQL::current()->insert("post_attributes",
                                   array("name" => "tags",
                                         "value" => YAML::dump($tags),
                                         "post_id" => $post->id));
        }

        public function update_post($post) {
            if (empty($_POST['tags'])) {
                SQL::current()->delete("post_attributes",
                                       array("name" => "tags",
                                             "post_id" => $post->id));
                return;
            }

            $tags = explode(",", $_POST['tags']); # Split at the comma
            $tags = array_map(array($this, 'clean_name'), $tags); # Remove HTML and whitespace
            $tags = array_unique($tags); # Remove duplicates
            $tags = array_diff($tags, array("")); # Remove empties
            $tags_cleaned = array_map("sanitize", $tags);

            $tags = array_combine($tags, $tags_cleaned);

            SQL::current()->replace("post_attributes",
                                    array("post_id", "name"),
                                    array("name" => "tags",
                                          "value" => YAML::dump($tags),
                                          "post_id" => $post->id));
        }

        public function parse_urls($urls) {
            $urls["|/tag/([^/]+)/|"] = "/?action=tag&name=$1";
            return $urls;
        }

        public function manage_posts_column_header() {
            echo "<th>".__("Tags", "tags")."</th>";
        }

        public function manage_posts_column($post) {
            echo '<td class="tag_list">'.implode(', ', $post->linked_tags).'</td>';
        }

        static function manage_nav($navs) {
            if (!Post::any_editable())
                return $navs;

            $navs["manage_tags"] = array("title" => __("Tags", "tags"),
                                         'group' => 'content',
                                         "selected" => array("rename_tag", "delete_tag", "edit_tags"));

            return $navs;
        }

        static function manage_nav_pages($pages) {
            array_push($pages, "manage_tags", "rename_tag", "delete_tag", "edit_tags");
            return $pages;
        }

        public function admin_manage_tags($admin) {
            if (!Post::any_editable())
                show_403(__("Access Denied"), __("You do not have sufficient privileges to manage tags.", "tags"));

            $sql = SQL::current();

            $visitor = Visitor::current();

            $tags = array();
            $names = array();
            foreach($sql->select('posts',
                                 'post_attributes.value',
                                 array('post_attributes.name' => 'tags', Post::visible(true)),
                                 null,
                                 array(),
                                 null,
                                 null,
                                 null,
                                 array(array('table' => 'post_attributes',
                                             'where' => 'post_id = posts.id')))->fetchAll() as $tag) {
                $post_tags = self::load_tags($tag['value']);

                $tags = array_merge($tags, $post_tags);

                foreach ($post_tags as $name => $clean)
                    $names[] = $name;
            }

            $popularity = array_count_values($names);

            $cloud = array();
            if (!empty($popularity)) {
                $max_qty = max($popularity);
                $min_qty = min($popularity);

                $spread = $max_qty - $min_qty;
                if ($spread == 0)
                    $spread = 1;

                $step = 60 / $spread;

                foreach ($popularity as $tag => $count)
                    $cloud[] = array("size" => (100 + (($count - $min_qty) * $step)),
                                     "popularity" => $count,
                                     "name" => $tag,
                                     'title' => sprintf(_p('%s post tagged with &quot;%s&quot;', '%s posts tagged with &quot;%s&quot;', $count, 'tags'), $count, fix($tag, true)),
                                     "clean" => $tags[$tag],
                                     'url' => url('tag/'.urlencode($tags[$tag]), MainController::current()));
            }

            fallback($_GET['query'], "");
            list($where, $params) = keywords($_GET['query'], 'post_attributes.value LIKE :query OR url LIKE :query', 'posts');

            if (!$visitor->group->can("view_draft", "edit_draft", "edit_post", "delete_draft", "delete_post"))
                $where["user_id"] = $visitor->id;

            $results = Post::find(array("placeholders" => true,
                                        "where" => $where,
                                        "params" => $params));

            $ids = array();
            foreach ($results[0] as $result)
                $ids[] = $result["id"];

            $sort = new Sorting(array_intersect_key(Post::sorting(), array('title' => true, 'posted' => true)), 'posted', 'desc');
            $rows = empty($ids) ? array() : Post::find(array('placeholders' => true,
                                                             'drafts' => true,
                                                             'where' => array('id' => $ids)))[0];
            $posts = new Paginator($sort->placeholders(array($rows, 'Post'), 'posts'), 25);

            $keywords = array(array('token' => 'status:draft', 'label' => __('Drafts')),
                              array('token' => 'author:me', 'label' => __('Written by you')),
                              array('token' => 'year:'.date('Y'), 'label' => __('This year')));

            $listing = Listing::build(array('action'       => 'manage_tags',
                                            'paginator'    => $posts,
                                            'sort'         => $sort,
                                            'title'        => __('Post Tags', 'tags'),
                                            'count'        => sprintf(_p('%d post', '%d posts', $posts->total), $posts->total),
                                            'search_label' => __('Search posts or tags', 'tags'),
                                            'help'         => true,
                                            'keywords'     => $keywords,
                                            'empty'        => array('none' => __('There are no posts yet.'),
                                                                    'filtered' => __('No posts match.'))));

            $admin->display("manage_tags", array("tag_cloud" => $cloud,
                                                 'posts' => $posts,
                                                 'listing' => $listing,
                                                 'sort' => $sort));
        }

        public function admin_rename_tag($admin) {
            if (!Visitor::current()->group->can("edit_post"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to edit tags.", "tags"));

            $sql = SQL::current();

            $tags = array();
            $names = array();

            foreach($sql->select("post_attributes",
                                 "*",
                                 array("name" => "tags",
                                       'value like' => self::yaml_matches($_GET['name'])))->fetchAll() as $tag) {
                $post_tags = self::load_tags($tag['value']);

                $tags = array_merge($tags, $post_tags);

                foreach ($post_tags as $name => $clean)
                    $names[] = $name;
            }

            $popularity = array_count_values($names);

            foreach ($popularity as $tag => $count)
                if ($tags[$tag] == $_GET['name']) {
                    $tag = array("name" => $tag, "clean" => $tags[$tag]);
                    break;
                }

            $admin->display("rename_tag", array("tag" => $tag));
        }

        public function admin_edit_tags($admin) {
            if (empty($_GET['id']))
                error(__('No ID Specified'), __('Please specify the ID of the post whose tags you would like to edit.', 'tags'), array(), 400);

            $post = new Post($_GET['id']);
            if (!$post->editable())
                show_403(__("Access Denied"), __("You do not have sufficient privileges to edit this post."));

            $admin->display("edit_tags", array("post" => new Post($_GET['id'])));
        }

        public function admin_update_tags($admin) {
            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            if (!isset($_POST['id']))
                error(__('No ID Specified'), __('Please specify the ID of the post whose tags you would like to edit.', 'tags'), array(), 400);

            $post = new Post($_POST['id']);
            if (!$post->editable())
                show_403(__("Access Denied"), __("You do not have sufficient privileges to edit this post."));

            $this->update_post($post);

            Flash::notice(__("Tags updated.", "tags"), "/admin/?action=manage_tags");
        }

        public function admin_update_tag($admin) {
            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            if (!Visitor::current()->group->can("edit_post"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to edit tags.", "tags"));

            $renamed = self::clean_name($_POST['name']);
            if ($renamed === '')
                redirect('/admin/?action=manage_tags');

            $original = self::clean_name($_POST['original'] ?? '');
            $sql = SQL::current();
            $found = false;

            foreach ($sql->select('post_attributes', '*', array('name' => 'tags'))->fetchAll() as $row) {
                $tags = self::load_tags($row['value']);
                if (!isset($tags[$original]))
                    continue;

                unset($tags[$original]);
                $tags[$renamed] = sanitize($renamed);

                $sql->update('post_attributes',
                             array('name' => 'tags',
                                   'post_id' => $row['post_id']),
                             array('value' => YAML::dump($tags)));
                $found = true;
            }

            if (!$found)
                Flash::warning(__('No posts have that tag.', 'tags'), '/admin/?action=manage_tags');

            Flash::notice(__("Tag renamed.", "tags"), "/admin/?action=manage_tags");
        }

        public function admin_delete_tag($admin) {
            if (!Visitor::current()->group->can("edit_post"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to delete tags.", "tags"));

            if (!valid_key($_GET))
                show_403(__('Access Denied'), __('Invalid security key.'));

            $sql = SQL::current();

            foreach($sql->select("post_attributes",
                                 "*",
                                 array("name" => "tags",
                                       'value like' => self::yaml_matches($_GET['clean'])))->fetchAll() as $tag)  {
                $tags = self::load_tags($tag['value']);
                unset($tags[$_GET['name']]);

                if (empty($tags))
                    $sql->delete("post_attributes", array("name" => "tags", "post_id" => $tag["post_id"]));
                else
                    $sql->update("post_attributes",
                                 array("name" => "tags",
                                       "post_id" => $tag["post_id"]),
                                 array("value" => YAML::dump($tags)));
            }

            Flash::notice(__("Tag deleted.", "tags"), "/admin/?action=manage_tags");
        }

        public function admin_bulk_tag($admin) {
            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            if (empty($_POST['name']) or empty($_POST['post']))
                redirect("/admin/?action=manage_tags");

            $sql = SQL::current();

            foreach (array_diff(array_map(array($this, 'clean_name'), explode(',', $_POST['name'])), array('')) as $tag)
                foreach ($_POST['post'] as $post_id) {
                    $post = new Post($post_id);
                    if ($post->no_results or !$post->editable())
                        continue;

                    $tags = $sql->select("post_attributes",
                                         "value",
                                         array("name" => "tags",
                                               'post_id' => $post->id));
                    if ($tags and $value = $tags->fetchColumn())
                        $tags = self::load_tags($value);
                    else
                        $tags = array();

                    $tags[$tag] = sanitize($tag);

                    $sql->replace("post_attributes",
                                  array("post_id", "name"),
                                  array("name" => "tags",
                                        "value" => YAML::dump($tags),
                                        'post_id' => $post->id));
                }

            Flash::notice(__("Posts tagged.", "tags"), "/admin/?action=manage_tags");
        }

        public function main_context($context) {
            $context["tags"] = self::list_tags();
            return $context;
        }

        public function main_tag($main) {
            if (!isset($_GET['name']))
                return $main->resort(array("pages/tag", "pages/index"),
                                     array("reason" => "no_tag_specified"),
                                        __("No Tag", "tags"));

            $sql = SQL::current();

            $tags = explode(" ", $_GET['name']);

            $attributes = null;
            foreach ($tags as $name) {
                $rows = array();
                foreach ($sql->select('posts',
                                      array('post_attributes.value', 'post_attributes.post_id'),
                                      array('post_attributes.name' => 'tags',
                                            'post_attributes.value like' => self::yaml_matches($name),
                                            Post::statuses(),
                                            Post::feathers()),
                                      null,
                                      array(),
                                      null, null, null,
                                      array(array('table' => 'post_attributes',
                                                  'where' => 'post_id = posts.id')))->fetchAll() as $row)
                    $rows[$row['post_id']] = $row;

                $attributes = isset($attributes) ? array_intersect_key($attributes, $rows) : $rows;
            }

            $ids = array();
            foreach ($attributes as $row) {
                foreach ($tags as &$tag) {
                    $search = array_search($tag, self::load_tags($row['value']));
                    $tag = ($search) ? $search : $tag;
                }

                $ids[] = $row["post_id"];
            }

            $tag = list_notate($tags, true);

            if (empty($ids))
                return $main->resort(array("pages/tag", "pages/index"),
                                     array("reason" => "tag_not_found"),
                                        __("Invalid Tag", "tags"));

            $posts = new Paginator(Post::find(array("placeholders" => true,
                                                    "where" => array("id" => $ids))),
                                   $main->post_limit);

            if (empty($posts))
                return false;

            $main->display(array("pages/tag", "pages/index"),
                           array("posts" => $posts, "tag" => $tag, "tags" => $tags),
                           _f("Posts tagged with %s", array($tag), "tags"));
        }

        public function main_tags($main) {
            $sql = SQL::current();

            if ($sql->count("post_attributes", array("name" => "tags")) > 0) {
                $tags = array();
                $names = array();
                foreach($sql->select("posts",
                                     "post_attributes.*",
                                     array("post_attributes.name" => "tags", Post::statuses(), Post::feathers()),
                                     null,
                                     array(),
                                     null, null, null,
                                     array(array("table" => "post_attributes",
                                                 "where" => "post_id = posts.id")))->fetchAll() as $tag) {
                    $post_tags = self::load_tags($tag['value']);

                    $tags = array_merge($tags, $post_tags);

                    foreach ($post_tags as $name => $clean)
                        $names[] = $name;
                }

                $popularity = array_count_values($names);

                if (empty($popularity))
                    return $main->resort("pages/tags", array("tag_cloud" => array()), __("No Tags", "tags"));

                $max_qty = max($popularity);
                $min_qty = min($popularity);

                $spread = $max_qty - $min_qty;
                if ($spread == 0)
                    $spread = 1;

                $step = 250 / $spread; # Increase for bigger difference.

                $context = array();
                foreach ($popularity as $tag => $count)
                    $context[] = array("size" => (100 + (($count - $min_qty) * $step)),
                                       "popularity" => $count,
                                       "name" => $tag,
                                       'title' => sprintf(_p('%s post tagged with &quot;%s&quot;', '%s posts tagged with &quot;%s&quot;', $count, 'tags'), $count, fix($tag, true)),
                                       "clean" => $tags[$tag],
                                       'url' => url('tag/'.urlencode($tags[$tag]), $main));

                $main->display("pages/tags", array("tag_cloud" => $context), __("Tags", "tags"));
            }
        }

        public function import_wordpress_post($item, $post) {
            if (!isset($item->category)) return;

            $tags = array();
            foreach ($item->category as $tag)
                if (!empty($tag) and isset($tag->attributes()->domain) and (substr_count($tag->attributes()->domain, "tag") > 0) and isset($tag->attributes()->nicename))
                    $tags[self::clean_name((string) $tag)] = sanitize(self::clean_name((string) $tag));

            if (!empty($tags))
                SQL::current()->insert("post_attributes",
                                       array("name" => "tags",
                                             "value" => YAML::dump($tags),
                                             "post_id" => $post->id));
        }

        public function import_movabletype_post($array, $post, $link) {
            $get_pointers = $link->query('SELECT * FROM mt_objecttag WHERE objecttag_object_id = '.(int) $array['entry_id'].' ORDER BY objecttag_object_id ASC') or error(__('Database Error'), $link->error);
            if (!$get_pointers->num_rows)
                return;

            $tags = array();
            while ($pointer = $get_pointers->fetch_assoc()) {
                $get_dirty_tag = $link->query('SELECT tag_name, tag_n8d_id FROM mt_tag WHERE tag_id = '.(int) $pointer['objecttag_tag_id']) or error(__('Database Error'), $link->error);
                if (!$get_dirty_tag->num_rows) continue;

                $dirty_tag = $get_dirty_tag->fetch_assoc();
                $dirty = self::clean_name($dirty_tag['tag_name']);

                $clean_tag = $link->query('SELECT tag_name FROM mt_tag WHERE tag_id = '.(int) $dirty_tag['tag_n8d_id']) or error(__('Database Error'), $link->error);
                if ($clean_tag->num_rows) {
                    $row = $clean_tag->fetch_row();
                    $clean = $row[0];
                } else
                    $clean = $dirty;

                $tags[$dirty] = $clean;
            }

            if (empty($tags))
                return;

            SQL::current()->insert("post_attributes", array("name" => "tags", "value" => YAML::dump($tags), "post_id" => $post->id));
        }

        public function metaWeblog_getPost($struct, $post) {
            if (!isset($post->tags))
                $struct['mt_tags'] = "";
            else
                $struct['mt_tags'] = implode(", ", array_keys($post->tags));

            return $struct;
        }

        public function metaWeblog_editPost_preQuery($struct, $post = null) {
            if (isset($struct['mt_tags']))
                $_POST['tags'] = $struct['mt_tags'];
            else if (isset($post->tags))
                $_POST['tags'] = $post->unlinked_tags;
            else
                $_POST['tags'] = '';
        }

        static function clean_name($name) {
            return is_string($name) ? trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', strip_tags($name))) : '' ;
        }

        static function load_tags($value) {
            if (strlen((string) $value) > 65535)
                return array();

            try {
                $loaded = (array) YAML::loadString($value);
            } catch (Throwable $e) {
                return array();
            }

            $tags = array();
            foreach ($loaded as $name => $clean)
                if (is_scalar($clean) and ($name = self::clean_name((string) $name)) !== '')
                    $tags[$name] = (string) $clean;

            return $tags;
        }

        static function linked_tags($tags) {
            if (empty($tags))
                return array();

            $linked = array();
            foreach ($tags as $tag => $clean)
                $linked[] = '<a href="'.url('tag/'.urlencode($clean), MainController::current()).'" rel="tag">'.fix($tag).'</a>';

            return $linked;
        }

        public function post_list_related_attr($attr, $post) {
            if (Route::current()->action != 'view' or empty($post->tags)) return;

            $matches = array();
            foreach (array_diff($post->tags, array('')) as $clean)
                $matches = array_merge($matches, self::yaml_matches($clean));

            if (empty($matches)) return;

            $ids = SQL::current()->select('post_attributes',
                                          'post_id',
                                          array('name' => 'tags',
                                                'value like' => $matches,
                                                'post_id not' => $post->id))->grab('post_id');
            if (empty($ids)) return;

            $found = Post::find(array('placeholders' => true,
                                      'where' => array('id' => $ids),
                                      'order' => 'created_at DESC, id DESC'));
            $posts = array_slice($found[0], 0, 5);
            if (empty($posts)) return;

            $output = '<ul class="related_posts">
                       <h3>Related Posts:</h3>';
            foreach ($posts as $p) {
                $post = new Post($p['id']);
                $output.= '<li><h5><a href="'.$post->url().'">'.$post->title().'</a></h5></li>';
            }
            $output.= "</ul>";

            return $output;
        }

        public function post($post) {
            $tags = !empty($post->tags) ? self::load_tags($post->tags) : array() ;
            ksort($tags, SORT_STRING);
            $post->tags = $tags;
            $post->linked_tags = self::linked_tags($post->tags);
        }

        public function sort_tags_name_asc($a, $b) {
            return $this->mb_strcasecmp($a["name"], $b["name"], "UTF-8");
        }

        public function sort_tags_name_desc($a, $b) {
            return $this->mb_strcasecmp($b["name"], $a["name"], "UTF-8");
        }

        public function sort_tags_popularity_asc($a, $b) {
            return $a['popularity'] <=> $b['popularity'];
        }

        public function sort_tags_popularity_desc($a, $b) {
            return $b['popularity'] <=> $a['popularity'];
        }

        private function mb_strcasecmp($str1, $str2, $encoding = null) {
            if (null === $encoding)
                $encoding = mb_internal_encoding();
            $str1 = preg_replace("/[[:punct:]]+/", "", $str1);
            $str2 = preg_replace("/[[:punct:]]+/", "", $str2);
            return substr_compare(mb_strtoupper($str1, $encoding), mb_strtoupper($str2, $encoding), 0);
        }

        public function list_tags($limit = 10, $order_by = "popularity", $order = "desc") {
            $sql = SQL::current();

            $attrs = $sql->select("posts",
                                  "post_attributes.value",
                                  array("post_attributes.name" => "tags", Post::statuses(), Post::feathers()),
                                  null,
                                  array(),
                                  null, null, null,
                                  array(array("table" => "post_attributes",
                                              "where" => "post_id = posts.id")));

            $tags = array();
            $names = array();
            while ($attr = $attrs->fetchObject()) {
                $post_tags = self::load_tags($attr->value);

                $tags = array_merge($tags, $post_tags);

                foreach ($post_tags as $name => $clean)
                    $names[] = $name;
            }

            if (empty($tags))
                return array();

            $popularity = array_count_values($names);

            $list = array();
            foreach ($popularity as $name => $number)
                $list[$name] = array("name" => $name,
                                     "popularity" => $number,
                                     "percentage" => $number / array_sum($popularity),
                                     "url" => urlencode($tags[$name]),
                                     "clean" => $tags[$name]);

            usort($list, array($this, "sort_tags_".$order_by."_".$order));

            return ($limit) ? array_slice($list, 0, $limit) : $list ;
        }

        static function yaml_match($name) {
            return '%: '.substr(YAML::dump(array((string) $name)), strlen("---\n- ")).'%';
        }

        # Slugs such as "true" or "007" were written without quotes before 2.13.
        static function yaml_matches($name) {
            $match = self::yaml_match($name);
            if (strpos($match, '%: !!str ') !== 0)
                return array($match);

            return array($match, '%: '.$name."\n%");
        }

        public function tagsJS() {
            $config = Config::current();
?>//<script>
            $(function(){
                function scanTags(){
                    var tags = $("#tags").val()
                    $(".tags_select a").each(function(){
                        if (tags && tag_pattern($(this).text()).test(tags))
                            $(this).addClass("tag_added")
                        else
                            $(this).removeClass("tag_added")
                    })
                }

                scanTags()

                $("#tags").on("keyup", scanTags)

                $(".tag_cloud > span").on("mouseover", function(){
                    $(this).find(".controls").css("opacity", 1)
                }).on("mouseout", function(){
                    $(this).find(".controls").css("opacity", 0)
                })

                $(".tag_cloud span a").draggable({
                    zIndex: 100,
                    revert: true
                });

                $(".post_tags tbody tr[id^=post_]").droppable({
                    accept: ".tag_cloud span a",
                    tolerance: "pointer",
                    activeClass: "active",
                    hoverClass: "hover",
                    drop: function(ev, ui) {
                        var post_id = $(this).attr("id").replace(/post_/, "");
                        var self = this;

                        $.ajax({
                            type: "post",
                            dataType: "json",
                            url: "<?php echo $config->chyrp_url; ?>/includes/ajax.php",
                            data: {
                                action: "tag_post",
                                hash: $("meta[name=chyrp-hash]").attr("content"),
                                post: post_id,
                                name: $(ui.draggable).text()
                            },
                            beforeSend: function(){
                                $(self).loader()
                            },
                            success: function(json){
                                $(self).loader(true)
                                $(self).find("td.tags").append($(document.createElement("a")).attr("href", json.url).addClass("tag dropped").text(json.tag), " ")
                            }
                        });
                    }
                });
            })

            function tag_pattern(name) {
                return new RegExp("(, ?|^)"+ name.replace(/[.*+?^${}()|[\]\\\/-]/g, "\\$&") +"(, ?|$)")
            }

            function add_tag(name) {
                if (tag_pattern(name).test($("#tags").val())) {
                    $("#tags").val($("#tags").val().replace(tag_pattern(name), function(match, before, after){
                        if (before && after)
                            return ", "
                        else
                            return ""
                    }))

                    $(".tags_select a").each(function(){
                        if ($(this).text() == name)
                            $(this).removeClass("tag_added")
                    })
                } else {
                    if ($("#tags").val() == "")
                        $("#tags").val(name)
                    else
                        $("#tags").val($("#tags").val().replace(/(, ?)?$/, "") +", "+ name)

                    $(".tags_select a").each(function(){
                        if ($(this).text() == name)
                            $(this).addClass("tag_added")
                    })
                }
            }
<?php
        }

        public function ajax_tag_post() {
            if (empty($_POST['name']) or empty($_POST['post']))
                exit("{}");

            if (!valid_key($_POST))
                show_403(__('Access Denied'), __('Invalid security key.'));

            $sql = SQL::current();

            $post = new Post($_POST['post']);
            $tag = self::clean_name($_POST['name']);

            if ($tag === '' or !$post->editable())
                exit("{}");

            $tags = $sql->select("post_attributes",
                                 "value",
                                 array("name" => "tags",
                                       "post_id" => $post->id));
            if ($tags and $value = $tags->fetchColumn())
                $tags = self::load_tags($value);
            else
                $tags = array();

            $tags[$tag] = sanitize($tag);

            $sql->replace("post_attributes",
                          array("post_id", "name"),
                          array("name" => "tags",
                                "value" => YAML::dump($tags),
                                "post_id" => $post->id));

            exit(json_encode(array('url' => url('tag/'.urlencode($tags[$tag]), MainController::current()),
                                   'tag' => $tag), JSON_HEX_TAG));
        }

        function feed_item($post) {
            $config = Config::current();

            foreach ($post->tags as $tag => $clean)
                echo '        <category scheme="'.fix_xml($config->url).'/tag/" term="'.fix_xml($clean).'" label="'.fix_xml($tag)."\" />\n";
        }
    }
