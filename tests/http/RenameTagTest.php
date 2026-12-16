<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/**
 * Manage → Tags → Rename changes the tag on every post that has it, and leaves other tags alone.
 * The Tags module is enabled for the test if it isn't.
 */
final class RenameTagTest extends TestCase {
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

    private function storedTags(int $post): array {
        $value = (string) $this->page($this->admin(), "/admin/?action=edit_tags&id=$post")->inputValue('tags');
        return explode(', ', html_entity_decode($value, ENT_QUOTES));
    }

    private function rename(string $original, string $name): string {
        $response = $this->admin()->post('/admin/?action=update_tag', [
            'hash' => $this->hash(), 'original' => $original, 'name' => $name,
        ]);
        $this->assertSame(302, $response->status);
        return $this->page($this->admin(), '/admin/?action=manage_tags')->body;
    }

    public function testRenamesTheTagOnEveryPostThatHasIt(): void {
        $token = bin2hex(random_bytes(4));
        $first = $this->createPost(self::marker('rename first'), 'A post.', 'public', ['tags' => "old$token, other$token"]);
        $second = $this->createPost(self::marker('rename second'), 'A post.', 'public', ['tags' => "old$token"]);
        $similar = $this->createPost(self::marker('rename similar'), 'A post.', 'public', ['tags' => "old$token more, very old$token"]);

        $this->assertStringContainsString('Tag renamed.', $this->rename("old$token", "new$token"));

        $this->assertEqualsCanonicalizing(["new$token", "other$token"], $this->storedTags($first));
        $this->assertSame(["new$token"], $this->storedTags($second));
        $this->assertEqualsCanonicalizing(["old$token more", "very old$token"], $this->storedTags($similar));

        foreach ([$first, $second, $similar] as $id)
            $this->deletePost($id);
    }

    public function testRenamesTagsWithSpacesQuotesAndAmpersands(): void {
        $token = bin2hex(random_bytes(4));
        foreach (["two words $token", "R&B $token", "\"quoted\" $token", "it's $token", "100% a_b $token", "C:\\notes\\ $token"] as $name) {
            $id = $this->createPost(self::marker('rename special'), 'A post.', 'public', ['tags' => $name]);
            $this->assertSame([$name], $this->storedTags($id));

            $this->assertStringContainsString('Tag renamed.', $this->rename($name, "$name & more"));
            $this->assertSame(["$name & more"], $this->storedTags($id), "$name wasn't renamed.");
            $this->deletePost($id);
        }
    }

    public function testSaysWhenNoPostHasTheTag(): void {
        $token = bin2hex(random_bytes(4));
        $page = $this->rename("missing$token", "new$token");
        $this->assertStringNotContainsString('Tag renamed.', $page);
        $this->assertStringContainsString('No posts have that tag.', $page);
        $this->assertStringNotContainsString("new$token", $page);
    }
}
