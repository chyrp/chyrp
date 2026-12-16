<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Client;
use Chyrp\Tests\TestCase;

/**
 * The tabs of the admin, and its start page, open the first page that a user
 * may use, also if it belongs to a module (#625, needs admin credentials).
 */
final class AdminTabsTest extends TestCase {
    private const MODULES = ['comments', 'contact', 'categorize', 'attachments'];

    private array $enabled_here = [];

    protected function setUp(): void {
        $modules = $this->page($this->admin(), '/admin/?action=modules')->body;
        foreach (self::MODULES as $module)
            if (!str_contains($modules, "action=disable&amp;module=$module&amp;")) {
                $this->assertSame(302, $this->admin()->get("/admin/?action=enable&module=$module&hash=".$this->hash())->status);
                $this->enabled_here[] = $module;
            }
    }

    protected function tearDown(): void {
        foreach ($this->enabled_here as $module)
            $this->admin()->get("/admin/?action=disable&module=$module&hash=".$this->hash());
    }

    private function person(array $permissions): Client {
        $token = bin2hex(random_bytes(4));
        $password = bin2hex(random_bytes(8));
        $this->createGroup("Chyrp test tabs $token", ['view_site', ...$permissions]);
        $this->createUser("chyrp-test-$token", "Chyrp test tabs $token", true, $password);
        return $this->login("chyrp-test-$token", $password);
    }

    public function testEachPersonGetsTheirFirstPage(): void {
        $first = [
            'edit_comment' => 'Comments',
            'manage_messages' => 'Messages',
            'manage_categorize' => 'Categor',
            'manage_attachments' => 'Attachments',
            'add_user' => 'Users',
            'edit_page' => 'Pages',
        ];
        foreach ($first as $permission => $title) {
            $client = $this->person([$permission]);
            foreach (['/admin/', '/admin/?action=manage'] as $path) {
                $body = $this->page($client, $path)->body;
                $this->assertMatchesRegularExpression('~<title>[^<]*'.$title.'~', $body, "$permission, $path");
                $this->assertMatchesRegularExpression('~href="[^"]*action=manage"~', $body, "$permission: the Manage tab is missing.");
            }
            foreach (['write', 'settings', 'extend'] as $tab)
                $this->page($client, "/admin/?action=$tab", 403);
        }
    }

    public function testCoreComesFirst(): void {
        $client = $this->person(['add_post', 'edit_post', 'edit_comment', 'change_settings']);
        foreach (['' => 'Write', 'write' => 'Write', 'manage' => 'Manage Posts', 'settings' => 'Site Configuration'] as $tab => $title)
            $this->assertMatchesRegularExpression('~<title>[^<]*'.$title.'~', $this->page($client, '/admin/'.($tab ? "?action=$tab" : ''))->body);
    }

    public function testWithoutAnyRightTheAdminStaysClosed(): void {
        $client = $this->person([]);
        foreach (['/admin/', '/admin/?action=write', '/admin/?action=manage', '/admin/?action=settings', '/admin/?action=extend'] as $path)
            $this->page($client, $path, 403);
    }
}
