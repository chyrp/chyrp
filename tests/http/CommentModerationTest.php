<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Client;
use Chyrp\Tests\TestCase;

/**
 * Only users who may edit every comment can approve, deny or mark comments as spam in Manage Comments,
 * and Cacher doesn't show a guest's comment to others while it awaits moderation.
 * The Comments and Cacher modules are enabled for the tests that need them if they aren't.
 */
final class CommentModerationTest extends TestCase {
    /** @var string[] The modules this test turned on. */
    private array $enabled_here = [];

    protected function setUp(): void {
        $this->enable('comments');
    }

    protected function tearDown(): void {
        foreach (array_reverse($this->enabled_here) as $module)
            $this->assertSame(302, $this->admin()->get("/admin/?action=disable&module=$module&hash=".$this->hash())->status,
                              "Couldn't disable $module again.");
    }

    private function enable(string $module): void {
        if (str_contains($this->page($this->admin(), '/admin/?action=modules')->body, "action=disable&amp;module=$module&amp;"))
            return;

        $this->assertSame(302, $this->admin()->get("/admin/?action=enable&module=$module&hash=".$this->hash())->status,
                          "Couldn't enable $module.");
        $this->enabled_here[] = $module;
    }

    private function comment(Client $client, int $post, string $body): int {
        $response = $client->post('/?action=add_comment', [
            'post_id' => (string) $post, 'body' => $body, 'author' => 'Chyrp test',
            'email' => 'chyrp-test@example.test', 'url' => '', 'ajax' => 'true',
        ]);
        $this->assertSame(1, preg_match('~"comment_id": "(\d+)"~', $response->body, $m), "The comment wasn't added: ".substr($response->body, 0, 200));
        return (int) $m[1];
    }

    private function commentStatus(int $comment): string {
        $form = $this->page($this->admin(), "/admin/?action=edit_comment&id=$comment")->body;
        $this->assertSame(1, preg_match('~<option value="(\w+)" selected~', $form, $m), "The comment's form shows no status.");
        return $m[1];
    }

    public function testOwnCommentsCannotBeModerated(): void {
        $token = bin2hex(random_bytes(4));
        $password = bin2hex(random_bytes(8));
        $group = $this->createGroup("Chyrp test commenters $token", ['view_site', 'add_comment', 'edit_own_comment', 'delete_own_comment']);
        $user = $this->createUser("chyrp-test-$token", "Chyrp test commenters $token", true, $password);
        $id = $this->createPost(self::marker('bulk moderation'), 'A post with a comment.', 'public', ['option[comment_status]' => 'open']);
        try {
            $member = $this->login("chyrp-test-$token", $password);
            $comment = $this->comment($member, $id, "A comment $token");
            $before = $this->commentStatus($comment);

            preg_match('~name="hash" value="([^"]+)"~', $this->page($member, "/admin/?action=edit_comment&id=$comment")->body, $hash);
            foreach (['approve', 'deny', 'spam'] as $action) {
                $response = $member->post('/admin/?action=bulk_comments', ['hash' => $hash[1], "comment[$comment]" => 'on', $action => '']);
                $this->assertSame(403, $response->status, "A member could use \"$action\" on their own comment.");
                $this->assertSame($before, $this->commentStatus($comment));
            }

            foreach (['deny' => 'denied', 'spam' => 'spam', 'approve' => 'approved'] as $action => $status) {
                $response = $this->admin()->post('/admin/?action=bulk_comments', ['hash' => $this->hash(), "comment[$comment]" => 'on', $action => '']);
                $this->assertSame(302, $response->status);
                $this->assertSame($status, $this->commentStatus($comment), "The admin couldn't use \"$action\".");
            }

            $response = $member->post('/admin/?action=bulk_comments', ['hash' => $hash[1], "comment[$comment]" => 'on', 'delete' => '']);
            $this->assertSame(302, $response->status, "A member couldn't delete their own comment.");
            $this->assertStringNotContainsString("A comment $token", $this->page($this->admin(), '/admin/?action=manage_comments')->body);
        } finally {
            $this->deletePost($id);
            $this->deleteUser($user);
            $this->deleteGroup($group);
        }
    }

    private function changeGroup(int $id, string $name, array $permissions): void {
        $fields = ['hash' => $this->hash(), 'id' => (string) $id, 'name' => $name];
        foreach ($permissions as $permission)
            $fields["permissions[$permission]"] = 'on';
        $this->assertSame(302, $this->admin()->post('/admin/?action=update_group', $fields)->status, "The guest group couldn't be changed.");
    }

    public function testAHeldCommentIsNotCachedForOthers(): void {
        preg_match('~<select name="guest_group".*?</select>~s', $this->page($this->admin(), '/admin/?action=user_settings')->body, $select);
        $this->assertSame(1, preg_match('~<option value="(\d+)" selected[^>]*>([^<]*)</option>~', $select[0] ?? '', $group), 'User Settings shows no guest group.');
        $group[2] = html_entity_decode($group[2], ENT_QUOTES);
        $form = $this->page($this->admin(), "/admin/?action=edit_group&id=$group[1]")->body;
        preg_match_all('~name="permissions\[(\w+)\]"[^>]* checked="checked"~', $form, $before);

        $this->enable('cacher');
        $token = bin2hex(random_bytes(4));
        $id = $this->createPost(self::marker('cached comment'), 'A post with a comment.', 'public', ['option[comment_status]' => 'open']);
        try {
            $this->changeGroup((int) $group[1], $group[2], array_merge($before[1], ['add_comment']));
            $path = $this->guest()->get("/?action=id&id=$id")->header('location');
            $commenter = new Client(self::baseUrl());
            $other = new Client(self::baseUrl());
            $commenter->get('/');
            $other->get('/');

            $comment = $this->comment($commenter, $id, "Held comment $token");
            if ($this->commentStatus($comment) != 'denied')
                $this->markTestSkipped('New comments are approved on this site.');

            for ($visit = 0; $visit < 2; $visit++)
                $this->assertStringContainsString("Held comment $token", $this->page($commenter, $path)->body, "The commenter doesn't see their own comment.");

            for ($visit = 0; $visit < 2; $visit++)
                $this->assertStringNotContainsString("Held comment $token", $this->page($other, $path)->body, 'A guest saw a comment awaiting moderation.');

            $this->assertStringContainsString("Held comment $token", $this->page($commenter, $path)->body, 'The commenter got the page of another guest.');
        } finally {
            $this->changeGroup((int) $group[1], $group[2], $before[1]);
            $this->deletePost($id);
        }
    }

    public function testModeratingSeveralCommentsClearsTheirPostsFromTheCache(): void {
        $this->enable('cacher');
        $token = bin2hex(random_bytes(4));
        $id = $this->createPost(self::marker('cached moderation'), 'A post with a comment.', 'public', ['option[comment_status]' => 'open']);
        try {
            $comment = $this->comment($this->admin(), $id, "Moderated comment $token");
            $path = $this->guest()->get("/?action=id&id=$id")->header('location');
            $guest = new Client(self::baseUrl());
            $guest->get('/');

            $this->assertStringContainsString("Moderated comment $token", $this->page($guest, $path)->body);
            foreach (['deny' => false, 'approve' => true, 'spam' => false] as $action => $shown) {
                $this->assertSame(302, $this->admin()->post('/admin/?action=bulk_comments', ['hash' => $this->hash(), "comment[$comment]" => 'on', $action => ''])->status);
                foreach (['first', 'second'] as $visit)
                    $this->assertSame($shown, str_contains($this->page($guest, $path)->body, "Moderated comment $token"), "The $visit visit after \"$action\".");
            }
        } finally {
            $this->deletePost($id);
        }
    }
}
