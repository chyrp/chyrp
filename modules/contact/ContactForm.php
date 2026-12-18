<?php
    /**
     * Class: ContactForm
     * The contact forms: what's in them, showing them, checking what visitors enter, and sending it.
     */
    class ContactForm {
        # Integer: MINIMUM
        # The fewest seconds between opening a form and sending it.
        const MINIMUM = 3;

        # Integer: MAXIMUM
        # The most seconds that a form can be open before it has to be sent again.
        const MAXIMUM = 86400;

        # String: $key
        # The site's secret, which the visitor's security key is made from.
        public static $key = '';

        # String: $name
        # Which form this is.
        public $name;

        # String: $title
        # The form's title.
        public $title = '';

        # String: $intro
        # The text above the fields.
        public $intro = '';

        # String: $place
        # The address (url) of the site's page that shows the form, or an empty text.
        public $place = '';

        # String: $thanks
        # The text shown after the message has been sent.
        public $thanks = '';

        # Array: $fields
        # The fields, by name.
        public $fields = array();

        # Array: $values
        # What the visitor entered, by field.
        public $values = array();

        # Array: $errors
        # What's wrong with it, by field. Other keys are about the whole form.
        public $errors = array();

        # Array: $files
        # The checked files of the file fields, by field name, each with its cleaned name, tmp_name and size.
        # Only set when every check has passed.
        public $files = array();

        # String: $page
        # The address the visitor is writing from.
        public $page = '';

        /**
         * Function: __construct
         * Prepares a form.
         *
         * Parameters:
         *     $name - The form's name.
         */
        private function __construct($name, $form) {
            $this->name = $name;
            $this->title = (string) fallback($form['title'], __('Contact', 'contact'));
            $this->intro = (string) fallback($form['intro'], '');
            $this->place = $form['page'];
            $this->thanks = (isset($form['thanks']) and is_string($form['thanks']) and trim($form['thanks']) !== '') ?
                                $form['thanks'] :
                                __('Thank you. Your message has been sent.', 'contact') ;
            $this->fields = self::fields($name);
            $this->values = array_fill_keys(array_keys($this->fields), '');
        }

        /**
         * Function: forms
         * Returns the forms, by name, with the page each is shown on. A page shows only the first form that names it.
         */
        private static function forms() {
            $forms = array('contact' => array('title' => __('Contact', 'contact'),
                                              'intro' => __('Your message goes to the people who run this site.', 'contact'),
                                              'page' => 'contact'));
            Trigger::current()->filter($forms, 'contact_forms');

            $return = $taken = array();
            foreach ((array) $forms as $name => $form) {
                if (!is_string($name) or !is_array($form) or !preg_match('/^[a-z][a-z0-9_]{0,49}$/', $name))
                    continue;

                $page = isset($form['page']) ? (is_string($form['page']) ? $form['page'] : '') : (($name == 'contact') ? 'contact' : '') ;
                $form['page'] = in_array($page, $taken, true) ? '' : $page ;
                $taken[] = $page;
                $return[$name] = $form;
            }

            return $return;
        }

        /**
         * Function: get
         * Returns a form, or null if there isn't one with that name.
         *
         * Parameters:
         *     $name - The form's name.
         */
        static function get($name) {
            $forms = self::forms();
            return (is_string($name) and isset($forms[$name])) ? new self($name, $forms[$name]) : null ;
        }

        /**
         * Function: shown_on
         * Returns the name of the form that a page shows, or null.
         *
         * Parameters:
         *     $url - The page's address (url).
         */
        static function shown_on($url) {
            if (!is_string($url) or $url === '')
                return null;

            foreach (self::forms() as $name => $form)
                if ($form['page'] === $url)
                    return $name;

            return null;
        }

        /**
         * Function: fields
         * Returns the fields of a form, with everything they need.
         *
         * Parameters:
         *     $form - The form's name.
         */
        private static function fields($form) {
            $fields = array('name' => array('label' => __('Your name', 'contact'),
                                            'max' => 100,
                                            'autocomplete' => 'name'),
                            'email' => array('label' => __('Your e-mail address', 'contact'),
                                             'type' => 'email',
                                             'required' => true,
                                             'max' => 254,
                                             'autocomplete' => 'email'),
                            'message' => array('label' => __('Your message', 'contact'),
                                               'type' => 'textarea',
                                               'required' => true,
                                               'max' => 10000));
            Trigger::current()->filter($fields, 'contact_fields', $form);

            $return = array();
            foreach ((array) $fields as $name => $field) {
                if (!is_array($field) or !preg_match('/^[a-z][a-z0-9_]{0,49}$/', $name))
                    continue;

                $type = fallback($field['type'], 'text');
                if ($type === 'file' and in_array($name, array('name', 'email', 'message'), true))
                    $type = 'text';

                $extensions = ($type === 'file') ? self::extensions(fallback($field['extensions'], array())) : array() ;
                if ($type === 'file' and (empty($extensions) or !ini_get('file_uploads')))
                    continue;

                $return[$name] = array('name' => $name,
                                       'label' => (string) fallback($field['label'], camelize($name, true)),
                                       'type' => in_array($type, array('text', 'email', 'textarea', 'select', 'checkbox', 'date', 'file'), true) ? $type : 'text',
                                       'required' => !empty($field['required']),
                                       'future' => ($type === 'date' and !empty($field['future'])),
                                       'max' => max(1, (int) fallback($field['max'], ($type == 'textarea') ? 10000 : 250)),
                                       'options' => ($type == 'select') ? (array) fallback($field['options'], array()) : array(),
                                       'extensions' => $extensions,
                                       'size' => ($type === 'file') ? self::size(fallback($field['size'], 0)) : 0,
                                       'autocomplete' => (string) fallback($field['autocomplete'], ''));
            }

            foreach (array('name' => 100, 'email' => 254) as $name => $max)
                if (isset($return[$name]))
                    $return[$name]['max'] = min($return[$name]['max'], $max);

            return $return;
        }

        /**
         * Function: extensions
         * Returns a list of file types, such as "jpg, .PNG pdf" or an array, as lowercase extensions.
         * Extensions that web servers run as code are left out.
         */
        private static function extensions($list) {
            if (is_string($list))
                $list = preg_split('/[\s,]+/', $list, -1, PREG_SPLIT_NO_EMPTY);

            $extensions = array();
            foreach ((array) $list as $extension) {
                $extension = is_string($extension) ? strtolower(ltrim(trim($extension), '.')) : '' ;
                if (preg_match('/^[a-z0-9]{1,10}$/', $extension) and !is_executable_extension($extension))
                    $extensions[] = $extension;
            }

            return array_values(array_unique($extensions));
        }

        /**
         * Function: limit
         * Returns the largest upload, in bytes, that PHP accepts.
         */
        static function limit() {
            $limits = array();
            foreach (array('upload_max_filesize', 'post_max_size') as $setting) {
                $bytes = ini_parse_quantity((string) ini_get($setting));
                if ($bytes > 0)
                    $limits[] = $bytes;
            }

            return $limits ? min($limits) : PHP_INT_MAX ;
        }

        /**
         * Function: size
         * Returns the largest size of a file field in bytes, from megabytes, at most what PHP accepts.
         */
        private static function size($megabytes) {
            $limit = self::limit();
            return (is_numeric($megabytes) and $megabytes > 0) ? (int) min(round($megabytes * 1048576), $limit) : $limit ;
        }

        /**
         * Function: megabytes
         * Returns a size in bytes as a text such as "2.5 MB".
         */
        static function megabytes($bytes) {
            return _f('%s MB', array(rtrim(rtrim(number_format($bytes / 1048576, 2, '.', ''), '0'), '.')), 'contact');
        }

        /**
         * Function: filename
         * Returns the name of an uploaded file without folders, control characters or dots at its ends, in at most 100 characters.
         */
        static function filename($name) {
            $name = preg_replace('/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]/u', '', self::text($name));
            $name = trim(substr(strrchr('/'.str_replace('\\', '/', $name), '/'), 1), ' .');
            if (mb_strlen($name, 'UTF-8') <= 100)
                return $name;

            $dot = strrpos($name, '.');
            $extension = ($dot === false or strlen($name) - $dot > 11) ? '' : substr($name, $dot) ;
            return rtrim(mb_substr($name, 0, 100 - strlen($extension), 'UTF-8'), ' .').$extension;
        }

        /**
         * Function: address
         * Returns whether a text is a single, plain e-mail address that's safe to use in a mail's headers.
         */
        static function address($email) {
            return (is_string($email) and
                    !preg_match('/[\s\x00-\x1F\x7F"<>(),:;\\\\\[\]]/', $email) and
                    filter_var($email, FILTER_VALIDATE_EMAIL) !== false);
        }

        /**
         * Function: text
         * Returns what a visitor entered as valid text without control characters.
         *
         * Parameters:
         *     $value - What was entered.
         *     $lines - Can it have more than one line?
         */
        static function text($value, $lines = false) {
            if (!is_string($value))
                return '';

            $value = preg_replace('/\r\n?/', "\n", mb_scrub($value, 'UTF-8'));
            if (!$lines)
                $value = preg_replace('/[\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', preg_replace('/\s+/u', ' ', $value));

            return trim(preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/', '', $value));
        }

        /**
         * Function: local
         * Returns an address if it's on this site, and an empty text otherwise. Leaves out the fragment, and keys in the query.
         */
        static function local($url) {
            $config = Config::current();
            $url = explode('#', self::text($url), 2)[0];
            $url = rtrim(preg_replace('/(?<=[?&])(token|hash)=[^&]*(&|$)/i', '', $url), '?&');

            return (preg_match('/^https?:\/\//i', $url) and strlen($url) <= 2000 and
                    (url_is_under($url, $config->url) or url_is_under($url, $config->chyrp_url))) ? $url : '' ;
        }

        /**
         * Function: stamp
         * Returns a signed time, which tells when the form was opened.
         *
         * Parameters:
         *     $time - The time to sign.
         */
        public function stamp($time) {
            return $time.'-'.hash_hmac('sha256', 'contact|'.$this->name.'|'.$time, self::$key);
        }

        /**
         * Function: age
         * Returns how many seconds ago the form was opened, or null if its signed time isn't right.
         *
         * Parameters:
         *     $stamp - The signed time from the form.
         */
        public function age($stamp) {
            if (!is_string($stamp) or !preg_match('/^([0-9]{1,12})-/', $stamp, $match) or !hash_equals($this->stamp($match[1]), $stamp))
                return null;

            $age = time() - (int) $match[1];
            return ($age < 0 or $age > self::MAXIMUM) ? null : $age ;
        }

        /**
         * Function: senders
         * Returns what the visitor counts as for the sending limit, today and yesterday: hashes of their address, made with a key that only this site has.
         */
        static function senders() {
            $address = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '' ;
            $packed = @inet_pton($address);
            if ($packed !== false and strlen($packed) == 16)
                $address = (strpos($packed, str_repeat("\0", 10)."\xFF\xFF") === 0) ?
                               inet_ntop(substr($packed, 12)) :
                               bin2hex(substr($packed, 0, 8)) ;

            $senders = array();
            foreach (array(time(), time() - 86400) as $time)
                $senders[] = hash_hmac('sha256', 'sender|'.date('Y-m-d', $time).'|'.$address, self::$key);

            return $senders;
        }

        /**
         * Function: limited
         * Returns whether the visitor has sent as many messages in the last hour as the settings allow.
         */
        static function limited() {
            $limit = (int) Config::current()->contact_limit;
            return ($limit > 0 and
                    SQL::current()->count('contact_messages', array('sender' => self::senders(),
                                                                    'created_at >' => datetime(time() - 3600))) >= $limit);
        }

        /**
         * Function: read
         * Reads what the visitor entered, and checks it.
         *
         * Parameters:
         *     $post - The submitted form.
         *     $files - The uploaded files, as in $_FILES.
         *
         * Returns:
         *     Can the message be sent? If not, <$errors> tells why. If it can, <$files> has the checked files.
         */
        public function read($post, $files = array()) {
            $this->files = array();
            if ($this->uploads() and empty($post) and empty($files) and self::oversized()) {
                $this->errors['form'] = _f('The file is too large: the form and its files can be at most %s together. Please choose a smaller file and fill in the form again.',
                                           array(self::megabytes(ini_parse_quantity((string) ini_get('post_max_size')))), 'contact');
                return false;
            }

            $entered = (isset($post['contact']) and is_array($post['contact'])) ? $post['contact'] : array() ;
            $uploaded = self::uploaded($files);
            $this->page = self::local(fallback($post['page'], ''));

            $checked = array();
            foreach ($this->fields as $name => $field) {
                if ($field['type'] == 'file') {
                    list($file, $problem) = self::file($field, isset($uploaded[$name]) ? $uploaded[$name] : null);
                    $this->values[$name] = isset($file) ? $file['name'] : '' ;
                    if (isset($file))
                        $checked[$name] = $file;
                    elseif ($problem)
                        $this->errors[$name] = $problem;

                    continue;
                }

                $value = self::text(fallback($entered[$name], ''), $field['type'] == 'textarea');
                if ($field['type'] == 'checkbox')
                    $value = ($value === '') ? '' : '1' ;

                $this->values[$name] = $value;
                if ($problem = self::problem($field, $value))
                    $this->errors[$name] = $problem;
            }

            if (!$this->errors and $problem = $this->suspicion($post))
                $this->errors['form'] = $problem;

            Trigger::current()->filter($this->errors, 'contact_errors', $this->values, $this->name);
            $this->errors = array_filter((array) $this->errors);

            if (!$this->errors and self::limited())
                $this->errors['form'] = __('You\'ve already sent several messages in the last hour. Please try again later.', 'contact');

            if (!$this->errors and self::captcha() and !check_captcha())
                $this->errors['form'] = __('The check for spam failed. Please send the message again.', 'contact');

            if (!$this->errors)
                $this->files = $checked;

            return !$this->errors;
        }

        /**
         * Function: uploads
         * Returns whether the form has a file field.
         */
        public function uploads() {
            return in_array('file', array_column($this->fields, 'type'), true);
        }

        /**
         * Function: oversized
         * Returns whether the request was larger than PHP accepts, which leaves it without any fields.
         */
        static function oversized() {
            $limit = ini_parse_quantity((string) ini_get('post_max_size'));
            return (isset($_SERVER['REQUEST_METHOD']) and $_SERVER['REQUEST_METHOD'] === 'POST' and
                    $limit > 0 and
                    isset($_SERVER['CONTENT_LENGTH']) and
                    (int) $_SERVER['CONTENT_LENGTH'] > $limit);
        }

        /**
         * Function: uploaded
         * Returns the files sent for the fields, by field name, each with the parts of a $_FILES entry.
         *
         * Parameters:
         *     $files - The uploaded files, as in $_FILES.
         */
        private static function uploaded($files) {
            $files = (isset($files['contact']) and is_array($files['contact'])) ? $files['contact'] : array() ;

            $uploaded = array();
            foreach (array('name', 'tmp_name', 'error', 'size') as $part)
                if (isset($files[$part]) and is_array($files[$part]))
                    foreach ($files[$part] as $name => $value)
                        $uploaded[$name][$part] = $value;

            return $uploaded;
        }

        /**
         * Function: file
         * Checks the file sent for a field.
         *
         * Parameters:
         *     $field - The field.
         *     $upload - The parts of its $_FILES entry, or null.
         *
         * Returns:
         *     The checked file (its cleaned name, tmp_name and size) or null, and what's wrong or an empty text.
         */
        private static function file($field, $upload) {
            if (!isset($upload) or (isset($upload['error']) and $upload['error'] === UPLOAD_ERR_NO_FILE))
                return array(null, $field['required'] ? __('Choose a file.', 'contact') : '');

            $failed = __('The file couldn\'t be uploaded. Please choose it again.', 'contact');
            foreach (array('name', 'tmp_name', 'error', 'size') as $part)
                if (!isset($upload[$part]) or !is_scalar($upload[$part]))
                    return array(null, $failed);

            if (in_array($upload['error'], array(UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE), true) or (int) $upload['size'] > $field['size'])
                return array(null, _f('This file is too large. Choose one of at most %s.', array(self::megabytes($field['size'])), 'contact'));

            if ($upload['error'] !== UPLOAD_ERR_OK)
                return array(null, $failed);

            $name = self::filename($upload['name']);
            $parts = explode('.', $name);
            foreach (array_slice($parts, 1) as $part)
                if (is_executable_extension($part))
                    return array(null, _f('Files with ".%s" in their name aren\'t accepted. Rename the file and choose it again.', array(strtolower(trim($part))), 'contact'));

            if (count($parts) < 2 or !in_array(strtolower(end($parts)), $field['extensions'], true))
                return array(null, _f('Choose a file of one of these types: %s.', array(implode(', ', $field['extensions'])), 'contact'));

            if (!is_uploaded_file($upload['tmp_name']))
                return array(null, $failed);

            return array(array('name' => $name, 'tmp_name' => $upload['tmp_name'], 'size' => (int) $upload['size']), '');
        }

        /**
         * Function: suspicion
         * Returns why the form may not have been sent by a person, or an empty text.
         *
         * Parameters:
         *     $post - The submitted form.
         */
        private function suspicion($post) {
            $age = $this->age(isset($post['time']) ? $post['time'] : '');
            if (!valid_key($post) or $age === null)
                return __('The form was open for too long. Please send it again.', 'contact');

            if (!isset($post['homepage']) or $post['homepage'] !== '')
                return __('A field that has to stay empty was filled in. Please send the message again.', 'contact');

            if ($age < self::MINIMUM)
                return __('That was very quick. Please wait a few seconds and send the message again.', 'contact');

            return '';
        }

        /**
         * Function: problem
         * Returns what's wrong with the value of a field, or an empty text.
         */
        private static function problem($field, $value) {
            if ($value === '') {
                if (!$field['required'])
                    return '';

                if ($field['type'] == 'email')
                    return __('Enter your e-mail address, so you can get an answer.', 'contact');

                if ($field['type'] == 'date')
                    return __('Enter a date such as 2027-03-31.', 'contact');

                return in_array($field['type'], array('select', 'checkbox')) ?
                           __('Choose something here.', 'contact') :
                           (($field['name'] == 'message') ?
                               __('Write a message.', 'contact') :
                               __('Fill in this field.', 'contact')) ;
            }

            if (mb_strlen($value, 'UTF-8') > $field['max'])
                return _f('This is too long. Use at most %d characters.', array($field['max']), 'contact');

            if ($field['type'] == 'email' and !self::address($value))
                return __('Enter an e-mail address such as name@example.com.', 'contact');

            if ($field['type'] == 'select' and !isset($field['options'][$value]))
                return __('Choose one of the options.', 'contact');

            if ($field['type'] == 'date') {
                if (!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $value, $date) or !checkdate((int) $date[2], (int) $date[3], (int) $date[1]))
                    return __('Enter a date such as 2027-03-31.', 'contact');

                if ($field['future'] and $value < date('Y-m-d'))
                    return __('Choose today or a later date.', 'contact');
            }

            return '';
        }

        /**
         * Function: day
         * Returns a date written as YYYY-MM-DD with the month's name, in the site's language.
         */
        private static function day($date) {
            $noon = DateTime::createFromFormat('!Y-m-d H:i', $date.' 12:00')->getTimestamp();
            return trim(strftime_format(__('%e %B %Y', 'contact'), $noon));
        }

        /**
         * Function: captcha
         * Returns the HTML of the captcha, if the site uses one.
         */
        static function captcha() {
            return Config::current()->enable_recaptcha ? (string) generate_captcha() : '' ;
        }

        /**
         * Function: send
         * Saves the message, and emails it.
         *
         * Calls the @contact_sent@ trigger with the <ContactMessage> and the form afterwards.
         *
         * Returns:
         *     The new <ContactMessage>.
         */
        public function send() {
            ContactMessage::expire();

            $answers = $choices = array();
            foreach ($this->fields as $name => $field) {
                $value = $this->values[$name];
                if (in_array($field['type'], array('select', 'checkbox')))
                    $choices[$name] = $value;

                if (in_array($name, array('name', 'email', 'message')))
                    continue;

                $text = $value;
                if ($field['type'] == 'select' and $value !== '')
                    $text = (string) $field['options'][$value];
                elseif ($field['type'] == 'checkbox')
                    $text = ($value === '') ? __('No', 'contact') : __('Yes', 'contact') ;
                elseif ($field['type'] == 'date' and $value !== '')
                    $text = self::day($value);

                $answers[$name] = array('label' => $field['label'], 'value' => $value, 'text' => $text);
            }

            $message = ContactMessage::add(array('form' => $this->name,
                                                 'name' => fallback($this->values['name'], ''),
                                                 'email' => fallback($this->values['email'], ''),
                                                 'message' => fallback($this->values['message'], ''),
                                                 'fields' => json_encode($answers, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
                                                 'page' => $this->page,
                                                 'user_id' => logged_in() ? (int) Visitor::current()->id : 0,
                                                 'sender' => self::senders()[0]));

            if ($this->mail($message, $choices))
                $message->mark('emailed');

            Trigger::current()->call('contact_sent', $message, $this);

            return $message;
        }

        /**
         * Function: mail
         * Emails a message to the people who run the site.
         *
         * Parameters:
         *     $message - The <ContactMessage>.
         *     $choices - The values of the fields with fixed options.
         *
         * Returns:
         *     Was it sent to everyone?
         */
        private function mail($message, $choices) {
            $config = Config::current();
            $trigger = Trigger::current();

            $addresses = array(oneof(trim((string) $config->contact_email), (string) $config->email));
            $trigger->filter($addresses, 'contact_recipients', $this->name, $choices);
            $addresses = array_unique(array_filter(array_map('trim', array_filter((array) $addresses, 'is_string')), array('ContactForm', 'address')));
            if (empty($addresses))
                return false;

            $site = unfix($config->name);
            $lines = array(_f('Someone sent a message through %s.', array($site), 'contact'), '');
            if ($message->name !== '')
                $lines[] = __('Name:', 'contact').' '.$message->name;

            $lines[] = __('E-mail address:', 'contact').' '.$message->email;
            foreach ($message->answers() as $answer)
                $lines[] = $answer['label'].': '.$answer['text'];

            if ($message->page !== '')
                $lines[] = __('Written on:', 'contact').' '.$message->page;

            $lines[] = __('In the admin:', 'contact').' '.$config->chyrp_url.'/admin/?action=view_message&id='.$message->id;

            $mail = array('subject' => _f('New message on %s', array($site), 'contact'),
                          'body' => implode("\n", $lines)."\n\n".$message->message."\n");
            $trigger->filter($mail, 'contact_mail', $message);

            $subject = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string) $mail['subject']));
            if (preg_match('/[^\x20-\x7E]/', $subject))
                $subject = mb_encode_mimeheader($subject, 'UTF-8', 'B', "\r\n", 9);

            $headers = array('MIME-Version: 1.0',
                             'Content-Type: text/plain; charset=UTF-8',
                             'Content-Transfer-Encoding: quoted-printable');
            if (self::address($config->email))
                array_unshift($headers, 'From: '.$config->email);

            if (self::address($message->email))
                $headers[] = 'Reply-To: '.$message->email;

            $body = quoted_printable_encode(preg_replace('/\r\n?|\n/', "\r\n", (string) $mail['body']));

            $sent = true;
            foreach ($addresses as $address)
                try {
                    $sent = (@email($address, $subject, str_replace("\r\n", "\n", $body), implode("\r\n", $headers)) and $sent);
                } catch (Throwable $e) {
                    error_log('Contact: '.$e->getMessage());
                    $sent = false;
                }

            return $sent;
        }

        /**
         * Function: html
         * Returns the form's HTML, from the theme's "forms/contact/new" template or the module's own.
         *
         * Parameters:
         *     $dialog - Is it for the dialog?
         *     $sent - Has the message been sent? Then it's only a confirmation.
         */
        public function html($dialog = false, $sent = false) {
            $stamp = isset($_POST['time']) ? $_POST['time'] : '' ;
            if ($this->age($stamp) === null)
                $stamp = $this->stamp(time());

            $fields = array();
            foreach ($this->fields as $name => $field) {
                $file = ($field['type'] == 'file');
                $fields[] = array_merge($field, array('value' => $this->values[$name],
                                                      'error' => isset($this->errors[$name]) ? (string) $this->errors[$name] : '',
                                                      'min' => $field['future'] ? date('Y-m-d') : '',
                                                      'accept' => $file ? '.'.implode(',.', $field['extensions']) : '',
                                                      'hint' => $file ? self::hint($field) : '',
                                                      'again' => ($file and !$sent and $this->values[$name] !== '') ?
                                                                     _f('Please choose %s again. Browsers can\'t keep a file when the form comes back.', array($this->values[$name]), 'contact') :
                                                                     ''));
            }

            $wrong = array_intersect_key($this->errors, $this->fields);

            $theme = Theme::current();
            $template = $theme->file_exists('forms/contact/new') ? THEME_DIR.'/forms/contact/new' : MODULES_DIR.'/contact/forms/new' ;

            return MainController::current()->twig->getTemplate($template.'.twig')->render(
                array('form' => $this,
                      'fields' => $fields,
                      'wrong' => count($wrong),
                      'problems' => array_values(array_diff_key($this->errors, $this->fields)),
                      'dialog' => $dialog,
                      'sent' => $sent,
                      'stamp' => $stamp,
                      'captcha' => $sent ? '' : self::captcha(),
                      'action' => Config::current()->url.'/?action=contact'.($this->uploads() ? '&form='.$this->name.($dialog ? '&dialog=1' : '') : ''),
                      'uploads' => $this->uploads(),
                      'large' => ($this->uploads() and ini_parse_quantity((string) ini_get('post_max_size')) > 0) ?
                                     _f('The file is too large: the form and its files can be at most %s together. Please choose a smaller file.',
                                        array(self::megabytes(ini_parse_quantity((string) ini_get('post_max_size')))), 'contact') :
                                     '',
                      'theme' => $theme,
                      'trigger' => Trigger::current(),
                      'visitor' => Visitor::current(),
                      'site' => Config::current()));
        }

        /**
         * Function: hint
         * Returns the text below a file field: the types it accepts, and the largest size.
         */
        private static function hint($field) {
            $types = implode(', ', $field['extensions']);
            return ($field['size'] < PHP_INT_MAX) ?
                       _f('Allowed types: %s. At most %s.', array($types, self::megabytes($field['size'])), 'contact') :
                       _f('Allowed types: %s.', array($types), 'contact') ;
        }

        /**
         * Function: own_page
         * Returns the site's page that shows the form, if there is one that the visitor can view.
         */
        public function own_page() {
            static $pages = array();
            if ($this->place === '')
                return null;

            if (!array_key_exists($this->place, $pages)) {
                $page = new Page(array('url' => $this->place), array('filter' => false));
                $pages[$this->place] = (!$page->no_results and ($page->public or Visitor::current()->group->can('view_page'))) ? $page : null ;
            }

            return $pages[$this->place];
        }

        /**
         * Function: url
         * Returns the address of the form's page.
         */
        public function url() {
            $config = Config::current();
            if (!($this->name == 'contact' and $this->place == 'contact') and $page = $this->own_page())
                return unfix($page->url());

            if ($this->name == 'contact' and $config->clean_urls and !self::taken())
                return url('contact/', MainController::current());

            return $config->url.'/?action=contact'.(($this->name == 'contact') ? '' : '&form='.$this->name);
        }

        /**
         * Function: taken
         * Returns whether a post has the address /contact/.
         */
        static function taken() {
            static $taken = null;
            if (isset($taken))
                return $taken;

            $post = MainController::current()->post_from_url(null, 'contact/', true);
            return $taken = ($post instanceof Post and !$post->no_results);
        }
    }

    /**
     * Class: ContactPage
     * The module's own page, for sites that don't have a page with the address "contact". Themes show it like any other page.
     */
    class ContactPage extends Page {
        # String: $address
        # The page's address.
        private $address;

        /**
         * Function: __construct
         *
         * Parameters:
         *     $form - The <ContactForm> to show.
         */
        public function __construct($form) {
            $now = datetime();
            foreach (array('id' => 0, 'title' => fix($form->title), 'body' => $form->html(), 'user_id' => 0, 'parent_id' => 0,
                           'public' => true, 'show_in_list' => false, 'list_order' => 0, 'clean' => 'contact', 'url' => 'contact',
                           'slug' => 'contact', 'created_at' => $now, 'updated_at' => $now, 'updated' => false,
                           'no_results' => false) as $name => $value)
                $this->$name = $value;

            $this->address = $form->url();
        }

        public function url() {
            return fix($this->address, true);
        }

        public function editable($user = null) {
            return false;
        }

        public function deletable($user = null) {
            return false;
        }
    }
