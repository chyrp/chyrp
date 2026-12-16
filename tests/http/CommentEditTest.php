<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Response;
use Chyrp\Tests\TestCase;

/**
 * Editing a comment saves it and keeps its author's notification setting, and
 * comments added without parent_id or updated without status raise no warning.
 * Updating a comment without a timestamp keeps its date. Editing or deleting
 * a comment that doesn't exist says so.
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

    public function testSavingUnchangedKeepsEveryByte(): void {
        $token = bin2hex(random_bytes(4));
        $values = [
            'body' => "\r\nTom &amp; Jerry &lt;i&gt; &amp;lt; <em>caf&eacute;</em>&nbsp;🎉 \"quoted\" C:\\notes \\\\server\r\n\r\n$token",
            'author' => "A \"quoted\" 'name' &amp; &lt;b&gt; $token",
            'author_url' => 'http://example.org/?a=1&b=2&amp;c=3',
            'author_email' => 'chyrp-test@example.test',
        ];
        $id = $this->createPost(self::marker('comment bytes'), 'A post with a comment.');
        try {
            $response = $this->admin()->post('/?action=add_comment', [
                'post_id' => (string) $id, 'body' => 'New', 'author' => 'New', 'email' => 'new@example.test', 'url' => '', 'ajax' => 'true',
            ]);
            $this->assertSame(1, preg_match('~"comment_id": "(\d+)"~', $response->body, $m), "The comment wasn't added.");
            $comment = ['id' => $m[1], 'hash' => $this->hash(), 'status' => 'approved'];
            $this->assertSame(302, $this->admin()->post('/admin/?action=update_comment', $comment + $values)->status);

            foreach (['admin', 'inline', 'admin', 'inline'] as $form) {
                $html = ($form == 'admin') ?
                    $this->page($this->admin(), "/admin/?action=edit_comment&id=$m[1]")->body :
                    $this->admin()->post('/includes/ajax.php', ['action' => 'edit_comment', 'comment_id' => $m[1]])->body;
                $shown = [];
                foreach (array_keys($values) as $name) {
                    $this->assertSame(1, preg_match('~<textarea [^>]*name="'.$name.'"[^>]*>(?:\r\n|\n)?(?<text>.*?)</textarea>|<input [^>]*name="'.$name.'" value="(?<value>[^"]*)" id="~s',
                                                    $html, $field), "$name is broken in the $form form.");
                    $shown[$name] = html_entity_decode(($field['text'] ?? '').($field['value'] ?? ''), ENT_QUOTES | ENT_HTML5);
                }
                $this->assertSame($values, $shown, "The $form form doesn't show the comment as it's stored.");
                $this->assertSame(302, $this->admin()->post('/admin/?action=update_comment', $comment + $shown)->status);
            }
        } finally {
            $this->deletePost($id);
        }
    }

    public function testFieldsLeftOutRaiseNoWarning(): void {
        $settings = $this->page($this->admin(), '/admin/?action=comment_settings');
        $nested = (bool) preg_match('~name="allow_nested_comments" checked~', $settings->body);
        $id = $this->createPost(self::marker('comment fields'), 'A post with a reply.');
        try {
            if (!$nested)
                $this->nestComments($settings, true);

            $response = $this->admin()->post('/?action=add_comment', [
                'post_id' => (string) $id, 'body' => 'A comment without parent_id.', 'author' => 'Chyrp test',
                'email' => 'chyrp-test@example.test', 'url' => '', 'ajax' => 'true',
            ]);
            $this->assertSame([], $response->phpErrors(), 'Adding a comment without parent_id raised an error.');
            $this->assertSame(1, preg_match('~"comment_id": "(\d+)"~', $response->body, $m), "The comment wasn't added: ".substr($response->body, 0, 200));
            $parent = $m[1];

            $response = $this->admin()->post('/?action=add_comment', [
                'post_id' => (string) $id, 'body' => 'A reply.', 'author' => 'Chyrp test', 'email' => 'chyrp-test@example.test',
                'url' => '', 'parent_id' => $parent, 'ajax' => 'true',
            ]);
            $this->assertCleanResponse($response);
            $this->assertSame(1, preg_match('~"comment_id": "(\d+)"~', $response->body, $m), "The reply wasn't added: ".substr($response->body, 0, 200));
            $reply = $m[1];
            $post = $this->admin()->follow($this->admin()->get("/?action=id&id=$id"));
            $this->assertCleanResponse($post);
            $post = $post->body;
            $this->assertMatchesRegularExpression("~<li id=\"comment_$reply\" class=\"reply\"~", $post, "The reply wasn't stored as a reply.");
            $this->assertDoesNotMatchRegularExpression("~<li id=\"comment_$parent\" class=\"reply\"~", $post, 'The comment without parent_id was stored as a reply.');

            $fields = ['id' => $parent, 'hash' => $this->hash(), 'body' => 'Edited without status.', 'author' => 'Chyrp test',
                       'author_url' => '', 'author_email' => 'chyrp-test@example.test', 'created_at' => '2026-12-01 12:00:00'];
            $response = $this->admin()->post('/admin/?action=update_comment', $fields);
            $this->assertSame([], $response->phpErrors(), 'Updating a comment without status raised an error.');
            $this->assertSame(302, $response->status, 'Updating a comment without status failed.');
            $this->assertStringContainsString('action=manage_comments', (string) $response->header('Location'));
            $form = $this->page($this->admin(), "/admin/?action=edit_comment&id=$parent")->body;
            $this->assertStringContainsString('Edited without status.', $form);
            $this->assertMatchesRegularExpression('~<option value="approved" selected~', $form, 'Updating a comment without status changed its status.');

            $response = $this->admin()->post('/admin/?action=update_comment', ['status' => 'spam'] + $fields);
            $this->assertSame([], $response->phpErrors());
            $this->assertSame(302, $response->status, 'Marking the comment as spam failed.');
            $this->assertStringContainsString('action=manage_spam', (string) $response->header('Location'));
        } finally {
            if (!$nested)
                $this->nestComments($this->page($this->admin(), '/admin/?action=comment_settings'), false);
            $this->deletePost($id);
        }
    }

    public function testUpdatingWithoutATimestampKeepsTheDate(): void {
        $id = $this->createPost(self::marker('comment date'), 'A post with a dated comment.');
        try {
            $response = $this->admin()->post('/?action=add_comment', [
                'post_id' => (string) $id, 'body' => 'A dated comment.', 'author' => 'Chyrp test',
                'email' => 'chyrp-test@example.test', 'url' => '', 'ajax' => 'true',
            ]);
            $this->assertSame(1, preg_match('~"comment_id": "(\d+)"~', $response->body, $m), "The comment wasn't added: ".substr($response->body, 0, 200));
            $comment = $m[1];
            $fields = ['id' => $comment, 'hash' => $this->hash(), 'body' => 'A dated comment.', 'author' => 'Chyrp test',
                       'author_url' => '', 'author_email' => 'chyrp-test@example.test', 'status' => 'approved'];

            $response = $this->admin()->post('/admin/?action=update_comment', $fields + ['created_at' => '2020-03-04 05:06:07']);
            $this->assertCleanResponse($response, 302);
            $dated = $this->page($this->admin(), "/admin/?action=edit_comment&id=$comment")->inputValue('created_at');
            $this->assertSame(strtotime('2020-03-04 05:06:07'), strtotime((string) $dated), 'Updating with a timestamp didn\'t change the date.');

            foreach ([$fields, $fields + ['created_at' => '']] as $sent) {
                $response = $this->admin()->post('/admin/?action=update_comment', $sent);
                $this->assertCleanResponse($response, 302);
                $this->assertSame($dated, $this->page($this->admin(), "/admin/?action=edit_comment&id=$comment")->inputValue('created_at'),
                                  'Updating without a timestamp changed the date.');
            }
        } finally {
            $this->deletePost($id);
        }
    }

    public function testMissingCommentsArentFound(): void {
        $fields = ['hash' => $this->hash(), 'body' => 'Nothing.', 'author' => 'Chyrp test', 'author_url' => '',
                   'author_email' => 'chyrp-test@example.test', 'status' => 'approved', 'destroy' => 'indubitably'];

        foreach (['999999999', 'abc'] as $id) {
            foreach (['edit_comment', 'delete_comment'] as $action)
                $this->assertCommentNotFound($this->admin()->get("/admin/?action=$action&id=$id"), "$action $id");

            foreach (['update_comment', 'destroy_comment'] as $action) {
                $this->assertCommentNotFound($this->admin()->post("/admin/?action=$action", $fields + ['id' => $id]), "$action $id");

                $response = $this->admin()->post("/admin/?action=$action", $fields + ['id' => $id, 'ajax' => 'true']);
                $this->assertSame([], $response->phpErrors(), "PHP errors for $action $id over AJAX.");
                $this->assertStringContainsString('Comment not found.', $response->body, "$action $id over AJAX");
            }
        }

        $this->assertCommentNotFound($this->admin()->get('/admin/?action=delete_comment'), 'delete_comment without an ID');
        $this->assertCommentNotFound($this->admin()->post('/admin/?action=update_comment', $fields), 'update_comment without an ID');
    }

    public function testDeletingAComment(): void {
        $id = $this->createPost(self::marker('comment delete'), 'A post with a comment to delete.');
        try {
            $response = $this->admin()->post('/?action=add_comment', [
                'post_id' => (string) $id, 'body' => 'A comment to delete.', 'author' => 'Chyrp test',
                'email' => 'chyrp-test@example.test', 'url' => '', 'ajax' => 'true',
            ]);
            $this->assertSame(1, preg_match('~"comment_id": "(\d+)"~', $response->body, $m), "The comment wasn't added: ".substr($response->body, 0, 200));

            $form = $this->page($this->admin(), "/admin/?action=delete_comment&id=$m[1]");
            $this->assertSame($m[1], $form->inputValue('id'));

            $fields = ['hash' => $this->hash(), 'destroy' => 'indubitably'];
            $this->assertSame([], $this->admin()->post('/includes/ajax.php', $fields + ['action' => 'delete_comment'])->phpErrors());
            $this->assertSame([], $this->admin()->post('/includes/ajax.php', $fields + ['action' => 'edit_comment'])->phpErrors());
            $this->assertStringContainsString('No ID Specified', $this->admin()->post('/admin/?action=destroy_comment', $fields)->body);
            $this->assertSame($m[1], $this->page($this->admin(), "/admin/?action=edit_comment&id=$m[1]")->inputValue('id'),
                              'A request without an ID deleted the newest comment.');

            $response = $this->admin()->post('/admin/?action=destroy_comment', ['id' => $m[1], 'hash' => $this->hash(), 'destroy' => 'indubitably']);
            $this->assertCleanResponse($response, 302);
            $this->assertStringContainsString('Comment deleted.', $this->page($this->admin(), '/admin/?action=manage_comments')->body);
            $this->assertCommentNotFound($this->admin()->get("/admin/?action=edit_comment&id=$m[1]"), 'The deleted comment');
        } finally {
            $this->deletePost($id);
        }
    }

    private function assertCommentNotFound(Response $response, string $message): void {
        $this->assertCleanResponse($response, 302);
        $this->assertStringContainsString('action=manage_comments', (string) $response->header('location'), $message);
        $this->assertStringContainsString('Comment not found.', $this->page($this->admin(), '/admin/?action=manage_comments')->body, $message);
    }

    private function nestComments(Response $settings, bool $on): void {
        preg_match('~<option value="([a-z]+)" selected~', $settings->body, $status);
        $fields = ['hash' => $this->hash()];
        foreach (['akismet_api_key', 'allowed_comment_html', 'comments_per_page', 'auto_reload_comments'] as $name)
            $fields[$name] = (string) $settings->inputValue($name);
        $fields['default_comment_status'] = $status[1];
        if (preg_match('~name="enable_reload_comments" checked~', $settings->body))
            $fields['enable_reload_comments'] = 'on';
        if ($on)
            $fields['allow_nested_comments'] = 'on';

        $this->assertSame(302, $this->admin()->post('/admin/?action=comment_settings', $fields)->status, "The comment settings weren't saved.");
    }
}
