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
            $domain = '';
            $host = $_SERVER['HTTP_HOST'];
            if (is_numeric(str_replace('.', '', $host)))
                $domain = $host;
            elseif (count(explode('.', $host)) >= 2)
                $domain = preg_replace("/^www\./", '.', $host);

            session_set_cookie_params(array('lifetime' => 60 * 60 * 24 * 30, 'path' => '/', 'domain' => $domain, 'httponly' => true,
                                            'samesite' => ini_get('session.cookie_samesite') ?: 'Lax'));
            session_name('ChyrpSession');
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
         * Reads their session from the database.
         *
         * Parameters:
         *     $id - Session ID.
         */
        public function read($id): string|false {
            self::$data = SQL::current()->select("sessions",
                                                 "data",
                                                 array("id" => $id),
                                                 "id")->fetchColumn();

            return is_string(self::$data) ? self::$data : '';
        }

        /**
         * Function: write
         * Writes their session to the database, or updates it if it already exists.
         *
         * Parameters:
         *     $id - Session ID.
         *     $data - Data to write.
         */
        public function write($id, $data): bool {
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
         * Destroys their session.
         *
         * Parameters:
         *     $id - Session ID.
         */
        public function destroy($id): bool {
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
            return bin2hex(random_bytes(16));
        }

        /**
         * Function: validateId
         * Checks that a session with this ID exists (used with session.use_strict_mode).
         * PHP 8.6 warns on every request without it; earlier versions don't call it.
         *
         * Parameters:
         *     $id - Session ID.
         */
        public function validateId($id) {
            return (bool) SQL::current()->count('sessions', array('id' => $id));
        }
    }
