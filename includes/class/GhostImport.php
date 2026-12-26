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
         * Whether the content that would be imported holds Ghost's placeholder for its address, or addresses of
         * Ghost's files that start at its root (/content/…), as Ghost 1 to 3 wrote them.
         *
         * Parameters:
         *     $export - The export, from <read>.
         */
        public static function needs_address($export) {
            $meta = self::meta($export['data']);

            foreach ($export['data']['posts'] as $post) {
                if (!is_array($post))
                    continue;

                $content = self::feature_image($post, $meta).self::content($post);
                $found = 0;
                self::root_files($content, '', $found);

                if (str_contains($content, self::PLACEHOLDER) or $found > 0)
                    return true;
            }

            return false;
        }

        /**
         * Function: entries
         * Returns the export's posts and pages as Chyrp would store them.
         *
         * Parameters:
         *     $export - The export, from <read>.
         *     $address - The old site's address, which takes the place of Ghost's placeholder and goes in front of
         *                addresses of Ghost's files that start at its root.
         *
         * Returns:
         *     An array of entries. Each has "type" (post or page), "title", "clean", "body", "plaintext" (whether the
         *     body came from Ghost's plain text), "status" (for a post), "public" (for a page), "pinned",
         *     "created_at" and "updated_at" (Unix times or null), "author" (or null) and "item", Ghost's post with
         *     its public tags' names as "tags". The body starts with the post's feature image, if it has one, also when
         *     "plaintext" is true.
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

            $meta = self::meta($data);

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

                $text = $body;
                $image = self::feature_image($post, $meta);

                if ($image !== '')
                    $body = ($body === '') ? $image : $image."\n".$body;

                $title = trim((string) ($post['title'] ?? ''));
                $clean = sanitize((string) ($post['slug'] ?? ''));
                $created = self::time($post['published_at'] ?? null) ?? self::time($post['created_at'] ?? null);
                $updated = self::time($post['updated_at'] ?? null);
                $status = self::status($post);
                $author = $users[$authors[$id] ?? (string) ($post['author_id'] ?? '')] ?? null;

                $entries[] = array('type'       => self::is_page($post) ? 'page' : 'post',
                                   'title'      => $title,
                                   'clean'      => ($clean !== '') ? $clean : sanitize($title),
                                   'body'       => ($address === '') ? $body : self::root_files(str_replace(self::PLACEHOLDER, $address, $body), $address),
                                   'plaintext'  => ($html === '' and $text !== ''),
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
         * Function: feature_image
         * Returns a Ghost post's feature image as a figure, with its caption if it has one, or an empty string if it
         * has none or didn't show it.
         *
         * Parameters:
         *     $post - Ghost's post.
         *     $meta - The export's posts_meta rows, by post.
         */
        private static function feature_image($post, $meta) {
            $src = trim((string) ($post['feature_image'] ?? $post['image'] ?? ''));

            if ($src === '' or !(int) ($post['show_title_and_feature_image'] ?? 1))
                return '';

            $more = $meta[(string) ($post['id'] ?? '')] ?? array();
            $alt = (string) ($post['feature_image_alt'] ?? $more['feature_image_alt'] ?? '');
            $caption = trim((string) ($post['feature_image_caption'] ?? $more['feature_image_caption'] ?? ''));

            return '<figure><img src="'.fix($src, true).'" alt="'.fix($alt, true).'">'.
                   (($caption !== '') ? '<figcaption>'.$caption.'</figcaption>' : '').
                   '</figure>';
        }

        /**
         * Function: root_files
         * Puts an address in front of the addresses of Ghost's files that start at its root (/content/…), in the
         * src, href and srcset attributes of HTML. HTML that is too large to read is returned as it is.
         *
         * Parameters:
         *     $html - The HTML.
         *     $address - The address to put in front.
         *     &$found - Counts the addresses found.
         */
        private static function root_files($html, $address, &$found = 0) {
            $attribute = function($match) use ($address, &$found) {
                $pattern = (strtolower($match[2]) == 'srcset') ? '/(^|,)(\s*)(?=\/content\/)/' : '/^(\s*)(?=\/content\/)/' ;
                $value = preg_replace_callback($pattern, fn($start) => $start[0].$address, $match[4], -1, $count);
                $found += $count;
                return $match[1].$match[3].$value.$match[3];
            };

            return preg_replace_callback('/<[a-z](?:[^\'">]++|"[^"]*+"|\'[^\']*+\')*+>/i',
                                         fn($tag) => preg_replace_callback('/(\s(src|href|srcset)\s*=\s*)(["\'])(.*?)\3/is', $attribute, $tag[0]) ?? $tag[0],
                                         $html) ?? $html;
        }

        /**
         * Function: meta
         * Returns the export's posts_meta rows, where Ghost 4 and later keep the feature image's alt text and
         * caption, by post.
         */
        private static function meta($data) {
            $meta = array();
            foreach (self::rows($data, 'posts_meta') as $row)
                $meta[(string) ($row['post_id'] ?? '')] = $row;

            return $meta;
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
