<?php
    class TestFrames extends Modules {
        static function frame_headers($headers) {
            unset($headers['X-Frame-Options']);
            $headers['Content-Security-Policy'] = "frame-ancestors 'self' https://frames.example.test";
            return $headers;
        }
    }
