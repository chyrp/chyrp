<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/**
 * The Tags module's script is a plain file, on public pages for editing posts in place and in the admin (#865).
 * The Tags module is enabled for the test if it isn't.
 */
final class TagsScriptTest extends TestCase {
    private const SCRIPT = '~<script src="[^"]*/modules/tags/tags\.js\?v=\d+"~';

    /** @var \Closure[] Functions that change back what the test changed. */
    private array $restore = [];

    protected function setUp(): void {
        $this->restore[] = $this->setModule('tags', true);
    }

    protected function tearDown(): void {
        foreach (array_reverse($this->restore) as $restore)
            $restore();
    }

    public function testPublicPagesAndTheAdminLoadIt(): void {
        $this->assertMatchesRegularExpression(self::SCRIPT, $this->page($this->guest(), '/')->body);
        $this->assertMatchesRegularExpression(self::SCRIPT, $this->page($this->admin(), '/admin/?action=write_post')->body);

        $script = $this->guest()->get('/modules/tags/tags.js');
        $this->assertSame(200, $script->status);
        $this->assertStringContainsString('function add_tag(name) {', $script->body);
        $this->assertStringContainsString('url: Chyrp.data.chyrp_url + "/includes/ajax.php",', $script->body);
        $this->assertStringNotContainsString('<?php', $script->body);
    }

    public function testThePageHasNoInlineCopy(): void {
        $this->assertStringNotContainsString('function add_tag(name)', $this->page($this->admin(), '/admin/?action=write_post')->body);
    }
}
