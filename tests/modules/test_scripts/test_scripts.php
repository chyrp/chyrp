<?php
    class TestScripts extends Modules {
        static function script_data($data, $area) {
            $data['test_scripts'] = array('area' => $area, 'text' => '</script>"\'&');
            return $data;
        }
    }
