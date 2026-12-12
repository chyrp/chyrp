<?php
    require "lib/Michelf/SmartyPantsTypographer.inc.php";

    class Smartypants extends Modules {
        public function __init() {
            $this->addAlias("markup_text", "smartify", 9);
            $this->addAlias("markup_title", "smartify", 9);
            $this->addAlias("preview", "smartify", 9);
            $this->addAlias("unmarkup_text", "stupify", 9);
            $this->addAlias("unmarkup_title", "stupify", 9);
        }
        static function smartify($text) {
            return \Michelf\SmartyPantsTypographer::defaultTransform($text);
        }

	static function stupify($text, $attr = -1) {
            return \Michelf\SmartyPantsTypographer::defaultTransform($text, $attr);
        }
    }
