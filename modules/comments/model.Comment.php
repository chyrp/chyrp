<?php
    /**
     * Class: Comment
     * The model for the Comments SQL table.
     *
     * See Also:
     *     <Model>
     */
    class Comment extends Model {
        public $no_results = false;

        public $belongs_to = array("post", "user", "parent" => array("model" => "comment"));

        public $has_many = array("children" => array("model" => "comment", "by" => "parent"));

        # Array: $limits
        # The longest text a comment can have, in bytes, and the longest details of its author, in characters.
        # Imported comments can be longer.
        public static $limits = array('body' => 65536, 'author' => 250, 'author_url' => 128, 'author_email' => 128);

        /**
         * Function: __construct
         *
         * A comment longer than <$limits> isn't kept in memory for the rest of the request.
         *
         * Options:
         *     filter - Clean the comment's text and mark it up. @true@ by default.
         *     markup - With @false@, the text is cleaned but not marked up. @true@ by default, @false@ in the admin area.
         *
         * See Also:
         *     <Model::grab>
         */
        public function __construct($comment_id, $options = array()) {
            parent::grab($this, $comment_id, $options);

            if ($this->no_results)
                return;

            if (strlen((string) $this->body) + strlen((string) $this->author) + strlen((string) $this->author_url) > self::$limits['body'])
                unset(self::$caches['comment'][$this->id]);

            $this->type = self::known_type($this->type ?? $this->status);
            $this->body_unfiltered = $this->body;
            $group = ($this->user_id and !$this->user->no_results) ?
                         $this->user->group :
                         new Group(Config::current()->guest_group) ;

            $this->filtered = !isset($options["filter"]) or $options["filter"];

            $trigger = Trigger::current();

            $trigger->filter($this, "comment");

            if ($this->filtered) {
                if ($this->type == 'comment' and !$group->can('code_in_comments'))
                    $this->body = strip_tags($this->body, "<".join("><", Config::current()->allowed_comment_html).">");

                $this->body_unfiltered = $this->body;

                if ($options['markup'] ?? !ADMIN)
                    Markup::outside(function() use ($trigger) {
                        $trigger->filter($this->body, array('markup_text', 'markup_comment_text'));
                    });

                if (!$group->can('code_in_comments'))
                    $this->body = safe_html($this->body);

                $trigger->filter($this, "filter_comment");
            }
        }

        /**
         * Function: find
         * See Also:
         *     <Model::search>
         */
        static function find($options = array(), $options_for_object = array()) {
            $comments = parent::search(self::class, $options, $options_for_object);

            $trigger = Trigger::current();
            $trigger->filter($comments, "comments_process");

            return $comments;
        }

        /**
         * Function: create
         * Attempts to create a comment using the passed information. If the Akismet API key is present, it will check it.
         *
         * Parameters:
         *     $body - The comment.
         *     $author - The name of the commenter.
         *     $url - The commenter's website.
         *     $email - The commenter's email.
         *     $post - The <Post> they're commenting on.
         *     $parent - The <Comment> they're replying to.
         *     $notify - Notification on follow-up comments.
         *     $type - "trackback" or "pingback" for pings. Optional.
         */
        static function create($body, $author, $url, $email, $post, $parent, $notify, $type = null) {
            $type = self::known_type($type);
            if (!(($type == 'comment') ? self::user_can($post) : self::accepts_pings($post)))
                return;

            $config = Config::current();
            $route = Route::current();
            $visitor = Visitor::current();

            if ($type == 'comment')
                $status = $visitor->owns($post) ? 'approved' : $config->default_comment_status ;
            else
                $status = self::holds_pings() ? 'denied' : $type ;

            if (!empty($config->akismet_api_key)) {
                $akismet = new Akismet($config->url, $config->akismet_api_key);

                $akismet->setCommentContent($body);
                $akismet->setCommentAuthor($author);
                $akismet->setCommentAuthorURL($url);
                $akismet->setCommentAuthorEmail($email);
                $akismet->setPermalink($post->url());
                $akismet->setCommentType($type);
                $akismet->setReferrer($_SERVER['HTTP_REFERER']);
                $akismet->setUserIP($_SERVER['REMOTE_ADDR']);

                if ($akismet->isCommentSpam()) {
                    self::add($body,
                              $author,
                              $url,
                              $email,
                              $_SERVER['REMOTE_ADDR'],
                              $_SERVER['HTTP_USER_AGENT'],
                              "spam",
                              $post->id,
                              $visitor->id,
                              $parent,
                              $notify,
                              null,
                              null,
                              $type);

                    if ($type != 'comment')
                        return;

                    error(__("Spam Comment"), __("Your comment has been marked as spam. It has to be reviewed and/or approved by an admin.", "comments"));
                } else {
                    $comment = self::add($body,
                                         $author,
                                         $url,
                                         $email,
                                         $_SERVER['REMOTE_ADDR'],
                                         $_SERVER['HTTP_USER_AGENT'],
                                         $status,
                                         $post->id,
                                         $visitor->id,
                                         $parent,
                                         $notify,
                                         null,
                                         null,
                                         $type);

                    self::mark_up($comment->id);

                    if ($type != 'comment')
                        return $comment;

                    if (isset($_POST['ajax']))
                        exit("{ \"comment_id\": \"".$comment->id."\", \"comment_timestamp\": \"".$comment->created_at."\" }");

                    Flash::notice(__("Comment added."), $post->url()."#comments");
                }
            } else {
                $comment = self::add($body,
                                     $author,
                                     $url,
                                     $email,
                                     $_SERVER['REMOTE_ADDR'],
                                     $_SERVER['HTTP_USER_AGENT'],
                                     $status,
                                     $post->id,
                                     $visitor->id,
                                     $parent,
                                     $notify,
                                     null,
                                     null,
                                     $type);

                self::mark_up($comment->id);

                if ($type != 'comment')
                    return $comment;

                if (isset($_POST['ajax']))
                    exit("{ \"comment_id\": \"".$comment->id."\", \"comment_timestamp\": \"".$comment->created_at."\" }");

                Flash::notice(__("Comment added."), $post->url()."#comment");
            }
        }

        /**
         * Function: add
         * Adds a comment to the database.
         *
         * Parameters:
         *     $body - The comment.
         *     $author - The name of the commenter.
         *     $url - The commenter's website.
         *     $email - The commenter's email.
         *     $ip - The commenter's IP address.
         *     $agent - The commenter's user agent.
         *     $status - The new comment's status.
         *     $post - The <Post> they're commenting on.
         *     $user_id - The ID of this <User> this comment was made by.
         *     $parent - The <Comment> they're replying to.
         *     $notify - Notification on follow-up comments.
         *     $created_at - The new comment's "created" timestamp.
         *     $updated_at - The new comment's "last updated" timestamp.
         *     $type - "comment", "trackback" or "pingback". Optional, taken from the status if it's missing.
         */
        static function add($body, $author, $url, $email, $ip, $agent, $status, $post, $user_id, $parent, $notify, $created_at = null, $updated_at = null, $type = null) {
            $url = self::website($url);
            $type = self::known_type($type ?? $status);
            $status = self::status_for($status, $type);

            $values = array('body' => sanitize_html($body),
                            'author' => strip_tags($author),
                            'author_url' => strip_tags($url),
                            'author_email' => strip_tags($email),
                            'author_ip' => self::address($ip),
                            'author_agent' => $agent,
                            'status' => $status,
                            'post_id' => $post,
                            'user_id' => $user_id,
                            'parent_id' => $parent,
                            'notify' => $notify,
                            'created_at' => oneof($created_at, datetime()));

            if (!empty($updated_at) and $updated_at != '0000-00-00 00:00:00')
                $values['updated_at'] = $updated_at;

            if ($type != 'comment' and self::stores_types())
                $values['type'] = $type;

            $sql = SQL::current();
            $sql->insert('comments', $values);

            $comment_id = $sql->latest("comments");
            fallback($_SESSION['comments'], array());
            $_SESSION['comments'][] = $comment_id;

            $new = new self($comment_id, array('markup' => false));

            Trigger::current()->call("add_comment", $new);

            if (self::is_shown($status))
                self::notify(strip_tags($author), $body, $post, strip_tags($email));

            return $new;
        }

        /**
         * Function: mark_up
         * Marks up a saved comment for the first time, after this request's answer is sent. If that ends the request,
         * nobody sees it.
         *
         * Parameters:
         *     $comment_id - The comment's ID.
         */
        static function mark_up($comment_id) {
            register_shutdown_function(function() use ($comment_id) {
                session_write_close();

                while (ob_get_level() and @ob_end_flush());
                flush();

                if (function_exists('fastcgi_finish_request'))
                    fastcgi_finish_request();

                ini_set('display_errors', 0);
                new self($comment_id, array('markup' => true));
            });
        }

        public function update($body, $author, $url, $email, $status, $notify, $timestamp, $update_timestamp = true) {
            $status = self::status_for($status, $this->type);

            $sql = SQL::current();
            $sql->update("comments",
                         array("id" => $this->id),
                         array("body" => sanitize_html($body),
                               "author" => strip_tags($author),
                               'author_url' => strip_tags(self::website($url)),
                               "author_email" => strip_tags($email),
                               "status" => $status,
                               "notify" => $notify,
                               "created_at" => $timestamp,
                               "updated_at" => ($update_timestamp) ? datetime() : $this->updated_at));

            Trigger::current()->call("update_comment", $this, $body, $author, $url, $email, $status, $notify, $timestamp, $update_timestamp);
        }

        /**
         * Function: moderate
         * Changes only the comment's status, and calls the @update_comment@ trigger like <update>.
         *
         * Parameters:
         *     $status - The new status.
         */
        public function moderate($status) {
            $status = self::status_for($status, $this->type);

            SQL::current()->update('comments', array('id' => $this->id), array('status' => $status));

            Trigger::current()->call('update_comment', $this, $this->body, $this->author, $this->author_url, $this->author_email,
                                                       $status, $this->notify, $this->created_at, false);
        }

        static function delete($comment_id) {
            $trigger = Trigger::current();
            if ($trigger->exists("delete_comment"))
                $trigger->call('delete_comment', new self($comment_id, array('markup' => false)));

            SQL::current()->delete("comments", array("id" => $comment_id));
        }

        public function editable(?User $user = null) {
            if ($this->no_results)
                return false;

            fallback($user, Visitor::current());
            return ($user->group->can('edit_comment') or ($user->group->can('edit_own_comment') and $user->owns($this)));
        }

        public function deletable(?User $user = null) {
            if ($this->no_results)
                return false;

            fallback($user, Visitor::current());
            return ($user->group->can('delete_comment') or ($user->group->can('delete_own_comment') and $user->owns($this)));
        }

        /**
         * Function: any_editable
         * Checks if the <Visitor> can edit any comments.
         */
        static function any_editable() {
            $visitor = Visitor::current();

            # Can they edit comments?
            if ($visitor->group->can("edit_comment"))
                return true;

            # Can they edit their own comments, and do they have any?
            if (logged_in() and $visitor->group->can('edit_own_comment') and
                SQL::current()->count("comments", array("user_id" => $visitor->id)))
                return true;

            return false;
        }

        /**
         * Function: any_deletable
         * Checks if the <Visitor> can delete any comments.
         */
        static function any_deletable() {
            $visitor = Visitor::current();

            # Can they delete comments?
            if ($visitor->group->can("delete_comment"))
                return true;

            # Can they delete their own comments, and do they have any?
            if (logged_in() and $visitor->group->can('delete_own_comment') and
                SQL::current()->count("comments", array("user_id" => $visitor->id)))
                return true;

            return false;
        }

        /**
         * Function: too_long
         * Returns the message for a comment that is longer than <$limits>, or an empty string. A line break counts as
         * one byte. What is longer in the saved comment already can be saved again, if it isn't made longer.
         *
         * Parameters:
         *     $body - The comment.
         *     $author - The name of the commenter.
         *     $url - The commenter's website.
         *     $email - The commenter's email.
         *     $saved - The <Comment> being edited, with its text as saved.
         */
        static function too_long($body, $author, $url, $email, $saved = null) {
            $length = function($name, $value) {
                if ($name == 'body')
                    return strlen((string) $value) - substr_count((string) $value, "\r\n");

                return function_exists('mb_strlen') ? mb_strlen((string) $value, 'UTF-8') : strlen((string) $value);
            };

            $messages = array('author' => __('Author can\'t be longer than %d characters.', 'comments'),
                              'author_url' => __('Website can\'t be longer than %d characters.', 'comments'),
                              'author_email' => __('E-Mail address can\'t be longer than %d characters.', 'comments'));

            $values = array('body' => $body, 'author' => $author, 'author_url' => self::website($url), 'author_email' => $email);

            foreach ($values as $name => $value) {
                $limit = self::$limits[$name];
                $size = $length($name, $value);

                if ($size <= $limit or ($saved and $size <= $length($name, $saved->$name)))
                    continue;

                if ($name == 'body')
                    return _f('Message can\'t be longer than %s KB. This one has %s KB.',
                              array(round($limit / 1024, 1), ceil($size / 102.4) / 10), 'comments');

                return sprintf($messages[$name], $limit);
            }

            return '';
        }

        /**
         * Function: website
         * Returns a commenter's website as an http or https address, or an
         * empty string if it's empty or uses another scheme.
         *
         * Parameters:
         *     $url - The website as entered.
         */
        static function website($url) {
            $url = trim((string) $url);
            if ($url === '' or preg_match('~^https?://$~i', $url))
                return '';

            if (!@parse_url($url, PHP_URL_SCHEME))
                $url = 'http://'.$url;

            return preg_match('~^https?://[^\s"\'<>]+$~i', $url) ? $url : '';
        }

        /**
         * Function: address
         * Returns the IP address if it is a valid IPv4 or IPv6 address, otherwise an empty string.
         *
         * Parameters:
         *     $ip - The IP address.
         */
        static function address($ip) {
            $ip = filter_var(trim((string) $ip), FILTER_VALIDATE_IP);

            return ($ip === false) ? '' : $ip ;
        }

        public function author_link() {
            if (!preg_match('~^https?://~i', (string) $this->author_url))
                return fix($this->author);

            return '<a href="'.fix($this->author_url, true).'">'.fix($this->author).'</a>';
        }

        static function user_can($post) {
            $visitor = Visitor::current();
            if ($post->no_results or !$visitor->group->can('add_comment')) return false;

            # assume allowed comments by default
            return empty($post->comment_status) or
                   !($post->comment_status == "closed" or
                    ($post->comment_status == "registered_only" and !logged_in()) or
                    ($post->comment_status == "private" and !$visitor->group->can("add_comment_private")));
        }

        /**
         * Function: known_type
         * Returns "trackback" or "pingback" if that's the given type, otherwise "comment".
         *
         * Parameters:
         *     $type - The type, or the status of a comment without one.
         */
        static function known_type($type) {
            return in_array((string) $type, array('trackback', 'pingback'), true) ? (string) $type : 'comment' ;
        }

        /**
         * Function: status_for
         * Returns the status to save for a comment of the given type: shown trackbacks and pingbacks have their type as status.
         *
         * Parameters:
         *     $status - The chosen status.
         *     $type - The comment's type.
         */
        static function status_for($status, $type) {
            if (!in_array((string) $status, array('approved', 'trackback', 'pingback'), true))
                return $status;

            return ($type == 'comment') ? 'approved' : $type ;
        }

        /**
         * Function: known_status
         * Returns the status if it's one of Chyrp's, otherwise the fallback.
         *
         * Parameters:
         *     $status - The status from a form or file.
         *     $fallback - The status to use instead of an unknown one.
         */
        static function known_status($status, $fallback = 'denied') {
            $known = array('approved', 'denied', 'spam', 'trackback', 'pingback');

            return (is_scalar($status) and in_array((string) $status, $known, true)) ? (string) $status : $fallback ;
        }

        /**
         * Function: holds_pings
         * Returns whether trackbacks and pingbacks wait for approval.
         */
        static function holds_pings() {
            $config = Config::current();

            return (!isset($config->hold_pings) or $config->hold_pings);
        }

        /**
         * Function: stores_types
         * Returns whether the comments table has the type column, which upgrade.php adds.
         */
        static function stores_types() {
            static $stores_types = null;

            if ($stores_types === null)
                try {
                    $stores_types = (bool) SQL::current()->query('SELECT type FROM __comments WHERE id = 0', array(), true);
                } catch (Exception $error) {
                    $stores_types = false;
                }

            return $stores_types;
        }

        /**
         * Function: accepts_pings
         * Returns whether the post can get trackbacks and pingbacks: only where guests may comment.
         *
         * Parameters:
         *     $post - The <Post> they link to.
         */
        static function accepts_pings($post) {
            if ((!empty($post->comment_status) and $post->comment_status != 'open') or $post->no_results)
                return false;

            $guests = new Group(Config::current()->guest_group);

            return (!$guests->no_results and $guests->can('add_comment') and self::stores_types());
        }

        static function user_count($user_id) {
            $count = SQL::current()->count("comments", array("user_id" => $user_id));
            return $count;
        }

        /**
         * Function: reply_link
         * Outputs a Reply to comment link, if allow_nested_comments is checked and the comment isn't a reply itself.
         *
         * Parameters:
         *     $text - The text to show for the link.
         *     $before - If the link can be shown, show this before it.
         *     $after - If the link can be shown, show this after it.
         *     $classes - Extra CSS classes for the link, space-delimited.
         */
        public function reply_link($text = null, $before = null, $after = null, $classes = "") {
            if (!Config::current()->allow_nested_comments) return;
            if ($this->parent_id != 0) return;

            fallback($text, __("Reply"));

            $name = strtolower(get_class($this));

            echo $before.'<a href="#add_comment" title="Reply to '.fix($this->author, true).'" class="'.($classes ? $classes.' ' : '').$name.'_reply_link reply_to" id="comment_reply_to_'.$this->id.'">'.$text.'</a>'.$after;
        }

        /**
         * Function: notify
         * Emails everyone that wants to be notified for a new comment
         *
         * Parameters:
         *     $author - The new comment author
         *     $body - The new comment message
         *     $post - The new comment post ID
         *     $email - The new comment author's email address
         */
        static function notify($author, $body, $post, $email = '') {
            $post = new Post($post, array('where' => array('status IS NOT NULL')));
            if ($post->no_results)
                return;

            $emails = SQL::current()->select("comments",
                                             array('author_email', 'user_id'),
                                             array('notify' => 1,
                                                   'post_id' => $post->id,
                                                   'status' => 'approved'))->fetchAll();

            $list = self::recipients(array_column(self::readers($emails, $post), 'author_email'), $email);

            if (empty($list))
                return;

            $config = Config::current();

            $subject = $config->name.__("New Comment");
            $message = __('There is a new comment at ').htmlspecialchars_decode($post->url())."\n Poster: ".fix($author)."\n Message: ".fix($body);
            $headers = "From:".$config->email."\r\n" .
                                   "Reply-To:".$config->email."\r\n".
                                   "X-Mailer: PHP/".phpversion();

            foreach ($list as $to)
                email($to, $subject, $message, $headers);
        }

        /**
         * Function: notify_approved
         * Emails subscribers about a comment that was held back and is now shown.
         *
         * Parameters:
         *     $comment - The <Comment>.
         *     $old_status - The comment's status before it changed.
         *     $new_status - The comment's new status.
         */
        static function notify_approved($comment, $old_status, $new_status) {
            if ($comment->no_results or self::is_shown($old_status) or !self::is_shown($new_status))
                return;

            self::notify($comment->author, $comment->body_unfiltered, $comment->post_id, $comment->author_email);
        }

        /**
         * Function: is_shown
         * Returns whether comments with the given status are shown on the site.
         *
         * Parameters:
         *     $status - A comment status.
         */
        static function is_shown($status) {
            return !in_array($status, array('spam', 'denied'));
        }

        /**
         * Function: readers
         * Returns the subscribers who can still view the post.
         *
         * Parameters:
         *     $subscribers - Rows with the @user_id@ of each subscriber, 0 for guests.
         *     $post - The <Post>.
         */
        static function readers($subscribers, $post) {
            $readers = array();
            $can_view = array();

            foreach ($subscribers as $subscriber) {
                $id = (int) $subscriber['user_id'];

                if (!isset($can_view[$id])) {
                    $user = new User($id);
                    if ($user->no_results or !$user->approved)
                        $user = User::guest();

                    $can_view[$id] = $post->visible_to($user);
                }

                if ($can_view[$id])
                    $readers[] = $subscriber;
            }

            return $readers;
        }

        /**
         * Function: recipients
         * Returns the addresses to notify of a new comment, without blanks, invalid addresses, repeats or the comment's own author.
         *
         * Parameters:
         *     $emails - The addresses of commenters who asked to be notified
         *     $author_email - The new comment author's email address
         */
        static function recipients($emails, $author_email) {
            $skip = array(strtolower(trim($author_email)) => true, '' => true);
            $list = array();

            foreach ($emails as $email) {
                $key = strtolower(trim($email));

                if (isset($skip[$key]) or !filter_var(trim($email), FILTER_VALIDATE_EMAIL))
                    continue;

                $skip[$key] = true;
                $list[] = trim($email);
            }

            return $list;
        }

        # !! DEPRECATED AFTER 2.0 !!
        public function post() {
            return new Post($this->post_id);
        }

        # !! DEPRECATED AFTER 2.0 !!
        public function user() {
            if ($this->user_id)
                return new User($this->user_id);
            else
                return false;
        }
    }

    class Threaded extends Comment {

        public $parents  = array();
        public $children = array();

        function __construct($comments) {
            foreach ($comments as $comment) {
                if ($comment['parent_id'] == 0)
                    $this->parents[$comment['id']][] = $comment;
                else
                    $this->children[$comment['parent_id']][] = $comment;
            }
        }

        private function format_comment($comment, $depth) {
            for ($depth; $depth > 0; $depth--)
                echo "\t";

            echo $comment['text'];
            echo "\n";
        }

        private function print_parent($comment, $depth = 0) {
            foreach ($comment as $c) {
                $this->format_comment($c, $depth);

                if (isset($this->children[$c['id']]))
                    $this->print_parent($this->children[$c['id']], $depth + 1);
            }
        }

        public function print_comments() {
            foreach ($this->parents as $c)
                $this->print_parent($c);
        }

    }
