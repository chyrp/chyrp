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

    /** Manage → Spam opens for whoever has it in the menu, with what their group may do (#723). */
    public function testSpamNeedsTheSamePermissionInTheMenuAndOnThePage(): void {
        $token = bin2hex(random_bytes(4));
        $password = bin2hex(random_bytes(8));
        $id = $this->createPost(self::marker('spam permission'), 'A post with a comment.', 'public', ['option[comment_status]' => 'open']);
        $made = [];
        try {
            foreach (['edit_comment', 'delete_comment', 'edit_own_comment'] as $permission) {
                $comment = $this->comment($this->admin(), $id, "Spam $permission $token");
                $this->assertSame(302, $this->admin()->post('/admin/?action=bulk_comments', ['hash' => $this->hash(), "comment[$comment]" => 'on', 'spam' => ''])->status);

                $group = $this->createGroup("Chyrp test $permission $token", ['view_site', 'add_comment', $permission]);
                $user = $this->createUser("chyrp-test-$permission-$token", "Chyrp test $permission $token", true, $password);
                $made[] = [$user, $group];
                $member = $this->login("chyrp-test-$permission-$token", $password);

                if ($permission == 'edit_own_comment') {
                    $this->comment($member, $id, "Own $token");
                    $this->assertStringNotContainsString('action=manage_spam', $this->page($member, '/admin/?action=manage_comments')->body);
                    $this->page($member, '/admin/?action=manage_spam', 403);
                    continue;
                }

                $this->assertStringContainsString('action=manage_spam', $this->page($member, '/admin/?action=manage_comments')->body);
                $spam = $this->page($member, '/admin/?action=manage_spam');
                $this->assertStringContainsString("Spam $permission $token", $spam->body);

                $edits = ($permission == 'edit_comment');
                foreach (['action=edit_comment&amp;' => $edits, 'name="deny"' => $edits, 'name="approve"' => $edits,
                          'action=delete_comment&amp;' => !$edits, 'name="delete"' => !$edits, 'Delete All (' => !$edits] as $control => $shown)
                    $this->assertSame($shown, str_contains($spam->body, $control), "$permission: $control");

                $bulk = ['hash' => $spam->inputValue('hash'), "comment[$comment]" => 'on'];
                $this->assertSame($edits ? 302 : 403, $member->post('/admin/?action=bulk_comments&from=spam', $bulk + ['deny' => ''])->status);
                $this->assertSame($edits ? 'denied' : 'spam', $this->commentStatus($comment));

                $this->assertSame(302, $member->post('/admin/?action=bulk_comments&from=spam', $bulk + ['delete' => ''])->status);
                $this->assertSame($edits, str_contains($this->page($this->admin(), '/admin/?action=manage_comments&query='.$token)->body.
                                                       $this->page($this->admin(), '/admin/?action=manage_spam&query='.$token)->body, "Spam $permission $token"));
            }
        } finally {
            $this->deletePost($id);
            foreach ($made as [$user, $group]) {
                $this->deleteUser($user);
                $this->deleteGroup($group);
            }
        }
    }

    /** The notice about a new comment names the site and the comment in its subject (#723). */
    public function testTheNoticesSubjectSeparatesTheSiteAndTheText(): void {
        $token = bin2hex(random_bytes(4));
        $restore = $this->setModule('test_mail', true);
        $id = $this->createPost(self::marker('comment notice'), 'A post with a comment.', 'public', ['option[comment_status]' => 'open']);
        $guests = $this->changeGuests(['add_comment']);
        try {
            $response = $this->guest()->post('/?action=add_comment', [
                'post_id' => (string) $id, 'body' => 'First.', 'author' => 'Chyrp test', 'email' => "subscriber-$token@example.test",
                'url' => '', 'notify' => '1', 'ajax' => 'true',
            ]);
            $this->assertSame(1, preg_match('~"comment_id": "(\d+)"~', $response->body, $m));
            $this->assertSame(302, $this->admin()->post('/admin/?action=bulk_comments', ['hash' => $this->hash(), "comment[$m[1]]" => 'on', 'approve' => ''])->status);
            $this->comment($this->admin(), $id, "Second $token.");

            $site = $this->page($this->admin(), '/admin/?action=general_settings')->inputValue('name');
            $sent = array_filter(json_decode($this->admin()->get('/?action=test_mail')->body, true), fn($mail) => $mail['to'] == "subscriber-$token@example.test");
            $this->assertSame(["$site: New Comment"], array_column($sent, 'subject'));
        } finally {
            $guests();
            $this->deletePost($id);
            $restore();
        }
    }

    /** Delete All on Manage → Spam asks first, and names all the spam it deletes, also after a search (#740). */
    public function testDeletingAllSpamAsksFirst(): void {
        $token = bin2hex(random_bytes(4));
        $id = $this->createPost(self::marker('delete spam'), 'A post with comments.', 'public', ['option[comment_status]' => 'open']);
        try {
            $comments = [];
            foreach (['one', 'two'] as $text)
                $comments[] = $this->comment($this->admin(), $id, "Spam $text $token");
            $kept = $this->comment($this->admin(), $id, "Kept $token");
            foreach ($comments as $comment)
                $this->assertSame(302, $this->admin()->post('/admin/?action=bulk_comments', ['hash' => $this->hash(), "comment[$comment]" => 'on', 'spam' => ''])->status);

            $found = $this->page($this->admin(), "/admin/?action=manage_spam&query=one+$token")->body;
            $this->assertSame(1, substr_count($found, '<tr id="comment_'));
            $this->assertSame(1, preg_match('~href="\?action=delete_spam" class="button boo">.*?Delete All \((\d+)\)</a>~', $found, $button));
            $this->assertGreaterThanOrEqual(2, (int) $button[1]);

            $question = $this->page($this->admin(), '/admin/?action=delete_spam');
            $this->assertStringContainsString("Are you sure you want to delete all $button[1] spam comments?", $question->body);
            $this->assertStringContainsString('name="destroy" value="bollocks"', $question->body);
            $spam = fn() => substr_count($this->page($this->admin(), "/admin/?action=manage_spam&query=$token")->body, '<tr id="comment_');

            $destroy = '/admin/?action=destroy_spam';
            $this->assertSame(302, $this->admin()->post($destroy, ['hash' => $this->hash(), 'destroy' => 'bollocks'])->status);
            $this->assertSame(403, $this->admin()->post($destroy, ['destroy' => 'indubitably'])->status);
            $this->assertSame(403, $this->admin()->get($destroy.'&hash='.$this->hash())->status);
            $this->admin()->get('/admin/?action=purge_spam&hash='.$this->hash());
            $this->assertSame(2, $spam(), 'Spam was deleted without an answer.');

            $this->assertSame(302, $this->admin()->post($destroy, ['hash' => $question->inputValue('hash'), 'destroy' => 'indubitably'])->status);
            $this->assertSame(0, $spam());
            $this->commentStatus($kept);
            $this->assertSame(302, $this->admin()->get('/admin/?action=delete_spam')->status);
        } finally {
            $this->deletePost($id);
        }
    }

    /** The theme's comment form has the box for e-mails about new comments, and it's stored (#723). */
    public function testTheCommentFormOffersNotices(): void {
        $slug = 'chyrp-test-'.bin2hex(random_bytes(4));
        $id = $this->createPost(self::marker('notice box'), 'A post with a comment.', 'public', ['option[comment_status]' => 'open', 'slug' => $slug]);
        $guests = $this->changeGuests(['add_comment']);
        try {
            foreach ([$this->admin(), $this->guest()] as $client)
                $this->assertMatchesRegularExpression('~<input type="checkbox" name="notify" value="1" id="notify" />\s*<label for="notify">~',
                                                      $this->page($client, "/?action=view&url=$slug")->body);

            foreach ([['notify' => '1'], []] as $box) {
                $response = $this->guest()->post('/?action=add_comment', $box + [
                    'post_id' => (string) $id, 'body' => 'A comment.', 'author' => 'Chyrp test', 'email' => 'chyrp-test@example.test', 'url' => '', 'ajax' => 'true']);
                $this->assertSame(1, preg_match('~"comment_id": "(\d+)"~', $response->body, $m));
                $this->assertSame((bool) $box, str_contains($this->page($this->admin(), "/admin/?action=edit_comment&id=$m[1]")->body, 'value="1" id="notify" checked="checked"'));
            }
        } finally {
            $guests();
            $this->deletePost($id);
        }
    }

    public function testAHeldCommentIsNotCachedForOthers(): void {
        $this->enable('cacher');
        $token = bin2hex(random_bytes(4));
        $id = $this->createPost(self::marker('cached comment'), 'A post with a comment.', 'public', ['option[comment_status]' => 'open']);
        $restore = $this->changeGuests(['add_comment']);
        try {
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
            $restore();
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
