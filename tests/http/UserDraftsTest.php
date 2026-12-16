<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Client;
use Chyrp\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Deleting a user names their posts and their drafts, whatever the status,
 * and needs a choice for them, so that no post is left without an owner
 * (needs admin credentials).
 */
final class UserDraftsTest extends TestCase {
    private const STATUSES = ['public', 'private', 'scheduled', 'registered_only', 'group'];

    private string $token;
    private int $group;
    private int $user;
    private int $heir;
    private Client $writer;

    protected function setUp(): void {
        $this->token = bin2hex(random_bytes(4));
        $password = bin2hex(random_bytes(8));
        $this->group = $this->createGroup("Chyrp test writers $this->token", ['view_site', 'add_post', 'add_draft', 'view_own_draft']);
        $this->user = $this->createUser("chyrp-test-$this->token", "Chyrp test writers $this->token", true, $password);
        $this->heir = $this->createUser("chyrp-test-heir-$this->token", 'Member', true);
        $this->writer = $this->login("chyrp-test-$this->token", $password);
    }

    private function write(string $status): string {
        $title = self::marker("owned $status");
        preg_match('~name="hash" value="([^"]+)"~', $this->writer->get('/admin/?action=write_post')->body, $hash);
        $date = date('Y-m-d H:i:s', time() + ($status == 'scheduled' ? 86400 : 0));
        $this->assertSame(302, $this->writer->post('/admin/?action=add_post', [
            'feather' => 'text', 'hash' => $hash[1], 'title' => $title, 'body' => "Text $this->token", 'slug' => '',
            'status' => $status == 'group' ? '{'.$this->group.'}' : $status, 'created_at' => $date,
            'original_time' => date('Y-m-d H:i:s'), 'trackbacks' => '', ($status == 'draft' ? 'draft' : 'publish') => 'true',
        ])->status, "The writer couldn't save a post ($status).");
        return $title;
    }

    private function confirmation(): string {
        return $this->page($this->admin(), "/admin/?action=delete_user&id=$this->user")->body;
    }

    private function destroyUser(array $fields): void {
        $this->assertCleanResponse($this->admin()->post('/admin/?action=destroy_user', [
            'id' => (string) $this->user, 'hash' => $this->hash(), 'destroy' => 'indubitably',
        ] + $fields), 302);
    }

    private function userExists(): bool {
        return str_contains($this->page($this->admin(), '/admin/?action=manage_users&query=chyrp-test-'.$this->token)->body, "id=\"user_$this->user\"");
    }

    public static function owned(): array {
        $cases = [];
        foreach (['only drafts' => ['draft'], 'only posts' => self::STATUSES, 'both' => ['draft', ...self::STATUSES]] as $name => $statuses)
            foreach (['delete', 'move'] as $choice)
                $cases["$name, $choice"] = [$statuses, $choice];
        return $cases;
    }

    #[DataProvider('owned')]
    public function testNothingIsLeftWithoutAnOwner(array $statuses, string $choice): void {
        $titles = array_map($this->write(...), $statuses);
        $drafts = in_array('draft', $statuses);
        $posts = count($statuses) - (int) $drafts;

        $page = $this->confirmation();
        $this->assertSame($drafts, str_contains($page, '<span class="label">Drafts</span>'));
        $this->assertSame($posts > 0, str_contains($page, '<span class="label">Posts</span>'));
        $this->assertStringContainsString($drafts ? ($posts ? 'Delete posts and drafts.' : 'Delete drafts.') : 'Delete posts.', $page);
        $this->assertDoesNotMatchRegularExpression('~name="posts"[^>]* checked~', $page, 'A choice is made already.');
        $listed = count(array_filter($titles, fn($title) => str_contains($page, $title)));
        preg_match_all('~and (\d+) more~', $page, $more);
        $this->assertSame(count($titles), $listed + array_sum($more[1]), 'The page leaves posts out.');

        foreach ([[], ['posts' => 'x'], ['posts' => 'move'], ['posts' => 'move', 'move_posts' => '999999'],
                  ['posts' => 'move', 'move_posts' => (string) $this->user]] as $fields) {
            $this->destroyUser($fields);
            $this->assertTrue($this->userExists(), 'The user was deleted without a choice: '.json_encode($fields));
        }

        $this->destroyUser(['posts' => $choice, 'move_posts' => (string) $this->heir]);
        $this->assertFalse($this->userExists(), "The user wasn't deleted.");

        $heir = $this->page($this->admin(), "/admin/?action=delete_user&id=$this->heir")->body;
        if ($choice == 'move')
            foreach ($titles as $index => $title)
                if (in_array($statuses[$index], ['draft', 'public', 'registered_only']))
                    $this->assertStringContainsString($title, $heir, "The new owner doesn't have the post ($statuses[$index]).");

        preg_match_all('~and (\d+) more~', $heir, $more);
        $count = array_sum($more[1]) + count(array_filter($titles, fn($title) => str_contains($heir, $title)));
        $this->assertSame($choice == 'move' ? count($titles) : 0, $count);
        foreach ($choice == 'delete' ? $titles : [] as $title)
            $this->assertStringNotContainsString($title, $this->page($this->admin(), '/admin/?action=manage_posts&query='.self::token($title))->body);
    }

    public function testAUserWithoutPostsIsDeletedWithoutAQuestion(): void {
        $page = $this->confirmation();
        $this->assertStringNotContainsString('name="posts"', $page);
        $this->assertStringNotContainsString('>Drafts<', $page);

        $this->destroyUser([]);
        $this->assertFalse($this->userExists());
    }
}
