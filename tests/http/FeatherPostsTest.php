<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** Link, Quote, Chat and File posts in Stardust and in the admin's forms (#722, #741, #753, #754; needs admin credentials). */
final class FeatherPostsTest extends TestCase {
    private const FEATHERS = ['link', 'quote', 'chat', 'file'];

    /** @var string[] The feathers this test turned on. */
    private array $enabled_here = [];

    protected function setUp(): void {
        $list = $this->page($this->admin(), '/admin/?action=feathers')->body;
        foreach (self::FEATHERS as $feather)
            if (!str_contains($list, "action=disable&amp;feather=$feather&amp;")) {
                $this->toggle('enable', $feather);
                $this->enabled_here[] = $feather;
            }
    }

    protected function tearDown(): void {
        foreach ($this->enabled_here as $feather)
            $this->toggle('disable', $feather);
    }

    private function toggle(string $action, string $feather): void {
        $response = $this->admin()->get("/admin/?action=$action&feather=$feather&hash=".$this->hash());
        $this->assertSame(302, $response->status, "Couldn't $action $feather.");
    }

    /** Adds a post whose fields have $token, and returns it as the search and its own page show it, in that order. */
    private function shown(string $feather, string $token, array $fields): array {
        $response = $this->admin()->post('/admin/?action=add_post', $fields + [
            'feather' => $feather, 'hash' => $this->hash(), 'status' => 'public', 'slug' => "chyrp-test-$token", 'trackbacks' => '',
        ]);
        $this->assertSame(302, $response->status, "The $feather post wasn't saved.");
        preg_match('~<tr id="post_(\d+)"~', $this->page($this->admin(), "/admin/?action=manage_posts&query=$token")->body, $row);
        $this->assertNotEmpty($row, "The $feather post isn't in Manage.");
        try {
            $pages = [$this->searchPage($this->guest(), $token), $this->guest()->follow($response)];
            return array_map(function($page) use ($row) {
                $this->assertCleanResponse($page);
                $this->assertSame(1, preg_match('~<article [^>]*id="post_'.$row[1].'">.*?</article>~s', $page->body, $post));
                return $post[0];
            }, $pages);
        } finally {
            $this->deletePost((int) $row[1]);
        }
    }

    public function testALinkWithoutATitleShowsItsAddress(): void {
        $token = bin2hex(random_bytes(4));
        $address = "https://example.org/$token?a=1&b=<2>";
        foreach ($this->shown('link', $token, ['name' => '', 'source' => $address, 'description' => 'Described.']) as $post) {
            preg_match('~class="link">(.*?)</a>~s', $post, $link);
            $this->assertSame("https://example.org/$token?a=1&amp;b=&lt;2&gt;", $link[1] ?? null);
        }

        $token = bin2hex(random_bytes(4));
        foreach ($this->shown('link', $token, ['name' => "Named$token", 'source' => 'https://example.org/', 'description' => '']) as $post)
            $this->assertStringContainsString(">Named$token</a>", $post);
    }

    public function testAQuoteWithoutASourceShowsNoDash(): void {
        foreach (['' => false, ' ' => false, 'Melville' => true] as $source => $dash) {
            $token = bin2hex(random_bytes(4));
            foreach ($this->shown('quote', $token, ['quote' => "True places never are $token.", 'source' => $source]) as $post) {
                $this->assertSame($dash, str_contains($post, '&mdash;'), "The source \"$source\".");
                $this->assertSame($dash, str_contains($post, 'class="source"'), "The source \"$source\".");
            }
        }
    }

    public function testAChatWithTimesAndNames(): void {
        $token = bin2hex(random_bytes(4));
        $dialogue = "[19:02] Teo: Meet at 10:30 $token\r\n<Ann> Fine & good";
        foreach ($this->shown('chat', $token, ['title' => '', 'dialogue' => $dialogue]) as $post) {
            $this->assertStringContainsString("<span class=\"label\">Teo:</span> Meet at 10:30 $token", $post);
            $this->assertStringContainsString('<span class="label">&lt;Ann&gt;</span> Fine &amp; good', $post);
        }
    }

    public function testAChatsPreview(): void {
        $response = $this->admin()->post('/includes/ajax.php', [
            'action' => 'preview', 'feather' => 'chat', 'field' => 'dialogue_field', 'content' => 'Teo (me): Meet at 10:30',
        ]);
        $this->assertCleanResponse($response);
        $this->assertStringContainsString('<span class="label"><strong>Teo:</strong></span> Meet at 10:30', $response->body);
    }

    public function testADialogueStaysPlainText(): void {
        $script = $this->page($this->admin(), '/includes/admin.js')->body;
        $this->assertStringContainsString('#caption_field', $script);
        $this->assertStringNotContainsString('#dialogue_field', $script, 'The visual editor turns a dialogue into paragraphs.');
    }

    public function testTheEditorTakesTheImagesTheServerTakes(): void {
        $editor = $this->page($this->admin(), '/includes/lib/tiptap/editor.min.js')->body;
        $this->assertStringContainsString('image/png,image/jpeg,image/gif,image/webp', $editor);
        $this->assertStringNotContainsString('Only PNG, JPEG and GIF', $editor, "The editor shows the server's message.");
    }

    public function testFileHasNoFieldThatIsNotSaved(): void {
        $form = $this->page($this->admin(), '/admin/?action=write_post&feather=file')->body;
        $this->assertStringContainsString('name="option[source]"', $form);
        $this->assertStringNotContainsString('mime_type', $form);
    }
}
