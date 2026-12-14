<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/**
 * Editing a comment saves it and keeps its author's notification setting.
 * The Comments module is enabled for the test if it isn't.
 */
final class CommentEditTest extends TestCase {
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

    public function testEditingKeepsTheNotificationSetting(): void {
        $token = bin2hex(random_bytes(4));
        $group = $this->createGroup("Chyrp test commenters $token", ['view_site', 'add_comment', 'edit_own_comment']);
        $password = bin2hex(random_bytes(8));
        $user = $this->createUser("chyrp-test-$token", "Chyrp test commenters $token", true, $password);
        $id = $this->createPost(self::marker('comment edit'), 'A post with a comment.');
        try {
            $commenter = $this->login("chyrp-test-$token", $password);
            $response = $commenter->post('/?action=add_comment', [
                'post_id' => (string) $id, 'body' => "First words $token", 'author' => 'Chyrp test',
                'email' => 'chyrp-test@example.test', 'url' => '', 'notify' => '1', 'ajax' => 'true',
            ]);
            $this->assertSame(1, preg_match('~"comment_id": "(\d+)"~', $response->body, $m), "The comment wasn't added: ".substr($response->body, 0, 200));
            $comment = $m[1];

            $form = $this->page($commenter, "/admin/?action=edit_comment&id=$comment")->body;
            $this->assertMatchesRegularExpression('~name="notify" value="1" id="notify" checked~', $form, "The comment doesn't show its author wants replies.");
            preg_match('~name="hash" value="([^"]+)"~', $form, $hash);
            $fields = ['id' => $comment, 'hash' => $hash[1], 'author' => 'Chyrp test', 'author_url' => '', 'author_email' => 'chyrp-test@example.test'];

            $response = $commenter->post('/admin/?action=update_comment', $fields + ['body' => "Edited inline $token", 'ajax' => 'true']);
            $this->assertStringContainsString('"comment_id"', $response->body, 'Saving the comment failed: '.substr(strip_tags($response->body), 0, 200));
            $form = $this->page($commenter, "/admin/?action=edit_comment&id=$comment")->body;
            $this->assertStringContainsString("Edited inline $token", $form);
            $this->assertMatchesRegularExpression('~name="notify" value="1" id="notify" checked~', $form, 'Saving the comment turned its notifications off.');

            $response = $commenter->post('/admin/?action=update_comment', $fields + ['body' => "Edited on its page $token", 'notify' => '0']);
            $this->assertSame(302, $response->status, 'Saving the comment on its page failed.');
            $form = $this->page($commenter, "/admin/?action=edit_comment&id=$comment")->body;
            $this->assertStringContainsString("Edited on its page $token", $form);
            $this->assertDoesNotMatchRegularExpression('~name="notify" value="1" id="notify" checked~', $form, "Unticking notifications didn't turn them off.");
        } finally {
            $this->deletePost($id);
            $this->deleteUser($user);
            $this->deleteGroup($group);
        }
    }
}
