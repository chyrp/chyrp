<?php
    /**
     * Class: AdminUsers
     * Adding and managing users, for <AdminController>.
     */
    class AdminUsers {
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
         * Function: new_user
         * User creation.
         */
        public function new_user() {
            if (!Visitor::current()->group->can("add_user"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to add users."));

            $config = Config::current();

            $this->admin->display('new_user',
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

            $this->admin->display('edit_user',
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

            $this->admin->display('delete_user',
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

            if (($_POST['destroy'] ?? '') == 'bollocks')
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

            $this->admin->display('manage_users', array('users' => $users, 'listing' => $listing, 'sort' => $sort));
        }
    }
