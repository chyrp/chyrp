<?php

namespace Chyrp\Tests;

/**
 * Every ?action= that AdminController answers, and what it answers an
 * administrator and a guest who send nothing else (#851). The list is written
 * out, so an action that stops answering fails the tests that use it. Update
 * isn't asked as the administrator, because then it reaches GitHub, nor is
 * uploaded_images, which answers with JSON instead of a page.
 */
final class AdminActions {
    /** @return array<string, array{?string, string}> The administrator's and the guest's answer per action. */
    public static function answers(): array {
        return [
            'bookmarklet'        => ['200 Chyrp!', '403 Access Denied'],
            'write_post'         => ['200 Write', '403 Access Denied'],
            'add_post'           => ['403 Access Denied', '403 Access Denied'],
            'edit_post'          => ['400 No ID Specified', '400 No ID Specified'],
            'update_post'        => ['302 /admin/?action=manage_posts', '302 /admin/?action=manage_posts'],
            'delete_post'        => ['400 No ID Specified', '400 No ID Specified'],
            'destroy_post'       => ['400 No ID Specified', '400 No ID Specified'],
            'manage_posts'       => ['200 Manage Posts', '403 Access Denied'],
            'upload_image'       => ['400 Upload Error', '403 Access Denied'],
            'uploaded_images'    => [null, '403 Access Denied'],
            'write_page'         => ['200 Add Page', '403 Access Denied'],
            'add_page'           => ['403 Access Denied', '403 Access Denied'],
            'edit_page'          => ['400 No ID Specified', '403 Access Denied'],
            'update_page'        => ['403 Access Denied', '403 Access Denied'],
            'reorder_pages'      => ['403 Access Denied', '403 Access Denied'],
            'delete_page'        => ['400 No ID Specified', '403 Access Denied'],
            'destroy_page'       => ['400 No ID Specified', '403 Access Denied'],
            'manage_pages'       => ['200 Manage Pages', '403 Access Denied'],
            'new_user'           => ['200 Add User', '403 Access Denied'],
            'add_user'           => ['403 Access Denied', '403 Access Denied'],
            'edit_user'          => ['400 No ID Specified', '403 Access Denied'],
            'update_user'        => ['400 No ID Specified', '400 No ID Specified'],
            'delete_user'        => ['400 No ID Specified', '403 Access Denied'],
            'destroy_user'       => ['400 No ID Specified', '403 Access Denied'],
            'manage_users'       => ['200 Manage Users', '403 Access Denied'],
            'new_group'          => ['200 New Group', '403 Access Denied'],
            'add_group'          => ['403 Access Denied', '403 Access Denied'],
            'edit_group'         => ['400 No ID Specified', '403 Access Denied'],
            'update_group'       => ['403 Access Denied', '403 Access Denied'],
            'delete_group'       => ['400 No ID Specified', '403 Access Denied'],
            'destroy_group'      => ['400 No ID Specified', '403 Access Denied'],
            'manage_groups'      => ['200 Manage Groups', '403 Access Denied'],
            'export'             => ['200 Export', '403 Access Denied'],
            'import'             => ['200 Import', '403 Access Denied'],
            'import_chyrp'       => ['302 /admin/?action=import', '403 Access Denied'],
            'import_wordpress'   => ['302 /admin/?action=import', '403 Access Denied'],
            'import_ghost'       => ['302 /admin/?action=import', '403 Access Denied'],
            'import_tumblr'      => ['302 /admin/?action=import', '403 Access Denied'],
            'import_textpattern' => ['302 /admin/?action=import', '403 Access Denied'],
            'import_movabletype' => ['302 /admin/?action=import', '403 Access Denied'],
            'modules'            => ['200 Modules', '403 Access Denied'],
            'feathers'           => ['200 Feathers', '403 Access Denied'],
            'themes'             => ['200 Themes', '403 Access Denied'],
            'enable'             => ['403 Access Denied', '403 Access Denied'],
            'disable'            => ['404 Error', '403 Access Denied'],
            'change_theme'       => ['403 Access Denied', '403 Access Denied'],
            'change_admin_theme' => ['403 Access Denied', '403 Access Denied'],
            'preview_theme'      => ['403 Access Denied', '403 Access Denied'],
            'general_settings'   => ['200 Site Configuration', '403 Access Denied'],
            'content_settings'   => ['200 Content Settings', '403 Access Denied'],
            'user_settings'      => ['200 User Settings', '403 Access Denied'],
            'route_settings'     => ['200 Route Settings', '403 Access Denied'],
            'help'               => ['200 Post Slugs', '200 Post Slugs'],
            'update'             => [null, '403 Access Denied'],
        ];
    }
}
