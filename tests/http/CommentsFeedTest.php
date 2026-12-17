<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Client;
use Chyrp\Tests\TestCase;

/**
 * The comment feeds, of the whole site and of one post, only list comments on posts the visitor may see.
 * The site's feed lists the 20 newest; a post's comments stay in the order they were written (#571).
 * The Comments module is enabled for the test if it isn't.
 */
final class CommentsFeedTest extends TestCase {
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

    private function member(string $name, array $permissions): array {
        $token = bin2hex(random_bytes(4));
        $password = bin2hex(random_bytes(8));
        $group = $this->createGroup("Chyrp test $name $token", $permissions);
        $user = $this->createUser("chyrp-test-$token", "Chyrp test $name $token", true, $password);
        return [$this->login("chyrp-test-$token", $password), $user, $group];
    }

    private function commentedPost(string $status, string $token): int {
        $title = self::marker("feed $token");
        $time = date('Y-m-d H:i:s', ($status == 'scheduled') ? time() + 86400 : time());
        $response = $this->admin()->post('/admin/?action=add_post', [
            'feather' => 'text', 'hash' => $this->hash(), 'title' => $title, 'body' => 'A post with a comment.',
            'status' => $status, 'slug' => "chyrp-test-$token", 'created_at' => $time, 'original_time' => date('Y-m-d H:i:s'),
            'trackbacks' => '', 'option[comment_status]' => 'open',
        ] + (($status == 'draft') ? ['draft' => 'true'] : []));
        $this->assertSame(302, $response->status, "The $status post wasn't created.");
        $id = $this->findId('post', $title);

        $response = $this->admin()->post('/?action=add_comment', [
            'post_id' => (string) $id, 'body' => "Comment $token", 'author' => "Author $token",
            'email' => 'chyrp-test@example.test', 'url' => '', 'ajax' => 'true',
        ]);
        $this->assertStringContainsString('"comment_id"', $response->body, "The comment on the $status post wasn't added.");
        return $id;
    }

    private function feed(Client $client): string {
        $body = $this->page($client, '/?action=comments_feed')->body;
        $this->assertNotFalse(@simplexml_load_string($body), 'The comments feed is not well-formed XML.');
        return $body;
    }

    public function testTheFeedOfAMissingPostIsNotFound(): void {
        $this->assertNoFeed($this->guest(), 'chyrp-test-missing-'.bin2hex(random_bytes(4)));
    }

    public function testOnlyCommentsOnVisiblePostsAreListed(): void {
        [$reader, $reader_id, $readers] = $this->member('readers', ['view_site']);
        [$insider, $insider_id, $insiders] = $this->member('insiders', ['view_site', 'view_private', 'view_scheduled']);
        $tokens = $posts = [];
        $shown = [
            'public'          => [true,  true,  true],
            'registered_only' => [false, true,  true],
            'private'         => [false, false, true],
            'scheduled'       => [false, false, true],
            'draft'           => [false, false, false],
            "{{$readers}}"    => [false, true,  false],
        ];

        try {
            foreach (array_keys($shown) as $status) {
                $tokens[$status] = bin2hex(random_bytes(6));
                $posts[] = $this->commentedPost($status, $tokens[$status]);
            }

            foreach (['a guest' => $this->guest(), 'a member' => $reader, 'a member who may see more' => $insider] as $name => $client) {
                $column = array_search($name, ['a guest', 'a member', 'a member who may see more']);
                $feed = $this->feed($client);
                $full = (substr_count($feed, '<entry') >= 20);

                foreach ($shown as $status => $expected) {
                    if (!$expected[$column])
                        $this->assertStringNotContainsString($tokens[$status], $feed, "The feed shows $name a comment on a $status post.");
                    elseif (!$full)
                        $this->assertStringContainsString("Comment $tokens[$status]", $feed, "The feed doesn't show $name a comment on a $status post.");

                    $single = $client->get("/?action=view&url=chyrp-test-$tokens[$status]&feed")->body;
                    if ($expected[$column])
                        $this->assertStringContainsString("Comment $tokens[$status]", $single, "The $status post's feed doesn't show $name its comment.");
                    else {
                        $this->assertStringNotContainsString("Comment $tokens[$status]", $single, "The $status post's feed shows $name its comment.");
                        $this->assertNoFeed($client, "chyrp-test-$tokens[$status]");
                    }
                }
            }
        } finally {
            array_map($this->deletePost(...), $posts);
            $this->deleteUser($reader_id);
            $this->deleteUser($insider_id);
            $this->deleteGroup($readers);
            $this->deleteGroup($insiders);
        }
    }

    public function testTheNewestCommentsAreListed(): void {
        $title = self::marker('newest comments');
        $token = self::token($title);
        $comments = '';
        foreach (range(23, 1) as $number) {
            $time = sprintf('2090-01-01T10:%02d:00+00:00', $number);
            $comments.= "<chyrp:comment><updated>$time</updated><published>$time</published>
                         <author chyrp:user_id=\"0\"><name>Author</name><email>author@example.test</email>
                         <chyrp:login></chyrp:login><chyrp:ip>203.0.113.1</chyrp:ip><chyrp:agent>Agent</chyrp:agent></author>
                         <content>Number $number of $token</content><chyrp:status>approved</chyrp:status></chyrp:comment>";
        }

        $atom = "<?xml version=\"1.0\" encoding=\"utf-8\"?>
            <feed xmlns=\"http://www.w3.org/2005/Atom\" xmlns:chyrp=\"http://chyrp.net/export/1.0/\">
                <title>Chyrp test export</title><generator>Chyrp</generator>
                <entry>
                    <title>$title</title><updated>2020-01-02T03:04:05+00:00</updated><published>2020-01-02T03:04:05+00:00</published>
                    <author><name>admin</name><chyrp:login>admin</chyrp:login></author>
                    <content><title>$title</title><body>A post with many comments.</body></content>
                    <chyrp:feather>text</chyrp:feather><chyrp:clean>chyrp-test-$token</chyrp:clean><chyrp:url>chyrp-test-$token</chyrp:url>
                    <chyrp:pinned>0</chyrp:pinned><chyrp:status>public</chyrp:status>
                    $comments
                </entry>
            </feed>";
        $this->assertSame(302, $this->admin()->post('/admin/?action=import_chyrp', [
            'hash' => $this->hash(), 'media_url' => '',
            'posts_file' => new \CURLStringFile($atom, 'posts.atom', 'application/atom+xml'),
        ])->status);

        $id = $this->findId('post', $title);
        try {
            $this->assertSame(range(23, 4), $this->numbers('/?action=comments_feed', $token));
            $this->assertSame(range(1, 23), $this->numbers("/?action=view&url=chyrp-test-$token&feed", $token));
            $shown = array_values(array_unique($this->numbers("/?action=view&url=chyrp-test-$token", $token)));
            $this->assertSame(range(1, count($shown)), $shown);
        } finally {
            $this->deletePost($id);
        }
    }

    /** @return list<int> */
    private function numbers(string $address, string $token): array {
        $body = $this->page($this->guest(), $address)->body;
        $this->assertGreaterThan(0, preg_match_all("~Number (\d+) of $token~", $body, $found), "No comments at $address.");
        return array_map(intval(...), $found[1]);
    }
}
