<?php
    /**
     * Class: AdminPages
     * Writing and managing pages, for <AdminController>.
     */
    class AdminPages {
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
         * Function: write_page
         * Page creation.
         */
        public function write_page() {
            if (!Visitor::current()->group->can("add_page"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to create pages."));

            $this->admin->display('write_page', array('pages' => Page::find()));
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

            $this->admin->display('edit_page',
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

            $this->admin->display('delete_page', array('page' => new Page($_GET['id'])));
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

            if (($_POST['destroy'] ?? '') == 'bollocks')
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

            $this->admin->display('manage_pages', array('pages' => $pages, 'listing' => $listing, 'sort' => $sort));
        }
    }
