<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** The page's data block, which scripts read as Chyrp.data (#865). */
final class ScriptDataTest extends TestCase {
    private const BLOCK = '~<script type="application/json" id="chyrp-data">([^<]*)</script>~';

    private ?\Closure $restore = null;

    protected function tearDown(): void {
        if ($this->restore)
            ($this->restore)();
    }

    /** @return array{string, array} The block as printed and decoded. */
    private function block(string $body): array {
        $this->assertSame(1, preg_match_all(self::BLOCK, $body, $matches), 'The page should have one data block.');
        $data = json_decode($matches[1][0], true);
        $this->assertIsArray($data, 'The data block is not a JSON object.');
        return [$matches[1][0], $data];
    }

    private function needsModule(): void {
        if (!str_contains($this->page($this->admin(), '/admin/?action=modules')->body, 'module=test_scripts&amp;'))
            $this->markTestSkipped('Needs the module in tests/modules/test_scripts, which tests/site.sh copies to the test site.');

        $this->restore = $this->setModule('test_scripts', true);
    }

    public function testPublicPagesHaveTheBlockBeforeTheirScripts(): void {
        $body = $this->page($this->guest(), '/')->body;
        [, $data] = $this->block($body);
        $this->assertSame('index', $data['action']);
        $this->assertSame(self::baseUrl(), $data['chyrp_url']);
        $this->assertArrayHasKey('url', $data);
        $this->assertLessThan(strpos($body, '<script src='), strpos($body, 'id="chyrp-data"'), 'The block comes after a script.');
    }

    public function testAdminPagesHaveTheBlockBeforeTheirScripts(): void {
        $body = $this->page($this->admin(), '/admin/?action=manage_posts')->body;
        [, $data] = $this->block($body);
        $this->assertSame('manage_posts', $data['action']);
        $this->assertSame(self::baseUrl(), $data['chyrp_url']);
        $this->assertLessThan(strpos($body, '<script src='), strpos($body, 'id="chyrp-data"'), 'The block comes after a script.');
    }

    public function testAdminPagesHaveTheAdminScriptsValues(): void {
        $body = $this->page($this->admin(), '/admin/?action=write_post')->body;
        [, $data] = $this->block($body);
        $this->assertIsBool($data['wysiwyg']);
        $this->assertSame(['confirm_delete_group'      => 'You are a member of this group. Are you sure you want to delete it?',
                           'toggle_all'                => 'Toggle All',
                           'bookmarklet'               => 'Chyrp!',
                           'preview'                   => 'Preview &rarr;',
                           'fewer_options'             => '&uarr; Fewer Options',
                           'more_options'              => 'More Options &darr;',
                           'confirm_group_permissions' => 'You are a member of this group. Are you sure the permissions are as you want them?'],
                          $data['strings']);
        $this->assertArrayNotHasKey('load_more', $data);

        $this->assertMatchesRegularExpression('~<script src="[^"]*/includes/admin\.js\?v=\d+"~', $body);
        $this->assertStringNotContainsString('admin.js.php', $body);

        $script = $this->admin()->get('/includes/admin.js');
        $this->assertSame(200, $script->status);
        $this->assertStringContainsString('var site_url = Chyrp.data.chyrp_url', $script->body);
        $this->assertStringNotContainsString('<?php', $script->body);
    }

    public function testEveryGuestGetsTheSameBlock(): void {
        foreach (['/', '/?action=archive'] as $path)
            $this->assertSame($this->block($this->page($this->guest(), $path)->body)[0],
                              $this->block($this->page($this->guest(), $path)->body)[0], $path);
    }

    public function testTheBlockNeverHoldsTheSecurityKey(): void {
        $key = $this->hash();
        foreach (['/', '/admin/?action=manage_posts', '/admin/?action=write_post'] as $path)
            $this->assertStringNotContainsString($key, $this->block($this->page($this->admin(), $path)->body)[0], $path);
    }

    public function testModulesAddTheirValuesForEachArea(): void {
        $this->needsModule();

        $site = $this->block($this->page($this->guest(), '/')->body);
        $this->assertSame(['area' => 'site', 'text' => '</script>"\'&'], $site[1]['test_scripts']);
        $this->assertStringContainsString('"text":"\u003C/script\u003E\u0022\u0027\u0026"', $site[0]);

        $admin = $this->block($this->page($this->admin(), '/admin/?action=manage_posts')->body);
        $this->assertSame('admin', $admin[1]['test_scripts']['area']);
    }
}
