<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** A post's own feed, also when the post's address is "feed" (needs admin credentials). */
final class PostFeedTest extends TestCase {
    private function assertFeed(string $address, string $text): void {
        $response = $this->page($this->guest(), $address);
        $this->assertStringContainsString('xml', (string) $response->header('content-type'), "$address isn't a feed.");
        $this->assertStringContainsString($text, $response->body, $address);
    }

    private function assertPage(string $address, string $text): void {
        $response = $this->page($this->guest(), $address);
        $this->assertStringContainsString('text/html', (string) $response->header('content-type'), "$address isn't a page.");
        $this->assertStringContainsString($text, $response->body, $address);
        $this->assertStringNotContainsString('Undefined variable', $response->body, $address);
    }

    public function testPostsAndTheirFeeds(): void {
        $normal = self::marker('post feed');
        $date = date('/Y/m/d/');

        foreach (['feed' => 'feed', $normal => strtolower(str_replace(' ', '-', $normal))] as $title => $slug) {
            $text = 'Text '.bin2hex(random_bytes(4));
            $id = $this->createPost($title, $text);

            try {
                $this->assertPage("$date$slug/", $text);
                $this->assertFeed("$date$slug/feed/", $text);
                $this->assertFeed("$date$slug/feed/Title/", $text);
                $this->assertPage("/?action=view&url=$slug", $text);
                $this->assertFeed("/?action=view&url=$slug&feed", $text);
                $this->assertFeed('/feed/', $text);
                $this->assertFeed('/?feed', $text);
            } finally {
                $this->deletePost($id);
            }
        }
    }

    public function testTheFeedOfAMissingPostIsNotFound(): void {
        $this->assertNoFeed($this->guest(), 'chyrp-test-missing-'.bin2hex(random_bytes(4)));
    }

    public function testTheFeedOfAHiddenPostIsNotFound(): void {
        $slug = 'chyrp-test-'.bin2hex(random_bytes(4));
        $id = $this->createPost(self::marker('hidden feed'), 'A post guests may not see.', 'private', ['slug' => $slug]);

        try {
            $this->assertNoFeed($this->guest(), $slug);
        } finally {
            $this->deletePost($id);
        }
    }
}
