<?php

/**
 * Stand-ins for the Sitemap module's unit tests, which run in their own
 * processes: a Config with a site URL, posts and pages that the test lists
 * (SQL finds the posts' ids, Post::find() loads them and records each call),
 * a Model with the cache the module empties, and a Trigger whose
 * sitemap_urls filter the test sets.
 */

#[\AllowDynamicProperties]
class Config {
    public $url = 'https://blog.example.test';
    public $clean_urls = true;

    public static function & current() {
        static $instance = null;
        $instance = $instance ?: new self;
        return $instance;
    }
}

class Trigger {
    public $filters = array();

    public static function & current() {
        static $instance = null;
        $instance = $instance ?: new self;
        return $instance;
    }

    public function filter(&$target, $name) {
        if (isset($this->filters[$name]))
            $target = call_user_func($this->filters[$name], $target);

        return $target;
    }
}

class SitemapTestEntry {
    public $parent_id = 0;
    public $parent = null;
    public $public = true;
    public $no_results = false;

    public function __construct(private string $address, public $updated_at, public $created_at, public $id = 0) {
    }

    public function url() {
        return $this->address;
    }
}

class Model {
    public static $caches = array();
}

class SQL {
    public $conds = array();
    public $order = null;

    public static function & current() {
        static $instance = null;
        $instance = $instance ?: new self;
        return $instance;
    }

    public function select($tables, $fields = '*', $conds = null, $order = null) {
        $this->conds = $conds;
        $this->order = $order;
        return $this;
    }

    public function fetchAll() {
        $rows = array();
        foreach (Post::$found as $post)
            $rows[] = array('id' => $post->id);

        return $rows;
    }
}

class Post {
    public static $found = array();
    public static $calls = array();

    public static function feathers() {
        return "posts.feather IN ('text')";
    }

    public static function find($options = array(), $options_for_object = array()) {
        self::$calls[] = $options;
        Model::$caches['post'] = true;

        $posts = array();
        foreach (self::$found as $post)
            if (in_array($post->id, $options['where']['id']))
                $posts[] = $post;

        return $posts;
    }
}

class Page {
    public static $found = array();
    public static $options = array();

    public static function find($options = array(), $options_for_object = array()) {
        self::$options = $options;
        return self::$found;
    }
}
