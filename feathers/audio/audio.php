<?php
    class Audio extends Feathers implements Feather {
        public function __init() {
            $this->setField(array("attr" => "title",
                                  "type" => "text",
                                  "label" => __("Title", "audio"),
                                  "optional" => true,
                                  "bookmarklet" => "title"));
            $this->setField(array("attr" => "audio",
                                  "type" => "file",
                                  "label" => __("Audio File", "audio"),
                                  "note" => _f("<small>(Max. file size: %s)</small>", array(ini_get('upload_max_filesize')))));
            if (isset($_GET['action']) and $_GET['action'] == "bookmarklet")
                $this->setField(array("attr" => "from_url",
                                      "type" => "text",
                                      "label" => __("From URL?", "audio"),
                                      "optional" => true,
                                      "no_value" => true));
            $this->setField(array("attr" => "description",
                                  "type" => "text_block",
                                  "label" => __("Description"),
                                  "optional" => true,
                                  "preview" => true,
                                  "bookmarklet" => "selection"));

            $this->setFilter("title", array("markup_title", "markup_post_title"));
            $this->setFilter("description", array("markup_text", "markup_post_text"));

            $this->respondTo("delete_post", "delete_file");
            $this->respondTo("feed_item", "enclose_audio");
            $this->respondTo("filter_post", "filter_post");
            $this->respondTo("post_options", "add_option");
            $this->respondTo('scripts', 'add_player_script');
        }

        public function add_player_script($scripts) {
            $scripts[] = Config::current()->chyrp_url.'/feathers/audio/audio.js';
            return $scripts;
        }

        public function submit() {
            if (isset($_FILES['audio']) and $_FILES['audio']['error'] == 0)
                $filename = upload($_FILES['audio'], array('mp3', 'm4a', 'mp4', 'oga', 'ogg', 'webm'));
            elseif (!empty($_POST['from_url']))
                $filename = upload_from_url($_POST['from_url'], array('mp3', 'm4a', 'mp4', 'oga', 'ogg', 'webm')) or
                    error(__('Error'), __("Couldn't copy the file. Files can only be copied from public web addresses."), array(), 400);
            else
                error(__('Error'), __("Couldn't upload audio file.", 'audio'));

            fallback($_POST['slug'], sanitize($_POST['title']));

            return Post::add(array("title" => $_POST['title'],
                                   "filename" => $filename,
                                   "description" => $_POST['description']),
                             $_POST['slug'],
                             Post::check_url($_POST['slug']));
        }

        public function update($post) {
            if (isset($_FILES['audio']) and $_FILES['audio']['error'] == 0) {
                $filename = upload($_FILES['audio'], array('mp3', 'm4a', 'mp4', 'oga', 'ogg', 'webm'));
                $this->delete_file($post);
            } elseif (!empty($_POST['from_url'])) {
                $filename = upload_from_url($_POST['from_url'], array('mp3', 'm4a', 'mp4', 'oga', 'ogg', 'webm')) or
                    error(__('Error'), __("Couldn't copy the file. Files can only be copied from public web addresses."), array(), 400);
                $this->delete_file($post);
            } else
                $filename = $post->filename;

            $post->update(array("title" => $_POST['title'],
                                "filename" => $filename,
                                "description" => $_POST['description']));
        }

        public function title($post) {
            return oneof($post->title, $post->title_from_excerpt());
        }

        public function excerpt($post) {
            return $post->description;
        }

        public function feed_content($post) {
            return $post->description;
        }

        public function delete_file($post) {
            if ($post->feather != 'audio' or !is_upload_name($post->filename)) return;
            unlink(MAIN_DIR.Config::current()->uploads_path.$post->filename);
        }

        public function filter_post($post) {
            if ($post->feather != "audio") return;
            $post->audio_player = $this->audio_player($post->filename, array(), $post);
        }

        public function audio_type($filename) {
            $file_split = explode(".", $filename);
            $file_ext = strtolower(end($file_split));
            switch($file_ext) {
                case "mp3":
                    return "audio/mpeg";
                case "m4a":
                    return "audio/mp4";
                case "mp4":
                    return "audio/mp4";
                case "oga":
                    return "audio/ogg";
                case "ogg":
                    return "audio/ogg";
                case "webm":
                    return "audio/webm";
                default:
                    return "application/octet-stream";
            }
        }

        public function enclose_audio($post) {
            if ($post->feather != 'audio' or !is_upload_name($post->filename) or !file_exists(uploaded($post->filename, false)))
                return;

            $length = filesize(uploaded($post->filename, false));

            echo '          <link rel="enclosure" href="'.uploaded($post->filename).'" type="'.$this->audio_type($post->filename).'" title="'.fix(truncate(html_entity_decode(strip_tags($post->description), ENT_QUOTES | ENT_HTML5, 'utf-8')), true, true).'" length="'.$length.'" />'."\n";
        }

        /**
         * Function: audio_player
         * Returns the browser's own audio player for an uploaded file. Browsers
         * without the audio element show a download link in its place.
         *
         * Parameters:
         *     $filename - The uploaded file.
         *     $params - Unused; kept for compatibility.
         *     $post - The post (unused; kept for compatibility).
         */
        public function audio_player($filename, $params = array(), $post = null) {
            $url = fix(uploaded($filename), true);

            $player = "\n\t".'<audio class="audio_player" controls preload="metadata">';
            $player.= "\n\t\t".'<source src="'.$url.'" type="'.$this->audio_type($filename).'" />';
            $player.= "\n\t\t".'<a href="'.$url.'">'.__('Download the audio file', 'audio').'</a>';
            $player.= "\n\t".'</audio>'."\n";

            return $player;
        }

        public function add_option($options, $post = null) {
            if (isset($post) and $post->feather != "audio") return;
            elseif (Route::current()->action == "write_post")
                if (!isset($_GET['feather']) and reset(Config::current()->enabled_feathers) != 'audio' or
                    isset($_GET['feather']) and $_GET['feather'] != "audio") return;

            $options[] = array("attr" => "from_url",
                               "label" => __("From URL?", "audio"),
                               "type" => "text");

            return $options;
        }
    }
