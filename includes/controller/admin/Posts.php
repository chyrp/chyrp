<?php
    /**
     * Class: AdminPosts
     * Writing and managing posts, for <AdminController>.
     */
    class AdminPosts {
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
         * Function: bookmarklet
         * Post writing, from the bookmarklet.
         */
        public function bookmarklet() {
            if (!Visitor::current()->group->can("add_post", "add_draft"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to create posts."));

            $config = Config::current();

            if (empty($config->enabled_feathers))
                error(__("No Feathers"), __("Please install a feather or two in order to add a post."));

            if (!isset($this->admin->selected_bookmarklet))
                fallback($feather, reset($config->enabled_feathers));
            else
                $feather = $this->admin->selected_bookmarklet;

            fallback($_GET['url']);
            fallback($_GET['title']);
            fallback($_GET['selection']);

            $page_title = fix($_GET['title'], true, true);
            $page_url = web_address($_GET['url']);
            $page_link = $page_url ? '<a href="'.fix($page_url, true, true).'">'.$page_title.'</a>' : $page_title;

            $this->admin->display('bookmarklet',
                           array("done" => isset($_GET['done']),
                                 "feathers" => Feathers::$instances,
                                 "selected_feather" => Feathers::$instances[$feather],
                                 'args' => array('url' => $_GET['url'],
                                                 'page_url' => $_GET['url'],
                                                 'page_link' => '(via '.$page_link.')',
                                                 'title' => $_GET['title'],
                                                 'page_title' => $_GET['title'],
                                                 'selection' => $_GET['selection'])));
        }

        /**
         * Function: write_post
         * Post writing.
         */
        public function write_post() {
            if (!Visitor::current()->group->can("add_post", "add_draft"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to create posts."));

            $config = Config::current();

            if (empty($config->enabled_feathers))
                error(__("No Feathers"), __("Please install a feather or two in order to add a post."));

            fallback($_GET['feather'], reset($config->enabled_feathers));
            $this->check_feather($_GET['feather']);

            Trigger::current()->filter($options, array("write_post_options", "post_options"));

            $post = new stdClass();
            $post->status = isset($config->default_post_status) ? $config->default_post_status : 'public';

            $this->admin->display('write_post',
                           array("groups" => Group::find(array("order" => "id ASC")),
                                 "options" => $options,
                                 "feathers" => Feathers::$instances,
                                 'feather' => Feathers::$instances[$_GET['feather']],
                                 'post' => $post));
        }

        /**
         * Function: check_feather
         * Shows an error page when a feather isn't enabled.
         *
         * Parameters:
         *     $feather - The folder name of the feather.
         */
        private function check_feather($feather) {
            if (!is_string($feather) or !isset(Feathers::$instances[$feather]))
                error(__('Feather Not Enabled'), __('This kind of post can\'t be written because its feather isn\'t enabled.'), array(), 400);
        }

        /**
         * Function: add_post
         * Adds a post when the form is submitted.
         */
        public function add_post() {
            $visitor = Visitor::current();

            if (!$visitor->group->can("add_post", "add_draft"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to create posts."));

            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            if (!isset($_POST['draft']) and !$visitor->group->can("add_post"))
                $_POST['draft'] = 'true';

            fallback($_POST['feather'], '');
            $this->check_feather($_POST['feather']);

            $post = Feathers::$instances[$_POST['feather']]->submit();

            if (!$post->redirect)
                $post->redirect = "/admin/?action=write_post";

            if (!isset($_POST['bookmarklet']))
                Flash::notice(__("Post created!"), $post->redirect);
            else
                redirect($post->redirect);
        }

        /**
         * Function: edit_post
         * Post editing.
         */
        public function edit_post() {
            if (empty($_GET['id']))
                error(__('No ID Specified'), __('An ID is required to edit a post.'), array(), 400);

            $post = new Post($_GET['id'], array("drafts" => true, "filter" => false));

            if (!$post->editable())
                show_403(__("Access Denied"), __("You do not have sufficient privileges to edit this post."));

            Trigger::current()->filter($options, array("edit_post_options", "post_options"), $post);

            $this->admin->display('edit_post',
                           array("post" => $post,
                                 "groups" => Group::find(array("order" => "id ASC")),
                                 "options" => $options,
                                 "feather" => Feathers::$instances[$post->feather]));
        }

        /**
         * Function: update_post
         * Updates a post when the form is submitted.
         */
        public function update_post() {
            if (empty($_POST['id']))
                error(__('No ID Specified'), __('An ID is required to edit a post.'), array(), 400);

            $post = new Post($_POST['id'], array("drafts" => true));

            if (isset($_POST['publish']))
                $_POST['status'] = "public";

            if ($post->no_results)
                Flash::warning(__("Post not found."), "/admin/?action=manage_posts");

            if (!$post->editable())
                show_403(__("Access Denied"), __("You do not have sufficient privileges to edit this post."));

            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            $visitor = Visitor::current();
            if (!$visitor->group->can('edit_post') and
                !($visitor->group->can('edit_own_post') and $visitor->owns($post)))
                $_POST['status'] = 'draft';

            Feathers::$instances[$post->feather]->update($post);

            if (isset($_POST['ajax']))
                exit((string) $_POST['id']);

            if (!$post->manageable_by($visitor))
                Flash::notice(__("Post updated. With its new status, you can't view it any more."), '/admin/?action=manage_posts');

            if (!$post->visible_to($visitor))
                Flash::notice(__('Post updated.'), '/admin/?action=manage_posts');

            Flash::notice(_f('Post updated. <a href="%s">View Post &rarr;</a>',
                             array($post->url())),
                          '/admin/?action=manage_posts');
        }

        /**
         * Function: delete_post
         * Post deletion (confirm page).
         */
        public function delete_post() {
            if (empty($_GET['id']))
                error(__('No ID Specified'), __('An ID is required to delete a post.'), array(), 400);

            $post = new Post($_GET['id'], array("drafts" => true));

            if (!$post->deletable())
                show_403(__("Access Denied"), __("You do not have sufficient privileges to delete this post."));

            $this->admin->display('delete_post', array('post' => $post));
        }

        /**
         * Function: destroy_post
         * Destroys a post (the real deal).
         */
        public function destroy_post() {
            if (empty($_POST['id']))
                error(__('No ID Specified'), __('An ID is required to delete a post.'), array(), 400);

            if ($_POST['destroy'] == "bollocks")
                redirect("/admin/?action=manage_posts");

            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            $post = new Post($_POST['id'], array("drafts" => true));
            if ($post->no_results)
                Flash::warning(__('Post not found.'), '/admin/?action=manage_posts');

            if (!$post->deletable())
                show_403(__("Access Denied"), __("You do not have sufficient privileges to delete this post."));

            Post::delete($post->id);

            Flash::notice(__("Post deleted."), "/admin/?action=manage_posts");
        }

        /**
         * Function: manage_posts
         * Post managing.
         */
        public function manage_posts() {
            if (!Post::any_editable() and !Post::any_deletable())
                show_403(__("Access Denied"), __("You do not have sufficient privileges to manage any posts."));

            fallback($_GET['query'], "");

            list($where, $params) = keywords($_GET['query'], 'post_attributes.value LIKE :query OR url LIKE :query', 'posts');

            $visitor = Visitor::current();
            if (!$visitor->group->can("view_draft", "edit_draft", "edit_post", "delete_draft", "delete_post"))
                $where["user_id"] = $visitor->id;

            $results = Post::find(array("placeholders" => true,
                                        "drafts" => true,
                                        "where" => $where,
                                        "params" => $params));

            $ids = array();
            foreach ($results[0] as $result)
                $ids[] = $result["id"];

            $rows = empty($ids) ? array() : Post::find(array('placeholders' => true,
                                                             'drafts' => true,
                                                             'where' => array('id' => $ids)))[0];

            $authors = array();
            $feathers = array();
            foreach ($rows as $row) {
                $authors[(int) $row['user_id']] = true;
                $feathers[(string) $row['feather']] = true;
            }

            $sorting = Post::sorting();
            Trigger::current()->filter($sorting, 'manage_posts_sorting');
            $sort = new Sorting($sorting, 'posted', 'desc');

            $posts = new Paginator($sort->placeholders(array($rows, 'Post'), 'posts'), 25);

            $author_options = array();
            if (!empty($authors))
                foreach (User::find(array('where' => array('id' => array_keys($authors)), 'order' => 'login ASC')) as $user)
                    $author_options[(string) $user->id] = oneof($user->full_name, $user->login);

            $feather_options = array();
            foreach (array_keys($feathers) as $name)
                $feather_options[$name] = isset(Feathers::$instances[$name]) ? camelize($name, true) : $name ;

            $months = array();
            foreach (Theme::current()->archives_list() as $archive)
                $months[] = array('token' => 'year:'.when('Y', $archive['when']).' month:'.when('n', $archive['when']),
                                  'label' => _f('%s (%d)', array(when('%B %Y', $archive['when'], true), $archive['count'])));

            $keywords = array(array('token' => 'status:draft', 'label' => __('Drafts')),
                              array('token' => 'status:public', 'label' => __('Published')),
                              array('token' => 'status:scheduled', 'label' => __('Scheduled')),
                              array('token' => 'status:private', 'label' => __('Private')),
                              array('token' => 'status:registered_only', 'label' => __('Registered only')),
                              array('token' => 'author:me', 'label' => __('Written by you')),
                              array('token' => 'year:'.date('Y'), 'label' => __('This year')));
            foreach ($author_options as $id => $name) {
                $user = new User($id);
                $keywords[] = array('token' => 'author:'.$user->login, 'label' => _f('Written by %s', array($name)));
            }
            foreach (array_keys($feather_options) as $name)
                $keywords[] = array('token' => 'feather:'.$name, 'label' => _f('%s posts', array(camelize($name, true))));
            $keywords = array_merge($keywords, $months);

            $listing = Listing::build(array('action'       => 'manage_posts',
                                            'paginator'    => $posts,
                                            'sort'         => $sort,
                                            'title'        => __('Posts'),
                                            'count'        => sprintf(_p('%d post', '%d posts', $posts->total), $posts->total),
                                            'search'       => 'query',
                                            'search_label' => __('Search posts'),
                                            'help'         => true,
                                            'actions'      => Visitor::current()->group->can('add_post', 'add_draft') ?
                                                                  array(array('url' => '?action=write_post', 'title' => __('Write'), 'icon' => 'add', 'class' => 'yay')) :
                                                                  array(),
                                            'keywords'     => $keywords,
                                            'empty'        => array('none' => __('There are no posts yet.'),
                                                                    'filtered' => __('No posts match.'),
                                                                    'url' => '?action=write_post',
                                                                    'link' => __('Write the first one'))));

            foreach ($posts->paginated as &$post) {
                if (preg_match_all("/\{([0-9]+)\}/", $post->status, $matches)) {
                    $groups = array();
                    $groupClasses = array();

                    foreach ($matches[1] as $id) {
                        $group = new Group($id);
                        $groups[] = '<span class="group_prefix">Group:</span> '.fix($group->name, true);
                        $groupClasses[] = "group-".$id;
                    }

                    $post->status_name = join(", ", $groups);
                    $post->status_class = join(" ", $groupClasses);
                } else {
                    $post->status_name = camelize($post->status, true);
                    $post->status_class = $post->status;
                }
            }

            $this->admin->display('manage_posts', array('posts' => $posts, 'listing' => $listing, 'sort' => $sort));
        }

        /**
         * Function: upload_image
         * Stores an image sent from the editor and answers with its address as JSON, or with the reason it wasn't stored.
         */
        public function upload_image() {
            if ($_SERVER['REQUEST_METHOD'] === 'POST' and !same_origin())
                show_403(__('Access Denied'), __('This request came from another site.'));

            if (!Visitor::current()->group->can('add_post'))
                show_403(__('Access Denied'), __('You do not have sufficient privileges to create posts.'));

            ini_set('html_errors', '0');

            $file = $_FILES['file'] ?? null;
            if (!is_array($file) or !is_string($file['name'] ?? null)) {
                $most = ini_parse_quantity(ini_get('post_max_size'));
                if ($most > 0 and (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > $most)
                    return self::refuse_image(_f('A file is larger than %s, the most this server accepts.', array(ini_get('post_max_size'))));

                error(__('Upload Error'), __('ERROR: Invalid Upload'), array(), 400);
            }

            if ($file['error'] === UPLOAD_ERR_INI_SIZE or $file['error'] === UPLOAD_ERR_FORM_SIZE)
                return self::refuse_image(_f('A file is larger than %s, the most this server accepts.', array(ini_get('upload_max_filesize'))));

            if ($file['error'] !== UPLOAD_ERR_OK)
                return self::refuse_image(__('Couldn\'t upload file.'));

            $type = @getimagesize($file['tmp_name'])[2] ?? null;
            $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (!in_array($type, array(IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF, IMAGETYPE_WEBP), true) or
                !in_array($extension, array('jpg', 'jpeg', 'png', 'gif', 'webp'), true) or
                ($extension === 'webp' and $type !== IMAGETYPE_WEBP))
                return self::refuse_image(__('Only PNG, JPEG, GIF and WebP images are accepted.'));

            $config = Config::current();

            # Send the JSON back to the editor
            echo stripslashes(json_encode(array('filelink' => $config->chyrp_url.$config->uploads_path.upload($file, array($extension)))));
        }

        /**
         * Function: refuse_image
         * Answers the editor with the reason an image wasn't stored, as JSON.
         *
         * Parameters:
         *     $message - The reason.
         */
        private static function refuse_image($message) {
            http_response_code(400);
            header('Content-Type: application/json');
            echo json_encode(array('error' => $message));
        }

        /**
         * Function: uploaded_images
         * Answers with the images in the uploads folder as JSON, for the editor.
         */
        public function uploaded_images() {
            if (!Visitor::current()->group->can('add_post'))
                show_403(__('Access Denied'), __('You do not have sufficient privileges to create posts.'));

            ini_set('html_errors', '0');

            $config = Config::current();

            $files = array();
            $uploads = $config->chyrp_url.$config->uploads_path;
            $directory = MAIN_DIR.$config->uploads_path;

            if ($handle = opendir($directory)) {
                while ($image = readdir($handle)) {
                    if (!in_array($image, array('.', '..')) and !is_dir($directory.$image)) {
                        $extension = strtolower(pathinfo($image, PATHINFO_EXTENSION));
                        if (in_array($extension, array('jpg', 'jpeg', 'gif', 'png', 'webp', 'bmp')))
                            $files[] = array('thumb' => $uploads.$image, 'image' => $uploads.$image);
                    }
                }
            }

            echo stripslashes(json_encode($files));
        }
    }
