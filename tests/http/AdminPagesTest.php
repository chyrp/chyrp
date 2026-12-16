<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** Admin screens load cleanly (needs admin credentials). Nothing is changed. */
final class AdminPagesTest extends TestCase {
    public static function adminPages(): array {
        $pages = ['write_post', 'write_page', 'manage_posts', 'manage_pages', 'manage_users', 'manage_groups',
                  'general_settings', 'content_settings', 'user_settings', 'route_settings',
                  'modules', 'feathers', 'themes', 'export', 'import'];
        return array_combine($pages, array_map(fn($page) => [$page], $pages));
    }

    #[DataProvider('adminPages')]
    public function testAdminPageLoads(string $action): void {
        $response = $this->page($this->admin(), "/admin/?action=$action");
        $this->assertStringContainsString('id="header"', $response->body);
    }

    public function testWritePageLoadsTheEditorWhenEnabled(): void {
        $settings = $this->page($this->admin(), '/admin/?action=content_settings');
        if (!preg_match('~name="enable_wysiwyg"[^>]*checked~', $settings->body))
            $this->markTestSkipped('The WYSIWYG editor is turned off in Content settings.');

        $write = $this->page($this->admin(), '/admin/?action=write_post');
        $this->assertStringContainsString('tiptap/editor.min.js', $write->body);
        $this->assertStringContainsString('tiptap/editor.css', $write->body);

        $bundle = $this->admin()->get('/includes/lib/gz.php?file=tiptap/editor.min.js');
        $this->assertSame(200, $bundle->status);
        $this->assertStringContainsString('ChyrpEditor', $bundle->body);
    }

    public function testUnknownPagesDoNotShowTheServersFolders(): void {
        foreach ([$this->guest(), $this->admin()] as $client) {
            $body = $client->get('/admin/?action=chyrp_test_missing')->body;
            $this->assertStringContainsString('admin/themes/default/pages/chyrp_test_missing.twig', $body);
            $this->assertStringNotContainsString('/admin/themes/default/pages/chyrp_test_missing.twig', $body);
        }
    }
}
