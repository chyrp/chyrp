<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Response;
use Chyrp\Tests\TestCase;

/**
 * The Comments module's script is a plain file, and the settings and texts it uses are in the page's data block
 * (#865). The Comments module is enabled for the test if it isn't, and its settings are put back afterwards.
 */
final class CommentScriptTest extends TestCase {
    private const BLOCK = '~<script type="application/json" id="chyrp-data">([^<]*)</script>~';

    /** @var \Closure[] Functions that change back what the test changed. */
    private array $restore = [];

    protected function setUp(): void {
        $this->restore[] = $this->setModule('comments', true);
        $before = $this->settingsFields($this->page($this->admin(), '/admin/?action=comment_settings'));
        $this->restore[] = fn() => $this->saveSettings($before);
    }

    protected function tearDown(): void {
        $failed = null;
        foreach (array_reverse($this->restore) as $restore) {
            try {
                $restore();
            } catch (\Throwable $e) {
                $failed ??= $e;
            }
        }
        if (isset($failed))
            throw $failed;
    }

    /** @return array<string, string> The comment settings form's fields as they are. */
    private function settingsFields(Response $settings): array {
        preg_match('~<option value="([a-z]+)" selected~', $settings->body, $status);
        $fields = ['default_comment_status' => $status[1]];
        foreach (['akismet_api_key', 'allowed_comment_html', 'comments_per_page', 'auto_reload_comments'] as $name)
            $fields[$name] = (string) $settings->inputValue($name);
        foreach (['enable_reload_comments', 'allow_nested_comments'] as $name)
            if (preg_match('~name="'.$name.'" checked~', $settings->body))
                $fields[$name] = 'on';
        return $fields;
    }

    private function saveSettings(array $fields): void {
        $this->assertSame(302, $this->admin()->post('/admin/?action=comment_settings', ['hash' => $this->hash()] + $fields)->status,
                          "The comment settings weren't saved.");
    }

    private function changeSettings(array $changes): void {
        $fields = $this->settingsFields($this->page($this->admin(), '/admin/?action=comment_settings'));
        foreach ($changes as $name => $value)
            if ($value === null)
                unset($fields[$name]);
            else
                $fields[$name] = $value;
        $this->saveSettings($fields);
    }

    private function data(string $body): array {
        $this->assertSame(1, preg_match(self::BLOCK, $body, $block), 'The page has no data block.');
        return json_decode(html_entity_decode($block[1], ENT_QUOTES), true);
    }

    public function testTheScriptIsAPlainFile(): void {
        $body = $this->page($this->guest(), '/')->body;
        $this->assertMatchesRegularExpression('~<script src="[^"]*/modules/comments/javascript\.js\?v=\d+"~', $body);
        $this->assertStringNotContainsString('modules/comments/javascript.php', $body);

        $script = $this->guest()->get('/modules/comments/javascript.js');
        $this->assertSame(200, $script->status);
        $this->assertStringContainsString('Chyrp.data.comments', $script->body);
        $this->assertStringNotContainsString('<?php', $script->body);
    }

    public function testTheReloadTimerTakesAFunction(): void {
        $script = $this->guest()->get('/modules/comments/javascript.js');
        $this->assertSame(200, $script->status);
        $this->assertStringContainsString('setInterval(function() { Comment.reload() }, Chyrp.data.comments.reload * 1000)', $script->body);
        $this->assertDoesNotMatchRegularExpression('~setInterval\(\s*["\']~', $script->body, 'A string timer needs unsafe-eval.');
        $this->assertStringNotContainsString('Chyrp.data.comments.ajax', $script->body);
    }

    public function testTheValuesFollowTheSettings(): void {
        $this->changeSettings(['comments_per_page' => '7', 'auto_reload_comments' => '12',
                               'enable_reload_comments' => 'on', 'allow_nested_comments' => 'on']);
        $data = $this->data($this->page($this->guest(), '/')->body);
        $this->assertTrue($data['ajax'], 'The script reads core\'s ajax value.');
        $comments = $data['comments'];
        $this->assertSame(['reload', 'nested', 'per_page', 'strings'], array_keys($comments));
        $this->assertEquals(12, $comments['reload']);
        $this->assertTrue($comments['nested']);
        $this->assertSame(7, $comments['per_page']);
        $this->assertSame(['confirm_delete' => "Are you sure you want to delete this comment?\n\nIt cannot be restored if you do this.",
                           'fewer_options'  => '&uarr; Fewer Options',
                           'more_options'   => 'More Options &darr;'], $comments['strings']);

        $this->changeSettings(['auto_reload_comments' => '2.5', 'enable_reload_comments' => 'on']);
        $this->assertEquals(2.5, $this->data($this->page($this->guest(), '/')->body)['comments']['reload']);

        $this->changeSettings(['enable_reload_comments' => null, 'allow_nested_comments' => null]);
        $comments = $this->data($this->page($this->guest(), '/')->body)['comments'];
        $this->assertEquals(0, $comments['reload']);
        $this->assertFalse($comments['nested']);

        $this->changeSettings(['auto_reload_comments' => 'soon', 'enable_reload_comments' => 'on']);
        $this->assertEquals(0, $this->data($this->page($this->guest(), '/')->body)['comments']['reload']);
    }

    public function testTheAdminHasNoCommentsValues(): void {
        $this->assertArrayNotHasKey('comments', $this->data($this->page($this->admin(), '/admin/?action=manage_posts')->body));
    }
}
