<?php

/*
 * A model for ModelCacheTest: Model::grab() reads it from the gadgets table,
 * and it can be looked up by name.
 */

if (!class_exists('Gadget', false)) {
    class Gadget extends Model {
        protected static $lookup = 'name';

        public function __construct($id, $options = array()) {
            parent::grab($this, $id, $options);
        }
    }
}
