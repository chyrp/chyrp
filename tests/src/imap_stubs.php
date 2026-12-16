<?php

/** Stand-ins for the IMAP extension: a mailbox with one email. */
if (!extension_loaded('imap')) {
    define('CL_EXPUNGE', 32768);

    function imap_open($mailbox, $user, $password) {
        return true;
    }

    function imap_search($inbox, $criteria) {
        return [1];
    }

    function imap_body($inbox, $number) {
        return '<p>Text <script>marker</script><b onclick="marker">bold</b></p>';
    }

    function imap_headerinfo($inbox, $number) {
        return (object) ['Subject' => $GLOBALS['imap_subject'] ?? 'BlogPost Hello'];
    }

    function imap_utf8($text) {
        return iconv_mime_decode($text, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
    }

    function imap_delete($inbox, $number) {
        return true;
    }

    function imap_close($inbox, $flags) {
        return true;
    }
}

/** A database whose first user has the ID 7. */
class SQL {
    public static function current() {
        return new self;
    }

    public function select() {
        return $this;
    }

    public function fetchColumn() {
        return 7;
    }
}
