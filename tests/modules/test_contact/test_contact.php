<?php
    class TestContact extends Modules {
        static function contact_forms($forms) {
            $forms['booking'] = array('title' => 'Book a Table',
                                      'page' => 'test-booking',
                                      'thanks' => 'We\'ll confirm your table <b>by e-mail</b> & soon.');
            $forms['second'] = array('title' => 'Second Booking', 'page' => 'test-booking');
            return $forms;
        }

        static function contact_fields($fields, $form) {
            if ($form == 'booking')
                $fields['day'] = array('label' => 'Day', 'type' => 'date', 'required' => true, 'future' => true);

            return $fields;
        }

        static function end_content() {
            echo '<p class="test_contact_links">';
            foreach (array('booking', 'second') as $name)
                Trigger::current()->call('contact_link', $name);

            echo '</p>';
        }

        static function manage_messages_column_header() {
            echo '<th>Form</th><th colspan="2">Test</th>';
        }

        static function manage_messages_column($message) {
            echo '<td class="test_contact_form">'.fix($message->form).'</td><td colspan="2">'.(int) $message->id.'</td>';
        }

        static function view_message_end($message) {
            echo '<p class="test_contact_end">'.fix($message->form).' '.(int) $message->id.'</p>';
        }
    }
