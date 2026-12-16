<?php
    function remove_signature_add_updated_at() {
        if (SQL::current()->query("SELECT signature FROM __comments"))
            echo __("Removing signature column from comments table...", "comments").
                 test(SQL::current()->query("ALTER TABLE __comments DROP COLUMN  signature"));

        if (!SQL::current()->query("SELECT updated_at FROM __comments"))
            echo __("Adding updated_at column to comments table...", "comments").
                test(SQL::current()->query("ALTER TABLE __comments ADD  updated_at DATETIME DEFAULT NULL AFTER created_at"));
    }

    function remove_defensio_set_akismet() {
        Config::remove('defensio_api_key');
        Config::fallback('akismet_api_key', null);
    }

    function add_comment_parent_id_field() {
        if (!SQL::current()->query("SELECT parent_id FROM __comments"))
            echo __("Adding parent_id column to comments table...", "comments").
                test(SQL::current()->query("ALTER TABLE __comments ADD parent_id INTEGER DEFAULT 0 AFTER user_id"));
    }

    function add_comment_notify_field() {
        if (!SQL::current()->query("SELECT notify FROM __comments"))
            echo __("Adding notify column to comments table...", "comments").
                test(SQL::current()->query("ALTER TABLE __comments ADD notify INTEGER DEFAULT 0 AFTER parent_id"));
    }

    function comment_author_ip_is_number() {
        $sql = SQL::current();

        if ($sql->adapter == 'mysql')
            $type = $sql->query("SHOW COLUMNS FROM __comments LIKE 'author_ip'");
        elseif ($sql->adapter == 'pgsql')
            $type = $sql->query("SELECT data_type FROM information_schema.columns WHERE table_name = '__comments' AND column_name = 'author_ip'");
        else
            return false;

        $type = $type ? $type->fetch() : false;

        return ($type and stripos($type[($sql->adapter == 'mysql') ? 'Type' : 'data_type'], 'int') !== false);
    }

    function store_comment_author_ip_as_text() {
        $sql = SQL::current();

        if (comment_author_ip_is_number())
            echo __('Changing author_ip column of comments table to text...', 'comments').
                test($sql->query(($sql->adapter == 'pgsql') ?
                                 "ALTER TABLE __comments ALTER COLUMN author_ip DROP DEFAULT, ALTER COLUMN author_ip TYPE VARCHAR(45) USING author_ip::VARCHAR(45), ALTER COLUMN author_ip SET DEFAULT ''" :
                                 "ALTER TABLE __comments MODIFY author_ip VARCHAR(45) DEFAULT ''"));

        if (comment_author_ip_is_number())
            return;

        $converted = null;
        foreach ($sql->select('comments', array('id', 'author_ip'))->fetchAll() as $comment) {
            if (!preg_match('/^-?\d+$/', (string) $comment['author_ip']))
                continue;

            $ip = ($comment['author_ip'] == 0) ? '' : long2ip((int) $comment['author_ip']) ;
            $converted = ($sql->update('comments', array('id' => $comment['id']), array('author_ip' => $ip)) and $converted !== false);
        }

        if ($converted !== null)
            echo __('Converting comment IP addresses to text...', 'comments').test($converted);
    }

    function add_comment_type_field() {
        $sql = SQL::current();

        if (!$sql->query('SELECT type FROM __comments'))
            echo __('Adding type column to comments table...', 'comments').
                test($sql->query("ALTER TABLE __comments ADD type VARCHAR(32) DEFAULT 'comment'"));

        foreach (array('trackback', 'pingback') as $type)
            if ($sql->count('comments', array('status' => $type, 'type' => 'comment')))
                echo _f('Setting the type of every %s...', array($type), 'comments').
                    test($sql->update('comments', array('status' => $type, 'type' => 'comment'), array('type' => $type)));
    }

    Config::fallback('default_comment_status', 'denied');
    Config::fallback('hold_pings', true);
    Config::fallback('allowed_comment_html', array('strong', 'em', 'blockquote', 'code', 'pre', 'a'));
    Config::fallback('comments_per_page', 25);
    Config::fallback("auto_reload_comments", 30);
    Config::fallback("enable_reload_comments", false);
    Config::fallback('allow_nested_comments', false);

    remove_signature_add_updated_at();
    remove_defensio_set_akismet();
    add_comment_parent_id_field();
    add_comment_notify_field();
    store_comment_author_ip_as_text();
    add_comment_type_field();
