<?php
    /**
     * Class: AdminGroups
     * Adding and managing groups, for <AdminController>.
     */
    class AdminGroups {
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
         * Function: new_group
         * Group creation.
         */
        public function new_group() {
            if (!Visitor::current()->group->can("add_group"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to create groups."));

            $this->admin->display('new_group',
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

            $this->admin->display('edit_group',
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

            $this->admin->display('delete_group',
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

            if (($_POST['destroy'] ?? '') == 'bollocks')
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

                    $settings[$setting] = (int) $replacement($setting)->id;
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

            $this->admin->display('manage_groups',
                           array('groups' => $groups, 'listing' => $listing, 'sort' => $sort));
        }
    }
