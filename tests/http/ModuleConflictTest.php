<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** A module isn't enabled while one that it conflicts with is on (#727; needs admin credentials). */
final class ModuleConflictTest extends TestCase {
    private array $undo = [];

    protected function setUp(): void {
        foreach (['markdown', 'smartypants', 'textilize'] as $module)
            array_unshift($this->undo, $this->setModule($module, false));
    }

    protected function tearDown(): void {
        foreach (['markdown', 'smartypants', 'textilize'] as $module)
            $this->setModule($module, false);
        foreach ($this->undo as $undo)
            $undo();
    }

    private function enabled(string $module): bool {
        return str_contains($this->page($this->admin(), '/admin/?action=modules')->body, "action=disable&amp;module=$module&amp;");
    }

    public static function pairs(): array {
        return ['one' => [['markdown'], 'textilize', 'Textilize wasn\'t enabled, because it conflicts with Markdown.'],
                'two' => [['markdown', 'smartypants'], 'textilize', 'Textilize wasn\'t enabled, because it conflicts with Markdown, SmartyPants.'],
                'the other way round' => [['textilize'], 'smartypants', 'SmartyPants wasn\'t enabled, because it conflicts with Textilize.']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('pairs')]
    public function testTheLinkIsRefused(array $on, string $module, string $message): void {
        foreach ($on as $name)
            $this->setModule($name, true);

        $response = $this->admin()->get("/admin/?action=enable&module=$module&hash=".$this->hash());
        $this->assertSame(302, $response->status);
        $this->assertStringContainsString('<p class="message boo">'.$message.'</p>', $this->page($this->admin(), '/admin/?action=modules')->body);
        $this->assertFalse($this->enabled($module));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('pairs')]
    public function testTheDropIsRefused(array $on, string $module, string $message): void {
        foreach ($on as $name)
            $this->setModule($name, true);

        $response = $this->admin()->post('/includes/ajax.php', ['action' => 'enable_module', 'extension' => $module, 'hash' => $this->hash()]);
        $this->assertSame(409, $response->status);
        $this->assertSame(['notifications' => [$message]], json_decode($response->body, true));
        $this->assertFalse($this->enabled($module));
    }

    public function testModulesWithoutAConflictAreEnabledTogether(): void {
        $this->setModule('markdown', true);
        $response = $this->admin()->post('/includes/ajax.php', ['action' => 'enable_module', 'extension' => 'smartypants', 'hash' => $this->hash()]);
        $this->assertSame(200, $response->status);
        $this->assertTrue($this->enabled('smartypants'));
        $this->assertTrue($this->enabled('markdown'));
    }
}
