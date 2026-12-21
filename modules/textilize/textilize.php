<?php

    class Textilize extends Modules {
        public function __init() {
            $this->textile = new \Netcarver\Textile\Parser();
            $this->addAlias("markup_text", "textile", 8);
            $this->addAlias("preview", "textile", 8);
        }
        public function textile($text, $post = null) {
            return Markup::once('textile', $text, array($this->textile, 'parse'), $post) ?? Markup::plain($text);
        }
    }
