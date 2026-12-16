<?php
    Config::fallback('emailblog_server', 'imap.gmail.com:993/ssl/novalidate-cert');
    Config::fallback('emailblog_address', 'example@gmail.com');
    Config::fallback('emailblog_pass', 'password');
    Config::fallback('emailblog_subjpass', 'BlogPost');
    Config::fallback('emailblog_mail_checked', time());
    Config::fallback('emailblog_minutes', 60);
    Config::fallback('emailblog_drafts', true);
