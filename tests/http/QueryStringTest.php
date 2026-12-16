<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** Addresses with a path work the same with a query string, such as the tracking parameters other sites add. */
final class QueryStringTest extends TestCase {
    public function testPage(): void {
        $title = self::marker('query');
        $slug = strtolower(str_replace(' ', '-', $title));
        $id = $this->createPage($title, 'A page to link to.');

        try {
            foreach (array('', '?fbclid=abc', '/?fbclid=abc', '/?a=1&b=/feed/x') as $end) {
                $page = $this->page($this->guest(), '/'.$slug.$end);
                $this->assertStringContainsString('A page to link to.', $page->body, "The page is missing at \"$end\".");
            }

            $this->page($this->guest(), '/'.$slug.'-missing/?fbclid=abc', 404);
        } finally {
            $this->deletePage($id);
        }
    }

    public function testFeed(): void {
        $title = self::marker('query');
        $id = $this->createPost($title, 'A post in the feed.');

        try {
            foreach (array('/feed/', '/feed/?c=1', '/feed?c=1') as $address) {
                $feed = $this->page($this->guest(), $address);
                $this->assertStringContainsString('<feed', $feed->body, "$address isn't a feed.");
                $this->assertStringContainsString(self::token($title), $feed->body);
                $this->assertStringNotContainsString('?c=1</title>', $feed->body);
            }
        } finally {
            $this->deletePost($id);
        }
    }

    public function testSearch(): void {
        $title = self::marker('query');
        $id = $this->createPost($title, 'A post to find.');

        try {
            $client = $this->guest();
            $response = $client->get('/search/?query='.self::token($title));
            if ($response->status != 200)
                $response = $client->follow($response);

            $this->assertStringContainsString('A post to find.', $response->body);
        } finally {
            $this->deletePost($id);
        }
    }

    public function testSearchForAList(): void {
        foreach (array('/search/?query[]=x', '/?action=search&query[]=x') as $address)
            $this->assertLessThan(400, $this->guest()->get($address)->status, "$address shows an error.");
    }
}
