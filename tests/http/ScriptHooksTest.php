<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** Static scripts, and includes/hooks.js.php for modules that still use the deprecated script triggers (#865). */
final class ScriptHooksTest extends TestCase {
    private const HOOKS = '~<script src="([^"]*/includes/hooks\.js\.php\?area=site[^"]*)"~';
    private const ADMIN_HOOKS = '~<script src="([^"]*/includes/hooks\.js\.php\?area=admin[^"]*)"~';
    private const ADMIN = 'Admin.test_scripts = "admin_javascript";';
    private const CORE = "Post.test_scripts = \"javascript\";\n$(document).on(\"chyrp:post_edit_form\", function(event, id) {\nPost.test_scripts_form = id;\n})";

    /** @var \Closure[] */
    private array $restore = [];

    protected function tearDown(): void {
        foreach (array_reverse($this->restore) as $restore)
            $restore();
    }

    private function modules(array $modules): void {
        $list = $this->page($this->admin(), '/admin/?action=modules')->body;
        if (!str_contains($list, 'module=test_scripts&amp;'))
            $this->markTestSkipped('Needs the module in tests/modules/test_scripts, which tests/site.sh copies to the test site.');

        foreach ($modules as $module => $on)
            $this->restore[] = $this->setModule($module, $on);
    }

    /** @return string[] The page's script addresses. */
    private function scripts(string $body): array {
        preg_match_all('~<script src="([^"]+)"~', $body, $matches);
        return array_map('html_entity_decode', $matches[1]);
    }

    public function testLikesLoadsItsStaticScript(): void {
        $this->modules(['likes' => true]);
        $scripts = $this->scripts($this->page($this->guest(), '/')->body);
        $this->assertNotEmpty(preg_grep('~/modules/likes/javascript\.js\?v=\d+$~', $scripts));
        $this->assertEmpty(preg_grep('~/modules/likes/javascript\.php~', $scripts));

        $script = $this->guest()->get('/modules/likes/javascript.js');
        $this->assertSame(200, $script->status);
        $this->assertStringContainsString('url: Chyrp.data.chyrp_url + "/includes/ajax.php",', $script->body);
        $this->assertStringNotContainsString('<?php', $script->body);
    }

    public function testAHookedTriggerIsPrintedAfterItsModulesScript(): void {
        $this->modules(['likes' => true, 'comments' => true, 'test_scripts' => true]);
        $body = $this->page($this->guest(), '/')->body;
        $this->assertSame(1, preg_match(self::HOOKS, $body, $hooks), "The page doesn't link hooks.js.php.");
        $this->assertLessThan(strpos($body, 'includes/hooks.js.php'), strpos($body, 'modules/likes/javascript.js'));
        $this->assertLessThan(strpos($body, 'includes/hooks.js.php'), strpos($body, 'modules/comments/javascript.js'));
        $this->assertMatchesRegularExpression('~[?&]v=\d+$~', html_entity_decode($hooks[1]));

        $script = $this->guest()->get(html_entity_decode($hooks[1]));
        $this->assertSame(200, $script->status);
        $this->assertStringContainsString('javascript', (string) $script->header('content-type'));
        $this->assertSame(self::CORE."\n\nlikes.test_scripts = \"likes_javascript\";\nComment.test_scripts = \"comments_javascript\";", trim($script->body));
    }

    public function testNothingLinksTheHooksWithoutAModuleThatHooksThem(): void {
        $this->modules(['likes' => true, 'comments' => true, 'tags' => true, 'test_scripts' => false]);
        $this->assertSame(0, preg_match(self::HOOKS, $this->page($this->guest(), '/')->body));
        $this->assertSame('', trim($this->guest()->get('/includes/hooks.js.php?area=site')->body));
        $this->assertSame(0, preg_match(self::ADMIN_HOOKS, $this->page($this->admin(), '/admin/?action=write_post')->body));
        $this->assertSame('', trim($this->admin()->get('/includes/hooks.js.php?area=admin')->body));
    }

    public function testTheAdminTriggerIsPrintedAfterAdminJsAndBeforeTheAdminThemesScript(): void {
        $this->modules(['test_scripts' => true]);
        $body = $this->page($this->admin(), '/admin/?action=write_post')->body;
        $this->assertSame(1, preg_match(self::ADMIN_HOOKS, $body, $hooks), "The admin page doesn't link hooks.js.php.");
        $this->assertLessThan(strpos($body, 'includes/hooks.js.php'), strpos($body, '/includes/admin.js?v='));
        $this->assertLessThan(strpos($body, '/admin/themes/default/javascript.js?v='), strpos($body, 'includes/hooks.js.php'));
        $this->assertMatchesRegularExpression('~[?&]v=\d+$~', html_entity_decode($hooks[1]));

        $script = $this->admin()->get(html_entity_decode($hooks[1]));
        $this->assertSame(200, $script->status);
        $this->assertStringContainsString('javascript', (string) $script->header('content-type'));
        $this->assertSame(self::ADMIN, trim($script->body));
        $this->assertSame(self::CORE, trim($this->guest()->get('/includes/hooks.js.php?area=site')->body), 'The admin trigger stays off public pages.');
    }

    public function testTheOldAdminScriptSendsTheNewOneWithThePagesValues(): void {
        $this->modules(['test_scripts' => true]);
        $script = $this->admin()->get('/includes/admin.js.php?action=edit_group');
        $this->assertSame(200, $script->status);
        $this->assertStringContainsString('javascript', (string) $script->header('content-type'));
        $this->assertSame(1, preg_match('~^window\.ChyrpData = (\{.*\});\n~', $script->body, $data), 'The values come first.');
        $data = json_decode($data[1], true);
        $this->assertSame('edit_group', $data['action']);
        $this->assertArrayHasKey('wysiwyg', $data);
        $this->assertSame('Toggle All', $data['strings']['toggle_all']);
        $this->assertSame('admin', $data['test_scripts']['area']);
        $this->assertStringContainsString("Chyrp.data = window.ChyrpData\n", $script->body);
        $this->assertStringContainsString(file_get_contents(__DIR__.'/../../includes/admin.js'), $script->body);
        $this->assertStringEndsWith(self::ADMIN, trim($script->body));
    }

    public function testATriggerOfAModuleThatIsOffIsLeftOut(): void {
        $this->modules(['likes' => false, 'comments' => false, 'test_scripts' => true]);
        $this->assertSame(1, preg_match(self::HOOKS, $this->page($this->guest(), '/')->body));
        $this->assertSame(self::CORE, trim($this->guest()->get('/includes/hooks.js.php?area=site')->body));
    }

    public function testTheOldCoreScriptSendsTheNewOneWithThePagesValues(): void {
        $this->modules(['likes' => true, 'comments' => true, 'test_scripts' => true]);
        $script = $this->guest()->get('/includes/javascript.php?action=search');
        $this->assertSame(200, $script->status);
        $this->assertStringContainsString('javascript', (string) $script->header('content-type'));
        $this->assertSame(1, preg_match('~^window\.ChyrpData = (\{.*\});\n~', $script->body, $data), 'The values come first.');
        $this->assertSame('search', json_decode($data[1], true)['action']);
        $this->assertStringContainsString("Chyrp.data = window.ChyrpData\n", $script->body);
        $this->assertStringContainsString(file_get_contents(__DIR__.'/../../includes/javascript.js'), $script->body);
        $this->assertStringEndsWith(self::CORE, trim($script->body));
        $this->assertStringNotContainsString('likes_javascript', $script->body);
    }
}
