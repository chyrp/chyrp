<?php
    require_once("model.category.php");

    class Categorize extends Modules {
        public function __init() {
            # Overlap all the get category items
            $this->addAlias("mt_getCategoryList", "xmlrpc_getCategoryList");
            $this->addAlias("metaWeblog_getCategories", "xmlrpc_getCategoryList");
        }

        static function __install() {
            Category::installCategorize();
            Group::add_permission("manage_categorize", "Manage Categories");
            Route::current()->add("category/(name)/", "category");
        }

        static function __uninstall($confirm) {
            Route::current()->remove("category/(name)/");

            if (!$confirm)
                return;

            Category::uninstallCategorize();
            Group::remove_permission('manage_categorize');
        }

        public function feed_item($post) {
            if (!empty($post->category_id) OR $post->category != 0)
               printf("\t<category term=\"%s\" />\n", fix_xml(Category::getCategory($post->category_id)->name));
        }

        /* Begin XML-RPC Support */
        public function metaWeblog_getPost($struct, $post)
        {
            if (empty($post->category_id)) {
                $struct['categories'][] = "";
            } else {
                $category = Category::getCategory($post->category_id);
                $struct['categories'][] = array('categoryId' => $category->id,
                    'categoryName' => $category->name);
            }

            return $struct;
        }

        public function metaWeblog_editPost($args, $post)
        {
            if (empty($args['categories'][0])) return;
            $category = Category::getCategoryIDbyName($args['categories'][0]);

            SQL::current()->replace("post_attributes",
                              array("post_id", "name"),
                              array("name" => "category_id",
                                    "value" => $category->id,
                                    "post_id" => $post->id));
        }

        public function metaWeblog_newPost($args, $post)
        {
            if (empty($args['categories'][0])) return;
            $category = Category::getCategoryIDbyName($args['categories'][0]);

            SQL::current()->insert("post_attributes",
                             array("name" => "category_id",
                                   "value" => $category->id,
                                   "post_id" => $post->id));
        }

        public function mt_getPostCategories($struct, $post)
        {
            if (empty($post->category_id)) return;

            $category = Category::getCategory($post->category_id);
            $struct[] = array('categoryId' => $category->id, 'categoryName' => $category->name);

            return $struct;
        }

        public function mt_setPostCategories($args, $post)
        {
            if (empty($args[0]['categoryId'])) return;
            $category = Category::getCategoryIDbyName($args[0]['categoryName']);

            SQL::current()->replace("post_attributes",
                              array("post_id", "name"),
                              array("name" => "category_id",
                                    "value" => $category->id,
                                    "post_id" => $post->id));
        }

        # return a list of categories to the XMLRPC system.
        public function xmlrpc_getCategoryList()
        {
            $categories_struct = array();

            if ($categories = Category::getCategory()) {
                foreach ($categories as $category) {
                    $struct = array();
                    $struct['categoryId'] = $category['id'];
                    $struct['categoryName'] = $category['name'];
                    $categories_struct[] = $struct;
                }
            }

            return $categories_struct;
        }
        /* End XML-RPC Support */

        public function parse_urls($urls) {
            $urls["/\/category\/(.*?)/"] = "/?action=category&name=$1";
            return $urls;
        }

        public function manage_posts_column_header() {
            echo "<th>".__("Category", "categorize")."</th>";
        }

        public function manage_posts_column($post) {
            echo (isset($post->category->name) && $post->category->id != FALSE)
                ? '<td>' . fix($post->category->name, true) . '</td>'
                : "<td>&nbsp;</td>";
        }

        public function post_options($fields, $post = null) {
            $categories = Category::getCategory();

            $fields_list[0]["value"] = "0";
            $fields_list[0]["name"] = "- None -";
            if (!isset($post->category_id))
                $fields_list[0]["selected"] = true;

            if (!empty($categories)) # make sure we don't try to process an empty list.
                foreach ($categories as $category) {
                    $fields_list[$category["id"]]["value"] = $category["id"];
                    $fields_list[$category["id"]]["name"] = $category["name"];
                    if (isset($post->category_id))
                        $fields_list[$category["id"]]["selected"] = ($post ? $post->category_id == $category["id"] : true);
                }

            $fields[] = array("attr" => "option[category_id]",
                              "label" => __("Category", "categorize"),
                              "type" => "select",
                              "options" => $fields_list
                        );

            return $fields;
        }

        public function post($post) {
            if (!empty($post->category_id))
                $post->category = Category::getCategory($post->category_id);
        }

        public function main_context($context) {
            $context["categorize"] = Category::getCategoryList();
            return $context;
        }

        public function main_category($main) {
            # make sure we have enough information to continue
            if (!isset($_GET['name']))
                $reason = "no_category_requested";
            elseif (!$category = Category::getCategorybyClean($_GET['name']))
                $reason = "category_not_found";

            if (isset($reason))
                return $main->resort(array("pages/category", "pages/index"),
                                     array("reason" => $reason),
                                        __("Invalid Category", "categorize"));

            $attributes = SQL::current()->select("post_attributes",
                                           array("post_id"),
                                           array("name" => "category_id",
                                                 "value" => $category->id));

            $ids = array();
            foreach ($attributes->fetchAll() as $index => $row)
                $ids[] = $row["post_id"];

            $found = empty($ids) ? array(array()) : Post::find(array('placeholders' => true, 'where' => array('id' => $ids)));

            if (empty($found[0]))
                return $main->resort(array("pages/category", "pages/index"),
                                     array("reason" => "category_not_found"),
                                        __("Invalid Category", "categorize"));

            $posts = new Paginator($found, $main->post_limit);

            $main->display(array("pages/category", "pages/index"),
                           array("posts" => $posts, "category" => $category->name),
                              _f("Posts in category %s", $_GET['name'], "categorize"));
        }

        public function main_index($main) {
            $ids = array();

            # this mammoth query allows searching for posts on the main page in 1 query
            $record = SQL::current()->query("SELECT __posts.id FROM __posts
                        LEFT JOIN __post_attributes
                            ON (__posts.id = __post_attributes.post_id
                            AND __post_attributes.name = 'category_id')
                        LEFT JOIN __categorize
                            ON (__post_attributes.value = ".Category::sqlconcat(array('__categorize.id', "''"))."
                            AND __post_attributes.name = 'category_id')
                        WHERE (__categorize.show_on_home = 1
                            OR __post_attributes.value IS NULL
                            OR __post_attributes.value IN ('0', ''))
                        GROUP BY __posts.id
                    ");

            foreach ($record->fetchAll() as $entry)
                $ids[] = $entry['id'];

            if (empty($ids))
                return false;

            $posts = new Paginator(Post::find(array("placeholders" => true,
                                            "where" => array("id" => $ids))),
                                            $main->post_limit);

            if (empty($posts))
                return false;

            $main->display(array("pages/index"),
                           array("posts" => $posts));
            return true;
        }

        static function manage_nav($navs) {
            if (!Visitor::current()->group->can('manage_categorize'))
                return $navs;

            $navs["manage_category"] = array("title" => __("Categories", "categorize"),
                                             'group' => 'content',
                                             "selected" => array("add_category", "delete_category", "edit_category"));

            return $navs;
        }

        static function manage_nav_pages($pages) {
            array_push($pages, "manage_category", "add_category", "delete_category", "edit_category");
            return $pages;
        }

        public function admin_manage_category($admin) {
            if (!Visitor::current()->group->can('manage_categorize'))
                show_403(__("Access Denied"), __('You do not have sufficient privileges to manage categories.', 'categorize'));

            $categories = Listing::filter(Category::getCategory(),
                                          Listing::param('query'),
                                          array('name' => fn($category) => $category['name'],
                                                'url'  => fn($category) => $category['clean'],
                                                'home' => fn($category) => $category['show_on_home'] ? array('yes', '1') : array('no', '0')),
                                          fn($category) => array($category['name'], $category['clean']));

            $headers = trim((string) Trigger::current()->call('manage_categories_column_header'));

            $sort = new Sorting(array('name' => array('value' => fn($category) => $category['name']),
                                      'url'  => array('value' => fn($category) => $category['clean']),
                                      'home' => array('value' => fn($category) => (int) $category['show_on_home'], 'first' => 'desc')));

            $list = new Paginator($sort->items($categories), 25);

            $listing = Listing::build(array('action'       => 'manage_category',
                                            'paginator'    => $list,
                                            'sort'         => $sort,
                                            'title'        => __('Categories', 'categorize'),
                                            'count'        => sprintf(_p('%d category', '%d categories', $list->total, 'categorize'), $list->total),
                                            'search_label' => __('Search categories', 'categorize'),
                                            'help'         => true,
                                            'dates'        => false,
                                            'keywords'     => array(array('token' => 'home:yes', 'label' => __('Shown on the home page', 'categorize')),
                                                                    array('token' => 'home:no', 'label' => __('Not shown on the home page', 'categorize'))),
                                            'actions'      => array(array('url' => '?action=add_category', 'title' => __('Add Category', 'categorize'), 'icon' => 'add', 'class' => 'yay')),
                                            'empty'        => array('none' => __('There are no categories yet.', 'categorize'),
                                                                    'filtered' => __('No categories match.', 'categorize'),
                                                                    'url' => '?action=add_category',
                                                                    'link' => __('Add the first one'))));

            $admin->display('manage_category',
                            array('categorize' => $list->paginated,
                                  'listing' => $listing,
                                  'sort' => $sort,
                                  'column_headers' => $headers,
                                  'columns' => 5 + substr_count($headers, '<th')));
        }

        public function admin_add_category($admin) {
            if (!Visitor::current()->group->can('manage_categorize'))
                show_403(__("Access Denied"), __('You do not have sufficient privileges to manage categories.', 'categorize'));

            if (isset($_POST['add']) and !valid_key($_POST))
                show_403(__('Access Denied'), __('Invalid security key.'));

            $fields = array();

            # deal with a good submission
            if (isset($_POST['add']))
                if (empty($_POST['name'])) {
                    Flash::warning(__('Please enter a name for the category.', 'categorize'));
                    $fields['categorize'] = array('name' => '',
                                                  'clean' => is_string($_POST['clean'] ?? null) ? $_POST['clean'] : '',
                                                  'show_on_home' => isset($_POST['show_on_home']));
                } elseif (Category::addCategory($_POST))
                    Flash::notice(__('Category added.', 'categorize'), '/admin/?action=manage_category');
                else {
                    Flash::warning(__('A category with that URL already exists.', 'categorize'));
                    $fields['categorize'] = array('name' => $_POST['name'],
                                                  'clean' => @$_POST['clean'],
                                                  'show_on_home' => isset($_POST['show_on_home']));
                }

            $admin->display('add_category', $fields);
            # we land here when we aren't posting
        }

        public function admin_edit_category($admin) {
            if (!Visitor::current()->group->can("manage_categorize"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to manage categories.", "categorize"));

            if (empty($_REQUEST['id']))
                error(__('No ID Specified'), __('An ID is required to edit a category.', 'categorize'), array(), 400);

            if (isset($_POST['update']) and !valid_key($_POST))
                show_403(__('Access Denied'), __('Invalid security key.'));

            if (isset($_POST['update']))
                if (empty($_POST['name'])) {
                    Flash::warning(__('Please enter a name for the category.', 'categorize'));
                    $fields['categorize'] = array('id' => (int) $_POST['id'],
                                                  'name' => '',
                                                  'clean' => is_string($_POST['clean'] ?? null) ? $_POST['clean'] : '',
                                                  'show_on_home' => isset($_POST['show_on_home']));
                } elseif (Category::updateCategory($_POST))
                    Flash::notice(__('Category updated.', 'categorize'), '/admin/?action=manage_category');
                else {
                    Flash::warning(__('A category with that URL already exists.', 'categorize'));
                    $fields['categorize'] = array('id' => (int) $_POST['id'],
                                                  'name' => $_POST['name'],
                                                  'clean' => @$_POST['clean'],
                                                  'show_on_home' => isset($_POST['show_on_home']));
                }
            else
                $fields["categorize"] = Category::getCategory($_REQUEST['id']);

            $admin->display("edit_category", $fields, "Edit category");
        }

        public function admin_delete_category($admin) {
            $category = self::category_to_delete($_GET['id'] ?? null);
            $count = SQL::current()->count('post_attributes', array('name' => 'category_id', 'value' => (string) $category->id));

            $admin->display('delete_category',
                            array('category' => $category,
                                  'posts' => $count ? sprintf(_p('%d post will have no category.', '%d posts will have no category.', $count, 'categorize'), $count) : ''));
        }

        public function admin_destroy_category() {
            if (($_POST['destroy'] ?? '') == 'bollocks')
                redirect('/admin/?action=manage_category');

            if (!valid_key($_POST))
                show_403(__('Access Denied'), __('Invalid security key.'));

            Category::deleteCategory(self::category_to_delete($_POST['id'] ?? null)->id);
            Flash::notice(__("Category deleted.", "categorize"), "/admin/?action=manage_category");
        }

        private static function category_to_delete($id) {
            if (!Visitor::current()->group->can('manage_categorize'))
                show_403(__('Access Denied'), __('You do not have sufficient privileges to manage categories.', 'categorize'));

            if (empty($id))
                error(__('No ID Specified'), __('An ID is required to delete a category.', 'categorize'), array(), 400);

            $category = is_numeric($id) ? Category::getCategory((int) $id) : false;
            if (!$category)
                Flash::warning(__('Category not found.', 'categorize'), '/admin/?action=manage_category');

            return $category;
        }

        /* Import Hooks */

        public function import_wordpress_post($item, $post) {
            if (!isset($item->category)) return;

            $categories = array();
            foreach ($item->category as $category)
                if (!empty($category) and isset($category->attributes()->domain) and (substr_count($category->attributes()->domain, "category") > 0) and isset($category->attributes()->nicename))
                    $categories[strip_tags(trim($category))] = (string) $category->attributes()->nicename;

            if (!empty($categories)) {
                foreach($categories as $catname => $catclean) {

                    if ($catname === 'Uncategorized') {
                        // do not use the uncategorized category, just let it empty
                        break;
                    }

                    $category = Category::getCategoryIDbyName($catname);

                    if (!$category || !isset($category->id)) {

                        // add new category to store

                        if (!preg_match('/^[a-z0-9_%-]+$/iD', $catclean))
                            $catclean = sanitize($catclean);

                        SQL::current()->insert(
                                            "categorize",
                                            array(
                                                "name" => ":name",
                                                "clean" => ":clean",
                                                "show_on_home" => ":show_on_home"
                                            ),
                                            array(
                                                ":name" => $catname,
                                                ":clean" => $catclean,
                                                ":show_on_home" => 1
                                            )
                                        );

                        $category = Category::getCategoryIDbyName($catname);
                    }

                    if ($category && isset($category->id)) {
                        SQL::current()->insert(
                                            "post_attributes",
                                            array(
                                                "name" => "category_id",
                                                "value" => $category->id,
                                                "post_id" => $post->id
                                            )
                                        );
                        // only use first category, chyrp cat module only allows one
                        break;
                    }
                }
            }
        }
    }
