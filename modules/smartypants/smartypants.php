<?php

    class Smartypants extends Modules {
        public function __init() {
            $this->addAlias("markup_text", "smartify", 9);
            $this->addAlias("markup_title", "smartify", 9);
            $this->addAlias("preview", "smartify", 9);
            $this->addAlias("unmarkup_text", "stupify", 9);
            $this->addAlias("unmarkup_title", "stupify", 9);
        }
        static function smartify($text, $post = null) {
            return Markup::once('smartypants', $text, array('\Michelf\SmartyPantsTypographer', 'defaultTransform'), $post) ?? $text;
        }

	static function stupify($text, $attr = -1) {
            return \Michelf\SmartyPantsTypographer::defaultTransform($text, $attr);
        }
    }
