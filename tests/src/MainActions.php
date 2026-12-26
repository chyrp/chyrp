<?php

namespace Chyrp\Tests;

/**
 * Every ?action= that MainController answers, and what it answers an
 * administrator and a guest who send nothing else (#892). The list is written
 * out, so an action that stops answering fails the tests that use it. Logout
 * isn't asked as the administrator, because it would end the shared session;
 * the HTTP test logs a user out on their own.
 */
final class MainActions {
    /** @return array<string, array{?string, ?string}> The administrator's and the guest's answer per action. */
    public static function answers(): array {
        return [
            'index'                => ['200 Chyrp tests', '200 Chyrp tests'],
            'archive'              => ['200 Archive', '200 Archive'],
            'search'               => ['200 Search results for ""', '200 Search results for ""'],
            'drafts'               => ['200 Drafts', '403 Access Denied'],
            'view'                 => ['404 404', '404 404'],
            'page'                 => ['404 404', '404 404'],
            'author'               => ['302 /', '302 /'],
            'rss'                  => ['301 /?action=feed', '301 /?action=feed'],
            'id'                   => ['404 404', '404 404'],
            'toggle_admin'         => ['302 /', '302 /'],
            'cookies_notification' => ['200 ', '200 '],
            'register'             => ['403 Registration Disabled', '403 Registration Disabled'],
            'validate'             => ['403 Error', '400 Error'],
            'login'                => ['403 Error', '200 Log In'],
            'logout'               => [null, '403 Error'],
            'controls'             => ['200 Controls', '403 Error'],
            'lost_password'        => ['200 Lost Password', '200 Lost Password'],
            'reset_password'       => ['403 Error', '403 Error'],
            'random'               => [null, null],
            'feed'                 => ['200 Chyrp tests', '200 Chyrp tests'],
        ];
    }
}
