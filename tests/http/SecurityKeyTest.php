<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/**
 * Admin actions that change content refuse a request without the security
 * key. Modules they belong to are enabled for the test if they aren't.
 */
final class SecurityKeyTest extends TestCase {
    private array $enabled_here = [];

    protected function setUp(): void {
        $modules = $this->page($this->admin(), '/admin/?action=modules')->body;
        foreach (['comments', 'tags', 'categorize'] as $module) {
            if (str_contains($modules, "action=disable&amp;module=$module&amp;"))
                continue;

            $response = $this->admin()->get("/admin/?action=enable&module=$module&hash=".$this->hash());
            $this->assertSame(302, $response->status, "The $module module couldn't be enabled.");
            $this->enabled_here[] = $module;
        }
    }

    protected function tearDown(): void {
        foreach ($this->enabled_here as $module)
            $this->assertSame(302, $this->admin()->get("/admin/?action=disable&module=$module&hash=".$this->hash())->status,
                              "The $module module couldn't be disabled again.");
    }

    public function testScriptsDontContainTheKey(): void {
        $key = $this->hash();
        foreach (['/includes/javascript.js', '/includes/javascript.php?action=index', '/modules/comments/javascript.js',
                  '/modules/likes/javascript.js', '/modules/tags/tags.js', '/includes/hooks.js.php?area=site',
                  '/admin/themes/default/javascript.php?action=manage_pages', '/includes/admin.js', '/includes/admin.js.php?action=manage_pages',
                  '/includes/hooks.js.php?area=admin'] as $path) {
            $response = $this->admin()->get($path);
            $this->assertSame(200, $response->status, "$path isn't there.");
            $this->assertStringNotContainsString($key, $response->body, "$path contains the security key.");
        }

        foreach (['/', '/admin/?action=manage_posts'] as $path) {
            $this->assertSame(1, preg_match('~<script type="application/json" id="chyrp-data">([^<]*)</script>~', $this->page($this->admin(), $path)->body, $block),
                              "$path has no data block.");
            $this->assertStringNotContainsString($key, $block[1], "The data block of $path contains the security key.");
        }
    }

    public function testPagesCarryTheKeyForLoggedInUsersOnly(): void {
        $key = $this->hash();
        $this->assertStringContainsString('<meta name="chyrp-hash" content="'.$key.'"', $this->page($this->admin(), '/')->body);
        $this->assertStringContainsString('<meta name="chyrp-hash" content="'.$key.'"', $this->page($this->admin(), '/admin/?action=manage_pages')->body);
        $this->assertStringNotContainsString('chyrp-hash', $this->page($this->guest(), '/')->body);
    }

    public function testTaggingWorksWithTheKey(): void {
        $id = $this->createPost(self::marker('tag with key'), 'A post to tag.');
        try {
            $response = $this->admin()->post('/includes/ajax.php', ['action' => 'tag_post', 'post' => (string) $id, 'name' => 'chyrp-test-tag', 'hash' => $this->hash()]);
            $this->assertSame('chyrp-test-tag', json_decode($response->body, true)['tag'] ?? null, "Tagging a post with the security key didn't work.");
        } finally {
            $this->deletePost($id);
        }
    }

    public function testExtendDragAndDropNeedsTheKeyAndToggleExtensions(): void {
        $response = $this->admin()->post('/includes/ajax.php', ['action' => 'disable_module', 'extension' => 'aggregator']);
        $this->assertStringContainsString('Invalid security key.', $response->body, 'A module was disabled over AJAX without the security key.');

        $token = bin2hex(random_bytes(4));
        $group = $this->createGroup("Chyrp test settings $token", ['view_site', 'change_settings']);
        $password = bin2hex(random_bytes(8));
        $user = $this->createUser("chyrp-test-$token", "Chyrp test settings $token", true, $password);
        try {
            $client = $this->login("chyrp-test-$token", $password);
            preg_match('~<meta name="chyrp-hash" content="([^"]+)"~', $this->page($client, '/admin/?action=general_settings')->body, $key);
            $this->assertNotEmpty($key, 'The settings page has no security key.');
            $response = $client->post('/includes/ajax.php', ['action' => 'disable_module', 'extension' => 'aggregator', 'hash' => $key[1]]);
            $this->assertStringContainsString('sufficient privileges', $response->body,
                                              'Someone who may change settings but not enable extensions disabled a module.');
        } finally {
            $this->deleteUser($user);
            $this->deleteGroup($group);
        }
    }

    public function testActionsRefuseRequestsWithoutTheKey(): void {
        $admin = $this->admin();
        $requests = [
            ['/admin/?action=update_comment', ['id' => '1', 'body' => 'x', 'author' => 'x', 'author_url' => '', 'author_email' => 'x@example.test']],
            ['/admin/?action=bulk_comments', ['comment[1]' => 'on', 'delete' => '1']],
            ['/admin/?action=add_category', ['add' => '1', 'name' => 'Chyrp test category']],
            ['/admin/?action=edit_category', ['update' => '1', 'id' => '1', 'name' => 'Chyrp test category']],
            ['/includes/ajax.php', ['action' => 'delete_comment', 'id' => '1']],
            ['/includes/ajax.php', ['action' => 'organize_pages']],
            ['/includes/ajax.php', ['action' => 'tag_post', 'post' => '1', 'name' => 'chyrp-test']],
        ];

        $key = $this->hash();
        $keys = ['no key' => [], 'a wrong key' => ['hash' => strrev($key)], 'the key in a list' => ['hash[0]' => $key],
                 'part of the key' => ['hash' => substr($key, 0, -1)]];

        foreach ($requests as [$path, $fields])
            foreach ($keys as $what => $hash) {
                $response = $admin->post($path, $fields + $hash);
                $this->assertSame(403, $response->status, "$path (".($fields['action'] ?? 'form').") worked with $what.");
            }
    }

    public function testAjaxActionsCheckTheKey(): void {
        $admin = $this->admin();
        $key = $this->hash();

        $response = $admin->post('/includes/ajax.php', ['action' => 'organize_pages', 'hash' => $key]);
        $this->assertSame(200, $response->status, "Organizing the pages with the security key didn't work.");

        foreach (['enable_module', 'disable_module', 'enable_feather', 'disable_feather'] as $action)
            foreach (['a wrong key' => ['hash' => strrev($key)], 'the key in a list' => ['hash[0]' => $key]] as $what => $hash) {
                $response = $admin->post('/includes/ajax.php', ['action' => $action, 'extension' => 'chyrp-test-none'] + $hash);
                $this->assertStringContainsString('Invalid security key.', $response->body, "$action was accepted with $what.");
            }
    }

    public function testPreviewingAThemeAndClearingTheCacheNeedTheKey(): void {
        $cacher = !str_contains($this->page($this->admin(), '/admin/?action=modules')->body, 'action=disable&amp;module=cacher&amp;');
        if ($cacher)
            $this->assertSame(302, $this->admin()->get('/admin/?action=enable&module=cacher&hash='.$this->hash())->status);
        try {
            foreach (['preview_theme&theme=stardust', 'clear_cache'] as $action) {
                $this->assertSame(403, $this->admin()->get("/admin/?action=$action")->status, $action);
                $this->assertSame(403, $this->admin()->get("/admin/?action=$action&hash=wrong")->status, $action);
            }

            $this->assertSame(302, $this->admin()->get('/admin/?action=clear_cache&hash='.$this->hash())->status);
            $this->assertStringContainsString('action=clear_cache&amp;hash='.$this->hash(), $this->page($this->admin(), '/admin/?action=cache_settings')->body);
            foreach (['start', 'stop'] as $step)
                $this->assertSame(302, $this->admin()->get('/admin/?action=preview_theme&theme=stardust&hash='.$this->hash())->status, $step);
            $this->assertStringContainsString('"&hash="~ site.secure_hashkey %}"><span class="icon icon-magnifier"',
                                              file_get_contents(dirname(__DIR__, 2).'/admin/themes/default/pages/themes.twig'));
        } finally {
            if ($cacher)
                $this->admin()->get('/admin/?action=disable&module=cacher&hash='.$this->hash());
        }
    }
}
