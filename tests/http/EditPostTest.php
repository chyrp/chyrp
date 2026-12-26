<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The forms for editing a post or page show its values exactly as they're stored, so
 * saving one unchanged keeps every byte. The feathers used are enabled for
 * the test if they aren't.
 */
final class EditPostTest extends TestCase {
    private const LINE = '&lt;em&gt; &amp;amp; & < > "quoted" \'single\' caf&eacute;&nbsp;&#33; 🎉 é [l](https://example.org/?a=1&b=2) {a=b} $title %s C:\\notes \\\\server \\" ';
    private const TEXT = "\r\n\r\n# Heading\r\n\r\n* a list with <em title=\"a &quot;b&quot;\">HTML</em>\r\n\r\n<pre><code>&lt;b class=&quot;x&quot;&gt; &amp;lt;</code></pre>\r\n\r\n".self::LINE."</textarea>\r\n<!--more-->\r\nThe end.";

    private bool $enabled_here = false;

    public static function feathers(): array {
        $source = 'https://example.org/?a=1&b=2&amp;c=&lt;3&gt;"';
        return [
            'text' => ['text', ['title'], ['body' => self::TEXT]],
            'quote' => ['quote', ['quote'], ['source' => self::TEXT]],
            'link' => ['link', ['name'], ['source' => $source, 'description' => self::TEXT]],
            'chat' => ['chat', ['title'], ['dialogue' => 'Ann: '.self::LINE."\r\n[Bob]: &lt;hi&gt;"]],
            'video' => ['video', ['title'], ['video' => '<iframe src="https://example.org/?a=1&amp;b=&quot;"></iframe>', 'caption' => self::TEXT]],
            'audio' => ['audio', ['title'], ['description' => self::TEXT], 'audio', 'mp3'],
            'photo' => ['photo', ['title'], ['caption' => self::TEXT, 'option[alt_text]' => self::LINE, 'option[source]' => $source], 'photo', 'png'],
            'file' => ['file', ['title'], ['caption' => self::TEXT, 'option[source]' => $source], 'filename', 'txt'],
        ];
    }

    private function toggle(string $action, string $feather): void {
        $response = $this->admin()->get("/admin/?action=$action&feather=$feather&hash=".$this->hash());
        $this->assertSame(302, $response->status, "Couldn't $action $feather.");
    }

    /** The value of a form's field, as a browser reads it: without the line break a text area starts with. */
    private function value(string $html, string $name): ?string {
        $name = preg_quote($name, '~');
        if (preg_match('~<textarea [^>]*name="'.$name.'"[^>]*>(?:\r\n|\n)?(.*?)</textarea>~s', $html, $m) or
            preg_match('~<input [^>]*name="'.$name.'"[^>]* value="([^"]*)"~', $html, $m))
            return html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5);

        return null;
    }

    public function testPagesKeepEveryByte(): void {
        $title = self::marker('edit page C:\\notes &lt;em&gt; &amp;amp; "quoted" caf&eacute;');
        $id = $this->createPage($title, self::TEXT);
        try {
            foreach ([1, 2] as $round) {
                $form = $this->page($this->admin(), "/admin/?action=edit_page&id=$id")->body;
                $this->assertSame($title, $this->value($form, 'title'));
                $this->assertSame(self::TEXT, $this->value($form, 'body'));
                $response = $this->admin()->post('/admin/?action=update_page', [
                    'id' => (string) $id, 'hash' => $this->hash(), 'title' => $this->value($form, 'title'), 'body' => $this->value($form, 'body'),
                    'parent_id' => '0', 'public' => 'on', 'show_in_list' => 'on', 'slug' => "chyrp-test-edit-$id",
                ]);
                $this->assertSame(302, $response->status);
            }
        } finally {
            $this->deletePage($id);
        }
    }

    #[DataProvider('feathers')]
    public function testSavingUnchangedKeepsEveryByte(string $feather, array $titles, array $values, ?string $upload = null, string $extension = ''): void {
        $enable = !str_contains($this->page($this->admin(), '/admin/?action=feathers')->body, "action=disable&amp;feather=$feather&amp;");
        if ($enable)
            $this->toggle('enable', $feather);

        $marker = self::marker("edit $feather");
        foreach ($titles as $title)
            $values[$title] = self::LINE.$marker;

        $id = null;
        try {
            $fields = $values + ['feather' => $feather, 'hash' => $this->hash(), 'status' => 'public', 'slug' => '', 'trackbacks' => ''];
            if ($upload !== null)
                $fields[$upload] = new \CURLStringFile('test', 'chyrp-test-'.self::token($marker).".$extension", 'application/octet-stream');
            $response = $this->admin()->post('/admin/?action=add_post', $fields);
            $this->assertSame(302, $response->status, "The $feather post wasn't saved.");

            preg_match('~<tr id="post_(\d+)"~', $this->page($this->admin(), '/admin/?action=manage_posts&query='.self::token($marker))->body, $m);
            $this->assertNotEmpty($m, "The $feather post isn't in Manage.");
            $id = (int) $m[1];

            foreach (['first', 'second'] as $round) {
                $forms = [
                    'admin' => $this->page($this->admin(), "/admin/?action=edit_post&id=$id"),
                    'theme' => $this->admin()->post('/includes/ajax.php', ['action' => 'edit_post', 'id' => (string) $id]),
                ];
                foreach ($forms as $form => $response) {
                    $this->assertCleanResponse($response);
                    foreach ($values as $name => $value)
                        $this->assertSame($value, $this->value($response->body, $name), "$name in the $form form, $round time.");

                    $shown = array_map(fn($name) => $this->value($response->body, $name), array_combine(array_keys($values), array_keys($values)));
                    $saved = $this->admin()->post('/admin/?action=update_post',
                                                  $shown + ['id' => (string) $id, 'hash' => $this->hash(), 'status' => 'public', 'slug' => '']);
                    $this->assertSame(302, $saved->status, "The $feather post wasn't saved from the $form form.");
                }
            }
        } finally {
            if ($id !== null)
                $this->deletePost($id);
            if ($enable)
                $this->toggle('disable', $feather);
        }
    }

    public static function captions(): array {
        return ['with markup' => ["**bold** & <em>HTML</em>\r\n\r\nA second paragraph."], 'empty' => ['']];
    }

    /** The post is filtered when it's updated: its caption can be HTML then, and it's the file's name if there is none. */
    #[DataProvider('captions')]
    public function testAFileKeepsACaptionTheFormLeavesOut(string $caption): void {
        $enable = !str_contains($this->page($this->admin(), '/admin/?action=feathers')->body, 'action=disable&amp;feather=file&amp;');
        if ($enable)
            $this->toggle('enable', 'file');

        $title = self::marker('file caption');
        $id = null;
        try {
            $response = $this->admin()->post('/admin/?action=add_post', [
                'feather' => 'file', 'hash' => $this->hash(), 'title' => $title, 'caption' => $caption,
                'filename' => new \CURLStringFile('test', 'chyrp-test-'.self::token($title).'.txt', 'text/plain'),
                'status' => 'public', 'slug' => '', 'trackbacks' => '',
            ]);
            $this->assertSame(302, $response->status, "The file post wasn't saved.");
            $id = $this->findId('post', $title);

            $response = $this->admin()->post('/admin/?action=update_post', [
                'id' => (string) $id, 'hash' => $this->hash(), 'title' => $title, 'status' => 'public', 'slug' => '',
            ]);
            $this->assertCleanResponse($response, 302);
            $this->assertSame($caption, $this->value($this->page($this->admin(), "/admin/?action=edit_post&id=$id")->body, 'caption'));
        } finally {
            if ($id !== null)
                $this->deletePost($id);
            if ($enable)
                $this->toggle('disable', 'file');
        }
    }
}
