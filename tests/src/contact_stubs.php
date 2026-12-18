<?php

/*
 * Stand-ins for the Contact module's unit tests, which run in their own
 * processes with the real SQL class on an in-memory SQLite database. Trigger
 * runs the filters a test sets, Page finds the pages a test lists (address =>
 * public?), and contact_test_mail() records mails instead of sending them.
 * The rest comes from attachment_stubs.php.
 */

class Trigger {
    public $calls = [];
    public $priorities = [];
    public $filters = [];

    public static function & current() {
        static $instance = null;
        $instance = $instance ?: new self;
        return $instance;
    }

    public function call($name, ...$args) {
        $this->calls[] = [$name, $args];
        return false;
    }

    public function exists($name) {
        return isset($this->filters[$name]);
    }

    public function filter(&$target, $name, ...$args) {
        if (is_string($name) and isset($this->filters[$name]))
            $target = ($this->filters[$name])($target, ...$args) ?? $target;

        return $target;
    }
}

class Page {
    public static $pages = [];
    public $url = '';
    public $public = false;
    public $no_results = true;

    public function __construct($where = [], $options = []) {
        $url = $where['url'] ?? null;
        if (is_string($url) and isset(self::$pages[$url]))
            [$this->url, $this->public, $this->no_results] = [$url, self::$pages[$url], false];
    }

    public function url() {
        return 'https://example.test/blog/?action=page&amp;url='.urlencode($this->url);
    }
}

class ContactMails {
    public static $mails = [];
    public static $answer = true;
}

function contact_test_mail($to, $subject, $body, $headers) {
    ContactMails::$mails[] = ['to' => $to, 'subject' => $subject, 'body' => quoted_printable_decode(str_replace("\n", "\r\n", $body)), 'headers' => $headers];
    if (ContactMails::$answer instanceof Throwable)
        throw ContactMails::$answer;

    return ContactMails::$answer;
}

require_once __DIR__.'/attachment_stubs.php';
