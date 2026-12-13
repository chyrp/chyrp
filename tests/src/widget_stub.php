<?php

/*
 * A minimal model for ModelPropertiesTest: Model::grab() reads it from the
 * widgets table, named after the class.
 */

if (!class_exists('Widget', false)) {
    class Widget extends Model {
        public function __construct($id) {
            parent::grab($this, $id);
        }
    }
}
