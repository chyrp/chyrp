<?php
    /**
     * File: Helpers: Text
     * Escaping, sanitising and formatting text and values.
     */

    /**
     * Function: emote
     * Converts emoticon symbols to the correct Unicode counterpart.
     *
     * Parameters:
     *     $text - The body of the post/page to parse.
     *     $post - The <Post>, if it's one.
     */
    function emote($text, $post = null) {
        static $emoji, $pattern;

        if (!isset($pattern)) {
            $emoji = array(':angry:' => '&#x1f620;',
                           ':blush:' => '&#x1f633;',
                           ':bored:' => '&#x1f629;',
                           'B)'      => '&#x1f60e;',
                           '8)'      => '&#x1f60e;',
                           ':\'('    => '&#x1f622;',
                           ':cry:'   => '&#x1f622;',
                           ':3'      => '&#x1f638;',
                           '^_^'     => '&#x1f601;',
                           'x_x'     => '&#x1f635;',
                           '>:-)'    => '&#x1f608;',
                           'o:-)'    => '&#x1f607;',
                           ':-*'     => '&#x1f618;',
                           ':-|'     => '&#x1f611;',
                           ':-\\'    => '&#x1f615;',
                           ':-/'     => '&#x1f615;',
                           ':-s'     => '&#x1f616;',
                           ':-D'     => '&#x1f603;',
                           ':D'      => '&#x1f603;',
                           '=D'      => '&#x1f603;',
                           '<3'      => '&#x1f60d;',
                           ':love:'  => '&#x1f60d;',
                           ':P'      => '&#x1f61b;',
                           ':-P'     => '&#x1f61b;',
                           ':p'      => '&#x1f61b;',
                           ':-p'     => '&#x1f61b;',
                           ':ooo:'   => '&#x1f62e;',
                           ':-('     => '&#x1f61f;',
                           ':('      => '&#x1f61f;',
                           '=('      => '&#x1f61f;',
                           ':O'      => '&#x1f632;',
                           ':-O'     => '&#x1f632;',
                           ':)'      => '&#x1f600;',
                           ':-)'     => '&#x1f600;',
                           '=)'      => '&#x1f60a;',
                           ':->'     => '&#x1f60f;',
                           ':>'      => '&#x1f60f;',
                           'O_O'     => '&#x1f632;',
                           ':-x'     => '&#x1f636;',
                           ';-)'     => '&#x1f609;',
                           ';)'      => '&#x1f609;');

            foreach ($emoji as $key => $value)
                if (strpbrk($key, '<>') !== false)
                    $emoji[fix($key)] = $value;

            uksort($emoji, fn($a, $b) => strlen($b) <=> strlen($a));

            $emoticons = array();
            foreach (array_keys($emoji) as $key)
                $emoticons[] = ((ctype_alnum($key[0]) or ctype_alnum(substr($key, -1))) ? '(?<![A-Za-z0-9])' : '').
                               preg_quote($key, '/').
                               (ctype_alnum(substr($key, -1)) ? '(?![A-Za-z0-9])' : '');

            $pattern = '/((?is:<!--.*?-->|<[a-z\/!?](?:"[^"]*"|\'[^\']*\'|[^"\'>])*>))|'.
                       '(?i:\\b[a-z][a-z0-9+.-]*:\/\/|\\bwww\.|\\bmailto:)[^\\s<>"]*|'.
                       implode('|', $emoticons).'|&#?[A-Za-z0-9]+;/';
        }

        return Markup::once('emoji', $text, function($text) use ($emoji, $pattern) {
            $inside = 0;

            return preg_replace_callback($pattern, function($match) use ($emoji, &$inside) {
                if (isset($match[1])) {
                    if (preg_match('/^<(\/?)(code|pre|kbd|samp|script|style|textarea)\b/i', $match[1], $tag))
                        $inside = max(0, $inside + ($tag[1] ? -1 : 1));

                    return $match[1];
                }

                return (!$inside and isset($emoji[$match[0]])) ? '<span class="emoji">'.$emoji[$match[0]].'</span>' : $match[0] ;
            }, $text);
        }, $post) ?? $text;
    }

    /**
     * Function: fix
     * Returns a HTML-sanitized version of a string.
     *
     * Parameters:
     *     $string - String to fix.
     *     $quotes - Encode quotes?
     *     $double - Encode encoded?
     */
    function fix($string, $quotes = false, $double = false) {
        $quotes = ($quotes) ? ENT_QUOTES : ENT_NOQUOTES ;
        return htmlspecialchars((string) $string, $quotes, 'utf-8', $double);
    }

    /**
     * Function: plain_html
     * Returns a text as HTML that shows it as it is, with its paragraphs. Only the first megabyte of a longer text is shown.
     *
     * Parameters:
     *     $text - The text.
     */
    function plain_html($text) {
        if (strlen($text) > 1000000)
            $text = substr($text, 0, 1000000).'…';

        $text = htmlspecialchars(trim(str_replace(array("\r\n", "\r"), "\n", $text)), ENT_NOQUOTES | ENT_SUBSTITUTE, 'utf-8', false);

        return '<p>'.(preg_replace('/\n[ \t\n]*\n/', "</p>\n\n<p>", $text) ?? $text)."</p>\n";
    }

    /**
     * Function: plain_text
     * Returns HTML as text for a terminal: without its tags, and with its entities as the characters they stand for.
     *
     * Parameters:
     *     $html - The HTML.
     */
    function plain_text($html) {
        return html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5, 'utf-8');
    }

    /**
     * Function: fix_xml
     * Returns a string of HTML text as text for XML, which doesn't know HTML's named entities.
     *
     * Parameters:
     *     $string - String to convert.
     */
    function fix_xml($string) {
        return fix(html_entity_decode((string) $string, ENT_QUOTES | ENT_HTML5, 'utf-8'), true, true);
    }

    /**
     * Function: unfix
     * Returns the reverse of fix().
     *
     * Parameters:
     *     $string - String to unfix.
     */
    function unfix($string) {
        return htmlspecialchars_decode($string, ENT_QUOTES);
    }

    /**
     * Function: xml_text
     * Returns a string as text for an XML file, which reads back exactly the same.
     * Characters that XML doesn't allow are replaced.
     *
     * Parameters:
     *     $string - The string.
     */
    function xml_text($string) {
        $text = htmlspecialchars((string) $string, ENT_QUOTES | ENT_SUBSTITUTE | ENT_DISALLOWED | ENT_XML1, 'utf-8');
        return str_replace("\r", '&#13;', $text);
    }

    /**
     * Function: sanitize_html
     * Sanitize html to disable scripts and obnoxious attributes.
     *
     * Parameters:
     *     $text - String to sanitize.
     */
    function sanitize_html($text) {
        $text = preg_replace("/<([a-z][a-z0-9]*)[^>]*?(\/?)>/i","<$1$2>", $text);
        $text = preg_replace("/<script[^>]*?>/i","&lt;script&gt;", $text);
        $text = preg_replace("/<\/script[^>]*?>/i","&lt;/script&gt;", $text);
        return $text;
    }

    /**
     * Function: harmless_html
     * Keeps only harmless HTML in a text for a post, also after Markdown or Textile.
     * Text, lists, quotes, code, tables, links and images are kept.
     *
     * Parameters:
     *     $value - The text to clean.
     */
    function harmless_html($value) {
        $value = safe_html(harmless_tags(preg_replace('/<(?![a-z\/!?])/i', '&lt;', (string) $value)));

        $value = preg_replace_callback('/<[a-z\/][^>]*>|"/i', function($match) { return ($match[0] === '"') ? '&quot;' : $match[0]; }, $value);

        # Read More's markers
        $value = str_ireplace(array('&lt;!--', 'e51b2b9a58824dd068d8777ec6e97e4d'), array('&lt;&#33;--', ' '), $value);

        # Markdown's links and attributes, and Textile's styles
        if (preg_match('/\]\s*[\[(:]/', $value))
            $value = str_replace('[', '&#91;', $value);
        if (preg_match('/\{[^{}]*[=:&]/', $value))
            $value = str_replace('{', '&#123;', $value);

        return $value;
    }

    /**
     * Function: harmless_tags
     * Removes scripts and styles from HTML, and every tag that isn't for text, lists,
     * quotes, code, tables, links or images. The text inside other tags is kept.
     *
     * Parameters:
     *     $html - The HTML to clean.
     */
    function harmless_tags($html) {
        return strip_tags(preg_replace('/<(script|style)\b.*?<\/\1\s*>/is', '', (string) $html),
                          '<a><abbr><b><blockquote><br><caption><cite><code><dd><del><dfn><div><dl><dt><em><figcaption><figure>'.
                          '<h1><h2><h3><h4><h5><h6><hr><i><img><ins><kbd><li><mark><ol><p><pre><q><s><samp><small><span>'.
                          '<strong><sub><sup><table><tbody><td><tfoot><th><thead><tr><u><ul><var>');
    }

    /**
     * Function: safe_html
     * Rebuilds the tags in HTML with only the attributes that text markup and
     * comment HTML need, and only web, mail and relative addresses.
     *
     * Parameters:
     *     $html - The HTML to clean, such as a comment after Markdown or Textile.
     *
     * Returns:
     *     The HTML without event handlers, styles or other attributes, without
     *     links or sources that use schemes such as javascript:, and with ids
     *     and classes only for footnotes.
     */
    function safe_html($html) {
        $allowed = array('href', 'src', 'cite', 'alt', 'title', 'id', 'class', 'role', 'lang', 'dir',
                         'colspan', 'rowspan', 'align', 'start', 'width', 'height');
        $addresses = array('href', 'src', 'cite');

        return preg_replace_callback('/<([a-z][a-z0-9]*)((?:"[^"]*"|\'[^\']*\'|[^"\'>])*)>|<(?=[a-z])/i', function ($tag) use ($allowed, $addresses) {
            if (!isset($tag[1]))
                return '&lt;';

            preg_match_all('/\G[\s\/]*([^\s=\/>"\']+)(?:\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>"\']*))?/', $tag[2], $attributes, PREG_SET_ORDER);

            $rebuilt = '<'.$tag[1];
            $seen = array();
            foreach ($attributes as $attribute) {
                $name = strtolower($attribute[1]);
                if (!in_array($name, $allowed, true) or isset($seen[$name]))
                    continue;

                $seen[$name] = true;
                $value = html_entity_decode(trim(isset($attribute[2]) ? $attribute[2] : '', '"\''), ENT_QUOTES | ENT_HTML5, 'UTF-8');

                if (in_array($name, $addresses, true) and
                    preg_match('/^([a-z][a-z0-9+.-]*):/i', preg_replace('/[\x00-\x20\x7f]+/', '', $value), $scheme) and
                    !in_array(strtolower($scheme[1]), array('http', 'https', 'mailto'), true))
                    continue;

                if (($name === 'id' and !preg_match('/^fn[\w:.-]*$/i', $value)) or
                    ($name === 'class' and !preg_match('/^footnote[\w-]*$/i', $value)))
                    continue;

                $rebuilt.= ' '.$name.'="'.fix($value, true, true).'"';
            }

            return $rebuilt.(preg_match('/\/\s*$/', $tag[2]) ? ' />' : '>');
        }, $html);
    }

    /**
     * Function: sanitize
     * Returns a sanitized string, typically for URLs.
     *
     * Parameters:
     *     $string - The string to sanitize.
     *     $force_lowercase - Force the string to lowercase?
     *     $anal - If set to *true*, will remove all non-alphanumeric characters.
     *     $trunc - Number of bytes to truncate to (default 100, 0 to disable).
     */
    function sanitize($string, $force_lowercase = true, $anal = false, $trunc = 100) {
        $strip = array("~", "`", "!", "@", "#", "$", "%", "^", "&", "*", "(", ")", "_", "=", "+", "[", "{", "]",
                       "}", "\\", "|", ";", ":", "\"", "'", "&#8216;", "&#8217;", "&#8220;", "&#8221;", "&#8211;", "&#8212;",
                       "—", "–", ",", "<", ".", ">", "/", "?");
        $clean = trim(str_replace($strip, "", strip_tags($string)));
        $clean = preg_replace('/\s+/', "-", $clean);
        $clean = ($anal ? preg_replace("/[^a-zA-Z0-9]/", "", $clean) : $clean);

        if ($force_lowercase)
            $clean = (function_exists('mb_strtolower') ? mb_strtolower($clean, 'UTF-8') : strtolower($clean));

        if (!$trunc)
            return $clean;

        # A continuation byte at the cut would leave an incomplete UTF-8 character.
        while ($trunc and isset($clean[$trunc]) and (ord($clean[$trunc]) & 0xC0) === 0x80)
            $trunc--;

        return substr($clean, 0, $trunc);
    }

    /**
     * Function: normalize
     * Attempts to normalize all newlines and whitespace into single spaces.
     *
     * Parameters:
     *     $string - The string to normalize.
     *
     * Returns:
     *     The normalized string.
     */
    function normalize($string) {
        return trim(preg_replace('/\s+/', ' ', $string));
    }

    /**
     * Function: truncate
     * Truncates a string to the given length, optionally taking into account HTML tags, and/or keeping words in tact.
     *
     * Parameters:
     *     $text - String to shorten.
     *     $length - Length to truncate to, in characters.
     *     $ending - What to place at the end, e.g. "...".
     *     $exact - Break words?
     *     $html - Auto-close cut-off HTML tags?
     *
     * Author:
     *     CakePHP team, code style modified.
     */
    function truncate($text, $length = 100, $ending = "...", $exact = false, $html = false) {
        if (is_array($ending))
            extract($ending);

        $multibyte = function_exists('mb_substr');
        $count = function($string) use ($multibyte) {
            return $multibyte ? mb_strlen($string, 'UTF-8') : strlen($string);
        };
        $cut = function($string, $length) use ($multibyte) {
            return $multibyte ? mb_substr($string, 0, $length, 'UTF-8') : substr($string, 0, $length);
        };

        if ($html) {
            if ($count(preg_replace('/<[^>]+>/', '', $text)) <= $length)
                return $text;

            $total_length = $count($ending);
            $openTags = array();
            $truncate = "";
            for ($offset = 0; preg_match('/(<\/?([\w+]+)[^>]*>)?([^<>]*)/', $text, $tag, 0, $offset); $offset+= max(strlen($tag[0]), 1)) {
                if (!preg_match('/img|br|input|hr|area|base|basefont|col|frame|isindex|link|meta|param/s', $tag[2])
                    and preg_match('/<[\w]+[^>]*>/s', $tag[0]))
                    array_unshift($openTags, $tag[2]);
                elseif (preg_match('/<\/([\w]+)[^>]*>/s', $tag[0], $closeTag)) {
                    $pos = array_search($closeTag[1], $openTags);
                    if ($pos !== false)
                        array_splice($openTags, $pos, 1);
                }

                $truncate .= $tag[1];

                $content_length = $count(preg_replace('/&[0-9a-z]{2,8};|&#[0-9]{1,7};|&#x[0-9a-f]{1,6};/i', ' ', $tag[3]));
                if ($content_length + $total_length > $length) {
                    $left = $length - $total_length;
                    $entities_length = 0;
                    if (preg_match_all("/&[0-9a-z]{2,8};|&#[0-9]{1,7};|&#x[0-9a-f]{1,6};/i", $tag[3], $entities, PREG_OFFSET_CAPTURE))
                        foreach ($entities[0] as $entity)
                            if ($count(substr($tag[3], 0, $entity[1])) + 1 - $entities_length <= $left) {
                                $left--;
                                $entities_length += strlen($entity[0]);
                            } else
                                break;

                    $truncate .= $cut($tag[3], $left + $entities_length);

                    break;
                } else {
                    $truncate .= $tag[3];
                    $total_length += $content_length;
                }

                if ($total_length >= $length)
                    break;
            }
        } else {
            if ($count($text) <= $length)
                return $text;
            else
                $truncate = $cut($text, $length - $count($ending));
        }

        if (!$exact) {
            $spacepos = strrpos($truncate, " ");

            # Without a space to break at, cut where the length ends.
            if ($spacepos !== false) {
                if ($html) {
                    $bits = substr($truncate, $spacepos);
                    preg_match_all('/<\/([a-z]+)>/', $bits, $droppedTags, PREG_SET_ORDER);
                    if (!empty($droppedTags))
                        foreach ($droppedTags as $closingTag)
                            if (!in_array($closingTag[1], $openTags))
                                array_unshift($openTags, $closingTag[1]);
                }

                $truncate = substr($truncate, 0, $spacepos);
            }
        }

        $truncate .= $ending;

        if ($html)
            foreach ($openTags as $tag)
                $truncate .= '</'.$tag.'>';

        return $truncate;
    }

    /**
     * Function: camelize
     * Converts a given string to camel-case.
     *
     * Parameters:
     *     $string - The string to camelize.
     *     $keep_spaces - Whether or not to convert underscores to spaces or remove them.
     *
     * Returns:
     *     A CamelCased string.
     *
     * See Also:
     *     <decamelize>
     */
    function camelize($string, $keep_spaces = false) {
        $lower = strtolower($string);
        $deunderscore = str_replace("_", " ", $lower);
        $dehyphen = str_replace("-", " ", $deunderscore);
        $final = ucwords($dehyphen);

        if (!$keep_spaces)
            $final = str_replace(" ", "", $final);

        return $final;
    }

    /**
     * Function: decamelize
     * Decamelizes a string.
     *
     * Parameters:
     *     $string - The string to decamelize.
     *
     * Returns:
     *     A de_camel_cased string.
     *
     * See Also:
     *     <camelize>
     */
    function decamelize($string) {
        return strtolower(preg_replace("/([a-z])([A-Z])/", "\\1_\\2", $string));
    }

    /**
     * Function: selected
     * If $val1 == $val2, outputs or returns @ selected="selected"@
     *
     * Parameters:
     *     $val1 - First value.
     *     $val2 - Second value.
     *     $return - Return @ selected="selected"@ instead of outputting it
     */
    function selected($val1, $val2, $return = false) {
        if ($val1 == $val2)
            if ($return)
                return ' selected="selected"';
            else
                echo ' selected="selected"';
    }

    /**
     * Function: checked
     * If $val == 1 (true), outputs ' checked="checked"'
     *
     * Parameters:
     *     $val - Value to check.
     */
    function checked($val) {
        if ($val == 1) echo ' checked="checked"';
    }

    /**
     * Function: fallback
     * Sets a given variable if it is not set.
     *
     * The last of the arguments or the first non-empty value will be used.
     *
     * Parameters:
     *     &$variable - The variable to return or set.
     *
     * Returns:
     *     The value of whatever was chosen.
     */
    function fallback(&$variable) {
        if (is_bool($variable))
            return $variable;

        $set = (!isset($variable) or (is_string($variable) and trim($variable) === "") or $variable === array());

        $args = func_get_args();
        array_shift($args);
        if (count($args) > 1) {
            foreach ($args as $arg) {
                $fallback = $arg;

                if (isset($arg) and (!is_string($arg) or (is_string($arg) and trim($arg) !== "")) and $arg !== array())
                    break;
            }
        } else
            $fallback = isset($args[0]) ? $args[0] : null ;

        if ($set)
            $variable = $fallback;

        return $set ? $fallback : $variable ;
    }

    /**
     * Function: form_number
     * Returns a whole number typed into a form as an integer, or @null@ if nothing was typed.
     * Anything else is returned as it is.
     *
     * Parameters:
     *     $value - The value sent.
     */
    function form_number($value) {
        if (!is_string($value))
            return $value;

        if ($value === '')
            return null;

        return ctype_digit($value) ? (int) $value : $value;
    }

    /**
     * Function: oneof
     * Returns the first argument that is set and non-empty.
     *
     * It will guess where to stop based on the types of the arguments, e.g. "" has priority over array() but not 1.
     */
    function oneof() {
        $last = null;
        $args = func_get_args();
        foreach ($args as $index => $arg) {
            if (!isset($arg) or (is_string($arg) and trim($arg) === "") or $arg === array() or (is_object($arg) and empty($arg)) or ($arg === "0000-00-00 00:00:00"))
                $last = $arg;
            else
                return $arg;

            if ($index + 1 == count($args))
                break;

            $next = $args[$index + 1];

            $incomparable = ((is_array($arg) and !is_array($next)) or        # This is a big check but it should cover most "incomparable" cases.
                             (!is_array($arg) and is_array($next)) or        # Using simple type comparison wouldn't work too well, for example
                             (is_object($arg) and !is_object($next)) or      # when "" would take priority over 1 in oneof("", 1) because they're
                             (!is_object($arg) and is_object($next)) or      # different types.
                             (is_resource($arg) and !is_resource($next)) or
                             (!is_resource($arg) and is_resource($next)));

            if (isset($arg) and isset($next) and $incomparable)
                return $arg;
        }

        return $last;
    }

    /**
     * Function: match_it
     * Try to match a string against an array of regular expressions.
     *
     * Parameters:
     *     $try - An array of regular expressions, or a single regular expression.
     *     $haystack - The string to test.
     *
     * Returns:
     *     Whether or not the match succeeded.
     */
    function match_it($try, $haystack) {
        if (is_string($try))
            return (bool) preg_match($try, $haystack);

        foreach ($try as $needle)
            if (preg_match($needle, $haystack))
                return true;

        return false;
    }

    /**
     * Function: xml2arr
     * Recursively converts a SimpleXML object (and children) to an array.
     *
     * Parameters:
     *     $parse - The SimpleXML object to convert into an array.
     */
    function xml2arr($parse) {
        if (empty($parse))
            return "";

        $parse = (array) $parse;

        foreach ($parse as &$val)
            if ($val instanceof SimpleXMLElement)
                $val = xml2arr($val);

        return $parse;
    }

    /**
     * Function: arr2xml
     * Recursively adds an array (or object I guess) to a SimpleXML object.
     *
     * Parameters:
     *     &$object - The SimpleXML object to modify.
     *     $data - The data to add to the SimpleXML object.
     */
    function arr2xml(&$object, $data) {
        foreach ($data as $key => $val) {
            if (is_int($key) and (empty($val) or (is_string($val) and trim($val) == ""))) {
                unset($data[$key]);
                continue;
            }

            if (is_array($val)) {
                if (in_array(0, array_keys($val))) { # Numeric-indexed things need to be added as duplicates
                    foreach ($val as $dup) {
                        $xml = $object->addChild($key);
                        arr2xml($xml, $dup);
                    }
                } else {
                    $xml = $object->addChild($key);
                    arr2xml($xml, $val);
                }
            } else
                $object->addChild($key, fix($val, false, false));
        }
    }

    /**
     * Function: list_notate
     * Notates an array as a list of things.
     *
     * Parameters:
     *     $array - An array of things to notate.
     *     $quotes - Wrap quotes around strings?
     *
     * Returns:
     *     A string like "foo, bar, and baz".
     */
    function list_notate($array, $quotes = false) {
        $count = 0;
        $items = array();
        foreach ($array as $item) {
            $string = (is_string($item) and $quotes) ? "&#8220;".$item."&#8221;" : $item ;
            if (count($array) == ++$count and $count !== 1)
                $items[] = __("and ").$string;
            else
                $items[] = $string;
        }

        return (count($array) == 2) ? implode(" ", $items) : implode(", ", $items) ;
    }

    /**
     * Function: comma_sep
     * Convert a comma-seperated string into an array of the listed values.
     *
     * Parameters:
     *     $string - The comma-separated string.
     */
    function comma_sep($string) {
        $commas = explode(",", $string);
        $trimmed = array_map("trim", $commas);
        $cleaned = array_diff(array_unique($trimmed), array(""));
        return $cleaned;
    }
