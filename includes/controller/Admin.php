<?php
    /**
     * Class: Admin Controller
     * The logic behind the Admin area.
     */
    #[\AllowDynamicProperties]
    class AdminController {
        # Boolean: $displayed
        # Has anything been displayed?
        public $displayed = false;

        # Array: $context
        # Contains the context for various admin pages, to be passed to the Twig templates.
        public $context = array();

        # String: $selected_bookmarklet
        # Holds the name of the Feather to be selected when they open the bookmarklet.
        public $selected_bookmarklet;

        # String: $base
        # The base path for this controller.
        public $base = "admin";

        # Boolean: $feed
        # Is the current page a feed?
        public $feed = false;

        # Array: $parts
        # The parts of the admin that are loaded, by name.
        private $parts = array();

        /**
         * Function: __construct
         * Prepares Twig.
         */
        private function __construct() {
            $this->admin_theme = fallback(Config::current()->admin_theme, "default");

            $this->theme = new Twig_Loader(MAIN_DIR."/admin/themes/".$this->admin_theme,
                                            (is_writable(INCLUDES_DIR."/caches") and !DEBUG) ?
                                                INCLUDES_DIR."/caches" :
                                                null);

            $this->default = new Twig_Loader(MAIN_DIR."/admin/themes/default",
                                            (is_writable(INCLUDES_DIR."/caches") and !DEBUG) ?
                                                INCLUDES_DIR."/caches" :
                                                null);
        }

        /**
         * Function: parse
         * Determines the action.
         *
         * Parameters:
         *     $route - The <Route> to set the action of.
         */
        public function parse($route) {
            $visitor = Visitor::current();

            # Protect non-responder functions.
            if (in_array(strtolower((string) $route->action), array('__construct', 'parse', 'part', 'subnav_context', 'admin_menu', 'display', 'current', 'notices')))
                show_404();

            $tabs = array('write', 'manage', 'settings', 'extend');

            if (empty($route->action) or in_array($route->action, $tabs)) {
                foreach (empty($route->action) ? $tabs : array($route->action) as $tab)
                    if ($action = $this->first_page($tab))
                        return $route->action = $action;

                show_403(__('Access Denied'), __('You do not have sufficient privileges to view this area.'));
            }

            Trigger::current()->filter($route->action, "admin_determine_action");

            if (!isset($route->action))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to view this area."));
        }

        /**
         * Function: first_page
         * Returns the action of the first page of a tab that the visitor may use, or null if there's none. Core's
         * pages come first, then those of modules.
         *
         * Parameters:
         *     $tab - "write", "manage", "settings" or "extend".
         */
        private function first_page($tab) {
            $group = Visitor::current()->group;

            if ($tab == 'write') {
                if ($group->can('add_post', 'add_draft') and !empty(Config::current()->enabled_feathers))
                    return 'write_post';
                if ($group->can('add_page'))
                    return 'write_page';
            } elseif ($tab == 'manage') {
                if (Post::any_editable() or Post::any_deletable())
                    return 'manage_posts';
                if ($group->can('edit_page', 'delete_page'))
                    return 'manage_pages';
                if ($group->can('add_user', 'edit_user', 'delete_user'))
                    return 'manage_users';
                if ($group->can('add_group', 'edit_group', 'delete_group'))
                    return 'manage_groups';
            } elseif ($tab == 'settings' and $group->can('change_settings'))
                return 'general_settings';
            elseif ($tab == 'extend' and $group->can('toggle_extensions'))
                return 'modules';

            $trigger = Trigger::current();
            $action = $tab;
            $trigger->filter($action, 'admin_determine_action');
            if (!empty($action) and $action != $tab)
                return $action;

            $navs = array();
            $trigger->filter($navs, ($tab == 'write') ? array('admin_write_nav', 'write_nav') : $tab.'_nav');
            foreach ($navs as $action => $nav)
                if ((!isset($nav['show']) or $nav['show']) and preg_match('/^\w+$/', (string) $action))
                    return $action;

            if ($tab == 'manage' and $group->can('change_settings'))
                return 'import';

            return null;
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

            if (!isset($this->selected_bookmarklet))
                fallback($feather, reset($config->enabled_feathers));
            else
                $feather = $this->selected_bookmarklet;

            fallback($_GET['url']);
            fallback($_GET['title']);
            fallback($_GET['selection']);

            $page_title = fix($_GET['title'], true, true);
            $page_url = web_address($_GET['url']);
            $page_link = $page_url ? '<a href="'.fix($page_url, true, true).'">'.$page_title.'</a>' : $page_title;

            $this->display("bookmarklet",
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

            $this->display("write_post",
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

            $this->display("edit_post",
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

            $this->display("delete_post", array("post" => $post));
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

            $this->display('manage_posts', array('posts' => $posts, 'listing' => $listing, 'sort' => $sort));
        }

        /**
         * Function: write_page
         * Page creation.
         */
        public function write_page() {
            if (!Visitor::current()->group->can("add_page"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to create pages."));

            $this->display("write_page", array("pages" => Page::find()));
        }

        /**
         * Function: add_page
         * Adds a page when the form is submitted.
         */
        public function add_page() {
            if (!Visitor::current()->group->can("add_page"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to create pages."));

            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            if (empty($_POST['title']) and empty($_POST['slug']))
                error(__('Error'), __('Title and slug cannot be blank.'), array(), 400);

            $page = Page::add($_POST['title'],
                              $_POST['body'],
                              null,
                              $_POST['parent_id'],
                              !empty($_POST['public']),
                              !empty($_POST['show_in_list']),
                              0,
                              (!empty($_POST['slug']) ? $_POST['slug'] : sanitize($_POST['title'])));

            Flash::notice(__("Page created!"), $page->url());
        }

        /**
         * Function: edit_page
         * Page editing.
         */
        public function edit_page() {
            if (!Visitor::current()->group->can("edit_page"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to edit this page."));

            if (empty($_GET['id']))
                error(__('No ID Specified'), __('An ID is required to edit a page.'), array(), 400);

            $this->display("edit_page",
                           array("page" => new Page($_GET['id'], array("filter" => false)),
                                 "pages" => Page::find(array("where" => array("id not" => $_GET['id'])))));
        }

        /**
         * Function: update_page
         * Updates a page when the form is submitted.
         */
        public function update_page() {
            if (!Visitor::current()->group->can("edit_page"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to edit pages."));

            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            if (empty($_POST['title']) and empty($_POST['slug']))
                error(__('Error'), __('Title and slug cannot be blank.'), array(), 400);

            $page = new Page($_POST['id']);

            if ($page->no_results)
                Flash::warning(__("Page not found."), "/admin/?action=manage_pages");

            $page->update($_POST['title'], $_POST['body'], null, $_POST['parent_id'], !empty($_POST['public']), !empty($_POST['show_in_list']), $page->list_order, null, oneof($_POST['slug'], sanitize($_POST['title'])));

            if (!isset($_POST['ajax']))
                Flash::notice(_f("Page updated. <a href=\"%s\">View Page &rarr;</a>",
                                 array($page->url())),
                              "/admin/?action=manage_pages");
        }

        /**
         * Function: reorder_pages
         * Reorders pages.
         */
        public function reorder_pages() {
            if (!Visitor::current()->group->can('edit_page'))
                show_403(__('Access Denied'), __('You do not have sufficient privileges to edit pages.'));

            if (!valid_key($_POST))
                show_403(__('Access Denied'), __('Invalid security key.'));

            foreach ((array) @$_POST['list_order'] as $id => $order) {
                $page = new Page((int) $id, array('filter' => false));
                if ($page->no_results)
                    continue;

                $page->update($page->title, $page->body, null, $page->parent_id, $page->public, $page->show_in_list, (int) $order, null, $page->url);
            }

            Flash::notice(__("Pages reordered."), "/admin/?action=manage_pages");
        }

        /**
         * Function: delete_page
         * Page deletion (confirm page).
         */
        public function delete_page() {
            if (!Visitor::current()->group->can("delete_page"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to delete pages."));

            if (empty($_GET['id']))
                error(__('No ID Specified'), __('An ID is required to delete a page.'), array(), 400);

            $this->display("delete_page", array("page" => new Page($_GET['id'])));
        }

        /**
         * Function: destroy_page
         * Destroys a page.
         */
        public function destroy_page() {
            if (!Visitor::current()->group->can("delete_page"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to delete pages."));

            if (empty($_POST['id']))
                error(__('No ID Specified'), __('An ID is required to delete a post.'), array(), 400);

            if ($_POST['destroy'] == "bollocks")
                redirect("/admin/?action=manage_pages");

            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            $page = new Page($_POST['id']);
            if ($page->no_results)
                Flash::warning(__('Page not found.'), '/admin/?action=manage_pages');

            foreach ($page->children as $child)
                if (isset($_POST['destroy_children']))
                    Page::delete($child->id, true);
                else
                    $child->update($child->title, $child->body, null, 0, $child->public, $child->show_in_list, $child->list_order, null, $child->url);

            Page::delete($page->id);

            Flash::notice(__("Page deleted."), "/admin/?action=manage_pages");
        }

        /**
         * Function: manage_pages
         * Page managing.
         */
        public function manage_pages() {
            $visitor = Visitor::current();
            if (!$visitor->group->can("edit_page") and !$visitor->group->can("delete_page"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to manage pages."));

            fallback($_GET['query'], "");
            list($where, $params) = keywords($_GET['query'], "title LIKE :query OR body LIKE :query", "pages");

            $rows = Page::find(array('placeholders' => true, 'where' => $where, 'params' => $params))[0];

            $sort = new Sorting(array('title'   => array('sql' => 'LOWER(__pages.title)'),
                                      'created' => array('sql' => '__pages.created_at', 'first' => 'desc'),
                                      'updated' => array('sql' => "COALESCE(__pages.updated_at, '0001-01-01 00:00:00')", 'first' => 'desc'),
                                      'status'  => array('sql' => '__pages.public', 'first' => 'desc'),
                                      'author'  => array('sql' => "LOWER(COALESCE((SELECT login FROM __users WHERE __users.id = __pages.user_id), ''))")),
                                'created', 'desc');

            $pages = new Paginator($sort->placeholders(array($rows, 'Page'), 'pages'), 25);

            $listing = Listing::build(array('action'       => 'manage_pages',
                                            'paginator'    => $pages,
                                            'sort'         => $sort,
                                            'title'        => __('Pages'),
                                            'count'        => sprintf(_p('%d page', '%d pages', $pages->total), $pages->total),
                                            'search_label' => __('Search pages'),
                                            'help'         => true,
                                            'actions'      => $visitor->group->can('add_page') ?
                                                                  array(array('url' => '?action=write_page', 'title' => __('Add Page'), 'icon' => 'add', 'class' => 'yay')) :
                                                                  array(),
                                            'keywords'     => array(array('token' => 'public:1', 'label' => __('Public')),
                                                                    array('token' => 'public:0', 'label' => __('Private')),
                                                                    array('token' => 'show_in_list:0', 'label' => __('Not in the page list')),
                                                                    array('token' => 'author:me', 'label' => __('Written by you'))),
                                            'empty'        => array('none' => __('There are no pages yet.'),
                                                                    'filtered' => __('No pages match.'),
                                                                    'url' => '?action=write_page',
                                                                    'link' => __('Add the first one'))));

            $this->display('manage_pages', array('pages' => $pages, 'listing' => $listing, 'sort' => $sort));
        }

        /**
         * Function: new_user
         * User creation.
         */
        public function new_user() {
            if (!Visitor::current()->group->can("add_user"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to add users."));

            $config = Config::current();

            $this->display("new_user",
                array("default_group" => new Group($config->default_group),
                    "groups" => Group::find(
                        array("where" =>
                            array("id not" =>
                                array($config->guest_group, $config->default_group)
                            ),
                            "order" => "id DESC"
                        )
                    )
                )
            );
        }

        /**
         * Function: add_user
         * Add a user when the form is submitted.
         */
        public function add_user() {
            if (!Visitor::current()->group->can("add_user"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to add users."));

            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            if (empty($_POST['login']))
                error(__('Error'), __('Please enter a username for your account.'), array(), 400);

            if (User::login_used($_POST['login']) or User::email_used($_POST['login']))
                error(__('Error'), __('That username is already in use.'), array(), 400);

            if (empty($_POST['password1']) or empty($_POST['password2']))
                error(__('Error'), __('Password cannot be blank.'), array(), 400);
            elseif ($_POST['password1'] != $_POST['password2'])
                error(__('Error'), __('Passwords do not match.'), array(), 400);

            if (empty($_POST['email']))
                error(__('Error'), __('E-mail address cannot be blank.'), array(), 400);
            elseif (!valid_email($_POST['email']))
                error(__('Error'), __('Invalid e-mail address.'), array(), 400);
            elseif (User::email_used($_POST['email']))
                error(__('Error'), __('That e-mail address is already in use.'), array(), 400);

            if (!empty($_POST['website']) and strpos($_POST['website'], '://') === false) {
                $_POST['website'] = 'http://' . $_POST['website'];
            }

            User::add($_POST['login'],
                      $_POST['password1'],
                      $_POST['email'],
                      $_POST['full_name'],
                      $_POST['bio'],
                      $_POST['website'],
                      null,
                      isset($_POST['approved']) ? 1 : 0,
                      $_POST['group']);

            Flash::notice(__("User added."), "/admin/?action=manage_users");
        }

        /**
         * Function: edit_user
         * User editing. An account that hasn't been activated yet is in the guest group, which isn't listed,
         * so the default group for new users is selected for it.
         */
        public function edit_user() {
            if (!Visitor::current()->group->can("edit_user"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to edit this user."));

            if (empty($_GET['id']))
                error(__('No ID Specified'), __('An ID is required to edit a user.'), array(), 400);

            $config = Config::current();
            $user = new User($_GET['id']);

            $this->display("edit_user",
                array('user' => $user,
                      'group_id' => ($user->group_id == $config->guest_group) ? $config->default_group : $user->group_id,
                      "groups" => Group::find(
                        array("order" => "id ASC",
                              'where' => array('id not' => $config->guest_group)
                        )
                    )
                )
            );
        }

        /**
         * Function: update_user
         * Updates a user when the form is submitted. Approving an account in the guest group puts it in the
         * default group for new users, as its activation link would.
         */
        public function update_user() {
            if (empty($_POST['id']))
                error(__('No ID Specified'), __('An ID is required to edit a user.'), array(), 400);

            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            $visitor = Visitor::current();

            if (!$visitor->group->can("edit_user"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to edit users."));

            if (User::login_used($_POST['login'], $_POST['id']) or User::email_used($_POST['login'], $_POST['id']))
                Flash::notice(_f("Login &#8220;%s&#8221; is already in use.", array($_POST['login'])),
                              "/admin/?action=edit_user&id=".$_POST['id']);

            $user = new User($_POST['id']);

            if ($user->no_results)
                Flash::warning(__("User not found."), "/admin/?action=manage_users");

            if (empty($_POST['email']))
                Flash::warning(__('E-mail address cannot be blank.'),
                               '/admin/?action=edit_user&id='.$user->id);
            elseif (!valid_email($_POST['email']))
                Flash::warning(__('Invalid e-mail address.'),
                               '/admin/?action=edit_user&id='.$user->id);
            elseif (User::email_used($_POST['email'], $user->id))
                Flash::warning(__('That e-mail address is already in use.'),
                               '/admin/?action=edit_user&id='.$user->id);

            if (!empty($_POST['new_password1']) and $_POST['new_password1'] != $_POST['new_password2'])
                Flash::warning(__("Passwords do not match."), "/admin/?action=manage_users");

            $password = (!empty($_POST['new_password1']) and $_POST['new_password1'] == $_POST['new_password2']) ?
                            User::hashPassword($_POST['new_password1']) :
                            $user->password ;

            $website = (!empty($_POST['website']) and strpos($_POST['website'], '://') === false) ?
                           $_POST['website'] = 'http://' . $_POST['website'] :
                           $_POST['website'] ;

            $approved = (isset($_POST['approved'])) ? 1 : 0;

            if (!$approved and $user->id == $visitor->id)
                Flash::warning(__("You can't deactivate your own account."),
                               '/admin/?action=edit_user&id='.$user->id);

            $config = Config::current();
            $group_id = ($approved and $_POST['group'] == $config->guest_group) ? $config->default_group : $_POST['group'];

            $new_group = new Group((int) $group_id);
            if ($user->group->can('edit_user') and $user->approved and (!$approved or !$new_group->can('edit_user')) and
                !Group::user_managers($user->id))
                Flash::warning(__("You can't take the last account that can manage users out of a group that can."),
                               '/admin/?action=edit_user&id='.$user->id);

            $user->update($_POST['login'], $password, $_POST['email'], $_POST['full_name'], $_POST['bio'], $website, null, $approved, $group_id);

            if ($_POST['id'] == $visitor->id)
                $_SESSION['password'] = $password;

            Flash::notice(__("User updated."), "/admin/?action=manage_users");
        }

        /**
         * Function: delete_user
         * User deletion.
         */
        public function delete_user() {
            if (!Visitor::current()->group->can("delete_user"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to delete users."));

            if (empty($_GET['id']))
                error(__('No ID Specified'), __('An ID is required to delete a user.'), array(), 400);

            $user = new User((int) $_GET['id']);
            if ($user->no_results)
                Flash::warning(__('User not found.'), '/admin/?action=manage_users');

            $sql = SQL::current();
            $visible = Post::find(array('drafts' => true, 'where' => array('user_id' => $user->id)));
            $posts = array();

            foreach (array('drafts' => array('status' => 'draft'), 'posts' => array('status not' => 'draft')) as $name => $status) {
                $shown = array();
                foreach ($visible as $post)
                    if (($post->status == 'draft') == ($name == 'drafts'))
                        $shown[] = $post;

                $count = (int) $sql->count('posts', array('user_id' => $user->id) + $status);
                $posts[$name] = array('listed' => array_slice($shown, 0, 10),
                                      'count'  => $count,
                                      'more'   => max(count($shown) - 10, 0),
                                      'hidden' => $count - count($shown));
            }

            $this->display('delete_user',
                           array('user'   => $user,
                                 'drafts' => $posts['drafts'],
                                 'posts'  => $posts['posts'],
                                 'users'  => User::find(array('where' => array('id not' => $user->id)))));
        }

        /**
         * Function: destroy_user
         * Destroys a user.
         */
        public function destroy_user() {
            if (!Visitor::current()->group->can("delete_user"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to delete users."));

            if (empty($_POST['id']))
                error(__('No ID Specified'), __('An ID is required to delete a user.'), array(), 400);

            if ($_POST['destroy'] == "bollocks")
                redirect("/admin/?action=manage_users");

            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            $sql = SQL::current();
            $user = new User($_POST['id']);
            if ($user->no_results)
                Flash::warning(__('User not found.'), '/admin/?action=manage_users');

            if ($user->group->can('edit_user') and !Group::user_managers($user->id))
                Flash::warning(__("You can't delete the last account that can manage users."), '/admin/?action=manage_users');

            foreach (array('posts', 'pages') as $owned) {
                if (!$sql->count($owned, array('user_id' => $user->id)))
                    continue;

                $choice = fallback($_POST[$owned], '');
                $target = ($choice == 'move' and is_numeric(@$_POST['move_'.$owned])) ? new User((int) $_POST['move_'.$owned]) : null ;

                if ($choice != 'delete' and (!isset($target) or $target->no_results or $target->id == $user->id))
                    Flash::warning(__('Choose what happens to the posts, drafts and pages of this user.'),
                                   '/admin/?action=delete_user&id='.$user->id);
            }

            if (isset($_POST['posts'])) {
                if ($_POST['posts'] == "delete")
                    foreach ($sql->select('posts', 'id', array('user_id' => $user->id))->fetchAll() as $post)
                        Post::delete($post['id']);
                elseif ($_POST['posts'] == "move")
                    $sql->update("posts",
                                 array("user_id" => $user->id),
                                 array("user_id" => $_POST['move_posts']));
            }

            if (isset($_POST['pages'])) {
                if ($_POST['pages'] == 'delete') {
                    $pages = $sql->select('pages', 'id', array('user_id' => $user->id))->fetchAll();

                    foreach ($pages as $page)
                        Page::delete($page['id']);

                    foreach ($pages as $page)
                        $sql->update('pages', array('parent_id' => $page['id']), array('parent_id' => 0));
                } elseif ($_POST['pages'] == 'move')
                    $sql->update("pages",
                                 array("user_id" => $user->id),
                                 array("user_id" => $_POST['move_pages']));
            }

            User::delete($user->id);

            Flash::notice(__("User deleted."), "/admin/?action=manage_users");
        }

        /**
         * Function: manage_users
         * User managing.
         */
        public function manage_users() {
            $visitor = Visitor::current();
            if (!$visitor->group->can("edit_user") and !$visitor->group->can("delete_user") and !$visitor->group->can("add_user"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to manage users."));

            fallback($_GET['query'], "");
            list($where, $params) = keywords($_GET['query'], "login LIKE :query OR full_name LIKE :query OR email LIKE :query OR website LIKE :query", "users");

            $rows = User::find(array('placeholders' => true, 'where' => $where, 'params' => $params))[0];

            $unapproved = 0;
            foreach ($rows as $row)
                if (!$row['approved'])
                    $unapproved++;

            $sort = new Sorting(array('name'   => array('sql' => "LOWER(CASE WHEN __users.full_name IS NULL OR __users.full_name = '' THEN __users.login ELSE __users.full_name END)"),
                                      'email'  => array('sql' => 'LOWER(__users.email)'),
                                      'group'  => array('sql' => "LOWER(COALESCE((SELECT name FROM __groups WHERE __groups.id = __users.group_id), ''))"),
                                      'joined' => array('sql' => '__users.joined_at', 'first' => 'desc')),
                                'joined', 'asc');

            $users = new Paginator($sort->placeholders(array($rows, 'User'), 'users'), 25);

            $keywords = array();
            foreach (Group::find(array('order' => 'id ASC')) as $group)
                $keywords[] = array('token' => 'group:'.(str_contains($group->name, ' ') ? '"'.$group->name.'"' : $group->name), 'label' => _f('In the group %s', array($group->name)));
            if ($unapproved > 0)
                $keywords[] = array('token' => 'approved:0', 'label' => _f('Waiting for approval (%d)', array($unapproved)));

            $listing = Listing::build(array('action'       => 'manage_users',
                                            'paginator'    => $users,
                                            'sort'         => $sort,
                                            'title'        => __('Users'),
                                            'count'        => sprintf(_p('%d user', '%d users', $users->total), $users->total),
                                            'search_label' => __('Search users'),
                                            'help'         => true,
                                            'actions'      => $visitor->group->can('add_user') ?
                                                                  array(array('url' => '?action=new_user', 'title' => __('New User'), 'icon' => 'add', 'class' => 'yay')) :
                                                                  array(),
                                            'keywords'     => $keywords,
                                            'empty'        => array('none' => __('There are no users.'),
                                                                    'filtered' => __('No users match.'))));

            $this->display('manage_users', array('users' => $users, 'listing' => $listing, 'sort' => $sort));
        }

        /**
         * Function: new_group
         * Group creation.
         */
        public function new_group() {
            if (!Visitor::current()->group->can("add_group"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to create groups."));

            $this->display("new_group",
                           array('permissions' => SQL::current()->select('permissions', '*', array('group_id' => 0))->fetchAll(),
                                 'permission_sections' => Group::permission_sections()));
        }

        /**
         * Function: add_group
         * Adds a group when the form is submitted.
         */
        public function add_group() {
            if (!Visitor::current()->group->can("add_group"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to create groups."));

            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            Group::add($_POST['name'], array_keys((array) ($_POST['permissions'] ?? array())));

            Flash::notice(__("Group added."), "/admin/?action=manage_groups");
        }

        /**
         * Function: edit_group
         * Group editing.
         */
        public function edit_group() {
            if (!Visitor::current()->group->can("edit_group"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to edit groups."));

            if (empty($_GET['id']))
                error(__('No ID Specified'), __('An ID is required to edit a group.'), array(), 400);

            $this->display("edit_group",
                           array("group" => new Group($_GET['id']),
                                 'permissions' => SQL::current()->select('permissions', '*', array('group_id' => 0))->fetchAll(),
                                 'permission_sections' => Group::permission_sections()));
        }

        /**
         * Function: update_group
         * Updates a group when the form is submitted.
         */
        public function update_group() {
            if (!Visitor::current()->group->can("edit_group"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to edit groups."));

            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            $permissions = array_keys((array) ($_POST['permissions'] ?? array()));

            $check_name = new Group(null, array("where" => array("name" => $_POST['name'],
                                                                 "id not" => $_POST['id'])));

            if (!$check_name->no_results)
                Flash::notice(_f("Group name &#8220;%s&#8221; is already in use.", array($_POST['name'])),
                              "/admin/?action=edit_group&id=".$_POST['id']);

            $group = new Group($_POST['id']);

            if ($group->no_results)
                Flash::warning(__("Group not found."), "/admin/?action=manage_groups");

            if ($group->can('edit_user') and !in_array('edit_user', $permissions) and !Group::user_managers(0, $group->id))
                Flash::warning(__("You can't take Edit Users away from the only group whose members can manage users."),
                               '/admin/?action=edit_group&id='.$group->id);

            $group->update($_POST['name'], $permissions);

            Flash::notice(__("Group updated."), "/admin/?action=manage_groups");
        }

        /**
         * Function: delete_group
         * Group deletion (confirm page).
         */
        public function delete_group() {
            if (!Visitor::current()->group->can("delete_group"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to delete groups."));

            if (empty($_GET['id']))
                error(__('No ID Specified'), __('An ID is required to delete a group.'), array(), 400);

            $this->display("delete_group",
                           array("group" => new Group($_GET['id']),
                                 "groups" => Group::find(array("where" => array("id not" => $_GET['id']),
                                                               "order" => "id ASC"))));
        }

        /**
         * Function: destroy_group
         * Destroys a group.
         */
        public function destroy_group() {
            if (!Visitor::current()->group->can("delete_group"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to delete groups."));

            if (!isset($_POST['id']))
                error(__('No ID Specified'), __('An ID is required to delete a group.'), array(), 400);

            if ($_POST['destroy'] == "bollocks")
                redirect("/admin/?action=manage_groups");

            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            $group = new Group((int) $_POST['id']);
            if ($group->no_results)
                error(__('Error'), __('Invalid group specified.'), array(), 400);

            $replacement = function($name) use ($group) {
                if (empty($_POST[$name]) or !is_numeric($_POST[$name]))
                    error(__('Error'), __('Invalid group specified.'), array(), 400);

                $target = new Group((int) $_POST[$name]);
                if ($target->no_results or $target->id == $group->id)
                    error(__('Error'), __('Invalid group specified.'), array(), 400);

                return $target;
            };

            $visitor = Visitor::current();
            $config = Config::current();
            $settings = array();

            foreach (array('default_group', 'guest_group') as $setting)
                if ($config->$setting == $group->id) {
                    if (!$visitor->group->can('change_settings'))
                        show_403(__('Access Denied'), __('You do not have sufficient privileges to change settings.'));

                    $settings[$setting] = $replacement($setting)->id;
                }

            $users = $group->users;
            if (!empty($users)) {
                if (!$visitor->group->can('edit_user'))
                    show_403(__('Access Denied'), __('You do not have sufficient privileges to edit users.'));

                $move = $replacement('move_group');
                if ($group->can('edit_user') and !$move->can('edit_user') and !Group::user_managers(0, $group->id))
                    Flash::warning(__("You can't delete the only group whose members can manage users."),
                                   '/admin/?action=manage_groups');
                foreach ($users as $user)
                    $user->update(null, null, null, null, null, null, null, null, $move->id);
            }

            foreach ($settings as $setting => $value)
                $config->set($setting, $value);

            Group::delete($group->id);

            Flash::notice(__("Group deleted."), "/admin/?action=manage_groups");
        }

        /**
         * Function: manage_groups
         * Group managing.
         */
        public function manage_groups() {
            $visitor = Visitor::current();
            if (!$visitor->group->can("edit_group") and !$visitor->group->can("delete_group") and !$visitor->group->can("add_group"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to manage groups."));

            $search = Listing::param('search');
            if ($search !== '') {
                $user = User::named($search);
                $all = $user ? array($user->group) : array();
            } else
                $all = Group::find(array('order' => 'id ASC'));

            $sort = new Sorting(array('name'    => array('value' => fn($group) => $group->name),
                                      'members' => array('value' => fn($group) => $group->size(), 'first' => 'desc')));

            $groups = new Paginator($sort->items($all), 10);

            $listing = Listing::build(array('action'       => 'manage_groups',
                                            'paginator'    => $groups,
                                            'sort'         => $sort,
                                            'title'        => __('Groups'),
                                            'count'        => sprintf(_p('%d group', '%d groups', $groups->total), $groups->total),
                                            'search'       => 'search',
                                            'search_label' => __("Find a user's group"),
                                            'actions'      => $visitor->group->can('add_group') ?
                                                                  array(array('url' => '?action=new_group', 'title' => __('New Group'), 'icon' => 'add', 'class' => 'yay')) :
                                                                  array(),
                                            'empty'        => array('none' => __('There are no groups.'),
                                                                    'filtered' => __('No user has that name.'))));

            $this->display("manage_groups",
                           array('groups' => $groups, 'listing' => $listing, 'sort' => $sort));
        }

        /**
         * Function: export
         * See <AdminExport.export>.
         */
        public function export() {
            return $this->part('Export')->export();
        }

        /**
         * Function: import
         * See <AdminImport.import>.
         */
        public function import() {
            return $this->part('Import')->import();
        }

        /**
         * Function: import_chyrp
         * See <AdminImport.import_chyrp>.
         */
        public function import_chyrp() {
            return $this->part('Import')->import_chyrp();
        }

        /**
         * Function: import_wordpress
         * See <AdminImport.import_wordpress>.
         */
        public function import_wordpress() {
            return $this->part('Import')->import_wordpress();
        }

        /**
         * Function: import_tumblr
         * See <AdminImport.import_tumblr>.
         */
        public function import_tumblr() {
            return $this->part('Import')->import_tumblr();
        }

        /**
         * Function: import_textpattern
         * See <AdminImport.import_textpattern>.
         */
        public function import_textpattern() {
            return $this->part('Import')->import_textpattern();
        }

        /**
         * Function: import_movabletype
         * See <AdminImport.import_movabletype>.
         */
        public function import_movabletype() {
            return $this->part('Import')->import_movabletype();
        }

        /**
         * Function: modules
         * Module enabling/disabling.
         */
        public function modules() {
            if (!Visitor::current()->group->can("toggle_extensions"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to enable/disable modules."));

            $config = Config::current();

            $this->context["enabled_modules"] = $this->context["disabled_modules"] = array();

            if (!$open = @opendir(MODULES_DIR))
                return Flash::warning(__("Could not read modules directory."));

            $classes = array();

            while (($folder = readdir($open)) !== false) {
                if (!file_exists(MODULES_DIR."/".$folder."/".$folder.".php") or !file_exists(MODULES_DIR."/".$folder."/info.yaml")) continue;

                if (file_exists(MODULES_DIR."/".$folder."/locale/".$config->locale.".mo"))
                    load_translator($folder, MODULES_DIR."/".$folder."/locale/".$config->locale.".mo");

                if (!isset($classes[$folder]))
                    $classes[$folder] = array($folder);
                else
                    array_unshift($classes[$folder], $folder);

                $info = YAML::load(MODULES_DIR."/".$folder."/info.yaml");

                $info["conflicts_true"] = array();
                $info["depends_true"] = array();

                if (!empty($info["conflicts"])) {
                    $classes[$folder][] = "conflict";

                    foreach ((array) $info["conflicts"] as $conflict)
                        if (file_exists(MODULES_DIR."/".$conflict."/".$conflict.".php"))
                            $classes[$folder][] = "conflict_".$conflict;
                }

                $dependencies_needed = array();
                if (!empty($info["depends"])) {
                    $classes[$folder][] = "depends";

                    foreach ((array) $info["depends"] as $dependency) {
                        if (!module_enabled($dependency)) {
                            if (!in_array("missing_dependency", $classes[$folder]))
                                $classes[$folder][] = "missing_dependency";

                            $classes[$folder][] = "needs_".$dependency;

                            $dependencies_needed[] = $dependency;
                        }

                        $classes[$folder][] = "depends_".$dependency;

                        fallback($classes[$dependency], array());
                        $classes[$dependency][] = "depended_by_".$folder;
                    }
                }

                fallback($info["name"], $folder);
                fallback($info["version"], "0");
                fallback($info["url"]);
                fallback($info["description"]);
                fallback($info["author"], array("name" => "", "url" => ""));
                fallback($info["help"]);

                $info["description"] = __($info["description"], $folder);

                $info["description"] = preg_replace_callback("/<code>(.+)<\/code>/s",
                                                             function ($matches) {
                                                                 return "<code>".fix($matches[1])."</code>";
                                                             },
                                                             (string) $info['description']);
                $info["description"] = preg_replace_callback("/<pre>(.+)<\/pre>/s",
                                                             function ($matches) {
                                                                 return "<pre>".fix($matches[1])."</pre>";
                                                             },
                                                             $info["description"]);

                $info["author"]["link"] = !empty($info["author"]["url"]) ?
                                              '<a href="'.fix($info["author"]["url"]).'">'.fix($info["author"]["name"]).'</a>' :
                                              $info["author"]["name"] ;

                $category = (module_enabled($folder)) ? "enabled_modules" : "disabled_modules" ;
                $this->context[$category][$folder] = array("name" => $info["name"],
                                                           "version" => $info["version"],
                                                           "url" => $info["url"],
                                                           "description" => $info["description"],
                                                           "author" => $info["author"],
                                                           "help" => $info["help"],
                                                           "classes" => $classes[$folder],
                                                           'confirm' => !empty($info['confirm']),
                                                           "dependencies_needed" => $dependencies_needed);
            }

            foreach ($this->context["enabled_modules"] as $module => &$attrs)
                $attrs["classes"] = $classes[$module];

            foreach ($this->context["disabled_modules"] as $module => &$attrs)
                $attrs["classes"] = $classes[$module];

            $this->display("modules");
        }

        /**
         * Function: feathers
         * Feather enabling/disabling.
         */
        public function feathers() {
            if (!Visitor::current()->group->can("toggle_extensions"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to enable/disable feathers."));

            $config = Config::current();

            $this->context["enabled_feathers"] = $this->context["disabled_feathers"] = array();

            if (!$open = @opendir(FEATHERS_DIR))
                return Flash::warning(__("Could not read feathers directory."));

            while (($folder = readdir($open)) !== false) {
                if (!file_exists(FEATHERS_DIR."/".$folder."/".$folder.".php") or !file_exists(FEATHERS_DIR."/".$folder."/info.yaml"))
                    continue;

                if (file_exists(FEATHERS_DIR."/".$folder."/locale/".$config->locale.".mo"))
                    load_translator($folder, FEATHERS_DIR."/".$folder."/locale/".$config->locale.".mo");

                $info = YAML::load(FEATHERS_DIR."/".$folder."/info.yaml");

                fallback($info["name"], $folder);
                fallback($info["version"], "0");
                fallback($info["url"]);
                fallback($info["description"]);
                fallback($info["author"], array("name" => "", "url" => ""));
                fallback($info["help"]);

                $info["description"] = __($info["description"], $folder);

                $info["description"] = preg_replace_callback("/<code>(.+)<\/code>/s",
                                                             function ($matches) {
                                                                 return "<code>".fix($matches[1])."</code>";
                                                             },
                                                             (string) $info['description']);
                $info["description"] = preg_replace_callback("/<pre>(.+)<\/pre>/s",
                                                             function ($matches) {
                                                                 return "<pre>".fix($matches[1])."</pre>";
                                                             },
                                                             $info["description"]);

                $info["author"]["link"] = !empty($info["author"]["url"]) ?
                                              '<a href="'.fix($info["author"]["url"]).'">'.fix($info["author"]["name"]).'</a>' :
                                              $info["author"]["name"] ;

                $category = (feather_enabled($folder)) ? "enabled_feathers" : "disabled_feathers" ;
                $this->context[$category][$folder] = array("name" => $info["name"],
                                                           "version" => $info["version"],
                                                           "url" => $info["url"],
                                                           "description" => $info["description"],
                                                           "author" => $info["author"],
                                                           'help' => $info['help'],
                                                           'confirm' => !empty($info['confirm']));
            }

            $this->display("feathers");
        }

        /**
         * Function: themes
         * Theme switching/previewing.
         */
        public function themes() {
            if (!Visitor::current()->group->can("change_settings"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to change settings."));

            $config = Config::current();

            $this->context["preview"] = !empty($_SESSION['theme']) ? $_SESSION['theme'] : "" ;

            $this->context["themes"] = array();

            if (!$open = @opendir(THEMES_DIR))
                return Flash::warning(__("Could not read themes directory."));

            while (($folder = readdir($open)) !== false) {
                if (!file_exists(THEMES_DIR."/".$folder."/info.yaml"))
                    continue;

                if (file_exists(THEMES_DIR."/".$folder."/locale/".$config->locale.".mo"))
                    load_translator($folder, THEMES_DIR."/".$folder."/locale/".$config->locale.".mo");

                $info = YAML::load(THEMES_DIR."/".$folder."/info.yaml");

                fallback($info["name"], $folder);
                fallback($info["version"], "0");
                fallback($info["url"]);
                fallback($info["description"]);
                fallback($info["author"], array("name" => "", "url" => ""));

                $info["author"]["link"] = !empty($info["author"]["url"]) ?
                    '<a href="'.$info["author"]["url"].'">'.$info["author"]["name"].'</a>' :
                    $info["author"]["name"] ;

                $info["description"] = preg_replace_callback("/<code>(.+)<\/code>/s",
                                                             function ($matches) {
                                                                 return "<code>".fix($matches[1])."</code>";
                                                             },
                                                             (string) $info['description']);
                $info["description"] = preg_replace_callback("/<pre>(.+)<\/pre>/s",
                                                             function ($matches) {
                                                                 return "<pre>".fix($matches[1])."</pre>";
                                                             },
                                                             $info["description"]);

                $this->context["themes"][] = array("name" => $folder,
                                                   "screenshot" => (file_exists(THEMES_DIR."/".$folder."/screenshot.png") ?
                                                                        $config->chyrp_url."/themes/".$folder."/screenshot.png" :
                                                                        ""),
                                                   "info" => $info);
            }

            if (!$open = @opendir(ADMIN_THEMES_DIR))
                return Flash::warning(__("Could not read themes directory."));

            while (($folder = readdir($open)) !== false) {
                if (!file_exists(ADMIN_THEMES_DIR."/".$folder."/info.yaml"))
                    continue;

                if (file_exists(ADMIN_THEMES_DIR."/".$folder."/locale/".$config->locale.".mo"))
                    load_translator($folder, ADMIN_THEMES_DIR."/".$folder."/locale/".$config->locale.".mo");

                $info = YAML::load(ADMIN_THEMES_DIR."/".$folder."/info.yaml");

                fallback($info["name"], $folder);
                fallback($info["version"], "0");
                fallback($info["url"]);
                fallback($info["description"]);
                fallback($info["author"], array("name" => "", "url" => ""));

                $info["author"]["link"] = !empty($info["author"]["url"]) ?
                    '<a href="'.$info["author"]["url"].'">'.$info["author"]["name"].'</a>' :
                    $info["author"]["name"] ;
                $info["description"] = preg_replace_callback("/<code>(.+)<\/code>/s",
                                                    function ($matches) {
                                                        return "'<code>'.fix('\\1').'</code>'";
                                                    },
                                                    $info["description"]);
                $info["description"] = preg_replace_callback("/<pre>(.+)<\/pre>/s",
                                                    function ($matches) {
                                                        return "'<pre>'.fix('\\1').'</pre>'";
                                                    },
                                                    $info["description"]);

                $this->context["admin_themes"][] = array("name" => $folder,
                                                         "screenshot" => (file_exists(ADMIN_THEMES_DIR."/".$folder."/screenshot.png") ?
                                                         $config->chyrp_url."/admin/themes/".$folder."/screenshot.png" :
                                                         ""),
                                                         "info" => $info);
            }

            closedir($open);

            $this->display("themes");
        }

        /**
         * Function: enable
         * Enables a module or feather.
         */
        public function enable() {
            $config  = Config::current();
            $visitor = Visitor::current();

            $type = (isset($_GET['module'])) ? "module" : "feather" ;

            if (!$visitor->group->can("toggle_extensions"))
                if ($type == "module")
                    show_403(__("Access Denied"), __("You do not have sufficient privileges to enable/disable modules."));
                else
                    show_403(__("Access Denied"), __("You do not have sufficient privileges to enable/disable feathers."));

            if (!valid_key($_GET))
                show_403(__('Access Denied'), __('Invalid security key.'));

            if (!isset($_GET[$type]) or !is_string($_GET[$type]) or !preg_match('/^[a-z0-9_-]+$/i', $_GET[$type]) or !is_dir((($type == 'module') ? MODULES_DIR : FEATHERS_DIR).'/'.$_GET[$type]))
                error(__('Error'), __('No such extension.'), array(), 404);

            if ($type == "module" and module_enabled($_GET[$type]))
                Flash::warning(__("Module already enabled."), "/admin/?action=modules");

            if ($type == "feather" and feather_enabled($_GET[$type]))
                Flash::warning(__("Feather already enabled."), "/admin/?action=feathers");

            $enabled_array = ($type == "module") ? "enabled_modules" : "enabled_feathers" ;
            $folder        = ($type == "module") ? MODULES_DIR : FEATHERS_DIR ;

            require $folder."/".$_GET[$type]."/".$_GET[$type].".php";

            $class_name = camelize($_GET[$type]);

            if ($type == "module" and !is_subclass_of($class_name, "Modules"))
                Flash::warning(__("Item is not a module."), "/admin/?action=modules");

            if ($type == "feather" and !is_subclass_of($class_name, "Feathers"))
                Flash::warning(__("Item is not a feather."), "/admin/?action=feathers");

            if (method_exists($class_name, "__install"))
                call_user_func(array($class_name, "__install"));

            $new = $config->$enabled_array;
            array_push($new, $_GET[$type]);
            $config->set($enabled_array, $new);

            if (file_exists($folder."/".$_GET[$type]."/locale/".$config->locale.".mo"))
                load_translator($_GET[$type], $folder."/".$_GET[$type]."/locale/".$config->locale.".mo");

            $info = YAML::load($folder."/".$_GET[$type]."/info.yaml");
            fallback($info["uploader"], false);
            fallback($info["notifications"], array());

            foreach ($info["notifications"] as &$notification)
                $notification = __($notification, $_GET[$type]);

            if ($info["uploader"])
                if (!file_exists(MAIN_DIR.$config->uploads_path))
                    $info["notifications"][] = _f("Please create the <code>%s</code> directory at your Chyrp install's root and CHMOD it to 777.", array($config->uploads_path));
                elseif (!is_writable(MAIN_DIR.$config->uploads_path))
                    $info["notifications"][] = _f("Please CHMOD <code>%s</code> to 777.", array($config->uploads_path));

            foreach ($info["notifications"] as $message)
                Flash::message($message);

            if ($type == "module")
                Flash::notice(_f("&#8220;%s&#8221; module enabled.",
                                 array($info["name"])),
                              "/admin/?action=".pluralize($type));
            elseif ($type == "feather")
                Flash::notice(_f("&#8220;%s&#8221; feather enabled.",
                                 array($info["name"])),
                              "/admin/?action=".pluralize($type));
        }

        /**
         * Function: disable
         * Disables a module or feather. With "confirm" in the address, it first asks the question that the extension has
         * for this, if any. The answer is posted: "1" deletes its data, anything else keeps it.
         */
        public function disable() {
            $config  = Config::current();
            $visitor = Visitor::current();

            $type = (isset($_GET['module'])) ? "module" : "feather" ;

            if (!$visitor->group->can("toggle_extensions"))
                if ($type == "module")
                    show_403(__("Access Denied"), __("You do not have sufficient privileges to enable/disable modules."));
                else
                    show_403(__("Access Denied"), __("You do not have sufficient privileges to enable/disable feathers."));

            if (!isset($_GET[$type]) or !is_string($_GET[$type]) or !preg_match('/^[a-z0-9_-]+$/i', $_GET[$type]) or !is_dir((($type == 'module') ? MODULES_DIR : FEATHERS_DIR).'/'.$_GET[$type]))
                error(__('Error'), __('No such extension.'), array(), 404);

            if ($type == "module" and !module_enabled($_GET[$type]))
                Flash::warning(__("Module already disabled."), "/admin/?action=modules");

            if ($type == "feather" and !feather_enabled($_GET[$type]))
                Flash::warning(__("Feather already disabled."), "/admin/?action=feathers");

            $enabled_array = ($type == "module") ? "enabled_modules" : "enabled_feathers" ;
            $folder        = ($type == "module") ? MODULES_DIR : FEATHERS_DIR ;

            $info = YAML::load($folder."/".$_GET[$type]."/info.yaml");
            fallback($info['confirm'], '');

            if (!empty($info['confirm']) and isset($_GET['confirm']) and !isset($_POST['confirm']))
                return $this->display('disable', array('type' => $type,
                                                       'safename' => $_GET[$type],
                                                       'extension' => $info),
                                      __('Disable'));

            if (!valid_key(isset($_POST['confirm']) ? $_POST : $_GET))
                show_403(__('Access Denied'), __('Invalid security key.'));

            $class_name = camelize($_GET[$type]);
            if (method_exists($class_name, "__uninstall"))
                call_user_func(array($class_name, '__uninstall'), (!empty($info['confirm']) and @$_POST['confirm'] === '1'));

            $config->set(($type == "module" ? "enabled_modules" : "enabled_feathers"),
                         array_values(array_diff($config->$enabled_array, array($_GET[$type]))));

            if ($type == "module")
                Flash::notice(_f("&#8220;%s&#8221; module disabled.",
                                 array($info["name"])),
                              "/admin/?action=".pluralize($type));
            elseif ($type == "feather")
                Flash::notice(_f("&#8220;%s&#8221; feather disabled.",
                                 array($info["name"])),
                              "/admin/?action=".pluralize($type));
        }

        /**
         * Function: change_theme
         * Changes the theme.
         */
        public function change_theme() {
            if (!Visitor::current()->group->can("change_settings"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to change settings."));

            if (!valid_key($_GET))
                show_403(__('Access Denied'), __('Invalid security key.'));

            if (empty($_GET['theme']))
                error(__('No Theme Specified'), __('You did not specify a theme to switch to.'), array(), 400);

            if (!is_string($_GET['theme']) or !preg_match('/^[a-z0-9_-]+$/i', $_GET['theme']) or !is_dir(THEMES_DIR.'/'.$_GET['theme']))
                error(__('Error'), __('No such theme.'), array(), 404);

            $config = Config::current();
            $config->set("theme", $_GET['theme']);

            if (file_exists(THEMES_DIR."/".$_GET['theme']."/locale/".$config->locale.".mo"))
                load_translator($_GET['theme'], THEMES_DIR."/".$_GET['theme']."/locale/".$config->locale.".mo");

            $info = YAML::load(THEMES_DIR."/".$_GET['theme']."/info.yaml");
            fallback($info["notifications"], array());

            foreach ($info["notifications"] as &$notification)
                $notification = __($notification, $_GET['theme']);

            foreach ($info["notifications"] as $message)
                Flash::message($message);

            # Clear the caches made by the previous theme.
            foreach ((array) glob(INCLUDES_DIR."/caches/*.cache") as $cache)
                @unlink($cache);

            Flash::notice(_f("Theme changed to &#8220;%s&#8221;.", array($info["name"])), "/admin/?action=themes");
        }

        /**
         * Function: change_admin_theme
         * Changes the admin theme.
         */
        public function change_admin_theme() {
            if (!Visitor::current()->group->can("change_settings"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to change settings."));

            if (!valid_key($_GET))
                show_403(__('Access Denied'), __('Invalid security key.'));

            if (empty($_GET['theme']))
                error(__('No Theme Specified'), __('You did not specify a theme to switch to.'), array(), 400);

            if (!is_string($_GET['theme']) or !preg_match('/^[a-z0-9_-]+$/i', $_GET['theme']) or !is_dir(ADMIN_THEMES_DIR.'/'.$_GET['theme']))
                error(__('Error'), __('No such theme.'), array(), 404);

            $config = Config::current();
            $config->set("admin_theme", $_GET['theme']);

            if (file_exists(ADMIN_THEMES_DIR."/".$_GET['theme']."/locale/".$config->locale.".mo"))
                load_translator($_GET['theme'], ADMIN_THEMES_DIR."/".$_GET['theme']."/locale/".$config->locale.".mo");

            $info = YAML::load(ADMIN_THEMES_DIR."/".$_GET['theme']."/info.yaml");
            fallback($info["notifications"], array());

            foreach ($info["notifications"] as &$notification)
                $notification = __($notification, $_GET['theme']);

            foreach ($info["notifications"] as $message)
                Flash::message($message);

            # Clear the caches made by the previous theme.
            foreach (glob(INCLUDES_DIR."/caches/*.cache") as $cache)
                @unlink($cache);

            Flash::notice(_f("Admin theme changed to &#8220;%s&#8221;.", array($info["name"])), "/admin/?action=themes");
        }

        /**
         * Function: preview_theme
         * Previews the theme.
         */
        public function preview_theme() {
            if (!Visitor::current()->group->can("change_settings"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to preview themes."));

            if (!valid_key($_GET))
                show_403(__('Access Denied'), __('Invalid security key.'));

            if (empty($_GET['theme']))
                error(__('No Theme Specified'), __('You did not specify a theme to preview.'), array(), 400);

            if (!is_string($_GET['theme']) or !preg_match('/^[a-z0-9_-]+$/i', $_GET['theme']) or !is_dir(THEMES_DIR.'/'.$_GET['theme']))
                error(__('Error'), __('No such theme.'), array(), 404);

            $info = YAML::load(THEMES_DIR."/".$_GET['theme']."/info.yaml");

            # Clear the caches made by the previous theme.
            foreach (glob(INCLUDES_DIR."/caches/*.cache") as $cache)
                @unlink($cache);

            if (!empty($_SESSION['theme'])) {
                unset($_SESSION['theme']);
                Flash::notice(_f("Stopped previewing &#8220;%s&#8221;.", array($info["name"])), "/admin/?action=themes");
            } else {
                $_SESSION['theme'] = $_GET['theme'];
                Flash::notice(_f("Previewing theme &#8220;%s&#8221;. Press the theme's &#8220;Preview&#8221; button again to stop previewing.", array($info["name"])), "/");
            }
        }

        /**
         * Function: general_settings
         * General Settings page.
         */
        public function general_settings() {
            if (!Visitor::current()->group->can("change_settings"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to change settings."));

            $locales = array();

            if ($open = opendir(INCLUDES_DIR."/locale/")) {
                 while (($folder = readdir($open)) !== false) {
                    $split = explode(".", $folder);
                    if (end($split) == "mo")
                        $locales[] = array("code" => $split[0], "name" => lang_code($split[0]));
                }
                closedir($open);
            }

            if (empty($_POST))
                return $this->display("general_settings", array("locales" => $locales,
                                                                'timezones' => timezones(Config::current()->timezone)));

            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            $config = Config::current();
            $codes = array_merge(array('en_US'), array_column($locales, 'code'));
            $locale = $_POST['locale'] ?? null;

            $set = array($config->set("name", $_POST['name']),
                         $config->set("description", $_POST['description']),
                         $config->set("chyrp_url", rtrim($_POST['chyrp_url'], "/")),
                         $config->set("url", rtrim(oneof($_POST['url'], $_POST['chyrp_url']), "/")),
                         $config->set("email", $_POST['email']),
                         $config->set("timezone", $_POST['timezone']),
                         $config->set('locale', in_array($locale, $codes, true) ? $locale : $config->locale),
                         $config->set("cookies_notification", !empty($_POST['cookies_notification'])),
                         $config->set('check_updates', !empty($_POST['check_updates'])),
                         $config->set('admin_menu', (($_POST['admin_menu'] ?? '') == 'side') ? 'side' : 'row'));

            if (!in_array(false, $set))
                Flash::notice(__("Settings updated."), "/admin/?action=general_settings");
        }

        /**
         * Function: content_settings
         * Content Settings page.
         */
        public function content_settings() {
            if (!Visitor::current()->group->can("change_settings"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to change settings."));

            if (empty($_POST))
                return $this->display('content_settings', array('groups' => Group::find(array('order' => 'id ASC'))));

            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            $config = Config::current();
            $set = array($config->set("posts_per_page", $_POST['posts_per_page']),
                         $config->set("feed_items", $_POST['feed_items']),
                         $config->set("feed_url", $_POST['feed_url']),
                         $config->set("uploads_path", $_POST['uploads_path']),
                         $config->set("enable_trackbacking", !empty($_POST['enable_trackbacking'])),
                         $config->set("send_pingbacks", !empty($_POST['send_pingbacks'])),
                         $config->set("enable_xmlrpc", !empty($_POST['enable_xmlrpc'])),
                         $config->set("enable_ajax", !empty($_POST['enable_ajax'])),
                         $config->set("enable_wysiwyg", !empty($_POST['enable_wysiwyg'])),
                         $config->set('enable_emoji', !empty($_POST['enable_emoji'])),
                         $config->set('default_post_status', $_POST['default_post_status']),
                         $config->set('load_more', in_array($_POST['load_more'] ?? '', array('click', 'scroll'), true) ?
                                                   $_POST['load_more'] : 'pages'));

            if (!in_array(false, $set))
                Flash::notice(__("Settings updated."), "/admin/?action=content_settings");
        }

        /**
         * Function: user_settings
         * User Settings page.
         */
        public function user_settings() {
            if (!Visitor::current()->group->can("change_settings"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to change settings."));

            if (empty($_POST))
                return $this->display("user_settings", array("groups" => Group::find(array("order" => "id DESC"))));

            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            $gravatar_default = isset($_POST['gravatar_default']) ? $_POST['gravatar_default'] : '' ;

            if (!in_array($gravatar_default, array('', 'mp', 'identicon', 'monsterid', 'wavatar', 'retro', 'robohash', 'blank'), true))
                $gravatar_default = '';

            $config = Config::current();
            $set = array($config->set("can_register", !empty($_POST['can_register'])),
                         $config->set("email_activation", !empty($_POST['email_activation'])),
                         $config->set("enable_recaptcha", !empty($_POST['enable_recaptcha'])),
                         $config->set('enable_gravatar', !empty($_POST['enable_gravatar'])),
                         $config->set('gravatar_default', $gravatar_default),
                         $config->set("default_group", $_POST['default_group']),
                         $config->set("guest_group", $_POST['guest_group']));

            if (!in_array(false, $set))
                Flash::notice(__("Settings updated."), "/admin/?action=user_settings");
        }

        /**
         * Function: route_settings
         * Route Settings page.
         */
        public function route_settings() {
            if (!Visitor::current()->group->can("change_settings"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to change settings."));

            if (empty($_POST))
                return $this->display("route_settings");

            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));

            $config = Config::current();
            $set = array($config->set("clean_urls", !empty($_POST['clean_urls'])),
                         $config->set("post_url", $_POST['post_url']));

            if (!in_array(false, $set))
                Flash::notice(__("Settings updated."), "/admin/?action=route_settings");
        }

        /**
         * Function: update
         * Chyrp Update.
         */
        public function update() {
            if (!Visitor::current()->group->can("change_settings"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to perform the update."));

            return $this->display('update', array('changelog' => Update::get_changelog()));
        }

        /**
         * Function: help
         * Sets the $title and $body for various help IDs.
         */
        public function help() {
            $help = Trigger::current()->call('help_'.$_GET['id']);
            list($title, $body) = is_array($help) ? $help : array(null, null);

            switch($_GET['id']) {
                case "filtering_results":
                    $title = __("Filtering Results");
                    $body = '<p>'.__('Search with words to find items that contain them, or narrow the list with <code>name:value</code> pairs. Pairs combine with each other and with words.')."</p>\n";
                    $body.= "<ul>\n\t<li>".__('<code>status:draft</code>, <code>feather:photo</code>: any column of the list works as a name.')."</li>\n";
                    $body.= "\t<li>".__('<code>author:me</code> or <code>author:</code> and a username.')."</li>\n";
                    $body.= "\t<li>".__('<code>year:2026 month:12</code>, <code>day:today</code> or <code>day:yesterday</code>: when it was added.')."</li>\n";
                    $body.= "\t<li>".__('<code>name:&quot;two words&quot;</code>: quote a value that has spaces.')."</li>\n</ul>";
                    break;
                case "slugs":
                    $title = __("Post Slugs");
                    $body = __("Post slugs are strings to use for the URL of a post. They are directly responsible for the <code>(url)</code> attribute in a post's clean URL, or the <code>/?action=view&amp;url=<strong>foo</strong></code> in a post's dirty URL. A post slug should not contain any special characters other than hyphens.");
                    break;
                case "trackbacks":
                    $title = __("Trackbacks");
                    $body = __("Trackbacks are special urls to posts from other blogs that your post is related to or references. The other blog will be notified of your post, and in some cases a comment will automatically be added to the post in question linking back to your post. It's basically a way to network between blogs via posts.");
                    break;
                case "alternate_urls":
                    $title = __("Alternate URL");
                    $body = "<p>".__("An alternate URL will allow you to keep Chyrp in its own directory, while having your site URLs point to someplace else. For example, you could have Chyrp in a <code>/chyrp</code> directory, and have your site at <code>/</code>. There are two requirements for this to work.")."</p>\n\n";
                    $body.= "<ol>\n\t<li>".__("Create an <code>index.php</code> file in your destination directory with the following in it:")."\n\n";
                    $body.= "<pre><code>&lt;?php
    require \"path/to/chyrp/index.php\";
?&gt;</code></pre>";
                    $body.= "</li>\n\t<li>".__("Move the .htaccess file from the original Chyrp directory, and change the <code>RewriteBase</code> line to reflect the new website location.")."</li>\n</ol>";
            }

            require "help.php";
        }

        /**
         * Function: subnav_context
         * Generates the context variables for the subnav.
         *
         * Parameters:
         *     $action - The current admin action.
         */
        public function subnav_context($action) {
            $trigger = Trigger::current();
            $visitor = Visitor::current();

            $this->context["subnav"] = array();
            $subnav =& $this->context["subnav"];

            $subnav["write"] = array();
            $pages = array("manage" => array());
            $sections = array();

            foreach (Config::current()->enabled_feathers as $index => $feather) {
                $info = YAML::load(FEATHERS_DIR."/".$feather."/info.yaml");
                $subnav["write"]["write_post&feather=".$feather] = array("title" => __($info["name"], $feather),
                                                                         'group' => 'posts',
                                                                         "show" => $visitor->group->can("add_draft", "add_post"),
                                                                         "attributes" => ' id="list_feathers['.$feather.']"',
                                                                         "selected" => (isset($_GET['feather']) and $_GET['feather'] == $feather) or
                                                                                       (!isset($_GET['feather']) and $action == "write_post" and !$index));
            }

            # Write navs
            $subnav["write"]["write_page"] = array("title" => __("Page"),
                                                   'group' => 'pages',
                                                   "show" => $visitor->group->can("add_page"));
            $trigger->filter($subnav["write"], array("admin_write_nav", "write_nav"));
            $pages["write"] = array_merge(array("write_post"), array_keys($subnav["write"]));;

            # Manage navs
            $subnav["manage"] = array("manage_posts"  => array("title" => __("Posts"),
                                                               'group' => 'content',
                                                               "show" => (Post::any_editable() or Post::any_deletable()),
                                                               "selected" => array("edit_post", "delete_post")),
                                      "manage_pages"  => array("title" => __("Pages"),
                                                               'group' => 'content',
                                                               "show" => ($visitor->group->can("edit_page", "delete_page")),
                                                               "selected" => array("edit_page", "delete_page")),
                                      "manage_users"  => array("title" => __("Users"),
                                                               'group' => 'people',
                                                               "show" => ($visitor->group->can("add_user",
                                                                                               "edit_user",
                                                                                               "delete_user")),
                                                               "selected" => array("edit_user", "delete_user", "new_user")),
                                      "manage_groups" => array("title" => __("Groups"),
                                                               'group' => 'people',
                                                               'tab_of' => 'manage_users',
                                                               "show" => ($visitor->group->can("add_group",
                                                                                               "edit_group",
                                                                                               "delete_group")),
                                                               "selected" => array("edit_group", "delete_group", "new_group")));
            $trigger->filter($subnav["manage"], "manage_nav");

            $data_navs = array('import' => array('title' => __('Import'),
                                                 'group' => 'data',
                                                 'show' => $visitor->group->can('change_settings')),
                               'export' => array('title' => __('Export'),
                                                 'group' => 'data',
                                                 'show' => $visitor->group->can('change_settings')));

            $subnav['manage'] = array_merge($subnav['manage'], $data_navs);

            $pages["manage"][] = "new_user";
            $pages["manage"][] = "new_group";
            foreach (array_keys($subnav["manage"]) as $manage)
                $pages["manage"] = array_merge($pages["manage"], array($manage,
                                                                       preg_replace_callback("/manage_(.+)/",
                                                                            function($m) {
                                                                                return "edit_".depluralize($m[1]);
                                                                            }, $manage),
                                                                       preg_replace_callback("/manage_(.+)/",
                                                                            function($m) {
                                                                                return "delete_".depluralize($m[1]);
                                                                            }, $manage)));

            # Settings navs
            $subnav["settings"] = array("general_settings" => array("title" => __("General"),
                                                                    'group' => 'site',
                                                                    "show" => $visitor->group->can("change_settings")),
                                        "content_settings" => array("title" => __("Content"),
                                                                    'group' => 'site',
                                                                    "show" => $visitor->group->can("change_settings")),
                                        "user_settings"    => array("title" => __("Users"),
                                                                    'group' => 'site',
                                                                    "show" => $visitor->group->can("change_settings")),
                                        "route_settings"   => array("title" => __("Routes"),
                                                                    'group' => 'site',
                                                                    "show" => $visitor->group->can("change_settings")));
            $trigger->filter($subnav["settings"], "settings_nav");

            $pages["settings"] = array_keys($subnav["settings"]);

            # Extend navs
            $subnav["extend"] = array("modules"  => array("title" => __("Modules"),
                                                          'group' => 'extensions',
                                                          'show' => $visitor->group->can('toggle_extensions'),
                                                          'selected' => isset($_GET['module']) ? array('disable') : array()),
                                      "feathers" => array("title" => __("Feathers"),
                                                          'group' => 'extensions',
                                                          'show' => $visitor->group->can('toggle_extensions'),
                                                          'selected' => isset($_GET['module']) ? array() : array('disable')),
                                      "themes"   => array("title" => __("Themes"),
                                                          'group' => 'extensions',
                                                          "show" => $visitor->group->can("toggle_extensions")));
            $trigger->filter($subnav["extend"], "extend_nav");
            $pages['extend'] = array_merge(array('disable'), array_keys($subnav['extend']));

            foreach (array_keys($subnav) as $main_nav)
                foreach ($trigger->filter($pages[$main_nav], $main_nav.'_nav_pages') as $extend) {
                    $subnav[$extend] =& $subnav[$main_nav];
                    $sections[$extend] = $main_nav;
                }

            foreach ($subnav as $main_nav => &$sub_nav)
                foreach ($sub_nav as &$nav)
                    $nav["show"] = (!isset($nav["show"]) or $nav["show"]);

            $trigger->filter($subnav, "admin_subnav");

            $this->menu_context($action, $sections[$action] ?? null);
        }

        /**
         * Function: admin_menu
         * Returns how the admin menu is shown: "row" (Manage as a row of tabs)
         * or "side" (every section grouped in a side column).
         */
        public static function admin_menu() {
            return (Config::current()->admin_menu == 'side') ? 'side' : 'row' ;
        }

        /**
         * Function: menu_context
         * Sorts the current section's menu into groups. With the tab row, items with a "tab_of" become tabs of
         * their page; the side column lists them as items of their own.
         *
         * Parameters:
         *     $action - The current admin action.
         *     $section - The main nav the action belongs to.
         */
        private function menu_context($action, $section) {
            $this->context['admin_menu'] = self::admin_menu();
            $this->context['menu_groups'] = array();
            $this->context['menu_tabs'] = array();
            $this->context['menu_current'] = '';
            $this->context['menu_section'] = '';
            $this->context['menu_label'] = '';

            if ($section != 'manage' and
                !(in_array($section, array('write', 'settings', 'extend')) and self::admin_menu() == 'side'))
                return;

            $navs = $this->context['subnav'][$section];

            foreach ($navs as $name => &$nav) {
                $selected = $nav['selected'] ?? array();
                $nav['current'] = ($name == $action or
                                   (is_bool($selected) ? $selected : in_array($action, (array) $selected)));
                $nav['waiting'] = max(0, (int) ($nav['waiting'] ?? 0));
                $nav['tabs'] = array();
            }

            unset($nav);

            foreach ($navs as $name => $nav) {
                $parent = $nav['tab_of'] ?? null;

                if (self::admin_menu() == 'side' or !$nav['show'] or !is_string($parent) or $parent == $name or
                    !isset($navs[$parent]) or !$navs[$parent]['show'] or isset($navs[$parent]['tab_of']))
                    continue;

                $navs[$parent]['tabs'][$name] = $nav;
                $navs[$name]['in_tabs'] = true;
            }

            foreach ($navs as $name => &$nav) {
                if (empty($nav['tabs']))
                    continue;

                $tabs = array($name => array('title' => $nav['title'], 'current' => $nav['current']));

                foreach ($nav['tabs'] as $tab_name => $tab) {
                    $tabs[$tab_name] = array('title' => $tab['title'], 'current' => $tab['current']);
                    $nav['waiting'] += $tab['waiting'];

                    if ($tab['current'])
                        $nav['current'] = true;
                }

                if ($nav['current'])
                    $this->context['menu_tabs'] = $tabs;
            }

            unset($nav);

            if ($section == 'write')
                $groups = array('posts'   => __('Posts'),
                                'pages'   => __('Pages'),
                                'modules' => __('Modules'));
            elseif ($section == 'settings')
                $groups = array('site'    => __('Site'),
                                'modules' => __('Modules'));
            elseif ($section == 'extend')
                $groups = array('extensions' => __('Extensions'),
                                'modules'    => __('Modules'));
            else
                $groups = array('content' => __('Content'),
                                'people'  => __('People'),
                                'modules' => __('Modules'),
                                'data'    => __('Data'));

            Trigger::current()->filter($groups, $section.'_nav_groups');

            if (!isset($groups['modules']))
                $groups['modules'] = __('Modules');

            $sorted = array();

            foreach ($groups as $group => $title)
                $sorted[$group] = array('name' => $group, 'title' => $title, 'items' => array());

            foreach ($navs as $name => $nav) {
                if (!$nav['show'] or !empty($nav['in_tabs']))
                    continue;

                $group = (isset($nav['group']) and is_string($nav['group']) and isset($sorted[$nav['group']])) ?
                    $nav['group'] :
                    'modules' ;

                $sorted[$group]['items'][$name] = $nav;

                if ($nav['current'])
                    $this->context['menu_current'] = $sorted[$group]['title'].' › '.$nav['title'];
            }

            $groups = array_values(array_filter($sorted, function($group) {
                return !empty($group['items']);
            }));

            $count = 0;

            foreach ($groups as $group)
                $count += count($group['items']);

            if ($section != 'manage' and $count < 2) {
                $this->context['menu_current'] = '';
                return;
            }

            $this->context['menu_groups'] = $groups;
            $this->context['menu_section'] = $section;
            $this->context['menu_label'] = $this->context['navigation'][$section]['title'] ?? '';
        }

        /**
         * Function: display
         * Renders the page.
         *
         * Parameters:
         *     $action - The template file to display, in (theme dir)/pages.
         *     $context - Context for the template.
         *     $title - The title for the page. Defaults to a camlelization of the action, e.g. foo_bar -> Foo Bar.
         */
        public function display($action, $context = array(), $title = "") {
            $this->displayed = true;

            fallback($title, camelize($action, true));

            $this->context = array_merge($context, $this->context);

            $trigger = Trigger::current();

            $trigger->filter($this->context, array("admin_context", "admin_context_".str_replace("/", "_", $action)));

            # Are there any extension-added pages?
            foreach (array("write" => array(),
                           'manage' => array('import', 'export'),
                           'settings' => array(),
                           'extend' => array('modules', 'feathers', 'themes', 'disable')) as $main_nav => $val) {
                $$main_nav = $val;
                $trigger->filter($$main_nav, $main_nav."_pages");
            }

            $visitor = Visitor::current();
            $route   = Route::current();

            $this->context["theme"]      = Theme::current();
            $this->context["flash"]      = Flash::current();
            $this->context["trigger"]    = $trigger;
            $this->context["title"]      = $title;
            $this->context["site"]       = Config::current();
            $this->context["visitor"]    = $visitor;
            $this->context["logged_in"]  = logged_in();
            $this->context["new_update"] = Update::check_update();
            $this->context["route"]      = $route;
            $this->context['hide_admin'] = isset($_COOKIE['hide_admin']);
            $this->context["now"]        = time();
            $this->context["version"]    = CHYRP_VERSION;
            $this->context["debug"]      = DEBUG;
            $this->context["feathers"]   = Feathers::$instances;
            $this->context["modules"]    = Modules::$instances;
            $this->context["admin_theme"] = $this->admin_theme;
            $this->context["theme_url"]  = Config::current()->chyrp_url."/admin/themes/".$this->admin_theme;
            $this->context["POST"]       = $_POST;
            $this->context["GET"]        = $_GET;

            $this->context["navigation"] = array();

            $show = array("write" => array($visitor->group->can("add_draft", "add_post", "add_page")),
                          "manage" => array($visitor->group->can("view_own_draft",
                                                                 "view_draft",
                                                                 "edit_own_draft",
                                                                 "edit_own_post",
                                                                 "edit_post",
                                                                 "delete_own_draft",
                                                                 "delete_own_post",
                                                                 "delete_post",
                                                                 "add_page",
                                                                 "edit_page",
                                                                 "delete_page",
                                                                 "add_user",
                                                                 "edit_user",
                                                                 "delete_user",
                                                                 "add_group",
                                                                 "edit_group",
                                                                 "delete_group")),
                          "settings" => array($visitor->group->can("change_settings")),
                          "extend" => array($visitor->group->can("toggle_extensions")));

            foreach ($show as $name => &$arr) {
                $arr[] = ($this->first_page($name) !== null);
                $trigger->filter($arr, $name."_nav_show");
            }

            $this->context["navigation"]["write"] = array("title" => __("Write"),
                                                          "show" => in_array(true, $show["write"]),
                                                          "selected" => (in_array($action, $write) or
                                                                        match_it("/^write_/", $action)));

            $this->context["navigation"]["manage"] = array("title" => __("Manage"),
                                                           "show" => in_array(true, $show["manage"]),
                                                           "selected" => (in_array($action, $manage) or
                                                                         match_it(array("/^manage_/",
                                                                                     "/^edit_/",
                                                                                     "/^delete_/",
                                                                                     "/^new_/"), $action)));

            $this->context["navigation"]["settings"] = array("title" => __("Settings"),
                                                             "show" => in_array(true, $show["settings"]),
                                                             "selected" => (in_array($action, $settings) or
                                                                           match_it("/_settings$/", $action)));

            $this->context["navigation"]["extend"] = array("title" => __("Extend"),
                                                           "show" => in_array(true, $show["extend"]),
                                                           "selected" => (in_array($action, $extend) or
                                                                         match_it(array("/_extend$/",
                                                                                     "/_editor$/"), $action)));

            $this->subnav_context($route->action);

            $trigger->filter($this->context["selected"], "nav_selected");

            $this->context["sql_debug"]  = SQL::current()->debug;

            $file = MAIN_DIR."/admin/themes/%s/pages/".$action.".twig";
            $template = file_exists(sprintf($file, $this->admin_theme)) ?
                sprintf($file, $this->admin_theme) :
                sprintf($file, "default");

            $config = Config::current();
            if (!file_exists($template)) {
                foreach (array(MODULES_DIR => $config->enabled_modules,
                               FEATHERS_DIR => $config->enabled_feathers) as $path => $try)
                    foreach ($try as $extension)
                        if (file_exists($path."/".$extension."/pages/admin/".$action.".twig"))
                            $template = $path."/".$extension."/pages/admin/".$action.".twig";

                if (!file_exists($template))
                    show_404();
            }

            # Try the theme first
            try {
                $this->theme->getTemplate($template)->display($this->context);
            } catch (Exception $t) {
                # Fallback to the default
                try {
                    $this->default->getTemplate($template)->display($this->context);
                } catch (Exception $e) {
                    $prettify = preg_replace("/([^:]+): (.+)/", "\\1: <code>\\2</code>", $e->getMessage());
                    $trace = debug_backtrace();
                    array_unshift($trace, exception_origin($e));
                    error(__("Error"), $prettify, $trace);
                }
            }
        }

        /**
         * Function: part
         * Returns a part of the admin, e.g. <AdminImport> for "Import", made once for the request.
         *
         * Parameters:
         *     $name - The part's name.
         */
        private function part($name) {
            $class = 'Admin'.$name;
            return $this->parts[$name] ??= new $class($this);
        }

        /**
         * Function: current
         * Returns a singleton reference to the current class.
         */
        public static function & current() {
            static $instance = null;
            $instance = (empty($instance)) ? new self() : $instance ;
            return $instance;
        }
    }
