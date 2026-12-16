<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Response;
use Chyrp\Tests\TestCase;

/**
 * The Theme Editor module shows a theme's file exactly as it is, saves it
 * unchanged, and doesn't print what else is in its address. The module is
 * enabled for the test if it isn't, and the test's file is deleted.
 */
final class ThemeEditorTest extends TestCase {
    private const TEXT = "\n# &lt;em&gt; &amp;amp; caf&eacute;&nbsp;<b title=\"a\">'é' 🎉</b> </textarea>\n\${ a | escape }\n";

    private bool $enabled_here = false;
    private string $name;

    protected function setUp(): void {
        $this->name = 'chyrp-test-'.bin2hex(random_bytes(4)).'-a&b "c".css';
        if (str_contains($this->page($this->admin(), '/admin/?action=modules')->body, 'action=disable&amp;module=theme_editor&amp;'))
            return;

        $response = $this->admin()->get('/admin/?action=enable&module=theme_editor&hash='.$this->hash());
        $this->assertSame(302, $response->status, "The Theme Editor module couldn't be enabled.");
        $this->enabled_here = true;
    }

    protected function tearDown(): void {
        foreach (glob(dirname(__DIR__, 2).'/themes/*/'.$this->name) as $file)
            unlink($file);
        if ($this->enabled_here)
            $this->assertSame(302, $this->admin()->get('/admin/?action=disable&module=theme_editor&hash='.$this->hash())->status,
                              "The Theme Editor module couldn't be disabled again.");
    }

    private function field(Response $page, string $name): string {
        $this->assertSame(1, preg_match('~<textarea [^>]*name="'.$name.'"[^>]*>(?:\r\n|\n)?(?<text>.*?)</textarea>|<input type="hidden" name="'.$name.'" value="(?<value>[^"]*)" />~s',
                                        $page->body, $field), "$name is broken.");
        return html_entity_decode(($field['text'] ?? '').($field['value'] ?? ''), ENT_QUOTES | ENT_HTML5);
    }

    public function testAFileIsShownAndSavedUnchanged(): void {
        $info = $this->page($this->admin(), '/admin/?action=theme_editor&file=info.yaml');
        $path = dirname($this->field($info, 'file')).'/'.$this->name;
        if (!is_dir(dirname($path)))
            $this->markTestSkipped('This test needs the site to run from this folder.');
        file_put_contents($path, self::TEXT);

        $page = $this->page($this->admin(), '/admin/?action=theme_editor&file='.urlencode($this->name));
        $this->assertSame(self::TEXT, $this->field($page, 'newcontent'));
        $this->assertSame($this->name, $this->field($page, 'cur_file'));

        $response = $this->admin()->post('/admin/?action=theme_editor', [
            'hash' => $this->hash(), 'file' => $this->field($page, 'file'), 'cur_file' => $this->field($page, 'cur_file'),
            'newcontent' => $this->field($page, 'newcontent'),
        ]);
        $this->assertSame(302, $response->status);
        $this->assertStringEndsWith('file='.urlencode($this->name), (string) $response->header('location'));
        $this->assertSame(self::TEXT, file_get_contents($path));
    }

    public function testAFileThatIsNotUtf8CannotBeEmptied(): void {
        $path = dirname($this->field($this->page($this->admin(), '/admin/?action=theme_editor&file=info.yaml'), 'file')).'/'.$this->name;
        if (!is_dir(dirname($path)))
            $this->markTestSkipped('This test needs the site to run from this folder.');
        file_put_contents($path, "/* caf\xE9 */");

        $page = $this->page($this->admin(), '/admin/?action=theme_editor&file='.urlencode($this->name));
        $this->assertStringContainsString("isn't saved as UTF-8", $page->body);
        $this->assertStringNotContainsString('name="newcontent"', $page->body);
        $this->assertStringNotContainsString('name="file"', $page->body);

        $this->assertSame([], $this->admin()->post('/admin/?action=theme_editor', [
            'hash' => $this->hash(), 'file' => '', 'cur_file' => $this->name, 'newcontent' => '',
        ])->phpErrors());
        $this->assertSame("/* caf\xE9 */", file_get_contents($path));
    }

    public function testTheAddressIsNotPrinted(): void {
        $page = $this->page($this->admin(), '/admin/?action=theme_editor&file='.urlencode('x" data-marker="1'));
        $this->assertStringNotContainsString('data-marker', $page->body);
        $this->assertSame('info.yaml', $this->field($page, 'cur_file'));
    }
}
