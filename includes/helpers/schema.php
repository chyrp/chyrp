<?php
    /**
     * File: Helpers: Schema
     * Database indexes that the installer and upgrader add. Not loaded on page views.
     */

    /**
     * Function: add_posts_status_index
     * Adds the index that finds scheduled posts that are due, unless it's there already.
     *
     * Parameters:
     *     $sql - The <SQL> connection to use, if not the current one (the installer's).
     *
     * Returns:
     *     @true@ if the index was added, @false@ if adding it failed, @null@ if it was there already.
     */
    function add_posts_status_index($sql = null) {
        return add_index('posts', 'posts_status_created_at', 'status, created_at', false, $sql);
    }

    /**
     * Function: add_users_email_index
     * Adds the index that keeps users' e-mail addresses unique, unless it's there already.
     *
     * Parameters:
     *     $sql - The <SQL> connection to use, if not the current one (the installer's).
     *
     * Returns:
     *     @true@ if the index was added, @false@ if adding it failed, @null@ if it was there already.
     */
    function add_users_email_index($sql = null) {
        return add_index('users', 'users_email', 'email', true, $sql);
    }

    /**
     * Function: add_users_lower_index
     * Adds the index that keeps a column of users unique in any letter case, unless it's there already. MySQL needs
     * none: its collation already compares in any letter case.
     *
     * Parameters:
     *     $column - The column, "login" or "email".
     *     $sql - The <SQL> connection to use, if not the current one (the installer's).
     *
     * Returns:
     *     @true@ if the index was added, @false@ if adding it failed, @null@ if it was there already or isn't needed.
     */
    function add_users_lower_index($column, $sql = null) {
        $sql = $sql ?? SQL::current();

        if ($sql->adapter == 'mysql')
            return null;

        return add_index('users', 'users_'.$column.'_lower', 'LOWER('.$column.')', true, $sql);
    }

    /**
     * Function: add_url_index
     * Adds the index that keeps the URLs of posts or pages unique, unless it's there already.
     *
     * Parameters:
     *     $table - The table, "posts" or "pages".
     *     $sql - The <SQL> connection to use, if not the current one (the installer's).
     *
     * Returns:
     *     @true@ if the index was added, @false@ if adding it failed, @null@ if it was there already.
     */
    function add_url_index($table, $sql = null) {
        return add_index($table, $table.'_url', 'url', true, $sql);
    }

    /**
     * Function: shared_user_emails
     * Finds the e-mail addresses that more than one user has, in any letter case.
     *
     * Returns:
     *     An array of the lowercase addresses, each with the logins of its users.
     */
    function shared_user_emails() {
        $sql = SQL::current();
        $shared = array();

        $query = $sql->query('SELECT LOWER(email) AS address FROM __users WHERE email IS NOT NULL GROUP BY LOWER(email) HAVING COUNT(*) > 1');

        foreach ($query ? $query->grab('address') : array() as $address)
            $shared[$address] = $sql->select('users', 'login', array('LOWER(email)' => $address), 'id ASC')->grab('login');

        return $shared;
    }

    /**
     * Function: shared_user_logins
     * Finds the logins that more than one user has in different letter case.
     *
     * Returns:
     *     An array of the lowercase logins, each with the logins of its users.
     */
    function shared_user_logins() {
        $sql = SQL::current();
        $shared = array();

        $query = $sql->query('SELECT LOWER(login) AS name FROM __users GROUP BY LOWER(login) HAVING COUNT(*) > 1 ORDER BY LOWER(login)');

        foreach ($query ? $query->grab('name') : array() as $name)
            $shared[$name] = $sql->select('users', 'login', array('LOWER(login)' => $name), 'id ASC')->grab('login');

        return $shared;
    }

    /**
     * Function: shared_urls
     * Finds the URLs that more than one row of a table has.
     *
     * Parameters:
     *     $table - The table, "posts" or "pages".
     *
     * Returns:
     *     An array of the URLs, each with the IDs of its rows.
     */
    function shared_urls($table) {
        $sql = SQL::current();
        $shared = array();

        $query = $sql->query('SELECT url FROM __'.$table.' WHERE url IS NOT NULL GROUP BY url HAVING COUNT(*) > 1 ORDER BY url');

        foreach ($query ? $query->grab('url') : array() as $url)
            $shared[$url] = $sql->select($table, 'id', array('url' => $url), 'id ASC')->grab('id');

        return $shared;
    }

    /**
     * Function: add_index
     * Adds an index to one of Chyrp's tables, unless it's there already.
     *
     * Parameters:
     *     $table - The table, without the prefix.
     *     $name - The index's name, without the prefix.
     *     $columns - The indexed columns.
     *     $unique - Is it a unique index?
     *     $sql - The <SQL> connection to use, if not the current one.
     *
     * Returns:
     *     @true@ if the index was added, @false@ if adding it failed, @null@ if it was there already.
     */
    function add_index($table, $name, $columns, $unique = false, $sql = null) {
        $sql = $sql ?? SQL::current();
        $name = $sql->prefix.$name;

        if ($sql->adapter == 'mysql')
            $found = $sql->query('SHOW INDEX FROM __'.$table.' WHERE Key_name = :name', array(':name' => $name));
        elseif ($sql->adapter == 'sqlite')
            $found = $sql->query("SELECT name FROM sqlite_master WHERE type = 'index' AND name = :name", array(':name' => $name));
        else
            $found = $sql->query('SELECT indexname FROM pg_indexes WHERE schemaname = current_schema() AND indexname = :name',
                                 array(':name' => $name));

        if ($found and $found->fetch())
            return null;

        return (bool) $sql->query('CREATE '.($unique ? 'UNIQUE ' : '').'INDEX '.$name.' ON __'.$table.' ('.$columns.')');
    }

    /**
     * Function: writable_docs
     * Says where the documentation explains which folders Chyrp writes to, as HTML. The address is the link's text, so
     * that it's also there on the command line.
     */
    function writable_docs() {
        $url = 'https://chyrp.net/docs/hosting/writable-folders/';
        return _f('How to do that: <a href="%s">%s</a>', array($url, $url));
    }

    /**
     * Function: htaccess_rules
     * Returns the rewrite rules for Chyrp's clean URLs in .htaccess.
     *
     * Parameters:
     *     $base - The path of Chyrp's address, with a slash at each end.
     */
    function htaccess_rules($base) {
        return "<IfModule mod_rewrite.c>\nRewriteEngine On\nRewriteBase {$base}\nRewriteCond %{REQUEST_FILENAME} !-f\n".
               "RewriteCond %{REQUEST_FILENAME} !-d\nRewriteRule ^.+\$ index.php [L]\nRewriteRule ^.+\\.twig\$ index.php [L]\n</IfModule>";
    }

    /**
     * Function: htaccess_has_rules
     * Checks whether the text of a .htaccess file has Chyrp's rewrite rules, as this or an earlier version wrote them.
     *
     * Parameters:
     *     $text - The text of the .htaccess file.
     *     $base - The path of Chyrp's address, with a slash at each end.
     */
    function htaccess_has_rules($text, $base) {
        return (bool) preg_match('/<IfModule mod_rewrite\.c>\r?\n\s*RewriteEngine On\r?\n\s*RewriteBase '.preg_quote($base, '/').'\r?\n'.
                                 '\s*RewriteCond %\{REQUEST_FILENAME\} !-f\r?\n\s*RewriteCond %\{REQUEST_FILENAME\} !-d\r?\n'.
                                 '\s*RewriteRule (\^\.\+\$|!\\\\?\.\(gif\|jpg\|png\|css\)) index\.php \[L\]\r?\n'.
                                 '(\s*RewriteRule \^\.\+\\\\\.twig\$ index\.php \[L\]\r?\n)?\s*<\/IfModule>/', $text);
    }
