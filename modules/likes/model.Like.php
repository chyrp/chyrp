<?php
    /**
     * Class: Like
     * The model for the Like SQL table.
     *
     * See Also:
     *     <Model>
     */
    class Like extends Model {
        public $belongs_to = array("post", "user");
        public $action;
        public $post_id;
        public $user_id;
        public $user_name;
        public $session_hash;
        public $total_count;

        /**
         * Function: __construct
         * See Also:
         *     <Model::grab>
         */
        public function __construct($req = null, $user_id = null) {
            $this->action = isset($req["action"]) ? ($req["action"] == "unlike" ? "unlike" : "like") : null ;

            # user info
            $this->user_id = isset($user_id) ? $user_id : Visitor::current()->id ;
            $this->user_name = null;

            # post info
            $this->total_count = 0;
            $this->post_id = isset($req["post_id"]) ? (int)(fix($req["post_id"])) : null ;

            # inits
            $this->cookieInit();
        }

        /**
         * Function: like
         * Adds a like to the database.
         */
        public function like() {
            if ($this->action == "like" and $this->post_id > 0) {
                $sql = SQL::current();
                $pair = array('post_id' => $this->post_id, 'session_hash' => $this->session_hash);

                if ($sql->count('likes', $pair))
                    return;

                try {
                    $sql->insert('likes',
                                 array('post_id'      => $this->post_id,
                                       'user_id'      => $this->user_id,
                                       'timestamp'    => datetime(),
                                       'session_hash' => $this->session_hash),
                                 array(),
                                 true);
                } catch (Exception $error) {
                    if (!$sql->count('likes', $pair)) {
                        error_log('Chyrp database error: '.strtok($error->getMessage(), "\n"));
                        throw new Exception(__("The like couldn't be saved.", 'likes'));
                    }

                    $sql->error = '';
                }
            }
            else throw new Exception("invalid params- action = $this->action and post_id = $this->post_id");
        }

        /**
         * Function: unlike
         * Removes a like from the database.
         */
        public function unlike() {
            if ($this->action == "unlike" and $this->post_id > 0) {
                SQL::current()->delete("likes", array("post_id" => $this->post_id,
                                                      "session_hash" => $this->session_hash),
                                                array("LIMIT" => 1));
            }
            else throw new Exception("invalid params");
        }

        public function fetchPeople() {
            $people = SQL::current()->select("likes",
                                             "session_hash",
                                             array("post_id" => $this->post_id))->fetchAll();

            $this->total_count = count($people);
            return $people;
        }

        public function fetchCount(){
            $count = SQL::current()->count("likes",
                                     array("post_id" => $this->post_id));

            $this->total_count = $count;
            return $count;
        }

        /**
         * Function: cookieInit
         * Finds the random value that the visitor is recognised by, in their cookie. Sets a new one if there is an action.
         * A cookie that isn't 32 hexadecimal digits, the form of every value the module has set, counts as no cookie.
         */
        public function cookieInit() {
            static $new = null;

            if (isset($_COOKIE['likes_sh']) and is_string($_COOKIE['likes_sh']) and
                preg_match('/^[0-9a-f]{32}$/D', $_COOKIE['likes_sh']))
                $this->session_hash = $_COOKIE['likes_sh'];
            elseif ($this->action === null)
                $this->session_hash = null;
            else {
                if ($new === null) {
                    $new = bin2hex(random_bytes(16));
                    setcookie('likes_sh', $new, time() + 31104000, '/');
                }

                $this->session_hash = $new;
            }
        }

        public function getText($count, $text) {
            global $likes_replace_count;
            $likes_replace_count = $count;
            if (!function_exists('likes_preg_cb')) {
                function likes_preg_cb($matches) {
                    global $likes_replace_count;
                    $new_count = $likes_replace_count;
                    if (isset($matches[2])) {
                        $operator = $matches[3];
                        $num = $matches[4];
                        $new_count = $operator == "+" ? $likes_replace_count + $num : $likes_replace_count - $num;
                    }
                    return "<b>$new_count</b>";
                }
            }

            $text = preg_replace_callback('/(%NUM(([+-])([0-9]+))?%)/', "likes_preg_cb", $text);
            return $text;
        }

        static function install() {
            $sql = SQL::current();

            $sql->query("CREATE TABLE IF NOT EXISTS __likes (
                          id INTEGER PRIMARY KEY AUTO_INCREMENT,
                          post_id INTEGER NOT NULL,
                          user_id INTEGER NOT NULL,
                          timestamp DATETIME DEFAULT NULL,
                          session_hash VARCHAR(32) NOT NULL
                        ) DEFAULT CHARSET=UTF8");

            if ($sql->adapter == 'sqlite')
                $constraints = $sql->query("SELECT COUNT(*) AS unique_keys FROM sqlite_master
                                            WHERE (type = 'index'
                                              AND tbl_name = '__likes'
                                              AND name = 'key_post_id_sh_pair')")->fetchObject();
            elseif ($sql->adapter == 'pgsql')
                $constraints = $sql->query("SELECT COUNT(*) AS unique_keys FROM pg_indexes
                                            WHERE (tablename = '__likes'
                                              AND indexname = 'key_post_id_sh_pair')")->fetchObject();
            else
                $constraints = $sql->query("SELECT COUNT(*) AS unique_keys FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
                                            WHERE (TABLE_NAME = '__likes'
                                              AND CONSTRAINT_NAME = 'key_post_id_sh_pair'
                                              AND CONSTRAINT_TYPE = 'UNIQUE')")->fetchObject();

            if ($constraints->unique_keys == 0) {
              $sql->query("CREATE INDEX key_post_id ON __likes (post_id)");
              $sql->query("CREATE UNIQUE INDEX key_post_id_sh_pair ON __likes (post_id, session_hash)");
            }

            Group::add_permission("like_post", "Like Posts");
            Group::add_permission("unlike_post", "Unlike Posts");

            $likeText = array(0 => "You like this.",
                              1 => "You and 1 other like this.",
                              2 => "You and %NUM% other like this.",
                              3 => "Be the first to like.",
                              4 => "1 person likes this.",
                              5 => "%NUM% people like this.",
                              6 => "Like",
                              7 => "Unlike");

            $config = Config::current();
            $set = array($config->set("module_like",
                                array("showOnFront" => true,
                                      "likeWithText" => false,
                                      "likeImage" => $config->chyrp_url."/modules/likes/images/like.png",
                                      "likeText" => $likeText)));
        }

        static function uninstall() {
            SQL::current()->query("DROP TABLE __likes");

            Group::remove_permission("like_post");
            Group::remove_permission("unlike_post");

            Config::current()->remove("module_like");
        }

    }
