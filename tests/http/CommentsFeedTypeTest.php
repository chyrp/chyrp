<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Client;
use Chyrp\Tests\TestCase;

/**
 * The comments feeds, of the whole site and of one post, are sent as feeds, also from Cacher's cache, and have
 * a date when they're empty. The Comments and Cacher modules are enabled for the test if they aren't.
 */
final class CommentsFeedTypeTest extends TestCase {
    /** @var string[] The modules this test turned on. */
    private array $enabled_here = [];

    protected function setUp(): void {
        $list = $this->page($this->admin(), '/admin/?action=modules')->body;
        foreach (['comments', 'cacher'] as $module)
            if (!str_contains($list, "action=disable&amp;module=$module&amp;")) {
                $this->assertSame(302, $this->admin()->get("/admin/?action=enable&module=$module&hash=".$this->hash())->status);
                $this->enabled_here[] = $module;
            }
    }

    protected function tearDown(): void {
        foreach (array_reverse($this->enabled_here) as $module)
            $this->assertSame(302, $this->admin()->get("/admin/?action=disable&module=$module&hash=".$this->hash())->status);
    }

    public function testTheTypeAndTheDateOfAnEmptyFeed(): void {
        $title = self::marker('feed type');
        $id = $this->createPost($title, 'A post without comments.', 'public', ['option[comment_status]' => 'open']);
        try {
            $guest = new Client(self::baseUrl());
            $guest->get('/');
            foreach (['/?action=comments_feed', '/?action=view&url=chyrp-test-feed-type-'.self::token($title).'&feed'] as $path)
                foreach (['first', 'second'] as $visit) {
                    $response = $this->page($guest, $path);
                    $this->assertSame('application/atom+xml; charset=UTF-8', $response->header('content-type'), "The $visit visit to $path has the wrong type.");
                    $feed = @simplexml_load_string($response->body);
                    $this->assertNotFalse($feed, "$path is not well-formed XML.");
                    $this->assertStringNotContainsString('1970', (string) $feed->children('http://www.w3.org/2005/Atom')->updated);
                }
            $this->assertSame('text/html; charset=UTF-8', $this->page($guest, '/')->header('content-type'));
        } finally {
            $this->deletePost($id);
        }
    }
}
