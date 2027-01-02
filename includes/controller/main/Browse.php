<?php
    /**
     * Class: MainBrowse
     * The posts, pages and lists that visitors browse, for <MainController>.
     */
    class MainBrowse {
        # Variable: $main
        # The <MainController> that shows the pages.
        private $main;

        /**
         * Function: __construct
         * Keeps the controller.
         *
         * Parameters:
         *     $main - The <MainController>.
         */
        public function __construct($main) {
            $this->main = $main;
        }

        /**
         * Function: index
         * Grabs the posts for the main page.
         */
        public function index() {
            $this->main->display('pages/index',
                           array("posts" => new Paginator(Post::find(array("placeholders" => true)),
                                                          $this->main->post_limit)));
        }

        /**
         * Function: archive
         * Grabs the posts for the Archive page when viewing a year or a month.
         */
        public function archive() {
            fallback($_GET['year']);
            fallback($_GET['month']);
            fallback($_GET['day']);

            if (isset($_GET['year']) and isset($_GET['month']) and isset($_GET['day']))
                $posts = new Paginator(Post::find(array("placeholders" => true,
                                                        "where" => array("YEAR(created_at)" => $_GET['year'],
                                                                         "MONTH(created_at)" => $_GET['month'],
                                                                         "DAY(created_at)" => $_GET['day'],
                                                                         "status" => "public"))),
                                       $this->main->post_limit);
            elseif (isset($_GET['year']) and isset($_GET['month']))
                $posts = new Paginator(Post::find(array("placeholders" => true,
                                                        "where" => array("YEAR(created_at)" => $_GET['year'],
                                                                         "MONTH(created_at)" => $_GET['month'],
                                                                         "status" => "public"))),
                                       $this->main->post_limit);

            $sql = SQL::current();

            if (empty($_GET['year']) or empty($_GET['month'])) {
                if (!empty($_GET['year']))
                    $timestamps = $sql->select("posts",
                                               array('YEAR(created_at) AS year',
                                                     'MONTH(created_at) AS month',
                                                     'MAX(created_at) AS created_at'),
                                               array("YEAR(created_at)" => $_GET['year'], "status" => "public"),
                                               array('YEAR(created_at) DESC', 'MONTH(created_at) DESC'),
                                               array(),
                                               null,
                                               null,
                                               array("YEAR(created_at)", "MONTH(created_at)"));
                else
                    $timestamps = $sql->select("posts",
                                               array('YEAR(created_at) AS year',
                                                     'MONTH(created_at) AS month',
                                                     'MAX(created_at) AS created_at'),
                                               array("status" => "public"),
                                               array('YEAR(created_at) DESC', 'MONTH(created_at) DESC'),
                                               array(),
                                               null,
                                               null,
                                               array("YEAR(created_at)", "MONTH(created_at)"));

                $archives = array();
                $archive_hierarchy = array();
                while ($time = $timestamps->fetchObject()) {
                    $year = mktime(0, 0, 0, 1, 0, $time->year);
                    $month = mktime(0, 0, 0, $time->month + 1, 0, $time->year);

                    $posts = Post::find(array("where" => array("YEAR(created_at)" => when("Y", $time->created_at),
                                                               "MONTH(created_at)" => when("m", $time->created_at),
                                                               "status" => "public")));

                    $archives[$month] = array("posts" => $posts,
                                              "year" => $time->year,
                                              'month' => strftime_format('%B', $month),
                                              "timestamp" => $month,
                                              "url" => url("archive/".when("Y/m/", $time->created_at)));

                    $archive_hierarchy[$year][$month] = $posts;
                }

                $this->main->display('pages/archive',
                               array("archives" => $archives,
                                     "archive_hierarchy" => $archive_hierarchy),
                               __("Archive"));
            } else {
                if (!is_numeric($_GET['year']) or !is_numeric($_GET['month']))
                    error(__('Error'), __('Please enter a valid year and month.'), array(), 400);

                $timestamp = mktime(0, 0, 0, $_GET['month'], oneof(@$_GET['day'], 1), $_GET['year']);
                $depth = isset($_GET['day']) ? "day" : (isset($_GET['month']) ? "month" : (isset($_GET['year']) ? "year" : ""));

                $this->main->display('pages/archive',
                               array("posts" => $posts,
                                     "archive" => array("year" => $_GET['year'],
                                                        'month' => strftime_format('%B', $timestamp),
                                                        'day' => strftime_format('%d', $timestamp),
                                                        "timestamp" => $timestamp,
                                                        "depth" => $depth)),
                               _f('Archive of %s', array(strftime_format('%B %Y', $timestamp))));
            }
        }

        /**
         * Function: search
         * Grabs the posts for a search query.
         */
        public function search() {
            fallback($_GET['query'], "");
            $config = Config::current();
            $_GET['query'] = is_string($_GET['query']) ? strip_tags($_GET['query']) : '' ;

            if ($config->clean_urls and
                substr_count($_SERVER['REQUEST_URI'], "?") and
                !substr_count($_SERVER['REQUEST_URI'], '%2F') and # Searches with / and clean URLs = server 404
                !in_array($_GET['query'], array('.', '..')))
                redirect("search/".urlencode($_GET['query'])."/");

            if (empty($_GET['query']))
                Flash::warning(__("Please enter a search term."));

            list($where, $params) = keywords($_GET['query'], "post_attributes.value LIKE :query OR url LIKE :query", "posts");

            $results = Post::find(array("placeholders" => true,
                                        "where" => $where,
                                        "params" => $params));

            $ids = array();
            foreach ($results[0] as $result)
                $ids[] = $result["id"];

            if (!empty($ids))
                $posts = new Paginator(Post::find(array("placeholders" => true,
                                                        "where" => array("id" => $ids))),
                                       $this->main->post_limit);
            else
                $posts = new Paginator(array());

            $this->main->display(array('pages/search', 'pages/index'),
                           array("posts" => $posts,
                                 "search" => $_GET['query']),
                           fix(_f("Search results for \"%s\"", array($_GET['query']))));
        }

        /**
         * Function: drafts
         * Grabs the posts for viewing the Drafts lists.
         */
        public function drafts() {
            $visitor = Visitor::current();

            if (!$visitor->group->can("view_own_draft", "view_draft"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to view drafts."));

            $posts = new Paginator(Post::find(array("placeholders" => true,
                                                    "where" => array("status" => "draft",
                                                                     'user_id' => $visitor->id,
                                                                     Post::visible(true)))),
                                   $this->main->post_limit);

            $this->main->display(array('pages/drafts', 'pages/index'),
                           array("posts" => $posts),
                           __("Drafts"));
        }

        /**
         * Function: view
         * Views a post.
         *
         * Parameters:
         *     $attrs - The values of the attributes in the post URL setting, by name.
         *              If not specified, the post is found by @$_GET['url']@.
         *     $rest - What follows the post's URL in the request.
         *     $add_slash - Redirect to the address with a slash at its end?
         */
        public function view($attrs = null, $rest = '', $add_slash = false) {
            if (isset($attrs))
                $post = Post::from_url($attrs, array("drafts" => true));
            else
                $post = new Post(array("url" => @$_GET['url']), array("drafts" => true));

            if ($post->no_results)
                return false;

            if ($add_slash) {
                if (!in_array($_SERVER['REQUEST_METHOD'], array('GET', 'HEAD')))
                    return false;

                $route = Route::current();
                $url = Config::current()->url.'/'.trim($route->request, '/').'/'.($route->query === '' ? '' : '?'.$route->query);
                http_response_code(301);
                redirect(str_replace('&', '&amp;', $url));
            }

            $parts = trim($rest, '/');
            if ($parts !== '' and !preg_match('/^(?:(?:[^_\/]+_)?page\/[^\/]+\/)*(?:feed\/(?:[^\/]+\/)?)?$/', $parts.'/'))
                return false;

            if (oneof(@$attrs['url'], @$attrs['clean']) == 'feed' and !preg_match('/^\/?feed(\/|$)/', $rest))
                $this->main->feed = false;

            if (!$post->theme_exists())
                error(__("Error"), __("The feather theme file for this post does not exist. The post cannot be displayed."));

            if ($post->status == "draft")
                Flash::message(__("This post is a draft."));

            if ($post->status == "scheduled")
                Flash::message(_f("This post is scheduled to be published ".relative_time($post->created_at)));

            if ($post->groups() and !substr_count($post->status, "{".Visitor::current()->group->id."}"))
                Flash::message(_f("This post is only visible by the following groups: %s.", $post->groups()));

            $this->main->display(array('pages/view', 'pages/index'),
                           array("post" => $post, "posts" => array($post)),
                           $post->title());
        }

        /**
         * Function: page
         * Handles page viewing.
         *
         * Parameters:
         *     $urls - The unique URLs of the page's parents and of the page itself, in order.
         *             If not specified, the page is found by @$_GET['url']@.
         */
        public function page($urls = null) {
            if (isset($urls)) { # Viewing with clean URLs, e.g. /parent/child/child-of-child/
                $valids = Page::find(array("where" => array("url" => $urls)));

                if (count($valids) == count($urls)) { # Make sure all page slugs are valid.
                    foreach ($valids as $page)
                        if ($page->url == end($urls)) # Loop until we reach the last one.
                            break;
                } else
                    return false; # A "link in the chain" is broken
            } else
                $page = new Page(array('url' => @$_GET['url']));

            if ($page->no_results)
                return false; # Page not found; the 404 handling is handled externally.

            $visitor = Visitor::current();

            if (!$page->public and !$visitor->group->can("view_page"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to view this page."));

            $templates = array('pages/page');
            if (preg_match('/^[^\/\\\\\0]+$/', $page->url))
                $templates[] = 'pages/'.$page->url;

            $this->main->display($templates, array('page' => $page), $page->title);
        }

        /**
         * Function: author
         * Handles author viewing.
         */
        public function author() {
            $login = (isset($_GET['login']) and is_string($_GET['login'])) ? $_GET['login'] : '' ;
            $author = User::named($login);

            if (!$author or !$author->approved)
                Flash::notice(_f("We're sorry, but there was no <strong>\"%s\"</strong> author found.", strip_tags($login)), '/');

            $posts = new Paginator(Post::find(array('placeholders' => true,
                                                    'where' => array('user_id' => $author->id))),
                                   $this->main->post_limit);

            $this->main->display(array('pages/author'),
                                 array('author' => $author, 'posts' => $posts),
                                 oneof($author->full_name, $author->login));
        }

        /**
         * Function: id
         * Views a post by its static ID.
         */
        public function id() {
            $post = new Post($_GET['id'] ?? 0);

            if ($post->no_results)
                show_404();

            redirect($post->url());
        }

        /**
         * Function: random
         * Redirects to a random post of @$_GET['feather']@ (text by default) that the visitor can view.
         */
        public function random() {
            $feather = is_string($_GET['feather'] ?? null) ? preg_replace('/[^a-z0-9_]/i', '', $_GET['feather']) : '' ;

            if ($feather === '')
                $feather = 'text';

            $sql = SQL::current();
            $where = array('posts.feather' => $feather, Post::feathers(), Post::visible());
            $count = (int) $sql->count('posts', $where);

            if ($count < 1)
                show_404();

            $id = $sql->select('posts', 'posts.id', $where, array('posts.id ASC'), array(), 1, random_int(0, $count - 1))->fetchColumn();

            $post = new Post((int) $id);

            if ($post->no_results)
                show_404();

            redirect($post->url());
        }
    }
