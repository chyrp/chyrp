<?php
    require "lib/Michelf/MarkdownExtra.inc.php";

    class Markdown extends Modules {
        public function __init() {
            $this->addAlias("markup_text", "markdownify", 8);
            $this->addAlias("preview", "markdownify", 8);
        }
        static function markdownify($text) {
            return \Michelf\MarkdownExtra::defaultTransform((string) $text);
        }
    }
