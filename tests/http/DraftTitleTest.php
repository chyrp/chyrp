<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Client;
use Chyrp\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** The edit page names the post, whatever its status, and drafts stay hidden from those who can't view them. */
final class DraftTitleTest extends TestCase {
    private function assertNamed(Client $client, int $id, string $title): void {
        $page = $this->page($client, "/admin/?action=edit_post&id=$id")->body;
        $this->assertMatchesRegularExpression('~<h1>Editing &#8220;'.preg_quote($title, '~').'&#8221;</h1>~', $page);
        $this->assertMatchesRegularExpression('~<title>[^<]*Edit &#8220;'.preg_quote($title, '~').'&#8221;[^<]*</title>~', $page);
    }

    private function create(string $title, string $body, string $status): int {
        $later = date('Y-m-d H:i:s', time() + 86400);
        return $this->createPost($title, $body, $status == 'draft' ? 'public' : $status,
                                 match ($status) { 'draft' => ['draft' => 'true'], 'scheduled' => ['created_at' => $later], default => [] });
    }

    public static function statuses(): array {
        return array(array('public'), array('draft'), array('private'), array('registered_only'), array('scheduled'));
    }

    #[DataProvider('statuses')]
    public function testEditPageShowsTheTitle(string $status): void {
        $title = self::marker("named $status");
        $id = $this->create($title, 'Some text.', $status);

        try {
            $this->assertNamed($this->admin(), $id, $title);
        } finally {
            $this->deletePost($id);
        }
    }

    public function testEditPageOfADraftWithoutATitle(): void {
        $text = self::marker('untitled draft');
        $id = $this->create('', $text, 'draft');

        try {
            $this->assertNamed($this->admin(), $id, $text);
        } finally {
            $this->deletePost($id);
        }
    }

    public function testDraftsStayHidden(): void {
        $token = bin2hex(random_bytes(4));
        $password = bin2hex(random_bytes(8));
        $group = "Chyrp test writers $token";
        $this->createGroup($group, array('view_site', 'add_draft', 'view_own_draft', 'edit_own_draft', 'edit_post'));
        $this->createUser("chyrp-test-$token", $group, true, $password);
        $writer = $this->login("chyrp-test-$token", $password);

        $before = $this->createPost(self::marker('before the draft'), 'Public.', 'public', array('slug' => "before-$token"));
        $draft = $this->createPost(self::marker("hidden$token"), "Secret$token text.", 'public', array('draft' => 'true', 'slug' => "draft-$token"));
        $after = $this->createPost(self::marker('after the draft'), 'Public.', 'public', array('slug' => "after-$token"));

        try {
            foreach (array($this->guest(), $writer) as $client) {
                foreach (array('/', '/feed/', '/archive/', "/?action=search&query=Secret$token", "/?action=view&url=before-$token",
                               "/?action=view&url=after-$token", "/?action=view&url=draft-$token", "/?action=view&url=draft-$token&feed",
                               "/admin/?action=edit_post&id=$draft", '/admin/?action=manage_posts') as $address) {
                    $response = $client->get($address);
                    if ($response->status == 302)
                        $response = $client->follow($response);

                    foreach (array("hidden$token", "Secret$token text") as $secret)
                        $this->assertStringNotContainsString($secret, $response->body, "$address shows the draft.");
                }

                $this->assertSame(404, $client->get("/?action=view&url=draft-$token")->status);
            }
        } finally {
            foreach (array($before, $draft, $after) as $id)
                $this->deletePost($id);
        }
    }
}
