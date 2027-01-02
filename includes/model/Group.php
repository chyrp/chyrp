<?php
    /**
     * Class: Group
     * The Group model.
     *
     * See Also:
     *     <Model>
     */
    class Group extends Model {
        protected static $lookup = 'name';

        public $has_many = "users";

        /**
         * Function: __construct
         *
         * Parameters:
         *     $group_id - The ID of the group to grab. Can be null.
         *     $options - An array of options, mostly SQL things.
         *
         * See Also:
         *     <Model::grab>
         */
        public function __construct($group_id = null, $options = array()) {
            $options["left_join"][] = array("table" => "permissions",
                                            "where" => "group_id = groups.id");
            $options["select"][] = "groups.*";
            $options["select"][] = "permissions.id AS permissions";

            parent::grab($this, $group_id, $options);

            $this->permissions = (array) oneof(@$this->permissions, array());

            if ($this->no_results)
                return;

            Trigger::current()->filter($this, "group");
        }

        /**
         * Function: find
         *
         * Parameters:
         *     $options - An array of options, mostly SQL things.
         *     $options_for_object - An array of options for the instantiation of the model.
         *
         * See Also:
         *     <Model::search>
         */
        static function find($options = array(), $options_for_object = array()) {
            $options["left_join"][] = array("table" => "permissions",
                                            "where" => "group_id = groups.id");
            $options["select"][] = "groups.*";
            $options["select"][] = "permissions.id AS permissions";

            return parent::search(self::class, $options, $options_for_object);
        }

        /**
         * Function: user_managers
         * Counts the approved users whose group can edit users.
         *
         * Parameters:
         *     $except_user - The ID of a user to leave out.
         *     $except_group - The ID of a group to leave out.
         *
         * Returns:
         *     The number of approved users who can manage users.
         */
        static function user_managers($except_user = 0, $except_group = 0) {
            $sql = SQL::current();
            $groups = array_diff(array_column($sql->select('permissions', 'group_id', array('id' => 'edit_user'))->fetchAll(),
                                              'group_id'),
                                 array(0, $except_group));

            if (empty($groups))
                return 0;

            return (int) $sql->count('users', array('group_id' => array_values($groups),
                                                    'approved' => true,
                                                    'id not'   => $except_user));
        }

        /**
         * Function: can
         * Checks if the group can perform the specified actions.
         *
         * Takes however many permissions to check for. If the last argument is @true@, it will act as "and",
         * otherwise it will act as "or".
         *
         * Returns:
         *     @true@ or @false@
         */
        public function can() {
            if ($this->no_results)
                return false;

            $actions = func_get_args();

            if (end($actions) !== true) {# OR comparison
                foreach ($actions as $action)
                    if (in_array($action, $this->permissions))
                        return true;

                return false;
            } else { # AND comparison
                array_pop($actions);

                foreach ($actions as $action)
                    if (!in_array($action, $this->permissions))
                        return false;

                return true;
            }
        }

        /**
         * Function: add
         * Adds a group to the database with the passed Name and Permissions array.
         *
         * Calls the @add_group@ trigger with the inserted group.
         *
         * Parameters:
         *     $name - The group's name
         *     $permissions - An array of the permissions (IDs).
         *
         * Returns:
         *     The newly created <Group>.
         *
         * See Also:
         *     <update>
         */
        static function add($name, $permissions) {
            $sql = SQL::current();
            $trigger = Trigger::current();

            $trigger->filter($name, "before_group_add_name");
            $trigger->filter($permissions, "before_group_add_permissions");

            $sql->insert("groups", array("name" => $name));

            $group_id = $sql->latest("groups");

            foreach ($permissions as $id)
                $sql->insert("permissions",
                             array("id" => $id,
                                   "name" => $sql->select("permissions", "name", array("id" => $id))->fetchColumn(),
                                   "group_id" => $group_id));

            $group = new self($group_id);

            $trigger->call("add_group", $group);

            return $group;
        }

        /**
         * Function: update
         * Updates a group with the given name and permissions.
         *
         * Calls the @update_group@ trigger with the updated object and the old object.
         *
         * Parameters:
         *     $name - The new Name to set.
         *     $permissions - An array of the new permissions to set.
         */
        public function update($name, $permissions) {
            if ($this->no_results)
                return false;

            $sql = SQL::current();
            $trigger = Trigger::current();

            $trigger->filter($name, "before_group_update_name");
            $trigger->filter($permissions, "before_group_update_permissions");

            $old = clone $this;

            $this->name        = $name;
            $this->permissions = $permissions;

            $sql->update("groups",
                         array("id" => $this->id),
                         array("name" => $name));

            # Update their permissions
            $sql->delete("permissions", array("group_id" => $this->id));
            foreach ($permissions as $id) {
                $name = $sql->select("permissions",
                                     "name",
                                     array("id" => $id, "group_id" => 0),
                                     null,
                                     array(),
                                     1)->fetchColumn();
                $sql->insert("permissions",
                             array("id" => $id,
                                   "name" => $name,
                                   "group_id" => $this->id));
            }
 
            $trigger->call("update_group", $this, $old);
        }

        /**
         * Function: delete
         * Deletes a given group. Calls the @delete_group@ trigger and passes the <Group> as an argument.
         *
         * Parameters:
         *     $id - The group to delete.
         */
        static function delete($id) {
            parent::destroy(self::class, $id);
            SQL::current()->delete('permissions', array('group_id' => $id));
        }

        /**
         * Function: permission_sections
         * Returns all permissions, sorted by what they are about and what they allow.
         *
         * Returns:
         *     An array of sections, each with an "id", a "name", its "actions" (the permissions to view, add, edit
         *     and delete, in this order) and "others" (the rest of its permissions). Each permission has the
         *     "domain" that translates its name.
         */
        static function permission_sections() {
            $sections = array('site' => array(__('Site'), '/^(view_site|change_settings|toggle_extensions)$/'),
                              'posts' => array(__('Posts'), '/(_post|^view_private|^view_scheduled)$/'),
                              'drafts' => array(__('Drafts'), '/_draft$/'),
                              'pages' => array(__('Pages'), '/_page$/'),
                              'comments' => array(__('Comments'), '/_comments?(_|$)/'),
                              'users' => array(__('Users'), '/_user$/'),
                              'groups' => array(__('Groups'), '/_group$/'),
                              'other' => array(__('Other'), '//'));

            $return = array();
            foreach ($sections as $id => $section)
                $return[$id] = array('id' => $id,
                                     'name' => $section[0],
                                     'actions' => array('view' => array(), 'add' => array(), 'edit' => array(), 'delete' => array()),
                                     'others' => array());

            $permissions = SQL::current()->select('permissions', '*', array('group_id' => 0), 'id ASC')->fetchAll();
            usort($permissions, function ($a, $b) {
                return array(strpos($a['id'], '_own_'), $a['id'] != 'view_site') <=> array(strpos($b['id'], '_own_'), $b['id'] != 'view_site');
            });

            foreach ($permissions as $permission) {
                $permission['domain'] = self::permission_domain($permission);

                foreach ($sections as $id => $section)
                    if (preg_match($section[1], $permission['id'])) {
                        $action = strtok($permission['id'], '_');
                        if ($id != 'site' and isset($return[$id]['actions'][$action]))
                            $return[$id]['actions'][$action][] = $permission;
                        else
                            $return[$id]['others'][] = $permission;

                        break;
                    }
            }

            foreach ($return as $id => $section)
                if (!array_filter($section['actions'])) {
                    $return[$id]['actions'] = array();
                    if (empty($section['others']))
                        unset($return[$id]);
                }

            return array_values($return);
        }

        /**
         * Function: permission_domain
         * Returns the translation domain of a permission's name: the enabled module or feather that translates it, or
         * "chyrp" for core's own permissions and names without such a translation.
         *
         * Parameters:
         *     $permission - The permission's row, with its "id" and "name".
         */
        private static function permission_domain($permission) {
            if (preg_match('/^(change_settings|toggle_extensions|view_(site|private|scheduled)|(view|add|edit|delete)(_own)?_(post|draft|page|user|group))$/', $permission['id']))
                return 'chyrp';

            $config = Config::current();
            foreach (array_merge($config->enabled_modules, $config->enabled_feathers) as $extension)
                if (__($permission['name'], $extension) !== $permission['name'])
                    return $extension;

            return 'chyrp';
        }

        /**
         * Function: add_permission
         * Registers a permission and, if it's new, gives it to every group that can both enable extensions and edit groups.
         *
         * Parameters:
         *     $id - The ID for the permission, like "can_do_something".
         *     $name - The name for the permission, like "Can Do Something". Defaults to the camelized ID while keeping spaces.
         */
        static function add_permission($id, $name = null) {
            $sql = SQL::current();

            if ($sql->count("permissions", array("id" => $id, "group_id" => 0)))
                return; # Permission already exists.

            fallback($name, camelize($id, true));
            $sql->insert("permissions", array("id" => $id, "name" => $name, "group_id" => 0));

            $managers = array_column($sql->select('permissions', 'group_id', array('id' => 'toggle_extensions', 'group_id not' => 0))->fetchAll(), 'group_id');
            $editors = array_column($sql->select('permissions', 'group_id', array('id' => 'edit_group', 'group_id not' => 0))->fetchAll(), 'group_id');
            foreach (array_intersect($managers, $editors) as $group_id)
                $sql->insert('permissions', array('id' => $id, 'name' => $name, 'group_id' => $group_id));
        }

        /**
         * Function: remove_permission
         * Removes a permission from the Groups table.
         *
         * Parameters:
         *     $id - The ID of the permission to remove.
         */
        static function remove_permission($id) {
            SQL::current()->delete("permissions", array("id" => $id));
        }

        /**
         * Function: size
         * Returns the amount of users in the.
         */
        public function size() {
            if ($this->no_results)
                return false;

            return (isset($this->size)) ? $this->size :
                   $this->size = SQL::current()->count("users",
                                                       array("group_id" => $this->id)) ;
        }

        /**
         * Function: members
         * Returns all the members of the group.
         * 
         * !! DEPRECATED AFTER 2.0 !!
         */
        public function members() {
            if ($this->no_results)
                return false;

            return User::find(array("where" => array("group_id" => $this->id)));
        }
    }
