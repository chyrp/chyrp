<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/**
 * Deleting a user with their posts deletes all of them, drafts and posts of
 * disabled feathers included, with their comments, and moving their posts
 * gives them to the chosen user. The Comments module and
 * the Quote feather are enabled for the test if they aren't, and Quote is
 * left as it was.
 */
final class UserDeleteTest extends TestCase {
    private bool $comments_enabled_here = false;
    private bool $quote_was_enabled = false;

    protected function setUp(): void {
        if (!str_contains($this->page($this->admin(), '/admin/?action=modules')->body, 'action=disable&amp;module=comments&amp;')) {
            $this->assertSame(302, $this->admin()->get('/admin/?action=enable&module=comments&hash='.$this->hash())->status,
                              "The Comments module couldn't be enabled.");
            $this->comments_enabled_here = true;
        }

        $this->quote_was_enabled = str_contains($this->page($this->admin(), '/admin/?action=feathers')->body, 'action=disable&amp;feather=quote&amp;');
        if (!$this->quote_was_enabled)
            $this->assertSame(302, $this->admin()->get('/admin/?action=enable&feather=quote&hash='.$this->hash())->status,
                              "The Quote feather couldn't be enabled.");
    }

    protected function tearDown(): void {
        $quote_enabled = str_contains($this->page($this->admin(), '/admin/?action=feathers')->body, 'action=disable&amp;feather=quote&amp;');
        if ($quote_enabled != $this->quote_was_enabled)
            $this->admin()->get('/admin/?action='.($this->quote_was_enabled ? 'enable' : 'disable').'&feather=quote&hash='.$this->hash());

        if ($this->comments_enabled_here)
            $this->assertSame(302, $this->admin()->get('/admin/?action=disable&module=comments&hash='.$this->hash())->status,
                              "The Comments module couldn't be disabled again.");
    }

    public function testDeletingAUserDeletesAllTheirPosts(): void {
        $token = bin2hex(random_bytes(4));
        $group = $this->createGroup("Chyrp test writers $token", ['view_site', 'add_comment', 'add_post', 'add_draft', 'view_own_draft']);
        $password = bin2hex(random_bytes(8));
        $user = $this->createUser("chyrp-test-$token", "Chyrp test writers $token", true, $password);
        try {
            $writer = $this->login("chyrp-test-$token", $password);
            preg_match('~name="hash" value="([^"]+)"~', $writer->get('/admin/?action=write_post')->body, $hash);
            $now = date('Y-m-d H:i:s');

            $draft = self::marker('user delete draft');
            $quote = self::marker('user delete quote');
            $this->assertSame(302, $writer->post('/admin/?action=add_post', [
                'feather' => 'text', 'hash' => $hash[1], 'title' => $draft, 'body' => 'A draft.', 'draft' => 'true',
                'slug' => '', 'created_at' => $now, 'original_time' => $now, 'trackbacks' => '',
            ])->status, "The writer couldn't save a draft.");
            $this->assertSame(302, $writer->post('/admin/?action=add_post', [
                'feather' => 'quote', 'hash' => $hash[1], 'quote' => $quote, 'source' => 'Someone', 'publish' => 'true',
                'slug' => '', 'created_at' => $now, 'original_time' => $now, 'trackbacks' => '',
            ])->status, "The writer couldn't publish a quote.");

            $comments = [];
            foreach ([$this->findId('post', $draft), $this->findId('post', $quote)] as $id) {
                $response = $writer->post('/?action=add_comment', [
                    'post_id' => (string) $id, 'body' => "A comment on $id $token", 'author' => 'Chyrp test',
                    'email' => 'chyrp-test@example.test', 'url' => '', 'ajax' => 'true',
                ]);
                $this->assertSame(1, preg_match('~"comment_id": "(\d+)"~', $response->body, $m), "The comment wasn't added: ".substr($response->body, 0, 200));
                $comments[(int) $m[1]] = "A comment on $id $token";
            }

            $this->assertSame(302, $this->admin()->get('/admin/?action=disable&feather=quote&hash='.$this->hash())->status,
                              "The Quote feather couldn't be disabled.");
            $response = $this->admin()->post('/admin/?action=destroy_user', [
                'id' => (string) $user, 'hash' => $this->hash(), 'destroy' => 'indubitably', 'posts' => 'delete', 'pages' => 'delete',
            ]);
            $this->assertSame(302, $response->status, "Deleting the writer didn't redirect.");
            $user = null;

            foreach ($comments as $comment => $body)
                $this->assertStringNotContainsString($body, $this->admin()->get("/admin/?action=edit_comment&id=$comment")->body,
                                                     "Deleting the writer with their posts left the comment \"$body\".");

            $this->admin()->get('/admin/?action=enable&feather=quote&hash='.$this->hash());
            $list = $this->page($this->admin(), '/admin/?action=manage_posts&query='.urlencode($token))->body;
            $this->assertStringNotContainsString(self::token($draft), $list, 'Deleting the writer left their draft.');
            $this->assertStringNotContainsString(self::token($quote), $list, 'Deleting the writer left their quote.');
        } finally {
            if (isset($user))
                $this->deleteUser($user);
            $this->deleteGroup($group);
        }
    }

    public function testMovingAUsersPostsGivesThemToTheChosenUser(): void {
        $token = bin2hex(random_bytes(4));
        $group = $this->createGroup("Chyrp test writers $token", ['view_site', 'add_post']);
        $password = bin2hex(random_bytes(8));
        $user = $this->createUser("chyrp-test-$token", "Chyrp test writers $token", true, $password);
        $heir = $this->createUser("chyrp-test-heir-$token", 'Member', true);
        try {
            $writer = $this->login("chyrp-test-$token", $password);
            preg_match('~name="hash" value="([^"]+)"~', $writer->get('/admin/?action=write_post')->body, $hash);
            $now = date('Y-m-d H:i:s');
            $title = self::marker('user delete moved post');
            $this->assertSame(302, $writer->post('/admin/?action=add_post', [
                'feather' => 'text', 'hash' => $hash[1], 'title' => $title, 'body' => 'A post to hand over.', 'publish' => 'true',
                'slug' => '', 'created_at' => $now, 'original_time' => $now, 'trackbacks' => '',
            ])->status, "The writer couldn't publish a post.");
            $post = $this->findId('post', $title);

            $response = $this->admin()->post('/admin/?action=destroy_user', [
                'id' => (string) $user, 'hash' => $this->hash(), 'destroy' => 'indubitably', 'posts' => 'move', 'move_posts' => (string) $heir,
            ]);
            $this->assertCleanResponse($response, 302);
            $user = null;

            $list = $this->page($this->admin(), '/admin/?action=manage_posts&query='.urlencode(self::token($title)))->body;
            $this->assertMatchesRegularExpression("~<tr id=\"post_$post\".*?<td>chyrp-test-heir-$token</td>~s", $list,
                                                  "The writer's post wasn't given to the chosen user.");
        } finally {
            if (isset($post))
                $this->deletePost($post);
            if (isset($user))
                $this->deleteUser($user);
            $this->deleteUser($heir);
            $this->deleteGroup($group);
        }
    }
}
