<?php
    require "lib/Netcarver/Textile/DataBag.php";
    require "lib/Netcarver/Textile/Tag.php";
    require "lib/Netcarver/Textile/Parser.php";

    class Textilize extends Modules {
        public function __init() {
            $this->textile = new \Netcarver\Textile\Parser();
            $this->addAlias("markup_text", "textile", 8);
            $this->addAlias("preview", "textile", 8);
        }
        public function textile($text) {
            return $this->textile->parse((string) $text);
        }
    }
