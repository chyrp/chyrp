<?php
    class Submission extends Modules {

        static function __install() {
            Group::add_permission('submit_article', 'Submit Articles');
            Route::current()->add("submit/", "submit");
        }
    
        static function __uninstall($confirm) {
            Route::current()->remove("submit/");

            if ($confirm)
                Group::remove_permission('submit_article');
        }
    
        public function parse_urls($urls) {
            $urls["/\/submit\//"] = "/?action=submit";
            return $urls;
        }

        /**
         * Function: route_submit
         * Submits a post to the blog owner.
         */
        public function route_submit() {
            if (!Visitor::current()->group->can("submit_article"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to submit articles."));

            if (!isset(Feathers::$instances['text']))
                error(__('Text Not Enabled', 'submission'), __('Posts can\'t be submitted while the Text feather isn\'t enabled.', 'submission'), array(), 400);

            if (!empty($_POST)) {
                if (!valid_key($_POST))
                    show_403(__('Access Denied'), __('Invalid security key.'));

                $fields = array();
                foreach (array('title', 'body', 'name', 'email') as $field)
                    $fields[$field] = (isset($_POST[$field]) and is_string($_POST[$field])) ? trim($_POST[$field]) : '';

                if ($fields['body'] === '')
                    Flash::warning(__('Post body can\'t be empty!', 'submission'), '/');

                if (empty($_POST['confirm_tos']))
                    Flash::warning(__('You have to accept the Terms of Submission.', 'submission'), '/');

                $this->add_draft($fields);

                Flash::notice(__('Thank you for your submission.', 'submission'), '/');
            }

            if (Theme::current()->file_exists("forms/post/submit"))
                MainController::current()->display('forms/post/submit', array('feather' => Feathers::$instances['text']), __('Submit a Text Post'));
            else
                require "pages/submit.php";
        }

        /**
         * Function: add_draft
         * Saves a submission as a draft Text post. Nothing else in the request is used:
         * Post::add() and the modules it calls would take a post's options from $_POST.
         *
         * Parameters:
         *     $fields - The submission's title and body, and the sender's name and e-mail address.
         */
        private function add_draft($fields) {
            $_POST = array();

            $title = harmless_html($fields['title']);
            $body = harmless_html($fields['body']."\n\n\n".fix($fields['name'], true)."\n".fix($fields['email'], true)."\n");
            $now = datetime();

            return Post::add(array('title' => $title, 'body' => $body),
                             sanitize(html_entity_decode($title, ENT_QUOTES, 'utf-8')),
                             null,
                             'text',
                             Visitor::current()->id,
                             false,
                             'draft',
                             $now,
                             $now);
        }
    }
