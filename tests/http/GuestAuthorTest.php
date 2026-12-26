<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Client;
use Chyrp\Tests\TestCase;

/** Guests share one user ID, so no guest counts as the author of what another guest sent in. */
final class GuestAuthorTest extends TestCase {
    private string $token;
    private array $undo = [];

    protected function setUp(): void {
        $this->token = bin2hex(random_bytes(4));
        $modules = $this->page($this->admin(), '/admin/?action=modules')->body;
        foreach (['submission', 'comments'] as $module) {
            if (str_contains($modules, "action=disable&amp;module=$module&amp;"))
                continue;

            $this->switchModule('enable', $module);
            $this->undo[] = fn() => $this->switchModule('disable', $module);
        }
    }

    protected function tearDown(): void {
        foreach (array_reverse($this->undo) as $undo)
            $undo();
    }

    private function switchModule(string $action, string $module): void {
        $response = $this->admin()->get("/admin/?action=$action&module=$module&hash=".$this->hash());
        $this->assertSame(302, $response->status, "The module $module couldn't be switched.");
    }

    private function guestsMay(string ...$permissions): void {
        array_unshift($this->undo, $this->changeGuests($permissions));
    }

    /** Sends an article through the form, as a visitor who isn't logged in. */
    private function submit(string $name): array {
        $title = self::marker("$name $this->token");
        $client = $this->guest();
        $form = $this->page($client, '/?action=submit');
        $response = $client->post('/?action=submit', [
            'title' => $title, 'body' => "Words of $name $this->token.", 'name' => 'Ada', 'email' => "ada-$this->token@example.test",
            'confirm_tos' => 'on', 'hash' => $form->inputValue('hash'),
        ]);
        $this->assertSame(302, $response->status);
        $this->assertStringContainsString('Thank you for your submission.', $client->follow($response)->body);

        $id = $this->findId('post', $title);
        array_unshift($this->undo, fn() => $this->deletePost($id));
        return [$id, $title];
    }

    private function publish(int $id, string $title, string $status, ?Client $editor = null): void {
        $response = ($editor ?? $this->admin())->post('/admin/?action=update_post', [
            'id' => $id, 'feather' => 'text', 'hash' => $this->hash($editor, "/admin/?action=edit_post&id=$id"), 'title' => $title, 'body' => "Words $this->token.",
            'slug' => "guest-$this->token-$id", 'status' => $status, 'trackbacks' => '',
        ]);
        $this->assertSame(302, $response->status);
    }

    private function answer(Client $client, int $id): int {
        return $client->get("/?action=view&url=guest-$this->token-$id")->status;
    }

    public function testASubmissionForOneGroupIsHiddenFromGuests(): void {
        $this->guestsMay('submit_article');
        [$id, $title] = $this->submit('article');

        $name = "Chyrp test readers $this->token";
        $password = bin2hex(random_bytes(8));
        $group = $this->createGroup($name, ['view_site', 'edit_post']);
        $this->createUser("chyrp-test-$this->token", $name, true, $password);

        $this->publish($id, $title, '{'.$group.'}');
        $this->assertSame(404, $this->answer($this->guest(), $id), 'A guest read a post for one group.');
        $this->assertStringNotContainsString("Words $this->token", $this->page($this->guest(), '/')->body);
        $member = $this->login("chyrp-test-$this->token", $password);
        $this->assertSame(200, $this->answer($member, $id), "The group can't read its post.");

        $this->publish($id, $title, 'public', $member);
        $this->assertSame(200, $this->answer($this->guest(), $id));
    }

    public function testSubmissionsStayWithTheAdministrator(): void {
        $this->guestsMay('submit_article', 'view_own_draft', 'edit_own_post', 'edit_own_draft', 'delete_own_post', 'delete_own_draft');
        [$id, $title] = $this->submit('draft');

        $drafts = $this->guest()->get('/?action=drafts');
        $this->assertSame(200, $drafts->status);
        $this->assertStringNotContainsString($this->token, $drafts->body, "A guest read another guest's submission.");

        foreach (['edit_post', 'delete_post'] as $action)
            $this->assertStringNotContainsString($this->token, $this->guest()->get("/admin/?action=$action&id=$id")->body, "$action showed the submission.");

        $this->publish($id, $title, 'public');
        foreach (['edit_post', 'delete_post'] as $action)
            $this->assertSame(403, $this->guest()->get("/admin/?action=$action&id=$id")->status, "A guest got the $action page.");
        $this->assertSame(403, $this->guest()->get('/admin/?action=manage_posts')->status);
        $this->page($this->admin(), "/admin/?action=edit_post&id=$id");
    }

    private function comment(Client $client, int $post, string $body): void {
        $this->assertSame(200, $this->answer($client, $post));
        $client->post('/?action=add_comment', [
            'author' => 'Ada', 'email' => "ada-$this->token@example.test", 'url' => '', 'body' => $body, 'post_id' => $post,
            'parent_id' => '0',
        ]);
    }

    public function testCommentsOfGuests(): void {
        $this->guestsMay('submit_article', 'add_comment', 'edit_own_comment', 'delete_own_comment');
        [$id, $title] = $this->submit('commented');
        $this->publish($id, $title, 'public');

        $body = self::marker("comment $this->token");
        $this->comment($this->guest(), $id, $body);

        $list = $this->page($this->admin(), '/admin/?action=manage_comments&query='.$this->token)->body;
        $this->assertSame(1, preg_match('~<tr id="comment_(\d+)" class="([^"]*)"~', $list, $m), "The comment wasn't saved.");
        $this->assertStringContainsString('denied', $m[2], 'A comment by a guest was approved by itself.');

        foreach (['edit_comment', 'delete_comment'] as $action)
            $this->assertStringNotContainsString($this->token, $this->guest()->get("/admin/?action=$action&id=$m[1]")->body, "A guest got the $action page.");
        $this->assertSame(403, $this->guest()->get('/admin/?action=manage_comments')->status);
    }

    public function testAddingAPostThatItsAuthorCantView(): void {
        $tags = str_contains($this->page($this->admin(), '/admin/?action=modules')->body, 'action=disable&amp;module=tags&amp;');
        if (!$tags) {
            $this->switchModule('enable', 'tags');
            $this->undo[] = fn() => $this->switchModule('disable', 'tags');
        }
        $this->guestsMay('add_post', 'add_draft', 'view_own_draft');
        $name = "Chyrp test writers $this->token";
        $password = bin2hex(random_bytes(8));
        $this->createGroup($name, ['view_site', 'add_post']);
        $this->createUser("chyrp-test-$this->token", $name, true, $password);

        $writers = ['guest' => [$this->guest(), 'draft'], 'writer' => [$this->login("chyrp-test-$this->token", $password), 'private']];
        foreach ($writers as $who => [$client, $status]) {
            $title = self::marker("$who $this->token");
            $response = $client->post('/admin/?action=add_post', [
                'feather' => 'text', 'hash' => $this->hash($client), 'title' => $title, 'body' => 'Text.', 'slug' => "$who-$this->token",
                'status' => $status, 'trackbacks' => '', 'tags' => "$who$this->token",
            ] + ($status == 'draft' ? ['draft' => 'true'] : []));
            $this->assertSame(302, $response->status, "The $who got an error: ".substr(strip_tags($response->body), 0, 300));
            $this->assertStringContainsString('Post created!', $client->follow($response)->body);

            $id = $this->findId('post', $title);
            array_unshift($this->undo, fn() => $this->deletePost($id));
            $this->assertStringContainsString("$who$this->token", (string) $this->page($this->admin(), "/admin/?action=edit_post&id=$id")->inputValue('tags'));
        }
    }
}
