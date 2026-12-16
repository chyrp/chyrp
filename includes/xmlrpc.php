<?php
    /**
     * File: XML-RPC
     * Extensible XML-RPC interface for remotely controlling your Chyrp install.
     */

    define('XML_RPC', true);
    require_once 'common.php';
    $_POST = array();
    require_once INCLUDES_DIR.'/lib/ixr.php';
    if (!defined('XML_RPC_FEATHER')) define('XML_RPC_FEATHER', 'text');

    # Use the Main controller for any Route calls.
    Route::current(MainController::current());

    #
    # Class: XMLRPC
    # Provides functionality for using external clients, services, etc. for accessing and adding to Chyrp.
    #
    class XMLRPC extends IXR_Server {
        #
        # Function: __construct
        # Registers the various XMLRPC methods.
        #
        public function __construct() {
            set_error_handler('XMLRPC::error_handler');
            set_exception_handler('XMLRPC::exception_handler');

            $methods = array('pingback.ping'             => 'this:pingback_ping',

                             # MetaWeblog
                             'metaWeblog.getCategories'  => 'this:metaWeblog_getCategories',
                             'metaWeblog.getRecentPosts' => 'this:metaWeblog_getRecentPosts',
                             'metaWeblog.newMediaObject' => 'this:metaWeblog_newMediaObject',
                             'metaWeblog.getPost'        => 'this:metaWeblog_getPost',
                             'metaWeblog.newPost'        => 'this:metaWeblog_newPost',
                             'metaWeblog.editPost'       => 'this:metaWeblog_editPost',

                             # MetaWeblog API aliases for Blogger API
                             'metaWeblog.deletePost'     => 'this:blogger_deletePost',
                             'metaWeblog.getUsersBlogs'  => 'this:blogger_getUsersBlogs',

                             # MovableType
                             'mt.getCategoryList'        => 'this:mt_getCategoryList',
                             'mt.getPostCategories'      => 'this:mt_getPostCategories',
                             'mt.setPostCategories'      => 'this:mt_setPostCategories',
                             'mt.getRecentPostTitles'    => 'this:mt_getRecentPostTitles',
                             'mt.supportedTextFilters'   => 'this:mt_supportedTextFilters',
                             'mt.getTrackbackPings'      => 'this:mt_getTrackbackPings',
                             'mt.publishPost'            => 'this:mt_publishPost',
                             'mt.getTagList'             => 'this:mt_getTagList',
                             'mt.supportedMethods'       => 'this:listMethods',

                             # Blogger
                             'blogger.deletePost'        => 'this:blogger_deletePost',
                             'blogger.getUserInfo'       => 'this:blogger_getUserInfo',
                             'blogger.getUsersBlogs'     => 'this:blogger_getUsersBlogs',

                             # Chyrp
                             "chyrp.getRecentPosts"      => "this:chyrp_getRecentPosts",
                             "chyrp.newPost"             => "this:chyrp_newPost",
                             "chyrp.getPost"             => "this:chyrp_getPost",
                             "chyrp.editPost"            => "this:chyrp_editPost");

            Trigger::current()->filter($methods, "xmlrpc_methods");

            parent::__construct($methods);
        }

        #
        # Function: pingback_ping
        # Receive and register pingbacks. Calls the @pingback@ trigger.
        #
        # Parameters:
        #     $args - An array of the URL of the linking page and the URL it links to.
        #
        public function pingback_ping($args) {
            $config = Config::current();

            $linked_from = str_replace('&amp;', '&', $args[0]);
            $linked_to   = str_replace('&amp;', '&', $args[1]);

            $cleaned_url = str_replace(array("http://www.", "http://"), "", $config->url);

            if ($linked_to == $linked_from)
                return new IXR_ERROR(0, __("The from and to URLs cannot be the same."));

            if (!substr_count($linked_to, $cleaned_url))
                return new IXR_Error(0, __("There doesn't seem to be a valid link in your request."));

            if (preg_match("/url=([^&#]+)/", $linked_to, $url))
                $post = new Post(array("url" => $url[1]));
            else
                $post = MainController::current()->post_from_url(null,
                                                                 str_replace(rtrim($config->url, "/"), "/", $linked_to),
                                                                 true);

            if (!$post or $post->no_results or $post->status != 'public')
                return new IXR_Error(33, __("I can't find a post from that URL."));

            $linked_from = pingback_source($linked_from);
            if ($linked_from === false)
                return new IXR_Error(16, __('The source URL does not exist.'));

            # Wait for the "from" server to publish
            sleep(1);


            # Grab the page that linked here.
            $content = get_public_remote($linked_from);
            if ($content === false)
                return new IXR_Error(16, __('The source URL does not exist.'));

            # Get the title of the page.
            preg_match("/<title>([^<]+)<\/title>/i", $content, $title);
            $title = $title[1];

            if (empty($title))
                return new IXR_Error(32, __("There isn't a title on that page."));

            $content = strip_tags($content, "<a>");

            $url = preg_quote($linked_to, "/");
            if (!preg_match("/<a[^>]*{$url}[^>]*>([^>]*)<\/a>/", $content, $context)) {
                $url = str_replace("&", "&amp;", preg_quote($linked_to, "/"));
                if (!preg_match("/<a[^>]*{$url}[^>]*>([^>]*)<\/a>/", $content, $context)) {
                    $url = str_replace("&", "&#038;", preg_quote($linked_to, "/"));
                    if (!preg_match("/<a[^>]*{$url}[^>]*>([^>]*)<\/a>/", $content, $context))
                        return false;
                }
            }

            $context[1] = truncate($context[1], 100, "...", true);

            $excerpt = strip_tags(str_replace($context[0], $context[1], $content));

            $match = preg_quote($context[1], "/");
            $excerpt = preg_replace("/.*?\s(.{0,100}{$match}.{0,100})\s.*/s", "\\1", $excerpt);

            $excerpt = "[...] ".trim(normalize($excerpt))." [...]";

            $received = Trigger::current()->call('pingback', $post, $linked_to, $linked_from, $title, $excerpt);
            if ($received instanceof IXR_Error)
                return $received;

            return _f("Pingback from %s to %s registered!", array($linked_from, $linked_to));
        }

        #
        # Function: metaWeblog_getRecentPosts
        # Returns a list of the most recent posts.
        #
        # Parameters:
        #     $args - An array of the blog ID (not used), login, password and number of posts.
        #
        public function metaWeblog_getRecentPosts($args) {
            $this->auth($args[1], $args[2]);

            $config  = Config::current();
            $trigger = Trigger::current();
            $result  = array();

            foreach ($this->getRecentPosts($args[3]) as $post) {
                $struct = array(
                                'postid'            => $post->id,
                                'userid'            => $post->user_id,
                                'title'             => $post->title,
                                'dateCreated'       => new IXR_Date(when('Ymd\TH:i:s', $post->created_at)),
                                'description'       => $post->body,
                                'link'              => $post->url(),
                                'permaLink'         => $post->url(),
                                'mt_basename'       => $post->url,
                                'mt_allow_pings'    => (int) $config->enable_trackbacking);

                $result[] = $trigger->filter($struct, 'metaWeblog_getPost', $post);
            }

            return $result;
        }

        #
        # Function: metaWeblog_getCategories
        # Returns a list of all categories to which the post is assigned.
        #
        # Parameters:
        #     $args - An array of the blog ID (not used), login and password.
        #
        public function metaWeblog_getCategories($args) {
            $this->auth($args[1], $args[2]);

            $categories = array();
            return Trigger::current()->filter($categories, 'metaWeblog_getCategories');
        }

        #
        # Function: metaWeblog_newMediaObject
        # Uploads a file to the server.
        #
        # Parameters:
        #     $args - An array of the blog ID (not used), login, password and file.
        #             The file is an array with its @name@ and contents (@bits@).
        #
        public function metaWeblog_newMediaObject($args) {
            $this->auth($args[1], $args[2]);

            $config = Config::current();
            $name = basename(str_replace('\\', '/', (string) @$args[3]['name']));
            $extensions = array('jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp',
                                'mp3', 'm4a', 'ogg', 'oga', 'mp4', 'm4v', 'webm', 'mov', 'pdf');

            if (!in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), $extensions))
                return new IXR_Error(403, __("Files of this type can't be uploaded."));

            $temp = tempnam(sys_get_temp_dir(), 'chyrp');
            if ($temp === false)
                return new IXR_Error(500, __('Failed to write file.'));

            register_shutdown_function(function () use ($temp) {
                if (is_file($temp))
                    unlink($temp);
            });

            if (file_put_contents($temp, $args[3]['bits']) === false)
                return new IXR_Error(500, __("Failed to write file."));

            $file = upload(array('name' => $name, 'tmp_name' => $temp), $extensions, '', true);
            $path = MAIN_DIR.$config->uploads_path.$file;

            $url = $config->chyrp_url.$config->uploads_path.str_replace('+', '%20', urlencode($file));
            Trigger::current()->filter($url, 'metaWeblog_newMediaObject', $path);

            return array('url' => $url);
        }

        #
        # Function: metaWeblog_getPost
        # Retrieves a specified post.
        #
        # Parameters:
        #     $args - An array of the post ID, login and password.
        #
        public function metaWeblog_getPost($args) {
            $this->auth($args[1], $args[2]);
            global $user;

            $post = new Post($args[0], array('filter' => false));
            if ($post->no_results)
                return new IXR_Error(500, __('Post not found.'));

            if (!$post->editable($user))
                return new IXR_Error(500, __("You don't have permission to edit this post."));
            $struct = array(
                            'postid'            => $post->id,
                            'userid'            => $post->user_id,
                            'title'             => $post->title,
                            'dateCreated'       => new IXR_Date(when('Ymd\TH:i:s', $post->created_at)),
                            'description'       => $post->body,
                            'link'              => $post->url(),
                            'permaLink'         => $post->url(),
                            'mt_basename'       => $post->url,
                            'mt_allow_pings'    => (int) Config::current()->enable_trackbacking);

            Trigger::current()->filter($struct, 'metaWeblog_getPost', $post);
            return array($struct);
        }

        #
        # Function: metaWeblog_newPost
        # Creates a new post.
        #
        # Parameters:
        #     $args - An array of the blog ID (not used), login, password and post content,
        #             and whether to publish the post.
        #
        public function metaWeblog_newPost($args) {
            $this->auth($args[1], $args[2], 'add');
            global $user;

            # Support for extended body
            $body = $args[3]['description'];
            if (!empty($args[3]['mt_text_more']))
                $body .= '<!--more-->'.$args[3]['mt_text_more'];

            # Add excerpt to body so it isn't lost
            if (!empty($args[3]['mt_excerpt']))
                $body = $args[3]['mt_excerpt']."\n\n".$body;

            if (trim($body) === '')
                return new IXR_Error(500, __("Body can't be blank."));

            $clean = sanitize(oneof(@$args[3]['mt_basename'], $args[3]['title']));
            $url = Post::check_url($clean);

            $_POST['feather'] = XML_RPC_FEATHER;
            $_POST['created_at'] = oneof($this->convertFromDateCreated($args[3]), datetime());

            if ($user->group->can('add_post'))
                $_POST['status'] = ($args[4]) ? 'public' : 'draft';
            else
                $_POST['status'] = 'draft';

            $trigger = Trigger::current();
            $trigger->call('metaWeblog_newPost_preQuery', $args[3]);

            $post = Post::add(
                              array(
                                    'title' => $args[3]['title'],
                                    'body'  => $body),
                              $clean,
                              $url,
                              null,
                              $user);

            if ($post->no_results)
                return new IXR_Error(500, __("Post not found."));

            $trigger->call('metaWeblog_newPost', $args[3], $post);

            return $post->id;
        }

        #
        # Function: metaWeblog_editPost
        # Updates a specified post.
        #
        # Parameters:
        #     $args - An array of the post ID, login, password and post content,
        #             and whether to publish the post.
        #
        public function metaWeblog_editPost($args) {
            $this->auth($args[1], $args[2], 'edit');
            global $user;

            if (!Post::exists($args[0]))
                return new IXR_Error(500, __("Post not found."));

            # Support for extended body
            $body = $args[3]['description'];
            if (!empty($args[3]['mt_text_more']))
                $body .= '<!--more-->'.$args[3]['mt_text_more'];

            # Add excerpt to body so it isn't lost
            if (!empty($args[3]['mt_excerpt']))
                $body = $args[3]['mt_excerpt']."\n\n".$body;

            if (trim($body) === '')
                return new IXR_Error(500, __("Body can't be blank."));

            $post = new Post($args[0], array('filter' => false));

            # More specific permission check
            if (!$post->editable($user))
                return new IXR_Error(500, __("You don't have permission to edit this post."));

            # Enforce post status when necessary
            if (!$user->group->can('edit_post') and
                !($user->group->can('edit_own_post') and $post->user_id == $user->id))
                $status = 'draft';
            else if ($post->status !== 'public' and $post->status !== 'draft')
                $status = $post->status;
            else
                $status = ($args[4]) ? 'public' : 'draft';

            $trigger = Trigger::current();
            $trigger->call('metaWeblog_editPost_preQuery', $args[3], $post);

            $post->update(
                          array('title' => $args[3]['title'], 'body' => $body),
                          null,
                          null,
                          $status,
                          null,
                          sanitize(oneof(@$args[3]['mt_basename'], $args[3]['title'])),
                          oneof($this->convertFromDateCreated($args[3]), $post->created_at));

            $trigger->call('metaWeblog_editPost', $args[3], $post);

            return true;
        }

        #
        # Function: blogger_deletePost
        # Deletes a specified post.
        #
        # Parameters:
        #     $args - An array of the application key (not used), post ID, login and password.
        #
        public function blogger_deletePost($args) {
            $this->auth($args[2], $args[3], 'delete');
            global $user;

            $post = new Post($args[1], array('filter' => false));

            if ($post->no_results)
                return new IXR_Error(500, __("Post not found."));
            else if (!$post->deletable($user))
                return new IXR_Error(500, __("You don't have permission to delete this post."));

            Post::delete($post->id);
            return true;
        }

        #
        # Function: blogger_getUsersBlogs
        # Returns information about the Chyrp installation.
        #
        # Parameters:
        #     $args - An array of the application key (not used), login and password.
        #
        public function blogger_getUsersBlogs($args) {
            $this->auth($args[1], $args[2]);

            $config = Config::current();
            return array(array(
                               'url'      => $config->url,
                               'blogName' => $config->name,
                               'blogid'   => 1));
        }

        #
        # Function: blogger_getUserInfo
        # Retrieves a specified user.
        #
        # Parameters:
        #     $args - An array of the application key (not used), login and password.
        #
        public function blogger_getUserInfo($args) {
            $this->auth($args[1], $args[2]);
            global $user;

            return array(array(
                               'userid'    => $user->id,
                               'nickname'  => $user->full_name,
                               'firstname' => '',
                               'lastname'  => '',
                               'email'     => $user->email,
                               'url'       => $user->website));
        }

        #
        # Function: mt_getRecentPostTitles
        # Returns a bandwidth-friendly list of the most recent posts.
        #
        # Parameters:
        #     $args - An array of the blog ID (not used), login, password and number of posts.
        #
        public function mt_getRecentPostTitles($args) {
            $this->auth($args[1], $args[2]);

            $result = array();

            foreach ($this->getRecentPosts($args[3]) as $post) {
                $result[] = array(
                                  'postid'      => $post->id,
                                  'userid'      => $post->user_id,
                                  'title'       => $post->title,
                                  'dateCreated' => new IXR_Date(when('Ymd\TH:i:s', $post->created_at)));
            }

            return $result;
        }

        #
        # Function: mt_getCategoryList
        # Returns a list of categories.
        #
        # Parameters:
        #     $args - An array of the blog ID (not used), login and password.
        #
        public function mt_getCategoryList($args) {
            $this->auth($args[1], $args[2]);

            $categories = array();
            return Trigger::current()->filter($categories, 'mt_getCategoryList');
        }

        #
        # Function: mt_getPostCategories
        # Returns a list of all categories to which the post is assigned.
        #
        # Parameters:
        #     $args - An array of the post ID, login and password.
        #
        public function mt_getPostCategories($args) {
            $this->auth($args[1], $args[2]);
            global $user;

            $post = new Post($args[0], array('filter' => false));
            if ($post->no_results)
                return new IXR_Error(500, __('Post not found.'));

            if (!$post->editable($user))
                return new IXR_Error(500, __("You don't have permission to edit this post."));

            $categories = array();
            return Trigger::current()->filter($categories, 'mt_getPostCategories', $post);
        }

        #
        # Function: mt_setPostCategories
        # Sets the categories for a post.
        #
        # Parameters:
        #     $args - An array of the post ID, login, password and categories.
        #
        public function mt_setPostCategories($args) {
            $this->auth($args[1], $args[2], 'edit');
            global $user;

            $post = new Post($args[0], array('filter' => false));

            if ($post->no_results)
                return new IXR_Error(500, __("Post not found."));
            else if (!$post->deletable($user))
                return new IXR_Error(500, __("You don't have permission to edit this post."));

            Trigger::current()->call('mt_setPostCategories', $args[3], $post);
            return true;
        }

        #
        # Function: mt_supportedTextFilters
        # Returns an empty array, as this is not applicable for Chyrp.
        #
        public function mt_supportedTextFilters() {
            return array();
        }

        #
        # Function: getRecentPosts
        # Returns an array of the most recent posts.
        #
        # Parameters:
        #     $limit - Number of posts to return.
        #
        private function getRecentPosts($limit) {
            global $user;

            if (!in_array(XML_RPC_FEATHER, Config::current()->enabled_feathers))
                throw new Exception(_f("The %s feather is not enabled.", array(XML_RPC_FEATHER)));

            $where = array('feather' => XML_RPC_FEATHER);

            if ($user->group->can('view_own_draft', 'view_draft'))
                $where['status'] = array('public', 'draft');
            else
                $where['status'] = 'public';

            if (!$user->group->can('view_draft', 'edit_draft', 'edit_post', 'delete_draft', 'delete_post'))
                $where['user_id'] = $user->id;

            return Post::find(
                              array(
                                    'where'  => $where,
                                    'order'  => 'created_at DESC, id DESC',
                                    'limit'  => max(0, (int) $limit)),
                              array('filter' => false));
        }

        #
        # Function: convertFromDateCreated
        # Converts an IXR_Date (in $args['dateCreated']) to SQL date format.
        #
        # Parameters:
        #     $args - The post content sent by the client.
        #
        private function convertFromDateCreated($args) {
            if (array_key_exists('dateCreated', $args))
                return when('Y-m-d H:i:s', $args['dateCreated']->getIso());
            else
                return null;
        }

        #
        # Function: auth
        # Authenticates a given login and password, and checks for appropriate permission
        #
        # Parameters:
        #     $login - The Login or e-mail address of the user.
        #     $password - The user's password.
        #     $do - What the user needs permission to do with posts or drafts: "add", "edit" or "delete".
        #
        private function auth($login, $password, $do = 'add') {
            if (!Config::current()->enable_xmlrpc)
                throw new Exception(__("XML-RPC support is disabled for this site."));

            global $user;
            $user = User::check($login, $password);
            if (!$user)
                throw new Exception(__("Login incorrect."));

            if (!$user->approved)
                throw new Exception(__("Your account isn't active yet."));

            if (!$user->group->can("{$do}_own_post", "{$do}_post", "{$do}_draft", "{$do}_own_draft"))
                throw new Exception(_f("You don't have permission to %s posts/drafts.", array($do)));
        }

        #
        # Function: error_handler
        #
        # Parameters:
        #     $errno - The level of the error.
        #     $errstr - The error message.
        #     $errfile - The file the error occurred in.
        #     $errline - The line the error occurred on.
        #
        public static function error_handler($errno, $errstr, $errfile, $errline) {
            if (!(error_reporting() & $errno)) return; # Suppressed or not reported.
            throw new ErrorException($errstr, 0, $errno, $errfile, $errline);
        }

        #
        # Function: exception_handler
        # Answers with the message of an exception thrown in this file; any other is logged and answered without details.
        #
        # Parameters:
        #     $exception - The exception that was thrown.
        #
        public static function exception_handler($exception) {
            if (get_class($exception) == 'Exception' and $exception->getFile() == __FILE__)
                $message = $exception->getMessage();
            else {
                error_log('XML-RPC: '.strtok($exception->getMessage(), "\n").' ('.$exception->getFile().':'.$exception->getLine().')');
                $message = __('The request failed because of an error on the server.');
            }

            $ixr_error = new IXR_Error(500, $message);
            echo $ixr_error->getXml();
        }

    }

    $server = new XMLRPC();
