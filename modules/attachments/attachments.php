<?php
    require_once 'model.Attachment.php';

    class Attachments extends Modules {
        # Array: $defaults
        # The settings and their values when the module is enabled.
        static $defaults = array('attachment_extensions'         => array('jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'txt', 'zip'),
                                 'attachment_max_size'           => 10,
                                 'attachment_delete_with_entity' => false);

        public function __init() {
            $config = Config::current();
            foreach (self::$defaults as $setting => $value)
                if (!isset($config->$setting))
                    $config->$setting = $value;

            if (!empty($config->attachment_delete_with_entity))
                self::follow_deletions();
        }

        /**
         * Function: follow_deletions
         * Listens for the deletion of each kind of entity that has attachments, to delete its attachments with it.
         */
        static function follow_deletions() {
            $types = SQL::current()->query('SELECT DISTINCT entity_type FROM __attachments');
            if (!$types)
                return;

            $trigger = Trigger::current();
            foreach ($types->fetchAll() as $row)
                if (is_string($row['entity_type']) and preg_match('/^[a-z_][a-z0-9_]*$/i', $row['entity_type']) and
                    strtolower($row['entity_type']) != 'attachment')
                    $trigger->priorities['delete_'.strtolower($row['entity_type'])][] = array('priority' => 10, 'function' => 'Attachments::entity_deleted');
        }

        /**
         * Function: entity_deleted
         * Deletes the attachments of an entity that is being deleted, and their files.
         *
         * Parameters:
         *     $entity - The <Model> being deleted.
         */
        static function entity_deleted($entity) {
            if (!is_object($entity) or !empty($entity->no_results) or empty($entity->id))
                return;

            $class = get_class($entity);
            foreach (Attachment::find(array('where' => array('entity_type' => array_values(array_unique(array(strtolower($class), $class))),
                                                             'entity_id'   => (int) $entity->id))) as $attachment)
                Attachment::delete($attachment->id);
        }

        static function __install() {
            SQL::current()->query('CREATE TABLE IF NOT EXISTS __attachments (
                                       id INTEGER PRIMARY KEY AUTO_INCREMENT,
                                       filename VARCHAR(100) DEFAULT \'\',
                                       path VARCHAR(100) DEFAULT \'\',
                                       entity_type VARCHAR(100) DEFAULT \'\',
                                       entity_id INTEGER DEFAULT 0
                                   ) DEFAULT CHARSET=utf8');

            $config = Config::current();
            foreach (self::$defaults as $setting => $value)
                if (!isset($config->$setting))
                    $config->set($setting, $value);

            self::add_permission();
        }

        /**
         * Function: add_permission
         * Creates the Manage Attachments permission, if it's missing, and grants it to the groups that can change settings.
         */
        static function add_permission() {
            $sql = SQL::current();
            if ($sql->count('permissions', array('id' => 'manage_attachments', 'group_id' => 0)))
                return;

            Group::add_permission('manage_attachments', 'Manage Attachments');

            foreach ($sql->select('permissions', 'group_id', array('id' => 'change_settings', 'group_id not' => 0))->fetchAll() as $row)
                if (!$sql->count('permissions', array('id' => 'manage_attachments', 'group_id' => $row['group_id'])))
                    $sql->insert('permissions', array('id' => 'manage_attachments', 'name' => 'Manage Attachments', 'group_id' => $row['group_id']));
        }

        static function __uninstall($confirm) {
            if ($confirm) {
                foreach (Attachment::find() as $attachment)
                    if ($file = Attachment::file($attachment->path))
                        @unlink($file);

                SQL::current()->query('DROP TABLE __attachments');
            }

            foreach (array_keys(self::$defaults) as $setting)
                Config::current()->remove($setting);

            Group::remove_permission('manage_attachments');
        }

        public function parse_urls($urls) {
            $urls['|/delete_attachment/([0-9]+)/|'] = '/?action=delete_attachment&id=$1';
            return $urls;
        }

        public function parse_url($route) {
            if ($route->arg[0] == 'delete_attachment' and isset($route->arg[1]) and ctype_digit($route->arg[1])) {
                $_GET['id'] = $route->arg[1];
                $route->action = 'delete_attachment';
            }
        }

        /**
         * Function: destination
         * Returns where to go after deleting an attachment: the given URL if it's on this site, the home page otherwise.
         */
        static function destination($url) {
            $config = Config::current();
            return (is_string($url) and (url_is_under($url, $config->url) or url_is_under($url, $config->chyrp_url))) ?
                       $url :
                       '/' ;
        }

        static function admin_delete_attachment($admin) {
            if (empty($_GET['id']) or !is_string($_GET['id']) or !ctype_digit($_GET['id']))
                error(__('No ID Specified'), __('An ID is required to delete an attachment.', 'attachments'), array(), 400);

            $attachment = new Attachment($_GET['id']);
            if ($attachment->no_results)
                error(__('Error'), __('Invalid attachment ID specified.', 'attachments'), array(), 404);

            if (!$attachment->deletable())
                show_403(__('Access Denied'), __('You do not have sufficient privileges to delete this attachment.', 'attachments'));

            $admin->display('delete_attachment',
                            array('attachment' => $attachment,
                                  'redirect_to' => self::destination(@$_GET['redirect_to'])),
                            __('Delete Attachment', 'attachments'));
        }

        public function main_delete_attachment() {
            $id = isset($_POST['id']) ? $_POST['id'] : @$_GET['id'] ;
            if (!is_string($id) or !ctype_digit($id))
                error(__('No ID Specified'), __('An ID is required to delete an attachment.', 'attachments'), array(), 400);

            if ($_SERVER['REQUEST_METHOD'] !== 'POST')
                redirect('/admin/?action=delete_attachment&id='.$id, true);

            if (!valid_key($_POST))
                show_403(__('Access Denied'), __('Invalid security key.'));

            $redirect = self::destination(@$_POST['redirect_to']);

            if (@$_POST['destroy'] == 'bollocks')
                redirect($redirect);

            $attachment = new Attachment($id);
            if ($attachment->no_results)
                error(__('Error'), __('Invalid attachment ID specified.', 'attachments'), array(), 404);

            if (!$attachment->deletable())
                show_403(__('Access Denied'), __('You do not have sufficient privileges to delete this attachment.', 'attachments'));

            Attachment::delete($attachment->id);

            Flash::notice(__('Attachment deleted.', 'attachments'), $redirect);
        }

        static function admin_attachment_settings($admin) {
            if (!Visitor::current()->group->can('change_settings'))
                show_403(__('Access Denied'), __('You do not have sufficient privileges to change settings.'));

            if (empty($_POST))
                return $admin->display('attachment_settings',
                                       array('extensions' => implode(', ', Attachment::extensions()),
                                             'server_max_size' => ini_get('upload_max_filesize')),
                                       __('Attachment Settings', 'attachments'));

            if (!valid_key($_POST))
                show_403(__('Access Denied'), __('Invalid security key.'));

            $max_size = isset($_POST['max_size']) ? str_replace(',', '.', trim((string) $_POST['max_size'])) : '' ;
            if (!is_numeric($max_size) or $max_size <= 0)
                Flash::warning(__('The largest file size must be a number of megabytes above zero.', 'attachments'),
                               '/admin/?action=attachment_settings');

            $config = Config::current();
            $set = array($config->set('attachment_extensions', Attachment::parse_extensions(@$_POST['extensions'])),
                         $config->set('attachment_max_size', $max_size + 0),
                         $config->set('attachment_delete_with_entity', !empty($_POST['delete_with_entity'])));

            if (!in_array(false, $set))
                Flash::notice(__('Settings updated.'), '/admin/?action=attachment_settings');
        }

        static function admin_manage_attachments($admin) {
            if (!Visitor::current()->group->can('manage_attachments'))
                show_403(__('Access Denied'), __('You do not have sufficient privileges to manage attachments.', 'attachments'));

            $query = (isset($_GET['query']) and is_string($_GET['query'])) ? $_GET['query'] : '' ;
            list($where, $params) = keywords($query, '(filename LIKE :query OR path LIKE :query OR entity_type LIKE :query)', 'attachments');

            $rows = Attachment::find(array('placeholders' => true, 'where' => $where, 'params' => $params, 'order' => 'id DESC'))[0];

            $kinds = array();
            foreach ($rows as $row)
                $kinds[$row['entity_type']] = ($kinds[$row['entity_type']] ?? 0) + 1;

            $total = count($rows);
            $kind = Listing::param('entity_type');
            if (isset($kinds[$kind]))
                $rows = array_values(array_filter($rows, fn($row) => $row['entity_type'] === $kind));

            $sort = new Sorting(array('file'  => array('sql' => 'LOWER(__attachments.filename)'),
                                      'added' => array('sql' => '__attachments.id', 'first' => 'desc'),
                                      'to'    => array('sql' => '__attachments.entity_type')),
                                'added', 'desc');

            $attachments = new Paginator($sort->placeholders(array($rows, 'Attachment'), 'attachments'), 25);

            $titles = array('post' => __('Posts'), 'page' => __('Pages'));
            $tabs = array();
            foreach ($kinds as $name => $count)
                $tabs[$name] = array($titles[$name] ?? ucfirst($name), $count);

            $listing = Listing::build(array('action'       => 'manage_attachments',
                                            'paginator'    => $attachments,
                                            'sort'         => $sort,
                                            'title'        => __('Attachments', 'attachments'),
                                            'count'        => sprintf(_p('%d attachment', '%d attachments', $attachments->total, 'attachments'), $attachments->total),
                                            'search_label' => __('Search attachments', 'attachments'),
                                            'help'         => true,
                                            'status'       => (count($tabs) > 1 or $kind !== '') ?
                                                                  array('param' => 'entity_type', 'label' => __('Attached to', 'attachments'), 'all' => array(__('All'), $total), 'items' => $tabs) :
                                                                  array(),
                                            'keywords'     => array(array('token' => 'entity_type:post', 'label' => __('Attached to posts', 'attachments')),
                                                                    array('token' => 'entity_type:page', 'label' => __('Attached to pages', 'attachments'))),
                                            'empty'        => array('none' => __('There are no attachments yet.', 'attachments'),
                                                                    'filtered' => __('No attachments match.', 'attachments'))));

            $admin->display('manage_attachments',
                            array('attachments' => $attachments, 'listing' => $listing, 'sort' => $sort),
                            __('Manage Attachments', 'attachments'));
        }

        static function manage_nav($navs) {
            if (Visitor::current()->group->can('manage_attachments'))
                $navs['manage_attachments'] = array('title'    => __('Attachments', 'attachments'),
                                                    'group'    => 'content',
                                                    'selected' => array('delete_attachment'));

            return $navs;
        }

        static function manage_nav_pages($pages) {
            array_push($pages, 'manage_attachments', 'delete_attachment');
            return $pages;
        }

        static function settings_nav($navs) {
            if (Visitor::current()->group->can('change_settings'))
                $navs['attachment_settings'] = array('title' => __('Attachments', 'attachments'));

            return $navs;
        }
    }
