<?php
    /**
     * Class: Session
     * Handles their session.
     */
    class Session implements SessionHandlerInterface {
        # Variable: $data
        # Caches session data.
        public static $data = "";

        public function __construct() {
            $domain = self::cookie_domain(isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '');

            session_set_cookie_params(array('lifetime' => 60 * 60 * 24 * 30, 'path' => '/', 'domain' => $domain, 'httponly' => true,
                                            'secure' => (is_https() or ini_get('session.cookie_secure')),
                                            'samesite' => ini_get('session.cookie_samesite') ?: 'Lax'));
            session_name('ChyrpSession');
        }

        /**
         * Function: cookie_domain
         * Works out the domain of the session cookie from the requested host.
         *
         * Parameters:
         *     $host - The requested host, as in @$_SERVER['HTTP_HOST']@, possibly with a port.
         *
         * Returns:
         *     The host name without its port, "www." replaced by a dot so the cookie also holds
         *     for the bare domain, or an empty string (the host only) for IP addresses,
         *     single-label hosts such as @localhost@ and anything that isn't a valid host name.
         */
        public static function cookie_domain($host): string {
            if (!is_string($host))
                return '';

            if (!preg_match('/^([a-z0-9.-]+)(?::[0-9]{1,5})?$/D', strtolower($host), $match))
                return '';

            $name = preg_replace('/\.$/D', '', $match[1]);
            if (strlen($name) > 253 or !preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?$/D', $name))
                return '';

            if (strpos($name, 'www.') === 0) {
                $name = substr($name, 3);
                if (substr_count($name, '.') < 2)
                    return '';
            }

            return $name;
        }

        /**
         * Function: valid_id
         * Checks that a session ID has the form of the IDs PHP and <create_sid> make:
         * 22 to 40 of the characters 0-9, a-z, A-Z, comma and hyphen (any session.sid_bits_per_character,
         * from session.sid_length's minimum to the size of the sessions table's ID column), and not a number.
         *
         * Parameters:
         *     $id - Session ID.
         */
        public static function valid_id($id): bool {
            return (is_string($id) and preg_match('/^[a-zA-Z0-9,-]{22,40}$/D', $id) and !is_numeric($id));
        }

        /**
         * Function: open
         *
         * Parameters:
         *     $path - The path to store sessions at. Not used.
         *     $name - The session name. Not used.
         *
         * Returns: @true@
         */
        public function open($path, $name): bool {
            return true;
        }

        /**
         * Function: close
         * Returns: @true@
         */
        public function close(): bool {
            return true;
        }

        /**
         * Function: read
         * Reads their session from the database. An ID of another form reads as an empty session.
         *
         * Parameters:
         *     $id - Session ID.
         */
        public function read($id): string|false {
            if (!self::valid_id($id))
                return self::$data = '';

            self::$data = SQL::current()->select("sessions",
                                                 "data",
                                                 array("id" => $id),
                                                 "id")->fetchColumn();

            return is_string(self::$data) ? self::$data : '';
        }

        /**
         * Function: write
         * Writes their session to the database, or updates it if it already exists.
         * Returns @false@ for an ID of another form, without writing anything.
         *
         * Parameters:
         *     $id - Session ID.
         *     $data - Data to write.
         */
        public function write($id, $data): bool {
            if (!self::valid_id($id))
                return false;

            if (empty($data)) {
                if (!empty(self::$data))
                    SQL::current()->delete('sessions', array('id' => $id));

                self::$data = false;

                return true;
            }

            if ($data === self::$data)
                return true;

            $sql = SQL::current();
            $user_id = !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : (int) Visitor::current()->id;

            if ($sql->count('sessions', array('id' => $id)))
                $sql->update('sessions',
                             array('id' => $id),
                             array('data'       => $data,
                                   'user_id'    => $user_id,
                                   'updated_at' => datetime()));
            elseif (empty(self::$data))
                $sql->insert('sessions',
                             array('id'         => $id,
                                   'data'       => $data,
                                   'user_id'    => $user_id,
                                   'created_at' => datetime()));

            return true;
        }

        /**
         * Function: destroy
         * Destroys their session. Returns @false@ for an ID of another form, without deleting anything.
         *
         * Parameters:
         *     $id - Session ID.
         */
        public function destroy($id): bool {
            if (!self::valid_id($id))
                return false;

            if (SQL::current()->delete("sessions", array("id" => $id)))
                return true;

            return false;
        }

        /**
         * Function: gc
         * Garbage collector. Removes sessions older than 30 days and sessions with no stored data.
         *
         * Parameters:
         *     $max_lifetime - The maximum age of a session, in seconds. Not used.
         */
        public function gc($max_lifetime): int|false {
            SQL::current()->delete("sessions",
                                   "created_at <= :thirty_days OR data = '' OR data IS NULL",
                                   array(":thirty_days" => datetime(strtotime("-30 days"))));
            return 0;
        }

        /**
         * Function: create_sid
         * Generates a new session ID (32 hex characters, like PHP's default).
         * PHP 8.6 warns on every request without it; earlier versions don't call it.
         */
        public function create_sid() {
            do
                $id = bin2hex(random_bytes(16));
            while (!self::valid_id($id));

            return $id;
        }

        /**
         * Function: validateId
         * Checks that a session ID has the form of the IDs PHP makes (see <valid_id>). PHP calls it in strict mode,
         * which <session> turns on, and replaces an ID it rejects with a new one. A well-formed ID is accepted
         * even without a stored session, so that a guest, whose session isn't stored, keeps the same cookie.
         *
         * Parameters:
         *     $id - Session ID.
         */
        public function validateId($id) {
            return self::valid_id($id);
        }
    }
