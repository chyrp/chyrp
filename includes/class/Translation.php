<?php
    /**
     * Class: Translation
     * Reads the translated texts in a GNU gettext .mo file.
     *
     * See Also:
     *     <https://www.gnu.org/software/gettext/manual/html_node/MO-Files.html>
     */
    class Translation {
        # String: $data
        # The contents of the file.
        private $data = '';

        # String: $integer
        # The unpack() code for the file's integers.
        private $integer = 'V';

        # Array: $entries
        # Where the descriptor of each text's translation is in the file.
        private $entries = array();

        # Array: $rule
        # The number of plural forms, and the parsed expression that chooses one.
        private $rule;

        # Array: $operators
        # The binary operators of plural expressions, and how strongly they bind.
        private static $operators = array('||' => 1,
                                          '&&' => 2,
                                          '==' => 3, '!=' => 3,
                                          '<' => 4, '>' => 4, '<=' => 4, '>=' => 4,
                                          '+' => 5, '-' => 5,
                                          '*' => 6, '/' => 6, '%' => 6);

        /**
         * Function: __construct
         * Loads a .mo file. A file that can't be read has no translations.
         *
         * Parameters:
         *     $file - The path to the file. Only its first 4 MB are read.
         */
        public function __construct($file) {
            if (!is_file($file) or !is_readable($file))
                return;

            $this->data = (string) file_get_contents($file, false, null, 0, 4 * 1024 * 1024);
            $size = strlen($this->data);

            if ($size < 28 or !in_array(substr($this->data, 0, 4), array("\xde\x12\x04\x95", "\x95\x04\x12\xde")))
                return;

            if ($this->data[0] === "\x95")
                $this->integer = 'N';

            list($revision, $count, $texts, $translations) = array_values(unpack($this->integer.'4', $this->data, 4));

            if (($revision >> 16) > 1 or min($revision, $count, $texts, $translations) < 0)
                return;

            $count = min($count, intdiv($size - $texts, 8), intdiv($size - $translations, 8));

            if ($count < 1)
                return;

            $table = unpack($this->integer.($count * 2), $this->data, $texts);

            for ($i = 0; $i < $count; $i++) {
                $length = $table[$i * 2 + 1];
                $offset = $table[$i * 2 + 2];

                if (!$this->holds($offset, $length))
                    continue;

                $text = substr($this->data, $offset, strcspn($this->data, "\0", $offset, $length));
                $size -= strlen($text);

                if ($size < 0)
                    break;

                $this->entries[$text] = $translations + $i * 8;
            }
        }

        /**
         * Function: text
         * Returns the translation of a text, or the text itself if it has none.
         *
         * Parameters:
         *     $text - The text to translate.
         */
        public function text($text) {
            $translation = $this->forms($text)[0];
            return ($translation === '') ? $text : $translation ;
        }

        /**
         * Function: plural
         * Returns the translation of a text for a number, or one of the texts itself if it has none.
         *
         * Parameters:
         *     $single - The singular text.
         *     $plural - The plural text.
         *     $number - The number to judge by.
         */
        public function plural($single, $plural, $number) {
            $translation = $this->forms($single)[$this->form($number)] ?? '';

            if ($translation !== '')
                return $translation;

            return ($number != 1) ? $plural : $single ;
        }

        /**
         * Function: forms
         * Returns the translated forms of a text. The first is empty if it has none.
         *
         * Parameters:
         *     $text - The text, or the singular of a plural.
         */
        private function forms($text) {
            return explode("\0", ((string) $text === '') ? '' : $this->read((string) $text));
        }

        /**
         * Function: read
         * Returns the translation stored for a text, with all its forms.
         *
         * Parameters:
         *     $text - The text, or an empty string for the file's header.
         */
        private function read($text) {
            if (!isset($this->entries[$text]))
                return '';

            list($length, $offset) = array_values(unpack($this->integer.'2', $this->data, $this->entries[$text]));

            return $this->holds($offset, $length) ? substr($this->data, $offset, $length) : '' ;
        }

        /**
         * Function: holds
         * Checks that a string lies inside the file and ends with a NUL.
         *
         * Parameters:
         *     $offset - Where the string starts.
         *     $length - Its length, without the NUL.
         */
        private function holds($offset, $length) {
            return min($offset, $length) >= 0 and
                   $length < strlen($this->data) - $offset and
                   $this->data[$offset + $length] === "\0";
        }

        /**
         * Function: form
         * Returns which plural form to use for a number, or -1 if the file's rule doesn't give a valid one.
         *
         * Parameters:
         *     $number - The number to judge by.
         */
        private function form($number) {
            if (!isset($this->rule))
                $this->rule = self::rule($this->read(''));

            try {
                $form = self::evaluate($this->rule[1], abs(max((int) $number, -PHP_INT_MAX)));
            } catch (ArithmeticError) {
                return -1;
            }

            return ($form < $this->rule[0]) ? $form : -1 ;
        }

        /**
         * Function: rule
         * Reads the plural rule in a file's header.
         *
         * Parameters:
         *     $header - The header.
         *
         * Returns:
         *     The number of forms (10 at most) and the parsed expression (1,000 characters at most).
         *     Without a valid rule, those for Germanic languages.
         */
        private static function rule($header) {
            $pattern = '/^Plural-Forms:\h*nplurals\h*=\h*([1-9]|10)\h*;\h*plural\h*=([^;\n]{1,1000});?\s*$/m';

            if (preg_match($pattern, $header, $match))
                try {
                    preg_match_all('/[0-9]{1,18}|[=!<>]=|&&|\|\||\S/', $match[2], $tokens);
                    $expression = self::parse($tokens[0]);

                    if (empty($tokens[0]))
                        return array((int) $match[1], $expression);
                } catch (UnexpectedValueException) {}

            return array(2, array('!=', 'n', 1));
        }

        /**
         * Function: parse
         * Parses a plural expression: the part of C that gettext allows.
         *
         * Parameters:
         *     $tokens - The expression's tokens. Those that are parsed are removed.
         *     $binding - Stop at binary operators that don't bind stronger than this.
         *     $depth - How deeply this part is nested, 50 at most.
         *
         * Returns:
         *     A number, 'n', or an array of an operator and its operands.
         */
        private static function parse(&$tokens, $binding = 0, $depth = 0) {
            $token = array_shift($tokens);

            if ($depth > 50)
                throw new UnexpectedValueException('Nested too deeply.');

            if ($token === '!')
                $node = array('!', self::parse($tokens, 7, $depth + 1));
            elseif ($token === '(') {
                $node = self::parse($tokens, 0, $depth + 1);
                self::expect(')', $tokens);
            } elseif ($token === 'n' or is_numeric($token))
                $node = ($token === 'n') ? 'n' : (int) $token ;
            else
                throw new UnexpectedValueException('Expected a value.');

            while ((self::$operators[$tokens[0] ?? ''] ?? 0) > $binding) {
                $operator = array_shift($tokens);
                $node = array($operator, $node, self::parse($tokens, self::$operators[$operator], $depth + 1));
            }

            if ($binding === 0 and ($tokens[0] ?? '') === '?') {
                array_shift($tokens);
                $yes = self::parse($tokens, 0, $depth + 1);
                self::expect(':', $tokens);
                $node = array('?', $node, $yes, self::parse($tokens, 0, $depth + 1));
            }

            return $node;
        }

        /**
         * Function: expect
         * Removes the next token of a plural expression, which has to be the given one.
         *
         * Parameters:
         *     $token - The expected token.
         *     $tokens - The expression's tokens.
         */
        private static function expect($token, &$tokens) {
            if (array_shift($tokens) !== $token)
                throw new UnexpectedValueException('Expected '.$token);
        }

        /**
         * Function: evaluate
         * Calculates a parsed plural expression.
         * Throws an ArithmeticError if a part of it has no result, a negative one or one that's too large.
         *
         * Parameters:
         *     $node - The expression, from <parse>.
         *     $n - The value of n.
         */
        private static function evaluate($node, $n) {
            if (!is_array($node))
                return ($node === 'n') ? $n : $node ;

            $operator = $node[0];
            $left = self::evaluate($node[1], $n);

            if ($operator === '?')
                return self::evaluate($node[$left ? 2 : 3], $n);

            if ($operator === '!')
                return (int) !$left;

            if (($operator === '&&' and !$left) or ($operator === '||' and $left))
                return (int) ($operator === '||');

            $right = self::evaluate($node[2], $n);
            $result = match ($operator) {
                '||', '&&' => (bool) $right,
                '==' => $left === $right,
                '!=' => $left !== $right,
                '<' => $left < $right,
                '>' => $left > $right,
                '<=' => $left <= $right,
                '>=' => $left >= $right,
                '+' => $left + $right,
                '-' => $left - $right,
                '*' => $left * $right,
                '/' => intdiv($left, $right),
                '%' => $left % $right
            };

            if (is_float($result) or $result < 0)
                throw new ArithmeticError('Out of range.');

            return (int) $result;
        }
    }
