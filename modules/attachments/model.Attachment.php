<?php
    /**
     * Class: Attachment
     * A file in the uploads directory, attached to another model (its entity).
     *
     * See Also:
     *     <Model>
     */
    class Attachment extends Model {
        public $belongs_to = array('entity' => array('model' => '(entity_type)',
                                                     'where' => array('id' => '(entity_id)')));

        public $id;
        public $filename;
        public $path;
        public $entity_type;
        public $entity_id;
        public $info = array();
        public $no_results = false;

        /**
         * Function: __construct
         * See Also:
         *     <Model::grab>
         */
        public function __construct($attachment_id, $options = array()) {
            parent::grab($this, $attachment_id, $options);

            if ($this->no_results)
                return;

            $this->info = pathinfo((string) $this->path);
        }

        /**
         * Function: find
         * See Also:
         *     <Model::search>
         */
        static function find($options = array(), $options_for_object = array()) {
            return parent::search(self::class, $options, $options_for_object);
        }

        /**
         * Function: add
         * Attaches a file in the uploads directory to an entity.
         *
         * Calls the @add_attachment@ trigger with the new <Attachment>.
         *
         * Parameters:
         *     $filename - The name to show for the file.
         *     $path - The file's path relative to the uploads directory.
         *     $entity_type - The entity's model, e.g. "topic".
         *     $entity_id - The entity's ID.
         *     $uploaded - Was the file just uploaded for this? If so, it is deleted when it can't be attached.
         *
         * Returns:
         *     The new <Attachment>. Shows an error if the file can't be attached.
         *
         * See Also:
         *     <Attachment.check>, <Attachment.upload>
         */
        static function add($filename, $path, $entity_type, $entity_id, $uploaded = false) {
            if ($problem = self::check($path, $uploaded))
                error(__('Error'), $problem, array(), 400);

            $sql = SQL::current();
            $sql->insert('attachments',
                         array('filename' => self::name($filename),
                               'path' => $path,
                               'entity_type' => $entity_type,
                               'entity_id' => $entity_id));

            $attachment = new self($sql->latest('attachments'));

            Trigger::current()->call('add_attachment', $attachment);

            return $attachment;
        }

        /**
         * Function: upload
         * Stores an uploaded file under attachments/ in the uploads directory and attaches it to an entity.
         *
         * Parameters:
         *     $file - The $_FILES value.
         *     $entity_type - The entity's model, e.g. "topic".
         *     $entity_id - The entity's ID.
         *
         * Returns:
         *     The new <Attachment>. Shows an error if the file is too large or of a type that isn't allowed.
         */
        static function upload($file, $entity_type, $entity_id) {
            if (!is_array($file) or !isset($file['name'], $file['tmp_name'], $file['error']) or !is_string($file['name']))
                error(__('Error'), __('No file was uploaded.', 'attachments'), array(), 400);

            if (in_array($file['error'], array(UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE)) or
                (isset($file['size']) and $file['size'] > self::max_size()))
                error(__('Error'), self::too_large(), array(), 400);

            if ($file['error'] != UPLOAD_ERR_OK)
                error(__('Error'), __("Couldn't upload the file.", 'attachments'));

            $extensions = self::extensions();
            if (empty($extensions))
                error(__('Invalid Extension'), __('No file types are allowed for attachments.', 'attachments'), array(), 400);

            $path = upload($file, $extensions, 'attachments');

            return self::add(basename($path), $path, $entity_type, $entity_id, true);
        }

        /**
         * Function: update
         * Updates the attachment. Arguments left null keep their value.
         *
         * Calls the @update_attachment@ trigger with the updated and the old <Attachment>.
         *
         * Parameters:
         *     $filename - The name to show for the file.
         *     $path - The file's path relative to the uploads directory.
         *     $entity_type - The entity's model.
         *     $entity_id - The entity's ID.
         */
        public function update($filename = null, $path = null, $entity_type = null, $entity_id = null) {
            if ($this->no_results)
                return false;

            if (isset($path) and $path !== $this->path and ($problem = self::problem($path)))
                error(__('Error'), $problem, array(), 400);

            $old = clone $this;

            foreach (array('filename', 'path', 'entity_type', 'entity_id') as $attr)
                if (isset($$attr))
                    $this->$attr = $$attr;

            $this->filename = self::name($this->filename);
            $this->info = pathinfo((string) $this->path);

            SQL::current()->update('attachments',
                                   array('id' => $this->id),
                                   array('filename' => $this->filename,
                                         'path' => $this->path,
                                         'entity_type' => $this->entity_type,
                                         'entity_id' => $this->entity_id));

            unset(Model::$caches['attachment'][$this->id]);

            Trigger::current()->call('update_attachment', $this, $old);
        }

        /**
         * Function: delete
         * Deletes an attachment and, unless told otherwise or another attachment uses it, its file.
         *
         * Parameters:
         *     $attachment_id - The attachment's ID.
         *     $file - Delete the file as well? Only files inside the uploads directory are deleted.
         */
        static function delete($attachment_id, $file = true) {
            $attachment = new self($attachment_id);
            if ($attachment->no_results)
                return false;

            $shared = SQL::current()->count('attachments', array('path' => $attachment->path, 'id not' => $attachment->id));

            if ($file and !$shared and ($path = self::file($attachment->path)))
                @unlink($path);

            parent::destroy(self::class, $attachment->id);
            unset(Model::$caches['attachment'][$attachment->id]);
        }

        /**
         * Function: name
         * Cuts a file name to the 100 characters the table holds.
         */
        static function name($filename) {
            $filename = (string) $filename;
            return function_exists('mb_substr') ? mb_substr($filename, 0, 100, 'UTF-8') : substr($filename, 0, 100) ;
        }

        /**
         * Function: exists
         * Checks if an attachment with the given ID exists.
         */
        static function exists($attachment_id) {
            return SQL::current()->count('attachments', array('id' => $attachment_id)) == 1;
        }

        /**
         * Function: valid_path
         * Checks that a path names something inside the uploads directory.
         *
         * Parameters:
         *     $path - The path, relative to the uploads directory.
         *
         * Returns:
         *     @true@ for a relative path whose parts are all plain file names (see <is_upload_name>).
         */
        static function valid_path($path) {
            if (!is_string($path) or $path === '')
                return false;

            foreach (explode('/', $path) as $part)
                if (!is_upload_name($part))
                    return false;

            return true;
        }

        /**
         * Function: file
         * Returns the full path of a file in the uploads directory.
         *
         * Parameters:
         *     $path - The path, relative to the uploads directory.
         *
         * Returns:
         *     The file's full path, or @false@ if the path isn't valid or doesn't resolve to a file inside the uploads directory.
         */
        static function file($path) {
            if (!self::valid_path($path))
                return false;

            $config = Config::current();
            $uploads = realpath(MAIN_DIR.$config->uploads_path);
            $file = realpath(MAIN_DIR.$config->uploads_path.$path);

            if ($uploads === false or $file === false or !is_file($file) or
                strpos($file, $uploads.DIRECTORY_SEPARATOR) !== 0)
                return false;

            return $file;
        }

        /**
         * Function: problem
         * Says why a file can't be attached.
         *
         * Parameters:
         *     $path - The file's path relative to the uploads directory.
         *
         * Returns:
         *     A message, or @false@ if the file is in the uploads directory, its path fits the table,
         *     and its type and size are allowed by the settings.
         */
        static function problem($path) {
            if (!($file = self::file($path)) or strlen($path) > 100)
                return __('The file to attach must be in the uploads directory.', 'attachments');

            $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            if (!in_array($extension, self::extensions(), true) or is_executable_extension($extension))
                return __('Files of this type can\'t be attached.', 'attachments');

            if (filesize($file) > self::max_size())
                return self::too_large();

            return false;
        }

        /**
         * Function: check
         * Says why a file can't be attached, and deletes it if it was just uploaded.
         *
         * Parameters:
         *     $path - The file's path relative to the uploads directory.
         *     $uploaded - Was the file just uploaded to be attached?
         *
         * Returns:
         *     A message, or @false@ if the file can be attached.
         *
         * See Also:
         *     <Attachment.problem>
         */
        static function check($path, $uploaded = false) {
            $problem = self::problem($path);
            if ($problem and $uploaded and ($file = self::file($path)))
                @unlink($file);

            return $problem;
        }

        /**
         * Function: extensions
         * Returns the file types that can be attached, from the @attachment_extensions@ setting.
         */
        static function extensions() {
            $setting = Config::current()->attachment_extensions ?? array();
            return self::parse_extensions(is_array($setting) ? implode(',', array_filter($setting, 'is_string')) : $setting);
        }

        /**
         * Function: parse_extensions
         * Turns a list of file types, such as "zip, .PNG pdf", into an array of lowercase extensions.
         * Extensions that web servers run as code are left out.
         */
        static function parse_extensions($list) {
            $extensions = array();
            if (!is_string($list))
                return $extensions;

            foreach (preg_split('/[\s,]+/', strtolower($list), -1, PREG_SPLIT_NO_EMPTY) as $extension) {
                $extension = ltrim($extension, '.');
                if (preg_match('/^[a-z0-9]+$/', $extension) and !is_executable_extension($extension))
                    $extensions[] = $extension;
            }

            return array_values(array_unique($extensions));
        }

        /**
         * Function: max_size
         * Returns the largest file that can be attached, in bytes, from the @attachment_max_size@ setting (in megabytes).
         */
        static function max_size() {
            return (int) round((float) (Config::current()->attachment_max_size ?? 0) * 1048576);
        }

        /**
         * Function: too_large
         * Returns the message for a file that's too large.
         */
        static function too_large() {
            $size = fix((string) (Config::current()->attachment_max_size ?? 0));
            return _f('Attachments can be at most %s MB.', array($size), 'attachments');
        }

        /**
         * Function: thumbnail
         * Outputs a thumbnail of the attachment if it's an image.
         *
         * Parameters:
         *     $width - The thumbnail's largest width.
         *     $height - The thumbnail's largest height.
         */
        public function thumbnail($width = 20, $height = 20) {
            if ($this->no_results or !self::valid_path($this->path) or
                !in_array(strtolower($this->info['extension'] ?? ''), array('png', 'jpg', 'jpeg', 'gif')))
                return;

            $config = Config::current();
            $src = $config->chyrp_url.'/includes/thumb.php?file='.rawurlencode('..'.$config->uploads_path.$this->path).
                   '&max_width='.(int) $width.'&max_height='.(int) $height;

            echo '<img src="'.fix($src, true).'" class="thumbnail" alt="attachment" />';
        }

        /**
         * Function: deletable
         * Checks if the <User> can delete the attachment: they can if they can edit its entity.
         */
        public function deletable($user = null) {
            if ($this->no_results)
                return false;

            if ((isset($user) ? $user : Visitor::current())->group->can('manage_attachments'))
                return true;

            if (!is_string($this->entity_type) or
                !preg_match('/^[a-z_][a-z0-9_]*$/i', $this->entity_type) or
                !class_exists($this->entity_type) or !is_subclass_of($this->entity_type, 'Model'))
                return false;

            $entity = $this->entity;
            if (!$entity or !empty($entity->no_results))
                return false;

            return $entity->editable($user);
        }

        /**
         * Function: size
         * Returns the size of the attachment's file in bytes, or @null@ if the file is missing.
         */
        public function size() {
            $file = $this->no_results ? false : self::file($this->path);
            return $file ? filesize($file) : null ;
        }

        /**
         * Function: file_missing
         * Returns whether the attachment's file is missing from the uploads directory.
         */
        public function file_missing() {
            return $this->size() === null;
        }

        /**
         * Function: url
         * Returns the address of the attachment's file, or an empty string if its path isn't valid.
         */
        public function url() {
            return (!$this->no_results and self::valid_path($this->path)) ? uploaded($this->path) : '' ;
        }

        /**
         * Function: entity_type_name
         * Returns the type of what the attachment is attached to, for display: "post", "forum_topic" becomes "Forum topic".
         */
        public function entity_type_name() {
            return ucfirst(str_replace('_', ' ', (string) $this->entity_type));
        }

        /**
         * Function: entity_link
         * Returns HTML naming what the attachment is attached to, such as "Post #12", linked to it if it has an address.
         */
        public function entity_link() {
            $label = fix($this->entity_type_name().' #'.(int) $this->entity_id);

            if (!is_string($this->entity_type) or !preg_match('/^[a-z_][a-z0-9_]*$/i', $this->entity_type) or
                !class_exists($this->entity_type) or !is_subclass_of($this->entity_type, 'Model'))
                return $label;

            $entity = $this->entity;
            if (!$entity or !empty($entity->no_results))
                return $label.' <span class="sub">'.__('(missing)', 'attachments').'</span>';

            return method_exists($entity, 'url') ? '<a href="'.fix($entity->url(), true).'">'.$label.'</a>' : $label ;
        }

        /**
         * Function: delete_link
         * Outputs a link to the page that asks to confirm deleting the attachment, if the visitor can delete it.
         *
         * Parameters:
         *     $text - The text to show for the link.
         *     $before - If the link can be shown, show this before it.
         *     $after - If the link can be shown, show this after it.
         *     $classes - Extra CSS classes for the link, space-delimited.
         */
        public function delete_link($text = null, $before = null, $after = null, $classes = '') {
            if (!$this->deletable())
                return false;

            fallback($text, __('Delete'));

            $url = Config::current()->chyrp_url.'/admin/?action=delete_attachment&id='.(int) $this->id;
            if (isset($_SERVER['HTTP_HOST'], $_SERVER['REQUEST_URI']))
                $url.= '&redirect_to='.rawurlencode(self_url());

            echo $before.'<a href="'.fix($url, true).'" title="'.fix(__('Delete'), true).'" class="'.fix(($classes ? $classes.' ' : '').'attachment_delete_link delete_link', true).'" id="attachment_delete_'.(int) $this->id.'">'.$text.'</a>'.$after;
        }
    }
