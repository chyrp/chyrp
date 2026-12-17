<?php
    require_once 'model.ContactMessage.php';
    require_once 'ContactForm.php';

    class Contact extends Modules {
        # Array: $defaults
        # The module's settings.
        private static $defaults = array('contact_email' => '',
                                         'contact_limit' => 5,
                                         'contact_keep_days' => 180);

        # Boolean: $linked
        # Has the theme shown the link to the form?
        private static $linked = false;

        public function __init() {
            ContactForm::$key = hash_hmac('sha256', 'contact', Config::current()->secure_hashkey);
        }

        static function __install() {
            SQL::current()->query('CREATE TABLE IF NOT EXISTS __contact_messages (
                                       id INTEGER PRIMARY KEY AUTO_INCREMENT,
                                       form VARCHAR(50) DEFAULT \'contact\',
                                       name VARCHAR(100) DEFAULT \'\',
                                       email VARCHAR(254) DEFAULT \'\',
                                       message LONGTEXT,
                                       fields LONGTEXT,
                                       page TEXT,
                                       user_id INTEGER DEFAULT 0,
                                       sender VARCHAR(64) DEFAULT \'\',
                                       emailed INTEGER DEFAULT 0,
                                       seen INTEGER DEFAULT 0,
                                       created_at DATETIME DEFAULT NULL
                                   ) DEFAULT CHARSET=utf8');
            require_once INCLUDES_DIR.'/helpers/schema.php';
            add_index('contact_messages', 'contact_messages_created_at', 'created_at');

            $config = Config::current();
            foreach (self::$defaults as $setting => $value)
                if (!isset($config->$setting))
                    $config->set($setting, $value);

            $sql = SQL::current();
            if ($sql->count('permissions', array('id' => 'manage_messages', 'group_id' => 0)))
                return;

            Group::add_permission('manage_messages', 'Manage Messages');

            foreach ($sql->select('permissions', 'group_id', array('id' => 'change_settings', 'group_id not' => 0))->fetchAll() as $row)
                if (!$sql->count('permissions', array('id' => 'manage_messages', 'group_id' => $row['group_id'])))
                    $sql->insert('permissions', array('id' => 'manage_messages', 'name' => 'Manage Messages', 'group_id' => $row['group_id']));
        }

        static function __uninstall($confirm) {
            if (!$confirm)
                return;

            SQL::current()->query('DROP TABLE __contact_messages');

            foreach (array_keys(self::$defaults) as $setting)
                Config::current()->remove($setting);

            Group::remove_permission('manage_messages');

            if (is_file(INCLUDES_DIR.'/caches/contact_expired'))
                @unlink(INCLUDES_DIR.'/caches/contact_expired');
        }

        static function runtime() {
            $file = INCLUDES_DIR.'/caches/contact_expired';
            if ((!is_file($file) or filemtime($file) < time() - 86400) and @touch($file))
                ContactMessage::expire();
        }

        /**
         * Function: link
         * Prints a link to a contact form.
         *
         * Parameters:
         *     $name - The form's name.
         */
        private static function link($name) {
            $form = ContactForm::get($name);
            if (!isset($form))
                return;

            echo '<a class="contact_link" href="'.fix($form->url(), true).'"'.
                 (ContactForm::captcha() ? '' : ' data-contact="'.fix(Config::current()->url.'/?action=contact&form='.$form->name.'&dialog=1', true).'"').
                 '>'.fix($form->title).'</a>';
        }

        static function contact_link($name = 'contact') {
            if ($name == 'contact')
                self::$linked = true;

            self::link($name);
        }

        static function end_content() {
            if (self::$linked)
                return;

            self::$linked = true;
            echo '<p class="contact_fallback">';
            self::link('contact');
            echo '</p>'."\n";
        }

        static function scripts($scripts) {
            $scripts[] = Config::current()->chyrp_url.'/modules/contact/contact.js';
            return $scripts;
        }

        static function stylesheets($styles) {
            $styles[] = Config::current()->chyrp_url.'/modules/contact/style.css';
            return $styles;
        }

        /**
         * Function: own_page
         * Returns the site's own page with the address "contact", if there is one that the visitor can view.
         */
        private static function own_page() {
            $page = new Page(array('url' => 'contact'), array('filter' => false));
            return (!$page->no_results and ($page->public or Visitor::current()->group->can('view_page'))) ? $page : null ;
        }

        /**
         * Function: uncached
         * Keeps a page with a form out of every cache.
         */
        private static function uncached() {
            header('Cache-Control: no-store');
            if (isset(Modules::$instances['cacher']))
                Modules::$instances['cacher']->cancelled = true;
        }

        static function main_context($context) {
            if (!isset($context['page']) or
                !($context['page'] instanceof Page) or
                $context['page'] instanceof ContactPage or
                $context['page']->url !== 'contact' or
                !in_array(Route::current()->action, array('page', 'contact')))
                return $context;

            self::uncached();
            $context['contact_form'] = self::current_form()->html();
            $context['page']->body.= "\n".$context['contact_form'];
            return $context;
        }

        /**
         * Function: current_form
         * Returns the form that this request is about.
         */
        private static function current_form() {
            static $form = null;
            if (isset($form))
                return $form;

            $name = isset($_POST['form']) ? $_POST['form'] : (isset($_GET['form']) ? $_GET['form'] : 'contact') ;
            $form = ContactForm::get($name);
            if (!isset($form))
                show_404();

            $visitor = Visitor::current();
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $referer = ContactForm::local(isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '');
                if ($referer !== $form->url() and !preg_match('/[?&]action=contact(&|$)/', $referer))
                    $form->page = $referer;

                if (logged_in()) {
                    if (isset($form->fields['name']))
                        $form->values['name'] = ContactForm::text(unfix(oneof($visitor->full_name, $visitor->login)));
                    if (isset($form->fields['email']))
                        $form->values['email'] = ContactForm::text((string) $visitor->email);
                }
            }

            return $form;
        }

        static function main_contact($main) {
            $route = Route::current();
            if ($route->arg[0] === 'contact' and (count($route->arg) > 1 or ContactForm::taken()))
                return false;

            $form = self::current_form();
            $posted = ($_SERVER['REQUEST_METHOD'] === 'POST');
            $dialog = !empty($posted ? @$_POST['dialog'] : @$_GET['dialog']);
            $sent = ($posted and $form->read($_POST));

            self::uncached();

            if ($sent)
                $form->send();
            elseif ($posted)
                header($_SERVER['SERVER_PROTOCOL'].' 422 Unprocessable Content');

            if ($dialog) {
                header('X-Robots-Tag: noindex');
                exit($form->html(true, $sent));
            }

            if ($sent)
                Flash::notice(__('Thank you. Your message has been sent.', 'contact'), $form->url());

            $main->feed = false;
            if ($form->name == 'contact' and self::own_page()) {
                $_GET['url'] = 'contact';
                $main->page();
                return true;
            }

            $page = new ContactPage($form);
            $main->display(array('pages/contact', 'pages/page'), array('page' => $page, 'contact_form' => $page->body), $form->title);
            return true;
        }

        static function delete_user_form($user = null) {
            if (!($user instanceof User))
                return;

            $count = SQL::current()->count('contact_messages', array('user_id' => $user->id));
            if (!$count)
                return;
?>
                    <div class="field choice">
                        <span class="label"><?php echo __('Messages', 'contact'); ?></span>
                        <p><?php echo sprintf(_p('%d message was sent with the contact form while logged in to this account.', '%d messages were sent with the contact form while logged in to this account.', $count, 'contact'), $count).' '.__('Messages that were sent without logging in aren\'t included.', 'contact'); ?></p>
                        <div><label for="contact_messages_delete"><input type="radio" name="contact_messages" value="delete" id="contact_messages_delete" checked="checked" /> <?php echo __('Delete these messages.', 'contact'); ?></label></div>
                        <div><label for="contact_messages_keep"><input type="radio" name="contact_messages" value="keep" id="contact_messages_keep" /> <?php echo __('Keep them, without the account.', 'contact'); ?></label></div>
                    </div>
<?php
        }

        static function delete_user($user) {
            $sql = SQL::current();
            if (ADMIN and Route::current()->action == 'destroy_user' and @$_POST['contact_messages'] === 'delete')
                foreach ($sql->select('contact_messages', 'id', array('user_id' => $user->id))->fetchAll() as $row)
                    ContactMessage::delete($row['id']);

            $sql->update('contact_messages', array('user_id' => $user->id), array('user_id' => 0));
        }

        static function admin_head() {
            echo '        <link rel="stylesheet" href="'.asset_url(Config::current()->chyrp_url.'/modules/contact/admin.css').'" type="text/css" media="screen" />'."\n";
        }

        static function manage_nav_show($possibilities) {
            $possibilities[] = Visitor::current()->group->can('manage_messages');
            return $possibilities;
        }

        static function manage_nav($navs) {
            if (!Visitor::current()->group->can('manage_messages'))
                return $navs;

            $new = SQL::current()->count('contact_messages', array('seen' => 0));
            $navs['manage_messages'] = array('title' => $new ? _f('Messages (%d new)', array($new), 'contact') : __('Messages', 'contact'),
                                             'selected' => array('view_message', 'delete_message'));
            return $navs;
        }

        static function manage_pages($pages) {
            $pages[] = 'view_message';
            return $pages;
        }

        static function manage_nav_pages($pages) {
            array_push($pages, 'manage_messages', 'view_message', 'delete_message');
            return $pages;
        }

        static function settings_nav($navs) {
            if (Visitor::current()->group->can('change_settings'))
                $navs['contact_settings'] = array('title' => __('Contact', 'contact'));

            return $navs;
        }

        /**
         * Function: check_manager
         * Stops people who can't read and delete messages.
         */
        private static function check_manager() {
            if (!Visitor::current()->group->can('manage_messages'))
                show_403(__('Access Denied'), __('You do not have sufficient privileges to manage messages.', 'contact'));
        }

        /**
         * Function: kept
         * Returns what the admin says about how long messages are kept.
         */
        private static function kept() {
            $days = (int) Config::current()->contact_keep_days;
            return (($days > 0) ?
                        sprintf(_p('Messages are deleted here after %d day.', 'Messages are deleted here after %d days.', $days, 'contact'), $days) :
                        __('Messages are kept here until you delete them.', 'contact')).
                   ' '.__('They\'re also in the mailbox they were e-mailed to, and Chyrp can\'t delete those copies.', 'contact');
        }

        /**
         * Function: columns
         * Returns how many columns the list of messages has, with those that other modules add.
         */
        private static function columns() {
            ob_start();
            $return = Trigger::current()->call('manage_messages_column_header');
            preg_match_all('/<th\b([^>]*)>/i', ob_get_clean().(is_string($return) ? $return : ''), $headers);

            $columns = 5;
            foreach ($headers[1] as $attributes)
                $columns+= preg_match('/\bcolspan\s*=\s*["\']?([0-9]+)/i', $attributes, $span) ? max(1, (int) $span[1]) : 1 ;

            return $columns;
        }

        static function admin_manage_messages($admin) {
            self::check_manager();
            ContactMessage::expire();

            $query = (isset($_GET['query']) and is_string($_GET['query'])) ? $_GET['query'] : '' ;
            list($where, $params) = keywords($query, '(name LIKE :query OR email LIKE :query OR message LIKE :query OR fields LIKE :query)', 'contact_messages');

            $admin->display('manage_messages',
                            array('messages' => new Paginator(ContactMessage::find(array('placeholders' => true,
                                                                                         'where'        => $where,
                                                                                         'params'       => $params,
                                                                                         'order'        => 'id DESC')), 25),
                                  'columns' => self::columns(),
                                  'kept' => self::kept()),
                            __('Messages', 'contact'));
        }

        static function admin_view_message($admin) {
            self::check_manager();

            $message = new ContactMessage((isset($_GET['id']) and is_string($_GET['id']) and ctype_digit($_GET['id'])) ? $_GET['id'] : 0);
            if ($message->no_results)
                Flash::warning(__('This message doesn\'t exist. It may have been deleted.', 'contact'), '/admin/?action=manage_messages');

            if (!$message->seen)
                $message->mark('seen');

            $user = $message->user_id ? new User($message->user_id) : null ;
            $admin->display('view_message',
                            array('message' => $message,
                                  'user' => ($user and !$user->no_results) ? $user : null,
                                  'kept' => self::kept()),
                            __('Message', 'contact'));
        }

        /**
         * Function: selected
         * Returns the messages whose IDs are in a request.
         */
        private static function selected($request) {
            $ids = fallback($request['id'], array());
            $ids = array_filter(is_array($ids) ? $ids : array($ids), function ($id) { return is_string($id) and ctype_digit($id); });

            return $ids ? ContactMessage::find(array('where' => array('id' => array_values(array_unique($ids))))) : array() ;
        }

        static function admin_delete_message($admin) {
            self::check_manager();

            $messages = self::selected($_GET);
            if (!$messages)
                Flash::warning(__('Choose at least one message to delete.', 'contact'), '/admin/?action=manage_messages');

            $admin->display('delete_message', array('messages' => $messages), __('Delete Messages', 'contact'));
        }

        static function admin_destroy_message() {
            self::check_manager();

            if (!valid_key($_POST))
                show_403(__('Access Denied'), __('Invalid security key.'));

            if (@$_POST['destroy'] == 'bollocks')
                redirect('/admin/?action=manage_messages');

            $count = 0;
            foreach (self::selected($_POST) as $message)
                $count+= (int) ContactMessage::delete($message->id);

            Flash::notice(sprintf(_p('%d message deleted.', '%d messages deleted.', $count, 'contact'), $count), '/admin/?action=manage_messages');
        }

        static function admin_contact_settings($admin) {
            if (!Visitor::current()->group->can('change_settings'))
                show_403(__('Access Denied'), __('You do not have sufficient privileges to change settings.'));

            if (empty($_POST))
                return $admin->display('contact_settings', array('kept' => self::kept()), __('Contact Settings', 'contact'));

            if (!valid_key($_POST))
                show_403(__('Access Denied'), __('Invalid security key.'));

            $email = trim((string) @$_POST['contact_email']);
            if ($email !== '' and !ContactForm::address($email))
                Flash::warning(__('Enter one e-mail address such as name@example.com, or leave it empty.', 'contact'), '/admin/?action=contact_settings');

            foreach (array('contact_limit', 'contact_keep_days') as $setting)
                if (!isset($_POST[$setting]) or !is_string($_POST[$setting]) or !preg_match('/^[0-9]{1,5}$/', trim($_POST[$setting])))
                    Flash::warning(__('The number of messages and the number of days must be whole numbers, zero or more.', 'contact'),
                                   '/admin/?action=contact_settings');

            $config = Config::current();
            $set = array($config->set('contact_email', $email),
                         $config->set('contact_limit', (int) $_POST['contact_limit']),
                         $config->set('contact_keep_days', (int) $_POST['contact_keep_days']));

            if (!in_array(false, $set))
                Flash::notice(__('Settings updated.'), '/admin/?action=contact_settings');
        }
    }
