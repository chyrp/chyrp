<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;

/** The feed a page links to exists and is the page's own (#667). */
final class FeedLinkTest extends TestCase {
    public function testTheLinkedFeeds(): void {
        $title = self::marker('feed & link = this');
        $this->createPost($title, 'A post in the feed.');
        $token = self::token($title);

        foreach (['/?action=index&page=1', '/?action=archive&'.date('\y\e\a\r=Y&\m\o\n\t\h=m'),
                  "/?action=search&query=$token", '/?action=search&query=feed+%26+link+%3D+this+'.$token] as $address) {
            $client = $this->guest();
            $page = $client->get($address);
            if ($page->status == 302)
                $page = $client->follow($page);

            $this->assertCleanResponse($page);
            $this->assertGreaterThan(0, preg_match_all('~<link rel="alternate" href="([^"]+)" type="application/atom\+xml"~', $page->body, $links), $address);
            foreach ($links[1] as $link) {
                $link = html_entity_decode($link, ENT_QUOTES);
                $feed = $this->guest()->get($link);
                $this->assertCleanResponse($feed);
                $this->assertStringContainsString('<feed', $feed->body, "$link at $address isn't a feed.");
                $this->assertStringContainsString($token, $feed->body, "$link at $address leaves out the post.");
            }
        }
    }
}
