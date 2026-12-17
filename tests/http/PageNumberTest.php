<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** A page number in the address that isn't a whole number from 1 up shows the first page (#569). */
final class PageNumberTest extends TestCase {
    public static function numbers(): array {
        return [['page=abc'], ["page=1'"], ['page[]=1'], ['page=0'], ['page=-3'], ['page=99999999999999999999'], ['page=']];
    }

    #[DataProvider('numbers')]
    public function testTheFirstPageIsShown(string $query): void {
        $posts = [$this->createPost(self::marker('page number'), 'A post on the first page.')];
        try {
            foreach (['/?', '/admin/?action=manage_posts&'] as $address) {
                $client = ($address == '/?') ? $this->guest() : $this->admin();
                $this->assertSame($this->titles($client, $address.'page=1'), $this->titles($client, $address.$query), $address.$query);
            }
        } finally {
            array_map($this->deletePost(...), $posts);
        }
    }

    /** @return list<string> The addresses and numbers of the posts on a page. */
    private function titles(\Chyrp\Tests\Client $client, string $address): array {
        $body = $this->page($client, $address)->body;
        $this->assertGreaterThan(0, preg_match_all('~id="post_(\d+)"~', $body, $found), "No posts at $address.");
        return $found[1];
    }
}
