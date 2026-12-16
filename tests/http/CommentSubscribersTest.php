<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Client;
use Chyrp\Tests\TestCase;

/** New comments are emailed only to subscribers who can still view the post. Reads the messages from DDEV's Mailpit. */
final class CommentSubscribersTest extends TestCase {
    private const MAILPIT = 'http://localhost:8025/api/v1';

    private string $token;
    private int $post;
    private ?\Closure $restore_guests = null;
    private bool $enabled_here = false;

    protected function setUp(): void {
        if (!$this->mailpit('/info'))
            $this->markTestSkipped('Needs Mailpit at '.self::MAILPIT.'.');

        $this->token = bin2hex(random_bytes(4));
        if (str_contains($this->page($this->admin(), '/admin/?action=modules')->body, 'action=disable&amp;module=comments&amp;'))
            return;

        $this->assertSame(302, $this->admin()->get('/admin/?action=enable&module=comments&hash='.$this->hash())->status);
        $this->enabled_here = true;
    }

    protected function tearDown(): void {
        if ($this->restore_guests)
            ($this->restore_guests)();
        if ($this->enabled_here)
            $this->admin()->get('/admin/?action=disable&module=comments&hash='.$this->hash());
    }

    private function mailpit(string $path): ?array {
        $context = stream_context_create(['http' => ['timeout' => 3, 'ignore_errors' => true]]);
        $answer = @file_get_contents(self::MAILPIT.$path, false, $context);
        return ($answer === false) ? null : json_decode($answer, true);
    }

    private function address(string $who): string {
        return "$who-$this->token@example.test";
    }

    private function comment(Client $client, string $who, string $body, bool $notify, ?Client $moderator = null): void {
        $response = $client->post('/?action=add_comment', [
            'author' => $who, 'email' => $this->address($who), 'url' => '', 'body' => $body, 'post_id' => $this->post,
            'parent_id' => '0', 'ajax' => 'true',
        ] + ($notify ? ['notify' => '1'] : []));
        $this->assertSame(1, preg_match('~"comment_id": "(\d+)"~', $response->body, $m), "The comment by $who wasn't added.");

        $moderator ??= $this->admin();
        $fields = ['hash' => $this->hash($moderator, "/admin/?action=edit_comment&id=$m[1]"), 'id' => $m[1], 'author' => $who, 'author_email' => $this->address($who), 'author_url' => '', 'body' => $body, 'status' => 'approved'];
        $response = $moderator->post('/admin/?action=update_comment', $fields + ['notify' => $notify ? '1' : '0']);
        $this->assertSame(302, $response->status, "The comment by $who wasn't approved.");
    }

    private function publish(string $title, string $status): void {
        $response = $this->admin()->post('/admin/?action=update_post', [
            'id' => $this->post, 'feather' => 'text', 'hash' => $this->hash(), 'title' => $title, 'body' => 'Text.',
            'slug' => "subscribers-$this->token", 'status' => $status, 'trackbacks' => '', 'option[comment_status]' => 'open',
        ]);
        $this->assertSame(302, $response->status);
    }

    /** Who got the message with this text. */
    private function emailed(string $body): array {
        $found = $this->mailpit('/search?query='.urlencode('"'.$body.'"'));
        $names = [];
        foreach ($found['messages'] ?? [] as $message)
            foreach ($message['To'] as $to)
                $names[] = strtok($to['Address'], '-');

        sort($names);
        return $names;
    }

    public function testOnlyReadersOfThePostAreEmailed(): void {
        $this->restore_guests = $this->changeGuests(['add_comment']);
        $password = bin2hex(random_bytes(8));
        $clients = ['guest' => $this->guest()];
        $groups = [];
        foreach (['member', 'outsider'] as $who) {
            $groups[$who] = $this->createGroup("Chyrp test $who $this->token", ['view_site', 'add_comment']);
            $this->createUser("chyrp-test-$who-$this->token", "Chyrp test $who $this->token", true, $password);
            $clients[$who] = $this->login("chyrp-test-$who-$this->token", $password);
        }

        $title = self::marker("subscribers $this->token");
        $this->post = $this->createPost($title, 'Text.', 'public', ['slug' => "subscribers-$this->token"]);
        try {
            foreach ($clients as $who => $client)
                $this->comment($client, $who, "Subscribed $who $this->token", true);

            $expected = ['public' => ['guest', 'member', 'outsider'], '{'.$groups['member'].'}' => ['member'],
                         'private' => [], 'registered_only' => ['member', 'outsider']];
            foreach ($expected + ['public again' => $expected['public']] as $status => $readers) {
                $this->publish($title, strtok($status, ' '));
                $body = 'News'.bin2hex(random_bytes(6));
                $this->comment($this->admin(), 'admin', $body, false);
                $this->assertSame($readers, $this->emailed($body), "The wrong subscribers were emailed for a $status post.");
            }

            $open = $this->changeGuests([], ['view_site']);
            try {
                $body = 'News'.bin2hex(random_bytes(6));
                $this->comment($this->admin(), 'admin', $body, false);
            } finally {
                $open();
            }
            $this->assertSame(['member', 'outsider'], $this->emailed($body), 'A guest was emailed about a post on a closed site.');

            $this->createGroup("Chyrp test moderator $this->token", ['view_site', 'edit_comment']);
            $this->createUser("chyrp-test-moderator-$this->token", "Chyrp test moderator $this->token", true, $password);
            $this->publish($title, '{'.$groups['member'].'}');
            $body = 'News'.bin2hex(random_bytes(6));
            $this->comment($clients['member'], 'second', $body, false, $this->login("chyrp-test-moderator-$this->token", $password));
            $this->assertSame(['member'], $this->emailed($body), 'The comment was approved by a moderator who may not view the post.');
        } finally {
            $this->deletePost($this->post);
        }
    }
}
