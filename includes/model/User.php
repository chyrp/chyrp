<?php
    /**
     * Class: User
     * The User model.
     *
     * See Also:
     *     <Model>
     */
    class User extends Model {
        protected static $lookup = 'login';

        public $belongs_to = "group";
        public $has_many = array("posts", "pages");

        /**
         * Function: __construct
         *
         * Parameters:
         *     $user_id - The ID of the user to grab. Can be null.
         *     $options - An array of options, mostly SQL things.
         *
         * See Also:
         *     <Model::grab>
         */
        public function __construct($user_id, $options = array()) {
            parent::grab($this, $user_id, $options);

            if ($this->no_results)
                return;

            Trigger::current()->filter($this, "user");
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
            fallback($options["order"], "id ASC");
            return parent::search(self::class, $options, $options_for_object);
        }

        /**
         * Function: authenticate
         * Checks to see if a given Login and Password match a user in the database.
         *
         * Parameters:
         *     $login - The Login or e-mail address to check.
         *     $password - The matching Password to check.
         *
         * Returns:
         *     @true@ or @false@
         */
        static function authenticate($login, $password) {
            return (bool) self::check($login, $password);
        }

        /**
         * Function: check
         * Finds the user that a Login or e-mail address and Password belong to.
         *
         * Parameters:
         *     $login - The Login or e-mail address to check.
         *     $password - The matching Password to check.
         *
         * Returns:
         *     The <User>, or @false@ if the password doesn't match.
         */
        static function check($login, $password) {
            # Backwards-compatibility:
            # Chyrp 2.6 to 2.12 removed backslashes from new logins and passwords.
            foreach (array_unique(array((string) $login, stripslashes((string) $login))) as $name)
                foreach (array_unique(array((string) $password, stripslashes((string) $password))) as $secret)
                    if ($user = self::match($name, $secret))
                        return $user;

            return false;
        }

        /**
         * Function: match
         * Finds the user that a Login or e-mail address and exactly this Password belong to.
         *
         * Parameters:
         *     $login - The Login or e-mail address to check.
         *     $password - The Password to check.
         *
         * Returns:
         *     The <User>, or @false@ if the password doesn't match.
         */
        private static function match($login, $password) {
            foreach (self::candidates($login) as $check)
                if (self::checkPassword($password, $check->password))
                    return $check;
                elseif (is_string($check->password) and preg_match('/^[0-9a-f]{32}$/i', $check->password) and
                        hash_equals(strtolower($check->password), md5((string) $password))) {
                    # Backwards-compatibility:
                    # if their old password is stored as MD5, update
                    # it on authentication to the new hashing scheme.
                    SQL::current()->update('users', array('id' => $check->id), array('password' => self::hashPassword($password)));
                    return $check;
                }

            return false;
        }

        /**
         * Function: identify
         * Finds the user with the given Login or, if there's none, e-mail address.
         *
         * Parameters:
         *     $login - The Login or e-mail address.
         *
         * Returns:
         *     The <User>, or @false@ if there's none.
         */
        static function identify($login) {
            $candidates = self::candidates($login);
            return $candidates ? $candidates[0] : false ;
        }

        /**
         * Function: named
         * Finds the user with the given Login or, if there's none, the only one with it in another letter case.
         *
         * Parameters:
         *     $login - The Login.
         *
         * Returns:
         *     The <User>, or @false@ if there's none.
         */
        static function named($login) {
            if (is_array($login))
                return false;

            $login = (string) $login;

            if ($login === '')
                return false;

            $user = new self(array('login' => $login));

            if ($user->no_results) {
                $ids = SQL::current()->select('users', 'id', array('LOWER(login) = LOWER(:login)'), 'id ASC',
                                              array(':login' => $login), 2)->grab('id');

                if (count($ids) == 1)
                    $user = new self($ids[0]);
            }

            return $user->no_results ? false : $user ;
        }

        /**
         * Function: candidates
         * Returns the user with the given Login (see <named>), then the one with the given e-mail address, if it's
         * another user and no other user has it.
         *
         * Parameters:
         *     $login - The Login or e-mail address.
         */
        private static function candidates($login) {
            $login = (string) $login;
            $candidates = array();

            if ($login === '')
                return $candidates;

            $user = self::named($login);
            if ($user)
                $candidates[] = $user;

            $ids = SQL::current()->select('users',
                                          'id',
                                          array('LOWER(email)' => strtolower(trim($login))),
                                          'id ASC',
                                          array(),
                                          2)->grab('id');

            if (count($ids) == 1 and (!$user or $user->id != $ids[0]))
                $candidates[] = new self($ids[0]);

            return $candidates;
        }

        /**
         * Function: login_used
         * Checks whether a user other than the given one has a login, in any letter case.
         *
         * Parameters:
         *     $login - The login.
         *     $id - The ID of the user to leave out.
         */
        static function login_used($login, $id = 0) {
            return SQL::current()->count('users',
                                         array('LOWER(login) = LOWER(:login)', 'id not' => (int) $id),
                                         array(':login' => strip_tags((string) $login))) > 0;
        }

        /**
         * Function: email_used
         * Checks whether a user other than the given one has an e-mail address, in any letter case.
         *
         * Parameters:
         *     $email - The e-mail address.
         *     $id - The ID of the user to leave out.
         */
        static function email_used($email, $id = 0) {
            $email = strtolower(trim((string) $email));

            return ($email !== '' and SQL::current()->count('users', array('LOWER(email)' => $email, 'id not' => (int) $id)) > 0);
        }

        /**
         * Function: address
         * Returns an e-mail address to store, or @null@ for none.
         *
         * Parameters:
         *     $email - The e-mail address.
         */
        private static function address($email) {
            $email = trim(strip_tags((string) $email));
            return ($email === '') ? null : $email ;
        }

        /**
         * Function: add
         * Adds a user to the database with the passed username, password, and e-mail.
         *
         * Calls the @add_user@ trigger with the inserted user.
         *
         * Parameters:
         *     $login - The Login for the new user.
         *     $password - The Password for the new user. Don't hash this, it's done in the function.
         *     $email - The E-Mail for the new user.
         *     $full_name - The full name of the user.
         *     $bio - The user's short bio.
         *     $website - The user's website.
         *     $avatar - The user's avatar image.
         *     $approved - The user's approved status.
         *     $group_ - The user's <Group> or group ID (defaults to the configured default group).
         *     $joined_at - Join date (defaults to now).
         *     $hash_password - Hash the password automatically? (defaults to true)
         *
         * Returns:
         *     The newly created <User>.
         *
         * See Also:
         *     <update>
         */
        static function add($login,
                            $password,
                            $email,
                            $full_name = "",
                            $bio = "",
                            $website = "",
                            $avatar = null,
                            $approved = true,
                            $group_ = null,
                            $joined_at = null,
                            $hash_password = true) {
            $config = Config::current();
            $sql = SQL::current();
            $trigger = Trigger::current();

            if (empty($group_))
                $group_id = $config->default_group;
            else
                $group_id = ($group_ instanceof Group) ? $group_->id : $group_ ;

            $new_values = array("login"     => strip_tags($login),
                                "password"  => ($hash_password ? self::hashPassword($password) : $password),
                                'email'     => self::address($email),
                                'full_name' => strip_tags((string) $full_name),
                                'bio'       => strip_tags((string) $bio),
                                'website'   => web_address($website),
                                'avatar'    => strip_tags((string) $avatar),
                                "approved"  => oneof($approved, true),
                                "group_id"  => $group_id,
                                "joined_at" => oneof($joined_at, datetime()));

            $trigger->filter($new_values, "before_add_user");

            $sql->insert("users", $new_values);

            $user = new self($sql->latest("users"));

            $trigger->call("add_user", $user);

            return $user;
        }

        /**
         * Function: update
         * Updates the user with the given login, password, full name, e-mail, website, and <Group> ID.
         *
         * Passes all of the arguments to the update_user trigger.
         *
         * Parameters:
         *     $login - The new Login to set.
         *     $password - The new Password to set, already encoded.
         *     $email - The new E-Mail to set.
         *     $full_name - The new Full Name to set.
         *     $bio - The new Bio to set.
         *     $website - The new Website to set.
         *     $avatar - The new Avatar to set.
         *     $approved - The new Approved value to set.
         *     $group_id - The new <Group> to set.
         *     $joined_at - The new Join Date to set.
         *
         * See Also:
         *     <add>
         */
        public function update($login     = null,
                               $password  = null,
                               $email     = null,
                               $full_name = null,
                               $bio       = null,
                               $website   = null,
                               $avatar    = null,
                               $approved  = null,
                               $group_id  = null,
                               $joined_at = null) {
            if ($this->no_results)
                return false;

            $sql = SQL::current();
            $trigger = Trigger::current();

            $old = clone $this;

            foreach (array('login', 'password', 'email', 'full_name', 'bio', 'website', 'avatar', 'approved', 'group_id', 'joined_at') as $attr)
                $this->$attr = $$attr = ($$attr !== null ? $$attr : $this->$attr);

            $new_values = array("login"     => strip_tags($login),
                                "password"  => $password,
                                'email'     => self::address($email),
                                'full_name' => strip_tags((string) $full_name),
                                'bio'       => strip_tags((string) $bio),
                                'website'   => web_address($website),
                                'avatar'    => strip_tags((string) $avatar),
                                "approved"  => $approved,
                                "group_id"  => $group_id,
                                "joined_at" => $joined_at);

            if ($approved)
                $new_values['token'] = $this->token = null;

            $trigger->filter($new_values, "before_update_user");

            $values = $new_values;
            if (array_key_exists('email', $values) and $values['email'] === null) {
                unset($values['email']);
                $values[] = 'email = NULL';
            }

            $sql->update("users",
                         array("id" => $this->id),
                         $values);

            if ($new_values['password'] !== $old->password) {
                $sessions = array('user_id' => $this->id);
                if (class_exists('Visitor', false) and Visitor::current()->id == $this->id and session_id() !== '')
                    $sessions['id not'] = session_id();

                $sql->delete('sessions', $sessions);
            }

            if ((string) $old->avatar !== $new_values['avatar'])
                self::delete_avatar($old->avatar);

            $trigger->call("update_user", $this, $old);
        }

        /**
         * Function: reset_token_hash
         * Returns the value stored for a lost password link's token.
         *
         * Parameters:
         *     $token - The token from the link.
         */
        static function reset_token_hash($token) {
            return 'reset-'.substr(hash('sha256', $token), 0, 34);
        }

        /**
         * Function: reset_token_valid
         * Checks a lost password link's token against the stored one.
         *
         * Parameters:
         *     $stored - The user's stored token.
         *     $token - The token from the link.
         *     $now - The current time.
         *
         * Returns:
         *     @true@ if the token matches and is less than a day old.
         */
        static function reset_token_valid($stored, $token, $now) {
            if (empty($stored) or !preg_match('/^(\d+)-[0-9a-f]{32}\z/', $token, $match))
                return false;

            if ($match[1] > $now or $now - $match[1] > 86400)
                return false;

            return hash_equals((string) $stored, self::reset_token_hash($token));
        }

        /**
         * Function: delete
         * Deletes a given user and their avatar's file. Calls the @delete_user@ trigger and passes the <User> as an argument.
         *
         * Parameters:
         *     $id - The user to delete.
         */
        static function delete($id) {
            $user = new self($id);
            $avatar = $user->no_results ? '' : $user->avatar ;

            parent::destroy(self::class, $id);

            self::delete_avatar($avatar);
        }

        /**
         * Function: delete_avatar
         * Deletes an avatar's file, unless a user, post or page still uses it.
         *
         * Parameters:
         *     $name - The file's name in the uploads directory.
         */
        private static function delete_avatar($name) {
            if (!is_upload_name($name) or !is_file(uploaded($name, false)))
                return;

            $sql = SQL::current();
            $mentions = array('%'.$name.'%', '%'.rawurlencode($name).'%');

            if ($sql->count('users', array('avatar' => $name)) or
                $sql->count('post_attributes', array('value like' => $mentions)) or
                $sql->count('pages', array('body like' => $mentions)))
                return;

            @unlink(uploaded($name, false));
        }

        /**
         * Function: hashPassword
         * Creates a secure hash of a user's password.
         *
         * Parameters:
         *     $password - The unhashed password.
         *
         * Returns:
         *     The securely hashed password to be stored in the database.
         */
        static function hashPassword($password) {
            $hasher = new PasswordHash(8, false);
            $hashedPassword = $hasher->HashPassword($password);
            return $hashedPassword;
        }

        /**
         * Function: checkPassword
         * Checks a given password against the stored hash.
         *
         * Parameters:
         *     $password - The unhashed password given during a login attempt.
         *     $storedHash - The stored hash for the user.
         *
         * Returns:
         *     @true@ or @false@
         */
        static function checkPassword($password, $storedHash) {
            $hasher = new PasswordHash(8, false);
            return $hasher->CheckPassword($password, $storedHash);
        }

        /**
         * Function: avatar
         * Returns the user's own avatar, or their Gravatar if they have none and Gravatar is turned on.
         *
         * Parameters:
         *     $size - The width in pixels.
         *     $tag - Return an @<img>@ tag instead of the address?
         *
         * Returns:
         *     The address or tag, or an empty string if there is no avatar to show.
         */
        public function avatar($size = 80, $tag = false) {
            $config = Config::current();
            $size = (int) $size;

            if (!empty($this->avatar))
                $url = $config->chyrp_url.'/includes/thumb.php?file=..'.$config->uploads_path.urlencode($this->avatar).'&amp;max_width='.$size;
            elseif ($this->gravatar() !== '')
                $url = $this->gravatar().'?s='.$size.(empty($config->gravatar_default) ? '' : '&amp;d='.urlencode($config->gravatar_default));
            else
                return '';

            return $tag ? '<img class="avatar" src="'.$url.'" alt="" />' : $url ;
        }

        /**
         * Function: gravatar
         * Returns the address of the user's Gravatar, without a size or default image.
         *
         * Returns:
         *     The address, or an empty string if Gravatar is turned off or the user has no e-mail.
         */
        public function gravatar() {
            $email = strtolower(trim((string) $this->email));

            if (empty(Config::current()->enable_gravatar) or $email === '')
                return '';

            return 'https://www.gravatar.com/avatar/'.md5($email);
        }

        /**
         * Function: guest
         * Returns a user who isn't logged in, with the group for guests.
         */
        static function guest() {
            $guest = new self(0);
            $guest->id = 0;
            $guest->group = new Group(Config::current()->guest_group);

            return $guest;
        }

        /**
         * Function: owns
         * Checks if the user wrote a post or comment. Guests never did, because they all have the same ID.
         *
         * Parameters:
         *     $item - The <Post> or <Comment>.
         */
        public function owns($item) {
            return (!empty($this->id) and $item->user_id == $this->id);
        }

        /**
         * Function: group
         * Returns a user's group. Example: $user->group->can("do_something")
         *
         * !! DEPRECATED AFTER 2.0 !!
         */
        public function group() {
            if ($this->no_results)
                return false;

            return new Group($this->group_id);
        }

        /**
         * Function: posts
         * Returns all the posts of the user.
         *
         * !! DEPRECATED AFTER 2.0 !!
         */
        public function posts() {
            if ($this->no_results)
                return false;

            return Post::find(array("where" => array("user_id" => $this->id)));
        }

        /**
         * Function: pages
         * Returns all the pages of the user.
         *
         * !! DEPRECATED AFTER 2.0 !!
         */
        public function pages() {
            if ($this->no_results)
                return false;

            return Page::find(array("where" => array("user_id" => $this->id)));
        }
    }
