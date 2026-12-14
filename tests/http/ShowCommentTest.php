<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/**
 * The Comments module's AJAX show_comment only shows a comment to someone who
 * may see it. The Comments module is enabled for these tests if it isn't.
 */
final class ShowCommentTest extends TestCase {
    private bool $enabled_here = false;

    protected function setUp(): void {
        $modules = $this->page($this->admin(), '/admin/?action=modules')->body;
        if (str_contains($modules, 'action=disable&amp;module=comments&amp;'))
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

    private function comment($client, int $post, string $body): int {
        $response = $client->post('/?action=add_comment', [
            'post_id' => (string) $post, 'body' => $body, 'author' => 'Chyrp test',
            'email' => 'chyrp-test@example.test', 'url' => '', 'ajax' => 'true',
        ]);
        $this->assertMatchesRegularExpression('~"comment_id": "(\d+)"~', $response->body, "The comment wasn't added: ".substr($response->body, 0, 200));
        preg_match('~"comment_id": "(\d+)"~', $response->body, $m);
        return (int) $m[1];
    }

    private function show($client, int $comment) {
        return $client->post('/includes/ajax.php', ['action' => 'show_comment', 'comment_id' => (string) $comment]);
    }

    private function commenter(callable $test): void {
        $token = bin2hex(random_bytes(4));
        $group = $this->createGroup("Chyrp test commenters $token", ['view_site', 'add_comment', 'add_draft', 'view_own_draft']);
        $password = bin2hex(random_bytes(8));
        $user = $this->createUser("chyrp-test-$token", "Chyrp test commenters $token", true, $password);
        try {
            $test($this->login("chyrp-test-$token", $password), $token);
        } finally {
            $this->deleteUser($user);
            $this->deleteGroup($group);
        }
    }

    public function testCommentsOnADraftAreNotShownToVisitors(): void {
        $this->commenter(function ($commenter, string $token): void {
            preg_match('~name="hash" value="([^"]+)"~', $commenter->get('/admin/?action=write_post')->body, $hash);
            $this->assertNotEmpty($hash, "The commenter can't open Write.");
            $title = self::marker('show comment draft');
            $now = date('Y-m-d H:i:s');
            $response = $commenter->post('/admin/?action=add_post', [
                'feather' => 'text', 'hash' => $hash[1], 'title' => $title, 'body' => 'A draft with a comment.',
                'slug' => '', 'created_at' => $now, 'original_time' => $now, 'trackbacks' => '',
            ]);
            $this->assertSame(302, $response->status, "The commenter couldn't save a draft.");
            $id = $this->findId('post', $title);
            try {
                $comment = $this->comment($commenter, $id, "Comment on a draft $token");
                $this->assertStringNotContainsString("id=\"comment_$comment\"", $this->show($this->guest(), $comment)->body,
                                                     'A visitor saw a comment on a draft.');
                $this->assertStringContainsString("id=\"comment_$comment\"", $this->show($commenter, $comment)->body,
                                                  "The comment's author didn't see it.");
            } finally {
                $this->deletePost($id);
            }
        });
    }

    public function testCommentersSeeTheirOwnNewComment(): void {
        $this->commenter(function ($commenter, string $token): void {
            $id = $this->createPost(self::marker('show comment own'), 'A post with a comment.');
            try {
                $comment = $this->comment($commenter, $id, "A comment $token");
                $own = $this->show($commenter, $comment)->body;
                $this->assertStringContainsString("id=\"comment_$comment\"", $own, "The commenter didn't see the comment they just added.");

                if (str_contains($own, 'class="waiting"'))
                    $this->assertStringNotContainsString("id=\"comment_$comment\"", $this->show($this->guest(), $comment)->body,
                                                         'A visitor saw a comment awaiting moderation.');
            } finally {
                $this->deletePost($id);
            }
        });
    }
}
