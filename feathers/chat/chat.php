<?php
    class Chat extends Feathers implements Feather {
        # String: TAG
        # A pattern for the HTML tags that a line can have. Anything else in angle brackets is text.
        const TAG = '<\/?(?:a|abbr|audio|b|bdi|bdo|big|br|cite|code|data|del|dfn|em|embed|font|i|iframe|img|ins|kbd|mark|object|param|picture|'.
                    'q|rp|rt|ruby|s|samp|small|source|span|strike|strong|sub|sup|time|tt|u|var|video|wbr)(?=[\s\/>])(?:"[^"]*"|\'[^\']*\'|[^"\'>])*+>';

        public function __init() {
            $this->setField(array("attr" => "title",
                                  "type" => "text",
                                  "label" => __("Title", "chat"),
                                  "optional" => true,
                                  "bookmarklet" => "title"));
            $this->setField(array("attr" => "dialogue",
                                  "type" => "text_block",
                                  "label" => __("Dialogue", "chat"),
                                  "preview" => true,
                                  "help" => "chat_dialogue",
                                  "bookmarklet" => "selection"));

            $this->customFilter("dialogue", "format_dialogue");

            $this->setFilter("title", array("markup_title", "markup_post_title"));
            $this->setFilter("dialogue", array("markup_text", "markup_post_text"));

            $this->respondTo("preview_chat", "format_dialogue");
            $this->respondTo("help_chat_dialogue", "help");
        }

        public function submit() {
            if (empty($_POST['dialogue']))
                error(__('Error'), __("Dialogue can't be blank."), array(), 400);

            fallback($_POST['slug'], sanitize($_POST['title']));

            return Post::add(array("title" => $_POST['title'],
                                   "dialogue" => $_POST['dialogue']),
                             $_POST['slug'],
                             Post::check_url($_POST['slug']));
        }

        public function update($post) {
            if (empty($_POST['dialogue']))
                error(__('Error'), __("Dialogue can't be blank."), array(), 400);

            $post->update(array("title" => $_POST['title'],
                                "dialogue" => $_POST['dialogue']));
        }

        public function title($post) {
            if (trim((string) $post->title) !== '')
                return $post->title;

            foreach (self::lines(oneof($post->dialogue_unformatted, $post->dialogue)) as $line)
                return trim(fix($line['open'].$line['name'].$line['close']).' '.strip_tags(self::escape($line['text'])));

            return '';
        }

        public function excerpt($post) {
            return $post->dialogue;
        }

        public function feed_content($post) {
            return $post->dialogue;
        }

        /**
         * Function: lines
         * Splits a dialogue into its lines, without the times in front of them.
         *
         * Parameters:
         *     $text - The dialogue, as plain text or as the paragraphs the visual editor made of it.
         *
         * Returns:
         *     An array with the name, what's before and after it ("<" and ">", or ":"), the address in
         *     parentheses behind it, whether it's "(me)", and the text of each line. A line without a
         *     name has an empty one.
         */
        private static function lines($text) {
            $lines = array();

            $html = (bool) preg_match('/^\s*<(p|div|h[1-6]|ul|ol|blockquote|pre)\b[^>]*>/i', $text);
            if ($html)
                $text = preg_replace('/<br\s*\/?>|<\/?(p|div|h[1-6]|ul|ol|li|blockquote|pre|hr)\b[^>]*>/i', "\n", $text);

            foreach (preg_split('/\r\n|\r|\n/', $text) as $line) {
                $line = trim(preg_replace('/^\s*[\[\(]?[0-9]{1,2}:[0-9]{2}(:[0-9]{2})?\s*(pm|am)?[\]|\)]?\s*/i', '', $line));
                if ($line === '' or preg_match('/^(<|&lt;)!--.*--(>|&gt;)$/', $line))
                    continue;

                $found = array('open' => '', 'name' => '', 'close' => '', 'address' => '', 'me' => false, 'text' => $line);

                if (preg_match('/^(<|&lt;)((?:(?!&gt;)[^<>])+)(>|&gt;)\s*(.*)$/', $line, $match) and
                    !($match[1] === '<' and ($html or preg_match('/^(br|hr|img|wbr)\b|=["\']/i', $match[2]) or stripos($line, '</'.$match[2].'>') !== false)))
                    list(, $found['open'], $found['name'], $found['close'], $found['text']) = $match;
                elseif (preg_match('/^((?>'.self::TAG.'|\([^)]*\)|[^:])+?):(?!\/\/)(?!(?<=[0-9]:)[0-9])\s*(.*)$/i', $line, $match)) {
                    list(, $found['name'], $found['text']) = $match;
                    $found['close'] = ':';

                    if ($tags = preg_match_all('/'.self::TAG.'/i', $found['name'])) {
                        $found['name'] = preg_replace('/'.self::TAG.'/i', '', $found['name']);
                        if ($tags != 2 * substr_count($match[1], '</'))
                            $found['text'] = ltrim(preg_replace('/'.self::TAG.'/i', '', $found['text']));
                    }
                }

                if (preg_match('/\s*\(([^\)]+)\)$/', $found['name'], $attribution)) {
                    $found['name'] = str_replace($attribution[0], '', $found['name']);
                    if ($attribution[1] == 'me')
                        $found['me'] = true;
                    else
                        $found['address'] = $attribution[1];
                }

                $lines[] = $found;
            }

            return $lines;
        }

        /**
         * Function: escape
         * Escapes text once: entities and HTML tags in it stay what they are.
         *
         * Parameters:
         *     $text - The text.
         */
        private static function escape($text) {
            $parts = preg_split('/('.self::TAG.'|<!--.*?-->)/i', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
            foreach ($parts as $index => $part)
                if ($index % 2 == 0)
                    $parts[$index] = fix($part);

            return implode('', $parts);
        }

        public function format_dialogue($text, $post = null) {
            if ($post instanceof Post)
                $post->dialogue_unformatted = $text;

            $return = '<ul class="dialogue">';
            $my_name = null;
            $links = array();

            foreach (self::lines($text) as $count => $line) {
                $name = $line['name'];
                if ($line['me'])
                    $my_name = $name;
                elseif ($line['address'] !== '')
                    $links[$name] = $line['address'];

                $return.= '<li class="'.($count % 2 ? 'even' : 'odd').(($name !== '' and $name === $my_name) ? ' me' : '').'">';

                if ($name !== '') {
                    $label = fix($name);
                    if (!empty($links[$name]))
                        $label = safe_html('<a href="'.fix($links[$name], true).'">').$label.'</a>';

                    $return.= '<span class="label">'.fix($line['open']).$label.fix($line['close']).'</span> ';
                }

                $return.= self::escape($line['text'])."\n</li>";
            }
            $return.= '</ul>';

            # If they're previewing.
            if (!$post instanceof Post)
                $return = preg_replace("/(<li class=\"(even|odd) me\"><span class=\"label\">)(.+)(<\/span> (.+)\n<\/li>)/", "\\1<strong>\\3</strong>\\4", $return);

            return $return;
        }

        public function help() {
            $title = __("Dialogue Formatting", "chat");

            $body = "<p>".__("To give yourself a special CSS class, append \" (me)\" to your username, like so:", "chat")."</p>\n";
            $body.= "<ul class=\"list\">\n";
            $body.= "\t<li>&quot;&lt;Alex&gt;&quot; &rarr; &quot;&lt;Alex (me)&gt;&quot;</li>\n";
            $body.= "\t<li>&quot;Alex:&quot; &rarr; &quot;Alex (me):&quot;</li>\n";
            $body.= "</ul>\n";
            $body.= "<p>".__("This only has to be done to the first occurrence of the username.", "chat")."</p>";

            $body.= "<p>".__("To attribute a name to a URL, append the URL in parentheses, preceded by a space, to the username:", "chat")."</p>\n";
            $body.= "<ul class=\"list\">\n";
            $body.= "\t<li>&quot;&lt;John&gt;&quot; &rarr; &quot;&lt;John (http://example.com/)&gt;&quot;</li>\n";
            $body.= "\t<li>&quot;John:&quot; &rarr; &quot;John (http://example.com/):&quot;</li>\n";
            $body.= "</ul>\n";
            $body.= "<p>".__("This also only has to be done to the first occurrence of the username. It cannot be combined with attributing someone as yourself (because they're already at your site anyway).", "chat")."</p>";

            return array($title, $body);
        }
    }
