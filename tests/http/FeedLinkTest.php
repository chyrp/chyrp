<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** The feed a page links to exists and is the page's own (#667). */
final class FeedLinkTest extends TestCase {
    private const ATOM_LINK = '~<link rel="alternate" href="([^"]+)" type="application/atom\+xml"~';
    private const ROUTES = '/admin/?action=route_settings';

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
            $this->assertGreaterThan(0, preg_match_all(self::ATOM_LINK, $page->body, $links), $address);
            foreach ($links[1] as $link) {
                $link = html_entity_decode($link, ENT_QUOTES);
                $feed = $this->guest()->get($link);
                $this->assertCleanResponse($feed);
                $this->assertStringContainsString('<feed', $feed->body, "$link at $address isn't a feed.");
                $this->assertStringContainsString($token, $feed->body, "$link at $address leaves out the post.");
            }
        }
    }

    public static function urlModes(): array {
        return ['query URLs' => [false], 'clean URLs' => [true]];
    }

    #[DataProvider('urlModes')]
    public function testTheArchiveAdvertisesOnlyAvailableFeeds(bool $clean): void {
        $routes = new \DOMDocument();
        @$routes->loadHTML($this->page($this->admin(), self::ROUTES)->body);
        $xpath = new \DOMXPath($routes);
        $fields = ['post_url' => $xpath->evaluate('string(//input[@name="post_url"]/@value)'), 'hash' => $this->hash()];
        $before = $xpath->evaluate('boolean(//input[@name="clean_urls"][@checked])');

        $title = self::marker('archive feed');
        $id = $this->createPost($title, 'A post in the archive.', 'public', ['created_at' => '2001-02-03 12:00:00']);
        $token = self::token($title);

        try {
            $this->assertSame(302, $this->admin()->post(self::ROUTES, $fields + ($clean ? ['clean_urls' => 'on'] : []))->status);
            $client = $this->guest();
            $archive = $clean ? '/archive/' : '/?action=archive';
            $year = $archive.($clean ? '2001/' : '&year=2001');
            $month = $year.($clean ? '02/' : '&month=02');
            $day = $month.($clean ? '03/' : '&day=03');

            $home = $this->page($client, '/');
            $this->assertSame(1, preg_match_all(self::ATOM_LINK, $home->body, $site_links));
            $site_feed = $site_links[1][0];
            $feed = $this->page($client, html_entity_decode($site_feed, ENT_QUOTES));
            $this->assertStringContainsString('application/atom+xml', (string) $feed->header('content-type'), $site_feed);

            $archive_links = [];
            foreach ([$archive, $year, $month, $day] as $address) {
                $page = $this->page($client, $address);
                preg_match_all(self::ATOM_LINK, $page->body, $links);
                $this->assertSame($site_feed, $links[1][0] ?? null, $address);
                $archive_links[$address] = $links[1];
            }

            $this->assertSame([$archive => [$site_feed], $year => [$site_feed]], array_slice($archive_links, 0, 2, true));
            foreach ([$month, $day] as $address) {
                $this->assertCount(2, $archive_links[$address], $address);
                $this->assertNotSame($site_feed, $archive_links[$address][1], $address);
            }

            foreach ([$archive_links[$month][1], $archive_links[$day][1]] as $link) {
                $feed = $this->page($client, html_entity_decode($link, ENT_QUOTES));
                $this->assertStringContainsString('application/atom+xml', (string) $feed->header('content-type'), $link);
                $this->assertStringContainsString($token, $feed->body, $link);
            }
        } finally {
            $this->assertSame(302, $this->admin()->post(self::ROUTES, $fields + ($before ? ['clean_urls' => 'on'] : []))->status);
            $this->deletePost($id);
        }
    }
}
