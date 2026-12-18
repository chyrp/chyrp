<?php
    class TestContact extends Modules {
        static function contact_forms($forms) {
            $forms['booking'] = array('title' => 'Book a Table',
                                      'page' => 'test-booking',
                                      'thanks' => 'We\'ll confirm your table <b>by e-mail</b> & soon.');
            $forms['second'] = array('title' => 'Second Booking', 'page' => 'test-booking');
            $forms['files'] = array('title' => 'Send a File');
            return $forms;
        }

        static function contact_fields($fields, $form) {
            if ($form == 'booking')
                $fields['day'] = array('label' => 'Day', 'type' => 'date', 'required' => true, 'future' => true);

            if ($form == 'files') {
                $fields['photo'] = array('label' => 'Photo', 'type' => 'file', 'required' => true, 'extensions' => array('jpg', 'png'), 'size' => 1);
                $fields['notes'] = array('label' => 'Notes', 'type' => 'file', 'extensions' => 'txt');
            }

            return $fields;
        }

        /**
         * Function: record
         * Returns the file that tells which files a message came with.
         */
        private static function record($message) {
            return INCLUDES_DIR.'/caches/test_contact_'.(int) $message->id;
        }

        static function contact_sent($message, $form) {
            $lines = array();
            foreach ($form->files as $name => $file)
                $lines[] = $name.' '.$file['name'].' '.$file['size'].' '.(is_uploaded_file($file['tmp_name']) ? sha1_file($file['tmp_name']) : 'gone');

            if ($lines)
                file_put_contents(self::record($message), implode("\n", $lines));
        }

        static function delete_contact_message($message) {
            if (is_file(self::record($message)))
                unlink(self::record($message));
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
            if (is_file(self::record($message)))
                echo '<pre class="test_contact_files">'.fix(file_get_contents(self::record($message))).'</pre>';
        }
    }
