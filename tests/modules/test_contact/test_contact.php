<?php
    class TestContact extends Modules {
        static function contact_forms($forms) {
            $forms['booking'] = array('title' => 'Book a Table');
            return $forms;
        }

        static function contact_fields($fields, $form) {
            if ($form == 'booking')
                $fields['day'] = array('label' => 'Day', 'type' => 'date', 'required' => true, 'future' => true);

            return $fields;
        }
    }
