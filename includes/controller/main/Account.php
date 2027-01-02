<?php
    /**
     * Class: MainAccount
     * Registering, logging in and out, and the visitor's own account, for <MainController>.
     */
    class MainAccount {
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
         * Function: register
         * Process registration. If registration is disabled or if the user is already logged in, it will error.
         */
        public function register() {
            $config = Config::current();
            if (!$config->can_register)
                error(__('Registration Disabled'), __("I'm sorry, but this site is not allowing registration."), array(), 403);

            if (logged_in())
                error(__('Error'), __("You're already logged in."), array(), 403);

            if (!empty($_POST)) {
                if (empty($_POST['login']))
                    Flash::warning(__("Please enter a username for your account."));
                elseif (User::login_used($_POST['login']) or User::email_used($_POST['login']))
                    Flash::warning(__("That username is already in use."));

                if (empty($_POST['password1']))
                    Flash::warning(__("Password cannot be blank."));
                elseif ($_POST['password1'] != $_POST['password2'])
                    Flash::warning(__("Passwords do not match."));

                if (empty($_POST['email']))
                    Flash::warning(__("E-mail address cannot be blank."));
                elseif (!valid_email($_POST['email']))
                    Flash::warning(__("Invalid e-mail address."));
                elseif (User::email_used($_POST['email']))
                    Flash::warning(__('That e-mail address is already in use.'));

                if ($config->enable_recaptcha and !check_captcha())
                    Flash::warning(__("Incorrect captcha code. Please try again."));

                if (!Flash::exists("warning")) {
                    if ($config->email_activation) {
                        $token   = bin2hex(random_bytes(20));
                        $to      = $_POST['email'];
                        $subject = _f($config->name." Registration Pending");
                        $message = _f("Hello, %s.\n\nYou are receiving this message because you recently registered at %s\nTo complete your registration, go to %s",
                                      array(fix($_POST['login']),
                                            $config->chyrp_url,
                                            $config->chyrp_url.'/?action=validate&login='.urlencode($_POST['login']).'&token='.$token));
                        $headers = "From:".$config->email."\r\n" .
                                   "Reply-To:".$config->email. "\r\n" .
                                   "X-Mailer: PHP/".phpversion() ;

                        $user = User::add($_POST['login'], $_POST['password1'], $_POST['email'], '', '', '', null, false, $config->guest_group);
                        SQL::current()->update('users', array('id' => $user->id), array('token' => $token));
                        $sent = email($to, $subject, $message, $headers);

                        if ($sent)
                            Flash::notice(__("The email address you provided has been sent details to confirm registration."), "/");
                        else
                            Flash::notice(__("There was an error emailing the activation link to your email address."), "/");
                    } else {
                        $user = User::add($_POST['login'], $_POST['password1'], $_POST['email']);

                        Trigger::current()->call("user_registered", $user);

                        session_regenerate_id(true);
                        $_SESSION['user_id'] = $user->id;

                        Flash::notice(__("Registration successful."), "/");
                    }
                }
            }

            $this->main->display('forms/user/register', array(), __('Register'));
        }

        /**
         * Function: validate
         * Approves a user registration for a given email.
         */
        public function validate() {
            if (logged_in())
                error(__('Error'), __("You're already logged in."), array(), 403);

            if (empty($_GET['token']))
                error(__('Error'), __('No token found.'), array(), 400);

            $user = new User(array("login" => strip_tags($_GET['login'])));

            if ($user->no_results)
                Flash::warning(__("A user with that email doesn't seem to exist in our database."), "/");

            if ($user->approved)
                Flash::notice(__('Your account has already been activated.'), '/');

            if (empty($user->token) or strpos($user->token, 'reset-') === 0 or !hash_equals($user->token, (string) $_GET['token']))
                error(__('Error'), __('Invalid token.'), array(), 403);

            $config = Config::current();
            SQL::current()->update('users',
                                   array('id' => $user->id),
                                   array('approved' => true,
                                         'token' => null,
                                         'group_id' => ($user->group_id == $config->guest_group) ?
                                                           $config->default_group :
                                                           $user->group_id));

            Flash::notice(__('Your account is now active. Welcome aboard!'), '/?action=login');
        }

        /**
         * Function: login
         * Process logging in. If the username and password are incorrect or if the user is already logged in, it will error.
         */
        public function login() {
            if (logged_in())
                error(__('Error'), __("You're already logged in."), array(), 403);

            if (empty($_POST)) {
                $config = Config::current();
                $referer = (string) @$_SERVER['HTTP_REFERER'];
                $local = (url_is_under($referer, $config->url) or url_is_under($referer, $config->chyrp_url));

                foreach (array('login', 'logout', 'register', 'lost_password', 'reset_password') as $action)
                    if (strpos($referer, url($action, $this->main)) === 0)
                        $local = false;

                $at_login = (strpos($referer, url('login', $this->main)) === 0 or url_is_under($referer, $config->url.'/login'));

                if ($local and !$at_login)
                    $_SESSION['redirect_to'] = $referer;
                elseif (!$at_login)
                    unset($_SESSION['redirect_to']);
            }

            if (!empty($_POST)) {
                fallback($_POST['login']);
                fallback($_POST['password']);

                $trigger = Trigger::current();

                if ($trigger->exists("authenticate"))
                    return $trigger->call("authenticate");

                $user = User::check($_POST['login'], $_POST['password']);

                if (!$user)
                    Flash::warning(__('Incorrect username and/or password, please try again.'));
                elseif (!$user->approved)
                    Flash::warning(__("Your account isn't active yet."));

                if (!Flash::exists("warning")) {
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = $user->id;

                    if (!isset($redirect)) {
                        $redirect = oneof(@$_SESSION['redirect_to'], "/");
                        unset($_SESSION['redirect_to']);
                    }

                    Flash::notice(__("Logged in."), $redirect);
                }
            }

            $this->main->display('forms/user/login', array(), __('Log In'));
        }

        /**
         * Function: logout
         * Logs the current user out. If they are not logged in, it will error.
         */
        public function logout() {
            if (!logged_in())
                error(__('Error'), __("You aren't logged in."), array(), 403);

            session_destroy();

            session();

            Flash::notice(__("Logged out."), "/");
        }

        /**
         * Function: controls
         * Updates the current user when the form is submitted. Shows an error if they aren't logged in.
         */
        public function controls() {
            if (!logged_in())
                error(__('Error'), __('You must be logged in to access this area.'), array(), 403);

            if (!empty($_POST)) {
                $visitor = Visitor::current();

                if (!empty($_POST['new_password1']) and $_POST['new_password1'] != $_POST['new_password2'])
                    Flash::warning(__("Passwords do not match."));

                if (empty($_POST['email']))
                    Flash::warning(__("E-mail address cannot be blank."));
                elseif (!valid_email($_POST['email']))
                    Flash::warning(__("Invalid e-mail address."));
                elseif (User::email_used($_POST['email'], $visitor->id))
                    Flash::warning(__('That e-mail address is already in use.'));

                if (!Flash::exists("warning")) {
                    $password = (!empty($_POST['new_password1']) and $_POST['new_password1'] == $_POST['new_password2']) ?
                                    User::hashPassword($_POST['new_password1']) :
                                    $visitor->password ;

                    if (!empty($_FILES['avatar']['size']))
                        $avatar = upload($_FILES['avatar'], array('jpg', 'png', 'jpeg', 'gif'));
                    elseif (!empty($_POST['remove_avatar']))
                        $avatar = '';
                    else
                        $avatar = null;

                    $visitor->update($visitor->login,
                                     $password,
                                     $_POST['email'],
                                     $_POST['full_name'] ?? null,
                                     $_POST['bio'] ?? null,
                                     $_POST['website'] ?? null,
                                     $avatar,
                                     $visitor->approved,
                                     $visitor->group->id);

                    Flash::notice(__("Your profile has been updated."), "/");
                }
            }

            $this->main->display('forms/user/controls', array(), __('Controls'));
        }

        /**
         * Function: lost_password
         * E-mails a user a link that sends them a new password.
         */
        public function lost_password() {
            if (!empty($_POST)) {
                $user = User::identify((string) $_POST['login']);
                if (!$user or !$user->approved) {
                    Flash::warning(__("Invalid user specified."));
                    return $this->main->display('forms/user/lost_password', array(), __('Lost Password'));
                }

                $config = Config::current();
                $token = time().'-'.bin2hex(random_bytes(16));
                $sql = SQL::current();
                $sql->update('users', array('id' => $user->id), array('token' => User::reset_token_hash($token)));

                $sent = email($user->email,
                              __("Lost Password Request"),
                              _f("%s,\n\nWe have received a request for a new password for your account at %s.\n\nTo have a new password sent to you, go to %s\n\nThe link works once, for a day. If you didn't ask for a new password, ignore this e-mail; your password hasn't changed.",
                                 array($user->login,
                                       $config->name,
                                       $config->chyrp_url.'/?action=reset_password&login='.urlencode($user->login).'&token='.$token)),
                              'From:'.$config->email."\r\n".
                              'Reply-To:'.$config->email."\r\n".
                              'X-Mailer: PHP/'.phpversion());

                if ($sent) {
                    Flash::notice(__('An e-mail has been sent to your e-mail address with a link that sends you a new password.'));
                } else {
                    $sql->update('users', array('id' => $user->id), array('token' => null));

                    Flash::warning(__("E-Mail could not be sent. Your password hasn't changed."));
                }
            }

            $this->main->display('forms/user/lost_password', array(), __('Lost Password'));
        }

        /**
         * Function: reset_password
         * E-mails a user a new password, if the link from <lost_password> is valid.
         */
        public function reset_password() {
            if (logged_in())
                error(__('Error'), __("You're already logged in."), array(), 403);

            $user = new User(array('login' => (string) @$_GET['login']));

            if (!User::reset_token_valid($user->no_results ? null : $user->token, (string) @$_GET['token'], time()) or !$user->approved)
                error(__('Error'), __('This link is invalid or has expired.'), array(), 403);

            $config = Config::current();
            $new_password = random(16);

            $sent = email($user->email,
                          __('Lost Password Request'),
                          _f("%s,\n\nHere is the new password for your account at %s:\n\t%s\n\nYou can change it at User Controls once you've logged in.",
                             array($user->login, $config->name, $new_password)),
                          'From:'.$config->email."\r\n".
                          'Reply-To:'.$config->email."\r\n".
                          'X-Mailer: PHP/'.phpversion());

            if (!$sent)
                Flash::warning(__("E-Mail could not be sent. Your password hasn't changed."), '/?action=lost_password');

            $user->update(null, User::hashPassword($new_password));
            SQL::current()->update('users', array('id' => $user->id), array('token' => null));

            Flash::notice(_f('An e-mail has been sent to your e-mail address that contains a new password. Once you have logged in, you can change it at <a href="%s">User Controls</a>.', array(url('controls'))), '/?action=login');
        }
    }
