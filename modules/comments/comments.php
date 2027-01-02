<?php
    require_once "model.Comment.php";
    require_once "lib/Akismet.php";

    class Comments extends Modules {
        public function __init() {
            $this->addAlias("metaWeblog_newPost_preQuery", "metaWeblog_editPost_preQuery");
            $this->addAlias("comment_grab", "comments_get");
        }

        static function __install() {
            $sql = SQL::current();
            $sql->query("CREATE TABLE IF NOT EXISTS __comments (
                             id INTEGER PRIMARY KEY AUTO_INCREMENT,
                             body LONGTEXT,
                             author VARCHAR(250) DEFAULT '',
                             author_url VARCHAR(128) DEFAULT '',
                             author_email VARCHAR(128) DEFAULT '',
                             author_ip VARCHAR(45) DEFAULT '',
                             author_agent VARCHAR(255) DEFAULT '',
                             status VARCHAR(32) default 'denied',
                             type VARCHAR(32) DEFAULT 'comment',
                             post_id INTEGER DEFAULT 0,
                             user_id INTEGER DEFAULT 0,
                             parent_id INTEGER DEFAULT 0,
                             notify INTEGER DEFAULT 0,
                             created_at DATETIME DEFAULT NULL,
                             updated_at DATETIME DEFAULT NULL
                         ) DEFAULT CHARSET=utf8");

            $config = Config::current();
            $defaults = array('default_comment_status' => 'denied',
                              'hold_pings' => true,
                              'allowed_comment_html' => array('strong', 'em', 'blockquote', 'code', 'pre', 'a'),
                              'comments_per_page' => 25,
                              'akismet_api_key' => null,
                              'auto_reload_comments' => 30,
                              'enable_reload_comments' => false,
                              'allow_nested_comments' => false);

            foreach ($defaults as $setting => $value)
                if (!isset($config->$setting))
                    $config->set($setting, $value);

            Group::add_permission("add_comment", "Add Comments");
            Group::add_permission("add_comment_private", "Add Comments to Private Posts");
            Group::add_permission("edit_comment", "Edit Comments");
            Group::add_permission("edit_own_comment", "Edit Own Comments");
            Group::add_permission("delete_comment", "Delete Comments");
            Group::add_permission("delete_own_comment", "Delete Own Comments");
            Group::add_permission("code_in_comments", "Can Use HTML In Comments");
        }

        static function __uninstall($confirm) {
            if (!$confirm)
                return;

            SQL::current()->query('DROP TABLE __comments');

            $config = Config::current();
            $config->remove("default_comment_status");
            $config->remove('hold_pings');
            $config->remove("allowed_comment_html");
            $config->remove("comments_per_page");
            $config->remove("akismet_api_key");
            $config->remove("auto_reload_comments");
            $config->remove("enable_reload_comments");
            $config->remove("allow_nested_comments");

            Group::remove_permission("add_comment");
            Group::remove_permission("add_comment_private");
            Group::remove_permission("edit_comment");
            Group::remove_permission("edit_own_comment");
            Group::remove_permission("delete_comment");
            Group::remove_permission("delete_own_comment");
            Group::remove_permission("code_in_comments");
        }

        static function route_add_comment() {
            $post = new Post($_POST['post_id'], array("drafts" => true));
            if (!Comment::user_can($post) or !$post->visible_to(Visitor::current()))
                show_403(__("Access Denied"), __("You cannot comment on this post.", "comments"));

            foreach (array('body', 'author', 'email', 'url') as $field)
                if (!is_string($_POST[$field] ?? '')) $_POST[$field] = '';

            if (empty($_POST['body']))   error(__('Error'), __("Message can't be blank.", 'comments'), array(), 400);
            if (empty($_POST['author'])) error(__('Error'), __("Author can't be blank.", 'comments'), array(), 400);
            if (empty($_POST['email']))  error(__('Error'), __("E-Mail address can't be blank.", 'comments'), array(), 400);
            if (!filter_var($_POST['email'], FILTER_VALIDATE_EMAIL)) error(__('Error'), __('Invalid e-mail address.', 'comments'), array(), 400);

            $too_long = Comment::too_long($_POST['body'], $_POST['author'], $_POST['url'], $_POST['email']);
            if ($too_long)
                error(__('Error'), $too_long, array(), 400);

            fallback($parent, (int) ($_POST['parent_id'] ?? 0), 0);
            fallback($notify, (int) !empty($_POST['notify']));

            Comment::create($_POST['body'],
                            $_POST['author'],
                            $_POST['url'],
                            $_POST['email'],
                            $post,
                            $parent,
                            $notify);
        }

        static function admin_update_comment() {
            if (empty($_POST))
                redirect("/admin/?action=manage_comments");

            if (!valid_key($_POST))
                show_403(__('Access Denied'), __('Invalid security key.'));

            $comment = new Comment($_POST['id'] ?? 0);
            if ($comment->no_results and isset($_POST['ajax']))
                error(__('Error'), __('Comment not found.', 'comments'), array(), 404);

            if ($comment->no_results)
                Flash::warning(__('Comment not found.', 'comments'), '/admin/?action=manage_comments');

            if (!$comment->editable())
                show_403(__("Access Denied"), __("You do not have sufficient privileges to edit this comment.", "comments"));

            foreach (array('body', 'author', 'author_url', 'author_email') as $field)
                if (!is_string($_POST[$field] ?? '')) $_POST[$field] = '';

            $too_long = Comment::too_long($_POST['body'], $_POST['author'], $_POST['author_url'], $_POST['author_email'],
                                          new Comment($comment->id, array('filter' => false)));
            if ($too_long)
                error(__('Error'), $too_long, array(), 400);

            $visitor = Visitor::current();
            $status = ($visitor->group->can('edit_comment')) ? Comment::known_status($_POST['status'] ?? null, $comment->status) : $comment->status ;
            $created_at = ($visitor->group->can('edit_comment') and !empty($_POST['created_at'])) ? datetime($_POST['created_at']) : $comment->created_at ;
            $notify = isset($_POST['notify']) ? (int) !empty($_POST['notify']) : (int) $comment->notify;
            $comment->update($_POST['body'],
                             $_POST['author'],
                             $_POST['author_url'],
                             $_POST['author_email'],
                             $status,
                             $notify,
                             $created_at);

            Comment::mark_up($comment->id);
            Comment::notify_approved($comment, $comment->status, $status);

            if (isset($_POST['ajax']))
                exit('{ "comment_id": "'.$comment->id.'", "comment_timestamp": "'.$created_at.'" }');

            if (($_POST['status'] ?? '') == 'spam')
                Flash::notice(__("Comment updated."), "/admin/?action=manage_spam");
            else
                Flash::notice(_f("Comment updated. <a href=\"%s\">View Comment &rarr;</a>",
                                 array($comment->post->url()."#comment_".$comment->id),
                                 "comments"),
                              "/admin/?action=manage_comments");
        }

        static function admin_delete_comment($admin) {
            $comment = new Comment($_GET['id'] ?? 0);

            if ($comment->no_results)
                Flash::warning(__('Comment not found.', 'comments'), '/admin/?action=manage_comments');

            if (!$comment->deletable())
                show_403(__("Access Denied"), __("You do not have sufficient privileges to delete this comment.", "comments"));

            $admin->display("delete_comment", array("comment" => $comment));
        }

        static function admin_destroy_comment() {
            if (empty($_POST['id']))
                error(__('No ID Specified'), __('An ID is required to delete a comment.', 'comments'), array(), 400);

            if ($_POST['destroy'] == "bollocks")
                redirect("/admin/?action=manage_comments");

            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            $comment = new Comment($_POST['id']);
            if ($comment->no_results and isset($_POST['ajax']))
                error(__('Error'), __('Comment not found.', 'comments'), array(), 404);

            if ($comment->no_results)
                Flash::warning(__('Comment not found.', 'comments'), '/admin/?action=manage_comments');

            if (!$comment->deletable())
                show_403(__("Access Denied"), __("You do not have sufficient privileges to delete this comment.", "comments"));

            Comment::delete($comment->id);

            if (isset($_POST['ajax']))
                exit;

            Flash::notice(__("Comment deleted."));

            if ($comment->status == "spam")
                redirect("/admin/?action=manage_spam");
            else
                redirect("/admin/?action=manage_comments");
        }

        static function admin_manage_spam($admin) {
            if (!Visitor::current()->group->can('edit_comment', 'delete_comment'))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to manage any comments.", "comments"));

            fallback($_GET['query'], "");
            list($where, $params) = keywords($_GET['query'], 'body LIKE :query', 'comments');

            $where["status"] = "spam";

            $rows = Comment::find(array('placeholders' => true, 'select' => self::list_columns(), 'where' => $where, 'params' => $params))[0];
            $sort = new Sorting(self::sorting(), 'added', 'desc');
            $comments = new Paginator($sort->placeholders(array($rows, 'Comment'), 'comments'), 25);

            $visitor = Visitor::current();
            $spam = SQL::current()->count('comments', array('status' => 'spam'));
            $keywords = array_merge(array(array('token' => 'day:today', 'label' => __('Added today'))), self::type_keywords($rows));
            $listing = Listing::build(array('action'       => 'manage_spam',
                                            'paginator'    => $comments,
                                            'sort'         => $sort,
                                            'title'        => __('Spam', 'comments'),
                                            'count'        => sprintf(_p('%d comment', '%d comments', $comments->total, 'comments'), $comments->total),
                                            'search_label' => __('Search spam', 'comments'),
                                            'help'         => true,
                                            'keywords'     => $keywords,
                                            'actions'      => ($visitor->group->can('delete_comment') and $spam) ?
                                                                  array(array('url' => '?action=delete_spam', 'title' => _f('Delete All (%d)', array($spam), 'comments'), 'icon' => 'deny', 'class' => 'boo')) :
                                                                  array(),
                                            'empty'        => array('none' => __('There is no spam.', 'comments'),
                                                                    'filtered' => __('No spam matches.', 'comments'))));

            $admin->display('manage_spam', array('comments' => $comments, 'listing' => $listing, 'sort' => $sort));
        }

        /**
         * Function: type_keywords
         * Returns the type: suggestions for a list of comments, when it has trackbacks or pingbacks.
         */
        private static function type_keywords($rows) {
            $types = array('comment' => 0, 'trackback' => 0, 'pingback' => 0);
            foreach ($rows as $row)
                $types[isset($types[$row['type']]) ? $row['type'] : 'comment']++;

            $keywords = array();
            if ($types['trackback'] or $types['pingback'])
                foreach (array('comment'   => __('Comments', 'comments'),
                               'trackback' => __('Trackbacks', 'comments'),
                               'pingback'  => __('Pingbacks', 'comments')) as $name => $title)
                    if ($types[$name] > 0)
                        $keywords[] = array('token' => 'type:'.$name, 'label' => _f('%s (%d)', array($title, $types[$name])));

            return $keywords;
        }

        /**
         * Function: sorting
         * The columns Manage Comments and Manage Spam sort by.
         */
        private static function sorting() {
            $title = array();
            foreach (array('title', 'name', 'quote', 'caption', 'description') as $attribute)
                $title[] = "(SELECT MIN(value) FROM __post_attributes WHERE __post_attributes.post_id = __comments.post_id AND __post_attributes.name = '".$attribute."')";

            return array('post'   => array('sql' => 'LOWER(COALESCE('.implode(', ', $title).", ''))"),
                         'author' => array('sql' => "LOWER(COALESCE((SELECT CASE WHEN __users.full_name IS NULL OR __users.full_name = '' THEN __users.login ELSE __users.full_name END FROM __users WHERE __users.id = __comments.user_id), __comments.author, ''))"),
                         'added'  => array('sql' => '__comments.created_at', 'first' => 'desc'),
                         'status' => array('sql' => '__comments.status'));
        }

        /**
         * Function: list_columns
         * Returns what Manage Comments and Manage Spam read of each comment: all columns, but only the first 1,000
         * characters of its text and its author's details.
         */
        private static function list_columns() {
            $empty = SQL::current()->query('SELECT comments.* FROM (SELECT 1 AS one) AS one LEFT JOIN __comments AS comments ON 1 = 0');
            $columns = array_keys($empty->fetchAll()[0]);

            foreach ($columns as &$column)
                if (isset(Comment::$limits[$column]))
                    $column = 'SUBSTR(__comments.'.$column.',1,1000) AS `'.$column.'`';

            return $columns;
        }

        static function admin_delete_spam($admin) {
            if (!Visitor::current()->group->can('delete_comment'))
                show_403(__('Access Denied'), __('You do not have sufficient privileges to delete comments.', 'comments'));

            $count = SQL::current()->count('comments', array('status' => 'spam'));
            if (!$count)
                Flash::warning(__('There is no spam.', 'comments'), '/admin/?action=manage_spam');

            $admin->display('delete_spam',
                            array('question' => sprintf(_p('Are you sure you want to delete %d spam comment?', 'Are you sure you want to delete all %d spam comments?', $count, 'comments'), $count)));
        }

        static function admin_destroy_spam() {
            if (!Visitor::current()->group->can("delete_comment"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to delete comments.", "comments"));

            if (($_POST['destroy'] ?? '') == 'bollocks')
                redirect('/admin/?action=manage_spam');

            if (!valid_key($_POST))
                show_403(__('Access Denied'), __('Invalid security key.'));

            SQL::current()->delete("comments", "status = 'spam'");

            Flash::notice(__("All spam deleted.", "comments"), "/admin/?action=manage_spam");
        }

        public function post_options($fields, $post = null) {
            if ($post)
                $post->comment_status = oneof(@$post->comment_status, "open");

            $fields[] = array("attr" => "option[comment_status]",
                              "label" => __("Comment Status", "comments"),
                              "type" => "select",
                              "options" => array(array("name" => __("Open", "comments"),
                                                       "value" => "open",
                                                       "selected" => ($post ? $post->comment_status == "open" : true)),
                                                 array("name" => __("Closed", "comments"),
                                                       "value" => "closed",
                                                       "selected" => ($post ? $post->comment_status == "closed" : false)),
                                                 array("name" => __("Private", "comments"),
                                                       "value" => "private",
                                                       "selected" => ($post ? $post->comment_status == "private" : false)),
                                                 array("name" => __("Registered Only", "comments"),
                                                       "value" => "registered_only",
                                                       "selected" => ($post ? $post->comment_status == "registered_only" : false))));

            return $fields;
        }

        static function trackback_receive($url, $title, $excerpt, $blog_name) {
            $post = new Post($_GET['id']);
            if ($post->no_results)
                return false;

            if (!Comment::accepts_pings($post))
                trackback_respond(true, __('You cannot comment on this post.', 'comments'));

            $source = Comment::website($url);
            if ($source === '')
                trackback_respond(true, __('The trackback needs the address of the page that links here.', 'comments'));

            $too_long = Comment::too_long('', '', $source, '');
            if ($too_long)
                trackback_respond(true, $too_long);

            $count = SQL::current()->count('comments',
                                           array('post_id' => $post->id,
                                                 'author_url' => $source));
            if ($count)
                trackback_respond(true, __('A ping from that URL is already registered.', 'comments'));

            Comment::create('<strong><a href="'.fix($url).'">'.fix($title).'</a></strong>'."\n".$excerpt,
                            truncate($blog_name, Comment::$limits['author']),
                            $url,
                            '',
                            $post,
                            0,
                            0,
                            "trackback");
        }

        public function pingback($post, $to, $from, $title, $excerpt) {
            if (!Comment::accepts_pings($post))
                return new IXR_Error(49, __('You cannot comment on this post.', 'comments'));

            $source = Comment::website($from);
            if ($source === '')
                return new IXR_Error(16, __('The source URL does not exist.'));

            $too_long = Comment::too_long('', '', $source, '');
            if ($too_long)
                return new IXR_Error(0, $too_long);

            $count = SQL::current()->count('comments',
                                           array('post_id' => $post->id,
                                                 'author_url' => $source));
            if ($count)
                return new IXR_Error(48, __('A ping from that URL is already registered.', 'comments'));

            Comment::create(truncate($excerpt, 500),
                            truncate($title, Comment::$limits['author']),
                            $from,
                            '',
                            $post,
                            0,
                            0,
                            "pingback");
        }

        static function delete_post($post) {
            SQL::current()->delete("comments", array("post_id" => $post->id));
        }

        static function delete_user($user) {
            SQL::current()->update("comments", array("user_id" => $user->id), array("user_id" => 0));
        }

        static function admin_comment_settings($admin) {
            if (!Visitor::current()->group->can("change_settings"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to change settings."));

            if (empty($_POST))
                return $admin->display('comment_settings', array('hold_pings' => Comment::holds_pings()));

            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            $config = Config::current();
            $set = array($config->set("allowed_comment_html", explode(", ", $_POST['allowed_comment_html'])),
                         $config->set("default_comment_status", $_POST['default_comment_status']),
                         $config->set('comments_per_page', form_number($_POST['comments_per_page'])),
                         $config->set('auto_reload_comments', form_number($_POST['auto_reload_comments'])),
                         $config->set("enable_reload_comments", isset($_POST['enable_reload_comments'])),
                         $config->set("allow_nested_comments", isset($_POST['allow_nested_comments'])));

            if (isset($_POST['hold_pings']))
                $set[] = $config->set('hold_pings', !empty($_POST['hold_pings']));

            $key = isset($_POST['akismet_api_key']) ? trim($_POST['akismet_api_key']) : null;

            if ($key === '')
                $set[] = $config->set('akismet_api_key', null);
            elseif (isset($key)) {
                $akismet = new Akismet($config->url, $key);
                if (!$akismet->isKeyValid()) {
                    Flash::warning(__("Invalid Akismet API key."), "/admin/?action=comment_settings");
                    $set[] = false;
                } else
                    $set[] = $config->set('akismet_api_key', $key);
            }

            if (!in_array(false, $set))
                Flash::notice(__("Settings updated."), "/admin/?action=comment_settings");
        }

        static function settings_nav($navs) {
            if (Visitor::current()->group->can("change_settings"))
                $navs["comment_settings"] = array("title" => __("Comments", "comments"));

            return $navs;
        }

        static function manage_nav($navs) {
            if (!Comment::any_editable() and !Comment::any_deletable())
                return $navs;

            $sql = SQL::current();
            $comment_count = $sql->count("comments", array("status not" => "spam"));
            $spam_count = $sql->count("comments", array("status" => "spam"));
            $navs["manage_comments"] = array("title" => _f("Comments (%d)", $comment_count, "comments"),
                                             'group' => 'content',
                                             "selected" => array("edit_comment", "delete_comment"));

            if (Visitor::current()->group->can("edit_comment", "delete_comment"))
                $navs['manage_spam']     = array('title' => _f('Spam (%d)', $spam_count, 'comments'),
                                                 'group' => 'content',
                                                 'tab_of' => 'manage_comments',
                                                 'selected' => array('delete_spam'),
                                                 'waiting' => $spam_count);

            return $navs;
        }

        static function manage_nav_pages($pages) {
            array_push($pages, 'manage_comments', 'manage_spam', 'edit_comment', 'delete_comment', 'delete_spam');
            return $pages;
        }

        public function preview_comment($text) {
            $text = strip_tags($text, '<'.join('><', Config::current()->allowed_comment_html).'>');

            Markup::outside(function() use (&$text) {
                Trigger::current()->filter($text, array('markup_text', 'markup_comment_text'));
            });

            return $text;
        }

        public function admin_edit_comment($admin) {
            if (empty($_GET['id']))
                error(__('No ID Specified'), __('An ID is required to edit a comment.', 'comments'), array(), 400);

            $comment = new Comment($_GET['id'], array("filter" => false));

            if ($comment->no_results)
                Flash::warning(__('Comment not found.', 'comments'), '/admin/?action=manage_comments');

            if (!$comment->editable())
                show_403(__("Access Denied"), __("You do not have sufficient privileges to edit this comment.", "comments"));

            $admin->display('edit_comment', array('comment' => $comment, 'notify' => (bool) $comment->notify));
        }

        static function admin_manage_comments($admin) {
            if (!Comment::any_editable() and !Comment::any_deletable())
                show_403(__("Access Denied"), __("You do not have sufficient privileges to manage any comments.", "comments"));

            fallback($_GET['query'], "");
            list($where, $params) = keywords($_GET['query'], 'body LIKE :query', 'comments');

            $where[] = "status != 'spam'";

            $visitor = Visitor::current();
            if (!$visitor->group->can("edit_comment", "delete_comment", true))
                $where["user_id"] = $visitor->id;

            $rows = Comment::find(array('placeholders' => true, 'select' => self::list_columns(), 'where' => $where, 'params' => $params))[0];

            $sort = new Sorting(self::sorting(), 'added', 'desc');
            $comments = new Paginator($sort->placeholders(array(array_values($rows), 'Comment'), 'comments'), 25);

            $keywords = array(array('token' => 'status:denied', 'label' => __('Denied', 'comments')),
                              array('token' => 'status:approved', 'label' => __('Approved', 'comments')),
                              array('token' => 'author:me', 'label' => __('Written by you')),
                              array('token' => 'day:today', 'label' => __('Added today')));
            $keywords = array_merge($keywords, self::type_keywords($rows));

            $listing = Listing::build(array('action'       => 'manage_comments',
                                            'paginator'    => $comments,
                                            'sort'         => $sort,
                                            'title'        => __('Comments', 'comments'),
                                            'count'        => sprintf(_p('%d comment', '%d comments', $comments->total, 'comments'), $comments->total),
                                            'search_label' => __('Search comments', 'comments'),
                                            'help'         => true,
                                            'keywords'     => $keywords,
                                            'empty'        => array('none' => __('There are no comments yet.', 'comments'),
                                                                    'filtered' => __('No comments match.', 'comments'))));

            $admin->display('manage_comments', array('comments' => $comments, 'listing' => $listing, 'sort' => $sort));
        }

        static function admin_bulk_comments() {
            $from = (!isset($_GET['from'])) ? "manage_comments" : "manage_spam" ;

            if (!valid_key($_POST))
                show_403(__('Access Denied'), __('Invalid security key.'));

            if (!isset($_POST['comment']))
                Flash::warning(__("No comments selected."), "/admin/?action=".$from);

            if ((isset($_POST['deny']) or isset($_POST['approve']) or isset($_POST['spam'])) and
                !Visitor::current()->group->can('edit_comment'))
                show_403(__('Access Denied'), __('You do not have sufficient privileges to moderate comments.', 'comments'));

            $comments = array_keys($_POST['comment']);

            if (isset($_POST['delete'])) {
                foreach ($comments as $comment) {
                    $comment = new Comment($comment);
                    if ($comment->deletable())
                        Comment::delete($comment->id);
                }

                Flash::notice(__("Selected comments deleted.", "comments"));
            }

            $false_positives = array();
            $false_negatives = array();

            $config = Config::current();

            if (isset($_POST['deny'])) {
                foreach ($comments as $comment) {
                    $comment = new Comment($comment);
                    if (!$comment->editable())
                        continue;

                    if ($comment->status == "spam")
                        $false_positives[] = $comment->id;

                    $comment->moderate('denied');
                }

                Flash::notice(__("Selected comments denied.", "comments"));
            }

            if (isset($_POST['approve'])) {
                foreach ($comments as $comment) {
                    $comment = new Comment($comment);
                    if (!$comment->editable())
                        continue;

                    if ($comment->status == "spam")
                        $false_positives[] = $comment->id;

                    $comment->moderate('approved');
                    Comment::notify_approved($comment, $comment->status, 'approved');
                }

                Flash::notice(__("Selected comments approved.", "comments"));
            }

            if (isset($_POST['spam'])) {
                foreach ($comments as $comment) {
                    $comment = new Comment($comment);
                    if (!$comment->editable())
                        continue;

                    $comment->moderate('spam');

                    $false_negatives[] = $comment->id;
                }

                Flash::notice(__("Selected comments marked as spam.", "comments"));
            }

            if (!empty($config->akismet_api_key)) {
                foreach ($false_positives as $id)
                    self::reportHam(array(new Comment($id)));
                foreach ($false_negatives as $id)
                    self::reportSpam(array(new Comment($id)));
            }

            redirect("/admin/?action=".$from);
        }

        static function reportHam($comments) {
            $config = Config::current();
            foreach($comments as $comment) {
                $akismet = new Akismet($config->url, $config->akismet_api_key);
                $akismet->setCommentAuthor($comment->author);
                $akismet->setCommentAuthorEmail($comment->author_email);
                $akismet->setCommentAuthorURL($comment->author_url);
                $akismet->setCommentContent($comment->body);
                $akismet->setPermalink($comment->post_id);
                $akismet->setReferrer($comment->author_agent);
                $akismet->setUserIP($comment->author_ip);
                $akismet->submitHam();
            }
        }

        static function reportSpam($comments) {
            $config = Config::current();
            foreach($comments as $comment) {
                $akismet = new Akismet($config->url, $config->akismet_api_key);
                $akismet->setCommentAuthor($comment->author);
                $akismet->setCommentAuthorEmail($comment->author_email);
                $akismet->setCommentAuthorURL($comment->author_url);
                $akismet->setCommentContent($comment->body);
                $akismet->setPermalink($comment->post_id);
                $akismet->setReferrer($comment->author_agent);
                $akismet->setUserIP($comment->author_ip);
                $akismet->submitSpam();
            }
        }

        static function manage_posts_column_header() {
            echo '<th>'.__("Comments", "comments").'</th>';
        }

        static function manage_posts_column($post) {
            echo '<td align="center"><a href="'.$post->admin_url().'#comments">'.$post->comment_count.'</a></td>';
        }

        static function scripts($scripts) {
            $scripts[] = Config::current()->chyrp_url.'/modules/comments/javascript.js';
            return $scripts;
        }

        static function script_data($data, $area) {
            if ($area != 'site')
                return $data;

            $config = Config::current();
            $reload = ($config->auto_reload_comments and $config->enable_reload_comments);
            $confirm = __('Are you sure you want to delete this comment?\\n\\nIt cannot be restored if you do this.', 'comments');

            $data['comments'] = array('reload'   => $reload ? (float) $config->auto_reload_comments : 0.0,
                                      'nested'   => (bool) $config->allow_nested_comments,
                                      'per_page' => (int) $config->comments_per_page,
                                      'strings'  => array('confirm_delete' => str_replace('\n', "\n", $confirm),
                                                          'fewer_options'  => __('&uarr; Fewer Options'),
                                                          'more_options'   => __('More Options &darr;')));
            return $data;
        }

        static function ajax() {
            $config  = Config::current();
            $sql     = SQL::current();
            $trigger = Trigger::current();
            $visitor = Visitor::current();
            $theme   = Theme::current();
            $main    = MainController::current();

            switch($_POST['action'] ?? '') {
                case "reload_comments":
                    $post = new Post($_POST['post_id']);
                    $last_comment = fallback($_POST['last_comment'], $post->created_at);

                    if ($post->no_results)
                        break;

                    if ($post->latest_comment > $last_comment) {
                        $new_comments = $sql->select("comments",
                                                     "id, created_at",
                                                     array('post_id' => $post->id,
                                                           "created_at >" => $_POST['last_comment'],
                                                           "status not" => "spam", "status != 'denied' OR (
                                                              (user_id != 0 AND user_id = :visitor_id) OR (
                                                                    id IN ".self::visitor_comments()."))"
                                                           ),
                                                     'created_at ASC, id ASC',
                                                     array(":visitor_id" => $visitor->id));

                        $ids = array();
                        $last_comment = "";
                        while ($the_comment = $new_comments->fetchObject()) {
                            $ids[] = $the_comment->id;

                            if (strtotime($last_comment) < strtotime($the_comment->created_at))
                                $last_comment = $the_comment->created_at;
                        }

                        $responseObj = array();
                        $responseObj["comment_ids"] = $ids;
                        $responseObj["last_comment"] = $last_comment;
                        echo json_encode($responseObj);
                    }
                    break;
                case "show_comment":
                    $comment = new Comment($_POST['comment_id']);
                    $own = (($comment->user_id and $comment->user_id == $visitor->id) or
                            in_array($comment->id, (array) @$_SESSION['comments']));

                    if ($comment->no_results or (new Post($comment->post_id, array('drafts' => true)))->no_results or
                        !($comment->editable() or Comment::is_shown($comment->status) or
                          ($own and $comment->status != 'spam'))) {
                        header('HTTP/1.1 404 Not Found');
                        exit;
                    }

                    $trigger->call("show_comment", $comment);

                    $main->display("content/comment", array("comment" => $comment));
                    break;
                case "delete_comment":
                    if (!valid_key($_POST))
                        show_403(__('Access Denied'), __('Invalid security key.'));

                    $comment = new Comment($_POST['id'] ?? 0, array('markup' => false));
                    if (!$comment->deletable())
                        break;

                    Comment::delete($comment->id);
                    break;
                case "edit_comment":
                    $comment = new Comment($_POST['comment_id'] ?? 0, array('filter' => false));
                    if (!$comment->editable())
                        break;

                    if ($theme->file_exists("forms/comment/edit"))
                        $main->display("forms/comment/edit", array("comment" => $comment));
                    else
                        require "edit_form.php";

                    break;
            }
        }

        public function import_chyrp_post($entry, $post) {
            $chyrp = $entry->children("http://chyrp.net/export/1.0/");
            if (!isset($chyrp->comment)) return;

            $sql = SQL::current();

            foreach ($chyrp->comment as $comment) {
                $chyrp = $comment->children("http://chyrp.net/export/1.0/");
                $comment = $comment->children("http://www.w3.org/2005/Atom");

                $author = $comment->author->children('http://chyrp.net/export/1.0/');
                $user_id = $sql->select('users', 'id', array('login' => $author->login), 'id DESC')->fetchColumn();

                Comment::add((string) $comment->content,
                             (string) $comment->author->name,
                             (string) $comment->author->uri,
                             (string) $comment->author->email,
                             $author->ip,
                             (string) $author->agent,
                             Comment::known_status((string) $chyrp->status),
                             $post->id,
                             ($user_id ? $user_id : 0),
                             0,
                             0,
                             datetime($comment->published),
                             ((string) $comment->published == (string) $comment->updated) ? null : datetime($comment->updated),
                             isset($chyrp->type) ? (string) $chyrp->type : null);
            }
        }

        static function import_wordpress_post($item, $post) {
            $wordpress = $item->children('http://wordpress.org/export/1.2/');
            if (!isset($wordpress->comment)) return;

            foreach ($wordpress->comment as $comment) {
                $comment = $comment->children('http://wordpress.org/export/1.2/');
                fallback($comment->comment_content, "");
                fallback($comment->comment_author, "");
                fallback($comment->comment_author_url, "");
                fallback($comment->comment_author_email, "");
                fallback($comment->comment_author_IP, "");

                Comment::add($comment->comment_content,
                             $comment->comment_author,
                             $comment->comment_author_url,
                             $comment->comment_author_email,
                             $comment->comment_author_IP,
                             "",
                             ((isset($comment->comment_approved) and $comment->comment_approved == "1") ? "approved" : "denied"),
                             $post->id,
                             0,
                             0,
                             0,
                             $comment->comment_date);
            }
        }

        static function import_textpattern_post($array, $post, $link) {
            $prefix = $link->real_escape_string($_POST['prefix']);
            $get_comments = $link->query("SELECT * FROM {$prefix}txp_discuss WHERE parentid = ".(int) $array['ID'].' ORDER BY discussid ASC') or error(__('Database Error'), $link->error);

            while ($comment = $get_comments->fetch_assoc()) {
                $translate_status = array(-1 => "spam",
                                          0 => "denied",
                                          1 => "approved");
                $status = str_replace(array_keys($translate_status), array_values($translate_status), $comment["visible"]);

                Comment::add($comment["message"],
                             $comment["name"],
                             $comment["web"],
                             $comment["email"],
                             $comment["ip"],
                             "",
                             Comment::known_status($status),
                             $post->id,
                             0,
                             0,
                             0,
                             $comment['posted']);
            }
        }

        static function import_movabletype_post($array, $post, $link) {
            $get_comments = $link->query('SELECT * FROM mt_comment WHERE comment_entry_id = '.(int) $array['entry_id'].' ORDER BY comment_id ASC') or error(__('Database Error'), $link->error);

            while ($comment = $get_comments->fetch_assoc())
                Comment::add($comment["comment_text"],
                             $comment["comment_author"],
                             $comment["comment_url"],
                             $comment["comment_email"],
                             $comment["comment_ip"],
                             "",
                             ($comment["comment_visible"] ? "approved" : "denied"),
                             $post->id,
                             0,
                             0,
                             0,
                             $comment["comment_created_on"],
                             $comment['comment_modified_on']);
        }

        static function view_feed($context) {
            $post = $context["post"];

            $title = $post->title();
            fallback($title, ucfirst($post->feather)." Post #".$post->id);

            $title = _f("Comments on &#8220;%s&#8221;", array(fix($title)), "comments");

            $comments = $post->comments;

            require "pages/comments_feed.php";
        }

        static function metaWeblog_getPost($struct, $post) {
            if (isset($post->comment_status))
                $struct['mt_allow_comments'] = intval($post->comment_status == 'open');
            else
                $struct['mt_allow_comments'] = 1;

            return $struct;
        }

        static function metaWeblog_editPost_preQuery($struct, $post = null) {
            if (isset($struct['mt_allow_comments']))
                $_POST['option']['comment_status'] = ($struct['mt_allow_comments'] == 1) ? 'open' : 'closed';
        }

        public function post($post) {
            $post->has_many[] = "comments";
        }

        public function post_comment_count_attr($attr, $post) {
            if (isset($this->comment_counts))
                return oneof(@$this->comment_counts[$post->id], 0);

            $counts = SQL::current()->select("comments",
                                             array("COUNT(post_id) AS total", "post_id as post_id"),
                                             array("status not" => "spam", "status != 'denied' OR (
                                                      (user_id != 0 AND user_id = :visitor_id) OR (
                                                            id IN ".self::visitor_comments()."))"
                                                  ),
                                             null,
                                             array(":visitor_id" => Visitor::current()->id),
                                             null,
                                             null,
                                             "post_id");

            foreach ($counts->fetchAll() as $count)
                $this->comment_counts[$count["post_id"]] = (int) $count["total"];

            return oneof(@$this->comment_counts[$post->id], 0);
        }

        public function post_latest_comment_attr($attr, $post) {
            if (isset($this->latest_comments))
                return fallback($this->latest_comments[$post->id], null);

            $times = SQL::current()->select("comments",
                                            array("MAX(created_at) AS latest", "post_id"),
                                            array("status not" => "spam", "status != 'denied' OR (
                                                     (user_id != 0 AND user_id = :visitor_id) OR (
                                                           id IN ".self::visitor_comments()."))"
                                                 ),
                                            null,
                                            array(":visitor_id" => Visitor::current()->id),
                                            null,
                                            null,
                                            "post_id");

            foreach ($times->fetchAll() as $row)
                $this->latest_comments[$row["post_id"]] = $row["latest"];

            return fallback($this->latest_comments[$post->id], null);
        }

        public function comments_get(&$options) {
            if (ADMIN)
                return;

            $options["where"]["status not"] = "spam";
            $options["where"][] = "status != 'denied' OR (
                                 (user_id != 0 AND user_id = :visitor_id) OR (
                                       id IN ".self::visitor_comments()."))";
            if ($options['order'] == 'id DESC')
                $options['order'] = 'created_at ASC, id ASC';

            $options["params"][":visitor_id"] = Visitor::current()->id;
        }

        public function comments_process(&$comments) {
            if (!Config::current()->allow_nested_comments or !isset($comments[0]) or !is_array($comments[0]))
                return;

            $threaded = new Threaded($comments[0]);
            $loaded = array_flip(array_column($comments[0], 'id'));
            $processed = array();
            $listed = array();

            foreach ($comments[0] as $row)
                if ($row['parent_id'] == 0 or !isset($loaded[$row['parent_id']]))
                    self::thread_rows(array($row), $threaded->children, $processed, $listed);

            foreach ($comments[0] as $row)
                self::thread_rows(array($row), $threaded->children, $processed, $listed);

            $comments[0] = $processed;
        }

        /**
         * Function: thread_rows
         * Adds comment rows to $processed, each followed by its replies at every depth, in the order given.
         */
        private static function thread_rows($rows, $children, &$processed, &$listed) {
            foreach ($rows as $row) {
                if (isset($listed[$row['id']]))
                    continue;

                $processed[] = $row;
                $listed[$row['id']] = true;

                if (isset($children[$row['id']]))
                    self::thread_rows($children[$row['id']], $children, $processed, $listed);
            }
        }

        public function post_commentable_attr($attr, $post) {
            return Comment::user_can($post);
        }

        public function cacher_regenerate_posts_triggers($array) {
            $array = array_merge($array, array("add_comment", "update_comment", "delete_comment"));
            return $array;
        }

        public function posts_export($atom, $post) {
            $comments = Comment::find(array("where" => array("post_id" => $post->id)),
                                      array("filter" => false));

            foreach ($comments as $comment) {
                $updated = ($comment->updated) ? $comment->updated_at : $comment->created_at ;

                $atom.= "        <chyrp:comment>\r";
                $atom.= '            <updated>'.when("c", $updated).'</updated>'."\r";
                $atom.= '            <published>'.when("c", $comment->created_at).'</published>'."\r";
                $atom.= '            <author chyrp:user_id="'.$comment->user_id.'">'."\r";
                $atom.= '                <name>'.xml_text($comment->author)."</name>\r";
                if (!empty($comment->author_url))
                $atom.= '                <uri>'.xml_text($comment->author_url)."</uri>\r";
                $atom.= '                <email>'.xml_text($comment->author_email)."</email>\r";
                $atom.= '                <chyrp:login>'.xml_text(@$comment->user->login)."</chyrp:login>\r";
                $atom.= '                <chyrp:ip>'.xml_text($comment->author_ip)."</chyrp:ip>\r";
                $atom.= '                <chyrp:agent>'.xml_text($comment->author_agent)."</chyrp:agent>\r";
                $atom.= "            </author>\r";
                $atom.= '            <content>'.xml_text($comment->body)."</content>\r";
                $atom.= '                <chyrp:status>'.xml_text($comment->status)."</chyrp:status>\r";
                $atom.= '                <chyrp:type>'.xml_text($comment->type)."</chyrp:type>\r";
                $atom.= "        </chyrp:comment>\r";
            }

            return $atom;
        }

        public function manage_nav_show($possibilities) {
            $possibilities[] = (Comment::any_editable() or Comment::any_deletable());
            return $possibilities;
        }

        public function route_comments_rss() {
            header("HTTP/1.1 301 Moved Permanently");
            redirect("comments_feed/");
        }

        static function visitor_comments() {
            if (empty($_SESSION['comments']))
                return "(0)";
            else
                return QueryBuilder::build_list($_SESSION['comments']);
        }
    }
