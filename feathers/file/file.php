<?php

/*
    TODO: support upload to subfolder
 */
    class File extends Feathers implements Feather {
        public $extensions = array('pdf', 'txt', 'csv', 'tsv', 'rtf', 'md', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx',
                                   'odt', 'ods', 'odp', 'epub', 'zip', 'gz', 'tar.gz', 'tgz', 'bz2', 'tar.bz2', '7z', 'rar',
                                   'jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'tif', 'tiff',
                                   'mp3', 'm4a', 'ogg', 'oga', 'opus', 'wav', 'flac', 'mp4', 'm4v', 'webm', 'mov',
                                   'ics', 'vcf', 'json');

        public function __init() {
            $this->chyrp_config = Config::current();
            $this->setField(array('attr' => 'title',
                                  'type' => 'text',
                                  'label' => __('Title', 'file'),
                                  'optional' => true,
                                  'preview' => true,
                                  'bookmarklet' => 'title'));
            $this->setField(array('attr' => 'filename',
                                  'type' => 'file',
                                  'label' => __('File', 'file'),
                                  'note' => '<small>(Max. file size: '.ini_get('upload_max_filesize').')</small>'));

            if (isset($_GET['action']) and $_GET['action'] == "bookmarklet")
                $this->setField(array("attr" => "from_url",
                                      "type" => "text",
                                      "label" => __("From URL?", "file"),
                                      "optional" => true,
                                      "no_value" => true));

            $this->setField(array("attr" => "caption",
                                  "type" => "text_block",
                                  "label" => __("Caption", "file"),
                                  "optional" => true,
                                  "preview" => true,
                                  'bookmarklet' => 'page_link'));

            $extensions = feather_enabled('photo') ?
                              array_diff($this->extensions, array('jpg', 'jpeg', 'png', 'gif', 'bmp')) :
                              $this->extensions;

            if ($this->bookmarkletFile($extensions)) {
                $this->bookmarkletSelected();

                $this->setField(array("attr" => "from_url",
                                      "type" => "text",
                                      "label" => __("From URL?", "file"),
                                      "optional" => true,
                                      'value' => fix($_GET['url'], true, true)));
            }


            $this->setFilter("caption", array("markup_text", "markup_post_text"));
            $this->respondTo("delete_post", "delete_file");
            $this->respondTo("filter_post","filter_post");
            $this->respondTo("post_options", "add_option");
        }

        public function add_option($options, $post = null) {
            if (isset($post) and $post->feather != "file") return;
            elseif (Route::current()->action == "write_post")
                if (!isset($_GET['feather']) and reset(Config::current()->enabled_feathers) != 'file' or
                    isset($_GET['feather']) and $_GET['feather'] != "file") return;

            $options[] = array("attr" => "option[source]",
                               "label" => __("Source", "file"),
                               "type" => "text",
                               'value' => fix(oneof(@$post->source, ''), true, true));

            $options[] = array("attr" => "from_url",
                               "label" => __("From URL?", "file"),
                               "type" => "text");

            $options[] = array("attr" => "mime_type",
                                "label" => __("Mime type","file"),
                                "type" => "text");

            return $options;
        }

        public function submit() {
            if (isset($_FILES['filename']) and $_FILES['filename']['error'] == 0)
                $filename = upload($_FILES['filename'], $this->extensions);
            elseif (!empty($_POST['from_url']))
                $filename = upload_from_url($_POST['from_url'], $this->extensions) or
                    error(__('Error'), __("Couldn't copy the file. Files can only be copied from public web addresses."), array(), 400);
            else
                error(__('Error'), __("Couldn't upload file."));

            # Prepend scheme if a URL is detected
            if (preg_match('~^((([a-z]|[0-9]|\-)+)\.)+([a-z]){2,6}/~', @$_POST['option']['source']))
                $_POST['option']['source'] = "http://".$_POST['option']['source'];

            fallback($_POST['slug'], sanitize($_POST['title']));

            return Post::add(array("filename" => $filename,
                                   "caption" => $_POST['caption'],
                                   "title" => $_POST['title']),
                             $_POST['slug'],
                             Post::check_url($_POST['slug']));
        }

        public function update($post) {
            if (isset($_FILES['filename']) and $_FILES['filename']['error'] == 0) {
                $filename = upload($_FILES['filename'], $this->extensions);
                $this->delete_file($post);
            } elseif (!empty($_POST['from_url'])) {
                $filename = upload_from_url($_POST['from_url'], $this->extensions) or
                    error(__('Error'), __("Couldn't copy the file. Files can only be copied from public web addresses."), array(), 400);
                $this->delete_file($post);
            } else
                $filename = $post->filename;

            # Prepend scheme if a URL is detected
            if (preg_match('~^((([a-z]|[0-9]|\-)+)\.)+([a-z]){2,6}/~', @$_POST['option']['source']))
                $_POST['option']['source'] = "http://".$_POST['option']['source'];

            # $post->caption is filtered here: it can be HTML, and it's the file's name if the caption is empty.
            $post->update(array("filename" => $filename,
                                'caption' => $_POST['caption'] ?? $post->attributes['caption'] ?? '',
                                "title" => $_POST['title']
                                )
                                );
        }

        public function title($post) {
            return oneof($post->title,$post->title_from_excerpt(), $post->filename);
        }
        public function excerpt($post) {
            return $post->caption;
        }

        public function feed_content($post) {
            return $post->caption.'<br /><br />'.self::file_link($post);
        }
        public function delete_file($post) {
            if ($post->feather != 'file' or !is_upload_name($post->filename)) return;
            unlink(MAIN_DIR.Config::current()->uploads_path.$post->filename);
        }

        public function filter_post($post) {
            if ($post->feather != "file") return;
            
            $post->link = uploaded($post->filename);
            $path = uploaded($post->filename, false);
            $post->filesize = ($post->filename === basename($post->filename) and is_file($path)) ? filesize($path) : 0;
            if (empty($post->caption)) $post->caption=$post->filename;
            
        }
        
        public function file_link($post) {
            return uploaded($post->filename);
        }
        
    }
