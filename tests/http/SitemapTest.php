<?php

namespace Chyrp\Tests\Http;

use Chyrp\Tests\Client;
use Chyrp\Tests\TestCase;

/**
 * The Sitemap module: /sitemap.xml and /?action=sitemap list what a guest can
 * see, whoever asks. The module is enabled for each test and disabled again
 * afterwards if it wasn't enabled before.
 */
final class SitemapTest extends TestCase {
    private const NS = 'http://www.sitemaps.org/schemas/sitemap/0.9';

    private bool $enabled_here = false;

    protected function setUp(): void {
        if ($this->enabled())
            return;

        $this->toggle('enable');
        $this->enabled_here = true;
    }

    protected function tearDown(): void {
        if ($this->enabled_here and $this->enabled())
            $this->toggle('disable');
    }

    private function enabled(): bool {
        return str_contains($this->page($this->admin(), '/admin/?action=modules')->body, 'action=disable&amp;module=sitemap&amp;');
    }

    private function toggle(string $action): void {
        $this->assertSame(302, $this->admin()->get("/admin/?action=$action&module=sitemap&hash=".$this->hash())->status,
                          "The Sitemap module couldn't be {$action}d.");
    }

    /** @return array<string, ?string> Each address in the sitemap, with its lastmod. */
    private function sitemap(Client $client, string $path): array {
        $response = $this->page($client, $path);
        $this->assertStringStartsWith('application/xml', (string) $response->header('content-type'));

        $document = new \DOMDocument();
        $this->assertTrue(@$document->loadXML($response->body), "$path is not well-formed XML.");
        $this->assertSame('urlset', $document->documentElement->localName);
        $this->assertSame(self::NS, $document->documentElement->namespaceURI);

        $entries = [];
        foreach ($document->getElementsByTagNameNS(self::NS, 'url') as $url) {
            $lastmod = $url->getElementsByTagNameNS(self::NS, 'lastmod')->item(0);
            $entries[$url->getElementsByTagNameNS(self::NS, 'loc')->item(0)->textContent] = $lastmod ? $lastmod->textContent : null;
        }

        return $entries;
    }

    /** The address in the sitemap that has this marker's token in it, if any. */
    private static function entry(array $entries, string $marker): ?string {
        foreach (array_keys($entries) as $loc)
            if (str_contains($loc, self::token($marker)))
                return $loc;

        return null;
    }

    public function testBothAddressesServeTheSameSitemap(): void {
        $guest = $this->guest();
        $clean = $this->sitemap($guest, '/sitemap.xml');

        $this->assertSame($clean, $this->sitemap($guest, '/?action=sitemap'));
        $this->assertArrayHasKey(self::baseUrl().'/', $clean, 'The site itself is not in the sitemap.');
        $this->assertNull($clean[self::baseUrl().'/']);
    }

    public function testNumberedFilesDontExistForASmallSite(): void {
        foreach (['/sitemap-1.xml', '/sitemap-0.xml', '/?action=sitemap&part=1', '/?action=sitemap&part=0', '/?action=sitemap&part=x'] as $path)
            $this->assertSame(404, $this->guest()->get($path)->status, "$path exists.");
    }

    public function testOnlyWhatAGuestSeesIsListed(): void {
        $titles = [];
        foreach (['public', 'draft', 'private', 'registered_only'] as $status)
            $this->createPost($titles[$status] = self::marker("sitemap $status"), 'A post.', $status);

        $this->createPage($titles['page'] = self::marker('sitemap page'), 'A page.');
        $this->createPage($titles['unlisted'] = self::marker('sitemap unlisted'), 'A page.', false);
        $this->createPage($titles['hidden'] = self::marker('sitemap hidden'), 'A page.', true, false);

        $guest = $this->sitemap($this->guest(), '/sitemap.xml');
        $admin = $this->sitemap($this->admin(), '/sitemap.xml');
        $this->assertSame($guest, $admin, 'The administrator got a different sitemap than a guest.');

        foreach (['public', 'page'] as $shown) {
            $loc = self::entry($guest, $titles[$shown]);
            $this->assertNotNull($loc, "The $shown entry is not in the sitemap.");
            $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(Z|[+-]\d\d:\d\d)$/', (string) $guest[$loc]);
            $this->assertStringContainsString(self::token($titles[$shown]), $this->page($this->guest(), $loc)->body,
                                              "The address listed for the $shown entry doesn't show it.");
        }

        foreach (['draft', 'private', 'registered_only', 'unlisted', 'hidden'] as $left_out)
            $this->assertNull(self::entry($guest, $titles[$left_out]), "The $left_out entry is in the sitemap.");
    }

    public function testThereIsNoSitemapWithoutTheModule(): void {
        $this->toggle('disable');
        try {
            $this->assertSame(404, $this->guest()->get('/sitemap.xml')->status);
            $this->assertSame(404, $this->guest()->get('/?action=sitemap')->status);
        } finally {
            $this->toggle('enable');
        }
    }
}
