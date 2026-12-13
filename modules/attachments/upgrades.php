<?php
    /**
     * Function: add_manage_attachments_permission
     * Creates the Manage Attachments permission on sites that enabled the module before it existed, and grants it to
     * the groups that can change settings.
     */
    function add_manage_attachments_permission() {
        $sql = SQL::current();
        if ($sql->count('permissions', array('id' => 'manage_attachments', 'group_id' => 0)))
            return;

        echo __('Adding the Manage Attachments permission...', 'attachments').
             test($sql->insert('permissions', array('id' => 'manage_attachments', 'name' => 'Manage Attachments', 'group_id' => 0)));

        foreach ($sql->select('permissions', 'group_id', array('id' => 'change_settings', 'group_id not' => 0))->fetchAll() as $row)
            $sql->insert('permissions', array('id' => 'manage_attachments', 'name' => 'Manage Attachments', 'group_id' => $row['group_id']));
    }

    add_manage_attachments_permission();
