<?php

    class Markdown extends Modules {
        public function __init() {
            $this->addAlias("markup_text", "markdownify", 8);
            $this->addAlias("preview", "markdownify", 8);
        }
        static function markdownify($text, $post = null) {
            return Markup::once('markdown', $text, array('\Michelf\MarkdownExtra', 'defaultTransform'), $post) ?? Markup::plain($text);
        }
    }
