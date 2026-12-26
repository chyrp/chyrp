<?php
    /**
     * Class: GhostImport
     * Reads Ghost's JSON export and turns its posts and pages into what Chyrp stores.
     */
    class GhostImport {
        # String: PLACEHOLDER
        # What Ghost writes in exported content in place of its own address.
        const PLACEHOLDER = '__GHOST_URL__';

        # Array: $statuses
        # Ghost's statuses and the statuses of Chyrp's posts.
        static $statuses = array('published' => 'public',
                                 'draft'     => 'draft',
                                 'scheduled' => 'scheduled');

        /**
         * Function: read
         * Returns the export in a file, with its "meta" and "data", or false if the file isn't a Ghost export.
         *
         * Parameters:
         *     $json - The file's content.
         */
        public static function read($json) {
            $export = json_decode((string) $json, true);

            if (is_array($export) and array_key_exists('db', $export))
                $export = is_array($export['db']) ? ($export['db'][0] ?? null) : null;

            if (!is_array($export) or !is_array($export['meta'] ?? null) or !is_array($export['data'] ?? null))
                return false;

            $version = $export['meta']['version'] ?? null;

            if (!is_scalar($version) or (string) $version === '' or !is_array($export['data']['posts'] ?? null))
                return false;

            return $export;
        }

        /**
         * Function: needs_address
         * Whether the content that would be imported holds Ghost's placeholder for its address.
         *
         * Parameters:
         *     $export - The export, from <read>.
         */
        public static function needs_address($export) {
            foreach ($export['data']['posts'] as $post)
                if (is_array($post) and str_contains(self::content($post), self::PLACEHOLDER))
                    return true;

            return false;
        }

        /**
         * Function: entries
         * Returns the export's posts and pages as Chyrp would store them.
         *
         * Parameters:
         *     $export - The export, from <read>.
         *     $address - The old site's address, which takes the place of Ghost's placeholder.
         *
         * Returns:
         *     An array of entries. Each has "type" (post or page), "title", "clean", "body", "plaintext" (whether the
         *     body came from Ghost's plain text), "status" (for a post), "public" (for a page), "pinned",
         *     "created_at" and "updated_at" (Unix times or null), "author" (or null) and "item", Ghost's post with
         *     its public tags' names as "tags".
         */
        public static function entries($export, $address = '') {
            $data = $export['data'];
            $address = rtrim((string) $address, '/');

            $tags = array();
            foreach (self::rows($data, 'tags') as $tag) {
                $name = trim((string) ($tag['name'] ?? ''));

                if ($name !== '' and !str_starts_with($name, '#') and ($tag['visibility'] ?? '') !== 'internal')
                    $tags[(string) ($tag['id'] ?? '')] = $name;
            }

            $post_tags = array();
            foreach (self::sorted(self::rows($data, 'posts_tags')) as $link)
                if (isset($tags[(string) ($link['tag_id'] ?? '')]))
                    $post_tags[(string) ($link['post_id'] ?? '')][] = $tags[(string) $link['tag_id']];

            $users = array();
            foreach (self::rows($data, 'users') as $user)
                $users[(string) ($user['id'] ?? '')] = $user;

            $authors = array();
            foreach (self::sorted(self::rows($data, 'posts_authors')) as $link)
                $authors[(string) ($link['post_id'] ?? '')] ??= (string) ($link['author_id'] ?? '');

            $entries = array();
            foreach ($data['posts'] as $post) {
                if (!is_array($post))
                    continue;

                $id = (string) ($post['id'] ?? '');
                $item = $post;
                $item['tags'] = array_values(array_unique($post_tags[$id] ?? array()));

                $html = trim((string) ($post['html'] ?? ''));
                $body = ($html !== '') ? $html : rtrim(plain_html((string) ($post['plaintext'] ?? '')));

                if ($body === '<p></p>')
                    $body = '';

                $title = trim((string) ($post['title'] ?? ''));
                $clean = sanitize((string) ($post['slug'] ?? ''));
                $created = self::time($post['published_at'] ?? null) ?? self::time($post['created_at'] ?? null);
                $updated = self::time($post['updated_at'] ?? null);
                $status = self::status($post);
                $author = $users[$authors[$id] ?? (string) ($post['author_id'] ?? '')] ?? null;

                $entries[] = array('type'       => self::is_page($post) ? 'page' : 'post',
                                   'title'      => $title,
                                   'clean'      => ($clean !== '') ? $clean : sanitize($title),
                                   'body'       => ($address === '') ? $body : str_replace(self::PLACEHOLDER, $address, $body),
                                   'plaintext'  => ($html === '' and $body !== ''),
                                   'status'     => $status,
                                   'public'     => ($status == 'public'),
                                   'pinned'     => (bool) (int) ($post['featured'] ?? 0),
                                   'created_at' => $created,
                                   'updated_at' => (isset($updated, $created) and $updated > $created) ? $updated : null,
                                   'author'     => is_array($author) ? self::author($author) : null,
                                   'item'       => $item);
            }

            return $entries;
        }

        /**
         * Function: status
         * Returns the status of a Chyrp post for a Ghost post. A post for members only is for registered users if
         * it is published, and a draft if it is scheduled, because a scheduled post becomes public.
         *
         * Parameters:
         *     $post - Ghost's post.
         */
        public static function status($post) {
            $status = self::$statuses[(string) ($post['status'] ?? '')] ?? 'draft';
            $visibility = (string) ($post['visibility'] ?? '');

            if ($visibility === '' or $visibility === 'public' or $status == 'draft')
                return $status;

            return ($status == 'public') ? 'registered_only' : 'draft' ;
        }

        /**
         * Function: is_page
         * Whether a Ghost post is a page: its "type" in Ghost 2 and later, the "page" flag before.
         *
         * Parameters:
         *     $post - Ghost's post.
         */
        public static function is_page($post) {
            if (isset($post['type']) and (string) $post['type'] !== '')
                return ($post['type'] === 'page');

            return !empty($post['page']);
        }

        /**
         * Function: time
         * Returns a time in a Ghost export as a Unix time, or null. Ghost writes its times in UTC, as text or, before
         * Ghost 1, as milliseconds.
         *
         * Parameters:
         *     $value - The time from the export.
         */
        public static function time($value) {
            if (is_int($value) or is_float($value) or (is_string($value) and ctype_digit($value)))
                return (int) (($value > 100000000000) ? $value / 1000 : $value);

            if (!is_string($value) or trim($value) === '')
                return null;

            try {
                return (new DateTimeImmutable($value, new DateTimeZone('UTC')))->getTimestamp();
            } catch (Exception $e) {
                return null;
            }
        }

        /**
         * Function: author
         * Returns what Chyrp keeps of a Ghost user.
         *
         * Parameters:
         *     $user - Ghost's user.
         */
        private static function author($user) {
            $name = trim((string) ($user['name'] ?? ''));

            return array('id'        => (string) ($user['id'] ?? ''),
                         'login'     => sanitize(oneof((string) ($user['slug'] ?? ''), $name)),
                         'full_name' => $name,
                         'email'     => trim((string) ($user['email'] ?? '')),
                         'website'   => trim((string) ($user['website'] ?? '')),
                         'bio'       => trim((string) ($user['bio'] ?? '')),
                         'joined_at' => self::time($user['created_at'] ?? null));
        }

        /**
         * Function: content
         * Returns the part of a Ghost post that becomes its body: the HTML, or the plain text if there is no HTML.
         */
        private static function content($post) {
            $html = trim((string) ($post['html'] ?? ''));

            return ($html !== '') ? $html : (string) ($post['plaintext'] ?? '');
        }

        /**
         * Function: rows
         * Returns the rows of one of the export's tables, leaving out anything that isn't a row.
         */
        private static function rows($data, $table) {
            return array_filter(is_array($data[$table] ?? null) ? $data[$table] : array(), 'is_array');
        }

        /**
         * Function: sorted
         * Returns the rows of a table that links posts to tags or authors, in Ghost's order.
         */
        private static function sorted($rows) {
            usort($rows, fn($a, $b) => (int) ($a['sort_order'] ?? 0) <=> (int) ($b['sort_order'] ?? 0));
            return $rows;
        }
    }
