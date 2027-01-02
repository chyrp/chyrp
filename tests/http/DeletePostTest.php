<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/**
 * Deleting a post removes its comments, drafts included. The Comments
 * module is enabled for the test if it isn't.
 */
final class DeletePostTest extends TestCase {
    private bool $enabled_here = false;

    protected function setUp(): void {
        if (str_contains($this->page($this->admin(), '/admin/?action=modules')->body, 'action=disable&amp;module=comments&amp;'))
            return;

        $response = $this->admin()->get('/admin/?action=enable&module=comments&hash='.$this->hash());
        $this->assertSame(302, $response->status, "The Comments module couldn't be enabled.");
        $this->enabled_here = true;
    }

    protected function tearDown(): void {
        if ($this->enabled_here)
            $this->assertSame(302, $this->admin()->get('/admin/?action=disable&module=comments&hash='.$this->hash())->status,
                              "The Comments module couldn't be disabled again.");
    }

    private function commentedPost(string $status): array {
        $token = bin2hex(random_bytes(4));
        $group = $this->createGroup("Chyrp test writers $token", ['view_site', 'add_comment', 'add_post', 'add_draft', 'view_own_draft']);
        $password = bin2hex(random_bytes(8));
        $user = $this->createUser("chyrp-test-$token", "Chyrp test writers $token", true, $password);
        $writer = $this->login("chyrp-test-$token", $password);

        preg_match('~name="hash" value="([^"]+)"~', $writer->get('/admin/?action=write_post')->body, $hash);
        $title = self::marker("delete $status");
        $now = date('Y-m-d H:i:s');
        $response = $writer->post('/admin/?action=add_post', [
            'feather' => 'text', 'hash' => $hash[1], 'title' => $title, 'body' => 'A post with a comment.',
            'status' => $status, 'slug' => '', 'created_at' => $now, 'original_time' => $now, 'trackbacks' => '',
        ] + ($status == 'draft' ? ['draft' => 'true'] : ['publish' => 'true']));
        $this->assertSame(302, $response->status, "The writer couldn't save the $status post.");
        $id = $this->findId('post', $title);

        $response = $writer->post('/?action=add_comment', [
            'post_id' => (string) $id, 'body' => "A comment $token", 'author' => 'Chyrp test',
            'email' => 'chyrp-test@example.test', 'url' => '', 'ajax' => 'true',
        ]);
        $this->assertSame(1, preg_match('~"comment_id": "(\d+)"~', $response->body, $m), "The comment wasn't added: ".substr($response->body, 0, 200));

        return [$id, (int) $m[1], "A comment $token", $user, $group];
    }

    private function assertCommentGoesWithItsPost(string $status): void {
        [$id, $comment, $body, $user, $group] = $this->commentedPost($status);
        try {
            $this->assertStringContainsString($body, $this->admin()->get("/admin/?action=edit_comment&id=$comment")->body,
                                              "The comment isn't there to begin with.");
            $this->deletePost($id);
            $this->assertStringNotContainsString($body, $this->admin()->get("/admin/?action=edit_comment&id=$comment")->body,
                                                 "Deleting the $status post left its comment.");
        } finally {
            $this->deleteUser($user);
            $this->deleteGroup($group);
        }
    }

    public function testDeletingADraftRemovesItsComments(): void {
        $this->assertCommentGoesWithItsPost('draft');
    }

    public function testDeletingAPublicPostRemovesItsComments(): void {
        $this->assertCommentGoesWithItsPost('public');
    }

    public function testTheFormsButtonCanBeMissing(): void {
        $post = $this->createPost(self::marker('button'), 'A post to delete.');
        $page = $this->createPage(self::marker('button'), 'A page to delete.');
        $group = $this->createGroup($name = self::marker('button'), ['view_site']);
        $user = $this->createUser('chyrp-test-'.bin2hex(random_bytes(4)), $name, true);

        foreach (['post' => $post, 'page' => $page, 'user' => $user, 'group' => $group] as $type => $id)
            $this->assertCleanResponse($this->admin()->post("/admin/?action=destroy_$type", ['id' => (string) $id, 'hash' => $this->hash()]), 302);
    }

    public function testDeletingFromThePageNeedsTheSecurityKey(): void {
        $id = $this->createPost(self::marker('delete key'), 'A post to delete.');
        foreach ([[], ['hash' => 'wrong']] as $hash)
            $this->assertSame(403, $this->admin()->post('/includes/ajax.php', ['action' => 'delete_post', 'id' => (string) $id] + $hash)->status);
        $this->page($this->admin(), "/admin/?action=edit_post&id=$id");

        preg_match('~<meta name="chyrp-hash" content="([^"]+)"~', $this->page($this->admin(), '/')->body, $meta);
        $this->assertNotEmpty($meta, "The page doesn't have the key for its scripts.");
        $this->assertSame(200, $this->admin()->post('/includes/ajax.php', ['action' => 'delete_post', 'id' => (string) $id, 'hash' => $meta[1]])->status);
        $this->assertStringNotContainsString("id=\"post_$id\"", $this->page($this->admin(), '/admin/?action=manage_posts')->body);
        $this->assertStringContainsString('action: "delete_post", id: id, hash: $("meta[name=chyrp-hash]")', $this->page($this->admin(), '/includes/javascript.js')->body);
    }
}
