<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/**
 * Feeds stay valid XML, and keep their text, with HTML's named entities in
 * posts and comments and with & or quotes in the names of categories and tags. The modules
 * used are enabled for the test if they aren't.
 */
final class FeedEntitiesTest extends TestCase {
    private const ATOM = 'http://www.w3.org/2005/Atom';

    /** @var string[] The modules this test turned on. */
    private array $enabled_here = [];

    protected function setUp(): void {
        $list = $this->page($this->admin(), '/admin/?action=modules')->body;
        foreach (['categorize', 'comments', 'tags'] as $module)
            if (!str_contains($list, "action=disable&amp;module=$module&amp;")) {
                $this->toggle('enable', $module);
                $this->enabled_here[] = $module;
            }
    }

    protected function tearDown(): void {
        foreach ($this->enabled_here as $module)
            $this->toggle('disable', $module);
    }

    private function toggle(string $action, string $module): void {
        $response = $this->admin()->get("/admin/?action=$action&module=$module&hash=".$this->hash());
        $this->assertSame(302, $response->status, "Couldn't $action $module.");
    }

    private function entry(string $path, string $token): \SimpleXMLElement {
        $response = $this->page($this->guest(), $path);
        $feed = @simplexml_load_string($response->body);
        $this->assertNotFalse($feed, "$path is not well-formed XML.");
        foreach ($feed->children(self::ATOM)->entry as $entry)
            if (str_contains((string) $entry->title, $token))
                return $entry;
        $this->fail("The post isn't in $path.");
    }

    public function testNamedEntitiesInAPost(): void {
        $title = self::marker('caf&eacute; &amp; bar');
        $body = '<p>A&nbsp;b &eacute; &lt;i&gt;code&lt;/i&gt; &amp;amp;</p>';
        $id = $this->createPost($title, $body);
        try {
            $entry = $this->entry('/?action=feed', self::token($title));
            $this->assertStringContainsString('café & bar', html_entity_decode((string) $entry->title, ENT_QUOTES | ENT_HTML5));
            $this->assertStringContainsString("A\u{a0}b é <i>code</i> &amp;", html_entity_decode((string) $entry->content, ENT_QUOTES | ENT_HTML5));
            $this->assertStringContainsString('&lt;i&gt;code', (string) $entry->content, 'Text in the post became HTML.');
        } finally {
            $this->deletePost($id);
        }
    }

    public function testNamedEntitiesInAComment(): void {
        $title = self::marker('comment feed');
        $id = $this->createPost($title, 'A post with a comment.', 'public', ['option[comment_status]' => 'open']);
        try {
            $response = $this->admin()->post('/?action=add_comment', [
                'post_id' => (string) $id, 'body' => 'A&nbsp;b &eacute;', 'author' => 'Ren&eacute;e & "Bob"',
                'email' => 'chyrp-test@example.test', 'url' => 'https://example.org/?a=1&b=2', 'ajax' => 'true',
            ]);
            $this->assertStringContainsString('"comment_id"', $response->body, "The comment wasn't added.");

            $entry = $this->entry('/?action=view&url=chyrp-test-comment-feed-'.self::token($title).'&feed', self::token($title));
            $this->assertStringContainsString("A\u{a0}b é", html_entity_decode((string) $entry->content, ENT_QUOTES | ENT_HTML5));
            $this->assertSame('Renée & "Bob"', (string) $entry->author->name);
            $this->assertSame('https://example.org/?a=1&b=2', (string) $entry->author->uri);
        } finally {
            $this->deletePost($id);
        }
    }

    public function testTagNames(): void {
        $title = self::marker('tag feed');
        $tag = 'Caf&eacute; & "bar" '.self::token($title);
        $id = $this->createPost($title, 'A post with a tag.', 'public', ['tags' => $tag]);
        try {
            $entry = $this->entry('/?action=feed', self::token($title));
            $this->assertSame('Café & "bar" '.self::token($title), (string) $entry->category->attributes()->label);
        } finally {
            $this->deletePost($id);
        }
    }

    public function testCategoryNames(): void {
        $title = self::marker('category feed');
        $name = 'Food & "Drink" caf&eacute; '.self::token($title);
        $category = null;
        $id = null;
        try {
            $response = $this->admin()->post('/admin/?action=add_category',
                                             ['hash' => $this->hash(), 'add' => '1', 'name' => $name, 'clean' => '', 'show_on_home' => 'on']);
            $this->assertSame(302, $response->status, "The category wasn't added.");
            preg_match('~<option value="(\d+)"[^>]*>[^<]*'.self::token($title).'~',
                       $this->page($this->admin(), '/admin/?action=write_post&feather=text')->body, $m);
            $this->assertNotEmpty($m, "The category isn't in Write.");
            $category = $m[1];

            $id = $this->createPost($title, 'A post in a category.', 'public', ['option[category_id]' => $category]);
            $entry = $this->entry('/?action=feed', self::token($title));
            $this->assertSame('Food & "Drink" café '.self::token($title), (string) $entry->category->attributes()->term);
        } finally {
            if ($id !== null)
                $this->deletePost($id);
            if ($category !== null)
                $this->admin()->post('/admin/?action=destroy_category', ['id' => (string) $category, 'hash' => $this->hash(), 'destroy' => 'indubitably']);
        }
    }
}
