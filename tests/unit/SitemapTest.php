<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The Sitemap module: which entries it lists, how it writes them, and when it
 * splits them over numbered files behind an index.
 */
#[RunTestsInSeparateProcesses]
final class SitemapTest extends UnitTestCase {
    private const NS = 'http://www.sitemaps.org/schemas/sitemap/0.9';
    private const SITE = 'https://blog.example.test';

    protected function setUp(): void {
        require_once __DIR__.'/../src/sitemap_stubs.php';
        self::load('class/Modules.php');
        self::load('../modules/sitemap/sitemap.php');
    }

    /** @return array<int, array{loc: string, lastmod: ?string}> */
    private static function read(string $xml, string $element = 'url'): array {
        $document = new \DOMDocument();
        self::assertTrue($document->loadXML($xml), 'The sitemap is not well-formed XML.');
        self::assertSame(self::NS, $document->documentElement->namespaceURI);

        $entries = array();
        foreach ($document->getElementsByTagNameNS(self::NS, $element) as $node) {
            $lastmod = $node->getElementsByTagNameNS(self::NS, 'lastmod')->item(0);
            $entries[] = array('loc' => $node->getElementsByTagNameNS(self::NS, 'loc')->item(0)->textContent,
                               'lastmod' => $lastmod ? $lastmod->textContent : null);
        }

        return $entries;
    }

    private static function entries(int $count): array {
        $entries = array();
        for ($i = 1; $i <= $count; $i++)
            $entries[] = array('loc' => self::SITE.'/post-'.$i.'/');

        return $entries;
    }

    public function testLastmodIsTheUpdateOrElseTheCreation(): void {
        date_default_timezone_set('UTC');
        $this->assertSame('2026-12-14T09:30:00+00:00', \Sitemap::lastmod('2026-12-14 09:30:00', '2026-01-01 00:00:00'));
        $this->assertSame('2026-01-01T00:00:00+00:00', \Sitemap::lastmod(null, '2026-01-01 00:00:00'));
        $this->assertSame('2026-01-01T00:00:00+00:00', \Sitemap::lastmod('0000-00-00 00:00:00', '2026-01-01 00:00:00'));
        $this->assertSame('2026-01-01T00:00:00+00:00', \Sitemap::lastmod('', '2026-01-01 00:00:00'));
        $this->assertNull(\Sitemap::lastmod(null, null));
        $this->assertNull(\Sitemap::lastmod('0000-00-00 00:00:00', 'not a date'));

        date_default_timezone_set('Europe/Amsterdam');
        $this->assertSame('2026-07-01T12:00:00+02:00', \Sitemap::lastmod('2026-07-01 12:00:00'));
    }

    public function testEntriesAreTheSiteItsPostsAndItsPages(): void {
        \Post::$found = array(new \SitemapTestEntry(self::SITE.'/?action=view&amp;url=a-post', '2026-12-14 09:30:00', '2026-12-01 08:00:00', 7));
        \Page::$found = array(new \SitemapTestEntry(self::SITE.'/page/about/', null, '2026-11-01 08:00:00'));

        $entries = \Sitemap::entries();

        $this->assertSame(array(self::SITE.'/', self::SITE.'/?action=view&url=a-post', self::SITE.'/page/about/'),
                          array_column($entries, 'loc'));
        $this->assertArrayNotHasKey('lastmod', $entries[0]);
        $this->assertStringStartsWith('2026-12-14T', $entries[1]['lastmod']);
        $this->assertStringStartsWith('2026-11-01T', $entries[2]['lastmod']);
    }

    public function testPostsAndPagesAreChosenWithoutLookingAtTheVisitor(): void {
        \Post::$found = array(new \SitemapTestEntry(self::SITE.'/a-post/', null, '2026-12-01 08:00:00', 7));
        \Sitemap::entries();

        $this->assertSame(array('status' => 'public', "posts.feather IN ('text')"), \SQL::current()->conds);
        $this->assertSame('created_at DESC, id DESC', \SQL::current()->order);
        $this->assertSame('created_at DESC, id DESC', \Post::$calls[0]['order']);
        $this->assertSame(array('id' => array(7), 'status' => 'public'), \Post::$calls[0]['where']);
        $this->assertSame(array('public' => true, 'show_in_list' => true), \Page::$options['where']);
    }

    public function testPostsAreLoadedAFewAtATimeAndNotKept(): void {
        for ($id = 1; $id <= \Sitemap::CHUNK * 2 + 1; $id++)
            \Post::$found[] = new \SitemapTestEntry(self::SITE.'/post-'.$id.'/', null, '2026-12-01 08:00:00', $id);

        $entries = \Sitemap::entries();

        $this->assertCount(\Sitemap::CHUNK * 2 + 2, $entries);
        $this->assertSame(array(\Sitemap::CHUNK, \Sitemap::CHUNK, 1),
                          array_map(fn($call) => count($call['where']['id']), \Post::$calls));
        $this->assertArrayNotHasKey('post', \Model::$caches);
    }

    public function testPagesUnderAPageThatIsNotPublicAreLeftOut(): void {
        $hidden = new \SitemapTestEntry(self::SITE.'/page/staff/', null, null);
        $hidden->public = false;
        $about = new \SitemapTestEntry(self::SITE.'/page/about/', null, null);
        $missing = new \SitemapTestEntry('', null, null);
        $missing->no_results = true;

        \Page::$found = array();
        foreach (array('about/team' => $about, 'staff/rota' => $hidden, 'gone/orphan' => $missing) as $path => $parent) {
            $page = new \SitemapTestEntry(self::SITE.'/page/'.$path.'/', null, null);
            $page->parent_id = 9;
            $page->parent = $parent;
            \Page::$found[] = $page;
        }

        $deep = new \SitemapTestEntry(self::SITE.'/page/staff/rota/monday/', null, null);
        $deep->parent_id = 9;
        $deep->parent = \Page::$found[1];
        \Page::$found[] = $deep;

        $this->assertSame(array(self::SITE.'/', self::SITE.'/page/about/team/'), array_column(\Sitemap::entries(), 'loc'));
    }

    public function testAddressesAreEscapedOnceAndInFull(): void {
        $xml = \Sitemap::urlset(array(array('loc' => self::SITE.'/?a=1&b=2&amp;c=&nbsp;', 'lastmod' => '<2026>')));

        $this->assertStringContainsString('<loc>'.self::SITE.'/?a=1&amp;b=2&amp;amp;c=&amp;nbsp;</loc>', $xml);
        $this->assertSame(array(array('loc' => self::SITE.'/?a=1&b=2&amp;c=&nbsp;', 'lastmod' => '<2026>')), self::read($xml));
        $this->assertSame(array(array('loc' => self::SITE.'/?action=sitemap&part=1', 'lastmod' => null)),
                          self::read(\Sitemap::sitemapindex(array(self::SITE.'/?action=sitemap&part=1')), 'sitemap'));
    }

    public function testModulesAddAndRemoveEntries(): void {
        \Post::$found = array(new \SitemapTestEntry(self::SITE.'/a-post/', null, '2026-12-01 08:00:00', 7));
        \Trigger::current()->filters['sitemap_urls'] = function ($entries) {
            array_pop($entries);
            $entries[] = array('loc' => self::SITE.'/tag/a&b/?x=<1>"\'', 'lastmod' => '2026-12-14');
            $entries[] = array('lastmod' => '2026-12-14');
            $entries[] = 'https://example.test/not-an-entry';
            return $entries;
        };

        $xml = \Sitemap::response(\Sitemap::entries(), null, \Sitemap::LIMIT, self::SITE, true);

        $this->assertSame(array(array('loc' => self::SITE.'/', 'lastmod' => null),
                                array('loc' => self::SITE.'/tag/a&b/?x=<1>"\'', 'lastmod' => '2026-12-14')),
                          self::read($xml));
        $this->assertStringContainsString('/tag/a&amp;b/?x=&lt;1&gt;', $xml);
    }

    public function testASiteWithNothingStillHasASitemap(): void {
        $this->assertSame(array(), self::read(\Sitemap::response(array(), null, 3, self::SITE, true)));
        $this->assertFalse(\Sitemap::response(array(), 1, 3, self::SITE, true));
    }

    public function testEntriesThatFitAreOneFile(): void {
        $xml = \Sitemap::response(self::entries(3), null, 3, self::SITE, true);

        $this->assertStringContainsString('<urlset', $xml);
        $this->assertCount(3, self::read($xml));
        $this->assertFalse(\Sitemap::response(self::entries(3), 1, 3, self::SITE, true));
        $this->assertFalse(\Sitemap::response(self::entries(3), 0, 3, self::SITE, true));
    }

    public function testMoreEntriesAreAnIndexOfNumberedFiles(): void {
        $index = \Sitemap::response(self::entries(7), null, 3, self::SITE, true);

        $this->assertStringContainsString('<sitemapindex', $index);
        $this->assertSame(array(self::SITE.'/sitemap-1.xml', self::SITE.'/sitemap-2.xml', self::SITE.'/sitemap-3.xml'),
                          array_column(self::read($index, 'sitemap'), 'loc'));

        $listed = array();
        foreach (array(1 => 3, 2 => 3, 3 => 1) as $part => $count) {
            $file = self::read(\Sitemap::response(self::entries(7), $part, 3, self::SITE, true));
            $this->assertCount($count, $file);
            $listed = array_merge($listed, array_column($file, 'loc'));
        }

        $this->assertSame(array_column(self::entries(7), 'loc'), $listed);
        $this->assertFalse(\Sitemap::response(self::entries(7), 4, 3, self::SITE, true));
        $this->assertFalse(\Sitemap::response(self::entries(7), 0, 3, self::SITE, true));
    }

    public function testTheIndexUsesDirtyAddressesWithoutCleanUrls(): void {
        $index = \Sitemap::response(self::entries(4), null, 3, self::SITE, false);

        $this->assertSame(array(self::SITE.'/?action=sitemap&part=1', self::SITE.'/?action=sitemap&part=2'),
                          array_column(self::read($index, 'sitemap'), 'loc'));
    }

    public function testTheLimitIsTheProtocols(): void {
        $this->assertSame(50000, \Sitemap::LIMIT);
    }
}
