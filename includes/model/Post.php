<?php
    /**
     * Class: Post
     * The Post model.
     *
     * See Also:
     *     <Model>
     */
    class Post extends Model {
        protected static $lookup = 'url';

        public $belongs_to = "user";

        # Array: $columns
        # The columns of the "posts" table. Post attributes can't use these names.
        static $columns = array('id', 'feather', 'clean', 'url', 'pinned', 'status', 'user_id', 'created_at', 'updated_at');

        # Array: $url_attrs
        # The translation array of the post URL setting to regular expressions.
        # Passed through the route_code filter.
        static $url_attrs = array('(year)'     => '([0-9]{4})',
                                  '(month)'    => '([0-9]{1,2})',
                                  '(day)'      => '([0-9]{1,2})',
                                  '(hour)'     => '([0-9]{1,2})',
                                  '(minute)'   => '([0-9]{1,2})',
                                  '(second)'   => '([0-9]{1,2})',
                                  '(id)'       => '([0-9]+)',
                                  '(author)'   => '([^\/]+)',
                                  '(clean)'    => '([^\/]+)',
                                  '(url)'      => '([^\/]+)',
                                  '(feather)'  => '([^\/]+)',
                                  '(feathers)' => '([^\/]+)');

        /**
         * Function: __construct
         *
         * Parameters:
         *     $post_id - The ID of the post to grab. Can be null.
         *     $options - An array of options, mostly SQL things.
         *
         * See Also:
         *     <Model::grab>
         */
        public function __construct($post_id = null, $options = array()) {
            if (!isset($post_id) and empty($options)) return;

            if (isset($options["where"]) and !is_array($options["where"]))
                $options["where"] = array($options["where"]);
            elseif (!isset($options["where"]))
                $options["where"] = array();

            $has_status = false;
            foreach ($options["where"] as $key => $val)
                if (is_int($key) and substr_count($val, "status") or $key == "status")
                    $has_status = true;

            if (!XML_RPC) {
                if (empty($options['all_feathers']))
                    $options['where'][] = self::feathers();

                if (!$has_status)
                    $options['where'][] = (ADMIN and !empty($options['drafts'])) ? self::manageable() : self::visible(!empty($options['drafts']));
            }

            $options["left_join"][] = array("table" => "post_attributes",
                                            "where" => "post_id = posts.id");
            $options["select"] = array_merge(array("posts.*",
                                                   "post_attributes.name AS attribute_names",
                                                   "post_attributes.value AS attribute_values"),
                                             oneof(@$options["select"], array()));
            $options["ignore_dupes"] = array("attribute_names", "attribute_values");

            parent::grab($this, $post_id, $options);

            if ($this->no_results)
                return;

            $this->attribute_values = (array) $this->attribute_values;
            $this->attribute_names  = (array) $this->attribute_names;

            $this->attributes = ($this->attribute_names) ?
                                    array_combine($this->attribute_names, $this->attribute_values) :
                                    array() ;

            $this->filtered = (!isset($options["filter"]) or $options["filter"]) and !XML_RPC;
            $this->slug = $this->url;

            fallback($this->clean, $this->url);

            foreach($this->attributes as $key => $val)
                if (!empty($key) and !in_array($key, self::$columns))
                    $this->$key =  $val;

            Trigger::current()->filter($this, "post");

            if ($this->filtered)
                $this->filter();
        }

        /**
         * Function: find
         *
         * Parameters:
         *     $options - An array of options, mostly SQL things.
         *     $options_for_object - An array of options for the instantiation of the model.
         *     $debug - Not used.
         *
         * See Also:
         *     <Model::search>
         */
        static function find($options = array(), $options_for_object = array(), $debug = false) {
            if (isset($options["where"]) and !is_array($options["where"]))
                $options["where"] = array($options["where"]);
            elseif (!isset($options["where"]))
                $options["where"] = array();

            $has_status = false;
            foreach ($options["where"] as $key => $val)
                if ((is_int($key) and substr_count($val, "status")) or $key === "status")
                    $has_status = true;

            if (!XML_RPC) {
                $options["where"][] = self::feathers();

                if (!$has_status)
                    $options['where'][] = (ADMIN and !empty($options['drafts'])) ? self::manageable() : self::visible(!empty($options['drafts']));
            }

            $options["left_join"][] = array("table" => "post_attributes",
                                            "where" => "post_id = posts.id");
            $options["select"] = array_merge(array("posts.*",
                                                   "post_attributes.name AS attribute_names",
                                                   "post_attributes.value AS attribute_values"),
                                             oneof(@$options["select"], array()));
            $options["ignore_dupes"] = array("attribute_names", "attribute_values");

            fallback($options["order"], "pinned DESC, created_at DESC, id DESC");

            return parent::search(self::class, $options, $options_for_object);
        }

        /**
         * Function: add
         * Adds a post to the database.
         *
         * Most of the function arguments will fall back to various POST values.
         *
         * Calls the @add_post@ trigger with the inserted post and extra options.
         *
         * Note: The default parameter values are empty here so that the fallbacks work properly.
         *
         * Parameters:
         *     $values - The data to insert.
         *     $clean - The sanitized URL (or empty to default to "(feather).(new post's id)").
         *     $url - The unique URL (or empty to default to "(feather).(new post's id)").
         *     $feather - The feather to post as.
         *     $user - <User> to set as the post's author.
         *     $pinned - Pin the post?
         *     $status - Post status
         *     $created_at - New @created_at@ timestamp for the post.
         *     $updated_at - New @updated_at@ timestamp for the post, or @false@ to not updated it.
         *     $trackbacks - URLs separated by " " to send trackbacks to.
         *     $pingbacks - Send pingbacks?
         *     $options - Options for the post.
         *
         * Returns:
         *     The newly created <Post>.
         *
         * See Also:
         *     <update>
         */
        static function add($values     = array(),
                            $clean      = "",
                            $url        = "",
                            $feather    = null,
                            $user       = null,
                            $pinned     = null,
                            $status     = "",
                            $created_at = null,
                            $updated_at = null,
                            $trackbacks = "",
                            $pingbacks  = true,
                            $options    = array()) {
            $user_id = ($user instanceof User) ? $user->id : $user ;

            $sql = SQL::current();
            $trigger = Trigger::current();

            fallback($feather,    oneof(@$_POST['feather'], ""));
            fallback($user_id,    Visitor::current()->id);
            fallback($pinned,     (int) !empty($_POST['pinned']));
            fallback($status,     (isset($_POST['draft'])) ? "draft" : oneof(@$_POST['status'], "public"));
            fallback($created_at, (!empty($_POST['created_at']) and
                                  (!isset($_POST['original_time']) or $_POST['created_at'] != $_POST['original_time'])) ?
                                      datetime($_POST['created_at']) :
                                      datetime());
            fallback($updated_at, oneof(@$_POST['updated_at'], $created_at));
            fallback($trackbacks, oneof(@$_POST['trackbacks'], ""));
            fallback($options,    oneof(@$_POST['option'], array()));
            $options = self::named_options($options);

            $url = self::check_url(isset($url) ? $url : $clean);

            if (isset($_POST['bookmarklet'])) {
                $trigger->filter($values, "bookmarklet_submit_values");
                $trigger->filter($options, "bookmarklet_submit_options");
            }

            $new_values = array("feather"    => $feather,
                                "user_id"    => $user_id,
                                "pinned"     => $pinned,
                                "status"     => $status,
                                "clean"      => $clean,
                                'url'        => ((string) $url === '') ? null : $url,
                                "created_at" => $created_at,
                                "updated_at" => $updated_at);

            $trigger->filter($new_values, "before_add_post");

            $sql->insert("posts", $new_values);

            $id = $sql->latest("posts");

            if (empty($clean) or empty($url))
                $sql->update("posts",
                             array("id"    => $id),
                             array("clean" => $feather.".".$id,
                                   'url'   => self::check_url($feather.'.'.$id, $id)));

            # Insert the post attributes.
            foreach (array_merge($options, $values) as $name => $value)
                $sql->insert("post_attributes",
                             array("post_id" => $id,
                                   "name"    => $name,
                                   "value"   => $value));

            $post = new self($id, array('where' => array('status IS NOT NULL'), 'all_feathers' => true));

            if ($post->status == 'public')
                $post->send_pings($trackbacks, $pingbacks);
            elseif (trim($trackbacks) !== '')
                $sql->insert('post_attributes', array('post_id' => $id, 'name' => 'pending_trackbacks', 'value' => $trackbacks));

            $post->redirect = isset($_POST['bookmarklet']) ? url('/admin/?action=bookmarklet&done') :
                              ($post->visible_to(Visitor::current()) ? $post->url() : false);

            $trigger->call("add_post", $post, $options);

            return $post;
        }

        /**
         * Function: named_options
         * Returns the options that can be saved as attributes of a post, without those that have the name of a
         * column or one that can't be the name of an element in an export.
         *
         * Parameters:
         *     $options - An array of options, as name => value.
         */
        private static function named_options($options) {
            if (!is_array($options))
                return array();

            $options = array_diff_key($options, array_flip(array_merge(self::$columns, array('pending_trackbacks'))));

            return array_filter($options, array(self::class, 'is_attribute_name'), ARRAY_FILTER_USE_KEY);
        }

        /**
         * Function: is_attribute_name
         * Can this be the name of an attribute? It has to be one for an element in an export too.
         *
         * Parameters:
         *     $name - The name to check.
         */
        static function is_attribute_name($name) {
            return (bool) preg_match('/^[a-z_][a-z0-9_.-]*$/iD', (string) $name);
        }

        /**
         * Function: update
         * Updates a post with the given attributes.
         *
         * Most of the function arguments will fall back to various POST values.
         *
         * Parameters:
         *     $values - An array of data to set for the post.
         *     $user - <User> to set as the post's author.
         *     $pinned - Pin the post?
         *     $status - Post status
         *     $clean - A new clean URL for the post.
         *     $url - A new URL for the post.
         *     $created_at - New @created_at@ timestamp for the post.
         *     $updated_at - New @updated_at@ timestamp for the post, or @false@ to not updated it.
         *     $options - Options for the post.
         *
         * See Also:
         *     <add>
         */
        public function update($values     = null,
                               $user       = null,
                               $pinned     = null,
                               $status     = null,
                               $clean      = null,
                               $url        = null,
                               $created_at = null,
                               $updated_at = null,
                               $options    = null) {
            if ($this->no_results)
                return false;

            $trigger = Trigger::current();

            $user_id = ($user instanceof User) ? $user->id : $user ;
            $given = (array) $values;

            fallback($values,     array_combine($this->attribute_names, $this->attribute_values));
            fallback($user_id,    $this->user_id);
            fallback($pinned,     (int) !empty($_POST['pinned']));
            fallback($status,     (isset($_POST['draft'])) ? "draft" : oneof(@$_POST['status'], $this->status));
            fallback($clean,      $this->clean);
            fallback($url,        oneof(@$_POST['slug'], $this->feather.".".$this->id));
            fallback($created_at, (!empty($_POST['created_at'])) ? datetime($_POST['created_at']) : $this->created_at);
            if ($updated_at === false)
                $updated_at = $this->updated_at;
            else
                fallback($updated_at, oneof(@$_POST['updated_at'], datetime()));

            fallback($options,    oneof(@$_POST['option'], array()));
            $options = self::named_options($options);

            if ((string) $url !== (string) $this->url) { # If they edited the slug, the clean URL should change too.
                $clean = $url;
                $url = self::check_url($url, $this->id);
            }

            $old = clone $this;

            # Update all values of this post.
            foreach (array("user_id", "pinned", "status", "url", "created_at", "updated_at") as $attr)
                $this->$attr = $$attr;

            $new_values = array("pinned"     => $pinned,
                                "status"     => $status,
                                "clean"      => $clean,
                                "url"        => $url,
                                "created_at" => $created_at,
                                "updated_at" => $updated_at);

            $trigger->filter($new_values, "before_update_post");

            $sql = SQL::current();
            $sql->update("posts",
                         array("id" => $this->id),
                         $new_values);

            # Insert the post attributes.
            foreach (array_merge($values, $options, $given) as $name => $value)
                if ($sql->count("post_attributes", array("post_id" => $this->id, "name" => $name)))
                    $sql->update("post_attributes",
                                 array("post_id" => $this->id,
                                       "name" => $name),
                                 array("value" => $this->$name = $value));
                else
                    $sql->insert("post_attributes",
                                 array("post_id" => $this->id,
                                       "name" => $name,
                                       "value" => $this->$name = $value));

            $trackbacks = (isset($_POST['trackbacks']) and is_string($_POST['trackbacks'])) ? trim($_POST['trackbacks']) : null ;
            if (isset($trackbacks)) {
                $sql->delete('post_attributes', array('post_id' => $this->id, 'name' => 'pending_trackbacks'));
                if ($trackbacks !== '')
                    $sql->insert('post_attributes', array('post_id' => $this->id, 'name' => 'pending_trackbacks', 'value' => $trackbacks));
            }

            if ($old->status != 'public' and $status == 'public')
                self::send_pending_pings($this->id);
            elseif ($status == 'public' and !empty($trackbacks))
                self::send_pending_pings($this->id, false);

            $trigger->call("update_post", $this, $old, $options);
        }

        /**
         * Function: publish_scheduled
         * Makes scheduled posts whose time has come public, and sends their pings.
         */
        static function publish_scheduled() {
            $sql = SQL::current();
            $due = $sql->select('posts', 'id', array('created_at <=' => datetime(), 'status' => 'scheduled'));
            if (!$due)
                return;

            foreach ($due->fetchAll() as $post) {
                $published = $sql->update('posts', array('id' => $post['id'], "status = 'scheduled'"), array('status' => 'public'));
                if ($published and $published->affected())
                    self::send_pending_pings($post['id']);
            }
        }

        /**
         * Function: send_pending_pings
         * Sends the trackbacks a public post is waiting to send and, unless told not to, its pingbacks.
         *
         * Parameters:
         *     $post_id - The post's ID.
         *     $pingbacks - Send pingbacks too?
         */
        static function send_pending_pings($post_id, $pingbacks = true) {
            unset(Model::$caches['post'][$post_id]);
            $post = new self($post_id, array('drafts' => true));
            if ($post->no_results or $post->status != 'public')
                return;

            $trackbacks = isset($post->attributes['pending_trackbacks']) ? $post->attributes['pending_trackbacks'] : '' ;
            SQL::current()->delete('post_attributes', array('post_id' => $post->id, 'name' => 'pending_trackbacks'));
            $post->send_pings($trackbacks, $pingbacks);
        }

        /**
         * Function: send_pings
         * Sends trackbacks to the given addresses and, if pingbacks are turned on, pingbacks to the addresses in the
         * post's fields. Does nothing unless the post is public.
         *
         * Parameters:
         *     $trackbacks - Comma-separated trackback addresses.
         *     $pingbacks - Send pingbacks?
         */
        public function send_pings($trackbacks = '', $pingbacks = true) {
            if ($this->no_results or $this->status != 'public' or !in_array($this->feather, Config::current()->enabled_feathers))
                return;

            $urls = array_diff(array_unique(array_map('strip_tags', array_map('trim', explode(',', (string) $trackbacks)))), array(''));
            foreach ($urls as $url)
                trackback_send($this, $url);

            if (Config::current()->send_pingbacks and $pingbacks)
                foreach ($this->attributes as $name => $value)
                    if ($name != 'pending_trackbacks' and is_string($value))
                        send_pingbacks($value, $this);
        }

        /**
         * Function: delete
         *
         * Parameters:
         *     $id - The ID of the post to delete.
         *
         * See Also:
         *     <Model::destroy>
         */
        static function delete($id) {
            parent::destroy(self::class, $id, new self($id, array('where' => array('status IS NOT NULL'), 'all_feathers' => true,
                                                                  'filter' => false)));
            SQL::current()->delete("post_attributes", array("post_id" => $id));
        }

        /**
         * Function: deletable
         * Checks if the <User> can delete the post.
         *
         * Parameters:
         *     $user - The <User> to check. Defaults to the current visitor.
         */
        public function deletable(?User $user = null) {
            if ($this->no_results)
                return false;

            fallback($user, Visitor::current());
            if ($user->group->can("delete_post"))
                return true;

            return ($this->status == "draft" and $user->group->can("delete_draft")) or
                   ($user->group->can('delete_own_post') and $user->owns($this)) or
                   (($user->group->can('delete_own_draft') and $this->status == 'draft') and $user->owns($this));
        }

        /**
         * Function: editable
         * Checks if the <User> can edit the post.
         *
         * Parameters:
         *     $user - The <User> to check. Defaults to the current visitor.
         */
        public function editable(?User $user = null) {
            if ($this->no_results)
                return false;

            fallback($user, Visitor::current());
            if ($user->group->can("edit_post"))
                return true;

            return ($this->status == "draft" and $user->group->can("edit_draft")) or
                   ($user->group->can('edit_own_post') and $user->owns($this)) or
                   (($user->group->can('edit_own_draft') and $this->status == 'draft') and $user->owns($this));
        }

        /**
         * Function: any_editable
         * Checks if the <Visitor> can edit any posts.
         */
        static function any_editable() {
            $visitor = Visitor::current();
            $sql = SQL::current();

            # Can they edit posts?
            if ($visitor->group->can("edit_post"))
                return true;

            # Can they edit drafts?
            if ($visitor->group->can("edit_draft") and
                $sql->count("posts", array("status" => "draft")))
                return true;

            if (!logged_in())
                return false;

            # Can they edit their own posts, and do they have any?
            if ($visitor->group->can("edit_own_post") and
                $sql->count("posts", array("user_id" => $visitor->id)))
                return true;

            # Can they edit their own drafts, and do they have any?
            if ($visitor->group->can("edit_own_draft") and
                $sql->count("posts", array("status" => "draft", "user_id" => $visitor->id)))
                return true;

            return false;
        }

        /**
         * Function: any_deletable
         * Checks if the <Visitor> can delete any posts.
         */
        static function any_deletable() {
            $visitor = Visitor::current();
            $sql = SQL::current();

            # Can they delete posts?
            if ($visitor->group->can("delete_post"))
                return true;

            # Can they delete drafts?
            if ($visitor->group->can("delete_draft") and
                $sql->count("posts", array("status" => "draft")))
                return true;

            if (!logged_in())
                return false;

            # Can they delete their own posts, and do they have any?
            if ($visitor->group->can("delete_own_post") and
                $sql->count("posts", array("user_id" => $visitor->id)))
                return true;

            # Can they delete their own drafts, and do they have any?
            if ($visitor->group->can("delete_own_draft") and
                $sql->count("posts", array("status" => "draft", "user_id" => $visitor->id)))
                return true;

            return false;
        }

        /**
         * Function: exists
         * Checks if a post exists.
         *
         * Parameters:
         *     $post_id - The post ID to check
         *
         * Returns:
         *     true - if a post with that ID is in the database.
         */
        static function exists($post_id) {
            return SQL::current()->count("posts", array("id" => $post_id)) == 1;
        }

        /**
         * Function: check_url
         * Checks if a given clean URL is already being used as another post's URL.
         *
         * Parameters:
         *     $clean - The clean URL to check.
         *     $id - The ID of the post to leave out, if it's being edited.
         *
         * Returns:
         *     The unique version of the passed clean URL. If it's not used, it's the same as $clean. If it is, a number is appended.
         */
        static function check_url($clean, $id = 0) {
            $url = unused_url('posts', $clean, $id);

            for ($number = 2; self::is_folder($url); $number++)
                $url = unused_url('posts', $clean.'-'.$number, $id);

            return $url;
        }

        /**
         * Function: is_folder
         * Would a post with this URL have the address of a folder of this Chyrp, which the web server doesn't pass on?
         *
         * Parameters:
         *     $url - The URL of the post, as in <check_url>.
         */
        static function is_folder($url) {
            $config = Config::current();
            $post_url = trim((string) $config->post_url, '/');

            if ((string) $url === '' or strpos($post_url, '(url)') === false or $config->url !== $config->chyrp_url)
                return false;

            $path = str_replace('(url)', $url, $post_url);
            return (strpos($path, '(') === false and is_dir(MAIN_DIR.'/'.$path));
        }

        /**
         * Function: url
         * Returns a post's URL.
         */
        public function url() {
            if ($this->no_results)
                return false;

            $config = Config::current();

            if (!$config->clean_urls)
                return $config->url."/?action=view&amp;url=".urlencode($this->url);

            $login = (strpos($config->post_url, "(author)") !== false) ? $this->user->login : null ;
            $vals = array(when("Y", $this->created_at),
                          when("m", $this->created_at),
                          when("d", $this->created_at),
                          when("H", $this->created_at),
                          when("i", $this->created_at),
                          when("s", $this->created_at),
                          $this->id,
                          urlencode($login),
                          urlencode($this->clean),
                          urlencode($this->url),
                          urlencode($this->feather),
                          urlencode(pluralize($this->feather)));

            Trigger::current()->filter($vals, "url_vals", $this);
            return $config->url."/".str_replace(array_keys(self::$url_attrs), $vals, $config->post_url);
        }

        /**
         * Function: with_filters
         * Returns the post with its text filtered, loading it again if this one isn't. Drafts are
         * included for visitors who can view them.
         */
        private function with_filters() {
            return $this->filtered ? $this : new self($this->id, array('drafts' => true)) ;
        }

        /**
         * Function: title_from_excerpt
         * Generates an acceptable Title from the post's excerpt.
         *
         * Returns:
         *     The post's excerpt. filtered -> first line -> ftags stripped -> truncated to 75 characters -> normalized.
         */
        public function title_from_excerpt() {
            if ($this->no_results)
                return false;

            $post = $this->with_filters();

            $excerpt = $post->excerpt();
            Trigger::current()->filter($excerpt, "title_from_excerpt");

            $split_lines = explode("\n", (string) $excerpt);
            $first_line = $split_lines[0];

            $stripped = strip_tags($first_line); # Strip all HTML
            $truncated = truncate($stripped, 75); # Truncate the excerpt to 75 characters
            $normalized = normalize($truncated); # Trim and normalize whitespace

            return $normalized;
        }

        /**
         * Function: title
         * Returns the given post's title, provided by its Feather.
         */
        public function title() {
            if ($this->no_results)
                return false;

            $post = $this->with_filters();

            $title = Feathers::$instances[$this->feather]->title($post);
            return Trigger::current()->filter($title, "title", $post);
        }


        /**
         * Function: excerpt
         * Returns the given post's excerpt, provided by its Feather.
         */
        public function excerpt() {
            if ($this->no_results)
                return false;

            $post = $this->with_filters();

            $excerpt = Feathers::$instances[$this->feather]->excerpt($post);
            return Trigger::current()->filter($excerpt, "excerpt", $post);
        }


        /**
         * Function: feed_content
         * Returns the given post's Feed content, provided by its Feather.
         */
        public function feed_content() {
            if ($this->no_results)
                return false;

            $post = $this->with_filters();

            $feed_content = Feathers::$instances[$this->feather]->feed_content($post);
            return Trigger::current()->filter($feed_content, "feed_content", $post);
        }

        /**
         * Function: next
         * Returns:
         *     The next post (the post made before this one).
         */
        public function next() {
            if ($this->no_results)
                return false;

            if (isset($this->next))
                return $this->next;

            return $this->next = new self(null, array('where' => array('created_at <' => $this->created_at,
                                                                       self::visible($this->status == 'draft')),
                                                      "order" => "created_at DESC, id DESC"));
        }

        /**
         * Function: prev
         * Returns:
         *     The previous post (the post made after this one).
         */
        public function prev() {
            if ($this->no_results)
                return false;

            if (isset($this->prev))
                return $this->prev;

            return $this->prev = new self(null, array('where' => array('created_at >' => $this->created_at,
                                                                       self::visible($this->status == 'draft')),
                                                      "order" => "created_at ASC, id ASC"));
        }

        /**
         * Function: theme_exists
         * Checks if the current post's feather theme file exists.
         */
        public function theme_exists() {
            return !$this->no_results and Theme::current()->file_exists("feathers/".$this->feather);
        }

        /**
         * Function: filter
         * Filters the post attributes through filter_post and any Feather filters.
         */
        private function filter() {
            $trigger = Trigger::current();
            $class = camelize($this->feather);

            $trigger->filter($this, "filter_post");

            if (isset(Feathers::$custom_filters[$class])) # Run through feather-specified filters, first.
                foreach (Feathers::$custom_filters[$class] as $custom_filter) {
                    $varname = $custom_filter["field"]."_unfiltered";
                    if (!isset($this->$varname))
                        $this->$varname = @$this->{$custom_filter['field']};

                    $this->{$custom_filter['field']} = call_user_func_array(array(Feathers::$instances[$this->feather], $custom_filter['name']),
                                                                            array($this->{$custom_filter['field']}, $this));
                }

            if (isset(Feathers::$filters[$class])) # Now actually filter it.
                foreach (Feathers::$filters[$class] as $filter) {
                    $varname = $filter["field"]."_unfiltered";
                    if (!isset($this->$varname))
                        $this->$varname = @$this->{$filter['field']};

                    if (isset($this->{$filter["field"]}) and !empty($this->{$filter["field"]})) {
                        $trigger->filter($this->{$filter["field"]}, $filter["name"], $this);
                    }
                }
        }

        /**
         * Function: trackback_url
         * Returns the posts trackback URL.
         */
        public function trackback_url() {
            if ($this->no_results) return
                false;

            return Config::current()->chyrp_url."/includes/trackback.php?id=".$this->id;
        }

        /**
         * Function: from_url
         * Attempts to grab a post from its clean URL.
         *
         * Parameters:
         *     $attrs - The values of the attributes in the post URL setting, by name. Defaults to @$_GET@.
         *     $options - An array of options for the instantiation of the post.
         */
        static function from_url($attrs = null, $options = array()) {
            fallback($attrs, $_GET);

            $where = array();
            $times = array("year", "month", "day", "hour", "minute", "second");

            preg_match_all("/\(([^\)]+)\)/", Config::current()->post_url, $matches);
            $params = array();
            foreach ($matches[1] as $attr)
                if (in_array($attr, $times))
                    $where[strtoupper($attr)."(created_at)"] = $attrs[$attr];
                elseif ($attr == "author") {
                    $user = User::named($attrs['author']);
                    $where['user_id'] = $user ? $user->id : 0;
                } elseif ($attr == "feathers")
                    $where["feather"] = depluralize($attrs['feathers']);
                else {
                    $tokens = array($where, $params, $attr);
                    Trigger::current()->filter($tokens, "post_url_token");
                    list($where, $params, $attr) = $tokens;

                    if ($attr !== null) {
                        if (!isset($attrs[$attr]))
                            continue;

                        $where[$attr] = $attrs[$attr];
                    }
                }

            return new self(null, array_merge($options, array("where" => $where, "params" => $params)));
        }

        /**
         * Function: statuses
         * Returns a SQL query "chunk" for the "status" column permissions of a user.
         *
         * Parameters:
         *     $start - An array of additional statuses to allow; "registered_only", "private" and "scheduled" are added deterministically.
         *     $user - The <User>. Defaults to the <Visitor>.
         */
        static function statuses($start = array(), ?User $user = null) {
            fallback($user, Visitor::current());

            $statuses = array_merge(array("public"), $start);

            if (!empty($user->id))
                $statuses[] = "registered_only";

            if ($user->group->can('view_private'))
                $statuses[] = "private";

            if ($user->group->can('view_scheduled'))
                $statuses[] = "scheduled";

            return "(posts.status IN ('".implode("', '", $statuses)."') OR posts.status LIKE '%{".$user->group->id."}%')".
                   (!empty($user->id) ? " OR (posts.status LIKE '%{%' AND posts.user_id = ".(int) $user->id.')' : '');
        }

        /**
         * Function: visible
         * Returns a SQL query "chunk" for the posts a user can view.
         *
         * Parameters:
         *     $drafts - Include the drafts they can view: everyone's, only their own, or none?
         *     $user - The <User>. Defaults to the <Visitor>.
         */
        static function visible($drafts = false, ?User $user = null) {
            fallback($user, Visitor::current());

            if (!$drafts)
                return self::statuses(array(), $user);

            if ($user->group->can('view_draft'))
                return self::statuses(array('draft'), $user);

            return self::statuses(array(), $user).
                   ((!empty($user->id) and $user->group->can('view_own_draft')) ?
                       " OR (posts.status = 'draft' AND posts.user_id = ".(int) $user->id.')' :
                       '');
        }

        /**
         * Function: manageable
         * Returns a SQL query "chunk" for the posts a user can view in the admin: those of <visible>, and posts
         * for any group if they can view private posts and also edit or delete posts.
         *
         * Parameters:
         *     $user - The <User>. Defaults to the <Visitor>.
         */
        static function manageable(?User $user = null) {
            fallback($user, Visitor::current());

            return self::visible(true, $user).
                   (($user->group->can('view_private') and $user->group->can('edit_post', 'delete_post')) ?
                       " OR posts.status LIKE '%{%'" :
                       '');
        }

        /**
         * Function: visible_to
         * Checks if a user can view the post.
         *
         * Parameters:
         *     $user - The <User>.
         */
        public function visible_to($user) {
            if ($this->no_results or !$user->group->can('view_site'))
                return false;

            return (bool) SQL::current()->count('posts', array('id' => $this->id, self::visible(true, $user)));
        }

        /**
         * Function: manageable_by
         * Checks if a user can view the post in the admin.
         *
         * Parameters:
         *     $user - The <User>.
         */
        public function manageable_by($user) {
            return (!$this->no_results and
                    SQL::current()->count('posts', array('id' => $this->id, self::manageable($user))));
        }

        /**
         * Function: admin_url
         * Returns the address to link to in the admin: the post's own, or the page to edit or delete it if the
         * visitor can view it only in the admin.
         */
        public function admin_url() {
            if (strpos((string) $this->status, '{') === false or $this->visible_to(Visitor::current()))
                return $this->url();

            return Config::current()->chyrp_url.'/admin/?action='.($this->editable() ? 'edit_post' : 'delete_post').'&amp;id='.$this->id;
        }

        /**
         * Function: feathers
         * Returns a SQL query "chunk" for the "feather" column so that it matches enabled feathers.
         */
        static function feathers() {
            return "posts.feather IN ('".implode("', '", Config::current()->enabled_feathers)."')";
        }

        /**
         * Function: sorting
         * Returns the columns a list of posts in the admin can be sorted by, for a <Sorting>.
         */
        static function sorting() {
            return array('title'  => array('sql' => "LOWER(COALESCE((SELECT MIN(value) FROM __post_attributes WHERE post_id = __posts.id AND name = 'title'), (SELECT MIN(value) FROM __post_attributes WHERE post_id = __posts.id AND name = 'name'), (SELECT MIN(value) FROM __post_attributes WHERE post_id = __posts.id AND name = 'quote'), ''))"),
                         'posted' => array('sql' => '__posts.created_at', 'first' => 'desc'),
                         'status' => array('sql' => '__posts.status'),
                         'author' => array('sql' => "LOWER(COALESCE((SELECT CASE WHEN full_name IS NULL OR full_name = '' THEN login ELSE full_name END FROM __users WHERE __users.id = __posts.user_id), ''))"));
        }

        /**
         * Function: author
         * Returns a post's author. Example: $post->author->name
         */
        public function author() {
            if ($this->no_results)
                return false;

            $author = array("nick"    => $this->user->login,
                            "name"    => oneof($this->user->full_name, $this->user->login),
                            "website" => $this->user->website,
                            "email"   => $this->user->email,
                            "joined"  => $this->user->joined_at,
                            "group"   => $this->user->group->name);

            return (object) $author;
        }

        /**
         * Function: featured_image
         *
         * Parameters:
         *     $width - Maximum width of the image, in pixels.
         *     $order - Which of the uploaded images in the post's body to select, starting at 0.
         *     $html - Return an image tag? If @false@, only the address of the image is returned.
         *
         * Returns:
         *     A selected post image. Usage: $post->featured_image
         */
        public function featured_image($width = 210, $order = 0, $html = true) {
            $config = Config::current();

            $pattern = '/<img[^>]+src=[\'"]' . preg_quote($config->chyrp_url.$config->uploads_path, '/') . '([^\'"]+)[\'"][^>]*>/i';
            $output = preg_match_all($pattern, $this->body, $matches);

            $image = $matches[1][$order];
            if (empty($image)) return;

            if (!$html) return $config->chyrp_url.'/includes/thumb.php?file=..'.$config->uploads_path.urlencode($image).'&amp;max_width='.$width;
            else return '<img src="'.$config->chyrp_url.'/includes/thumb.php?file=..'.$config->uploads_path.urlencode($image).'&amp;max_width='.$width.'" alt="'.fix($this->title, true).'" class="featured_image" />';
        }

        /**
         * Function: user
         * Returns a post's user. Example: $post->user->login
         *
         * !! DEPRECATED AFTER 2.0 !!
         */
        public function user() {
            deprecated(debug_backtrace(), "\$post.user", "2.0", "\$post.author");
            return self::author();
        }

        /**
         * Function: groups
         * Lists the groups who can view the post if the post's status is specific to certain groups.
         */
        public function groups() {
            if ($this->no_results)
                return false;

            preg_match_all("/\{([0-9]+)\}/", $this->status, $groups, PREG_PATTERN_ORDER);
            if (empty($groups[1]))
                return false;

            $names = array();
            foreach ($groups[1] as $group_id) {
                $group = new Group($group_id);
                $names[] = fix($group->name, true);
            }

            return list_notate($names);
        }
    }
