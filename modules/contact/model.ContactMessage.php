<?php
    /**
     * Class: ContactMessage
     * A message sent with a contact form.
     *
     * See Also:
     *     <Model>
     */
    class ContactMessage extends Model {
        public $id;
        public $form = 'contact';
        public $name = '';
        public $email = '';
        public $message = '';
        public $fields = '';
        public $page = '';
        public $user_id = 0;
        public $sender = '';
        public $emailed = 0;
        public $seen = 0;
        public $created_at;
        public $no_results = false;

        /**
         * Function: __construct
         * See Also:
         *     <Model::grab>
         */
        public function __construct($message_id, $options = array()) {
            $options['from'] = 'contact_messages';
            parent::grab($this, $message_id, $options);
        }

        /**
         * Function: find
         * See Also:
         *     <Model::search>
         */
        static function find($options = array(), $options_for_object = array()) {
            $options['from'] = 'contact_messages';
            return parent::search(self::class, $options, $options_for_object);
        }

        /**
         * Function: add
         * Saves a message.
         *
         * Calls the @add_contact_message@ trigger with the new <ContactMessage>.
         *
         * Parameters:
         *     $values - The columns of the message.
         *
         * Returns:
         *     The new <ContactMessage>.
         */
        static function add($values) {
            $sql = SQL::current();
            $sql->insert('contact_messages',
                         array_merge(array('form' => 'contact',
                                           'name' => '',
                                           'email' => '',
                                           'message' => '',
                                           'fields' => '[]',
                                           'page' => '',
                                           'user_id' => 0,
                                           'sender' => '',
                                           'emailed' => 0,
                                           'seen' => 0,
                                           'created_at' => datetime()), $values));

            $message = new self($sql->latest('contact_messages'));

            Trigger::current()->call('add_contact_message', $message);

            return $message;
        }

        /**
         * Function: delete
         * Deletes a message.
         *
         * Calls the @delete_contact_message@ trigger with the <ContactMessage> first.
         *
         * Parameters:
         *     $message_id - The ID of the message.
         */
        static function delete($message_id) {
            $message = new self((int) $message_id);
            if ($message->no_results)
                return false;

            Trigger::current()->call('delete_contact_message', $message);

            SQL::current()->delete('contact_messages', array('id' => $message->id));
            unset(Model::$caches['contactmessage'][$message->id]);
            return true;
        }

        /**
         * Function: expire
         * Deletes messages that are older than the settings allow, and forgets who sent the ones from before yesterday.
         */
        static function expire() {
            $sql = SQL::current();
            $sql->update('contact_messages',
                         array('created_at <' => datetime(time() - 86400), 'sender not' => ''),
                         array('sender' => ''));

            $days = (int) Config::current()->contact_keep_days;
            if ($days < 1)
                return;

            $old = $sql->select('contact_messages', 'id', array('created_at <' => datetime(time() - $days * 86400)), 'id ASC', array(), 500);
            foreach ($old->fetchAll() as $row)
                self::delete($row['id']);
        }

        /**
         * Function: mark
         * Changes the "emailed" or "seen" mark of the message.
         */
        public function mark($column, $value = 1) {
            $this->$column = $value;
            SQL::current()->update('contact_messages', array('id' => $this->id), array($column => $value));
            unset(Model::$caches['contactmessage'][$this->id]);
        }

        /**
         * Function: answers
         * Returns the answers to the fields that other modules added, each with its "label" and "text".
         */
        public function answers() {
            $answers = json_decode((string) $this->fields, true);
            return is_array($answers) ? array_values(array_filter($answers, 'is_array')) : array() ;
        }

        /**
         * Function: excerpt
         * Returns the start of the message, on one line.
         */
        public function excerpt() {
            $text = trim(preg_replace('/\s+/u', ' ', (string) $this->message));
            return (mb_strlen($text, 'UTF-8') > 80) ? rtrim(mb_substr($text, 0, 77, 'UTF-8')).'...' : $text ;
        }

        /**
         * Function: page_url
         * Returns the address that the visitor wrote from, if it's a web address.
         */
        public function page_url() {
            return preg_match('/^https?:\/\//i', (string) $this->page) ? $this->page : '' ;
        }

        /**
         * Function: reply_url
         * Returns a mailto: address for answering the message.
         */
        public function reply_url() {
            if (!ContactForm::address($this->email))
                return '';

            return 'mailto:'.str_replace('%40', '@', rawurlencode($this->email)).
                   '?subject='.rawurlencode(_f('Your message to %s', array(unfix(Config::current()->name)), 'contact'));
        }
    }
