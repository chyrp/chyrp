<?php
    class EmailBlog extends Modules {
        public function __init() {
            $config = Config::current();
            $username = $config->emailblog_address;
            $password = $config->emailblog_pass;

            # this isn't working well on localhost
            # run on every page load - not very efficient, but it works
            if ($username != "example@gmail.com" && $password != "password")
                $this->addAlias("runtime", "getMail");
        }

        static function __install() {
                $config = Config::current();
                $defaults = array('emailblog_server' => 'imap.gmail.com:993/ssl/novalidate-cert',
                                  'emailblog_address' => 'example@gmail.com',
                                  'emailblog_pass' => 'password',
                                  'emailblog_subjpass' => 'BlogPost',
                                  'emailblog_mail_checked' => time(),
                                  'emailblog_minutes' => 60,
                                  'emailblog_drafts' => true);

                foreach ($defaults as $setting => $value)
                    if (!isset($config->$setting))
                        $config->set($setting, $value);
            }

        static function __uninstall($confirm) {
            if (!$confirm)
                return;

            $config = Config::current();
            $config->remove("emailblog_address");
            $config->remove("emailblog_pass");
            $config->remove("emailblog_subjpass");
            $config->remove("emailblog_mail_checked");
            $config->remove("emailblog_minutes");
            $config->remove('emailblog_drafts');
            $config->remove("emailblog_server");
        }

        static function admin_emailblog_settings($admin) {
            if (!Visitor::current()->group->can("change_settings"))
                show_403(__("Access Denied"), __("You do not have sufficient privileges to change settings."));
    
            if (empty($_POST))
                return $admin->display('emailblog_settings', array('emailblog_drafts' => self::saves_drafts()));
    
            if (!valid_key($_POST))
                show_403(__("Access Denied"), __("Invalid security key."));
    
            $config = Config::current();
            $set = array($config->set("emailblog_address", $_POST['email']),
                         $config->set('emailblog_minutes', form_number($_POST['minutes'])),
                         $config->set("emailblog_subjpass", $_POST['subjpass']),
                         $config->set("emailblog_server", $_POST['server']));

            if (!empty($_POST['pass']))
                $set[] = $config->set('emailblog_pass', $_POST['pass']);

            if (isset($_POST['drafts']))
                $set[] = $config->set('emailblog_drafts', !empty($_POST['drafts']));

            if (!in_array(false, $set))
                Flash::notice(__("Settings updated."), "/admin/?action=emailblog_settings");
        }

        private static function saves_drafts() {
            $config = Config::current();

            return (!isset($config->emailblog_drafts) or $config->emailblog_drafts);
        }

        /**
         * Function: remove_password
         * Takes the subject password out of a subject, in any letter case, as mail servers search for it.
         *
         * Parameters:
         *     $subject - The decoded subject.
         *     $password - The subject password.
         */
        private static function remove_password($subject, $password) {
            $subject = preg_replace('/\s+/', ' ', $subject);
            $password = trim(preg_replace('/\s+/', ' ', $password));

            if ($password == '')
                return trim($subject);

            $pattern = '/'.preg_quote($password, '/').'/i';
            if (preg_match('//u', $subject.$password))
                $pattern.= 'u';

            do {
                $subject = trim(preg_replace('/\s+/', ' ', preg_replace($pattern, ' ', $subject, -1, $count)));
            } while ($count);

            return $subject;
        }

        static function settings_nav($navs) {
            if (Visitor::current()->group->can("change_settings"))
                $navs["emailblog_settings"] = array("title" => __("EmailBlog", "emailblog"));
            return $navs;
        }

        /**
         * Function: getMail
         * Gets the messages with the subject password from the inbox, adds posts based on them and deletes them.
         */
        function getMail(){
            if (!empty($_POST))
                return;

            $config = Config::current();
            if (time() - (60 * $config->emailblog_minutes) >= $config->emailblog_mail_checked) {
                    $hostname = '{'.$config->emailblog_server.'}INBOX';
                    # this isn't working well on localhost
                    $username = $config->emailblog_address;
                    $password = $config->emailblog_pass;
                    $subjpass = $config->emailblog_subjpass;
                    $inbox = imap_open($hostname, $username, $password) or exit("Cannot connect to Gmail: " . imap_last_error());
                    $emails = imap_search($inbox, 'SUBJECT "'.$subjpass.'"');
                    if ($emails) {
                        $author = SQL::current()->select('users', 'id', null, 'id ASC', array(), 1)->fetchColumn();
                        rsort($emails);
                        foreach ($emails as $email_number) {
                            $message = imap_body($inbox, $email_number);
                            $overview = imap_headerinfo($inbox, $email_number);
                            imap_delete($inbox, $email_number);

                            $title = htmlspecialchars(self::remove_password(imap_utf8($overview->Subject), $subjpass));
                            $clean = sanitize($title);

                            # The subject of the email is used as the post title
                            # the content of the email is used as the body
                            # not sure about compatibility with images or audio feathers
                            Post::add(array("title" => $title, 
                                            'body' => harmless_html($message)),
                                      $clean,
                                      Post::check_url($clean),
                                      'text',
                                      $author,
                                      false,
                                      self::saves_drafts() ? 'draft' : 'public');
                        }
                    }
    
                    # close the connection
                    imap_close($inbox, CL_EXPUNGE);
                    $config->set("emailblog_mail_checked", time());
                }
        }
    }
