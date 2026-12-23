<?php
    class Video extends Feathers implements Feather {
        public function __init() {
            $this->setField(array("attr" => "title",
                                  "type" => "text",
                                  "label" => __("Title", "text"),
                                  "optional" => true,
                                  "bookmarklet" => "title"));
            $this->setField(array("attr" => "video",
                                  "type" => "text_block",
                                  "rows" => 4,
                                  "label" => __("Video", "video"),
                                  "preview" => true,
                                  "help" => "video_embed",
                                  "bookmarklet" => $this->isVideo() ? "url" : "")) ;
            $this->setField(array("attr" => "caption",
                                  "type" => "text_block",
                                  "rows" => 4,
                                  "label" => __("Caption", "video"),
                                  "optional" => true,
                                  "preview" => true,
                                  "bookmarklet" => "selection"));

            if ($this->isVideo())
                $this->bookmarkletSelected();

            $this->setFilter("title", array("markup_title", "markup_post_title"));
            $this->setFilter("caption", array("markup_text", "markup_post_text"));

            $this->respondTo("preview_video", "embed_tag");
            $this->respondTo("help_video_embed", "help");
        }

        public function submit() {
            if (empty($_POST['video']))
                error(__('Error'), __("Video can't be blank."), array(), 400);

            fallback($_POST['slug'], sanitize($_POST['title']));

            return Post::add(array("title" => $_POST['title'],
                                   "embed" => $this->embed_tag($_POST['video']),
                                   "video" => $_POST['video'],
                                   "caption" => $_POST['caption']),
                             $_POST['slug'],
                             Post::check_url($_POST['slug']));
        }

        public function update($post) {
            if (empty($_POST['video']))
                error(__('Error'), __("Video can't be blank."), array(), 400);

            $post->update(array("title" => $_POST['title'],
                                "embed" => $this->embed_tag($_POST['video']),
                                "video" => $_POST['video'],
                                "caption" => $_POST['caption']));
        }

        public function title($post) {
            return oneof($post->title, $post->title_from_excerpt());
        }

        public function excerpt($post) {
            return $post->caption;
        }

        public function feed_content($post) {
            return $this->embed_tag_for($post).'<br /><br />'.$post->caption;
        }

        public function embed_tag($video, $field = null) { # We use this for previewing too
            if (isset($field) and $field != "embed")
                return $video; # If they're previewing and the field argument isn't the embed, return the original.

            if ($player = $this->player_url($video))
                return $this->player_tag($player);

            return $video;
        }

        public function embed_tag_for($post, $max_width = 500) {
            if (isset($post->video) and $player = $this->player_url($post->video))
                return $this->player_tag($player);

            $url = isset($post->video) ? trim((string) $post->video) : '';
            $embed = (string) $post->embed;

            if (preg_match('~^https?://\S+$~i', $url) and
                (stripos($embed, 'x-shockwave-flash') !== false or trim($embed) == $url))
                return '<a href="'.fix($url, true).'">'.fix($url).'</a>';

            $post->embed = $embed;

            $post->embed = preg_replace("/&([[:alnum:]_]+)=/", "&amp;\\1=", $post->embed);

            if (preg_match("/width(=\"|='|:\s*)([0-9]+)/", $post->embed, $width)) {
                $sep_w = $width[1];
                $original_width = $width[2];
            } else
                return $post->embed;

            if (preg_match("/height(=\"|='|:\s*)([0-9]+)/", $post->embed, $height)) {
                $sep_h  = $height[1];
                $original_height = $height[2];

                $new_height = (int) (($max_width / $original_width) * $original_height);
            }

            $post->embed = str_replace(array($width[0], $height[0]),
                array("width".$sep_w.$max_width, "height".$sep_h.$new_height),
                $post->embed);

            return $post->embed;
        }

        public function isVideo() {
            if (!isset($_GET['url']))
                return false;

            return $this->player_url($_GET['url']) !== false;
        }

        private function player_url($video) {
            $video = trim((string) $video);

            if (preg_match('~^https?://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:[^#]*&)?v=|embed/|shorts/)|youtu\.be/)([\w-]{11})(?![\w-])~i', $video, $match))
                return 'https://www.youtube-nocookie.com/embed/'.$match[1];

            if (preg_match('~^https?://(?:www\.)?vimeo\.com/(\d+)(?:/([0-9a-f]+))?(?![\w/])~i', $video, $match))
                return 'https://player.vimeo.com/video/'.$match[1].(empty($match[2]) ? '' : '?h='.$match[2]);

            return false;
        }

        private function player_tag($url) {
            return '<iframe src="'.$url.'" style="display: block; width: 100%; aspect-ratio: 16 / 9; border: 0;" '.
                   'allow="fullscreen; picture-in-picture; encrypted-media" allowfullscreen></iframe>';
        }

        public function help() {
            $title = __("Video Embeds", "video");

            $body = '<p>'.__('Enter a YouTube or Vimeo link and Chyrp embeds its player for you, for example:', 'video')."</p>\n";
            $body.= '<p><code>https://www.youtube.com/watch?v=SomeVideo</code></p>';
            $body.= '<p>'.__('For a video on another site, paste the embed code from its Share or Embed button.', 'video').'</p>';

            return array($title, $body);
        }
    }
