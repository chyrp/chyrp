<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/**
 * Every way of tagging a post removes HTML from the tag's name, and pages show names escaped.
 * The Tags module is enabled for the test if it isn't.
 */
final class TagNamesTest extends TestCase {
    private bool $enabled_here = false;

    protected function setUp(): void {
        if (str_contains($this->page($this->admin(), '/admin/?action=modules')->body, 'action=disable&amp;module=tags&amp;'))
            return;

        $response = $this->admin()->get('/admin/?action=enable&module=tags&hash='.$this->hash());
        $this->assertSame(302, $response->status, "The Tags module couldn't be enabled.");
        $this->enabled_here = true;
    }

    protected function tearDown(): void {
        if ($this->enabled_here)
            $this->assertSame(302, $this->admin()->get('/admin/?action=disable&module=tags&hash='.$this->hash())->status,
                              "The Tags module couldn't be disabled again.");
    }

    private function storedTags(int $post): string {
        return html_entity_decode((string) $this->page($this->admin(), "/admin/?action=edit_tags&id=$post")->inputValue('tags'), ENT_QUOTES);
    }

    public function testTaggingInlineRemovesHtml(): void {
        $token = bin2hex(random_bytes(4));
        $id = $this->createPost(self::marker('tag inline'), 'A post to tag.');
        $response = $this->admin()->post('/includes/ajax.php', [
            'action' => 'tag_post', 'hash' => $this->hash(), 'post' => (string) $id, 'name' => "<b>inline</b> \"$token\"",
        ]);
        $this->assertCleanResponse($response);
        $this->assertSame("inline \"$token\"", json_decode($response->body, true)['tag'] ?? null);
        $this->assertSame("inline \"$token\"", $this->storedTags($id));
        $this->deletePost($id);
    }

    public function testBulkTaggingRemovesHtml(): void {
        $token = bin2hex(random_bytes(4));
        $id = $this->createPost(self::marker('tag bulk'), 'A post to tag.');
        $this->assertSame(302, $this->admin()->post('/admin/?action=bulk_tag', [
            'hash' => $this->hash(), 'name' => "<b>bulk$token</b>, <i></i>", 'post[0]' => (string) $id,
        ])->status);
        $this->assertSame("bulk$token", $this->storedTags($id));
        $this->deletePost($id);
    }

    public function testTagsWithQuotesAndAmpersandsSurviveEditing(): void {
        $token = bin2hex(random_bytes(4));
        $name = "R&B \"live\" it's $token";
        $id = $this->createPost(self::marker('tag quotes'), 'A post to tag.', 'public', ['tags' => $name]);
        $this->assertSame($name, $this->storedTags($id));

        $write = $this->page($this->admin(), "/admin/?action=edit_post&id=$id");
        $this->assertStringContainsString('value="R&amp;B &quot;live&quot; it&#039;s '.$token.'"', $write->body,
                                          "The tags field doesn't escape the tag.");
        $this->assertStringContainsString("R&amp;B \"live\" it's $token</a>", $this->page($this->guest(), '/')->body,
                                          "The post doesn't show the tag escaped.");
        $this->page($this->admin(), '/admin/?action=manage_tags');
        $this->page($this->guest(), '/?action=tags');
        $this->deletePost($id);
    }

    public function testSavingAPostUnchangedKeepsItsTags(): void {
        $token = bin2hex(random_bytes(4));
        $tags = "R&amp;B &lt;i&gt; \"live\" it's $token, caf&eacute; é 🎉 a < b $token";
        $title = self::marker('tag bytes');
        $id = $this->createPost($title, 'A post to tag.', 'public', ['tags' => $tags]);
        try {
            foreach (['admin', 'theme', 'admin', 'theme', 'admin'] as $form) {
                $html = ($form == 'admin') ?
                    $this->page($this->admin(), "/admin/?action=edit_post&id=$id")->body :
                    $this->admin()->post('/includes/ajax.php', ['action' => 'edit_post', 'id' => (string) $id])->body;
                $this->assertSame(1, preg_match('~<input [^>]*name="tags" value="([^"]*)"~', $html, $field));
                $shown = html_entity_decode($field[1], ENT_QUOTES | ENT_HTML5);
                $this->assertSame($tags, $shown, "The $form form doesn't show the tags as they're stored.");

                $this->assertSame(302, $this->admin()->post('/admin/?action=update_post', [
                    'id' => (string) $id, 'hash' => $this->hash(), 'title' => $title, 'body' => 'A post to tag.', 'status' => 'public',
                    'slug' => '', 'tags' => $shown,
                ])->status);
            }
        } finally {
            $this->deletePost($id);
        }
    }

    public function testSlugsAreEncodedInLinks(): void {
        $token = bin2hex(random_bytes(4));
        $id = $this->createPost(self::marker('tag slug'), 'A post to tag.', 'public',
                                ['option[tags]' => "---\nslug$token: a\"b$token\n"]);
        foreach ([[$this->admin(), '/admin/?action=manage_tags'], [$this->guest(), '/?action=tags'], [$this->guest(), '/']] as [$client, $path]) {
            $body = $this->page($client, $path)->body;
            $this->assertStringContainsString("a%22b$token", $body, "The tag's link is missing from $path.");
            $this->assertStringNotContainsString("a\"b$token", $body, "$path prints a tag's slug without encoding it.");
        }
        $this->deletePost($id);
    }

    public function testNamesWithYamlCharactersAreKept(): void {
        $token = bin2hex(random_bytes(4));
        foreach (["\"$token\"", "'$token'", "a: $token", "$token:", "#$token", "- $token", "it's: '$token'"] as $name) {
            $id = $this->createPost(self::marker('tag yaml'), 'A post to tag.', 'public', ['tags' => $name]);
            $this->assertSame($name, $this->storedTags($id));
            $this->deletePost($id);
        }
    }

    public function testStoredTextIsNotReadAsAFile(): void {
        $id = $this->createPost(self::marker('tag path'), 'A post to tag.', 'public', ['option[tags]' => 'modules/tags/info.yaml']);
        $body = $this->page($this->guest(), '/')->body;
        $this->deletePost($id);
        $this->assertStringNotContainsString('Tagginator', $body);
    }

    public function testUnreadableTagsCountAsNone(): void {
        foreach (["a: b\n\tc: d", 'a: b #'.str_repeat('c', 65536)] as $value) {
            $id = $this->createPost(self::marker('tag malformed'), 'A post to tag.', 'public', ['option[tags]' => $value]);
            $this->assertSame('', $this->storedTags($id));
            $this->page($this->guest(), '/');
            $this->page($this->guest(), '/?action=tags');
            $this->deletePost($id);
        }
    }

    public function testLineBreaksInNamesBecomeSpaces(): void {
        $token = bin2hex(random_bytes(4));
        $id = $this->createPost(self::marker('tag break'), 'A post to tag.', 'public', ['tags' => "two\r\nlines\t$token"]);
        $this->assertSame("two lines $token", $this->storedTags($id));
        $this->deletePost($id);
    }

    public function testManageTagsLeavesOutPostsTheUserCannotSee(): void {
        $token = bin2hex(random_bytes(4));
        $password = bin2hex(random_bytes(8));
        $group = $this->createGroup("Chyrp test writers $token", ['view_site', 'add_draft', 'view_own_draft', 'edit_own_draft', 'edit_own_post']);
        $user = $this->createUser("chyrp-test-$token", "Chyrp test writers $token", true, $password);
        $ids = [];
        foreach (['public', 'private', 'draft'] as $status)
            $ids[$status] = $this->createPost(self::marker("tags $status"), 'A tagged post.', $status, ['tags' => "$status$token"]);
        try {
            $writer = $this->login("chyrp-test-$token", $password);
            $hash = $this->hash($writer);
            $title = self::marker('tags own');
            $now = date('Y-m-d H:i:s');
            $this->assertSame(302, $writer->post('/admin/?action=add_post', [
                'feather' => 'text', 'hash' => $hash, 'title' => $title, 'body' => 'Own.', 'draft' => 'true', 'status' => 'draft',
                'slug' => '', 'created_at' => $now, 'original_time' => $now, 'trackbacks' => '', 'tags' => "own$token",
            ])->status);
            $ids['own'] = $this->findId('post', $title);

            foreach (['writer' => [$writer, ['public', 'own']], 'admin' => [$this->admin(), ['public', 'private', 'draft', 'own']]] as $who => [$client, $seen]) {
                $body = $this->page($client, '/admin/?action=manage_tags')->body;
                foreach (array_keys($ids) as $name)
                    $this->assertSame(in_array($name, $seen), str_contains($body, $name.$token), "The $who and the tag of the $name post.");
            }
        } finally {
            array_map($this->deletePost(...), $ids);
            $this->deleteUser($user);
            $this->deleteGroup($group);
        }
    }

    public function testTagsOfHiddenPostsStayUnknown(): void {
        $tag = 'chyrptest'.bin2hex(random_bytes(4));
        $title = self::marker('hidden tag');
        $id = $this->createPost($title, 'Text.', 'draft', ['tags' => $tag]);
        try {
            foreach ([$tag, substr($tag, 0, -2).'%'] as $name) {
                $page = $this->guest()->get('/?action=tag&name='.urlencode($name))->body;
                $this->assertStringContainsString('Invalid Tag', $page, "The tag of a draft was found as \"$name\".");
                $this->assertStringNotContainsString($title, $page);
            }
        } finally {
            $this->deletePost($id);
        }

        $id = $this->createPost($title, 'Text.', 'public', ['tags' => $tag]);
        $page = $this->page($this->guest(), "/?action=tag&name=$tag")->body;
        $this->deletePost($id);
        $this->assertStringContainsString($title, $page);
        $this->assertStringNotContainsString('Invalid Tag', $page);
    }
}
